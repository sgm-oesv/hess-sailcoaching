<?php

declare(strict_types=1);

namespace HessSailcoaching;

use RuntimeException;
use Symfony\Component\Mailer\Mailer as SymfonyMailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class SymfonyMailerAdapter
{
    public function send(array $settings, string $to, string $subject, string $textBody): void
    {
        if (!class_exists(SymfonyMailer::class)
            || !class_exists(EsmtpTransport::class)
            || !class_exists(Email::class)
            || !class_exists(Address::class)
        ) {
            throw new RuntimeException('Symfony Mailer fehlt. Für den Transport symfony bitte composer install ausführen.');
        }

        $secure = $settings['secure'];
        if ($secure === 'none' && !method_exists(EsmtpTransport::class, 'setAutoTls')) {
            throw new RuntimeException(
                'SMTP_SECURE=none wird von der installierten Symfony-Mailer-Version nicht unterstützt. '
                . 'Nutze tls, ssl oder den PHPMailer-Transport.'
            );
        }

        // true bedeutet bei Symfony direkte TLS-Verbindung (SMTPS), false STARTTLS.
        $transport = new EsmtpTransport($settings['host'], $settings['port'], $secure === 'ssl');
        $stream = $transport->getStream();
        if (!method_exists($stream, 'setTimeout')) {
            throw new RuntimeException('Der Symfony-Mailer-Stream unterstützt kein Timeout.');
        }
        $stream->setTimeout($settings['timeout']);

        // Neuere Symfony-Versionen können STARTTLS ausdrücklich verlangen.
        // Symfony 6.4 handelt STARTTLS automatisch aus, sofern der Server es anbietet.
        if ($secure === 'tls' && method_exists($transport, 'setRequireTls')) {
            $transport->setRequireTls(true);
        }
        if ($secure === 'none') {
            $transport->setAutoTls(false);
        }

        if ($settings['username'] !== '') {
            $transport->setUsername($settings['username']);
            $transport->setPassword($settings['password']);
        }

        $email = (new Email())
            ->from(new Address($settings['fromAddress'], $settings['fromName']))
            ->to($to)
            ->subject($subject)
            ->text($textBody);

        (new SymfonyMailer($transport))->send($email);
    }
}
