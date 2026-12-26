<?php

declare(strict_types=1);

namespace HessSailcoaching;

use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class Mailer
{
    public static array $sentMessages = [];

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
            if (!str_starts_with($path, '/') && !preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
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
        if ($transport !== 'smtp') {
            throw new RuntimeException('Unbekannter Mail-Transport: ' . $transport);
        }
        if (!class_exists(PHPMailer::class)) {
            throw new RuntimeException('PHPMailer fehlt. Bitte composer install ausführen.');
        }

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) config('mail.smtp.host', '');
        $mail->Port = (int) config('mail.smtp.port', 587);
        $mail->Timeout = (int) config('mail.smtp.timeout', 20);
        $mail->CharSet = 'UTF-8';
        $secure = strtolower((string) config('mail.smtp.secure', 'tls'));
        if ($secure === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } elseif ($secure === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        }
        $username = (string) config('mail.smtp.username', '');
        if ($username !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = (string) config('mail.smtp.password', '');
        }

        $mail->setFrom(
            (string) config('mail.from_address', 'no-reply@example.com'),
            (string) config('mail.from_name', 'Hess Sailcoaching')
        );
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->Body = $textBody;
        $mail->isHTML(false);
        $mail->send();
    }
}
