<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Core\ParameterGetter;
use App\Component\Media\ResponsiveImages;
use App\Component\Shop\Orders;
use App\Component\Shop\Records;
use App\Entity\Media;
use App\Entity\Product;
use App\Entity\Purchase;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function array_map;
use function array_push;
use function in_array;
use function is_file;
use function time;
use function unlink;

#[AsCommand(name: 'shop:prune', description: 'Prune expired checkout data and unused media')]
final class PruneCommand extends Command
{
    public function __construct(private readonly Connection $db, private readonly Records $rows, private readonly ParameterGetter $params, private readonly Orders $orders)
    {
        parent::__construct();
    }

    private function releaseExpiredOrders(): void
    {
        $now = time();
        $this->db->executeStatement('UPDATE shop_payment_transaction SET state = -1, reason = 4, cancel_time_ms = ? WHERE provider = ? AND state = 1 AND provider_time_ms <= ?', [$now * 1000, 'payme', ($now - 43200) * 1000]);
        $expired = $this->db->fetchFirstColumn('SELECT id FROM shop_purchase p WHERE payment = ? AND payment_status = ? AND status = ? AND placed <= ? AND NOT EXISTS (SELECT 1 FROM shop_payment_transaction t WHERE t.purchase_id = p.id AND t.state = 1)', ['payme', 'pending', 'placed', $now - 43200]);

        foreach ($expired as $id) {
            $this->orders->cancel($this->rows->get(Purchase::class, (int) $id));
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $files = $this->db->transactional(function (): array {
            $this->db->fetchOne('SELECT id FROM shop_write_lock WHERE id = 1 FOR UPDATE');
            $this->db->executeStatement('DELETE FROM shop_recovery WHERE expires < ?', [time()]);
            $this->db->executeStatement('DELETE FROM shop_quote WHERE expires < ? AND NOT EXISTS (SELECT 1 FROM shop_purchase p WHERE p.quote_id = shop_quote.id)', [time()]);
            $this->releaseExpiredOrders();
            $used = array_map('intval', $this->db->fetchFirstColumn('SELECT image_id FROM shop_category WHERE image_id IS NOT NULL
                UNION SELECT mobile_image_id FROM shop_home_entry WHERE mobile_image_id IS NOT NULL
                UNION SELECT image_id FROM shop_home_entry WHERE image_id IS NOT NULL'));

            foreach ($this->rows->list(Product::class) as $product) {
                array_push($used, ...$product->imageIds);
            }

            $files = [];

            foreach ($this->rows->list(Media::class) as $media) {
                if (!$media->inLibrary && $media->created < time() - 86400 && !in_array($media->id, $used, true)) {
                    $path = $this->params->getString('shop.media') . '/' . $media->filename;
                    $files[] = $path;
                    array_push($files, ...ResponsiveImages::paths($path));
                    $this->rows->remove($media);
                }
            }

            return $files;
        });

        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        return Command::SUCCESS;
    }
}

