<?php
require_once('../includes/session_config.php');
ini_set('display_errors', 0); // Prevent HTML error output corrupting JSON responses
include('../connection/db_config.php');

// Security Headers
$cspNonce = defined('CSP_NONCE') ? CSP_NONCE : bin2hex(random_bytes(16));
if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', $cspNonce);
}
if (!defined('SCHOLARAIMS_QUIZ_CSP_NONCE_BUFFER')) {
    define('SCHOLARAIMS_QUIZ_CSP_NONCE_BUFFER', true);
    ob_start(function($html) use ($cspNonce) {
        $html = preg_replace('/<script\b(?![^>]*\bnonce=)/i', '<script nonce="' . $cspNonce . '"', $html);
        return preg_replace('/<style\b(?![^>]*\bnonce=)/i', '<style nonce="' . $cspNonce . '"', $html);
    });
}
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$cspNonce}' https://cdnjs.cloudflare.com https://www.googletagmanager.com https://*.googletagmanager.com https://www.google-analytics.com https://ssl.google-analytics.com; script-src-attr 'unsafe-inline'; style-src 'self' 'unsafe-inline' 'nonce-{$cspNonce}' https://fonts.googleapis.com; style-src-attr 'unsafe-inline'; font-src 'self' https://fonts.gstatic.com; connect-src 'self' https://www.google-analytics.com https://*.google-analytics.com https://stats.g.doubleclick.net https://*.analytics.google.com https://www.googletagmanager.com https://*.googletagmanager.com;");
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: DENY");
header("X-XSS-Protection: 1; mode=block");

// 1. CSRF Token Generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Global Config (Move before usage)
define('QUIZ_MIN_DURATION', 3); 
define('QUIZ_TIME_BUFFER', 120); 
define('RATE_LIMIT_REQUESTS', 60);
define('RATE_LIMIT_WINDOW', 60);

// Security & Session Checks
if (!isset($_SESSION['student_id']) || (isset($_SESSION['role']) && $_SESSION['role'] !== 'student')) {
    die(json_encode(['status' => 'error', 'message' => 'Access Denied']));
}

$student_id = $_SESSION['student_id'];
require_once('../includes/app_context.php');
$check = checkInstitutionApproval($conn);

if (!$check['approved']) {
    if (isset($_POST['action'])) {
        die(json_encode(['status' => 'error', 'message' => $check['message']]));
    }
    // Redirect for view mode
    $_SESSION['error_message'] = $check['message'];
    header("Location: student_portal.php");
    exit;
}
$institution_id = $check['institution']['id'];
// Token-based access
$token = $_REQUEST['token'] ?? '';
$quiz_id = 0;

