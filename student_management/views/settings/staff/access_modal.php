<?php
if (!defined('CSP_NONCE')) exit;
?>
<div class="modal fade" id="manageAccessModal" tabindex="-1" aria-labelledby="accessTitle" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form id="manageAccessForm" data-staff-submit="manage-access" class="modal-content modal-card shadow-lg border-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id" id="access_staff_id">
            <header class="access-head">
                <i class="ti ti-shield-lock" aria-hidden="true"></i>
                <div><h5 id="accessTitle">Staff permissions</h5><div id="accessName"></div></div>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
            </header>
            <div class="modal-body p-0">
                <?php (require __DIR__ . '/permission_editor.php')('acc', $permission_categories, $full_modules_list); ?>
            </div>
            <footer class="access-foot">
                <div><strong id="accessCount" aria-live="polite"></strong><div id="staffAccessRule"></div></div>
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4" disabled>Update</button>
            </footer>
        </form>
    </div>
</div>
