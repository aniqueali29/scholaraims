<?php
/**
 * ScholarAIMS - Attendance Export Printable Layout Partial
 * 
 * Variables expected:
 * - $institution_name (string)
 * - $rows (array)
 * - $student_info (array|null)
 * - $start_date (string)
 * - $end_date (string)
 * - $student_id (int)
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance Export - <?php echo htmlspecialchars($institution_name); ?></title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <style nonce="<?= CSP_NONCE ?>">
        @media print {
            .no-print { display: none; }
            @page { margin: 1cm; }
        }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 12px; }
        .header-info { border-bottom: 2px solid #333; margin-bottom: 20px; padding-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { background-color: #f8f9fa !important; -webkit-print-color-adjust: exact; }
        .status-present { color: #198754; font-weight: bold; }
        .status-absent { color: #dc3545; font-weight: bold; }
        .status-late { color: #fd7e14; font-weight: bold; }
    </style>
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">
    <script nonce="<?= CSP_NONCE ?>" src="<?= htmlspecialchars(getAppBaseUrl(), ENT_QUOTES) ?>student_management/assets/js/staff_transfers.js?v=<?= filemtime(__DIR__.'/../../assets/js/staff_transfers.js') ?>"></script>
    <script nonce="<?= CSP_NONCE ?>">window.addEventListener('beforeprint', () => window.reportStaffTransfer?.('report_print'));</script>
</head>
<body>
    <div class="container-fluid py-4">
        <div class="no-print mb-4 text-center">
            <div class="alert alert-info">
                Generating print view. If print dialog doesn't open automatically, press <b>Ctrl+P</b>.
                <br>
                <button class="btn btn-primary mt-2" data-export-action="print">Open Print Dialog</button>
                <button class="btn btn-secondary mt-2" data-export-action="close">Close Window</button>
            </div>
        </div>

        <div class="header-info d-flex justify-content-between align-items-end">
            <div>
                <h2 class="mb-1"><?php echo htmlspecialchars($institution_name); ?></h2>
                <h4 class="text-muted mb-0">Attendance Raw Records</h4>
            </div>
            <div class="text-end">
                <?php if (!empty($student_info)): ?>
                    <p class="mb-0"><b>Student:</b> <?php echo htmlspecialchars($student_info['name']); ?> (<?php echo htmlspecialchars($student_info['roll_no']); ?>)</p>
                <?php endif; ?>
                <p class="mb-0"><b>Period:</b> <?php echo htmlspecialchars($start_date, ENT_QUOTES, 'UTF-8'); ?> to <?php echo htmlspecialchars($end_date, ENT_QUOTES, 'UTF-8'); ?></p>
                <p class="mb-0 text-muted">Generated on: <?php echo date('Y-m-d H:i'); ?></p>
            </div>
        </div>

        <table class="table table-bordered table-striped table-sm">
            <thead>
                <tr>
                    <th width="80">Date</th>
                    <th width="60">Class</th>
                    <th width="80">Roll No</th>
                    <th>Student Name</th>
                    <th>Subject</th>
                    <th width="70">Status</th>
                    <th width="70">Check-in</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                if (empty($rows)) {
                    echo "<tr><td colspan='7' class='text-center py-4'>No records found for the selected filters.</td></tr>";
                } else {
                    foreach ($rows as $row) {
                        $status = strtolower((string)$row['status']);
                        $statusClass = in_array($status, ['present', 'absent', 'late'], true) ? 'status-' . $status : '';
                        echo "<tr>
                                <td>" . htmlspecialchars($row['date']) . "</td>
                                <td>" . htmlspecialchars($row['class_name']) . " " . htmlspecialchars($row['section']) . "</td>
                                <td>" . htmlspecialchars($row['roll_no']) . "</td>
                                <td><b>" . htmlspecialchars($row['student_name']) . "</b></td>
                                <td>" . htmlspecialchars($row['subject_name'] ?? 'Manual') . "</td>
                                <td><span class='{$statusClass}'>" . ucfirst(htmlspecialchars($row['status'])) . "</span></td>
                                <td>" . htmlspecialchars($row['check_in_time'] ?: '--') . "</td>
                              </tr>";
                    }
                }
                ?>
            </tbody>
        </table>
        
        <div class="mt-4 text-center text-muted small">
            End of Report
        </div>
    </div>
    <script nonce="<?= CSP_NONCE ?>">
        window.addEventListener('load', () => window.print());
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-export-action]');
            if (!button) return;
            event.preventDefault();
            if (button.dataset.exportAction === 'print') window.print();
            if (button.dataset.exportAction === 'close') window.close();
        });
    </script>
</body>
</html>
