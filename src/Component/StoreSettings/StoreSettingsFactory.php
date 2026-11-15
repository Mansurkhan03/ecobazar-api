<?php

declare(strict_types=1);

namespace App\Component\StoreSettings;

use App\Entity\StoreSettings;

final class StoreSettingsFactory
{
    public function create(): StoreSettings
    {
        return new StoreSettings();
    }
}

