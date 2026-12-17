<?php

declare(strict_types=1);

namespace App\Component\PaymentTransaction;

use App\Entity\PaymentTransaction;

final class PaymentTransactionFactory
{
    public function create(): PaymentTransaction
    {
        return new PaymentTransaction();
    }
}

