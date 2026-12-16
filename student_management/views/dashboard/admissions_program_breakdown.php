<?php
$capacityRows = $metrics['admission_snapshot']['program_capacity'] ?? [];
$distributionRows = $metrics['admission_snapshot']['program_distribution'] ?? [];
?>
<section class="db-card admissions-programs-card" id="admissions-programs-card">
    <div class="db-card-header">
        <div>
            <div class="db-card-title"><i class="fas fa-chair me-2 text-info"></i>Program Seat Capacity</div>
            <p class="admission-card-note">Annual intake counts Year 1 enrollment, provisional holds and approved online reservations.</p>
        </div>
        <a href="javascript:void(0)" class="db-card-badge" data-dashboard-module="admission_reports.php?report_view=comparison&report_mode=single">Admission Reports <i class="fas fa-arrow-right ms-1"></i></a>
    </div>
    <div class="db-card-body">
        <?php if (!$capacityRows): ?>
            <div class="admissions-empty-state"><i class="fas fa-layer-group fa-2x"></i><p>No technology capacity records are configured.</p></div>
        <?php else: ?>
            <div class="admission-capacity-list">
            <?php foreach ($capacityRows as $row):
                $unlimited = (int)$row['seat_capacity'] === 0;
                $utilization = $unlimited ? 0 : min(100, max(0, (float)$row['utilization_percent']));
                $state = !$unlimited && $utilization >= 100 ? 'full' : (!$unlimited && $utilization >= 80 ? 'near' : 'normal');
            ?>
                <div class="admission-capacity-row is-<?= $state ?>">
                    <div class="admission-capacity-heading">
                        <strong><?= htmlspecialchars((string)$row['technology_name']) ?></strong>
                        <span><?= $unlimited ? 'Unlimited capacity' : number_format((int)$row['available']) . ' available' ?></span>
                    </div>
                    <div class="admission-capacity-track"><span style="width:<?= $unlimited ? 0 : $utilization ?>%"></span></div>
                    <div class="admission-capacity-meta">
                        <span>Confirmed <b><?= number_format((int)$row['confirmed']) ?></b></span>
                        <span>Provisional <b><?= number_format((int)$row['provisional']) ?></b></span>
                        <?php if ((int)$row['online_reservations'] > 0): ?><span>Online held <b><?= number_format((int)$row['online_reservations']) ?></b></span><?php endif; ?>
                        <span class="ms-auto"><?= $unlimited ? number_format((int)$row['occupied']) . ' occupied' : number_format((float)$row['utilization_percent'], 1) . '%' ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($distributionRows): ?>
            <div class="admission-distribution-heading">Leading Program / Shift Intakes</div>
            <div class="admission-distribution-list">
                <?php foreach ($distributionRows as $row): ?>
                    <div>
                        <span><strong><?= htmlspecialchars((string)$row['technology_name']) ?></strong><small><?= htmlspecialchars((string)$row['shift']) ?></small></span>
                        <span><b><?= number_format((int)$row['confirmed']) ?></b> confirmed <b><?= number_format((int)$row['provisional']) ?></b> provisional</span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