if ($token) {
    $stmt = $conn->prepare("SELECT id FROM quizzes WHERE token = ? AND institution_id = ?");
    $stmt->bind_param("si", $token, $institution_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    if ($res) {
        $quiz_id = $res['id'];
    }
} elseif (isset($_REQUEST['quiz_id']) || isset($_REQUEST['id'])) {
    // Fallback for ID (optional, can be removed to fail secure)
    $quiz_id = intval($_REQUEST['quiz_id'] ?? $_REQUEST['id'] ?? 0);
}

$isAjax = isset($_POST['action']);

// 9. Rate Limiting (Prevent Spam)
// 9. Rate Limiting (Database Backed)
if ($isAjax) {
    require_once('../includes/database_rate_limiter.php');
    $rateLimiter = new DatabaseRateLimiter($conn);
    $ip_hash = md5($_SERVER['REMOTE_ADDR']);
    
    // Allow higher throughput for quizzes (e.g. 60 requests/min for saving answers)
    // But strict enough to stop script spam.
    $limit_check = $rateLimiter->check($ip_hash, 'quiz_action', RATE_LIMIT_REQUESTS, RATE_LIMIT_WINDOW);

    if (!$limit_check['allowed']) {
        die(json_encode(['status' => 'error', 'message' => 'Too many requests. Slow down.']));
    }
}

// Global Config (Handled above)


if (!$quiz_id) {
    header("Location: student_portal.php#student_quizzes.php");
    exit;
}

// ---------------------------------------------------------
// AJAX: Handle Save/Submit/Violation/Flag
// ---------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAjax) {
    header('Content-Type: application/json');
    $action = $_POST['action'];

    // Verify CSRF Token
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['status' => 'error', 'message' => 'CSRF Token Mismatch']);
        exit;
    }
    $attempt_id = $_POST['attempt_id'] ?? 0;
    
    // Verify attempt ID belongs to user
    $chk = $conn->prepare("SELECT id FROM quiz_attempts WHERE id=? AND student_id=?");
    $chk->bind_param("ii", $attempt_id, $student_id);
    $chk->execute();
    if (!$chk->get_result()->fetch_assoc()) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid attempt']);
        exit;
    }

    if ($action === 'save_answer') {
        $question_id = filter_var($_POST['question_id'], FILTER_VALIDATE_INT);
        if (!$question_id) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid question ID']);
            exit;
        }
        $option = $_POST['option'];
        
        // Validate option is A, B, C, or D
        if (!in_array($option, ['A', 'B', 'C', 'D'])) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid option format']);
            exit;
        }

        // Check if correct AND verify option exists
        $q_stmt = $conn->prepare("SELECT correct_option, option_a, option_b, option_c, option_d FROM quiz_questions WHERE id=?");
        $q_stmt->bind_param("i", $question_id);
        $q_stmt->execute();
        $q_res = $q_stmt->get_result()->fetch_assoc();
        
        if (!$q_res) {
            echo json_encode(['status' => 'error', 'message' => 'Question not found']);
            exit;
        }

        // Verify content existence
        $option_key = 'option_' . strtolower($option);
        if (empty($q_res[$option_key])) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid option selection']);
            exit;
        }

        $is_correct = ($q_res['correct_option'] === $option) ? 1 : 0;
        
        // Upsert Answer
        $stmt = $conn->prepare("INSERT INTO quiz_answers (attempt_id, question_id, selected_option, is_correct) 
                               VALUES (?, ?, ?, ?) 
                               ON DUPLICATE KEY UPDATE selected_option=?, is_correct=?");
        $stmt->bind_param("iisisi", $attempt_id, $question_id, $option, $is_correct, $option, $is_correct);
        if($stmt->execute()) {
             echo json_encode(['status' => 'success']);
        } else {
             echo json_encode(['status' => 'error', 'message' => 'DB Error']);
        }
        exit;
    }
    
    if ($action === 'toggle_flag') {
        $question_id = filter_var($_POST['question_id'], FILTER_VALIDATE_INT);
        if (!$question_id) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid question ID']);
            exit;
        }
        $is_flagged = $_POST['is_flagged'] === 'true' ? 1 : 0;
        
        // Store flag in quiz_answers
        $stmt = $conn->prepare("INSERT INTO quiz_answers (attempt_id, question_id, is_flagged) 
                               VALUES (?, ?, ?) 
                               ON DUPLICATE KEY UPDATE is_flagged=?");
        $stmt->bind_param("iiii", $attempt_id, $question_id, $is_flagged, $is_flagged);
        $stmt->execute();
        echo json_encode(['status' => 'success']);
        exit;
    }
    
    if ($action === 'log_violation') {
         $stmt = $conn->prepare("UPDATE quiz_attempts SET violations_count = violations_count + 1 WHERE id=?");
         $stmt->bind_param("i", $attempt_id);
         $stmt->execute();
         
         // 7. Hardcoded Security Limits Fix
         // FIX: Fetch actual limit from quizzes table
         $v_stmt = $conn->prepare("SELECT qa.violations_count, q.violation_limit 
                                  FROM quiz_attempts qa 
                                  JOIN quizzes q ON qa.quiz_id = q.id 
                                  WHERE qa.id = ?");
         $v_stmt->bind_param("i", $attempt_id);
         $v_stmt->execute();
         $v_res = $v_stmt->get_result()->fetch_assoc();
         
         $limit = $v_res['violation_limit'] ?? 2; // Use DB limit or default to 2
         if ($v_res['violations_count'] >= $limit) {
             // AUTO SUBMIT
             // Re-use submit logic or force a flag to client
             echo json_encode(['status' => 'success', 'force_submit' => true]);
             exit;
         }
         
         echo json_encode(['status' => 'success']);
         exit;
    }
    
    if ($action === 'submit_quiz') {
        // 10. Session Fixation Vulnerability Fix
        session_regenerate_id(true);

            // 18. Transaction for Critical Operations
        $conn->begin_transaction();
        try {
            // Check if attempt is already completed to prevent double scoring/submission
            $c_stmt = $conn->prepare("SELECT status FROM quiz_attempts WHERE id = ? FOR UPDATE");
            $c_stmt->bind_param("i", $attempt_id);
            $c_stmt->execute();
            $c_res = $c_stmt->get_result()->fetch_assoc();
            $c_stmt->close();
            if ($c_res && $c_res['status'] === 'completed') {
                throw new Exception("This quiz attempt has already been completed.");
            }

            // Server-Side Timing Validation
            $t_stmt = $conn->prepare("SELECT qa.start_time, q.duration_minutes 
                                     FROM quiz_attempts qa 
                                     JOIN quizzes q ON qa.quiz_id = q.id 
                                     WHERE qa.id = ?");
            $t_stmt->bind_param("i", $attempt_id);
            $t_stmt->execute();
            $t_res = $t_stmt->get_result()->fetch_assoc();
            $t_stmt->close();
            
            $took = 0; // Initialize to avoid undefined variable warning
            if ($t_res) {
                $created = strtotime($t_res['start_time']);
                $took = time() - $created;
                $allowed = ($t_res['duration_minutes'] * 60) + QUIZ_TIME_BUFFER; // 2 min buffer for lag
                
                if ($took < QUIZ_MIN_DURATION) { // Minimum 15 seconds
                     throw new Exception("Submission rejected: Time too short.");
                }
                // Optional: Enforce max time strictness (uncomment if strict closing is needed)
                // if ($took > $allowed) { throw new Exception("Time limit exceeded."); }
            }

            // Calculate Score
            $score_stmt = $conn->prepare("SELECT SUM(q.marks) as score 
                                         FROM quiz_answers qa 
                                         JOIN quiz_questions q ON qa.question_id = q.id 
                                         WHERE qa.attempt_id = ? AND qa.is_correct = 1");
            $score_stmt->bind_param("i", $attempt_id);
            $score_stmt->execute();
            $score_res = $score_stmt->get_result()->fetch_assoc();
            $score = $score_res['score'] ?? 0;
            $score_stmt->close();
            
            $end_time_str = date('Y-m-d H:i:s');
            $stmt = $conn->prepare("UPDATE quiz_attempts SET status='completed', end_time=?, score=? WHERE id=?");
            $stmt->bind_param("sdi", $end_time_str, $score, $attempt_id);
            if(!$stmt->execute()) {
                throw new Exception("Failed to update attempt status");
            }
            $stmt->close();
            
            $conn->commit();
            // 20. Audit Log
            $logs_dir = dirname(__DIR__) . '/logs';
            if (!is_dir($logs_dir)) {
                mkdir($logs_dir, 0755, true);
            }
            error_log("[" . date('Y-m-d H:i:s') . "] [QUIZ_SUBMIT] Student $student_id submitted quiz attempt $attempt_id (Score: $score, Time: ${took}s)\n", 3, $logs_dir . "/audit.log");
            
            echo json_encode(['status' => 'success', 'redirect' => 'student_portal.php#student_quizzes.php']);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Submission failed: ' . $e->getMessage()]);
        }
        exit;
    }
}

// ---------------------------------------------------------
// VIEW: Load Quiz Interface
// ---------------------------------------------------------

// 1. Fetch Quiz Info
if ($token) {
   // Already fetched ID, but let's get full data
    $stmt = $conn->prepare("SELECT * FROM quizzes WHERE id=? AND institution_id=?");
    $stmt->bind_param("ii", $quiz_id, $institution_id);
} else {
    // ID access
    $stmt = $conn->prepare("SELECT * FROM quizzes WHERE id=? AND institution_id=?");
    $stmt->bind_param("ii", $quiz_id, $institution_id);
}
// Actually the query is same since we resolved quiz_id
$stmt->execute();
$quiz = $stmt->get_result()->fetch_assoc();
if (!$quiz) die("Quiz not found.");

// Cache Quiz Configuration in Session
$_SESSION['quiz_' . $quiz_id . '_config'] = [
    'duration' => $quiz['duration_minutes'],
    'violation_limit' => $quiz['violation_limit'],
    'title' => $quiz['title']
];

// 2. Check/Start Attempt with Race Condition Protection
// 3. Race Condition Fix: Use Transaction & For Update
$conn->begin_transaction();
try {
    // Lock the rows for this user/quiz to prevent duplicate concurrent inserts
    $stmt = $conn->prepare("SELECT * FROM quiz_attempts WHERE quiz_id=? AND student_id=? FOR UPDATE");
    $stmt->bind_param("ii", $quiz_id, $student_id);
    $stmt->execute();
    $attempt = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $now = time();
    $end_ts = strtotime($quiz['end_time']);

    if (!$attempt) {
        if ($now > $end_ts) die("Quiz has expired.");
        
        // 2. Session Hijacking Risk: Regenerate session on critical action
        session_regenerate_id(true);
        
        $start_time_str = date('Y-m-d H:i:s', $now);
        // 3. Race Condition Fix: Use INSERT IGNORE to handle parallel requests safely
        $stmt = $conn->prepare("INSERT IGNORE INTO quiz_attempts (quiz_id, student_id, start_time) VALUES (?, ?, ?)");
        $stmt->bind_param("iis", $quiz_id, $student_id, $start_time_str);
        if (!$stmt->execute()) {
             throw new Exception("Failed to start quiz");
        }
        
        if ($stmt->affected_rows > 0) {
            $attempt_id = $stmt->insert_id;
        } else {
            // If ignored, it means it was inserted by another thread. Fetch it.
            $stmt = $conn->prepare("SELECT id FROM quiz_attempts WHERE quiz_id=? AND student_id=?");
            $stmt->bind_param("ii", $quiz_id, $student_id);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            if ($res) {
                 $attempt_id = $res['id'];
            } else {
                 throw new Exception("Failed to retrieve quiz attempt");
            }
        }
        $start_ts = $now;
        
        // 13. Attempt Cleanup (Garbage Collection) - 1 in 100 chance
        if (rand(1, 100) === 1) {
            // Delete incomplete attempts older than 24 hours (example policy)
            $conn->query("DELETE FROM quiz_attempts WHERE status = 'ongoing' AND start_time < (NOW() - INTERVAL 24 HOUR)");
        }
        
    } else {
        if ($attempt['status'] === 'completed') {
            $conn->commit();
            header("Location: student_portal.php#student_quizzes.php");
            exit;
        }
        $attempt_id = $attempt['id'];
        $start_ts = strtotime($attempt['start_time']);
    }
    $conn->commit();
} catch (Exception $e) {
    $conn->rollback();
    die("Error starting quiz: " . $e->getMessage());
}

// 3. Calculate Remaining Time
$elapsed = $now - $start_ts;
$allowed_duration = $quiz['duration_minutes'] * 60;
$remaining_seconds = $allowed_duration - $elapsed;

$time_until_close = $end_ts - $now;
if ($time_until_close < $remaining_seconds) {
    $remaining_seconds = $time_until_close;
}

if ($remaining_seconds <= 0) {
    die("Time is up.");
}

// 4. Fetch Questions EFFICIENTLY (N+1 Fix)
// 11. Weak Randomization Fix: Use CRC32 or built-in hashing
$hash_val = md5($student_id . '_' . $quiz_id . '__SECURE_SALT__' . $institution_id);
$seed = hexdec(substr($hash_val, 0, 8)); // Integer seed

// FIX: Inject seed directly as integer (RAND() param) to avoid binding issues, but ensure it is an integer.
$seed = intval($seed); // Double security

// JOIN quiz_answers to fetch saved state in ONE query
$query = "SELECT qq.*, qa.selected_option, qa.is_flagged 
          FROM quiz_questions qq USE INDEX (PRIMARY)
          LEFT JOIN quiz_answers qa USE INDEX (idx_attempt_question) 
              ON qa.question_id = qq.id AND qa.attempt_id = ?
          WHERE qq.quiz_id = ? 
          ORDER BY RAND(?)";

$q_stmt = $conn->prepare($query);
$q_stmt->bind_param("iii", $attempt_id, $quiz_id, $seed);
$q_stmt->execute();
$raw_questions = $q_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Reconstruct arrays for view
$questions = [];
$saved_answers = [];
$flagged_questions = [];

foreach ($raw_questions as $q) {
    $questions[] = $q;
    if (!empty($q['selected_option'])) {
        $saved_answers[$q['id']] = $q['selected_option'];
    }
    if (!empty($q['is_flagged']) && (int)$q['is_flagged'] === 1) {
        $flagged_questions[] = $q['id'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Exam: <?php echo htmlspecialchars($quiz['title']); ?></title>
    
    <!-- Skydash Template CSS -->
    <link rel="stylesheet" href="assets/vendors/feather/feather.css">
    <link rel="stylesheet" href="assets/vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="assets/vendors/css/vendor.bundle.base.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include '../includes/favicons.php'; ?>
    
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        body { 
            font-family: 'Signika', sans-serif !important; 
            user-select: none;
        }
        
        .quiz-navbar {
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            height: 70px;
        }
        
        .timer-badge {
            font-size: 1.2rem;
            font-weight: 700;
            color: #4B49AC;
            background: #e6e6ff;
            padding: 8px 20px;
            border-radius: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .timer-badge.warning {
            color: #FF4747;
            background: #ffe6e6;
            animation: pulse 1s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }
        
        .question-palette-card {
            height: calc(100vh - 100px);
            overflow-y: auto;
            position: sticky;
            top: 85px;
        }
        
        .question-btn {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            border: 1px solid #e3e3e3;
            background: white;
        }
        
        .question-btn:hover { transform: translateY(-2px); }
        .question-btn.completed { background: #10B981; color: white; border-color: #10B981; }
        .question-btn.active { background: #4B49AC; color: white; border-color: #4B49AC; box-shadow: 0 4px 10px rgba(75, 73, 172, 0.3); }
        .question-btn.flagged { border-color: #F59E0B; color: #F59E0B; position: relative; }
        .question-btn.flagged::after {
            content: ''; position: absolute; top: -3px; right: -3px; width: 10px; height: 10px;
            background: #F59E0B; border-radius: 50%; border: 2px solid white;
        }
        
        .question-container {
            min-height: 400px;
        }
        
        .option-card {
            border: 2px solid #f3f3f3;
            border-radius: 15px;
            padding: 20px;
            cursor: pointer;
            transition: all 0.2s;
            background: white;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .option-card:hover { border-color: #4B49AC; background: #f8f8ff; }
        .option-card.selected { border-color: #4B49AC; background: #eef2ff; box-shadow: 0 4px 15px rgba(75, 73, 172, 0.15); }
        
        .option-radio {
            width: 20px; height: 20px; accent-color: #4B49AC;
        }
        
        /* Fullscreen Overlay */
        #fullscreen-overlay {
            position: fixed; inset: 0; 
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); 
            z-index: 9999;
            display: flex; align-items: center; justify-content: center;
            text-align: center;
            overflow-y: auto;
            padding: 20px 0;
        }
        
        .violation-overlay {
            position: fixed; inset: 0; background: rgba(0,0,0,0.95); z-index: 10000;
            display: none; align-items: center; justify-content: center; color: white;
            overflow-y: auto;
            padding: 20px 0;
        }

        /* Mobile Optimization */
        @media (max-width: 768px) {
            .option-card { padding: 25px; } /* Larger tap targets */
            .question-btn { width: 45px; height: 45px; } /* Bigger palette buttons */
        }

        @media (max-width: 576px) {
            .timer-badge {
                position: fixed;
                bottom: 20px;
                left: 20px;
                z-index: 1000;
                box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            }
        }
    </style>
</head>
<body>

    <!-- Fullscreen Prompt -->
    <div id="fullscreen-overlay">
        <div class="container my-auto" style="max-width: 600px;">
            <div class="card shadow-lg border-0" style="border-radius: 20px;">
                <div class="card-body p-5 text-center">
                    <div class="mb-4">
                        <div class="d-inline-flex align-items-center justify-content-center bg-primary-soft rounded-circle" style="width: 80px; height: 80px; background: #eef2ff;">
                            <i class="ti-shield text-primary" style="font-size: 3rem;"></i>
                        </div>
                    </div>
                    <!-- 5. Client-Side Security Reliance Warning -->
                    <!-- Note: Client-side checks are not fool-proof but serve as a deterrent -->
                    <h3 class="fw-bold mb-2">Secure Assessment Environment</h3>
                    <p class="text-muted mb-4">Please review the rules before beginning your exam.</p>
                    
                    <div class="text-start bg-light rounded-4 p-4 mb-4 border mb-2">
                        <h6 class="fw-bold text-dark mb-3 small text-uppercase ls-1">Exam Rules & Regulations</h6>
                        <ul class="list-unstyled mb-0">
                            <li class="d-flex align-items-start mb-3">
                                <i class="ti-fullscreen text-primary mt-1 me-3"></i>
                                <div>
                                    <span class="fw-bold d-block text-dark">Fullscreen Required</span>
                                    <small class="text-muted">The exam must be taken in fullscreen mode. Exiting will trigger a violation.</small>
                                </div>
                            </li>
                            <li class="d-flex align-items-start mb-3">
                                <i class="ti-layers-alt text-danger mt-1 me-3"></i>
                                <div>
                                    <span class="fw-bold d-block text-dark">No Tab Switching</span>
                                    <small class="text-muted">Switching tabs or minimizing the window is strictly prohibited.</small>
                                </div>
                            </li>
                            <!-- 4. Client-Side Security Controls Disclaimer -->
                            <li class="d-flex align-items-start mb-3">
                                <i class="ti-info-alt text-info mt-1 me-3"></i>
                                <div>
                                    <span class="fw-bold d-block text-dark">Security Monitoring</span>
                                    <small class="text-muted">We monitor timing patterns and IP addresses to ensure integrity. Unusual activity will be flagged.</small>
                                </div>
                            </li>
                            <li class="d-flex align-items-start">
                                <i class="ti-alert text-warning mt-1 me-3"></i>
                                <div>
                                    <span class="fw-bold d-block text-dark">Strict Violation Limit</span>
                                    <small class="text-muted">Max <strong><?php echo isset($quiz['violation_limit']) ? $quiz['violation_limit'] : 2; ?> violations</strong> allowed. The exam will auto-submit if exceeded.</small>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <button class="btn btn-primary btn-lg btn-rounded w-100 py-3 shadow-lg hover-lift" id="btnEnableFullscreen">
                        <span class="fw-bold">I Agree & Start Assessment</span> <i class="ti-arrow-right ms-2"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Violation Warning -->
    <div id="violation-overlay" class="violation-overlay">
        <div class="text-center p-4">
            <i class="ti-alert mb-4 text-warning" style="font-size: 5rem;"></i>
            <h2 class="fw-bold text-white">Warning!</h2>
            <p class="fs-4">You have attempted to switch tabs or exit fullscreen.</p>
            <p class="text-warning">Violation <span id="violation-count">1</span>/<?php echo isset($quiz['violation_limit']) ? $quiz['violation_limit'] : 2; ?> Logged</p>
            <button class="btn btn-light btn-rounded mt-4 px-5" id="dismiss-violation-btn">Return to Quiz</button>
        </div>
    </div>

    <div class="container-scroller" id="main-interface" style="display: none;">
        <!-- Navbar -->
        <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row quiz-navbar">
            <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
                <a class="navbar-brand brand-logo px-4 text-primary fw-bold" href="#" style="font-size: 1.5rem;">
                    <i class="ti-book me-2"></i>Exam Portal
                </a>
            </div>
            <div class="navbar-menu-wrapper d-flex align-items-center justify-content-between">
                <h4 class="mb-0 fw-bold d-none d-md-block text-dark"><?php echo htmlspecialchars($quiz['title']); ?></h4>
                
                <div class="d-flex align-items-center gap-4">
                    <div id="progress-text" class="text-muted small fw-bold d-none d-sm-block">
                        0/<?php echo count($questions); ?> Answered
                    </div>
                    <div class="timer-badge" id="timer-badge" role="timer" aria-live="polite" aria-label="Time remaining">
                        <i class="ti-timer" aria-hidden="true"></i>
                        <span id="timer">--:--</span>
                    </div>
                    <button class="btn btn-primary btn-rounded fw-bold" id="btnConfirmSubmitHeader" style="color: white;">
                        Submit Exam <i class="ti-check-box ms-2"></i>
                    </button>
                </div>
            </div>
        </nav>

        <div class="container-fluid page-body-wrapper full-page-wrapper pt-5 mt-3">
            <div class="main-panel w-100">
                <div class="content-wrapper">
                <div class="row h-100">
                    <!-- Mobile Toggle Button -->
                    <div class="d-md-none position-fixed" style="bottom: 20px; right: 20px; z-index: 999;">
                        <button class="btn btn-primary rounded-circle shadow-lg js-toggle-mobile-palette" style="width: 50px; height: 50px;">
                            <i class="ti-layout-grid2"></i>
                        </button>
                    </div>

                    <!-- Question Palette -->
                    <div class="col-md-3 d-none d-md-block" id="question-palette-col">
                        <div class="card question-palette-card shadow-sm border-0">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-4">
                                     <h5 class="fw-bold mb-0"><i class="ti-layout-grid2 me-2"></i>Palette</h5>
                                     <button class="btn btn-sm btn-light d-md-none js-toggle-mobile-palette"><i class="ti-close"></i></button>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php foreach ($questions as $idx => $q): 
                                        $cls = '';
                                        if (isset($saved_answers[$q['id']])) $cls .= ' completed';
                                        if (in_array($q['id'], $flagged_questions)) $cls .= ' flagged';
                                    ?>
                                        <div class="question-btn <?php echo $cls; ?>" 
                                             id="btn-<?php echo $idx; ?>" 
                                             data-question-idx="<?php echo $idx; ?>">
                                            <?php echo $idx + 1; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                
                                <div class="mt-4 pt-4 border-top">
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <div class="question-btn completed" style="width: 20px; height: 20px; font-size: 0;"></div>
                                        <small class="text-muted">Answered</small>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <div class="question-btn flagged" style="width: 20px; height: 20px; font-size: 0;"></div>
                                        <small class="text-muted">Flagged</small>
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="question-btn active" style="width: 20px; height: 20px; font-size: 0;"></div>
                                        <small class="text-muted">Current</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Question Container -->
                    <div class="col-md-9">
                        <div class="card shadow-sm border-0 mb-4" style="border-radius: 20px;">
                            <div class="card-body p-4 p-md-5">
                                <?php foreach ($questions as $idx => $q): ?>
                                    <div class="question-block" id="q-<?php echo $idx; ?>" style="display: <?php echo $idx===0 ? 'block' : 'none'; ?>">
                                        <div class="d-flex justify-content-between align-items-start mb-4">
                                            <div class="badge badge-opacity-primary p-3 rounded">
                                                <h5 class="mb-0 fw-bold text-primary">Question <?php echo $idx + 1; ?></h5>
                                            </div>
                                            <div class="d-flex align-items-center gap-3">
                                                <span class="badge badge-outline-secondary"><?php echo $q['marks']; ?> Marks</span>
                                                <button class="btn btn-outline-warning btn-sm btn-icon-text js-btn-toggle-flag"
                                                        data-question-id="<?php echo $q['id']; ?>"
                                                        data-question-idx="<?php echo $idx; ?>">
                                                    <i class="ti-flag btn-icon-prepend"></i> Flag
                                                </button>
                                            </div>
                                        </div>
                                        
                                        <h4 class="mb-4 lh-base" style="font-weight: 500;">
                                            <?php echo nl2br(htmlspecialchars($q['question_text'])); ?>
                                        </h4>
                                        
                                        <div class="options-list d-flex flex-column gap-3">
                                            <?php foreach (['A', 'B', 'C', 'D'] as $opt): 
                                                $val = $q['option_' . strtolower($opt)];
                                                if(empty($val)) continue;
                                                $isChecked = (isset($saved_answers[$q['id']]) && $saved_answers[$q['id']] === $opt);
                                            ?>
                                                <label class="option-card <?php echo $isChecked ? 'selected' : ''; ?>" 
                                                       tabindex="0" 
                                                       role="radio" 
                                                       aria-checked="<?php echo $isChecked ? 'true' : 'false'; ?>">
                                                    <input type="radio" 
                                                           name="q_<?php echo $q['id']; ?>" 
                                                           value="<?php echo $opt; ?>" 
                                                           class="option-radio js-option-input"
                                                           style="pointer-events: none;"
                                                           data-question-id="<?php echo $q['id']; ?>"
                                                           data-option-key="<?php echo $opt; ?>"
                                                           data-question-idx="<?php echo $idx; ?>"
                                                           <?php echo $isChecked ? 'checked' : ''; ?>>
                                                    <div class="flex-grow-1">
                                                        <span class="fw-bold text-primary me-2"><?php echo $opt; ?>.</span>
                                                        <?php echo htmlspecialchars($val); ?>
                                                    </div>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>

                                        <div class="d-flex justify-content-between mt-5 pt-3 border-top">
                                            <button class="btn btn-light js-btn-scroll-question" <?php echo $idx === 0 ? 'disabled' : ''; ?> data-target-idx="<?php echo $idx - 1; ?>">
                                                <i class="ti-arrow-left me-2"></i> Previous
                                            </button>
                                            
                                            <?php if ($idx < count($questions) - 1): ?>
                                                <button class="btn btn-primary js-btn-scroll-question" data-target-idx="<?php echo $idx + 1; ?>">
                                                    Next Question <i class="ti-arrow-right ms-2"></i>
                                                </button>
                                            <?php else: ?>
                                                <button class="btn btn-success" id="btnSubmitQuiz">
                                                    Submit Exam <i class="ti-check-box ms-2"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <footer class="footer bg-white border-top mt-auto">
                <div class="d-sm-flex justify-content-center justify-content-sm-between">
                    <span class="text-muted text-center text-sm-left d-block d-sm-inline-block">Exam Portal © <?php echo date('Y'); ?></span>
                    <span class="float-none float-sm-right d-block mt-1 mt-sm-0 text-center">Auto-saving answers <i class="ti-cloud-up text-success ms-1"></i></span>
                </div>
            </footer>
            </div>
        </div>
    </div>

    <!-- Custom Toast & Modal CSS -->
    <style>
        /* Toast Notification */
        .custom-toast {
            position: fixed;
            top: 20px;
            right: -350px; /* Start off-screen */
            background: white;
            border-left: 4px solid #4B49AC;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            padding: 15px 20px;
            border-radius: 8px;
            z-index: 10000;
            display: flex;
            align-items: center;
            gap: 15px;
            min-width: 300px;
            transition: all 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55);
        }
        .custom-toast.show { right: 20px; }
        .custom-toast.success { border-left-color: #10B981; }
        .custom-toast.error { border-left-color: #EF4444; }
        .custom-toast.warning { border-left-color: #F59E0B; }
        
        .toast-icon { font-size: 1.5rem; }
        .toast-content h6 { margin: 0; font-weight: 700; color: #333; }
        .toast-content p { margin: 0; font-size: 0.9rem; color: #666; }

        /* Custom Confirm Modal */
        .custom-modal-backdrop {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0,0,0,0.5); z-index: 10001; 
            display: none; align-items: center; justify-content: center;
            opacity: 0; transition: opacity 0.3s;
        }
        .custom-modal-backdrop.show { opacity: 1; }
        .custom-confirm-modal {
            background: white; width: 90%; max-width: 400px;
            border-radius: 15px; padding: 25px; text-align: center;
            transform: scale(0.8); transition: transform 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .custom-modal-backdrop.show .custom-confirm-modal { transform: scale(1); }

        /* Auto Save Indicator */
        .auto-save-indicator {
            position: fixed; bottom: 80px; right: 20px;
            background: #10B981; color: white; padding: 8px 16px;
            border-radius: 20px; font-size: 0.85rem; opacity: 0;
            transition: opacity 0.3s; z-index: 999;
        }
        .auto-save-indicator.show { opacity: 1; }
    </style>

    <!-- Custom Toast HTML -->
    <div id="toast-container" class="custom-toast">
        <div class="toast-icon" id="toast-icon"></div>
        <div class="toast-content">
            <h6 id="toast-title">Notification</h6>
            <p id="toast-msg">Message goes here</p>
        </div>
    </div>

    <!-- Custom Confirm Modal HTML -->
    <div id="confirm-modal" class="custom-modal-backdrop">
        <div class="custom-confirm-modal">
            <div class="mb-3 text-warning">
                <i class="ti-help-alt" style="font-size: 3rem;"></i>
            </div>
            <h4 class="fw-bold mb-2">Are you sure?</h4>
            <p class="text-muted mb-4" id="confirm-msg">Do you want to proceed?</p>
            <div class="d-flex gap-2 justify-content-center">
                <button class="btn btn-light" id="btnCloseConfirm">Cancel</button>
                <button class="btn btn-primary" id="confirm-yes-btn">Yes, Proceed</button>
            </div>
        </div>
    </div>

    <!-- Auto Save Indicator -->
    <div id="auto-save-indicator" class="auto-save-indicator">
        <i class="ti-check me-1"></i> Saved
    </div>

    <!-- Scripts -->
    <script src="assets/vendors/js/vendor.bundle.base.js"></script>
    <script src="assets/js/template.js"></script>
    
    <script>
        const attemptId = <?php echo (int)$attempt_id; ?>;
        const quizId = <?php echo (int)$quiz_id; ?>;
        const totalQuestions = <?php echo (int)count($questions); ?>;
        let remainingTime = <?php echo (int)$remaining_seconds; ?>;
        let currentIdx = 0;
        let violationCount = <?php echo (int)($attempt['violations_count'] ?? 0); ?>;
        // 10. Hardcoded Violation Limit (Configurable)
        const maxViolations = <?php echo (int)(isset($quiz['violation_limit']) ? $quiz['violation_limit'] : 2); ?>; 
        let isFullScreen = false;
        let timerInterval = null; // FIX: Global timer reference
        const csrfToken = "<?php echo $_SESSION['csrf_token']; ?>";
        
        // -------------------------------------------------------------
        // UI Helpers: Toast & Modal
        // -------------------------------------------------------------
        function showToast(title, msg, type = 'info') {
            const toast = document.getElementById('toast-container');
            const icon = document.getElementById('toast-icon');
            
            // Set content
            document.getElementById('toast-title').textContent = title;
            document.getElementById('toast-msg').textContent = msg;
            
            // Set style
            toast.className = `custom-toast ${type} show`;
            
            // Set Icon
            if(type==='success') icon.innerHTML = '<i class="ti-check text-success"></i>';
            else if(type==='error') icon.innerHTML = '<i class="ti-close text-danger"></i>';
            else if(type==='warning') icon.innerHTML = '<i class="ti-alert text-warning"></i>';
            else icon.innerHTML = '<i class="ti-info-alt text-primary"></i>';
            
            // Auto hide
            setTimeout(() => {
                toast.classList.remove('show');
            }, 4000);
        }

        let confirmCallback = null;
        function showConfirm(msg, callback) {
            document.getElementById('confirm-msg').textContent = msg;
            const modal = document.getElementById('confirm-modal');
            modal.style.display = 'flex';
            // Slight delay for animation
            setTimeout(() => modal.classList.add('show'), 10);
            
            confirmCallback = callback;
        }

        function closeConfirm() {
            const modal = document.getElementById('confirm-modal');
            modal.classList.remove('show');
            setTimeout(() => modal.style.display = 'none', 300);
            confirmCallback = null;
        }

        document.getElementById('confirm-yes-btn').addEventListener('click', function() {
            if(confirmCallback) confirmCallback();
            closeConfirm();
        });

        // -------------------------------------------------------------
        // Core Logic
        // -------------------------------------------------------------

        let timerStarted = false;
        // Timer
        function startTimer() {
            if (timerStarted) return; // Prevent duplicate timers
            timerStarted = true;
            
            // FIX: Clear existing timer to prevent multiple intervals (2x/3x speedup)
            if (timerInterval) clearInterval(timerInterval);
            
            updateTimerOnly();
            timerInterval = setInterval(() => {
                remainingTime--;
                updateTimerOnly();
                
                // UX: Better Timer Warning
                if (remainingTime === 300) {
                    showToast('Time Warning', '5 minutes remaining!', 'warning');
                } else if (remainingTime === 60) {
                    showToast('Final Minute', '1 minute remaining! Auto-submitting soon.', 'error');
                }

                if (remainingTime <= 0) {
                    clearInterval(timerInterval);
                    submitQuiz(true);
                }
            }, 1000);
        }

        let saveTimeout = null;

        // Selection (Debounced & Enhanced)
        window.selectOption = function(radio, qId, opt, idx) {
            const container = radio.closest('.options-list');
            container.querySelectorAll('.option-card').forEach(c => c.classList.remove('selected'));
            radio.closest('.option-card').classList.add('selected');
            document.getElementById('btn-' + idx).classList.add('completed');
            
            updateProgress();

            // Debounce: Clear previous save request
            if (saveTimeout) clearTimeout(saveTimeout);
            
            saveTimeout = setTimeout(() => {
                $.post('take_quiz.php', {
                    action: 'save_answer', quiz_id: quizId, attempt_id: attemptId,
                    question_id: qId, option: opt, csrf_token: csrfToken
                })
                .done((res) => {
                    if (res.status === 'success') {
                        showAutoSaveIndicator();
                    } else {
                         showToast('Error', 'Save failed: ' + res.message, 'error');
                    }
                })
                .fail(() => {
                     showToast('Connection Error', 'Failed to save answer. Retrying...', 'warning');
                     setTimeout(() => window.selectOption(radio, qId, opt, idx), 2000);
                });
            }, 300);
        };

        function showAutoSaveIndicator() {
            const indicator = document.getElementById('auto-save-indicator');
            if(!indicator) return;
            indicator.classList.add('show');
            setTimeout(() => indicator.classList.remove('show'), 2000);
        }


        function updateTimerOnly() {
            const m = Math.floor(remainingTime / 60);
            const s = remainingTime % 60;
            const text = `${m}:${s.toString().padStart(2, '0')}`;
            document.getElementById('timer').textContent = text;
            
            if (remainingTime < 300) document.getElementById('timer-badge').classList.add('warning');
        }
        
        // Fullscreen & Validation
        function enableFullscreen() {
            const el = document.documentElement;
            const requestMethod = el.requestFullscreen || el.webkitRequestFullscreen || el.mozRequestFullScreen || el.msRequestFullscreen;

            if (requestMethod) {
                requestMethod.call(el).then(() => {
                    document.getElementById('fullscreen-overlay').style.display = 'none';
                    document.getElementById('main-interface').style.display = 'block';
                    isFullScreen = true;
                    startTimer();
                }).catch(err => {
                    showToast('Error', 'Could not enter fullscreen mode.', 'error');
                });
            } else {
                showToast('Not Supported', 'Fullscreen mode is not supported in this browser.', 'error');
            }
        }

        // Detect Fullscreen Exit
        function checkFullscreenState() {
            // If main interface is active, we MUST be in fullscreen
            if (document.getElementById('main-interface').style.display === 'block') {
                if (!document.fullscreenElement && !document.webkitIsFullScreen && !document.mozFullScreen && !document.msFullscreenElement) {
                    isFullScreen = false;
                    logViolation("Exited Fullscreen Mode");
                } else {
                    isFullScreen = true;
                }
            }
        }

        ['fullscreenchange', 'webkitfullscreenchange', 'mozfullscreenchange', 'msfullscreenchange'].forEach(
            evt => document.addEventListener(evt, checkFullscreenState, false)
        );

        // Detect Tab Switching
        document.addEventListener('visibilitychange', () => {
             if(document.hidden && document.getElementById('main-interface').style.display === 'block') {
                 logViolation("Switched Tabs/Minimized Window");
             }
        });
        
        function checkFocus() {
            if(!document.hasFocus() && document.getElementById('main-interface').style.display === 'block') {
               // Optional: sensitive focus check
               // logViolation("Lost Focus"); 
            }
        }
        // setInterval(checkFocus, 1000); 

        function logViolation(reason) {
            // Prevent spamming
            if(document.getElementById('violation-overlay').style.display === 'flex') return;

            violationCount++;
            document.getElementById('violation-count').textContent = violationCount;
            document.getElementById('violation-overlay').style.display = 'flex';
            
            // Server Log (Using fetch to handle response)
            fetch('take_quiz.php', {
                method: 'POST',
		headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                // Pass Token + Quiz ID (internal)
                body: `action=log_violation&token=<?php echo urlencode($token); ?>&quiz_id=${quizId}&attempt_id=${attemptId}&csrf_token=${csrfToken}`
            })
            .then(r => r.json())
            .then(data => {
                if (data.force_submit) {
                     showToast('Violation Limit', 'Server enforced auto-submit.', 'error');
                     setTimeout(() => submitQuiz(true), 1500);
                }
            });
            
            if(violationCount >= maxViolations) {
                // FIX: Disable return button
                const btn = document.getElementById('dismiss-violation-btn');
                if(btn) {
                    btn.disabled = true;
                    btn.textContent = "Limit Reached. Submitting...";
                }
                showToast('Violation Limit', 'Too many violations. Auto-submitting quiz.', 'error');
                setTimeout(() => submitQuiz(true), 3000);
            }
        }

        function dismissViolation() {
            document.getElementById('violation-overlay').style.display = 'none';
            // Try re-entering fullscreen
            enableFullscreen();
        }

        // Navigation
        function scrollToQuestion(idx) {
            if(idx < 0 || idx >= totalQuestions) return;
            
            document.querySelectorAll('.question-block').forEach(el => el.style.display = 'none');
            document.getElementById('q-' + idx).style.display = 'block';
            
            document.querySelectorAll('[id^="btn-"]').forEach(b => b.classList.remove('active'));
            document.getElementById('btn-' + idx).classList.add('active');
            
            currentIdx = idx;
        }

        
        // Flag
        window.toggleFlag = function(qId, idx) {
            const btn = document.getElementById('btn-' + idx);
            const isFlagged = btn.classList.contains('flagged');
            
            if(isFlagged) {
                btn.classList.remove('flagged');
                showToast('Flag Removed', 'Question unflagged.', 'info');
            } else {
                btn.classList.add('flagged');
                showToast('Flagged', 'Question flagged for review.', 'warning');
            }
            
            $.post('take_quiz.php', {
                action: 'toggle_flag', quiz_id: quizId, attempt_id: attemptId,
                question_id: qId, is_flagged: !isFlagged, csrf_token: csrfToken
            });
        };
        
        // Submit
        window.confirmSubmit = function() {
            showConfirm("Are you sure you want to submit? Ensure you have answered all questions.", function() {
                submitQuiz(false);
            });
        };
        
        function submitQuiz(force) {
            // Disable submit buttons to prevent double-click
            const b = document.querySelectorAll('button[onclick*="confirmSubmit"], button[onclick*="submitQuiz"], button.btn-success');
            b.forEach(btn => {
                if (!btn.getAttribute('data-original-html')) {
                    btn.setAttribute('data-original-html', btn.innerHTML);
                }
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Submitting...';
            });

            function restoreSubmitButtons() {
                b.forEach(btn => {
                    const orig = btn.getAttribute('data-original-html');
                    if (orig) {
                        btn.innerHTML = orig;
                    }
                    btn.disabled = false;
                });
            }

            if(force) showToast('Time Up', 'Auto-submitting your exam...', 'error');
            else showToast('Submitting', 'Please wait...', 'info');
            
            $.post('take_quiz.php', {
                action: 'submit_quiz', quiz_id: quizId, attempt_id: attemptId, csrf_token: csrfToken
            }, function(res) {
                if(res.status === 'success') {
                    showToast('Success', 'Exam submitted successfully!', 'success');
                    window.onbeforeunload = null; // FIX: Disable leave warning
                    setTimeout(() => window.location.href = res.redirect, 1500);
                } else {
                    showToast('Error', res.message || 'Submission failed.', 'error');
                    restoreSubmitButtons();
                    // FIX: If force submit fails (e.g. time limit), we should probably still redirect
                    if (force) {
                        window.onbeforeunload = null; // FIX: Disable leave warning
                        setTimeout(() => window.location.href = 'student_portal.php', 3000);
                    }
                }
            }, 'json').fail(function(xhr) {
                console.error(xhr.responseText);
                showToast('Error', 'Network or server error. Retrying...', 'error');
                restoreSubmitButtons();
                // FIX: Retry logic or safety redirect
                if (force) {
                    window.onbeforeunload = null; // FIX: Disable leave warning
                    setTimeout(() => window.location.href = 'student_portal.php', 5000);
                }
            });
        }
        
        // Shortcuts
        document.addEventListener('keydown', e => {
            if(e.key === 'ArrowRight') scrollToQuestion(currentIdx + 1);
            if(e.key === 'ArrowLeft') scrollToQuestion(currentIdx - 1);
            
            // Keyboard Nav: Enter selects current focused option
            if(e.key === 'Enter' && document.activeElement.classList.contains('option-card')) {
                document.activeElement.querySelector('input').click();
            }
        });

        function updateProgress() {
            const answered = document.querySelectorAll('[id^="btn-"].completed').length;
            const el = document.getElementById('progress-text');
            if (el) el.textContent = `${answered}/${totalQuestions} Answered`;
        }
        
        // Final Initialization
        window.addEventListener('load', () => {
            updateProgress();
            
            // Progress Persistence: Restore scroll position
            const savedPos = localStorage.getItem(`quiz_pos_${quizId}_${attemptId}`);
            if (savedPos !== null) {
                scrollToQuestion(parseInt(savedPos));
            }
        });

        // Network Status Monitor
        window.addEventListener('online', () => showToast('Connected', 'Internet connection restored.', 'success'));
        window.addEventListener('offline', () => showToast('Offline', 'No internet. Saving will pause until reconnected.', 'warning'));


        
        // Prevent Copy
        document.addEventListener('copy', e => {
            e.preventDefault();
            showToast('Warning', 'Copying content is disabled.', 'warning');
        });

        // Wrap scrollToQuestion to save position (Fixed to avoid infinite recursion)
        const _originalScroll = scrollToQuestion;
        scrollToQuestion = function(idx) {
            _originalScroll(idx);
            localStorage.setItem(`quiz_pos_${quizId}_${attemptId}`, idx);
        };
        
        // Warn on Reload/Close
        window.onbeforeunload = function() {
            // Only warn if quiz is active and not submitted
            if (document.getElementById('main-interface').style.display === 'block') {
                return "Are you sure you want to leave? Your exam timer will continue running.";
            }
        };
        // Mobile Palette Toggle (Fixed Implementation)
        function toggleMobilePalette() {
            const col = document.getElementById('question-palette-col');
            if (col.classList.contains('d-md-block')) {
                // Show palette
                col.classList.remove('d-md-block');
                col.classList.add('d-block', 'position-fixed');
                col.style.top = '0';
                col.style.left = '0';
                col.style.width = '100%';
                col.style.height = '100%';
                col.style.zIndex = '1050';
                col.style.background = 'white';
                col.style.padding = '20px';
                document.body.style.overflow = 'hidden'; // Prevent scroll
            } else {
                // Hide palette
                col.classList.add('d-md-block');
                col.classList.remove('d-block', 'position-fixed');
                col.style = ''; // Reset all inline styles
                document.body.style.overflow = ''; // Restore scroll
            }
        }

        // Contextmenu & CSP Event Listener Bindings for take_quiz.php
        document.addEventListener('contextmenu', function(e) {
            e.preventDefault();
        });

        document.getElementById('btnEnableFullscreen')?.addEventListener('click', function() {
            if (typeof enableFullscreen === 'function') enableFullscreen();
        });
        document.getElementById('dismiss-violation-btn')?.addEventListener('click', function() {
            if (typeof dismissViolation === 'function') dismissViolation();
        });
        document.getElementById('btnConfirmSubmitHeader')?.addEventListener('click', function() {
            if (typeof confirmSubmit === 'function') confirmSubmit();
        });
        document.getElementById('btnSubmitQuiz')?.addEventListener('click', function() {
            if (typeof confirmSubmit === 'function') confirmSubmit();
        });
        document.getElementById('btnCloseConfirm')?.addEventListener('click', function() {
            if (typeof closeConfirm === 'function') closeConfirm();
        });

        document.addEventListener('click', function(e) {
            const togglePal = e.target.closest('.js-toggle-mobile-palette');
            if (togglePal) {
                if (typeof toggleMobilePalette === 'function') toggleMobilePalette();
                return;
            }

            const qBtn = e.target.closest('.question-btn[data-question-idx]');
            if (qBtn) {
                const idx = parseInt(qBtn.dataset.questionIdx);
                if (typeof scrollToQuestion === 'function') scrollToQuestion(idx);
                return;
            }

            const scrollBtn = e.target.closest('.js-btn-scroll-question');
            if (scrollBtn) {
                const idx = parseInt(scrollBtn.dataset.targetIdx);
                if (typeof scrollToQuestion === 'function') scrollToQuestion(idx);
                return;
            }

            const flagBtn = e.target.closest('.js-btn-toggle-flag');
            if (flagBtn) {
                const qId = parseInt(flagBtn.dataset.questionId);
                const idx = parseInt(flagBtn.dataset.questionIdx);
                if (typeof toggleFlag === 'function') toggleFlag(qId, idx);
                return;
            }
        });

        document.addEventListener('change', function(e) {
            if (e.target && e.target.classList.contains('js-option-input')) {
                const qId = parseInt(e.target.dataset.questionId);
                const optKey = e.target.dataset.optionKey;
                const idx = parseInt(e.target.dataset.questionIdx);
                if (typeof selectOption === 'function') selectOption(e.target, qId, optKey, idx);
            }
        });
    </script>
</body>
</html>
