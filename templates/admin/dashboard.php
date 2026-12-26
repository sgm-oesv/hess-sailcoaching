<div class="admin-titlebar">
    <div><h1>Übersicht</h1><p class="muted">Willkommen zurück, <?= e($adminUser['name']) ?>.</p></div>
    <div class="admin-actions"><a class="button" href="<?= e(url('admin/pages/create')) ?>">Neue Seite</a></div>
</div>
<div class="stats-grid">
    <a class="stat-card" href="<?= e(url('admin/pages')) ?>"><span class="stat-value"><?= (int) $pageCount ?></span><span class="stat-label">Seiten</span></a>
    <a class="stat-card" href="<?= e(url('admin/pages')) ?>"><span class="stat-value"><?= (int) $eventCount ?></span><span class="stat-label">Veranstaltungen</span></a>
    <a class="stat-card" href="<?= e(url('admin/registrations')) ?>"><span class="stat-value"><?= (int) ($registrationCounts['total'] ?? 0) ?></span><span class="stat-label">Anmeldungen</span></a>
    <a class="stat-card" href="<?= e(url('admin/registrations?status=failed')) ?>"><span class="stat-value"><?= (int) ($registrationCounts['failed'] ?? 0) ?></span><span class="stat-label">E-Mail-Fehler</span></a>
</div>
<section class="panel">
    <div class="admin-titlebar"><h2>Zuletzt eingegangen</h2><a href="<?= e(url('admin/registrations')) ?>">Alle anzeigen</a></div>
    <?php if ($recentRegistrations): ?>
        <div class="table-wrapper"><table>
            <thead><tr><th>ID</th><th>Eingegangen</th><th>Veranstaltung</th><th>Name</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($recentRegistrations as $registration): ?>
                <tr>
                    <td>#<?= (int) $registration['id'] ?></td>
                    <td><?= e($registration['created_at']) ?></td>
                    <td><?= e($registration['event_title']) ?></td>
                    <td><a href="<?= e(url('admin/registrations/view?id=' . $registration['id'])) ?>"><?= e($registration['name']) ?></a></td>
                    <td><span class="badge <?= $registration['notification_status'] === 'failed' || $registration['confirmation_status'] === 'failed' ? 'badge-danger' : 'badge-success' ?>"><?= e($registration['notification_status']) ?> / <?= e($registration['confirmation_status']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php else: ?><p class="muted">Noch keine Anmeldungen vorhanden.</p><?php endif; ?>
</section>
