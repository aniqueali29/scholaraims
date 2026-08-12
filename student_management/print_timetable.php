<?php
/**
 * ScholarAIMS - Institutional Timetable Printout
 * Professional A4 Landscape printable schedule document.
 */
ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl());
    exit;
}

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];

if (!checkPermission('timetable') && !checkPermission('subjects')) {
    http_response_code(403);
    die("Access denied.");
}

$institution_tz = !empty($institution['timezone']) ? $institution['timezone'] : 'UTC';
date_default_timezone_set($institution_tz);

$effective_session_id = (int)($institution['active_session_id'] ?? getEffectiveSessionId($conn, $institution_id));

// Fetch academic session name
$session_name = !empty($institution['active_session']) ? $institution['active_session'] : 'Active Session';
if ($session_name === 'Active' || empty($session_name)) {
    if (is_all_time_view($effective_session_id)) {
        $session_name = 'All Time';
    } elseif ($effective_session_id > 0) {
        $s_stmt = $conn->prepare("SELECT name FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
        if ($s_stmt) {
            $s_stmt->bind_param("ii", $effective_session_id, $institution_id);
            $s_stmt->execute();
            $s_row = $s_stmt->get_result()->fetch_assoc();
            if ($s_row) $session_name = $s_row['name'];
            $s_stmt->close();
        }
    }
}

// Request Parameters
$view_mode           = $_GET['view'] ?? 'class'; // 'class', 'teacher'
$selected_class      = trim($_GET['class'] ?? '');
$selected_section    = trim($_GET['section'] ?? '');
$selected_teacher    = intval($_GET['teacher'] ?? 0);
$selected_technology = intval($_GET['technology'] ?? 0);

// Fetch all classes for quick filter toolbar
$all_classes = [];
$c_stmt = $conn->prepare("
    SELECT DISTINCT class_name FROM (
        SELECT class_name FROM students WHERE institution_id = ? AND status = 'active' AND class_name IS NOT NULL AND class_name != ''
        UNION
        SELECT class_name FROM subjects WHERE institution_id = ? AND class_name IS NOT NULL AND class_name != ''
    ) AS c ORDER BY class_name
");
if ($c_stmt) {
    $c_stmt->bind_param("ii", $institution_id, $institution_id);
    $c_stmt->execute();
    $c_res = $c_stmt->get_result();
    while ($cr = $c_res->fetch_assoc()) $all_classes[] = $cr['class_name'];
    $c_stmt->close();
}
natsort($all_classes);
$all_classes = array_values($all_classes);

if (empty($selected_class) && !empty($all_classes)) {
    $selected_class = $all_classes[0];
}

// Fetch all teachers for quick filter toolbar
$all_teachers = [];
$t_stmt = $conn->prepare("SELECT id, name, email FROM users WHERE institution_id = ? AND role IN ('staff', 'teacher', 'admin', 'super_admin') AND blocked = 0 ORDER BY name ASC");
if ($t_stmt) {
    $t_stmt->bind_param("i", $institution_id);
    $t_stmt->execute();
    $t_res = $t_stmt->get_result();
    while ($tr = $t_res->fetch_assoc()) $all_teachers[] = $tr;
    $t_stmt->close();
}

if ($view_mode === 'teacher' && empty($selected_teacher) && !empty($all_teachers)) {
    $selected_teacher = (int)$all_teachers[0]['id'];
}

// Fetch all technologies
$all_technologies = [];
$tech_stmt = $conn->prepare("SELECT t.id, t.name as tech_name, d.name as dept_name FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = ? ORDER BY d.name, t.name");
if ($tech_stmt) {
    $tech_stmt->bind_param("i", $institution_id);
    $tech_stmt->execute();
    $tech_res = $tech_stmt->get_result();
    while ($tech_r = $tech_res->fetch_assoc()) $all_technologies[] = $tech_r;
    $tech_stmt->close();
}

// Resolve Technology Name if selected
$tech_name = '';
if ($selected_technology > 0) {
    foreach ($all_technologies as $tech) {
        if ((int)$tech['id'] === $selected_technology) {
            $tech_name = $tech['tech_name'] . (!empty($tech['dept_name']) ? ' (' . $tech['dept_name'] . ')' : '');
            break;
        }
    }
}

// Resolve Teacher Name if selected
$teacher_name = '';
if ($selected_teacher > 0) {
    foreach ($all_teachers as $tch) {
        if ((int)$tch['id'] === $selected_teacher) {
            $teacher_name = $tch['name'];
            break;
        }
    }
}

// ── Query Timetable Slots (Exact Parity with timetables.php) ─────
$raw_slots = [];

$sql = "SELECT t.*, 
               s.subject_name, s.code as subject_code,
               u.name as teacher_name,
               tech.name as technology_name
        FROM timetables t
        LEFT JOIN subjects s ON t.subject_id = s.id
        LEFT JOIN users u ON t.staff_id = u.id
        LEFT JOIN technologies tech ON t.technology_id = tech.id
        WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1)";

$params = [$institution_id, $effective_session_id, $effective_session_id];
$types  = "iii";

if ($view_mode === 'class') {
    if (!empty($selected_class)) {
        $sql .= " AND t.class_name = ?";
        $params[] = $selected_class;
        $types .= "s";
    }
    if ($selected_section !== '') {
        $sql .= " AND (t.section = ? OR t.section IS NULL OR t.section = '')";
        $params[] = $selected_section;
        $types .= "s";
    }
    if ($selected_technology > 0) {
        $sql .= " AND (t.technology_id = ? OR s.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL OR s.technology_id = 0 OR s.technology_id IS NULL)";
        $params[] = $selected_technology;
        $params[] = $selected_technology;
        $types .= "ii";
    }
} elseif ($view_mode === 'teacher') {
    if ($selected_teacher > 0) {
        $sql .= " AND t.staff_id = ?";
        $params[] = $selected_teacher;
        $types .= "i";
    }
}

$sql .= " ORDER BY t.start_time ASC";

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $raw_slots[] = $row;
    }
    $stmt->close();
}

