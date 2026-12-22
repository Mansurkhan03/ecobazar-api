<?php

declare(strict_types=1);

namespace App\Component\PromoCode;

use App\Component\Shop\Catalog;
use App\Component\Shop\Input;
use App\Entity\PromoCode;
use App\Entity\Purchase;
use Doctrine\ORM\EntityManagerInterface;

use function in_array;
use function intdiv;
use function is_int;
use function is_string;
use function min;
use function preg_match;
use function property_exists;
use function strtoupper;
use function time;
use function trim;

final readonly class Promotions
{
    public const FIELDS = ['code', 'discountType', 'discountValue', 'maxDiscountAmount', 'minCartTotal', 'startsAt', 'expiresAt', 'usageLimit', 'perCustomerLimit', 'isActive'];

    public function __construct(private Catalog $catalog, private EntityManagerInterface $em, private PromoCodeFactory $factory, private PromoCodeManager $manager)
    {
    }

    public function normalize(mixed $raw): string
    {
        $code = is_string($raw) ? strtoupper(trim($raw)) : '';

        if (preg_match('/^[A-Z0-9_-]{1,64}$/D', $code) !== 1) {
            throw new PromoError('promo_invalid', 'Enter a valid promo code.');
        }

        return $code;
    }

    public function save(object $input, ?PromoCode $existing = null): PromoCode
    {
        $promo = $existing ?? $this->factory->create();
        $promo->createdAt ??= time();

        if ($existing === null) {
            $promo->currency = $this->catalog->currency();
        }

        foreach (self::FIELDS as $field) {
            if (!property_exists($input, $field)) {
                continue;
            }

            $value = $input->$field;
            $promo->$field = match ($field) {
                'code' => $this->normalize($value),
                'discountType' => Input::text($value, $field),
                'isActive' => Input::flag($value, $field),
                'discountValue' => $this->number($value, $field, 1),
                default => $value === null ? null : $this->number($value, $field, in_array($field, ['usageLimit', 'perCustomerLimit', 'maxDiscountAmount'], true) ? 1 : 0),
            };
        }

        foreach (['code', 'discountType', 'discountValue'] as $field) {
            if (!isset($promo->$field)) {
                Input::reject($field);
            }
        }

        if (!in_array($promo->discountType, ['percentage', 'fixed_amount'], true)) {
            Input::reject('discountType');
        }

        if ($promo->discountType === 'percentage' && $promo->discountValue > 100) {
            Input::reject('discountValue');
        }

        if ($promo->discountType === 'fixed_amount' && $promo->maxDiscountAmount !== null) {
            Input::reject('maxDiscountAmount');
        }

        if ($promo->expiresAt !== null && $promo->startsAt !== null && $promo->startsAt > $promo->expiresAt) {
            Input::reject('expiresAt');
        }

        $promo->updatedAt = time();
        $this->manager->save($promo, true);

        return $promo;
    }

    private function number(mixed $value, string $field, int $minimum): int
    {
        $max = in_array($field, ['discountValue', 'maxDiscountAmount', 'minCartTotal'], true) ? 9007199254740991 : 2147483647;

        if (!is_int($value) || $value < $minimum || $value > $max) {
            Input::reject($field);
        }

        return $value;
    }

    public function findEligible(string $code, int $customer, int $subtotal): PromoCode
    {
        $promo = $this->em->getRepository(PromoCode::class)->findOneBy(['code' => $code]);
        $now = time();

        if ($promo === null) {
            throw new PromoError('promo_invalid', 'Promo code not found.');
        }

        if (!$promo->isActive || $promo->currency !== $this->catalog->currency()) {
            throw new PromoError('promo_inactive', 'This promo code is inactive.');
        }

        if ($promo->startsAt !== null && $now < $promo->startsAt) {
            throw new PromoError('promo_not_started', 'This promotion has not started yet.');
        }

        if ($promo->expiresAt !== null && $now > $promo->expiresAt) {
            throw new PromoError('promo_expired', 'This promo code has expired.');
        }

        if ($subtotal < ($promo->minCartTotal ?? 0)) {
            throw new PromoError('promo_minimum', 'The merchandise subtotal is below the required minimum.');
        }

        if ($promo->usageLimit !== null && $promo->usedCount >= $promo->usageLimit) {
            throw new PromoError('promo_exhausted', 'This promo code has reached its usage limit.');
        }

        if ($promo->perCustomerLimit !== null) {
            $count = $this->em->getRepository(Purchase::class)->count(['promoCodeId' => $promo->id, 'owner' => $customer]);

            if ($count >= $promo->perCustomerLimit) {
                throw new PromoError('promo_customer_limit', 'You have reached your limit for this promo code.');
            }
        }

        return $promo;
    }

    public function discount(PromoCode $promo, int $subtotal): int
    {
        if ($promo->discountType === 'fixed_amount') {
            return min($subtotal, $promo->discountValue);
        }

        return min(intdiv($subtotal * $promo->discountValue, 100), $promo->maxDiscountAmount ?? $subtotal);
    }

    public function redeem(PromoCode $promo): void
    {
        $promo->usedCount++;
        $promo->updatedAt = time();
        $this->manager->save($promo);
    }
}

