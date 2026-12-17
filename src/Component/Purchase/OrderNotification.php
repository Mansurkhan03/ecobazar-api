<?php

declare(strict_types=1);

namespace App\Component\Purchase;

use App\Component\Core\ParameterGetter;
use NumberFormatter;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;
use Throwable;

use function array_filter;
use function gmdate;
use function implode;
use function str_pad;
use function substr;

final readonly class OrderNotification
{
    public function __construct(private ParameterGetter $settings, private LoggerInterface $logger)
    {
    }

    #[AsEventListener]
    public function notify(OrderStatusChanged $event): void
    {
        try {
            $subject = "Ecobazar order $event->number · $event->status";
            $details = match ($event->status) {
                'placed' => $this->formatConfirmation($event),
                'delivered' => "\n\nDelivered at " . gmdate('Y-m-d H:i:s', $event->deliveredAt) . ' UTC',
                default => '',
            };

            if ($event->status === 'shipped') {
                $details = "\n" . implode("\n", array_filter([
                    $event->carrier === null ? null : "Carrier: $event->carrier",
                    $event->trackingNumber === null ? null : "Tracking number: $event->trackingNumber",
                    $event->carrierUrl,
                ]));
            }

            $message = (new Email())->from($this->settings->getString('shop.mail_from'))
                ->to($event->recipient)->subject($subject)
                ->text("$subject\n\nTrack your order:\n$event->trackingUrl$details");
            $this->createMailer()->send($message);
        } catch (Throwable $error) {
            $this->logger->error('Order notification failed for ' . $event->number . ' (' . $error::class . ')');
        }
    }

    private function formatConfirmation(OrderStatusChanged $event): string
    {
        $total = $this->formatTotal($event->total, $event->currency);
        $instructions = match ($event->payment) {
            'cash' => 'Cash on Delivery (COD) confirmed. Please pay the courier when your order arrives.',
            'payme' => 'Payme selected. Open your order to check payment status and pay if still pending.',
            default => 'Open your order to check payment details.',
        };

        return "\n\nOrder total: $total\n$instructions";
    }

    private function formatTotal(int $total, string $currency): string
    {
        $format = new NumberFormatter('en', NumberFormatter::CURRENCY);
        $format->setTextAttribute(NumberFormatter::CURRENCY_CODE, $currency);
        $places = $format->getAttribute(NumberFormatter::FRACTION_DIGITS);
        $digits = str_pad((string) $total, $places + 1, '0', STR_PAD_LEFT);

        if ($places > 0) {
            $digits = substr($digits, 0, -$places) . '.' . substr($digits, -$places);
        }

        return $digits . ' ' . $currency;
    }

    private function createMailer(): Mailer
    {
        $tls = $this->settings->getString('shop.smtp_tls');
        $transport = new EsmtpTransport(
            $this->settings->getString('shop.smtp_host'),
            $this->settings->getInt('shop.smtp_port'),
            $tls === 'ssl',
        );
        $transport->setRequireTls($tls === 'tls');
        $transport->setUsername($this->settings->getString('shop.smtp_user'));
        $transport->setPassword($this->settings->getString('shop.smtp_password'));
        $transport->getStream()->setTimeout(5);

        return new Mailer($transport);
    }
}

