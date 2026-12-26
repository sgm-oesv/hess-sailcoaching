<?php

declare(strict_types=1);

use HessSailcoaching\Auth;
use HessSailcoaching\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

$email = $argv[1] ?? getenv('ADMIN_EMAIL') ?: '';
$name = $argv[2] ?? getenv('ADMIN_NAME') ?: 'Administrator';
$reset = in_array('--reset-password', $argv, true);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Verwendung: php scripts/create-admin.php name@example.com \"Ihr Name\" [--reset-password]\n");
    exit(1);
}

Database::migrate();
$pdo = Database::connection();
$statement = $pdo->prepare('SELECT id FROM admin_users WHERE email = ?');
$statement->execute([mb_strtolower($email)]);
$existingId = $statement->fetchColumn();
if ($existingId && !$reset) {
    fwrite(STDERR, "Für diese E-Mail-Adresse existiert bereits ein Admin. Zum Zurücksetzen --reset-password verwenden.\n");
    exit(1);
}

$password = getenv('ADMIN_PASSWORD') ?: '';
$generated = false;
if ($password === '') {
    $password = bin2hex(random_bytes(9)) . '!A1';
    $generated = true;
}

if ($existingId) {
    $statement = $pdo->prepare('UPDATE admin_users SET password_hash = ?, name = ? WHERE id = ?');
    $statement->execute([password_hash($password, PASSWORD_DEFAULT), $name, (int) $existingId]);
} else {
    (new Auth($pdo))->createUser($email, $name, $password);
}

echo "Admin gespeichert: " . mb_strtolower($email) . "\n";
if ($generated) {
    echo "Einmaliges generiertes Passwort: " . $password . "\n";
    echo "Bitte sicher verwahren. Zum Ändern den Befehl mit --reset-password wiederholen.\n";
}
