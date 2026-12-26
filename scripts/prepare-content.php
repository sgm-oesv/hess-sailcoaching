<?php

declare(strict_types=1);

use HessSailcoaching\HtmlSanitizer;

require dirname(__DIR__) . '/src/bootstrap.php';

$sourceFile = ROOT_PATH . '/research/site-content.json';
$targetFile = ROOT_PATH . '/database/content/site-content.json';
$assetsFile = ROOT_PATH . '/database/content/assets.json';
if (!is_file($sourceFile)) {
    fwrite(STDERR, "research/site-content.json fehlt. Bitte zuerst den öffentlichen Content-Crawl bereitstellen.\n");
    exit(1);
}

$data = json_decode(file_get_contents($sourceFile), true, 512, JSON_THROW_ON_ERROR);
$pagesByUrl = [];
foreach ($data['pages'] as $page) {
    $pagesByUrl[$page['url']] = $page;
}

$slugFromUrl = static function (string $url, string $language): string {
    $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
    if (str_starts_with($path, $language . '/')) {
        $path = substr($path, strlen($language) + 1);
    }
    $slug = slugify($path);
    if (strlen($slug) > 191) {
        $slug = rtrim(substr($slug, 0, 180), '- /') . '-' . substr(hash('sha256', $slug), 0, 8);
    }
    return $slug;
};
$cleanTitle = static function (?string $title): string {
    $title = html_entity_decode(trim((string) $title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $parts = preg_split('/\s*:\s*/', $title, 2);
    return trim($parts[0] ?? $title);
};
$normalizeUrl = static function (string $url): string {
    $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return rtrim($url, '/') . '/';
};

$canonical = [];
$linkMap = [];
$keyByDeSlug = [];
foreach ($data['pagePairings'] as $pair) {
    $de = $pagesByUrl[$pair['deUrl']] ?? null;
    $en = $pagesByUrl[$pair['enUrl']] ?? null;
    if (!$de || !$en) {
        continue;
    }
    $deSlug = $slugFromUrl($pair['deUrl'], 'de');
    $enSlug = $slugFromUrl($pair['enUrl'], 'en');
    $key = $pair['typo3PageId'];
    $keyByDeSlug[$deSlug] = $key;
    $canonical[] = [
        'key' => $key,
        'pair' => $pair,
        'de' => $de,
        'en' => $en,
        'de_slug' => $deSlug,
        'en_slug' => $enSlug,
    ];
    foreach ($pair['members'] as $member) {
        $language = $member['lang'] === 'en' ? 'en' : 'de';
        $slug = $language === 'en' ? $enSlug : $deSlug;
        $linkMap[$normalizeUrl($member['url'])] = '/' . $language . '/' . $slug;
    }
    $linkMap[$normalizeUrl($pair['deUrl'])] = '/de/' . $deSlug;
    $linkMap[$normalizeUrl($pair['enUrl'])] = '/en/' . $enSlug;
}

$assetUrls = [];
$warnings = [];
$addAsset = static function (?string $url) use (&$assetUrls): void {
    if ($url && str_contains($url, 'hess-sailcoaching.com/fileadmin/')) {
        $assetUrls[$url] = true;
    }
};
$absoluteUrl = static function (string $url, array $page) use ($data): string {
    $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) || str_starts_with($url, '#')) {
        return $url;
    }
    $base = $page['baseHref'] ?? $data['site']['baseUrl'] ?? 'https://hess-sailcoaching.com/';
    if (str_starts_with($url, '//')) {
        return 'https:' . $url;
    }
    if (str_starts_with($url, '/')) {
        $parts = parse_url($base);
        return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? 'hess-sailcoaching.com') . $url;
    }
    return rtrim($base, '/') . '/' . ltrim($url, '/');
};

$headerImage = static function (array $page, bool $isHome) use ($addAsset): ?string {
    $candidates = [];
    foreach ($page['headerImages'] ?? [] as $image) {
        $src = $image['src'] ?? '';
        if (!str_contains($src, '/fileadmin/') || str_contains($src, '/Logos/') || str_contains($src, '/Flags/')) {
            continue;
        }
        if (!preg_match('/\.(jpe?g|png|webp)($|\?)/i', $src)) {
            continue;
        }
        $candidates[] = $src;
    }
    if (!$candidates) {
        return null;
    }
    if ($isHome) {
        foreach ($candidates as $src) {
            if (str_contains($src, 'Palamos3')) {
                $addAsset($src);
                return $src;
            }
        }
    }
    $addAsset($candidates[0]);
    return $candidates[0];
};

