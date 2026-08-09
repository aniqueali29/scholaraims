<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/app_context.php');

// Define global constants (like INST_CURRENCY_SYMBOL)
checkInstitutionApproval($conn);

$student_id = getStudentIdForSession($conn);
if (!$student_id)
    die('<div class="alert alert-danger">Access Denied</div>');

$institution_id = (int)$_SESSION['institution_id'];

// 1. Basic Student Info
$s_stmt = $conn->prepare("SELECT name, class_name, section, session_id, department_id, technology_id FROM students WHERE id = ?");
$s_stmt->bind_param("i", $student_id);
$s_stmt->execute();
$s_info = $s_stmt->get_result()->fetch_assoc();
$s_stmt->close();

$class_name = $s_info['class_name'] ?? '';
$section = $s_info['section'] ?? '';
$session_id = $s_info['session_id'] ?? 0;
$dept_id = $s_info['department_id'] ?? 0;
$tech_id = $s_info['technology_id'] ?? 0;

// 2. Attendance Stats
$att_q = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
    SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent
    FROM attendance WHERE student_id = ?";
$stmt = $conn->prepare($att_q);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$att = $stmt->get_result()->fetch_assoc();
$att_pct = $att['total'] > 0 ? round(($att['present'] / $att['total']) * 100, 1) : 0;
$stmt->close();

// 3. Fee Stats (Pending Amount)
$fee_q = "SELECT SUM(total_amount - paid_amount) as pending FROM fee_invoices WHERE student_id = ? AND status != 'paid'";
$stmt = $conn->prepare($fee_q);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$fee_pending = $stmt->get_result()->fetch_assoc()['pending'] ?? 0;
$stmt->close();

$quizzes = [];
$q_q = "SELECT title, start_time, end_time FROM quizzes 
        WHERE institution_id = ? AND (class_name = ? OR class_name = 'all') 
        AND (section = ? OR section = '0' OR section = '' OR section IS NULL)
        AND (department_id = ? OR department_id IS NULL OR department_id = 0)
        AND (technology_id = ? OR technology_id IS NULL OR technology_id = 0)
        AND end_time > NOW() ORDER BY start_time ASC LIMIT 3";
$stmt = $conn->prepare($q_q);
$stmt->bind_param("issii", $institution_id, $class_name, $section, $dept_id, $tech_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc())
    $quizzes[] = $row;
$stmt->close();

// 5. Recent Announcements
$announcements = [];
$ann_q = "SELECT title, created_at FROM announcements 
          WHERE institution_id = ? AND (audience = 'all' OR audience = 'students') 
          AND (target_class = 'all' OR target_class = ?) 
          ORDER BY created_at DESC LIMIT 3";
$stmt = $conn->prepare($ann_q);
$stmt->bind_param("is", $institution_id, $class_name);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc())
    $announcements[] = $row;
$stmt->close();

// 6. Today's Schedule
$today_day = date('l');
$schedule = [];
$ts_q = "SELECT t.*, s.subject_name FROM timetables t 
         LEFT JOIN subjects s ON t.subject_id = s.id 
         WHERE t.institution_id = ? AND t.class_name = ? AND t.day_of_week = ? 
         AND (t.section = ? OR t.section = '0' OR t.section = '' OR t.section IS NULL)
         AND (t.department_id = ? OR t.department_id IS NULL OR t.department_id = 0)
         AND (t.technology_id = ? OR t.technology_id IS NULL OR t.technology_id = 0)
         ORDER BY t.start_time ASC";
$stmt = $conn->prepare($ts_q);
$stmt->bind_param("isssii", $institution_id, $class_name, $today_day, $section, $dept_id, $tech_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc())
    $schedule[] = $row;
$stmt->close();

// 7. Today's Online Classes
$online_classes = [];
$oc_q = "SELECT oc.*, s.subject_name FROM online_classes oc 
         LEFT JOIN subjects s ON oc.subject_id = s.id
         WHERE oc.institution_id = ? AND (oc.class_name = ? OR oc.class_name = 'All')
         AND oc.class_date = CURDATE()
         AND (oc.section = ? OR oc.section IS NULL OR oc.section = '')
         AND (oc.department_id = ? OR oc.department_id IS NULL OR oc.department_id = 0)
         AND (oc.technology_id = ? OR oc.technology_id IS NULL OR oc.technology_id = 0)
         ORDER BY oc.start_time ASC";
$stmt = $conn->prepare($oc_q);
$stmt->bind_param("isiii", $institution_id, $class_name, $section, $dept_id, $tech_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc())
    $online_classes[] = $row;
$stmt->close();

