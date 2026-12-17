<?php

declare(strict_types=1);

namespace App\Component\ReturnRequest;

use App\Component\ProductVariant\Inventory;
use App\Component\Purchase\OrderHistory;
use App\Component\Purchase\OrderStatusChanged;
use App\Component\Shop\Input;
use App\Component\Shop\Records;
use App\Component\Shop\Transactions;
use App\Entity\Purchase;
use App\Entity\ReturnRequest;
use Doctrine\ORM\EntityManagerInterface;
use stdClass;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

use function array_column;
use function array_map;
use function count;
use function get_object_vars;
use function in_array;
use function is_array;
use function json_decode;
use function json_encode;
use function max;
use function min;
use function time;

use const JSON_THROW_ON_ERROR;

final readonly class Returns
{
    public function __construct(
        private Inventory $inventory,
        private Records $rows,
        private ReturnRequestFactory $factory,
        private ReturnRequestManager $manager,
        private EntityManagerInterface $em,
        private Transactions $transactions,
        private OrderHistory $history,
    ) {
    }

    public function getPage(string $status, string $q, int $page, int $limit): object
    {
        $query = $this->em->createQueryBuilder()->from(ReturnRequest::class, 'r')->join('r.purchase', 'p');

        if ($status !== '') {
            $query->andWhere('r.status = :status')->setParameter('status', $status);
        }

        if ($q !== '') {
            $query->andWhere('p.reference LIKE :q')->setParameter('q', '%' . $q . '%');
        }

        $limit = min(100, max(1, $limit));
        $view = new stdClass();
        $view->total = (int) $query->select('COUNT(r.id)')->getQuery()->getSingleScalarResult();
        $entries = $query->select('r', 'p')->orderBy('r.id', 'DESC')->setFirstResult(max(0, $page - 1) * $limit)
            ->setMaxResults($limit)->getQuery()->getResult();
        $view->items = array_map(fn (ReturnRequest $r): object => $this->view($r, true), $entries);

        return $view;
    }

    public function view(ReturnRequest $entry, bool $admin): object
    {
        $view = (object) get_object_vars($entry);
        unset($view->purchase, $view->itemsJson);
        $view->orderId = $entry->purchase->id;
        $view->number = $entry->purchase->reference;
        $view->items = json_decode($entry->itemsJson);

        if (!$admin) {
            unset($view->inspectionNotes);
        }

        return $view;
    }

    public function describe(Purchase $order, object $view, bool $admin): void
    {
        $view->returns = [];

        foreach ($view->items as $item) {
            $item->returnableQuantity = $order->status === 'delivered' ? $item->quantity : 0;
        }

        foreach ($this->rows->list(ReturnRequest::class, 'purchase', $order) as $entry) {
            $request = $this->view($entry, $admin);
            $view->returns[] = $request;

            if ($request->status !== 'rejected') {
                foreach ($request->items as $line) {
                    $this->findLine($view->items, $line->orderItem)->returnableQuantity -= $line->quantity;
                }
            }
        }
    }

    private function findLine(array $items, mixed $id): object
    {
        foreach ($items as $line) {
            if ($id !== null && ($line->orderItem ?? $line->id) === $id) {
                return $line;
            }
        }

        Input::reject('orderItem');
    }

    public function submit(Purchase $order, object $input): object
    {
        if ($order->status !== 'delivered') {
            throw new ConflictHttpException('Only delivered orders can be returned.');
        }

        if (!is_array($input->items ?? null) || $input->items === []) {
            Input::reject('items');
        }

        $view = new stdClass();
        $view->items = json_decode($order->itemsJson);
        $this->describe($order, $view, false);
        $lines = [];

        foreach ($input->items as $item) {
            $source = $this->findLine($view->items, $item->orderItem ?? null);
            $line = new stdClass();
            $line->orderItem = $source->orderItem ?? $source->id;
            $line->productId = $source->id;
            $line->variantId = $source->variantId ?? null;
            $line->variantLabel = $source->variantLabel ?? null;
            $line->sku = $source->sku ?? null;
            $line->name = $source->name;
            $line->quantity = Input::number($item->quantity ?? null, 'quantity', 1);
            $line->reason = Input::text($item->reason ?? null, 'reason', 1000);
            $line->conditionStatus = 'pending_inspection';
            $line->restockedAt = null;

            if ($line->quantity > $source->returnableQuantity || in_array($line->orderItem, array_column($lines, 'orderItem'), true)) {
                Input::reject('quantity');
            }

            $lines[] = $line;
        }

        $entry = $this->factory->create();
        $entry->purchase = $order;
        $entry->requestedAt = time();
        $entry->status = 'requested';
        $entry->customerNotes = isset($input->customerNotes) ? Input::text($input->customerNotes, 'customerNotes', 2000) : null;
        $entry->itemsJson = json_encode($lines, JSON_THROW_ON_ERROR);
        $this->save($entry);

        return $this->view($entry, false);
    }

    public function transition(ReturnRequest $entry, object $input): object
    {
        $action = $input->transition ?? null;

        if ($action === 'receive' && $entry->receivedAt !== null) {
            return $this->view($entry, true);
        }

        $entry->status = match ([$entry->status, $action]) {
            ['requested', 'approve'] => 'approved',
            ['requested', 'reject'] => 'rejected',
            ['approved', 'receive'] => 'received',
            ['received', 'complete'] => 'completed',
            default => throw new ConflictHttpException('Return state changed. Refresh the order.'),
        };
        $field = $entry->status . 'At';
        $entry->$field = time();

        if (isset($input->inspectionNotes)) {
            $entry->inspectionNotes = Input::text($input->inspectionNotes, 'inspectionNotes', 2000);
        }

        if ($action === 'receive') {
            $this->inspect($entry, $input->items ?? null);
        }

        $this->save($entry);

        return $this->view($entry, true);
    }

    private function inspect(ReturnRequest $entry, mixed $items): void
    {
        $lines = json_decode($entry->itemsJson);

        if (!is_array($items) || count($items) !== count($lines)) {
            Input::reject('items');
        }

        foreach ($items as $item) {
            $line = $this->findLine($lines, $item->orderItem ?? null);

            if ($line->conditionStatus !== 'pending_inspection' || !in_array($item->conditionStatus ?? null, ['resellable', 'damaged'], true)) {
                Input::reject('conditionStatus');
            }

            $line->conditionStatus = $item->conditionStatus;
        }

        foreach ($lines as $line) {
            if ($line->conditionStatus === 'resellable' && $line->restockedAt === null) {
                $variant = $this->inventory->resolve($line->productId ?? $line->orderItem, $line->variantId ?? null);
                $this->inventory->move($variant, $line->quantity, 'return_restock', 'return_request', $entry->id);
                $line->restockedAt = $entry->receivedAt;
            }
        }

        $entry->itemsJson = json_encode($lines, JSON_THROW_ON_ERROR);
    }

    private function save(ReturnRequest $entry): void
    {
        $this->manager->save($entry, true);
        $order = $entry->purchase;
        $this->transactions->afterCommit(new OrderStatusChanged($order->customerEmail, $order->reference, 'return ' . $entry->status, $this->history->getTrackingUrl($order)));
    }
}

