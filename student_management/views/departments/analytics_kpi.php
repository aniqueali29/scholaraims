<?php
if (!defined('CSP_NONCE')) exit;
$metrics = [
    ['total','university', count($departments), 'Program groups', (count($departments)-$program_totals['heads']) . ' without a head'],
    ['sent','layer-group',$total_techs,'Programs',$program_totals['near'].' near capacity · '.$program_totals['full'].' full'],
    ['queued','user-tie',$leader_count,'Assigned leaders',$program_totals['coordinators'].' of '.$total_techs.' coordinator posts filled'],
    ['info','chart-line',$dept_attendance_avg === null ? 'No records' : number_format($dept_attendance_avg,1).'%', 'Subject Attendance Average','Present and late marks'],
    ['total','user-graduate',number_format($total_students),'Total enrollment',number_format($program_totals['intake']).' in Year 1'],
    ['queued','hourglass-half',number_format($program_totals['reserved']),'Year 1 reservations','Current intake holds'],
    ['sent','chair',number_format($program_totals['available']),'Year 1 seats available',$program_totals['unlimited'] ? 'Excludes '.$program_totals['unlimited'].' unlimited programs' : 'After reservations'],
    ['info','user-clock',$total_techs-$program_totals['coordinators'],'Coordinator vacancies','Programs needing assignment'],
];
?>
<section class="ec-metrics" id="departments-stats-container" aria-label="Academic program statistics">
    <?php foreach ($metrics as [$theme,$icon,$value,$label,$detail]): ?>
    <div class="ec-metric kpi-<?= $theme ?>">
        <div class="ec-kpi-icon-box"><i class="fas fa-<?= $icon ?>" aria-hidden="true"></i></div>
        <div><strong><?= htmlspecialchars((string)$value) ?></strong><span><?= $label ?></span><small><?= $detail ?></small></div>
    </div>
    <?php endforeach; ?>
</section>
