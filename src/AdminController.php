<?php

declare(strict_types=1);

namespace HessSailcoaching;

use Throwable;

final class AdminController
{
    private PageRepository $pages;
    private SettingsRepository $settings;
    private RegistrationRepository $registrations;
    private RegistrationService $registrationService;
    private Auth $auth;
    private HtmlSanitizer $sanitizer;
    private HtmlTidy $htmlTidy;
    private OpenGraphImageManager $openGraphImages;
    private UploadManager $uploads;
    private string $route = 'admin';

    public function __construct()
    {
        $this->pages = new PageRepository();
        $this->settings = new SettingsRepository();
        $this->registrations = new RegistrationRepository();
        $this->registrationService = new RegistrationService(
            $this->pages,
            $this->registrations,
            $this->settings,
            new Mailer()
        );
        $this->auth = new Auth();
        $this->sanitizer = new HtmlSanitizer();
        $this->htmlTidy = new HtmlTidy();
        $this->openGraphImages = new OpenGraphImageManager();
        $this->uploads = new UploadManager();
    }

    public function handle(string $route): void
    {
        $this->route = $route;
        if ($route === 'admin/login') {
            $this->login();
            return;
        }
        if (!$this->auth->check()) {
            redirect('admin/login');
        }

        if ($route === 'admin/logout') {
            if (!is_post()) {
                $this->methodNotAllowed();
                return;
            }
            require_csrf();
            $this->auth->logout();
            redirect('admin/login');
        }

        switch ($route) {
            case 'admin':
                $this->dashboard();
                return;
            case 'admin/profile':
                if (is_post()) {
                    require_csrf();
                    $this->saveProfile();
                    return;
                }
                $this->renderProfile();
                return;
            case 'admin/pages':
                $search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
                $search = mb_substr($search, 0, 190);
                $pages = $this->pages->allAdminTree();
                if ($search !== '') {
                    $pages = array_values(array_filter(
                        $pages,
                        fn (array $page): bool => $this->pageMatchesSearch($page, $search)
                    ));
                }
                $this->renderAdmin('admin/pages', [
                    'pages' => $pages,
                    'pageTitle' => 'Seiten',
                    'search' => $search,
                ]);
                return;
            case 'admin/pages/create':
                $this->renderPageForm(null);
                return;
            case 'admin/pages/edit':
                $id = (int) ($_GET['id'] ?? 0);
                if (!$this->pages->findById($id)) {
                    $this->notFound();
                    return;
                }
                $this->renderPageForm($id);
                return;
            case 'admin/pages/save':
                if (!is_post()) {
                    $this->methodNotAllowed();
                    return;
                }
                require_csrf();
                $this->savePage();
                return;
            case 'admin/pages/pdf-delete':
                if (!is_post()) {
                    $this->methodNotAllowed();
                    return;
                }
                require_csrf();
                $this->deletePagePdf();
                return;
            case 'admin/pages/delete':
                if (!is_post()) {
                    $this->methodNotAllowed();
                    return;
                }
                require_csrf();
                $this->deletePage();
                return;
            case 'admin/pages/visibility':
                if (!is_post()) {
                    $this->methodNotAllowed();
                    return;
                }
                require_csrf();
                $this->changePageVisibility();
                return;
            case 'admin/pages/move':
                if (!is_post()) {
                    $this->methodNotAllowed();
                    return;
                }
                require_csrf();
                $this->movePage();
                return;
            case 'admin/registrations':
                $this->listRegistrations();
                return;
            case 'admin/registrations/view':
                $this->viewRegistration();
                return;
            case 'admin/registrations/export':
                $this->exportRegistrations();
                return;
            case 'admin/registrations/resend':
                if (!is_post()) {
                    $this->methodNotAllowed();
                    return;
                }
                require_csrf();
                $this->resendRegistration();
                return;
            case 'admin/registrations/delete':
                if (!is_post()) {
                    $this->methodNotAllowed();
                    return;
                }
                require_csrf();
                $this->deleteRegistration();
                return;
            case 'admin/settings':
                if (is_post()) {
                    require_csrf();
                    $this->saveSettings();
                    return;
                }
                $this->renderSettings();
                return;
            default:
                $this->notFound();
        }
    }

