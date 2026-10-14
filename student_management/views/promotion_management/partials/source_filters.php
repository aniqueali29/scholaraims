<?php
/**
 * Promotion Management - Source Student Filters Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="pm-card h-100">
    <div class="pm-card-header">
        <h5 class="pm-card-title">
            <span class="badge bg-primary text-white rounded-pill px-2 py-1 me-1">Step 1</span>
            <span>Source Pool (Filter Students)</span>
        </h5>
        <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 text-muted" id="btnResetFilters" title="Reset all filters">
            <i class="ti ti-rotate-clockwise me-1"></i>Reset
        </button>
    </div>
    <div class="pm-card-body">
        <form id="sourceFilterForm" onsubmit="return false;">
            <div class="row g-3">
                <!-- Source Academic Session -->
                <div class="col-md-6">
                    <label class="pm-form-label" for="sourceSession">Source Session</label>
                    <select class="form-select pm-select w-100" id="sourceSession" name="source_session">
                        <option value="all">All Sessions</option>
                        <?php foreach ($sourceOptions['sessions'] as $sess): ?>
                            <?php $isAct = ($sess['id'] == ($initialSourceSession ?? $sourceOptions['active_session_id'])); ?>
                            <option value="<?= (int)$sess['id'] ?>" <?= $isAct ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sess['name'], ENT_QUOTES, 'UTF-8') ?>
                                <?= $sess['is_active'] ? ' (Active)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Status Filter -->
                <div class="col-md-6">
                    <label class="pm-form-label" for="sourceStatus">Current Status</label>
                    <select class="form-select pm-select w-100" id="sourceStatus" name="source_status">
                        <option value="active" selected>Active Students</option>
                        <option value="suspended">Suspended Students</option>
                        <option value="graduated">Graduated / Alumni</option>
                        <option value="all">All Statuses</option>
                    </select>
                </div>

                <!-- Source Class -->
                <div class="col-md-6">
                    <label class="pm-form-label" for="sourceClass">Current Class</label>
                    <select class="form-select pm-select w-100" id="sourceClass" name="source_class">
                        <option value="">-- All Classes --</option>
                        <?php foreach ($sourceOptions['classes'] as $cls): ?>
                            <?php $isSel = (!empty($initialSourceClass) && $initialSourceClass === $cls); ?>
                            <option value="<?= htmlspecialchars($cls, ENT_QUOTES, 'UTF-8') ?>" <?= $isSel ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cls, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Source Section -->
                <div class="col-md-6">
                    <label class="pm-form-label" for="sourceSection">Current Section</label>
                    <select class="form-select pm-select w-100" id="sourceSection" name="source_section">
                        <option value="">-- All Sections --</option>
                        <?php
                        $sourceSectionOptions = $sourceOptions['sections'] ?? [];
                        if (!empty($initialSourceClass)) {
                            $sourceSectionOptions = $sourceOptions['class_sections'][$initialSourceClass] ?? [];
                        }
                        ?>
                        <?php foreach ($sourceSectionOptions as $sec): ?>
                            <?php $isSel = (!empty($initialSourceSection) && $initialSourceSection === $sec); ?>
                            <option value="<?= htmlspecialchars($sec, ENT_QUOTES, 'UTF-8') ?>" <?= $isSel ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sec, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Program / Technology -->
                <?php if (!empty($sourceOptions['technologies'])): ?>
                    <div class="col-md-6">
                        <label class="pm-form-label" for="sourceTechnology">Program / Technology</label>
                        <select class="form-select pm-select w-100" id="sourceTechnology" name="source_technology">
                            <option value="">-- All Programs --</option>
                            <?php foreach ($sourceOptions['technologies'] as $tech): ?>
                                <option value="<?= (int)$tech['id'] ?>">
                                    <?= htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <!-- Keyword Search -->
                <div class="<?= empty($sourceOptions['technologies']) ? 'col-12' : 'col-md-6' ?>">
                    <label class="pm-form-label" for="sourceSearch">Quick Search</label>
                    <div class="pm-search-field">
                        <i class="ti ti-search pm-search-icon" aria-hidden="true"></i>
                        <input type="text" class="form-control pm-input pm-search-input" id="sourceSearch" placeholder="Name or Roll No...">
                        <button type="button" class="pm-search-clear d-none" id="sourceSearchClear" aria-label="Clear search">
                            <i class="ti ti-x" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            </div>

            <div class="d-flex align-items-center justify-content-between mt-3 pt-2 border-top">
                <span class="text-muted small" id="filterStatusText">
                    <i class="ti ti-info-circle me-1"></i>Select filters to load matching students.
                </span>
                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold" id="btnFilterStudents">
                    <i class="ti ti-filter me-1"></i>Filter Students
                </button>
            </div>
        </form>
    </div>
</div>
