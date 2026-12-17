<?php

declare(strict_types=1);

namespace App\Component\Payment;

use App\Component\Core\ParameterGetter;
use App\Component\Purchase\OrderHistory;
use App\Entity\Purchase;

use function base64_encode;
use function hash_equals;
use function in_array;
use function preg_match;
use function rtrim;
use function str_starts_with;

final readonly class PaymePaymentProvider implements PaymentProvider
{
    public function __construct(private ParameterGetter $settings, private OrderHistory $history)
    {
    }

    public function getCode(): string
    {
        return 'payme';
    }

    public function getName(): string
    {
        return 'Payme';
    }

    public function isTestMode(): bool
    {
        return !in_array($this->settings->getString('payme.test'), ['0', 'false'], true);
    }

    private function getEndpoint(): string
    {
        return $this->isTestMode() ? 'https://checkout.test.paycom.uz' : 'https://checkout.paycom.uz';
    }

    public function isAvailable(string $currency, int $total): bool
    {
        $url = rtrim($this->settings->getString('payme.url'), '/');

        return $currency === 'UZS' && $total > 0
            && preg_match('/^[a-zA-Z0-9_.-]+$/D', $this->settings->getString('payme.id')) === 1
            && $this->settings->getString('payme.key') !== ''
            && ($url === '' || $url === $this->getEndpoint())
            && ($this->isTestMode() || str_starts_with($this->settings->getString('shop.frontend'), 'https://'));
    }

    public function isAuthorized(string $authorization): bool
    {
        $key = $this->settings->getString('payme.key');

        return $key !== '' && $this->settings->getString('payme.id') !== ''
            && hash_equals('Basic ' . base64_encode('Paycom:' . $key), $authorization);
    }

    public function initialize(Purchase $order): void
    {
        $order->paymentStatus = 'pending';
    }

    public function handleDelivery(Purchase $order): void
    {
    }

    public function getPaymentUrl(Purchase $order): ?string
    {
        if ($order->paymentStatus !== 'pending' || !$this->isAvailable($order->currency, $order->total)) {
            return null;
        }

        $merchant = $this->settings->getString('payme.id');
        $return = $this->history->getTrackingUrl($order);

        return $this->getEndpoint() . '/' . base64_encode("m=$merchant;ac.order_id=$order->id;a=$order->total;c=$return");
    }
}

