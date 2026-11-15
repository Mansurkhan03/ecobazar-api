<?php

declare(strict_types=1);

namespace App\Component\Address;

use App\Entity\Address;

final class AddressFactory
{
    public function create(): Address
    {
        return new Address();
    }
}

