<?php
/**
 * ScholarAIMS - Registration Portal Application Tracking & Verification
 */
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/version.php');
require_once('../includes/registration_context.php');

$refId = isset($_GET['ref_id']) ? trim($_GET['ref_id']) : (isset($_GET['ref']) ? trim($_GET['ref']) : '');
$searched = !empty($refId);
$student = null;
$studentName = 'Applicant';
$applicantCourse = '';
$institution = resolveRegistrationInstitution($conn);

if ($institution && $searched && preg_match('/^[A-Z0-9\-]+$/i', $refId)) {
    $stmt = $conn->prepare("SELECT s.*, ses.name as session_name
                            FROM reg_submissions s
                            JOIN academic_sessions ses ON s.session_id = ses.id AND ses.institution_id = ?
                            WHERE s.reference_id = ?");
    if ($stmt) {
        $institutionId = (int)$institution['id'];
        $stmt->bind_param("is", $institutionId, $refId);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    if ($student) {
        $subId = (int)$student['id'];
        $fieldsStmt = $conn->prepare("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ?");
        if ($fieldsStmt) {
            $fieldsStmt->bind_param("i", $subId);
            $fieldsStmt->execute();
            $fieldsRes = $fieldsStmt->get_result();
            if ($fieldsRes) {
                while ($row = $fieldsRes->fetch_assoc()) {
                    $fn = strtolower($row['field_name']);
                    if (in_array($fn, ['fullname', 'full_name', 'name', 'student_name']) && empty($foundName)) {
                        $studentName = $row['field_value'];
                        $foundName = true;
                    }
                    if (in_array($fn, ['course', 'program', 'technology', 'dept_name']) && empty($foundCourse)) {
                        $applicantCourse = $row['field_value'];
                        $foundCourse = true;
                    }
                }
            }
            $fieldsStmt->close();
        }
    }
}

// Fetch institution info
$instData = $institution ?: [];
$institutionName = !empty($instData['institution_name']) ? $instData['institution_name'] : 'ScholarAims';

$logoPath = null;
if (!empty($instData['logo_path'])) {
    $cleanLogo = ltrim(str_replace(['..', '\\'], ['', '/'], $instData['logo_path']), './');
    $logoPath = '../' . $cleanLogo;
}

$statusColors = [
    'pending'  => ['bg' => '#fef3c7', 'text' => '#d97706', 'border' => '#fde68a', 'icon' => 'fa-clock'],
    'approved' => ['bg' => '#dcfce7', 'text' => '#16a34a', 'border' => '#bbf7d0', 'icon' => 'fa-circle-check'],
    'rejected' => ['bg' => '#fee2e2', 'text' => '#dc2626', 'border' => '#fecaca', 'icon' => 'fa-circle-xmark']
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Application | <?= htmlspecialchars($institutionName) ?></title>
    <link rel="stylesheet" href="../student_management/assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="../student_management/assets/vendors/tabler-icons/tabler-icons.min.css">
    <link rel="stylesheet" href="../student_management/assets/css/app_shell.css">
    <link rel="stylesheet" href="css/style.css?v=<?= getAssetVersion() ?>">
    <?php include __DIR__ . '/../includes/favicons.php'; ?>
    <style>
        .track-page-card {
            background: #ffffff;
            border-radius: 20px;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border);
            width: 100%;
            max-width: 480px;
            overflow: hidden;
            position: relative;
            z-index: 2;
            animation: portalPopIn 0.3s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .track-brand-header {
            padding: 30px 24px 20px;
            text-align: center;
            border-bottom: 1px solid #f1f5f9;
        }

        .track-brand-logo {
            max-height: 55px;
            width: auto;
            margin-bottom: 12px;
            object-fit: contain;
        }

        .track-brand-title {
            font-size: 1.25rem;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 4px;
        }

        .track-brand-subtitle {
            font-size: 0.82rem;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin: 0;
        }

        .track-content {
            padding: 24px;
        }

        .status-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 50px;
            font-weight: 700;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-bottom: 20px;
            border: 1px solid transparent;
        }

        .result-grid {
            display: grid;
            gap: 10px;
            margin-bottom: 20px;
            text-align: left;
        }

        .result-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 14px;
            background: #f8fafc;
            border-radius: 8px;
            border: 1px solid #f1f5f9;
        }

        .result-label {
            font-size: 0.78rem;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
        }

        .result-val {
            font-size: 0.92rem;
            font-weight: 700;
            color: #0f172a;
        }

        .btn-admit-card {
            width: 100%;
            padding: 12px;
            background: #10b981;
            color: #ffffff !important;
            border: none;
            border-radius: 10px;
            font-weight: 700;
            font-size: 0.92rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none !important;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25);
            transition: all 0.2s ease;
            margin-bottom: 12px;
        }

        .btn-admit-card:hover {
            background: #059669;
            transform: translateY(-1px);
        }

        .nav-back-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: #64748b;
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 600;
            transition: color 0.2s;
        }

        .nav-back-link:hover {
            color: #1e293b;
        }
    </style>
