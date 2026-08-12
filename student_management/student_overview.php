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
                    <div class="s-icon i-quiz"><i class="fas fa-book-open"></i></div>
                <div>
                    <div class="s-label">Pending Homework</div>
                    <div class="s-value"><?php echo count($pending_assignments); ?> <?php echo count($pending_assignments) === 1 ? 'Task' : 'Tasks'; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="s-card js-btn-load-module" data-module="student_online_classes.php">
                    <div class="s-icon i-video"><i class="fas fa-video"></i></div>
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
                            <i class="fas fa-calendar-times text-muted mb-3 empty-icon-lg"></i>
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
                    <a href="javascript:void(0)" class="js-btn-load-module link-view-all" data-module="student_announcements.php">View All</a>
                </div>
                
                <?php if (empty($announcements)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-bell-slash text-muted mb-3 empty-icon-md"></i>
                        <p class="text-muted fw-bold mb-1">No announcements right now.</p>
                        <p class="text-muted small mb-0">Check back later for updates.</p>
                    </div>
                <?php
else: ?>
                    <?php foreach ($announcements as $a): ?>
                        <div class="list-item-modern js-btn-load-module" data-module="student_announcements.php">
                            <div class="s-icon rounded-circle bg-light text-primary notice-icon"><i class="fas fa-bell"></i></div>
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
                             <i class="fas fa-video-slash text-muted mb-3 empty-icon-sm"></i>
                             <p class="text-muted small fw-bold mb-0">No live sessions today.</p>
                        </div>
                    <?php
else: ?>
                        <?php foreach ($online_classes as $oc):
        $oc_start = strtotime($oc['class_date'] . ' ' . $oc['start_time']);
?>
                            <div class="mb-3 pb-3 border-bottom last-child-no-border">
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <h6 class="fw-bold mb-0 small text-truncate compact-title"><?php echo htmlspecialchars($oc['title']); ?></h6>
                                    <span class="badge border bg-light text-dark small micro-badge"><?php echo date('h:i A', $oc_start); ?></span>
                                </div>
                                <div class="text-muted mb-2 compact-muted"><?php echo htmlspecialchars($oc['subject_name'] ?? 'General'); ?></div>
                                <button class="btn btn-sm btn-info w-100 rounded-pill py-2 fw-bold text-white shadow-sm js-btn-load-module compact-action" data-module="student_online_classes.php">Join Live Session</button>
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
                            <i class="fas fa-check-circle text-muted mb-3 empty-icon-sm"></i>
                            <p class="text-muted small fw-bold mb-0">All clear!</p>
                            <p class="text-muted small mb-0 tiny-muted">No pending assignments.</p>
                        </div>
                     <?php else: ?>
                        <?php foreach($pending_assignments as $hw): 
                            $dueTime = strtotime($hw['due_date']);
                            $isOverdue = time() > $dueTime;
                        ?>
                            <div class="mb-3 pb-3 border-bottom last-child-no-border">
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <h6 class="fw-bold mb-0 small text-truncate compact-title"><?php echo htmlspecialchars($hw['title']); ?></h6>
                                    <?php if($isOverdue): ?>
                                         <span class="badge border border-danger bg-danger bg-opacity-10 text-danger small micro-badge">Overdue</span>
                                    <?php else: ?>
                                         <span class="badge border border-warning bg-warning bg-opacity-10 text-warning small micro-badge">Due <?php echo date('M d', $dueTime); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted mb-3 compact-muted"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></div>
                                <button class="btn btn-sm btn-info w-100 rounded-pill py-2 fw-bold text-white shadow-sm js-btn-load-module compact-action" data-module="student_homework.php">Solve Now</button>
                            </div>
                        <?php endforeach; ?>
                     <?php endif; ?>
                </div>
            </div>
            </div><!-- end flex column -->
        </div>
    </div>

</div>

