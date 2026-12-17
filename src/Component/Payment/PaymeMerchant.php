<?php

declare(strict_types=1);

namespace App\Component\Payment;

use App\Component\PaymentTransaction\Ledger;
use App\Component\Shop\Orders;
use App\Component\Shop\Records;
use App\Entity\PaymentTransaction;
use App\Entity\Purchase;
use stdClass;

use function in_array;
use function intdiv;
use function is_int;
use function is_string;
use function json_decode;
use function preg_match;
use function property_exists;

final readonly class PaymeMerchant
{
    public function __construct(private Ledger $ledger, private Orders $orders, private Records $rows)
    {
    }

    public function execute(string $method, object $params): object
    {
        if (property_exists($params, 'currency') && $params->currency !== 'UZS') {
            throw new PaymeError(-31050, 'order_id');
        }

        return match ($method) {
            'CheckPerformTransaction' => $this->check($params),
            'CreateTransaction' => $this->create($params),
            'PerformTransaction' => $this->perform($this->requireEntry($params)),
            'CancelTransaction' => $this->cancel($this->requireEntry($params), $params->reason ?? null),
            'CheckTransaction' => $this->describe($this->requireEntry($params)),
            'GetStatement' => $this->getStatement($params),
            default => throw new PaymeError(-32601, $method),
        };
    }

    private function getOrder(object $params): Purchase
    {
        $id = $params->account->order_id ?? null;

        if ((!is_int($id) && !is_string($id)) || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) !== 1) {
            throw new PaymeError(-31050, 'order_id');
        }

        $order = $this->rows->find(Purchase::class, (int) $id);

        if ($order === null || $order->payment !== 'payme' || $order->currency !== 'UZS') {
            throw new PaymeError(-31050, 'order_id');
        }

        if (($params->amount ?? null) !== $order->total || $order->total <= 0) {
            throw new PaymeError(-31001);
        }

        return $order;
    }

    private function assertPayable(Purchase $order): void
    {
        if ($order->paymentStatus !== 'pending' || $order->status !== 'placed') {
            throw new PaymeError(-31050, 'order_id');
        }

        $active = $this->ledger->getActive($order);

        if ($active !== null && !$this->hasTimedOut($active)) {
            throw new PaymeError(-31008);
        }
    }

    private function check(object $params): object
    {
        $this->assertPayable($this->getOrder($params));
        $result = new stdClass();
        $result->allow = true;

        return $result;
    }

    private function findEntry(object $params): ?PaymentTransaction
    {
        if (!is_string($params->id ?? null) || preg_match('/^[A-Za-z0-9]{24}$/D', $params->id) !== 1) {
            throw new PaymeError(-32600, 'id');
        }

        return $this->ledger->find($params->id);
    }

    private function requireEntry(object $params): PaymentTransaction
    {
        $entry = $this->findEntry($params) ?? throw new PaymeError(-31003);

        if ($entry->currency !== 'UZS' || $entry->purchase->currency !== 'UZS' || $entry->purchase->payment !== 'payme') {
            throw new PaymeError(-31050, 'order_id');
        }

        if ($entry->amount !== $entry->purchase->total || (property_exists($params, 'amount') && $params->amount !== $entry->amount)) {
            throw new PaymeError(-31001);
        }

        $this->hasTimedOut($entry);

        return $entry;
    }

    private function create(object $params): object
    {
        $order = $this->getOrder($params);
        $entry = $this->findEntry($params);

        if (!is_int($params->time ?? null) || $params->time < 1000000000000 || $params->time > $this->ledger->getTimeMs() + 300000) {
            throw new PaymeError(-32600, 'time');
        }

        if ($entry !== null) {
            if ($entry->purchase->id !== $order->id || $entry->providerTimeMs !== $params->time || $entry->amount !== $params->amount || $this->hasTimedOut($entry) || $entry->state < 0) {
                throw new PaymeError(-31008);
            }
        } else {
            $this->assertPayable($order);

            if ($params->time <= $this->ledger->getTimeMs() - 43200000) {
                throw new PaymeError(-31008);
            }

            $entry = $this->ledger->create($order, $params);
        }

        $result = $this->identify($entry);
        $result->create_time = $entry->createTimeMs;

        return $result;
    }

    private function perform(PaymentTransaction $entry): object
    {
        $order = $entry->purchase;

        if ($entry->state === 1 && $order->status === 'placed' && $order->paymentStatus === 'pending') {
            $entry->performTimeMs = $this->ledger->getTimeMs();
            $entry->state = 2;
            $this->orders->confirmPayment($order, intdiv($entry->performTimeMs, 1000));
        }

        if ($entry->state !== 2) {
            throw new PaymeError(-31008);
        }

        $result = $this->identify($entry);
        $result->perform_time = $entry->performTimeMs;

        return $result;
    }

    private function cancel(PaymentTransaction $entry, mixed $reason): object
    {
        if (!in_array($reason, [1, 2, 3, 4, 5, 10], true)) {
            throw new PaymeError(-32600, 'reason');
        }

        if ($entry->state === 2) {
            if (!in_array($entry->purchase->status, ['placed', 'packing'], true)) {
                throw new PaymeError(-31007);
            }

            $this->orders->cancel($entry->purchase, true);
        }

        if ($entry->state > 0) {
            $entry->state = -$entry->state;
            $entry->reason = $reason;
            $entry->cancelTimeMs = $this->ledger->getTimeMs();
        }

        $result = $this->identify($entry);
        $result->cancel_time = $entry->cancelTimeMs;

        return $result;
    }

    private function hasTimedOut(PaymentTransaction $entry): bool
    {
        if ($entry->state === 1 && $entry->providerTimeMs <= $this->ledger->getTimeMs() - 43200000) {
            $this->cancel($entry, 4);

            return true;
        }

        return false;
    }

    private function identify(PaymentTransaction $entry): object
    {
        $result = new stdClass();
        $result->transaction = (string) $entry->id;
        $result->state = $entry->state;

        return $result;
    }

    private function describe(PaymentTransaction $entry): object
    {
        $result = $this->identify($entry);
        $result->create_time = $entry->createTimeMs;
        $result->perform_time = $entry->performTimeMs;
        $result->cancel_time = $entry->cancelTimeMs;
        $result->reason = $entry->reason;

        return $result;
    }

    private function getStatement(object $params): object
    {
        if (!is_int($params->from ?? null) || !is_int($params->to ?? null) || $params->from < 0 || $params->from > $params->to) {
            throw new PaymeError(-32600, 'from');
        }

        $result = new stdClass();
        $result->transactions = [];

        foreach ($this->ledger->listRange($params->from, $params->to) as $entry) {
            $this->hasTimedOut($entry);
            $item = $this->describe($entry);
            $item->id = $entry->providerTransactionId;
            $item->time = $entry->providerTimeMs;
            $item->amount = $entry->amount;
            $item->account = json_decode($entry->metadata);
            $item->receivers = null;
            $result->transactions[] = $item;
        }

        return $result;
    }
}

