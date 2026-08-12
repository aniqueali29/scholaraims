<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

// Check for AJAX
$isAjax = isset($_GET['ajax']);

require_once('../includes/student_security_helpers.php');

// Identify Student robustly
$student_id = getStudentIdForSession($conn);
$institution_id = $_SESSION['institution_id'] ?? 0;

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// Attendance Type: 'daily' (default) or 'subject'
$att_type = $_GET['type'] ?? 'daily';
$is_daily = ($att_type === 'daily');

// Pagination
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = 50; 
$offset = ($page - 1) * $limit;

// Security: Verify student exists and belongs to YOUR institution
$stmt = $conn->prepare("SELECT class_name FROM students WHERE id = ? AND institution_id = ?");
$stmt->bind_param("ii", $student_id, $_SESSION['institution_id']);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) {
    die('<div class="alert alert-danger">Student record not found (SID: '.$student_id.', INST: '.($_SESSION['institution_id'] ?? 'NULL').').</div>');
}
$class_name = $res->fetch_assoc()['class_name'] ?? 'Class';
$stmt->close();

// Get attendance stats based on mode
if ($is_daily) {
    $attendance_query = "SELECT 
        COUNT(*) as total_days,
        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
        SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
        SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
        0 as excused
        FROM global_attendance 
        WHERE student_id = ? AND institution_id = ?";
    $stmt = $conn->prepare($attendance_query);
    $stmt->bind_param("ii", $student_id, $institution_id);
} else {
    $attendance_query = "SELECT 
        COUNT(*) as total_days,
        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
        SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
        SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
        SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused
        FROM attendance 
        WHERE student_id = ? AND institution_id = ?";
    $stmt = $conn->prepare($attendance_query);
    $stmt->bind_param("ii", $student_id, $institution_id);
}
$stmt->execute();
$stats_row = $stmt->get_result()->fetch_assoc();
$stats = $stats_row ? $stats_row : ['total_days'=>0, 'present'=>0, 'absent'=>0, 'late'=>0, 'excused'=>0];
$stmt->close();

$percentage = ($stats['total_days'] ?? 0) > 0 ? round(($stats['present'] / $stats['total_days']) * 100, 1) : 0;

// Fetch Attendance History
$history = [];
if ($is_daily) {
    $hist_q = "SELECT a.att_date as date, a.status, a.checkin_time, a.checkout_time, 'Daily Record' as subject_name
               FROM global_attendance a 
               WHERE a.student_id = ? AND a.institution_id = ?
               ORDER BY a.att_date DESC LIMIT ? OFFSET ?";
} else {
    $hist_q = "SELECT a.date, a.status, s.subject_name 
               FROM attendance a 
               LEFT JOIN subjects s ON a.subject_id = s.id 
               WHERE a.student_id = ? AND a.institution_id = ?
               ORDER BY a.date DESC LIMIT ? OFFSET ?";
}
$stmt = $conn->prepare($hist_q);
$stmt->bind_param("iiii", $student_id, $institution_id, $limit, $offset);
$stmt->execute();
$res = $stmt->get_result();
while($row = $res->fetch_assoc()) $history[] = $row;
$stmt->close();

// Count total for pagination
if ($is_daily) {
    $count_q = $conn->prepare("SELECT COUNT(*) as total FROM global_attendance WHERE student_id = ? AND institution_id = ?");
} else {
    $count_q = $conn->prepare("SELECT COUNT(*) as total FROM attendance WHERE student_id = ? AND institution_id = ?");
}
$count_q->bind_param("ii", $student_id, $institution_id);
$count_q->execute();
$total_rows = $count_q->get_result()->fetch_assoc()['total'] ?? 0;
$total_pages = ceil($total_rows / $limit);
$count_q->close();
?>

<?php if (!$isAjax): ?>
<!-- Full Page Layout Wrappers if accessed directly -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Attendance</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_attendance.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_attendance.css') ? filemtime(__DIR__ . '/assets/css/student_attendance.css') : time(); ?>">
</head>
<body>
<?php else: ?>
<link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<?php endif; ?>

<div class="student-attendance-page">
<!-- Breadcrumb & Mode Switcher -->
<div class="row mb-5 align-items-center">
    <div class="col-md-6 mb-3 mb-md-0">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2 attendance-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2 attendance-breadcrumb-icon"></i> Attendance
        </div>
    </div>
    <div class="col-md-6">
        <div class="d-flex justify-content-md-end">
            <div class="btn-group p-1 bg-light rounded-pill shadow-sm attendance-mode-group">
                <button type="button" 
                        class="btn btn-sm rounded-pill px-4 py-2 border-0 js-btn-load-module attendance-mode-btn <?php echo $is_daily ? 'btn-primary shadow-sm' : 'btn-light'; ?>"
                        data-module="student_attendance.php?type=daily">
                    <i class="fas fa-calendar-day me-2"></i>Daily Scan
                </button>
                <button type="button" 
                        class="btn btn-sm rounded-pill px-4 py-2 border-0 js-btn-load-module attendance-mode-btn <?php echo !$is_daily ? 'btn-primary shadow-sm' : 'btn-light'; ?>"
                        data-module="student_attendance.php?type=subject">
                    <i class="fas fa-book-open me-2"></i>Subject Wise
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Stats Cards -->
<div class="row g-3 mb-4">
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['total_days'] ?? 0; ?></div>
                <div class="stat-label"><?php echo $is_daily ? 'Total Scans' : 'Total Classes'; ?></div>
            </div>
            <div class="icon-circle bg-light text-secondary">
                <i class="far fa-calendar-alt fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['present'] ?? 0; ?></div>
                <div class="stat-label">Present</div>
            </div>
            <div class="icon-circle bg-success bg-opacity-10 text-success">
                <i class="far fa-check-circle fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo ($stats['excused'] ?? 0) + ($stats['late'] ?? 0); ?></div>
                <div class="stat-label">Leave / Late</div>
            </div>
            <div class="icon-circle bg-warning bg-opacity-10 text-warning">
                <i class="far fa-times-circle fa-lg icon-rotate-45"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['absent'] ?? 0; ?></div>
                <div class="stat-label">Absent</div>
            </div>
            <div class="icon-circle bg-danger bg-opacity-10 text-danger">
                <i class="far fa-times-circle fa-lg"></i>
            </div>
        </div>
    </div>
