<?php
/**
 * Printable Credential Slips (A4 Format with Customizable Density)
 * Designed for Physical Student Distribution & Orientation
 */
$instName = htmlspecialchars($institution['institution_name'] ?? ($institution['name'] ?? 'ScholarAIMS'), ENT_QUOTES, 'UTF-8');
$appBase = getAppBaseUrl();
$requestHost = strtolower((string)(parse_url('https://' . trim((string)($_SERVER['HTTP_HOST'] ?? '')), PHP_URL_HOST) ?: ''));
$portalUrl = $requestHost !== '' && filter_var($requestHost, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
    ? 'https://' . $requestHost . rtrim($appBase, '/') . '/auth/login.php'
    : getAbsoluteAppBaseUrl('auth/login.php');
$studentManagementBase = rtrim($appBase, '/') . '/student_management/';
$totalSlips = count($slips);
$cspNonce = defined('CSP_NONCE') ? CSP_NONCE : '';
$csrfToken = $_SESSION['csrf_token'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Credential Slips - <?= $instName; ?></title>
    <base href="<?= htmlspecialchars($studentManagementBase); ?>">
    <?php include __DIR__ . '/../../../../includes/favicons.php'; ?>
    <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
    <link rel="stylesheet" href="assets/css/student_credentials.css?v=<?= time(); ?>">
    <style nonce="<?= $cspNonce; ?>">
        :root {
            --sa-primary: #0b5ed7;
            --sa-primary-hover: #0a58ca;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            margin: 0;
            padding: 20px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Top Customization Toolbar */
        .print-toolbar {
            background: #ffffff;
            border-radius: 14px;
            padding: 16px 24px;
            margin: 0 auto 24px auto;
            max-width: 1080px;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05), 0 1px 3px rgba(15, 23, 42, 0.03);
            border: 1px solid #e2e8f0;
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            justify-content: space-between;
            align-items: center;
        }
        .toolbar-title-wrap h3 {
            margin: 0 0 4px 0;
            font-size: 1.15rem;
            font-weight: 800;
            color: #0f172a;
        }
        .toolbar-subtitle {
            font-size: 0.82rem;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .toolbar-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
        }

        /* Segmented Density Buttons */
        .density-control {
            display: inline-flex;
            align-items: center;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 9999px;
            padding: 3px;
            gap: 2px;
        }
        .density-label {
            font-size: 0.78rem;
            font-weight: 700;
            color: #475569;
            padding: 0 8px 0 10px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .btn-density {
            background: transparent;
            border: none;
            border-radius: 9999px;
            padding: 5px 12px;
            font-size: 0.78rem;
            font-weight: 700;
            color: #64748b;
            cursor: pointer;
            transition: all 0.15s ease;
            white-space: nowrap;
        }
        .btn-density:hover {
            color: var(--sa-primary);
            background: #f1f5f9;
        }
        .btn-density.active {
            background: var(--sa-primary);
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(11, 94, 215, 0.28);
        }

        /* Checkbox Toggles */
        .toolbar-toggle {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.82rem;
            color: #475569;
            font-weight: 600;
            cursor: pointer;
            user-select: none;
            padding: 6px 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
        }
        .toolbar-toggle input {
            cursor: pointer;
            accent-color: var(--sa-primary);
        }

        /* Primary Action Buttons */
        .btn-print {
            background: var(--sa-primary);
            color: #ffffff;
            border: none;
            padding: 9px 22px;
            border-radius: 9999px;
            font-weight: 700;
            font-size: 0.88rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            transition: all 0.15s ease;
            box-shadow: 0 2px 8px rgba(11, 94, 215, 0.25);
        }
        .btn-print:hover {
            background: var(--sa-primary-hover);
            color: #ffffff;
            transform: translateY(-1px);
        }
        .btn-back {
            background: #ffffff;
            color: #475569;
            border: 1px solid #cbd5e1;
            padding: 8px 18px;
            border-radius: 9999px;
            font-weight: 600;
            font-size: 0.86rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: all 0.15s ease;
        }
        .btn-back:hover {
            background: #f8fafc;
            color: #0f172a;
            border-color: #94a3b8;
        }

        /* Printable Sheet Paper Simulator */
        .a4-preview-stage {
            max-width: 1080px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 12px;
            padding: 24px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.04);
            box-sizing: border-box;
        }

        /* Inline slip reset button */
        .btn-slip-reset {
            background: #eff6ff;
            color: var(--sa-primary);
            border: 1px solid #bfdbfe;
            border-radius: 6px;
            padding: 2px 8px;
            font-size: 0.72rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-left: 8px;
            vertical-align: middle;
            transition: all 0.15s ease;
        }
        .btn-slip-reset:hover {
            background: var(--sa-primary);
            color: #ffffff;
        }

        /* Print Specific Hardening */
        @page {
            size: A4 portrait;
            margin: 6mm 8mm;
        }
        @media print {
            html, body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .print-toolbar,
            .no-print,
            #main-wrapper,
            .left-sidebar,
            .sidebar,
            .topbar,
            .header,
            header,
            nav {
                display: none !important;
            }
            .a4-preview-stage {
                border: none !important;
                box-shadow: none !important;
                padding: 0 !important;
                margin: 0 !important;
                max-width: 100% !important;
            }
            .sc-slip-grid {
                width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .sc-slip-card {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                box-shadow: none !important;
            }

            /* Automatic Pagination per Layout */
            .sc-slip-grid.layout-4 > .sc-slip-card:nth-child(4n) {
                page-break-after: always;
                break-after: page;
            }
            .sc-slip-grid.layout-6 > .sc-slip-card:nth-child(6n) {
                page-break-after: always;
                break-after: page;
            }
            .sc-slip-grid.layout-8 > .sc-slip-card:nth-child(8n) {
                page-break-after: always;
                break-after: page;
            }
            .sc-slip-grid.layout-10 > .sc-slip-card:nth-child(10n) {
                page-break-after: always;
                break-after: page;
            }
        }
    </style>
</head>
<body>

    <!-- Print Customization Toolbar -->
    <header class="print-toolbar no-print">
        <div class="toolbar-title-wrap">
            <h3><?= $instName; ?> — Student Credential Slips</h3>
            <div class="toolbar-subtitle">
                <span>Total Slips: <strong><?= $totalSlips; ?></strong></span>
                <span>•</span>
                <span id="layoutSummaryBadge">A4 Paper (4 per sheet)</span>
            </div>
        </div>

        <div class="toolbar-controls">
            <!-- Layout / Cards-per-Page Density Switcher -->
            <div class="density-control" role="group" aria-label="Slips Per Page">
                <span class="density-label"><i class="ti ti-layout-grid"></i> Slips/Page:</span>
                <button type="button" class="btn-density active" data-density="4">4 (2×2)</button>
                <button type="button" class="btn-density" data-density="6">6 (2×3)</button>
                <button type="button" class="btn-density" data-density="8">8 (2×4)</button>
                <button type="button" class="btn-density" data-density="10">10 (2×5)</button>
            </div>

            <!-- Optional Feature Toggles -->
            <label class="toolbar-toggle" title="Show or hide the login instructions URL footer">
                <input type="checkbox" id="chkShowFooter" checked>
                <span>Show Footer</span>
            </label>

            <label class="toolbar-toggle" title="Show dashed cutting guides for scissors">
                <input type="checkbox" id="chkCutGuides" checked>
                <span>Cutting Lines</span>
            </label>

            <!-- Actions -->
            <a href="<?= htmlspecialchars(getAppBaseUrl() . 'settings/student-credentials?tab=lookup'); ?>" class="btn-back">
                <i class="ti ti-arrow-left"></i> Back
            </a>
            <button type="button" class="btn-print" id="btnPrintSlips">
                <i class="ti ti-printer"></i> Print Slips (<?= $totalSlips; ?>)
            </button>
        </div>
    </header>

    <!-- Preview & Printable Sheet Stage -->
    <main class="a4-preview-stage">
        <?php if (empty($slips)): ?>
            <div style="text-align: center; padding: 60px 20px; color: #64748b;">
                <i class="ti <?= !empty($batchExpired) ? 'ti-clock-x' : 'ti-id-badge'; ?>" style="font-size: 3rem; opacity: 0.35; display: block; margin-bottom: 12px;"></i>
                <h5 style="font-weight: 700; color: #334155;">
                    <?= !empty($batchExpired) ? 'Batch Print Link Expired' : 'No student records selected'; ?>
                </h5>
                <p class="small text-muted mb-3">
                    <?= !empty($batchExpired)
                        ? 'This credential batch link is invalid or expired (30-minute validity window). Please return to Batch Reset to re-apply passwords.'
                        : 'Please select one or more students from Student Credentials to print slips.'; ?>
                </p>
                <a href="<?= htmlspecialchars(getAppBaseUrl() . 'settings/student-credentials?tab=' . (!empty($batchExpired) ? 'batch' : 'lookup')); ?>" class="btn-back">
                    <?= !empty($batchExpired) ? 'Return to Batch Reset' : 'Return to Lookup'; ?>
                </a>
            </div>
        <?php else: ?>
            <div id="printableSlipArea" class="sc-slip-grid layout-4">
                <?php foreach ($slips as $slip):
                    $isMaskedPass = str_contains($slip['password'], 'Private');
                    $studentId = (int)($slip['id'] ?? 0);
                ?>
                    <article class="sc-slip-card" data-student-id="<?= $studentId; ?>">
                        <div class="sc-slip-body-wrap">
                            <div class="sc-slip-header">
                                <span class="sc-slip-inst-title"><?= htmlspecialchars($slip['institution_name'] ?? $instName, ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="sc-slip-type">Portal Access</span>
                            </div>

                            <div class="sc-slip-fields-group">
                                <div class="sc-slip-field">
                                    <span class="sc-slip-field-label">Student Name:</span>
                                    <span class="sc-slip-field-val"><?= htmlspecialchars($slip['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>

                                <div class="sc-slip-field">
                                    <span class="sc-slip-field-label">Roll Number:</span>
                                    <span class="sc-slip-field-val font-monospace"><?= htmlspecialchars($slip['roll_no'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>

                                <div class="sc-slip-field">
                                    <span class="sc-slip-field-label">Class &amp; Sec:</span>
                                    <span class="sc-slip-field-val">
                                        <?= htmlspecialchars($slip['class_name'] ?? 'General', ENT_QUOTES, 'UTF-8'); ?>
                                        <?= !empty($slip['section']) ? ' - Sec ' . htmlspecialchars($slip['section'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                    </span>
                                </div>
                            </div>

                            <div class="sc-slip-creds-box">
                                <div class="sc-slip-creds-row">
                                    <span class="sc-slip-field-label small">Portal Username:</span>
                                    <strong class="sc-slip-user-val"><?= htmlspecialchars($slip['username'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                                <div class="sc-slip-creds-row">
                                    <span class="sc-slip-field-label small">Initial Password:</span>
                                    <div class="d-inline-flex align-items-center">
                                        <?php if ($isMaskedPass): ?>
                                            <span class="sc-slip-pass-val sc-slip-pass-masked slip-pass-target" title="Password personalized by student.">
                                                <i class="ti ti-lock me-1"></i>•••••••• (Private)
                                            </span>
                                            <button type="button" class="btn-slip-reset no-print" data-student-id="<?= (int)$studentId; ?>" title="Reset to institutional initial password">
                                                <i class="ti ti-rotate-2"></i> Reset
                                            </button>
                                        <?php else: ?>
                                            <span class="sc-slip-pass-val slip-pass-target"><?= htmlspecialchars($slip['password'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="sc-slip-footer">
                            <div>Login URL: <strong><?= htmlspecialchars($portalUrl, ENT_QUOTES, 'UTF-8'); ?></strong></div>
                            <div>Keep secure. <?= !empty($slip['force_change']) ? 'You will be required to change password on first login.' : ''; ?></div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <script nonce="<?= $cspNonce; ?>">
        // CSRF Token
        const CSRF_TOKEN = <?= json_encode($csrfToken); ?>;

        // Customization Controller: Layout density, footer toggle, and cutting guides
        function setSlipLayout(density) {
            const area = document.getElementById('printableSlipArea');
            if (!area) return;

            // Remove all layout classes
            area.classList.remove('layout-4', 'layout-6', 'layout-8', 'layout-10');
            area.classList.add('layout-' + density);

            // Update active pill button
            document.querySelectorAll('.btn-density').forEach(function (btn) {
                btn.classList.toggle('active', btn.dataset.density === String(density));
            });

            // Update summary badge
            const badge = document.getElementById('layoutSummaryBadge');
            if (badge) {
                const perSheetMap = {
                    '4': 'A4 Paper (4 per sheet - 2×2)',
                    '6': 'A4 Paper (6 per sheet - 2×3)',
                    '8': 'A4 Paper (8 per sheet - 2×4 Compact)',
                    '10': 'A4 Paper (10 per sheet - 2×5 High Density)'
                };
                badge.textContent = perSheetMap[String(density)] || ('A4 Paper (' + density + ' per sheet)');
            }

            // Save preference to localStorage
            try {
                localStorage.setItem('scholaraims_slip_layout', String(density));
            } catch(e) {}
        }

        function toggleSlipFooter(show) {
            const area = document.getElementById('printableSlipArea');
            if (!area) return;
            area.classList.toggle('hide-footer', !show);
            try {
                localStorage.setItem('scholaraims_slip_footer', show ? '1' : '0');
            } catch(e) {}
        }

        function toggleCutGuides(show) {
            const area = document.getElementById('printableSlipArea');
            if (!area) return;
            area.classList.toggle('no-guides', !show);
            try {
                localStorage.setItem('scholaraims_slip_guides', show ? '1' : '0');
            } catch(e) {}
        }

        // Inline Password Reset directly from print slip (no native dialogs)
        function inlineResetPassword(studentId, btn) {
            if (!studentId || btn.dataset.busy === '1') return;

            // Two-step inline confirmation on button
            if (btn.dataset.confirmState !== 'ready') {
                btn.dataset.confirmState = 'ready';
                const prevHtml = btn.innerHTML;
                btn.innerHTML = '<i class="ti ti-check"></i> Confirm?';
                btn.style.background = '#dc2626';
                btn.style.borderColor = '#dc2626';
                btn.style.color = '#ffffff';

                setTimeout(function () {
                    if (btn && btn.dataset.confirmState === 'ready') {
                        delete btn.dataset.confirmState;
                        btn.innerHTML = prevHtml;
                        btn.style.background = '';
                        btn.style.borderColor = '';
                        btn.style.color = '';
                    }
                }, 3500);
                return;
            }

            delete btn.dataset.confirmState;
            btn.dataset.busy = '1';
            btn.disabled = true;
            btn.innerHTML = '<i class="ti ti-loader rotate"></i> Resetting...';

            const formData = new URLSearchParams();
            formData.set('action', 'single_reset');
            formData.set('student_id', String(studentId));
            formData.set('reset_type', 'pattern');
            if (CSRF_TOKEN) {
                formData.set('csrf_token', CSRF_TOKEN);
            }

            fetch('student_credential_settings.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData.toString()
            })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                btn.disabled = false;
                delete btn.dataset.busy;
                if (data.status === 'success' && data.password) {
                    const card = btn.closest('.sc-slip-card');
                    if (card) {
                        const passTarget = card.querySelector('.slip-pass-target');
                        if (passTarget) {
                            passTarget.classList.remove('sc-slip-pass-masked');
                            passTarget.textContent = data.password;
                            passTarget.title = "Default policy password initialized";
                        }
                    }
                    btn.remove();
                } else {
                    btn.innerHTML = '<i class="ti ti-alert-circle"></i> Failed';
                    setTimeout(function () {
                        btn.innerHTML = '<i class="ti ti-rotate-2"></i> Reset';
                    }, 3000);
                }
            })
            .catch(function () {
                btn.disabled = false;
                delete btn.dataset.busy;
                btn.innerHTML = '<i class="ti ti-alert-circle"></i> Error';
                setTimeout(function () {
                    btn.innerHTML = '<i class="ti ti-rotate-2"></i> Reset';
                }, 3000);
            });
        }

        // Attach event listeners after DOM load (zero inline event handlers for CSP)
        document.addEventListener('DOMContentLoaded', function () {
            // Density buttons
            document.querySelectorAll('.btn-density').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const density = this.dataset.density;
                    if (density) setSlipLayout(density);
                });
            });

            // Show/hide footer
            const chkFooter = document.getElementById('chkShowFooter');
            if (chkFooter) {
                chkFooter.addEventListener('change', function () {
                    toggleSlipFooter(this.checked);
                });
            }

            // Show/hide cut guides
            const chkGuides = document.getElementById('chkCutGuides');
            if (chkGuides) {
                chkGuides.addEventListener('change', function () {
                    toggleCutGuides(this.checked);
                });
            }

            // Print button
            const btnPrint = document.getElementById('btnPrintSlips');
            if (btnPrint) {
                btnPrint.addEventListener('click', function () {
                    window.print();
                });
            }

            // Inline reset delegation
            document.addEventListener('click', function (e) {
                const resetBtn = e.target.closest('.btn-slip-reset');
                if (resetBtn) {
                    const studentId = resetBtn.dataset.studentId;
                    if (studentId) {
                        inlineResetPassword(studentId, resetBtn);
                    }
                }
            });

            // Restore saved customization preferences on load
            try {
                const savedLayout = localStorage.getItem('scholaraims_slip_layout') || '4';
                setSlipLayout(savedLayout);

                const savedFooter = localStorage.getItem('scholaraims_slip_footer');
                if (savedFooter !== null && chkFooter) {
                    chkFooter.checked = (savedFooter === '1');
                    toggleSlipFooter(chkFooter.checked);
                }

                const savedGuides = localStorage.getItem('scholaraims_slip_guides');
                if (savedGuides !== null && chkGuides) {
                    chkGuides.checked = (savedGuides === '1');
                    toggleCutGuides(chkGuides.checked);
                }
            } catch(e) {}
        });
    </script>

</body>
</html>
