<?php if (!defined('CSP_NONCE')) exit; ?>
<div class="modal fade" id="staffProfileLockModal" tabindex="-1" data-bs-backdrop="static" aria-labelledby="staffProfileLockModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content shadow-lg" data-staff-submit="profile-lock">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id" id="profile_lock_staff_id">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold" id="staffProfileLockModalLabel">Profile Protection</h5>
                    <div class="small text-muted" id="profile_lock_staff_name"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="profile_lock_level" class="form-label fw-semibold">Protection level</label>
                <select class="form-select" name="lock_level" id="profile_lock_level" required>
                    <option value="none">No profile lock</option>
                    <option value="admin">Admin lock — Administrators and Super Admins can manage</option>
                    <?php if (($currentStaffActorRole ?? '') === 'super_admin'): ?>
                        <option value="super_admin">Super Admin lock — only Super Admins can manage</option>
                    <?php endif; ?>
                </select>
                <label for="profile_lock_reason" class="form-label fw-semibold mt-3">Reason</label>
                <textarea class="form-control" name="reason" id="profile_lock_reason" maxlength="255" rows="3" placeholder="Why is this profile being protected?"></textarea>
                <div class="form-text">A reason is required when applying protection. Every change is recorded in Audit Logs.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Protection</button>
            </div>
        </form>
    </div>
</div>
