<?php
/**
 * Student ID Card Designer - Batch Printing & Student Roster Partial
 * 
 * Variables expected:
 * - $departments: array
 * - $technologies: array
 * - $sessions: array
 * - $fee_structs: array
 * - $institution: array
 */
$active_sess_id = $institution['active_session_id'] ?? 0;
?>
<div class="sp-panel mt-4">
    <div class="sp-panel-header">
        <div class="sp-panel-icon batch-print-icon"><i class="ti ti-printer"></i></div>
        <h5 class="sp-panel-title">Batch Card Printing & Student Roster</h5>
    </div>
    <div class="sp-panel-body">
        <form id="listingForm" action="id_card_builder.php" method="POST" data-ajax-self>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <p class="text-muted small mb-3">Filter by department, program, or session to generate and print official ID cards in bulk.</p>
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label class="small fw-bold text-muted mb-1">Filter by Department</label>
                    <select id="printDept" class="id-input">
                        <option value="">-- All Departments --</option>
                        <?php foreach($departments as $d): ?>
                            <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="small fw-bold text-muted mb-1">Technology</label>
                    <select id="printTech" class="id-input">
                        <option value="">-- All Technologies --</option>
                        <?php foreach($technologies as $t): ?>
                            <option value="<?= $t['id'] ?>" data-dept="<?= htmlspecialchars((string)($t['dept_id'] ?? '')) ?>"><?= htmlspecialchars($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="small fw-bold text-muted mb-1">Session</label>
                    <select id="printSess" class="id-input">
                        <option value="">-- All Sessions --</option>
                        <?php foreach($sessions as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= ($s['id'] == $active_sess_id) ? 'selected' : '' ?>>
                                 <?= htmlspecialchars($s['name']) ?> <?= ($s['id'] == $active_sess_id) ? '(Active)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3" id="feeFilterContainer">
                    <label class="small fw-bold text-muted mb-1">Display Fee Status For:</label>
                    <select id="feeFilter" class="id-input">
                        <option value="">-- All Fee Categories --</option>
                        <?php foreach($fee_structs as $fs): ?>
                            <option value="<?= htmlspecialchars($fs['title']) ?>"><?= htmlspecialchars($fs['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div id="studentListing" class="student-listing is-hidden">
                <!-- AJAX injection -->
            </div>
        </form>
    </div>
</div>
