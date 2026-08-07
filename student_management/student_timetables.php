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

<style>
    :root {
        --tt-primary: #4F46E5; /* Sophisticated Cobalt/Indigo */
        --tt-primary-dark: #3730A3;
        --tt-accent: #10B981;  /* Modern Emerald */
        --tt-card-border: #E2E8F0;
        --tt-text-main: #0F172A;
        --tt-text-muted: #64748B;
        --tt-radius: 12px;
        --tt-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -2px rgba(0, 0, 0, 0.05);
    }

    .timetable-wrapper {
        background: #ffffff;
        border-radius: var(--tt-radius);
        overflow: hidden;
        box-shadow: var(--tt-shadow);
        border: 1px solid var(--tt-card-border);
    }

    /* Dense Gradient Header */
    .tt-header {
        background: linear-gradient(135deg, var(--tt-primary) 0%, var(--tt-primary-dark) 100%);
        padding: 24px 30px;
        color: white;
        position: relative;
    }

    .tt-header::after {
        content: '';
        position: absolute;
        top: 0; right: 0; bottom: 0; left: 0;
        background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M54.626 10.5H5.374C2.406 10.5 0 12.906 0 15.874v28.252C0 47.094 2.406 49.5 5.374 49.5h49.252c2.968 0 5.374-2.406 5.374-5.374V15.874c0-2.968-2.406-5.374-5.374-5.374zM30 14.25c1.242 0 2.25 1.008 2.25 2.25s-1.008 2.25-2.25 2.25-2.25-1.008-2.25-2.25 1.008-2.25 2.25-2.25z' fill='%23ffffff' fill-opacity='0.03' fill-rule='evenodd'/%3E%3C/svg%3E");
    }

    .tt-header-flex {
        display: flex;
        justify-content: space-between;
        align-items: center;
        position: relative;
        z-index: 1;
    }

    .tt-title-group h2 {
        font-size: 1.5rem;
        font-weight: 700;
        margin: 0;
        letter-spacing: -0.025em;
    }

    .tt-subtitle {
        font-size: 0.85rem;
        opacity: 0.8;
        font-weight: 500;
    }

    .tt-header-stats {
        display: flex;
        gap: 15px;
    }

    .stat-badge {
        background: rgba(255, 255, 255, 0.15);
        padding: 6px 12px;
        border-radius: 8px;
        font-size: 0.75rem;
        font-weight: 600;
        backdrop-filter: blur(4px);
        border: 1px solid rgba(255, 255, 255, 0.1);
    }

    /* Grid Layout - More Dense */
    .tt-grid {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        background: var(--tt-card-border);
        gap: 1px;
    }

    /* Day Columns */
    .tt-day-col {
        background: #ffffff;
        display: flex;
        flex-direction: column;
    }

    .tt-day-col.is-today {
        background: #F8FAFC;
    }

    .tt-day-header {
        padding: 15px;
        text-align: center;
        background: #F8FAFC;
        border-bottom: 1px solid var(--tt-card-border);
    }

    .tt-day-name {
        font-size: 0.65rem;
        font-weight: 800;
        color: var(--tt-text-muted);
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .tt-day-col.is-today .tt-day-name {
        color: var(--tt-primary);
    }

    /* Cards Container */
    .tt-content {
        padding: 12px 10px;
        display: flex;
        flex-direction: column;
        gap: 8px;
        height: 100%;
        min-height: 400px;
    }

    /* Professional Dense Cards */
    .tt-card {
        background: #ffffff;
        border: 1px solid var(--tt-card-border);
        border-radius: 8px;
        padding: 12px;
        transition: all 0.2s ease;
        position: relative;
        box-shadow: 0 1px 2px rgba(0,0,0,0.03);
    }

    .tt-card:hover {
        border-color: var(--tt-primary);
        box-shadow: 0 4px 12px rgba(79, 70, 229, 0.08);
        transform: translateY(-1px);
    }

    .tt-card-time {
        font-size: 0.65rem;
        font-weight: 700;
        color: var(--tt-text-muted);
        margin-bottom: 4px;
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .tt-card-subject {
        font-size: 0.9rem;
        font-weight: 700;
        color: var(--tt-text-main);
        line-height: 1.25;
        margin-bottom: 8px;
    }

    .tt-card-meta {
        font-size: 0.75rem;
        color: var(--tt-text-muted);
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .meta-line {
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .meta-line i { font-size: 0.7rem; opacity: 0.5; }

    /* Special Highlight for Break */
    .tt-card.is-break {
        background: #FEFCE8;
        border-color: #FEF08A;
    }
    .tt-card.is-break .tt-card-subject { color: #854D0E; }
    .tt-empty {
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: center;
        opacity: 0.1;
        color: var(--tt-primary);
    }
    .tt-empty::after { content: '-'; }

    /* Performance Responsive */
    @media (max-width: 1200px) { .tt-grid { grid-template-columns: repeat(4, 1fr); } }
    @media (max-width: 800px) { .tt-grid { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width: 500px) { 
        .tt-grid { grid-template-columns: 1fr; }
        .tt-header-flex { flex-direction: column; align-items: flex-start; gap: 15px; }
    }
</style>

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

