<?php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/registration_context.php');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$instData = resolveRegistrationInstitution($conn) ?? [];
if (!empty($instData['id'])) {
    $_SESSION['institution_id'] = (int)$instData['id'];
}

$supportLink = '#';
if (!empty($instData['support_link'])) {
    $rawLink = $instData['support_link'];
    // White-list URL schemes to prevent javascript: or other injections
    if (preg_match('/^https?:\/\//i', $rawLink)) {
        $supportLink = $rawLink;
    }
}

$isRegActive = isset($instData['is_registration_active']) ? (int)$instData['is_registration_active'] : 1;
$institutionName = !empty($instData['institution_name']) ? $instData['institution_name'] : 'ScholarAims';

$logoPath = null;
if (!empty($instData['logo_path'])) {
    $cleanLogoPath = ltrim(str_replace(['..', '\\'], ['', '/'], $instData['logo_path']), './');
    $logoPath = '../' . $cleanLogoPath;
}

if (!$isRegActive) {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background-color: #f8fafc; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            height: 100vh; 
            margin: 0; 
        }
        .closed-container { 
            text-align: center; 
            background: white; 
            padding: 50px 40px; 
            border-radius: 16px; 
            box-shadow: 0 10px 25px rgba(0,0,0,0.05); 
            max-width: 480px; 
            width: 90%; 
            border: 1px solid #f1f5f9;
        }
        .icon-box { 
            width: 80px; 
            height: 80px; 
            background: #fee2e2; 
            border-radius: 50%; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            margin: 0 auto 24px; 
            color: #ef4444; 
            font-size: 2.2rem; 
        }
        h1 { 
            font-size: 1.5rem; 
            color: #1e293b; 
            margin-top: 0; 
            margin-bottom: 16px;
            font-weight: 600;
        }
        p { 
            color: #64748b; 
            line-height: 1.6; 
            font-size: 1rem; 
            margin-bottom: 24px;
        }
        .btn-support {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #4f46e5;
            color: white;
            text-decoration: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s;
        }
        .btn-support:hover {
            background: #4338ca;
            color: white;
        }
    </style>
    <?php include '../includes/favicons.php'; ?>
</head>
<body>
    <div class="closed-container">
        <div class="icon-box"><i class="fas fa-lock"></i></div>
        <h1>Online Registration is Currently OFF</h1>
        <p>We are not accepting any new applications at this time. Please check back later or contact the administration for further assistance.</p>
        <?php if ($supportLink !== '#'): ?>
            <a href="<?= htmlspecialchars($supportLink) ?>" class="btn-support" target="_blank">
                <i class="fas fa-headset"></i> Contact Support
            </a>
        <?php endif; ?>
    </div>
</body>
</html>
<?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Online Registration | ScholarAims</title>
    <meta name="description" content="Secure and easy online registration portal for students. Join our institute today.">
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap" rel="stylesheet">
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS -->
    <?php require_once '../includes/version.php'; ?>
    <link rel="stylesheet" href="css/style.css?v=<?php echo getAssetVersion(); ?>">

    <script nonce="<?php echo CSP_NONCE; ?>">
        window.CSRF_TOKEN = "<?php echo $_SESSION['csrf_token']; ?>";
    </script>
    
    <?php include '../includes/favicons.php'; ?>
