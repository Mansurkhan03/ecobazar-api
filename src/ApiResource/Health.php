<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\Component\Shop\HealthProvider;

#[ApiResource(operations: [new Get(uriTemplate: '/health', provider: HealthProvider::class)], formats: ['json' => ['application/json']])]
final readonly class Health
{
    public function __construct(public string $status)
    {
    }
}

