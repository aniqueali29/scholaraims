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
    <link rel="stylesheet" href="assets/css/student_online_classes.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_online_classes.css') ? filemtime(__DIR__ . '/assets/css/student_online_classes.css') : time(); ?>">
<?php endif; ?>

<?php if (!$isAjax): ?>
</head>
<body class="online-classes-standalone">
    <div class="container-fluid p-4 student-online-classes-page">
<?php else: ?>
    <div class="row student-online-classes-page">
        <div class="col-12">
<?php endif; ?>

<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2 online-class-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2 online-class-breadcrumb-icon"></i> Online Classes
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
                                    <div class="text-truncate online-class-title"><?php echo htmlspecialchars($oc['title']); ?></div>
                                    <div class="text-muted small fw-normal online-class-date">Date: <?php echo date('M d, Y', $start_ts); ?></div>
                                </td>
                                <td>
                                    <div class="text-dark fw-bold online-class-subject"><?php echo htmlspecialchars($oc['subject_name'] ?? 'General Session'); ?></div>
                                    <div class="text-muted small fw-normal online-class-teacher"><i class="fas fa-user-tie me-1"></i> <?php echo htmlspecialchars($oc['teacher_name'] ?? 'Instructor'); ?></div>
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
                <h5 class="modal-title fw-bold online-class-modal-title">Class Information</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="card border border-light shadow-sm rounded-4 p-4">
                    
                    <!-- Title Section -->
                    <div class="mb-4">
                        <label class="text-muted small fw-bold text-uppercase mb-1 online-class-meta-label">Topic</label>
                        <h4 class="fw-bold text-dark mb-0 online-class-view-title" id="viewTitle">Class Title</h4>
                    </div>

                    <!-- Meta Rows -->
                    <div class="row g-3 mb-4">
                        <div class="col-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1 online-class-meta-label">Schedule</label>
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
                            <label class="text-muted small fw-bold text-uppercase mb-1 online-class-meta-label">Duration</label>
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
                            <label class="text-muted small fw-bold text-uppercase mb-1 online-class-meta-label">Instructor</label>
                            <div class="text-dark small fw-bold" id="viewInstructor">Teacher</div>
                        </div>
                        <div class="col-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1 online-class-meta-label">Meeting ID</label>
                            <div class="text-dark small fw-bold" id="viewMeetingID">-</div>
                        </div>
                    </div>

                    <!-- Description -->
                    <div class="mb-4">
                        <label class="text-muted small fw-bold text-uppercase mb-2 online-class-meta-label">Description / Instructions</label>
                        <div class="bg-light rounded-3 p-3 border border-light text-secondary small online-class-description" id="viewDescription">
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

<script src="assets/js/student_online_classes.js"></script>

<?php if (!$isAjax): ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php else: ?>
    </div>
</div>
<?php endif; ?>