</head>
<body>
    <div class="registration-container">
        <!-- Background Overlay -->
        <!-- <div class="bg-overlay"></div> -->
        
        <div class="registration-card">
            <!-- Sidebar / Progress -->
            <div class="sidebar">
                <div class="brand">
                    <?php if ($logoPath && file_exists($logoPath)): ?>
                        <img src="<?= $logoPath ?>" alt="Logo" class="institute-logo">
                    <?php else: ?>
                        <i class="fas fa-graduation-cap logo-icon"></i>
                    <?php endif; ?>
                </div>
                
                <ul class="progress-steps">
                    <li class="step active" data-step="1">
                        <span class="step-num">1</span>
                        <div class="step-label">
                            <span class="title">Personal Information</span>
                        </div>
                    </li>
                    <li class="step" data-step="2">
                        <span class="step-num">2</span>
                        <div class="step-label">
                            <span class="title">Academic History</span>
                        </div>
                    </li>
                    <li class="step" data-step="3">
                        <span class="step-num">3</span>
                        <div class="step-label">
                            <span class="title">Document Uploads</span>
                        </div>
                    </li>
                    <li class="step" data-step="4">
                        <span class="step-num">4</span>
                        <div class="step-label">
                            <span class="title">Review & Submit</span>
                        </div>
                    </li>
                </ul>
                
                <div class="sidebar-footer">
                    <button type="button" id="sidebarTrackingBtn" class="btn-track"><i class="fas fa-search"></i> Track Application</button>
                    <p>Need help? <a href="<?= htmlspecialchars($supportLink) ?>" target="_blank">Contact Support</a></p>
                </div>
            </div>
            
            <!-- Form Content -->
            <div class="form-content">
                <form id="registrationForm" action="api/register.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="loading-state" style="text-align: center; padding: 50px;">
                        <i class="fas fa-spinner fa-spin" style="font-size: 2rem; color: var(--primary);"></i>
                        <p style="margin-top: 15px; color: var(--text-muted);">Loading registration form...</p>
                    </div>
                </form>
                
                <!-- Success Message (Initially Hidden) -->
                <div class="success-screen" id="successScreen">
                    <div class="success-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <h1>Registration Successful!</h1>
                    <p>Your application has been submitted successfully. We will review it and get back to you via email.</p>
                    <div class="ref-number">Reference ID: <span id="refId">...</span></div>
                    <button type="button" id="registrationDoneBtn" class="btn-done">
                        <i class="fas fa-check"></i> Done
                    </button>
                </div>

                <!-- Tracking Screen (Initially Hidden) -->
                <div class="success-screen" id="trackingScreen" style="display: none;">
                    <div class="tracking-header" style="text-align: center; margin-bottom: 2rem;">
                        <?php if ($logoPath && file_exists($logoPath)): ?>
                            <img src="<?= $logoPath ?>" alt="Logo" style="max-height: 65px; width: auto; margin: 0 auto 12px; display: block;">
                        <?php endif; ?>
                        <h2 style="font-size: 1.4rem; font-weight: 700; color: var(--text-dark); margin-bottom: 0;"><?= htmlspecialchars($institutionName) ?></h2>
                    </div>

                    <div class="success-icon" style="background: #e0f2fe; color: #0369a1; width: 60px; height: 60px; font-size: 1.5rem; margin-bottom: 1rem;">
                        <i class="fas fa-search"></i>
                    </div>
                    <h1>Track Application</h1>
                    <p>Enter your Reference ID to check your status.</p>
                    
                    <div class="search-input-box">
                        <i class="fas fa-fingerprint"></i>
                        <input type="text" id="trackRefId" placeholder="E.G. SA-196DA" maxlength="20" autocomplete="chrome-off" spellcheck="false" x-autocompletetype="none">
                    </div>

                    <div class="tracking-actions">
                        <button type="button" id="trackSearchBtn" class="btn btn-primary btn-search">Search Status</button>
                        <button type="button" id="trackBackBtn" class="btn btn-text">Back to Registration</button>
                    </div>
                    
                    <div id="statusResult" style="display: none;">
                        <!-- Status details injected here -->
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Custom JS -->
    <script src="js/script.js?v=<?php echo file_exists('js/script.js') ? filemtime('js/script.js') : time(); ?>"></script>
    <script>
        document.getElementById('sidebarTrackingBtn')?.addEventListener('click', () => {
            if (typeof window.showTracking === 'function') window.showTracking();
        });
        document.getElementById('registrationDoneBtn')?.addEventListener('click', () => window.location.reload());
        document.getElementById('trackSearchBtn')?.addEventListener('click', () => {
            if (typeof window.checkStatus === 'function') window.checkStatus();
        });
        document.getElementById('trackBackBtn')?.addEventListener('click', () => {
            if (typeof window.hideTracking === 'function') window.hideTracking();
        });
    </script>

    <?php include('../includes/toast_notifications.php'); ?>
</body>
</html>
