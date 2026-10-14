<?php
/**
 * View Partial: Staff Profile Edit Form
 * 
 * Variables expected:
 * - $user: array
 */
?>
<div class="sp-card">
    <div class="sp-card-title">
        <i class="fas fa-user-pen"></i> General Information
    </div>

    <form method="POST" action="staff_profile.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

        <div class="sp-form-group">
            <label class="sp-label">Full Name <span class="text-danger">*</span></label>
            <input type="text" name="name" class="sp-input" value="<?= htmlspecialchars($user['name'] ?? '') ?>" required placeholder="Enter full name">
        </div>

        <div class="row g-3 sp-form-group">
            <div class="col-md-6">
                <label class="sp-label">Username <span class="text-danger">*</span></label>
                <input type="text" name="username" class="sp-input" value="<?= htmlspecialchars($user['username'] ?? '') ?>" required minlength="3" maxlength="50" pattern="[a-z0-9._-]{3,50}" autocomplete="username" title="Use 3-50 lowercase letters, numbers, dots, underscores, or hyphens." placeholder="Enter username">
            </div>
            <div class="col-md-6">
                <label class="sp-label">Phone / WhatsApp</label>
                <input type="text" name="phone" class="sp-input" value="<?= htmlspecialchars($user['phone'] ?? '') ?>" placeholder="03xxxxxxxxx">
            </div>
        </div>

        <div class="sp-form-group">
            <label class="sp-label">Official Email Address</label>
            <input type="email" class="sp-input" value="<?= htmlspecialchars($user['email'] ?? '') ?>" readonly title="Email cannot be changed by staff">
            <small class="text-muted" style="font-size:0.72rem; margin-top:3px; display:block;">Email address is institutionally assigned and cannot be modified.</small>
        </div>

        <div class="sp-form-group">
            <label class="sp-label">About / Bio</label>
            <textarea name="bio" class="sp-textarea" placeholder="Tell students and faculty about your academic background, specializations, or interests..."><?= htmlspecialchars($user['bio'] ?? '') ?></textarea>
        </div>

        <div class="mt-4">
            <button type="submit" name="update_profile" class="btn-sp-primary">
                <i class="fas fa-save"></i> Save Profile Details
            </button>
        </div>
    </form>
</div>
