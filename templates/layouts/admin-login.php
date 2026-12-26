<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | Hess Sailcoaching</title>
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="login-body">
<main class="login-card">
    <div class="login-brand">HESS <span>SAILCOACHING</span></div>
    <?= $content ?>
</main>
</body>
</html>
