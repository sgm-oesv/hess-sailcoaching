<?php

declare(strict_types=1);

use HessSailcoaching\Auth;
use HessSailcoaching\Config;
use HessSailcoaching\Database;
use HessSailcoaching\HtmlSanitizer;
use HessSailcoaching\HtmlTidy;
use HessSailcoaching\Mailer;
use HessSailcoaching\OpenGraphImageManager;
use HessSailcoaching\PageRepository;
use HessSailcoaching\PublicController;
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

$htmlTidy = new HtmlTidy();
$tidied = $htmlTidy->tidy('<div class="participation-guidelines"><p><strong>Fett</strong> und <em>kursiv</em><ul><li>Eins<li>Zwei</ul></div>');
$check(substr_count($tidied, '<li>') === 2 && substr_count($tidied, '</li>') === 2, 'HTML-Tidy schließt fehlerhaft verschachtelte Listenelemente');
$check(str_contains($tidied, 'class="participation-guidelines"') && str_contains($tidied, '<strong>Fett</strong>') && str_contains($tidied, '<em>kursiv</em>'), 'HTML-Tidy erhält erlaubte Formatierungen und participation-guidelines');
$tidiedSafe = $htmlTidy->tidy($sanitizer->sanitize('<p onclick="alert(1)">Text<script>alert(2)</script></p>'));
$check(!str_contains($tidiedSafe, '<script') && !str_contains($tidiedSafe, 'onclick') && str_contains($tidiedSafe, 'Text'), 'Sanitizing läuft vor HTML-Tidy und entfernt aktive Inhalte');
$markerHtml = $htmlTidy->tidy($sanitizer->sanitize('<p>###AUSSCHREIBUNG###</p>'));
$check(str_contains($markerHtml, '###AUSSCHREIBUNG###'), 'Ausschreibungs-Marker bleibt bei der Content-Bereinigung erhalten');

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

$ogTestDirectory = sys_get_temp_dir() . '/hess-sailcoaching-og-' . bin2hex(random_bytes(6));
$ogManager = new OpenGraphImageManager($ogTestDirectory);
$createdHeaderFiles = [];
$makeHeaderImage = static function () use (&$createdHeaderFiles): string {
    $directory = ROOT_PATH . '/public/uploads/headers';
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Temporaeres Upload-Verzeichnis konnte nicht erstellt werden.');
    }
    $filename = 'og-test-' . bin2hex(random_bytes(8)) . '.png';
    $destination = $directory . '/' . $filename;
    if (!copy(ROOT_PATH . '/public/assets/images/logo.png', $destination)) {
        throw new RuntimeException('Temporaeres Testbild konnte nicht erstellt werden.');
    }
    $createdHeaderFiles[] = $destination;
    return 'uploads/headers/' . $filename;
};
$variantFile = static fn (array $description): string => $ogTestDirectory . '/' . basename((string) ($description['path'] ?? ''));
$renderRoute = static function (string $route) use ($ogManager): string {
    $controller = new PublicController($ogManager);
    ob_start();
    try {
        $controller->handle($route);
        return (string) ob_get_clean();
    } catch (Throwable $exception) {
        ob_end_clean();
        throw $exception;
    }
};

