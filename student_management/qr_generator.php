<?php
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
include('../connection/db_config.php');

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    if (isset($_GET['ajax'])) {
        http_response_code(401);
        exit('Unauthorized');
    }
    header("Location: " . getLoginUrl());
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
if (!isModuleEnabled('qr_generator', $institution)) {
    echo "<script>if(typeof showToast === 'function') showToast('Module Disabled: Bulk QR Generator is currently inactive.', 'warning'); window.location.href='index.php';</script>";
    exit;
}
if (!checkPermission('qr_generator')) {
    http_response_code(403);
    die("Access denied.");
}
$institution_id = $institution['id'];

// AJAX Handler for fetching students
if (isset($_REQUEST['action']) && $_REQUEST['action'] === 'fetch_db_students') {
    header('Content-Type: application/json');
    
    $dept_id = intval($_POST['department_id'] ?? 0);
    $tech_id = intval($_POST['technology_id'] ?? 0);
    $class_name = trim($_POST['class_name'] ?? '');
    $section = trim($_POST['section'] ?? '');
    
    $query = "SELECT roll_no as roll, name, id as serial FROM students WHERE institution_id = ? AND status = 'active'";
    $params = [$institution_id];
    $types = "i";
    
    if ($dept_id > 0) {
        $query .= " AND department_id = ?";
        $params[] = $dept_id;
        $types .= "i";
    }
    if ($tech_id > 0) {
        $query .= " AND technology_id = ?";
        $params[] = $tech_id;
        $types .= "i";
    }
    if ($class_name !== '') {
        $query .= " AND class_name = ?";
        $params[] = $class_name;
        $types .= "s";
    }
    if ($section !== '') {
        $query .= " AND section = ?";
        $params[] = $section;
        $types .= "s";
    }
    
    $query .= " ORDER BY roll_no ASC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $students = [];
    while ($row = $res->fetch_assoc()) {
        $students[] = $row;
    }
    echo json_encode(['success' => true, 'students' => $students]);
    exit;
}

// Initial data for dropdowns
$departments = [];
$res = $conn->query("SELECT id, name FROM departments WHERE institution_id = $institution_id ORDER BY name");
while($row = $res->fetch_assoc()) $departments[] = $row;

$technologies = [];
$res = $conn->query("SELECT t.id, t.name, t.dept_id FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = $institution_id ORDER BY t.name");
while($row = $res->fetch_assoc()) $technologies[] = $row;

// Fetch Classes & Sections synced with manage_classes.php logic
$classes = [];
$res_c = $conn->query("SELECT DISTINCT class_name FROM students WHERE institution_id = $institution_id AND class_name != '' ORDER BY class_name");
while($row = $res_c->fetch_assoc()) $classes[] = $row['class_name'];

$sections = [];
$res_s = $conn->query("SELECT DISTINCT section FROM students WHERE institution_id = $institution_id AND section != '' ORDER BY section");
while($row = $res_s->fetch_assoc()) $sections[] = $row['section'];
?>

