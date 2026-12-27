<?php

declare(strict_types=1);

namespace App\Component\Shop;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

use function is_object;
use function is_string;
use function json_decode;
use function str_starts_with;

/** Translate only human-readable errors. Keep codes, paths and revised quotes intact. */
final class ErrorLanguage
{
    private const MESSAGES = [
        'Reorder changed. Review the items again.' => ['Ma’lumotlar o‘zgardi. Mahsulotlarni qayta tekshiring.', 'Данные изменились. Проверьте товары ещё раз.'],
        'Invalid email or password.' => ['Email yoki parol noto‘g‘ri.', 'Неверная почта или пароль.'],
        'Expected a JSON object.' => ['JSON obyekti kutilgan.', 'Ожидался объект JSON.'],
        'Internal server error.' => ['Serverda ichki xato.', 'Внутренняя ошибка сервера.'],
        'Access denied' => ['Ruxsat yo‘q', 'Нет доступа'],
        'Access Denied.' => ['Ruxsat yo‘q.', 'Нет доступа.'],
        'JWT Token not found' => ['Tizimga kiring.', 'Войдите в систему.'],
        'Invalid JWT Token' => ['Qayta kiring.', 'Войдите снова.'],
        'Expired JWT Token' => ['Seans tugadi. Qayta kiring.', 'Сеанс истёк. Войдите снова.'],
        'This record already exists.' => ['Bu yozuv mavjud.', 'Такая запись уже есть.'],
        'Record unavailable.' => ['Yozuv topilmadi.', 'Запись недоступна.'],
        'Product unavailable.' => ['Mahsulot mavjud emas.', 'Товар недоступен.'],
        'Products still use this category.' => ['Bu toifada mahsulotlar bor.', 'В этой категории есть товары.'],
        'Deletion is unavailable.' => ['O‘chirish imkonsiz.', 'Удаление недоступно.'],
        'Your cart is empty.' => ['Savatingiz bo‘sh.', 'Ваша корзина пуста.'],
        'Cart availability changed. Update your cart.' => ['Qoldiq o‘zgardi. Savatni yangilang.', 'Остатки изменились. Обновите корзину.'],
        'Cart quantity changed. Refresh the cart before editing this item.' => ['Miqdor o‘zgardi. Avval savatni yangilang.', 'Количество изменилось. Обновите корзину перед изменением.'],
        'Cart subtotal exceeds the supported maximum.' => ['Savat summasi limitdan oshdi.', 'Сумма корзины превышает лимит.'],
        'Order total exceeds the supported maximum.' => ['Buyurtma summasi limitdan oshdi.', 'Сумма заказа превышает лимит.'],
        'Your quote changed or expired. Review the latest total.' => ['Hisob o‘zgardi yoki muddati tugadi. Summani tekshiring.', 'Расчёт изменился или устарел. Проверьте итог.'],
        'This attempt belongs to a different quote.' => ['Bu urinish boshqa hisobga tegishli.', 'Попытка относится к другому расчёту.'],
        'Checkout prices or options changed. Review the updated quote and confirm again.' => ['Buyurtma o‘zgardi. Yangi summani tekshirib qayta tasdiqlang.', 'Условия изменились. Проверьте сумму и подтвердите заказ снова.'],
        'Order state changed.' => ['Buyurtma holati o‘zgardi.', 'Статус заказа изменился.'],
        'Promo code changed. Request a new quote.' => ['Promo-kod o‘zgardi. Qayta hisoblang.', 'Промокод изменился. Обновите расчёт.'],
        'Enter a valid promo code.' => ['To‘g‘ri promo-kod kiriting.', 'Введите корректный промокод.'],
        'Promo code not found.' => ['Promo-kod topilmadi.', 'Промокод не найден.'],
        'This promo code is inactive.' => ['Promo-kod faol emas.', 'Промокод неактивен.'],
        'This promotion has not started yet.' => ['Aksiya hali boshlanmagan.', 'Акция ещё не началась.'],
        'This promo code has expired.' => ['Promo-kod muddati tugagan.', 'Срок действия промокода истёк.'],
        'The merchandise subtotal is below the required minimum.' => ['Mahsulotlar summasi minimal miqdordan kam.', 'Сумма товаров меньше требуемого минимума.'],
        'This promo code has reached its usage limit.' => ['Promo-kod limiti tugadi.', 'Лимит промокода исчерпан.'],
        'You have reached your limit for this promo code.' => ['Promo-koddan foydalanish limitingiz tugadi.', 'Вы исчерпали лимит использования промокода.'],
        'Only delivered orders can be returned.' => ['Faqat yetkazilgan buyurtmalar qaytariladi.', 'Можно вернуть только доставленные заказы.'],
        'Return state changed. Refresh the order.' => ['Qaytarish holati o‘zgardi. Buyurtmani yangilang.', 'Статус возврата изменился. Обновите заказ.'],
        'A return is already open or the quantity exceeds the returnable balance. Refresh the order.' => ['Qaytarish ochilgan yoki miqdor ortiqcha. Buyurtmani yangilang.', 'Возврат уже открыт или количество превышено. Обновите заказ.'],
        'Refund exceeds the remaining paid balance. Refresh the order.' => ['Summa to‘lov qoldig‘idan oshdi. Buyurtmani yangilang.', 'Возврат превышает остаток оплаты. Обновите заказ.'],
        'Refund reference already recorded.' => ['Bu qaytarish raqami qayd etilgan.', 'Номер возврата уже записан.'],
        'Only pending refunds can be resolved.' => ['Faqat kutilayotgan qaytarishlarni yakunlash mumkin.', 'Можно завершить только ожидающие возвраты средств.'],
        'A collected, delivered order is required.' => ['To‘langan va yetkazilgan buyurtma kerak.', 'Требуется оплаченный и доставленный заказ.'],
        'This return already has a pending or completed refund.' => ['Bu qaytarish bo‘yicha pul qaytarilgan yoki kutilmoqda.', 'Средства уже возвращены или ожидают возврата.'],
        'This refund is already recorded. Provide a distinct reference for a separate payment.' => ['Qaytarish qayd etilgan. Boshqa to‘lov uchun alohida raqam kiriting.', 'Возврат уже записан. Для другого платежа укажите отдельный номер.'],
        'This Idempotency-Key was already used for a different refund.' => ['Kalit boshqa pul qaytarishda ishlatilgan.', 'Ключ уже использован для другого возврата средств.'],
        'This Idempotency-Key was already used for a different return request.' => ['Kalit boshqa qaytarish so‘rovida ishlatilgan.', 'Ключ уже использован для другого запроса возврата.'],
        'This Idempotency-Key was already used for a different stock adjustment.' => ['Kalit boshqa ombor tuzatishida ishlatilgan.', 'Ключ уже использован для другой корректировки остатка.'],
    ];

    #[AsEventListener]
    public function localize(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();

        if (!$response instanceof JsonResponse || $response->getStatusCode() < 400 || !str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        $lang = $request->getPreferredLanguage(['en', 'uz', 'ru']);
        $response->setVary('Accept-Language', false);

        if ($lang === 'en') {
            return;
        }

        $body = json_decode((string) $response->getContent());

        if (!is_object($body)) {
            return;
        }

        $column = $lang === 'uz' ? 0 : 1;
        $changed = false;

        foreach (['detail', 'message'] as $field) {
            $text = $body->{$field} ?? null;

            if (is_string($text) && isset(self::MESSAGES[$text])) {
                $body->{$field} = self::MESSAGES[$text][$column];
                $changed = true;
            }
        }

        foreach ($body->violations ?? [] as $violation) {
            if (is_object($violation) && str_starts_with($violation->message ?? '', 'Invalid value for ')) {
                $body->detail = $violation->message = $column === 0 ? 'Noto‘g‘ri qiymat kiritildi.' : 'Указано неверное значение.';
                $changed = true;
            }
        }

        if ($changed) {
            $response->headers->set('Content-Language', $lang);
            $response->setData($body);
        }
    }
}
