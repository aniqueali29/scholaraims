<?php
/**
 * Student ID Card Print Toolbar Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<div class="toolbar">
    <div class="tbar-l">
        <i class="fas fa-id-card"></i>
        ID Card Batch Preview
        <small>&nbsp;—&nbsp;<?= (int)count($students) ?> student<?= count($students) > 1 ? 's' : '' // nosemgrep ?></small>
    </div>
    <button class="btn-print" id="btnPrintIdCards">
        <i class="fas fa-print"></i> Print Cards
    </button>
</div>
