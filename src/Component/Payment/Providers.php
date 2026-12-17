<?php

declare(strict_types=1);

namespace App\Component\Payment;

use App\Component\Shop\Input;
use stdClass;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

use function in_array;

final readonly class Providers
{
    public function __construct(#[AutowireIterator('shop.payment_provider')] private iterable $providers)
    {
    }

    public function list(string $currency, int $total, ?array $enabled = null): array
    {
        $options = [];

        foreach ($this->providers as $provider) {
            if ($provider->isAvailable($currency, $total) && ($enabled === null || in_array($provider->getCode(), $enabled, true))) {
                $option = new stdClass();
                $option->id = $provider->getCode();
                $option->name = $provider->getName();
                $options[] = $option;
            }
        }

        return $options;
    }

    public function get(string $code): PaymentProvider
    {
        foreach ($this->providers as $provider) {
            if ($provider->getCode() === $code) {
                return $provider;
            }
        }

        Input::reject('paymentMethods');
    }
}

