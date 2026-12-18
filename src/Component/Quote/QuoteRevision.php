<?php

declare(strict_types=1);

namespace App\Component\Quote;

final readonly class QuoteRevision
{
    public string $code;
    public string $message;
    public string $detail;

    public function __construct(public object $quote)
    {
        $this->code = 'PRICE_CHANGED';
        $this->message = $this->detail = 'Checkout prices or options changed. Review the updated quote and confirm again.';
    }
}

