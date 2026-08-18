<?php
/**
 * ScholarAIMS - Registration Portal Index Presentation Layout Shell
 * Extracted View Partial (Step 69)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($institutionName); ?> - Registration</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <?php include __DIR__ . '/../../includes/favicons.php'; ?>
    <style>
        body { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background-color: #f8fafc; 
            margin: 0; 
        }
        .closed-wrapper {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100vh;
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
        .closed-container h1 { 
            font-size: 1.5rem; 
            color: #1e293b; 
            margin-top: 0; 
            margin-bottom: 16px;
            font-weight: 600;
        }
        .closed-container p { 
            color: #64748b; 
            font-size: 0.95rem; 
            line-height: 1.6; 
            margin-bottom: 30px; 
        }
        .btn-support { 
            display: inline-block; 
            background: #0f172a; 
            color: white; 
            text-decoration: none; 
            padding: 12px 24px; 
            border-radius: 8px; 
            font-weight: 500; 
            font-size: 0.9rem; 
            transition: all 0.2s; 
        }
        .btn-support:hover { 
            background: #1e293b; 
            color: white; 
        }
    </style>
</head>
<body>

<?php if (!$isRegActive): ?>
    <div class="closed-wrapper">
        <div class="closed-container">
            <div class="icon-box">
                <i class="fa-solid fa-lock"></i>
            </div>
            <h1>Registration Closed</h1>
            <p>Online registration for <strong><?php echo htmlspecialchars($institutionName); ?></strong> is currently disabled. Please contact the administration for assistance.</p>
            <?php if ($supportLink !== '#'): ?>
                <a href="<?php echo htmlspecialchars($supportLink); ?>" class="btn-support" target="_blank" rel="noopener noreferrer">
                    <i class="fa-solid fa-headset me-2"></i> Contact Support
                </a>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <!-- Active Online Registration Form Portal -->
    <div class="registration-portal-wrapper py-5">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-10">
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                        <div class="card-header bg-primary text-white p-4 text-center">
                            <?php if ($logoPath): ?>
                                <img src="<?php echo htmlspecialchars($logoPath); ?>" alt="Logo" class="mb-3" style="max-height: 60px;">
                            <?php endif; ?>
                            <h3 class="fw-bold mb-1"><?php echo htmlspecialchars($institutionName); ?></h3>
                            <p class="mb-0 text-white-50">Online Admission & Student Registration Portal</p>
                        </div>
                        <div class="card-body p-4 p-md-5">
                            <form id="regForm" method="POST" action="../api/register.php" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                                <div id="formFieldsContainer">
                                    <!-- Dynamic Registration Builder Fields Loaded via JS -->
                                </div>
                                <div class="mt-4 text-end">
                                    <button type="submit" class="btn btn-primary btn-lg rounded-pill px-5">Submit Registration</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<script src="js/script.js"></script>
</body>
</html>
