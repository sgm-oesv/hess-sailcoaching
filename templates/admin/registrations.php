<div class="admin-titlebar">
    <div><h1>Anmeldungen</h1><p class="muted">Eingänge prüfen, E-Mail-Status kontrollieren und Daten exportieren.</p></div>
    <div class="admin-actions"><a class="button" href="<?= e(url('admin/registrations/export') . '?' . http_build_query($filters)) ?>">CSV exportieren</a></div>
</div>
<section class="panel">
<form class="admin-form" method="get" action="<?= e(url('admin/registrations')) ?>">
    <input type="hidden" name="route" value="admin/registrations">
    <div class="form-row">
        <div class="form-field"><label for="filter-search">Suche</label><input id="filter-search" type="search" name="search" value="<?= e($filters['search']) ?>" placeholder="Name, E-Mail oder Veranstaltung"></div>
        <div class="form-field"><label for="filter-event">Veranstaltung</label><select id="filter-event" name="page_id"><option value="0">Alle</option><?php foreach ($events as $event): ?><?php $title = $event['translations']['de']['title'] ?? $event['translations']['en']['title'] ?? ('#' . $event['id']); ?><option value="<?= (int) $event['id'] ?>"<?= selected($filters['page_id'], $event['id']) ?>><?= e($title) ?></option><?php endforeach; ?></select></div>
        <div class="form-field"><label for="filter-status">E-Mail-Status</label><select id="filter-status" name="status"><option value="">Alle</option><option value="pending"<?= selected($filters['status'], 'pending') ?>>Ausstehend</option><option value="sent"<?= selected($filters['status'], 'sent') ?>>Versendet</option><option value="failed"<?= selected($filters['status'], 'failed') ?>>Fehler</option></select></div>
        <div class="form-field"><button class="button" type="submit">Filtern</button></div>
    </div>
</form>
</section>
<section class="panel">
<?php if ($registrations): ?>
<div class="table-wrapper"><table>
    <thead><tr><th>ID</th><th>Eingegangen</th><th>Veranstaltung</th><th>Name</th><th>E-Mail</th><th>Benachrichtigung</th><th>Bestätigung</th><th></th></tr></thead>
    <tbody><?php foreach ($registrations as $registration): ?><tr>
        <td>#<?= (int) $registration['id'] ?></td><td><?= e($registration['created_at']) ?></td><td><?= e($registration['event_title']) ?></td><td><?= e($registration['name']) ?></td><td><?= e($registration['email']) ?></td>
        <td><span class="badge <?= $registration['notification_status'] === 'failed' ? 'badge-danger' : ($registration['notification_status'] === 'sent' ? 'badge-success' : 'badge-warning') ?>"><?= e($registration['notification_status']) ?></span></td>
        <td><span class="badge <?= $registration['confirmation_status'] === 'failed' ? 'badge-danger' : ($registration['confirmation_status'] === 'sent' ? 'badge-success' : 'badge-warning') ?>"><?= e($registration['confirmation_status']) ?></span></td>
        <td class="row-actions">
            <a class="button-secondary" href="<?= e(url('admin/registrations/view?id=' . $registration['id'])) ?>">Details</a>
            <form class="inline-form delete-form" method="post" action="<?= e(url('admin/registrations/delete')) ?>" data-confirm="<?= e('Anmeldung #' . $registration['id'] . ' wirklich endgültig löschen?') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $registration['id'] ?>">
                <button class="icon-button delete-button" type="submit" title="Löschen" aria-label="<?= e('Anmeldung #' . $registration['id'] . ' löschen') ?>">
                    <svg class="action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M7 7l1 13h8l1-13M10 11v5M14 11v5"></path></svg>
                </button>
            </form>
        </td>
    </tr><?php endforeach; ?></tbody>
</table></div>
<?php else: ?><p class="muted">Keine Anmeldungen gefunden.</p><?php endif; ?>
</section>
