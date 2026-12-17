<?php

declare(strict_types=1);

namespace App\Component\Doctrine;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Pdo\Mysql;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class MySqlTlsMiddleware implements Middleware
{
    public function __construct(
        #[Autowire('%env(default::MYSQL_SSL_CA)%')]
        private ?string $caFile,
    ) {
    }

    public function wrap(Driver $driver): Driver
    {
        if ($this->caFile === null || $this->caFile === '') {
            return $driver;
        }

        return new class ($driver, $this->caFile) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly string $caFile)
            {
                parent::__construct($driver);
            }

            public function connect(#[SensitiveParameter] array $params): Driver\Connection
            {
                if (($params['driver'] ?? null) === 'pdo_mysql') {
                    $params['driverOptions'][Mysql::ATTR_SSL_CA] = $this->caFile;
                    $params['driverOptions'][Mysql::ATTR_SSL_VERIFY_SERVER_CERT] = true;
                }

                return parent::connect($params);
            }
        };
    }
}
