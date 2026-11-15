<?php

declare(strict_types=1);

namespace App\Component\Media;

use App\Entity\Media;

final class MediaFactory
{
    public function create(): Media
    {
        return new Media();
    }
}

