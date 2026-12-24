<?php
/**
 * ScholarAIMS - Academic Performance Export Print / PDF View Layout
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Performance Report - <?= htmlspecialchars((string)$institution_name, ENT_QUOTES, 'UTF-8') ?></title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    
    <style nonce="<?= CSP_NONCE ?>">
        @media print { 
            .no-print { display: none; } 
            @page { margin: 1cm; } 
        }
        body { font-family: 'Segoe UI', sans-serif; font-size: 11px; }
        .header-info { border-bottom: 2px solid #333; margin-bottom: 20px; padding-bottom: 10px; }
        th { background-color: #f8f9fa !important; -webkit-print-color-adjust: exact; }
        .weighted-index { font-weight: 800; color: #4b49ac; }
    </style>
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">
    <script nonce="<?= CSP_NONCE ?>" src="<?= htmlspecialchars(getAppBaseUrl(), ENT_QUOTES) ?>student_management/assets/js/staff_transfers.js?v=<?= filemtime(__DIR__.'/../../assets/js/staff_transfers.js') ?>"></script>
    <script nonce="<?= CSP_NONCE ?>">window.addEventListener('beforeprint', () => window.reportStaffTransfer?.('report_print'));</script>
</head>
<body>
    <div class="container-fluid py-4">
        <div class="no-print mb-4 text-center">
            <div class="alert alert-info">
                Performance Report Generated Successfully.
                <br>
                <button class="btn btn-primary mt-2" id="btnPrintPerfReport">Print Report</button>
                <button class="btn btn-secondary mt-2" id="btnClosePerfReport">Close Window</button>
            </div>
        </div>

        <div class="header-info d-flex justify-content-between align-items-end">
            <div>
                <h4 class="mb-1"><?= htmlspecialchars((string)$institution_name, ENT_QUOTES, 'UTF-8') ?></h4>
            </div>
            <div class="text-end">
                <p class="mb-0"><b>Period:</b> <?= htmlspecialchars((string)$start_date, ENT_QUOTES, 'UTF-8') ?> to <?= htmlspecialchars((string)$end_date, ENT_QUOTES, 'UTF-8') ?></p>
                <p class="mb-0 text-muted">Generated on: <?= date('Y-m-d H:i') ?></p>
            </div>
        </div>

        <table class="table table-bordered table-striped table-sm">
            <thead>
                <tr>
                    <th>Student Details</th>
                    <th class="text-center">Class</th>
                    <th width="80" class="text-center">Exam Avg</th>
                    <th width="80" class="text-center">Quiz Avg</th>
                    <th width="80" class="text-center">Assignment Avg</th>
                    <th width="100" class="text-center bg-primary bg-opacity-10">Weighted Index</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($exportRows)): ?>
                    <tr><td colspan="6" class="text-center py-4">No performance records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($exportRows as $row): ?>
                        <?php 
                            $examAvg = intval($row['exams_taken'] ?? 0) > 0 ? floatval($row['avg_exam_score']) : null;
                            $quizAvg = $row['avg_quiz_score'] !== null ? floatval($row['avg_quiz_score']) : null;
                            $hwAvg   = $row['avg_hw_score'] !== null ? floatval($row['avg_hw_score']) : null;
                            $eStr = $examAvg !== null ? round($examAvg, 1) . '%' : 'N/A';
                            $qStr = $quizAvg !== null ? round($quizAvg, 1) . '%' : 'N/A';
                            $hStr = $hwAvg   !== null ? round($hwAvg, 1) . '%' : 'N/A';
                        ?>
                        <tr>
                            <td>
                                <b><?= htmlspecialchars((string)$row['student_name']) ?></b><br>
                                <small class="text-muted">Roll: <?= htmlspecialchars((string)$row['roll_no']) ?></small>
                            </td>
                            <td class="text-center"><?= htmlspecialchars((string)$row['class_name']) ?> <?= htmlspecialchars((string)$row['section']) ?></td>
                            <td class="text-center"><?= $eStr ?></td>
                            <td class="text-center"><?= $qStr ?></td>
                            <td class="text-center"><?= $hStr ?></td>
                            <td class="text-center weighted-index"><?= $row['weighted_index'] ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        
        <div class="mt-4 text-center text-muted small">
            Calculated Weights: Exams 60% | Quizzes 25% | Assignments 15%
        </div>
    </div>

    <script nonce="<?= CSP_NONCE ?>">
        document.getElementById('btnPrintPerfReport')?.addEventListener('click', () => window.print());
        document.getElementById('btnClosePerfReport')?.addEventListener('click', () => window.close());
    </script>
</body>
</html>
