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
    ) {
    }
}

