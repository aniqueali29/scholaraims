<?php
/**
 * ScholarAIMS - Print Salary Slip Presentation Layout Shell
 * Extracted View Partial (Step 73)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Salary Receipt - <?php echo htmlspecialchars((string)($pay['staff_name'] ?? '')); ?></title>
    <base href="<?php echo htmlspecialchars($portalBaseUrl ?? (getAppBaseUrl() . 'student_management/')); ?>">
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <style nonce="<?= CSP_NONCE ?>">
        body { font-family: 'Inter', sans-serif; background: #f8fafc; padding: 40px; }
        .receipt-card { background: white; max-width: 800px; margin: auto; padding: 40px; border-radius: 20px; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); border: 1px solid #e2e8f0; position: relative; overflow: hidden; }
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
            .receipt-card { box-shadow: none; border: none; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>

<div class="receipt-card">
    <div class="watermark"><?php echo htmlspecialchars($status_text); ?></div>
    
    <div class="header">
        <div>
            <?php
            $rawLogo = (string)($pay['logo_path'] ?? '');
            $logoUrl = '';
            $logoName = basename(str_replace('\\', '/', $rawLogo));
            if ($logoName !== '' && preg_match('/\.(png|jpe?g|gif|webp|svg)$/i', $logoName)) {
                $candidate = realpath(__DIR__ . '/../../../uploads/institutions/' . $logoName);
                $logoRoot = realpath(__DIR__ . '/../../../uploads/institutions');
                if ($candidate && $logoRoot && strpos($candidate, $logoRoot . DIRECTORY_SEPARATOR) === 0) {
                    $logoUrl = rtrim($appRootUrl ?? getAppBaseUrl(), '/') . '/uploads/institutions/' . rawurlencode($logoName);
                }
            }
            if (!empty($logoUrl)): ?>
                <img src="<?php echo htmlspecialchars($logoUrl); ?>" class="logo mb-2" alt="Logo">
            <?php endif; ?>
            <h4 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($pay['institution_name']); ?></h4>
            <p class="text-muted small mb-0"><?php echo htmlspecialchars($pay['address']); ?> | <?php echo htmlspecialchars($pay['inst_phone']); ?></p>
        </div>
        <div class="text-end">
            <span class="badge bg-primary fs-6 px-3 py-2 rounded-pill mb-2">SALARY SLIP</span>
            <p class="text-muted small mb-0">Date: <?php echo date('d M, Y', strtotime($pay['created_at'])); ?></p>
            <p class="text-muted small mb-0">Receipt #: PAY-<?php echo str_pad($pay['id'], 5, '0', STR_PAD_LEFT); ?></p>
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-6">
            <span class="detail-label d-block">Employee Details</span>
            <h5 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($pay['staff_name']); ?></h5>
            <p class="text-muted small mb-0"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $pay['staff_role']))); ?></p>
            <p class="text-muted small mb-0"><?php echo htmlspecialchars($pay['staff_email']); ?></p>
        </div>
        <div class="col-6 text-end">
            <span class="detail-label d-block">Pay Period</span>
            <h5 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars(trim(($pay['payroll_month'] ?? '') . ' ' . ($pay['payroll_year'] ?? '')) ?: date('F Y', strtotime($pay['run_date'] ?? $pay['created_at']))); ?></h5>
            <span class="badge <?php echo in_array($pay['status'] ?? '', ['finalized', 'disbursed', 'paid'], true) ? 'bg-success' : 'bg-warning'; ?> text-uppercase">
                <?php echo htmlspecialchars($pay['status']); ?>
            </span>
        </div>
    </div>

    <div class="section-title text-muted fw-bold text-uppercase mb-2">Salary Breakdown</div>
    
    <div class="detail-row">
        <span class="detail-label">Basic Salary</span>
        <span class="detail-value">PKR <?php echo number_format($pay['basic_salary'] ?? $pay['base_salary'] ?? 0, 2); ?></span>
    </div>
    <div class="detail-row">
        <span class="detail-label">Allowances (+)</span>
        <span class="detail-value text-success">+ PKR <?php echo number_format($pay['allowances'] ?? 0, 2); ?></span>
    </div>
    <div class="detail-row">
        <span class="detail-label">Deductions (-)</span>
        <span class="detail-value text-danger">- PKR <?php echo number_format($pay['deductions'] ?? 0, 2); ?></span>
    </div>

    <div class="net-amount">
        <span class="net-label text-white-50 text-uppercase d-block small fw-bold mb-1">Net Salary Paid</span>
        <h2 class="fw-bold mb-0">PKR <?php echo number_format($pay['net_salary'], 2); ?></h2>
    </div>

    <div class="d-flex justify-content-between align-items-end mt-5 pt-4">
        <div class="signature-box text-center">
            <div class="border-bottom mb-2 pb-4"></div>
            <span class="detail-label">Employee Signature</span>
        </div>
        <div class="no-print">
            <button type="button" id="btnPrintSalarySlip" class="btn btn-dark btn-lg px-4 rounded-pill">
                <i class="fas fa-print me-2"></i> Print Slip
            </button>
        </div>
        <div class="signature-box text-center">
            <div class="border-bottom mb-2 pb-4"></div>
            <span class="detail-label">Authorized Signature</span>
        </div>
    </div>
</div>

<script nonce="<?= defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
document.getElementById('btnPrintSalarySlip')?.addEventListener('click', () => window.print());
</script>

</body>
</html>
