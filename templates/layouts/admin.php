<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | Hess Sailcoaching CMS</title>
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>">
    <link rel="stylesheet" href="<?= e(asset_versioned('css/app.css')) ?>">
    <script src="<?= e(asset_versioned('js/app.js')) ?>" defer></script>
</head>
<body class="admin-body">
<header class="admin-header">
    <div class="admin-header-inner">
        <a class="admin-brand" href="<?= e(url('admin')) ?>">Hess Sailcoaching <span>CMS</span></a>
        <nav class="admin-nav" aria-label="Admin-Navigation">
            <a class="admin-nav-link<?= $adminRoute === 'admin' ? ' active' : '' ?>" href="<?= e(url('admin')) ?>">Übersicht</a>
            <a class="admin-nav-link<?= str_starts_with($adminRoute, 'admin/pages') ? ' active' : '' ?>" href="<?= e(url('admin/pages')) ?>">Seiten</a>
            <a class="admin-nav-link<?= str_starts_with($adminRoute, 'admin/registrations') ? ' active' : '' ?>" href="<?= e(url('admin/registrations')) ?>">Anmeldungen</a>
            <a class="admin-nav-link<?= $adminRoute === 'admin/settings' ? ' active' : '' ?>" href="<?= e(url('admin/settings')) ?>">Einstellungen</a>
            <a class="admin-nav-link" href="<?= e(url('de/home')) ?>" target="_blank" rel="noopener">Website ↗</a>
        </nav>
        <div class="admin-user">
            <a class="admin-user-name" href="<?= e(url('admin/profile')) ?>" title="Mein Profil bearbeiten"><?= e($adminUser['name']) ?></a>
            <form method="post" action="<?= e(url('admin/logout')) ?>">
                <?= csrf_field() ?>
                <button class="button-secondary" type="submit">Abmelden</button>
            </form>
        </div>
    </div>
</header>
<main class="admin-main">
    <div class="admin-container">
        <?php if ($flashSuccess): ?><div class="flash flash-success" role="status"><?= e($flashSuccess) ?></div><?php endif; ?>
        <?php if ($flashError): ?><div class="flash flash-error" role="alert"><?= e($flashError) ?></div><?php endif; ?>
        <?= $content ?>
    </div>
</main>
</body>
</html>
