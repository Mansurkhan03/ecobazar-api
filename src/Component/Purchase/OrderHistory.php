<?php

declare(strict_types=1);

namespace App\Component\Purchase;

use App\Component\Core\ParameterGetter;
use App\Component\Shop\Input;
use App\Entity\Purchase;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use stdClass;

use function array_column;
use function array_map;
use function array_sum;
use function gmdate;
use function json_decode;
use function rtrim;

final readonly class OrderHistory
{
    public function __construct(private EntityManagerInterface $em, private ParameterGetter $parameters)
    {
    }

    public function getTrackingUrl(Purchase $order): string
    {
        return rtrim($this->parameters->getString('shop.frontend'), '/') . '/orders/' . $order->id;
    }

    public function findCheckoutAttempt(int $owner, int $quoteId, string $key): ?Purchase
    {
        $orders = $this->em->getRepository(Purchase::class);

        // A key bound to another quote takes precedence over a quote replay.
        return $orders->findOneBy(['owner' => $owner, 'requestKey' => $key])
            ?? $orders->findOneBy(['owner' => $owner, 'quoteId' => $quoteId]);
    }

    public function listOrders(User $user, int $page, int $limit): object
    {
        Input::number($page, 'page', 1);

        if ($limit < 1 || $limit > 100) {
            Input::reject('limit');
        }

        $query = $this->em->createQueryBuilder()->from(Purchase::class, 'p')
            ->where('p.owner = :owner')->setParameter('owner', $user->getId());
        $result = new stdClass();
        $result->page = $page;
        $result->limit = $limit;
        $result->total = (int) $query->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();
        $orders = $query->select('p')->orderBy('p.placed', 'DESC')->addOrderBy('p.id', 'DESC')
            ->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();
        $result->items = array_map($this->summarize(...), $orders);

        return $result;
    }

    private function summarizeLine(object $line): object
    {
        $summary = new stdClass();
        $summary->name = $line->name;
        $summary->quantity = $line->quantity;
        $summary->variantLabel = $line->variantLabel ?? null;

        return $summary;
    }

    private function summarize(Purchase $order): object
    {
        $item = new stdClass();
        $item->id = $order->id;
        $item->number = $order->reference;
        $item->status = $order->status;
        $item->payment = $order->payment;
        $item->paymentStatus = $order->paymentStatus;
        $item->total = $order->total;
        $item->promoCode = $order->promoCode;
        $item->discountAmount = $order->discountAmount;
        $item->subtotalBeforeDiscount = $order->subtotalBeforeDiscount;
        $item->currency = $order->currency;
        $item->items = array_map($this->summarizeLine(...), json_decode($order->itemsJson));
        $item->itemsCount = array_sum(array_column($item->items, 'quantity'));
        $item->createdAt = gmdate('c', $order->placed);
        $item->orderUrl = $this->getTrackingUrl($order);
        $item->trackingUrl = $order->trackingUrl ?? $item->orderUrl;
        $item->carrier = $order->carrier;
        $item->trackingNumber = $order->trackingNumber;
        $item->shippedAt = $order->shippedAt;

        return $item;
    }
}

