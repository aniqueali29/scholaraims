<?php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

function admitCardBuilderDeny($message = 'Access denied.', $statusCode = 403) {
    global $isAjax;
    http_response_code($statusCode);
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
    } else {
        echo "<div class='alert alert-danger m-4'>" . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "</div>";
    }
    exit;
}

if (empty($_SESSION['user_id']) || (($_SESSION['role'] ?? '') === 'student')) {
    admitCardBuilderDeny('Please sign in with a staff account.', 401);
}

$institution = requireInstitutionApproval($conn);
if (!isModuleEnabled('admit_card_builder', $institution)) {
    echo "<script>if(typeof showToast === 'function') showToast('Module Disabled: Admit Card Builder requires Online Registration to be enabled.', 'warning'); window.location.href='index.php';</script>";
    exit;
}
$inst_id = $institution['id'];

if (!checkPermission('admit_card_builder')) {
    admitCardBuilderDeny('You do not have permission to manage admit card settings.');
}

// 1. Fetch current config
$configRes = $conn->query("SELECT * FROM admit_card_configs LIMIT 1");
if ($configRes->num_rows === 0) {
    $conn->query("INSERT INTO admit_card_configs (instructions) VALUES ('<li>Default instruction</li>')");
    $configRes = $conn->query("SELECT * FROM admit_card_configs LIMIT 1");
}
$config = $configRes->fetch_assoc();

