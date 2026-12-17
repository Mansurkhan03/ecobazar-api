<?php

declare(strict_types=1);

namespace App\Component\Payment;

use App\Entity\Purchase;

use function time;

final class CashOnDelivery implements PaymentProvider
{
    public function getCode(): string
    {
        return 'cash';
    }

    public function isAvailable(string $currency, int $total): bool
    {
        return true;
    }

    public function getName(): string
    {
        return 'Cash on delivery';
    }

    public function initialize(Purchase $order): void
    {
        $order->paymentStatus = 'pending';
    }

    public function handleDelivery(Purchase $order): void
    {
        $order->paymentStatus = 'paid';
        $order->collected = time();
    }
}

