<?php

declare(strict_types=1);

namespace App\Component\Purchase;

use App\Component\Core\ParameterGetter;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;
use Throwable;

use function array_filter;
use function implode;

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
            $details = '';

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

