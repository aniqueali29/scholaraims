<?php
require_once('../connection/db_config.php');

$refId = isset($_GET['ref_id']) ? trim($_GET['ref_id']) : null;
$student = null;

if ($refId && preg_match('/^[A-Z0-9\-]+$/i', $refId)) {
    $stmt = $conn->prepare("SELECT s.*, ses.name as session_name 
                            FROM reg_submissions s 
                            LEFT JOIN academic_sessions ses ON s.session_id = ses.id 
                            WHERE s.reference_id = ?");
    $stmt->bind_param("s", $refId);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc();

    if ($student) {
        $sid = $student['id'];
        $dataRes = $conn->query("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = $sid");
        $studentData = [];
        while ($row = $dataRes->fetch_assoc()) {
            $studentData[$row['field_name']] = $row['field_value'];
        }
        $student['data'] = $studentData;
    }
}

// Fetch institution info
$instRes = $conn->query("SELECT institution_name, logo_path FROM institutions LIMIT 1");
$instData = ($instRes && $instRes->num_rows > 0) ? $instRes->fetch_assoc() : [];
$institutionName = !empty($instData['institution_name']) ? $instData['institution_name'] : 'ScholarAims';

$logoPath = null;
if (!empty($instData['logo_path'])) {
    $cleanLogo = ltrim(str_replace(['..', '\\'], ['', '/'], $instData['logo_path']), './');
    $logoPath = '../' . $cleanLogo;
}

$statusColors = [
    'pending' => '#f59e0b',
    'approved' => '#10b981',
    'rejected' => '#ef4444'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verification | ScholarAims</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #2563eb;
            --bg: #f8fafc;
            --text: #1e293b;
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg);
            color: var(--text);
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 20px;
        }
        .verify-card {
            background: white;
            width: 100%;
            max-width: 400px;
            border-radius: 24px;
            box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1), 0 10px 10px -5px rgba(0,0,0,0.04);
            overflow: hidden;
            border: 1px solid #f1f5f9;
        }
        .header {
            background: linear-gradient(135deg, #1e293b 0%, #334155 100%);
            padding: 30px 20px;
            text-align: center;
            color: white;
        }
        .header .logo {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        .header p {
            margin: 0;
            opacity: 0.8;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .content {
            padding: 30px 25px;
            text-align: center;
        }
        .photo-box {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            margin: -90px auto 20px;
            border: 5px solid white;
            background: #e2e8f0;
            box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .photo-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .photo-box i {
            font-size: 3rem;
            color: #94a3b8;
        }
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 100px;
            font-weight: 700;
            font-size: 0.8rem;
            text-transform: uppercase;
            margin-bottom: 25px;
        }
        .info-grid {
            text-align: left;
            display: grid;
            gap: 15px;
        }
        .info-item {
            padding-bottom: 12px;
            border-bottom: 1px solid #f1f5f9;
        }
        .info-item .label {
            font-size: 0.75rem;
            color: #64748b;
            text-transform: uppercase;
            font-weight: 600;
            margin-bottom: 4px;
            display: block;
        }
        .info-item .val {
            font-weight: 700;
            font-size: 1rem;
            color: var(--text);
        }
        .error-state {
            padding: 50px 20px;
            text-align: center;
        }
        .error-state i {
            font-size: 4rem;
            color: #ef4444;
            margin-bottom: 20px;
        }
    </style>
    <?php include '../includes/favicons.php'; ?>
</head>
<body>
    <div class="verify-card">
        <?php if ($student): 
            $status = $student['status'];
            $color = $statusColors[$status] ?? '#64748b';
            $photo = $student['data']['profile_photo'] ?? $student['data']['profilePic'] ?? null;
        ?>
            <div class="header">
                <div class="logo">
                    <?php if ($logoPath && file_exists($logoPath)): ?>
                        <img src="<?= $logoPath ?>" alt="Logo" style="max-height: 40px; width: auto;">
                    <?php else: ?>
                        <i class="fas fa-graduation-cap"></i>
                    <?php endif; ?>
                    <?= htmlspecialchars($institutionName) ?>
                </div>
                <p>Credential Verification</p>
            </div>
            <div class="content">
                <div class="photo-box">
                    <?php if ($photo && $status === 'approved'): ?>
                        <img src="uploads/<?php echo htmlspecialchars(basename($photo)); ?>" alt="Student">
                    <?php else: ?>
                        <i class="fas fa-user-circle"></i>
                    <?php endif; ?>
                </div>

                <div class="status-badge" style="background: <?php echo $color; ?>20; color: <?php echo $color; ?>;">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars(ucfirst($status)); ?> Application
                </div>

                <div class="info-grid">
                    <?php if ($status === 'approved'): ?>
                        <div class="info-item">
                            <span class="label">Full Name</span>
                            <span class="val"><?php echo htmlspecialchars($student['data']['full_name'] ?? $student['data']['fullName'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="label">Reference ID</span>
                            <span class="val" style="font-family: monospace; color: var(--primary);"><?php echo htmlspecialchars($student['reference_id']); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="label">Academic Session</span>
                            <span class="val"><?php echo htmlspecialchars($student['session_name']); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="label">Course / Technology</span>
                            <span class="val"><?php echo htmlspecialchars($student['data']['technology'] ?? $student['data']['courseOfInterest'] ?? 'N/A'); ?></span>
                        </div>
                    <?php else: ?>
                        <div class="info-item" style="text-align: center; border-bottom: none;">
                            <p style="color: #64748b; font-size: 0.9rem;">Details are only visible for approved applications. Please contact the administration for more information.</p>
                            <span class="label">Reference ID</span>
                            <span class="val" style="font-family: monospace;"><?php echo htmlspecialchars($student['reference_id']); ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="info-item">
                        <span class="label">Verification Link</span>
                        <span class="val" style="font-size: 0.75rem; color: #10b981;">Authentic & Verified System Record</span>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="error-state">
                <i class="fas fa-exclamation-triangle"></i>
                <h2>Invalid Record</h2>
                <p>The provided reference ID was not found in our secure system. This record may be invalid or expired.</p>
                <a href="index.php" style="color: var(--primary); text-decoration: none; font-weight: 600;">Back to Portal</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
