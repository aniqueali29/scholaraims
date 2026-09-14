<?php
/**
 * views/fee_reports/components/report_context.php
 * Compact metadata & date-basis strip for report pages.
 */
$contextItems = $context_items ?? [];
$contextNote = $context_note ?? '';
$contextNoteHtml = $context_note_html ?? '';
$contextSession = $context_session ?? '';
$wrapperClass = $context_class ?? '';
?>
<?php if (!empty($contextItems) || !empty($contextNote) || !empty($contextNoteHtml) || !empty($contextSession)): ?>
<div class="fee-report-context-strip report-context-strip d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 py-2 px-3 rounded-2 bg-white border <?= htmlspecialchars($wrapperClass, ENT_QUOTES, 'UTF-8') ?>">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <?php foreach ($contextItems as $item): ?>
            <span class="badge <?= htmlspecialchars($item['class'] ?? 'bg-light text-secondary border', ENT_QUOTES, 'UTF-8') ?> px-2.5 py-1.5 rounded-pill font-size-12 fw-medium d-inline-flex align-items-center gap-1.5">
                <?php if (!empty($item['icon'])): ?>
                    <i class="<?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?> <?= htmlspecialchars($item['icon_color'] ?? 'text-primary', ENT_QUOTES, 'UTF-8') ?> font-size-11 me-1"></i>
                <?php endif; ?>
                <?php if (!empty($item['label'])): ?>
                    <strong class="text-dark me-1"><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>:</strong>
                <?php endif; ?>
                <?php if (!empty($item['value_html'])): ?>
                    <span><?= $item['value_html'] ?></span>
                <?php elseif (!empty($item['value'])): ?>
                    <span><?= htmlspecialchars($item['value'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
            </span>
        <?php endforeach; ?>

        <?php if (!empty($contextSession)): ?>
            <span class="badge bg-light text-dark border px-2.5 py-1.5 rounded-pill font-size-12 fw-medium d-inline-flex align-items-center gap-1.5">
                <i class="fas fa-graduation-cap text-info font-size-11 me-1"></i>
                <strong class="text-dark me-1">Session:</strong>
                <span><?= htmlspecialchars($contextSession, ENT_QUOTES, 'UTF-8') ?></span>
            </span>
        <?php endif; ?>
    </div>

    <?php if (!empty($contextNoteHtml) || !empty($contextNote)): ?>
        <div class="font-size-12 text-muted d-inline-flex align-items-center gap-1.5">
            <i class="fas fa-info-circle font-size-11 text-secondary me-1"></i>
            <span><?= !empty($contextNoteHtml) ? $contextNoteHtml : htmlspecialchars($contextNote, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>
