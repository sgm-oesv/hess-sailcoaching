<?php $search = $search ?? ''; ?>
<div class="admin-titlebar">
    <div><h1>Seiten & Veranstaltungen</h1><p class="muted">Inhalte, Headerbilder und DE/EN-URLs verwalten.</p></div>
    <div class="admin-actions"><a class="button" href="<?= e(url('admin/pages/create')) ?>">Neue Seite</a></div>
</div>
<form class="admin-search" method="get" action="<?= e(url('admin/pages')) ?>" role="search">
    <div class="form-field">
        <label for="page-search">Seiten durchsuchen</label>
        <input id="page-search" type="search" name="q" value="<?= e($search) ?>" maxlength="190" placeholder="Titel, Slug, Typ oder Status …">
    </div>
    <button class="button-secondary" type="submit">Suchen</button>
    <?php if ($search !== ''): ?><a class="button-secondary" href="<?= e(url('admin/pages')) ?>">Zurücksetzen</a><?php endif; ?>
</form>
<?php if ($search !== ''): ?><p class="muted admin-search-summary"><?= count($pages) ?> Treffer für <strong>„<?= e($search) ?>“</strong></p><?php endif; ?>
<section class="panel">
<div class="table-wrapper"><table>
    <thead><tr><th>Titel DE</th><th>Titel EN</th><th>Typ</th><th>Status</th><th>Anmeldung</th><th>Aktualisiert</th><th>Aktionen</th></tr></thead>
    <tbody>
    <?php foreach ($pages as $page): ?>
        <?php $de = $page['translations']['de'] ?? []; $en = $page['translations']['en'] ?? []; ?>
        <?php $isPublished = !empty($page['is_published']); $visibilityAction = $isPublished ? 'Seite ausblenden' : 'Seite einblenden'; ?>
        <tr class="page-row<?= $isPublished ? '' : ' page-hidden' ?>">
            <td><strong><?= e($de['title'] ?? '—') ?></strong><br><small class="muted">/<?= e($de['slug'] ?? '') ?></small></td>
            <td><?= e($en['title'] ?? '—') ?><br><small class="muted">/<?= e($en['slug'] ?? '') ?></small></td>
            <td><?= $page['page_type'] === 'event' ? 'Veranstaltung' : 'Seite' ?></td>
            <td>
                <form class="inline-form visibility-form" method="post" action="<?= e(url('admin/pages/visibility')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $page['id'] ?>">
                    <input type="hidden" name="published" value="<?= $isPublished ? '0' : '1' ?>">
                    <input type="hidden" name="q" value="<?= e($search) ?>">
                    <button class="visibility-toggle <?= $isPublished ? 'is-published' : 'is-unpublished' ?>" type="submit" title="<?= e($visibilityAction) ?>" aria-label="<?= e($visibilityAction) ?>">
                        <svg class="visibility-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"></path>
                            <circle cx="12" cy="12" r="2.5"></circle>
                            <?php if (!$isPublished): ?><path d="m4 4 16 16"></path><?php endif; ?>
                        </svg>
                    </button>
                </form>
                <span class="badge <?= $isPublished ? 'badge-success' : 'badge-warning' ?>"><?= $isPublished ? 'online' : 'ausgeblendet' ?></span>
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
<?php if (!$pages): ?><p class="muted"><?= $search !== '' ? 'Keine Seiten gefunden.' : 'Noch keine Seiten vorhanden.' ?></p><?php endif; ?>
</section>
