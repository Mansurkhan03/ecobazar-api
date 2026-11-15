<?php

declare(strict_types=1);

namespace App\Component\Shop;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

use function str_starts_with;

final readonly class Transactions
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    #[AsEventListener(priority: 12)]
    public function beginWrite(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || $request->isMethodSafe() || !str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        $request->attributes->set('_shop_write', true);
        $connection->executeQuery('SELECT id FROM shop_write_lock WHERE id = 1 FOR UPDATE')->fetchOne();
    }

    #[AsEventListener(priority: 100)]
    public function finishWrite(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || $event->getRequest()->attributes->get('_shop_write') !== true) {
            return;
        }

        $connection = $this->em->getConnection();

        if ($event->getResponse()->getStatusCode() >= 400) {
            $connection->rollBack();
            return;
        }

        $this->em->flush();
        $connection->commit();
    }
}

