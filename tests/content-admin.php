<?php

declare(strict_types=1);

use HessSailcoaching\Auth;
use HessSailcoaching\Database;

require dirname(__DIR__) . '/src/bootstrap.php';
Database::migrate();
$pdo = Database::connection();
$statement = $pdo->query('SELECT COUNT(*) FROM admin_users');
if ((int) $statement->fetchColumn() === 0) {
    (new Auth($pdo))->createUser('admin@example.com', 'Test Admin', 'test-password-123');
}

$lookups = [
    'home_id' => ['de', 'home'],
    'event_id' => ['de', 'training/foilingcamps-palamos-mit-skeeta-und-onefly/ausschreibung-palamos-15-nov-2026-bis-17-mai-2027'],
    'event_en_slug' => ['en', 'training/foilingcamps-palamos-with-skeeta-and-onefly/notice-for-palamos-november-152026-to-may-17-2027'],
];
$ids = [];
foreach ($lookups as $name => [$language, $slug]) {
    $statement = $pdo->prepare('SELECT page_id FROM page_translations WHERE language = ? AND slug = ?');
    $statement->execute([$language, $slug]);
    $ids[$name] = (int) $statement->fetchColumn();
}
$ids['event_en_slug'] = $lookups['event_en_slug'][1];
file_put_contents(ROOT_PATH . '/storage/content-test-ids.json', json_encode($ids, JSON_PRETTY_PRINT));
echo "Content-Testadmin und IDs bereit.\n";
