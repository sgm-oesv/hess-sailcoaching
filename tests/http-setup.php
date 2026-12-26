<?php

declare(strict_types=1);

use HessSailcoaching\Auth;
use HessSailcoaching\Database;
use HessSailcoaching\PageRepository;
use HessSailcoaching\SettingsRepository;

$root = dirname(__DIR__);
foreach (['/storage/http-test.sqlite', '/storage/http-mail.log', '/storage/http-test-ids.json'] as $file) {
    if (is_file($root . $file)) {
        unlink($root . $file);
    }
}

require $root . '/src/bootstrap.php';
Database::migrate();

(new Auth())->createUser('admin@example.com', 'Test Admin', 'test-password-123');
$settings = new SettingsRepository();
$settings->saveMany([
    'registration_recipient' => 'office@example.com',
    'footer_de' => '<p>Hess Sailcoaching | Testfooter</p>',
    'footer_en' => '<p>Hess Sailcoaching | Test footer</p>',
    'consent_text_de' => 'Ich stimme der Datenverarbeitung zu. *',
    'consent_text_en' => 'I consent to data processing. *',
    'social_links' => json_encode([['platform' => 'facebook', 'url' => 'https://www.facebook.com/HessSailcoaching']]),
]);

$pages = new PageRepository();
$homeId = $pages->save([
    'page_type' => 'page', 'position' => 1, 'is_published' => 1, 'show_in_menu' => 1, 'show_registration' => 0,
], [
    'de' => ['title' => 'Home', 'slug' => 'home', 'content' => '<p>Willkommen bei Hess Sailcoaching</p>', 'header_image' => null, 'meta_description' => ''],
    'en' => ['title' => 'Home', 'slug' => 'home', 'content' => '<p>Welcome to Hess Sailcoaching</p>', 'header_image' => null, 'meta_description' => ''],
]);
$eventId = $pages->save([
    'page_type' => 'event', 'parent_id' => $homeId, 'position' => 2, 'is_published' => 1,
    'show_in_menu' => 1, 'show_registration' => 1,
    'event_start' => date('Y-m-d', strtotime('+30 days')), 'event_end' => date('Y-m-d', strtotime('+37 days')),
    'location' => 'Gardasee',
], [
    'de' => ['title' => 'Gardasee Camp', 'slug' => 'training/gardasee', 'content' => '<p>Training am Gardasee</p>', 'header_image' => null, 'meta_description' => ''],
    'en' => ['title' => 'Lake Garda Camp', 'slug' => 'training/lake-garda', 'content' => '<p>Training at Lake Garda</p>', 'header_image' => null, 'meta_description' => ''],
]);

file_put_contents($root . '/storage/http-test-ids.json', json_encode(['home_id' => $homeId, 'event_id' => $eventId]));
echo "HTTP-Testdaten erstellt.\n";
