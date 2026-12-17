<?php

declare(strict_types=1);

namespace App\Component\Payment;

use App\Entity\Purchase;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('shop.payment_provider')]
interface PaymentProvider
{
    public function getCode(): string;
    public function isAvailable(string $currency, int $total): bool;
    public function getName(): string;
    public function initialize(Purchase $order): void;
    public function handleDelivery(Purchase $order): void;
}

