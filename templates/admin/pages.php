<div class="admin-titlebar">
    <div><h1>Seiten & Veranstaltungen</h1><p class="muted">Inhalte, Headerbilder und DE/EN-URLs verwalten.</p></div>
    <div class="admin-actions"><a class="button" href="<?= e(url('admin/pages/create')) ?>">Neue Seite</a></div>
</div>
<section class="panel">
<div class="table-wrapper"><table>
    <thead><tr><th>Titel DE</th><th>Titel EN</th><th>Typ</th><th>Status</th><th>Anmeldung</th><th>Aktualisiert</th><th>Aktionen</th></tr></thead>
    <tbody>
    <?php foreach ($pages as $page): ?>
        <?php $de = $page['translations']['de'] ?? []; $en = $page['translations']['en'] ?? []; ?>
        <tr>
            <td><strong><?= e($de['title'] ?? '—') ?></strong><br><small class="muted">/<?= e($de['slug'] ?? '') ?></small></td>
            <td><?= e($en['title'] ?? '—') ?><br><small class="muted">/<?= e($en['slug'] ?? '') ?></small></td>
            <td><?= $page['page_type'] === 'event' ? 'Veranstaltung' : 'Seite' ?></td>
            <td>
                <span class="badge <?= $page['is_published'] ? 'badge-success' : 'badge-warning' ?>"><?= $page['is_published'] ? 'online' : 'entwurf' ?></span>
                <?php if ($page['show_in_menu']): ?><span class="badge">Menü</span><?php endif; ?>
            </td>
            <td><?= $page['show_registration'] ? '<span class="badge badge-success">aktiv</span>' : '—' ?></td>
            <td><?= e($page['updated_at']) ?></td>
            <td>
                <a class="button-secondary" href="<?= e(url('admin/pages/edit?id=' . $page['id'])) ?>">Bearbeiten</a>
                <form class="inline-form delete-form" method="post" action="<?= e(url('admin/pages/delete')) ?>" data-confirm="Seite wirklich löschen? Vorhandene Anmeldungen bleiben gespeichert.">
                    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $page['id'] ?>">
                    <button class="button-secondary" type="submit">Löschen</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php if (!$pages): ?><p class="muted">Noch keine Seiten vorhanden.</p><?php endif; ?>
</section>
