<?php
/**
 * Filter bar partial for Exam & Sessional Marks module
 */
?>
<div class="card border-0 shadow-sm rounded-3 mb-4 filter-bar-card">
    <div class="card-body p-3">
        <div class="row g-3 align-items-center">
            <!-- Session Selector -->
            <div class="col-12 col-md-3">
                <label for="selectSession" class="form-label small fw-semibold text-muted mb-1">Academic Session</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light border-end-0"><i class="ti ti-calendar"></i></span>
                    <select id="selectSession" class="form-select border-start-0">
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?php echo (int)$s['id']; ?>" <?php echo ((int)$s['id'] === (int)$active_session_id) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($s['name'] ?? $s['session_name'] ?? ('Session #' . $s['id'])); ?>
                                <?php if (!empty($s['is_active'])): ?> (Active)<?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Subject Selector -->
            <div class="col-12 col-md-3">
                <label for="selectSubject" class="form-label small fw-semibold text-muted mb-1">Subject</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light border-end-0"><i class="ti ti-book"></i></span>
                    <select id="selectSubject" class="form-select border-start-0">
                        <option value="">Select Subject...</option>
                        <?php foreach ($subjects as $subj): ?>
                            <option value="<?php echo (int)$subj['id']; ?>" data-class="<?php echo htmlspecialchars($subj['class_name'] ?? ''); ?>" data-code="<?php echo htmlspecialchars($subj['code'] ?? ''); ?>">
                                <?php echo htmlspecialchars($subj['subject_name']); ?>
                                <?php if (!empty($subj['code'])): ?> (<?php echo htmlspecialchars($subj['code']); ?>)<?php endif; ?>
                                <?php if (!empty($subj['class_name'])): ?> &mdash; <?php echo htmlspecialchars($subj['class_name']); ?><?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Policy Selector -->
            <div class="col-12 col-md-3">
                <label for="selectPolicy" class="form-label small fw-semibold text-muted mb-1">Grading &amp; Mark Policy</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light border-end-0"><i class="ti ti-scale"></i></span>
                    <select id="selectPolicy" class="form-select border-start-0">
                        <?php foreach ($policies as $p): ?>
                            <option value="<?php echo (int)$p['id']; ?>" <?php echo !empty($p['is_default']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($p['name']); ?>
                                <?php if (!empty($p['is_default'])): ?> (Default)<?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Search Filter -->
            <div class="col-12 col-md-3">
                <label for="inputRosterSearch" class="form-label small fw-semibold text-muted mb-1">Search Students</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light border-end-0"><i class="ti ti-search"></i></span>
                    <input type="text" id="inputRosterSearch" class="form-control border-start-0" placeholder="Filter by roll no or name...">
                </div>
            </div>
        </div>

        <!-- Status Filter Pills -->
        <div class="d-flex align-items-center gap-2 mt-3 pt-2 border-top flex-wrap">
            <span class="text-muted small fw-medium me-1">Filter by Status:</span>
            <button type="button" class="btn btn-sm btn-outline-primary active status-filter-pill" data-status="all">All (<span id="countPillAll">0</span>)</button>
            <button type="button" class="btn btn-sm btn-outline-success status-filter-pill" data-status="pass">Passed (<span id="countPillPass">0</span>)</button>
            <button type="button" class="btn btn-sm btn-outline-warning status-filter-pill" data-status="grace">Grace (<span id="countPillGrace">0</span>)</button>
            <button type="button" class="btn btn-sm btn-outline-danger status-filter-pill" data-status="fail">Failed (<span id="countPillFail">0</span>)</button>
            <button type="button" class="btn btn-sm btn-outline-secondary status-filter-pill" data-status="absent">Absent (<span id="countPillAbsent">0</span>)</button>
            <button type="button" class="btn btn-sm btn-outline-dark status-filter-pill" data-status="withheld">Withheld (<span id="countPillWithheld">0</span>)</button>
            <button type="button" class="btn btn-sm btn-outline-info status-filter-pill" data-status="not_entered">Not Entered (<span id="countPillNotEntered">0</span>)</button>
        </div>
    </div>
</div>
