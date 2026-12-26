<?php

declare(strict_types=1);

use HessSailcoaching\Database;
use HessSailcoaching\HtmlSanitizer;
use HessSailcoaching\PageRepository;
use HessSailcoaching\SettingsRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

$file = ROOT_PATH . '/database/content/site-content.json';
if (!is_file($file)) {
    fwrite(STDERR, "database/content/site-content.json fehlt.\n");
    exit(1);
}
$content = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
Database::migrate();

$pages = new PageRepository();
$settings = new SettingsRepository();
$sanitizer = new HtmlSanitizer();
$definitions = [];
foreach ($content['pages'] as $definition) {
    $definitions[$definition['key']] = $definition;
}

$idMap = [];
$visiting = [];
$importPage = function (string $key) use (&$importPage, &$idMap, &$visiting, $definitions, $pages, $sanitizer): int {
    if (isset($idMap[$key])) {
        return $idMap[$key];
    }
    if (isset($visiting[$key])) {
        throw new RuntimeException('Zyklische Seitenhierarchie bei ' . $key);
    }
    if (!isset($definitions[$key])) {
        throw new RuntimeException('Seiten-Definition fehlt: ' . $key);
    }
    $visiting[$key] = true;
    $definition = $definitions[$key];
    $parentId = !empty($definition['parent_key']) ? $importPage($definition['parent_key']) : null;

    $de = $definition['translations']['de'];
    $existing = $pages->findBySlug('de', $de['slug'], false);
    $id = $existing ? (int) $existing['id'] : null;
    $pageData = [
        'parent_id' => $parentId,
        'page_type' => $definition['page_type'],
        'position' => $definition['position'],
        'is_published' => $definition['is_published'],
        'show_in_menu' => $definition['show_in_menu'],
        'show_registration' => $definition['show_registration'],
        'event_start' => $definition['event_start'],
        'event_end' => $definition['event_end'],
        'location' => $definition['location'],
    ];
    $translations = [];
    foreach (['de', 'en'] as $language) {
        $translation = $definition['translations'][$language];
        if (strlen($translation['slug']) > 191 || !preg_match('#^[a-z0-9]+(?:[/-][a-z0-9]+)*$#', $translation['slug'])) {
            throw new RuntimeException('Ungültiger Slug: ' . $translation['slug']);
        }
        $translations[$language] = [
            'title' => $translation['title'],
            'slug' => $translation['slug'],
            'header_image' => $translation['header_image'],
            'content' => $sanitizer->sanitize($translation['content']),
            'meta_description' => $translation['meta_description'],
        ];
    }

    $idMap[$key] = $pages->save($pageData, $translations, $id);
    unset($visiting[$key]);
    echo ($id ? 'Aktualisiert' : 'Importiert') . ': ' . $de['title'] . ' #' . $idMap[$key] . "\n";
    return $idMap[$key];
};

foreach (array_keys($definitions) as $key) {
    $importPage($key);
}

$settingValues = $content['settings'];
$settingValues['footer_de'] = $sanitizer->sanitize($settingValues['footer_de'] ?? '');
$settingValues['footer_en'] = $sanitizer->sanitize($settingValues['footer_en'] ?? '');
$settingValues['social_links'] = json_encode($settingValues['social_links'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$settings->saveMany($settingValues);

$events = array_filter($content['pages'], static fn (array $page): bool => $page['page_type'] === 'event');
$withRegistration = array_filter($events, static fn (array $page): bool => (bool) $page['show_registration']);
echo "\n" . count($idMap) . ' Seiten importiert, ' . count($events) . ' Veranstaltungen, '
    . count($withRegistration) . " mit Anmeldeformular.\n";
echo 'Anmelde-Empfänger: ' . ($settingValues['registration_recipient'] ?? '') . "\n";
