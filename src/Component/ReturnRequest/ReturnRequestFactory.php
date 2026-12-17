<?php

declare(strict_types=1);

namespace App\Component\ReturnRequest;

use App\Entity\ReturnRequest;

final class ReturnRequestFactory
{
    public function create(): ReturnRequest
    {
        return new ReturnRequest();
    }
}

