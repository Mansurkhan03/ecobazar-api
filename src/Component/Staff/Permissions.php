<?php

declare(strict_types=1);

namespace App\Component\Staff;

use App\Entity\User;
use stdClass;

use function in_array;

final class Permissions
{
    public const ROLES = ['ROLE_ADMIN','ROLE_CATALOG_MANAGER','ROLE_ORDER_MANAGER','ROLE_FINANCE_MANAGER'];

    public static function getFlags(User $user): object
    {
        $roles = $user->getRoles();
        $flags = new stdClass();
        $flags->administration = $flags->staff = in_array('ROLE_ADMIN', $roles, true);
        $flags->catalog = $flags->staff || in_array('ROLE_CATALOG_MANAGER', $roles, true);
        $flags->fulfillment = $flags->customers = $flags->staff || in_array('ROLE_ORDER_MANAGER', $roles, true);
        $flags->payments = $flags->refunds = $flags->audit = $flags->staff || in_array('ROLE_FINANCE_MANAGER', $roles, true);
        $flags->orders = $flags->fulfillment || $flags->payments;
        $flags->promos = $flags->catalog || $flags->payments;
        return $flags;
    }
}
