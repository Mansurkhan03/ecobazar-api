<?php

declare(strict_types=1);

namespace App\Component\Purchase;

use App\Component\Shop\Input;
use App\Entity\Purchase;

use function filter_var;
use function in_array;
use function parse_url;
use function preg_match;
use function property_exists;
use function strtolower;
use function time;

use const FILTER_VALIDATE_URL;

final class Shipment
{
    public static function update(Purchase $order, object $input): void
    {
        foreach (['carrier', 'trackingNumber', 'trackingUrl'] as $field) {
            if (!property_exists($input, $field)) {
                continue;
            }

            $value = $input->$field === null ? null : Input::text($input->$field, $field, $field === 'trackingUrl' ? 2048 : 255);

            if ($value !== null && (preg_match('/[\x00-\x1f\x7f]/', $value) === 1 || ($field === 'trackingUrl' && !self::isValid($value)))) {
                Input::reject($field);
            }

            $order->$field = $value;
        }

        if ($input->transition === 'ship') {
            $order->shippedAt = time();
        }
    }

    private static function isValid(string $url): bool
    {
        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && isset($parts['host']) && !isset($parts['user'])
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true);
    }
}