<style>
    :root {
        --qr-primary: #4f46e5;
        --qr-secondary: #64748b;
        --qr-bg-light: #f8fafc;
        --qr-border: #e2e8f0;
    }

    .qr-wrap {
        padding: 1rem 0;
    }

    .mode-switcher {
        display: flex;
        background: #f1f5f9;
        padding: 6px;
        border-radius: 14px;
        gap: 6px;
        margin-bottom: 25px;
        max-width: 400px;
    }

    .mode-btn {
        flex: 1;
        padding: 10px;
        border: none;
        border-radius: 10px;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.2s;
        background: transparent;
        color: #64748b;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }

    .mode-btn.active {
        background: #fff;
        color: #4f46e5;
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
    }

    .upload-zone {
        border: 2px dashed #cbd5e1;
        border-radius: 16px;
        padding: 4rem 2rem;
        text-align: center;
        background: #f8fafc;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .upload-zone:hover {
        border-color: #4f46e5;
        background: #f1f5ff;
    }

    .upload-zone input {
        display: none;
    }

    .section-title {
        font-size: 11px;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.1em;
        margin-bottom: 15px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .section-title::after {
        content: "";
        flex: 1;
        height: 1px;
        background: #f1f5f9;
    }

    .panel {
        background: #fff;
        border-radius: 16px;
        padding: 1.5rem;
        border: 1px solid #f1f5f9;
        margin-top: 15px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.02);
    }

    .ctrl-group {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .ctrl-label {
        font-size: 12px;
        font-weight: 600;
        color: #475569;
    }

    .ctrl-row {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .ctrl-row input[type=range] {
        flex: 1;
        accent-color: #4f46e5;
    }

    .ctrl-val {
        font-size: 12px;
        font-weight: 700;
        min-width: 45px;
        text-align: right;
        color: #1e293b;
        background: #f1f5f9;
        padding: 2px 8px;
        border-radius: 6px;
    }

    .form-select-qr, .form-control-qr {
        background-color: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 10px 14px;
        font-size: 13px;
        color: #1e293b;
        width: 100%;
        outline: none;
        transition: border-color 0.2s;
    }

    .form-select-qr:focus, .form-control-qr:focus {
        border-color: #4f46e5;
    }

    .btn-qr {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 10px 20px;
        font-size: 14px;
        font-weight: 600;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #fff;
        color: #1e293b;
        cursor: pointer;
        transition: all 0.2s;
    }

    .btn-qr:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
    }

    .btn-qr-primary {
        background: #4f46e5;
        color: #fff;
        border-color: #4f46e5;
    }

    .btn-qr-primary:hover {
        background: #4338ca;
        box-shadow: 0 4px 12px rgba(79, 70, 229, 0.2);
    }

    .stat-card {
        background: #fff;
        border-radius: 12px;
        padding: 12px 16px;
        border: 1px solid #f1f5f9;
        flex: 1;
        min-width: 120px;
    }

    .stat-label {
        font-size: 11px;
        font-weight: 700;
        color: #94a3b8;
        text-transform: uppercase;
        margin-bottom: 4px;
    }

    .stat-val {
        font-size: 20px;
        font-weight: 800;
        color: #1e293b;
    }

    .preview-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin: 20px 0 10px;
        background: #fff;
        padding: 12px 20px;
        border-radius: 12px;
        border: 1px solid #f1f5f9;
    }

    #page-container {
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        overflow: auto;
        background: #f1f5f9;
        padding: 24px;
        display: flex;
        justify-content: center;
        min-height: 200px;
    }

    #qr-page {
        background: white;
        box-shadow: 0 10px 25px rgba(0,0,0,0.05);
    }

    .qr-cell {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: flex-start;
        background: white;
        overflow: hidden;
    }

    .qr-label {
        text-align: center;
        color: #111;
        line-height: 1.3;
        word-break: break-word;
    }

    .tag-qr {
        display: inline-block;
        font-size: 11px;
        font-weight: 700;
        padding: 4px 10px;
        border-radius: 99px;
        background: #eef2ff;
        color: #4f46e5;
    }

    .check-row {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 13px;
        font-weight: 600;
        color: #475569;
        cursor: pointer;
    }

    input[type=checkbox] {
        width: 16px;
        height: 16px;
        accent-color: #4f46e5;
    }

    .g2 {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 20px;
    }

    .g3 {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
        gap: 15px;
    }

    @media (max-width: 1400px) {
        .g2, .g3 {
            grid-template-columns: 1fr;
            gap: 15px;
        }
    }

    #gen-progress-bar {
        width: 100%;
        height: 8px;
        background: #f1f5f9;
        border-radius: 99px;
        margin-top: 15px;
        overflow: hidden;
    }

    #gen-progress-fill {
        height: 100%;
        background: linear-gradient(90deg, #4f46e5, #818cf8);
        width: 0%;
        transition: width 0.1s;
    }

    .col-map {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 15px;
        margin-bottom: 15px;
    }

    .preview-row {
        font-size: 12px;
        color: #64748b;
        margin-top: 10px;
        padding: 10px 15px;
        background: #f8fafc;
        border-radius: 10px;
        border: 1px solid #f1f5f9;
        word-break: break-all;
    }

    .preview-row span {
        color: #1e293b;
        font-weight: 700;
    }

    .spinner-inline {
        display: inline-block;
        width: 14px;
        height: 14px;
        border: 2px solid rgba(79, 70, 229, 0.2);
        border-top-color: #4f46e5;
        border-radius: 50%;
        animation: spin-qr 0.6s linear infinite;
        vertical-align: middle;
        margin-right: 8px;
    }

    @keyframes spin-qr {
        to { transform: rotate(360deg); }
    }

    @media (max-width: 1550px) {
        .ctrl-row { gap: 8px; }
        .ctrl-val { min-width: 40px; font-size: 11px; padding: 2px 4px; }
    }

    @media (max-width: 768px) {
        .preview-toolbar { flex-direction: column; gap: 15px; align-items: flex-start; }
        .preview-toolbar > div { width: 100%; justify-content: space-between; }
        .panel { padding: 1rem; }
    }

    .hidden { display: none !important; }
