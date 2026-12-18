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
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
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
        private ManagerRegistry $registry,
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
        unset($view->purchase, $view->paymentTransaction, $view->returnRequest, $view->requestKey, $view->idempotencyKey, $view->fingerprint);
        $view->returnId = $refund->returnRequest?->id;

        if ($admin) {
            $view->paymentTransactionId = $refund->paymentTransaction?->id;
        } else {
            unset($view->createdBy, $view->providerRefundId);
        }

        return $view;
    }

    public function record(Purchase $order, object $input, string $key, int $admin): RefundSubmission
    {
        $details = $this->normalize($order, $input);
        $existing = $this->findByKey($order->id, $key);

        if ($existing !== null) {
            return $this->replay($existing, $order->id, $details, $input);
        }

        $this->checkBalance($order, $details);
        $refund = $this->createRefund($order, $details, $key, $admin);

        try {
            return new RefundSubmission($this->save($refund, $details), true);
        } catch (UniqueConstraintViolationException $exception) {
            $this->transactions->abortWrite();
            $this->registry->resetManager();
            $winner = $this->findByKey($order->id, $key) ?? throw $exception;

            return $this->replay($winner, $order->id, $details, $input);
        }
    }

    private function normalize(Purchase $order, object $input): object
    {
        if (!is_int($input->amount ?? null) || $input->amount <= 0) {
            Input::reject('amount');
        }

        $details = new stdClass();
        $details->amount = $input->amount;
        $details->currency = $input->currency ?? $order->currency;
        $details->provider = Input::text($input->provider ?? null, 'provider');
        $details->reason = Input::text($input->reason ?? null, 'reason', 1000);
        $details->status = Input::text($input->status ?? null, 'status');
        $details->returnId = isset($input->returnId) ? Input::number($input->returnId, 'returnId', 1) : null;
        $details->providerRefundId = isset($input->providerRefundId) ? Input::text($input->providerRefundId, 'providerRefundId') : null;

        return $details;
    }

    private function findByKey(int $orderId, string $key): ?Refund
    {
        $repository = $this->registry->getRepository(Refund::class);
        $existing = $repository->findOneBy(['idempotencyKey' => $key]);

        if ($existing === null || $existing->purchase->id === $orderId) {
            return $existing;
        }

        return $repository->findOneBy(['purchase' => $orderId, 'requestKey' => $key, 'idempotencyKey' => null]) ?? $existing;
    }

    private function fingerprint(object $input): string
    {
        return hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
    }

    private function replay(Refund $refund, int $orderId, object $details, object $original): RefundSubmission
    {
        if ($refund->purchase->id !== $orderId || ($refund->fingerprint !== $this->fingerprint($details)
            && $refund->fingerprint !== $this->fingerprint($original))) {
            throw new ConflictHttpException('This Idempotency-Key was already used for a different refund.');
        }

        $view = $this->view($refund, true);
        $view->status = $details->status;
        $view->providerRefundId = $details->providerRefundId;
        $view->completedAt = $details->status === 'completed' ? $refund->completedAt : null;

        return new RefundSubmission($view, false);
    }

    private function checkBalance(Purchase $order, object $details): void
    {
        if ($order->status !== 'delivered' || $order->paymentStatus !== 'paid' || $order->collected <= 0) {
            throw new ConflictHttpException('A collected, delivered order is required.');
        }

        if ($details->currency !== $order->currency) {
            Input::reject('currency');
        }

        $totals = new stdClass();
        $this->describe($order, $totals, true);

        foreach ($totals->refunds as $existing) {
            if ($existing->status === 'failed') {
                continue;
            }

            if ($details->returnId !== null && $existing->returnId === $details->returnId) {
                throw new ConflictHttpException('This return already has a pending or completed refund.');
            }

            if ($this->isDuplicatePayment($existing, $details)) {
                throw new ConflictHttpException('This refund is already recorded. Provide a distinct reference for a separate payment.');
            }
        }

        if ($details->amount > $totals->remainingRefundable) {
            throw new ConflictHttpException('Refund exceeds the remaining paid balance. Refresh the order.');
        }
    }

    private function isDuplicatePayment(object $existing, object $details): bool
    {
        return $details->returnId === null && $existing->returnId === null
            && $details->providerRefundId === null && $existing->providerRefundId === null
            && in_array($details->provider, ['cod', 'manual'], true)
            && $existing->provider === $details->provider && $existing->amount === $details->amount
            && $existing->reason === $details->reason;
    }

    private function createRefund(Purchase $order, object $details, string $key, int $admin): Refund
    {
        $refund = $this->factory->create();
        $refund->purchase = $order;
        $refund->createdBy = $admin;
        $refund->createdAt = time();
        $refund->requestKey = $refund->idempotencyKey = $key;
        $refund->fingerprint = $this->fingerprint($details);
        $refund->amount = $details->amount;
        $refund->currency = $order->currency;
        $refund->reason = $details->reason;
        $refund->provider = $details->provider;
        $this->linkPayment($refund);

        if ($details->returnId !== null) {
            $entry = $this->rows->get(ReturnRequest::class, $details->returnId);

            if ($entry->purchase->id !== $order->id || $entry->receivedAt === null) {
                Input::reject('returnId');
            }

            $refund->returnRequest = $entry;
        }

        return $refund;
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

