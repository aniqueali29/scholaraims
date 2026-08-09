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
<?php endif; ?>

<!-- Import Signika Font -->
<link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    body { font-family: 'Signika', sans-serif !important; }
</style>

<!-- Breadcrumb & Mode Switcher -->
<div class="row mb-5 align-items-center">
    <div class="col-md-6 mb-3 mb-md-0">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Attendance
        </div>
    </div>
    <div class="col-md-6">
        <div class="d-flex justify-content-md-end">
            <div class="btn-group p-1 bg-light rounded-pill shadow-sm" style="border: 1px solid #e2e8f0;">
                <button type="button" 
                        class="btn btn-sm rounded-pill px-4 py-2 border-0 js-btn-load-module <?php echo $is_daily ? 'btn-primary shadow-sm' : 'btn-light'; ?>"
                        data-module="student_attendance.php?type=daily"
                        style="<?php echo $is_daily ? 'background: #4482F6 !important; color: white !important;' : 'background: transparent; color: #64748b !important;'; ?>">
                    <i class="fas fa-calendar-day me-2"></i>Daily Scan
                </button>
                <button type="button" 
                        class="btn btn-sm rounded-pill px-4 py-2 border-0 js-btn-load-module <?php echo !$is_daily ? 'btn-primary shadow-sm' : 'btn-light'; ?>"
                        data-module="student_attendance.php?type=subject"
                        style="<?php echo !$is_daily ? 'background: #4482F6 !important; color: white !important;' : 'background: transparent; color: #64748b !important;'; ?>">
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
                <i class="far fa-times-circle fa-lg" style="transform: rotate(45deg)"></i>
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
                <div class="progress" style="height: 10px; border-radius: 10px; background-color: #f3f4f6;">
                    <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $percentage; ?>%; border-radius: 10px;" aria-valuenow="<?php echo $percentage; ?>" aria-valuemin="0" aria-valuemax="100"></div>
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
                                <th class="fw-normal border-0 ps-0" style="font-size: 0.875rem; width: 8%;">#</th>
                                <th class="fw-normal border-0" style="font-size: 0.875rem; width: 35%;">Date</th>
                                <th class="fw-normal border-0" style="font-size: 0.875rem; width: 35%;"><?php echo $is_daily ? 'Record Type' : 'Subject'; ?></th>
                                <th class="fw-normal border-0 text-end" style="font-size: 0.875rem; width: 22%;">Status</th>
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
                                            <span class="text-muted x-small" style="font-size: 0.75rem;"><i class="fas fa-clock me-1"></i> <?php echo !empty($rec['checkin_time']) ? date('h:i A', strtotime($rec['checkin_time'])) : '--'; ?> - <?php echo !empty($rec['checkout_time']) ? date('h:i A', strtotime($rec['checkout_time'])) : '--'; ?></span>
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

<style>
    /* Stats Cards - Clean and professional design */
    .stat-card {
        background: #fff;
        border-radius: 12px;
        border: 1px solid #e5e7eb;
        padding: 20px 18px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        min-height: 100px;
    }
    .stat-number { 
        font-size: 2rem; 
        font-weight: 400; 
        color: #1f2937; 
        margin-bottom: 2px; 
        line-height: 1;
    }
    .stat-label { 
        color: #6b7280; 
        font-size: 0.813rem; 
        font-weight: 500; 
        line-height: 1.3;
    }
    .icon-circle { 
        width: 40px; 
        height: 40px; 
        border-radius: 50%; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        flex-shrink: 0;
    }
    
    .card { border-radius: 12px; }
    
    /* Table styling to match second image */
    .table-responsive {
        overflow-x: visible !important;
    }
    .table {
        table-layout: fixed;
        width: 100%;
    }
    .table thead th { 
        font-weight: 400; 
        font-size: 0.875rem; 
        color: #9ca3af;
        padding: 12px 8px;
        border-bottom: 1px solid #f3f4f6;
    }
    .table thead th:first-child {
        width: 8% !important;
        padding-left: 0;
    }
    .table thead th:nth-child(2) {
        width: 35% !important;
    }
    .table thead th:nth-child(3) {
        width: 35% !important;
    }
    .table thead th:last-child {
        width: 22% !important;
        text-align: right;
        padding-right: 0;
    }
    .table tbody td { 
        padding: 16px 8px; 
        border-bottom: 1px solid #f3f4f6;
        font-size: 0.875rem;
    }
    .table tbody td:first-child {
        padding-left: 0;
        font-weight: 400;
        color: #1f2937;
    }
    .table tbody td:nth-child(2) {
        color: #6b7280;
    }
    .table tbody td:nth-child(3) {
        color: #4b5563;
    }
    .table tbody td:last-child {
        text-align: right;
        padding-right: 0;
    }
    .table tr:last-child td { border-bottom: none; }
    
    /* Status badges matching second image */
    .status-badge {
        display: inline-block;
        padding: 6px 16px;
        border-radius: 6px;
        font-size: 0.7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }
    .status-present {
        background-color: #d1fae5;
        color: #065f46;
    }
    .status-absent {
        background-color: #fee2e2;
        color: #991b1b;
    }
    .status-leave {
        background-color: #fef3c7;
        color: #92400e;
    }
</style>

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

<script>
(function() {
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.js-btn-load-module[data-module]');
        if (btn) {
            e.preventDefault();
            const modUrl = btn.dataset.module;
            if (modUrl && typeof loadModule === 'function') loadModule(modUrl, null);
        }
    });
})();
</script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>

