<?php

declare(strict_types=1);

use HessSailcoaching\Config;
use HessSailcoaching\Database;
use HessSailcoaching\Mailer;
use HessSailcoaching\MailTemplateRenderer;
use HessSailcoaching\OpenGraphImageManager;
use HessSailcoaching\PageRepository;
use HessSailcoaching\PublicController;
use HessSailcoaching\RegistrationRepository;
use HessSailcoaching\RegistrationService;
use HessSailcoaching\SettingsRepository;
use HessSailcoaching\UploadManager;

putenv('APP_ENV=testing');
putenv('APP_BASE_URL=https://example.test');
putenv('DB_DRIVER=sqlite');
putenv('DB_SQLITE_PATH=storage/feature-test.sqlite');
putenv('MAIL_TRANSPORT=array');
putenv('MAIL_FROM_ADDRESS=sender@example.com');
putenv('MAIL_FROM_NAME=Hess Sailcoaching');

$databasePath = dirname(__DIR__) . '/storage/feature-test.sqlite';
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

$createdPdfFiles = [];
$makePdf = static function () use (&$createdPdfFiles): string {
    $directory = ROOT_PATH . '/public/uploads/documents';
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('PDF-Testverzeichnis konnte nicht erstellt werden.');
    }
    $filename = bin2hex(random_bytes(16)) . '.pdf';
    $destination = $directory . '/' . $filename;
    file_put_contents($destination, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
    $createdPdfFiles[] = $destination;
    return 'uploads/documents/' . $filename;
};
$ogDirectory = sys_get_temp_dir() . '/hess-feature-og-' . bin2hex(random_bytes(6));
$pages = null;
$settings = null;

