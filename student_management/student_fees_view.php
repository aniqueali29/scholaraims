<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// 1. Authorization
if (!isset($_SESSION['user_id'])) {
    die("Access Denied");
}

$institution = checkInstitutionApproval($conn)['institution'];
$institution_id = $institution['id'];

require_once('../includes/student_security_helpers.php');

// 2. Identify Student
$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// Fetch Class Name for Breadcrumb
$bread_stmt = $conn->prepare("SELECT class_name FROM students WHERE id = ?");
$bread_stmt->bind_param("i", $student_id);
$bread_stmt->execute();
$student_data = $bread_stmt->get_result()->fetch_assoc();
$class_name = $student_data['class_name'] ?? 'Class';
$bread_stmt->close();

// 3. Fetch Invoices
$invoices = [];
$stmt = $conn->prepare("SELECT * FROM fee_invoices WHERE student_id = ? AND institution_id = ? ORDER BY created_at DESC");
$stmt->bind_param("ii", $student_id, $institution_id);
$stmt->execute();
$result = $stmt->get_result();
$seen_vouchers = [];
while ($row = $result->fetch_assoc()) {
    // FIX #25: Use guaranteed unique ID for deduplication to prevent collisions
    $key = 'INV_' . $row['id'];
    
    if (in_array($key, $seen_vouchers)) {
        continue;
    }
    $seen_vouchers[] = $key;
    $invoices[] = $row;
}
?>

<style>
    /* Shared Styles Matching Quizzes Module */
    .glass-panel {
        background: #fff;
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }
    .info-box {
        background-color: #f8f9fa;
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        padding: 20px;
        margin-bottom: 20px;
    }
    .table-custom th {
        font-weight: 600;
        color: #6b7280;
        box-shadow: inset 0 -1px 0 0 #e2d9d9;
        border-bottom: none !important;
        padding: 15px;
        text-transform: capitalize;
        font-size: 0.9rem;
    }
    .table-custom td {
        vertical-align: middle;
        padding: 15px;
        color: #333;
        font-size: 0.95rem;
    }
    .icon-circle { width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
</style>

<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Fees
        </div>
    </div>
</div>

<!-- Info Box -->
<div class="info-box">
     <h6 class="fw-bold mb-3"><i class="fas fa-exclamation-circle me-2 text-secondary"></i>Payment Information</h6>
     <ul class="text-muted small mb-0 ps-3">
         <li class="mb-1">Fees are due by the 10th of every month (unless specified otherwise)</li>
         <li class="mb-1">Keep your payment receipts for future reference</li>
         <li>Late fees may apply after the due date</li>
     </ul>
</div>

<!-- Fee Table -->
<div class="glass-panel p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-custom mb-0">
            <thead>
                <tr>
                    <th>Ref ID</th>
                    <th>Title</th>
                    <th>Due Date</th>
                    <th>Amount</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Payment Mode</th>
                    <th class="text-center">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($invoices)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-5">
                            <h5 class="text-muted mb-2">No fee records found</h5>
                            <p class="text-muted small">You are all caught up!</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php 
                    foreach ($invoices as $inv): 
                        // Deduplication already handled in fetch loop
                        
                        $consumer_number = $inv['consumer_number'];
                    ?>
                    <tr>
                        <td>
                            <span class="text-muted small">#<?php echo $inv['id']; ?></span>
                        </td>
                        <td>
                            <span class="fw-bold text-dark"><?php echo htmlspecialchars($inv['title']); ?></span>
                        </td>
                        <td>
                            <span class="text-muted small"><?php echo date('M d, Y', strtotime($inv['due_date'])); ?></span>
                        </td>
                        <td>
                            <div class="fw-bold text-dark"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($inv['total_amount']); ?></div>
                            <?php if($inv['paid_amount'] > 0): ?>
                                <div class="small text-success">Paid: <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($inv['paid_amount']); ?></div>
                            <?php endif; ?>
                        </td>

                        <td class="text-center">
                            <span class="badge <?php echo $inv['status'] == 'paid' ? 'bg-success' : ($inv['status'] == 'partial' ? 'bg-warning' : 'bg-danger'); ?> bg-opacity-10 text-<?php echo $inv['status'] == 'paid' ? 'success' : ($inv['status'] == 'partial' ? 'warning' : 'danger'); ?> px-3 py-2 rounded-pill">
                                <?php echo ucfirst($inv['status']); ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <?php if ($inv['status'] !== 'paid'): ?>
                                <div class="small text-muted"><i class="fas fa-building me-1"></i> Cash / Bank</div>
                            <?php else: ?>
                                <span class="small text-success"><i class="fas fa-check me-1"></i> Cleared</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                             <?php if ($inv['status'] !== 'paid'): ?>
                                <a href="print_challan.php?token=<?php echo $inv['token']; ?>" target="_blank" class="btn btn-primary btn-sm rounded-pill px-3 shadow-sm ms-1">
                                    <i class="fas fa-print me-1"></i> Print Challan
                                </a>
                             <?php else: ?>
                                <button class="btn btn-light btn-sm rounded-pill border px-3 text-muted" disabled>Paid</button>
                             <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
