<?php

declare(strict_types=1);

namespace App\Component\Payment;

use RuntimeException;
use stdClass;

final class PaymeError extends RuntimeException
{
    public function __construct(int $code, private readonly ?string $field = null)
    {
        parent::__construct('Payme error', $code);
    }

    public function describe(): object
    {
        $error = new stdClass();
        $error->code = $this->getCode();
        $error->data = $this->field;
        $error->message = new stdClass();
        [$error->message->en, $error->message->ru, $error->message->uz] = match ($error->code) {
            -32504 => ['Access denied', 'Доступ запрещён', 'Ruxsat yo‘q'],
            -31001 => ['Invalid amount', 'Неверная сумма', 'Summa noto‘g‘ri'],
            -31003 => ['Transaction not found', 'Транзакция не найдена', 'Tranzaksiya topilmadi'],
            -31007 => ['Cannot reverse shipment', 'Заказ отправлен', 'Buyurtma jo‘natilgan'],
            -31008 => ['Operation unavailable', 'Операция невозможна', 'Amal bajarilmaydi'],
            -31050 => ['Order unavailable', 'Заказ недоступен', 'Buyurtma mavjud emas'],
            -32601 => ['Unknown method', 'Метод не найден', 'Usul topilmadi'],
            default => ['Invalid request', 'Неверный запрос', 'So‘rov noto‘g‘ri'],
        };

        return $error;
    }
}