$sanitizer = new HtmlSanitizer();
$cleanContent = static function (array $page) use (
    $absoluteUrl,
    $normalizeUrl,
    $linkMap,
    $addAsset,
    $sanitizer,
    &$warnings
): string {
    $html = (string) ($page['mainHtml'] ?? '');
    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML(
        '<?xml encoding="UTF-8"><html><body><div id="import-root">' . $html . '</div></body></html>',
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($document);

    foreach ($xpath->query('//nav | //*[@id="sidemenu"] | //*[contains(concat(" ", normalize-space(@class), " "), " footer-section ")]') ?: [] as $node) {
        $node->parentNode?->removeChild($node);
    }
    foreach ($xpath->query('//form') ?: [] as $form) {
        $form->parentNode?->removeChild($form);
    }
    foreach ($xpath->query('//*[contains(@class, "powermail")]') ?: [] as $node) {
        $node->removeAttribute('class');
    }
    foreach ($xpath->query('//img[@src]') ?: [] as $image) {
        $src = $absoluteUrl($image->getAttribute('src'), $page);
        $image->setAttribute('src', $src);
        $addAsset($src);
    }
    $anchors = iterator_to_array($xpath->query('//a[@href]') ?: []);
    foreach ($anchors as $anchor) {
        $href = $absoluteUrl($anchor->getAttribute('href'), $page);
        if (str_contains($href, 'hess-sailcoaching.com/typo3/')) {
            $anchor->parentNode?->removeChild($anchor);
            continue;
        }
        $normalized = $normalizeUrl($href);
        if (isset($linkMap[$normalized])) {
            $anchor->setAttribute('href', $linkMap[$normalized]);
            continue;
        }
        $anchor->setAttribute('href', $href);
        if (str_contains($href, 'hess-sailcoaching.com/fileadmin/')) {
            $addAsset($href);
        } elseif (str_contains($href, 'hess-sailcoaching.com/') && !preg_match('/\.(jpe?g|png|webp|gif|pdf)($|\?)/i', $href)) {
            $warnings[] = 'Interner Link ohne neues Ziel: ' . $href;
        }
    }

    $root = $document->getElementById('import-root');
    $cleanHtml = '';
    if ($root) {
        foreach ($root->childNodes as $child) {
            $cleanHtml .= $document->saveHTML($child);
        }
    }

    $guidelines = '';
    $seenGroups = [];
    foreach ($page['forms'] ?? [] as $form) {
        foreach ($form['fieldGroups'] ?? [] as $group) {
            $text = html_entity_decode(strip_tags((string) ($group['text'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = preg_replace('/^class="[^"]*">\s*/', '', trim($text)) ?? '';
            $text = trim($text);
            if (mb_strlen($text) < 180 || str_contains($text, 'Diese Feld nicht') || isset($seenGroups[md5($text)])) {
                continue;
            }
            $seenGroups[md5($text)] = true;
            $paragraphs = [];
            foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, 'class=') || preg_match('/^(Name|Address|EMAIL|Geburtsdatum|Bootsklasse|Charterboat|Welcher Kurstermin)/i', $line)) {
                    continue;
                }
                $paragraphs[] = '<p>' . e($line) . '</p>';
            }
            if ($paragraphs) {
                $guidelines .= '<div class="participation-guidelines">' . implode('', $paragraphs) . '</div>';
            }
        }
    }

    return $sanitizer->sanitize($cleanHtml . $guidelines);
};

$eventData = [
    'page_297' => ['2026-01-15', '2026-05-10', 'Palamos, Club de Vela Palamos'],
    'page_296' => ['2026-11-15', '2027-05-17', 'Palamos, Club de Vela Palamos'],
    'page_301' => ['2026-09-27', '2026-10-04', 'Gardasee, Circolo Vela Arco, ITA'],
    'page_300' => ['2026-10-05', '2026-10-26', 'Gardasee, Circolo Vela Arco'],
    'page_299' => ['2026-06-04', '2026-06-25', 'Gardasee, Circolo Vela Arco'],
    'page_298' => ['2026-06-04', '2026-06-25', 'Gardasee, Circolo Vela Arco'],
    'page_293' => ['2026-11-15', '2027-05-17', 'Palamos, Club de Vela Palamos'],
    'page_287' => ['2026-10-05', '2026-10-26', 'Gardasee, Circolo Vela Arco'],
    'page_291' => ['2026-01-15', '2026-05-10', 'Palamos, Club de Vela Palamos'],
    'page_283' => ['2026-05-14', '2026-05-25', 'Attersee, SVWYS, Weyregg'],
    'page_281' => ['2026-07-31', '2026-08-08', 'Reschensee'],
    'page_278' => ['2026-09-27', '2026-10-04', 'Gardasee, Circolo Vela Arco'],
];

$importPages = [];
$positions = [];
$topLevelPositions = ['home' => 1, 'training' => 2, 'ueber-mich' => 3, 'kontakt' => 4];
$defaultHeader = null;
foreach ($canonical as $item) {
    $de = $item['de'];
    $en = $item['en'];
    $deSlug = $item['de_slug'];
    $depth = substr_count($deSlug, '/') + 1;
    $type = $depth >= 3 ? 'event' : 'page';
    $parentSlug = null;
    if ($depth === 2) {
        $parentSlug = 'training';
    } elseif ($depth >= 3) {
        $segments = explode('/', $deSlug);
        $parentSlug = $segments[0] . '/' . $segments[1];
    }
    $parentKey = $parentSlug !== null ? ($keyByDeSlug[$parentSlug] ?? null) : null;
    if ($parentSlug !== null && $parentKey === null) {
        $warnings[] = 'Übergeordnete Seite nicht gefunden: ' . $parentSlug;
    }
    $positionKey = $parentKey ?? 'root';
    $positions[$positionKey] = ($positions[$positionKey] ?? 0) + 1;
    $position = $parentKey === null
        ? ($topLevelPositions[$deSlug] ?? $positions[$positionKey])
        : $positions[$positionKey];

    $deTitle = $cleanTitle($de['title'] ?? '');
    $enTitle = $cleanTitle($en['title'] ?? '');
    $isHome = $deSlug === 'home';
    $deHeader = $headerImage($de, $isHome);
    $enHeader = $headerImage($en, $isHome);
    if ($isHome) {
        $defaultHeader = $deHeader;
    }

    $event = $eventData[$item['key']] ?? [null, null, null];
    if ($type === 'event' && !isset($eventData[$item['key']])) {
        $warnings[] = 'Termindaten manuell prüfen: ' . $item['key'] . ' ' . $deTitle;
    }
    $showRegistration = !empty($de['forms']) || !empty($en['forms']);
    $importPages[] = [
        'key' => $item['key'],
        'parent_key' => $parentKey,
        'page_type' => $type,
        'position' => $position,
        'is_published' => 1,
        'show_in_menu' => 1,
        'show_registration' => $showRegistration ? 1 : 0,
        'event_start' => $type === 'event' ? $event[0] : null,
        'event_end' => $type === 'event' ? $event[1] : null,
        'location' => $type === 'event' ? $event[2] : null,
        'translations' => [
            'de' => [
                'title' => $deTitle,
                'slug' => $deSlug,
                'header_image' => $deHeader,
                'content' => $cleanContent($de),
                'meta_description' => mb_strimwidth($de['metaDescription'] ?: $deTitle . ' | Hess Sailcoaching', 0, 255, ''),
                'source_url' => $de['url'],
            ],
            'en' => [
                'title' => $enTitle,
                'slug' => $item['en_slug'],
                'header_image' => $enHeader,
                'content' => $cleanContent($en),
                'meta_description' => mb_strimwidth($en['metaDescription'] ?: $enTitle . ' | Hess Sailcoaching', 0, 255, ''),
                'source_url' => $en['url'],
            ],
        ],
    ];

    foreach ([$de, $en] as $page) {
        foreach ($page['links']['documents'] ?? [] as $document) {
            $url = $document['absoluteUrl'] ?? $document['url'] ?? $document['href'] ?? null;
            $addAsset($url);
        }
    }
}

$footerDe = $data['site']['footer']['de']['text'] ?? 'Hess Sailcoaching';
$footerEn = $data['site']['footer']['en']['text'] ?? $footerDe;
$recipient = '';
if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $footerDe, $matches)) {
    $recipient = strtolower($matches[0]);
}
$socialLinks = [];
foreach ($data['site']['socialMedia'] ?? [] as $social) {
    $socialLinks[] = [
        'platform' => strtolower((string) ($social['platform'] ?? 'web')),
        'url' => $social['url'] ?? '',
    ];
}
$logo = $data['site']['header']['logo']['src'] ?? null;
$favicon = $data['site']['header']['favicon'] ?? null;
$addAsset($logo);
$addAsset($favicon);
$addAsset($defaultHeader);

