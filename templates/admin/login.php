<h1>Admin-Login</h1>
<p class="muted">Melden Sie sich an, um Inhalte und Anmeldungen zu verwalten.</p>
<?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<form class="admin-form" method="post" action="<?= e(url('admin/login')) ?>">
    <?= csrf_field() ?>
    <div class="form-field">
        <label for="login-email">E-Mail-Adresse</label>
        <input id="login-email" type="email" name="email" value="<?= e($email) ?>" required autocomplete="username">
    </div>
    <div class="form-field">
        <label for="login-password">Passwort</label>
        <input id="login-password" type="password" name="password" required autocomplete="current-password">
    </div>
    <div class="form-actions"><button class="button" type="submit">Anmelden</button></div>
</form>
<p class="muted"><a href="<?= e(url('de/home')) ?>">← Zur Website</a></p>
