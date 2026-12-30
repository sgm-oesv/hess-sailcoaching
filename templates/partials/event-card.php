<?php
$start = $event['event_start'] ?? null;
$end = $event['event_end'] ?? null;
$dateText = format_date($start, $lang);
if ($end && $end !== $start) {
    $dateText .= ' – ' . format_date($end, $lang);
}
$content = str_replace('###AUSSCHREIBUNG###', '', (string) ($event['content'] ?? ''));
$excerpt = mb_strimwidth(trim(preg_replace('/\s+/', ' ', strip_tags($content)) ?? ''), 0, 170, '…');
?>
<article class="card">
    <?php if (!empty($event['header_image'])): ?>
        <img class="card-image" src="<?= e(media_url($event['header_image'])) ?>" alt="" loading="lazy">
    <?php else: ?>
        <div class="card-no-image" aria-hidden="true"><svg class="icon" viewBox="0 0 48 48" fill="currentColor"><path d="M25 4v25h16L25 4zm-4 8L9 29h12V12zM7 33h34l-5 7H12l-5-7z"/></svg></div>
    <?php endif; ?>
    <div class="card-body">
        <?php if ($dateText): ?><p class="eyebrow"><?= e($dateText) ?></p><?php endif; ?>
        <h3 class="card-title"><?= e($event['title']) ?></h3>
        <?php if (!empty($event['location'])): ?><p class="muted"><?= e($event['location']) ?></p><?php endif; ?>
        <?php if ($excerpt): ?><p class="card-text"><?= e($excerpt) ?></p><?php endif; ?>
        <a class="card-link" href="<?= e(url($lang . '/' . $event['slug'])) ?>"><?= e(t('discover', $lang)) ?> <span aria-hidden="true">→</span></a>
    </div>
</article>
