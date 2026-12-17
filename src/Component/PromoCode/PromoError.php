<?php

declare(strict_types=1);

namespace App\Component\PromoCode;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class PromoError extends HttpException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct(422, $message);
    }
}

