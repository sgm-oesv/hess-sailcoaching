<?php

declare(strict_types=1);

use HessSailcoaching\Auth;
use HessSailcoaching\Database;
use HessSailcoaching\HtmlSanitizer;
use HessSailcoaching\Mailer;
use HessSailcoaching\PageRepository;
use HessSailcoaching\RegistrationRepository;
use HessSailcoaching\RegistrationService;
use HessSailcoaching\SettingsRepository;

putenv('APP_ENV=testing');
putenv('APP_BASE_URL=http://localhost');
putenv('DB_DRIVER=sqlite');
putenv('DB_SQLITE_PATH=storage/test.sqlite');
putenv('MAIL_TRANSPORT=array');
putenv('MAIL_FROM_ADDRESS=no-reply@example.com');

$databasePath = dirname(__DIR__) . '/storage/test.sqlite';
if (is_file($databasePath)) {
    unlink($databasePath);
}

require dirname(__DIR__) . '/src/bootstrap.php';

$failures = 0;
$checks = 0;
$check = static function (bool $condition, string $message) use (&$failures, &$checks): void {
    $checks++;
    if ($condition) {
        echo "OK   $message\n";
    } else {
        $failures++;
        echo "FAIL $message\n";
    }
};

Database::migrate();
$check(true, 'SQLite-Migration ausgeführt');

$auth = new Auth();
$adminId = $auth->createUser('admin@example.com', 'Test Admin', 'very-secure-password');
$check($adminId > 0, 'Admin-Benutzer erstellt');

$settings = new SettingsRepository();
$settings->saveMany([
    'registration_recipient' => 'office@example.com',
    'footer_de' => '<p>Hess Sailcoaching</p>',
    'footer_en' => '<p>Hess Sailcoaching</p>',
    'consent_text_de' => 'Ich stimme der Datenverarbeitung zu.',
    'consent_text_en' => 'I consent to data processing.',
    'social_links' => json_encode([['platform' => 'facebook', 'url' => 'https://www.facebook.com/HessSailcoaching']]),
]);
$check($settings->get('registration_recipient') === 'office@example.com', 'Einstellungen gespeichert');
$check(count($settings->socialLinks()) === 1, 'Social-Media-Link gelesen');

$pages = new PageRepository();
$homeId = $pages->save([
    'page_type' => 'page', 'position' => 1, 'is_published' => 1, 'show_in_menu' => 1, 'show_registration' => 0,
], [
    'de' => ['title' => 'Home', 'slug' => 'home', 'content' => '<p>Willkommen</p>', 'header_image' => null, 'meta_description' => ''],
    'en' => ['title' => 'Home', 'slug' => 'home', 'content' => '<p>Welcome</p>', 'header_image' => null, 'meta_description' => ''],
]);
$start = date('Y-m-d', strtotime('+30 days'));
$end = date('Y-m-d', strtotime('+37 days'));
$eventId = $pages->save([
    'page_type' => 'event', 'parent_id' => $homeId, 'position' => 2, 'is_published' => 1,
    'show_in_menu' => 1, 'show_registration' => 1, 'event_start' => $start, 'event_end' => $end, 'location' => 'Gardasee',
], [
    'de' => ['title' => 'Gardasee Camp', 'slug' => 'training/gardasee', 'content' => '<p>Training</p>', 'header_image' => null, 'meta_description' => ''],
    'en' => ['title' => 'Lake Garda Camp', 'slug' => 'training/lake-garda', 'content' => '<p>Training</p>', 'header_image' => null, 'meta_description' => ''],
]);
$check($homeId > 0 && $eventId > 0, 'Mehrsprachige Seiten und Veranstaltung gespeichert');
$check($pages->findBySlug('de', 'training/gardasee')['title'] === 'Gardasee Camp', 'DE-Slug aufgelöst');
$check($pages->findBySlug('en', 'training/lake-garda')['title'] === 'Lake Garda Camp', 'EN-Slug aufgelöst');
$check(count($pages->menu('de')) === 2, 'Navigation gelesen');
$check(count($pages->upcomingEvents('en')) === 1, 'Kommende Veranstaltung gefunden');
$check($pages->slugExists('de', 'home', null), 'Doppelte Slugs erkannt');

