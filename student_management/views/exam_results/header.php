<?php
/**
 * Header partial for Exam & Sessional Marks module
 */
?>
<div class="exam-header-card mb-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-2">
                    <li class="breadcrumb-item"><a href="dashboard_home.php"><i class="ti ti-home"></i> Home</a></li>
                    <li class="breadcrumb-item">Registration &amp; Examinations</li>
                    <li class="breadcrumb-item active" aria-current="page">Exam &amp; Sessional Marks</li>
                </ol>
            </nav>
            <h3 class="fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="ti ti-report-analytics text-primary"></i>
                <span id="pageTitleText"><?php echo htmlspecialchars($board_label ?? 'Board'); ?> Exam &amp; Sessional Marks</span>
            </h3>
            <p class="text-muted mb-0">
                Continuous internal sessional assessment, board exam marks compilation, grace marks engine, and result gazette.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <button type="button" class="btn btn-outline-secondary" id="btnExportCsv" title="Export current subject gazette to CSV">
                <i class="ti ti-download me-1"></i> Export Gazette
            </button>
            <button type="button" class="btn btn-outline-primary" id="btnOpenPolicyModal" title="Configure Exam &amp; Sessional Policy">
                <i class="ti ti-settings me-1"></i> Exam Policy
            </button>
            <button type="button" class="btn btn-primary" id="btnSaveAllMarks" title="Save all marks entered below">
                <i class="ti ti-device-floppy me-1"></i> Save All Marks
            </button>
        </div>
    </div>
</div>
