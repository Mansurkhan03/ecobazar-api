<?php

declare(strict_types=1);

namespace App\Component\Account;

use App\Component\Core\ParameterGetter;
use PHPMailer\PHPMailer\PHPMailer;
use Psr\Log\LoggerInterface;

final readonly class RecoveryMailer
{
    public function __construct(private ParameterGetter $parameters, private LoggerInterface $logger)
    {
    }

    public function send(string $recipient, string $link): void
    {
        $mail = new PHPMailer();
        $mail->isSMTP();
        $mail->Timeout = 5;
        $mail->Host = $this->parameters->getString('shop.smtp_host');
        $mail->Port = $this->parameters->getInt('shop.smtp_port');
        $mail->Username = $this->parameters->getString('shop.smtp_user');
        $mail->Password = $this->parameters->getString('shop.smtp_password');
        $mail->SMTPAuth = $mail->Username !== '';
        $mail->SMTPSecure = $this->parameters->getString('shop.smtp_tls');
        $mail->setFrom($this->parameters->getString('shop.mail_from'));
        $mail->addAddress($recipient);
        $mail->Subject = 'Reset your Ecobazar password';
        $mail->Body = 'This reset link is valid for 15 minutes: ' . $link;

        if (!$mail->send()) {
            $this->logger->error('Password recovery email could not be delivered.');
        }
    }
}