// 8. Pending Assignments
$pending_assignments = [];
$hw_q = "SELECT h.id, h.title, h.due_date, s.subject_name 
         FROM homework h 
         LEFT JOIN subjects s ON h.subject_id = s.id 
         LEFT JOIN homework_submissions sub ON h.id = sub.homework_id AND sub.student_id = ?
         WHERE h.institution_id = ? 
         AND h.class_name = ? 
         AND (h.section = ? OR h.section = '0' OR h.section = '' OR h.section IS NULL) 
         AND h.session_id = ?
         AND (h.department_id = ? OR h.department_id IS NULL OR h.department_id = 0)
         AND (h.technology_id = ? OR h.technology_id IS NULL OR h.technology_id = 0)
         AND (sub.status IS NULL OR sub.status = 'rejected')
         ORDER BY h.due_date ASC 
         LIMIT 3";
$stmt = $conn->prepare($hw_q);
$stmt->bind_param("iissiii", $student_id, $institution_id, $class_name, $section, $session_id, $dept_id, $tech_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $pending_assignments[] = $row;
}
$stmt->close();
?>

<style>
    /* ─── Dashboard Tokens ───────────────────────────────── */
    :root {
        --brand:       #4361ee;
        --brand-dark:  #3a0ca3;
        --surface:     #ffffff;
        --bg:          #f4f6fb;
        --border:      #e8eaf0;
        --text:        #1a1d2e;
        --muted:       #6b7280;
        --radius:      16px;
        --shadow:      0 2px 16px rgba(26,29,46,0.07);
    }

    .dashboard-container {
        animation: fadeIn 0.5s ease-out;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(12px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    /* ─── Welcome Banner ─────────────────────────────────── */
    .welcome-card {
        background: linear-gradient(130deg, #1e2140 0%, #2d3561 55%, #4361ee 100%);
        border-radius: 20px;
        padding: 38px 40px;
        color: white;
        position: relative;
        overflow: hidden;
        margin-bottom: 28px;
        box-shadow: 0 12px 40px rgba(67,97,238,0.18);
    }
    .welcome-card::before {
        content: "";
        position: absolute;
        inset: 0;
        background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.03'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
    }
    .welcome-card::after {
        content: "";
        position: absolute;
        width: 280px; height: 280px;
        background: rgba(255,255,255,0.05);
        border-radius: 50%;
        top: -120px; right: -80px;
        pointer-events: none;
    }
    .welcome-card h1 {
        font-size: 1.9rem;
        font-weight: 700;
        letter-spacing: -0.02em;
        margin-bottom: 8px;
    }
    .welcome-card p { opacity: 0.7; font-size: 0.92rem; margin-bottom: 24px; }
    .btn-hero {
        background: rgba(255,255,255,0.15);
        border: 1px solid rgba(255,255,255,0.25);
        color: #fff;
        border-radius: 50px;
        padding: 9px 26px;
        font-weight: 600;
        font-size: 0.88rem;
        transition: background 0.2s;
        backdrop-filter: blur(4px);
    }
    .btn-hero:hover { background: rgba(255,255,255,0.25); color: #fff; }

    /* ─── Stat Cards ─────────────────────────────────────── */
    .s-card {
        background: var(--surface);
        border-radius: var(--radius);
        padding: 22px 24px;
        border: 1px solid var(--border);
        box-shadow: var(--shadow);
        transition: transform 0.22s, box-shadow 0.22s;
        height: 100%;
        display: flex;
        align-items: center;
        gap: 18px;
        cursor: pointer;
    }
    .s-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 10px 30px rgba(67,97,238,0.12);
    }
    .s-icon {
        width: 48px; height: 48px;
        border-radius: 13px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.15rem;
        flex-shrink: 0;
    }
    .i-att  { background: #ecfdf5; color: #059669; }
    .i-fee  { background: #fffbeb; color: #d97706; }
    .i-quiz { background: var(--brand-light, #eef1fd); color: var(--brand); }

    .s-label { font-size: 0.62rem; font-weight: 600; letter-spacing: 0.06em; color: var(--muted); text-transform: uppercase; margin-bottom: 4px; }
    .s-value { font-size: 1.35rem; font-weight: 700; color: var(--text); line-height: 1; }

    /* ─── Module Cards ───────────────────────────────────── */
    .m-card {
        background: var(--surface);
        border-radius: var(--radius);
        padding: 24px;
        border: 1px solid var(--border);
        box-shadow: var(--shadow);
    }
    .m-card-title {
        font-size: 0.95rem;
        font-weight: 600;
        color: var(--text);
        margin-bottom: 0;
    }

    /* ─── List Items ─────────────────────────────────────── */
    .list-item-modern {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 13px 15px;
        border-radius: 12px;
        margin-bottom: 8px;
        background: #f8fafc;
        border: 1px solid transparent;
        transition: all 0.18s;
        cursor: pointer;
        text-decoration: none;
        color: var(--text);
    }
    .list-item-modern:hover {
        background: var(--brand-light, #eef1fd);
        border-color: rgba(67,97,238,0.15);
        transform: translateX(3px);
        color: var(--text);
    }
    .schedule-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }

    /* ─── Section Badge ──────────────────────────────────── */
    .section-badge {
        font-size: 0.72rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        background: var(--brand-light, #eef1fd);
        color: var(--brand);
        padding: 4px 12px;
        border-radius: 99px;
    }

    /* ─── Top bar ────────────────────────────────────────── */
    .page-title { font-size: 1rem; font-weight: 700; color: var(--text); }
    .page-date  { font-size: 0.78rem; color: var(--muted); }
    .class-badge {
        font-size: 0.78rem; font-weight: 600;
        background: var(--surface); color: var(--text);
        border: 1px solid var(--border);
        border-radius: 99px; padding: 5px 14px;
        box-shadow: var(--shadow);
    }
</style>


<div class="container-fluid py-4 dashboard-container">


    <div class="welcome-card">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1>Hello, <?php echo htmlspecialchars($s_info['name']); ?>!</h1>
                <?php if (!empty($online_classes)): ?>
                    <p>You have <strong><?php echo count($online_classes); ?></strong> online classes scheduled for today. Don't miss out!</p>
                <?php
else: ?>
                    <p>Your next class is starting soon. Ready to learn something new today?</p>
                <?php
endif; ?>
                <button class="btn btn-hero js-btn-load-module" data-module="student_timetables.php">View Schedule</button>
            </div>
        </div>
    </div>

    <!-- Quick Stats -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="s-card js-btn-load-module" data-module="student_attendance.php">
                <div class="s-icon i-att"><i class="fas fa-fingerprint"></i></div>
                <div>
                    <div class="s-label">Attendance</div>
                    <div class="s-value"><?php echo $att_pct; ?>%</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="s-card js-btn-load-module" data-module="student_fees_view.php">
                <div class="s-icon i-fee"><i class="fas fa-wallet"></i></div>
                <div>
                    <div class="s-label">Outstanding Fee</div>
                    <div class="s-value"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($fee_pending); ?></div>

                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="s-card js-btn-load-module" data-module="student_homework.php">
                <div class="s-icon i-quiz" style="background: var(--brand-light, #eef1fd); color: var(--brand);"><i class="fas fa-book-open"></i></div>
                <div>
                    <div class="s-label">Pending Homework</div>
                    <div class="s-value"><?php echo count($pending_assignments); ?> <?php echo count($pending_assignments) === 1 ? 'Task' : 'Tasks'; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="s-card js-btn-load-module" data-module="student_online_classes.php">
                <div class="s-icon i-att" style="background: #e0f2fe; color: #0ea5e9;"><i class="fas fa-video"></i></div>
                <div>
                    <div class="s-label">Today's Classes</div>
                    <div class="s-value"><?php echo count($online_classes); ?> Live</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Center/Left Column -->
        <div class="col-lg-8">
            <!-- Today's Classes -->
            <div class="m-card mb-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h6 class="m-card-title">Today's Schedule</h6>
                    <span class="section-badge"><?php echo count($schedule); ?> Periods</span>
                </div>
                
                <div class="row g-3">
                    <?php if (empty($schedule)): ?>
                        <div class="col-12 text-center py-5">
                            <i class="fas fa-calendar-times text-muted mb-3" style="font-size: 2.8rem; opacity: 0.25;"></i>
                            <p class="text-muted fw-bold mb-1">No classes scheduled for today.</p>
                            <p class="text-muted small mb-0">You're all caught up!</p>
                        </div>
                    <?php
else: ?>
                        <?php foreach ($schedule as $s): ?>
                            <div class="col-md-6">
                                <div class="list-item-modern">
                                    <div class="schedule-dot <?php echo $s['is_break'] ? 'bg-warning' : 'bg-primary'; ?>"></div>
                                    <div class="flex-grow-1">
                                        <div class="fw-bold text-dark"><?php echo $s['is_break'] ? htmlspecialchars($s['break_label']) : htmlspecialchars($s['subject_name']); ?></div>
                                        <div class="text-muted small"><?php echo date('g:i A', strtotime($s['start_time'])); ?> - <?php echo date('g:i A', strtotime($s['end_time'])); ?></div>
                                    </div>
                                    <i class="fas fa-chevron-right text-muted small"></i>
                                </div>
                            </div>
                        <?php
    endforeach; ?>
                    <?php
endif; ?>
                </div>
            </div>

            <!-- Announcements -->
            <div class="m-card">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h6 class="m-card-title">Notice Board</h6>
                    <a href="javascript:void(0)" class="js-btn-load-module" data-module="student_announcements.php" style="font-size:0.8rem;font-weight:600;color:var(--brand);text-decoration:none">View All</a>
                </div>
                
                <?php if (empty($announcements)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-bell-slash text-muted mb-3" style="font-size: 2.5rem; opacity: 0.25;"></i>
                        <p class="text-muted fw-bold mb-1">No announcements right now.</p>
                        <p class="text-muted small mb-0">Check back later for updates.</p>
                    </div>
                <?php
else: ?>
                    <?php foreach ($announcements as $a): ?>
                        <div class="list-item-modern js-btn-load-module" data-module="student_announcements.php">
                            <div class="s-icon rounded-circle bg-light text-primary" style="width: 40px; height: 40px;"><i class="fas fa-bell"></i></div>
                            <div class="flex-grow-1">
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($a['title']); ?></div>
                                <div class="text-muted x-small"><?php echo date('M d, Y', strtotime($a['created_at'])); ?></div>
                            </div>
                        </div>
                    <?php
    endforeach; ?>
                <?php
endif; ?>
            </div>
        </div>

        <!-- Right Column -->
        <div class="col-lg-4">
            <div class="d-flex flex-column gap-4">
            <!-- Online Classes -->
            <div class="m-card mb-4">
                <div class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
                    <h6 class="m-card-title"><i class="fas fa-video me-2 text-info"></i>Online Classes Today</h6>
                </div>
                <div>
                    <?php if (empty($online_classes)): ?>
                        <div class="text-center py-4">
                             <i class="fas fa-video-slash text-muted mb-3" style="font-size: 2rem; opacity: 0.25;"></i>
                             <p class="text-muted small fw-bold mb-0">No live sessions today.</p>
                        </div>
                    <?php
else: ?>
                        <?php foreach ($online_classes as $oc):
        $oc_start = strtotime($oc['class_date'] . ' ' . $oc['start_time']);
?>
                            <div class="mb-3 pb-3 border-bottom last-child-no-border">
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <h6 class="fw-bold mb-0 small text-truncate" style="max-width: 140px;"><?php echo htmlspecialchars($oc['title']); ?></h6>
                                    <span class="badge border bg-light text-dark small" style="font-size: 0.65rem;"><?php echo date('h:i A', $oc_start); ?></span>
                                </div>
                                <div class="text-muted mb-2" style="font-size: 0.75rem;"><?php echo htmlspecialchars($oc['subject_name'] ?? 'General'); ?></div>
                                <button class="btn btn-sm btn-info w-100 rounded-pill py-2 fw-bold text-white shadow-sm js-btn-load-module" data-module="student_online_classes.php" style="font-size: 0.75rem;">Join Live Session</button>
                            </div>
                        <?php
    endforeach; ?>
                    <?php
endif; ?>
                </div>
            </div>


            <!-- Pending Assignments -->
            <div class="m-card">
                <div class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
                    <h6 class="m-card-title"><i class="fas fa-book-open me-2 text-primary"></i>Pending Assignments</h6>
                </div>
                <div>
                     <?php if(empty($pending_assignments)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-check-circle text-muted mb-3" style="font-size: 2rem; opacity: 0.25;"></i>
                            <p class="text-muted small fw-bold mb-0">All clear!</p>
                            <p class="text-muted small mb-0" style="font-size: 0.7rem;">No pending assignments.</p>
                        </div>
                     <?php else: ?>
                        <?php foreach($pending_assignments as $hw): 
                            $dueTime = strtotime($hw['due_date']);
                            $isOverdue = time() > $dueTime;
                        ?>
                            <div class="mb-3 pb-3 border-bottom last-child-no-border">
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <h6 class="fw-bold mb-0 small text-truncate" style="max-width: 140px;"><?php echo htmlspecialchars($hw['title']); ?></h6>
                                    <?php if($isOverdue): ?>
                                         <span class="badge border border-danger bg-danger bg-opacity-10 text-danger small" style="font-size: 0.65rem;">Overdue</span>
                                    <?php else: ?>
                                         <span class="badge border border-warning bg-warning bg-opacity-10 text-warning small" style="font-size: 0.65rem;">Due <?php echo date('M d', $dueTime); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted mb-3" style="font-size: 0.75rem;"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></div>
                                <button class="btn btn-sm btn-info w-100 rounded-pill py-2 fw-bold text-white shadow-sm js-btn-load-module" data-module="student_homework.php" style="font-size: 0.75rem;">Solve Now</button>
                            </div>
                        <?php endforeach; ?>
                     <?php endif; ?>
                </div>
            </div>
            </div><!-- end flex column -->
        </div>
    </div>

</div>

<script nonce="<?php echo CSP_NONCE; ?>">
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.js-btn-load-module[data-module]');
    if (btn) {
        const mod = btn.dataset.module;
        if (mod && typeof loadModule === 'function') loadModule(mod, btn);
    }
});
</script>
