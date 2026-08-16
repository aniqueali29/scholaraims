<?php
require_once('../../includes/security_headers.php');
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// ACCESS CONTROL: Allow authorized staff with 'module_management' permission.
if (!checkPermission('module_management')) {
    header("Location: ../index.php");
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = $institution['id'];

// Get enabled modules
$enabled_modules = explode(',', $institution['enabled_modules'] ?? '');
$enabled_modules = array_map('trim', $enabled_modules);

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);
if (!$isAjax && !isset($_SERVER['HTTP_X_REQUESTED_WITH']) && !defined('APP_SHELL_LOADED')) {
    header("Location: ../index.php?module=settings/module_management.php");
    exit();
}

$all_modules = [
    'students' => [
        'name' => 'Student Management',
        'desc' => 'Core module for managing student profiles, admissions, and records.',
        'icon' => 'ti ti-users',
        'color' => '#4f46e5'
    ],
    'attendance' => [
        'name' => 'Attendance System',
        'desc' => 'Track subject-wise and daily card-scanning attendance.',
        'icon' => 'ti ti-calendar-time',
        'color' => '#0ea5e9'
    ],
    'performance' => [
        'name' => 'Performance Analytics',
        'desc' => 'Generate reports and analyze student academic progress.',
        'icon' => 'ti ti-chart-bar',
        'color' => '#10b981'
    ],
    'finance' => [
        'name' => 'Finance & Fees',
        'desc' => 'Manage fee structures, payments, and financial records.',
        'icon' => 'ti ti-cash',
        'color' => '#f59e0b',
        'sub_modules' => ['fee_invoices']
    ],
    'academics' => [ 
        'name' => 'Academics Suite',
        'desc' => 'Includes Homework, Quizzes, and Online Classes management.',
        'icon' => 'ti ti-book-2',
        'color' => '#8b5cf6',
        'sub_modules' => ['homework', 'quizzes', 'online_classes']
    ],
    'registration' => [
        'name' => 'Online Registration',
        'desc' => 'Form builder for admissions and registration record tracking.',
        'icon' => 'ti ti-user-plus',
        'color' => '#ec4899',
        'sub_modules' => ['registration_form', 'registration_records']
    ],
    'admit_cards' => [
        'name' => 'Admit Card Designer',
        'desc' => 'Customize and generate provisional admit cards for registrations.',
        'icon' => 'ti ti-id-badge',
        'color' => '#14b8a6',
        'sub_modules' => ['admit_card_builder']
    ],
    'id_cards' => [
        'name' => 'Student ID Cards',
        'desc' => 'Professional ID card builder with custom layout and theme options.',
        'icon' => 'ti ti-id-badge-2',
        'color' => '#6366f1',
        'sub_modules' => ['id_card_builder']
    ],
    'qr_generator' => [
        'name' => 'Bulk QR Generator',
        'desc' => 'Generate and print high-quality QR codes for students in bulk.',
        'icon' => 'ti ti-qrcode',
        'color' => '#f59e0b'
    ],
    'announcements' => [
        'name' => 'Announcements',
        'desc' => 'Broadcast school news and updates to students and staff.',
        'icon' => 'ti ti-speakerphone',
        'color' => '#f43f5e'
    ],
    'core_setup' => [
        'name' => 'Core School Setup',
        'desc' => 'Manage Departments, Classes, Sections, and Subjects configuration.',
        'icon' => 'ti ti-settings',
        'color' => '#64748b',
        'sub_modules' => ['departments', 'manage_classes', 'subjects']
    ],
    'timetable' => [
        'name' => 'Scheduling & Timetable',
        'desc' => 'Automate and manage school timetables and subject slots.',
        'icon' => 'ti ti-calendar',
        'color' => '#6366f1'
    ],
    'library' => [
        'name' => 'Library Management',
        'desc' => 'Manage book catalogs, shelf locations, and track loans/fines for students & staff.',
        'icon' => 'ti ti-books',
        'color' => '#10b981',
        'sub_modules' => ['library_books', 'library_transactions', 'student_library', 'staff_library']
    ],
];

// Flat list for checking
$flat_modules = [];
foreach($all_modules as $key => $mod) {
    $flat_modules[] = $key;
    if(isset($mod['sub_modules'])) {
        foreach($mod['sub_modules'] as $sub) $flat_modules[] = $sub;
    }
}

?>