// Group slots by Day
$slots_by_day = [];
$active_days_set = [];
foreach ($raw_slots as $slot) {
    $d = ucfirst(strtolower(trim($slot['day_of_week'])));
    $slots_by_day[$d][] = $slot;
    $active_days_set[$d] = true;
}

// Determine which days to display (default Mon-Sat, add Sun only if it has slots)
$display_days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
if (isset($active_days_set['Sunday'])) {
    $display_days[] = 'Sunday';
}

// Format Document Title and Subtitles
if ($view_mode === 'teacher') {
    $doc_title = "FACULTY TIMETABLE";
    $target_label = "Teacher / Instructor";
    $target_value = !empty($teacher_name) ? $teacher_name : "All Teachers";
    $sub_details = "Academic Session: " . htmlspecialchars($session_name);
} else {
    $doc_title = "CLASS TIMETABLE";
    $target_label = "Class & Section";
    $sec_str = ($selected_section !== '') ? "Section " . $selected_section : "All Sections / Common";
    $target_value = htmlspecialchars($selected_class) . " (" . $sec_str . ")";
    $sub_details = (!empty($tech_name) ? "Technology: " . htmlspecialchars($tech_name) . " | " : "") . "Academic Session: " . htmlspecialchars($session_name);
}

// Logo Type Selection ('long' vs 'small')
$logo_type = $_GET['logo_type'] ?? 'long';

$chosen_logo_rel = '';
if ($logo_type === 'small' && !empty($institution['logo_small_path'])) {
    $chosen_logo_rel = $institution['logo_small_path'];
} elseif (!empty($institution['logo_path'])) {
    $chosen_logo_rel = $institution['logo_path'];
} elseif (!empty($institution['logo_small_path'])) {
    $chosen_logo_rel = $institution['logo_small_path'];
}

