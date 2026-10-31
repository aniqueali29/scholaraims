<?php
/**
 * Promotion Management - Student Preview Table Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="pm-table-wrapper">
    <!-- Toolbar -->
    <div class="pm-table-toolbar">
        <div class="pm-selection-controls">
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" id="masterSelectCheckbox">
                <label class="form-check-label fw-bold small text-dark" for="masterSelectCheckbox">
                    Select All (<span id="tableTotalCount"><?= count($preloadedStudents) ?></span> matched)
                </label>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-0 small" id="btnSelectAllVisible">
                Select
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-0 small" id="btnDeselectAllVisible">
                Clear
            </button>
        </div>

        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-light text-secondary border rounded-pill px-3 py-1" id="selectionStatusPill">
                <span id="selectedCountText"><?= count($preloadedStudents) ?></span> of <span id="totalCountText"><?= count($preloadedStudents) ?></span> Selected
            </span>
        </div>
    </div>

    <!-- Table Container -->
    <div class="table-responsive">
        <table class="table pm-table align-middle" id="previewStudentsTable">
            <thead>
                <tr>
                    <th style="width: 40px;" class="text-center">#</th>
                    <th>Student Details</th>
                    <th>Roll Number</th>
                    <th>Current Class &amp; Section</th>
                    <th>Academic Session</th>
                    <th>Program</th>
                    <th>Status</th>
                    <th>Projected Destination</th>
                </tr>
            </thead>
            <tbody id="studentTableBody">
                <?php if (!empty($preloadedStudents)): ?>
                    <?php foreach ($preloadedStudents as $st): ?>
                        <tr class="student-row selected" 
                            data-id="<?= (int)$st['id'] ?>"
                            data-name="<?= htmlspecialchars($st['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            data-roll="<?= htmlspecialchars($st['roll_no'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            data-class="<?= htmlspecialchars($st['class_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            data-section="<?= htmlspecialchars($st['section'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            data-session-id="<?= (int)($st['session_id'] ?? 0) ?>"
                            data-session-name="<?= htmlspecialchars($st['session_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            data-technology="<?= htmlspecialchars($st['technology_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            data-status="<?= htmlspecialchars($st['status'] ?? 'active', ENT_QUOTES, 'UTF-8') ?>">
                            <td class="text-center" data-label="Select">
                                <input type="checkbox" class="form-check-input student-row-checkbox" value="<?= (int)$st['id'] ?>" checked>
                            </td>
                            <td data-label="Student">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="pm-avatar">
                                        <?= strtoupper(substr(trim($st['name']), 0, 1) ?: 'S') ?>
                                    </div>
                                    <div>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($st['name'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-muted small">ID: #<?= (int)$st['id'] ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="fw-semibold text-secondary" data-label="Roll number">
                                <?= htmlspecialchars($st['roll_no'] ?: '—', ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td data-label="Class &amp; section">
                                <span class="badge bg-light text-dark border">
                                    <?= htmlspecialchars($st['class_name'] ?: 'No Class', ENT_QUOTES, 'UTF-8') ?>
                                    <?= !empty($st['section']) ? ' - ' . htmlspecialchars($st['section'], ENT_QUOTES, 'UTF-8') : '' ?>
                                </span>
                            </td>
                            <td data-label="Session">
                                <span class="text-muted small"><?= htmlspecialchars($st['session_name'], ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td data-label="Program">
                                <span class="text-muted small"><?= htmlspecialchars($st['technology_name'], ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td data-label="Status">
                                <?php
                                $stClass = 'pm-status-active';
                                if ($st['status'] === 'suspended') $stClass = 'pm-status-suspended';
                                elseif ($st['status'] === 'graduated') $stClass = 'pm-status-graduated';
                                ?>
                                <span class="pm-status-pill <?= $stClass ?>">
                                    <?= htmlspecialchars(ucfirst($st['status']), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td data-label="Destination">
                                <span class="badge bg-primary text-white projected-badge">
                                    Pending Selection
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr id="emptyTableRow">
                        <td colspan="8">
                            <div class="pm-empty-state">
                                <i class="ti ti-users pm-empty-icon d-block"></i>
                                <h6 class="text-dark fw-bold mb-1">No Students Loaded</h6>
                                <p class="text-muted small mb-0">Use the source filters above and click "Filter Students" to preview matching students for transition.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