try {
    Database::migrate();
    $check(true, 'SQLite-Migration mit PDF-Feld ausgeführt');

    $settings = new SettingsRepository();
    $settings->saveMany([
        'registration_recipient' => 'office@example.com',
        'consent_text_de' => 'Einwilligung DE',
        'consent_text_en' => 'Consent EN',
        'footer_de' => '',
        'footer_en' => '',
        'social_links' => '[]',
        'default_header_image' => '',
        'og_default_image' => '',
    ]);
    $pages = new PageRepository();
    $homeId = $pages->save([
        'page_type' => 'page', 'position' => 1, 'is_published' => 1, 'show_in_menu' => 1, 'show_registration' => 0,
    ], [
        'de' => ['title' => 'Home', 'slug' => 'home', 'content' => '<p>Home</p>', 'header_image' => null, 'meta_description' => ''],
        'en' => ['title' => 'Home', 'slug' => 'home', 'content' => '<p>Home</p>', 'header_image' => null, 'meta_description' => ''],
    ]);
    $eventId = $pages->save([
        'page_type' => 'event', 'parent_id' => $homeId, 'position' => 2, 'is_published' => 1,
        'show_in_menu' => 1, 'show_registration' => 1,
        'event_start' => date('Y-m-d', strtotime('+30 days')),
        'event_end' => date('Y-m-d', strtotime('+37 days')),
        'location' => 'Gardasee',
    ], [
        'de' => ['title' => 'Gardasee Camp', 'slug' => 'training/gardasee', 'content' => '<p>Training</p><div class="participation-guidelines"><p>Hinweise</p></div>', 'header_image' => null, 'meta_description' => ''],
        'en' => ['title' => 'Lake Garda Camp', 'slug' => 'training/lake-garda', 'content' => '<p>Training</p><div class="participation-guidelines"><p>Guidelines</p></div>', 'header_image' => null, 'meta_description' => ''],
    ]);

    $mailConfig = require ROOT_PATH . '/config/config.php';
    $mailConfig['mail']['transport'] = 'mail';
    Config::init($mailConfig);
    $capturedMail = null;
    $mailer = new Mailer(static function (string $to, string $subject, string $body, string $headers) use (&$capturedMail): bool {
        $capturedMail = ['to' => $to, 'subject' => $subject, 'body' => $body, 'headers' => $headers];
        return true;
    });
    $mailer->send('recipient@example.com', 'Ihre Anmeldung: Gardasee – Größe', 'Freundliche Grüße');
    $check(is_array($capturedMail) && $capturedMail['to'] === 'recipient@example.com'
        && $capturedMail['body'] === 'Freundliche Grüße' && str_contains($capturedMail['subject'], 'UTF-8')
        && str_contains($capturedMail['headers'], 'Content-Type: text/plain; charset=UTF-8')
        && str_contains($capturedMail['headers'], 'sender@example.com'),
        'Native Mail erzeugt UTF-8-Betreff, Text-Content-Type und Absender-Header');

    $mailFailed = false;
    try {
        (new Mailer(static function (string $to, string $subject, string $body, string $headers): bool {
            return false;
        }))->send('recipient@example.com', 'Test', 'Test');
    } catch (RuntimeException $exception) {
        $mailFailed = str_contains($exception->getMessage(), 'mail()');
    }
    $check($mailFailed, 'Rückgabewert false von mail() wird als Versandfehler gemeldet');

    $smtpConfig = $mailConfig;
    $smtpConfig['mail']['transport'] = 'smtp';
    $smtpConfig['mail']['smtp'] = [
        'host' => 'smtp.example.test',
        'port' => 587,
        'secure' => 'tls',
        'username' => 'smtp-user',
        'password' => 'fake-password',
        'timeout' => 12,
    ];
    Config::init($smtpConfig);
    $smtpMail = new class {
        public string $Host = '';
        public int $Port = 0;
        public int $Timeout = 0;
        public string $CharSet = '';
        public string $SMTPSecure = '';
        public bool $SMTPAutoTLS = false;
        public bool $SMTPAuth = false;
        public string $Username = '';
        public string $Password = '';
        public string $Subject = '';
        public string $Body = '';
        public string $ErrorInfo = '';
        public bool $fail = false;
        public bool $smtp = false;
        public bool $html = true;
        public array $from = [];
        public array $addresses = [];

        public function isSMTP(): void
        {
            $this->smtp = true;
        }

        public function setFrom(string $address, string $name): void
        {
            $this->from = [$address, $name];
        }

        public function addAddress(string $address): void
        {
            $this->addresses[] = $address;
        }

        public function isHTML(bool $html): void
        {
            $this->html = $html;
        }

        public function send(): bool
        {
            if ($this->fail) {
                throw new RuntimeException('Authentication failed for smtp-user fake-password');
            }
            return true;
        }
    };
    $smtpFactory = static fn (): object => $smtpMail;
    (new Mailer(null, $smtpFactory))->send('recipient@example.com', 'SMTP Test', 'SMTP Body');
    $check($smtpMail->smtp && $smtpMail->Host === 'smtp.example.test' && $smtpMail->Port === 587
        && $smtpMail->Timeout === 12 && $smtpMail->CharSet === 'UTF-8'
        && $smtpMail->SMTPSecure === 'tls' && $smtpMail->SMTPAutoTLS && $smtpMail->SMTPAuth
        && $smtpMail->Username === 'smtp-user' && $smtpMail->Password === 'fake-password'
        && $smtpMail->from === ['sender@example.com', 'Hess Sailcoaching']
        && $smtpMail->addresses === ['recipient@example.com']
        && $smtpMail->Subject === 'SMTP Test' && $smtpMail->Body === 'SMTP Body' && !$smtpMail->html,
        'SMTP übergibt Server, TLS, Zugangsdaten und Nachricht an PHPMailer');

    $smtpConfig['mail']['smtp']['secure'] = 'none';
    $smtpConfig['mail']['smtp']['username'] = '';
    $smtpConfig['mail']['smtp']['password'] = '';
    Config::init($smtpConfig);
    (new Mailer(null, $smtpFactory))->send('recipient@example.com', 'SMTP Test', 'SMTP Body');
    $check($smtpMail->SMTPSecure === '' && !$smtpMail->SMTPAutoTLS && !$smtpMail->SMTPAuth,
        'SMTP unterstützt none ohne automatische TLS- oder Authentifizierungsannahme');

    $smtpConfig['mail']['smtp']['secure'] = 'tls';
    $smtpConfig['mail']['smtp']['username'] = 'smtp-user';
    $smtpConfig['mail']['smtp']['password'] = 'fake-password';
    Config::init($smtpConfig);
    $smtpMail->fail = true;
    $smtpMail->ErrorInfo = 'Server details fake-password';
    $smtpError = '';
    try {
        (new Mailer(null, $smtpFactory))->send('recipient@example.com', 'SMTP Test', 'SMTP Body');
    } catch (RuntimeException $exception) {
        $smtpError = $exception->getMessage();
    }
    $check(str_contains($smtpError, 'SMTP-Versand fehlgeschlagen')
        && str_contains($smtpError, 'Authentication failed') && str_contains($smtpError, 'Server details')
        && !str_contains($smtpError, 'smtp-user') && !str_contains($smtpError, 'fake-password'),
        'SMTP-Fehler bleiben diagnosierbar und maskieren Zugangsdaten');

    $smtpConfig['mail']['smtp']['host'] = '';
    Config::init($smtpConfig);
    $smtpMail->fail = false;
    $smtpMail->smtp = false;
    $smtpHostError = '';
    try {
        (new Mailer(null, $smtpFactory))->send('recipient@example.com', 'SMTP Test', 'SMTP Body');
    } catch (RuntimeException $exception) {
        $smtpHostError = $exception->getMessage();
    }
    $check(str_contains($smtpHostError, 'SMTP-Host') && !$smtpMail->smtp,
        'Fehlender SMTP-Host wird vor dem Verbindungsaufbau abgelehnt');

    $symfonyConfig = $mailConfig;
    $symfonyConfig['mail']['transport'] = 'symfony';
    $symfonyConfig['mail']['smtp'] = [
        'host' => 'symfony.example.test',
        'port' => 465,
        'secure' => 'ssl',
        'username' => 'symfony-user',
        'password' => 'fake-symfony-password',
        'timeout' => 9,
    ];
    Config::init($symfonyConfig);
    $symfonyAdapter = new class {
        public array $settings = [];
        public string $to = '';
        public string $subject = '';
        public string $body = '';
        public bool $fail = false;

        public function send(array $settings, string $to, string $subject, string $textBody): void
        {
            $this->settings = $settings;
            $this->to = $to;
            $this->subject = $subject;
            $this->body = $textBody;
            if ($this->fail) {
                throw new RuntimeException('Symfony authentication failed for symfony-user fake-symfony-password');
            }
        }
    };
    $symfonyFactory = static fn (): object => $symfonyAdapter;
    (new Mailer(null, null, $symfonyFactory))->send('recipient@example.com', 'Symfony Test', 'Symfony Body');
    $check($symfonyAdapter->settings['host'] === 'symfony.example.test'
        && $symfonyAdapter->settings['port'] === 465
        && $symfonyAdapter->settings['secure'] === 'ssl'
        && $symfonyAdapter->settings['timeout'] === 9
        && $symfonyAdapter->settings['fromAddress'] === 'sender@example.com'
        && $symfonyAdapter->settings['username'] === 'symfony-user'
        && $symfonyAdapter->to === 'recipient@example.com'
        && $symfonyAdapter->subject === 'Symfony Test'
        && $symfonyAdapter->body === 'Symfony Body',
        'Symfony-Transport erhält SMTP-Einstellungen und Nachricht');

    $adapterSource = (string) file_get_contents(ROOT_PATH . '/src/SymfonyMailerAdapter.php');
    $check(str_contains($adapterSource, 'new EsmtpTransport')
        && str_contains($adapterSource, 'setTimeout') && str_contains($adapterSource, 'new Email')
        && str_contains($adapterSource, 'new SymfonyMailer') && str_contains($adapterSource, 'setAutoTls')
        && str_contains($adapterSource, 'setRequireTls'),
        'Symfony-Adapter verwendet EsmtpTransport, Email, Timeout und TLS-Optionen');

    $symfonyAdapter->fail = true;
    $symfonyError = '';
    try {
        (new Mailer(null, null, $symfonyFactory))->send('recipient@example.com', 'Symfony Test', 'Symfony Body');
    } catch (RuntimeException $exception) {
        $symfonyError = $exception->getMessage();
    }
    $check(str_contains($symfonyError, 'Symfony-Versand fehlgeschlagen')
        && str_contains($symfonyError, 'Symfony authentication failed')
        && !str_contains($symfonyError, 'symfony-user')
        && !str_contains($symfonyError, 'fake-symfony-password'),
        'Symfony-Fehler bleiben diagnosierbar und maskieren Zugangsdaten');

    $symfonyConfig['mail']['smtp']['host'] = '';
    Config::init($symfonyConfig);
    $symfonyAdapter->fail = false;
    $symfonyAdapter->settings = [];
    $symfonyHostError = '';
    try {
        (new Mailer(null, null, $symfonyFactory))->send('recipient@example.com', 'Symfony Test', 'Symfony Body');
    } catch (RuntimeException $exception) {
        $symfonyHostError = $exception->getMessage();
    }
    $check(str_contains($symfonyHostError, 'SMTP-Host') && $symfonyAdapter->settings === [],
        'Symfony validiert den SMTP-Host vor dem Adapteraufruf');

    $mailConfig['mail']['transport'] = 'array';
    Config::init($mailConfig);
    $settings->saveMany([
        'og_site_name' => 'Hess Sailcoaching Test',
        'mail_template_notification_de' => 'DE-NOTIFY ###REGISTRATION_ID###|###EVENT_TITLE###|###NAME###|###EMAIL###|###ADDRESS###|###BIRTH_DATE###|###BOAT_CLASS###|###CHARTER_BOAT###|###PREFERRED_DATE###|###CREATED_AT###|###CONSENT_TEXT###|###SITE_NAME###',
        'mail_template_confirmation_de' => 'DE-CONFIRM ###NAME###|###EVENT_TITLE###|###PREFERRED_DATE###',
        'mail_template_notification_en' => 'EN-NOTIFY ###REGISTRATION_ID###|###EVENT_TITLE###|###CHARTER_BOAT###|###BIRTH_DATE###|###CONSENT_TEXT###',
        'mail_template_confirmation_en' => 'EN-CONFIRM ###NAME###|###EVENT_TITLE###|###PREFERRED_DATE###|###SITE_NAME###',
    ]);
    $registrations = new RegistrationRepository();
    $service = new RegistrationService($pages, $registrations, $settings, new Mailer());
    $input = [
        'name' => 'Max Mustermann', 'email' => 'max@example.com', 'address' => "Musterweg 1\n1010 Wien",
        'birth_date' => '1988-05-12', 'boat_class' => 'Skeeta', 'preferred_date' => 'Gesamter Zeitraum',
        'charter_boat' => '1', 'consent' => '1', 'website' => '',
    ];
    Mailer::$sentMessages = [];
    $deResult = $service->submit($eventId, 'de', $input);
    $enResult = $service->submit($eventId, 'en', array_merge($input, ['preferred_date' => 'Full period']));
    $check($deResult['success'] && $enResult['success'] && count(Mailer::$sentMessages) === 4,
        'DE- und EN-Anmeldung verwenden je zwei separate Mailvorlagen');

    $deNotification = Mailer::$sentMessages[0]['body'];
    $check(str_starts_with($deNotification, 'DE-NOTIFY ') && str_contains($deNotification, 'Gardasee Camp')
        && str_contains($deNotification, 'Max Mustermann') && str_contains($deNotification, 'max@example.com')
        && str_contains($deNotification, '12.05.1988') && str_contains($deNotification, 'Skeeta')
        && str_contains($deNotification, 'Ja') && str_contains($deNotification, 'Gesamter Zeitraum')
        && str_contains($deNotification, 'Einwilligung DE') && str_contains($deNotification, 'Hess Sailcoaching Test')
        && !str_contains($deNotification, '###'),
        'DE-Empfängervorlage ersetzt sämtliche Marker mit Anmeldedaten');
    $deConfirmation = Mailer::$sentMessages[1]['body'];
    $check(str_starts_with($deConfirmation, 'DE-CONFIRM Max Mustermann|Gardasee Camp|Gesamter Zeitraum')
        && !str_contains($deConfirmation, '###'),
        'DE-Absenderbestätigung verwendet ihre eigene Vorlage');
    $enNotification = Mailer::$sentMessages[2]['body'];
    $check(str_starts_with($enNotification, 'EN-NOTIFY ') && str_contains($enNotification, 'Lake Garda Camp')
        && str_contains($enNotification, 'Yes') && str_contains($enNotification, 'May 12, 1988')
        && str_contains($enNotification, 'Consent EN') && !str_contains($enNotification, '###'),
        'EN-Empfängervorlage ersetzt Marker sprachabhängig');
    $enConfirmation = Mailer::$sentMessages[3]['body'];
    $check(str_starts_with($enConfirmation, 'EN-CONFIRM Max Mustermann|Lake Garda Camp|Full period|Hess Sailcoaching Test')
        && !str_contains($enConfirmation, '###'),
        'EN-Absenderbestätigung verwendet ihre eigene Vorlage');

    $settings->saveMany(['mail_template_notification_de' => '', 'mail_template_confirmation_de' => '']);
    $defaultRegistration = $registrations->find((int) $deResult['id']);
    $defaultNotification = MailTemplateRenderer::render('notification', '', $defaultRegistration, 'de', $settings);
    $defaultConfirmation = MailTemplateRenderer::render('confirmation', '', $defaultRegistration, 'de', $settings);
    $check(str_contains($defaultNotification, 'Neue Anmeldung Nr.')
        && str_contains($defaultConfirmation, 'Sehr geehrte/r Max Mustermann'),
        'Leere Vorlagen fallen auf die DE-Standardtexte zurück');
    $markerCodes = array_column(MailTemplateRenderer::markers(), 'marker');
    $check(count($markerCodes) === 12 && in_array('###REGISTRATION_ID###', $markerCodes, true)
        && in_array('###CONSENT_TEXT###', $markerCodes, true) && in_array('###SITE_NAME###', $markerCodes, true),
        'Markerliste enthält alle zwölf unterstützten Platzhalter');

    $dePdf = $makePdf();
    $enPdf = $makePdf();
    $saveEventPdfs = static function (?string $de, ?string $en, bool $includePdf = true) use ($pages, $eventId): void {
        $event = $pages->findById($eventId);
        $translations = [];
        foreach (['de', 'en'] as $language) {
            $translation = $event['translations'][$language];
            $translations[$language] = [
                'title' => $translation['title'],
                'slug' => $translation['slug'],
                'header_image' => $translation['header_image'],
                'content' => $translation['content'],
                'meta_description' => $translation['meta_description'],
            ];
            if ($includePdf) {
                $translations[$language]['pdf_file'] = $language === 'de' ? $de : $en;
            }
        }
        $pages->save($event, $translations, $eventId);
    };
    $saveEventPdfs($dePdf, null);
    $storedEvent = $pages->findById($eventId);
    $check($storedEvent['translations']['de']['pdf_file'] === $dePdf
        && $storedEvent['translations']['en']['pdf_file'] === null,
        'PDF-Pfade werden sprachabhängig gespeichert');

    $render = static function (string $route) use ($ogDirectory): string {
        $controller = new PublicController(new OpenGraphImageManager($ogDirectory));
        ob_start();
        try {
            $controller->handle($route);
            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }
    };
    $_SESSION = [];
    $deHtml = $render('de/training/gardasee');
    $enHtml = $render('en/training/lake-garda');
    $check(substr_count($deHtml, 'class="button pdf-button"') === 2 && substr_count($deHtml, $dePdf) === 2,
        'DE rendert PDF-Button in Fact-Box und vor den Teilnehmerrichtlinien');
    $check(substr_count($enHtml, 'class="button pdf-button"') === 2 && substr_count($enHtml, $dePdf) === 2
        && str_contains($enHtml, 'PDF prospectus'),
        'EN verwendet ohne eigenes PDF zweimal den DE-Fallback');
    $firstButton = strpos($deHtml, 'class="button pdf-button"');
    $secondButton = strpos($deHtml, 'class="button pdf-button"', $firstButton + 1);
    $guidelines = strpos($deHtml, '<div class="participation-guidelines">');
    $check($firstButton !== false && $secondButton !== false && $secondButton > $firstButton && $secondButton < $guidelines,
        'Zweiter PDF-Button steht im Inhalt vor den Teilnehmerrichtlinien');

    $saveEventPdfs($dePdf, $enPdf);
    $enHtml = $render('en/training/lake-garda');
    $check(substr_count($enHtml, $enPdf) === 2 && !str_contains($enHtml, $dePdf),
        'Eigenes EN-PDF hat Vorrang vor dem DE-Fallback');

    $saveEventPdfs(null, null, false);
    $storedEvent = $pages->findById($eventId);
    $check($storedEvent['translations']['de']['pdf_file'] === $dePdf
        && $storedEvent['translations']['en']['pdf_file'] === $enPdf,
        'Speichern ohne PDF-Schlüssel erhält bestehende PDFs etwa beim Seed');

    $saveEventContent = static function (string $content) use ($pages, $eventId): void {
        $event = $pages->findById($eventId);
        $translations = [];
        foreach (['de', 'en'] as $language) {
            $translation = $event['translations'][$language];
            $translations[$language] = [
                'title' => $translation['title'],
                'slug' => $translation['slug'],
                'header_image' => $translation['header_image'],
                'pdf_file' => $translation['pdf_file'],
                'content' => $content,
                'meta_description' => $translation['meta_description'],
            ];
        }
        $pages->save($event, $translations, $eventId);
    };
    $saveEventContent('<p>Vorher</p><p>###AUSSCHREIBUNG###</p><p>Nachher</p>');
    $deHtml = $render('de/training/gardasee');
    $enHtml = $render('en/training/lake-garda');
    $check(!str_contains($deHtml, '###AUSSCHREIBUNG###')
        && substr_count($deHtml, 'class="button pdf-button"') === 2
        && substr_count($deHtml, $dePdf) === 2,
        'DE-Marker wird durch den PDF-Download-Button ersetzt');
    $check(!str_contains($enHtml, '###AUSSCHREIBUNG###')
        && substr_count($enHtml, 'class="button pdf-button"') === 2
        && substr_count($enHtml, $enPdf) === 2,
        'EN-Marker verwendet das eigene englische PDF');
    $homeHtml = $render('de/home');
    $check(!str_contains($homeHtml, '###AUSSCHREIBUNG###'),
        'Marker erscheint nicht in Veranstaltungskarten-Auszügen');

    $saveEventPdfs($dePdf, null);
    $enHtml = $render('en/training/lake-garda');
    $check(!str_contains($enHtml, '###AUSSCHREIBUNG###')
        && substr_count($enHtml, $dePdf) === 2 && !str_contains($enHtml, $enPdf),
        'EN-Marker verwendet ohne eigenes PDF den DE-Fallback');

    $saveEventPdfs(null, null);
    $deHtml = $render('de/training/gardasee');
    $enHtml = $render('en/training/lake-garda');
    $check(!str_contains($deHtml, '###AUSSCHREIBUNG###') && !str_contains($enHtml, '###AUSSCHREIBUNG###')
        && !str_contains($deHtml, 'class="button pdf-button"')
        && !str_contains($enHtml, 'class="button pdf-button"'),
        'Ohne PDF werden Marker und PDF-Buttons nicht ausgegeben');

    $_GET['sent'] = '1';
    $confirmationHtml = $render('en/training/lake-garda');
    $check(str_contains($confirmationHtml, 'registration-confirmation')
        && !str_contains($confirmationHtml, '<form class="registration-form"')
        && str_contains($confirmationHtml, 'Thank you! Your registration has been submitted.'),
        'Bestätigung ersetzt nach dem Versand die Formularfelder');
    $_GET['mail_error'] = '1';
    $confirmationHtml = $render('en/training/lake-garda');
    $check(str_contains($confirmationHtml, 'email notification could not be sent')
        && !str_contains($confirmationHtml, '<form class="registration-form"'),
        'Mailfehler wird ebenfalls statt des Formulars ausgegeben');
    unset($_GET['sent'], $_GET['mail_error']);
    $formHtml = $render('en/training/lake-garda');
    $check(str_contains($formHtml, '<form class="registration-form"')
        && !str_contains($formHtml, 'registration-confirmation'),
        'Ohne Erfolgsparameter bleibt das Anmeldeformular sichtbar');

    $deletePdf = $makePdf();
    (new UploadManager())->deletePdf($deletePdf);
    $check(!is_file(ROOT_PATH . '/public/' . $deletePdf), 'PDF-Löschung entfernt nur die generierte Upload-Datei');

    $migrationPath = ROOT_PATH . '/storage/feature-migration-test.sqlite';
    if (is_file($migrationPath)) {
        unlink($migrationPath);
    }
    $previousConnection = Database::connection();
    $migrationPdo = new PDO('sqlite:' . $migrationPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $migrationPdo->exec('CREATE TABLE page_translations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        page_id INTEGER NOT NULL,
        language TEXT NOT NULL,
        title TEXT NOT NULL,
        slug TEXT NOT NULL,
        header_image TEXT NULL,
        content TEXT NULL,
        meta_description TEXT NULL
    )');
    Database::setConnection($migrationPdo);
    try {
        Database::migrate();
        $columns = $migrationPdo->query('PRAGMA table_info(page_translations)')->fetchAll();
        $check(in_array('pdf_file', array_column($columns, 'name'), true), 'Bestandstabelle erhält pdf_file nachträglich');
        Database::migrate();
        $check(true, 'PDF-Migration ist wiederholbar');
    } finally {
        Database::setConnection($previousConnection);
        $migrationPdo = null;
        if (is_file($migrationPath)) {
            unlink($migrationPath);
        }
    }
} finally {
    foreach ($createdPdfFiles as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    if (is_dir($ogDirectory)) {
        foreach (glob($ogDirectory . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($ogDirectory);
    }
    $service = null;
    $registrations = null;
    $pages = null;
    $settings = null;
    unset($previousConnection, $migrationPdo);
    Database::setConnection(null);
    if (is_file($databasePath)) {
        unlink($databasePath);
    }
}

echo "\n$checks Feature-Prüfungen, $failures Fehler.\n";
exit($failures > 0 ? 1 : 0);
