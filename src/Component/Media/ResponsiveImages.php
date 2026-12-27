<?php

declare(strict_types=1);

namespace App\Component\Media;

use GdImage;
use RuntimeException;
use Throwable;

use function array_map;
use function filesize;
use function function_exists;
use function imagealphablending;
use function imageavif;
use function imagecopyresampled;
use function imagecreatetruecolor;
use function imagesavealpha;
use function imagesx;
use function imagesy;
use function imagewebp;
use function implode;
use function is_file;
use function max;
use function round;
use function unlink;

final class ResponsiveImages
{
    private const WIDTHS = [192,384,768,1280];

    public static function paths(string $original): iterable
    {
        foreach (self::WIDTHS as $width) {
            foreach (['webp','avif'] as $format) {
                yield "$original.$width.$format";
            }
        }
    }

    public static function write(GdImage $pixels, string $original): void
    {
        try {
            self::check(imagewebp($pixels, $original, 88), $original);

            foreach (self::WIDTHS as $width) {
                if ($width > imagesx($pixels)) {
                    break;
                }
                $height = max(1, (int)round(imagesy($pixels) * $width / imagesx($pixels)));
                $small = imagecreatetruecolor($width, $height);
                imagealphablending($small, false);
                imagesavealpha($small, true);
                imagecopyresampled($small, $pixels, 0, 0, 0, 0, $width, $height, imagesx($pixels), imagesy($pixels));
                $path = "$original.$width.webp";
                self::check(imagewebp($small, $path, 82), $path);

                if (function_exists('imageavif')) {
                    $path = "$original.$width.avif";
                    self::check(imageavif($small, $path, 62, 7), $path);
                }
            }
        } catch (Throwable $error) {
            foreach ([$original,...self::paths($original)] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            throw $error;
        }
    }

    private static function check(bool $encoded, string $path): void
    {
        if (!$encoded || !is_file($path) || !filesize($path)) {
            throw new RuntimeException('Unable to store image.');
        }
    }

    public static function sources(string $original, string $url): array
    {
        $sets = [];

        foreach (self::WIDTHS as $width) {
            foreach (['avif','webp'] as $format) {
                if (is_file("$original.$width.$format")) {
                    $sets[$format][] = "$url.$width.$format ".$width.'w';
                }
            }
        }
        return array_map(static fn ($entries) => implode(', ', $entries), $sets);
    }
}
