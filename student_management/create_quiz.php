<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// REQUIRE LOGIN
if (empty($_SESSION['user_id']) || empty($_SESSION['email'])) {
    header("location: ../auth/login.php?redirect=" . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

// CHECK INSTITUTION APPROVAL
$institution = requireInstitutionApproval($conn);
$institution_id = $institution['id'];
$isAjax = isset($_GET['ajax']);

if (!checkPermission('quizzes')) {
    die("Access Denied: You do not have permission to manage quizzes.");
}

// Handle Template Download Endpoint
if (isset($_GET['action']) && $_GET['action'] === 'download_template') {
    $csvContent = "Question Text,Option A,Option B,Option C,Option D,Correct Option (A/B/C/D),Marks\n" . 
                   "What is the capital of France?,Paris,London,Berlin,Madrid,A,1\n" .
                   "\"Which number is prime?\",4,9,11,15,C,2";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="quiz_questions_template.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo $csvContent;
    exit;
}

// Access Restriction: Define role and technologies early
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

// Fetch ALL assigned technologies for the user safely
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
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : (int)($_SESSION['technology_id'] ?? 0);
$user_dept_id = (int)($_SESSION['department_id'] ?? 0);



// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$classes = [];

// Base Query
$c_sql = "SELECT DISTINCT class_name FROM students WHERE institution_id = ?";
$c_stmt = $conn->prepare($c_sql);
$c_stmt->bind_param("i", $institution_id);
$c_stmt->execute();
$c_res = $c_stmt->get_result();
while ($r = $c_res->fetch_assoc()) $classes[] = $r['class_name'];
$c_stmt->close();

// Fetch all Class-Section pairs for dynamic dropdowns from students + timetables (same as manage_classes.php)
$class_sections = [];
$active_sid = $institution['active_session_id'] ?? -1;
$cs_sql = "
    SELECT DISTINCT class_name, section FROM students
    WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section IS NOT NULL AND section != ''
    UNION
    SELECT DISTINCT class_name, section FROM timetables
    WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section IS NOT NULL AND section != ''
";
$cs_stmt = $conn->prepare($cs_sql);
$cs_stmt->bind_param("iiiiii", $institution_id, $active_sid, $active_sid, $institution_id, $active_sid, $active_sid);
$cs_stmt->execute();
$cs_res = $cs_stmt->get_result();
while ($r = $cs_res->fetch_assoc()) $class_sections[] = $r;
$cs_stmt->close();

$subjects = [];
if ($is_restricted_role && !empty($user_tech_ids)) {
    $placeholders = implode(',', array_fill(0, count($user_tech_ids), '?'));
    $s_stmt = $conn->prepare("SELECT * FROM subjects WHERE institution_id = ? AND (technology_id IS NULL OR technology_id = 0 OR technology_id IN ($placeholders))");
    $s_types = 'i' . str_repeat('i', count($user_tech_ids));
    $s_params = array_merge([$institution_id], $user_tech_ids);
    $s_stmt->bind_param($s_types, ...$s_params);
} else {
    $s_stmt = $conn->prepare("SELECT * FROM subjects WHERE institution_id = ?");
    $s_stmt->bind_param("i", $institution_id);
}
$s_stmt->execute();
$s_res = $s_stmt->get_result();
while ($r = $s_res->fetch_assoc()) $subjects[] = $r;
$s_stmt->close();

// Departments & Programs
$departments = [];
$dept_stmt = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name ASC");
$dept_stmt->bind_param("i", $institution_id);
$dept_stmt->execute();
$dept_res = $dept_stmt->get_result();
while ($r = $dept_res->fetch_assoc()) {
    $r['programs'] = [];
    $departments[$r['id']] = $r;
}
$dept_stmt->close();

$prog_stmt = $conn->prepare("SELECT id, dept_id, name FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = ?) ORDER BY name ASC");
$prog_stmt->bind_param("i", $institution_id);
$prog_stmt->execute();
$prog_res = $prog_stmt->get_result();
while ($r = $prog_res->fetch_assoc()) {
    if (isset($departments[$r['dept_id']])) {
        $departments[$r['dept_id']]['programs'][] = $r;
    }
}
$prog_stmt->close();

// EDIT MODE LOGIC
$edit_quiz_id = isset($_GET['edit_id']) ? intval($_GET['edit_id']) : 0;
$quiz_data = null;
$existing_questions = [];

if ($edit_quiz_id) {
    // Verify ownership
    $stmt = $conn->prepare("SELECT * FROM quizzes WHERE id = ? AND institution_id = ?");
    $stmt->bind_param("ii", $edit_quiz_id, $institution_id);
    $stmt->execute();
    $quiz_data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$quiz_data) {
        die("Quiz not found or access denied.");
    }

    if ($is_restricted_role && !in_array(intval($quiz_data['technology_id']), $user_tech_ids, true)) {
        die("Access denied. You do not have permission to manage this quiz.");
    }

    // Fetch Questions
    $stmt = $conn->prepare("SELECT * FROM quiz_questions WHERE quiz_id = ? ORDER BY id ASC");
    $stmt->bind_param("i", $edit_quiz_id);
    $stmt->execute();
    $existing_questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Invalid CSRF token.");
    }

    $title = $_POST['title'];
    $description = $_POST['description'];
    $class_name = $_POST['class_name'];
    $subject_id = $_POST['subject_id'];
    $start_time = $_POST['start_date'] . ' ' . $_POST['start_time'];
    $end_time = $_POST['end_date'] . ' ' . $_POST['end_time'];
    $duration = intval($_POST['duration']);
    $section = $_POST['section'] ?? '';
    $passing_percentage = intval($_POST['passing_percentage'] ?? 50);
    $edit_id = isset($_POST['edit_quiz_id']) ? intval($_POST['edit_quiz_id']) : 0;
    
    // Calculate total marks
    $total_marks = 0;
    if (isset($_POST['questions'])) {
        foreach ($_POST['questions'] as $q) {
            $total_marks += intval($q['marks'] ?? 0);
        }
    }

    $conn->begin_transaction();
    try {
        if ($edit_id) {
            $dt_input = $_POST['dept_tech'] ?? '';
            $dt_parts = explode('_', $dt_input);
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

            // Access Restriction: Handle Technology for Staff/Teachers
            if ($is_restricted_role && !empty($user_tech_ids)) {
                if ($tech_id && !in_array($tech_id, $user_tech_ids)) {
                     $tech_id = $user_tech_ids[0];
                     $dept_id = $user_dept_id;
                } elseif (!$tech_id) {
                     $tech_id = $user_tech_ids[0];
                     $dept_id = $user_dept_id;
                }
            }

            // UPDATE QUIZ
            $stmt = $conn->prepare("UPDATE quizzes SET class_name=?, department_id=?, technology_id=?, section=?, subject_id=?, title=?, description=?, start_time=?, end_time=?, duration_minutes=?, total_marks=?, passing_percentage=? WHERE id=? AND institution_id=?");
            $stmt->bind_param("siisissssiiiii", $class_name, $dept_id, $tech_id, $section, $subject_id, $title, $description, $start_time, $end_time, $duration, $total_marks, $passing_percentage, $edit_id, $institution_id);
            if (!$stmt->execute()) {
                throw new Exception("Failed to update quiz record: " . $stmt->error);
            }
            $stmt->close();
            
            // Audit Log
            logAdminAction($conn, $institution_id, $_SESSION['email'], "QUIZ_UPDATE", "Updated quiz: $title (ID: $edit_id)");
            
            $quiz_id = $edit_id;

            // SYNC QUESTIONS (Delete removed, Update existing, Insert new)
            $submitted_questions = $_POST['questions'] ?? [];
            
            // 1. Get existing IDs to detect deletions
            $existing_ids = [];
            $stmt = $conn->prepare("SELECT id FROM quiz_questions WHERE quiz_id = ?");
            $stmt->bind_param("i", $quiz_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while($r = $res->fetch_assoc()) $existing_ids[] = $r['id'];
            $stmt->close();

            // 2. Identify which ones to keep/update
            $kept_ids = [];
            foreach ($submitted_questions as $q) {
                if (!empty($q['id']) && in_array($q['id'], $existing_ids)) {
                    $kept_ids[] = $q['id'];
                    // Update
                    $u_stmt = $conn->prepare("UPDATE quiz_questions SET question_text=?, option_a=?, option_b=?, option_c=?, option_d=?, correct_option=?, marks=? WHERE id=?");
                    $u_stmt->bind_param("ssssssii", $q['text'], $q['options']['A'], $q['options']['B'], $q['options']['C'], $q['options']['D'], $q['correct'], $q['marks'], $q['id']);
                    if (!$u_stmt->execute()) {
                        throw new Exception("Failed to update question ID " . $q['id']);
                    }
                    $u_stmt->close();
                } else {
                    // Insert New
                    $i_stmt = $conn->prepare("INSERT INTO quiz_questions (quiz_id, question_text, option_a, option_b, option_c, option_d, correct_option, marks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $i_stmt->bind_param("issssssi", $quiz_id, $q['text'], $q['options']['A'], $q['options']['B'], $q['options']['C'], $q['options']['D'], $q['correct'], $q['marks']);
                    if (!$i_stmt->execute()) {
                        throw new Exception("Failed to insert new question");
                    }
                    $i_stmt->close();
                }
            }

            // 3. Delete removed safely
            $to_delete = array_diff($existing_ids, $kept_ids);
            if (!empty($to_delete)) {
                $placeholders = implode(',', array_fill(0, count($to_delete), '?'));
                $del_stmt = $conn->prepare("DELETE FROM quiz_questions WHERE id IN ($placeholders) AND quiz_id = ?");
                $del_types = str_repeat('i', count($to_delete)) . 'i';
                $del_params = array_merge($to_delete, [$quiz_id]);
                $del_stmt->bind_param($del_types, ...$del_params);
                if (!$del_stmt->execute()) {
                    throw new Exception("Failed to delete removed questions");
                }
                $del_stmt->close();
            }

            $conn->commit();
            $redirectParams = $isAjax ? "?ajax=1&msg=updated" : "?msg=updated";
            header("Location: quizzes.php" . $redirectParams);
            exit;

        } else {
            $dt_input = $_POST['dept_tech'] ?? '';
            $dt_parts = explode('_', $dt_input);
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

            // Access Restriction: Handle Technology for Staff/Teachers
            if ($is_restricted_role && !empty($user_tech_ids)) {
                if ($tech_id && !in_array($tech_id, $user_tech_ids)) {
                     $tech_id = $user_tech_ids[0];
                     $dept_id = $user_dept_id;
                } elseif (!$tech_id) {
                     $tech_id = $user_tech_ids[0];
                     $dept_id = $user_dept_id;
                }
            }

            // INSERT NEW QUIZ
            $token = bin2hex(random_bytes(16));
            
            $stmt = $conn->prepare("INSERT INTO quizzes (institution_id, class_name, department_id, technology_id, section, subject_id, title, description, start_time, end_time, duration_minutes, total_marks, passing_percentage, session_id, token) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $sess_id = $institution['active_session_id'] > 0 ? $institution['active_session_id'] : 0;
            $stmt->bind_param("isisiissssiiiis", $institution_id, $class_name, $dept_id, $tech_id, $section, $subject_id, $title, $description, $start_time, $end_time, $duration, $total_marks, $passing_percentage, $sess_id, $token);
            
            if (!$stmt->execute()) {
                throw new Exception("Database error while creating quiz: " . $stmt->error);
            }
            $quiz_id = $stmt->insert_id;
            $stmt->close();

            // Audit Log
            logAdminAction($conn, $institution_id, $_SESSION['email'], "QUIZ_CREATE", "Created quiz: $title (ID: $quiz_id)");

            // Insert Questions
            if (!empty($_POST['questions'])) {
                $q_stmt = $conn->prepare("INSERT INTO quiz_questions (quiz_id, question_text, option_a, option_b, option_c, option_d, correct_option, marks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                foreach ($_POST['questions'] as $q) {
                    $q_stmt->bind_param("issssssi", $quiz_id, $q['text'], $q['options']['A'], $q['options']['B'], $q['options']['C'], $q['options']['D'], $q['correct'], $q['marks']);
                    if (!$q_stmt->execute()) {
                        throw new Exception("Failed to insert question for new quiz");
                    }
                }
                $q_stmt->close();
            }

            $conn->commit();
            $redirectParams = $isAjax ? "?ajax=1&msg=created" : "?msg=created";
            header("Location: quizzes.php" . $redirectParams);
            exit;
        }
    } catch (Exception $e) {
        $conn->rollback();
        error_log("Quiz Transaction Error: " . $e->getMessage());
        $error = "Error saving quiz. Please try again.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo $quiz_data ? 'Edit Quiz' : 'Create Quiz'; ?> - Students Portal</title>
    <?php if (!$isAjax): ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <?php endif; ?>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">
    <style nonce="<?= CSP_NONCE ?>">
        body { background-color: #f8f9fa; }
        .glass-panel {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.9);
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.05);
            border-radius: 16px;
            padding: 25px;
        }
        .question-card {
            background: #fff;
            border: 1px solid #eef2f6;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            position: relative;
            transition: all 0.3s;
        }
        .question-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .remove-btn {
            position: absolute;
            top: 15px;
            right: 15px;
            color: #dc3545;
            cursor: pointer;
            opacity: 0.6;
        }
        .remove-btn:hover { opacity: 1; }
        .option-group .input-group-text { background: transparent; border: none; font-weight: bold; color: #6c757d; }

        /* Header Buttons */
        .btn-header-outline {
            background-color: white;
            color: #2563eb;
            padding: 8px 24px;
            border-radius: 50px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
            text-decoration: none;
            font-size: 0.9rem;
        }

        .btn-header-outline:hover {
            background-color: #eff6ff;
            color: #1d4ed8;
            border-color: #1d4ed8;
            transform: translateY(-1px);
        }
        .quiz-settings-panel { top: 100px; z-index: 10; }
        .restricted-program-control { display: none; }
        .csv-input-hidden { display: none; }
        .question-marks-input { width: 70px; }
    </style>
</head>
<?php if (!$isAjax): 
    header("Location: index.php?module=create_quiz.php" . ($quiz_data ? "&edit_id=" . $quiz_data['id'] : ""));
    exit;
endif; ?>
<body>

<div class="container mt-5 pt-4 mb-5">
    <form method="POST" id="quizForm">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <?php if($quiz_data): ?>
            <input type="hidden" name="edit_quiz_id" value="<?php echo $quiz_data['id']; ?>">
        <?php endif; ?>
        
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
            <div>
                <h2 class="fw-bold text-primary mb-0"><?php echo $quiz_data ? 'Edit Quiz' : 'Create New Quiz'; ?></h2>
            </div>
            <div class="d-grid gap-2 d-sm-flex">
                <button type="submit" class="btn btn-success rounded-pill px-4 shadow-sm fw-bold d-flex align-items-center justify-content-center">
                    <i class="fas fa-check me-2"></i><?php echo $quiz_data ? 'Update Quiz' : 'Publish Quiz'; ?>
                </button>
                <a href="#" data-quiz-action="back-to-quizzes" class="btn-header-outline shadow-sm justify-content-center text-nowrap">
                    <i class="fas fa-arrow-left"></i> Back to Quizzes
                </a>
            </div>
        </div>

        <div class="row g-4">
            <!-- Left Column: Quiz Details -->
            <div class="col-lg-4">
                <div class="glass-panel sticky-top quiz-settings-panel">
                    <h5 class="fw-bold mb-3"><i class="fas fa-cog me-2"></i>Settings</h5>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Quiz Title</label>
                        <input type="text" name="title" class="form-control rounded-pill" value="<?php echo htmlspecialchars($quiz_data['title'] ?? ''); ?>" placeholder="e.g. Weekly Math Test" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Description</label>
                        <textarea name="description" class="form-control rounded-3" rows="3" placeholder="Instructions/Topics..."><?php echo htmlspecialchars($quiz_data['description'] ?? ''); ?></textarea>
                    </div>

                    <div class="mb-3 <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'restricted-program-control' : ''; ?>">
                        <label class="form-label small fw-bold text-muted">Department / Program</label>
                        <select name="dept_tech" id="deptTechSelect" class="form-select rounded-pill" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? '' : 'required'; ?>>
                            <option value="">Select Dept/Prog</option>
                            <?php 
                            $current_dt = ($quiz_data['department_id'] ?? '') . '_' . ($quiz_data['technology_id'] ?? '');
                            foreach ($departments as $dept): 
                                if ($is_restricted_role) {
                                    $has_prog = false;
                                    foreach ($dept['programs'] as $prog) {
                                        if (in_array($prog['id'], $user_tech_ids)) { $has_prog = true; break; }
                                    }
                                    if (!$has_prog) continue;
                                }
                            ?>
                                <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                    <?php if (!$is_restricted_role): ?>
                                        <option value="<?php echo $dept['id']; ?>_" <?php echo ($current_dt == $dept['id'].'_') ? 'selected' : ''; ?>>Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                    <?php endif; ?>
                                    <?php foreach ($dept['programs'] as $prog): 
                                        if ($is_restricted_role && !in_array($prog['id'], $user_tech_ids)) continue;
                                    ?>
                                        <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>" <?php echo ($current_dt == $dept['id'].'_'.$prog['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($prog['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($is_restricted_role && count($user_tech_ids) <= 1): ?>
                        <input type="hidden" name="dept_tech" id="deptTechSelect" value="<?php echo $user_dept_id . '_' . ($user_tech_ids[0] ?? 0); ?>">
                    <?php endif; ?>


                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-bold text-muted">Class</label>
                            <select name="class_name" class="form-select rounded-pill" required>
                                <option value="">Select</option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?php echo $c; ?>" <?php echo ($quiz_data && $quiz_data['class_name'] === $c) ? 'selected' : ''; ?>><?php echo $c; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-bold text-muted">Section</label>
                            <select name="section" class="form-select rounded-pill" id="sectionSelect">
                                <option value="">All Sections</option>
                                <?php if($quiz_data && !empty($quiz_data['section'])): ?>
                                    <option value="<?php echo htmlspecialchars($quiz_data['section']); ?>" selected><?php echo htmlspecialchars($quiz_data['section']); ?></option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-bold text-muted">Subject</label>
                            <select name="subject_id" class="form-select rounded-pill" id="subjectSelect" required>
                                <option value="">Select Subject</option>
                                <!-- Populated by JS based on class + program selection -->
                            </select>
                        </div>
                    </div>

                    <hr class="text-muted opacity-25">
                    
                    <?php 
                        $start_date = $quiz_data ? date('Y-m-d', strtotime($quiz_data['start_time'])) : '';
                        $start_time_val = $quiz_data ? date('H:i', strtotime($quiz_data['start_time'])) : '';
                        $end_date = $quiz_data ? date('Y-m-d', strtotime($quiz_data['end_time'])) : '';
                        $end_time_val = $quiz_data ? date('H:i', strtotime($quiz_data['end_time'])) : '';
                    ?>

                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label class="form-label small fw-bold text-muted">Start Date</label>
                            <input type="date" name="start_date" class="form-control rounded-pill" value="<?php echo $start_date; ?>" required>
                        </div>
                         <div class="col-5">
                            <label class="form-label small fw-bold text-muted">Time</label>
                            <input type="time" name="start_time" class="form-control rounded-pill" value="<?php echo $start_time_val; ?>" required>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                         <div class="col-7">
                            <label class="form-label small fw-bold text-muted">End Date</label>
                            <input type="date" name="end_date" class="form-control rounded-pill" value="<?php echo $end_date; ?>" required>
                        </div>
                        <div class="col-5">
                            <label class="form-label small fw-bold text-muted">Time</label>
                            <input type="time" name="end_time" class="form-control rounded-pill" value="<?php echo $end_time_val; ?>" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Duration (Minutes)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0 rounded-start-pill ps-3"><i class="fas fa-stopwatch text-muted"></i></span>
                            <input type="number" name="duration" class="form-control border-start-0 rounded-end-pill" value="<?php echo $quiz_data['duration_minutes'] ?? 30; ?>" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Passing Percentage (%)</label>
                        <div class="input-group">
                             <span class="input-group-text bg-light border-end-0 rounded-start-pill ps-3"><i class="fas fa-percent text-muted"></i></span>
                            <input type="number" name="passing_percentage" class="form-control border-start-0 rounded-end-pill" value="<?php echo $quiz_data['passing_percentage'] ?? 50; ?>" min="1" max="100" required>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Questions Builder -->
            <div class="col-lg-8">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
                    <h5 class="fw-bold mb-0 text-primary">Questions Builder</h5>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="create_quiz.php?action=download_template" class="btn btn-outline-info btn-sm rounded-pill flex-grow-1" target="_blank">
                            <i class="fas fa-file-csv me-1"></i> Template
                        </a>
                        <button type="button" class="btn btn-primary btn-sm rounded-pill shadow-sm flex-grow-1" data-quiz-action="trigger-csv">
                            <i class="fas fa-file-upload me-1"></i> Import CSV
                        </button>
                        <input type="file" id="csvInput" class="csv-input-hidden" accept=".csv" data-quiz-change="csv-upload">
                    </div>
                </div>
                <div id="questions-container">
                    <!-- Questions will be added here -->
                    <div class="text-center py-5 glass-panel mb-4" id="empty-state">
                        <i class="fas fa-laptop-code fa-3x text-muted opacity-25 mb-3"></i>
                        <h5 class="text-muted">No questions added yet</h5>
                        <p class="text-muted small">Start adding questions to build your quiz.</p>
                    </div>
                </div>

                <button type="button" class="btn btn-outline-primary rounded-pill w-100 py-3 border-2 border-dashed" data-quiz-action="add-question">
                    <i class="fas fa-plus-circle me-2"></i>Add Question
                </button>
            </div>
        </div>
    </form>
</div>

<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>

<script nonce="<?= CSP_NONCE ?>">
    var questionCount = 0;
    var container = document.getElementById('questions-container');
    var emptyState = document.getElementById('empty-state');

    function escapeHTML(value) {
        return String(value ?? '').replace(/[&<>"']/g, function(ch) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[ch];
        });
    }

    function reindexQuestions() {
        const cards = container.getElementsByClassName('question-card');
        for (let i = 0; i < cards.length; i++) {
            const card = cards[i];
            const heading = card.querySelector('h6.text-primary');
            if (heading) {
                heading.textContent = `Question ${i + 1}`;
            }
        }
    }

    function addQuestion(data = null) {
        if(emptyState) emptyState.classList.add('d-none');
        
        const qIndex = questionCount++;
        const idField = data && data.id ? `<input type="hidden" name="questions[${qIndex}][id]" value="${Number(data.id) || 0}">` : '';
        const textVal = escapeHTML(data ? data.question_text : '');
        const optA = escapeHTML(data ? data.option_a : '');
        const optB = escapeHTML(data ? data.option_b : '');
        const optC = escapeHTML(data ? data.option_c : '');
        const optD = escapeHTML(data ? data.option_d : '');
        const marks = Number(data ? data.marks : 1) || 1;
        const correct = data ? data.correct_option : '';

        const html = `
        <div class="question-card fade-in" id="q-${qIndex}">
            ${idField}
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-primary mb-0">Question</h6>
                <i class="fas fa-trash-alt remove-btn" data-quiz-action="remove-question" data-index="${qIndex}"></i>
            </div>
            
            <div class="mb-3">
                <textarea name="questions[${qIndex}][text]" class="form-control bg-light border-0" rows="2" placeholder="Type your question here..." required>${textVal}</textarea>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="A" ${correct === 'A' ? 'checked' : ''} required>
                            <span class="ms-2">A</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][A]" class="form-control rounded-end" placeholder="Option A" value="${optA}" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="B" ${correct === 'B' ? 'checked' : ''} required>
                            <span class="ms-2">B</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][B]" class="form-control rounded-end" placeholder="Option B" value="${optB}" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="C" ${correct === 'C' ? 'checked' : ''} required>
                            <span class="ms-2">C</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][C]" class="form-control rounded-end" placeholder="Option C" value="${optC}" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="D" ${correct === 'D' ? 'checked' : ''} required>
                            <span class="ms-2">D</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][D]" class="form-control rounded-end" placeholder="Option D" value="${optD}" required>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end align-items-center">
                <label class="small fw-bold text-muted me-2">Marks:</label>
                <input type="number" name="questions[${qIndex}][marks]" class="form-control form-control-sm text-center rounded-pill question-marks-input" value="${marks}" required>
            </div>
        </div>
        `;
        
        const div = document.createElement('div');
        div.innerHTML = html;
        container.appendChild(div.firstElementChild);
        reindexQuestions();
    }

    function removeQuestion(index) {
        const el = document.getElementById('q-' + index);
        if(el) {
            el.remove();
            reindexQuestions();
            if(container.children.length === 1 && emptyState) {
                emptyState.classList.remove('d-none');
            }
        }
    }

    function loadSections(className, selectedSection = null) {
        const sectionSelect = document.getElementById('sectionSelect');
        if (!sectionSelect) return;
        
        sectionSelect.innerHTML = '<option value="">Loading...</option>';
        
        const allSections = <?php echo json_encode($class_sections); ?>;
        const normalize = (str) => (str || '').replace(/^Class\s+/i, '').trim().toLowerCase();
        
        let filtered = [];
        if (!className) {
            // Show all unique sections globally if no class selected
            const uniqueSections = [...new Set(allSections.map(s => s.section))];
            uniqueSections.forEach(sec => filtered.push({ section: sec }));
        } else {
            filtered = allSections.filter(s => normalize(s.class_name) == normalize(className));
        }
        
        let html = '<option value="">All Sections</option>';
        filtered.forEach(s => {
            const section = escapeHTML(s.section);
            html += `<option value="${section}" ${selectedSection == s.section ? 'selected' : ''}>Section ${section}</option>`;
        });
        sectionSelect.innerHTML = html;
        if (selectedSection && sectionSelect.value != selectedSection) {
             const manualOpt = document.createElement('option');
             manualOpt.value = selectedSection;
             manualOpt.textContent = `Section ${selectedSection}`;
             manualOpt.selected = true;
             sectionSelect.appendChild(manualOpt);
        }
    }

    function loadSubjects(className, selectedId = null) {
        const subjectSelect = document.getElementById('subjectSelect');
        if (!subjectSelect) return;
        
        subjectSelect.innerHTML = '<option value="">Select Subject</option>';
        
        const allSubjects = <?php echo json_encode($subjects); ?>;
        
        const deptTechVal = document.getElementById('deptTechSelect')?.value || '';
        let selectedTechId = '';
        if (deptTechVal && deptTechVal.includes('_')) {
            selectedTechId = deptTechVal.split('_')[1];
        }
        
        const normalize = (str) => (str || '').replace(/^Class\s+/i, '').trim().toLowerCase();
        const filtered = allSubjects.filter(s => {
            const classMatches = normalize(s.class_name) == normalize(className);
            if (!classMatches) return false;
            
            // If a technology is selected, only show class-wide subjects or subjects matching the selected technology
            if (selectedTechId) {
                return !s.technology_id || s.technology_id == 0 || s.technology_id == selectedTechId;
            }
            return true;
        });
        
        filtered.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.id;
            opt.textContent = s.subject_name;
            if (selectedId == s.id) opt.selected = true;
            subjectSelect.appendChild(opt);
        });
        
        // If it was editing but subject is not in list (edge case), keep original if possible
        if (selectedId && !subjectSelect.value) {
            allSubjects.forEach(s => {
                if (s.id == selectedId) {
                    const opt = document.createElement('option');
                    opt.value = s.id;
                    opt.textContent = s.subject_name;
                    opt.selected = true;
                    subjectSelect.appendChild(opt);
                }
            });
        }
    }

    // Initialize with existing questions if editing
    (function() {
        const classInp = document.querySelector('select[name="class_name"]');
        if (classInp) {
            classInp.addEventListener('change', function() {
                if (typeof loadSubjects === 'function') loadSubjects(this.value);
                loadSections(this.value);
            });
        }

        const deptTechInp = document.getElementById('deptTechSelect');
        if (deptTechInp) {
            deptTechInp.addEventListener('change', function() {
                const classVal = document.querySelector('select[name="class_name"]')?.value || '';
                if (classVal) {
                    if (typeof loadSubjects === 'function') loadSubjects(classVal);
                } else {
                    document.getElementById('subjectSelect').innerHTML = '<option value="">Select Class First</option>';
                }
            });
        }

        <?php if ($existing_questions): ?>
            const existingData = <?php echo json_encode($existing_questions); ?>;
            existingData.forEach(q => addQuestion(q));
        <?php else: ?>
            addQuestion();
        <?php endif; ?>

        // Initial Section & Subject Load if editing
        <?php if($quiz_data): ?>
            loadSections(<?php echo json_encode($quiz_data['class_name']); ?>, <?php echo json_encode($quiz_data['section'] ?? ''); ?>);
            loadSubjects(<?php echo json_encode($quiz_data['class_name']); ?>, <?php echo json_encode($quiz_data['subject_id']); ?>);
        <?php else: ?>
            // Clear on fresh start
            loadSections("", "");
            loadSubjects("", "");
        <?php endif; ?>
    })();

    // CSV Template Download
    function downloadTemplate() {
        window.location.href = 'create_quiz.php?action=download_template';
    }

    if (!window.createQuizDelegatedEventsBound) {
        window.createQuizDelegatedEventsBound = true;

        document.addEventListener('click', function(event) {
            const el = event.target.closest('[data-quiz-action]');
            if (!el) return;

            const action = el.dataset.quizAction;
            event.preventDefault();

            if (action === 'back-to-quizzes') {
                if (typeof loadModule === 'function') loadModule('quizzes.php');
                else window.location.href = 'index.php?module=quizzes.php';
            } else if (action === 'trigger-csv') {
                document.getElementById('csvInput')?.click();
            } else if (action === 'add-question') {
                addQuestion();
            } else if (action === 'remove-question') {
                removeQuestion(Number(el.dataset.index || 0));
            }
        });

        document.addEventListener('change', function(event) {
            const el = event.target.closest('[data-quiz-change="csv-upload"]');
            if (el) handleCSV(el);
        });
    }

    function handleCSV(input) {
        const file = input.files[0];
        if (!file) return;
        
        if (file.size > 2 * 1024 * 1024) {
            alert("File is too large. Maximum size is 2MB.");
            input.value = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = function(e) {
            const text = e.target.result;
            const lines = parseCSV(text);
            
            if (lines.length > 0) {
                if(emptyState) emptyState.classList.add('d-none');

                // CHECK: If there is only 1 question and it is blank, remove it
                // This prevents "Question 1" being empty and imported questions starting at 2
                const existingCards = container.getElementsByClassName('question-card');
                if (existingCards.length === 1) {
                     const firstCard = existingCards[0];
                     const textArea = firstCard.querySelector('textarea');
                     // Check if text is empty and no options selected/filled (basic check)
                     if (textArea && textArea.value.trim() === '') {
                         firstCard.remove();
                         questionCount = 0; // Reset counter so imported questions start at 1
                     }
                }

                let importedCount = 0;
                // Skip header (i=1)
                for (let i = 1; i < lines.length; i++) {
                    const row = lines[i];
                    if (row.length < 7) continue; // Basic validation

                    // Map columns: 0=Text, 1=A, 2=B, 3=C, 4=D, 5=Correct, 6=Marks
                    const qData = {
                        question_text: row[0],
                        option_a: row[1],
                        option_b: row[2],
                        option_c: row[3],
                        option_d: row[4],
                        correct_option: row[5].toUpperCase().trim(),
                        marks: parseInt(row[6]) || 1
                    };
                    
                    addQuestion(qData);
                    importedCount++;
                }
                
                if(importedCount > 0) {
                    if (typeof showToast === 'function') showToast(`Successfully imported ${importedCount} questions.`, 'success');
                } else {
                    if (typeof showToast === 'function') showToast("No valid questions found in CSV.", 'warning');
                }
            }
        };
        reader.readAsText(file);
        input.value = ''; // Reset
    }

    // Simple CSV Parser handling quotes
    function parseCSV(text) {
        const rows = [];
        let currentRow = [];
        let currentCell = '';
        let inQuotes = false;
        
        for (let i = 0; i < text.length; i++) {
            const char = text[i];
            const nextChar = text[i + 1];
            
            if (inQuotes) {
                if (char === '"' && nextChar === '"') {
                    currentCell += '"';
                    i++; // Skip next quote
                } else if (char === '"') {
                    inQuotes = false;
                } else {
                    currentCell += char;
                }
            } else {
                if (char === '"') {
                    inQuotes = true;
                } else if (char === ',') {
                    currentRow.push(currentCell.trim());
                    currentCell = '';
                } else if (char === '\n' || char === '\r') {
                    if (currentCell || currentRow.length > 0) {
                        currentRow.push(currentCell.trim());
                        rows.push(currentRow);
                    }
                    currentRow = [];
                    currentCell = '';
                    if (char === '\r' && nextChar === '\n') i++;
                } else {
                    currentCell += char;
                }
            }
        }
        if (currentCell || currentRow.length > 0) {
            currentRow.push(currentCell.trim());
            rows.push(currentRow);
        }
        return rows;
    }
</script>

</body>
</html>
