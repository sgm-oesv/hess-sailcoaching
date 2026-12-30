<?php

declare(strict_types=1);

use HessSailcoaching\Auth;
use HessSailcoaching\Database;
use HessSailcoaching\HtmlSanitizer;
use HessSailcoaching\PageRepository;
use HessSailcoaching\SettingsRepository;

/*
 * Temporäres Web-Setup für Hosting-Pakete ohne SSH.
 * Voraussetzung: SETUP_TOKEN mit mindestens 32 Zeichen in der .env.
 * Mehrere Admin-Benutzer können nacheinander angelegt werden.
 * Nach der Installation setup.lock stehen lassen und diese Datei löschen.
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';

$lockFile = $root . '/storage/setup.lock';
$setupToken = getenv('SETUP_TOKEN');
$setupToken = is_string($setupToken) ? $setupToken : '';
$locked = is_file($lockFile);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

// Ohne langen Token oder nach dem Abschließen nicht einmal die Setup-Seite preisgeben.
if (strlen($setupToken) < 32 || $locked) {
    http_response_code(404);
    echo 'Not found';
    exit;
}

function setup_escape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function setup_post_string(string $key, bool $trim = true): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }

    return $trim ? trim($value) : $value;
}

function setup_diagnose(): array
{
    $rows = [
        ['PHP-Version', PHP_VERSION],
    ];

    try {
        $pdo = Database::connection();
        $rows[] = ['Datenbankverbindung', 'OK (' . Database::driver() . ')'];
        foreach (['pages', 'page_translations', 'settings', 'admin_users', 'registrations', 'auth_attempts'] as $table) {
            try {
                $count = $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
                $rows[] = ['Tabelle ' . $table, 'OK – ' . (int) $count . ' Einträge'];
            } catch (Throwable $exception) {
                $rows[] = ['Tabelle ' . $table, 'FEHLER – ' . $exception->getMessage()];
            }
        }
    } catch (Throwable $exception) {
        $rows[] = ['Datenbankverbindung', 'FEHLER – ' . $exception->getMessage()];
    }

    return $rows;
}

function setup_import_content(): array
{
    $file = ROOT_PATH . '/database/content/site-content.json';
    if (!is_file($file)) {
        throw new RuntimeException('database/content/site-content.json fehlt.');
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

    return [
        'pages' => count($idMap),
        'events' => count($events),
        'registration_events' => count($withRegistration),
    ];
}

function setup_disable(string $lockFile): void
{
    $directory = dirname($lockFile);
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Das Storage-Verzeichnis konnte nicht erstellt werden.');
    }

    $handle = fopen($lockFile, 'wb');
    if ($handle === false) {
        throw new RuntimeException('Die Setup-Sperrdatei konnte nicht geschrieben werden.');
    }
    $written = fwrite($handle, 'Setup deaktiviert am ' . date('c') . "\n");
    $closed = fclose($handle);
    if ($written === false || !$closed) {
        throw new RuntimeException('Die Setup-Sperrdatei konnte nicht vollständig geschrieben werden.');
    }
}

$message = '';
$error = '';
$diagnosis = null;
$importResult = null;
$adminEmail = setup_post_string('admin_email');
$adminName = setup_post_string('admin_name');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = setup_post_string('action');
    $submittedToken = setup_post_string('setup_token');

    if ($submittedToken === '' || !hash_equals($setupToken, $submittedToken)) {
        http_response_code(403);
        $error = 'Zugriff verweigert. Bitte das korrekte Setup-Token eingeben.';
    } else {
        try {
            switch ($action) {
                case 'diagnose':
                    $diagnosis = setup_diagnose();
                    $message = 'Diagnose ausgeführt.';
                    break;

                case 'migrate':
                    Database::migrate();
                    $message = 'Datenbankschema ist angelegt beziehungsweise aktuell.';
                    break;

                case 'import':
                    if (setup_post_string('confirm_import') !== 'yes') {
                        throw new RuntimeException('Bitte bestätigen Sie Backup und Import ausdrücklich.');
                    }
                    $pageCount = (int) Database::connection()->query('SELECT COUNT(*) FROM pages')->fetchColumn();
                    if ($pageCount > 0 && setup_post_string('confirm_overwrite') !== 'yes') {
                        throw new RuntimeException('Es sind bereits Seiten vorhanden. Bitte bestätigen Sie zusätzlich, dass vorhandene Inhalte aktualisiert werden dürfen.');
                    }
                    $importResult = setup_import_content();
                    $message = 'Inhalte wurden importiert beziehungsweise aktualisiert.';
                    break;

                case 'create_admin':
                    if ($adminName === '') {
                        throw new InvalidArgumentException('Bitte geben Sie einen Namen ein.');
                    }
                    if (mb_strlen($adminName) > 190) {
                        throw new InvalidArgumentException('Der Name darf höchstens 190 Zeichen lang sein.');
                    }
                    $password = setup_post_string('admin_password', false);
                    $confirmation = setup_post_string('admin_password_confirm', false);
                    if ($password !== $confirmation) {
                        throw new InvalidArgumentException('Die Admin-Passwörter stimmen nicht überein.');
                    }
                    (new Auth())->createUser($adminEmail, $adminName, $password);
                    $message = 'Admin-Benutzer wurde angelegt. Sie können weitere Admin-Benutzer anlegen oder das Setup deaktivieren.';
                    $adminEmail = '';
                    $adminName = '';
                    break;

                case 'disable':
                    setup_disable($lockFile);
                    $locked = true;
                    $message = 'Setup ist deaktiviert. Löschen Sie jetzt public/setup.php und entfernen Sie SETUP_TOKEN aus der .env.';
                    break;

                default:
                    throw new InvalidArgumentException('Unbekannter Setup-Schritt.');
            }
        } catch (Throwable $exception) {
            error_log('Web-Setup ' . $action . ': ' . get_class($exception) . ': ' . $exception->getMessage());
            http_response_code(500);
            // Nur nach erfolgreicher Token-Authentifizierung anzeigen; kein Stack-Trace.
            $error = $exception->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>Temporäres Setup – Hess Sailcoaching</title>
    <style>
        body{font:16px/1.5 system-ui,sans-serif;max-width:850px;margin:2rem auto;padding:0 1rem;color:#17242d;background:#f5f7f8}main{background:#fff;padding:2rem;border-radius:12px;box-shadow:0 2px 12px #0001}h1{font-size:1.6rem}section{border-top:1px solid #dce3e6;margin-top:1.5rem;padding-top:1.2rem}label{display:block;margin:.7rem 0}input[type=email],input[type=text],input[type=password]{box-sizing:border-box;width:100%;max-width:32rem;padding:.6rem;border:1px solid #9aaab2;border-radius:4px}button{padding:.65rem 1rem;margin:.25rem .25rem .25rem 0;cursor:pointer}.danger{background:#8b1e2d;color:#fff;border:0}.ok{padding:.8rem;background:#e5f5e9;color:#175d2b}.error{padding:.8rem;background:#fdebec;color:#8b1e2d}.warning{padding:.8rem;background:#fff4d6;color:#6b4b00}table{border-collapse:collapse;width:100%;margin-top:1rem}td,th{text-align:left;padding:.45rem;border-bottom:1px solid #dce3e6;vertical-align:top}code{word-break:break-word}.small{font-size:.9rem;color:#4c5d66}
    </style>
</head>
<body>
<main>
    <h1>Temporäres Setup – Hess Sailcoaching</h1>
    <p class="warning"><strong>Token-geschütztes Setup.</strong> Während des Setups können mehrere Admin-Benutzer nacheinander angelegt werden. Nach dem letzten Schritt muss die Seite deaktiviert und die Datei <code>public/setup.php</code> gelöscht werden.</p>

    <?php if ($message !== ''): ?><p class="ok"><?= setup_escape($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="error"><?= setup_escape($error) ?></p><?php endif; ?>

    <?php if ($diagnosis !== null): ?>
        <table>
            <thead><tr><th>Prüfung</th><th>Ergebnis</th></tr></thead>
            <tbody>
            <?php foreach ($diagnosis as $row): ?><tr><td><?= setup_escape($row[0]) ?></td><td><?= setup_escape($row[1]) ?></td></tr><?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($importResult !== null): ?>
        <p class="ok"><?= (int) $importResult['pages'] ?> Seiten, <?= (int) $importResult['events'] ?> Veranstaltungen, davon <?= (int) $importResult['registration_events'] ?> mit Anmeldeformular importiert.</p>
    <?php endif; ?>

    <?php if (!$locked): ?>
    <form method="post" action="" autocomplete="off">
        <label>Setup-Token (mindestens 32 Zeichen)
            <input type="password" name="setup_token" required minlength="32" autocomplete="off">
        </label>
        <p class="small">Das Token steht in der .env als <code>SETUP_TOKEN</code>. Es wird bei jedem Schritt erneut benötigt und nicht in der URL übertragen.</p>

        <section>
            <h2>1. Verbindung und Tabellen prüfen</h2>
            <button type="submit" name="action" value="diagnose" formnovalidate>Diagnose ausführen</button>
        </section>

        <section>
            <h2>2. Datenbankschema anlegen</h2>
            <p class="small">Vorher bitte ein Backup der Datenbank erstellen, falls bereits Daten vorhanden sind.</p>
            <button type="submit" name="action" value="migrate" formnovalidate>Schema jetzt anlegen/aktualisieren</button>
        </section>

        <section>
            <h2>3. Inhalte importieren</h2>
            <label><input type="checkbox" name="confirm_import" value="yes"> Ich habe ein Backup und möchte die mitgelieferten Inhalte importieren.</label>
            <label><input type="checkbox" name="confirm_overwrite" value="yes"> Falls bereits Seiten vorhanden sind, dürfen diese und die Einstellungen aktualisiert werden.</label>
            <button type="submit" name="action" value="import" formnovalidate>Inhalte jetzt importieren</button>
        </section>

        <section>
            <h2>4. Admin-Benutzer anlegen</h2>
            <p class="small">Diesen Schritt können Sie wiederholen, um weitere Admin-Benutzer anzulegen. Eine bereits verwendete E-Mail-Adresse wird nicht überschrieben.</p>
            <label>E-Mail-Adresse <input type="email" name="admin_email" value="<?= setup_escape($adminEmail) ?>" autocomplete="off" required></label>
            <label>Name <input type="text" name="admin_name" value="<?= setup_escape($adminName) ?>" autocomplete="off" required></label>
            <label>Passwort (mindestens 12 Zeichen) <input type="password" name="admin_password" minlength="12" autocomplete="new-password" required></label>
            <label>Passwort wiederholen <input type="password" name="admin_password_confirm" minlength="12" autocomplete="new-password" required></label>
            <button type="submit" name="action" value="create_admin">Admin-Benutzer jetzt anlegen</button>
        </section>

        <section>
            <h2>5. Setup abschließen</h2>
            <p class="small">Erst wenn keine weiteren Admin-Benutzer mehr angelegt werden sollen: Danach reagiert diese Seite mit 404. Löschen Sie anschließend <code>public/setup.php</code> und den Eintrag <code>SETUP_TOKEN</code> aus der <code>.env</code>.</p>
            <button class="danger" type="submit" name="action" value="disable" formnovalidate>Setup jetzt dauerhaft deaktivieren</button>
        </section>
    </form>
    <?php endif; ?>
</main>
</body>
</html>
