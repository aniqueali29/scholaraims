<?php
/**
 * Timetable Availability Heatmap View Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
$firstHour = 8;
$lastHour = 19;
foreach ($avail_entries as $periods) {
    foreach ($periods as $period) {
        $firstHour = min($firstHour, (int)substr($period['start_time'], 0, 2));
        $lastHour = max($lastHour, (int)substr($period['end_time'], 0, 2) - (int)(substr($period['end_time'], 3) === '00:00'));
    }
}
?>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-5">
    <div class="card-header bg-white py-3 border-bottom">
        <h5 class="mb-0 fw-bold d-flex flex-column flex-sm-row align-items-center align-items-sm-start gap-2">
            <i class="fas fa-users-cog text-primary"></i>
            <span>Staff Availability Heatmap: <?php echo htmlspecialchars($availability_day); ?></span>
        </h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <div class="availability-grid" style="--hours: <?= $lastHour - $firstHour + 1 ?>">
                <!-- Time Header -->
                <div class="avail-cell avail-header avail-teacher">Teacher</div>
                <?php for ($h = $firstHour; $h <= $lastHour; $h++): $time = date('h A', strtotime("$h:00:00")); ?>
                    <div class="avail-cell avail-header"><?php echo $time; ?></div>
                <?php endfor; ?>

                <!-- Teacher Rows -->
                <?php foreach ($staff as $st): ?>
                    <div class="avail-cell avail-teacher"><?php echo htmlspecialchars($st['name']); ?></div>
                    <?php 
                    for ($h = $firstHour; $h <= $lastHour; $h++):
                        $start_limit = sprintf('%02d:00:00', $h);
                        $end_limit = sprintf('%02d:00:00', $h + 1);
                        $busySlots = [];
                        
                        if (isset($avail_entries[$st['id']])) {
                            foreach ($avail_entries[$st['id']] as $aslot) {
                                if ($aslot['start_time'] < $end_limit && $aslot['end_time'] > $start_limit) {
                                    $busySlots[] = $aslot;
                                }
                            }
                        }
                    ?>
                        <div class="avail-cell">
                            <?php if ($busySlots): foreach ($busySlots as $busy_slot): ?>
                                <div class="avail-slot-busy <?php echo $busy_slot['is_break'] ? 'avail-slot-break' : ''; ?>" title="<?php echo htmlspecialchars($busy_slot['class_name'] . ' - ' . ($busy_slot['is_break'] ? $busy_slot['break_label'] : ($busy_slot['subject_name'] ?? ''))); ?> (<?php echo date('h:i A', strtotime($busy_slot['start_time'])) . ' - ' . date('h:i A', strtotime($busy_slot['end_time'])); ?>)">
                                    <div class="d-flex flex-column lh-1">
                                        <span class="mb-1"><?php echo $busy_slot['is_break'] ? 'Break' : htmlspecialchars($busy_slot['class_name']); ?></span>
                                        <small style="font-size: 0.6rem; font-weight: 700;"><?php echo date('g:i', strtotime($busy_slot['start_time'])) . '-' . date('g:i A', strtotime($busy_slot['end_time'])); ?></small>
                                    </div>
                                </div>
                            <?php endforeach; else: ?>
                                <span class="avail-slot-free">Free</span>
                            <?php endif; ?>
                        </div>
                    <?php endfor; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
</div>
