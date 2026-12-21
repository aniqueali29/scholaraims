<?php
/**
 * Timetable Modals, Context Menu & Overlays View Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
?>

<!-- Loading Overlay for Drag-and-Drop Operations -->
<div id="timetable-loading">
    <div class="spinner-border text-primary" role="status">
        <span class="visually-hidden">Loading...</span>
    </div>
</div>

<!-- Add / Edit Slot Modal -->
<div class="modal fade" id="slotModal" tabindex="-1" aria-labelledby="modalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5 id="modalTitle">Add Slot</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <div class="modal-body-clean p-0">
                <form id="slotForm">
                    <div class="p-4" style="max-height: 70vh; overflow-y: auto;">
                        <input type="hidden" name="action" value="save_slot">
                        <input type="hidden" name="slot_id" id="slotId" value="0">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="class_name" value="<?php echo htmlspecialchars($selected_class); ?>">
                        
                        <div class="row g-4">
                            <!-- Left Column: Primary Details -->
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label-sm">Target Section</label>
                                    <select name="section" id="sectionInp" class="form-select-clean js-check-conflicts" required>
                                        <?php foreach ($sections as $sec): ?>
                                            <option value="<?php echo htmlspecialchars($sec); ?>" <?php echo $selected_section === $sec ? 'selected' : ''; ?>>Section <?php echo htmlspecialchars($sec); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label for="slotShift" class="form-label-sm">Shift</label>
                                    <select id="slotShift" name="schedule_shift" class="form-select-clean js-check-conflicts mb-3">
                                        <option value="">All shifts (shared period)</option>
                                        <?php foreach (AcademicShiftService::names($conn, (int)$institution['id']) as $period): ?><option value="<?= htmlspecialchars($period) ?>"><?= htmlspecialchars($period) ?></option><?php endforeach; ?>
                                    </select>
                                    <div class="form-check form-switch p-3 bg-light rounded-3 border">
                                        <input class="form-check-input ms-0 me-2 js-toggle-break-ui" type="checkbox" name="is_break" id="breakToggle">
                                        <label class="form-check-label fw-bold" for="breakToggle">Mark as Break / Recess</label>
                                    </div>
                                </div>

                                <div id="breakFields" class="d-none mb-3">
                                     <label class="form-label-sm">Break Label</label>
                                     <input type="text" name="break_label" id="breakLabelInp" class="form-control-clean" placeholder="Lunch, Assembly, etc.">
                                </div>

                                <div id="academicFields">
                                    <div class="mb-3">
                                        <label class="form-label-sm">Program / Technology</label>
                                        <select name="technology_id" id="techInp" class="form-select-clean js-filter-subjects" required>
                                            <?php foreach ($technologies as $tech): ?>
                                                <option value="<?php echo $tech['id']; ?>">
                                                    <?php echo htmlspecialchars($tech['tech_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label-sm">Subject</label>
                                        <select name="subject_id" id="subjectInp" class="form-select-clean text-capitalize">
                                            <option value="">Select Subject</option>
                                            <?php 
                                            $current_class = '';
                                            foreach ($subjects as $sub): 
                                                if ($sub['class_name'] !== $current_class) {
                                                    if ($current_class !== '') echo '</optgroup>';
                                                    $current_class = $sub['class_name'];
                                                    echo '<optgroup label="Class ' . htmlspecialchars($current_class) . '">';
                                                }
                                            ?>
                                                <option value="<?php echo (int)$sub['id']; ?>" data-tech="<?php echo (int)($sub['technology_id'] ?? 0); ?>" data-section="<?php echo htmlspecialchars(trim((string)($sub['section'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>" data-teacher="<?php echo (int)($sub['teacher_id'] ?? 0); ?>"><?php echo htmlspecialchars($sub['subject_name']); ?></option>
                                            <?php endforeach; if ($current_class !== '') echo '</optgroup>'; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label-sm">Teacher</label>
                                        <select name="staff_id" id="staffInp" class="form-select-clean js-check-conflicts">
                                            <option value="0">TBA</option>
                                            <?php foreach ($staff as $st): ?>
                                                <option value="<?php echo $st['id']; ?>"><?php echo htmlspecialchars($st['name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- Right Column: Schedule & Styling -->
                            <div class="col-md-6 border-start-md">
                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <label class="form-label-sm">Day</label>
                                        <select name="day" id="dayInp" class="form-select-clean js-check-conflicts" required>
                                            <?php foreach ($days as $d): ?><option value="<?php echo $d; ?>"><?php echo $d; ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label-sm" id="roomLabel">Room</label>
                                        <input type="text" name="room_number" id="roomInp" class="form-control-clean js-check-conflicts" placeholder="101">
                                    </div>
                                </div>

                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <label class="form-label-sm">Start Time</label>
                                        <input type="time" name="start_time" id="startInp" class="form-control-clean js-time-conflict" required>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label-sm">End Time</label>
                                        <input type="time" name="end_time" id="endInp" class="form-control-clean js-time-conflict" required>
                                    </div>
                                </div>
                                <div class="mb-4 text-end">
                                    <small id="durationHint" class="badge bg-light text-dark fw-normal border">Duration: 0 min</small>
                                </div>

                                <div class="mb-4 border-top pt-3">
                                    <label class="form-label small fw-bold">Slot Theme Color</label>
                                    <div class="d-flex gap-2 align-items-center flex-wrap">
                                        <input type="radio" class="btn-check" name="color_code" id="color-none" value="" checked>
                                        <label class="btn p-0 rounded-circle d-flex align-items-center justify-content-center" style="width: 28px; height: 28px; background: #fff; border: 1px solid #dee2e6;" for="color-none" title="No Color">
                                            <i class="fas fa-slash text-danger" style="font-size: 0.7rem; transform: rotate(90deg);"></i>
                                        </label>
                                        
                                        <?php $colors = ['#3b82f6', '#ef4444', '#10b981', '#f59e0b', '#8b5cf6', '#ec4899', '#64748b']; 
                                        foreach ($colors as $idx => $c): ?>
                                            <input type="radio" class="btn-check" name="color_code" id="color-<?php echo $idx; ?>" value="<?php echo $c; ?>">
                                            <label class="btn p-0 rounded-circle" style="width: 28px; height: 28px; background: <?php echo $c; ?>; border: 2px solid transparent;" for="color-<?php echo $idx; ?>"></label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="mb-3" id="repeatContainer">
                                    <label class="form-label small fw-bold">Repeat On</label>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach ($days as $day_name): ?>
                                            <div class="form-check form-check-inline m-0">
                                                <input class="form-check-input d-none repeat-checkbox" type="checkbox" name="repeat_days[]" value="<?php echo $day_name; ?>" id="rep-<?php echo $day_name; ?>">
                                                <label class="btn btn-outline-secondary btn-sm rounded-pill" style="font-size: 0.7rem; padding: 4px 10px;" for="rep-<?php echo $day_name; ?>"><?php echo substr($day_name, 0, 3); ?></label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div id="conflictDisplay" class="mt-3 d-none">
                                    <div class="alert alert-warning p-2 small mb-0 d-flex align-items-center gap-2">
                                         <i class="fas fa-exclamation-triangle"></i>
                                         <div id="conflictMsg" role="status" class="text-break">Conflicts detected for this time slot.</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer-clean">
                        <div class="me-auto">
                            <button type="button" class="btn btn-outline-danger px-3 rounded-pill js-delete-slot" id="delBtn" style="border-radius: 12px !important; font-weight: 700; font-size: 0.85rem;">
                                <i class="fas fa-trash-alt me-1"></i> Remove
                            </button>
                        </div>
                        <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn-modal-primary js-save-slot">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Custom Right-Click Context Menu -->
<div id="tt-context-menu">
    <div class="dropdown-item js-context-copy">
        <i class="fas fa-copy"></i> Copy Slot
    </div>
</div>

<!-- Copy Timetable Modal -->
<div class="modal fade" id="copyModal" tabindex="-1" aria-labelledby="copyModalTitle" aria-hidden="true">
    <div class="modal-dialog copy-timetable-dialog">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5 id="copyModalTitle">Copy Timetable</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="copyForm" class="copy-timetable-form">
                <div class="modal-body-clean">
                    <p class="small text-muted mb-4" id="copyTimetableSourceText">Copy <b><?php echo htmlspecialchars($selected_class); ?><?php echo !empty($selected_section) ? ' (Section ' . htmlspecialchars($selected_section) . ')' : ''; ?></b> schedule between academic sessions:</p>
                    <div class="alert alert-warning py-2 px-3 small d-none" id="copySourceEmptyNotice">
                        No source timetable slots are available for the currently selected class, section, and technology.
                    </div>
                    <input type="hidden" name="action" value="copy_timetable">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="from_class" value="<?php echo htmlspecialchars($selected_class); ?>">
                    <input type="hidden" name="from_section" value="<?php echo htmlspecialchars($selected_section); ?>">
                    <input type="hidden" name="from_technology_id" value="<?php echo (int)$selected_technology; ?>">

                    <div class="mb-3">
                        <label class="form-label-sm">Source Session</label>
                        <select name="from_session_id" id="fromSessionInp" class="form-select-clean" required>
                            <?php foreach ($academic_sessions as $session): ?>
                                <?php $session_label = $session['session_name'] ?: $session['name']; ?>
                                <option value="<?php echo (int)$session['id']; ?>" <?php echo (int)$session['id'] === (int)$active_session_id ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($session_label); ?><?php echo !empty($session['is_active']) ? ' (Active)' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label-sm">Target Session</label>
                        <select name="to_session_id" id="toSessionInp" class="form-select-clean js-update-target-sections" required>
                            <?php foreach ($academic_sessions as $session): ?>
                                <?php $session_label = $session['session_name'] ?: $session['name']; ?>
                                <option value="<?php echo (int)$session['id']; ?>" <?php echo (int)$session['id'] === (int)$active_session_id ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($session_label); ?><?php echo !empty($session['is_active']) ? ' (Active)' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label-sm">Target Class</label>
                        <select name="to_class" class="form-select-clean js-update-target-sections" required>
                            <option value="">Select Target Class</option>
                            <?php foreach ($classes as $cls): ?>
                                <option value="<?php echo htmlspecialchars($cls); ?>" <?php echo $cls === $selected_class ? 'selected' : ''; ?>><?php echo htmlspecialchars($cls); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label-sm">Target Technology</label>
                        <select name="to_technology_id" class="form-select-clean js-update-target-sections" required>
                            <option value="">Select Target Technology</option>
                            <?php foreach ($technologies as $tech): ?>
                                <?php $tech_name = $tech['tech_name'] ?? $tech['name'] ?? ''; ?>
                                <option value="<?php echo (int)$tech['id']; ?>" <?php echo (int)$tech['id'] === (int)$selected_technology ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($tech_name, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label-sm">Target Section</label>
                        <select name="to_section" id="toSectionInp" class="form-select-clean" required>
                            <?php foreach ($sections as $sec): ?>
                                <option value="<?php echo htmlspecialchars($sec); ?>">Section <?php echo htmlspecialchars($sec); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" name="replace_existing" value="1" id="replaceCheck">
                        <label class="form-check-label small fw-semibold" for="replaceCheck">Replace the target section across all shifts</label>
                    </div>
                </div>
                <div class="modal-footer-clean copy-timetable-footer">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn-modal-primary js-submit-copy">Confirm Copy</button>
                </div>
            </form>
        </div>
    </div>
</div>
