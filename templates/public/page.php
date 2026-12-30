<?php
$pdfFile = $pdfFile ?? null;
$pdfButton = '';
$pageContent = (string) ($page['content'] ?? '');
if ($page && ($page['page_type'] ?? '') === 'event' && !empty($pdfFile)) {
    ob_start();
    \HessSailcoaching\View::partial('partials/pdf-button', ['pdfFile' => $pdfFile, 'lang' => $lang]);
    $pdfButton = (string) ob_get_clean();
    $pageContent = preg_replace_callback(
        '~<div\b[^>]*class=(["\'])[^"\']*\bparticipation-guidelines\b[^"\']*\1[^>]*>~i',
        static fn (array $matches): string => $pdfButton . $matches[0],
        $pageContent,
        1
    ) ?? $pageContent;
}

// Der redaktionelle Marker wird auch ohne PDF entfernt, damit kein Platzhalter sichtbar bleibt.
$pageContent = str_replace('###AUSSCHREIBUNG###', $pdfButton, $pageContent);
?>
<?php if (!$page): ?>
    <div class="empty-state">
        <h2><?= e(t('not_found', $lang)) ?></h2>
        <p><?= e(t('not_found_text', $lang)) ?></p>
        <a class="button" href="<?= e(url($lang . '/home')) ?>"><?= e(t('back_home', $lang)) ?></a>
    </div>
<?php else: ?>
    <article>
        <?php if ($page['page_type'] === 'event'): ?>
            <dl class="event-meta">
                <?php if (!empty($page['event_start'])): ?>
                    <div><dt><?= e(t('date', $lang)) ?></dt><dd><?= e(format_date($page['event_start'], $lang)) ?><?= !empty($page['event_end']) && $page['event_end'] !== $page['event_start'] ? ' – ' . e(format_date($page['event_end'], $lang)) : '' ?></dd></div>
                <?php endif; ?>
                <?php if (!empty($page['location'])): ?>
                    <div><dt><?= e(t('location', $lang)) ?></dt><dd><?= e($page['location']) ?></dd></div>
                <?php endif; ?>
                <?php if ($pdfButton !== ''): ?>
                    <div class="event-pdf"><dt>PDF</dt><dd><?= $pdfButton ?></dd></div>
                <?php endif; ?>
            </dl>
        <?php endif; ?>

        <div class="content-prose">
            <?= $pageContent ?>
        </div>
    </article>

    <?php if ($children): ?>
        <section class="subpages">
            <div class="card-grid">
                <?php foreach ($children as $child): ?>
                    <?php \HessSailcoaching\View::partial('partials/event-card', ['event' => $child, 'lang' => $lang]); ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($isHome): ?>
        <section class="events-section">
            <h2><?= e(t('upcoming_events', $lang)) ?></h2>
            <?php if ($events): ?>
                <div class="card-grid">
                    <?php foreach ($events as $event): ?>
                        <?php \HessSailcoaching\View::partial('partials/event-card', ['event' => $event, 'lang' => $lang]); ?>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="muted"><?= e(t('no_events', $lang)) ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($page['page_type'] === 'event' && !empty($page['show_registration'])): ?>
        <section class="registration-section" id="registration">
            <?php \HessSailcoaching\View::partial('partials/registration-form', [
                'page' => $page,
                'lang' => $lang,
                'settings' => $settings,
                'formErrors' => $formErrors,
                'formInput' => $formInput,
                'registrationMessage' => $registrationMessage,
            ]); ?>
        </section>
    <?php endif; ?>
<?php endif; ?>
