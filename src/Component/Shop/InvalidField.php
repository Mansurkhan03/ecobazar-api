<?php

declare(strict_types=1);

namespace App\Component\Shop;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class InvalidField extends HttpException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct(422, 'Invalid value for ' . $field . '.');
    }
}

