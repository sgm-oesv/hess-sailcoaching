<?php

declare(strict_types=1);

use HessSailcoaching\AdminController;
use HessSailcoaching\PublicController;

$bootstrapLoaded = false;

try {
    require dirname(__DIR__) . '/src/bootstrap.php';
    $bootstrapLoaded = true;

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
} catch (Throwable $exception) {
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $message = sprintf(
        '[%s] %s %s – %s: %s in %s:%d',
        date('c'),
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        $requestPath,
        get_class($exception),
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine()
    );

    if ($bootstrapLoaded) {
        error_log($message);
        ini_restore('error_log');
    }
    error_log($message);

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Internal Server Error';
    }
}
