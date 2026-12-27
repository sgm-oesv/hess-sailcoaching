<?php

declare(strict_types=1);

use HessSailcoaching\Config;
use HessSailcoaching\I18n;
use HessSailcoaching\SocialIcon;

function config(string $key, mixed $default = null): mixed
{
    return Config::get($key, $default);
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sanitize_html(?string $html): string
{
    return (new \HessSailcoaching\HtmlSanitizer())->sanitize($html);
}

function url(string $path = ''): string
{
    $base = rtrim((string) config('app.base_url', ''), '/');
    $path = ltrim($path, '/');
    if ($base !== '') {
        return $base . ($path !== '' ? '/' . $path : '');
    }

    return '/' . $path;
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function asset_versioned(string $path): string
{
    $file = ROOT_PATH . '/public/' . ltrim($path, '/');
    $version = is_file($file) ? (int) filemtime($file) : 0;
    return asset($path) . '?v=' . $version;
}

function media_url(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }

    return url($path);
}

function absolute_url(string $path = ''): string
{
    $url = url($path);
    if (preg_match('#^https?://#i', $url)) {
        return $url;
    }

    $base = rtrim((string) config('app.base_url', ''), '/');
    if (!preg_match('#^https?://#i', $base)) {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        if (!preg_match('/^[a-z0-9.-]+(?::[0-9]+)?$/i', $host)) {
            $host = 'localhost';
        }
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
        $base = ($secure ? 'https' : 'http') . '://' . $host;
    }

    return $base . '/' . ltrim($url, '/');
}

function absolute_media_url(?string $path): string
{
    $url = media_url($path);
    if ($url === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $url)) {
        return $url;
    }

    return absolute_url($url);
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function flash(string $key, string $message): void
{
    $_SESSION['flash'][$key] = $message;
}

function get_flash(string $key): ?string
{
    $message = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);

    return is_string($message) ? $message : null;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $requestToken = $_POST['csrf_token'] ?? '';

    return is_string($sessionToken) && is_string($requestToken)
        && $sessionToken !== ''
        && hash_equals($sessionToken, $requestToken);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        http_response_code(419);
        exit('Die Sitzung ist abgelaufen. Bitte laden Sie die Seite neu und versuchen Sie es erneut.');
    }
}

function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function slugify(string $value): string
{
    $value = strtr(trim($value), [
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue',
        'ß' => 'ss', 'à' => 'a', 'á' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'í' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ù' => 'u', 'ú' => 'u',
    ]);
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted !== false) {
            $value = $converted;
        }
    }
    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9\/]+/', '-', $value) ?? '';
    $value = preg_replace('/\/+/', '/', $value) ?? '';
    $value = preg_replace('/-{2,}/', '-', $value) ?? '';

    return trim($value, "- \t\n\r\0\x0B/");
}

function format_date(?string $date, string $language = 'de'): string
{
    if (!$date) {
        return '';
    }
    try {
        $value = new DateTimeImmutable($date);
        return $value->format($language === 'en' ? 'M j, Y' : 'd.m.Y');
    } catch (Exception) {
        return $date;
    }
}

function t(string $key, string $language = 'de', array $replace = []): string
{
    $text = I18n::get($language, $key);
    foreach ($replace as $name => $value) {
        $text = str_replace(':' . $name, (string) $value, $text);
    }

    return $text;
}

function social_icon(string $platform): string
{
    return SocialIcon::render($platform);
}

function selected(mixed $actual, mixed $expected): string
{
    return (string) $actual === (string) $expected ? ' selected' : '';
}

function checked(mixed $value): string
{
    return filter_var($value, FILTER_VALIDATE_BOOL) ? ' checked' : '';
}
