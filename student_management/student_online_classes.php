<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/student_security_helpers.php');

$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$institution_id = $_SESSION['institution_id'];
$isAjax = isset($_GET['ajax']);

// Get Student Metadata
$stmt = $conn->prepare("SELECT class_name, section, session_id, department_id, technology_id FROM students WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

$class_name = $student['class_name'];
$section = $student['section'];
$student_session_id = $student['session_id'];
$student_dept_id = $student['department_id'];
$student_tech_id = $student['technology_id'];

// Fetch Online Classes
$sql = "SELECT oc.*, s.subject_name, u.name as teacher_name
        FROM online_classes oc
        LEFT JOIN subjects s ON oc.subject_id = s.id
        LEFT JOIN users u ON oc.created_by = u.id
        WHERE oc.institution_id = ?
        AND (oc.class_name = ? OR oc.class_name = 'All')
        AND (oc.section = ? OR oc.section IS NULL OR oc.section = '')
        AND (oc.department_id = ? OR oc.department_id IS NULL)
        AND (oc.technology_id = ? OR oc.technology_id IS NULL)
        AND (oc.session_id = ? OR oc.session_id IS NULL)
        ORDER BY oc.class_date ASC, oc.start_time ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("issiii", $institution_id, $class_name, $section, $student_dept_id, $student_tech_id, $student_session_id);
$stmt->execute();
$classes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Calculate Stats
$stats = [
    'total' => count($classes),
    'live' => 0,
    'upcoming' => 0,
    'completed' => 0
];

foreach ($classes as $oc) {
    $start_ts = strtotime($oc['class_date'] . ' ' . $oc['start_time']);
    $end_ts = $start_ts + ($oc['duration_minutes'] * 60);
    $now = time();
    
    $is_live = ($now >= ($start_ts - 600) && $now <= $end_ts);
    $is_past = ($now > $end_ts);
    $is_upcoming = ($now < ($start_ts - 600));
    
    if ($is_live) $stats['live']++;
    elseif ($is_upcoming) $stats['upcoming']++;
    else $stats['completed']++;
}
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Online Classes</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Signika Font -->
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<style>
    body {
        font-family: 'Signika', sans-serif !important;
        background-color: #f5f7ff;
    }
<?php else: ?>
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
    .text-poppins { font-family: 'Signika', sans-serif !important; }
<?php endif; ?>

    .text-poppins { font-family: 'Signika', sans-serif !important; }
    
    /* Stats Cards */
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
        font-size: 1.75rem; 
        font-weight: 600; 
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
    
    @media (max-width: 768px) {
        .stat-card { padding: 16px 14px; }
        .stat-number { font-size: 1.5rem; }
        .icon-circle { width: 36px; height: 36px; }
    }
    
    /* Table Styling */
    .custom-table-card { 
        background: #fff;
        border-radius: 12px; 
        border: 1px solid #e5e7eb; 
        overflow: hidden; 
    }
    .table-responsive {
        overflow-x: visible !important;
    }
    .table {
        table-layout: fixed;
        width: 100%;
        margin-bottom: 0;
    }
    .table thead th {
        font-weight: 400;
        color: #9ca3af;
        background-color: #fff;
        border-bottom: 1px solid #f3f4f6 !important;
        padding: 12px 16px;
        text-transform: none;
        font-size: 0.875rem;
        vertical-align: middle;
    }
    .table tbody td {
        padding: 16px;
        color: #4a5568;
        font-size: 0.875rem;
        border-bottom: 1px solid #f3f4f6;
        vertical-align: middle;
    }
    .table tr:last-child td { border-bottom: none; }
    
    /* Column Widths */
    .table th:nth-child(1) { width: 35%; } /* Class / Title */
    .table th:nth-child(2) { width: 25%; } /* Details */
    .table th:nth-child(3) { width: 25%; } /* Status */
    .table th:nth-child(4) { width: 15%; text-align: right; } /* Action */

    .status-badge {
        display: inline-block;
        padding: 5px 10px;
        border-radius: 6px;
        font-size: 0.65rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        border: none;
        white-space: nowrap; 
    }
    
    @media (max-width: 576px) {
        .table th:nth-child(2), 
        .table td:nth-child(2) {
            display: none; 
        }
        .table th:nth-child(1) { width: 45% !important; }
        .table th:nth-child(3) { width: 35% !important; }
        .table th:nth-child(4) { width: 20% !important; }
        .table th, .table td {
            padding: 12px 6px !important;
        }
    }

    .status-live { background: #dcfce7; color: #166534; animation: blink 2s infinite; font-weight: bold; }
    @keyframes blink { 0% { opacity: 1; } 50% { opacity: 0.6; } 100% { opacity: 1; } }
    .status-upcoming { background: #dbeafe; color: #2563eb; }
    .status-ended { background: #f3f4f6; color: #6b7280; }

    .action-wrapper {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 12px;
    }
    .action-btn { 
        color: #64748b; 
        font-size: 1.1rem; 
        transition: color 0.2s; 
        cursor: pointer;
        padding: 4px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .action-btn:hover { color: #3b82f6; }

    .modal-content { border-radius: 16px; border: none; }
    .btn-primary { background-color: #3b82f6; border-color: #3b82f6; }
    </style>

<?php if (!$isAjax): ?>
</head>
<body style="background-color: #f5f7ff; font-family: 'Signika', sans-serif;">
    <div class="container-fluid p-4">
<?php else: ?>
    <div class="row">
        <div class="col-12">
<?php endif; ?>

<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Online Classes
        </div>
    </div>
</div>

<!-- Stats Cards -->
<div class="row g-3 mb-4">
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Total Scheduled</div>
            </div>
            <div class="icon-circle bg-primary bg-opacity-10 text-primary">
                <i class="fas fa-list-ul fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['live']; ?></div>
                <div class="stat-label">Live Now</div>
            </div>
            <div class="icon-circle bg-warning bg-opacity-10 text-warning">
                <i class="fas fa-broadcast-tower fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['upcoming']; ?></div>
                <div class="stat-label">Upcoming</div>
            </div>
            <div class="icon-circle bg-success bg-opacity-10 text-success">
                <i class="fas fa-calendar-alt fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['completed']; ?></div>
                <div class="stat-label">Completed</div>
            </div>
            <div class="icon-circle bg-danger bg-opacity-10 text-danger">
                <i class="fas fa-check-circle fa-lg"></i>
            </div>
        </div>
    </div>
</div>

<!-- Table -->
<div class="row">
    <div class="col-12">
        <div class="custom-table-card bg-white">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Class / Title</th>
                            <th>Details</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($classes)): ?>
                            <tr><td colspan="4" class="text-center py-5 text-muted">No online classes scheduled for you.</td></tr>
                        <?php else: ?>
                            <?php foreach ($classes as $oc): 
                                $start_ts = strtotime($oc['class_date'] . ' ' . $oc['start_time']);
                                $end_ts = $start_ts + ($oc['duration_minutes'] * 60);
                                $now = time();
                                
                                $is_live = ($now >= ($start_ts - 600) && $now <= $end_ts);
                                $is_past = ($now > $end_ts);
                                $is_upcoming = ($now < ($start_ts - 600));

                                $statusClass = 'status-ended';
                                $statusLabel = 'Ended';
                                
                                if ($is_live) {
                                    $statusClass = 'status-live';
                                    $statusLabel = 'Live Now';
                                } elseif ($is_upcoming) {
                                    $statusClass = 'status-upcoming';
                                    $statusLabel = 'Upcoming';
                                }

                                $safeData = htmlspecialchars(json_encode($oc), ENT_QUOTES, 'UTF-8');
                            ?>
                             <tr>
                                <td class="fw-bold text-dark">
                                    <div style="font-size: 0.9rem;" class="text-truncate"><?php echo htmlspecialchars($oc['title']); ?></div>
                                    <div class="text-muted small fw-normal" style="font-size: 0.75rem;">Date: <?php echo date('M d, Y', $start_ts); ?></div>
                                </td>
                                <td>
                                    <div class="text-dark fw-bold" style="font-size: 0.85rem;"><?php echo htmlspecialchars($oc['subject_name'] ?? 'General Session'); ?></div>
                                    <div class="text-muted small fw-normal" style="font-size: 0.75rem;"><i class="fas fa-user-tie me-1"></i> <?php echo htmlspecialchars($oc['teacher_name'] ?? 'Instructor'); ?></div>
                                </td>
                                <td><span class="status-badge <?php echo $statusClass; ?>"><?php echo $statusLabel; ?></span></td>
                                <td class="text-end">
                                    <div class="action-wrapper">
                                        <?php if ($is_live): ?>
                                            <a href="<?php echo htmlspecialchars($oc['meeting_url']); ?>" target="_blank" class="action-btn text-primary" title="Join Class"><i class="fas fa-sign-in-alt"></i></a>
                                        <?php endif; ?>
                                        <i class="far fa-eye action-btn js-btn-view-oc" data-oc="<?php echo $safeData; ?>" title="View Details"></i>
                                    </div>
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

<!-- VIEW DETAILS MODAL -->
<div class="modal fade" id="viewClassModal" tabindex="-1">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold" style="font-size: 1.25rem;">Class Information</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="card border border-light shadow-sm rounded-4 p-4">
                    
                    <!-- Title Section -->
                    <div class="mb-4">
                        <label class="text-muted small fw-bold text-uppercase mb-1" style="font-size: 0.75rem; letter-spacing: 0.5px;">Topic</label>
                        <h4 class="fw-bold text-dark mb-0" id="viewTitle" style="font-size: 1.3rem;">Class Title</h4>
                    </div>

                    <!-- Meta Rows -->
                    <div class="row g-3 mb-4">
                        <div class="col-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1" style="font-size: 0.75rem; letter-spacing: 0.5px;">Schedule</label>
                            <div class="text-dark small">
                                <i class="far fa-calendar-alt me-1 text-secondary"></i>
                                <span class="fw-bold" id="viewDate">Dec 12, 2025</span>
                            </div>
                            <div class="text-dark small mt-1">
                                <i class="far fa-clock me-1 text-secondary"></i>
                                <span class="fw-bold" id="viewTime">10:00 AM</span>
                            </div>
                        </div>
                        <div class="col-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1" style="font-size: 0.75rem; letter-spacing: 0.5px;">Duration</label>
                            <div class="text-dark small">
                                <i class="fas fa-hourglass-half me-1 text-secondary"></i>
                                <span class="fw-bold" id="viewDuration">60 Minutes</span>
                            </div>
                            <div class="text-dark small mt-1">
                                <span class="badge text-uppercase border" id="viewPlatform">Zoom</span>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1" style="font-size: 0.75rem; letter-spacing: 0.5px;">Instructor</label>
                            <div class="text-dark small fw-bold" id="viewInstructor">Teacher</div>
                        </div>
                        <div class="col-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1" style="font-size: 0.75rem; letter-spacing: 0.5px;">Meeting ID</label>
                            <div class="text-dark small fw-bold" id="viewMeetingID">-</div>
                        </div>
                    </div>

                    <!-- Description -->
                    <div class="mb-4">
                        <label class="text-muted small fw-bold text-uppercase mb-2" style="font-size: 0.75rem; letter-spacing: 0.5px;">Description / Instructions</label>
                        <div class="bg-light rounded-3 p-3 border border-light text-secondary small" id="viewDescription" style="min-height: 60px;">
                            No description provided.
                        </div>
                    </div>

                    <!-- Join Button -->
                    <div id="joinButtonContainer" class="d-none">
                        <a href="" id="viewJoinBtn" target="_blank" class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm">
                            <i class="fas fa-sign-in-alt me-2"></i> Join Class Now
                        </a>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function viewOnlineClass(data) {
        document.getElementById('viewTitle').innerText = data.title;
        document.getElementById('viewDate').innerText = data.class_date;
        document.getElementById('viewTime').innerText = formatTime(data.start_time);
        document.getElementById('viewDuration').innerText = data.duration_minutes + ' Minutes';
        document.getElementById('viewPlatform').innerText = data.platform.toUpperCase();
        document.getElementById('viewInstructor').innerText = data.teacher_name || 'Instructor';
        document.getElementById('viewMeetingID').innerText = data.meeting_id || '-';
        document.getElementById('viewDescription').innerText = data.description || 'No description provided.';
        
        // Format Platform Badge
        const platformBadge = document.getElementById('viewPlatform');
        platformBadge.className = 'badge text-uppercase border ';
        if (data.platform === 'zoom') {
            platformBadge.classList.add('bg-primary', 'bg-opacity-10', 'text-primary', 'border-primary');
        } else if (data.platform === 'gmeet') {
            platformBadge.classList.add('bg-success', 'bg-opacity-10', 'text-success', 'border-success');
        } else {
            platformBadge.classList.add('bg-secondary', 'bg-opacity-10', 'text-secondary', 'border-secondary');
        }

        // Live Join Button Check
        const start_ts = new Date(data.class_date + ' ' + data.start_time).getTime();
        const end_ts = start_ts + (data.duration_minutes * 60 * 1000);
        const now = new Date().getTime();
        
        const is_live = (now >= (start_ts - 600000) && now <= end_ts);
        const joinContainer = document.getElementById('joinButtonContainer');
        const joinBtn = document.getElementById('viewJoinBtn');

        if (is_live && data.meeting_url) {
            joinContainer.classList.remove('d-none');
            joinBtn.href = data.meeting_url;
        } else {
            joinContainer.classList.add('d-none');
        }

        new bootstrap.Modal(document.getElementById('viewClassModal')).show();
    }

    function formatTime(timeStr) {
        if (!timeStr) return '';
        const parts = timeStr.split(':');
        let hours = parseInt(parts[0]);
        const minutes = parts[1];
        const ampm = hours >= 12 ? 'PM' : 'AM';
        hours = hours % 12;
        hours = hours ? hours : 12; // 0 should be 12
        return hours + ':' + minutes + ' ' + ampm;
    }

    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.js-btn-view-oc[data-oc]');
        if (btn) {
            try {
                const data = JSON.parse(btn.dataset.oc);
                if (typeof viewOnlineClass === 'function') viewOnlineClass(data);
            } catch(err) {}
        }
    });
</script>

<?php if (!$isAjax): ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php else: ?>
    </div>
</div>
<?php endif; ?>