    private function renderProfile(array $errors = [], ?array $input = null): void
    {
        $user = $this->auth->user();
        $input ??= [
            'name' => $user['name'],
            'email' => $user['email'],
        ];
        $this->renderAdmin('admin/profile', [
            'pageTitle' => 'Mein Profil',
            'profile' => $input,
            'errors' => $errors,
        ]);
    }

    private function saveProfile(): void
    {
        $input = [
            'name' => isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '',
            'email' => isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '',
        ];
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

        try {
            $this->auth->updateProfile($this->auth->user()['id'], $input['name'], $input['email'], $password);
        } catch (\InvalidArgumentException $exception) {
            $this->renderProfile([$exception->getMessage()], $input);
            return;
        } catch (Throwable $exception) {
            error_log('Profil konnte nicht aktualisiert werden: ' . $exception->getMessage());
            $this->renderProfile(['Die Änderungen konnten nicht gespeichert werden. Bitte versuchen Sie es erneut.'], $input);
            return;
        }

        flash('success', 'Ihr Profil wurde aktualisiert.');
        redirect('admin/profile');
    }

    private function login(): void
    {
        if ($this->auth->check()) {
            redirect('admin');
        }
        $error = null;
        if (is_post()) {
            require_csrf();
            $result = $this->auth->login(
                (string) ($_POST['email'] ?? ''),
                (string) ($_POST['password'] ?? ''),
                (string) ($_SERVER['REMOTE_ADDR'] ?? '')
            );
            if ($result === 'success') {
                redirect('admin');
            }
            $error = $result === 'locked'
                ? 'Zu viele Fehlversuche. Bitte warten Sie 15 Minuten.'
                : 'E-Mail-Adresse oder Passwort ist falsch.';
        }

        View::render('admin/login', [
            'pageTitle' => 'Admin-Login',
            'error' => $error,
            'email' => (string) ($_POST['email'] ?? ''),
        ], 'admin-login');
    }

    private function dashboard(): void
    {
        $pages = $this->pages->allAdmin();
        $events = array_filter($pages, static fn (array $page): bool => $page['page_type'] === 'event');
        $this->renderAdmin('admin/dashboard', [
            'pageTitle' => 'Übersicht',
            'pageCount' => count($pages),
            'eventCount' => count($events),
            'registrationCounts' => $this->registrations->counts(),
            'recentRegistrations' => $this->registrations->all([], 5),
        ]);
    }

    private function renderPageForm(?int $id, array $errors = []): void
    {
        $existing = $id !== null ? $this->pages->findById($id) : null;
        if ($id !== null && !$existing) {
            $this->notFound();
            return;
        }
        $input = is_post() ? $_POST : null;
        $form = $this->pageFormFromInput($existing, $input);
        $parents = array_values(array_filter(
            $this->pages->allAdminTree(),
            static fn (array $page): bool => $id === null || (int) $page['id'] !== $id
        ));

        $this->renderAdmin('admin/page-form', [
            'pageTitle' => $existing ? 'Seite bearbeiten' : 'Neue Seite',
            'form' => $form,
            'parents' => $parents,
            'errors' => $errors,
        ]);
    }

