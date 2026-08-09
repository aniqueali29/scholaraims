<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');

if (!isset($_SESSION['user_id'])) {
    header("location: ../auth/login.php");
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
if (!$institution) exit;

// ISSUE 1: IDOR/Role Check - Prevent unauthorized staff from viewing SMS history
if (!checkPermission('announcements') && !checkPermission('sms_monitoring')) {
    die("<div class='alert alert-danger m-4'>Error 403: You do not have permission to view SMS Monitoring reports.</div>");
}
$institution_id = $institution['id'];

// Normalize Phone Helper
function normalizePhone($p) {
    return preg_replace('/[^\d+]/', '', $p);
}

// Get Filter Params
// 1. Identify Recipient (Student or Phone)
$student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : null;
$phoneInput = isset($_GET['phone']) ? trim($_GET['phone']) : null;
$searchQuery = isset($_GET['q']) ? trim($_GET['q']) : '';
$phone = null;

// ISSUE 2: Normalize and validate phone input
if ($phoneInput) {
    $cleanPhone = normalizePhone($phoneInput);
    if (preg_match('/^\+?\d{7,15}$/', $cleanPhone)) {
        $phone = $cleanPhone;
    }
}

$person_name = "Unknown Recipient";
$person_meta = "";
$person_icon = "ti ti-message";
$person_email = null;

// 1. Resolve Identity
$person_avatar = null;

if ($student_id) {
    $stmt = $conn->prepare("SELECT name, roll_no, class_name, section, parent_phone, email, student_image FROM students WHERE id = ? AND institution_id = ?");
    $stmt->bind_param("ii", $student_id, $institution_id);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($student) {
        $person_name = $student['name'];
        $person_meta = "Student | Roll: " . $student['roll_no'] . " | " . $student['class_name'] . " (" . $student['section'] . ")";
        $person_icon = "ti ti-school";
        // ISSUE 4: Validate phone from DB
        if (!$phone && !empty($student['parent_phone'])) {
            $cleanDbPhone = normalizePhone($student['parent_phone']);
            if (preg_match('/^\+?\d{7,15}$/', $cleanDbPhone)) {
                $phone = $cleanDbPhone;
            }
        }
        if (!empty($student['email'])) $person_email = $student['email'];
        // Resolve student photo
        // ISSUE 3: basename() protection
        $imgFile = basename($student['student_image'] ?? '');
        if (!empty($imgFile) && !in_array($imgFile, ['placeholder.png', 'student_default.png'])) {
            if (file_exists('../registration-portal/uploads/' . $imgFile)) {
                $person_avatar = 'api/view_attachment.php?file=' . urlencode($imgFile);
            }
        }
    }
} elseif ($phone) {
    // Try to see if it's a staff member
    $stmt = $conn->prepare("SELECT name, role, username, email FROM users WHERE phone = ? AND institution_id = ? LIMIT 1");
    $stmt->bind_param("si", $phone, $institution_id);
    $stmt->execute();
    $staff = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($staff) {
        $person_name = $staff['name'];
        $person_meta = ucfirst($staff['role']) . " | @" . $staff['username'];
        $person_icon = "ti ti-user-star";
        if (!empty($staff['email'])) $person_email = $staff['email'];
    } else {
        // Try student
        $stmt = $conn->prepare("SELECT name, roll_no, class_name, email FROM students WHERE parent_phone = ? AND institution_id = ? LIMIT 1");
        $stmt->bind_param("si", $phone, $institution_id);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($student) {
            $person_name = $student['name'] . " (Parent)";
            $person_meta = "Student: " . $student['name'] . " | Roll: " . $student['roll_no'];
            $person_icon = "ti ti-users";
            if (!empty($student['email'])) $person_email = $student['email'];
        } else {
            $person_name = $phone;
            $person_meta = "Direct Phone Record";
        }
    }
}

if (!$phone && !$student_id) {
    ?>
    <!-- Search Page: Professional top-aligned layout -->
    <div class="container-fluid px-4" style="padding-top: 48px; padding-bottom: 200px;">
        <div class="row justify-content-center">
            <div class="col-lg-6 col-xl-5">

                <!-- Header -->
                <div class="text-center mb-5">
                    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width:72px;height:72px;background:linear-gradient(135deg,#6366f1,#4f46e5);">
                        <i class="ti ti-brand-hipchat text-white" style="font-size:2rem;"></i>
                    </div>
                    <h2 class="fw-800 mb-1" style="color:#0f172a;letter-spacing:-0.03em;">Communication History</h2>
                    <p class="text-muted fw-500 small mb-0">Search for a student or staff member to view their full messaging timeline.</p>
                </div>

                <!-- Search Card -->
                <div class="glass-card-premium p-4" style="overflow:visible;">
                    <label class="fw-700 small text-slate-600 mb-2 d-block" style="color:#475569;letter-spacing:0.02em;">FIND RECIPIENT</label>
                    <div class="position-relative">
                        <span class="position-absolute" style="left:14px;top:50%;transform:translateY(-50%);color:#94a3b8;pointer-events:none;">
                            <i class="ti ti-search fs-5"></i>
                        </span>
                        <input type="text" id="reportRecipientSearch" class="form-control-saas" placeholder="Search by name, roll no or email..." autocomplete="off" style="padding-left:42px;" value="<?php echo htmlspecialchars($searchQuery); ?>">
                        <div id="reportSearchSuggestions" class="text-start shadow-xl" style="display:none;position:absolute;width:100%;top:calc(100% + 6px);left:0;background:#fff;border-radius:14px;z-index:9999;border:1px solid #e2e8f0;max-height:220px;overflow-y:auto;"></div>
                    </div>

                    <div class="mt-4 d-flex align-items-center gap-2 text-muted fw-600" style="font-size:0.75rem;opacity:0.55;">
                        <i class="ti ti-shield-check text-success"></i>
                        <span>Authorized Access Only — All activity is logged</span>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <style>
        /* CRITICAL: Force-hide the global messenger widget when in search mode */
        .sms-widget, #globalMessengerTrigger {
            display: none !important;
            visibility: hidden !important;
            opacity: 0 !important;
            pointer-events: none !important;
        }

        .form-control-saas {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 14px;
            color: #1e293b;
            font-size: 0.9rem;
            font-weight: 500;
            transition: all 0.2s ease;
            width: 100%;
            outline: none;
        }
        .form-control-saas:focus {
            border-color: #6366f1 !important;
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.1) !important;
        }
        .hover-bg-light:hover { background: #f8fafc; transition: all 0.2s; }
        .cursor-pointer { cursor: pointer; }
        #reportSearchSuggestions::-webkit-scrollbar { width: 6px; }
        #reportSearchSuggestions::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
    </style>

    <script>
    // FORCED UI STATE: Broad-spectrum hide for the messenger tool
    (function() {
        const hideWidget = () => {
            const targets = document.querySelectorAll('#globalMessengerTrigger, .sms-widget');
            targets.forEach(t => {
                t.style.setProperty('display', 'none', 'important');
                t.style.setProperty('visibility', 'hidden', 'important');
                t.style.setProperty('opacity', '0', 'important');
                t.style.setProperty('pointer-events', 'none', 'important');
            });
        };

        // Execute immediately
        hideWidget();
        
        // Ensure it stays hidden even if parent index.php tries to restore it
        const observer = new MutationObserver(hideWidget);
        observer.observe(document.body, { childList: true, subtree: true });
        
        // Self-clean after 2 seconds or when user searches
        setTimeout(() => observer.disconnect(), 2500);
    })();

    $(document).ready(function() {
        const input = $('#reportRecipientSearch');
        const suggestions = $('#reportSearchSuggestions');
        let searchTimer = null;

        // Simple HTML Sanitizer for Search Suggestions
        const esc = (str) => {
            if (!str) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        };

        input.on('input', function() {
            const query = $(this).val().trim();
            clearTimeout(searchTimer);
            
            if (query.length < 2) {
                suggestions.hide();
                return;
            }

        searchTimer = setTimeout(() => {
                // AJAX call to global search - Adjusted to match global_search.php expectations
            $.ajax({
                url: 'api/global_search.php',
                type: 'GET',
                data: { q: query },
                dataType: 'json',
                success: function(res) {
                    // Global Search API returns a direct array of results
                    if (Array.isArray(res) && res.length > 0) {
                        let html = '';
                        res.forEach(item => {
                            // Force all results on this page to point back to sms_report.php context
                            const type = item.type.toLowerCase();
                            if (type === 'student' || type === 'staff' || type === 'sms report' || type === 'sms') {
                                const icon = (type === 'student' || type === 'sms report') ? 'ti-school' : 'ti-user-star';
                                
                                // Determine the correct URL for THIS module
                                let targetUrl = item.url;
                                
                                // If it's a student/staff profile result, redirect it to sms_report.php context
                                if (type === 'student' || type === 'staff') {
                                    const safeId = parseInt(item.id);
                                    if (!isNaN(safeId)) {
                                        if (type === 'student') {
                                            targetUrl = `sms_report.php?student_id=${safeId}`;
                                        } else {
                                            // Staff search fallback to phone if available in meta, else we might need another approach
                                            const phoneMatch = (item.meta || '').match(/Ph:\s?(\+?\d+)/);
                                            if (phoneMatch) {
                                                targetUrl = `sms_report.php?phone=${esc(phoneMatch[1])}`;
                                            } else {
                                                targetUrl = `settings/staff_profile.php?id=${safeId}`; // Fallback to profile
                                            }
                                        }
                                    }
                                }
                                
                                // Ensure any local URL remains relative to current folder if needed
                                if (!targetUrl.startsWith('http') && !targetUrl.includes('sms_report.php') && (type === 'sms' || type === 'sms report')) {
                                    targetUrl = item.url; // Already points to sms_report.php from API
                                }
                                
                                // Use photo for student, icon for staff
                                const isStudent = (type === 'student' || type === 'sms report');
                                const avatarHtml = isStudent
                                    ? `<div class="rounded-circle overflow-hidden flex-shrink-0" style="width:42px;height:42px;border:2px solid #e0e7ff;"><img src="api/view_attachment.php?file=student_default.png" style="width:100%;height:100%;object-fit:cover;" alt=""></div>`
                                    : `<div class="rounded-circle flex-shrink-0 d-flex align-items-center justify-content-center" style="width:42px;height:42px;background:rgba(99,102,241,0.1);color:#6366f1;"><i class="ti ti-user-star fs-5"></i></div>`;
                                
                                html += `
                                    <div class="p-3 border-bottom hover-bg-light cursor-pointer d-flex align-items-center gap-3 transition-all js-btn-load-module" 
                                         data-module="${esc(targetUrl)}">
                                        ${avatarHtml}
                                        <div class="flex-grow-1 overflow-hidden">
                                            <div class="fw-800 text-slate-800 text-truncate" style="font-size: 0.95rem;">${esc(item.title)}</div>
                                            <div class="text-muted small fw-bold opacity-75" style="word-break: break-all; white-space: normal;">${esc(item.meta || item.subtitle || '')}</div>
                                        </div>
                                        <i class="ti ti-chevron-right ms-2 opacity-25"></i>
                                    </div>
                                `;
                            }
                        });
                        
                        if (html) {
                            suggestions.html(html).show();
                        } else {
                            suggestions.hide();
                        }
                    } else {
                        suggestions.hide();
                    }
                },
                error: function() {
                    suggestions.hide();
                }
            });
            }, 300); // 300ms Debounce to prevent keystroke spamming
        });

        // Close suggestions on click outside
        $(document).on('mousedown', function(e) {
            if (!$(e.target).closest('.position-relative').length) {
                suggestions.hide();
            }
        });

        // ISSUE: Handle pre-filled search query
        if (input.val().length >= 2) {
            input.trigger('input');
        }
    });
    </script>
    <?php
    exit;
}

// 2. Fetch All Communication Logs (SMS, WhatsApp, Email)
$logs = [];
$stats = ['sent' => 0, 'failed' => 0, 'pending' => 0, 'email' => 0];

$query = $student_id 
    ? "SELECT id, message, phone_number, email_to, email_subject, messaging_mode, status, created_at, error_message FROM sms_queue WHERE institution_id = ? AND student_id = ? ORDER BY created_at DESC LIMIT 200"
    : "SELECT id, message, phone_number, email_to, email_subject, messaging_mode, status, created_at, error_message FROM sms_queue WHERE institution_id = ? AND (phone_number = ? OR email_to = ?) ORDER BY created_at DESC LIMIT 200";

$stmt = $conn->prepare($query);
if ($student_id) {
    $stmt->bind_param("ii", $institution_id, $student_id);
} else {
    $stmt->bind_param("iss", $institution_id, $phone, $phone);
}

$stmt->execute();
$res = $stmt->get_result();
$allowed_statuses = ['sent', 'failed', 'pending'];
while ($row = $res->fetch_assoc()) {
    $logs[] = $row;
    // ISSUE 5 & 10: Whitelist statuses and prevent double-counting
    if ($row['messaging_mode'] === 'email') {
        $stats['email']++;
    } else {
        if (in_array($row['status'], $allowed_statuses)) {
            $stats[$row['status']]++;
        }
    }
}
$stmt->close();

?>

<!-- Show the messenger widget in this view -->
<style>
    .sms-widget, #globalMessengerTrigger {
        display: flex !important;
        visibility: visible !important;
        opacity: 1 !important;
        pointer-events: auto !important;
    }