<style nonce="<?= CSP_NONCE ?>">
    .module-card {
        background: #fff;
        border: 1px solid rgba(0, 0, 0, 0.08);
        border-radius: 12px;
        transition: border-color 0.2s ease;
        overflow: hidden;
        display: flex;
        align-items: center;
        padding: 10px 14px;
        height: 60px;
        box-shadow: none;
        cursor: pointer;
    }
    
    .module-card:hover {
        transform: none;
        box-shadow: 0 2px 8px rgba(99, 102, 241, 0.08);
        border-color: #6366f1;
    }
    
    .module-icon-box {
        width: 38px;
        height: 38px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        margin-bottom: 0;
        margin-right: 12px;
        flex-shrink: 0;
    }

    .module-icon-box i {
        display: block;
        line-height: 1;
    }
    
    .module-content {
        flex-grow: 1;
        min-width: 0;
        line-height: 1.2;
    }

    .module-title {
        font-size: 0.85rem;
        font-weight: 700;
        margin-bottom: 2px;
        color: #1e293b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .module-desc {
        font-size: 0.7rem;
        color: #64748b;
        margin-bottom: 0;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        display: block;
    }

    .border-dashed {
        border-style: dashed !important;
        border-width: 2px !important;
        transition: all 0.2s ease !important;
    }
    
    .border-dashed:hover {
        background: #eff6ff !important;
        border-color: #3b82f6 !important;
    }
    
    .status-badge {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        padding: 4px 10px;
        border-radius: 50px;
    }
    .btn-save-settings { font-weight: 600 !important; }
    .premium-addon-card { background: rgba(245, 158, 11, 0.03); }
    .premium-addon-icon { background: rgba(245, 158, 11, 0.1); }
    .remove-addon-btn { color: #ef4444 !important; border: none; background: none; }
    .addon-upload-card { border: 2px dashed #cbd5e1; background: #f8fafc; cursor: pointer; }
    .addon-upload-icon { background: rgba(79, 70, 229, 0.1); }
    .addon-upload-input { display: none; }
    .module-dependency-disabled { opacity: 0.6; }
    .dep-warn { font-size: 0.6rem; margin: 0; font-weight: 700; }
    <?php foreach($all_modules as $moduleKey => $module): 
        $moduleClass = preg_replace('/[^a-z0-9_-]/i', '-', $moduleKey);
        $moduleColor = $module['color'];
    ?>
    .module-icon-<?php echo htmlspecialchars($moduleClass, ENT_QUOTES, 'UTF-8'); ?> { background: <?php echo htmlspecialchars($moduleColor, ENT_QUOTES, 'UTF-8'); ?>15; color: <?php echo htmlspecialchars($moduleColor, ENT_QUOTES, 'UTF-8'); ?>; }
    <?php endforeach; ?>

    @media (max-width: 576px) {
        .module-card { padding: 6px 10px; height: 58px; }
        .module-icon-box { width: 34px; height: 34px; margin-right: 10px; font-size: 1.1rem; }
        .module-title { font-size: 0.73rem; }
        .module-desc { display: none !important; }
        .form-check-input { transform: scale(0.85); margin-left: auto; }
        .container-fluid { padding-left: 1rem !important; padding-right: 1rem !important; }
    }
</style>

<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="fw-bold mb-1">
                <i class="ti ti-settings-automation text-primary me-2"></i>
                Module Management
            </h2>
            <p class="text-muted mb-0">Control which features are active across your entire institution.</p>
        </div>
        <div class="ms-md-auto">
            <button class="btn btn-primary rounded-pill px-4 py-2 text-nowrap shadow-sm d-flex align-items-center gap-2 btn-save-settings" data-module-action="save-settings">
                <i class="ti ti-device-floppy"></i> Save Changes
            </button>
        </div>
    </div>

    <div class="row g-3">
        <?php foreach($all_modules as $key => $mod): 
            $is_active = in_array($key, $enabled_modules);
        ?>
        <div class="col-6 col-md-6 col-lg-4 col-xl-3">
            <div class="module-card">
                <div class="module-icon-box module-icon-<?php echo htmlspecialchars(preg_replace('/[^a-z0-9_-]/i', '-', $key), ENT_QUOTES, 'UTF-8'); ?>">
                    <i class="<?php echo $mod['icon']; ?>"></i>
                </div>
                
                <div class="module-content">
                    <h6 class="module-title"><?php echo htmlspecialchars($mod['name']); ?></h6>
                    <span class="module-desc"><?php echo htmlspecialchars($mod['desc']); ?></span>
                </div>

                <div class="form-check form-switch m-0 d-flex align-items-center">
                    <input class="form-check-input module-toggle" type="checkbox" role="switch" 
                            id="mod_<?php echo $key; ?>" 
                            data-module="<?php echo $key; ?>"
                            data-subs="<?php echo isset($mod['sub_modules']) ? implode(',', $mod['sub_modules']) : ''; ?>"
                            <?php echo $is_active ? 'checked' : ''; ?>>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <div class="mt-5 mb-3">
        <h4 class="fw-bold"><i class="ti ti-crown text-warning me-2"></i> Premium Addons</h4>
        <p class="text-muted small">Manage licenses and specific features that are paid separately.</p>
    </div>
    
    <div class="row g-3 mb-4 d-flex align-items-stretch">
        <?php if(!empty($institution['has_pro_sms_addon'])): ?>
            <div class="col-xl-4 col-lg-6">
                <div class="module-card h-100 border-warning-subtle premium-addon-card">
                    <div class="module-icon-box text-warning premium-addon-icon">
                        <i class="ti ti-message-report"></i>
                    </div>
                    
                    <div class="module-content">
                        <h6 class="module-title">Pro SMS Gateway Addon</h6>
                        <span class="module-desc">
                            <?php echo in_array('sms_pro', $enabled_modules) ? 'Unlocked & Active' : 'Unlocked - Currently Disabled'; ?>
                        </span>
                    </div>

                    <div class="d-flex align-items-center gap-3">
                        <button class="btn btn-link link-danger p-0 m-0 remove-addon-btn" data-module-action="remove-addon" data-addon="sms_pro" title="Remove Addon">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M10 11v6M14 11v6"></path></svg>
                        </button>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input module-toggle" type="checkbox" role="switch" 
                                    id="addon_sms_pro" 
                                    data-module="sms_pro"
                                    <?php echo in_array('sms_pro', $enabled_modules) ? 'checked' : ''; ?>>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Addon Installer Card -->
        <div class="col-xl-4 col-lg-6">
            <div class="module-card h-100 border-dashed addon-upload-card" data-module-action="trigger-addon-upload">
                <div class="module-icon-box text-primary addon-upload-icon">
                    <i class="ti ti-upload"></i>
                </div>
                
                <div class="module-content">
                    <h6 class="module-title">Install New Addon</h6>
                    <span class="module-desc">Upload .zip from ScholarAims Store</span>
                </div>
                
                <input type="file" id="addonZip" accept=".zip" class="addon-upload-input" data-module-change="addon-upload">
            </div>
        </div>
    </div>
    <input type="hidden" id="csrf_token_val" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
</div>

<script nonce="<?= CSP_NONCE ?>">
    // Visual feedback & dependency logic (Audit Issue 1)
    $('.module-toggle').on('change', function() {
        const isChecked = $(this).is(':checked');
        const subs = $(this).data('subs');
        
        // If parent is unchecked, ensure sub-modules are visually unchecked
        if (!isChecked && subs) {
            subs.split(',').forEach(sub => {
                const subToggle = $(`#mod_${sub.trim()}, #addon_${sub.trim()}`);
                if (subToggle.length) {
                    subToggle.prop('checked', false);
                }
            });
        }
        updateDependencyUI();
    });
    
    $('.addon-toggle').on('change', function() {
        const key = $(this).attr('id');
        // Legacy status badges are removed
    });

    function saveModuleSettings(event) {
        const enabled = [];
        $('.module-toggle:checked').each(function() {
            enabled.push($(this).data('module'));
            const subs = $(this).data('subs');
            if(subs) {
                subs.split(',').forEach(s => enabled.push(s.trim()));
            }
        });
        
        const addons = {};
        // Any specialized addon flags can go here
        // We'll leave this empty for now as sms_pro is now handled in the main modules list
        

        const formData = new FormData();
        formData.append('action', 'update_modules');
        formData.append('modules', enabled.join(','));
        
        formData.append('csrf_token', document.getElementById('csrf_token_val').value);

        let btn;
        let orig = 'Save Changes';
        if (event && event.target) {
            btn = event.target.closest('button');
            if (btn) {
                orig = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Saving...';
            }
        }

        fetch('settings/save_modules.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if(typeof showToast === 'function') showToast(data.message, 'success');
                try { localStorage.removeItem('sa_active_module'); } catch(e) {}
                setTimeout(() => {
                    window.location.href = (typeof getCleanDisplayUrl === 'function')
                        ? getCleanDisplayUrl('settings/module_management.php')
                        : '../module-management';
                }, 600);
            } else {
                if(typeof showToast === 'function') showToast(data.message, 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
            if(typeof showToast === 'function') showToast('Server Error: ' + err.message, 'danger');
        });
    }

    function handlePluginUpload(input) {
        if (!input.files || !input.files[0]) return;
        
        const file = input.files[0];
        if (!file.name.endsWith('.zip')) {
            if(typeof showToast === 'function') showToast('Please upload a valid .zip addon file', 'danger');
            return;
        }

        const formData = new FormData();
        formData.append('addon_zip', file);
        formData.append('csrf_token', document.getElementById('csrf_token_val').value);

        if(typeof showToast === 'function') showToast('Installing addon...', 'info');

        fetch('settings/install_addon.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if(typeof showToast === 'function') showToast(data.message, 'success');
                setTimeout(() => { if (typeof loadModule === 'function') { loadModule('settings/module_management.php'); } else { window.location.reload(); } }, 600);
            } else {
                if(typeof showToast === 'function') showToast(data.message, 'danger');
            }
        })
        .catch(err => {
            if(typeof showToast === 'function') showToast('Upload failed: ' + err.message, 'danger');
        });
    }

    function updateDependencyUI() {
        const regActive = $('#mod_registration').is(':checked');
        const admitCardRow = $('#mod_admit_cards').closest('.module-card');
        
        if (!regActive) {
            admitCardRow.addClass('module-dependency-disabled').attr('title', 'Requires Online Registration');
            if (!admitCardRow.find('.dep-warn').length) {
                admitCardRow.find('.module-content').append('<p class="dep-warn text-danger">(Needs Registration Module)</p>');
            }
        } else {
            admitCardRow.removeClass('module-dependency-disabled').removeAttr('title');
            admitCardRow.find('.dep-warn').remove();
        }
    }

    // Initial check and observer
    setTimeout(() => {
        updateDependencyUI();
        $('#mod_registration').on('change', updateDependencyUI);
    }, 100);

    function removeAddon(addon, btn) {
        smartConfirm('Uninstall Addon', 'Are you sure you want to completely remove this addon and its files? <br><br><b>Warning:</b> This action cannot be undone and will physically delete the plugin files from your server.', function() {
            const orig = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span>';
            btn.disabled = true;

            const formData = new FormData();
            formData.append('addon', addon);
            formData.append('csrf_token', document.getElementById('csrf_token_val').value);

            fetch('settings/remove_addon.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if(typeof showToast === 'function') showToast(data.message, 'success');
                    setTimeout(() => { if (typeof loadModule === 'function') { loadModule('settings/module_management.php'); } else { window.location.reload(); } }, 600);
                } else {
                    if(typeof showToast === 'function') showToast(data.message, 'danger');
                    btn.innerHTML = orig;
                    btn.disabled = false;
                }
            })
            .catch(err => {
                if(typeof showToast === 'function') showToast('Removal failed: ' + err.message, 'danger');
                btn.innerHTML = orig;
                btn.disabled = false;
            });
        });
    }

    if (!window.moduleManagementDelegatedEventsBound) {
        window.moduleManagementDelegatedEventsBound = true;

        document.addEventListener('click', function(e) {
            // Action button clicks
            const el = e.target.closest('[data-module-action]');
            if (el) {
                const action = el.dataset.moduleAction;
                if (action === 'save-settings') {
                    e.preventDefault();
                    saveModuleSettings(e);
                } else if (action === 'remove-addon') {
                    e.preventDefault();
                    removeAddon(el.dataset.addon || '', el);
                } else if (action === 'trigger-addon-upload') {
                    e.preventDefault();
                    document.getElementById('addonZip')?.click();
                }
                return;
            }

            // Card click toggle (when not clicking directly on input, button, or link)
            const card = e.target.closest('.module-card');
            if (card && !e.target.closest('input, button, a, [data-module-action]')) {
                const toggle = card.querySelector('.module-toggle');
                if (toggle && !toggle.disabled) {
                    toggle.checked = !toggle.checked;
                    $(toggle).trigger('change');
                }
            }
        });

        document.addEventListener('change', function(e) {
            const el = e.target.closest('[data-module-change="addon-upload"]');
            if (el) handlePluginUpload(el);
        });
    }
</script>
