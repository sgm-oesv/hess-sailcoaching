<div class="admin-titlebar">
    <div><h1>Mein Profil</h1><p class="muted">Name, E-Mail-Adresse und Passwort direkt ändern.</p></div>
    <div class="admin-actions"><a class="button-secondary" href="<?= e(url('admin')) ?>">Zur Übersicht</a></div>
</div>
<?php if ($errors): ?>
    <div class="error-summary" role="alert"><strong>Bitte prüfen Sie Ihre Eingaben:</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<form class="admin-form" method="post" action="<?= e(url('admin/profile')) ?>">
    <?= csrf_field() ?>
    <section class="form-section">
        <h2>Benutzerdaten</h2>
        <div class="form-field">
            <label for="profile-name">Name *</label>
            <input id="profile-name" type="text" name="name" value="<?= e($profile['name']) ?>" required maxlength="190" autocomplete="name">
        </div>
        <div class="form-field">
            <label for="profile-email">E-Mail-Adresse *</label>
            <input id="profile-email" type="email" name="email" value="<?= e($profile['email']) ?>" required maxlength="190" autocomplete="email">
        </div>
        <div class="form-field">
            <label for="profile-password">Neues Passwort</label>
            <input id="profile-password" type="password" name="password" minlength="12" autocomplete="new-password">
            <small>Mindestens 12 Zeichen. Das Feld leer lassen, um das bisherige Passwort beizubehalten.</small>
        </div>
    </section>
    <div class="form-actions"><button class="button" type="submit">Änderungen speichern</button></div>
</form>
