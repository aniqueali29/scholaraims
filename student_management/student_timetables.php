<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// 1. Authorization
if (!isset($_SESSION['user_id'])) {
    die("Access Denied");
}

$institution = checkInstitutionApproval($conn)['institution'];
$institution_id = $institution['id'];
$active_session_id = $institution['active_session_id'];

require_once('../includes/student_security_helpers.php');

// 2. Identify Student & Class
$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    error_log("Access denied to student_timetables.php: Missing student_id. User ID: " . ($_SESSION['user_id'] ?? 'unknown'));
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$stmt = $conn->prepare("SELECT id, class_name, section, department_id, technology_id FROM students WHERE id = ? AND institution_id = ?");
$stmt->bind_param("ii", $student_id, $institution_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) {
    die('<div class="alert alert-danger">Student record not found.</div>');
}
$student_data = $res->fetch_assoc();
$my_class = $student_data['class_name'];
$my_section = $student_data['section'] ?? '';
$my_dept = $student_data['department_id'] ?? 0;
$my_tech = $student_data['technology_id'] ?? 0;

// 3. Fetch Timetable Data
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$timetable = [];
foreach ($days as $d) $timetable[$d] = [];

$sql = "SELECT t.*, s.subject_name, u.name as teacher_name 
        FROM timetables t
        LEFT JOIN subjects s ON t.subject_id = s.id 
        LEFT JOIN users u ON t.staff_id = u.id 
        WHERE t.institution_id = ? AND (t.session_id = ? OR t.session_id = 0) AND t.class_name = ? 
        AND (t.section = ? OR t.section = '0' OR t.section = '' OR t.section IS NULL)
        AND (t.department_id = ? OR t.department_id IS NULL OR t.department_id = 0)
        AND (t.technology_id = ? OR t.technology_id IS NULL OR t.technology_id = 0)
        ORDER BY t.start_time ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("iissii", $institution_id, $active_session_id, $my_class, $my_section, $my_dept, $my_tech);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $day = ucfirst(strtolower($row['day_of_week']));
    if (in_array($day, $days)) {
        $timetable[$day][] = $row;
    }
}

// Calculate classes remaining today
$current_day = date('l');
$total_today = count($timetable[$current_day]);
?>

<div class="timetable-wrapper mb-4">
    <!-- Sophisticated Header -->
    <div class="tt-header">
        <div class="tt-header-flex">
            <div class="tt-title-group">
                <h2>Weekly Timetable</h2>
                <div class="tt-subtitle">
                    Class: <?php echo htmlspecialchars($my_class); ?> • 
                    Academic Session <?php echo date('Y'); ?>-<?php echo date('Y')+1; ?>
                </div>
            </div>
            <div class="tt-header-stats">
                <div class="stat-badge">
                    <i class="ti-calendar me-1"></i> Today: <?php echo date('D, M d'); ?>
                </div>
                <div class="stat-badge">
                    <i class="ti-timer me-1"></i> <?php echo $total_today; ?> Classes Today
                </div>
            </div>
        </div>
    </div>

    <!-- Professional Grid -->
    <div class="tt-grid">
        <?php foreach ($days as $day_name): 
            $is_today = ($day_name === $current_day);
            $day_class = $is_today ? 'is-today' : '';
        ?>
        <div class="tt-day-col <?php echo $day_class; ?>">
            <div class="tt-day-header">
                <span class="tt-day-name"><?php echo $day_name; ?></span>
            </div>

            <div class="tt-content">
                <?php if (empty($timetable[$day_name])): ?>
                    <div class="tt-empty"></div>
                <?php else: ?>
                    <?php foreach ($timetable[$day_name] as $slot): ?>
                        <div class="tt-card <?php echo $slot['is_break'] ? 'is-break' : ''; ?>">
                            <div class="tt-card-time">
                                <i class="ti-time"></i>
                                <?php echo date('h:i A', strtotime($slot['start_time'])) . ' - ' . date('h:i A', strtotime($slot['end_time'])); ?>
                            </div>
                            
                            <div class="tt-card-subject">
                                <?php if ($slot['is_break']): ?><i class="ti-cup me-1"></i><?php endif; ?>
                                <?php echo $slot['is_break'] ? htmlspecialchars($slot['break_label']) : htmlspecialchars($slot['subject_name']); ?>
                            </div>
                            
                            <?php if (!$slot['is_break']): ?>
                                <div class="tt-card-meta">
                                    <?php if (!empty($slot['teacher_name'])): ?>
                                        <div class="meta-line">
                                            <i class="ti-user"></i>
                                            <span><?php echo htmlspecialchars($slot['teacher_name']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($slot['room_number'])): ?>
                                        <div class="meta-line">
                                            <i class="ti-location-pin"></i>
                                            <span>Room <?php echo htmlspecialchars($slot['room_number']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

