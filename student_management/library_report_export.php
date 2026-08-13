<?php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || ($_SESSION['role'] !== 'Admin' && !checkPermission('library'))) {
    http_response_code(403);
    exit("Access Denied.");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Method not allowed.");
}

if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    exit("Invalid security token.");
}

$today = date('Y-m-d');

// --- DATA GATHERING ---

// 1. KPI Summary
$kpi = [
    'total_books' => 0,
    'active_loans' => 0,
    'overdue_books' => 0,
    'total_fines' => 0.00
];

$q1 = $conn->query("SELECT SUM(total_qty) as t FROM library_books WHERE institution_id = $inst_id");
if ($q1 && $r = $q1->fetch_assoc()) $kpi['total_books'] = intval($r['t']);

$q2 = $conn->query("SELECT COUNT(*) as c FROM library_transactions WHERE institution_id = $inst_id AND status = 'issued'");
if ($q2 && $r = $q2->fetch_assoc()) $kpi['active_loans'] = intval($r['c']);

$q3 = $conn->query("SELECT COUNT(*) as c FROM library_transactions WHERE institution_id = $inst_id AND status = 'issued' AND due_date < '$today'");
if ($q3 && $r = $q3->fetch_assoc()) $kpi['overdue_books'] = intval($r['c']);

$q4 = $conn->query("SELECT SUM(fine_amount + lost_penalty_fee) as f FROM library_transactions WHERE institution_id = $inst_id");
if ($q4 && $r = $q4->fetch_assoc()) $kpi['total_fines'] = floatval($r['f']);

