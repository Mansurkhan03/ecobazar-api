<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Core\ParameterGetter;
use App\Component\Shop\Records;
use App\Entity\Media;
use App\Entity\Product;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function array_push;
use function in_array;
use function is_file;
use function time;
use function unlink;

#[AsCommand(name: 'shop:prune', description: 'Prune expired checkout data and unused media')]
final class PruneCommand extends Command
{
    public function __construct(private readonly Connection $db, private readonly Records $rows, private readonly ParameterGetter $params)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $files = $this->db->transactional(function (): array {
            $this->db->fetchOne('SELECT id FROM shop_write_lock WHERE id = 1 FOR UPDATE');
            $this->db->executeStatement('DELETE FROM shop_recovery WHERE expires < ?', [time()]);
            $this->db->executeStatement('DELETE FROM shop_quote WHERE expires < ? AND NOT EXISTS (SELECT 1 FROM shop_purchase p WHERE p.quote_id = shop_quote.id)', [time()]);
            $used = [];

            foreach ($this->rows->list(Product::class) as $product) {
                array_push($used, ...$product->imageIds);
            }

            $files = [];

            foreach ($this->rows->list(Media::class) as $media) {
                if ($media->created < time() - 86400 && !in_array($media->id, $used, true)) {
                    $files[] = $this->params->getString('shop.media') . '/' . $media->filename;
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

