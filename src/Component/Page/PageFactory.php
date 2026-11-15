<?php

declare(strict_types=1);

namespace App\Component\Page;

use App\Entity\Page;

final class PageFactory
{
    public function create(): Page
    {
        return new Page();
    }
}

