<?php

declare(strict_types=1);

namespace App\Component\PaymentTransaction;

use App\Entity\PaymentTransaction;
use App\Entity\Purchase;
use Doctrine\ORM\EntityManagerInterface;
use stdClass;

use function array_map;
use function get_object_vars;
use function json_encode;
use function microtime;

final readonly class Ledger
{
    public function __construct(
        private EntityManagerInterface $em,
        private PaymentTransactionFactory $factory,
        private PaymentTransactionManager $manager,
    ) {
    }

    public function getTimeMs(): int
    {
        return (int) (microtime(true) * 1000);
    }

    public function find(string $id): ?PaymentTransaction
    {
        return $this->em->createQueryBuilder()->select('t')->from(PaymentTransaction::class, 't')
            ->where('t.provider = :provider AND t.providerTransactionId = :id')
            ->setParameter('provider', 'payme')->setParameter('id', $id)->getQuery()->getOneOrNullResult();
    }

    public function getActive(Purchase $order): ?PaymentTransaction
    {
        return $this->em->createQueryBuilder()->select('t')->from(PaymentTransaction::class, 't')
            ->where('t.purchase = :purchase AND t.state = 1')
            ->setParameter('purchase', $order)->getQuery()->getOneOrNullResult();
    }

    public function create(Purchase $order, object $params): PaymentTransaction
    {
        $entry = $this->factory->create();
        $entry->purchase = $order;
        $entry->amount = $order->total;
        $entry->currency = $order->currency;
        $entry->providerTransactionId = $params->id;
        $entry->providerTimeMs = $params->time;
        $entry->createTimeMs = $this->getTimeMs();
        $account = new stdClass();
        $account->order_id = (string) $order->id;
        $entry->metadata = json_encode($account);
        $this->manager->save($entry, true);

        return $entry;
    }

    public function listRange(int $from, int $to): array
    {
        return $this->em->createQueryBuilder()->select('t')->from(PaymentTransaction::class, 't')
            ->where('t.provider = :provider AND t.providerTimeMs BETWEEN :start AND :end')
            ->setParameter('provider', 'payme')->setParameter('start', $from)->setParameter('end', $to)
            ->orderBy('t.providerTimeMs', 'ASC')->addOrderBy('t.id', 'ASC')->getQuery()->getResult();
    }

    public function getHistory(int $purchase): array
    {
        $entries = $this->em->createQueryBuilder()->select('t')->from(PaymentTransaction::class, 't')
            ->where('IDENTITY(t.purchase) = :purchase')->setParameter('purchase', $purchase)
            ->orderBy('t.id', 'DESC')->getQuery()->getResult();

        return array_map(static function (PaymentTransaction $entry): object {
            $row = (object) get_object_vars($entry);
            unset($row->purchase, $row->metadata);

            return $row;
        }, $entries);
    }
}

