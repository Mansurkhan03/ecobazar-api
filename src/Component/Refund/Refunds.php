<?php

declare(strict_types=1);

namespace App\Component\Refund;

use App\Component\Purchase\OrderHistory;
use App\Component\Purchase\OrderStatusChanged;
use App\Component\Shop\Input;
use App\Component\Shop\Records;
use App\Component\Shop\Transactions;
use App\Entity\PaymentTransaction;
use App\Entity\Purchase;
use App\Entity\Refund;
use App\Entity\ReturnRequest;
use stdClass;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

use function get_object_vars;
use function hash;
use function in_array;
use function is_int;
use function json_encode;
use function time;

use const JSON_THROW_ON_ERROR;

final readonly class Refunds
{
    public function __construct(
        private Records $rows,
        private RefundFactory $factory,
        private RefundManager $manager,
        private Transactions $transactions,
        private OrderHistory $history,
    ) {
    }

    public function describe(Purchase $order, object $view, bool $admin): void
    {
        $view->paid = $order->collected > 0 && $order->paymentStatus === 'paid' ? $order->total : 0;
        $view->refunded = 0;
        $view->pendingRefund = 0;
        $view->refunds = [];

        foreach ($this->rows->list(Refund::class, 'purchase', $order) as $refund) {
            $view->refunds[] = $this->view($refund, $admin);

            if ($refund->status === 'completed') {
                $view->refunded += $refund->amount;
            } elseif ($refund->status === 'pending') {
                $view->pendingRefund += $refund->amount;
            }
        }

        $view->remainingRefundable = $view->paid - $view->refunded - $view->pendingRefund;
    }

    private function view(Refund $refund, bool $admin): object
    {
        $view = (object) get_object_vars($refund);
        unset($view->purchase, $view->paymentTransaction, $view->returnRequest, $view->requestKey, $view->fingerprint);
        $view->returnId = $refund->returnRequest?->id;

        if ($admin) {
            $view->paymentTransactionId = $refund->paymentTransaction?->id;
        } else {
            unset($view->createdBy, $view->providerRefundId);
        }

        return $view;
    }

    public function record(Purchase $order, object $input, string $key, int $admin): object
    {
        if ($order->status !== 'delivered' || $order->paymentStatus !== 'paid' || $order->collected <= 0) {
            throw new ConflictHttpException('A collected, delivered order is required.');
        }

        $fingerprint = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
        $totals = new stdClass();
        $this->describe($order, $totals, true);

        foreach ($this->rows->list(Refund::class, 'purchase', $order) as $existing) {
            if ($existing->requestKey === $key) {
                if ($existing->fingerprint !== $fingerprint) {
                    throw new ConflictHttpException('Refund request key already used.');
                }

                return $this->view($existing, true);
            }
        }

        if (!is_int($input->amount ?? null) || $input->amount <= 0 || $input->amount > $totals->remainingRefundable) {
            Input::reject('amount');
        }

        if (isset($input->currency) && $input->currency !== $order->currency) {
            Input::reject('currency');
        }

        $refund = $this->factory->create();
        $refund->purchase = $order;
        $refund->createdBy = $admin;
        $refund->createdAt = time();
        $refund->requestKey = $key;
        $refund->fingerprint = $fingerprint;
        $refund->amount = $input->amount;
        $refund->currency = $order->currency;
        $refund->reason = Input::text($input->reason ?? null, 'reason', 1000);
        $refund->provider = Input::text($input->provider ?? null, 'provider');
        $this->linkPayment($refund);

        if (isset($input->returnId)) {
            $entry = $this->rows->get(ReturnRequest::class, Input::number($input->returnId, 'returnId', 1));

            if ($entry->purchase->id !== $order->id || $entry->receivedAt === null) {
                Input::reject('returnId');
            }

            $refund->returnRequest = $entry;
        }

        return $this->save($refund, $input);
    }

    private function linkPayment(Refund $refund): void
    {
        $order = $refund->purchase;

        if ($order->payment === 'cash' && in_array($refund->provider, ['cod', 'manual'], true)) {
            return;
        }

        if ($order->payment === 'payme' && $refund->provider === 'payme') {
            foreach ($this->rows->list(PaymentTransaction::class, 'purchase', $order) as $entry) {
                if ($entry->provider === 'payme' && $entry->state === 2 && $entry->amount === $order->total && $entry->currency === $order->currency) {
                    $refund->paymentTransaction = $entry;

                    return;
                }
            }
        }

        Input::reject('provider');
    }

    public function resolve(Refund $refund, object $input): object
    {
        if ($refund->status !== 'pending' || !in_array($input->status ?? null, ['completed', 'failed'], true)) {
            throw new ConflictHttpException('Only pending refunds can be resolved.');
        }

        return $this->save($refund, $input);
    }

    private function save(Refund $refund, object $input): object
    {
        if (!in_array($input->status ?? null, ['pending', 'completed', 'failed'], true)) {
            Input::reject('status');
        }

        if (isset($input->providerRefundId)) {
            $reference = Input::text($input->providerRefundId, 'providerRefundId');

            foreach ($this->rows->list(Refund::class, 'providerRefundId', $reference) as $other) {
                if ($other->provider === $refund->provider && $other->id !== $refund->id) {
                    throw new ConflictHttpException('Refund reference already recorded.');
                }
            }

            $refund->providerRefundId = $reference;
        }

        $refund->status = $input->status;

        if ($refund->status === 'completed') {
            if ($refund->provider === 'payme' && $refund->providerRefundId === null) {
                Input::reject('providerRefundId');
            }

            $refund->completedAt = time();
        }

        $this->manager->save($refund, true);
        $order = $refund->purchase;
        $status = "refund recorded ($refund->status, $refund->amount $refund->currency minor units)";
        $this->transactions->afterCommit(new OrderStatusChanged($order->customerEmail, $order->reference, $status, $this->history->getTrackingUrl($order)));

        return $this->view($refund, true);
    }
}