$saveSortPage = static function (string $title, string $slug, ?int $parentId, int $position) use ($pages): int {
    return $pages->save([
        'page_type' => 'page', 'parent_id' => $parentId, 'position' => $position,
        'is_published' => 0, 'show_in_menu' => 0, 'show_registration' => 0,
    ], [
        'de' => ['title' => $title, 'slug' => $slug, 'content' => '', 'header_image' => null, 'meta_description' => ''],
        'en' => ['title' => $title, 'slug' => $slug, 'content' => '', 'header_image' => null, 'meta_description' => ''],
    ]);
};
$sortParentId = $saveSortPage('Sort Parent', 'sort-parent', null, 2);
$sortAId = $saveSortPage('Sort A', 'sort-a', $sortParentId, 1);
$sortBId = $saveSortPage('Sort B', 'sort-b', $sortParentId, 1);
$sortCId = $saveSortPage('Sort C', 'sort-c', $sortParentId, 1);
$treeIds = static fn (array $tree): array => array_map(static fn (array $page): int => (int) $page['id'], $tree);
$tree = $pages->allAdminTree();
$idsInTree = $treeIds($tree);
$parentIndex = array_search($sortParentId, $idsInTree, true);
$check($parentIndex !== false && array_slice($idsInTree, $parentIndex + 1, 3) === [$sortAId, $sortBId, $sortCId], 'Baumansicht platziert Geschwister direkt unter der Elternseite');
$sortRows = array_slice($tree, $parentIndex + 1, 3);
$check($sortRows[0]['depth'] === 1 && !$sortRows[0]['sort_up'] && $sortRows[0]['sort_down']
    && $sortRows[1]['sort_up'] && $sortRows[1]['sort_down']
    && $sortRows[2]['sort_up'] && !$sortRows[2]['sort_down'], 'Baumansicht markiert die Sortiergrenzen je Geschwisterebene');
$check($pages->move($sortBId, 'up') === true, 'Verschieben bei identischen Positionswerten erfolgreich');
$idsInTree = $treeIds($pages->allAdminTree());
$parentIndex = array_search($sortParentId, $idsInTree, true);
$check(array_slice($idsInTree, $parentIndex + 1, 3) === [$sortBId, $sortAId, $sortCId], 'Verschieben normalisiert die Geschwisterreihenfolge');
$check($pages->move($sortBId, 'up') === false, 'Verschieben über die erste Geschwisterposition wird abgelehnt');
$check($pages->move($sortCId, 'down') === false, 'Verschieben über die letzte Geschwisterposition wird abgelehnt');
$check($pages->move(999999, 'up') === null, 'Verschieben einer unbekannten Seite wird gemeldet');
$check($pages->move($sortParentId, 'up') === true, 'Auch Root-Seiten können sortiert werden');
$idsInTree = $treeIds($pages->allAdminTree());
$check($idsInTree[0] === $sortParentId && array_search($sortAId, $idsInTree, true) > array_search($sortParentId, $idsInTree, true), 'Kinder wandern mit ihrer verschobenen Elternseite mit');

$sanitizer = new HtmlSanitizer();
$clean = $sanitizer->sanitize('<script>alert(1)</script><p onclick="alert(2)">Hallo<a href="javascript:alert(3)">Link</a><img src="image.jpg" onerror="alert(4)"></p>');
$check(!str_contains($clean, '<script') && !str_contains($clean, 'onclick') && !str_contains($clean, 'javascript:') && !str_contains($clean, 'onerror'), 'HTML-Sanitizer entfernt aktive Inhalte');
$check(str_contains($clean, 'Hallo') && str_contains($clean, 'image.jpg'), 'HTML-Sanitizer erhält erlaubte Inhalte');

$registrations = new RegistrationRepository();
$service = new RegistrationService($pages, $registrations, $settings, new Mailer());
$input = [
    'name' => 'Max Mustermann', 'email' => 'max@example.com', 'address' => "Musterweg 1\n1010 Wien",
    'birth_date' => '1990-01-01', 'boat_class' => 'Skeeta', 'preferred_date' => 'Gesamter Zeitraum',
    'charter_boat' => '1', 'consent' => '1', 'website' => '',
];
Mailer::$sentMessages = [];
$result = $service->submit($eventId, 'de', $input);
$check($result['success'] && empty($result['mail_error']), 'Gültige Anmeldung verarbeitet');
$check(count(Mailer::$sentMessages) === 2, 'Benachrichtigung und Bestätigung versendet');
$stored = $registrations->find((int) $result['id']);
$check($stored['notification_status'] === 'sent' && $stored['confirmation_status'] === 'sent', 'E-Mail-Status gespeichert');
$check($stored['consent_text'] === 'Ich stimme der Datenverarbeitung zu.', 'Einwilligungstext protokolliert');

$invalid = $service->submit($eventId, 'de', array_merge($input, ['email' => 'ungueltig', 'consent' => '']));
$check(!$invalid['success'] && isset($invalid['errors']['email'], $invalid['errors']['consent']), 'Ungültige Anmeldung abgelehnt');

$settings->saveMany(['registration_recipient' => '']);
Mailer::$sentMessages = [];
$mailFailure = $service->submit($eventId, 'en', $input);
$check($mailFailure['success'] && $mailFailure['mail_error'], 'Fehlende Empfängeradresse als Mailfehler gemeldet');
$failedStored = $registrations->find((int) $mailFailure['id']);
$check($failedStored['notification_status'] === 'failed' && $failedStored['confirmation_status'] === 'sent', 'Teilweiser Mailfehler korrekt protokolliert');

echo "\n$checks Prüfungen, $failures Fehler.\n";
exit($failures > 0 ? 1 : 0);
