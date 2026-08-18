<?php
/**
 * Staff Library - KPI Cards Partial
 */
?>
<!-- KPI Row -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="p-4 staff-library-card d-flex align-items-center justify-content-between">
            <div>
                <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Total Borrowed</span>
                <h3 class="m-0 fw-800 text-slate-800"><?php echo $total_borrowed; ?></h3>
                <span class="text-muted small" style="font-size: 0.7rem;">Books checked out historically</span>
            </div>
            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(99, 102, 241, 0.08); color: #6366f1;">
                <i class="ti ti-book fs-4"></i>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="p-4 staff-library-card d-flex align-items-center justify-content-between">
            <div>
                <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Currently Checked Out</span>
                <h3 class="m-0 fw-800 text-indigo-600"><?php echo $currently_held; ?></h3>
                <span class="text-muted small" style="font-size: 0.7rem;">Active book checkouts</span>
            </div>
            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(79, 70, 229, 0.08); color: #4f46e5;">
                <i class="fa-solid fa-right-left fs-4"></i>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="p-4 staff-library-card d-flex align-items-center justify-content-between">
            <div>
                <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Accumulated Penalties</span>
                <h3 class="m-0 fw-800 <?php echo $total_fines > 0 ? 'text-danger' : 'text-success'; ?>">
                    PKR <?php echo number_format($total_fines, 2); ?>
                </h3>
                <span class="text-muted small" style="font-size: 0.7rem;">
                    <?php echo $total_fines > 0 ? 'Due for settlement' : 'Clear ledger'; ?>
                </span>
            </div>
            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: <?php echo $total_fines > 0 ? 'rgba(239, 68, 68, 0.08)' : 'rgba(16, 185, 129, 0.08)'; ?>; color: <?php echo $total_fines > 0 ? '#ef4444' : '#10b981'; ?>;">
                <i class="ti ti-wallet fs-4"></i>
            </div>
        </div>
    </div>
</div>
