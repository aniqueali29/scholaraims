<?php
$marks = $overview['marks'];
$enrolled = array_sum($marks);
$attended = $marks['present'] + $marks['late'];
$rate = $enrolled > $marks['unmarked'] ? round(100 * $attended / $enrolled, 1) . '%' : 'Pending';
$years = array_values($student_year_counts);
if ($enrolled > array_sum($years)) {
    $years[] = $enrolled - array_sum($years);
}
$overview['years'] = $years;
$overview['currency'] = INST_CURRENCY_SYMBOL;
?>
<section class="exec-home" data-executive="<?= htmlspecialchars(json_encode($overview, JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES) ?>">
    <div class="metrics">
        <div class="panel">
            <i class="symbol fas fa-user-graduate"></i>Active students
            <strong data-enrolled><?= number_format($enrolled) ?></strong>
            <small><b>+<span id="count_students_new_month"><?= number_format($new_admissions) ?></span></b> enrolled this month</small>
        </div>
        <div class="panel">
            <i class="symbol green fas fa-calendar-check"></i>Today's attendance
            <strong data-rate><?= $rate ?></strong>
            <small data-turnout><?= number_format($attended) ?> of <?= number_format($enrolled) ?> checked in</small>
        </div>
        <?php if ($overview['months']): ?>
            <div class="panel">
                <i class="symbol purple fas fa-wallet"></i>Net collections
                <strong><?= htmlspecialchars(INST_CURRENCY_SYMBOL) ?> <span id="count_monthly_revenue"><?= number_format($monthly_revenue) ?></span></strong>
                <small><?= date('F Y') ?> · All sessions</small>
            </div>
            <div class="panel">
                <i class="symbol amber fas fa-file-invoice"></i>Outstanding dues
                <strong><?= htmlspecialchars(INST_CURRENCY_SYMBOL) ?> <span id="count_pending_dues"><?= number_format($pending_dues) ?></span></strong>
                <small>Unpaid and partial invoices</small>
            </div>
        <?php endif; ?>
    </div>
    <div class="grid">
        <?php if ($overview['months']): ?>
        <article class="panel">
            <div class="between">
                <h2>Financial overview</h2>
                <select aria-label="Collection period" data-period>
                    <?php foreach ([3, 6, 12] as $period): ?>
                        <option value="<?= $period ?>" <?= $period === 6 ? 'selected' : '' ?>>Last <?= $period ?> months</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="legend"><span class="key">Net collections</span><span class="key refunds">Refunds</span> <?= htmlspecialchars(INST_CURRENCY_SYMBOL) ?></div>
            <div class="plot"><canvas data-money role="img" aria-label="Monthly collections and refunds"></canvas></div>
        </article>
        <?php endif; ?>
        <article class="panel">
            <div class="between"><h2>Today's attendance</h2><small>Daily scans</small></div>
            <div class="line distribution">
                <div class="ring">
                    <canvas data-attendance aria-hidden="true"></canvas>
                    <div class="center"><strong data-rate><?= $rate ?></strong><small>Turnout</small></div>
                </div>
                <div class="totals">
                    <?php foreach ($marks as $mark => $count): ?>
                        <div class="between"><span class="key <?= $mark ?>"><?= ucfirst($mark) ?></span><b data-mark="<?= $mark ?>"><?= number_format($count) ?></b></div>
                    <?php endforeach; ?>
                </div>
            </div>
        </article>
        <article class="panel enrol">
            <div class="between">
                <h2>Student enrollment</h2>
                <select data-group aria-label="Group enrollment"><option value="programs">By program</option><option value="years">By year</option></select>
            </div>
            <?php if ($enrolled): ?>
                <div class="plot"><canvas data-enrollment role="img" aria-label="Active students by group"></canvas></div>
            <?php else: ?>
                <small>No active students in this session.</small>
            <?php endif; ?>
        </article>
        <article class="panel alerts">
            <h2>Requires attention</h2>
            <?php if (isset($approvalCounts)): ?>
                <button type="button" class="line" data-dashboard-module="my_approvals.php">
                    <i class="symbol purple fas fa-clipboard-check"></i>My pending approvals <b class="end"><?= (int)$approvalCounts['pending'] ?></b>
                </button>
            <?php endif; ?>
            <div class="line"><i class="symbol amber fas fa-clock"></i>Attendance unmarked <b class="end" data-mark="unmarked"><?= number_format($marks['unmarked']) ?></b></div>
            <button type="button" class="line" data-show-details><i class="symbol red fas fa-envelope"></i>Failed messages <b class="end" data-failed><?= number_format($msg_health['failed'] ?? 0) ?></b></button>
            <button type="button" class="line" data-show-details><i class="symbol fas fa-user-clock"></i>Absentee watchlist (top 5) <b class="end"><?= count($frequent_absentees) ?></b></button>
        </article>
    </div>
</section>