    private function savePage(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $id = $id > 0 ? $id : null;
        $existing = $id !== null ? $this->pages->findById($id) : null;
        if ($id !== null && !$existing) {
            $this->notFound();
            return;
        }

        $form = $this->pageFormFromInput($existing, $_POST);
        foreach (['de', 'en'] as $language) {
            $form['translations'][$language]['slug'] = slugify($form['translations'][$language]['slug']);
        }
        $errors = $this->validatePageForm($form, $id);
        if ($errors) {
            $this->renderPageForm($id, $errors);
            return;
        }

        $translations = [];
        $newUploads = [];
        $newPdfUploads = [];
        try {
            foreach (['de', 'en'] as $language) {
                $translation = $form['translations'][$language];
                $headerImage = $existing['translations'][$language]['header_image'] ?? null;
                $file = $_FILES['header_' . $language] ?? ['error' => UPLOAD_ERR_NO_FILE];
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $headerImage = $this->uploads->uploadHeader($file);
                    $newUploads[$language] = $headerImage;
                }
                $this->openGraphImages->ensureVariants($headerImage);
                $pdfFile = $existing['translations'][$language]['pdf_file'] ?? null;
                if ($form['page_type'] === 'event') {
                    $pdf = $_FILES['pdf_' . $language] ?? ['error' => UPLOAD_ERR_NO_FILE];
                    if (($pdf['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $pdfFile = $this->uploads->uploadPdf($pdf);
                        $newPdfUploads[$language] = $pdfFile;
                    }
                }
                $translations[$language] = [
                    'title' => $translation['title'],
                    'slug' => $translation['slug'],
                    'header_image' => $headerImage,
                    'pdf_file' => $pdfFile,
                    'content' => $this->htmlTidy->tidy($this->sanitizer->sanitize($translation['content'])),
                    'meta_description' => $translation['meta_description'],
                ];
            }
        } catch (Throwable $exception) {
            foreach ($newUploads as $path) {
                $this->deleteImage($path);
            }
            foreach ($newPdfUploads as $path) {
                $this->uploads->deletePdf($path);
            }
            $this->renderPageForm($id, ['upload' => $exception->getMessage()]);
            return;
        }

        try {
            $savedId = $this->pages->save($form, $translations, $id);
        } catch (Throwable $exception) {
            foreach ($newUploads as $path) {
                $this->deleteImage($path);
            }
            foreach ($newPdfUploads as $path) {
                $this->uploads->deletePdf($path);
            }
            error_log($exception->getMessage());
            $message = config('app.env') !== 'production'
                ? 'Speichern fehlgeschlagen: ' . $exception->getMessage()
                : 'Die Seite konnte nicht gespeichert werden. Bitte prüfen Sie die Eingaben.';
            $this->renderPageForm($id, ['save' => $message]);
            return;
        }

        foreach (['de', 'en'] as $language) {
            $oldImage = $existing['translations'][$language]['header_image'] ?? null;
            $newImage = $translations[$language]['header_image'];
            if (isset($newUploads[$language]) && $oldImage !== $newImage) {
                $this->deleteImage($oldImage);
            }
            $oldPdf = $existing['translations'][$language]['pdf_file'] ?? null;
            $newPdf = $translations[$language]['pdf_file'];
            if (isset($newPdfUploads[$language]) && $oldPdf !== $newPdf) {
                $this->uploads->deletePdf($oldPdf);
            }
        }
        flash('success', 'Die Seite wurde gespeichert.');
        redirect('admin/pages/edit?id=' . $savedId);
    }

    private function validatePageForm(array $form, ?int $id): array
    {
        $errors = [];
        if (!in_array($form['page_type'], ['page', 'event'], true)) {
            $errors['page_type'] = 'Ungültiger Seitentyp.';
        }
        foreach (['de', 'en'] as $language) {
            $translation = $form['translations'][$language];
            if ($translation['title'] === '') {
                $errors['title_' . $language] = 'Bitte geben Sie einen Titel für ' . strtoupper($language) . ' ein.';
            } elseif (mb_strlen($translation['title']) > 255) {
                $errors['title_' . $language] = 'Der Titel darf höchstens 255 Zeichen lang sein.';
            }
            $slug = $translation['slug'];
            if ($slug === '') {
                $errors['slug_' . $language] = 'Bitte geben Sie eine URL für ' . strtoupper($language) . ' ein.';
            } elseif (strlen($slug) > 191) {
                $errors['slug_' . $language] = 'Die URL darf höchstens 191 Zeichen lang sein.';
            } elseif (!preg_match('#^[a-z0-9]+(?:[/-][a-z0-9]+)*$#', $slug)) {
                $errors['slug_' . $language] = 'Die URL darf nur Kleinbuchstaben, Zahlen, Bindestriche und Slashes enthalten.';
            } elseif ($this->pages->slugExists($language, $slug, $id)) {
                $errors['slug_' . $language] = 'Diese URL ist bereits vergeben.';
            }
            if (mb_strlen($translation['meta_description']) > 255) {
                $errors['meta_' . $language] = 'Die Meta-Beschreibung darf höchstens 255 Zeichen lang sein.';
            }
        }

        $parentId = !empty($form['parent_id']) ? (int) $form['parent_id'] : null;
        if ($parentId !== null) {
            if (!$this->pages->findById($parentId)) {
                $errors['parent'] = 'Die übergeordnete Seite wurde nicht gefunden.';
            } elseif ($id !== null && $this->createsCycle($id, $parentId)) {
                $errors['parent'] = 'Eine Seite kann nicht unter sich selbst oder ihren Unterseiten eingeordnet werden.';
            }
        }

        if ($form['page_type'] === 'event') {
            if (empty($form['event_start'])) {
                $errors['event_start'] = 'Bitte geben Sie den Veranstaltungsbeginn ein.';
            } elseif (!$this->validDate($form['event_start'])) {
                $errors['event_start'] = 'Ungültiges Startdatum.';
            }
            if (!empty($form['event_end']) && !$this->validDate($form['event_end'])) {
                $errors['event_end'] = 'Ungültiges Enddatum.';
            }
            if (!empty($form['event_start']) && !empty($form['event_end']) && $form['event_end'] < $form['event_start']) {
                $errors['event_end'] = 'Das Enddatum darf nicht vor dem Startdatum liegen.';
            }
        }

        return $errors;
    }

    private function pageMatchesSearch(array $page, string $search): bool
    {
        $values = [
            (string) ($page['id'] ?? ''),
            (string) ($page['page_type'] ?? ''),
            ($page['page_type'] ?? '') === 'event' ? 'Veranstaltung Veranstaltungsseite' : 'Seite Inhaltsseite',
            !empty($page['is_published']) ? 'online veröffentlicht sichtbar' : 'entwurf offline ausgeblendet',
            (string) ($page['location'] ?? ''),
        ];
        if (!empty($page['show_in_menu'])) {
            $values[] = 'Menü Navigation';
        }
        if (!empty($page['show_registration'])) {
            $values[] = 'Anmeldung aktiv';
        }
        foreach (($page['translations'] ?? []) as $translation) {
            $values[] = (string) ($translation['title'] ?? '');
            $values[] = (string) ($translation['slug'] ?? '');
        }

        foreach ($values as $value) {
            if (mb_stripos($value, $search) !== false) {
                return true;
            }
        }

        return false;
    }

    private function changePageVisibility(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $published = $_POST['published'] ?? '';
        if ($id <= 0 || !in_array($published, ['0', '1'], true)) {
            $this->notFound();
            return;
        }
        if (!$this->pages->setPublished($id, $published === '1')) {
            $this->notFound();
            return;
        }

        flash('success', $published === '1' ? 'Die Seite wurde eingeblendet.' : 'Die Seite wurde ausgeblendet.');
        $search = isset($_POST['q']) && is_string($_POST['q'])
            ? mb_substr(trim($_POST['q']), 0, 190)
            : '';
        redirect('admin/pages' . ($search !== '' ? '?q=' . rawurlencode($search) : ''));
    }

    private function movePage(): void
    {
        $id = isset($_POST['id']) && is_string($_POST['id']) ? (int) $_POST['id'] : 0;
        $direction = isset($_POST['direction']) && is_string($_POST['direction']) ? $_POST['direction'] : '';
        if ($id <= 0 || !in_array($direction, ['up', 'down'], true)) {
            $this->notFound();
            return;
        }

        $result = $this->pages->move($id, $direction);
        if ($result === null) {
            $this->notFound();
            return;
        }
        if ($result) {
            flash('success', 'Die Reihenfolge wurde aktualisiert.');
        } else {
            flash('error', 'Die Seite ist bereits an der ersten oder letzten Stelle ihrer Ebene.');
        }

        $search = isset($_POST['q']) && is_string($_POST['q'])
            ? mb_substr(trim($_POST['q']), 0, 190)
            : '';
        redirect('admin/pages' . ($search !== '' ? '?q=' . rawurlencode($search) : ''));
    }

    private function deleteImage(?string $path): void
    {
        $this->openGraphImages->deleteVariants($path);
        $this->uploads->deleteHeader($path);
    }

    private function deletePagePdf(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $language = isset($_POST['language']) && is_string($_POST['language']) ? $_POST['language'] : '';
        if ($id <= 0 || !in_array($language, ['de', 'en'], true)) {
            $this->notFound();
            return;
        }
        $page = $this->pages->findById($id);
        if (!$page || $page['page_type'] !== 'event') {
            $this->notFound();
            return;
        }

        $pdfFile = $this->pages->clearPdf($id, $language);
        if ($pdfFile === null) {
            flash('error', 'Für diese Sprachversion ist kein PDF hinterlegt.');
            redirect('admin/pages/edit?id=' . $id);
        }

        $this->uploads->deletePdf($pdfFile);
        flash('success', 'Die PDF-Ausschreibung wurde gelöscht.');
        redirect('admin/pages/edit?id=' . $id);
    }

    private function deletePage(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $page = $this->pages->findById($id);
        if (!$page) {
            $this->notFound();
            return;
        }
        $this->pages->delete($id);
        foreach ($page['translations'] as $translation) {
            $this->deleteImage($translation['header_image'] ?? null);
            $this->uploads->deletePdf($translation['pdf_file'] ?? null);
        }
        flash('success', 'Die Seite wurde gelöscht. Vorhandene Anmeldungen bleiben gespeichert.');
        redirect('admin/pages');
    }

    private function listRegistrations(): void
    {
        $filters = [
            'page_id' => (int) ($_GET['page_id'] ?? 0),
            'status' => trim((string) ($_GET['status'] ?? '')),
            'search' => trim((string) ($_GET['search'] ?? '')),
        ];
        $events = array_values(array_filter($this->pages->allAdmin(), static fn (array $page): bool => $page['page_type'] === 'event'));
        $this->renderAdmin('admin/registrations', [
            'pageTitle' => 'Anmeldungen',
            'registrations' => $this->registrations->all($filters),
            'events' => $events,
            'filters' => $filters,
        ]);
    }

    private function viewRegistration(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $registration = $this->registrations->find($id);
        if (!$registration) {
            $this->notFound();
            return;
        }
        $this->renderAdmin('admin/registration-view', [
            'pageTitle' => 'Anmeldung #' . $id,
            'registration' => $registration,
        ]);
    }

    private function resendRegistration(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        if (!$this->registrations->find($id)) {
            $this->notFound();
            return;
        }
        $result = $this->registrationService->sendEmails($id);
        if ($result['notification'] === 'sent' && $result['confirmation'] === 'sent') {
            flash('success', 'Beide E-Mails wurden erneut versendet.');
        } else {
            flash('error', 'Mindestens eine E-Mail konnte nicht versendet werden. Details siehe Anmeldung.');
        }
        redirect('admin/registrations/view?id=' . $id);
    }

    private function deleteRegistration(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        if (!$this->registrations->find($id)) {
            $this->notFound();
            return;
        }

        $this->registrations->delete($id);
        flash('success', 'Die Anmeldung #' . $id . ' wurde endgültig gelöscht.');
        redirect('admin/registrations');
    }

    private function exportRegistrations(): void
    {
        $filters = [
            'page_id' => (int) ($_GET['page_id'] ?? 0),
            'status' => trim((string) ($_GET['status'] ?? '')),
            'search' => trim((string) ($_GET['search'] ?? '')),
        ];
        $registrations = $this->registrations->all($filters, null);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="anmeldungen-' . date('Y-m-d') . '.csv"');
        header('X-Content-Type-Options: nosniff');
        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['ID', 'Eingegangen', 'Veranstaltung', 'Sprache', 'Name', 'E-Mail', 'Adresse', 'Geburtsdatum', 'Bootsklasse', 'Charterboot', 'Wunschtermin', 'Benachrichtigung', 'Bestätigung'], ';');
        foreach ($registrations as $registration) {
            $row = [
                $registration['id'], $registration['created_at'], $registration['event_title'], $registration['language'],
                $registration['name'], $registration['email'], $registration['address'], $registration['birth_date'],
                $registration['boat_class'], $registration['charter_boat'] ? 'Ja' : 'Nein', $registration['preferred_date'],
                $registration['notification_status'], $registration['confirmation_status'],
            ];
            fputcsv($output, array_map(fn ($value) => $this->csvCell($value), $row), ';');
        }
        fclose($output);
        exit;
    }

