<?php
include('../connection/db_config.php');
include('../includes/session_config.php');
require_once('../includes/app_context.php');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Unauthorized');
}
if (!checkPermission('staff_management')) {
    http_response_code(403);
    exit('Access denied');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
    http_response_code(403);
    exit('Invalid request token');
}

$id = intval($_POST['id'] ?? 0);
$institution_id = $_SESSION['institution_id'] ?? 1; // Fallback or fetch from session

$stmt = $conn->prepare("SELECT p.*, u.name as staff_name, u.role as staff_role, u.email as staff_email, i.institution_name, i.logo_path, i.address, i.phone as inst_phone
                        FROM staff_payroll p 
                        JOIN users u ON p.user_id = u.id 
                        JOIN institutions i ON p.institution_id = i.id
                        WHERE p.id = ? AND p.institution_id = ?");
$stmt->bind_param("ii", $id, $institution_id);
$stmt->execute();
$pay = $stmt->get_result()->fetch_assoc();

if (!$pay) die("Record not found");

$status_text = strtoupper($pay['status']);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Salary Receipt - <?php echo htmlspecialchars((string)($pay['staff_name'] ?? '')); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style nonce="<?= CSP_NONCE ?>">
        body { font-family: 'Inter', sans-serif; background: #f8fafc; padding: 40px; }
        .receipt-card { background: white; max-width: 800px; margin: auto; padding: 40px; border-radius: 20px; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); border: 1px solid #e2e8f0; }
        .header { border-bottom: 2px solid #f1f5f9; padding-bottom: 20px; margin-bottom: 30px; display: flex; justify-content: space-between; align-items: start; }
        .logo { height: 60px; object-fit: contain; }
        .watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-45deg); font-size: 8rem; font-weight: 900; color: rgba(0,0,0,0.03); pointer-events: none; text-transform: uppercase; }
        .detail-row { display: flex; justify-content: space-between; padding: 12px 0; border-bottom: 1px solid #f1f5f9; }
        .detail-label { color: #64748b; font-weight: 600; text-transform: uppercase; font-size: 0.75rem; }
        .detail-value { color: #1e293b; font-weight: 700; }
        .net-amount { background: #4B49AC; color: white; padding: 20px; border-radius: 12px; margin-top: 30px; text-align: center; }
        .section-title { font-size: 0.8rem; letter-spacing: 1px; }
        .net-label { letter-spacing: 2px; }
        .signature-box { width: 200px; }
        @media print {
            body { background: white; padding: 0; }
            .receipt-card { box-shadow: none; border: none; width: 100%; max-width: 100%; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="receipt-card position-relative">
        <div class="watermark"><?php echo $status_text; ?></div>
        
        <div class="header">
            <div>
                <h2 class="fw-bold mb-0 text-primary">SALARY RECEIPT</h2>
                <div class="text-muted small mt-1">Ref No: #PAY-<?php echo str_pad((string)($pay['id'] ?? '0'), 5, '0', STR_PAD_LEFT); ?></div>
            </div>
            <div class="text-end">
                <?php if($pay['logo_path']): ?>
                    <img src="../<?php echo htmlspecialchars((string)$pay['logo_path'], ENT_QUOTES, 'UTF-8'); ?>" class="logo">
                <?php else: ?>
                    <div class="fw-bold h4 text-dark"><?php echo htmlspecialchars((string)($pay['institution_name'] ?? '')); ?></div>
                <?php endif; ?>
                <div class="small text-muted mt-2"><?php echo htmlspecialchars((string)($pay['address'] ?? '')); ?></div>
            </div>
        </div>

        <div class="row g-4 mb-5">
            <div class="col-6">
                <div class="detail-label">Staff Member</div>
                <div class="h5 fw-bold mb-0"><?php echo htmlspecialchars((string)($pay['staff_name'] ?? '')); ?></div>
                <div class="text-muted small"><?php echo ucfirst((string)($pay['staff_role'] ?? '')); ?></div>
                <div class="text-muted small"><?php echo htmlspecialchars((string)($pay['staff_email'] ?? '')); ?></div>
            </div>
            <div class="col-6 text-end">
                <div class="detail-label">Payment Date</div>
                <div class="h6 fw-bold mb-0"><?php echo date('F d, Y', strtotime($pay['payment_date'])); ?></div>
                <div class="mt-2 text-muted small">Period: <strong><?php echo date('F Y', mktime(0,0,0,$pay['month'],1, $pay['year'])); ?></strong></div>
            </div>
        </div>

        <div class="section-title fw-bold text-secondary text-uppercase mb-3">Earnings Breakdown</div>
        
        <div class="detail-row">
            <span class="detail-label">Base Salary</span>
            <span class="detail-value"><?php echo number_format($pay['base_salary'], 2); ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Allowances</span>
            <span class="detail-value">+ <?php echo number_format($pay['allowances'], 2); ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Deductions</span>
            <span class="detail-value text-danger">- <?php echo number_format($pay['deductions'], 2); ?></span>
        </div>

        <div class="net-amount">
            <div class="small text-uppercase opacity-75 fw-bold net-label">Net Salary Paid</div>
            <div class="h2 fw-bold mb-0"><?php echo number_format($pay['net_salary'], 2); ?> PKR</div>
        </div>

        <div class="mt-4 p-3 bg-light rounded-3 small text-muted">
            <strong>Remarks:</strong> <?php echo htmlspecialchars((string)($pay['remarks'] ?? 'Monthly salary disbursement.')); ?>
        </div>

        <div class="mt-5 d-flex justify-content-between align-items-end">
            <div class="text-center signature-box">
                <div class="border-top pt-2 small fw-bold">Receiver Signature</div>
            </div>
            <div class="text-center signature-box">
                <div class="border-top pt-2 small fw-bold">Authorized Officer</div>
            </div>
        </div>

        <div class="mt-5 text-center small text-muted border-top pt-4">
            Computer generated salary receipt. Verified by ScholarAims ERP.
        </div>
    </div>

    <div class="text-center mt-4 no-print">
        <button class="btn btn-primary rounded-pill px-4 shadow" id="btnPrintSalary">
            <i class="fas fa-print me-2"></i>Print Receipt
        </button>
        <button class="btn btn-light rounded-pill px-4 shadow ms-2" id="btnCloseSalary">
            Close
        </button>
    </div>
    <script nonce="<?= CSP_NONCE ?>">
        document.getElementById('btnPrintSalary')?.addEventListener('click', () => window.print());
        document.getElementById('btnCloseSalary')?.addEventListener('click', () => window.close());
    </script>
</body>
</html>
