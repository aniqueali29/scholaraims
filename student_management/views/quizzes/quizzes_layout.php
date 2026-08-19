<?php
/**
 * Quizzes Management Presentation Shell Partial - Step 49 Refactored
 * 
 * ScholarAIMS Enterprise Architecture
 * Preserves stylesheet links, CSRF meta tags, toast notifications, page headers,
 * filter dropdowns, search inputs, list table partial inclusion, floating create button,
 * and inline JavaScript hooks (loadQuizzes, search filtering, delete quiz action).
 */
?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="assets/css/quiz.css?v=<?php echo file_exists('assets/css/quiz.css') ? filemtime('assets/css/quiz.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<div class="quizzes-page-wrap">
    <?php if (!empty($flash_text)): ?>
    <script nonce="<?= CSP_NONCE; ?>">
    if (typeof window.showToast === 'function') {
        window.showToast(<?php echo json_encode($flash_text); ?>, 'success');
    }
    </script>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
                <i class="fas fa-clipboard-check text-primary page-title-icon"></i>
                My Quizzes
            </h2>
            <p class="text-secondary mb-0">Create and manage your online assessments</p>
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
                    <option value=""><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Programs'; ?></option>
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

<script src="assets/js/quiz.js?v=<?php echo file_exists('assets/js/quiz.js') ? filemtime('assets/js/quiz.js') : time(); ?>" nonce="<?= CSP_NONCE; ?>"></script>
<script nonce="<?= CSP_NONCE; ?>">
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

        const doDelete = () => {
            const fd = new FormData();
            fd.append('action', 'delete_quiz');
            fd.append('quiz_id', quizId);
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
                          document.querySelector('[data-csrf-token]')?.getAttribute('data-csrf-token') ||
                          window.currentCsrfToken ||
                          '';
            fd.append('csrf_token', token);

            const ajaxUrl = typeof getAjaxTargetUrl === 'function' ? getAjaxTargetUrl('quizzes.php') : 'quizzes.php';

            fetch(ajaxUrl, { 
                method: 'POST', 
                body: fd,
                headers: {
                    'X-CSRF-Token': token,
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        if (typeof window.showToast === 'function') {
                            window.showToast(res.message || 'Quiz deleted successfully.', 'success');
                        }
                        if (typeof window.loadModule === 'function') {
                            window.loadModule('quizzes.php');
                        } else {
                            window.location.reload();
                        }
                    } else {
                        if (typeof window.showToast === 'function') {
                            window.showToast(res.message || 'Error deleting quiz.', 'error');
                        } else {
                            alert(res.message || 'Error deleting quiz.');
                        }
                    }
                })
                .catch(err => {
                    if (typeof window.showToast === 'function') {
                        window.showToast('Failed to delete quiz. Please try again.', 'error');
                    }
                });
        };

        const confirmMsg = `Are you sure you want to delete "${title}"? All student attempts will be deleted.`;
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Quiz', confirmMsg, doDelete);
        } else if (confirm(confirmMsg)) {
            doDelete();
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
