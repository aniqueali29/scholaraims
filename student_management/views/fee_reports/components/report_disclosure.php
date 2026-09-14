<?php
/**
 * views/fee_reports/components/report_disclosure.php
 * Subdued audit footer disclosing calculation basis, source parity, and notices.
 */
$disclosures = $report_disclosures ?? [];
$warnings = $report_warnings ?? [];
?>
<?php if (!empty($disclosures) || !empty($warnings)): ?>
<div class="fee-report-disclosure-section mt-3 pt-3 border-top">
    <?php foreach ($warnings as $warn): ?>
        <div class="alert alert-warning py-2 px-3 font-size-12 rounded-2 mb-2 d-flex align-items-center gap-2">
            <i class="fas fa-exclamation-triangle flex-shrink-0 text-warning"></i>
            <span><?= $warn ?></span>
        </div>
    <?php endforeach; ?>

    <?php if (!empty($disclosures)): ?>
        <div class="fee-report-disclosures report-disclosure-note text-muted font-size-11">
            <?php foreach ($disclosures as $disc): ?>
                <div class="d-flex align-items-start gap-1.5 mb-1">
                    <i class="fas fa-shield-alt text-secondary mt-0.5 font-size-10 flex-shrink-0"></i>
                    <div><?= $disc ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>
