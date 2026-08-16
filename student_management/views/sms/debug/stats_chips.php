<?php
/**
 * View Partial: SMS Debug Stats KPI Row
 * 
 * Variables expected:
 * - $counts: array ['sent' => int, 'pending' => int, 'failed' => int]
 */
?>
<div class="stat-row">
    <div class="stat-card green">
        <div class="stat-label"><i class="fas fa-paper-plane"></i> Sent</div>
        <div class="stat-value"><?= (int)$counts['sent'] ?></div>
    </div>
    <div class="stat-card amber">
        <div class="stat-label"><i class="fas fa-clock"></i> Pending</div>
        <div class="stat-value"><?= (int)$counts['pending'] ?></div>
    </div>
    <div class="stat-card red">
        <div class="stat-label"><i class="fas fa-exclamation-triangle"></i> Failed</div>
        <div class="stat-value"><?= (int)$counts['failed'] ?></div>
    </div>
</div>
