<?php

declare(strict_types=1);

namespace App\Component\Shop;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Health;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/** @implements ProviderInterface<Health> */
final readonly class HealthProvider implements ProviderInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Health
    {
        if ((int) $this->connection->fetchOne('SELECT id FROM shop_write_lock WHERE id = 1') !== 1) {
            throw new ServiceUnavailableHttpException();
        }

        return new Health('ok');
    }
}

