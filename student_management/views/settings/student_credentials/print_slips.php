<?php
/**
 * Printable Credential Slips (A4 Format)
 * Designed for Physical Student Distribution & Orientation
 */
$instName = htmlspecialchars($institution['name'] ?? 'ScholarAIMS Academy', ENT_QUOTES, 'UTF-8');
$appBase = getAppBaseUrl();
$portalUrl = rtrim($appBase, '/') . '/auth/login.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Credential Slips - <?= $instName; ?></title>
    <link rel="stylesheet" href="assets/css/student_credentials.css?v=<?= time(); ?>">
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: #f8fafc;
            color: #0f172a;
            margin: 0;
            padding: 20px;
        }
        .print-toolbar {
            background: #ffffff;
            border-radius: 12px;
            padding: 12px 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.06);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .btn-print {
            background: #4f46e5;
            color: #ffffff;
            border: none;
            padding: 8px 20px;
            border-radius: 20px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-print:hover {
            background: #4338ca;
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .print-toolbar {
                display: none !important;
            }
            .sc-slip-grid {
                padding: 5mm;
                gap: 8mm;
            }
        }
    </style>
</head>
<body>

    <div class="print-toolbar no-print">
        <div>
            <h3 style="margin: 0; font-size: 1.15rem; font-weight: 700;"><?= $instName; ?> — Student Credential Slips</h3>
            <span style="font-size: 0.82rem; color: #64748b;">Total Slips: <?= count($slips); ?> | Formatted for A4 Paper (4 per sheet)</span>
        </div>
        <div>
            <button class="btn-print" onclick="window.print();">
                Print Slips
            </button>
        </div>
    </div>

    <div id="printableSlipArea">
        <?php if (empty($slips)): ?>
            <div style="text-align: center; padding: 40px; color: #64748b;">
                No student records selected for slip printing.
            </div>
        <?php else: ?>
            <div class="sc-slip-grid">
                <?php foreach ($slips as $slip): ?>
                    <div class="sc-slip-card">
                        <div>
                            <div class="sc-slip-header">
                                <span class="sc-slip-inst-title"><?= htmlspecialchars($slip['institution_name'] ?? $instName, ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="sc-slip-type">Portal Access Slip</span>
                            </div>

                            <div class="sc-slip-field">
                                <span class="sc-slip-field-label">Student Name:</span>
                                <span class="sc-slip-field-val"><?= htmlspecialchars($slip['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>

                            <div class="sc-slip-field">
                                <span class="sc-slip-field-label">Roll Number:</span>
                                <span class="sc-slip-field-val" style="font-family: monospace;"><?= htmlspecialchars($slip['roll_no'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>

                            <div class="sc-slip-field">
                                <span class="sc-slip-field-label">Class &amp; Section:</span>
                                <span class="sc-slip-field-val">
                                    <?= htmlspecialchars($slip['class_name'] ?? 'General', ENT_QUOTES, 'UTF-8'); ?>
                                    <?= !empty($slip['section']) ? ' - Sec ' . htmlspecialchars($slip['section'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                </span>
                            </div>

                            <div class="sc-slip-creds-box">
                                <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                                    <span style="font-size: 0.78rem; color: #64748b;">Portal Username:</span>
                                    <strong style="font-family: monospace; color: #4f46e5; font-size: 0.9rem;"><?= htmlspecialchars($slip['username'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <span style="font-size: 0.78rem; color: #64748b;">Initial Password:</span>
                                    <span class="sc-slip-pass-val"><?= htmlspecialchars($slip['password'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="sc-slip-footer">
                            <div>Portal Login URL: <strong><?= htmlspecialchars($portalUrl, ENT_QUOTES, 'UTF-8'); ?></strong></div>
                            <div>Keep this slip secure. <?= !empty($slip['force_change']) ? 'You will be asked to choose a new password upon first login.' : ''; ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

</body>
</html>
