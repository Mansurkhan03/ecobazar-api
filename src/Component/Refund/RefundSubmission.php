<?php

declare(strict_types=1);

namespace App\Component\Refund;

final readonly class RefundSubmission
{
    public function __construct(public object $refund, public bool $created)
    {
    }
}

