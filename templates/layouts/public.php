<!doctype html>
<html lang="<?= e($lang) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | Hess Sailcoaching</title>
    <meta name="description" content="<?= e($metaDescription) ?>">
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
