<?php
$field = static function (string $key) use ($settings): string {
    if (is_post() && array_key_exists($key, $_POST)) {
        return (string) $_POST[$key];
    }
    return (string) ($settings[$key] ?? '');
};
$socialRows = $socialLinks;
if (is_post() && isset($_POST['social_platform']) && is_array($_POST['social_platform'])) {
    $socialRows = [];
    foreach ($_POST['social_platform'] as $index => $platform) {
        $socialRows[] = ['platform' => (string) $platform, 'url' => (string) ($_POST['social_url'][$index] ?? '')];
    }
}
if (!$socialRows) {
    $socialRows = [['platform' => 'facebook', 'url' => '']];
}
?>
<div class="admin-titlebar"><div><h1>Allgemeine Einstellungen</h1><p class="muted">Footer, Social Media und E-Mail-Empfang zentral pflegen.</p></div></div>
<?php if ($errors): ?><div class="error-summary" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form class="admin-form" method="post" action="<?= e(url('admin/settings')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <section class="form-section">
        <h2>Anmelde-E-Mails</h2>
        <div class="form-field"><label for="recipient">Empfängeradresse für neue Anmeldungen *</label><input id="recipient" type="email" name="registration_recipient" value="<?= e($field('registration_recipient')) ?>" required></div>
        <p class="muted">Aktueller Versandweg: <strong><?= e($mailTransport) ?></strong><?= $smtpHost ? ' · SMTP-Host: ' . e($smtpHost) : '' ?>. SMTP-Zugangsdaten werden aus Sicherheitsgründen über die Server-Umgebung konfiguriert, nicht im Browser gespeichert.</p>
        <?php if ($mailTransport === 'log'): ?><div class="flash flash-error">Der Log-Transport schreibt E-Mails nur in eine Datei und versendet sie nicht wirklich.</div><?php endif; ?>
    </section>
    <div class="form-row">
        <section class="form-section"><h2>Fußzeile Deutsch</h2><div class="form-field rich-text-field" data-rich-text><textarea id="footer-de" name="footer_de" rows="8" aria-label="Fußzeile Deutsch" data-rich-text-source><?= e($field('footer_de')) ?></textarea><div class="rich-text-editor" data-rich-text-editor contenteditable="true" role="textbox" aria-multiline="true" aria-label="Fußzeile Deutsch" spellcheck="true" hidden><?= sanitize_html($field('footer_de')) ?></div><small>Der Editor unterstützt grundlegende Formatierungen und Links. Skripte werden beim Speichern entfernt.</small></div></section>
        <section class="form-section"><h2>Footer English</h2><div class="form-field rich-text-field" data-rich-text><textarea id="footer-en" name="footer_en" rows="8" aria-label="Footer English" data-rich-text-source><?= e($field('footer_en')) ?></textarea><div class="rich-text-editor" data-rich-text-editor contenteditable="true" role="textbox" aria-multiline="true" aria-label="Footer English" spellcheck="true" hidden><?= sanitize_html($field('footer_en')) ?></div><small>The editor supports basic formatting and links. Scripts are removed when saving.</small></div></section>
    </div>
    <div class="form-row">
        <section class="form-section"><h2>Einwilligungstext Deutsch</h2><div class="form-field"><textarea name="consent_text_de" rows="5"><?= e($field('consent_text_de')) ?></textarea></div></section>
        <section class="form-section"><h2>Consent text English</h2><div class="form-field"><textarea name="consent_text_en" rows="5"><?= e($field('consent_text_en')) ?></textarea></div></section>
    </div>
    <section class="form-section">
        <h2>Standard-Headerbild</h2>
        <?php if (!empty($settings['default_header_image'])): ?><img class="current-image" src="<?= e(media_url($settings['default_header_image'])) ?>" alt="Aktuelles Standard-Headerbild"><?php endif; ?>
        <div class="form-field"><input type="file" name="default_header" accept="image/jpeg,image/png,image/webp,image/gif"><small>Wird verwendet, wenn eine Seite in der jeweiligen Sprache kein eigenes Headerbild hat.</small></div>
    </section>
    <section class="form-section">
        <h2>Social-Media-Symbole rechts unten</h2>
        <div id="social-rows">
            <?php foreach ($socialRows as $row): ?>
                <div class="social-row">
                    <select name="social_platform[]" aria-label="Plattform"><?php foreach (\HessSailcoaching\SocialIcon::platforms() as $platform): ?><option value="<?= e($platform) ?>"<?= selected($row['platform'], $platform) ?>><?= e(ucfirst($platform)) ?></option><?php endforeach; ?></select>
                    <input type="url" name="social_url[]" value="<?= e($row['url']) ?>" placeholder="https://..." aria-label="Social-Media-URL">
                    <button class="button-secondary remove-social-row" type="button">Entfernen</button>
                </div>
            <?php endforeach; ?>
        </div>
        <button class="button-secondary" id="add-social-row" type="button">Weiteres Symbol hinzufügen</button>
        <template id="social-row-template">
            <div class="social-row">
                <select name="social_platform[]" aria-label="Plattform"><?php foreach (\HessSailcoaching\SocialIcon::platforms() as $platform): ?><option value="<?= e($platform) ?>"><?= e(ucfirst($platform)) ?></option><?php endforeach; ?></select>
                <input type="url" name="social_url[]" placeholder="https://..." aria-label="Social-Media-URL">
                <button class="button-secondary remove-social-row" type="button">Entfernen</button>
            </div>
        </template>
    </section>
    <div class="form-actions"><button class="button" type="submit">Einstellungen speichern</button></div>
</form>
