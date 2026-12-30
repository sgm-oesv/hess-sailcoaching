<?php

declare(strict_types=1);

namespace HessSailcoaching;

use InvalidArgumentException;

final class PublicController
{
    private PageRepository $pages;
    private SettingsRepository $settings;
    private OpenGraphImageManager $openGraphImages;
    private RegistrationService $registrationService;

    public function __construct(?OpenGraphImageManager $openGraphImages = null)
    {
        $this->pages = new PageRepository();
        $this->settings = new SettingsRepository();
        $this->openGraphImages = $openGraphImages ?? new OpenGraphImageManager();
        $registrations = new RegistrationRepository();
        $this->registrationService = new RegistrationService(
            $this->pages,
            $registrations,
            $this->settings,
            new Mailer()
        );
    }

    public function handle(string $route): void
    {
        $segments = $route !== '' ? explode('/', $route) : [];
        $first = $segments[0] ?? '';
        if (!in_array($first, ['de', 'en'], true)) {
            redirect('de/' . $route);
        }

        $language = array_shift($segments);
        $slug = implode('/', $segments);
        if ($slug === '') {
            $slug = 'home';
        }
        $page = $this->pages->findBySlug($language, $slug);
        if (!$page) {
            http_response_code(404);
            $this->renderPage(null, $language, 'home');
            return;
        }

        $registrationSent = isset($_GET['sent']) && $_GET['sent'] === '1';
        $this->renderPage($page, $language, $slug, [], [], $registrationSent);
    }

    public function register(): void
    {
        require_csrf();
        $language = ($_POST['language'] ?? 'de') === 'en' ? 'en' : 'de';
        $pageId = (int) ($_POST['page_id'] ?? 0);
        $page = $this->pages->findById($pageId);
        $translation = $page['translations'][$language] ?? null;

        if (!$page || !$translation) {
            http_response_code(404);
            $this->renderPage(null, $language, 'home');
            return;
        }

        $started = (int) ($_POST['form_started'] ?? 0);
        $elapsed = time() - $started;
        if ($started <= 0 || $elapsed < 2 || $elapsed > 7200) {
            $this->renderPage($page, $language, $translation['slug'], ['spam' => t('error_spam', $language)], $_POST);
            return;
        }

        try {
            $result = $this->registrationService->submit($pageId, $language, $_POST);
        } catch (InvalidArgumentException $exception) {
            http_response_code(404);
            $this->renderPage(null, $language, 'home');
            return;
        }

        if (!$result['success']) {
            $this->renderPage($page, $language, $translation['slug'], $result['errors'], $_POST);
            return;
        }

        $query = !empty($result['mail_error']) ? '?sent=1&mail_error=1' : '?sent=1';
        redirect($language . '/' . $translation['slug'] . $query . '#registration');
    }

    private function renderPage(?array $page, string $language, string $slug, array $formErrors = [], array $formInput = [], bool $registrationSent = false): void
    {
        $fullPage = null;
        if ($page && isset($page['id'])) {
            $fullPage = $this->pages->findById((int) $page['id']);
            if ($fullPage) {
                $translation = $fullPage['translations'][$language] ?? null;
                if ($translation) {
                    // Die translations-ID darf nicht die ID der eigentlichen Seite ersetzen.
                    $page = array_merge($fullPage, $translation, ['id' => (int) $fullPage['id']]);
                }
            }
        }

        $pdfFile = $page['pdf_file'] ?? null;
        if ($language === 'en' && trim((string) $pdfFile) === '') {
            $pdfFile = $page['translations']['de']['pdf_file'] ?? null;
        }

        $otherLanguage = $language === 'de' ? 'en' : 'de';
        $otherTranslation = $fullPage['translations'][$otherLanguage] ?? null;
        $languageUrl = $otherTranslation
            ? $otherLanguage . '/' . $otherTranslation['slug']
            : $otherLanguage . '/home';
        $settings = $this->settings->all();
        $isHome = $page && ($page['slug'] ?? '') === 'home';
        $title = $page['title'] ?? t('not_found', $language);
        $siteName = trim((string) ($settings['og_site_name'] ?? '')) ?: 'Hess Sailcoaching';
        $description = trim((string) ($page['meta_description'] ?? ''));
        if ($description === '') {
            $description = trim((string) ($settings['og_default_description'] ?? ''));
        }
        if ($description === '') {
            $description = 'Hess Sailcoaching – Segeltraining mit Stefan Hess';
        }
        $defaultTitle = trim((string) ($settings['og_default_title'] ?? ''));
        $ogTitle = $title !== '' ? $title : ($defaultTitle !== '' ? $defaultTitle : $siteName);
        $headerImage = !empty($page['header_image'])
            ? $page['header_image']
            : ($settings['default_header_image'] ?? '');
        $ogSources = array_values(array_unique(array_filter([
            $page['header_image'] ?? null,
            $settings['og_default_image'] ?? null,
            $settings['default_header_image'] ?? null,
            'assets/images/logo.png',
        ], static fn ($source): bool => is_string($source) && trim($source) !== '')));
        $ogImages = [];
        foreach ($ogSources as $ogSource) {
            $ogImages = $this->openGraphImages->ensureVariants($ogSource);
            if ($ogImages !== []) {
                break;
            }
        }
        $ogImage = $ogImages['og'] ?? [];
        $twitterImage = $ogImages['twitter'] ?? $ogImage;
        $canonicalPath = $language . '/' . ($page['slug'] ?? ($slug !== '' ? $slug : 'home'));
        $ogLocale = $language === 'de' ? 'de_DE' : 'en_US';
        $ogLocaleAlternate = $language === 'de' ? 'en_US' : 'de_DE';
        $ogType = $page && ($page['page_type'] ?? '') === 'event' ? 'article' : 'website';
        $twitterSite = trim((string) ($settings['og_twitter_site'] ?? ''));
        $registrationMessage = null;
        if ($registrationSent && $page && ($page['page_type'] ?? '') === 'event' && !empty($page['show_registration'])) {
            $registrationMessage = isset($_GET['mail_error']) && $_GET['mail_error'] === '1'
                ? t('success_mail_error', $language)
                : t('success', $language);
        }

        View::render('public/page', [
            'page' => $page,
            'lang' => $language,
            'slug' => $slug,
            'pageTitle' => $title,
            'metaDescription' => $description,
            'headerImage' => $headerImage,
            'pdfFile' => $pdfFile,
            'canonicalUrl' => absolute_url($canonicalPath),
            'ogTitle' => $ogTitle,
            'ogDescription' => $description,
            'ogSiteName' => $siteName,
            'ogType' => $ogType,
            'ogLocale' => $ogLocale,
            'ogLocaleAlternate' => $ogLocaleAlternate,
            'ogImage' => $ogImage,
            'twitterImage' => $twitterImage,
            'twitterSite' => $twitterSite,
            'menu' => $this->pages->menu($language),
            'children' => $fullPage ? $this->pages->children((int) $fullPage['id'], $language) : [],
            'events' => $isHome ? $this->pages->upcomingEvents($language) : [],
            'isHome' => $isHome,
            'settings' => $settings,
            'socialLinks' => $this->settings->socialLinks(),
            'languageUrl' => $languageUrl,
            'otherLanguage' => $otherLanguage,
            'formErrors' => $formErrors,
            'formInput' => $formInput,
            'registrationMessage' => $registrationMessage,
            'flashSuccess' => get_flash('success'),
            'flashError' => get_flash('error'),
        ]);
    }
}
