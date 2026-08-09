<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// REQUIRE LOGIN & ADMIN ROLE
if (!isset($_SESSION['user_id'])) {
    if (isset($_GET['ajax'])) {
        echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5"><i class="fas fa-lock fa-4x mb-3 opacity-25"></i><h5>Session Expired</h5><p class="small">Please <a href="../auth/login.php">log in</a> again.</p></div>';
        exit();
    }
    header("Location: ../auth/login.php");
    exit();
}

// REQUIRE INSTITUTION APPROVAL FIRST — must run before checkPermission()
// because checkPermission() reads $GLOBALS['institution'] set by this call.
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];

// Role Check - Use dynamic permission system (requires $GLOBALS['institution'] to be set)
if (!checkPermission('performance')) {
    if (isset($_GET['ajax'])) {
        echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5"><i class="fas fa-ban fa-4x mb-3 opacity-25"></i><h5>Access Denied</h5><p class="small">You do not have permission to view performance data.</p></div>';
        exit();
    }
    header("Location: ../index.php"); 
    exit();
}

// Get student details (verify it belongs to this institution)
$student = null;
$student_id = 0;

if (isset($_GET['student_token'])) {
    $token = $_GET['student_token'];
    // Treat username as the secure token
    $stmt = $conn->prepare("SELECT * FROM students WHERE username = ? AND institution_id = ?");
    $stmt->bind_param("si", $token, $institution_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $student = $result->fetch_assoc();
    $stmt->close();
    
    if ($student) {
        $student_id = $student['id'];
    }
}

// Fallback: If no token provided or invalid, check if student_id is passed directly (useful for internal admins)
// but ensure it's validated against institution
if ($student_id == 0 && isset($_GET['student_id'])) {
    $sid = intval($_GET['student_id']);
    $stmt = $conn->prepare("SELECT * FROM students WHERE id = ? AND institution_id = ?");
    $stmt->bind_param("ii", $sid, $institution_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $student = $res->fetch_assoc();
    if ($student) {
        $student_id = $student['id'];
    }
}

if (!$student || $student_id <= 0) {
    if (isset($_GET['ajax'])) {
         echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5">
                <i class="fas fa-user-slash fa-4x mb-3 opacity-25"></i>
                <h5>Student Not Found</h5>
                <p class="small">The requested student could not be located.</p>
               </div>';
         exit;
    }
    echo '<div class="container py-5 text-center"><div class="alert alert-danger shadow-sm">Access Denied: Student not found or invalid token.</div></div>';
    exit;
}

// Get attendance statistics (Global Attendance)
$attendance_query = "SELECT 
    COUNT(*) as total_days,
    SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
    SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
    SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
    SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) as excused
    FROM global_attendance 
    WHERE student_id = ?";
$stmt = $conn->prepare($attendance_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$attendance_stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

$attendance_percentage = $attendance_stats['total_days'] > 0 
    ? round((($attendance_stats['present'] + $attendance_stats['late']) / $attendance_stats['total_days']) * 100, 1) 
    : 0;

// Get recent attendance (Global Attendance)
$recent_attendance = [];
$recent_query = "SELECT *, att_date as date FROM global_attendance WHERE student_id = ? ORDER BY att_date DESC LIMIT 30";
$stmt = $conn->prepare($recent_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_attendance[] = $row;
}
$stmt->close();


// Get performance statistics
$perf_query = "SELECT 
    COUNT(*) as total_exams,
    AVG(percentage) as avg_percentage,
    MAX(percentage) as max_percentage,
    MIN(percentage) as min_percentage
    FROM performance 
    WHERE student_id = ?";
$stmt = $conn->prepare($perf_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$perf_stats = $stmt->get_result()->fetch_assoc();
$stmt->close();
$avg = $perf_stats['avg_percentage'] ?? 0;


// Get subject-wise performance
$subject_perf = [];
$subj_query = "SELECT 
    s.subject_name,
    AVG(p.percentage) as avg_percentage,
    COUNT(*) as exam_count,
    MAX(p.percentage) as max_percentage,
    MIN(p.percentage) as min_percentage
    FROM performance p
    JOIN subjects s ON p.subject_id = s.id
    WHERE p.student_id = ?
    GROUP BY s.id, s.subject_name
    ORDER BY avg_percentage DESC";
$stmt = $conn->prepare($subj_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $subject_perf[] = $row;
}
$stmt->close();

// Get recent performance
$recent_performance = [];
$recent_perf_query = "SELECT p.*, s.subject_name 
                      FROM performance p
                      JOIN subjects s ON p.subject_id = s.id
                      WHERE p.student_id = ?
                      ORDER BY p.exam_date DESC, p.created_at DESC
                      LIMIT 10";
$stmt = $conn->prepare($recent_perf_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_performance[] = $row;
}
$stmt->close();

// Get Recent Homework
$homework_list = [];
$cls = $student['class_name'] ?? '';
if ($cls) {
    $hw_q = "SELECT h.*, s.subject_name FROM homework h 
                LEFT JOIN subjects s ON h.subject_id = s.id
                WHERE h.institution_id = ? AND h.class_name = ? 
                ORDER BY h.due_date DESC LIMIT 5";
    $stmt = $conn->prepare($hw_q);
    $stmt->bind_param("is", $institution_id, $cls);
    $stmt->execute();
    $h_res = $stmt->get_result();
    while ($row = $h_res->fetch_assoc()) $homework_list[] = $row;
    $stmt->close();
}

// Get Quizzes
$quizzes_list = []; 
$student_class = $student['class_name'] ?? '';
if ($student_class) {
    // ... existing quiz query ...
    $quiz_q = "SELECT q.*, s.subject_name 
               FROM quizzes q 
               LEFT JOIN subjects s ON q.subject_id = s.id
               WHERE q.institution_id = ? AND q.class_name = ?
               ORDER BY q.start_time DESC LIMIT 5";
    $stmt = $conn->prepare($quiz_q);
    $stmt->bind_param("is", $institution_id, $student_class);
    $stmt->execute();
    $q_res = $stmt->get_result();
    while ($row = $q_res->fetch_assoc()) $quizzes_list[] = $row;
    $stmt->close();
}

// ---------------------------------------------------------
// NEW: Advanced Analytics (Rank, Insights, Trend)
// ---------------------------------------------------------

// 1. Calculate Class Rank
$class_rank = '-';
$total_students_in_class = 0;
if ($student_class) {
    // Get average score for ALL students in this class
    $rank_q = "SELECT p.student_id, AVG(p.percentage) as agg_score 
               FROM performance p
               JOIN students s ON p.student_id = s.id
               WHERE s.class_name = ? AND s.institution_id = ? AND s.status = 'active'
               GROUP BY p.student_id
               ORDER BY agg_score DESC";
    $stmt = $conn->prepare($rank_q);
    $stmt->bind_param("si", $student_class, $institution_id);
    $stmt->execute();
    $r_res = $stmt->get_result();
    
    $rank_counter = 1;
    $found = false;
    $total_students_in_class = $r_res->num_rows;
    
    while ($row = $r_res->fetch_assoc()) {
        if ($row['student_id'] == $student_id) {
            $class_rank = $rank_counter;
            $found = true;
            break;
        }
        $rank_counter++;
    }
    $stmt->close();
    
    // If student has no performance data yet, handle gracefully
    if (!$found && $total_students_in_class > 0) {
        $class_rank = 'N/A';
    }
}

// 4. Financial Summary (Fees)
$fee_summary = [
    'total_billed' => 0,
    'total_paid' => 0,
    'balance' => 0,
    'status' => 'N/A'
];
$fee_query = "SELECT 
    SUM(total_amount) as total_billed,
    SUM(paid_amount) as total_paid,
    SUM(total_amount - paid_amount) as balance
    FROM fee_invoices 
    WHERE student_id = ? AND institution_id = ?";
$stmt = $conn->prepare($fee_query);
$stmt->bind_param("ii", $student_id, $institution_id);
$stmt->execute();
$f_res = $stmt->get_result()->fetch_assoc();
if ($f_res && $f_res['total_billed'] !== null) {
    $fee_summary['total_billed'] = $f_res['total_billed'];
    $fee_summary['total_paid'] = $f_res['total_paid'];
    $fee_summary['balance'] = $f_res['balance'];
    $fee_summary['status'] = ($f_res['balance'] <= 0) ? 'CLEAR' : 'PENDING';
}
$stmt->close();

// 5. Identify Strongest & Weakest Subjects
$strongest_subject = empty($subject_perf) ? null : $subject_perf[0];
$weakest_subject = empty($subject_perf) ? null : end($subject_perf);

// 6. Performance Trend Data (Chronological)
$trend_labels = [];

$trend_data = [];
$trend_names = []; // New array for tooltips
$trend_q = "SELECT percentage, exam_date, exam_name 
            FROM performance 
            WHERE student_id = ? 
            ORDER BY exam_date ASC LIMIT 20";
$stmt = $conn->prepare($trend_q);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$t_res = $stmt->get_result();
while ($row = $t_res->fetch_assoc()) {
    $trend_labels[] = date('M d', strtotime($row['exam_date'])); 
    $trend_data[] = $row['percentage'];
    $trend_names[] = $row['exam_name']; // Capture name
}
$stmt->close();

// Fetch Student Attachments from Registration Submission
$attachments = [];
$submission_id = 0;
if (!empty($student['email'])) {
    // Try to find the original registration submission by email
    $sub_stmt = $conn->prepare("SELECT s.id FROM reg_submissions s 
                              JOIN reg_submission_data d ON s.id = d.submission_id 
                              WHERE d.field_name = 'email' AND d.field_value = ? 
                              ORDER BY s.created_at DESC LIMIT 1");
    $sub_stmt->bind_param("s", $student['email']);
    $sub_stmt->execute();
    $sub_res = $sub_stmt->get_result();
    if ($sub_row = $sub_res->fetch_assoc()) {
        $submission_id = $sub_row['id'];
        
        // Fetch all fields that are files (attachments)
        $att_stmt = $conn->prepare("SELECT d.field_name, d.field_value, f.field_label 
                                   FROM reg_submission_data d 
                                   JOIN reg_form_fields f ON d.field_name = f.field_name 
                                   WHERE d.submission_id = ? AND f.field_type = 'file' AND d.field_value != ''");
        $att_stmt->bind_param("i", $submission_id);
        $att_stmt->execute();
        $att_res = $att_stmt->get_result();
        while ($att_row = $att_res->fetch_assoc()) {
            $attachments[] = $att_row;
        }
        $att_stmt->close();
    }
    $sub_stmt->close();
}

$isAjax = isset($_GET['ajax']);
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($student['name']); ?> - Performance Review</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<?php endif; ?>

    <style>
        /* Modern Premium Palette */
        :root {
            --primary: #2563eb;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #06b6d4;
            --slate-50: #f8fafc;
            --slate-100: #f1f5f9;
            --slate-200: #e2e8f0;
            --slate-700: #4a5568;
            --slate-800: #2a3042; /* Premium Deep Indigo replacing Black */
        }


        <?php if(!$isAjax): ?>
        body { background-color: #f8fafc !important; min-height: 100vh; font-family: 'Plus Jakarta Sans', sans-serif !important; }
        <?php endif; ?>
        
        .glass-panel {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
            border-radius: 20px;
            padding: 24px;
        }

        .profile-card {
            background: linear-gradient(135deg, #3d4094 0%, #2a3042 100%);
            border-radius: 24px;

            padding: 30px;
            color: white;
            position: relative;
            overflow: hidden;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }

        .profile-card::before {
            content: '';
            position: absolute;
            top: -50px;
            right: -50px;
            width: 200px;
            height: 200px;
            background: rgba(37, 99, 235, 0.15);
            border-radius: 50%;
            filter: blur(40px);
        }

        .avatar-lg {
            width: 80px;
            height: 80px;
            background: rgba(255, 255, 255, 0.1);
            border: 2px solid rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            backdrop-filter: blur(4px);
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .info-label {
            font-size: 0.65rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #94a3b8;
        }

        .info-value {
            font-size: 0.9rem;
            color: #f8fafc;
        }

        .stat-card {
            background: #ffffff;
            border-radius: 20px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            border: 1px solid #f1f5f9;
            height: 100%;
            position: relative;
        }

        .stat-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            margin-bottom: 16px;
        }

        .bg-primary-soft { background: #eff6ff; color: #2563eb; }
        .bg-success-soft { background: #ecfdf5; color: #10b981; }
        .bg-warning-soft { background: #fffbeb; color: #f59e0b; }
        .bg-danger-soft { background: #fef2f2; color: #ef4444; }
        .bg-info-soft { background: #ecfeff; color: #06b6d4; }
        
        .stat-value { font-size: 1.75rem; color: var(--slate-800); line-height: 1; }
        .stat-label { color: #64748b; font-size: 0.85rem; margin-top: 8px; }
        
        .custom-progress { height: 6px; border-radius: 10px; background-color: #f1f5f9; overflow: hidden; }
        .custom-progress-bar { height: 100%; border-radius: 10px; }
        
        .section-header {
            font-size: 1.1rem;
            color: var(--slate-800);
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
        }

        .text-dark { color: var(--slate-800) !important; }
        .text-indigo-dark { color: var(--slate-800) !important; }


        .subject-row {
            padding: 12px;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #f1f5f9;
        }

        .btn-modern {
            padding: 10px 24px;
            border-radius: 12px;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-modern-white {
            background: white;
            border: 1px solid #e2e8f0;
            color: #475569;
        }

        .btn-modern-white:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #1e293b;
        }

        .x-small { font-size: 0.7rem; }
        .transition-all { transition: all 0.2s ease-in-out; }
        .hover-bg-light:hover { background-color: #f1f5f9 !important; transform: translateY(-2px); }

    </style>

<?php if (!$isAjax): ?>
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

    <div class="container-fluid pt-4 px-4 pb-5">
        
        <!-- Navigation & Actions -->
        <div class="d-flex justify-content-between align-items-center mb-4 no-print flex-wrap gap-3">
            <a href="#" class="btn btn-modern btn-modern-white shadow-sm js-btn-load-module" data-module="students.php">
                <i class="fas fa-chevron-left"></i> Back to List
            </a>
            <div class="d-flex gap-2">
                <button type="button" id="btnExportPerfData" data-student-id="<?php echo (int)$student_id; ?>" class="btn btn-modern btn-primary text-white shadow-sm">
                    <i class="fas fa-file-export"></i> Export Performance Data
                </button>
            </div>

        </div>

        <!-- Premium Profile Card -->
        <div class="profile-card mb-5">
            <div class="row align-items-center">
                <div class="col-12 col-md-auto mb-4 mb-md-0 d-flex justify-content-center">
                    <div class="avatar-lg overflow-hidden">
                        <?php if (!empty($student['student_image']) && $student['student_image'] !== 'placeholder.png' && file_exists('../registration-portal/uploads/' . $student['student_image'])): ?>
                            <img src="api/view_attachment.php?file=<?php echo urlencode($student['student_image']); ?>" class="w-100 h-100" style="object-fit: cover;" alt="Student">
                        <?php else: ?>
                            <i class="fas fa-user"></i>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-12 col-md">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                        <div>
                            <h1 class="mb-1 text-white" style="font-size: 2.25rem; letter-spacing: -0.02em;">
                                <?php echo htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8'); ?>
                            </h1>
                            <div class="d-flex flex-wrap gap-3 align-items-center opacity-75">
                                <span><i class="fas fa-fingerprint me-1"></i> <?php echo htmlspecialchars($student['roll_no']); ?></span>
                                <span><i class="fas fa-id-badge me-1"></i> <?php echo htmlspecialchars($student['username']); ?></span>
                                <span><i class="fas fa-graduation-cap me-1"></i> <?php echo htmlspecialchars($student['class_name']); ?> (<?php echo htmlspecialchars($student['section']); ?>)</span>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <span class="badge bg-success px-3 py-2 rounded-pill">ACTIVE</span>
                        </div>
                    </div>

                    
                    <div class="mt-4 pt-4 border-top border-white border-opacity-10">
                        <div class="row g-4">
                            <div class="col-6 col-md-3">
                                <div class="info-item">
                                    <span class="info-label">Father's Name</span>
                                    <span class="info-value"><?php echo htmlspecialchars($student['father_name'] ?: 'N/A'); ?></span>
                                </div>
                            </div>
                            <div class="col-6 col-md-2">
                                <div class="info-item">
                                    <span class="info-label">Gender</span>
                                    <span class="info-value"><?php echo htmlspecialchars($student['gender'] ?: 'N/A'); ?></span>
                                </div>
                            </div>
                            <div class="col-6 col-md-2">
                                <div class="info-item">
                                    <span class="info-label">DOB</span>
                                    <span class="info-value"><?php echo $student['dob'] ? date('M d, Y', strtotime($student['dob'])) : 'N/A'; ?></span>
                                </div>
                            </div>
                            <div class="col-6 col-md-2">
                                <div class="info-item">
                                    <span class="info-label">CNIC / ID Card</span>
                                    <span class="info-value"><?php echo htmlspecialchars($student['cnic'] ?: 'N/A'); ?></span>
                                </div>
                            </div>
                            <div class="col-12 col-md-3">
                                <div class="info-item">
                                    <span class="info-label">Address</span>
                                    <span class="info-value text-truncate" title="<?php echo htmlspecialchars($student['address']); ?>">
                                        <?php echo htmlspecialchars($student['address'] ?: 'N/A'); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>



        <div class="row g-4 mb-5">
            <div class="col-6 col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-success-soft"><i class="fas fa-calendar-check"></i></div>
                    <div class="stat-value"><?php echo number_format($attendance_percentage, 1); ?>%</div>
                    <div class="stat-label">Agg. Attendance</div>
                    <div class="w-100 mt-3">
                        <div class="custom-progress">
                            <div class="custom-progress-bar bg-success" style="width: <?php echo $attendance_percentage; ?>%"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-primary-soft"><i class="fas fa-chart-line"></i></div>
                    <div class="stat-value"><?php echo number_format($avg, 1); ?>%</div>
                    <div class="stat-label">Academic Avg.</div>
                    <div class="small text-muted mt-2">Based on <?php echo $perf_stats['total_exams'] ?? 0; ?> exams</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-warning-soft"><i class="fas fa-medal"></i></div>
                    <div class="stat-value">#<?php echo $class_rank; ?></div>
                    <div class="stat-label">Class Rank</div>
                    <div class="small text-muted mt-2">Top <?php echo ($total_students_in_class > 0 && is_numeric($class_rank)) ? round(($class_rank / $total_students_in_class) * 100) : 0; ?>% of class</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-info-soft"><i class="fas fa-check-double"></i></div>
                    <div class="stat-value"><?php echo $attendance_stats['present'] ?? 0; ?></div>
                    <div class="stat-label">Present Days</div>
                    <div class="small text-muted mt-2">Out of <?php echo $attendance_stats['total_days'] ?? 0; ?> sessions</div>
                </div>
            </div>
        </div>



        <div class="row g-4">
            <!-- Data Visualizations -->
            <div class="col-md-8">
                <div class="glass-panel h-100">
                    <h5 class="mb-4 text-indigo-dark"><i class="fas fa-chart-bar me-2 text-primary"></i>Subject Performance</h5>
                    <div class="chart-container" style="height: 350px;">
                        <?php if (empty($subject_perf)): ?>
                            <div class="d-flex align-items-center justify-content-center h-100 flex-column text-muted">
                                <i class="fas fa-chart-bar fa-3x mb-3 opacity-25"></i>
                                <p>No exam data available yet.</p>
                            </div>
                        <?php else: ?>
                            <canvas id="performanceChart_v2"></canvas>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="glass-panel h-100">
                    <h5 class="mb-4 text-indigo-dark"><i class="fas fa-chart-pie me-2 text-primary"></i>Attendance Overview</h5>
                    <div class="chart-container" style="height: 250px;">
                            <?php if (($attendance_stats['total_days'] ?? 0) == 0): ?>
                            <div class="d-flex align-items-center justify-content-center h-100 flex-column text-muted">
                                <i class="fas fa-chart-pie fa-3x mb-3 opacity-25"></i>
                                <p>No attendance data yet.</p>
                            </div>
                        <?php else: ?>
                            <canvas id="attendanceChart_v2"></canvas>
                        <?php endif; ?>
                    </div>
                    <div class="mt-4 text-center">
                        <div class="row text-center g-2">
                            <div class="col-6">
                                <div class="p-2 border rounded bg-white shadow-sm">
                                    <div class="text-theme-success fs-5"><?php echo $attendance_stats['present'] ?? 0; ?></div>
                                    <div class="small text-secondary">Present</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-2 border rounded bg-white shadow-sm">
                                    <div class="text-theme-danger fs-5"><?php echo $attendance_stats['absent'] ?? 0; ?></div>
                                    <div class="small text-secondary">Absent</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


            <!-- Performance Trend (New) -->
            <div class="col-md-6">
                <div class="glass-panel h-100">
                    <div class="d-flex justify-content-between align-items-center mb-0">
                        <h5 class="mb-0 text-dark"><i class="fas fa-chart-line me-2 text-primary"></i>Performance Timeline</h5>
                    </div>
                    <?php if (empty($trend_data)): ?>
                        <p class="text-muted text-center py-4">No data to show trend.</p>
                    <?php else: ?>
                        <div class="chart-container mt-3" style="height: 300px;">
                            <canvas id="trendChart"></canvas>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-md-6">
                <div class="glass-panel h-100">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0 text-dark"><i class="fas fa-graduation-cap me-2 text-primary"></i>Academic Performance</h5>
                    </div>
                    
                    <!-- Insights Badges -->
                    <?php if ($strongest_subject): ?>
                    <div class="d-flex gap-2 mb-4">
                        <div class="flex-grow-1 p-2 bg-success bg-opacity-10 border border-success rounded">
                            <div class="small text-success text-uppercase" style="font-size: 0.65rem;">Strongest</div>
                            <div class="text-dark"><?php echo htmlspecialchars($strongest_subject['subject_name']); ?></div>
                            <div class="small text-muted"><?php echo number_format($strongest_subject['avg_percentage'], 1); ?>% Avg</div>
                        </div>
                        <?php if ($weakest_subject && $weakest_subject !== $strongest_subject): ?>
                        <div class="flex-grow-1 p-2 bg-danger bg-opacity-10 border border-danger rounded">
                            <div class="small text-danger text-uppercase" style="font-size: 0.65rem;">Needs Focus</div>
                            <div class="text-dark"><?php echo htmlspecialchars($weakest_subject['subject_name']); ?></div>
                            <div class="small text-muted"><?php echo number_format($weakest_subject['avg_percentage'], 1); ?>% Avg</div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <?php if (empty($subject_perf)): ?>
                        <p class="text-muted text-center py-4">No performance records found.</p>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3 mb-4">
                            <?php foreach (array_slice($subject_perf, 0, 3) as $subj): ?>
                                <div class="p-3 bg-white rounded-3 border">
                                    <div class="d-flex justify-content-between mb-1">
                                        <span class="text-dark"><?php echo htmlspecialchars($subj['subject_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span class="text-theme-primary"><?php echo number_format($subj['avg_percentage'], 1); ?>%</span>
                                    </div>
                                    <div class="custom-progress">
                                        <div class="custom-progress-bar" style="width: <?php echo $subj['avg_percentage']; ?>%"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="d-flex justify-content-between align-items-center mb-3 pt-3 border-top">
                        <h5 class="mb-0 text-dark"><i class="fas fa-file-signature me-2 text-primary"></i>Recent Exam Results</h5>
                    </div>
                    <?php if (empty($recent_performance)): ?>
                        <p class="text-muted text-center">No recent exams found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-borderless align-middle mb-0">
                                <thead class="text-secondary small border-bottom">
                                    <tr>
                                        <th>Exam</th>
                                        <th>Subject</th>
                                        <th class="text-end">Score</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (array_slice($recent_performance, 0, 5) as $res): ?>
                                        <tr style="border-bottom: 1px solid rgba(0,0,0,0.05);">
                                            <td class="py-2 text-dark small"><?php echo date('M d', strtotime($res['exam_date'])); ?></td>
                                            <td class="py-2 text-muted small"><?php echo htmlspecialchars($res['subject_name']); ?></td>
                                            <td class="py-2 text-end">
                                                <span class="badge <?php echo $res['percentage'] >= 50 ? 'bg-success' : 'bg-danger'; ?> bg-opacity-10 text-<?php echo $res['percentage'] >= 50 ? 'success' : 'danger'; ?> border-<?php echo $res['percentage'] >= 50 ? 'success' : 'danger'; ?> border">
                                                    <?php echo number_format($res['percentage'], 0); ?>%
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>
        <!-- Fees, Homework & Quizzes -->
        <div class="row g-4 mt-2 mb-5">
            <!-- Fee Status -->
            <div class="col-md-4">
                <div class="glass-panel h-100">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0 text-dark"><i class="fas fa-file-invoice-dollar me-2 text-primary"></i>Fee Status</h5>
                        <span class="badge <?php echo $fee_summary['status'] === 'CLEAR' ? 'bg-success' : 'bg-danger'; ?> bg-opacity-10 text-<?php echo $fee_summary['status'] === 'CLEAR' ? 'success' : 'danger'; ?> border-<?php echo $fee_summary['status'] === 'CLEAR' ? 'success' : 'danger'; ?> border">
                            <?php echo $fee_summary['status']; ?>
                        </span>
                    </div>
                    
                    <div class="d-flex flex-column gap-3">
                        <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded shadow-sm">
                            <span class="text-secondary small">Total Billed</span>
                            <span class="text-dark"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($fee_summary['total_billed'], 0); ?></span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded shadow-sm">
                            <span class="text-secondary small">Paid Amount</span>
                            <span class="text-success"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($fee_summary['total_paid'], 0); ?></span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center p-3 <?php echo $fee_summary['balance'] > 0 ? 'bg-danger bg-opacity-10' : 'bg-light'; ?> rounded shadow-sm">
                            <span class="text-secondary small">Outstanding</span>
                            <span class="<?php echo $fee_summary['balance'] > 0 ? 'text-danger' : 'text-dark'; ?>"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($fee_summary['balance'], 0); ?></span>

                        </div>
                        
                        <?php if($fee_summary['balance'] > 0): ?>
                        <div class="text-center mt-2">
                             <small class="text-muted"><i class="fas fa-info-circle me-1"></i> Late fees may apply if not paid by due date.</small>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Homework -->
            <div class="col-md-4">

                <div class="glass-panel h-100">
                    <h5 class="mb-3 text-dark"><i class="fas fa-book-open me-2 text-primary"></i>Due Homework</h5>
                    <?php if (empty($homework_list)): ?>
                        <p class="text-muted small">No homework due soon.</p>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($homework_list as $hw): ?>
                                <div class="p-2 bg-white border rounded">
                                    <div class="d-flex justify-content-between">
                                        <span class="text-dark small text-truncate"><?php echo htmlspecialchars($hw['title']); ?></span>
                                        <span class="badge bg-light text-dark border"><?php echo date('M d', strtotime($hw['due_date'])); ?></span>
                                    </div>
                                    <small class="text-secondary d-block text-truncate" style="max-width: 200px;"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Quizzes -->
            <div class="col-md-4">

                <div class="glass-panel h-100">
                    <h5 class="mb-3 text-dark"><i class="fas fa-clipboard-check me-2 text-primary"></i>Quizzes</h5>
                    <?php if (empty($quizzes_list)): ?>
                        <p class="text-muted small">No quizzes found.</p>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($quizzes_list as $quiz): 
                                $isExpired = strtotime($quiz['end_time']) < time();
                                $status = $isExpired ? 'Ended' : 'Upcoming';
                                $statusColor = $isExpired ? 'text-secondary' : 'text-success';
                            ?>
                                <div class="p-2 bg-white border rounded">
                                    <div class="d-flex justify-content-between">
                                        <span class="text-dark small text-truncate"><?php echo htmlspecialchars($quiz['title']); ?></span>
                                        <span class="badge bg-light <?php echo $statusColor; ?> border"><?php echo $status; ?></span>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-info"><?php echo htmlspecialchars($quiz['subject_name'] ?? 'General'); ?></small>
                                        <small class="text-secondary" style="font-size: 0.7rem;"><?php echo date('M d', strtotime($quiz['start_time'])); ?></small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>
        
        <!-- Student Attachments Section -->
        <?php if (!empty($attachments)): ?>
        <div class="row g-4 mt-2 mb-5">
            <div class="col-12">
                <div class="glass-panel">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h5 class="mb-0 text-dark"><i class="fas fa-paperclip me-2 text-primary"></i>Student Attachments</h5>
                        <?php if ($submission_id > 0): ?>
                        <a href="api/export_attachments.php?id=<?php echo $submission_id; ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                            <i class="fas fa-file-archive me-1"></i> Download All (ZIP)
                        </a>
                        <?php endif; ?>
                    </div>
                    
                    <div class="row g-3">
                        <?php foreach ($attachments as $att): 
                            $ext = strtolower(pathinfo($att['field_value'], PATHINFO_EXTENSION));
                            $icon = 'fa-file';
                            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) $icon = 'fa-file-image text-success';
                            elseif ($ext === 'pdf') $icon = 'fa-file-pdf text-danger';
                            elseif (in_array($ext, ['doc', 'docx'])) $icon = 'fa-file-word text-primary';
                        ?>
                        <div class="col-md-3">
                            <div class="p-3 bg-white border rounded shadow-sm d-flex align-items-center gap-3 hover-bg-light transition-all">
                                <div class="stat-icon bg-light mb-0" style="width: 40px; height: 40px; font-size: 1rem;">
                                    <i class="fas <?php echo $icon; ?>"></i>
                                </div>
                                <div class="overflow-hidden flex-grow-1">
                                    <div class="small fw-bold text-dark text-truncate" title="<?php echo htmlspecialchars($att['field_label']); ?>">
                                        <?php echo htmlspecialchars($att['field_label']); ?>
                                    </div>
                                    <div class="d-flex gap-2 mt-1">
                                        <a href="api/view_attachment.php?file=<?php echo urlencode($att['field_value']); ?>" target="_blank" class="text-primary x-small fw-bold text-decoration-none">View</a>
                                        <a href="api/view_attachment.php?file=<?php echo urlencode($att['field_value']); ?>" download class="text-secondary x-small fw-bold text-decoration-none border-start ps-2">Download</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Use bolder fonts for charts
        Chart.defaults.font.family = "'Inter', sans-serif";
        Chart.defaults.color = '#475569'; /* Slate 600 */


        window.exportIndividualCSV = function(studentId) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'performance_export.php';
            form.target = '_blank';

            const fields = {
                'format': 'csv',
                'student_id': studentId,
                'start_date': '2000-01-01',
                'end_date': '<?php echo date('Y-12-31'); ?>',
                'csrf_token': '<?php echo $_SESSION['csrf_token'] ?? ""; ?>'
            };

            for (const name in fields) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = fields[name];
                form.appendChild(input);
            }

            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
            
            if (typeof showToast === 'function') {
                showToast('Individual performance data exported.', 'success');
            }
        };



        <?php if (($attendance_stats['total_days'] ?? 0) > 0): ?>
        // Attendance Chart
        try {
            var attCtx = document.getElementById('attendanceChart_v2');
            if(attCtx) {
                attCtx = attCtx.getContext('2d');
                new Chart(attCtx, {
                    type: 'doughnut',
                    data: {
                        labels: ['Present', 'Absent', 'Late', 'Excused'],
                        datasets: [{
                            data: [
                                <?php echo $attendance_stats['present'] ?? 0; ?>, 
                                <?php echo $attendance_stats['absent'] ?? 0; ?>,
                                <?php echo $attendance_stats['late'] ?? 0; ?>,
                                <?php echo $attendance_stats['excused'] ?? 0; ?>
                            ],
                            backgroundColor: [
                                '#10B981', // Emerald 500
                                '#EF4444', // Red 500
                                '#F59E0B', // Amber 500
                                '#3B82F6'  // Blue 500
                            ],
                            borderWidth: 2,
                            borderColor: '#ffffff',
                            hoverOffset: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { padding: 20, usePointStyle: true, font: { weight: 'bold' } }
                            }
                        }
                    }
                });
            }
        } catch(e) { console.error("Attendance Chart Error:", e); }
        <?php endif; ?>

        <?php if (!empty($subject_perf)): ?>
        // Performance Chart
        try {
            var perfStatsCtx = document.getElementById('performanceChart_v2');
            if(perfStatsCtx) {
                    perfStatsCtx = perfStatsCtx.getContext('2d');
                    new Chart(perfStatsCtx, {
                    type: 'bar',
                    data: {
                        <?php
                        $sliced_perf = array_slice($subject_perf, 0, 8);
                        $chart_labels = array_map(function($s) { return $s['subject_name']; }, $sliced_perf);
                        $chart_data = array_map(function($s) { return $s['avg_percentage']; }, $sliced_perf);
                        ?>
                        labels: <?php echo json_encode($chart_labels); ?>,
                        datasets: [{
                            label: 'Average Score (%)',
                            data: <?php echo json_encode($chart_data); ?>,
                            backgroundColor: 'rgba(59, 130, 246, 0.8)', // Primary Blue
                            borderRadius: 6,
                            barThickness: 25
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                max: 100,
                                grid: { borderDash: [2, 2], drawBorder: false }
                            },
                            x: {
                                grid: { display: false }
                            }
                        },
                        plugins: {
                            legend: { display: false }
                        }
                    }
                });
            }
        } catch(e) { console.error("Performance Chart Error:", e); }
        <?php endif; ?>
        // Trend Chart
        <?php if (!empty($trend_data)): ?>
        try {
            var trendCtx = document.getElementById('trendChart');
            if(trendCtx) {
                trendCtx = trendCtx.getContext('2d');
                
                // Create gradient
                var gradient = trendCtx.createLinearGradient(0, 0, 0, 400);
                gradient.addColorStop(0, 'rgba(59, 130, 246, 0.4)');
                gradient.addColorStop(1, 'rgba(59, 130, 246, 0.0)');

                new Chart(trendCtx, {
                    type: 'line',
                    data: {
                        labels: <?php echo json_encode($trend_labels); ?>,
                        datasets: [{
                            label: 'Exam Score (%)',
                            data: <?php echo json_encode($trend_data); ?>,
                            borderColor: '#3b82f6',
                            backgroundColor: gradient,
                            borderWidth: 3,
                            fill: true,
                            tension: 0.4,
                            pointBackgroundColor: '#ffffff',
                            pointBorderColor: '#3b82f6',
                            pointBorderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                max: 100,
                                grid: { borderDash: [2, 2], color: '#f1f5f9' }
                            },
                            x: {
                                grid: { display: false }
                            }
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: '#1e293b',
                                padding: 12,
                                titleFont: { size: 13, weight: 'bold' },
                                bodyFont: { size: 13 },
                                callbacks: {
                                    title: function(context) {
                                        // Retrieve the exam name using the data index
                                        var names = <?php echo json_encode($trend_names); ?>;
                                        var index = context[0].dataIndex;
                                        return names[index] || context[0].label;
                                    },
                                    label: function(context) {
                                        return 'Score: ' + context.parsed.y + '%';
                                    }
                                }
                            }
                        }
                    }
                });
            }
        document.getElementById('btnExportPerfData')?.addEventListener('click', function() {
            const sid = this.dataset.studentId;
            if (sid && typeof exportIndividualCSV === 'function') exportIndividualCSV(sid);
        });

        document.addEventListener('click', function(e) {
            const modBtn = e.target.closest('.js-btn-load-module[data-module]');
            if (modBtn) {
                e.preventDefault();
                const modUrl = modBtn.dataset.module;
                if (modUrl && typeof loadModule === 'function') loadModule(modUrl, null);
            }
        });
        <?php endif; ?>
    </script>
<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
