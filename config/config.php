<?php

declare(strict_types=1);

$env = static function (string $key, ?string $default = null): ?string {
    $value = getenv($key);
    if ($value === false || $value === '') {
        return $default;
    }

    return $value;
};

$root = dirname(__DIR__);

return [
    'app' => [
        'env' => $env('APP_ENV', 'production'),
        'base_url' => rtrim($env('APP_BASE_URL', '') ?? '', '/'),
        'root' => $root,
        'session_lifetime' => (int) $env('SESSION_LIFETIME', '28800'),
    ],
    'db' => [
        'driver' => strtolower($env('DB_DRIVER', 'mysql') ?? 'mysql'),
        'host' => $env('DB_HOST', 'localhost'),
        'port' => (int) $env('DB_PORT', '3306'),
        'name' => $env('DB_NAME', 'hess_sailcoaching'),
        'user' => $env('DB_USER', 'root'),
        'password' => $env('DB_PASSWORD', ''),
        'charset' => $env('DB_CHARSET', 'utf8mb4'),
        'sqlite_path' => $env('DB_SQLITE_PATH', 'storage/database.sqlite'),
    ],
    'mail' => [
        'transport' => strtolower($env('MAIL_TRANSPORT', 'smtp') ?? 'smtp'),
        'from_address' => $env('MAIL_FROM_ADDRESS', 'no-reply@example.com'),
        'from_name' => $env('MAIL_FROM_NAME', 'Hess Sailcoaching'),
        'log_path' => $env('MAIL_LOG_PATH', 'storage/logs/mail.log'),
        'smtp' => [
            'host' => $env('SMTP_HOST', ''),
            'port' => (int) $env('SMTP_PORT', '587'),
            'secure' => strtolower($env('SMTP_SECURE', 'tls') ?? 'tls'),
            'username' => $env('SMTP_USERNAME', ''),
            'password' => $env('SMTP_PASSWORD', ''),
            'timeout' => (int) $env('SMTP_TIMEOUT', '20'),
        ],
    ],
];