    private function renderSettings(array $errors = []): void
    {
        $this->renderAdmin('admin/settings', [
            'pageTitle' => 'Allgemeine Einstellungen',
            'settings' => $this->settings->all(),
            'socialLinks' => $this->settings->socialLinks(),
            'errors' => $errors,
            'mailTransport' => (string) config('mail.transport', 'mail'),
        ]);
    }

    private function saveSettings(): void
    {
        $recipient = mb_strtolower(trim((string) ($_POST['registration_recipient'] ?? '')));
        $errors = [];
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $errors['recipient'] = 'Bitte geben Sie eine gültige Empfängeradresse ein.';
        }

        $ogSiteName = trim((string) ($_POST['og_site_name'] ?? ''));
        $ogDefaultTitle = trim((string) ($_POST['og_default_title'] ?? ''));
        $ogDefaultDescription = trim((string) ($_POST['og_default_description'] ?? ''));
        $ogTwitterSite = trim((string) ($_POST['og_twitter_site'] ?? ''));
        if ($ogSiteName === '') {
            $ogSiteName = 'Hess Sailcoaching';
        }
        if (mb_strlen($ogSiteName) > 190) {
            $errors['og_site_name'] = 'Der Open-Graph-Site-Name darf höchstens 190 Zeichen lang sein.';
        }
        if (mb_strlen($ogDefaultTitle) > 255) {
            $errors['og_default_title'] = 'Der Standard-OG-Titel darf höchstens 255 Zeichen lang sein.';
        }
        if (mb_strlen($ogDefaultDescription) > 500) {
            $errors['og_default_description'] = 'Die Standard-OG-Beschreibung darf höchstens 500 Zeichen lang sein.';
        }
        if ($ogTwitterSite !== '') {
            if (str_starts_with($ogTwitterSite, '@')) {
                $ogTwitterSite = substr($ogTwitterSite, 1);
            }
            if (!preg_match('/^[A-Za-z0-9_]{1,15}$/', $ogTwitterSite)) {
                $errors['og_twitter_site'] = 'Der Twitter/X-Name darf nur aus maximal 15 Buchstaben, Zahlen oder Unterstrichen bestehen.';
            } else {
                $ogTwitterSite = '@' . $ogTwitterSite;
            }
        }

