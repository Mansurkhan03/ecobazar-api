<?php

declare(strict_types=1);

namespace App\Component\Shop;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function get_object_vars;
use function in_array;
use function is_bool;
use function is_int;
use function is_object;
use function is_string;
use function json_decode;
use function mb_strlen;
use function trim;

final class Input
{
    public static function read(Request $request, string ...$fields): object
    {
        $value = json_decode($request->getContent());

        if (!is_object($value)) {
            throw new HttpException(400, 'Expected a JSON object.');
        }

        foreach (get_object_vars($value) as $key => $unused) {
            if (!in_array($key, $fields, true)) {
                self::reject($key);
            }
        }

        return $value;
    }

    public static function text(mixed $value, string $field, int $limit = 255): string
    {
        if (!is_string($value) || trim($value) === '' || mb_strlen($value) > $limit) {
            self::reject($field);
        }

        return trim($value);
    }

    public static function number(mixed $value, string $field, int $minimum = 0, int $maximum = 1000000000): int
    {
        if (!is_int($value) || $value < $minimum || $value > $maximum) {
            self::reject($field);
        }

        return $value;
    }

    public static function flag(mixed $value, string $field): bool
    {
        if (!is_bool($value)) {
            self::reject($field);
        }

        return $value;
    }

    public static function reject(string $field): never
    {
        throw new InvalidField($field);
    }
}

