<?php
/**
 * ScholarAIMS - Program Seat Quota & Intake Capacity Widget Partial
 */
if (!defined('CSP_NONCE')) exit;

$quotas = $seat_quotas ?? [];
$totalPrograms = count($quotas);
$initialLimit = 8;
$cappedCount = 0;
$nearCapCount = 0;
$activeCount = 0;

foreach ($quotas as $q) {
    $cap = (int)($q['seat_capacity'] ?? 0);
    $alloc = (int)($q['allocated_seats'] ?? 0);
    $pct = (float)($q['occupancy_pct'] ?? 0);
    $isFull = !empty($q['is_at_capacity']);

    if ($cap > 0) $cappedCount++;
    if ($isFull || ($cap > 0 && $pct >= 80)) $nearCapCount++;
    if ($alloc > 0) $activeCount++;
}
?>
<?php if (!empty($quotas)): ?>
<div class="admissions-quota-section card border-0 shadow-sm rounded-4 mb-4" id="admissions-quota-container">

    <!-- Header & Controls -->
    <div class="quota-widget-header p-3 px-4 border-bottom">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div class="d-flex align-items-center gap-3">
                <div class="quota-header-icon-box">
                    <i class="fas fa-chart-pie"></i>
                </div>
                <div>
                    <div class="d-flex align-items-center gap-2">
                        <h6 class="mb-0 fw-bold text-dark fs-6">Program Seat Quotas &amp; Intake Capacity</h6>
                        <span class="badge rounded-pill bg-light text-dark border px-2 py-0" id="quotaTotalBadge" style="font-size: 0.72rem; font-weight: 600;">
                            <i class="fas fa-layer-group me-1 text-primary"></i><?php echo $totalPrograms; ?> Programs
                        </span>
                    </div>
                    <span class="text-muted small" style="font-size: 0.78rem;">Live intake tracking, capacity limits &amp; seat allocation overview</span>
                </div>
            </div>

            <!-- Program Quick Search & Actions -->
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <div class="quota-search-input-wrap">
                    <i class="fas fa-magnifying-glass quota-search-icon"></i>
                    <input type="text" id="quotaProgramSearch" class="quota-search-input" placeholder="Search program or department..." autocomplete="off">
                    <button type="button" id="quotaSearchClear" class="quota-search-clear is-hidden" title="Clear search">&times;</button>
                </div>

                <?php if ($totalPrograms > $initialLimit): ?>
                <button type="button" id="toggleAllQuotasBtn" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold quota-toggle-btn" data-expanded="0">
                    <i class="fas fa-angles-down me-1"></i><span class="quota-toggle-text">Show All (<?php echo $totalPrograms; ?>)</span>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filter Chips Bar -->
        <div class="quota-filter-chips d-flex align-items-center flex-wrap gap-2 pt-1">
            <span class="text-muted small me-1" style="font-size: 0.75rem; font-weight: 600;">Filter:</span>
            <button type="button" class="quota-chip-btn active" data-quota-filter="all">
                All Programs <span class="chip-count"><?php echo $totalPrograms; ?></span>
            </button>
            <button type="button" class="quota-chip-btn" data-quota-filter="limited">
                <i class="fas fa-gauge-high text-primary me-1"></i>Capacity Limited <span class="chip-count"><?php echo $cappedCount; ?></span>
            </button>
            <?php if ($nearCapCount > 0): ?>
            <button type="button" class="quota-chip-btn" data-quota-filter="near_capacity">
                <i class="fas fa-triangle-exclamation text-warning me-1"></i>Near/At Capacity <span class="chip-count"><?php echo $nearCapCount; ?></span>
            </button>
            <?php endif; ?>
            <?php if ($activeCount > 0): ?>
            <button type="button" class="quota-chip-btn" data-quota-filter="active">
                <i class="fas fa-users text-success me-1"></i>With Students <span class="chip-count"><?php echo $activeCount; ?></span>
            </button>
            <?php endif; ?>
            <div class="ms-auto d-none d-md-block text-muted small" style="font-size: 0.74rem;">
                <i class="fas fa-circle-info text-info me-1"></i>Reserved seats represent approved applicants awaiting enrollment
            </div>
        </div>
    </div>

    <!-- Programs Grid -->
    <div class="p-3 px-4">
        <div class="quota-cards-grid row g-3" id="quotaCardsContainer">
            <?php 
            $cardIdx = 0;
            foreach ($quotas as $q): 
                $cardIdx++;
                $techId = (int)($q['technology_id'] ?? 0);
                $techName = $q['technology_name'] ?? 'Program';
                $deptName = $q['department_name'] ?? 'General';
                $cap = (int)($q['seat_capacity'] ?? 0);
                $enr = (int)($q['enrolled_count'] ?? 0);
                $res = (int)($q['reserved_count'] ?? 0);
                $alloc = (int)($q['allocated_seats'] ?? ($enr + $res));
                $avail = $q['available_seats'];
                $pct = (float)($q['occupancy_pct'] ?? 0);
                $isFull = !empty($q['is_at_capacity']);

                // Calculate sub-bar percentages
                $enrPct = ($cap > 0) ? min(100, round(($enr / $cap) * 100, 1)) : 0;
                $resPct = ($cap > 0) ? min(100 - $enrPct, round(($res / $cap) * 100, 1)) : 0;

                $isCollapsibleExtra = ($cardIdx > $initialLimit);
            ?>
            <div class="col-xl-3 col-lg-4 col-md-6 quota-card-col <?php echo $isCollapsibleExtra ? 'quota-card-extra is-hidden' : ''; ?>" 
                 data-tech-id="<?php echo $techId; ?>"
                 data-tech-name="<?php echo htmlspecialchars(strtolower($techName), ENT_QUOTES, 'UTF-8'); ?>"
                 data-dept-name="<?php echo htmlspecialchars(strtolower($deptName), ENT_QUOTES, 'UTF-8'); ?>"
                 data-cap="<?php echo $cap; ?>"
                 data-alloc="<?php echo $alloc; ?>"
                 data-enr="<?php echo $enr; ?>"
                 data-res="<?php echo $res; ?>"
                 data-pct="<?php echo $pct; ?>"
                 data-is-full="<?php echo $isFull ? '1' : '0'; ?>">

                <div class="card h-100 quota-card <?php echo $isFull ? 'is-full-card' : ($cap > 0 ? 'is-limited-card' : 'is-unlimited-card'); ?>">
                    <!-- Card Top -->
                    <div class="d-flex align-items-start justify-content-between mb-2">
                        <div class="quota-card-title-wrap">
                            <h6 class="mb-1 fw-bold text-dark quota-tech-name text-truncate" title="<?php echo htmlspecialchars($techName, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($techName, ENT_QUOTES, 'UTF-8'); ?>
                            </h6>
                            <span class="quota-dept-tag text-truncate" title="<?php echo htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-building-columns me-1 opacity-75"></i><?php echo htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>

                        <!-- Status Badge -->
                        <?php if ($cap === 0): ?>
                            <span class="quota-pill quota-pill-unlimited" title="Unlimited admissions capacity">
                                <i class="fas fa-infinity me-1"></i>Open Intake
                            </span>
                        <?php elseif ($isFull): ?>
                            <span class="quota-pill quota-pill-full" title="No available seats remaining">
                                <i class="fas fa-lock me-1"></i>Full (<?php echo $cap; ?>/<?php echo $cap; ?>)
                            </span>
                        <?php elseif ($pct >= 80): ?>
                            <span class="quota-pill quota-pill-warning" title="Almost at capacity">
                                <i class="fas fa-triangle-exclamation me-1"></i><?php echo $pct; ?>% Filled
                            </span>
                        <?php else: ?>
                            <span class="quota-pill quota-pill-available" title="<?php echo (int)$avail; ?> open seats remaining">
                                <i class="fas fa-circle-check me-1"></i><?php echo (int)$avail; ?> Open
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Progress / Capacity Visual -->
                    <div class="quota-card-body my-1">
                        <?php if ($cap > 0): ?>
                        <div class="quota-progress-track mb-2">
                            <div class="quota-bar-enrolled" style="width: <?php echo $enrPct; ?>%;" title="<?php echo $enr; ?> Enrolled (<?php echo $enrPct; ?>%)"></div>
                            <div class="quota-bar-reserved" style="width: <?php echo $resPct; ?>%;" title="<?php echo $res; ?> Reserved (<?php echo $resPct; ?>%)"></div>
                        </div>
                        <div class="d-flex align-items-center justify-content-between quota-numbers">
                            <span class="text-muted small">
                                <strong><?php echo $alloc; ?></strong> of <?php echo $cap; ?> Seats
                            </span>
                            <span class="<?php echo $isFull ? 'text-danger fw-bold' : ($avail <= 3 ? 'text-warning fw-semibold' : 'text-success fw-semibold'); ?>" style="font-size: 0.78rem;">
                                <?php echo $avail !== null ? (int)$avail : 0; ?> Open
                            </span>
                        </div>
                        <?php else: ?>
                        <div class="quota-unlimited-notice py-1">
                            <i class="fas fa-check-circle text-success me-1"></i>
                            <span class="text-muted small">No hard seat limit configured</span>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Footer Chips -->
                    <div class="quota-card-footer d-flex align-items-center justify-content-between mt-auto pt-2 border-top">
                        <span class="quota-stat-pill text-primary" title="<?php echo $enr; ?> active enrolled students">
                            <i class="fas fa-user-graduate me-1"></i><strong><?php echo $enr; ?></strong> Enrolled
                        </span>
                        <span class="quota-stat-pill text-warning" title="<?php echo $res; ?> approved applicants reserving seats">
                            <i class="fas fa-clock me-1"></i><strong><?php echo $res; ?></strong> Reserved
                        </span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- No Results Fallback for Search/Filter -->
        <div id="quotaNoMatchState" class="text-center py-4 text-muted is-hidden">
            <i class="fas fa-magnifying-glass fa-2x mb-2 text-muted opacity-50"></i>
            <p class="mb-0 fw-semibold">No programs match your search or filter criteria.</p>
            <button type="button" id="quotaResetFiltersBtn" class="btn btn-sm btn-link text-primary mt-1">Reset Filters</button>
        </div>
    </div>

</div>
<?php endif; ?>