</style>

<!-- Premium SMS Report Design System -->
<style>
    .sms-report-container { 
        font-family: 'Inter', system-ui, -apple-system, sans-serif !important; 
        color: #1e293b;
        background: #f8fafc;
        min-height: 100vh;
    }
    
    .glass-card-premium { 
        background: rgba(255, 255, 255, 0.7); 
        backdrop-filter: blur(12px); 
        -webkit-backdrop-filter: blur(12px); 
        border: 1px solid rgba(255, 255, 255, 0.5); 
        border-radius: 24px; 
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.05);
        overflow: hidden;
    }

    .stat-badge-premium {
        border-radius: 16px;
        padding: 15px;
        text-align: center;
        transition: transform 0.2s;
    }
    .stat-badge-premium:hover { transform: translateY(-3px); }
    
    .status-badge { 
        padding: 6px 14px; 
        border-radius: 50px; 
        font-size: 0.7rem; 
        font-weight: 800; 
        text-transform: uppercase; 
        letter-spacing: 0.05em;
    }
    .status-sent { background: #dcfce7; color: #15803d; border: 1px solid rgba(21, 128, 61, 0.1); }
    .status-failed { background: #fee2e2; color: #b91c1c; border: 1px solid rgba(185, 28, 28, 0.1); }
    .status-pending { background: #fef3c7; color: #92400e; border: 1px solid rgba(146, 64, 14, 0.1); }
    
    /* Responsive Adjustments */
    @media (max-width: 768px) {
        .stat-badge-premium { 
            flex: 1 1 calc(50% - 10px); 
            padding: 10px;
        }
        .timeline-premium::before { left: 15px; }
        .timeline-msg-container { padding-left: 40px; }
        .timeline-node { left: 8px; width: 18px; height: 18px; border-width: 3px; }
        .msg-bubble-premium { padding: 15px; border-radius: 14px; }
        .glass-card-premium { border-radius: 18px; }
    }

    @media (max-width: 480px) {
        .stat-badge-premium { flex: 1 1 100%; }
        .timeline-msg-container { padding-left: 22px; margin-bottom: 20px; }
        .timeline-premium::before { left: 6px; width: 2px; }
        .timeline-node { left: 1px; width: 12px; height: 12px; border-width: 2px; }
        .msg-bubble-premium { padding: 12px; border-radius: 14px; }
        .msg-bubble-premium::after { display: none; }
        .msg-footer { flex-direction: column; align-items: flex-start !important; gap: 8px; }
        .status-badge { font-size: 0.65rem; padding: 4px 10px; }
        .glass-card-premium { border-radius: 16px; padding: 15px !important; }
        .msg-content { font-size: 0.85rem; }
        .sticky-header { flex-direction: column; align-items: flex-start !important; gap: 8px; }
        .sticky-header h5 { font-size: 0.9rem; }
    }
    
    .timeline-premium { position: relative; padding: 20px 0; }
    .timeline-premium::before { 
        content: ''; 
        position: absolute; 
        left: 20px; 
        top: 0; 
        bottom: 0; 
        width: 3px; 
        background: linear-gradient(to bottom, #4f46e5, #94a3b833); 
        border-radius: 10px;
    }
    .timeline-premium.no-timeline::before { display: none; }
    
    .timeline-msg-container { 
        position: relative; 
        padding-left: 55px; 
        margin-bottom: 30px; 
    }
    .timeline-node { 
        position: absolute; 
        left: 11px; 
        top: 0; 
        width: 22px; 
        height: 22px; 
        border-radius: 50%; 
        background: #fff; 
        border: 4px solid #4f46e5; 
        box-shadow: 0 0 10px rgba(79, 70, 229, 0.2); 
        z-index: 2;
    }

    .msg-bubble-premium { 
        background: #fff; 
        border: 1px solid rgba(226, 232, 240, 0.8); 
        border-radius: 18px; 
        padding: 20px; 
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02); 
        transition: all 0.3s;
        position: relative;
    }
    .msg-bubble-premium:hover {
        border-color: #4f46e544;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05);
    }
    .msg-bubble-premium::after {
        content: '';
        position: absolute;
        left: -8px;
        top: 10px;
        width: 16px;
        height: 16px;
        background: #fff;
        border-left: 1px solid rgba(226, 232, 240, 0.8);
        border-bottom: 1px solid rgba(226, 232, 240, 0.8);
        transform: rotate(45deg);
    }

    .msg-content {
        font-size: 0.95rem;
        line-height: 1.6;
        color: #334155;
        font-weight: 500;
        margin-bottom: 12px;
        word-break: break-word;
    }

    .msg-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-top: 1px solid #f1f5f9;
        padding-top: 12px;
        margin-top: 5px;
    }

    .btn-premium-action {
        background: #4f46e5;
        color: #fff;
        border-radius: 14px;
        padding: 12px 24px;
        font-weight: 700;
        border: none;
        transition: all 0.3s;
        box-shadow: 0 4px 6px -1px rgba(79, 70, 229, 0.3);
    }
    .btn-premium-action:hover {
        background: #4338ca;
        transform: translateY(-2px);
        box-shadow: 0 10px 15px -3px rgba(79, 70, 229, 0.4);
        color: #fff;
    }

    .sticky-header {
        position: sticky;
        top: 0;
        z-index: 5;
        background: rgba(248, 250, 252, 0.95);
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
        padding: 12px 0;
        margin-bottom: 4px;
        border-bottom: 1px solid #e2e8f0;
    }
</style>

<div class="container-fluid px-4 pt-4 pb-5 sms-report-container">
    
    <!-- Profile Header -->
    <div class="glass-card-premium p-4 mb-4" style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 20px; box-shadow: 0 4px 12px rgba(0,0,0,0.03);">
        <div class="d-flex flex-column flex-xl-row align-items-center justify-content-between gap-3">
            <!-- Left: Avatar & Info -->
            <div class="d-flex flex-column flex-sm-row align-items-center align-items-sm-start gap-3 min-w-0">
                <div class="position-relative flex-shrink-0">
                    <?php 
                        $avatarSrc = $person_avatar ?: 'api/view_attachment.php?file=student_default.png';
                    ?>
                    <div class="rounded-circle shadow-sm overflow-hidden" style="width: 70px; height: 70px; border: 3px solid #e0e7ff;">
                        <img src="<?php echo htmlspecialchars($avatarSrc); ?>" alt="<?php echo htmlspecialchars($person_name); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                    </div>
                    <div class="position-absolute bottom-0 end-0 bg-success border border-white border-2 rounded-circle" style="width: 16px; height: 16px;"></div>
                </div>
                <div class="text-center text-sm-start min-w-0">
                    <h3 class="fw-800 mb-1 text-truncate" style="font-size: 1.25rem; letter-spacing: -0.02em; color: #0f172a;"><?php echo htmlspecialchars($person_name); ?></h3>
                    <p class="text-muted mb-2 fw-semibold small opacity-75"><?php echo htmlspecialchars($person_meta); ?></p>
                    <div class="d-flex flex-wrap justify-content-center justify-content-sm-start gap-2">
                        <?php if ($phone && $phone !== 'N/A'): ?>
                        <span class="badge bg-light border text-dark rounded-pill px-3 py-2 shadow-none fw-semibold" style="font-size: 0.78rem;">
                            <i class="ti ti-phone-calling me-1 text-primary"></i> <?php echo htmlspecialchars($phone); ?>
                        </span>
                        <?php endif; ?>
                        <?php if (!empty($person_email)): ?>
                        <a href="mailto:<?php echo htmlspecialchars($person_email); ?>" class="badge bg-light border text-dark rounded-pill px-3 py-2 shadow-none text-decoration-none fw-semibold" style="font-size: 0.78rem;">
                            <i class="ti ti-mail me-1 text-primary"></i> <?php echo htmlspecialchars($person_email); ?>
                        </a>
                        <?php endif; ?>
                        <?php if ($student_id): ?>
                        <button class="btn btn-sm btn-light border rounded-pill px-3 py-1 fw-bold shadow-none js-btn-load-module" data-module="student_performance_view.php?student_id=<?php echo (int)$student_id; // nosemgrep ?>" style="font-size: 0.78rem;">
                            <i class="ti ti-external-link me-1"></i> View Profile
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Right: Stat Badges -->
            <div class="d-flex align-items-center gap-2 flex-shrink-0 mt-2 mt-xl-0 ms-xl-auto">
                <div class="stat-badge-premium" style="background: #f0fdf4; border: 1px solid #dcfce7; min-width: 85px; padding: 10px 14px; border-radius: 14px; text-align: center;">
                    <div class="fw-800 fs-4" style="color: #15803d; line-height: 1.1;"><?php echo (int)($stats['sent'] ?? 0); ?></div>
                    <div class="fw-bold mt-1" style="font-size: 0.65rem; color: #15803d; letter-spacing: 0.05em;">SENT</div>
                </div>
                <div class="stat-badge-premium" style="background: #fef2f2; border: 1px solid #fee2e2; min-width: 85px; padding: 10px 14px; border-radius: 14px; text-align: center;">
                    <div class="fw-800 fs-4" style="color: #b91c1c; line-height: 1.1;"><?php echo (int)($stats['failed'] ?? 0); ?></div>
                    <div class="fw-bold mt-1" style="font-size: 0.65rem; color: #b91c1c; letter-spacing: 0.05em;">FAILED</div>
                </div>
                <div class="stat-badge-premium" style="background: #fffbeb; border: 1px solid #fef3c7; min-width: 85px; padding: 10px 14px; border-radius: 14px; text-align: center;">
                    <div class="fw-800 fs-4" style="color: #b45309; line-height: 1.1;"><?php echo (int)($stats['pending'] ?? 0); ?></div>
                    <div class="fw-bold mt-1" style="font-size: 0.65rem; color: #b45309; letter-spacing: 0.05em;">QUEUED</div>
                </div>
                <div class="stat-badge-premium" style="background: #eff6ff; border: 1px solid #bfdbfe; min-width: 85px; padding: 10px 14px; border-radius: 14px; text-align: center;">
                    <div class="fw-800 fs-4" style="color: #1d4ed8; line-height: 1.1;"><?php echo (int)($stats['email'] ?? 0); ?></div>
                    <div class="fw-bold mt-1" style="font-size: 0.65rem; color: #1d4ed8; letter-spacing: 0.05em;">EMAILS</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12">
            <div class="sticky-header d-flex justify-content-between align-items-center px-2">
                <h5 class="fw-800 m-0 text-slate-800" style="color: #1e293b; letter-spacing: -0.01em;">COMMUNICATION TIMELINE</h5>
                <span class="badge bg-slate-100 text-slate-500 rounded-pill px-3 py-1 fw-bold" style="background: #f1f5f9; color: #64748b; font-size: 0.65rem;">
                    LATEST 200 LOGS
                </span>
            </div>
            
            <div class="timeline-premium mt-3 <?php echo empty($logs) ? 'no-timeline' : ''; ?>">
                <?php if (empty($logs)): ?>
                    <div class="bg-white rounded-4 border p-5 text-center shadow-sm" style="border-color: #e2e8f0 !important;">
                        <div class="rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center" style="width: 64px; height: 64px; background: #eef2ff; color: #6366f1;">
                            <i class="ti ti-message-dots fs-2"></i>
                        </div>
                        <h5 class="fw-800 text-dark mb-1" style="font-size: 1.1rem;">No History Available</h5>
                        <p class="text-muted small mb-0">Messages will appear here automatically as they are queued or sent.</p>
                    </div>
                <?php else: ?>
                        <?php foreach ($logs as $log): 
                        $isEmail     = ($log['messaging_mode'] ?? '') === 'email';
                        $safeStatus  = in_array($log['status'], ['sent', 'failed', 'pending']) ? $log['status'] : 'unknown';
                        
                        $iconClass = 'ti ti-check';
                        if ($safeStatus === 'failed') $iconClass = 'ti ti-x';
                        if ($safeStatus === 'pending') $iconClass = 'ti ti-loader-2';
                        $nodeColor = $isEmail ? '#2563eb' : '#4f46e5';
                    ?>
                        <div class="timeline-msg-container">
                            <div class="timeline-node" style="border-color: <?php echo htmlspecialchars($nodeColor); ?>;"></div>
                            <div class="msg-bubble-premium">
                                <?php if ($isEmail): ?>
                                    <!-- Email header badge -->
                                    <div class="d-flex align-items-center gap-2 mb-2 pb-2" style="border-bottom: 1px dashed #e2e8f0;">
                                        <span style="background:#eff6ff; color:#2563eb; border-radius:8px; padding:4px 10px; font-size:0.7rem; font-weight:800; text-transform:uppercase; letter-spacing:0.05em;">
                                            <i class="ti ti-mail me-1"></i>EMAIL
                                        </span>
                                        <span class="text-muted small fw-bold text-truncate" style="max-width:200px;">
                                            To: <?php echo htmlspecialchars($log['email_to'] ?? '—'); ?>
                                        </span>
                                    </div>
                                    <?php if (!empty($log['email_subject'])): ?>
                                    <div class="fw-700 mb-1" style="font-size:0.8rem; color:#475569;">
                                        <i class="ti ti-tag me-1 opacity-50"></i><?php echo htmlspecialchars($log['email_subject']); ?>
                                    </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <div class="msg-content"><?php echo nl2br(htmlspecialchars($log['message'])); ?></div>
                                <div class="msg-footer">
                                    <div class="d-flex align-items-center gap-2 small fw-bold text-slate-400">
                                        <i class="ti ti-clock"></i>
                                        <?php 
                                            // ISSUE 9: Optimize strtotime()
                                            $log_time = strtotime($log['created_at']);
                                            echo date('d M, Y', $log_time); 
                                        ?> 
                                        <span class="opacity-50">•</span>
                                        <?php echo date('h:i A', $log_time); ?>
                                    </div>
                                    <span class="status-badge status-<?php echo $safeStatus; ?>">
                                        <i class="<?php echo htmlspecialchars($iconClass); ?> me-1"></i>
                                        <?php echo htmlspecialchars(strtoupper($log['status'])); ?>
                                    </span>
                                </div>
                                <?php if ($log['status'] === 'failed' && !empty($log['error_message'])): ?>
                                    <div class="mt-3 p-3 rounded-3 small border-start border-4" style="background: #fef2f2; color: #b91c1c; border-color: #ef4444;">
                                        <i class="ti ti-alert-circle me-1 fw-bold"></i>
                                        <strong>Delivery Issue:</strong> <?php echo htmlspecialchars($log['error_message']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php if (count($logs) === 200): ?>
                    <div class="text-center mt-4 p-3 bg-slate-50 rounded-4 border border-dashed border-slate-200">
                        <p class="text-slate-500 mb-0 fw-bold small">
                            <i class="ti ti-info-circle me-1"></i> You are viewing the latest 200 logs. Contact your administrator if older history is required.
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div id="messenger-context" 
     data-name="<?php echo htmlspecialchars($person_name); ?>" 
     data-phone="<?php echo htmlspecialchars($phone); ?>" 
     data-student-id="<?php echo isset($student_id) && (int)$student_id > 0 ? (int)$student_id : ''; // nosemgrep ?>" 
     style="display: none;"></div>

<script>
    // Ensure the floating messenger is visible when we have a specific recipient's details
    $(document).ready(function() {
        $('#globalMessengerTrigger').fadeIn(200);
    });

    document.addEventListener('click', function(e) {
        const modBtn = e.target.closest('.js-btn-load-module[data-module]');
        if (modBtn) {
            const modUrl = modBtn.dataset.module;
            if (modUrl && typeof loadModule === 'function') loadModule(modUrl);
        }
    });
</script>