$normalized = [
    'metadata' => [
        'source' => $data['metadata']['source'] ?? 'https://hess-sailcoaching.com/',
        'generatedAt' => date('c'),
        'canonicalPages' => count($importPages),
        'warnings' => array_values(array_unique($warnings)),
    ],
    'settings' => [
        'footer_de' => '<p>' . e($footerDe) . '</p>',
        'footer_en' => '<p>' . e($footerEn) . '</p>',
        'registration_recipient' => $recipient,
        'consent_text_de' => 'Ich bin mit der Verarbeitung meiner Angaben zur Bearbeitung dieser Anmeldung einverstanden und akzeptiere die Allgemeinen Teilnehmerrichtlinien. *',
        'consent_text_en' => 'I consent to the processing of my data for handling this registration and accept the general terms and conditions of participation. *',
        'social_links' => $socialLinks,
        'default_header_image' => $defaultHeader,
    ],
    'assets' => [
        'logo' => $logo,
        'favicon' => $favicon,
    ],
    'pages' => $importPages,
];

file_put_contents($targetFile, json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
file_put_contents($assetsFile, json_encode([
    'urls' => array_keys($assetUrls),
    'logo' => $logo,
    'favicon' => $favicon,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

echo count($importPages) . " kanonische Seiten vorbereitet.\n";
echo count($assetUrls) . " Dateien für den Download erfasst.\n";
echo count($normalized['metadata']['warnings']) . " Prüfhinweise.\n";
foreach ($normalized['metadata']['warnings'] as $warning) {
    echo "- $warning\n";
}