// Institutional logo helper (Embedded base64 Data URI for 100% reliable rendering on print & clean routes)
$logo_src = '';
if (!empty($chosen_logo_rel)) {
    $raw_logo = ltrim($chosen_logo_rel, '/\\');
    $disk_path = __DIR__ . '/../' . $raw_logo;
    if (file_exists($disk_path) && is_readable($disk_path)) {
        $ext = strtolower(pathinfo($disk_path, PATHINFO_EXTENSION));
        $mime_map = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'webp' => 'image/webp'];
        $mime_type = $mime_map[$ext] ?? 'image/png';
        $logo_data = base64_encode(file_get_contents($disk_path));
        $logo_src = 'data:' . $mime_type . ';base64,' . $logo_data;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($doc_title . ' - ' . $target_value); ?> | ScholarAIMS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    
    <style nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
        /* ── Base Reset & Typography ───────────────────────── *
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #f1f5f9;
            color: #0f172a;
            line-height: 1.35;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* ── Screen Toolbar (Hidden on Print) ──────────────── */
        .screen-toolbar {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 12px 24px;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .toolbar-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .toolbar-title {
            font-size: 15px;
            font-weight: 700;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .toolbar-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid transparent;
            text-decoration: none;
            transition: all 0.15s ease;
        }
        .btn-print {
            background: #2563eb;
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(37,99,235,0.3);
        }
        .btn-print:hover {
            background: #1d4ed8;
        }
        .btn-back {
            background: #ffffff;
            color: #475569;
            border-color: #cbd5e1;
        }
        .btn-back:hover {
            background: #f8fafc;
            color: #0f172a;
            border-color: #94a3b8;
        }
        .toolbar-select {
            padding: 7px 12px;
            font-size: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            color: #334155;
            background: #ffffff;
            outline: none;
        }
        .toolbar-select:focus {
            border-color: #2563eb;
        }
        .print-hint {
            font-size: 12px;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        /* ── Sheet Container (A4 Landscape Formatted) ─────── */
        .sheet-outer {
            padding: 24px;
            display: flex;
            justify-content: center;
        }
        .sheet {
            background: #ffffff;
            width: 100%;
            max-width: 1120px;
            padding: 24px 28px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.08);
            border: 1px solid #e2e8f0;
            position: relative;
        }

        /* ── Document Header ──────────────────────────────── */
        .doc-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 14px;
            margin-bottom: 14px;
            gap: 16px;
        }
        .header-logo-box {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .inst-logo {
            max-height: 56px;
            max-width: <?php echo $logo_type === 'small' ? '68px' : '160px'; ?>;
            object-fit: contain;
        }
        .inst-info h1 {
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: -0.2px;
            line-height: 1.2;
        }
        .inst-meta {
            font-size: 11.5px;
            color: #475569;
            margin-top: 3px;
        }
        .doc-badge-box {
            text-align: right;
            flex-shrink: 0;
        }
        .doc-title-badge {
            display: inline-block;
            background: #0f172a;
            color: #ffffff;
            font-size: 12px;
            font-weight: 800;
            padding: 4px 12px;
            border-radius: 6px;
            letter-spacing: 0.8px;
            text-transform: uppercase;
        }
        .doc-target-name {
            font-size: 15px;
            font-weight: 700;
            color: #1e293b;
            margin-top: 4px;
        }
        .doc-sub-meta {
            font-size: 11px;
            color: #64748b;
            margin-top: 2px;
            font-weight: 500;
        }

        /* ── Timetable Master Table Grid ──────────────────── */
        .timetable-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            table-layout: fixed;
            font-size: 11px;
        }
        .timetable-table th,
        .timetable-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            vertical-align: top;
        }
        .timetable-table th.day-col {
            width: 115px;
            background: #f8fafc;
            color: #1e293b;
            font-weight: 700;
            text-align: center;
            vertical-align: middle;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .timetable-table td.slots-container-td {
            padding: 5px;
            background: #ffffff;
        }

        /* ── Slots Flow Inside Each Day Row ───────────────── */
        .day-slots-flow {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: stretch;
        }
        .slot-card {
            flex: 1 1 calc(25% - 6px);
            min-width: 140px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 7px 9px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            font-size: 11px;
            break-inside: avoid;
        }
        .slot-card.break-slot {
            background: #fffbeb;
            border: 1px solid #fde68a;
            flex: 0 0 auto;
            min-width: 110px;
            text-align: center;
            justify-content: center;
            align-items: center;
        }
        .slot-time {
            font-size: 9.5px;
            font-weight: 700;
            color: #475569;
            background: #f1f5f9;
            padding: 1px 5px;
            border-radius: 4px;
            display: inline-block;
            margin-bottom: 4px;
            align-self: flex-start;
        }
        .slot-card.break-slot .slot-time {
            background: #fef3c7;
            color: #92400e;
            align-self: center;
        }
        .slot-subject {
            font-weight: 700;
            color: #0f172a;
            font-size: 11.5px;
            line-height: 1.25;
            margin-bottom: 3px;
        }
        .slot-meta-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 10px;
            color: #475569;
            margin-top: 3px;
            border-top: 1px dotted #e2e8f0;
            padding-top: 3px;
        }
        .slot-teacher {
            font-weight: 600;
            color: #1e293b;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 100px;
        }
        .slot-room {
            font-size: 9.5px;
            font-weight: 700;
            background: #e2e8f0;
            color: #334155;
            padding: 1px 4px;
            border-radius: 3px;
            white-space: nowrap;
        }
        .break-title {
            font-weight: 700;
            color: #b45309;
            font-size: 11px;
        }
        .empty-day-note {
            color: #94a3b8;
            font-style: italic;
            font-size: 11px;
            padding: 10px;
            text-align: center;
            width: 100%;
        }

        /* ── Document Footer & Signature Area ─────────────── */
        .doc-footer {
            margin-top: 24px;
            padding-top: 12px;
            border-top: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            font-size: 10px;
            color: #64748b;
        }
        .signatures-grid {
            display: flex;
            gap: 48px;
            text-align: center;
        }
        .sig-line {
            width: 140px;
            border-top: 1px solid #0f172a;
            padding-top: 4px;
            font-weight: 600;
            color: #1e293b;
            font-size: 10px;
        }

        /* ── PRINT MEDIA RULES (Proportional 85–90% A4 Landscape Fill) ── */
        @page {
            size: A4 landscape;
            margin: 6mm 8mm 6mm 8mm;
        }
        @media print {
            html, body {
                background: #ffffff !important;
                color: #000000 !important;
                padding: 0 !important;
                margin: 0 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .screen-toolbar {
                display: none !important;
            }
            .sheet-outer {
                padding: 0 !important;
                margin: 0 !important;
                display: block !important;
                width: 100% !important;
            }
            .sheet {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                border-radius: 0 !important;
                page-break-inside: avoid !important;
                page-break-after: avoid !important;
            }
            
            /* Clean Proportional Header */
            .doc-header {
                margin-bottom: 10px !important;
                padding-bottom: 9px !important;
                border-bottom: 2px solid #0f172a !important;
            }
            .header-logo-box {
                gap: 14px !important;
            }
            .inst-logo {
                max-height: 52px !important;
                max-width: <?php echo $logo_type === 'small' ? '62px' : '165px'; ?> !important;
            }
            .inst-info h1 {
                font-size: 17.5px !important;
                font-weight: 800 !important;
                margin-bottom: 2px !important;
                line-height: 1.2 !important;
            }
            .inst-meta {
                font-size: 10.5px !important;
                margin-top: 2px !important;
                line-height: 1.25 !important;
                color: #334155 !important;
            }
            .doc-title-badge {
                font-size: 11.5px !important;
                font-weight: 800 !important;
                padding: 3.5px 12px !important;
                border-radius: 4px !important;
                letter-spacing: 0.5px !important;
            }
            .doc-target-name {
                font-size: 15px !important;
                font-weight: 700 !important;
                margin-top: 3px !important;
                line-height: 1.2 !important;
            }
            .doc-sub-meta {
                font-size: 10.5px !important;
                margin-top: 2px !important;
                line-height: 1.25 !important;
                color: #475569 !important;
            }

            /* Balanced Timetable Grid */
            .timetable-table {
                width: 100% !important;
                margin-top: 4px !important;
                border-collapse: collapse !important;
                table-layout: fixed !important;
                page-break-inside: avoid !important;
            }
            .timetable-table th,
            .timetable-table td {
                border: 1px solid #64748b !important;
                padding: 5px 6px !important;
                vertical-align: middle !important;
            }
            .timetable-table th.day-col {
                width: 92px !important;
                font-size: 11.5px !important;
                font-weight: 800 !important;
                text-align: center !important;
                vertical-align: middle !important;
                background: #f8fafc !important;
                letter-spacing: 0.5px !important;
            }
            .timetable-table td.slots-container-td {
                padding: 5px 6px !important;
                background: #ffffff !important;
            }

            /* Proportional Card Sizing Across All Days */
            .day-slots-flow {
                display: flex !important;
                flex-wrap: nowrap !important;
                gap: 5px !important;
                align-items: stretch !important;
            }
            .slot-card {
                flex: 1 1 0px !important;
                min-width: 0 !important;
                padding: 6.5px 7.5px !important;
                border: 1px solid #94a3b8 !important;
                border-radius: 4px !important;
                margin: 0 !important;
                display: flex !important;
                flex-direction: column !important;
                justify-content: space-between !important;
                background: #ffffff !important;
                page-break-inside: avoid !important;
            }
            .slot-time {
                font-size: 8.5px !important;
                font-weight: 700 !important;
                padding: 1.5px 5px !important;
                margin-bottom: 3.5px !important;
                background: #f1f5f9 !important;
                border-radius: 3px !important;
                line-height: 1.2 !important;
                align-self: flex-start !important;
                color: #334155 !important;
            }
            .slot-subject {
                font-size: 11px !important;
                font-weight: 700 !important;
                line-height: 1.25 !important;
                color: #0f172a !important;
                margin-bottom: 3.5px !important;
                white-space: normal !important;
                word-break: break-word !important;
            }
            .slot-meta-row {
                font-size: 8.5px !important;
                color: #475569 !important;
                border-top: 1px dotted #cbd5e1 !important;
                padding-top: 3.5px !important;
                margin-top: 3.5px !important;
                line-height: 1.2 !important;
                display: flex !important;
                justify-content: space-between !important;
                align-items: center !important;
            }
            .slot-teacher {
                max-width: 82px !important;
                font-size: 8.5px !important;
                font-weight: 600 !important;
                white-space: nowrap !important;
                overflow: hidden !important;
                text-overflow: ellipsis !important;
                color: #1e293b !important;
            }
            .slot-room {
                font-size: 8px !important;
                font-weight: 700 !important;
                padding: 1.5px 3.5px !important;
                background: #e2e8f0 !important;
                border-radius: 2px !important;
                white-space: nowrap !important;
                color: #334155 !important;
            }
            .slot-card.break-slot {
                flex: 0 0 auto !important;
                min-width: 82px !important;
                padding: 6px 7px !important;
                background-color: #fffbeb !important;
                border: 1px solid #fde68a !important;
                justify-content: center !important;
                align-items: center !important;
                text-align: center !important;
            }
            .slot-card.break-slot .slot-time {
                font-size: 8px !important;
                align-self: center !important;
                background: #fef3c7 !important;
                color: #92400e !important;
            }
            .break-title {
                font-size: 10.5px !important;
                font-weight: 700 !important;
                color: #b45309 !important;
                line-height: 1.25 !important;
            }
            .empty-day-note {
                font-size: 10px !important;
                padding: 10px !important;
                color: #94a3b8 !important;
            }

            /* Proportional Footer */
            .doc-footer {
                margin-top: 12px !important;
                padding-top: 7px !important;
                border-top: 1px solid #94a3b8 !important;
                font-size: 9.5px !important;
                color: #64748b !important;
                display: flex !important;
                justify-content: space-between !important;
                align-items: flex-end !important;
                page-break-inside: avoid !important;
            }
            .signatures-grid {
                display: flex !important;
                gap: 40px !important;
            }
            .sig-line {
                width: 130px !important;
                font-size: 9.5px !important;
                font-weight: 600 !important;
                border-top: 1px solid #0f172a !important;
                padding-top: 3.5px !important;
                color: #1e293b !important;
            }
        }
    </style>
</head>
<body>

    <!-- ── Screen-Only Toolbar (No inline JS / Full CSP compliance) ── -->
    <div class="screen-toolbar">
        <div class="toolbar-group">
            <button type="button" id="btnCloseWindow" class="toolbar-btn btn-back">
                <i class="fas fa-arrow-left"></i> Close
            </button>
            <div class="toolbar-title">
                <i class="fas fa-calendar-alt text-primary"></i> Timetable Print Preview
            </div>
        </div>

        <!-- Filter / Switcher Bar -->
        <div class="toolbar-group">
            <form method="GET" action="print-timetable" id="filterForm" style="display:flex;gap:8px;align-items:center;">
                <!-- View Mode -->
                <select name="view" id="viewModeSelect" class="toolbar-select auto-submit">
                    <option value="class" <?php echo $view_mode === 'class' ? 'selected' : ''; ?>>Class View</option>
                    <option value="teacher" <?php echo $view_mode === 'teacher' ? 'selected' : ''; ?>>Teacher View</option>
                </select>

                <?php if ($view_mode === 'class'): ?>
                    <!-- Class Selector -->
                    <select name="class" id="classSelect" class="toolbar-select auto-submit">
                        <?php foreach ($all_classes as $c): ?>
                            <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $selected_class === $c ? 'selected' : ''; ?>>
                                Class: <?php echo htmlspecialchars($c); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <!-- Section Selector -->
                    <input type="text" name="section" id="sectionInput" placeholder="Section (e.g. A)" value="<?php echo htmlspecialchars($selected_section); ?>" class="toolbar-select" style="width:100px;" title="Filter by Section">

                    <!-- Technology Selector -->
                    <?php if (!empty($all_technologies)): ?>
                    <select name="technology" id="techSelect" class="toolbar-select auto-submit">
                        <option value="0">All Technologies</option>
                        <?php foreach ($all_technologies as $tech): ?>
                            <option value="<?php echo $tech['id']; ?>" <?php echo $selected_technology == $tech['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($tech['tech_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>

                <?php else: ?>
                    <!-- Teacher Selector -->
                    <select name="teacher" id="teacherSelect" class="toolbar-select auto-submit">
                        <?php foreach ($all_teachers as $tch): ?>
                            <option value="<?php echo $tch['id']; ?>" <?php echo $selected_teacher == $tch['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($tch['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <!-- Logo Style Selector -->
                <select name="logo_type" id="logoTypeSelect" class="toolbar-select auto-submit" title="Switch Logo Format">
                    <option value="long" <?php echo $logo_type === 'long' ? 'selected' : ''; ?>>Full Logo</option>
                    <option value="small" <?php echo $logo_type === 'small' ? 'selected' : ''; ?>>Small Logo</option>
                </select>

                <button type="submit" class="toolbar-btn btn-back" style="padding:7px 12px;" title="Apply Filter">
                    <i class="fas fa-filter"></i> Apply
                </button>
            </form>
        </div>

        <div class="toolbar-group">
            <span class="print-hint"><i class="fas fa-info-circle"></i> A4 Landscape</span>
            <button type="button" id="btnPrintSheet" class="toolbar-btn btn-print">
                <i class="fas fa-print"></i> Print / Save as PDF
            </button>
        </div>
    </div>

    <!-- ── Main Printable Sheet ────────────────────────────── -->
    <div class="sheet-outer">
        <div class="sheet">
            
            <!-- Document Header -->
            <div class="doc-header">
                <div class="header-logo-box">
                    <?php if (!empty($logo_src)): ?>
                        <img src="<?php echo htmlspecialchars($logo_src); ?>" alt="Logo" class="inst-logo">
                    <?php endif; ?>
                    <div class="inst-info">
                        <h1><?php echo htmlspecialchars($institution['institution_name'] ?? 'SCHOLARAIMS INSTITUTE'); ?></h1>
                        <div class="inst-meta">
                            <?php if (!empty($institution['address'])): ?>
                                <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($institution['address']); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($institution['phone'])): ?>
                                <span style="margin-left:8px;"><i class="fas fa-phone"></i> <?php echo htmlspecialchars($institution['phone']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="doc-badge-box">
                    <span class="doc-title-badge"><?php echo htmlspecialchars($doc_title); ?></span>
                    <div class="doc-target-name"><?php echo $target_value; ?></div>
                    <div class="doc-sub-meta"><?php echo $sub_details; ?></div>
                </div>
            </div>

            <!-- Timetable Schedule Matrix -->
            <table class="timetable-table">
                <tbody>
                    <?php foreach ($display_days as $day): 
                        $day_slots = $slots_by_day[$day] ?? [];
                    ?>
                    <tr>
                        <th class="day-col"><?php echo htmlspecialchars($day); ?></th>
                        <td class="slots-container-td">
                            <?php if (empty($day_slots)): ?>
                                <div class="empty-day-note">No scheduled lectures / slots for <?php echo htmlspecialchars($day); ?></div>
                            <?php else: ?>
                                <div class="day-slots-flow">
                                    <?php foreach ($day_slots as $slot): 
                                        $is_break = (int)($slot['is_break'] ?? 0) === 1;
                                        $time_str = date('h:i A', strtotime($slot['start_time'])) . ' – ' . date('h:i A', strtotime($slot['end_time']));
                                        $color = !empty($slot['color_code']) ? $slot['color_code'] : '#2563eb';
                                    ?>
                                        <?php if ($is_break): ?>
                                            <div class="slot-card break-slot">
                                                <span class="slot-time"><i class="fas fa-coffee"></i> <?php echo $time_str; ?></span>
                                                <div class="break-title"><?php echo htmlspecialchars(!empty($slot['break_label']) ? $slot['break_label'] : 'Break Time'); ?></div>
                                            </div>
                                        <?php else: ?>
                                            <div class="slot-card">
                                                <span class="slot-time"><i class="far fa-clock"></i> <?php echo $time_str; ?></span>
                                                
                                                <div class="slot-subject">
                                                    <?php echo htmlspecialchars($slot['subject_name'] ?? 'General Slot'); ?>
                                                    <?php if (!empty($slot['subject_code'])): ?>
                                                        <span style="font-size:9.5px;color:#64748b;font-weight:500;">(<?php echo htmlspecialchars($slot['subject_code']); ?>)</span>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="slot-meta-row">
                                                    <?php if ($view_mode === 'teacher'): ?>
                                                        <!-- In Teacher View, display Class & Section -->
                                                        <span class="slot-teacher" title="Class">
                                                            <i class="fas fa-chalkboard"></i> <?php echo htmlspecialchars($slot['class_name'] . (!empty($slot['section']) ? ' - ' . $slot['section'] : '')); ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <!-- In Class View, display Teacher Name -->
                                                        <span class="slot-teacher" title="Instructor">
                                                            <i class="far fa-user"></i> <?php echo htmlspecialchars(!empty($slot['teacher_name']) ? $slot['teacher_name'] : 'TBA'); ?>
                                                        </span>
                                                    <?php endif; ?>

                                                    <?php if (!empty($slot['room_number'])): ?>
                                                        <span class="slot-room" title="Room / Hall">
                                                            <i class="fas fa-door-open"></i> <?php echo htmlspecialchars($slot['room_number']); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Document Footer & Signatures -->
            <div class="doc-footer">
                <div>
                    <div>Generated on: <strong><?php echo date('d M Y, h:i A'); ?></strong></div>
                    <div style="margin-top:2px;">ScholarAIMS ERP &bull; Official Academic Document</div>
                </div>

                <div class="signatures-grid">
                    <div>
                        <div class="sig-line">Prepared By</div>
                    </div>
                    <div>
                        <div class="sig-line">Incharge / HOD</div>
                    </div>
                    <div>
                        <div class="sig-line">Principal / Director</div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Nonce-protected JavaScript for full CSP compliance & Clean URLs -->
    <script nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
        document.addEventListener('DOMContentLoaded', function() {
            // Print Button
            const printBtn = document.getElementById('btnPrintSheet');
            if (printBtn) {
                printBtn.addEventListener('click', function() {
                    window.print();
                });
            }

            // Close Button
            const closeBtn = document.getElementById('btnCloseWindow');
            if (closeBtn) {
                closeBtn.addEventListener('click', function() {
                    window.close();
                });
            }

            // Clean Form Submission
            const form = document.getElementById('filterForm');
            const submitClean = function(e) {
                if (e) e.preventDefault();
                const view = document.getElementById('viewModeSelect')?.value || 'class';
                const cleanParams = new URLSearchParams();
                cleanParams.set('view', view);

                if (view === 'class') {
                    const cls = document.getElementById('classSelect')?.value;
                    const sec = document.getElementById('sectionInput')?.value?.trim();
                    const tech = document.getElementById('techSelect')?.value;
                    if (cls) cleanParams.set('class', cls);
                    if (sec) cleanParams.set('section', sec);
                    if (tech && parseInt(tech, 10) > 0) cleanParams.set('technology', tech);
                } else if (view === 'teacher') {
                    const tch = document.getElementById('teacherSelect')?.value;
                    if (tch && parseInt(tch, 10) > 0) cleanParams.set('teacher', tch);
                }

                const logoType = document.getElementById('logoTypeSelect')?.value;
                if (logoType === 'small') {
                    cleanParams.set('logo_type', 'small');
                }

                window.location.href = window.location.pathname + '?' + cleanParams.toString();
            };

            if (form) {
                form.addEventListener('submit', submitClean);
            }

            // Auto-submit dropdowns
            const autoSubmits = document.querySelectorAll('.auto-submit');
            autoSubmits.forEach(function(el) {
                el.addEventListener('change', submitClean);
            });
        });
    </script>
</body>
</html>
