<?php

declare(strict_types=1);

namespace HessSailcoaching;

use Closure;
use RuntimeException;

final class Mailer
{
    public static array $sentMessages = [];

    private ?Closure $mailFunction;

    public function __construct(?Closure $mailFunction = null)
    {
        $this->mailFunction = $mailFunction;
    }

    public function send(string $to, string $subject, string $textBody): void
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Ungültige Empfängeradresse.');
        }
        if (preg_match('/[\r\n]/', $subject)) {
            throw new RuntimeException('Ungültiger E-Mail-Betreff.');
        }

        $transport = strtolower((string) config('mail.transport', 'mail'));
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
        if ($transport !== 'mail') {
            throw new RuntimeException('Unbekannter Mail-Transport: ' . $transport);
        }

        $fromAddress = trim((string) config('mail.from_address', 'no-reply@example.com'));
        $fromName = trim((string) config('mail.from_name', 'Hess Sailcoaching'));
        if (!filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Ungültige Absenderadresse.');
        }
        if (preg_match('/[\r\n]/', $fromName)) {
            throw new RuntimeException('Ungültiger Absendername.');
        }

        $encodedSubject = mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
        $encodedFromName = $fromName !== '' ? mb_encode_mimeheader($fromName, 'UTF-8', 'B', "\r\n") : '';
        $from = $encodedFromName !== '' ? $encodedFromName . ' <' . $fromAddress . '>' : $fromAddress;
        $headers = implode("\r\n", [
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'From: ' . $from,
        ]);

        $sent = $this->mailFunction !== null
            ? ($this->mailFunction)($to, $encodedSubject, $textBody, $headers)
            : mail($to, $encodedSubject, $textBody, $headers);
        if (!$sent) {
            throw new RuntimeException('Die E-Mail konnte mit mail() nicht versendet werden.');
        }
    }
}
