<?php
$enabled = fn($module) => isStudentPortalModuleEnabled($module, $institution);
$escape = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$money = fn($amount) => $escape(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.') . ' ' . number_format($amount);
$first = explode(' ', trim($student['name'] ?? ''))[0] ?: 'Student';
$details = array_filter([$student['technology_name'] ?? '', $student['class_name'] ?? '', empty($student['section']) ? '' : 'Section ' . $student['section']]);
$day = $enabled('timetable') ? $overview['schedule'] : [];
$lessons = array_filter($day, fn($slot) => empty($slot['is_break']));
$now = time();
$subject = $overview['attendance_type'] === 'subject';
$stats = [
    ['attendance', 'calendar-check', 'green', $subject ? 'Subject attendance' : 'Daily attendance', $overview['attendance_total'] ? $escape($overview['attendance_percentage']) . '%' : '—'],
    ['timetable', 'clock-hour-4', 'blue', 'Classes today', count($lessons)],
    ['quizzes', 'list-check', 'purple', 'Available quizzes', (int)$overview['available_quiz_count']],
    ['fees', 'cash', 'amber', 'Outstanding balance', $money($overview['fee_pending'])],
];
?>
<div class="sp-home student-overview-page">
    <header class="sp-hero">
        <div><small><i class="ti ti-calendar-event"></i> <?= date('l, j F Y') ?></small>
            <h1>Hello, <?= $escape(ucfirst(strtolower($first))) ?>!</h1>
            <p><?= $escape(implode(' · ', $details)) ?></p>
        </div>
    </header>
    <div class="sp-stats">
    <?php foreach ($stats as [$module, $icon, $color, $label, $value]):
        if (!$enabled($module)) continue; ?>
        <a href="#<?= $module === 'attendance' && $subject ? 'attendance?type=subject' : $module ?>">
            <i class="sp-icon ti ti-<?= $icon ?> <?= $color ?>"></i>
            <span><?= $label ?><strong><?= $value ?></strong></span>
            <i class="ti ti-arrow-up-right"></i>
        </a>
    <?php endforeach; ?>
    </div>
    <div class="sp-grid">
    <?php if ($enabled('timetable')): ?>
        <section>
            <header><h2>Today’s schedule</h2><a href="#timetable">Timetable <i class="ti ti-chevron-right"></i></a></header>
            <?php if (!$lessons): ?>
                <p class="sp-empty"><i class="ti ti-calendar-event"></i>No classes scheduled today.</p>
            <?php else: foreach ($day as $slot):
                $start = strtotime($slot['start_time']);
                $end = strtotime($slot['end_time']);
                $live = $start <= $now && $now < $end;
                $break = !empty($slot['is_break']); ?>
                <div class="sp-slot<?= $live ? ' current' : '' ?>">
                    <time><?= date('g:i A', $start) ?><small><?= date('g:i A', $end) ?></small></time>
                    <span class="sp-track"></span>
                    <div><b><?= $escape($break ? $slot['break_label'] : $slot['subject_name']) ?></b>
                    <?php if (!$break): ?><small><?= $escape(implode(' · ', array_filter([$slot['teacher_name'] ?? '', $slot['room'] ?? $slot['room_number'] ?? '']))) ?></small><?php endif; ?></div>
                    <?php if ($live): ?><em class="green">Now</em><?php elseif ($end <= $now): ?><em class="past">Ended</em><?php endif; ?>
                </div>
            <?php endforeach; endif; ?>
        </section>
    <?php endif; ?>
    <?php if ($enabled('homework')): ?>
        <section>
            <header><h2>Assignments</h2><a href="#assignments">View all <i class="ti ti-chevron-right"></i></a></header>
            <?php if (!$overview['pending_assignments']): ?><p class="sp-empty">No assignments to show.</p><?php endif; ?>
            <?php foreach ($overview['pending_assignments'] as $task):
                $status = $task['submission_status'] ?? '';
                $due = strtotime($task['due_date'] ?? '');
                $late = $due && $due < $now;
                $done = in_array($status, ['submitted','approved'], true);
                $badge = $done ? ucfirst($status) : ($status === 'rejected' ? 'Returned' : ($late ? 'Overdue' : ($due ? 'Due ' . date('j M', $due) : 'Open'))); ?>
                <a href="#assignments" class="sp-line">
                    <i class="sp-icon ti ti-file-text blue"></i>
                    <span><b><?= $escape($task['title']) ?></b><small><?= $escape($task['subject_name'] ?? 'General') ?></small></span>
                    <em class="<?= $done ? 'green' : ($late ? 'red' : 'amber') ?>"><?= $badge ?></em>
                </a>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <?php if ($enabled('online_classes') && $overview['online_classes']): ?>
        <section>
            <header><h2>Online classes today</h2><a href="#online_classes">View all <i class="ti ti-chevron-right"></i></a></header>
            <?php foreach ($overview['online_classes'] as $online): ?>
                <a href="#online_classes" class="sp-line"><i class="sp-icon ti ti-video purple"></i><b><?= $escape($online['title']) ?></b><em class="purple"><?= date('g:i A', strtotime($online['start_time'])) ?></em></a>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <?php if ($enabled('announcements')): ?>
        <section>
            <header><h2>Announcements</h2><a href="#announcements">View all <i class="ti ti-chevron-right"></i></a></header>
            <?php if (!$overview['announcements']): ?><p class="sp-empty">No announcements yet.</p><?php endif; ?>
            <?php foreach ($overview['announcements'] as $notice): ?>
                <a class="sp-line" href="#announcements"><i class="sp-icon ti ti-speakerphone purple"></i><span><b><?= $escape($notice['title']) ?></b><small><?= date('j M Y', strtotime($notice['created_at'])) ?></small></span></a>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <?php if ($enabled('fees')):
        $inv = $overview['latest_invoice'];
        $summary = $overview['fee_account_summary']; ?>
        <section>
            <header><h2>Fee summary</h2><a href="#fees">My fees <i class="ti ti-chevron-right"></i></a></header>
            <?php if ($inv): ?>
                <b><?= $escape($inv['title'] ?? 'Latest invoice') ?></b>
                <small>Invoice #<?= (int)$inv['id'] ?> · <?= $escape(ucfirst($inv['status'] ?? '')) ?>
                    <?php if (!empty($inv['due_date'])): ?> · Due <?= $escape(formatDisplayDate($inv['due_date'])) ?><?php endif; ?></small>
                <div class="sp-amounts"><span>Paid<b><?= $money($summary['paid_amount'] ?? $inv['paid_amount'] ?? 0) ?></b></span>
                    <span>Outstanding<b><?= $money($overview['fee_pending']) ?></b></span>
                    <?php if (!empty($inv['token'])): ?><a target="_blank" rel="noopener" href="<?= $escape(getAppBaseUrl() . 'print-challan?token=' . urlencode($inv['token'])) ?>"><i class="ti ti-printer"></i> Print challan</a><?php endif; ?>
                </div>
            <?php else: ?><p class="sp-empty">No recent invoice.</p><?php endif; ?>
        </section>
    <?php endif; ?>
    </div>
</div>
