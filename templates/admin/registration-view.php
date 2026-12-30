<div class="admin-titlebar">
    <div><h1>Anmeldung #<?= (int) $registration['id'] ?></h1><p class="muted">Eingegangen am <?= e($registration['created_at']) ?></p></div>
    <div class="admin-actions">
        <a class="button-secondary" href="<?= e(url('admin/registrations')) ?>">Zur Übersicht</a>
        <form class="inline-form delete-form" method="post" action="<?= e(url('admin/registrations/delete')) ?>" data-confirm="<?= e('Anmeldung #' . $registration['id'] . ' wirklich endgültig löschen?') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $registration['id'] ?>">
            <button class="button-secondary delete-button" type="submit">Anmeldung löschen</button>
        </form>
    </div>
</div>
<section class="panel">
    <h2><?= e($registration['event_title']) ?></h2>
    <dl class="detail-list">
        <div><dt>Name</dt><dd><?= e($registration['name']) ?></dd></div>
        <div><dt>E-Mail</dt><dd><a href="mailto:<?= e($registration['email']) ?>"><?= e($registration['email']) ?></a></dd></div>
        <div><dt>Adresse</dt><dd><?= nl2br(e($registration['address'])) ?></dd></div>
        <div><dt>Geburtsdatum</dt><dd><?= e(format_date($registration['birth_date'], $registration['language'])) ?></dd></div>
        <div><dt>Bootsklasse</dt><dd><?= e($registration['boat_class']) ?></dd></div>
        <div><dt>Charterboot</dt><dd><?= $registration['charter_boat'] ? 'Ja' : 'Nein' ?></dd></div>
        <div><dt>Wunschtermin</dt><dd><?= nl2br(e($registration['preferred_date'])) ?></dd></div>
        <div><dt>Sprache</dt><dd><?= e(strtoupper($registration['language'])) ?></dd></div>
        <div><dt>Einwilligung</dt><dd><?= e($registration['consent_at']) ?><br><small><?= e($registration['consent_text']) ?></small></dd></div>
    </dl>
</section>
<section class="panel">
    <h2>E-Mail-Status</h2>
    <p>Benachrichtigung: <span class="badge <?= $registration['notification_status'] === 'failed' ? 'badge-danger' : 'badge-success' ?>"><?= e($registration['notification_status']) ?></span><br>
    Bestätigung: <span class="badge <?= $registration['confirmation_status'] === 'failed' ? 'badge-danger' : 'badge-success' ?>"><?= e($registration['confirmation_status']) ?></span></p>
    <?php if ($registration['mail_error']): ?><pre class="mail-error"><?= e($registration['mail_error']) ?></pre><?php endif; ?>
    <form method="post" action="<?= e(url('admin/registrations/resend')) ?>" data-confirm="Beide E-Mails wirklich erneut versenden?">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $registration['id'] ?>">
        <button class="button" type="submit">E-Mails erneut senden</button>
    </form>
</section>
