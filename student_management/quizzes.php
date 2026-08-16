<?php
/**
 * Controller: Quizzes Management (Previous UI Design Restored)
 * ScholarAIMS Service-Layer Architecture
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/QuizService.php');
require_once('../includes/SecurityHelper.php');

// 1. Require Authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

// 2. Require Approved Institution
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);
$user_id = (int)($_SESSION['user_id'] ?? 0);
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// 3. Permission Check
if (!checkPermission('quizzes')) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    } else {
        header("Location: index.php?error=unauthorized");
    }
    exit;
}

// 4. Standard SPA Redirect for Direct Browser Requests
if (!$isAjax && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $queryString = !empty($_SERVER['QUERY_STRING']) ? '&' . $_SERVER['QUERY_STRING'] : '';
    header("Location: index.php?module=quizzes.php" . $queryString);
    exit;
}

// 5. CSRF Token Initialization
if (function_exists('generateCSRFToken')) {
    $csrf_token = generateCSRFToken();
} else {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $csrf_token = $_SESSION['csrf_token'];
}

// 6. Access Restriction Handling
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);
$user_tech_ids = [];
if (!empty($_SESSION['user_id'])) {
    $tech_stmt = $conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
    if ($tech_stmt) {
        $tech_stmt->bind_param("i", $_SESSION['user_id']);
        $tech_stmt->execute();
        $t_res = $tech_stmt->get_result();
        while ($t_row = $t_res->fetch_assoc()) {
            $user_tech_ids[] = intval($t_row['technology_id']);
        }
        $tech_stmt->close();
    }
}

// 7. Initialize Service Layer
$quizService = new QuizService($conn, $institution_id, $active_session_id, $user_id);

// 8. Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid']);
        exit;
    }

    if ($_POST['action'] === 'delete_quiz') {
        $quiz_id = intval($_POST['quiz_id'] ?? 0);
        $deleted = $quizService->deleteQuiz($quiz_id, $user_tech_ids, $is_restricted_role);
        if ($deleted) {
            logAdminAction($conn, $institution_id, $_SESSION['email'] ?? '', "QUIZ_DELETE", "Deleted quiz ID: $quiz_id");
            echo json_encode(['success' => true, 'message' => 'Quiz deleted successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to delete quiz or access denied.']);
        }
        exit;
    }
}

// 9. Fetch Filtered Data
$class_filter = trim($_GET['class'] ?? $_GET['class_name'] ?? '');
$filter_dt = trim($_GET['filter_dt'] ?? '');
$search_filter = trim($_GET['search'] ?? '');

$filters = [
    'search' => $search_filter,
    'class_name' => $class_filter,
];

if (!empty($filter_dt)) {
    $dt_parts = explode('_', $filter_dt);
    if (!empty($dt_parts[0])) $filters['department_id'] = intval($dt_parts[0]);
    if (!empty($dt_parts[1])) $filters['technology_id'] = intval($dt_parts[1]);
}

$page = max(1, intval($_GET['page'] ?? 1));
$limit = 10;

$data = $quizService->getQuizzesList($filters, $page, $limit, $user_tech_ids, $is_restricted_role);
$quizzes = $data['quizzes'];
$total_records = $data['total'];
$current_page = $data['page'];
$total_pages = $data['total_pages'];

// Dropdown Helper Data
$classes = [];
$c_res = $conn->query("SELECT DISTINCT class_name FROM students WHERE institution_id = $institution_id AND status = 'active'");
if ($c_res) while ($r = $c_res->fetch_assoc()) $classes[] = $r['class_name'];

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

$msg = $_GET['msg'] ?? '';
$flash_text = '';
if ($msg === 'created') $flash_text = 'Quiz created successfully!';
elseif ($msg === 'updated') $flash_text = 'Quiz updated successfully!';
?>

<link rel="stylesheet" href="assets/css/quiz.css?v=<?php echo file_exists('assets/css/quiz.css') ? filemtime('assets/css/quiz.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<div class="container-fluid pt-4 mb-5 px-4">
    <?php if (!empty($flash_text)): ?>
    <script>
    if (typeof window.showToast === 'function') {
        window.showToast(<?php echo json_encode($flash_text); ?>, 'success');
    }
    </script>
    <?php endif; ?>

    <!-- Page Header (Previous UI Design) -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1">
                <i class="fas fa-clipboard-check text-primary page-title-icon"></i>
                My Quizzes
            </h2>
            <p class="text-info fw-medium mb-0 page-subtitle">Create and manage your online assessments</p>
        </div>
        <div class="quiz-controls-row">
            <select id="filterClass" class="pro-filter-select shadow-none filter-class-select">
                <option value="">All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>>
                        Class <?php echo htmlspecialchars($c); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
                <select id="filterDeptTech" class="pro-filter-select shadow-none filter-program-select">
                    <option value=""><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Departs/Progs'; ?></option>
                    <?php foreach ($departments as $dept): 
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
                                <option value="<?php echo $dept['id']; ?>_" <?php echo ($filter_dt == $dept['id'] . '_') ? 'selected' : ''; ?>>Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                            <?php endif; ?>
                            <?php foreach ($dept['programs'] as $prog): 
                                if ($is_restricted_role && !in_array($prog['id'], $user_tech_ids)) continue;
                            ?>
                                <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>" <?php echo ($filter_dt == $dept['id'] . '_' . $prog['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($prog['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <div class="pro-search-box">
                <i class="fas fa-search pro-search-icon"></i>
                <input type="text" id="searchInput" class="form-control pro-search-input shadow-none" placeholder="Search quizzes..." value="<?php echo htmlspecialchars($search_filter); ?>">
                <button type="button" class="btn-search-clear" style="<?php echo empty($search_filter) ? 'display:none;' : 'display:inline-flex;'; ?>" aria-label="Clear search"><i class="ti ti-x fas fa-times"></i></button>
            </div>
        </div>
    </div>

    <!-- Quizzes Table List Partial -->
    <?php include('views/quizzes/list_table.php'); ?>

    <!-- Floating Action Button -->
    <button class="floating-add-btn shadow-lg" id="btnFloatingCreateQuiz" title="Create Quiz">
        <i class="fas fa-plus"></i>
    </button>
</div>

<script src="assets/js/quiz.js?v=<?php echo file_exists('assets/js/quiz.js') ? filemtime('assets/js/quiz.js') : time(); ?>"></script>
<script>
function loadQuizzes(pageNum = 1) {
    const classVal = document.getElementById('filterClass')?.value || '';
    const dtVal = document.getElementById('filterDeptTech')?.value || '';
    const searchVal = document.getElementById('searchInput')?.value || '';
    if (typeof loadModule === 'function') {
        loadModule(`quizzes.php?page=${pageNum}&class=${encodeURIComponent(classVal)}&filter_dt=${encodeURIComponent(dtVal)}&search=${encodeURIComponent(searchVal)}`);
    } else {
        window.location.href = `index.php?module=quizzes.php&page=${pageNum}&class=${encodeURIComponent(classVal)}&filter_dt=${encodeURIComponent(dtVal)}&search=${encodeURIComponent(searchVal)}`;
    }
}
window.loadQuizzes = loadQuizzes;

// Filter and Search Events
document.getElementById('filterClass')?.addEventListener('change', () => loadQuizzes(1));
document.getElementById('filterDeptTech')?.addEventListener('change', () => loadQuizzes(1));

const quizSearchInput = document.getElementById('searchInput');
if (quizSearchInput) {
    const filterQuizList = function(e) {
        if (e && e.key === 'Enter') {
            loadQuizzes(1);
            return;
        }

        let filter = (quizSearchInput.value || '').toLowerCase().trim();
        let items = document.querySelectorAll('.quiz-item');
        let visibleCount = 0;

        items.forEach(function(item) {
            let text = item.textContent.toLowerCase();
            let matches = (filter === '' || text.includes(filter));
            if (matches) {
                item.classList.remove('is-search-hidden');
                item.style.display = '';
                visibleCount++;
            } else {
                item.classList.add('is-search-hidden');
                item.style.display = 'none';
            }
        });

        let noMatchRow = document.getElementById('noQuizSearchMatch');
        if (visibleCount === 0 && items.length > 0 && filter !== '') {
            if (!noMatchRow) {
                const tbody = document.querySelector('#quizTable tbody') || document.querySelector('tbody');
                if (tbody) {
                    noMatchRow = document.createElement('tr');
                    noMatchRow.id = 'noQuizSearchMatch';
                    noMatchRow.innerHTML = '<td colspan="6" class="text-center py-5 text-muted"><i class="fas fa-search mb-2 fa-2x d-block opacity-50"></i>No matching quizzes found.</td>';
                    tbody.appendChild(noMatchRow);
                }
            } else {
                noMatchRow.style.display = '';
            }
        } else if (noMatchRow) {
            noMatchRow.style.display = 'none';
        }
    };

    quizSearchInput.addEventListener('input', filterQuizList);
    quizSearchInput.addEventListener('keyup', filterQuizList);
    quizSearchInput.addEventListener('change', filterQuizList);
    window.filterQuizList = filterQuizList;
}

document.getElementById('btnFloatingCreateQuiz')?.addEventListener('click', (e) => {
    e.stopPropagation();
    if (typeof loadModule === 'function') loadModule('create_quiz.php');
    else window.location.href = 'index.php?module=create_quiz.php';
});

document.addEventListener('click', function(e) {
    const delBtn = e.target.closest('.js-btn-delete-quiz');
    if (delBtn) {
        const quizId = delBtn.dataset.id;
        const title = delBtn.dataset.title || 'Quiz';

        if (confirm(`Are you sure you want to delete "${title}"? All student attempts will be deleted.`)) {
            const fd = new FormData();
            fd.append('action', 'delete_quiz');
            fd.append('quiz_id', quizId);
            fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');

            fetch('quizzes.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        if (typeof window.showToast === 'function') window.showToast(res.message, 'success');
                        if (typeof window.loadModule === 'function') {
                            window.loadModule('quizzes.php');
                        } else {
                            window.location.reload();
                        }
                    } else {
                        alert(res.message || 'Error deleting quiz.');
                    }
                });
        }
        return;
    }

    const pageBtn = e.target.closest('.js-btn-quiz-page');
    if (pageBtn) {
        const pageNum = parseInt(pageBtn.dataset.page, 10);
        if (!isNaN(pageNum) && pageNum > 0) {
            loadQuizzes(pageNum);
        }
        return;
    }
});
</script>