$config['logo_style'] = $config['logo_style'] ?? 'normal';

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($isAjax) {
        ob_clean();
        header('Content-Type: application/json');
    }

    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
        exit;
    }

    if (isset($_POST['reset_to_default'])) {
        try {
            $stmt = $conn->prepare("UPDATE admit_card_configs SET 
                card_title='ADMIT CARD',
                subtitle='Registration Session',
                provisional_text='PROVISIONAL',
                instructions='<li>This admit card is provisional and subject to document verification.</li><li>Bring a printed copy during all visits to the institution.</li><li>The Reference ID is required for all future correspondence.</li>',
                signature_label='Issuing Authority',
                header_bg_color='#1e293b',
                header_text_color='#ffffff',
                primary_color='#166534',
                watermark_text='PROVISIONAL',
                show_qr=1,
                show_photo=1,
                show_logo=1,
                show_watermark=1,
                label_name='Student Name',
                label_father='Father Name',
                label_course='Course / Program',
                label_phone='Contact Number',
                label_ref='Reference ID',
                label_date='Date of Issue',
                label_status='Status',
                logo_style='normal'
                WHERE id=?");
            $stmt->bind_param("i", $config['id']);
            if ($stmt->execute()) {
                logAdminAction($conn, $inst_id, $_SESSION['email'], "ADMIT_CARD_CONFIG_RESET", "Reset Admit Card designer configuration to default.");
                echo json_encode(['success' => true]);
            }
            else echo json_encode(['success' => false, 'message' => $conn->error]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if (isset($_POST['save_config'])) {
        $title = strip_tags($_POST['card_title']);
        $subtitle = strip_tags($_POST['subtitle']);
        $prov = strip_tags($_POST['provisional_text']);
        $inst = strip_tags($_POST['instructions'], '<li><ul><ol><b><i><strong><u><br>'); // Allowlisted HTML
        $sig = strip_tags($_POST['signature_label']);
        
        // Validate hex colors
        $h_bg = preg_match('/^#[a-fA-F0-9]{3,6}$/', $_POST['header_bg_color']) ? $_POST['header_bg_color'] : '#1e293b';
        $h_text = preg_match('/^#[a-fA-F0-9]{3,6}$/', $_POST['header_text_color']) ? $_POST['header_text_color'] : '#ffffff';
        $p_color = preg_match('/^#[a-fA-F0-9]{3,6}$/', $_POST['primary_color']) ? $_POST['primary_color'] : '#166534';
        
        $watermark = strip_tags($_POST['watermark_text']);
        $qr = isset($_POST['show_qr']) ? 1 : 0;
        $s_photo = isset($_POST['show_photo']) ? 1 : 0;
        $s_logo = isset($_POST['show_logo']) ? 1 : 0;
        $s_watermark = isset($_POST['show_watermark']) ? 1 : 0;
        $l_name = strip_tags($_POST['label_name']);
        $l_father = strip_tags($_POST['label_father']);
        $l_course = strip_tags($_POST['label_course']);
        $l_phone = strip_tags($_POST['label_phone']);
        $l_ref = strip_tags($_POST['label_ref']);
        $l_date = strip_tags($_POST['label_date']);
        $l_status = strip_tags($_POST['label_status']);
        $l_style = $_POST['logo_style'] ?? 'normal';

        $stmt = $conn->prepare("UPDATE admit_card_configs SET 
            card_title=?, subtitle=?, provisional_text=?, instructions=?, 
            signature_label=?, header_bg_color=?, header_text_color=?, 
            primary_color=?, watermark_text=?, show_qr=?,
            show_photo=?, show_logo=?, show_watermark=?,
            label_name=?, label_father=?, label_course=?, label_phone=?, 
            label_ref=?, label_date=?, label_status=?, logo_style=?
            WHERE id=?");
        
        $stmt->bind_param("sssssssssiiiissssssssi", 
            $title, $subtitle, $prov, $inst, 
            $sig, $h_bg, $h_text, 
            $p_color, $watermark, $qr,
            $s_photo, $s_logo, $s_watermark,
            $l_name, $l_father, $l_course, $l_phone,
            $l_ref, $l_date, $l_status, $l_style,
            $config['id']
        );
        
        if ($stmt->execute()) {
            logAdminAction($conn, $inst_id, $_SESSION['email'], "ADMIT_CARD_CONFIG_UPDATE", "Updated Admit Card designer configuration.");
            if ($isAjax) echo json_encode(['success' => true]);
            else $success = "Designer settings updated successfully!";
        } else {
            if ($isAjax) echo json_encode(['success' => false, 'message' => $conn->error]);
            else $error = "Update failed: " . $conn->error;
        }
        if ($isAjax) exit;
    }
}
?>
<style>
    .builder-container { padding: 10px; max-width: 1000px; margin: 0 auto; position: relative; z-index: 1; }
    .card-designer { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); overflow: hidden; }
    .card-designer-header { padding: 20px; border-bottom: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; background: #fff; }
    .card-designer-header h2 { font-size: 1.25rem; font-weight: 700; margin: 0; color: #1e293b; }
    .card-designer-body { padding: 25px; }
    
    .designer-section-title {
        font-size: 0.8rem; font-weight: 800; color: #2563eb; text-transform: uppercase;
        letter-spacing: 0.05em; margin: 25px 0 15px; padding-bottom: 10px;
        border-bottom: 2px solid #eff6ff; display: flex; align-items: center; gap: 8px;
    }
    .designer-section-title:first-child { margin-top: 0; }
    
    .form-label { font-size: 0.85rem; font-weight: 600; color: #475569; margin-bottom: 6px; }
    .form-control-custom { 
        width: 100%; padding: 10px 14px; border: 1.5px solid #e2e8f0; border-radius: 8px; 
        font-size: 0.95rem; transition: all 0.2s; color: #1e293b;
    }
    .form-control-custom:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1); }
    
    .toggle-item { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; padding: 8px 12px; border: 1px solid #f1f5f9; border-radius: 8px; transition: background 0.2s; }
    .toggle-item:hover { background: #f8fafc; }
    .toggle-item input[type="checkbox"] { width: 18px; height: 18px; cursor: pointer; }
    .toggle-item label { margin: 0; cursor: pointer; font-size: 0.9rem; font-weight: 500; color: #334155; }
    
    .color-input-group { display: flex; align-items: center; gap: 10px; }
    .color-preview { width: 38px; height: 38px; border: none; padding: 0; background: none; cursor: pointer; border-radius: 6px; }
    
    .btn-save-designer {
        background: #2563eb; color: #fff; border: none; padding: 12px 24px;
        border-radius: 8px; font-weight: 700; font-size: 1rem; cursor: pointer;
        display: inline-flex; align-items: center; gap: 10px; transition: all 0.2s;
    }
    .btn-save-designer:hover { background: #1d4ed8; transform: translateY(-1px); }
    .btn-save-designer:active { transform: translateY(0); }

    @media (max-width: 768px) {
        .card-designer-header {
            flex-direction: column;
            align-items: flex-start !important;
            gap: 15px;
            padding: 15px;
        }
        
        .card-designer-header h2 {
            font-size: 1.1rem !important;
        }

        .card-designer-header .d-flex.gap-2 {
            width: 100%;
            justify-content: space-between;
        }

        .card-designer-header .btn {
            flex: 1;
            white-space: nowrap;
            font-size: 0.7rem;
            padding: 6px 10px;
            justify-content: center;
            display: flex;
            align-items: center;
        }

        .card-designer-body {
            padding: 15px;
        }

        .designer-section-title {
            font-size: 0.75rem;
            margin: 20px 0 10px;
        }
    }
</style>

<div class="builder-container">
    <div class="card-designer">
        <div class="card-designer-header">
            <div>
                <h2>Admit Card Designer</h2>
                <p class="text-muted small mb-0">Customize branding, field labels, and visibility.</p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" id="admitResetBtn" class="btn btn-sm btn-light border fw-bold text-danger">
                    <i class="fas fa-undo me-1"></i> Back to Default
                </button>
                <a href="../registration-portal/print_admit_card.php?ref_id=PREVIEW" target="_blank" class="btn btn-sm btn-outline-primary fw-bold">
                    <i class="fas fa-external-link-alt me-1"></i> Preview Link
                </a>
            </div>
        </div>

        <form id="admitCardForm" method="POST" data-ajax-self>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <div class="card-designer-body">
                
                <div class="designer-section-title"><i class="fas fa-id-card"></i> Main Identity</div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Card Main Title</label>
                        <input type="text" name="card_title" class="form-control-custom" value="<?= htmlspecialchars($config['card_title']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Subtitle Label</label>
                        <input type="text" name="subtitle" class="form-control-custom" value="<?= htmlspecialchars($config['subtitle']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Provisional Text</label>
                        <input type="text" name="provisional_text" class="form-control-custom" value="<?= htmlspecialchars($config['provisional_text']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Watermark Text</label>
                        <input type="text" name="watermark_text" class="form-control-custom" value="<?= htmlspecialchars($config['watermark_text']) ?>">
                    </div>
                </div>

                <div class="designer-section-title"><i class="fas fa-sliders-h"></i> Component Toggles</div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="toggle-item">
                            <input type="checkbox" name="show_logo" id="show_logo" <?= $config['show_logo'] ? 'checked' : '' ?>>
                            <label for="show_logo">Display Institution Logo</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Logo Style</label>
                        <select name="logo_style" class="form-control-custom">
                            <option value="normal" <?= ($config['logo_style'] ?? 'normal') === 'normal' ? 'selected' : '' ?>>Standard Logo</option>
                            <option value="small" <?= ($config['logo_style'] ?? 'normal') === 'small' ? 'selected' : '' ?>>Compact / Small Logo</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <div class="toggle-item">
                            <input type="checkbox" name="show_photo" id="show_photo" <?= $config['show_photo'] ? 'checked' : '' ?>>
                            <label for="show_photo">Display Student Photo</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="toggle-item">
                            <input type="checkbox" name="show_qr" id="show_qr" <?= $config['show_qr'] ? 'checked' : '' ?>>
                            <label for="show_qr">Display QR Code Placeholder</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="toggle-item">
                            <input type="checkbox" name="show_watermark" id="show_watermark" <?= $config['show_watermark'] ? 'checked' : '' ?>>
                            <label for="show_watermark">Enable Background Watermark</label>
                        </div>
                    </div>
                </div>

                <div class="designer-section-title"><i class="fas fa-tag"></i> Data Field Labels</div>
                <div class="row g-3">
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label">Student Name</label>
                        <input type="text" name="label_name" class="form-control-custom" value="<?= htmlspecialchars($config['label_name']) ?>">
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label">Father Name</label>
                        <input type="text" name="label_father" class="form-control-custom" value="<?= htmlspecialchars($config['label_father']) ?>">
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label">Course / Program</label>
                        <input type="text" name="label_course" class="form-control-custom" value="<?= htmlspecialchars($config['label_course']) ?>">
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label">Contact Number</label>
                        <input type="text" name="label_phone" class="form-control-custom" value="<?= htmlspecialchars($config['label_phone']) ?>">
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label">Reference ID</label>
                        <input type="text" name="label_ref" class="form-control-custom" value="<?= htmlspecialchars($config['label_ref']) ?>">
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label">Date of Issue</label>
                        <input type="text" name="label_date" class="form-control-custom" value="<?= htmlspecialchars($config['label_date']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Status Row Label</label>
                        <input type="text" name="label_status" class="form-control-custom" value="<?= htmlspecialchars($config['label_status']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Signature Label</label>
                        <input type="text" name="signature_label" class="form-control-custom" value="<?= htmlspecialchars($config['signature_label']) ?>">
                    </div>
                </div>

                <div class="designer-section-title"><i class="fas fa-palette"></i> Colors & Theme</div>
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label">Header BG</label>
                        <div class="color-input-group">
                            <input type="color" name="header_bg_color" class="color-preview" value="<?= $config['header_bg_color'] ?>">
                            <input type="text" class="form-control-custom" value="<?= $config['header_bg_color'] ?>" style="width: 100px;">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Header Text</label>
                        <div class="color-input-group">
                            <input type="color" name="header_text_color" class="color-preview" value="<?= $config['header_text_color'] ?>">
                            <input type="text" class="form-control-custom" value="<?= $config['header_text_color'] ?>" style="width: 100px;">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Accent Theme</label>
                        <div class="color-input-group">
                            <input type="color" name="primary_color" class="color-preview" value="<?= $config['primary_color'] ?>">
                            <input type="text" class="form-control-custom" value="<?= $config['primary_color'] ?>" style="width: 100px;">
                        </div>
                    </div>
                </div>

                <div class="designer-section-title"><i class="fas fa-info-circle"></i> Instructions</div>
                <div class="form-group mb-0">
                    <textarea name="instructions" class="form-control-custom" style="min-height: 120px;"><?= htmlspecialchars($config['instructions']) ?></textarea>
                    <p class="text-muted small mt-2"><i class="fas fa-code me-1"></i> Tip: Use <code>&lt;li&gt;Text Here&lt;/li&gt;</code> for bullet points.</p>
                </div>

                <div class="mt-5 text-end">
                    <button type="submit" name="save_config" class="btn-save-designer">
                        <i class="fas fa-cloud-upload-alt"></i> Update Admit Card Settings
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>


<script>
    const admitCardBuilderCsrfToken = <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>;
    document.getElementById('admitResetBtn')?.addEventListener('click', resetToDefault);
    document.querySelectorAll('#admitCardForm .color-preview').forEach(input => {
        input.addEventListener('input', function() {
            if (this.nextElementSibling) this.nextElementSibling.value = this.value;
        });
    });

    // Reset Handler
    function resetToDefault() {
        const resetCb = function() {
            $.ajax({
                url: 'admit_card_builder.php',
                type: 'POST',
                data: { reset_to_default: 1, csrf_token: admitCardBuilderCsrfToken },
                success: function(response) {
                    if (response.success) {
                        if (typeof loadModule === 'function') {
                            loadModule('admit_card_builder.php');
                            if (typeof window.showToast === 'function') {
                                window.showToast('Settings reverted to industry defaults.', 'success');
                            }
                        } else {
                            location.reload();
                        }
                    } else {
                        alert('Reset failed: ' + response.message);
                    }
                }
            });
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm('Reset to Default', 'Are you sure you want to revert all admit card settings to their default values? This action cannot be undone.', resetCb);
        } else {
            if (confirm('Are you sure you want to revert all admit card settings to their default values?')) {
                resetCb();
            }
        }
    }

    // AJAX Save Handler
    $('#admitCardForm').off('submit').on('submit', function(e) {
        e.preventDefault();
        e.stopPropagation(); // Stop bubbling to global index.php handler
        
        const btn = $(this).find('.btn-save-designer');
        const originalHtml = btn.html();
        
        btn.prop('disabled', true).html('<i class="fas fa-circle-notch fa-spin"></i> Processing...');
        
        const formData = $(this).serialize() + '&save_config=1';
        
        $.ajax({
            url: 'admit_card_builder.php',
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    if (typeof loadModule === 'function') {
                        loadModule('admit_card_builder.php'); // Hot reload
                        if (typeof window.showToast === 'function') {
                            window.showToast('Admit card configurations have been updated successfully!', 'success');
                        }
                    } else {
                        location.reload();
                    }
                } else {
                    btn.prop('disabled', false).html(originalHtml);
                    if (typeof window.showToast === 'function') {
                        window.showToast('Update failed: ' + (response.message || 'Unknown error'), 'danger');
                    }
                }
            },
            error: function() {
                btn.prop('disabled', false).html(originalHtml);
                if (typeof window.showToast === 'function') {
                    window.showToast('Save failed. Please check your database connection.', 'danger');
                } else {
                    alert('Save failed. Check your connection.');
                }
            }
        });
    });
</script>
