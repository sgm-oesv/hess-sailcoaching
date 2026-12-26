<?php

declare(strict_types=1);

use HessSailcoaching\AdminController;
use HessSailcoaching\PublicController;

require dirname(__DIR__) . '/src/bootstrap.php';

$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
ini_set('session.gc_maxlifetime', (string) config('app.session_lifetime', 28800));
session_name('hess_sailcoaching');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
csrf_token();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

$route = trim((string) ($_GET['route'] ?? ''), '/');
if ($route === '') {
    $route = 'de/home';
}

if ($route === 'admin' || str_starts_with($route, 'admin/')) {
    (new AdminController())->handle($route);
    return;
}

$controller = new PublicController();
if ($route === 'register' && is_post()) {
    $controller->register();
    return;
}

$controller->handle($route);
