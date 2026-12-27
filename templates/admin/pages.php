<?php $search = $search ?? ''; ?>
<div class="admin-titlebar">
    <div><h1>Seiten & Veranstaltungen</h1><p class="muted">Inhalte, Headerbilder und DE/EN-URLs verwalten.</p></div>
    <div class="admin-actions"><a class="button" href="<?= e(url('admin/pages/create')) ?>">Neue Seite</a></div>
</div>
<form class="admin-search" method="get" action="<?= e(url('admin/pages')) ?>" role="search">
    <div class="form-field">
        <label for="page-search">Seiten durchsuchen</label>
        <input id="page-search" type="search" name="q" value="<?= e($search) ?>" maxlength="190" placeholder="Titel, Typ oder Status …">
    </div>
    <button class="button-secondary" type="submit">Suchen</button>
    <?php if ($search !== ''): ?><a class="button-secondary" href="<?= e(url('admin/pages')) ?>">Zurücksetzen</a><?php endif; ?>
</form>
<?php if ($search !== ''): ?><p class="muted admin-search-summary"><?= count($pages) ?> Treffer für <strong>„<?= e($search) ?>“</strong></p><?php endif; ?>
<section class="panel">
<div class="table-wrapper"><table>
    <thead><tr><th>Titel</th><th>Typ</th><th>Status</th><th>Anmeldung</th><th>Aktualisiert</th><th>Sortierung</th><th>Aktionen</th></tr></thead>
    <tbody>
    <?php foreach ($pages as $page): ?>
        <?php $de = $page['translations']['de'] ?? []; $en = $page['translations']['en'] ?? []; ?>
        <?php $depth = (int) ($page['depth'] ?? 0); $isPublished = !empty($page['is_published']); ?>
        <?php $visibilityAction = $isPublished ? 'Seite ausblenden' : 'Seite einblenden'; $titleForLabel = $de['title'] ?? $en['title'] ?? ('Seite ' . $page['id']); ?>
        <tr class="page-row<?= $isPublished ? '' : ' page-hidden' ?>" data-page-id="<?= (int) $page['id'] ?>" data-depth="<?= $depth ?>">
            <td class="page-title-cell" style="--page-indent: <?= number_format($depth * 1.25, 2, '.', '') ?>rem">
                <?php if ($depth > 0): ?><span class="page-tree-marker" aria-hidden="true">↳</span><?php endif; ?>
                <strong><?= e($de['title'] ?? '—') ?></strong>
                <?php if (!empty($en['title'])): ?><br><em class="page-title-en"><?= e($en['title']) ?></em><?php endif; ?>
            </td>
            <td><?= $page['page_type'] === 'event' ? 'Veranstaltung' : 'Seite' ?></td>
            <td>
                <div class="status-icons">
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
                </div>
            </td>
            <td><?= $page['show_registration'] ? '<span class="badge badge-success">aktiv</span>' : '—' ?></td>
            <td><?= e($page['updated_at']) ?></td>
            <td class="sort-actions">
                <?php if (!empty($page['sort_up'])): ?>
                    <form class="inline-form sort-form" method="post" action="<?= e(url('admin/pages/move')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $page['id'] ?>">
                        <input type="hidden" name="direction" value="up">
                        <input type="hidden" name="q" value="<?= e($search) ?>">
                        <button class="icon-button sort-button" type="submit" title="Nach oben" aria-label="Seite nach oben verschieben">
                            <svg class="action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 14 6-6 6 6"></path></svg>
                        </button>
                    </form>
                <?php endif; ?>
                <?php if (!empty($page['sort_down'])): ?>
                    <form class="inline-form sort-form" method="post" action="<?= e(url('admin/pages/move')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $page['id'] ?>">
                        <input type="hidden" name="direction" value="down">
                        <input type="hidden" name="q" value="<?= e($search) ?>">
                        <button class="icon-button sort-button" type="submit" title="Nach unten" aria-label="Seite nach unten verschieben">
                            <svg class="action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 10 6 6 6-6"></path></svg>
                        </button>
                    </form>
                <?php endif; ?>
                <?php if (empty($page['sort_up']) && empty($page['sort_down'])): ?><span class="muted">—</span><?php endif; ?>
            </td>
            <td class="row-actions">
                <a class="icon-button edit-button" href="<?= e(url('admin/pages/edit?id=' . $page['id'])) ?>" title="Bearbeiten" aria-label="<?= e('Seite bearbeiten: ' . $titleForLabel) ?>">
                    <svg class="action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m4 20 4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z"></path><path d="m13.5 6.5 3 3"></path></svg>
                </a>
                <form class="inline-form delete-form" method="post" action="<?= e(url('admin/pages/delete')) ?>" data-confirm="Seite wirklich löschen? Vorhandene Anmeldungen bleiben gespeichert.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $page['id'] ?>">
                    <button class="icon-button delete-button" type="submit" title="Löschen" aria-label="<?= e('Seite löschen: ' . $titleForLabel) ?>">
                        <svg class="action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M7 7l1 13h8l1-13M10 11v5M14 11v5"></path></svg>
                    </button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php if (!$pages): ?><p class="muted"><?= $search !== '' ? 'Keine Seiten gefunden.' : 'Noch keine Seiten vorhanden.' ?></p><?php endif; ?>
</section>
