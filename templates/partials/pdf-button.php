<?php if (!empty($pdfFile)): ?>
    <a class="button pdf-button" href="<?= e(media_url($pdfFile)) ?>" target="_blank" rel="noopener noreferrer">
        <svg class="icon pdf-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <path d="M6 2.5h8l4 4v15H6z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
            <path d="M14 2.5v5h4" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
            <text x="12" y="16.5" text-anchor="middle" font-size="6" font-weight="800" fill="currentColor">PDF</text>
        </svg>
        <span><?= e(t('pdf_prospectus', $lang)) ?></span>
    </a>
<?php endif; ?>
