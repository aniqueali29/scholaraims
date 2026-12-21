<?php
include('../connection/db_config.php');
require_once('../includes/session_config.php');

$token = $_GET['token'] ?? '';
$error = '';
$student = null;
$institution = null;

if (empty($token)) {
    $error = "No verification token provided.";
} else {
    try {
        $data = json_decode(base64_decode($token), true);
        if (!is_array($data) || !is_string($data['hash'] ?? null)
            || !filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            throw new Exception("Invalid or malformed verification token.");
        }

        $student_id = intval($data['id']);
        if (!defined('APP_ENCRYPTION_KEY') || APP_ENCRYPTION_KEY === '') {
            throw new Exception("Verification is temporarily unavailable.");
        }
        $secret = hash_hmac('sha256', 'student_verify_salt', APP_ENCRYPTION_KEY);

        // Fetch student and their institution
        $sql = "SELECT s.*, i.institution_name, i.logo_url, d.name as dept_name, t.name as tech_name 
                FROM students s
                JOIN institutions i ON s.institution_id = i.id
                LEFT JOIN departments d ON s.department_id = d.id AND d.institution_id = s.institution_id
                LEFT JOIN (technologies t JOIN departments td ON td.id = t.dept_id)
                    ON s.technology_id = t.id AND td.institution_id = s.institution_id
                WHERE s.id = ?";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();

        if (!$student) {
            throw new Exception("Student record not found.");
        }

        // Verify Hash Integrity
        $expected_hash = hash_hmac('sha256', $student['id'] . '|' . $student['roll_no'], $secret);
        if (!hash_equals($expected_hash, $data['hash'])) {
            throw new Exception("Security verification failed. This ID card might be counterfeit.");
        }

    } catch (Exception $e) {
        $error = $e->getMessage();
        $student = null;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Identity Verification | ScholarAims</title>
    <link href="../student_management/assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../student_management/assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="../student_management/assets/css/app_shell.css">
    <style>
        body { font-family: 'Outfit', sans-serif; background: #f4f7fa; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .verify-card { 
            background: #fff; border-radius: 24px; border: none; overflow: hidden;
            width: 100%; max-width: 450px; 
            box-shadow: 0 20px 60px rgba(0,0,0,0.1); 
            text-align: center; position: relative;
        }
        .header-bg { height: 120px; background: linear-gradient(135deg, #1e3a8a, #3b82f6); position: relative; }
        .avatar-wrap { 
            width: 130px; height: 130px; border-radius: 50%; border: 6px solid #fff;
            background: #f8fafc; overflow: hidden; margin: -65px auto 15px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05); position: relative; z-index: 2;
        }
        .avatar-wrap img { width: 100%; height: 100%; object-fit: cover; }
        
        .status-badge { 
            display: inline-flex; align-items: center; gap: 6px; 
            padding: 8px 16px; border-radius: 50px; font-weight: 800; font-size: 0.85rem; 
            margin-bottom: 24px; text-transform: uppercase;
        }
        .status-active { background: #dcfce7; color: #166534; }
        .status-suspended { background: #fee2e2; color: #991b1b; }
        
        .verify-name { font-size: 1.5rem; font-weight: 800; color: #1e293b; margin-bottom: 4px; }
        .verify-inst { font-size: 0.88rem; font-weight: 600; color: #3b82f6; margin-bottom: 24px; }
        
        .info-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; padding: 0 30px; text-align: left; margin-bottom: 30px; }
        .info-item label { display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 4px; }
        .info-item div { font-size: 0.95rem; font-weight: 600; color: #334155; }
        
        .verify-footer { padding: 25px; background: #fafafa; border-top: 1px solid #f1f5f9; font-size: 0.8rem; color: #94a3b8; }
        .success-icon { font-size: 2.5rem; color: #10b981; margin-bottom: 10px; }
        .error-icon { font-size: 2.5rem; color: #ef4444; margin-bottom: 10px; }
    </style>
</head>
<body>

<div class="verify-card">
    <div class="header-bg"></div>
    
    <div class="card-content py-4">
        <?php if ($student): ?>
            <!-- PHOTO -->
            <div class="avatar-wrap">
                <?php 
                $photo_path = !empty($student['student_image']) ? './uploads/' . $student['student_image'] : '../assets/images/user-placeholder.png';
                ?>
                <img src="<?= $photo_path ?>" alt="Student Photo">
            </div>

            <h2 class="verify-name"><?= htmlspecialchars($student['name']) ?></h2>
            <div class="verify-inst"><?= htmlspecialchars($student['institution_name']) ?></div>

            <!-- STATUS -->
            <?php if ($student['status'] === 'active'): ?>
                <div class="status-badge status-active">
                    <i class="fas fa-check-circle"></i> Verified Identity
                </div>
            <?php else: ?>
                <div class="status-badge status-suspended">
                    <i class="fas fa-times-circle"></i> Account Suspended
                </div>
            <?php endif; ?>

            <!-- DETAILS -->
            <div class="info-grid">
                <div class="info-item">
                    <label>Roll Number</label>
                    <div><?= htmlspecialchars($student['roll_no']) ?></div>
                </div>
                <div class="info-item">
                    <label>Join Year</label>
                    <?php $joined = (string)($student['enrollment_date'] ?? ''); ?>
                    <div><?= preg_match('/^[1-9][0-9]{3}-/', $joined) ? substr($joined, 0, 4) : 'N/A' ?></div>
                </div>
                <div class="info-item">
                    <label>Program Group</label>
                    <div><?= htmlspecialchars($student['dept_name'] ?? 'N/A') ?></div>
                </div>
                <div class="info-item">
                    <label>Technology</label>
                    <div><?= htmlspecialchars($student['tech_name'] ?? 'N/A') ?></div>
                </div>
            </div>

            <div class="verify-footer">
                <i class="fas fa-shield-alt me-1 text-primary"></i> 
                Digital Record Verified on <?= date('d M, Y') ?>
            </div>

        <?php else: ?>
            <div class="p-5">
                <i class="fas fa-exclamation-triangle error-icon mb-3"></i>
                <h3 class="fw-bold text-danger">Verification Failed</h3>
                <p class="text-muted small"><?= $error ?></p>
                <a href="../" class="btn btn-outline-primary btn-sm mt-3 rounded-pill px-4">Back to Home</a>
            </div>
        <?php endif; ?>
    </div>
</div>

</body>
</html>
