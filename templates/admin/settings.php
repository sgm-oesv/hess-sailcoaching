<?php
$field = static function (string $key) use ($settings): string {
    if (is_post() && array_key_exists($key, $_POST)) {
        return (string) $_POST[$key];
    }
    return (string) ($settings[$key] ?? '');
};
$templateField = static function (string $type, string $language) use ($settings): string {
    $key = 'mail_template_' . $type . '_' . $language;
    if (is_post() && array_key_exists($key, $_POST)) {
        return (string) $_POST[$key];
    }
    $value = trim((string) ($settings[$key] ?? ''));
    return $value !== '' ? $value : \HessSailcoaching\MailTemplateRenderer::default($type, $language);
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
        <p class="muted">Aktueller Versandweg: <strong><?= e($mailTransport) ?></strong>. Produktiv verfügbar sind <code>mail</code>, <code>smtp</code> über PHPMailer und <code>symfony</code> über Symfony Mailer. Absenderadresse, Absendername und SMTP-Zugang werden über die Server-Umgebung konfiguriert; für die SMTP-Varianten ist <code>composer install</code> erforderlich.</p>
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
        <h2>E-Mail-Vorlagen</h2>
        <p class="muted">Die Vorlagen sind reine Textnachrichten. Dynamische Inhalte werden über Marker wie <code>###EVENT_TITLE###</code> eingefügt. Ein leeres Feld verwendet den jeweiligen Standardtext.</p>
        <div class="form-row">
            <section class="form-section">
                <h3>DE – Nachricht an den Formularempfänger</h3>
                <div class="form-field"><label for="mail-notification-de">Benachrichtigung bei neuer Anmeldung</label><textarea id="mail-notification-de" name="mail_template_notification_de" rows="14" maxlength="10000"><?= e($templateField('notification', 'de')) ?></textarea></div>
            </section>
            <section class="form-section">
                <h3>EN – Nachricht an den Formularempfänger</h3>
                <div class="form-field"><label for="mail-notification-en">Notification for a new registration</label><textarea id="mail-notification-en" name="mail_template_notification_en" rows="14" maxlength="10000"><?= e($templateField('notification', 'en')) ?></textarea></div>
            </section>
        </div>
        <div class="form-row">
            <section class="form-section">
                <h3>DE – Nachricht an den Formularabsender</h3>
                <div class="form-field"><label for="mail-confirmation-de">Bestätigung an die anmeldende Person</label><textarea id="mail-confirmation-de" name="mail_template_confirmation_de" rows="12" maxlength="10000"><?= e($templateField('confirmation', 'de')) ?></textarea></div>
            </section>
            <section class="form-section">
                <h3>EN – Nachricht an den Formularabsender</h3>
                <div class="form-field"><label for="mail-confirmation-en">Confirmation to the submitting person</label><textarea id="mail-confirmation-en" name="mail_template_confirmation_en" rows="12" maxlength="10000"><?= e($templateField('confirmation', 'en')) ?></textarea></div>
            </section>
        </div>
        <h3>Verfügbare Marker</h3>
        <p class="muted">Die Marker einschließlich <code>###</code> und in Großschreibung übernehmen. Sie können in allen vier Vorlagen verwendet werden.</p>
        <div class="table-wrapper">
            <table>
                <thead><tr><th>Marker</th><th>Verwendung</th></tr></thead>
                <tbody>
                    <?php foreach (\HessSailcoaching\MailTemplateRenderer::markers() as $marker): ?>
                        <tr><td><code><?= e($marker['marker']) ?></code></td><td><?= e($marker['description']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <section class="form-section">
        <h2>Standard-Headerbild</h2>
        <?php if (!empty($settings['default_header_image'])): ?><img class="current-image" src="<?= e(media_url($settings['default_header_image'])) ?>" alt="Aktuelles Standard-Headerbild"><?php endif; ?>
        <div class="form-field"><input type="file" name="default_header" accept="image/jpeg,image/png,image/webp,image/gif"><small>Wird verwendet, wenn eine Seite in der jeweiligen Sprache kein eigenes Headerbild hat.</small></div>
    </section>
    <section class="form-section">
        <h2>Open Graph & Social Sharing</h2>
        <p class="muted">Diese Angaben steuern die Vorschau beim Teilen auf Facebook, LinkedIn, Twitter/X und anderen Plattformen. Seiten mit eigenem Headerbild verwenden dieses Bild bevorzugt.</p>
        <div class="form-row">
            <div class="form-field"><label for="og-site-name">Site-Name *</label><input id="og-site-name" type="text" name="og_site_name" value="<?= e($field('og_site_name')) ?>" required maxlength="190"></div>
            <div class="form-field"><label for="og-default-title">Standard-OG-Titel (Fallback)</label><input id="og-default-title" type="text" name="og_default_title" value="<?= e($field('og_default_title')) ?>" maxlength="255"></div>
            <div class="form-field"><label for="og-twitter-site">Twitter/X-Name (optional)</label><input id="og-twitter-site" type="text" name="og_twitter_site" value="<?= e($field('og_twitter_site')) ?>" maxlength="16" pattern="@?[A-Za-z0-9_]{1,15}" placeholder="@hess_sail"></div>
        </div>
        <div class="form-field"><label for="og-default-description">Standard-OG-Beschreibung (Fallback)</label><textarea id="og-default-description" name="og_default_description" rows="3" maxlength="500"><?= e($field('og_default_description')) ?></textarea></div>
        <div class="form-field">
            <label for="og-default-image">Standard-OG-Bild (Fallback)</label>
            <?php if (!empty($settings['og_default_image'])): ?><img class="current-image" src="<?= e(media_url($settings['og_default_image'])) ?>" alt="Aktuelles Standard-OG-Bild"><?php endif; ?>
            <input id="og-default-image" type="file" name="og_default_image" accept="image/jpeg,image/png,image/webp,image/gif">
            <small>Wird verwendet, wenn eine Seite kein eigenes Headerbild hat. Beim Hochladen werden 1200×630- und 1200×675-JPEG-Varianten erzeugt. Dafür wird GD oder Imagick benötigt; ohne beides bleibt das Originalbild als Fallback erhalten.</small>
        </div>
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
