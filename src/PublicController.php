<?php

declare(strict_types=1);

namespace HessSailcoaching;

use InvalidArgumentException;

final class PublicController
{
    private PageRepository $pages;
    private SettingsRepository $settings;
    private RegistrationService $registrationService;

    public function __construct()
    {
        $this->pages = new PageRepository();
        $this->settings = new SettingsRepository();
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

        $this->renderPage($page, $language, $slug);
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

        flash('success', !empty($result['mail_error'])
            ? t('success_mail_error', $language)
            : t('success', $language));
        redirect($language . '/' . $translation['slug'] . '?sent=1#registration');
    }

    private function renderPage(?array $page, string $language, string $slug, array $formErrors = [], array $formInput = []): void
    {
        $fullPage = null;
        if ($page && isset($page['id'])) {
            $fullPage = $this->pages->findById((int) $page['id']);
            if ($fullPage) {
                $translation = $fullPage['translations'][$language] ?? null;
                if ($translation) {
                    $page = array_merge($fullPage, $translation);
                }
            }
        }

        $otherLanguage = $language === 'de' ? 'en' : 'de';
        $otherTranslation = $fullPage['translations'][$otherLanguage] ?? null;
        $languageUrl = $otherTranslation
            ? $otherLanguage . '/' . $otherTranslation['slug']
            : $otherLanguage . '/home';
        $settings = $this->settings->all();
        $isHome = $page && ($page['slug'] ?? '') === 'home';
        $title = $page['title'] ?? t('not_found', $language);

        View::render('public/page', [
            'page' => $page,
            'lang' => $language,
            'slug' => $slug,
            'pageTitle' => $title,
            'metaDescription' => $page['meta_description'] ?? 'Hess Sailcoaching – Segeltraining mit Stefan Hess',
            'headerImage' => $page['header_image'] ?? ($settings['default_header_image'] ?? ''),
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
            'flashSuccess' => get_flash('success'),
            'flashError' => get_flash('error'),
        ]);
    }
}