try {
    $logoVariants = $ogManager->ensureVariants('assets/images/logo.png');
    $imageProcessorAvailable = function_exists('imagecreatetruecolor') || class_exists(Imagick::class);
    foreach (['og' => [1200, 630], 'twitter' => [1200, 675]] as $name => [$width, $height]) {
        $description = $logoVariants[$name] ?? [];
        $file = $variantFile($description);
        $info = is_file($file) ? @getimagesize($file) : null;
        if ($imageProcessorAvailable) {
            $check(is_array($info) && (int) $info[0] === $width && (int) $info[1] === $height
                && ($info['mime'] ?? '') === 'image/jpeg', "OG-Variante $name hat exakt {$width}x{$height} Pixel als JPEG");
        } else {
            $check(($description['path'] ?? '') === 'assets/images/logo.png', "OG-Variante $name faellt ohne Bildprozessor auf das Original zurueck");
        }
    }

    $externalUrl = 'https://example.com/social.jpg?x=1&y=2';
    $externalVariants = $ogManager->ensureVariants($externalUrl);
    $check(($externalVariants['og']['path'] ?? '') === $externalUrl
        && array_key_exists('width', $externalVariants['og'] ?? []) && $externalVariants['og']['width'] === null,
        'Externe OG-Bilder werden ohne Download und ohne erfundene Abmessungen uebernommen');
    $check($ogManager->ensureVariants('uploads/headers/fehlt.png') === [], 'Fehlende lokale OG-Bilder werden abgelehnt');
    $check($ogManager->ensureVariants('../src/Database.php') === [], 'Pfad-Traversal bei OG-Bildern wird abgelehnt');

    $invalidImagePath = 'uploads/headers/og-test-' . bin2hex(random_bytes(8)) . '.png';
    $invalidImageFile = ROOT_PATH . '/public/' . $invalidImagePath;
    file_put_contents($invalidImageFile, 'Dies ist kein Bild.');
    $createdHeaderFiles[] = $invalidImageFile;
    $check($ogManager->ensureVariants($invalidImagePath) === [], 'Ungueltige Bilddateien werden nicht als OG-Bild ausgegeben');

    $deleteSource = $makeHeaderImage();
    $deleteVariants = $ogManager->ensureVariants($deleteSource);
    $deleteFiles = [$variantFile($deleteVariants['og'] ?? []), $variantFile($deleteVariants['twitter'] ?? [])];
    $ogManager->deleteVariants($deleteSource);
    if ($imageProcessorAvailable) {
        $check(!is_file($deleteFiles[0]) && !is_file($deleteFiles[1]), 'Loeschen eines Headerbildes entfernt auch seine generierten OG-Varianten');
    } else {
        $check(true, 'OG-Loeschpruefung ohne Bildprozessor nicht erforderlich');
    }

    $pageImage = $makeHeaderImage();
    $ogDefaultImage = $makeHeaderImage();
    $defaultHeaderImage = $makeHeaderImage();
    $settings->saveMany([
        'og_site_name' => 'Hess Sailcoaching & Partner',
        'og_default_title' => 'Standardtitel',
        'og_default_description' => 'Standardbeschreibung & mehr',
        'og_twitter_site' => '@hess_sail',
        'og_default_image' => $ogDefaultImage,
        'default_header_image' => $defaultHeaderImage,
    ]);
    $testConfig = require ROOT_PATH . '/config/config.php';
    $testConfig['app']['base_url'] = 'https://example.test';
    Config::init($testConfig);
    $_SESSION = [];

    $expectedOgDefault = $ogManager->ensureVariants($ogDefaultImage)['og'] ?? [];
    $expectedTwitterDefault = $ogManager->ensureVariants($ogDefaultImage)['twitter'] ?? [];
    $homeHtml = $renderRoute('de/home');
    $check(str_contains($homeHtml, '<link rel="canonical" href="https://example.test/de/home">')
        && str_contains($homeHtml, '<meta property="og:url" content="https://example.test/de/home">'),
        'Canonical und og:url sind absolute URLs');
    $check(str_contains($homeHtml, '<meta property="og:image" content="' . e(absolute_media_url($expectedOgDefault['path'] ?? '')) . '">')
        && str_contains($homeHtml, '<meta name="twitter:image" content="' . e(absolute_media_url($expectedTwitterDefault['path'] ?? '')) . '">'),
        'Ohne Seitenbild gewinnt das OG-Standardbild vor dem Header-Standard');
    $check(str_contains($homeHtml, '<meta property="og:site_name" content="Hess Sailcoaching &amp; Partner">')
        && str_contains($homeHtml, '<meta property="og:description" content="Standardbeschreibung &amp; mehr">')
        && str_contains($homeHtml, '<meta name="twitter:site" content="@hess_sail">'),
        'OG-Settings werden escaped und Twitter/X-Name ausgegeben');
    $check(str_contains($homeHtml, '<meta property="og:locale" content="de_DE">')
        && str_contains($homeHtml, '<meta property="og:locale:alternate" content="en_US">')
        && str_contains($homeHtml, '<meta property="og:type" content="website">')
        && str_contains($homeHtml, '<meta name="twitter:card" content="summary_large_image">'),
        'DE-Locale, Seitentyp und Twitter-Card werden ausgegeben');
    $expectedWidth = (int) ($expectedOgDefault['width'] ?? 0);
    $expectedHeight = (int) ($expectedOgDefault['height'] ?? 0);
    $check($expectedWidth > 0 && $expectedHeight > 0
        && str_contains($homeHtml, '<meta property="og:image:width" content="' . $expectedWidth . '">')
        && str_contains($homeHtml, '<meta property="og:image:height" content="' . $expectedHeight . '">')
        && str_contains($homeHtml, '<meta property="og:image:type" content="' . e((string) ($expectedOgDefault['mime'] ?? '')) . '">'),
        'OG-Bildabmessungen und MIME-Typ stammen aus der tatsaechlichen Datei');

    $homePage = $pages->findById($homeId);
    $homeTranslations = [];
    foreach (['de', 'en'] as $language) {
        $translation = $homePage['translations'][$language];
        $homeTranslations[$language] = [
            'title' => $translation['title'],
            'slug' => $translation['slug'],
            'header_image' => $pageImage,
            'content' => $translation['content'],
            'meta_description' => $language === 'de' ? 'Seitenbeschreibung & "Zitat"' : $translation['meta_description'],
        ];
    }
    $pages->save($homePage, $homeTranslations, $homeId);
    $expectedPageImage = $ogManager->ensureVariants($pageImage)['og'] ?? [];
    $homeHtml = $renderRoute('de/home');
    $check(str_contains($homeHtml, '<meta property="og:image" content="' . e(absolute_media_url($expectedPageImage['path'] ?? '')) . '">'),
        'Eigenes Headerbild der Seite hat Vorrang vor allen OG-Standardbildern');
    $check(str_contains($homeHtml, '<meta property="og:description" content="Seitenbeschreibung &amp; &quot;Zitat&quot;">'),
        'Seiten-Meta-Beschreibung hat Vorrang und wird escaped');

    $homeHtml = $renderRoute('en/home');
    $check(str_contains($homeHtml, '<meta property="og:locale" content="en_US">')
        && str_contains($homeHtml, '<meta property="og:locale:alternate" content="de_DE">')
        && str_contains($homeHtml, '<link rel="canonical" href="https://example.test/en/home">'),
        'EN-Seiten erhalten eigene Locale und Canonical-URL');
    $eventHtml = $renderRoute('de/training/gardasee');
    $check(str_contains($eventHtml, '<meta property="og:type" content="article">'), 'Veranstaltungsseiten verwenden den OG-Typ article');

    $homePage = $pages->findById($homeId);
    foreach (['de', 'en'] as $language) {
        $translation = $homePage['translations'][$language];
        $homeTranslations[$language] = [
            'title' => $translation['title'],
            'slug' => $translation['slug'],
            'header_image' => null,
            'content' => $translation['content'],
            'meta_description' => '',
        ];
    }
    $pages->save($homePage, $homeTranslations, $homeId);
    $settings->saveMany(['og_default_image' => '']);
    $expectedHeaderImage = $ogManager->ensureVariants($defaultHeaderImage)['og'] ?? [];
    $homeHtml = $renderRoute('de/home');
    $check(str_contains($homeHtml, '<meta property="og:image" content="' . e(absolute_media_url($expectedHeaderImage['path'] ?? '')) . '">'),
        'Ohne Seiten- und OG-Standardbild greift der Header-Standard');

    $settings->saveMany(['og_default_image' => 'uploads/headers/fehlt.png', 'default_header_image' => '']);
    $expectedLogoImage = $ogManager->ensureVariants('assets/images/logo.png')['og'] ?? [];
    $homeHtml = $renderRoute('de/home');
    $check(str_contains($homeHtml, '<meta property="og:image" content="' . e(absolute_media_url($expectedLogoImage['path'] ?? '')) . '">'),
        'Ungueltige oder fehlende Bilder blockieren den Logo-Fallback nicht');

    $settings->saveMany(['og_default_image' => $externalUrl]);
    $homeHtml = $renderRoute('de/home');
    $check(str_contains($homeHtml, '<meta property="og:image" content="https://example.com/social.jpg?x=1&amp;y=2">')
        && !str_contains($homeHtml, 'property="og:image:width"'),
        'Externe OG-URLs werden escaped und ohne leere Dimensions-Tags ausgegeben');
} finally {
    foreach ($createdHeaderFiles as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    if (is_dir($ogTestDirectory)) {
        foreach (glob($ogTestDirectory . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($ogTestDirectory);
    }
}

echo "\n$checks Prüfungen, $failures Fehler.\n";
exit($failures > 0 ? 1 : 0);