// 2. Overdue Books List
$overdue_list = [];
$q_overdue = $conn->query("
    SELECT t.id, b.title, t.due_date, t.borrower_type, 
           COALESCE(s.name, u.name) as borrower_name
    FROM library_transactions t
    JOIN library_books b ON t.book_id = b.id
    LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
    LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
    WHERE t.institution_id = $inst_id AND t.status = 'issued' AND t.due_date < '$today'
    ORDER BY t.due_date ASC
");
if ($q_overdue) {
    while ($r = $q_overdue->fetch_assoc()) $overdue_list[] = $r;
}

// 3. Top Books
$top_books = [];
$q_top = $conn->query("
    SELECT b.title, COUNT(t.id) as borrows 
    FROM library_transactions t 
    JOIN library_books b ON t.book_id = b.id 
    WHERE t.institution_id = $inst_id 
    GROUP BY t.book_id 
    ORDER BY borrows DESC 
    LIMIT 10
");
if ($q_top) {
    while ($r = $q_top->fetch_assoc()) $top_books[] = $r;
}
// 4. Current Active Loans (Not Overdue)
$active_list = [];
$q_active = $conn->query("
    SELECT t.id, b.title, t.issue_date, t.due_date, t.borrower_type, 
           COALESCE(s.name, u.name) as borrower_name
    FROM library_transactions t
    JOIN library_books b ON t.book_id = b.id
    LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
    LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
    WHERE t.institution_id = $inst_id AND t.status = 'issued' AND t.due_date >= '$today'
    ORDER BY t.due_date ASC
");
if ($q_active) {
    while ($r = $q_active->fetch_assoc()) $active_list[] = $r;
}

// 5. Recent Transactions
$recent_tx = [];
$q_recent = $conn->query("
    SELECT t.id, b.title, t.issue_date, t.return_date, t.status, t.borrower_type, 
           COALESCE(s.name, u.name) as borrower_name
    FROM library_transactions t
    JOIN library_books b ON t.book_id = b.id
    LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
    LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
    WHERE t.institution_id = $inst_id
    ORDER BY t.id DESC 
    LIMIT 10
");
if ($q_recent) {
    while ($r = $q_recent->fetch_assoc()) $recent_tx[] = $r;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Library Analytical Report - <?php echo htmlspecialchars($institution['institution_name'] ?? ''); ?></title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <style nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
        body { font-family: 'Inter', sans-serif; color: #1e293b; background: #fff; margin: 0; padding: 40px; font-size: 14px; }
        .header { text-align: center; margin-bottom: 40px; border-bottom: 2px solid #e2e8f0; padding-bottom: 20px; }
        .header h1 { font-size: 24px; font-weight: 800; margin: 0 0 5px 0; color: #0f172a; }
        .header p { margin: 0; color: #64748b; font-size: 14px; }
        .report-meta { display: flex; justify-content: space-between; margin-bottom: 30px; font-size: 13px; color: #475569; }
        
        .kpi-grid { display: flex; gap: 20px; margin-bottom: 40px; }
        .kpi-box { flex: 1; border: 1px solid #cbd5e1; border-radius: 8px; padding: 15px; text-align: center; }
        .kpi-box h6 { margin: 0 0 10px 0; font-size: 11px; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px; }
        .kpi-box h2 { margin: 0; font-size: 24px; font-weight: 800; color: #0f172a; }
        
        .section-title { font-size: 16px; font-weight: 700; color: #1e293b; margin-top: 0; margin-bottom: 15px; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; page-break-after: avoid; }
        
        table { width: 100%; border-collapse: collapse; margin-bottom: 40px; page-break-inside: auto; }
        tr { page-break-inside: avoid; page-break-after: auto; }
        th, td { border: 1px solid #cbd5e1; padding: 10px 12px; text-align: left; }
        th { background-color: #f8fafc; font-weight: 600; font-size: 12px; color: #475569; text-transform: uppercase; }
        td { font-size: 13px; }
        
        .badge { padding: 2px 6px; border-radius: 4px; font-size: 11px; font-weight: 600; }
        .badge-danger { background-color: #fee2e2; color: #ef4444; }
        .badge-success { background-color: #dcfce7; color: #10b981; }
        .badge-warning { background-color: #fef9c3; color: #eab308; }
        
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
            .kpi-box { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .badge { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 20px;">
        <button id="btnPrintReport" style="padding: 8px 16px; background: #4f46e5; color: white; border: none; border-radius: 6px; cursor: pointer; font-family: inherit; font-weight: 600;">Print Report</button>
        <button id="btnCloseReport" style="padding: 8px 16px; background: #e2e8f0; color: #334155; border: none; border-radius: 6px; cursor: pointer; font-family: inherit; font-weight: 600; margin-left: 10px;">Close</button>
    </div>

    <div class="header">
        <?php 
            // Use small logo if available, fall back to full logo
            $logo_field = !empty($institution['logo_small_path']) ? $institution['logo_small_path'] 
                        : (!empty($institution['logo_path']) ? $institution['logo_path'] : null);
            $logo_src   = $logo_field ? '../' . $logo_field : null;
        ?>
        <?php if ($logo_src): ?>
            <img src="<?php echo htmlspecialchars($logo_src); ?>" alt="Logo" id="instLogoImg"
                 style="height: 55px; margin-bottom: 12px; object-fit: contain;">
        <?php endif; ?>
        <h1><?php echo htmlspecialchars($institution['institution_name'] ?? 'ScholarAims Library'); ?></h1>
        <p>Comprehensive Library Analytical Report</p>
    </div>

    <div class="report-meta">
        <div><strong>Generated By:</strong> <?php echo htmlspecialchars($_SESSION['name'] ?? 'Admin'); ?></div>
        <div><strong>Date:</strong> <?php echo date('F j, Y, g:i a'); ?></div>
    </div>

    <div class="kpi-grid">
        <div class="kpi-box">
            <h6>Total Books</h6>
            <h2><?php echo number_format($kpi['total_books']); ?></h2>
        </div>
        <div class="kpi-box">
            <h6>Active Loans</h6>
            <h2><?php echo number_format($kpi['active_loans']); ?></h2>
        </div>
        <div class="kpi-box" style="<?php echo $kpi['overdue_books'] > 0 ? 'border-color: #ef4444;' : ''; ?>">
            <h6 style="<?php echo $kpi['overdue_books'] > 0 ? 'color: #ef4444;' : ''; ?>">Overdue Books</h6>
            <h2 style="<?php echo $kpi['overdue_books'] > 0 ? 'color: #ef4444;' : ''; ?>"><?php echo number_format($kpi['overdue_books']); ?></h2>
        </div>
        <div class="kpi-box">
            <h6>Fines Collected</h6>
            <h2>PKR <?php echo number_format($kpi['total_fines'], 2); ?></h2>
        </div>
    </div>

    <h3 class="section-title">Action Required: Overdue Books</h3>
    <?php if (empty($overdue_list)): ?>
        <p style="color: #10b981; font-weight: 500; margin-bottom: 40px;">✓ All clear. No overdue books currently.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Borrower Name</th>
                    <th>Type</th>
                    <th>Book Title</th>
                    <th>Due Date</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($overdue_list as $ob): 
                    $days = (strtotime($today) - strtotime($ob['due_date'])) / 86400;
                ?>
                <tr>
                    <td style="font-weight: 500;"><?php echo htmlspecialchars($ob['borrower_name']); ?></td>
                    <td style="text-transform: capitalize;"><?php echo htmlspecialchars($ob['borrower_type']); ?></td>
                    <td><?php echo htmlspecialchars($ob['title']); ?></td>
                    <td><?php echo date('M j, Y', strtotime($ob['due_date'])); ?></td>
                    <td><span class="badge badge-danger"><?php echo $days; ?> Days Late</span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h3 class="section-title">Current Active Loans (In Good Standing)</h3>
    <?php if (empty($active_list)): ?>
        <p style="color: #64748b; margin-bottom: 40px;">No books are currently checked out.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Borrower Name</th>
                    <th>Type</th>
                    <th>Book Title</th>
                    <th>Issue Date</th>
                    <th>Due Date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($active_list as $al): ?>
                <tr>
                    <td style="font-weight: 500;"><?php echo htmlspecialchars($al['borrower_name']); ?></td>
                    <td style="text-transform: capitalize;"><?php echo htmlspecialchars($al['borrower_type']); ?></td>
                    <td><?php echo htmlspecialchars($al['title']); ?></td>
                    <td><?php echo date('M j, Y', strtotime($al['issue_date'])); ?></td>
                    <td><?php echo date('M j, Y', strtotime($al['due_date'])); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h3 class="section-title">Recent Transactions</h3>
    <?php if (empty($recent_tx)): ?>
        <p style="color: #64748b; margin-bottom: 40px;">No recent transactions.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Borrower Name</th>
                    <th>Book Title</th>
                    <th>Issue Date</th>
                    <th>Return Date</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recent_tx as $tx): ?>
                <tr>
                    <td style="font-weight: 500;"><?php echo htmlspecialchars($tx['borrower_name']); ?></td>
                    <td><?php echo htmlspecialchars($tx['title']); ?></td>
                    <td><?php echo date('M j, Y', strtotime($tx['issue_date'])); ?></td>
                    <td><?php echo $tx['return_date'] ? date('M j, Y', strtotime($tx['return_date'])) : '-'; ?></td>
                    <td style="text-transform: capitalize;">
                        <?php 
                            if ($tx['status'] === 'issued') echo '<span class="badge badge-warning">Issued</span>';
                            else if ($tx['status'] === 'returned') echo '<span class="badge badge-success">Returned</span>';
                            else echo '<span class="badge badge-danger">Lost</span>';
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h3 class="section-title">Most Popular Books</h3>
    <?php if (empty($top_books)): ?>
        <p style="color: #64748b;">No data available.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Rank</th>
                    <th>Book Title</th>
                    <th style="width: 150px; text-align: center;">Total Checkouts</th>
                </tr>
            </thead>
            <tbody>
                <?php $rank = 1; foreach ($top_books as $tb): ?>
                <tr>
                    <td style="text-align: center; font-weight: 600; color: #64748b;"><?php echo $rank++; ?></td>
                    <td style="font-weight: 500;"><?php echo htmlspecialchars($tb['title']); ?></td>
                    <td style="text-align: center;"><?php echo $tb['borrows']; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    
    <div style="text-align: center; font-size: 11px; color: #94a3b8; margin-top: 50px; padding-top: 20px; border-top: 1px solid #e2e8f0;">
        Powered by ScholarAims ERP - Document printed on <?php echo date('Y-m-d H:i:s'); ?>
    </div>
    <script nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
    (function() {
        window.addEventListener('load', function() {
            window.print();
        });
        document.getElementById('btnPrintReport')?.addEventListener('click', function() {
            window.print();
        });
        document.getElementById('btnCloseReport')?.addEventListener('click', function() {
            window.close();
        });
        const logoImg = document.getElementById('instLogoImg');
        if (logoImg) {
            logoImg.addEventListener('error', function() {
                this.style.display = 'none';
            });
        }
    })();
    </script>
</body>
</html>
