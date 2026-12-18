<?php

declare(strict_types=1);

namespace App\Component\ReturnRequest;

final readonly class ReturnSubmission
{
    public function __construct(public object $request, public bool $created)
    {
    }
}

