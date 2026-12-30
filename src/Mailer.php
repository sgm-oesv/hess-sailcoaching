<?php

declare(strict_types=1);

namespace HessSailcoaching;

use Closure;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;
use Throwable;

final class Mailer
{
    public static array $sentMessages = [];

    private ?Closure $smtpFactory;

    public function __construct(?Closure $smtpFactory = null)
    {
        $this->smtpFactory = $smtpFactory;
    }

    public function send(string $to, string $subject, string $textBody): void
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Ungültige Empfängeradresse.');
        }
        if (preg_match('/[\r\n]/', $subject)) {
            throw new RuntimeException('Ungültiger E-Mail-Betreff.');
        }

        $transport = strtolower((string) config('mail.transport', 'smtp'));
        $message = [
            'to' => $to,
            'subject' => $subject,
            'body' => $textBody,
            'created_at' => date('c'),
        ];

        if ($transport === 'array') {
            self::$sentMessages[] = $message;
            return;
        }
        if ($transport === 'log') {
            $path = (string) config('mail.log_path', 'storage/logs/mail.log');
            if (!str_starts_with($path, '/') && !preg_match('/^[A-Za-z]:/', $path)) {
                $path = ROOT_PATH . '/' . $path;
            }
            $directory = dirname($path);
            if (!is_dir($directory)) {
                mkdir($directory, 0775, true);
            }
            $json = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $handle = @fopen($path, 'ab');
            if ($handle === false) {
                throw new RuntimeException('Die Mail-Logdatei konnte nicht geöffnet werden.');
            }
            $locked = @flock($handle, LOCK_EX);
            $written = fwrite($handle, $json . PHP_EOL);
            if ($locked) {
                @flock($handle, LOCK_UN);
            }
            fclose($handle);
            if ($written === false) {
                throw new RuntimeException('Die Mail-Logdatei konnte nicht geschrieben werden.');
            }
            return;
        }
        if ($transport === 'smtp') {
            $this->sendSmtp($to, $subject, $textBody);
            return;
        }

        throw new RuntimeException('Unbekannter Mail-Transport: ' . $transport);
    }

    private function sendSmtp(string $to, string $subject, string $textBody): void
    {
        $settings = $this->smtpSettings();
        $username = $settings['username'];
        $password = $settings['password'];
        if ($this->smtpFactory === null && !class_exists(PHPMailer::class)) {
            throw new RuntimeException('PHPMailer fehlt. Für SMTP bitte composer install ausführen.');
        }

        try {
            $mail = $this->smtpFactory !== null
                ? ($this->smtpFactory)()
                : new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $settings['host'];
            $mail->Port = $settings['port'];
            $mail->Timeout = $settings['timeout'];
            $mail->CharSet = 'UTF-8';
            $mail->SMTPSecure = $settings['secure'] === 'none' ? '' : $settings['secure'];
            $mail->SMTPAutoTLS = $settings['secure'] !== 'none';
            $mail->SMTPAuth = $username !== '';
            if ($mail->SMTPAuth) {
                $mail->Username = $username;
                $mail->Password = $password;
            }
            $mail->setFrom($settings['fromAddress'], $settings['fromName']);
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->Body = $textBody;
            $mail->isHTML(false);
            $sent = $mail->send();
        } catch (Throwable $exception) {
            $detail = trim($exception->getMessage());
            $errorInfo = isset($mail) && is_object($mail) && isset($mail->ErrorInfo)
                ? trim((string) $mail->ErrorInfo)
                : '';
            if ($errorInfo !== '' && !str_contains($detail, $errorInfo)) {
                $detail = trim($detail . ' ' . $errorInfo);
            }
            $message = trim($this->redactSmtpSecrets($detail, $username, $password));
            throw new RuntimeException(
                'SMTP-Versand fehlgeschlagen: ' . ($message !== '' ? $message : 'Unbekannter Fehler.')
            );
        }

        if (!$sent) {
            $message = trim($this->redactSmtpSecrets((string) ($mail->ErrorInfo ?? ''), $username, $password));
            throw new RuntimeException(
                'SMTP-Versand fehlgeschlagen: ' . ($message !== '' ? $message : 'Unbekannter Fehler.')
            );
        }
    }

    private function smtpSettings(): array
    {
        $host = trim((string) config('mail.smtp.host', ''));
        if ($host === '' || preg_match('/[\r\n]/', $host) === 1) {
            throw new RuntimeException('SMTP-Host ist nicht gültig konfiguriert.');
        }
        $port = (int) config('mail.smtp.port', 587);
        if ($port < 1 || $port > 65535) {
            throw new RuntimeException('SMTP-Port ist nicht gültig konfiguriert.');
        }
        $timeout = (int) config('mail.smtp.timeout', 20);
        if ($timeout < 1) {
            throw new RuntimeException('SMTP-Timeout ist nicht gültig konfiguriert.');
        }
        $secure = strtolower(trim((string) config('mail.smtp.secure', 'tls')));
        if (!in_array($secure, ['tls', 'ssl', 'none'], true)) {
            throw new RuntimeException('SMTP-Verschlüsselung muss tls, ssl oder none sein.');
        }

        $fromAddress = trim((string) config('mail.from_address', 'no-reply@example.com'));
        $fromName = trim((string) config('mail.from_name', 'Hess Sailcoaching'));
        if (!filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Ungültige Absenderadresse.');
        }
        if (preg_match('/[\r\n]/', $fromName) === 1) {
            throw new RuntimeException('Ungültiger Absendername.');
        }

        return [
            'host' => $host,
            'port' => $port,
            'timeout' => $timeout,
            'secure' => $secure,
            'fromAddress' => $fromAddress,
            'fromName' => $fromName,
            'username' => (string) config('mail.smtp.username', ''),
            'password' => (string) config('mail.smtp.password', ''),
        ];
    }

    private function redactSmtpSecrets(string $message, string $username, string $password): string
    {
        $secrets = array_values(array_filter(
            [$username, $password],
            static fn (string $value): bool => $value !== ''
        ));

        return $secrets === [] ? $message : str_replace($secrets, '[redacted]', $message);
    }
}
