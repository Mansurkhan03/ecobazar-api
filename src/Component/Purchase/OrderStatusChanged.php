<?php

declare(strict_types=1);

namespace App\Component\Purchase;

final readonly class OrderStatusChanged
{
    public function __construct(
        public string $recipient,
        public string $number,
        public string $status,
        public string $trackingUrl,
        public ?string $carrier = null,
        public ?string $trackingNumber = null,
        public ?string $carrierUrl = null,
        public ?int $total = null,
        public ?string $currency = null,
        public ?string $payment = null,
        public ?int $deliveredAt = null,
    ) {
    }
}

