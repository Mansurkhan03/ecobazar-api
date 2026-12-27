<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Entity\Purchase;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

use function array_unique;
use function in_array;
use function sort;
use function str_starts_with;

final readonly class Transactions
{
    public function __construct(private EntityManagerInterface $em, private RequestStack $requests, private EventDispatcherInterface $events)
    {
    }

    public function afterCommit(object $event): void
    {
        $request = $this->requests->getMainRequest();
        $pending = $request->attributes->get('_shop_events', []);
        $pending[] = $event;
        $request->attributes->set('_shop_events', $pending);
    }

    #[AsEventListener(priority: 12)]
    public function beginWrite(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || $request->isMethodSafe() || $request->getPathInfo() === '/api/telemetry' || !str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        $connection = $this->em->getConnection();
        $parallel = $request->attributes->get('_shop_row_locks') === true;

        if ($parallel) {
            $connection->executeStatement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }

        $connection->beginTransaction();
        $request->attributes->set('_shop_write', true);
        $mode = $parallel ? 'LOCK IN SHARE MODE' : 'FOR UPDATE';

        if ($connection->fetchOne('SELECT id FROM shop_write_lock WHERE id = 1 ' . $mode) === false) {
            throw new RuntimeException('Missing shop coordination row.');
        }
    }

    public function lockOrder(int $id): ?Purchase
    {
        return $this->em->find(Purchase::class, $id, LockMode::PESSIMISTIC_WRITE);
    }

    public function lockCustomer(int $id): void
    {
        $this->em->getConnection()->fetchOne('SELECT id FROM user WHERE id = ? FOR UPDATE', [$id]);
    }

    public function lockCheckout(int $owner, ?int $promoId): void
    {
        $connection = $this->em->getConnection();
        $ids = $connection->fetchFirstColumn('SELECT variant_id FROM shop_cart_line WHERE owner = ? ORDER BY variant_id ASC', ['u:' . $owner]);
        $this->lockInventory($ids);

        if ($promoId !== null) {
            $connection->fetchOne('SELECT id FROM shop_promo_code WHERE id = ? FOR UPDATE', [$promoId]);
        }
    }

    public function lockInventory(array $variantIds): void
    {
        $connection = $this->em->getConnection();
        $products = [];
        $mirrors = [];
        sort($variantIds);

        foreach ($variantIds as $id) {
            $variant = $connection->executeQuery('SELECT product_id, is_default FROM shop_product_variant WHERE id = ? FOR UPDATE', [$id])->fetchNumeric();

            if ($variant !== false) {
                [$product, $primary] = $variant;
                $products[] = $product;

                if ((bool) $primary) {
                    $mirrors[] = $product;
                }
            }
        }

        sort($products);

        foreach (array_unique($products) as $id) {
            $mode = in_array($id, $mirrors, true) ? 'FOR UPDATE' : 'LOCK IN SHARE MODE';
            $connection->fetchOne('SELECT id FROM shop_product WHERE id = ? ' . $mode, [$id]);
        }
    }

    public function abortWrite(): void
    {
        $this->em->getConnection()->rollBack();
        $attributes = $this->requests->getMainRequest()->attributes;
        $attributes->remove('_shop_write');
        $attributes->remove('_shop_events');
    }

    #[AsEventListener(priority: 100)]
    public function finishWrite(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || $event->getRequest()->attributes->get('_shop_write') !== true) {
            return;
        }

        $connection = $this->em->getConnection();

        $response = $event->getResponse();
        $revision = $response->getStatusCode() === 409 && $event->getRequest()->attributes->get('_shop_quote_revision') === $response;

        if ($response->getStatusCode() >= 400 && !$revision) {
            $this->abortWrite();
            return;
        }

        $this->em->flush();
        $connection->commit();
        $attributes = $event->getRequest()->attributes;
        $attributes->remove('_shop_write');

        foreach ($attributes->get('_shop_events', []) as $pending) {
            $this->events->dispatch($pending);
        }
    }
}

