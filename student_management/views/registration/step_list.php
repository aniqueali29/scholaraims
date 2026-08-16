<?php
/**
 * Registration Form Builder - Step Architecture & Field Manager Partial
 * 
 * Variables expected:
 * - $steps: array of steps with fields
 */
?>
<div class="builder-card">
    <div class="builder-card-header">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-layer-group text-primary"></i>
            <h3 class="m-0 fw-bold fs-6 text-dark">Form Step Architecture</h3>
        </div>
        <div class="d-flex gap-2 align-items-center">
            <button type="button" class="builder-btn builder-btn-sm builder-reset-btn" data-builder-action="reset-default">
                <i class="fas fa-undo-alt"></i> Back To Default
            </button>
            <button type="button" class="builder-btn builder-btn-primary builder-btn-sm" data-builder-action="show-add-step">
                <i class="fas fa-plus"></i> Add New Step
            </button>
        </div>
    </div>
    <div class="builder-card-body p-3 sortable-steps">
        <?php if (empty($steps)): ?>
            <div class="text-center py-5 text-muted">
                <i class="fas fa-th-list fa-3x opacity-25 mb-3 d-block"></i>
                <h6 class="fw-bold">No Steps Configured</h6>
                <p class="small mb-0">Click "+ Add New Step" to initialize your registration flow.</p>
            </div>
        <?php endif; ?>

        <?php foreach($steps as $step): ?>
            <?php $fieldCount = count($step['fields']); ?>
            <div class="step-item" data-id="<?= $step['id'] ?>">
                <div class="step-header" data-builder-action="toggle-step" data-id="<?= $step['id'] ?>">
                    <div class="step-drag-handle" title="Drag to reorder step" onclick="event.stopPropagation();"><i class="fas fa-grip-vertical"></i></div>
                    
                    <div class="step-title-wrap">
                        <span class="step-title-text">
                            Step <?= $step['step_number'] ?>: <span id="step-title-text-<?= $step['id'] ?>"><?= htmlspecialchars($step['title']) ?></span>
                        </span>
                        <span class="step-field-badge" data-step-id="<?= $step['id'] ?>">
                            <i class="fas fa-layer-group text-primary me-1"></i><span class="count-num"><?= $fieldCount ?></span> <?= $fieldCount === 1 ? 'field' : 'fields' ?>
                        </span>
                    </div>

                    <div class="d-flex align-items-center gap-1.5" onclick="event.stopPropagation();">
                        <button type="button" class="builder-btn builder-btn-sm builder-sky-btn" data-builder-action="rename-step" data-id="<?= $step['id'] ?>" data-title="<?= htmlspecialchars($step['title'], ENT_QUOTES, 'UTF-8') ?>" title="Rename Step">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button type="button" class="builder-btn builder-btn-danger builder-btn-sm" data-builder-action="delete-step" data-id="<?= $step['id'] ?>" title="Delete Step">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-link text-muted p-1 text-decoration-none shadow-none" data-builder-action="toggle-step" data-id="<?= $step['id'] ?>" title="Expand / Collapse">
                            <i class="fas fa-chevron-down step-chevron"></i>
                        </button>
                    </div>
                </div>
                <div class="step-fields" id="step-fields-<?= $step['id'] ?>">
                    <div class="table-responsive">
                        <table class="field-table">
                            <thead>
                                <tr>
                                    <th style="width: 36px;"></th>
                                    <th>Field Label</th>
                                    <th>Key / Slug</th>
                                    <th>Type</th>
                                    <th>Required</th>
                                    <th class="text-end pe-2">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="sortable-fields" data-step-id="<?= $step['id'] ?>">
                                <?php foreach($step['fields'] as $field): ?>
                                    <?php 
                                        $type_cls = 'type-tag-' . strtolower($field['field_type'] ?? 'text');
                                    ?>
                                    <tr data-id="<?= $field['id'] ?>">
                                        <td class="drag-handle text-center" title="Drag to reorder field"><i class="fas fa-grip-vertical"></i></td>
                                        <td class="fw-semibold text-dark"><?= htmlspecialchars($field['field_label']) ?></td>
                                        <td><code class="builder-code"><?= htmlspecialchars($field['field_name']) ?></code></td>
                                        <td><span class="type-tag <?= $type_cls ?>"><?= strtoupper($field['field_type']) ?></span></td>
                                        <td>
                                            <?= !empty($field['is_required']) 
                                                ? '<span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-2 py-0.5" style="font-size: 0.7rem;"><i class="fas fa-check me-1"></i>Required</span>' 
                                                : '<span class="badge rounded-pill bg-light text-muted border px-2 py-0.5" style="font-size: 0.7rem;">Optional</span>' 
                                            ?>
                                        </td>
                                        <td class="text-end pe-2">
                                            <div class="d-inline-flex gap-1">
                                                <button type="button" class="builder-btn builder-btn-sm builder-sky-btn" data-builder-action="edit-field" data-field='<?= htmlspecialchars(json_encode($field), ENT_QUOTES, 'UTF-8') ?>' title="Edit Field">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button type="button" class="builder-btn builder-btn-danger builder-btn-sm" data-builder-action="delete-field" data-id="<?= $field['id'] ?>" title="Delete Field">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Inline Add Field Box -->
                    <div class="builder-add-field">
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <i class="fas fa-plus-circle text-primary"></i>
                            <h4 class="builder-add-field-title mb-0">Add New Field to this Step</h4>
                        </div>
                        <form method="POST" data-ajax-self="true" data-builder-submit="add-field" data-step-id="<?= $step['id'] ?>">
                            <div class="form-grid">
                                <div>
                                    <label class="small fw-semibold text-secondary mb-1">Display Label</label>
                                    <input type="text" name="label" class="builder-input" placeholder="e.g. Home Address" required>
                                </div>
                                <div>
                                    <label class="small fw-semibold text-secondary mb-1">Database Key (No spaces)</label>
                                    <input type="text" name="name" class="builder-input" placeholder="e.g. home_address" required>
                                </div>
                                <div>
                                    <label class="small fw-semibold text-secondary mb-1">Input Type</label>
                                    <select name="type" class="builder-select" data-builder-change="toggle-options">
                                        <option value="text">Text Input</option>
                                        <option value="number">Number Input</option>
                                        <option value="email">Email</option>
                                        <option value="tel">Phone Number</option>
                                        <option value="date">Date Picker</option>
                                        <option value="textarea">Textarea (Multiline)</option>
                                        <option value="dropdown">Select Dropdown</option>
                                        <option value="checkbox">Single Checkbox</option>
                                        <option value="file">File Upload</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="small fw-semibold text-secondary mb-1">Placeholder / Hint</label>
                                    <input type="text" name="placeholder" class="builder-input" placeholder="Enter your address...">
                                </div>
                            </div>
                            <div class="options-container mt-2" hidden>
                                <label class="small fw-semibold text-secondary mb-1">Dropdown Options (Comma Separated)</label>
                                <input type="text" name="options" class="builder-input" placeholder="Option 1, Option 2, Option 3">
                            </div>

                            <div class="mt-3 pt-2 border-top border-light-subtle">
                                <label class="d-inline-flex align-items-center gap-2 small fw-semibold text-dark cursor-pointer">
                                     <input type="checkbox" name="is_conditional" data-builder-change="toggle-inline-logic" class="form-check-input mt-0">
                                     <span>Is this a Conditional Field?</span>
                                </label>
                                <div class="mt-2 p-2.5 bg-white rounded-3 border" hidden>
                                    <div class="form-grid">
                                        <div>
                                            <label class="extra-small text-muted mb-1 d-block">Parent Field Key</label>
                                            <input type="text" name="logic_field" class="builder-input" placeholder="e.g. gender">
                                        </div>
                                        <div>
                                            <label class="extra-small text-muted mb-1 d-block">Expected Value</label>
                                            <input type="text" name="logic_value" class="builder-input" placeholder="e.g. Male">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-3 d-flex align-items-center justify-content-between">
                                <label class="d-inline-flex align-items-center gap-2 small fw-semibold text-dark cursor-pointer mb-0">
                                    <input type="checkbox" name="required" class="form-check-input mt-0"> Mark as Required
                                </label>
                                <button type="submit" class="builder-btn builder-btn-primary">
                                    <i class="fas fa-plus"></i> Add Field
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
