<?php $impersonationState = $_SESSION['impersonation'] ?? null; ?>
<?php if (is_array($impersonationState)): ?>
<div class="sa-impersonation-banner" role="status">
    <span><i class="fas fa-user-secret" aria-hidden="true"></i> Viewing as <strong><?php echo htmlspecialchars((string)($impersonationState['target_name'] ?? 'User'), ENT_QUOTES, 'UTF-8'); ?></strong> with this account's exact permissions</span>
    <form method="post" action="<?php echo htmlspecialchars(getAppBaseUrl() . 'student_management/impersonation.php', ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="action" value="stop">
        <button type="submit"><i class="fas fa-arrow-left" aria-hidden="true"></i> Return to Super Admin</button>
    </form>
</div>
<?php endif; ?>
