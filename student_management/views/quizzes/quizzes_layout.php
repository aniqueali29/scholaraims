<?php
/**
 * Quizzes Management Presentation Shell Partial - Step 49 Refactored
 * 
 * ScholarAIMS Enterprise Architecture
 * Preserves stylesheet links, CSRF meta tags, toast notifications, page headers,
 * filter dropdowns, search inputs, list table partial inclusion, floating create button,
 * and inline JavaScript hooks (loadQuizzes, search filtering, delete quiz action).
 */
require_once __DIR__ . '/../layout/page_header.php';
?>
<link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/quiz.css?v=<?php echo file_exists('assets/css/quiz.css') ? filemtime('assets/css/quiz.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<link rel="stylesheet" href="assets/css/learning_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/learning_workspace.css') ?>">
<div class="sa-module-page learn-page quizzes-page-wrap">
    <?php if (!empty($flash_text)): ?>
    <script nonce="<?= CSP_NONCE; ?>">
    if (typeof window.showToast === 'function') {
        window.showToast(<?php echo json_encode($flash_text); ?>, 'success');
    }
    </script>
    <?php endif; ?>

    <header class="learn-head">
        <div><h2>Quizzes</h2><p>Create assessments and track student attempts.</p></div>
        <button type="button" class="btn btn-primary" id="btnFloatingCreateQuiz"><i class="fas fa-plus" aria-hidden="true"></i> Create quiz</button>
    </header>
    <section class="learn-register">
        <h3><i class="fas fa-clipboard-check" aria-hidden="true"></i>Quiz register <span><?= (int)$total_records ?></span></h3>
    <div class="quiz-controls-row">
        <select id="filterClass" aria-label="Class" class="pro-filter-select shadow-none" style="width: 140px; min-width: 140px;">
            <option value="">All Classes</option>
            <?php foreach ($classes as $c): ?>
                <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>>
                    Class <?php echo htmlspecialchars($c); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select id="filterSection" class="pro-filter-select shadow-none" style="width: 140px; min-width: 140px;" aria-label="Filter quizzes by section">
            <option value="">All Sections</option>
            <?php foreach ($filter_sections as $section): ?>
                <option value="<?php echo htmlspecialchars($section, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $section_filter === $section ? 'selected' : ''; ?>>Section <?php echo htmlspecialchars($section); ?></option>
            <?php endforeach; ?>
        </select>

        <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
            <select id="filterDeptTech" aria-label="Program" class="pro-filter-select shadow-none" style="width: 180px; min-width: 180px;">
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
            <input type="text" id="searchInput" aria-label="Search quizzes" class="form-control pro-search-input shadow-none" placeholder="Search quizzes..." value="<?php echo htmlspecialchars($search_filter); ?>">
            <button type="button" class="btn-search-clear" style="<?php echo empty($search_filter) ? 'display:none;' : 'display:inline-flex;'; ?>" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
        </div>
    </div>
        <?php include __DIR__ . '/list_table.php'; ?>
    </section>
</div>

<script src="assets/js/quiz.js?v=<?php echo file_exists('assets/js/quiz.js') ? filemtime('assets/js/quiz.js') : time(); ?>" nonce="<?= CSP_NONCE; ?>"></script>
<script nonce="<?= CSP_NONCE; ?>">
(() => {
const quizPage = document.querySelector('.quizzes-page-wrap');
if (!quizPage) return;
function loadQuizzes(pageNum = 1) {
    if (!quizPage.isConnected) return;
    const classVal = document.getElementById('filterClass')?.value || '';
    const sectionVal = document.getElementById('filterSection')?.value || '';
    const dtVal = document.getElementById('filterDeptTech')?.value || '';
    const searchVal = document.getElementById('searchInput')?.value || '';
    if (typeof loadModule === 'function') {
        loadModule(`quizzes.php?page=${pageNum}&class=${encodeURIComponent(classVal)}&section=${encodeURIComponent(sectionVal)}&filter_dt=${encodeURIComponent(dtVal)}&search=${encodeURIComponent(searchVal)}`);
    } else {
        window.location.href = `index.php?module=quizzes.php&page=${pageNum}&class=${encodeURIComponent(classVal)}&section=${encodeURIComponent(sectionVal)}&filter_dt=${encodeURIComponent(dtVal)}&search=${encodeURIComponent(searchVal)}`;
    }
}
window.loadQuizzes = loadQuizzes;
quizPage.querySelector('.js-clear-learning')?.addEventListener('click', () => {
    quizPage.querySelectorAll('.quiz-controls-row select, #searchInput').forEach(field => field.value = '');
    loadQuizzes(1);
});

// Filter and Search Events
document.getElementById('filterClass')?.addEventListener('change', () => loadQuizzes(1));
document.getElementById('filterSection')?.addEventListener('change', () => loadQuizzes(1));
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

    quizSearchInput.addEventListener('keydown', function(e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        filterQuizList(e);
    });
    window.filterQuizList = filterQuizList;
}

document.getElementById('btnFloatingCreateQuiz')?.addEventListener('click', (e) => {
    e.stopPropagation();
    if (typeof loadModule === 'function') loadModule('create_quiz.php');
    else window.location.href = 'index.php?module=create_quiz.php';
});

quizPage.addEventListener('click', function(e) {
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
        } else if (typeof window.showToast === 'function') {
            window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'error');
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
})();
</script>