</style>

<div class="qr-wrap">
    <div class="d-flex align-items-center justify-content-between mb-2">
        <div>
            <h4 class="fw-800 text-dark mb-1">Bulk QR Generator</h4>
            <p class="text-muted small mb-0">Generate and print student QR codes from CSV or Database.</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn-qr" id="btnReloadQr">
                <i class="ti ti-rotate"></i> Reset
            </button>
            <a href="javascript:void(0)" id="btnHomeQr" class="btn-qr">
                <i class="ti ti-arrow-left"></i> Back
            </a>
        </div>
    </div>

    <!-- Mode Mode Switcher -->
    <div class="mode-switcher mt-3">
        <button class="mode-btn active" id="mode-db-btn">
            <i class="ti ti-database"></i> Database Fetch
        </button>
        <button class="mode-btn" id="mode-csv-btn">
            <i class="ti ti-file-text"></i> CSV Import
        </button>
    </div>

    <!-- Step 1: Upload (CSV Mode) -->
    <div class="mode-panel hidden" id="csv-panel">
        <div class="upload-zone" id="drop-zone">
            <input type="file" id="csv-input" accept=".csv">
            <div style="font-size:40px;margin-bottom:15px; color: #4f46e5;">
                <i class="ti ti-cloud-upload"></i>
            </div>
            <h5 class="fw-700 text-dark mb-2">Drop CSV or click to browse</h5>
            <p class="text-muted small mb-0">Required columns: S.No, Student Name, Roll Number (ID)</p>
            <div id="error-msg" class="text-danger small fw-600 mt-3 hidden"></div>
        </div>
    </div>

    <!-- Step 1: Database Filters (DB Mode) -->
    <div class="mode-panel" id="db-panel">
        <div class="panel mt-0" style="padding: 2.5rem;">
            <div class="section-title">Select Student Cohort</div>
            <div class="row g-3">
                <div class="col-lg-3 col-md-6">
                    <label class="ctrl-label mb-2">Department</label>
                    <select id="db-dept" class="form-select-qr">
                        <option value="0">All Departments</option>
                        <?php foreach($departments as $d): ?>
                            <option value="<?php echo $d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="ctrl-label mb-2">Technology / Program</label>
                    <select id="db-tech" class="form-select-qr">
                        <option value="0">All Technologies</option>
                        <?php foreach($technologies as $t): ?>
                            <option value="<?php echo $t['id']; ?>" data-dept="<?php echo $t['dept_id']; ?>"><?php echo htmlspecialchars($t['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="ctrl-label mb-2">Class Name</label>
                    <select id="db-class" class="form-select-qr">
                        <option value="">All Classes</option>
                        <?php foreach($classes as $c): ?>
                            <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="ctrl-label mb-2">Section</label>
                    <select id="db-section" class="form-select-qr">
                        <option value="">All Sections</option>
                        <?php foreach($sections as $s): ?>
                            <option value="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="mt-4">
                <button class="btn-qr btn-qr-primary w-100 py-3" id="btnFetchStudents">
                    <i class="ti ti-search"></i> Fetch Matching Students
                </button>
            </div>
        </div>
    </div>

    <!-- Step 2: Column Mapping (CSV Mode Only) -->
    <div id="col-setup" class="hidden">
        <div class="panel">
            <div class="section-title">
                <span>Column Mapping</span>
                <span id="autodetect-badge" class="tag-qr">Auto-detected</span>
            </div>
            <div class="col-map">
                <div class="ctrl-group">
                    <label class="ctrl-label">Serial No. (Optional)</label>
                    <select id="map-serial" class="form-select-qr"></select>
                </div>
                <div class="ctrl-group">
                    <label class="ctrl-label">Student Name *</label>
                    <select id="map-name" class="form-select-qr"></select>
                </div>
                <div class="ctrl-group">
                    <label class="ctrl-label">Roll No. / ID *</label>
                    <select id="map-roll" class="form-select-qr"></select>
                </div>
            </div>
            <div class="preview-row" id="col-preview">Select columns to see preview...</div>
            <div class="mt-4">
                <button class="btn-qr btn-qr-primary w-100" id="btnConfirmCols">
                    <i class="ti ti-check"></i> Confirm & Generate QR codes
                </button>
            </div>
        </div>
    </div>

    <!-- Step 3: Generator Interface (Common) -->
    <div id="main-qr" class="hidden">
        <div class="d-flex gap-3 flex-wrap mb-4">
            <div class="stat-card">
                <div class="stat-label">Total Students</div>
                <div class="stat-val" id="s-total">0</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Per Page</div>
                <div class="stat-val" id="s-perpage">0</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Total Pages</div>
                <div class="stat-val" id="s-pages">0</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Generated</div>
                <div class="stat-val" id="s-cached">0</div>
            </div>
        </div>

        <div id="gen-progress-bar" class="hidden"><div id="gen-progress-fill"></div></div>
        <div id="gen-status" class="small text-muted mt-2 fw-600 min-height-20"></div>

        <div class="row mt-4">
            <div class="col-md-4">
                <div class="panel h-100 mt-0">
                    <div class="section-title">Grid Settings</div>
                    <div class="g2 mb-4">
                        <div class="ctrl-group">
                            <div class="ctrl-label">Columns</div>
                            <div class="ctrl-row">
                                <input type="range" id="cols" min="1" max="10" value="6" step="1">
                                <span class="ctrl-val" id="cols-val">6</span>
                            </div>
                        </div>
                        <div class="ctrl-group">
                            <div class="ctrl-label">Rows</div>
                            <div class="ctrl-row">
                                <input type="range" id="rows" min="1" max="15" value="6" step="1">
                                <span class="ctrl-val" id="rows-val">6</span>
                            </div>
                        </div>
                    </div>

                    <div class="section-title">Dimensions</div>
                    <div class="g2 mb-4">
                        <div class="ctrl-group">
                            <div class="ctrl-label">QR Size</div>
                            <div class="ctrl-row">
                                <input type="range" id="qrsize" min="40" max="250" value="80" step="2">
                                <span class="ctrl-val" id="qrsize-val">80px</span>
                            </div>
                        </div>
                        <div class="ctrl-group">
                            <div class="ctrl-label">Cell Padding</div>
                            <div class="ctrl-row">
                                <input type="range" id="padding" min="0" max="30" value="4" step="1">
                                <span class="ctrl-val" id="padding-val">4px</span>
                            </div>
                        </div>
                    </div>

                    <div class="section-title">Typography & Style</div>
                    <div class="ctrl-group mb-3">
                        <div class="ctrl-label">Font Size</div>
                        <div class="ctrl-row">
                            <input type="range" id="fontsize" min="5" max="20" value="8" step="1">
                            <span class="ctrl-val" id="fontsize-val">8pt</span>
                        </div>
                    </div>
                    <div class="ctrl-group mb-3">
                        <div class="ctrl-label">Cell Gap</div>
                        <div class="ctrl-row">
                            <input type="range" id="gap" min="0" max="30" value="8" step="1">
                            <span class="ctrl-val" id="gap-val">8px</span>
                        </div>
                    </div>
                    <div class="ctrl-group mb-4">
                        <label class="ctrl-label">Border Style</label>
                        <select id="border-style" class="form-select-qr">
                            <option value="0.5px solid #e2e8f0">Thin Border</option>
                            <option value="1px solid #cbd5e1">Dashed Border</option>
                            <option value="none">No Border</option>
                        </select>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        <label class="check-row"><input type="checkbox" id="show-name" checked> Show Name</label>
                        <label class="check-row"><input type="checkbox" id="show-roll" checked> Show Roll No.</label>
                        <label class="check-row"><input type="checkbox" id="show-serial"> Show Serial #</label>
                    </div>
                </div>
            </div>

            <div class="col-md-8">
                <div class="preview-toolbar mt-0">
                    <div class="d-flex align-items-center gap-2">
                        <span class="fw-700 text-dark">Live Preview</span>
                        <span class="tag-qr" id="page-tag">Page 1</span>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <div class="d-flex align-items-center gap-2">
                            <button class="btn-qr p-2" id="prev-btn"><i class="ti ti-chevron-left"></i></button>
                            <span class="small fw-700">Page <strong id="cur-page">1</strong> / <strong id="total-pages">1</strong></span>
                            <button class="btn-qr p-2" id="next-btn"><i class="ti ti-chevron-right"></i></button>
                        </div>
                        <button class="btn-qr btn-qr-primary" id="btnPrintAll">
                            <i class="ti ti-printer"></i> Print All
                        </button>
                    </div>
                </div>
                <div id="page-container">
                    <div id="qr-page"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
(function() {
    const LS_KEY = 'sa_qrgen_settings';
    let students = [];
    let qrCache = {};
    let currentPageIdx = 0;
    let rebuildTimer = null;
    let isGenerating = false;
    let rawHeaders = [];
    let rawRows = [];

    window.switchMode = function(mode) {
        $('.mode-btn').removeClass('active');
        $('.mode-panel').addClass('hidden');
        $(`#mode-${mode}-btn`).addClass('active');
        $(`#${mode}-panel`).removeClass('hidden');
        $('#col-setup, #main-qr').addClass('hidden');
        students = [];
    };

    window.filterTechsByDept = function() {
        const deptId = $('#db-dept').val();
        $('#db-tech option').each(function() {
            const techDeptId = $(this).data('dept');
            if (deptId == 0 || techDeptId == deptId || !techDeptId) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
        $('#db-tech').val(0);
    };

    window.fetchStudentsFromDB = function() {
        const payload = {
            action: 'fetch_db_students',
            department_id: $('#db-dept').val(),
            technology_id: $('#db-tech').val(),
            class_name: $('#db-class').val(),
            section: $('#db-section').val(),
            csrf_token: window.currentCsrfToken
        };

        const btn = $(event.target).closest('button');
        const originalHtml = btn.html();
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Fetching...');

        $.post('qr_generator.php', payload, async function(resp) {
            btn.prop('disabled', false).html(originalHtml);
            if (resp.success && resp.students.length > 0) {
                students = resp.students;
                $('#db-panel').addClass('hidden');
                $('#main-qr').removeClass('hidden');
                updateStats();
                await generateAllQR();
                currentPageIdx = 0;
                renderPage(0);
            } else {
                alert('No students found matching your filters.');
            }
        });
    };

    window.liveUpdate = function(el, outId, suffix = '') {
        document.getElementById(outId).textContent = el.value + suffix;
    };

    function getSettings() {
        return {
            cols: +document.getElementById('cols').value,
            rows: +document.getElementById('rows').value,
            qrsize: +document.getElementById('qrsize').value,
            padding: +document.getElementById('padding').value,
            fontsize: +document.getElementById('fontsize').value,
            gap: +document.getElementById('gap').value,
            border: document.getElementById('border-style').value,
            showName: document.getElementById('show-name').checked,
            showRoll: document.getElementById('show-roll').checked,
            showSerial: document.getElementById('show-serial').checked,
        };
    }

    function saveSettings() {
        localStorage.setItem(LS_KEY, JSON.stringify(getSettings()));
    }

    function loadSettings() {
        try {
            const r = localStorage.getItem(LS_KEY);
            if(!r) return;
            const s = JSON.parse(r);
            const set = (id, v) => { const e = document.getElementById(id); if(e) e.value = v; };
            const chk = (id, v) => { const e = document.getElementById(id); if(e) e.checked = v; };
            set('cols', s.cols); document.getElementById('cols-val').textContent = s.cols;
            set('rows', s.rows); document.getElementById('rows-val').textContent = s.rows;
            set('qrsize', s.qrsize); document.getElementById('qrsize-val').textContent = s.qrsize+'px';
            set('padding', s.padding); document.getElementById('padding-val').textContent = s.padding+'px';
            set('fontsize', s.fontsize); document.getElementById('fontsize-val').textContent = s.fontsize+'pt';
            set('gap', s.gap); document.getElementById('gap-val').textContent = s.gap+'px';
            const bs = document.getElementById('border-style'); if(bs) bs.value = s.border;
            chk('show-name', s.showName); chk('show-roll', s.showRoll); chk('show-serial', s.showSerial);
        } catch(e) {}
    }

    window.qrScheduleRebuild = function() {
        saveSettings();
        if(isGenerating) return;
        clearTimeout(rebuildTimer);
        rebuildTimer = setTimeout(rebuild, 100);
    };

    function perPage() { const s = getSettings(); return s.cols * s.rows; }
    function totalPagesCount() { return Math.max(1, Math.ceil(students.length / perPage())); }
    
    function updateStats() {
        document.getElementById('s-total').textContent = students.length;
        document.getElementById('s-perpage').textContent = perPage();
        document.getElementById('s-pages').textContent = totalPagesCount();
        document.getElementById('total-pages').textContent = totalPagesCount();
        document.getElementById('s-cached').textContent = Object.keys(qrCache).length;
    }

    function setStatus(msg, pct) {
        const bar = document.getElementById('gen-progress-bar');
        const fill = document.getElementById('gen-progress-fill');
        const txt = document.getElementById('gen-status');
        if(msg === null) { bar.classList.add('hidden'); txt.textContent = ''; }
        else { 
            bar.classList.remove('hidden'); 
            fill.style.width = pct+'%'; 
            txt.innerHTML = `<span class="spinner-inline"></span>${msg}`; 
        }
    }

    async function generateAllQR() {
        isGenerating = true;
        qrCache = {};
        const total = students.length;
        const BATCH = 40;
        const hidden = document.createElement('div');
        hidden.style.cssText = 'position:fixed;left:-9999px;top:-9999px;pointer-events:none;';
        document.body.appendChild(hidden);

        for(let i = 0; i < total; i += BATCH) {
            const batch = students.slice(i, i+BATCH);
            await new Promise(resolve => {
                requestAnimationFrame(() => {
                    batch.forEach(st => {
                        const key = `${st.roll}`;
                        if(qrCache[key]) return;
                        const tmp = document.createElement('div');
                        hidden.appendChild(tmp);
                        try {
                            new QRCode(tmp, { text: key, width: 250, height: 250, colorDark:'#000', colorLight:'#fff', correctLevel: QRCode.CorrectLevel.M });
                            const canvas = tmp.querySelector('canvas');
                            if(canvas) qrCache[key] = canvas.toDataURL('image/png');
                        } catch(e) {}
                        hidden.removeChild(tmp);
                    });
                    const done = Math.min(i+BATCH, total);
                    setStatus(`Hatching & Generating Codes… ${done} / ${total}`, Math.round(done/total*100));
                    resolve();
                });
            });
        }
        document.body.removeChild(hidden);
        isGenerating = false;
        setStatus(null, 0);
        document.getElementById('s-cached').textContent = Object.keys(qrCache).length;
    }

    function rebuild() {
        if(!students.length) return;
        currentPageIdx = Math.min(currentPageIdx, totalPagesCount()-1);
        updateStats();
        renderPage(currentPageIdx);
    }

    function renderPage(page) {
        const s = getSettings();
        const grid = document.getElementById('qr-page');
        const cellW = s.qrsize + s.padding*2;
        grid.style.cssText = `display:grid;grid-template-columns:repeat(${s.cols},${cellW}px);gap:${s.gap}px;padding:20px;background:white;`;
        
        const pp = perPage();
        const slice = students.slice(page*pp, (page+1)*pp);
        const frag = document.createDocumentFragment();
        
        slice.forEach(st => {
            const cell = document.createElement('div');
            cell.className = 'qr-cell';
            cell.style.cssText = `padding:${s.padding}px;border:${s.border};border-radius:4px;width:${cellW}px;`;
            
            const key = `${st.roll}`;
            const src = qrCache[key];
            if(src) {
                const img = document.createElement('img');
                img.src = src; img.width = s.qrsize; img.height = s.qrsize;
                img.style.imageRendering = 'pixelated';
                cell.appendChild(img);
            }
            
            const parts = [];
            if(s.showSerial) parts.push(`<span style="color:#64748b;font-size:${s.fontsize-1}pt;font-weight:700;">#${st.serial}</span>`);
            if(s.showName) parts.push(`<strong style="color: #000;">${st.name}</strong>`);
            if(s.showRoll) parts.push(`<span style="color: #444;">ID: ${st.roll}</span>`);
            
            if(parts.length) {
                const lbl = document.createElement('div');
                lbl.className = 'qr-label';
                lbl.style.cssText = `font-size:${s.fontsize}pt;margin-top:${Math.max(4,s.padding)}px;width: 100%;`;
                lbl.innerHTML = parts.join('<br>');
                cell.appendChild(lbl);
            }
            frag.appendChild(cell);
        });
        
        grid.innerHTML = '';
        grid.appendChild(frag);
        document.getElementById('cur-page').textContent = page+1;
        document.getElementById('page-tag').textContent = `Page ${page+1}`;
        document.getElementById('prev-btn').disabled = page === 0;
        document.getElementById('next-btn').disabled = page+1 >= totalPagesCount();
    }

    window.qrChangePage = function(dir) {
        currentPageIdx = Math.max(0, Math.min(totalPagesCount()-1, currentPageIdx+dir));
        renderPage(currentPageIdx);
    };

    window.qrPrintAll = function() {
        if(!students.length || isGenerating) return;
        const s = getSettings();
        const cellW = s.qrsize + s.padding*2;
        const pp = perPage();
        const total = totalPagesCount();
        const styles = `
            @page { size: A4; margin: 0; }
            * { box-sizing: border-box; -webkit-print-color-adjust: exact; margin: 0; padding: 0; }
            body { background: white; font-family: 'Inter', sans-serif; }
            .page { 
                display: grid; 
                grid-template-columns: repeat(${s.cols}, ${cellW}px); 
                gap: ${s.gap}px; 
                padding: 10mm; 
                break-after: page; 
                justify-content: center; 
                align-content: start; 
                width: 100%;
                min-height: 10mm;
            }
            .page:last-child { break-after: avoid; }
            .cell { 
                display: flex; 
                flex-direction: column; 
                align-items: center; 
                padding: ${s.padding}px; 
                border: ${s.border}; 
                border-radius: 4px; 
                background: white; 
                width: ${cellW}px; 
                break-inside: avoid;
            }
            .cell img { display: block; width: ${s.qrsize}px; height: ${s.qrsize}px; image-rendering: pixelated; }
            .lbl { font-size: ${s.fontsize}pt; text-align: center; color: #000; line-height: 1.2; margin-top: 4px; word-break: break-all; width: 100%; }
        `;
        let html = `<!DOCTYPE html><html><head><title>ScholarAims QR Print</title><style>${styles}</style></head><body>`;
        for(let p = 0; p < total; p++) {
            html += '<div class="page">';
            students.slice(p*pp, (p+1)*pp).forEach(st => {
                const key = `${st.roll}`;
                const src = qrCache[key] || '';
                const parts = [];
                if(s.showSerial) parts.push(`<span style="color:#666;font-weight:bold;">#${st.serial}</span>`);
                if(s.showName) parts.push(`<strong>${st.name}</strong>`);
                if(s.showRoll) parts.push(`<span>ID: ${st.roll}</span>`);
                html += `<div class="cell"><img src="${src}"><div class="lbl">${parts.join('<br>')}</div></div>`;
            });
            html += '</div>';
        }
        html += '</body></html>';
        const win = window.open('', '_blank');
        win.document.write(html);
        win.document.close();
        win.onload = () => { setTimeout(() => { win.focus(); win.print(); }, 500); };
    };

    function populateColDropdowns(headers) {
        ['map-serial','map-name','map-roll'].forEach(id => {
            const sel = document.getElementById(id);
            sel.innerHTML = '<option value="-1">— Skip / Auto-generate —</option>';
            headers.forEach((h,i) => {
                const opt = document.createElement('option');
                opt.value = i; opt.textContent = `Col ${i+1}: ${h}`;
                sel.appendChild(opt);
            });
            sel.addEventListener('change', updateColPreview);
        });
    }

    function autoDetectColumns(headers) {
        let si=-1, ni=-1, ri=-1;
        headers.forEach((h,i) => {
            const l = h.toLowerCase().replace(/[\s_\-\.]/g,'');
            if(l.includes('serial')||l==='sr'||l==='sno'||l==='srno'||l==='no'||l==='number') si=i;
            if(l.includes('name')||l.includes('student')) ni=i;
            if(l.includes('roll')||l.includes('id')||l.includes('admission')) ri=i;
        });
        return { si, ni, ri };
    }

    function updateColPreview() {
        const ni = +document.getElementById('map-name').value;
        const ri = +document.getElementById('map-roll').value;
        const si = +document.getElementById('map-serial').value;
        if(rawRows.length === 0) return;
        const row = rawRows[0];
        const name = ni>=0 ? (row[ni] || 'Empty') : '—';
        const roll = ri>=0 ? (row[ri] || 'Empty') : '—';
        const serial = si>=0 ? (row[si] || 'Empty') : '1';
        document.getElementById('col-preview').innerHTML =
            `Data Sample → <span class="fw-700">Serial:</span> ${serial} | <span class="fw-700">Name:</span> ${name} | <span class="fw-700">ID/Roll:</span> ${roll}`;
    }

    window.confirmColumns = async function() {
        const ni = +document.getElementById('map-name').value;
        const ri = +document.getElementById('map-roll').value;
        const si = +document.getElementById('map-serial').value;
        
        if(ni < 0) { alert('Please select the Student Name column.'); return; }
        if(ri < 0) { alert('Please select the Roll Number / ID column.'); return; }

        students = [];
        rawRows.forEach((c, idx) => {
            if(!c[ni] && !c[ri]) return;
            students.push({ 
                serial: si>=0 ? (c[si]||idx+1) : idx+1, 
                name: c[ni]||'Unknown', 
                roll: c[ri]||'N/A' 
            });
        });

        if(!students.length) { alert('No valid student data found in CSV.'); return; }

        $('#col-setup, #csv-panel').addClass('hidden');
        $('#main-qr').removeClass('hidden');
        
        updateStats();
        await generateAllQR();
        currentPageIdx = 0;
        updateStats();
        renderPage(0);
    };

    function handleFile(file) {
        if(!file || !file.name.toLowerCase().endsWith('.csv')) { 
            const msg = document.getElementById('error-msg');
            msg.textContent = 'Invalid file format. Please upload a .csv file.';
            msg.classList.remove('hidden');
            return; 
        }
        document.getElementById('error-msg').classList.add('hidden');
        const r = new FileReader();
        r.onload = e => parseCSV(e.target.result);
        r.readAsText(file);
    }

    function parseCSV(text) {
        const lines = text.trim().split(/\r?\n/);
        if(lines.length < 2) { alert('CSV file is empty or missing data rows.'); return; }

        rawHeaders = lines[0].split(',').map(h => h.trim().replace(/^"|"$/g, ''));
        rawRows = [];
        for(let i=1; i<lines.length; i++) {
            const c = lines[i].split(',').map(x => x.trim().replace(/^"|"$/g, ''));
            if(c.some(v => v)) rawRows.push(c);
        }

        populateColDropdowns(rawHeaders);
        const { si, ni, ri } = autoDetectColumns(rawHeaders);
        if(si>=0) document.getElementById('map-serial').value = si;
        if(ni>=0) document.getElementById('map-name').value = ni;
        if(ri>=0) document.getElementById('map-roll').value = ri;
        updateColPreview();

        document.getElementById('col-setup').classList.remove('hidden');
        document.getElementById('csv-panel').addClass('hidden');
    }

    // Bind events
    const csvIn = document.getElementById('csv-input');
    if(csvIn) csvIn.addEventListener('change', e => handleFile(e.target.files[0]));
    
    const dz = document.getElementById('drop-zone');
    if(dz) {
        dz.addEventListener('dragover', e => { e.preventDefault(); dz.style.borderColor = '#4f46e5'; });
        dz.addEventListener('dragleave', e => { e.preventDefault(); dz.style.borderColor = '#cbd5e1'; });
        dz.addEventListener('drop', e => { 
            e.preventDefault(); 
            dz.style.borderColor = '#cbd5e1';
            if(e.dataTransfer.files[0]) handleFile(e.dataTransfer.files[0]); 
        });
    }

    loadSettings();

    // CSP Event Listener Bindings for qr_generator.php
    document.getElementById('btnReloadQr')?.addEventListener('click', () => location.reload());
    document.getElementById('btnHomeQr')?.addEventListener('click', () => {
        if (typeof loadModule === 'function') loadModule('dashboard_home.php');
    });
    document.getElementById('mode-db-btn')?.addEventListener('click', () => switchMode('db'));
    document.getElementById('mode-csv-btn')?.addEventListener('click', () => switchMode('csv'));
    document.getElementById('drop-zone')?.addEventListener('click', () => document.getElementById('csv-input')?.click());

    document.getElementById('db-dept')?.addEventListener('change', () => {
        if (typeof filterTechsByDept === 'function') filterTechsByDept();
    });
    document.getElementById('btnFetchStudents')?.addEventListener('click', () => {
        if (typeof fetchStudentsFromDB === 'function') fetchStudentsFromDB();
    });
    document.getElementById('btnConfirmCols')?.addEventListener('click', () => {
        if (typeof confirmColumns === 'function') confirmColumns();
    });

    const rangeInputs = [
        { id: 'cols', valId: 'cols-val', unit: '' },
        { id: 'rows', valId: 'rows-val', unit: '' },
        { id: 'qrsize', valId: 'qrsize-val', unit: 'px' },
        { id: 'padding', valId: 'padding-val', unit: 'px' },
        { id: 'fontsize', valId: 'fontsize-val', unit: 'pt' },
        { id: 'gap', valId: 'gap-val', unit: 'px' }
    ];

    rangeInputs.forEach(item => {
        document.getElementById(item.id)?.addEventListener('input', function() {
            if (typeof liveUpdate === 'function') liveUpdate(this, item.valId, item.unit);
            if (typeof qrScheduleRebuild === 'function') qrScheduleRebuild();
        });
    });

    document.getElementById('border-style')?.addEventListener('change', () => {
        if (typeof qrScheduleRebuild === 'function') qrScheduleRebuild();
    });
    ['show-name', 'show-roll', 'show-serial'].forEach(id => {
        document.getElementById(id)?.addEventListener('change', () => {
            if (typeof qrScheduleRebuild === 'function') qrScheduleRebuild();
        });
    });

    document.getElementById('prev-btn')?.addEventListener('click', () => {
        if (typeof qrChangePage === 'function') qrChangePage(-1);
    });
    document.getElementById('next-btn')?.addEventListener('click', () => {
        if (typeof qrChangePage === 'function') qrChangePage(1);
    });
    document.getElementById('btnPrintAll')?.addEventListener('click', () => {
        if (typeof qrPrintAll === 'function') qrPrintAll();
    });
})();
</script>
