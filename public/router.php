<?php

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = realpath(__DIR__ . $path);

if ($path !== '/' && $file !== false && str_starts_with($file, __DIR__) && is_file($file)) {
    return false;
}

$_GET['route'] = trim($path, '/');
require __DIR__ . '/index.php';