        $mailTemplates = [];
        foreach (['notification' => 'Benachrichtigung', 'confirmation' => 'Bestätigung'] as $type => $label) {
            foreach (['de' => 'DE', 'en' => 'EN'] as $language => $languageLabel) {
                $key = 'mail_template_' . $type . '_' . $language;
                $template = trim((string) ($_POST[$key] ?? ''));
                if (mb_strlen($template) > 10000) {
                    $errors[$key] = $label . ' (' . $languageLabel . ') darf höchstens 10.000 Zeichen lang sein.';
                }
                $mailTemplates[$key] = $template;
            }
        }

        $socialLinks = [];
        $platforms = $_POST['social_platform'] ?? [];
        $urls = $_POST['social_url'] ?? [];
        if (is_array($platforms) && is_array($urls)) {
            foreach ($platforms as $index => $platform) {
                $platform = strtolower(trim((string) $platform));
                $url = trim((string) ($urls[$index] ?? ''));
                if ($platform === '' && $url === '') {
                    continue;
                }
                $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
                if (!in_array($platform, SocialIcon::platforms(), true) || !in_array($scheme, ['http', 'https'], true) || !filter_var($url, FILTER_VALIDATE_URL)) {
                    $errors['social'] = 'Bitte prüfen Sie die Social-Media-Plattformen und vollständigen http(s)-URLs.';
                    continue;
                }
                $socialLinks[] = ['platform' => $platform, 'url' => $url];
            }
        }
        if ($errors) {
            $this->renderSettings($errors);
            return;
        }

