<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php');

$rateLimiter = new DatabaseRateLimiter($conn);
$institution = requireInstitutionApproval($conn, '../auth/login.php');
$institution_id = $institution['id'];

require_once('../includes/student_security_helpers.php');
$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// Issue 6.3: Verify Institution Membership
$check_stmt = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ?");
$check_stmt->bind_param("ii", $student_id, $institution_id);
$check_stmt->execute();
if ($check_stmt->get_result()->num_rows === 0) {
    die('<div class="alert alert-danger">Institution mismatch. Access Denied.</div>');
}
$check_stmt->close();

// Get Student Info
$stmt = $conn->prepare("SELECT class_name FROM students WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    die('<div class="alert alert-danger">Invalid student record.</div>');
}

$student_data = $res->fetch_assoc();
$class_name = $student_data['class_name'] ?? 'Class';
$stmt->close();

// Rate Limiting (Issue 6.1)
$ip_hash = md5($_SERVER['REMOTE_ADDR']);
$limit_check = $rateLimiter->check($ip_hash, 'student_qr_scan', 10, 60); // 10 scans per minute

if (!$limit_check['allowed']) {
     die('<div class="alert alert-danger">Too many scan attempts. Please wait ' . $limit_check['reset_in'] . 's.</div>');
}
?>

<!-- Import Signika Font -->
<link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    body { font-family: 'Signika', sans-serif !important; }
</style>

<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Scan QR
        </div>
    </div>
</div>

<!-- QR Scanner Card -->
<div class="row">
    <div class="col-12">
        <div class="card border rounded-4">
            <div class="card-body p-4">
                <div class="text-center">
                    <h5 class="fw-bold mb-4">Scan QR Code for Attendance</h5>
                    
                    <div id="qr-reader" style="max-width: 500px; margin: 0 auto;"></div>
                    
                    <div id="qr-result" class="mt-4"></div>
                    
                    <div class="mt-4 text-muted small">
                        <i class="fas fa-info-circle me-2"></i>
                        Position the QR code within the frame to mark your attendance
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Lazy Load QR Library if not present
    function loadQrLibrary(callback) {
        if (typeof Html5QrcodeScanner !== 'undefined') {
            callback();
            return;
        }
        
        const script = document.createElement('script');
        script.src = "https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js";
        script.integrity = "sha512-r6rDA7W6ZeQhvl8S7yRVQUKVHdexq+GAlNkNNqVC7YyIV+NwqCTJe2hDWCiffTyRNOeGEzRRJ9ifvRm/HCzGYg==";
        script.crossOrigin = "anonymous";
        script.referrerPolicy = "no-referrer";
        script.onload = callback;
        document.head.appendChild(script);
    }

    // Initialize QR Code Scanner
    function initScanner() {
        if (typeof Html5QrcodeScanner === 'undefined') {
            console.error("QR Library failed to load");
            return;
        }
        
        try {
            if (window.html5QrcodeScanner) {
                window.html5QrcodeScanner.clear();
            }
        } catch(e) {}

        function onScanSuccess(decodedText, decodedResult) {
            // Stop scanner
            window.html5QrcodeScanner.clear();
            
            // Show loading
            document.getElementById('qr-result').innerHTML = '<div class="spinner-border text-primary" role="status"><span class="visually-hidden">Processing...</span></div>';
            
            // Send to server
            fetch('student_attendance_ajax.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=mark_qr_attendance&qr_token=' + encodeURIComponent(decodedText)
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                const resultDiv = document.getElementById('qr-result');
                resultDiv.innerHTML = '';

                if(data.success) {
                    // Safe DOM Creation (Issue 6.2)
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-success';
                    alert.innerHTML = '<i class="fas fa-check-circle fa-2x mb-3"></i>'; // Icon is safe
                    
                    const title = document.createElement('h5');
                    title.textContent = 'Attendance Marked!';
                    
                    const msg = document.createElement('p');
                    msg.className = 'mb-0';
                    msg.textContent = data.message;
                    
                    alert.appendChild(title);
                    alert.appendChild(msg);
                    resultDiv.appendChild(alert);
                } else {
                    resultDiv.innerHTML = `
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle fa-2x mb-3"></i>
                            <h5>Error</h5>
                            <p class="mb-0">${data.message.replace(/</g, "&lt;").replace(/>/g, "&gt;")}</p>
                        </div>
                        <button class="btn btn-primary mt-3" id="retryBtn">Scan Again</button>
                    `;
                    document.getElementById('retryBtn').onclick = function() {
                         resultDiv.innerHTML = '';
                         initScanner(); // Restart scanner without reload
                    };
                }
            })
            .catch(error => {
                const resultDiv = document.getElementById('qr-result');
                resultDiv.innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle fa-2x mb-3"></i>
                        <h5>Connection Error</h5>
                        <p class="mb-0">Unable to mark attendance.</p>
                    </div>
                    <button class="btn btn-primary mt-3" id="retryBtn">Scan Again</button>
                `;
                document.getElementById('retryBtn').onclick = function() {
                     resultDiv.innerHTML = '';
                     initScanner();
                };
            });
        }

        function onScanFailure(error) {
            // Handle scan failure silently - scanner keeps trying
        }

        window.html5QrcodeScanner = new Html5QrcodeScanner(
            "qr-reader",
            { fps: 10, qrbox: {width: 250, height: 250} },
            false
        );
        window.html5QrcodeScanner.render(onScanSuccess, onScanFailure);
    }

    // Start
    loadQrLibrary(initScanner);
</script>

<style>
    #qr-reader {
        border: none !important;
        background: #f8fafc;
        border-radius: 12px;
        padding: 20px;
        margin-top: 20px;
    }
    
    #qr-reader__dashboard_section_csr span, 
    #qr-reader__dashboard_section_swaplink {
        font-family: 'Signika', sans-serif !important;
        font-size: 0.9rem !important;
        color: #64748b !important;
        text-decoration: none !important;
    }
    
    #qr-reader button {
        background-color: #3b82f6 !important;
        color: white !important;
        border: none !important;
        padding: 10px 24px !important;
        border-radius: 50px !important;
        font-family: 'Signika', sans-serif !important;
        font-weight: 600 !important;
        cursor: pointer !important;
        transition: all 0.2s !important;
        text-transform: none !important;
        font-size: 0.95rem !important;
        margin-top: 10px !important;
        box-shadow: 0 2px 4px rgba(59, 130, 246, 0.2) !important;
    }
    
    #qr-reader button:hover {
        background-color: #2563eb !important;
        transform: translateY(-1px) !important;
        box-shadow: 0 4px 6px rgba(59, 130, 246, 0.3) !important;
    }
    
    #qr-reader__dashboard_section_csr div {
        margin-bottom: 20px !important;
    }
    #qr-reader select {
        padding: 8px 12px !important;
        border: 1px solid #e2e8f0 !important;
        border-radius: 8px !important;
        outline: none !important;
        margin-bottom: 15px !important;
        font-family: 'Signika', sans-serif !important;
        color: #1e293b !important;
        background-color: white !important;
    }
    
    #qr-reader__status_span {
        font-size: 0.85rem !important;
        color: #94a3b8 !important;
    }

    #qr-reader img[alt="Info icon"] {
        display: none !important; 
    }

    .card {
        border-radius: 12px;
    }
</style>