</div>

<!-- Attendance Overview (Progress) -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card border rounded-4">
            <div class="card-body p-4">
                <h5 class="fw-bold mb-3">Attendance Overview</h5>
                <div class="progress attendance-progress">
                    <div class="progress-bar bg-success attendance-progress-bar" role="progressbar" data-progress="<?php echo $percentage; ?>" aria-valuenow="<?php echo $percentage; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                </div>
                <div class="mt-3 text-success small fw-bold">
                    <?php if($percentage >= 75): ?>
                        Your attendance is good. Keep it up!
                    <?php elseif($percentage >= 50): ?>
                        Your attendance is average. Try to improve.
                    <?php else: ?>
                        Your attendance is low. Please attend more classes.
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Attendance Details Table -->
<div class="row">
    <div class="col-12">
        <div class="card border rounded-4">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="fw-bold mb-0">Attendance Details</h5>
                    <div class="dropdown">
                        <button class="btn btn-light btn-sm dropdown-toggle border rounded-pill px-3" type="button" data-bs-toggle="dropdown">
                            <?php echo date('M Y'); ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end border-0 shadow-sm">
                            <li><a class="dropdown-item" href="javascript:void(0)">Last Month</a></li>
                            <li><a class="dropdown-item" href="javascript:void(0)">Last 3 Months</a></li>
                        </ul>
                    </div>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="bg-transparent">
                            <tr class="text-muted">
                                <th class="fw-normal border-0 ps-0 col-index">#</th>
                                <th class="fw-normal border-0 col-date">Date</th>
                                <th class="fw-normal border-0 col-record"><?php echo $is_daily ? 'Record Type' : 'Subject'; ?></th>
                                <th class="fw-normal border-0 text-end col-status">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($history)): ?>
                                <tr><td colspan="3" class="text-center py-4 text-muted">No attendance records found.</td></tr>
                            <?php else: ?>
                                <?php 
                                    $counter = 1;
                                    foreach($history as $rec): 
                                        $statusClass = 'bg-light text-secondary';
                                        $statusText = strtoupper($rec['status']);
                                        
                                        if($rec['status'] == 'present') {
                                            $statusClass = 'status-present';
                                        } elseif($rec['status'] == 'absent') {
                                            $statusClass = 'status-absent';
                                        } elseif($rec['status'] == 'late' || $rec['status'] == 'excused') {
                                            $statusClass = 'status-leave';
                                            $statusText = 'LEAVE';
                                        }
                                ?>
                                <tr>
                                    <td class="ps-0 fw-bold text-dark"><?php echo $counter++; ?></td>
                                    <td class="text-muted fw-bold"><?php echo date('D, M j, Y', strtotime($rec['date'])); ?></td>
                                    <td class="text-secondary fw-semibold">
                                        <?php if ($is_daily): ?>
                                            <span class="text-primary small d-block">Daily Check</span>
                                            <span class="text-muted x-small attendance-time-range"><i class="fas fa-clock me-1"></i> <?php echo !empty($rec['checkin_time']) ? date('h:i A', strtotime($rec['checkin_time'])) : '--'; ?> - <?php echo !empty($rec['checkout_time']) ? date('h:i A', strtotime($rec['checkout_time'])) : '--'; ?></span>
                                        <?php else: ?>
                                            <?php echo !empty($rec['subject_name']) ? htmlspecialchars($rec['subject_name']) : '<span class="text-muted small">General</span>'; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <span class="status-badge <?php echo $statusClass; ?>">
                                            <?php echo $statusText; ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($total_pages > 1): ?>
<!-- Simple Pagination Controls -->
<div class="d-flex justify-content-center mt-3">
    <nav aria-label="Attendance history pagination">
      <ul class="pagination pagination-sm">
        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
          <a class="page-link js-btn-load-module" href="#" data-module="student_attendance.php?type=<?php echo htmlspecialchars(urlencode($att_type), ENT_QUOTES, 'UTF-8'); // nosemgrep ?>&page=<?php echo (int)($page-1); // nosemgrep ?>">Previous</a>
        </li>
        <?php for($i = 1; $i <= $total_pages; $i++): ?>
             <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                <a class="page-link js-btn-load-module" href="#" data-module="student_attendance.php?type=<?php echo htmlspecialchars(urlencode($att_type), ENT_QUOTES, 'UTF-8'); // nosemgrep ?>&page=<?php echo (int)$i; // nosemgrep ?>"><?php echo (int)$i; // nosemgrep ?></a>
             </li>
        <?php endfor; ?>
        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
          <a class="page-link js-btn-load-module" href="#" data-module="student_attendance.php?type=<?php echo htmlspecialchars(urlencode($att_type), ENT_QUOTES, 'UTF-8'); // nosemgrep ?>&page=<?php echo (int)($page+1); // nosemgrep ?>">Next</a>
        </li>

      </ul>
    </nav>
</div>
<?php endif; ?>

<!-- Bottom Spacer -->
<div class="mb-5 pb-5"></div>

</div>

<script src="assets/js/student_attendance.js"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>

