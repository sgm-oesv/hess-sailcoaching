<div class="admin-titlebar">
    <div><h1><?= e($pageTitle) ?></h1><p class="muted">Pflichtfelder und URLs für beide Sprachversionen pflegen.</p></div>
    <div class="admin-actions"><a class="button-secondary" href="<?= e(url('admin/pages')) ?>">Zur Übersicht</a></div>
</div>
<?php if ($errors): ?>
    <div class="error-summary" role="alert"><strong>Bitte prüfen Sie Ihre Eingaben:</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<form class="admin-form" method="post" action="<?= e(url('admin/pages/save')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) ($form['id'] ?? 0) ?>">
    <section class="form-section">
        <h2>Grunddaten</h2>
        <div class="form-row">
            <div class="form-field"><label for="page-type">Typ</label><select id="page-type" name="page_type"><option value="page"<?= selected($form['page_type'], 'page') ?>>Inhaltsseite</option><option value="event"<?= selected($form['page_type'], 'event') ?>>Veranstaltungsseite</option></select></div>
            <div class="form-field">
                <label for="parent-id">Übergeordnete Seite</label>
                <select id="parent-id" name="parent_id">
                    <option value="">Keine</option>
                    <?php foreach ($parents as $parent): ?>
                        <?php $title = $parent['translations']['de']['title'] ?? $parent['translations']['en']['title'] ?? ('#' . $parent['id']); ?>
                        <?php $depth = (int) ($parent['depth'] ?? 0); $label = str_repeat("\u{00A0}\u{00A0}", $depth) . ($depth > 0 ? '↳ ' : '') . $title; ?>
                        <option value="<?= (int) $parent['id'] ?>" data-depth="<?= $depth ?>"<?= selected($form['parent_id'], $parent['id']) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field"><label for="position">Position</label><input id="position" type="number" name="position" value="<?= e($form['position']) ?>" min="0"></div>
        </div>
        <div class="form-row">
            <div class="form-field checkbox-field"><label><input type="checkbox" name="is_published" value="1"<?= checked($form['is_published']) ?>> Online sichtbar</label></div>
            <div class="form-field checkbox-field"><label><input type="checkbox" name="show_in_menu" value="1"<?= checked($form['show_in_menu']) ?>> In Navigation anzeigen</label></div>
            <div class="form-field checkbox-field" data-event-only<?= $form['page_type'] === 'event' ? '' : ' hidden' ?>><label><input type="checkbox" name="show_registration" value="1"<?= checked($form['show_registration']) ?>> Anmeldeformular auf dieser Seite anzeigen</label></div>
        </div>
        <div class="form-row" data-event-only<?= $form['page_type'] === 'event' ? '' : ' hidden' ?>>
            <div class="form-field"><label for="event-start">Veranstaltungsbeginn</label><input id="event-start" type="date" name="event_start" value="<?= e($form['event_start']) ?>"></div>
            <div class="form-field"><label for="event-end">Veranstaltungsende</label><input id="event-end" type="date" name="event_end" value="<?= e($form['event_end']) ?>"></div>
            <div class="form-field"><label for="location">Ort</label><input id="location" type="text" name="location" value="<?= e($form['location']) ?>" maxlength="255"></div>
        </div>
    </section>

    <div class="form-row">
    <?php foreach (['de' => 'Deutsch', 'en' => 'English'] as $language => $label): ?>
        <?php $translation = $form['translations'][$language]; ?>
        <section class="form-section">
            <h2><?= e($label) ?></h2>
            <div class="form-field"><label for="title-<?= $language ?>">Titel *</label><input id="title-<?= $language ?>" type="text" name="title_<?= $language ?>" value="<?= e($translation['title']) ?>" required maxlength="255"></div>
            <div class="form-field"><label for="slug-<?= $language ?>">URL / Slug *</label><input id="slug-<?= $language ?>" type="text" name="slug_<?= $language ?>" value="<?= e($translation['slug']) ?>" required maxlength="191" pattern="[a-z0-9]+([\/\-][a-z0-9]+)*"><small>Beispiel: training/gardasee-2026</small></div>
            <div class="form-field"><label for="meta-<?= $language ?>">Meta-Beschreibung</label><textarea id="meta-<?= $language ?>" name="meta_description_<?= $language ?>" rows="2" maxlength="255"><?= e($translation['meta_description']) ?></textarea></div>
            <div class="form-field">
                <label for="header-<?= $language ?>">Headerbild</label>
                <?php if ($translation['header_image']): ?><img class="current-image" src="<?= e(media_url($translation['header_image'])) ?>" alt="Aktuelles Headerbild <?= e($language) ?>"><?php endif; ?>
                <input id="header-<?= $language ?>" type="file" name="header_<?= $language ?>" accept="image/jpeg,image/png,image/webp,image/gif">
                <small>JPEG, PNG, WebP oder GIF, maximal 5 MB. Ohne neuen Upload bleibt das bestehende Bild erhalten.</small>
            </div>
            <div class="form-field" data-event-only<?= $form['page_type'] === 'event' ? '' : ' hidden' ?>>
                <label for="pdf-<?= $language ?>">PDF-Ausschreibung</label>
                <?php if (!empty($translation['pdf_file'])): ?>
                    <div class="current-pdf">
                        <a href="<?= e(media_url($translation['pdf_file'])) ?>" target="_blank" rel="noopener noreferrer">Aktuelle PDF-Ausschreibung ansehen</a>
                        <button class="icon-button delete-button pdf-delete-button" type="submit" form="pdf-delete-<?= $language ?>" title="PDF-Ausschreibung <?= e(strtoupper($language)) ?> löschen" aria-label="PDF-Ausschreibung <?= e(strtoupper($language)) ?> löschen">
                            <svg class="action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M7 7l1 13h8l1-13M10 11v5M14 11v5"></path></svg>
                        </button>
                    </div>
                <?php endif; ?>
                <input id="pdf-<?= $language ?>" type="file" name="pdf_<?= $language ?>" accept="application/pdf,.pdf">
                <small>PDF, maximal 20 MB.</small>
                <small>Der Marker <code>###AUSSCHREIBUNG###</code> wird im Frontend an der gewünschten Stelle im Seiteninhalt durch den PDF-Download-Button ersetzt; ohne PDF erfolgt keine Ausgabe. Der Editor-Button „PDF-Ausschreibung“ fügt den Marker an der Cursorposition ein.</small>
                <?php if ($language === 'en'): ?><small>Ohne englisches PDF wird automatisch das deutsche PDF als Fallback verwendet.</small><?php endif; ?>
            </div>
            <div class="form-field rich-text-field" data-rich-text data-editor-guidelines data-editor-prospectus>
                <label for="content-<?= $language ?>">Inhalt</label>
                <textarea id="content-<?= $language ?>" name="content_<?= $language ?>" rows="18" data-rich-text-source><?= e($translation['content']) ?></textarea>
                <div class="rich-text-editor" data-rich-text-editor contenteditable="true" role="textbox" aria-multiline="true" spellcheck="true" hidden><?= sanitize_html($translation['content']) ?></div>
                <small>Der Editor unterstützt Überschriften, Absätze, Listen, Links und einfache Tabellen. „HG:orange“ rahmt den aktuellen Absatz als Teilnahmehinweise ein. Der Marker <code>###AUSSCHREIBUNG###</code> wird im Frontend durch den PDF-Download-Button ersetzt; ohne PDF bleibt er unsichtbar. Beim Speichern werden Skripte und event-Handler entfernt.</small>
            </div>
        </section>
    <?php endforeach; ?>
    </div>
    <div class="form-actions"><button class="button" type="submit">Seite speichern</button><a class="button-secondary" href="<?= e(url('admin/pages')) ?>">Abbrechen</a></div>
</form>
<?php foreach (['de', 'en'] as $language): ?>
    <?php if (!empty($form['translations'][$language]['pdf_file'])): ?>
        <form id="pdf-delete-<?= $language ?>" class="pdf-delete-form" method="post" action="<?= e(url('admin/pages/pdf-delete')) ?>" hidden>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) ($form['id'] ?? 0) ?>">
            <input type="hidden" name="language" value="<?= e($language) ?>">
        </form>
    <?php endif; ?>
<?php endforeach; ?>
