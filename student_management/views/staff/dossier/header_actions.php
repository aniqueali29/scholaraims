<?php
/**
 * View Partial: Staff HR Dossier Top Header & Export Actions
 * 
 * Variables expected:
 * - $staff_id: int
 */
?>
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <button type="button" id="btnBackToStaffList" class="sp-btn-back">
        <i class="fas fa-chevron-left"></i>
        <span>Back to Staff Directory</span>
    </button>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        <a href="staff-management" class="sp-btn-edit">
            <i class="fas fa-user-pen"></i>
            <span>Edit Profile Data</span>
        </a>

        <form method="POST" action="staff_profile.php?id=<?= (int)$staff_id ?>&profile_token=<?= urlencode($staff_profile_token ?? '') ?>" target="_blank" class="m-0">
            <input type="hidden" name="action" value="export_csv">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
            <button type="submit" class="sp-btn-export">
                <i class="fas fa-file-export"></i>
                <span>Export HR Record (CSV)</span>
            </button>
        </form>
    </div>
</div>