</head>
<body>

<div class="registration-container">
    <div class="bg-overlay"></div>
    <div class="track-page-card">
        <!-- Brand Header -->
        <div class="track-brand-header">
            <?php if (!empty($logoPath)): ?>
                <img src="<?= htmlspecialchars($logoPath) ?>" alt="Logo" class="track-brand-logo">
            <?php else: ?>
                <i class="fa-solid fa-graduation-cap fs-1 text-primary mb-2"></i>
            <?php endif; ?>
            <h1 class="track-brand-title"><?= htmlspecialchars($institutionName) ?></h1>
            <p class="track-brand-subtitle">Application Status Tracking</p>
        </div>

        <div class="track-content text-center">
            <?php if ($searched && $student):
                $statusKey = strtolower($student['status'] ?? 'pending');
                $st = $statusColors[$statusKey] ?? $statusColors['pending'];
            ?>
                <!-- Application Found View -->
                <div class="status-chip" style="background: <?= $st['bg'] ?>; color: <?= $st['text'] ?>; border-color: <?= $st['border'] ?>;">
                    <i class="fa-solid <?= $st['icon'] ?>"></i> Application <?= htmlspecialchars(ucfirst($statusKey)) ?>
                </div>

                <div class="result-grid">
                    <div class="result-item">
                        <span class="result-label">Reference ID</span>
                        <span class="result-val" style="font-family:monospace; color:#2563eb;"><?= htmlspecialchars($student['reference_id']) ?></span>
                    </div>
                    <div class="result-item">
                        <span class="result-label">Applicant Name</span>
                        <span class="result-val"><?= htmlspecialchars($studentName) ?></span>
                    </div>
                    <?php if (!empty($applicantCourse)): ?>
                    <div class="result-item">
                        <span class="result-label">Program / Course</span>
                        <span class="result-val"><?= htmlspecialchars($applicantCourse) ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="result-item">
                        <span class="result-label">Academic Session</span>
                        <span class="result-val"><?= htmlspecialchars($student['session_name'] ?? 'Active Session') ?></span>
                    </div>
                    <div class="result-item">
                        <span class="result-label">Submission Date</span>
                        <span class="result-val"><?= date('d M, Y', strtotime($student['created_at'] ?? 'now')) ?></span>
                    </div>
                </div>

                <?php if ($statusKey === 'approved'): ?>
                    <a href="print_admit_card.php?ref_id=<?= urlencode($student['reference_id']) ?>" class="btn-admit-card" target="_blank">
                        <i class="fa-solid fa-print"></i> View & Print Admit Card
                    </a>
                <?php elseif ($statusKey === 'rejected'): ?>
                    <div style="background:#fef2f2; border:1px solid #fee2e2; color:#b91c1c; padding:12px; border-radius:8px; font-size:0.88rem; text-align:left; margin-bottom:16px;">
                        <i class="fa-solid fa-circle-exclamation me-1"></i> This application was not approved for the current session.
                    </div>
                <?php else: ?>
                    <p class="text-secondary small mb-3">Your application is currently undergoing departmental review.</p>
                <?php endif; ?>

                <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
                    <a href="verify.php" class="nav-back-link">
                        <i class="fa-solid fa-magnifying-glass"></i> Track Another
                    </a>
                    <a href="index.php" class="nav-back-link">
                        <i class="fa-solid fa-house"></i> Portal Home
                    </a>
                </div>

            <?php else: ?>
                <!-- Search Form View -->
                <?php if ($searched && !$student): ?>
                    <div style="background:#fef2f2; border:1px solid #fee2e2; color:#b91c1c; padding:12px; border-radius:8px; font-size:0.88rem; text-align:left; margin-bottom:16px; display:flex; align-items:center; gap:8px;">
                        <i class="fa-solid fa-circle-exclamation fs-5"></i>
                        <span>No application record found for reference "<strong><?= htmlspecialchars($refId) ?></strong>".</span>
                    </div>
                <?php endif; ?>

                <p class="text-secondary small mb-3">Enter your Application Reference ID to check admission review status and print your admit card.</p>

                <form method="GET" action="verify.php">
                    <div class="track-input-wrap">
                        <input type="text" name="ref_id" class="track-modal-input" placeholder="e.g. SA-2026-9901" value="<?= htmlspecialchars($refId) ?>" required autofocus>
                        <button type="submit" class="btn-track-do">
                            <span>Check Status</span>
                        </button>
                    </div>
                </form>

                <div class="mt-4 pt-3 border-top">
                    <a href="index.php" class="nav-back-link">
                        <i class="fa-solid fa-arrow-left"></i> Return to Registration Portal
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

</body>
</html>
