<?php
/**
 * Student ID Card Designer - Batch Printing & Student Roster Partial
 *
 * Variables expected:
 * - $departments: array
 * - $technologies: array
 * - $sessions: array
 * - $classes: array
 * - $sections: array
 * - $fee_structs: array
 * - $institution: array
 */
$active_sess_id = $institution['active_session_id'] ?? 0;
$classes = $classes ?? [];
$sections = $sections ?? [];
?>
<div class="sp-panel mt-4">
    <div class="sp-panel-header">
        <div class="sp-panel-icon batch-print-icon"><i class="ti ti-printer"></i></div>
        <h5 class="sp-panel-title">Batch Card Printing & Student Roster</h5>
    </div>
    <div class="sp-panel-body">
        <form id="listingForm" action="id_card_builder.php" method="POST" data-ajax-self>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <p class="text-muted small mb-3">Filter by program group, program, session, class, or section to calculate and print official ID cards in bulk.</p>

            <!-- Filters Grid: 2 Balanced Rows with 3 equal columns each -->
            <div class="row g-3 mb-2">
                <div class="col-lg-4 col-md-4 col-sm-6">
                    <label class="small fw-bold text-muted mb-1">Filter by Program Group</label>
                    <select id="printDept" class="id-input">
                        <option value="">-- All Program Groups --</option>
                        <?php foreach($departments as $d): ?>
                            <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-4 col-md-4 col-sm-6">
                    <label class="small fw-bold text-muted mb-1">Technology / Program</label>
                    <select id="printTech" class="id-input">
                        <option value="">-- All Technologies --</option>
                        <?php foreach($technologies as $t): ?>
                            <option value="<?= $t['id'] ?>" data-dept="<?= htmlspecialchars((string)($t['dept_id'] ?? '')) ?>"><?= htmlspecialchars($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-4 col-md-4 col-sm-6">
                    <label class="small fw-bold text-muted mb-1">Academic Session</label>
                    <select id="printSess" class="id-input">
                        <option value="">-- All Sessions --</option>
                        <?php foreach($sessions as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= ($s['id'] == $active_sess_id) ? 'selected' : '' ?>>
                                 <?= htmlspecialchars($s['name']) ?> <?= ($s['id'] == $active_sess_id) ? '(Active)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-lg-4 col-md-4 col-sm-6">
                    <label class="small fw-bold text-muted mb-1">Class</label>
                    <select id="printClass" class="id-input">
                        <option value="">-- All Classes --</option>
                        <?php foreach($classes as $c): ?>
                            <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-4 col-md-4 col-sm-6">
                    <label class="small fw-bold text-muted mb-1">Section</label>
                    <select id="printSection" class="id-input">
                        <option value="">-- All Sections --</option>
                        <?php foreach($sections as $sec): ?>
                            <option value="<?= htmlspecialchars($sec) ?>"><?= htmlspecialchars($sec) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-4 col-md-4 col-sm-6" id="feeFilterContainer">
                    <label class="small fw-bold text-muted mb-1">Display Fee Status For:</label>
                    <select id="feeFilter" class="id-input">
                        <option value="">-- All Fee Categories --</option>
                        <?php foreach($fee_structs as $fs): ?>
                            <option value="<?= htmlspecialchars($fs['title']) ?>"><?= htmlspecialchars($fs['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-4 col-md-4 col-sm-6">
                    <label class="small fw-bold text-muted mb-1" for="printCardStatus">ID Card Status</label>
                    <select id="printCardStatus" class="id-input">
                        <option value="">All students</option>
                        <option value="unmarked">Unmarked (check old cards)</option>
                        <option value="printed">Printed or delivered</option>
                        <option value="delivered">Delivered</option>
                    </select>
                </div>
            </div>

            <p class="text-muted small mb-3">Older cards start as Unmarked. Check your previous print list or physical cards, then select students and mark their status. Opening a print batch does not change status.</p>

            <!-- Action Controls: Count Badge & Button Side by Side -->
            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                <div id="idCohortCountBar" class="d-flex align-items-center gap-2 p-2 px-3 rounded-3 border bg-light" style="font-size: 0.84rem; height: 38px;">
                    <i class="ti ti-users text-primary"></i>
                    <span class="text-secondary fw-semibold">Matching Students:</span>
                    <span id="idCohortCountValue" class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2.5 py-1 fw-bold">
                        Pending Calculation
                    </span>
                </div>
                <button type="button" class="btn btn-primary fw-bold px-4 d-inline-flex align-items-center gap-2" id="btnCalculateIdStudents" style="font-size: 0.88rem; height: 38px; border-radius: 8px;">
                    <i class="ti ti-calculator"></i> <span id="btnCalculateIdLabel">Calculate Students</span>
                </button>
                <button type="button" class="btn btn-primary fw-bold px-4 is-hidden d-inline-flex align-items-center gap-2" id="btnLoadIdStudents" style="font-size: 0.88rem; height: 38px; border-radius: 8px;">
                    <i class="ti ti-bolt"></i> <span id="btnLoadIdLabel">Load Active Students</span>
                </button>
            </div>

            <!-- Student Roster Listing -->
            <div id="studentListing" class="student-listing is-hidden">
                <!-- AJAX injection -->
            </div>
        </form>
    </div>
</div>
