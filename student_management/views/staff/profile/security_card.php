<?php
/**
 * View Partial: Staff Profile Security Card (Password Change)
 */
?>
<div class="sp-card">
    <div class="sp-card-title">
        <i class="fas fa-key"></i> Security & Password
    </div>

    <form method="POST" action="staff_profile.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

        <div class="sp-form-group">
            <label class="sp-label">Current Password <span class="text-danger">*</span></label>
            <div class="sp-pass-wrapper">
                <input type="password" name="current_password" class="sp-input" required placeholder="Enter current password">
                <button type="button" class="sp-pass-toggle" tabindex="-1">
                    <i class="fas fa-eye"></i>
                </button>
            </div>
        </div>

        <div class="sp-form-group">
            <label class="sp-label">New Password <span class="text-danger">*</span></label>
            <div class="sp-pass-wrapper">
                <input type="password" id="spNewPassword" name="new_password" class="sp-input" required placeholder="Minimum 8 characters">
                <button type="button" class="sp-pass-toggle" tabindex="-1">
                    <i class="fas fa-eye"></i>
                </button>
            </div>
            <div class="sp-strength-meter">
                <div id="spStrengthBar" class="sp-strength-bar"></div>
            </div>
        </div>

        <div class="sp-form-group">
            <label class="sp-label">Confirm New Password <span class="text-danger">*</span></label>
            <div class="sp-pass-wrapper">
                <input type="password" name="confirm_password" class="sp-input" required placeholder="Re-enter new password">
                <button type="button" class="sp-pass-toggle" tabindex="-1">
                    <i class="fas fa-eye"></i>
                </button>
            </div>
        </div>

        <div class="mt-4">
            <button type="submit" name="change_password" class="btn-sp-primary">
                <i class="fas fa-lock"></i> Update Password
            </button>
        </div>
    </form>
</div>
