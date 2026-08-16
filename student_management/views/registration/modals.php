<?php
/**
 * Registration Form Builder - Modals View Partial
 * 
 * - Add Step Modal
 * - Edit Field Modal with Dynamic Dropdown Options & Conditional Logic
 */
?>
<!-- Add Step Modal -->
<div id="addStepModal" class="builder-modal">
    <div class="builder-modal-content">
        <div class="d-flex align-items-center gap-2 mb-3">
            <i class="fas fa-folder-plus text-primary fs-5"></i>
            <h3 class="builder-modal-title mb-0">Add New Form Step</h3>
        </div>
        <form method="POST" data-ajax-self="true" data-builder-submit="save-step">
            <div class="mb-3">
                <label class="small fw-semibold text-secondary mb-1 d-block">Step Title</label>
                <input type="text" name="title" class="builder-input" placeholder="e.g. Parental Information" required>
            </div>
            <div class="mb-4">
                <label class="small fw-semibold text-secondary mb-1 d-block">Description (Optional)</label>
                <textarea name="description" class="builder-input" rows="3" placeholder="Explain what the applicant should provide in this step..."></textarea>
            </div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-light border px-3 rounded-3" data-builder-action="hide-add-step">Cancel</button>
                <button type="submit" class="builder-btn builder-btn-primary px-4">Create Step</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Field Modal -->
<div id="editFieldModal" class="builder-modal">
    <div class="builder-modal-content builder-modal-wide">
        <div class="d-flex align-items-center gap-2 mb-3">
            <i class="fas fa-edit text-primary fs-5"></i>
            <h3 class="builder-modal-title mb-0">Edit Form Field</h3>
        </div>
        <form id="editFieldForm" method="POST" data-ajax-self="true" data-builder-submit="update-field">
            <input type="hidden" name="id" id="edit_field_id">
            <input type="hidden" name="step_id" id="edit_field_step_id">
            <div class="form-grid">
                <div>
                    <label class="small fw-semibold text-secondary mb-1 d-block">Display Label</label>
                    <input type="text" name="label" id="edit_field_label" class="builder-input" required>
                </div>
                <div>
                    <label class="small fw-semibold text-secondary mb-1 d-block">Database Key (No spaces)</label>
                    <input type="text" name="name" id="edit_field_name" class="builder-input" required>
                </div>
                <div>
                    <label class="small fw-semibold text-secondary mb-1 d-block">Input Type</label>
                    <select name="type" id="edit_field_type" class="builder-select" data-builder-change="toggle-options">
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
                    <label class="small fw-semibold text-secondary mb-1 d-block">Placeholder / Hint</label>
                    <input type="text" name="placeholder" id="edit_field_placeholder" class="builder-input">
                </div>
            </div>
            <div id="edit_options_container" class="mt-3" hidden>
                <label class="small fw-semibold text-secondary mb-1 d-block">Dropdown Options (Comma Separated)</label>
                <input type="text" name="options" id="edit_field_options" class="builder-input">
            </div>

            <div class="mt-3 pt-3 border-top">
                <label class="d-inline-flex align-items-center gap-2 small fw-semibold text-dark cursor-pointer">
                     <input type="checkbox" name="is_conditional" id="edit_field_conditional" data-builder-change="toggle-edit-logic" class="form-check-input mt-0">
                     <span>Is this a Conditional Field?</span>
                </label>
                <div id="edit_logic_container" class="mt-2 p-3 bg-light rounded-3 border" hidden>
                    <p class="small fw-bold text-secondary mb-2">Show this field only if:</p>
                    <div class="form-grid">
                        <div>
                            <label class="extra-small text-muted mb-1 d-block">Parent Field Key</label>
                            <input type="text" name="logic_field" id="edit_logic_field" class="builder-input" placeholder="e.g. gender">
                        </div>
                        <div>
                            <label class="extra-small text-muted mb-1 d-block">Expected Value</label>
                            <input type="text" name="logic_value" id="edit_logic_value" class="builder-input" placeholder="e.g. Male">
                        </div>
                    </div>
                </div>
            </div>

            <div class="builder-modal-footer">
                <label class="d-inline-flex align-items-center gap-2 small fw-semibold text-dark cursor-pointer mb-0">
                    <input type="checkbox" name="required" id="edit_field_required" class="form-check-input mt-0">
                    <span>Mark as Required</span>
                </label>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-light border px-3 rounded-3" data-builder-action="hide-edit-field">Cancel</button>
                    <button type="submit" class="builder-btn builder-btn-primary px-4">Save Changes</button>
                </div>
            </div>
        </form>
    </div>
</div>
