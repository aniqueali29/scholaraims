<?php
/**
 * Executive Dashboard - Welcome Header Banner Partial
 */
?>
<div class="welcome-banner">
    <div class="welcome-pattern"></div>
    <div class="welcome-text">
        <h1 class="welcome-title text-white">Welcome back, <?php echo htmlspecialchars($_SESSION['name'] ?? 'Admin'); ?>!</h1>
        <p class="welcome-subtitle">Here's what's happening across your digital campus today.</p>
    </div>
    <div class="date-pill">
        <i class="far fa-calendar-alt"></i>
        <span><?php echo date('M j, Y'); ?></span>
    </div>
</div>
