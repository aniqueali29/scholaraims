<?php
/**
 * ScholarAIMS - Grading & Assessment Setup Controller
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/GradingSetupService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax);

$institution    = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];

if (!checkPermission('grading')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['status' => 'error', 'message' => 'Access Denied. Assessment Setup permission is required.']));
    }
    $_SESSION['error_message'] = "Access Denied. Assessment Setup permission is required.";
    header("Location: dashboard_home.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$gradingOptions = GradingSetupService::getSetupOptions($conn, $institution_id);

?>
<style>
.setup-container { font-family: var(--sa-font-sans, 'Inter', 'Segoe UI', sans-serif); }
.setup-header-card {
    background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
    border-radius: 20px; padding: 35px 40px; color: white;
    box-shadow: 0 15px 35px rgba(30, 60, 114, 0.2);
    position: relative; overflow: visible; margin-bottom: 35px;
}
.setup-header-card::after {
    content: ''; position: absolute; inset: 0;
    background: radial-gradient(circle at 90% 10%, rgba(255,255,255,0.1) 0%, transparent 35%);
    border-radius: inherit; pointer-events: none;
}
.setup-header-card > * { position: relative; z-index: 1; }
.setup-header-card .dropdown-menu { z-index: 1080; }
.setup-header-title { font-weight: 700; font-size: 2rem; letter-spacing: -0.5px; }
.setup-header-subtitle { font-weight: 300; opacity: 0.9; font-size: 1.1rem; }

.setup-tabs {
    background: #f8f9fa; padding: 6px; border-radius: 50px; display: inline-flex; gap: 5px; box-shadow: inset 0 2px 4px rgba(0,0,0,0.02);
}
.setup-tabs .nav-link {
    border-radius: 50px !important; color: #495057; font-weight: 500; padding: 10px 28px;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}
.setup-tabs .nav-link:hover:not(.active) { background: rgba(0,0,0,0.03); }
.setup-tabs .nav-link.active {
    background: white !important; color: #1e3c72 !important; box-shadow: 0 4px 15px rgba(0,0,0,0.08);
}

.scheme-card {
    border: 1px solid rgba(0,0,0,0.04); border-radius: 20px; background: white;
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 0 6px 12px rgba(0,0,0,0.02);
}
.scheme-card:hover {
    transform: translateY(-6px); box-shadow: 0 15px 30px rgba(0,0,0,0.08); border-color: rgba(30, 60, 114, 0.1);
}
.scheme-title { font-weight: 600; font-size: 1.25rem; color: #212529; }
.scheme-cat-list { max-height: 160px; overflow-y: auto; scrollbar-width: thin; }

.status-badge { font-weight: 600; letter-spacing: 0.5px; padding: 6px 14px; border-radius: 50px; font-size: 0.75rem; text-transform: uppercase; }
.status-badge.Draft { background: #f8f9fa; color: #6c757d; border: 1px solid #dee2e6; }
.status-badge.Active { background: #e6f4ea; color: #1e8e3e; border: 1px solid #cce8d6; }
.status-badge.Archived { background: #fce8e6; color: #d93025; border: 1px solid #fad2cf; }

.weight-progress { height: 8px; border-radius: 4px; background: #e9ecef; overflow: hidden; box-shadow: inset 0 1px 2px rgba(0,0,0,0.05); }
.weight-progress .progress-bar { border-radius: 4px; background: linear-gradient(90deg, #1e3c72, #2a5298); transition: width 0.8s cubic-bezier(0.4, 0, 0.2, 1); }

.modern-table { border-collapse: separate; border-spacing: 0 10px; margin-top: -10px; }
.modern-table th { border: none; color: #8e9aab; font-weight: 600; text-transform: uppercase; font-size: 0.75rem; letter-spacing: 1px; padding: 0 16px 8px 16px; }
.modern-table td { background: white; border-top: 1px solid #f1f3f5; border-bottom: 1px solid #f1f3f5; padding: 18px 16px; vertical-align: middle; }
.modern-table td:first-child { border-left: 1px solid #f1f3f5; border-top-left-radius: 14px; border-bottom-left-radius: 14px; }
.modern-table td:last-child { border-right: 1px solid #f1f3f5; border-top-right-radius: 14px; border-bottom-right-radius: 14px; }
.modern-table tbody tr { transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(0,0,0,0.01); }
.modern-table tbody tr:hover { transform: scale(1.005); box-shadow: 0 8px 20px rgba(0,0,0,0.05); z-index: 2; position: relative; }

.btn-premium { background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); border: none; color: white; font-weight: 500; transition: all 0.3s ease; box-shadow: 0 4px 10px rgba(30, 60, 114, 0.2); }
.btn-premium:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(30, 60, 114, 0.3); color: white; }

.modal-content { border-radius: 24px; border: none; box-shadow: 0 25px 50px rgba(0,0,0,0.15); }
.modal-header { background: rgba(248, 249, 250, 0.8); border-bottom: 1px solid rgba(0,0,0,0.05); border-top-left-radius: 24px; border-top-right-radius: 24px; padding: 24px; }
.modal-body { padding: 30px; }
.modal-footer { border-top: none; padding: 0 30px 30px 30px; }
</style>

<div class="sa-module-page setup-container">
        
        <!-- Premium Header -->
        <div class="setup-header-card d-flex justify-content-between align-items-center">
            <div>
                <h2 class="setup-header-title text-white m-0 mb-1"><i class="ti ti-chart-arcs me-2"></i> Assessment Setup</h2>
                <div class="setup-header-subtitle">Set category weights once; online quizzes are linked automatically.</div>
            </div>
            <div class="dropdown" style="z-index: 10;">
                <button class="btn btn-light rounded-pill px-4 py-2 dropdown-toggle fw-bold text-primary shadow-sm" type="button" data-bs-toggle="dropdown">
                    <i class="ti ti-plus me-1"></i> Actions
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 rounded-3 mt-2">
                    <li><button class="dropdown-item py-2" type="button" data-bs-toggle="modal" data-bs-target="#createSchemeModal"><i class="ti ti-schema me-2 text-primary"></i>New Grading Scheme</button></li>
                    <li><button class="dropdown-item py-2" type="button" data-bs-toggle="modal" data-bs-target="#createEventModal"><i class="ti ti-calendar-event me-2 text-success"></i>Add Manual Exam</button></li>
                </ul>
            </div>
        </div>
        
        <!-- Tabs -->
        <div class="d-flex justify-content-center mb-5">
            <ul class="nav nav-pills setup-tabs" id="gradingTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="schemes-tab" data-bs-toggle="pill" data-bs-target="#schemes" type="button" role="tab"><i class="ti ti-layout-grid me-2"></i> Grading Schemes</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="events-tab" data-bs-toggle="pill" data-bs-target="#events" type="button" role="tab"><i class="ti ti-calendar-stats me-2"></i> Manual Exams</button>
                </li>
            </ul>
        </div>
        
        <div class="tab-content" id="gradingTabsContent">
            <!-- Schemes Tab -->
            <div class="tab-pane fade show active" id="schemes" role="tabpanel">
                <div class="alert alert-primary border-0 rounded-4 shadow-sm mb-4" role="note">
                    <strong>Simple guide:</strong> Draft = editable. Active = calculating grades. Archive an unused active scheme before cleaning it up. Online quizzes enter the Quiz category automatically.
                </div>
                <div class="row g-4" id="schemesContainer">
                    <div class="col-12 text-center p-5 text-muted">
                        <div class="spinner-border text-primary" role="status"></div>
                        <div class="mt-3 fw-bold">Loading brilliant schemes...</div>
                    </div>
                </div>
            </div>
            
            <!-- Events Tab -->
            <div class="tab-pane fade" id="events" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h4 class="fw-bold m-0 text-dark">Manual Exams</h4>
                        <div class="small text-muted mt-1">Only use this for paper exams or marks entered manually. Online quizzes create their grading records automatically.</div>
                    </div>
                    <div class="d-flex align-items-center bg-white rounded-pill px-3 py-1 shadow-sm border">
                        <i class="ti ti-filter text-muted me-2"></i>
                        <select id="filterSessionEvents" class="form-select border-0 shadow-none bg-transparent fw-bold text-dark py-1" style="min-width: 150px; cursor: pointer;">
                            <?php
                            foreach ($gradingOptions['sessions'] as $s) {
                                echo "<option value='{$s['id']}'>" . htmlspecialchars($s['session_name']) . "</option>";
                            }
                            ?>
                        </select>
                    </div>
                </div>
                
                <div class="table-responsive px-2 pb-3">
                    <table class="table modern-table w-100" id="eventsTable">
                        <thead>
                            <tr>
                                <th>Event Title</th>
                                <th>Category</th>
                                <th>Scheme</th>
                                <th class="text-center">Max Marks</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th class="text-center">Records</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody id="eventsContainer">
                            <tr><td colspan="8" class="text-center p-5 text-muted rounded-4 bg-white shadow-sm border">Loading events...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
</div>

<!-- Create Scheme Modal -->
<div class="modal fade setup-container" id="createSchemeModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-dark"><i class="ti ti-schema text-primary me-2"></i>New Grading Scheme</h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label fw-bold small text-muted text-uppercase letter-spacing-1">Scheme Name</label>
                    <input type="text" id="newSchemeName" class="form-control form-control-lg rounded-4 shadow-sm border-0 bg-light" placeholder="e.g. 2026 Engineering Curriculum" style="font-size: 1rem;">
                </div>
                <div class="small text-muted mt-2"><i class="ti ti-info-circle me-1"></i> Schemes start as Drafts. You can add categories before activating them.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-premium rounded-pill px-5" data-grading-action="create-scheme">Create Scheme</button>
            </div>
        </div>
    </div>
</div>

<!-- Manage Categories Modal -->
<div class="modal fade setup-container" id="manageCategoriesModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-dark" id="catModalTitle">Manage Categories</h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="manageSchemeId">
                <input type="hidden" id="manageSchemeStatus">

                <div class="small text-muted mb-3"><i class="ti ti-info-circle me-1"></i>Draft or unused Archived scheme: remove categories one by one, then remove the empty scheme. Categories carrying results stay protected.</div>
                
                <div class="bg-white rounded-4 border p-4 shadow-sm mb-4">
                    <div class="d-flex justify-content-between align-items-end mb-3">
                        <div>
                            <div class="fw-bold text-dark mb-1">Total Weight Configured</div>
                            <div class="small text-muted">A scheme must have exactly 100% total weight to be activated.</div>
                        </div>
                        <div id="catTotalWeight" class="fw-bold fs-2 text-primary" style="line-height: 1;">0%</div>
                    </div>
                    <div class="progress weight-progress">
                        <div id="catProgressBar" class="progress-bar" role="progressbar" style="width: 0%"></div>
                    </div>
                </div>

                <div class="table-responsive mb-4">
                    <table class="table modern-table align-middle w-100">
                        <thead>
                            <tr>
                                <th>Category Name</th>
                                <th class="text-center" style="width:120px;">Weight</th>
                                <th style="width:180px;">Aggregation Method</th>
                                <th class="text-center" style="width:80px;">Action</th>
                            </tr>
                        </thead>
                        <tbody id="catTableBody">
                            <!-- Populated via JS -->
                        </tbody>
                    </table>
                </div>
                
                <div id="addCategorySection" class="p-4 bg-light rounded-4 border border-primary border-opacity-10">
                    <div class="fw-bold text-primary mb-3"><i class="ti ti-plus me-1"></i> Add New Category</div>
                    <div class="row g-3 align-items-end">
                        <div class="col-md-5">
                            <label class="form-label small fw-bold text-muted text-uppercase">Name</label>
                            <input type="text" id="newCatName" class="form-control form-control-lg rounded-3 border-0 shadow-sm" placeholder="e.g. Midterm Exams">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-muted text-uppercase">Weight (%)</label>
                            <input type="number" id="newCatWeight" class="form-control form-control-lg rounded-3 border-0 shadow-sm" placeholder="e.g. 25" step="0.5">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted text-uppercase">Aggregation</label>
                            <div class="d-flex gap-2">
                                <select id="newCatAgg" class="form-select form-select-lg rounded-3 border-0 shadow-sm text-sm" style="font-size: 0.9rem;">
                                    <option value="Simple Average">Simple Avg (Default)</option>
                                    <option value="Marks-Weighted Average">Marks-Weighted</option>
                                </select>
                                <button type="button" class="btn btn-premium rounded-3 px-3 shadow-sm" data-grading-action="add-category">Add</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Create Event Modal -->
<div class="modal fade setup-container" id="createEventModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-dark"><i class="ti ti-calendar-plus text-success me-2"></i>Add Manual Exam</h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="createEventForm">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-uppercase">Exam Title</label>
                        <input type="text" id="eventTitle" class="form-control form-control-lg rounded-4 shadow-sm border-0 bg-light" placeholder="e.g. Fall 2026 Midterm" style="font-size: 1rem;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-uppercase">Target Category</label>
                        <select id="eventCategoryId" class="form-select form-select-lg rounded-4 shadow-sm border-0 bg-light" style="font-size: 1rem;">
                            <option value="">Select Category (from Active Schemes)...</option>
                        </select>
                        <div class="form-text small text-muted mt-2"><i class="ti ti-info-circle"></i> Only categories from Active schemes appear here.</div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold text-muted text-uppercase">Session</label>
                            <select id="eventSessionId" class="form-select form-select-lg rounded-4 shadow-sm border-0 bg-light" style="font-size: 0.95rem;">
                                <?php
                                foreach ($gradingOptions['sessions'] as $s) {
                                    echo "<option value='{$s['id']}'>" . htmlspecialchars($s['session_name']) . "</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold text-muted text-uppercase">Subject</label>
                            <select id="eventSubjectId" class="form-select form-select-lg rounded-4 shadow-sm border-0 bg-light" style="font-size: 0.95rem;">
                                <option value="">Select Subject...</option>
                                <?php
                                foreach ($gradingOptions['subjects'] as $su) {
                                    echo "<option value='{$su['id']}'>" . htmlspecialchars($su['subject_name']) . "</option>";
                                }
                                ?>
                            </select>
                        </div>
                    </div>
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold text-muted text-uppercase">Maximum Marks</label>
                            <input type="number" id="eventMaxMarks" class="form-control form-control-lg rounded-4 shadow-sm border-0 bg-light" value="100" step="0.5" style="font-size: 1rem;">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold text-muted text-uppercase">Date Conducted</label>
                            <input type="date" id="eventDate" class="form-control form-control-lg rounded-4 shadow-sm border-0 bg-light" value="<?php echo date('Y-m-d'); ?>" style="font-size: 1rem;">
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-premium rounded-pill px-5" data-grading-action="create-event">Add Exam</button>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE; ?>">
(function() {
let globalSchemes = [];

async function gradingRequest(fd) {
    const ajaxUrl = window.SAUrls?.appPath
        ? window.SAUrls.appPath('grading_setup_ajax.php')
        : 'grading_setup_ajax.php';
    const response = await fetch(ajaxUrl, {
        method: 'POST',
        body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    });
    const result = await response.json().catch(() => null);
    if (!response.ok || !result || result.status !== 'success') {
        throw new Error(result?.message || 'Assessment Setup request failed. Please try again.');
    }
    return result;
}

function requestError(error) {
    const message = error?.message || 'Assessment Setup request failed. Please try again.';
    if (typeof window.showToast === 'function') window.showToast(message, 'danger');
    return message;
}

function loadSchemes() {
    const schemesContainer = document.getElementById('schemesContainer');
    if (schemesContainer && window.SAOperationalLoaders) window.SAOperationalLoaders.showGradingSchemes(schemesContainer);
    const fd = new FormData();
    fd.append('action', 'get_schemes');
    fd.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
    
    gradingRequest(fd)
    .then(res => {
        if (schemesContainer && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(schemesContainer);
        globalSchemes = res.data;
        renderSchemes();
        updateEventCategoryDropdown();
    })
    .catch(error => {
        if (schemesContainer && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(schemesContainer);
        const message = requestError(error);
        schemesContainer.innerHTML = `<div class="col-12 text-center p-5 text-danger"><i class="ti ti-alert-circle fs-2 d-block mb-2"></i>${escapeHtml(message)}<div><button type="button" class="btn btn-outline-primary rounded-pill mt-3" data-grading-action="retry-schemes">Retry</button></div></div>`;
    });
}

function renderSchemes() {
    const container = document.getElementById('schemesContainer');
    if(globalSchemes.length === 0) {
        container.innerHTML = '<div class="col-12 text-center p-5 text-muted">No grading schemes created yet.</div>';
        return;
    }
    
    let html = '';
    globalSchemes.forEach(s => {
        const total = parseFloat(s.total_weight);
        let badgeClass = s.status;
        
        let catsHtml = '';
        if(s.categories && s.categories.length > 0) {
            catsHtml = s.categories.map(c => `
                <div class="d-flex justify-content-between align-items-center small border-bottom border-light py-2">
                    <div>
                        <span class="fw-bold text-dark d-block">${escapeHtml(c.name)}</span>
                        <span class="text-muted" style="font-size: 0.7rem;">${c.aggregation_method}</span>
                    </div>
                    <span class="badge bg-light text-primary border shadow-sm rounded-pill px-2">${parseFloat(c.weight_percentage)}%</span>
                </div>
            `).join('');
        } else {
            catsHtml = '<div class="small text-muted text-center py-4"><i class="ti ti-ghost text-light fs-1 d-block mb-2"></i>No categories defined.</div>';
        }

        html += `
        <div class="col-lg-4 col-md-6">
            <div class="scheme-card h-100 d-flex flex-column">
                <div class="p-4 border-bottom border-light">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <h5 class="scheme-title m-0 text-truncate pe-2" title="${escapeHtml(s.name)}">${escapeHtml(s.name)}</h5>
                        <span class="status-badge ${badgeClass}">${s.status}</span>
                    </div>
                    <div class="d-flex align-items-center text-muted small">
                        <i class="ti ti-calendar me-2"></i> Created ${new Date(s.created_at).toLocaleDateString()}
                    </div>
                </div>
                
                <div class="p-4 flex-grow-1 bg-light bg-opacity-50">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="fw-bold small text-muted text-uppercase letter-spacing-1">Categories</div>
                        <div class="badge bg-white text-dark border shadow-sm rounded-pill px-2 py-1"><i class="ti ti-layers-intersect me-1 text-primary"></i> ${s.categories ? s.categories.length : 0}</div>
                    </div>
                    <div class="scheme-cat-list bg-white rounded-3 p-3 shadow-sm border border-light">
                        ${catsHtml}
                    </div>
                </div>
                
                <div class="p-4 border-top border-light mt-auto">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="small fw-bold text-muted text-uppercase">Total Weight</div>
                        <div class="fw-bold fs-5 ${total === 100 ? 'text-success' : 'text-danger'}">${total}%</div>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <button class="btn btn-light border shadow-sm rounded-pill w-100 fw-bold text-primary" data-grading-action="manage-categories" data-scheme-id="${s.id}">
                            <i class="ti ti-edit me-2"></i>Manage Configuration
                        </button>
                        
                        <div class="d-flex gap-2 mt-2">
                            ${s.status === 'Draft' ? `<button class="btn btn-outline-success border-2 shadow-sm rounded-pill w-100 fw-bold" data-grading-action="update-status" data-scheme-id="${s.id}" data-status="Active" ${total !== 100 ? 'disabled title="Weight must be exactly 100%"' : ''}><i class="ti ti-check me-1"></i> Activate</button>` : ''}
                            ${['Draft', 'Archived'].includes(s.status) ? `<button class="btn btn-outline-danger border-2 shadow-sm rounded-pill w-100 fw-bold" data-grading-action="delete-scheme" data-scheme-id="${s.id}" ${(s.categories || []).length > 0 ? 'disabled title="Remove unused categories first"' : ''}><i class="ti ti-trash me-1"></i> Remove</button>` : ''}
                            ${s.status === 'Active' ? `<button class="btn btn-outline-danger border-2 shadow-sm rounded-pill w-100 fw-bold" data-grading-action="update-status" data-scheme-id="${s.id}" data-status="Archived"><i class="ti ti-archive me-1"></i> Archive</button>` : ''}
                        </div>
                    </div>
                </div>
            </div>
        </div>`;
    });
    container.innerHTML = html;
}

function updateEventCategoryDropdown() {
    const sel = document.getElementById('eventCategoryId');
    let html = '<option value="">Select Category (from Active Schemes)...</option>';
    
    const activeSchemes = globalSchemes.filter(s => s.status === 'Active');
    activeSchemes.forEach(s => {
        if(s.categories) {
            html += `<optgroup label="${escapeHtml(s.name)}">`;
            s.categories.forEach(c => {
                html += `<option value="${c.id}">${escapeHtml(c.name)} (${parseFloat(c.weight_percentage)}%)</option>`;
            });
            html += `</optgroup>`;
        }
    });
    sel.innerHTML = html;
}

function createScheme() {
    const name = document.getElementById('newSchemeName').value.trim();
    if(!name) { window.showToast('Scheme name is required.', 'danger'); return; }
    
    const fd = new FormData();
    fd.append('action', 'create_scheme');
    fd.append('name', name);
    fd.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
    
    gradingRequest(fd)
    .then(res => {
        window.showToast(res.message, 'success');
        bootstrap.Modal.getInstance(document.getElementById('createSchemeModal')).hide();
        document.getElementById('newSchemeName').value = '';
        loadSchemes();
    })
    .catch(requestError);
}

function updateSchemeStatus(id, status) {
    smartConfirm('Update Grading Scheme', `Are you sure you want to mark this scheme as ${status}?`, () => {
        const fd = new FormData();
        fd.append('action', 'update_status');
        fd.append('scheme_id', id);
        fd.append('status', status);
        fd.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
        
        gradingRequest(fd)
        .then(res => {
            window.showToast(res.message, 'success');
            loadSchemes();
        })
        .catch(requestError);
    });
}

function deleteScheme(id) {
    smartConfirm('Remove Grading Scheme', 'Permanently remove this empty scheme?', () => {
        const fd = new FormData();
        fd.append('action', 'delete_scheme');
        fd.append('scheme_id', id);
        fd.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
        gradingRequest(fd)
            .then(res => { window.showToast(res.message, 'success'); loadSchemes(); })
            .catch(requestError);
    });
}

function openManageCategories(scheme_id) {
    const s = globalSchemes.find(x => x.id == scheme_id);
    if(!s) return;
    
    document.getElementById('manageSchemeId').value = s.id;
    document.getElementById('manageSchemeStatus').value = s.status;
    document.getElementById('catModalTitle').innerText = 'Categories: ' + s.name;
    
    if(s.status !== 'Draft') {
        document.getElementById('addCategorySection').style.display = 'none';
    } else {
        document.getElementById('addCategorySection').style.display = 'block';
    }
    
    renderCategoryTable(s);
    new bootstrap.Modal(document.getElementById('manageCategoriesModal')).show();
}

function renderCategoryTable(scheme) {
    const tbody = document.getElementById('catTableBody');
    const totalEl = document.getElementById('catTotalWeight');
    const pBar = document.getElementById('catProgressBar');
    
    let total = parseFloat(scheme.total_weight);
    totalEl.innerText = total + '%';
    
    if (total === 100) { totalEl.className = 'fw-bold fs-5 text-success'; pBar.className = 'progress-bar bg-success'; }
    else if (total > 100) { totalEl.className = 'fw-bold fs-5 text-danger'; pBar.className = 'progress-bar bg-danger'; totalEl.innerText += ' (Over by ' + (total-100) + '%)'; }
    else { totalEl.className = 'fw-bold fs-5 text-primary'; pBar.className = 'progress-bar bg-primary'; totalEl.innerText += ' (' + (100-total) + '% remaining)'; }
    
    pBar.style.width = Math.min(total, 100) + '%';
    
    let html = '';
    if(!scheme.categories || scheme.categories.length === 0) {
        html = '<tr><td colspan="4" class="text-center p-5 text-muted bg-white rounded-3 shadow-sm border"><i class="ti ti-ghost fs-1 d-block mb-3 text-light"></i>No categories added yet. Add one below to start building your scheme.</td></tr>';
    } else {
        scheme.categories.forEach(c => {
            let delBtn = '';
            if (['Draft', 'Archived'].includes(scheme.status)) {
                delBtn = `<button class="btn btn-light text-danger border-0 rounded-circle shadow-sm" style="width:35px; height:35px; padding:0;" data-grading-action="delete-category" data-category-id="${c.id}" title="Delete Category"><i class="ti ti-trash"></i></button>`;
            } else {
                delBtn = `<button class="btn btn-light text-muted border-0 rounded-circle opacity-50" style="width:35px; height:35px; padding:0;" disabled title="Archive this active scheme first"><i class="ti ti-lock"></i></button>`;
            }
            html += `
                <tr>
                    <td class="fw-bold text-dark fs-6">${escapeHtml(c.name)}</td>
                    <td class="text-center"><span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill fs-6">${parseFloat(c.weight_percentage)}%</span></td>
                    <td><span class="badge bg-light text-dark border px-3 py-2 rounded-pill shadow-sm"><i class="ti ti-math-avg me-1"></i> ${c.aggregation_method}</span></td>
                    <td class="text-center">${delBtn}</td>
                </tr>
            `;
        });
    }
    tbody.innerHTML = html;
}

function addCategory() {
    const sid = document.getElementById('manageSchemeId').value;
    const name = document.getElementById('newCatName').value.trim();
    const weight = document.getElementById('newCatWeight').value;
    const agg = document.getElementById('newCatAgg').value;
    
    if(!name || weight <= 0) { window.showToast('Valid name and weight required.', 'danger'); return; }
    
    const fd = new FormData();
    fd.append('action', 'add_category');
    fd.append('scheme_id', sid);
    fd.append('name', name);
    fd.append('weight', weight);
    fd.append('aggregation_method', agg);
    fd.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
    
    gradingRequest(fd)
    .then(res => {
        document.getElementById('newCatName').value = '';
        document.getElementById('newCatWeight').value = '';
        fetchSchemesAndRefreshModal(sid);
    })
    .catch(requestError);
}

function deleteCategory(cid) {
    smartConfirm('Delete Category', 'Delete this category?', () => {
        const fd = new FormData();
        fd.append('action', 'delete_category');
        fd.append('category_id', cid);
        fd.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
        
        gradingRequest(fd)
        .then(res => {
            const sid = document.getElementById('manageSchemeId').value;
            fetchSchemesAndRefreshModal(sid);
        })
        .catch(requestError);
    });
}

function fetchSchemesAndRefreshModal(scheme_id) {
    const fd = new FormData();
    fd.append('action', 'get_schemes');
    fd.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
    
    gradingRequest(fd)
    .then(res => {
        globalSchemes = res.data;
        updateEventCategoryDropdown();
        renderSchemes();
        const s = globalSchemes.find(x => x.id == scheme_id);
        if(s) renderCategoryTable(s);
    })
    .catch(requestError);
}

// Assessment Events Logic
function loadEvents() {
    const tbody = document.getElementById('eventsContainer');
    if (tbody && window.SAOperationalLoaders) window.SAOperationalLoaders.showManualExamRows(tbody);
    const sessId = document.getElementById('filterSessionEvents').value;
    const fd = new FormData();
    fd.append('action', 'get_events');
    fd.append('session_id', sessId);
    fd.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
    
    gradingRequest(fd)
    .then(res => {
        if (tbody && window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(tbody);
        if(res.data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-center p-4 text-muted">No manual exams found. Online quizzes do not need to be added here.</td></tr>';
            return;
        }
            
        let html = '';
        res.data.forEach(e => {
                let badge = e.status === 'Active' ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-25' : 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25';
                const inUse = Number(e.records_count || 0) + Number(e.quiz_links || 0) + Number(e.homework_links || 0) > 0;
                html += `
                <tr>
                    <td class="fw-bold text-dark fs-6">
                        <i class="ti ti-calendar-event text-primary me-2"></i> ${escapeHtml(e.title)}
                    </td>
                    <td><span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-2 py-1 rounded-pill shadow-sm">${escapeHtml(e.category_name)}</span></td>
                    <td class="text-muted fw-medium">${escapeHtml(e.scheme_name)}</td>
                    <td class="text-center"><span class="fw-bold text-dark fs-6">${parseFloat(e.max_marks)}</span></td>
                    <td class="text-muted"><i class="ti ti-calendar me-1"></i> ${e.date_conducted || 'N/A'}</td>
                    <td><span class="badge rounded-pill px-3 py-1 shadow-sm ${badge}">${e.status}</span></td>
                    <td class="text-center"><span class="badge bg-light text-dark border px-3 py-1 rounded-pill shadow-sm"><i class="ti ti-users me-1"></i> ${e.records_count}</span></td>
                    <td class="text-end">
                        ${inUse
                            ? '<button class="btn btn-light border-0 shadow-sm rounded-circle text-muted" style="width:35px; height:35px; padding:0;" title="Protected because marks or linked work exist" disabled><i class="ti ti-lock"></i></button>'
                            : `<button class="btn btn-light border-0 shadow-sm rounded-circle text-danger" style="width:35px; height:35px; padding:0;" data-grading-action="delete-event" data-event-id="${e.id}" title="Remove unused manual exam"><i class="ti ti-trash"></i></button>`}
                    </td>
                </tr>`;
        });
        tbody.innerHTML = html;
    })
    .catch(error => {
        if (tbody && window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(tbody);
        const message = requestError(error);
        tbody.innerHTML = `<tr><td colspan="8" class="text-center p-4 text-danger">${escapeHtml(message)} <button type="button" class="btn btn-sm btn-outline-primary rounded-pill ms-2" data-grading-action="retry-events">Retry</button></td></tr>`;
    });
}

function createEvent() {
    const cat = document.getElementById('eventCategoryId').value;
    const title = document.getElementById('eventTitle').value.trim();
    const sess = document.getElementById('eventSessionId').value;
    const subj = document.getElementById('eventSubjectId').value;
    const marks = document.getElementById('eventMaxMarks').value;
    const dt = document.getElementById('eventDate').value;
    
    if(!cat || !title || !subj || !marks) { window.showToast('Please fill required fields.', 'danger'); return; }
    
    const fd = new FormData();
    fd.append('action', 'create_event');
    fd.append('category_id', cat);
    fd.append('title', title);
    fd.append('session_id', sess);
    fd.append('subject_id', subj);
    fd.append('max_marks', marks);
    fd.append('date_conducted', dt);
    fd.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
    
    gradingRequest(fd)
    .then(res => {
        window.showToast(res.message, 'success');
        bootstrap.Modal.getInstance(document.getElementById('createEventModal')).hide();
        document.getElementById('eventTitle').value = '';
        loadEvents();
    })
    .catch(requestError);
}

function deleteEvent(id) {
    smartConfirm('Remove Manual Exam', 'Permanently remove this unused manual exam?', () => {
        const fd = new FormData();
        fd.append('action', 'delete_event');
        fd.append('event_id', id);
        fd.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
        gradingRequest(fd)
            .then(res => { window.showToast(res.message, 'success'); loadEvents(); })
            .catch(requestError);
    });
}

// Helpers
function escapeHtml(unsafe) {
    if(!unsafe) return '';
    return unsafe.toString().replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}

window.gradingSetupListeners?.abort();
const gradingSetupListeners = new AbortController();
window.gradingSetupListeners = gradingSetupListeners;

document.getElementById('filterSessionEvents')?.addEventListener('change', loadEvents, { signal: gradingSetupListeners.signal });
document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-grading-action]');
    if (!trigger) return;

    const action = trigger.dataset.gradingAction;
    if (action === 'create-scheme') createScheme();
    else if (action === 'add-category') addCategory();
    else if (action === 'create-event') createEvent();
    else if (action === 'retry-schemes') loadSchemes();
    else if (action === 'retry-events') loadEvents();
    else if (action === 'manage-categories') openManageCategories(trigger.dataset.schemeId);
    else if (action === 'update-status') updateSchemeStatus(trigger.dataset.schemeId, trigger.dataset.status);
    else if (action === 'delete-scheme') deleteScheme(trigger.dataset.schemeId);
    else if (action === 'delete-category') deleteCategory(trigger.dataset.categoryId);
    else if (action === 'delete-event') deleteEvent(trigger.dataset.eventId);
}, { signal: gradingSetupListeners.signal });

loadSchemes();
loadEvents();
})();
</script>
<?php
ob_end_flush();