        $values = [
            'footer_de' => $this->sanitizer->sanitize((string) ($_POST['footer_de'] ?? '')),
            'footer_en' => $this->sanitizer->sanitize((string) ($_POST['footer_en'] ?? '')),
            'registration_recipient' => $recipient,
            'consent_text_de' => trim((string) ($_POST['consent_text_de'] ?? '')),
            'consent_text_en' => trim((string) ($_POST['consent_text_en'] ?? '')),
            'og_site_name' => $ogSiteName,
            'og_default_title' => $ogDefaultTitle,
            'og_default_description' => $ogDefaultDescription,
            'og_twitter_site' => $ogTwitterSite,
            'social_links' => json_encode($socialLinks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
        $values = array_merge($values, $mailTemplates);
        $oldDefaultImage = $this->settings->get('default_header_image');
        $oldOgImage = $this->settings->get('og_default_image');
        $newDefaultImage = null;
        $newOgImage = null;
        try {
            $file = $_FILES['default_header'] ?? ['error' => UPLOAD_ERR_NO_FILE];
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $newDefaultImage = $this->uploads->uploadHeader($file);
                $values['default_header_image'] = $newDefaultImage;
                $this->openGraphImages->ensureVariants($newDefaultImage);
            }

            $ogFile = $_FILES['og_default_image'] ?? ['error' => UPLOAD_ERR_NO_FILE];
            if (($ogFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $newOgImage = $this->uploads->uploadHeader($ogFile);
                $values['og_default_image'] = $newOgImage;
                $this->openGraphImages->ensureVariants($newOgImage);
            }
        } catch (Throwable $exception) {
            foreach ([$newDefaultImage, $newOgImage] as $newImage) {
                if ($newImage !== null) {
                    $this->deleteImage($newImage);
                }
            }
            $this->renderSettings(['upload' => $exception->getMessage()]);
            return;
        }

        try {
            $this->settings->saveMany($values);
        } catch (Throwable $exception) {
            foreach ([$newDefaultImage, $newOgImage] as $newImage) {
                if ($newImage !== null) {
                    $this->deleteImage($newImage);
                }
            }
            error_log('Einstellungen konnten nicht gespeichert werden: ' . $exception->getMessage());
            $this->renderSettings(['save' => 'Die Einstellungen konnten nicht gespeichert werden. Bitte versuchen Sie es erneut.']);
            return;
        }

        $currentDefaultImage = $values['default_header_image'] ?? $oldDefaultImage;
        $currentOgImage = $values['og_default_image'] ?? $oldOgImage;
        $this->openGraphImages->ensureVariants($currentDefaultImage);
        $this->openGraphImages->ensureVariants($currentOgImage);
        $retainedImages = array_filter([$currentDefaultImage, $currentOgImage]);
        $oldImages = array_unique(array_filter([$oldDefaultImage, $oldOgImage]));
        foreach ($oldImages as $oldImage) {
            if (!in_array($oldImage, $retainedImages, true)) {
                $this->deleteImage($oldImage);
            }
        }
        flash('success', 'Die Einstellungen wurden gespeichert.');
        redirect('admin/settings');
    }

    private function pageFormFromInput(?array $existing, ?array $input): array
    {
        $form = [
            'id' => $existing['id'] ?? null,
            'parent_id' => $existing['parent_id'] ?? '',
            'page_type' => $existing['page_type'] ?? 'page',
            'position' => $existing['position'] ?? 0,
            'is_published' => $existing['is_published'] ?? 1,
            'show_in_menu' => $existing['show_in_menu'] ?? 1,
            'show_registration' => $existing['show_registration'] ?? 0,
            'event_start' => $existing['event_start'] ?? '',
            'event_end' => $existing['event_end'] ?? '',
            'location' => $existing['location'] ?? '',
            'translations' => [],
        ];
        foreach (['de', 'en'] as $language) {
            $translation = $existing['translations'][$language] ?? [];
            $form['translations'][$language] = [
                'title' => $translation['title'] ?? '',
                'slug' => $translation['slug'] ?? '',
                'header_image' => $translation['header_image'] ?? '',
                'pdf_file' => $translation['pdf_file'] ?? '',
                'content' => $translation['content'] ?? '',
                'meta_description' => $translation['meta_description'] ?? '',
            ];
        }

        if ($input !== null) {
            foreach (['parent_id', 'page_type', 'position', 'event_start', 'event_end', 'location'] as $field) {
                if (array_key_exists($field, $input)) {
                    $form[$field] = trim((string) $input[$field]);
                }
            }
            foreach (['is_published', 'show_in_menu', 'show_registration'] as $field) {
                $form[$field] = isset($input[$field]) ? 1 : 0;
            }
            foreach (['de', 'en'] as $language) {
                foreach (['title', 'slug', 'content', 'meta_description'] as $field) {
                    $key = $field . '_' . $language;
                    if (array_key_exists($key, $input)) {
                        $form['translations'][$language][$field] = trim((string) $input[$key]);
                    }
                }
            }
            if ($form['page_type'] !== 'event') {
                $form['event_start'] = '';
                $form['event_end'] = '';
                $form['location'] = '';
                $form['show_registration'] = 0;
            }
        }

        return $form;
    }

    private function createsCycle(int $id, int $parentId): bool
    {
        $seen = [];
        while ($parentId > 0 && !isset($seen[$parentId])) {
            if ($parentId === $id) {
                return true;
            }
            $seen[$parentId] = true;
            $parent = $this->pages->findById($parentId);
            $parentId = (int) ($parent['parent_id'] ?? 0);
        }

        return false;
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function csvCell(mixed $value): string
    {
        $value = (string) $value;
        if (preg_match('/^[=+\-@]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }

    private function renderAdmin(string $template, array $data = []): void
    {
        $data += [
            'adminUser' => $this->auth->user(),
            'adminRoute' => $this->route,
            'flashSuccess' => get_flash('success'),
            'flashError' => get_flash('error'),
        ];
        View::render($template, $data, 'admin');
    }

    private function notFound(): void
    {
        http_response_code(404);
        $this->renderAdmin('admin/not-found', ['pageTitle' => 'Nicht gefunden']);
    }

    private function methodNotAllowed(): void
    {
        http_response_code(405);
        header('Allow: POST');
        $this->renderAdmin('admin/not-found', ['pageTitle' => 'Methode nicht erlaubt']);
    }
}
