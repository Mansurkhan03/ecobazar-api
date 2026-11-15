<?php

declare(strict_types=1);

namespace App\Component\Media;

use App\Component\Core\ParameterGetter;
use App\Component\Shop\Input;
use App\Component\Shop\Records;
use App\Entity\Media;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

use function bin2hex;
use function file_get_contents;
use function getimagesize;
use function imagecreatefromstring;
use function imagewebp;
use function in_array;
use function random_bytes;
use function time;

final readonly class Uploads
{
    public function __construct(private ParameterGetter $params, private Records $rows)
    {
    }

    public function store(?UploadedFile $file): Media
    {
        if ($file === null || !$file->isValid() || $file->getSize() > 5000000) {
            Input::reject('file');
        }

        $info = @getimagesize($file->getPathname());

        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 10000000) {
            Input::reject('file');
        }

        $pixels = @imagecreatefromstring(file_get_contents($file->getPathname()));

        if ($pixels === false) {
            Input::reject('file');
        }

        $media = $this->rows->createMedia();
        $media->filename = bin2hex(random_bytes(16)) . '.webp';
        $media->created = time();

        if (!imagewebp($pixels, $this->params->getString('shop.media') . '/' . $media->filename, 88)) {
            throw new RuntimeException('Unable to store image.');
        }

        $this->rows->save($media);
        return $media;
    }
}

