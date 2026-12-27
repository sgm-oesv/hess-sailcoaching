<?php
$canonicalUrl = $canonicalUrl ?? absolute_url($lang . '/' . $slug);
$ogTitle = $ogTitle ?? $pageTitle;
$ogDescription = $ogDescription ?? $metaDescription;
$ogSiteName = $ogSiteName ?? 'Hess Sailcoaching';
$ogType = $ogType ?? 'website';
$ogLocale = $ogLocale ?? ($lang === 'de' ? 'de_DE' : 'en_US');
$ogLocaleAlternate = $ogLocaleAlternate ?? ($lang === 'de' ? 'en_US' : 'de_DE');
$ogImage = $ogImage ?? [];
$twitterImage = $twitterImage ?? $ogImage;
$twitterSite = $twitterSite ?? '';
$ogImageUrl = !empty($ogImage['path']) ? absolute_media_url($ogImage['path']) : '';
$twitterImageUrl = !empty($twitterImage['path']) ? absolute_media_url($twitterImage['path']) : '';
?>
<!doctype html>
<html lang="<?= e($lang) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | Hess Sailcoaching</title>
    <meta name="description" content="<?= e($metaDescription) ?>">
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">
    <meta property="og:locale" content="<?= e($ogLocale) ?>">
    <meta property="og:locale:alternate" content="<?= e($ogLocaleAlternate) ?>">
    <meta property="og:site_name" content="<?= e($ogSiteName) ?>">
    <meta property="og:type" content="<?= e($ogType) ?>">
    <meta property="og:title" content="<?= e($ogTitle) ?>">
    <meta property="og:description" content="<?= e($ogDescription) ?>">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
    <?php if ($ogImageUrl !== ''): ?>
        <meta property="og:image" content="<?= e($ogImageUrl) ?>">
        <?php if (stripos($ogImageUrl, 'https://') === 0): ?><meta property="og:image:secure_url" content="<?= e($ogImageUrl) ?>"><?php endif; ?>
        <?php if (!empty($ogImage['width'])): ?><meta property="og:image:width" content="<?= (int) $ogImage['width'] ?>"><?php endif; ?>
        <?php if (!empty($ogImage['height'])): ?><meta property="og:image:height" content="<?= (int) $ogImage['height'] ?>"><?php endif; ?>
        <?php if (!empty($ogImage['mime'])): ?><meta property="og:image:type" content="<?= e($ogImage['mime']) ?>"><?php endif; ?>
        <meta property="og:image:alt" content="<?= e($ogTitle) ?>">
    <?php endif; ?>
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($ogTitle) ?>">
    <meta name="twitter:description" content="<?= e($ogDescription) ?>">
    <?php if ($twitterImageUrl !== ''): ?>
        <meta name="twitter:image" content="<?= e($twitterImageUrl) ?>">
        <meta name="twitter:image:alt" content="<?= e($ogTitle) ?>">
    <?php endif; ?>
    <?php if ($twitterSite !== ''): ?><meta name="twitter:site" content="<?= e($twitterSite) ?>"><?php endif; ?>
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="public-site">
<a class="skip-link" href="#content"><?= e(t('skip_link', $lang)) ?></a>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url($lang . '/home')) ?>" aria-label="Hess Sailcoaching">
            <img class="brand-logo" src="<?= e(asset('images/logo.png')) ?>" alt="Hess Sailcoaching">
        </a>
        <button class="nav-toggle" id="nav-toggle" type="button" aria-expanded="false" aria-controls="main-navigation">
            <span class="nav-toggle-label"><?= e(t('menu', $lang)) ?></span>
        </button>
        <nav class="main-nav" id="main-navigation" aria-label="<?= e(t('menu', $lang)) ?>">
            <?php \HessSailcoaching\View::partial('partials/navigation', ['menu' => $menu, 'lang' => $lang, 'currentSlug' => $slug]); ?>
            <a class="language-switch" href="<?= e(url($languageUrl)) ?>" aria-label="<?= e(t('language_switch', $lang)) ?>"><?= e(strtoupper($otherLanguage)) ?></a>
        </nav>
    </div>
</header>

<main id="content">
    <section class="hero <?= $headerImage ? 'hero-image' : 'hero-gradient' ?>"<?php if ($headerImage): ?> style="background-image:url('<?= e(media_url($headerImage)) ?>')"<?php endif; ?>>
        <div class="hero-overlay"></div>
        <div class="container hero-content">
            <p class="eyebrow">Hess Sailcoaching</p>
            <h1><?= e($pageTitle) ?></h1>
        </div>
    </section>
    <div class="container page-content">
        <?php if ($flashSuccess): ?><div class="flash flash-success" role="status"><?= e($flashSuccess) ?></div><?php endif; ?>
        <?php if ($flashError): ?><div class="flash flash-error" role="alert"><?= e($flashError) ?></div><?php endif; ?>
        <?= $content ?>
    </div>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <div class="footer-text"><?= !empty($settings['footer_' . $lang]) ? $settings['footer_' . $lang] : 'Hess Sailcoaching' ?></div>
        <?php if ($socialLinks): ?>
            <div class="social-links" aria-label="Social Media">
                <?php foreach ($socialLinks as $link): ?>
                    <a class="social-link" href="<?= e($link['url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e(ucfirst($link['platform'])) ?>" title="<?= e(ucfirst($link['platform'])) ?>">
                        <?= social_icon($link['platform']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="footer-bottom">
        <div class="container">© <?= date('Y') ?> Hess Sailcoaching · <a href="<?= e(url('admin')) ?>"><?= e(t('admin', $lang)) ?></a></div>
    </div>
</footer>
</body>
</html>
