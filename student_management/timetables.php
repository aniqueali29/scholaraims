<?php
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

$institution_tz = !empty($institution['timezone']) ? $institution['timezone'] : 'UTC';
date_default_timezone_set($institution_tz);

$can_edit = checkPermission('timetable');
if (!$can_edit) {
    error_log("Timetable Access Denied: Role=" . ($_SESSION['role'] ?? 'none') . " Permissions=" . (isset($_SESSION['permissions']) ? implode(',', $_SESSION['permissions']) : 'none'));
    if (ob_get_level() > 0) ob_clean();
    header('Content-Type: application/json');
    die(json_encode(['status' => 'error', 'message' => 'Access Denied']));
}
$institution_id = $institution['id'];
$isAjax = isset($_GET['ajax']);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$active_session_id = $institution['active_session_id'] ?? 0;

$message = '';
$messageType = '';

    if (!function_exists('jsonResponse')) {
        function jsonResponse($status, $msg, $extra = []) {
            while (ob_get_level()) ob_end_clean(); 
            header('Content-Type: application/json');
            $data = array_merge(['status' => $status, 'message' => $msg], $extra);
            echo json_encode($data);
            exit;
        }
    }

    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    if ($action === 'get_sections') {
        $class_name = $_GET['class_name'] ?? $_POST['class_name'] ?? '';
        $secs = [];
        if (!empty($class_name)) {
            $union_stmt = $conn->prepare("
                SELECT DISTINCT section FROM (
                    SELECT section FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND class_name = ? AND section IS NOT NULL AND section != ''
                    UNION
                    SELECT section FROM subjects WHERE institution_id = ? AND class_name = ? AND section IS NOT NULL AND section != ''
                ) AS combined_sections
            ");
            $union_stmt->bind_param("iiisis", $institution_id, $active_session_id, $active_session_id, $class_name, $institution_id, $class_name);
            $union_stmt->execute();
            $union_res = $union_stmt->get_result();
            while ($sr = $union_res->fetch_assoc()) {
                $secs[] = $sr['section'];
            }
            $union_stmt->close();
        }
        natsort($secs);
        jsonResponse('success', '', ['sections' => array_values($secs)]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_edit) {
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            jsonResponse('error', 'CSRF fail');
        }

    if ($action === 'check_conflicts') {
        $slot_id = intval($_POST['slot_id'] ?? 0);
        $day = $_POST['day'] ?? '';
        $start = $_POST['start_time'] ?? '';
        $end = $_POST['end_time'] ?? '';
        $class_name = $_POST['class_name'] ?? '';
        $staff_id = intval($_POST['staff_id'] ?? 0);
        $room = trim($_POST['room_number'] ?? '');
        $section = !empty($_POST['section']) ? trim($_POST['section']) : NULL;
        $tech_id = !empty($_POST['technology_id']) ? intval($_POST['technology_id']) : NULL;

        if (empty($day) || empty($start) || empty($end)) jsonResponse('error', 'Incomplete data');

        $conflicts = [];

        // 1. Class & Section & Technology Check
        $class_sql = "SELECT id FROM timetables 
                      WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND day_of_week = ? 
                      AND start_time < ? AND end_time > ? AND id != ? AND class_name = ?
                      AND (technology_id = ? OR technology_id IS NULL OR ? IS NULL)";
        
        if ($section !== NULL) {
            $class_sql .= " AND (section = ? OR section IS NULL OR section = '')";
            $stmt = $conn->prepare($class_sql);
            $stmt->bind_param("iiisssisiis", $institution_id, $active_session_id, $active_session_id, $day, $end, $start, $slot_id, $class_name, $tech_id, $tech_id, $section);
        } else {
            $stmt = $conn->prepare($class_sql);
            $stmt->bind_param("iiisssisii", $institution_id, $active_session_id, $active_session_id, $day, $end, $start, $slot_id, $class_name, $tech_id, $tech_id);
        }
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) $conflicts[] = "Class already has a slot at this time.";

        // 2. Teacher Check (Global - regardless of session/department/technology)
        if ($staff_id > 0) {
            $stmt = $conn->prepare("SELECT id FROM timetables 
                                   WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND day_of_week = ? 
                                   AND start_time < ? AND end_time > ? AND id != ? AND staff_id = ?");
            $stmt->bind_param("iiisssii", $institution_id, $active_session_id, $active_session_id, $day, $end, $start, $slot_id, $staff_id);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) $conflicts[] = "Teacher is already busy at this time.";
        }

        // 3. Room Check (Global - regardless of session/department/technology)
        if (!empty($room)) {
            $stmt = $conn->prepare("SELECT id FROM timetables 
                                   WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND day_of_week = ? 
                                   AND start_time < ? AND end_time > ? AND id != ? AND room_number = ?");
            $stmt->bind_param("iiisssis", $institution_id, $active_session_id, $active_session_id, $day, $end, $start, $slot_id, $room);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $room_esc = htmlspecialchars($room, ENT_QUOTES, 'UTF-8');
                $conflicts[] = "Room $room_esc is occupied at this time.";
            }
        }
        jsonResponse('success', count($conflicts) . ' conflicts found', ['conflicts' => $conflicts]);
    }

    if ($action === 'save_slot') {
        $class_name = trim($_POST['class_name'] ?? '');
        $subject_id = intval($_POST['subject_id'] ?? 0);
        $staff_id = intval($_POST['staff_id'] ?? 0);
        $day = $_POST['day'] ?? '';
        $start = $_POST['start_time'] ?? '';
        $end = $_POST['end_time'] ?? '';
        $room = trim($_POST['room_number'] ?? '');
        $slot_id = intval($_POST['slot_id'] ?? 0); 
        $is_break = isset($_POST['is_break']) ? 1 : 0;
        $break_label = trim($_POST['break_label'] ?? '');
        $section = !empty($_POST['section']) ? trim($_POST['section']) : NULL;
        $tech_id = intval($_POST['technology_id'] ?? 0);

        if ($is_break) {
            $subject_id = null;
            $staff_id = null;
            $tech_id = $tech_id > 0 ? $tech_id : null;
            $room = '';
        } else {
            $subject_id = $subject_id > 0 ? $subject_id : null;
            $staff_id = $staff_id > 0 ? $staff_id : null;
            $tech_id = $tech_id > 0 ? $tech_id : null;
        }

        if (empty($class_name) || empty($day) || empty($start) || empty($end)) {
            jsonResponse('error', 'Missing required fields.');
        }

        $valid_day_names = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        if (!in_array($day, $valid_day_names)) {
            jsonResponse('error', 'Invalid day selected.');
        }

        if (strtotime($end) <= strtotime($start)) {
            jsonResponse('error', 'End time must be after start time.');
        }

        // Validate class existence (Issue #4 & #9)
        $class_exists = 0;
        $val_stmt = $conn->prepare("SELECT COUNT(*) FROM students WHERE institution_id = ? AND class_name = ? AND status = 'active'");
        $val_stmt->bind_param("is", $institution_id, $class_name);
        $val_stmt->execute();
        $val_stmt->bind_result($class_exists);
        $val_stmt->fetch();
        $val_stmt->close();

        if ($class_exists == 0) {
            $val_stmt = $conn->prepare("SELECT COUNT(*) FROM subjects WHERE institution_id = ? AND class_name = ?");
            $val_stmt->bind_param("is", $institution_id, $class_name);
            $val_stmt->execute();
            $val_stmt->bind_result($class_exists);
            $val_stmt->fetch();
            $val_stmt->close();
        }

        if ($class_exists == 0) {
            jsonResponse('error', 'Invalid class name provided.');
        }

        // Validate section existence if specified (Issue #4 & #9)
        if ($section !== NULL) {
            $sec_exists = 0;
            $val_stmt = $conn->prepare("SELECT COUNT(*) FROM students WHERE institution_id = ? AND class_name = ? AND section = ? AND status = 'active'");
            $val_stmt->bind_param("iss", $institution_id, $class_name, $section);
            $val_stmt->execute();
            $val_stmt->bind_result($sec_exists);
            $val_stmt->fetch();
            $val_stmt->close();

            if ($sec_exists == 0) {
                $val_stmt = $conn->prepare("SELECT COUNT(*) FROM subjects WHERE institution_id = ? AND class_name = ? AND section = ?");
                $val_stmt->bind_param("iss", $institution_id, $class_name, $section);
                $val_stmt->execute();
                $val_stmt->bind_result($sec_exists);
                $val_stmt->fetch();
                $val_stmt->close();
            }

            if ($sec_exists == 0) {
                jsonResponse('error', 'Invalid section provided for this class.');
            }
        }

        $color = $_POST['color_code'] ?? '#3b82f6';
        $repeat_days = $_POST['repeat_days'] ?? []; // Array of days
        if (!is_array($repeat_days)) $repeat_days = [];
        
        // Force empty repeat days if updating an existing slot (Issue #3)
        if ($slot_id > 0) {
            $repeat_days = [];
        } else {
            // Sanitize repeat days to prevent log injection (Issue #10)
            $repeat_days = array_intersect($repeat_days, $valid_day_names);
        }
        
        // Combine current day with repeat days to handle all at once
        $all_days = array_unique(array_merge([$day], $repeat_days));
        $success_count = 0;
        $error_msgs = [];

        // Acquire lock to prevent race conditions (Issue #5)
        $lock_name = "timetable_lock_" . $institution_id . "_" . md5($class_name);
        $lock_acquired = false;
        $conn->begin_transaction();

        try {
            $lock_stmt = $conn->prepare("SELECT GET_LOCK(?, 15)");
            $lock_stmt->bind_param("s", $lock_name);
            $lock_stmt->execute();
            $lock_res = $lock_stmt->get_result()->fetch_row()[0];
            $lock_stmt->close();

            if ($lock_res != 1) {
                jsonResponse('error', 'System is busy. Please try again.');
            }
            $lock_acquired = true;

            foreach ($all_days as $target_day) {
                // Check for overlaps for each day (optimized query to fetch all required fields directly, preventing N+1 queries)
                $ov_sql = "SELECT t.id, t.start_time, t.end_time, t.is_break, t.break_label, s.subject_name FROM timetables t 
                           LEFT JOIN subjects s ON t.subject_id = s.id 
                           WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.class_name = ? AND t.day_of_week = ? 
                           AND t.start_time < ? AND t.end_time > ? AND t.id != ?
                           AND (t.technology_id = ? OR t.technology_id IS NULL OR ? IS NULL)";
                
                if ($section !== NULL) {
                    $ov_sql_run = $ov_sql . " AND (t.section = ? OR t.section IS NULL OR t.section = '')";
                    $ov_stmt = $conn->prepare($ov_sql_run);
                    $ov_stmt->bind_param("iiissssiiis", $institution_id, $active_session_id, $active_session_id, $class_name, $target_day, $end, $start, $slot_id, $tech_id, $tech_id, $section);
                } else {
                    $ov_stmt = $conn->prepare($ov_sql);
                    $ov_stmt->bind_param("iiissssiis", $institution_id, $active_session_id, $active_session_id, $class_name, $target_day, $end, $start, $slot_id, $tech_id, $tech_id);
                }
                
                $ov_stmt->execute();
                $ov_res = $ov_stmt->get_result();
                if ($ov_res->num_rows > 0) {
                    $conflicts_info = [];
                    while ($c_res = $ov_res->fetch_assoc()) {
                        $label = $c_res['is_break'] ? ($c_res['break_label'] ?: 'Break') : ($c_res['subject_name'] ?: 'Subject');
                        $label_esc = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
                        $t_start = date('h:i A', strtotime($c_res['start_time']));
                        $t_end = date('h:i A', strtotime($c_res['end_time']));
                        $conflicts_info[] = "'$label_esc' ($t_start - $t_end)";
                    }
                    $error_msgs[] = "Conflict on $target_day: overlaps with " . implode(', ', $conflicts_info) . ".";
                    $ov_stmt->close();
                    continue;
                }
                $ov_stmt->close();

                // Teacher check
                if (!$is_break && $staff_id > 0) {
                    $t_stmt = $conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND (session_id = ? OR ? = -1) AND staff_id=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ?");
                    $t_stmt->bind_param("iiiisssi", $institution_id, $active_session_id, $active_session_id, $staff_id, $target_day, $end, $start, $slot_id);
                    $t_stmt->execute();
                    if ($t_stmt->get_result()->num_rows > 0) {
                        $error_msgs[] = "Teacher busy on $target_day skipping.";
                        $t_stmt->close();
                        continue;
                    }
                    $t_stmt->close();
                }

                // Room check (Issue #1)
                if (!$is_break && !empty($room)) {
                    $r_stmt = $conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND (session_id = ? OR ? = -1) AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ? AND room_number=?");
                    $r_stmt->bind_param("iiisssis", $institution_id, $active_session_id, $active_session_id, $target_day, $end, $start, $slot_id, $room);
                    $r_stmt->execute();
                    if ($r_stmt->get_result()->num_rows > 0) {
                        $room_esc = htmlspecialchars($room, ENT_QUOTES, 'UTF-8');
                        $error_msgs[] = "Room $room_esc occupied on $target_day skipping.";
                        $r_stmt->close();
                        continue;
                    }
                    $r_stmt->close();
                }

                if ($slot_id > 0 && $target_day === $day) {
                    // UPDATE existing
                    $stmt = $conn->prepare("UPDATE timetables SET class_name=?, section=?, subject_id=?, technology_id=?, is_break=?, break_label=?, staff_id=?, day_of_week=?, start_time=?, end_time=?, room_number=?, color_code=? WHERE id=? AND institution_id=?");
                    $stmt->bind_param("ssiiisisssssii", $class_name, $section, $subject_id, $tech_id, $is_break, $break_label, $staff_id, $target_day, $start, $end, $room, $color, $slot_id, $institution_id);
                } else {
                    // INSERT new
                    $stmt = $conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number, color_code, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("iissiiisisssssi", $institution_id, $active_session_id, $class_name, $section, $subject_id, $tech_id, $is_break, $break_label, $staff_id, $target_day, $start, $end, $room, $color, $_SESSION['user_id']);
                }
                
                if ($stmt->execute()) {
                    $success_count++;
                } else {
                    $error_msgs[] = "DB Error on $target_day: " . $stmt->error;
                }
                $stmt->close();
            }

            if ($success_count > 0) {
                // Resolve Metadata for context-rich logging
                $sub_log = $is_break ? ($break_label ?: 'Break') : 'Unknown Subject';
                if (!$is_break && $subject_id > 0) {
                    $gs = $conn->prepare("SELECT subject_name FROM subjects WHERE id = ?");
                    $gs->bind_param("i", $subject_id);
                    $gs->execute();
                    $sub_log = $gs->get_result()->fetch_assoc()['subject_name'] ?? 'Unknown Subject';
                    $gs->close();
                }

                $tech_log = '';
                if ($tech_id > 0) {
                    $gt = $conn->prepare("SELECT name FROM technologies WHERE id = ?");
                    $gt->bind_param("i", $tech_id);
                    $gt->execute();
                    $tech_log = $gt->get_result()->fetch_assoc()['name'] ?? '';
                    $gt->close();
                }

                $staff_log = 'TBA';
                if ($staff_id > 0) {
                    $gst = $conn->prepare("SELECT name FROM users WHERE id = ?");
                    $gst->bind_param("i", $staff_id);
                    $gst->execute();
                    $staff_log = $gst->get_result()->fetch_assoc()['name'] ?? 'Unknown Staff';
                    $gst->close();
                }

                $time_log = date('h:i A', strtotime($start)) . " - " . date('h:i A', strtotime($end));
                $details = "Subject: $sub_log" . ($tech_log ? " [Tech: $tech_log]" : "") . " | Sec: " . ($section ?: 'Common') . " | Teacher: $staff_log | Time: $time_log";
                
                $full_log = "Saved/Updated $success_count slots for Class: $class_name ($details) on $day";
                if (!empty($repeat_days)) {
                    $full_log .= " (Repeated: " . implode(', ', $repeat_days) . ")";
                }

                logAdminAction($conn, $institution_id, $_SESSION['email'], "TIMETABLE_SAVE", $full_log);
                $conn->commit();

                $msg = ($success_count == 1) ? "Slot saved successfully." : "$success_count slots saved successfully.";
                if (!empty($error_msgs)) $msg .= " Some skipped due to conflicts.";
                jsonResponse('success', $msg);
            } else {
                $conn->rollback();
                jsonResponse('error', "Failed to save any slots. Conflicts: " . implode(", ", $error_msgs));
            }
        } catch (Exception $e) {
            $conn->rollback();
            jsonResponse('error', 'An error occurred: ' . $e->getMessage());
        } finally {
            if ($lock_acquired) {
                $rel_stmt = $conn->prepare("SELECT RELEASE_LOCK(?)");
                $rel_stmt->bind_param("s", $lock_name);
                $rel_stmt->execute();
                $rel_stmt->close();
            }
        }
    }

    if ($action === 'delete_slot') {
        $id = intval($_POST['id']);
        $stmt = $conn->prepare("DELETE FROM timetables WHERE id=? AND institution_id=? AND (session_id = ? OR ? = -1)");
        $stmt->bind_param("iiii", $id, $institution_id, $active_session_id, $active_session_id);
        
        $get_info = $conn->prepare("SELECT t.class_name, t.day_of_week, COALESCE(s.subject_name, t.break_label) as subject_name FROM timetables t LEFT JOIN subjects s ON t.subject_id = s.id WHERE t.id = ?");
        $get_info->bind_param("i", $id);
        $get_info->execute();
        $slot_info = $get_info->get_result()->fetch_assoc();
        $slot_desc = ($slot_info['subject_name'] ?? 'Unknown') . " (" . ($slot_info['class_name'] ?? 'Unknown') . " - " . ($slot_info['day_of_week'] ?? 'Unknown') . ")";

        if ($stmt->execute()) {
            logAdminAction($conn, $institution_id, $_SESSION['email'], "TIMETABLE_DELETE", "Removed timetable slot: $slot_desc (ID: $id)");
            jsonResponse('success', 'Slot removed');
        }
        else jsonResponse('error', 'Delete failed');
        exit;
    }

    if ($action === 'duplicate_slot') {
        $id = intval($_POST['id']);
        $get = $conn->prepare("SELECT t.*, s.subject_name FROM timetables t LEFT JOIN subjects s ON t.subject_id = s.id WHERE t.id=? AND t.institution_id=? AND (t.session_id = ? OR ? = -1)");
        $get->bind_param("iiii", $id, $institution_id, $active_session_id, $active_session_id);
        $get->execute();
        $slot = $get->get_result()->fetch_assoc();
        $get->close();

        if (!$slot) jsonResponse('error', 'Original slot not found');

        // Insert new one (clearing time and staff for setup)
        $ins = $conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $empty_time = '00:00:00';
        $no_staff = NULL;
        $no_room = '';
        
        $dup_subject_id = !empty($slot['subject_id']) && intval($slot['subject_id']) > 0 ? intval($slot['subject_id']) : null;
        $dup_tech_id = !empty($slot['technology_id']) && intval($slot['technology_id']) > 0 ? intval($slot['technology_id']) : null;
        if ($slot['is_break']) {
            $dup_subject_id = null;
            $dup_tech_id = $dup_tech_id > 0 ? $dup_tech_id : null;
        }

        $ins->bind_param("iissiiisissss", 
            $institution_id, 
            $slot['session_id'], 
            $slot['class_name'], 
            $slot['section'],
            $dup_subject_id, 
            $dup_tech_id,
            $slot['is_break'], 
            $slot['break_label'], 
            $no_staff, 
            $slot['day_of_week'], 
            $empty_time, 
            $empty_time, 
            $no_room
        );

        if ($ins->execute()) {
            $subj_name = $slot['subject_name'] ?? ($slot['is_break'] ? $slot['break_label'] : 'Unknown');
            logAdminAction($conn, $institution_id, $_SESSION['email'], "TIMETABLE_DUPLICATE", "Duplicated timetable slot for $subj_name in {$slot['class_name']} (Original ID: $id)");
            jsonResponse('success', 'Slot duplicated successfully');
        }
        else jsonResponse('error', 'Duplication failed: ' . $ins->error);
        exit;
    }


    if ($action === 'copy_timetable') {
        $from_class = $_POST['from_class'];
        $from_section = $_POST['from_section'] ?? '';
        $to_class = $_POST['to_class'];
        $to_section = $_POST['to_section'] ?? '';
        $replace = isset($_POST['replace_existing']) && $_POST['replace_existing'] == '1';
        if ($from_class === $to_class && $from_section === $to_section) {
            jsonResponse('error', 'Source and Target (Class & Section) cannot be exactly the same.');
        }

        // Validate source and target class existence (Issue #4 & #9)
        foreach ([$from_class, $to_class] as $c_name) {
            $class_exists = 0;
            $val_stmt = $conn->prepare("SELECT COUNT(*) FROM students WHERE institution_id = ? AND class_name = ? AND status = 'active'");
            $val_stmt->bind_param("is", $institution_id, $c_name);
            $val_stmt->execute();
            $val_stmt->bind_result($class_exists);
            $val_stmt->fetch();
            $val_stmt->close();

            if ($class_exists == 0) {
                $val_stmt = $conn->prepare("SELECT COUNT(*) FROM subjects WHERE institution_id = ? AND class_name = ?");
                $val_stmt->bind_param("is", $institution_id, $c_name);
                $val_stmt->execute();
                $val_stmt->bind_result($class_exists);
                $val_stmt->fetch();
                $val_stmt->close();
            }

            if ($class_exists == 0) {
                jsonResponse('error', 'Class "' . htmlspecialchars($c_name, ENT_QUOTES, 'UTF-8') . '" does not exist.');
            }
        }

        // Validate section existence if specified (Issue #4 & #9)
        foreach ([['class' => $from_class, 'section' => $from_section], ['class' => $to_class, 'section' => $to_section]] as $item) {
            $c_name = $item['class'];
            $s_name = $item['section'];
            if ($s_name !== '') {
                $sec_exists = 0;
                $val_stmt = $conn->prepare("SELECT COUNT(*) FROM students WHERE institution_id = ? AND class_name = ? AND section = ? AND status = 'active'");
                $val_stmt->bind_param("iss", $institution_id, $c_name, $s_name);
                $val_stmt->execute();
                $val_stmt->bind_result($sec_exists);
                $val_stmt->fetch();
                $val_stmt->close();

                if ($sec_exists == 0) {
                    $val_stmt = $conn->prepare("SELECT COUNT(*) FROM subjects WHERE institution_id = ? AND class_name = ? AND section = ?");
                    $val_stmt->bind_param("iss", $institution_id, $c_name, $s_name);
                    $val_stmt->execute();
                    $val_stmt->bind_result($sec_exists);
                    $val_stmt->fetch();
                    $val_stmt->close();
                }

                if ($sec_exists == 0) {
                    jsonResponse('error', 'Section "' . htmlspecialchars($s_name, ENT_QUOTES, 'UTF-8') . '" does not exist for class "' . htmlspecialchars($c_name, ENT_QUOTES, 'UTF-8') . '".');
                }
            }
        }

        $src_sql = "SELECT t.*, s.subject_name 
                    FROM timetables t
                    LEFT JOIN subjects s ON t.subject_id = s.id
                    WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.class_name = ?";
        
        if ($from_section !== '') {
            $src_sql .= " AND t.section = ?";
            $src_stmt = $conn->prepare($src_sql);
            $src_stmt->bind_param("iiiss", $institution_id, $active_session_id, $active_session_id, $from_class, $from_section);
        } else {
            $src_stmt = $conn->prepare($src_sql);
            $src_stmt->bind_param("iiis", $institution_id, $active_session_id, $active_session_id, $from_class);
        }
        $src_stmt->execute();
        $source_slots = $src_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $src_stmt->close();

        if (empty($source_slots)) {
            jsonResponse('error', 'Source class timetable is empty.');
        }

        $lock_name = "timetable_lock_" . $institution_id . "_" . md5($to_class);
        $lock_acquired = false;
        $conn->begin_transaction();
        
        try {
            $lock_stmt = $conn->prepare("SELECT GET_LOCK(?, 30)"); 
            $lock_stmt->bind_param("s", $lock_name);
            $lock_stmt->execute();
            $lock_res = $lock_stmt->get_result()->fetch_row()[0];
            $lock_stmt->close();

            if ($lock_res != 1) {
                jsonResponse('error', 'System is busy processing this class. Please wait.');
            }
            $lock_acquired = true;

            if ($replace) {
                $del_sql = "DELETE FROM timetables WHERE institution_id=? AND (session_id = ? OR ? = -1) AND class_name=?";
                if ($to_section !== '') {
                    $del_sql .= " AND section=?";
                    $del = $conn->prepare($del_sql);
                    $del->bind_param("iiiss", $institution_id, $active_session_id, $active_session_id, $to_class, $to_section);
                } else {
                    $del = $conn->prepare($del_sql);
                    $del->bind_param("iiis", $institution_id, $active_session_id, $active_session_id, $to_class);
                }
                $del->execute();
            }

            $tgt_subjects = [];
            $sub_map_stmt = $conn->prepare("SELECT id, subject_name FROM subjects WHERE institution_id=? AND class_name=?");
            $sub_map_stmt->bind_param("is", $institution_id, $to_class);
            $sub_map_stmt->execute();
            $sub_map_res = $sub_map_stmt->get_result();
            while ($sr = $sub_map_res->fetch_assoc()) {
                $tgt_subjects[strtolower(trim($sr['subject_name']))] = $sr['id'];
            }
            $sub_map_stmt->close();
            $total_source = count($source_slots);
            $copied_count = 0;
            $skipped_subject = 0;
            $skipped_conflict = 0;
            $check_conflict_stmt_sec = $conn->prepare("SELECT id FROM timetables 
                WHERE institution_id=? AND day_of_week=? 
                AND ((class_name=? AND (section=? OR section IS NULL OR section = '') AND start_time < ? AND end_time > ?)  -- Class/Section Overlap
                  OR (staff_id = ? AND staff_id > 0 AND start_time < ? AND end_time > ?)             -- Teacher Overlap
                  OR (room_number = ? AND room_number != '' AND start_time < ? AND end_time > ?)       -- Room Overlap
                ) LIMIT 1");

            $check_conflict_stmt_all = $conn->prepare("SELECT id FROM timetables 
                WHERE institution_id=? AND day_of_week=? 
                AND ((class_name=? AND start_time < ? AND end_time > ?)  -- Any Class Overlap (for class-wide)
                  OR (staff_id = ? AND staff_id > 0 AND start_time < ? AND end_time > ?) -- Teacher Overlap
                  OR (room_number = ? AND room_number != '' AND start_time < ? AND end_time > ?)       -- Room Overlap
                ) LIMIT 1");

            $ins_stmt = $conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            foreach ($source_slots as $slot) {
                $new_subject_id = $slot['subject_id'];
                if (!$slot['is_break'] && !empty($slot['subject_name'])) {
                    $sub_key = strtolower(trim($slot['subject_name']));
                    if (isset($tgt_subjects[$sub_key])) {
                        $new_subject_id = $tgt_subjects[$sub_key];
                    } else {
                        $new_subject_id = null;
                        $skipped_subject++;
                    }
                }

                $s_staff = intval($slot['staff_id']);
                $new_tech_id = intval($slot['technology_id']);

                if ($slot['is_break']) {
                    $new_subject_id = null;
                    $s_staff = null;
                    $new_tech_id = $new_tech_id > 0 ? $new_tech_id : null;
                } else {
                    $new_subject_id = $new_subject_id > 0 ? $new_subject_id : null;
                    $s_staff = $s_staff > 0 ? $s_staff : null;
                    $new_tech_id = $new_tech_id > 0 ? $new_tech_id : null;
                }

                $s_room = trim($slot['room_number'] ?? '');
                $s_start = $slot['start_time'];
                $s_end = $slot['end_time'];
                $s_day = $slot['day_of_week'];

                if ($to_section !== '') {
                    $check_conflict_stmt_sec->bind_param("isssssisssss", 
                        $institution_id, $s_day, 
                        $to_class, $to_section, $s_end, $s_start,   // class/section overlap
                        $s_staff, $s_end, $s_start,                 // teacher overlap
                        $s_room, $s_end, $s_start                   // room overlap
                    );
                    $check_stmt = $check_conflict_stmt_sec;
                } else {
                    $check_conflict_stmt_all->bind_param("issssisssss", 
                        $institution_id, $s_day, 
                        $to_class, $s_end, $s_start,                  // class overlap
                        $s_staff, $s_end, $s_start,                   // teacher overlap
                        $s_room, $s_end, $s_start                     // room overlap
                    );
                    $check_stmt = $check_conflict_stmt_all;
                }

                $check_stmt->execute();
                if ($check_stmt->get_result()->num_rows > 0) {
                    $skipped_conflict++; 
                    continue; 
                }

                $ins_stmt->bind_param("iissiiisissss", 
                    $institution_id, $active_session_id, $to_class, $to_section, $new_subject_id, $new_tech_id, $slot['is_break'], $slot['break_label'], $s_staff, $slot['day_of_week'], $slot['start_time'], $slot['end_time'], $s_room
                );
                if ($ins_stmt->execute()) {
                    $copied_count++;
                }
            }

            $check_conflict_stmt_sec->close();
            $check_conflict_stmt_all->close();
            $ins_stmt->close();

            $conn->commit();
            
            logAdminAction($conn, $institution_id, $_SESSION['email'], "TIMETABLE_COPY", "Copied timetable from $from_class ($from_section) to $to_class ($to_section). Slots copied: $copied_count");
            $msg = "Successfully copied all $copied_count slots.";
            $st = 'success';
            
            if ($copied_count < $total_source || $skipped_subject > 0) {
                $reasons = [];
                if ($skipped_conflict > 0) $reasons[] = "$skipped_conflict skipped due to scheduling conflicts";
                if ($skipped_subject > 0) $reasons[] = "$skipped_subject copied as 'Need Setup' placeholders due to unmapped subjects in target class";
                
                if ($copied_count == 0) {
                    $st = 'error';
                    $msg = "Copy failed. " . implode(" & ", $reasons);
                } else {
                    $st = 'warning';
                    $msg = "Copied $copied_count slots. " . implode(". ", $reasons);
                }
            }
            jsonResponse($st, $msg);

        } catch (Exception $e) {
            $conn->rollback();
            error_log("Copy Timetable Error: " . $e->getMessage());
            jsonResponse('error', 'An error occurred during copy: ' . $e->getMessage());
        } finally {
            if ($lock_acquired) {
                $rel_stmt = $conn->prepare("SELECT RELEASE_LOCK(?)");
                $rel_stmt->bind_param("s", $lock_name);
                $rel_stmt->execute();
            }
        }
    }

     // 4. DRAG SLOT (Update Day Only)
     if ($action === 'update_slot_drop') {
        $id = intval($_POST['slot_id']);
        // Bug#4 fix — validate new_day against known valid days before using it
        $valid_days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
        $new_day = in_array($_POST['new_day'] ?? '', $valid_days, true) ? $_POST['new_day'] : null;
        if (!$new_day) jsonResponse('error', 'Invalid day specified.');
        
        // 1. Fetch current slot details to validate time
        $q = $conn->prepare("SELECT class_name, start_time, end_time, staff_id, room_number, section, technology_id FROM timetables WHERE id=? AND institution_id=?");
        $q->bind_param("ii", $id, $institution_id);
        $q->execute();
        $res = $q->get_result();
        if ($res->num_rows === 0) jsonResponse('error', 'Slot not found');
        $slot_data = $res->fetch_assoc();
        
        $class_name = $slot_data['class_name'];
        $start = $slot_data['start_time'];
        $end = $slot_data['end_time'];
        $staff_id = $slot_data['staff_id'];
        $room = $slot_data['room_number'];
        $section = $slot_data['section'];
        $tech_id = $slot_data['technology_id'];
        
        // 2. CHECK: Class Overlap on New Day
        $ov_stmt = $conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND class_name=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ? AND (technology_id = ? OR technology_id IS NULL OR ? IS NULL) AND (section = ? OR section IS NULL OR section = '' OR ? IS NULL)");
        $sec_val = $section;
        $ov_stmt->bind_param("issssiiiss", $institution_id, $class_name, $new_day, $end, $start, $id, $tech_id, $tech_id, $sec_val, $sec_val);
        $ov_stmt->execute();
        if ($ov_stmt->get_result()->num_rows > 0) jsonResponse('error', 'Conflict: Class already has a subject at this time on ' . $new_day);

        // 3. CHECK: Teacher Overlap on New Day (if teacher assigned)
        if ($staff_id > 0) {
            $t_stmt = $conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND staff_id=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ?");
            $t_stmt->bind_param("iisssi", $institution_id, $staff_id, $new_day, $end, $start, $id);
            $t_stmt->execute();
            if ($t_stmt->get_result()->num_rows > 0) jsonResponse('error', 'Conflict: Teacher is busy at this time on ' . $new_day);
        }

        // 4. CHECK: Room Overlap on New Day (if room assigned)
        if (!empty($room)) {
             $r_stmt = $conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND room_number=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ?");
             $r_stmt->bind_param("issssi", $institution_id, $room, $new_day, $end, $start, $id);
             $r_stmt->execute();
             if ($r_stmt->get_result()->num_rows > 0) {
                 $room_esc = htmlspecialchars($room, ENT_QUOTES, 'UTF-8');
                 jsonResponse('error', 'Conflict: Room ' . $room_esc . ' is occupied at this time on ' . $new_day);
             }
        }

        $stmt = $conn->prepare("UPDATE timetables SET day_of_week = ? WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("sii", $new_day, $id, $institution_id);
        
        if ($stmt->execute()) {
            // Fetch subject name for log
            $get_sub = $conn->prepare("SELECT t.class_name, COALESCE(s.subject_name, t.break_label) as subject_name FROM timetables t LEFT JOIN subjects s ON t.subject_id = s.id WHERE t.id = ?");
            $get_sub->bind_param("i", $id);
            $get_sub->execute();
            $sub_data = $get_sub->get_result()->fetch_assoc();
            $sub_name = $sub_data['subject_name'] ?? 'Unknown';

            logAdminAction($conn, $institution_id, $_SESSION['email'], "TIMETABLE_MOVE", "Moved slot: $sub_name ({$sub_data['class_name']}) (ID: $id) to $new_day via drag-and-drop."); // nosemgrep
            jsonResponse('success', 'Moved to ' . $new_day);
        }
        else jsonResponse('error', 'Move failed');
        exit;
     }
}

if (!empty($action)) {
    jsonResponse('error', 'Invalid or unrecognized action.');
}
$classes = [];
$c_stmt = $conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status='active' AND class_name != '' AND class_name IS NOT NULL");
$c_stmt->bind_param("i", $institution_id);
$c_stmt->execute();
$c_res = $c_stmt->get_result();
while ($r = $c_res->fetch_assoc()) {
    if (!empty(trim($r['class_name']))) {
        $classes[] = trim($r['class_name']);
    }
}

// Fetch Technologies for Filter
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

// Fetch ALL assigned technologies for the user
$user_tech_ids = [];
if (!empty($_SESSION['user_id'])) {
    $tech_stmt = $conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
    $tech_stmt->bind_param("i", $_SESSION['user_id']);
    $tech_stmt->execute();
    $tech_res = $tech_stmt->get_result();
    while ($t_row = $tech_res->fetch_assoc()) {
        $user_tech_ids[] = intval($t_row['technology_id']);
    }
    $tech_stmt->close();
}

// Legacy fallback
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : ($_SESSION['technology_id'] ?? 0);

$technologies = [];
if ($is_restricted_role && !empty($user_tech_ids)) {
    $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
    $tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                   FROM technologies t 
                   JOIN departments d ON t.dept_id = d.id 
                   WHERE d.institution_id = ? AND t.id IN ($tech_ph)
                   ORDER BY d.name, t.name";
    if ($stmt = $conn->prepare($tech_query)) {
        $stmt->bind_param("i" . str_repeat("i", count($user_tech_ids)), $institution_id, ...$user_tech_ids);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && $row = $result->fetch_assoc()) {
            $technologies[] = $row;
        }
        $stmt->close();
    }
} else {
    $tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                   FROM technologies t 
                   JOIN departments d ON t.dept_id = d.id 
                   WHERE d.institution_id = ? 
                   ORDER BY d.name, t.name";
    if ($stmt = $conn->prepare($tech_query)) {
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && $row = $result->fetch_assoc()) {
            $technologies[] = $row;
        }
        $stmt->close();
    }
}

// Fix: Also fetch classes that have subjects but maybe no students yet
$sub_c_stmt = $conn->prepare("SELECT DISTINCT class_name FROM subjects WHERE institution_id = ? AND class_name != '' AND class_name IS NOT NULL");
$sub_c_stmt->bind_param("i", $institution_id);
$sub_c_stmt->execute();
$sub_c_res = $sub_c_stmt->get_result();
while ($r = $sub_c_res->fetch_assoc()) {
    $cname = trim($r['class_name']);
    if (!empty($cname) && !in_array($cname, $classes)) {
        $classes[] = $cname;
    }
}
natsort($classes);
$classes = array_values($classes);

$subjects = [];
$sub_stmt = $conn->prepare("SELECT id, subject_name, class_name, section, technology_id FROM subjects WHERE institution_id = ? ORDER BY subject_name");
$sub_stmt->bind_param("i", $institution_id);
$sub_stmt->execute();
$sub_res = $sub_stmt->get_result();
while ($r = $sub_res->fetch_assoc()) $subjects[] = $r;

$staff = [];
$st_stmt = $conn->prepare("SELECT id, name FROM users WHERE institution_id = ? AND role = 'staff' ORDER BY name");
$st_stmt->bind_param("i", $institution_id);
$st_stmt->execute();
$st_res = $st_stmt->get_result();
while ($r = $st_res->fetch_assoc()) $staff[] = $r;

// VIEW LOGIC
$view_mode = $_GET['view'] ?? 'class'; // 'class', 'teacher', or 'availability'
$selected_class = $_GET['class'] ?? ($classes[0] ?? '');
$selected_section = $_GET['section'] ?? '';
$selected_teacher = $_GET['teacher'] ?? '';
if ($view_mode === 'teacher' && empty($selected_teacher) && !empty($staff)) {
    $selected_teacher = $staff[0]['id'];
}
$selected_technology = intval($_GET['technology'] ?? 0);

// Default technology if not set and available
if ($selected_technology === 0 && !empty($technologies)) {
    $selected_technology = $technologies[0]['id'];
}
$availability_day = $_GET['day'] ?? date('l'); 

// Fetch valid sections for this class
$sections = [];
if ($view_mode === 'class' && !empty($selected_class)) {
    $sec_stmt = $conn->prepare("SELECT DISTINCT section FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND class_name = ? AND section IS NOT NULL AND section != ''");
    $sec_stmt->bind_param("iiis", $institution_id, $active_session_id, $active_session_id, $selected_class);
    $sec_stmt->execute();
    $sec_res = $sec_stmt->get_result();
    while ($r = $sec_res->fetch_assoc()) $sections[] = $r['section'];
    
    $sec_stmt2 = $conn->prepare("SELECT DISTINCT section FROM subjects WHERE institution_id = ? AND class_name = ? AND section IS NOT NULL AND section != ''");
    $sec_stmt2->bind_param("is", $institution_id, $selected_class);
    $sec_stmt2->execute();
    $sec_res2 = $sec_stmt2->get_result();
    while ($r = $sec_res2->fetch_assoc()) {
        if (!in_array($r['section'], $sections)) $sections[] = $r['section'];
    }
    natsort($sections);
    $sections = array_values($sections);
    
    // Auto-select first section if not specified
    if (empty($selected_section) && !empty($sections)) {
        $selected_section = $sections[0];
    }
}

$entries = [];
$avail_entries = [];
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$today_day = date('l'); 

if ($view_mode === 'availability') {
    $sql = "SELECT t.*, s.subject_name, u.name as teacher_name 
            FROM timetables t 
            LEFT JOIN subjects s ON t.subject_id = s.id 
            LEFT JOIN users u ON t.staff_id = u.id 
            WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.day_of_week = ?
            ORDER BY u.name, t.start_time";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iiis", $institution_id, $active_session_id, $active_session_id, $availability_day);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $staff_id = $r['staff_id'];
        if ($r['is_break'] && (empty($staff_id) || $staff_id == 0)) {
            foreach ($staff as $st) {
                $cloned_r = $r;
                $cloned_r['staff_id'] = $st['id'];
                $avail_entries[$st['id']][] = $cloned_r;
            }
        } else {
            $avail_entries[$staff_id][] = $r;
        }
    }
} elseif (($view_mode === 'class' && !empty($selected_class)) || ($view_mode === 'teacher' && !empty($selected_teacher))) {
    $sql = "SELECT t.*, s.subject_name, u.name as teacher_name 
            FROM timetables t 
            LEFT JOIN subjects s ON t.subject_id = s.id 
            LEFT JOIN users u ON t.staff_id = u.id 
            WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1)";
    
    $params = [$institution_id, $active_session_id, $active_session_id];
    $types = "iii";

    if ($view_mode === 'class') {
        $sql .= " AND t.class_name = ?";
        $params[] = $selected_class;
        $types .= "s";
        
        if ($selected_section !== '') {
            $sql .= " AND (t.section = ? OR t.section IS NULL OR t.section = '')";
            $params[] = $selected_section;
            $types .= "s";
        }
    } else {
        $sql .= " AND t.staff_id = ?";
        $params[] = $selected_teacher;
        $types .= "i";
    }

    if ($selected_technology > 0) {
        $sql .= " AND (t.technology_id = ? OR s.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL OR s.technology_id = 0 OR s.technology_id IS NULL)";
        $params[] = $selected_technology;
        $params[] = $selected_technology;
        $types .= "ii";
    } elseif ($is_restricted_role && !empty($user_tech_ids)) {
        $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
        $sql .= " AND (t.technology_id IN ($tech_ph) OR s.technology_id IN ($tech_ph) OR t.technology_id = 0 OR t.technology_id IS NULL OR s.technology_id = 0 OR s.technology_id IS NULL)";
        foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
        foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
    }

    $sql .= " ORDER BY t.start_time";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $count = $res->num_rows;
    while ($r = $res->fetch_assoc()) {
        $db_day = ucfirst(strtolower(trim($r['day_of_week'])));
        $entries[$db_day][] = $r;
    }
}
?>
<?php if (!$isAjax):  ?>
<!DOCTYPE html>
<html lang="en">
<?php endif; ?>
<head>
    <meta charset="UTF-8">
    <title>Institutional Timetable</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.14.0/Sortable.min.js" integrity="sha512-zYXldzJsDrNKV+odAwFYiDXV2Cy37cwizT+NkuiPGsa9X1dOz04eHvUWVuxaJ299GvcJT31ug2zO4itXBjFx4w==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <?php if (!$isAjax): ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <?php endif; ?>
    <?php 
    $css_ver = '1.0.0';
    if (file_exists('assets/css/student_owner_portal.css')) {
        $css_ver = filemtime('assets/css/student_owner_portal.css');
    }
    ?>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo $css_ver; ?>">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :host, .container-fluid, .modal-content {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
        }

        body { background-color: #f8fafc; min-height: 100vh; font-family: 'Plus Jakarta Sans', sans-serif; }
        
        .head-header {
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #1e293b;
        }

        .glass-panel {
            background: rgba(255, 255, 255, 0.7);
            backdrop-filter: blur(15px);
            -webkit-backdrop-filter: blur(15px);
            border: 1px solid rgba(255, 255, 255, 0.4);
            border-radius: 24px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.03);
            display: flex;
            flex-direction: column;
        }
        
        .day-header {
            text-align: center; padding: 8px 4px; font-weight: 800;
            background: rgba(248, 250, 252, 0.5); color: #475569; font-size: 0.75rem;
            border-bottom: 1px solid rgba(226, 232, 240, 0.6); text-transform: uppercase; letter-spacing: 0.5px;
        }
        .day-header.today { background: rgba(79, 70, 229, 0.05); color: #4f46e5; border-bottom-color: rgba(79, 70, 229, 0.2); }
        
        .slot-container { padding: 8px; flex-grow: 1; background: transparent; min-height: 120px; }

        .tt-card {
            background: var(--slot-bg, #ffffff);
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px 8px;
            margin-bottom: 8px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.03);
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: grab;
            position: relative;
        }
        .tt-card:active { cursor: grabbing; transform: scale(0.98); }
        
        .tt-time { font-size: 0.6rem; font-weight: 700; color: #64748b; margin-bottom: 2px; display: block; letter-spacing: 0.01em; }
        .tt-subject { font-size: 0.8rem; font-weight: 800; color: var(--slot-color, #1e293b); margin-bottom: 4px; line-height: 1.15; word-break: break-word; }
        .tt-details { font-size: 0.65rem; color: #64748b; font-weight: 600; display: flex; flex-direction: column; gap: 1px; }
        
        .tt-card.is-break {
            --slot-color: #b45309;
            --slot-bg: #fffcf0;
            border: 1px solid #fde68a;
            text-align: center;
        }
        .tt-card.is-break .tt-subject {
            color: #b45309;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
        .tt-card.is-break .tt-time { color: #d97706; }
        .tt-card.is-break .tt-details { display: none; }

        /* Auto-generated placeholder slots — need teacher & time setup */
        .tt-card.needs-setup {
            --slot-color: #c05800;
            --slot-bg: #fff8f0;
            border: 1px dashed #fd7e14;
            animation: pulse-border 2s ease-in-out infinite;
        }
        .tt-card.needs-setup .tt-subject { color: #c05800; }
        .tt-card.needs-setup::after {
            content: '\2699 Needs Setup';
            display: block;
            font-size: 0.65rem;
            color: var(--slot-color, #fd7e14);
            font-weight: 700;
            margin-top: 4px;
            letter-spacing: 0.5px;
        }
        @keyframes pulse-border {
            0%, 100% { border-color: #fd7e14; box-shadow: none; }
            50% { border-color: #ffc078; box-shadow: 0 0 6px rgba(253,126,20,0.3); }
        }

        /* Context Menu Styles */
        #tt-context-menu {
            display: none;
            position: fixed;
            z-index: 10000;
            background: white;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
            border: 1px solid rgba(0,0,0,0.05);
            min-width: 160px;
            overflow: hidden;
            animation: ttFadeIn 0.2s ease;
        }
        @keyframes ttFadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        #tt-context-menu .dropdown-item {
            padding: 10px 16px;
            font-size: 0.9rem;
            font-weight: 600;
            color: #475569;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: all 0.2s;
            cursor: pointer;
        }
        #tt-context-menu .dropdown-item i { color: #3B82F6; }
        #tt-context-menu .dropdown-item:hover {
            background-color: #F8FAFC;
            color: #0F172A;
            padding-left: 20px;
        }

        /* Availability Heatmap Styles */
        .availability-grid {
            display: grid;
            grid-template-columns: 150px repeat(12, 1fr);
            gap: 1px;
            background: #e2e8f0;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        @media (max-width: 768px) {
            .availability-grid {
                grid-template-columns: 100px repeat(12, 60px);
            }
            .card-header h5 { font-size: 1rem; }
            .card-header h5 i { font-size: 1.2rem !important; }
        }
        .avail-cell {
            background: white;
            padding: 8px 4px;
            min-height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            text-align: center;
        }
        .avail-header {
            background: #f8fafc;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
            font-size: 0.65rem;
            letter-spacing: 0.05em;
        }
        .avail-teacher {
            justify-content: flex-start;
            font-weight: 600;
            color: #1e293b;
            padding-left: 12px;
            background: #f8fafc;
            border-right: 2px solid #e2e8f0;
            font-size: 0.8rem;
        }
        .avail-slot-busy {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            margin: 1px;
            border-radius: 4px;
            font-weight: 600;
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
        }
        .avail-slot-busy:hover { transform: scale(1.02); }
        .avail-slot-free {
            color: #94a3b8;
            font-weight: 400;
        }
        .avail-slot-break {
            background: #fffbeb;
            color: #b45309;
            border: 1px solid #fde68a;
        }

        /* ── Modals Premium ───── */
        .modal-card { border: none; border-radius: 24px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.15); overflow: hidden; }
        .modal-header-clean { padding: 20px 24px; border-bottom: 1px solid #f1f5f9; display: flex; align-items: center; justify-content: space-between; }
        .modal-header-clean h5 { font-weight: 800; font-size: 1.15rem; color: #1e293b; margin: 0; letter-spacing: -0.01em; }
        .modal-body-clean { padding: 24px; }
        .modal-footer-clean { padding: 16px 24px; background: #f8fafc; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 12px; }

        .form-label-sm { font-size: 0.82rem; font-weight: 700; color: #475569; margin-bottom: 6px; display: block; text-transform: uppercase; letter-spacing: 0.02em; }
        .form-control-clean, .form-select-clean {
            background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 10px 14px;
            font-size: 0.9rem; color: #1e293b; width: 100%; transition: all 0.2s;
        }
        .form-control-clean:focus, .form-select-clean:focus { border-color: #4f46e5; background: #fff; box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1); outline: none; }
        
        .btn-modal-primary { background: #4f46e5; color: #fff; border: none; border-radius: 12px; padding: 10px 24px; font-weight: 700; font-size: 0.9rem; transition: all 0.2s; cursor: pointer; }
        .btn-modal-primary:hover { background: #4338ca; color: #fff; transform: translateY(-1px); }
        .btn-modal-cancel { background: #fff; color: #64748b; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 10px 20px; font-weight: 700; font-size: 0.9rem; transition: all 0.2s; cursor: pointer; }
        .btn-modal-cancel:hover { background: #f8fafc; color: #1e293b; }

        @media print {
            @page { size: landscape; margin: 0.5cm; }
            body { 
                background: white; 
                -webkit-print-color-adjust: exact; 
                print-color-adjust: exact; 
            }
            
            .sidebar, .navbar, .btn-print-hide, .action-btns, form, .floating-add-btn, .view-toggle, .school-select { display: none !important; }
            
            .container-fluid { padding: 0 !important; margin: 0 !important; width: 100% !important; max-width: none !important; }
            .row.g-3 { display: flex !important; flex-wrap: nowrap !important; overflow: visible !important; gap: 0 !important; }
            
            .print-header-text { display: inline-block !important; margin-left: 10px; font-size: 1.5rem; font-weight: bold; }
            h2 { font-size: 24px !important; margin-bottom: 20px !important; text-align: center; width: 100%; border-bottom: 2px solid #333; padding-bottom: 10px; }
            
            .col { 
                flex: 1 !important; 
                border: 1px solid #ccc; 
                border-left: none;
            }
            .col:first-child { border-left: 1px solid #ccc; }
            
            .glass-panel { border: none !important; box-shadow: none !important; border-radius: 0 !important; }
            
            .day-header { 
                background: #f0f0f0 !important; 
                color: #000 !important;
                border-bottom: 1px solid #ccc !important;
                font-size: 14px !important;
                padding: 5px !important;
            }
            
            .tt-card { 
                border: 1px solid #eee !important;
                break-inside: avoid;
                margin-bottom: 5px !important;
                box-shadow: none !important;
            }
            
            .empty-state { display: none !important; }
        }

        .view-toggle {
            background: #f1f5f9;
            border-radius: 50px;
            padding: 4px;
            display: inline-flex;
            gap: 2px;
        }
        .view-toggle .btn {
            border: none;
            font-size: 0.8rem;
            font-weight: 700;
            color: #64748b;
            padding: 8px 18px;
            border-radius: 50px;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .view-toggle .btn.active {
            background: #fff;
            color: #4f46e5;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }

        .school-select {
            background: #fff !important; 
            padding: 8px 18px !important; 
            border-radius: 50px !important; 
            font-size: 0.85rem; 
            color: #1e293b; 
            font-weight: 600;
            border: 1.5px solid #e2e8f0;
            transition: all 0.2s;
            appearance: none !important;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%234f46e5' stroke-linecap='round' stroke-linejoin='round' stroke-width='2.5' d='m2 5 6 6 6-6'/%3e%3c/svg%3e") !important;
            background-repeat: no-repeat !important;
            background-position: right 14px center !important;
            background-size: 10px 6px !important;
        }
        .school-select:focus {
            border-color: #4f46e5;
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1);
        }

        .action-btn {
            width: 42px; height: 42px;
            display: flex; align-items: center; justify-content: center;
            border-radius: 50%; border: 1.5px solid #e2e8f0;
            background: #fff; color: #64748b; transition: all 0.2s;
        }
        .action-btn:hover { background: #f8fafc; color: #4f46e5; border-color: #4f46e5; }
        
        .floating-add-btn { 
            position: fixed; bottom: 40px; right: 40px; width: 60px; height: 60px; 
            border-radius: 50%; background: #4f46e5; color: #fff; display: flex; 
            align-items: center; justify-content: center; font-size: 1.4rem; 
            box-shadow: 0 10px 20px -5px rgba(79, 70, 229, 0.4); border: none; 
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275); z-index: 1000; 
        }
        .floating-add-btn:hover { transform: translateY(-4px); background: #4338ca; color: #fff; box-shadow: 0 15px 25px -5px rgba(79, 70, 229, 0.5); }
        .floating-add-btn:active { transform: scale(0.95); }
        @media (max-width: 992px) { 
            .floating-add-btn { width: 56px; height: 56px; font-size: 1.5rem; } 
        }

        @media (max-width: 576px) {
            .view-toggle { width: 100%; justify-content: space-around; }
            .view-toggle .btn { flex: 1; text-align: center; padding: 8px 5px; font-size: 0.7rem; }
            #filterForm { width: 100%; flex-wrap: wrap; gap: 8px; }
            .school-select { width: 100% !important; margin: 0 !important; }
            .head-header { font-size: 1.5rem; }
            .head-header i { font-size: 1.5rem !important; }
        }

        /* Loading Overlay for D&D */
        #timetable-loading {
            position: fixed; inset: 0; background: rgba(255,255,255,0.7);
            z-index: 9999; display: none; align-items: center; justify-content: center;
        }

        /* Mobile Adjustments */
        @media (max-width: 992px) {
            .mobile-tabs-scroll {
                display: flex !important;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
                background: #fff;
                padding: 12px 10px;
                border-bottom: 2px solid #f1f5f9;
                margin-bottom: 15px;
                gap: 8px;
                position: sticky;
                top: 0;
                z-index: 98;
                scrollbar-width: none; /* Hide scrollbar Firefox */
            }
            .mobile-tabs-scroll::-webkit-scrollbar { display: none; } /* Hide scrollbar Chrome/Safari */
            
            /* Visual cue for more tabs */
            .mobile-tabs-scroll::after {
                content: '';
                position: absolute;
                right: 0;
                top: 0;
                bottom: 0;
                width: 30px;
                background: linear-gradient(to right, transparent, rgba(255,255,255,0.8));
                pointer-events: none;
            }

            .mobile-tab-btn {
                padding: 10px 20px;
                border-radius: 12px;
                background: #f8fafc;
                color: #64748b;
                white-space: nowrap;
                font-size: 0.85rem;
                font-weight: 700;
                border: 1px solid #e2e8f0;
                cursor: pointer;
                transition: all 0.2s;
            }
            .mobile-tab-btn.active {
                background: #3b82f6;
                color: #fff;
                border-color: #3b82f6;
                box-shadow: 0 4px 10px rgba(59, 130, 246, 0.3);
            }
            .weekday-name { font-size: 0.9rem; }

            .timetable-day-col {
                display: none !important;
                width: 100% !important;
                min-width: 100% !important;
                max-width: 100% !important;
                padding: 0 !important;
            }
            .timetable-day-col.active {
                display: block !important;
            }
            /* Hide redundant header on mobile */
            .day-header { display: none !important; }
            
            .timetable-grid {
                overflow-x: visible !important;
                flex-wrap: wrap !important;
                margin: 0 !important;
            }
            .slot-container { padding: 15px 10px; }
            .tt-card { margin-bottom: 12px; border-radius: 12px; padding: 12px 15px; }
            .tt-subject { font-size: 1rem; }
        }
        @media (min-width: 993px) {
            .mobile-tabs-scroll { display: none !important; }
        }

        /* Custom Scrollbar for Timetable Grid */
        .timetable-scroll-wrapper {
            overflow-x: auto;
            overflow-y: hidden;
            padding-bottom: 10px;
            margin-bottom: 10px;
            scroll-behavior: smooth;
            border-radius: 12px;
        }
        .timetable-scroll-wrapper::-webkit-scrollbar {
            height: 10px;
        }
        .timetable-scroll-wrapper::-webkit-scrollbar-track {
            background: #f8fafc;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
        }
        .timetable-scroll-wrapper::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 10px;
            border: 2px solid #f8fafc;
        }
        .timetable-scroll-wrapper::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        /* Hide Ghost Selection Elements (Potential template artifacts/DataTable leaks) */
        .selection-info, .multi-select-actions, [class*="selected-count"], .dt-checkboxes-cell, .dt-checkboxes-select-all {
            display: none !important;
        }
        /* Force hide anything fixed at bottom left that isn't supposed to be there */
        body > div[style*="fixed"][style*="bottom"][style*="left"],
        .body-wrapper > div[style*="fixed"][style*="bottom"][style*="left"],
        #main-wrapper > div[style*="fixed"][style*="bottom"][style*="left"] {
            display: none !important;
        }
    </style>
    <script>
        // Ghost Hunter: Remove any "Selected" count widgets that leak from the parent template
        document.addEventListener('DOMContentLoaded', function() {
            const huntGhosts = () => {
                const elements = document.querySelectorAll('div, span, p');
                elements.forEach(el => {
                    if (el.innerText && el.innerText.includes('Selected') && el.innerText.length < 20) {
                        // Check if it's a floating widget (fixed or absolute)
                        const style = window.getComputedStyle(el);
                        if (style.position === 'fixed' || style.position === 'absolute') {
                            el.style.display = 'none';
                        }
                    }
                });
            };
            huntGhosts();
            setTimeout(huntGhosts, 1000); // Repeat after load for AJAX late-comers
        });
    </script>
</head>
<body>
    <div id="timetable-loading">
        <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
    </div>
<?php if (!$isAjax): ?>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
<?php endif; ?>

<div class="container-fluid px-4 pt-4">
    <?php if ($active_session_id === 0): ?>
        <div class="alert alert-warning border-0 shadow-sm rounded-4 p-3 mb-4 d-flex align-items-center gap-3">
            <i class="fas fa-exclamation-triangle text-warning" style="font-size: 1.5rem;"></i>
            <div>
                <h6 class="alert-heading mb-1 fw-bold">Active Session Not Configured!</h6>
                <p class="mb-0 text-muted" style="font-size: 0.85rem;">Your institution has not set an active academic session. Timetable slots might not display correctly. Please go to Institutional Settings to configure one.</p>
            </div>
        </div>
    <?php endif; ?>

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-0">
                <i class="fas fa-calendar-alt text-primary" style="font-size: 1.8rem;"></i>
                Timetable
                <span class="d-none d-print-inline print-header-text">
                    - <?php echo $view_mode === 'class' ? 'Class '.htmlspecialchars($selected_class) : htmlspecialchars($staff[array_search($selected_teacher, array_column($staff, 'id'))]['name'] ?? 'Teacher'); ?>
                </span>
            </h2>
            <div class="d-flex align-items-center gap-2 mt-1 justify-content-center justify-content-md-start" style="color: #0ea5e9; font-weight: 500; font-size: 0.9rem;">
                <i class="fas fa-calendar-alt"></i>
                <span>Session Specific: Only current session.</span>
            </div>
        </div>
        
        <div class="d-flex gap-3 align-items-center flex-wrap btn-print-hide justify-content-center justify-content-md-end">
            <!-- View Toggle -->
            <div class="view-toggle justify-content-center">
                <button type="button" class="btn btn-sm js-switch-view <?php echo $view_mode=='class'?'active':''; ?>" data-view="class" aria-pressed="<?php echo $view_mode=='class'?'true':'false'; ?>">Class</button>
                <button type="button" class="btn btn-sm js-switch-view <?php echo $view_mode=='teacher'?'active':''; ?>" data-view="teacher" aria-pressed="<?php echo $view_mode=='teacher'?'true':'false'; ?>">Teacher</button>
                <button type="button" class="btn btn-sm js-switch-view <?php echo $view_mode=='availability'?'active':''; ?>" data-view="availability" aria-pressed="<?php echo $view_mode=='availability'?'true':'false'; ?>">
                    <i class="fas fa-fire me-1"></i>Heatmap
                </button>
            </div>
            
            <!-- Separator -->
            <div class="d-none d-md-block" style="border-left: 1px solid #e2e8f0; height: 24px; margin: 0 4px;"></div>

            <!-- Filter Dropdown -->
            <form method="GET" id="filterForm" class="d-flex align-items-center flex-wrap justify-content-center gap-2">
                <input type="hidden" name="view" value="<?php echo htmlspecialchars($view_mode); ?>">
                
                <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
                    <select name="technology" class="form-select school-select w-auto js-tt-filter" data-filter="technology" aria-label="Select Technology">
                        <option value="0"><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Technologies'; ?></option>
                        <?php foreach ($technologies as $tech): ?>
                            <option value="<?php echo $tech['id']; ?>" <?php echo ($selected_technology == $tech['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($tech['tech_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <?php if ($view_mode === 'class'): ?>
                    <select name="class" class="form-select school-select w-auto js-tt-filter" data-filter="class" aria-label="Select Class">
                        <?php foreach ($classes as $cls): ?>
                            <option value="<?php echo htmlspecialchars($cls); ?>" <?php echo $selected_class === $cls ? 'selected' : ''; ?>><?php echo htmlspecialchars($cls); ?></option>
                        <?php endforeach; ?>
                    </select>

                    <?php if (!empty($selected_class) && !empty($sections)): ?>
                        <select name="section" class="form-select school-select section-select w-auto ms-md-2 js-tt-filter" data-filter="section" aria-label="Select Section">
                            <?php foreach ($sections as $sec): ?>
                                <option value="<?php echo htmlspecialchars($sec); ?>" <?php echo $selected_section === $sec ? 'selected' : ''; ?>>Section <?php echo htmlspecialchars($sec); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                <?php elseif ($view_mode === 'teacher'): ?>
                    <select name="teacher" class="form-select school-select w-auto js-tt-filter" data-filter="teacher" aria-label="Select Teacher">
                        <?php foreach ($staff as $st): ?>
                            <option value="<?php echo $st['id']; ?>" <?php echo $selected_teacher == $st['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($st['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: // Availability Heatmap ?>
                    <select name="day" class="form-select school-select w-auto js-tt-filter" data-filter="day" aria-label="Select Day">
                        <?php foreach ($days as $d): ?>
                            <option value="<?php echo $d; ?>" <?php echo $availability_day === $d ? 'selected' : ''; ?>><?php echo $d; ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </form>
            
            <?php if ($can_edit): ?>
                
                <button class="action-btn js-print-timetable" title="Print Timetable" aria-label="Print Timetable">
                    <i class="fas fa-print" aria-hidden="true"></i>
                </button>
                
                <?php if ($view_mode === 'class' && !empty($selected_class)): ?>                <button class="action-btn js-open-copy-modal" title="Copy Timetable" aria-label="Copy Timetable">
                    <i class="far fa-copy" aria-hidden="true"></i>
                </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>

    </div>

    <!-- Floating Action Button (Universal) -->
    <?php if ($can_edit && $view_mode === 'class' && !empty($selected_class)): ?>
    <button class="floating-add-btn shadow-lg js-open-slot-modal" title="Add New Slot">
        <i class="fas fa-plus"></i>
    </button>
    <?php endif; ?>

    <!-- Mobile Tabs -->
    <div class="mobile-tabs-scroll btn-print-hide" role="tablist">
        <?php foreach ($days as $idx => $day): ?>
            <button class="mobile-tab-btn js-show-day <?php echo ($day === $today_day) || ($idx===0 && !in_array($today_day, $days)) ? 'active' : ''; ?>"
                    data-day="<?php echo $day; ?>"
                    role="tab"
                    id="tab-<?php echo $day; ?>"
                    aria-controls="col-<?php echo $day; ?>"
                    aria-selected="<?php echo ($day === $today_day) || ($idx===0 && !in_array($today_day, $days)) ? 'true' : 'false'; ?>">
                <?php echo $day; ?>
            </button>
        <?php endforeach; ?>
    </div>

    <!-- Timetable Grid -->
    <?php if ($view_mode === 'availability'): ?>
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-5">
            <div class="card-header bg-white py-3 border-bottom">
                <h5 class="mb-0 fw-bold d-flex flex-column flex-sm-row align-items-center align-items-sm-start gap-2">
                    <i class="fas fa-users-cog text-primary"></i>
                    <span>Staff Availability Heatmap: <?php echo $availability_day; ?></span>
                </h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <div class="availability-grid">
                        <!-- Time Header -->
                        <div class="avail-cell avail-header avail-teacher">Teacher</div>
                        <?php for($h=8; $h<=19; $h++): $time = date('h A', strtotime("$h:00:00")); ?>
                            <div class="avail-cell avail-header"><?php echo $time; ?></div>
                        <?php endfor; ?>

                        <!-- Teacher Rows -->
                        <?php foreach($staff as $st): ?>
                            <div class="avail-cell avail-teacher"><?php echo htmlspecialchars($st['name']); ?></div>
                            <?php 
                            for($h=8; $h<=19; $h++): 
                                $start_limit = sprintf('%02d:00:00', $h);
                                $end_limit = sprintf('%02d:00:00', $h+1);
                                $busy_slot = null;
                                
                                if (isset($avail_entries[$st['id']])) {
                                    foreach($avail_entries[$st['id']] as $aslot) {
                                        // Overlap check
                                        if ($aslot['start_time'] < $end_limit && $aslot['end_time'] > $start_limit) {
                                            $busy_slot = $aslot;
                                            break;
                                        }
                                    }
                                }
                                ?>
                                <div class="avail-cell">
                                    <?php if ($busy_slot): ?>
                                        <div class="avail-slot-busy <?php echo $busy_slot['is_break'] ? 'avail-slot-break' : ''; ?>" title="<?php echo htmlspecialchars($busy_slot['class_name'] . ' - ' . ($busy_slot['is_break'] ? $busy_slot['break_label'] : $busy_slot['subject_name'])); ?> (<?php echo date('h:i A', strtotime($busy_slot['start_time'])) . ' - ' . date('h:i A', strtotime($busy_slot['end_time'])); ?>)">
                                            <div class="d-flex flex-column lh-1">
                                                <span class="mb-1"><?php echo $busy_slot['is_break'] ? 'Break' : htmlspecialchars($busy_slot['class_name']); ?></span>
                                                <small style="font-size: 0.6rem; font-weight: 700;"><?php echo date('g:i', strtotime($busy_slot['start_time'])) . '-' . date('g:i A', strtotime($busy_slot['end_time'])); ?></small>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <span class="avail-slot-free">Free</span>
                                    <?php endif; ?>
                                </div>
                            <?php endfor; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php elseif ( ($view_mode=='class' && empty($selected_class)) || ($view_mode=='teacher' && empty($selected_teacher)) ): ?>
        <div class="text-center py-5">
            <h4 class="text-muted mt-3">Select a <?php echo ucfirst($view_mode); ?> to view schedule.</h4>
        </div>
    <?php else: ?>
        <div class="timetable-scroll-wrapper">
            <div class="timetable-grid d-flex gap-2" style="padding-bottom: 10px;">
                <?php foreach ($days as $day): $is_today = ($day === $today_day); ?>
                <div class="timetable-day-col <?php echo $is_today ? 'active' : ''; ?>" id="col-<?php echo $day; ?>" style="min-width: 0; flex: 1 1 0;" role="tabpanel" aria-labelledby="tab-<?php echo $day; ?>">
                    <div class="glass-panel p-0 h-100">
                    <div class="day-header <?php echo $is_today ? 'today' : ''; ?>"><?php echo $day; ?></div>
                    <div class="slot-container" id="day-<?php echo $day; ?>" data-day="<?php echo $day; ?>" aria-label="Schedule for <?php echo $day; ?>">
                        <?php if (isset($entries[$day]) && !empty($entries[$day])): ?>
                            <?php foreach ($entries[$day] as $slot): ?>
                                <?php 
                                $card_classes = 'tt-card';
                                $has_no_time = (empty($slot['start_time']) || $slot['start_time'] === '00:00:00');
                                $card_style = '';
                                if (!empty($slot['color_code'])) {
                                    $card_style = 'style="--slot-color: ' . $slot['color_code'] . '; --slot-bg: ' . $slot['color_code'] . '0f;"';
                                }
                                
                                $is_needs_setup = (!$slot['is_break'] && $has_no_time);
                                if ($slot['is_break']) {
                                    $card_classes .= ' is-break';
                                } elseif ($is_needs_setup) {
                                    $card_classes .= ' needs-setup';
                                }
                                ?>
                                <div class="<?php echo $card_classes; ?> js-open-slot-edit" data-id="<?php echo $slot['id']; ?>" <?php echo $card_style; ?> data-json="<?php echo htmlspecialchars(json_encode($slot), ENT_QUOTES, 'UTF-8'); ?>" role="listitem">
                                    <div class="d-flex justify-content-between align-items-start mb-1 gap-1 flex-wrap">
                                        <?php if (!$is_needs_setup): ?>
                                        <span class="tt-time mb-0" style="white-space: nowrap;">
                                            <?php if ($has_no_time): ?>
                                                <i class="fas fa-clock me-1"></i> Time Not Set
                                            <?php else: ?>
                                                <?php echo date('h:i A', strtotime($slot['start_time'])); ?> - 
                                                <?php echo date('h:i A', strtotime($slot['end_time'])); ?>
                                            <?php endif; ?>
                                        </span>
                                        <?php endif; ?>
                                        <?php if (!empty($slot['section'])): ?>
                                            <span class="badge bg-primary px-1 py-1" style="font-size: 0.6rem; opacity: 0.85;">
                                                Sec <?php echo htmlspecialchars($slot['section']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="tt-subject">
                                        <?php if ($slot['is_break']): ?><i class="fas fa-mug-hot"></i><?php endif; ?>
                                        <?php echo $slot['is_break'] ? htmlspecialchars($slot['break_label']) : htmlspecialchars($slot['subject_name']); ?>
                                    </div>
                                    <div class="tt-details">
                                        <?php if(!$slot['is_break']): ?>
                                            <?php if($view_mode !== 'teacher'): ?>
                                                <div><?php echo htmlspecialchars($slot['teacher_name'] ?? 'TBA'); ?></div>
                                            <?php else: ?>
                                                <div class="fw-bold"><?php echo htmlspecialchars($slot['class_name']); ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($slot['room_number'])): ?>
                                                <div>Rm: <?php echo htmlspecialchars($slot['room_number']); ?></div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="d-flex flex-column align-items-center justify-content-center py-5 text-muted opacity-50 empty-state">
                                <i class="fas fa-calendar-minus fa-2x mb-2"></i>
                                <small class="fw-semibold">No Classes</small>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="slotModal" tabindex="-1" aria-labelledby="modalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5 id="modalTitle">Add Slot</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <div class="modal-body-clean p-0">
                <form id="slotForm">
                    <div class="p-4" style="max-height: 70vh; overflow-y: auto;">
                        <input type="hidden" name="action" value="save_slot">
                        <input type="hidden" name="slot_id" id="slotId" value="0">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="class_name" value="<?php echo htmlspecialchars($selected_class); ?>">
                        
                        <div class="row g-4">
                            <!-- Left Column: Primary Details -->
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label-sm">Target Section</label>
                                    <select name="section" id="sectionInp" class="form-select-clean js-check-conflicts">
                                        <option value="">Common / All Sections</option>
                                        <?php foreach ($sections as $sec): ?>
                                            <option value="<?php echo htmlspecialchars($sec); ?>">Section <?php echo htmlspecialchars($sec); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <div class="form-check form-switch p-3 bg-light rounded-3 border">
                                        <input class="form-check-input ms-0 me-2 js-toggle-break-ui" type="checkbox" name="is_break" id="breakToggle">
                                        <label class="form-check-label fw-bold" for="breakToggle">Mark as Break / Recess</label>
                                    </div>
                                </div>

                                <div id="breakFields" class="d-none mb-3">
                                     <label class="form-label-sm">Break Label</label>
                                     <input type="text" name="break_label" id="breakLabelInp" class="form-control-clean" placeholder="Lunch, Assembly, etc.">
                                </div>

                                <div id="academicFields">
                                    <div class="mb-3">
                                        <label class="form-label-sm">Program / Technology</label>
                                        <select name="technology_id" id="techInp" class="form-select-clean js-filter-subjects" required>
                                            <?php foreach ($technologies as $tech): ?>
                                                <option value="<?php echo $tech['id']; ?>">
                                                    <?php echo htmlspecialchars($tech['tech_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label-sm">Subject</label>
                                        <select name="subject_id" id="subjectInp" class="form-select-clean text-capitalize">
                                            <option value="">Select Subject</option>
                                            <?php 
                                            $current_class = '';
                                            foreach ($subjects as $sub): 
                                                if ($sub['class_name'] !== $current_class) {
                                                    if ($current_class !== '') echo '</optgroup>';
                                                    $current_class = $sub['class_name'];
                                                    echo '<optgroup label="Class ' . htmlspecialchars($current_class) . '">';
                                                }
                                            ?>
                                                <option value="<?php echo $sub['id']; ?>" data-tech="<?php echo $sub['technology_id'] ?? ''; ?>"><?php echo htmlspecialchars($sub['subject_name']); ?></option>
                                            <?php endforeach; if ($current_class !== '') echo '</optgroup>'; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label-sm">Teacher</label>
                                        <select name="staff_id" id="staffInp" class="form-select-clean js-check-conflicts">
                                            <option value="0">TBA</option>
                                            <?php foreach ($staff as $st): ?>
                                                <option value="<?php echo $st['id']; ?>"><?php echo htmlspecialchars($st['name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- Right Column: Schedule & Styling -->
                            <div class="col-md-6 border-start-md">
                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <label class="form-label-sm">Day</label>
                                        <select name="day" id="dayInp" class="form-select-clean js-check-conflicts" required>
                                            <?php foreach ($days as $d): ?><option value="<?php echo $d; ?>"><?php echo $d; ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label-sm" id="roomLabel">Room</label>
                                        <input type="text" name="room_number" id="roomInp" class="form-control-clean js-check-conflicts" placeholder="101">
                                    </div>
                                </div>

                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <label class="form-label-sm">Start Time</label>
                                        <input type="time" name="start_time" id="startInp" class="form-control-clean js-time-conflict" required>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label-sm">End Time</label>
                                        <input type="time" name="end_time" id="endInp" class="form-control-clean js-time-conflict" required>
                                    </div>
                                </div>
                                <div class="mb-4 text-end">
                                    <small id="durationHint" class="badge bg-light text-dark fw-normal border">Duration: 0 min</small>
                                </div>

                                <div class="mb-4 border-top pt-3">
                                    <label class="form-label small fw-bold">Slot Theme Color</label>
                                    <div class="d-flex gap-2 align-items-center flex-wrap">
                                        <input type="radio" class="btn-check" name="color_code" id="color-none" value="" checked>
                                        <label class="btn p-0 rounded-circle d-flex align-items-center justify-content-center" style="width: 28px; height: 28px; background: #fff; border: 1px solid #dee2e6;" for="color-none" title="No Color">
                                            <i class="fas fa-slash text-danger" style="font-size: 0.7rem; transform: rotate(90deg);"></i>
                                        </label>
                                        
                                        <?php $colors = ['#3b82f6', '#ef4444', '#10b981', '#f59e0b', '#8b5cf6', '#ec4899', '#64748b']; 
                                        foreach ($colors as $idx => $c): ?>
                                            <input type="radio" class="btn-check" name="color_code" id="color-<?php echo $idx; ?>" value="<?php echo $c; ?>">
                                            <label class="btn p-0 rounded-circle" style="width: 28px; height: 28px; background: <?php echo $c; ?>; border: 2px solid transparent;" for="color-<?php echo $idx; ?>"></label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="mb-3" id="repeatContainer">
                                    <label class="form-label small fw-bold">Repeat On</label>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach ($days as $day_name): ?>
                                            <div class="form-check form-check-inline m-0">
                                                <input class="form-check-input d-none repeat-checkbox" type="checkbox" name="repeat_days[]" value="<?php echo $day_name; ?>" id="rep-<?php echo $day_name; ?>">
                                                <label class="btn btn-outline-secondary btn-sm rounded-pill" style="font-size: 0.7rem; padding: 4px 10px;" for="rep-<?php echo $day_name; ?>"><?php echo substr($day_name, 0, 3); ?></label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div id="conflictDisplay" class="mt-3 d-none">
                                    <div class="alert alert-warning p-2 small mb-0 d-flex align-items-center gap-2">
                                         <i class="fas fa-exclamation-triangle"></i>
                                         <div id="conflictMsg">Conflicts detected for this time slot.</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <style>
                        .border-start-md { border-left: 1px solid #f1f5f9; }
                        @media (max-width: 767px) { .border-start-md { border-left: none; border-top: 1px solid #f1f5f9; margin-top: 20px; padding-top: 20px; } }
                        .btn-check:checked + label { border-color: #000 !important; box-shadow: 0 0 0 2px #fff inset; transform: scale(1.15); }
                        .repeat-checkbox:checked + label { background-color: #3b82f6; color: #fff; border-color: #3b82f6; }
                        .modal-body select, .modal-body input { border-radius: 8px !important; border: 1px solid #e2e8f0; font-size: 0.9rem; padding: 10px 12px; }
                        .modal-body select:focus, .modal-body input:focus { border-color: #3b82f6; box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1); }
                    </style>

                    <div class="modal-footer-clean">
                        <div class="me-auto">
                            <button type="button" class="btn btn-outline-danger px-3 rounded-pill js-delete-slot" id="delBtn" style="border-radius: 12px !important; font-weight: 700; font-size: 0.85rem;">
                                <i class="fas fa-trash-alt me-1"></i> Remove
                            </button>
                        </div>
                        <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn-modal-primary js-save-slot">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Custom Context Menu -->
<div id="tt-context-menu">
    <div class="dropdown-item js-context-copy">
        <i class="fas fa-copy"></i> Copy Slot
    </div>
</div>

<!-- Copy Modal -->
<div class="modal fade" id="copyModal" tabindex="-1" aria-labelledby="copyModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5 id="copyModalTitle">Copy Timetable</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body-clean">
                <p class="small text-muted mb-4">Copy <b><?php echo htmlspecialchars($selected_class); ?><?php echo !empty($selected_section) ? ' (Section '.htmlspecialchars($selected_section).')' : ''; ?></b> schedule to:</p>
                <form id="copyForm">
                    <input type="hidden" name="action" value="copy_timetable">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="from_class" value="<?php echo htmlspecialchars($selected_class); ?>">
                    <input type="hidden" name="from_section" value="<?php echo htmlspecialchars($selected_section); ?>">
                    
                    <div class="mb-3">
                        <label class="form-label-sm">Target Class</label>
                        <select name="to_class" class="form-select-clean js-update-target-sections" required>
                            <option value="">Select Target Class</option>
                            <?php foreach ($classes as $cls): ?>
                                <option value="<?php echo htmlspecialchars($cls); ?>" <?php echo $cls === $selected_class ? 'selected' : ''; ?>><?php echo htmlspecialchars($cls); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label-sm">Target Section</label>
                        <select name="to_section" id="toSectionInp" class="form-select-clean">
                            <option value="">All Sections</option>
                            <?php foreach ($sections as $sec): ?>
                                <option value="<?php echo htmlspecialchars($sec); ?>">Section <?php echo htmlspecialchars($sec); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" name="replace_existing" value="1" id="replaceCheck" checked>
                        <label class="form-check-label small fw-semibold" for="replaceCheck">Replace existing entries in target class</label>
                    </div>
                    <button type="button" class="btn-modal-primary w-100 js-submit-copy">Confirm Copy</button>
                    <button type="button" class="btn-modal-cancel w-100 mt-2" data-bs-dismiss="modal">Cancel</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// --- GLOBAL & UI ---
function switchView(mode) {
    loadModule('timetables.php?view=' + mode);
}

function loadTimetableFilter(filter, value) {
    const params = new URLSearchParams({
        view: <?php echo json_encode($view_mode); ?>,
        class: <?php echo json_encode($selected_class); ?>,
        teacher: <?php echo json_encode((string)$selected_teacher); ?>,
        day: <?php echo json_encode($availability_day); ?>,
        section: <?php echo json_encode($selected_section); ?>,
        technology: <?php echo json_encode((string)($selected_technology ?? 0)); ?>
    });

    if (filter === 'class') {
        params.set('view', 'class');
        params.set('class', value);
    } else if (filter === 'section') {
        params.set('view', 'class');
        params.set('section', value);
    } else if (filter === 'teacher') {
        params.set('view', 'teacher');
        params.set('teacher', value);
    } else if (filter === 'day') {
        params.set('view', 'availability');
        params.set('day', value);
    } else if (filter === 'technology') {
        params.set('technology', value);
    }

    loadModule('timetables.php?' + params.toString());
}

document.addEventListener('click', function(e) {
    const viewButton = e.target.closest('.js-switch-view');
    if (viewButton) {
        switchView(viewButton.dataset.view);
        return;
    }

    if (e.target.closest('.js-print-timetable')) {
        const urlParams = new URLSearchParams(window.location.search);
        let view = urlParams.get('view') || 'class';
        let cls = urlParams.get('class') || '<?php echo htmlspecialchars($selected_class, ENT_QUOTES); ?>';
        let sec = urlParams.get('section') || '<?php echo htmlspecialchars($selected_section, ENT_QUOTES); ?>';
        let tech = urlParams.get('technology') || '<?php echo (int)$selected_technology; ?>';
        let teacher = urlParams.get('teacher') || '<?php echo (int)$selected_teacher; ?>';

        const clsEl = document.querySelector('select[name="class"]');
        if (clsEl && clsEl.value) cls = clsEl.value;
        const secEl = document.querySelector('select[name="section"]');
        if (secEl && secEl.value) sec = secEl.value;
        const techEl = document.querySelector('select[name="technology"]');
        if (techEl && techEl.value) tech = techEl.value;
        const tchEl = document.querySelector('select[name="teacher"]');
        if (tchEl && tchEl.value) teacher = tchEl.value;

        const printFields = {};
        if (view) printFields.view = view;
        if (view === 'class') {
            if (cls) printFields.class = cls;
            if (sec) printFields.section = sec;
            if (parseInt(tech, 10) > 0) printFields.technology = tech;
        } else if (view === 'teacher') {
            if (parseInt(teacher, 10) > 0) printFields.teacher = teacher;
        }
        printFields.csrf_token = <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>;

        // Canonical clean URL path (e.g. /scholaraims/print-timetable)
        let basePath = window.location.pathname;
        if (basePath.includes('/student_management')) {
            basePath = basePath.substring(0, basePath.indexOf('/student_management')) + '/print-timetable';
        } else if (basePath.endsWith('/timetables')) {
            basePath = basePath.replace(/\/timetables$/, '/print-timetable');
        } else if (basePath.includes('/timetables')) {
            basePath = basePath.substring(0, basePath.indexOf('/timetables')) + '/print-timetable';
        } else {
            basePath = 'print-timetable';
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = basePath;
        form.target = '_blank';
        Object.keys(printFields).forEach((name) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = printFields[name];
            form.appendChild(input);
        });
        document.body.appendChild(form);
        form.submit();
        form.remove();
        return;
    }

    if (e.target.closest('.js-open-copy-modal')) {
        openCopyModal();
        return;
    }

    if (e.target.closest('.js-open-slot-modal')) {
        openSlotModal();
        return;
    }

    const dayButton = e.target.closest('.js-show-day');
    if (dayButton) {
        showDay(dayButton.dataset.day, dayButton);
        return;
    }

    const slotCard = e.target.closest('.js-open-slot-edit');
    if (slotCard) {
        openSlotEdit(slotCard);
        return;
    }

    if (e.target.closest('.js-delete-slot')) {
        deleteSlot();
        return;
    }

    if (e.target.closest('.js-save-slot')) {
        saveSlot();
        return;
    }

    if (e.target.closest('.js-context-copy')) {
        handleContextCopy();
        return;
    }

    if (e.target.closest('.js-submit-copy')) {
        submitCopy();
    }
});

document.addEventListener('change', function(e) {
    const filter = e.target.closest('.js-tt-filter');
    if (filter) {
        loadTimetableFilter(filter.dataset.filter, filter.value);
        return;
    }

    if (e.target.closest('.js-toggle-break-ui')) {
        toggleBreakUI();
        return;
    }

    if (e.target.closest('.js-filter-subjects')) {
        filterSubjects();
        return;
    }

    if (e.target.closest('.js-time-conflict')) {
        updateDuration();
        checkConflicts();
        return;
    }

    if (e.target.closest('.js-check-conflicts')) {
        checkConflicts();
        return;
    }

    const sectionTarget = e.target.closest('.js-update-target-sections');
    if (sectionTarget) {
        updateTargetSections(sectionTarget.value);
    }
});

function showDay(day, btn) {
    // Update active state for columns (tabpanels)
    document.querySelectorAll('.timetable-day-col').forEach(c => {
        c.classList.remove('active');
        c.setAttribute('aria-hidden', 'true');
    });
    const targetCol = document.getElementById('col-' + day);
    if (targetCol) {
        targetCol.classList.add('active');
        targetCol.setAttribute('aria-hidden', 'false');
    }
    
    // Update active state for buttons (tabs)
    document.querySelectorAll('.mobile-tab-btn').forEach(b => {
        b.classList.remove('active');
        b.setAttribute('aria-selected', 'false');
    });
    if (btn) {
        btn.classList.add('active');
        btn.setAttribute('aria-selected', 'true');
    }
}

// --- MODALS ---
var slotModalInstance = null;
var copyModalInstance = null;

function getSlotModal() {
    var el = document.getElementById('slotModal');
    if (!slotModalInstance) {
        slotModalInstance = new bootstrap.Modal(el);
        el.addEventListener('hidden.bs.modal', function () {
            // Optional: clear form on hide if desired
        });
    }
    return slotModalInstance;
}

function getCopyModal() {
    var el = document.getElementById('copyModal');
    if (!copyModalInstance) {
        copyModalInstance = new bootstrap.Modal(el);
    }
    return copyModalInstance;
}

function openSlotModal() {
    document.getElementById('slotId').value = 0;
    document.getElementById('modalTitle').innerText = 'Add Slot';
    document.getElementById('slotForm').reset();
    document.getElementById('color-none').checked = true;
    document.getElementById('sectionInp').value = <?php echo json_encode($selected_section); ?>;
    document.getElementById('techInp').value = <?php echo json_encode($selected_technology); ?>;
    document.getElementById('delBtn').style.display = 'none';
    document.getElementById('repeatContainer').style.display = 'block';
    document.getElementById('conflictDisplay').classList.add('d-none');
    
    // Auto-filter subjects for current class
    filterSubjectsByClass(<?php echo json_encode($selected_class); ?>);
    
    toggleBreakUI(); 
    getSlotModal().show();
}

var currentActiveClass = '';

function filterSubjectsByClass(className) {
    currentActiveClass = className;
    filterSubjects();
}

function filterSubjects() {
    const subSelect = document.getElementById('subjectInp');
    const techSelect = document.getElementById('techInp');
    if (!subSelect || !techSelect) return;
    
    const className = currentActiveClass;
    const selectedTech = techSelect.value;
    const optgroups = subSelect.querySelectorAll('optgroup');
    
    let classFound = false;
    optgroups.forEach(group => {
        const classMatches = group.label.toLowerCase().includes(className.toLowerCase());
        if (classMatches) {
            group.style.display = 'block';
            classFound = true;
            
            // Filter options inside this class optgroup by technology
            const options = group.querySelectorAll('option');
            let visibleOptionsCount = 0;
            options.forEach(opt => {
                const optTech = opt.getAttribute('data-tech');
                if (!optTech || optTech === '' || optTech === '0' || !selectedTech || selectedTech === '0' || optTech == selectedTech) {
                    opt.style.display = 'block';
                    opt.disabled = false;
                    visibleOptionsCount++;
                } else {
                    opt.style.display = 'none';
                    opt.disabled = true;
                }
            });
            
            if (visibleOptionsCount === 0) {
                group.style.display = 'none';
            }
        } else {
            group.style.display = 'none';
        }
    });
    
    if (!classFound) {
        optgroups.forEach(group => {
            group.style.display = 'block';
            const options = group.querySelectorAll('option');
            let visibleOptionsCount = 0;
            options.forEach(opt => {
                const optTech = opt.getAttribute('data-tech');
                if (!optTech || optTech === '' || optTech === '0' || !selectedTech || selectedTech === '0' || optTech == selectedTech) {
                    opt.style.display = 'block';
                    opt.disabled = false;
                    visibleOptionsCount++;
                } else {
                    opt.style.display = 'none';
                    opt.disabled = true;
                }
            });
            if (visibleOptionsCount === 0) {
                group.style.display = 'none';
            }
        });
    }
}

function updateDuration() {
    const start = document.getElementById('startInp').value;
    const end = document.getElementById('endInp').value;
    if (start && end) {
        const diff = (new Date("1970-01-01 " + end) - new Date("1970-01-01 " + start)) / 60000;
        document.getElementById('durationHint').innerText = "Duration: " + (diff > 0 ? diff : 0) + " min";
    }
}

function checkConflicts() {
    const form = document.getElementById('slotForm');
    const fd = new FormData(form);
    fd.append('action', 'check_conflicts');
    
    fetch('timetables.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        const display = document.getElementById('conflictDisplay');
        const msg = document.getElementById('conflictMsg');
        if (d.status === 'success' && d.conflicts && d.conflicts.length > 0) {
            display.classList.remove('d-none');
            msg.innerHTML = d.conflicts.join('<br>');
        } else {
            display.classList.add('d-none');
        }
    });
}

function toggleBreakUI() {
    const isBreak = document.getElementById('breakToggle').checked;
    document.getElementById('breakFields').classList.toggle('d-none', !isBreak);
    document.getElementById('academicFields').classList.toggle('d-none', isBreak);
    document.getElementById('roomLabel').classList.toggle('d-none', isBreak);
    document.getElementById('roomInp').classList.toggle('d-none', isBreak);
}

function openSlotEdit(cardEl) {
    var slotDataStr = cardEl.getAttribute('data-json');
    if (slotDataStr) {
        try {
            var data = JSON.parse(slotDataStr);
            editSlot(data);
        } catch (e) {
            console.error('Error parsing card JSON dataset:', e);
        }
    }
}

function editSlot(data) {
    document.getElementById('slotId').value = data.id;
    document.getElementById('modalTitle').innerText = 'Edit Slot';

    document.getElementById('breakToggle').checked = data.is_break == 1;
    document.getElementById('breakLabelInp').value = data.break_label || '';
    document.getElementById('sectionInp').value = data.section || '';
    document.getElementById('techInp').value = data.technology_id || <?php echo json_encode($selected_technology); ?> || 0;
    document.getElementById('subjectInp').value = data.subject_id || '';
    document.getElementById('staffInp').value = data.staff_id || 0;
    document.getElementById('dayInp').value = data.day_of_week;
    document.getElementById('roomInp').value = data.room_number || '';
    document.getElementById('startInp').value = data.start_time;
    document.getElementById('endInp').value = data.end_time;
    
    // Set color
    if (data.color_code) {
        const radio = document.querySelector(`input[name="color_code"][value="${data.color_code}"]`);
        if (radio) radio.checked = true;
    } else {
        document.getElementById('color-none').checked = true;
    }

    document.getElementById('repeatContainer').style.display = 'none'; // Hide repeat days when editing single
    document.getElementById('conflictDisplay').classList.add('d-none');
    filterSubjectsByClass(data.class_name);
    
    toggleBreakUI();
    document.getElementById('delBtn').style.display = 'block';
    getSlotModal().show();
}

function openCopyModal() {
    getCopyModal().show();
}

function updateTargetSections(className) {
    var secInp = document.getElementById('toSectionInp');
    secInp.innerHTML = '<option value="">Loading...</option>';
    
    if (!className) {
        secInp.innerHTML = '<option value="">Select Section</option>';
        return;
    }

    const escapeHTML = (str) => {
        if (!str) return '';
        return str.toString()
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    };

    fetch('timetables.php?ajax=1&action=get_sections&class_name=' + encodeURIComponent(className))
    .then(r => r.json())
    .then(d => {
        var html = '';
        if (d.status === 'success') {
            html += '<option value="">All Sections</option>';
            if (d.sections && d.sections.length > 0) {
                d.sections.forEach(function(sec) {
                    var sec_esc = escapeHTML(sec);
                    html += `<option value="${sec_esc}">Section ${sec_esc}</option>`;
                });
            }
        } else {
            html = '<option value="">No Sections Found</option>';
        }
        secInp.innerHTML = html;
    })
    .catch(e => {
        secInp.innerHTML = '<option value="">Error loading sections</option>';
    });
}

// --- AJAX ---
function saveSlot() {
    var form = document.getElementById('slotForm');
    if(!form.checkValidity()) {
        form.reportValidity();
        return;
    }
    
    var fd = new FormData(form);
    var btn = document.querySelector('#slotForm button.btn-modal-primary');
    if(btn) btn.disabled = true;

    fetch('timetables.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(btn) btn.disabled = false;
        if(d.status === 'success') { 
            getSlotModal().hide(); 
            showToast('Slot saved successfully', 'success');
            loadModule('timetables.php?view=<?php echo htmlspecialchars($view_mode, ENT_QUOTES); ?>&class=<?php echo urlencode($selected_class); ?>&section=<?php echo urlencode($selected_section ?? ""); ?>&technology=<?php echo $selected_technology ?? 0; ?>'); 
        } else {
            showToast(d.message || 'Error saving slot', 'error');
        }
    })
    .catch(err => {
        if(btn) btn.disabled = false;
        console.error(err);
        showToast("Network error", 'error');
    });
}

function deleteSlot() {
    // Confirm first? Maybe better UX, but sticking to existing flow for now or adding confirm
    if(!confirm('Are you sure you want to delete this slot?')) return;

    var fd = new FormData();
    fd.append('action', 'delete_slot');
    fd.append('id', document.getElementById('slotId').value);
    fd.append('csrf_token', '<?php echo $_SESSION["csrf_token"]; ?>');
    
    fetch('timetables.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.status === 'success') {
            getSlotModal().hide(); 
            showToast('Slot removed', 'success');
            loadModule('timetables.php?view=<?php echo htmlspecialchars($view_mode, ENT_QUOTES); ?>&class=<?php echo urlencode($selected_class); ?>&section=<?php echo urlencode($selected_section ?? ""); ?>&technology=<?php echo $selected_technology ?? 0; ?>');
        } else {
            showToast(d.message || 'Delete failed', 'error');
        }
    })
    .catch(e => { showToast('Error: ' + e, 'error'); });
}

function submitCopy() {
    var form = document.getElementById('copyForm');
    var btn = form.querySelector('button');
    btn.disabled = true;
    btn.innerHTML = 'Copying...';

    fetch('timetables.php?ajax=1', { method: 'POST', body: new FormData(form) })
    .then(r => r.json())
    .then(d => {
        btn.disabled = false;
        btn.innerHTML = 'Confirm Copy';
        if(d.status === 'success' || d.status === 'warning') { 
            showToast(d.message, d.status); 
            getCopyModal().hide(); 
            if(d.status === 'success') loadModule('timetables.php?view=<?php echo htmlspecialchars($view_mode, ENT_QUOTES); ?>&class=<?php echo urlencode($selected_class); ?>&section=<?php echo urlencode($selected_section ?? ""); ?>&technology=<?php echo $selected_technology ?? 0; ?>');
        } else {
            showToast(d.message, 'error');
        }
    })
    .catch(e => {
        btn.disabled = false;
        btn.innerHTML = 'Confirm Copy';
        showToast("Server Error", 'error');
    });
}

// --- DRAG AND DROP ---
(function initSortable() {
    if (typeof Sortable === 'undefined') {
        setTimeout(initSortable, 100);
        return;
    }

    function updateEmptyStates() {
        document.querySelectorAll('.slot-container').forEach(function(container) {
            var hasCards = container.querySelectorAll('.tt-card').length > 0;
            var emptyState = container.querySelector('.empty-state');
            
            if (hasCards) {
                if (emptyState) emptyState.remove();
            } else {
                if (!emptyState) {
                    var html = `
                        <div class="d-flex flex-column align-items-center justify-content-center py-5 text-muted opacity-50 empty-state">
                            <i class="fas fa-calendar-minus fa-2x mb-2"></i>
                            <small class="fw-semibold">No Classes</small>
                        </div>`;
                    container.insertAdjacentHTML('beforeend', html);
                }
            }
        });
    }

    <?php if ($can_edit && $view_mode === 'class'): ?>
    
    var contextSlotId = null;

    function initContextMenu() {
        document.querySelectorAll('.tt-card').forEach(card => {
            card.addEventListener('contextmenu', function(e) {
                e.preventDefault();
                contextSlotId = this.getAttribute('data-id');
                const menu = document.getElementById('tt-context-menu');
                menu.style.display = 'block';
                
                // Adjust for window edges
                let left = e.clientX;
                let top = e.clientY;
                if (left + 160 > window.innerWidth) left -= 160;
                if (top + 40 > window.innerHeight) top -= 40;

                menu.style.left = left + 'px';
                menu.style.top = top + 'px';
                
                setTimeout(() => {
                    document.addEventListener('click', closeContextMenu);
                }, 10);
            });
        });
    }

    function closeContextMenu() {
        document.getElementById('tt-context-menu').style.display = 'none';
        document.removeEventListener('click', closeContextMenu);
    }

    window.handleContextCopy = function() {
        if (!contextSlotId) return;
        closeContextMenu();
        
        const fd = new FormData();
        fd.append('action', 'duplicate_slot');
        fd.append('id', contextSlotId);
        fd.append('csrf_token', '<?php echo $_SESSION["csrf_token"]; ?>');

        document.getElementById('timetable-loading').style.display = 'flex';
        
        fetch('timetables.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            document.getElementById('timetable-loading').style.display = 'none';
            if (d.status === 'success') {
                showToast(d.message, 'success');
                loadModule('timetables.php?view=<?php echo htmlspecialchars($view_mode, ENT_QUOTES); ?>&class=<?php echo urlencode($selected_class); ?>&section=<?php echo urlencode($selected_section ?? ""); ?>&technology=<?php echo $selected_technology ?? 0; ?>');
            } else {
                showToast(d.message, 'error');
            }
        })
        .catch(e => {
            document.getElementById('timetable-loading').style.display = 'none';
            showToast('Network error', 'error');
        });
    }

    document.querySelectorAll('.slot-container').forEach(function(el) {
        Sortable.create(el, {
            group: 'timetable-<?php echo $institution_id; ?>-<?php echo md5($selected_class); ?>',
            animation: 150,
            ghostClass: 'bg-light',
            draggable: '.tt-card',
            onStart: function(evt) {
                evt.item._originalNextSibling = evt.item.nextSibling;
                evt.item._originalParent = evt.from;
            },
            onEnd: function(evt) {
                updateEmptyStates();
                if (typeof initContextMenu === 'function') initContextMenu();
                
                if (evt.from === evt.to && evt.oldIndex === evt.newIndex) return;

                var itemEl = evt.item;
                var slotId = itemEl.getAttribute('data-id');
                var newDay = evt.to.getAttribute('data-day');
                
                // Show Loading
                document.getElementById('timetable-loading').style.display = 'flex';

                var fd = new FormData();
                fd.append('action', 'update_slot_drop');
                fd.append('slot_id', slotId);
                fd.append('new_day', newDay);
                fd.append('csrf_token', <?php echo json_encode($_SESSION["csrf_token"]); ?>);

                fetch('timetables.php?ajax=1', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    document.getElementById('timetable-loading').style.display = 'none';
                    if (d.status === 'success') {
                        showToast(d.message, 'success');
                        var slotJsonStr = itemEl.getAttribute('data-json');
                        if (slotJsonStr) {
                            try {
                                var slotData = JSON.parse(slotJsonStr);
                                slotData.day_of_week = newDay;
                                itemEl.setAttribute('data-json', JSON.stringify(slotData));
                            } catch (e) {
                                console.error('Error updating slot data-json on drop:', e);
                            }
                        }
                    } else {
                        showToast(d.message, 'error');
                        // 10. Robust Revert Logic
                        if (evt.item._originalParent) {
                            if (evt.item._originalNextSibling) {
                                evt.item._originalParent.insertBefore(itemEl, evt.item._originalNextSibling);
                            } else {
                                evt.item._originalParent.appendChild(itemEl);
                            }
                        }
                        updateEmptyStates();
                    }
                })
                .catch(e => {
                    document.getElementById('timetable-loading').style.display = 'none';
                    showToast('Network error', 'error');
                    if (evt.item._originalParent) {
                        if (evt.item._originalNextSibling) {
                            evt.item._originalParent.insertBefore(itemEl, evt.item._originalNextSibling);
                        } else {
                            evt.item._originalParent.appendChild(itemEl);
                        }
                    }
                    updateEmptyStates();
                });
            }
        });
    });
    // Initial call
    initContextMenu();
    <?php endif; ?>
})();

</script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
