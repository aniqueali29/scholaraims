<?php
/**
 * ScholarAIMS - Student Academic Dossier & Performance Report Print Layout
 * Clean, printable presentation view for student academic dossiers.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Academic Dossier - <?php echo htmlspecialchars($dossier['student']['name']); ?> (<?php echo htmlspecialchars($dossier['student']['roll_no']); ?>)</title>
    <base href="<?php echo htmlspecialchars($portalBaseUrl); ?>">
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">

    <style nonce="<?php echo CSP_NONCE; ?>">
        @page {
            size: A4 portrait;
            margin: 12mm 15mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', system-ui, -apple-system, BlinkMacSystemFont, Roboto, sans-serif;
            background-color: #f1f5f9;
            color: #1e293b;
            font-size: 13px;
            line-height: 1.45;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            -webkit-font-smoothing: antialiased;
            margin: 0;
            padding: 0;
        }

        /* ── Screen-Only Modern Sticky Toolbar ── */
        .no-print-toolbar {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-bottom: 1px solid #e2e8f0;
            box-shadow: 0 4px 16px -2px rgba(15, 23, 42, 0.05);
            padding: 10px 0;
        }

        .toolbar-inner {
            max-width: 860px;
            margin: 0 auto;
            padding: 0 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .toolbar-brand-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #eff6ff;
            color: #2563eb;
            font-weight: 700;
            font-size: 0.8rem;
            padding: 6px 14px;
            border-radius: 9999px;
            border: 1px solid #dbeafe;
            white-space: nowrap;
        }

        .logo-switcher-box {
            display: inline-flex;
            align-items: center;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 9999px;
            padding: 4px 12px;
            gap: 6px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .logo-switcher-box:focus-within {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }

        .logo-switcher-label {
            font-size: 0.76rem;
            font-weight: 600;
            color: #64748b;
            white-space: nowrap;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .logo-select-input {
            border: none;
            background: transparent;
            font-size: 0.78rem;
            font-weight: 600;
            color: #1e293b;
            padding: 2px 4px;
            outline: none;
            cursor: pointer;
        }

        .btn-print-action {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #2563eb;
            color: #ffffff;
            border: 1px solid transparent;
            font-size: 0.82rem;
            font-weight: 600;
            padding: 6px 16px;
            border-radius: 9999px;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25);
            transition: all 0.15s ease;
            white-space: nowrap;
        }

        .btn-print-action:hover {
            background: #1d4ed8;
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.35);
        }

        .btn-close-action {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #ffffff;
            color: #475569;
            border: 1px solid #cbd5e1;
            font-size: 0.82rem;
            font-weight: 600;
            padding: 6px 14px;
            border-radius: 9999px;
            transition: all 0.15s ease;
            white-space: nowrap;
        }

        .btn-close-action:hover {
            background: #f8fafc;
            color: #0f172a;
            border-color: #94a3b8;
        }

        /* ── Printable Dossier Sheet ── */
        .dossier-sheet {
            max-width: 860px;
            margin: 24px auto 40px;
            background: #ffffff;
            padding: 32px 36px;
            border-radius: 14px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.05), 0 2px 6px rgba(0, 0, 0, 0.02);
            border: 1px solid #e2e8f0;
        }

        .inst-header {
            border-bottom: 2px solid #2563eb;
            padding-bottom: 14px;
            margin-bottom: 18px;
            transition: all 0.2s ease;
        }

        .inst-logo {
            object-fit: contain;
            transition: all 0.2s ease;
        }

        .inst-logo-large {
            max-height: 65px;
            max-width: 170px;
        }

        .inst-logo-small {
            max-height: 46px;
            max-width: 60px;
        }

        .inst-logo-centered {
            max-height: 70px;
            max-width: 220px;
            margin: 0 auto 8px;
            display: block;
        }

        .header-centered {
            flex-direction: column !important;
            text-align: center !important;
            justify-content: center !important;
        }

        .header-centered .header-meta-right {
            margin-top: 8px;
            text-align: center !important;
        }

        .header-centered .header-brand-wrap {
            flex-direction: column !important;
            text-align: center !important;
            justify-content: center !important;
        }

        .student-photo-box {
            width: 90px;
            height: 90px;
            border-radius: 12px;
            border: 2px solid #cbd5e1;
            object-fit: cover;
            background: #f8fafc;
            flex-shrink: 0;
        }

        .info-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px 18px;
        }

        .kpi-tile {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 14px;
            text-align: center;
        }

        .kpi-val {
            font-size: 1.35rem;
            font-weight: 800;
            line-height: 1.1;
        }

        .kpi-lbl {
            font-size: 0.72rem;
            font-weight: 600;
            text-transform: uppercase;
            color: #64748b;
            margin-top: 4px;
            letter-spacing: 0.4px;
        }

        .table-custom th {
            background-color: #f1f5f9 !important;
            color: #334155;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 700;
            padding: 8px 10px;
            border-color: #e2e8f0;
        }

        .table-custom td {
            padding: 8px 10px;
            border-color: #e2e8f0;
            vertical-align: middle;
            font-size: 0.82rem;
        }

        .section-heading {
            font-size: 0.85rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #2563eb;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .signature-line {
            border-top: 1px dashed #94a3b8;
            margin-top: 46px;
            padding-top: 6px;
            text-align: center;
            font-size: 0.78rem;
            font-weight: 600;
            color: #475569;
        }

        .official-seal-box {
            width: 110px;
            height: 65px;
            border: 1px dashed #cbd5e1;
            border-radius: 8px;
            margin: 0 auto 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.68rem;
            color: #94a3b8;
            text-transform: uppercase;
        }

        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .dossier-sheet {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                margin: 0 !important;
                max-width: 100% !important;
                width: 100% !important;
            }
        }
    </style>
</head>
<body>

    <!-- Print / Export Action Bar (Hidden during print) -->
    <div class="no-print-toolbar no-print">
        <div class="toolbar-inner">
            <div class="d-flex align-items-center gap-2">
                <span class="toolbar-brand-badge">
                    <i class="fas fa-file-invoice"></i> Student Dossier
                </span>
                <span class="badge bg-light text-secondary border rounded-pill px-2.5 py-1 d-none d-md-inline-flex align-items-center gap-1" style="font-size: 0.72rem;">
                    <i class="fas fa-print text-muted"></i> A4 Portrait
                </span>
            </div>

            <!-- Logo Switcher Controls -->
            <div class="logo-switcher-box">
                <label for="logoSwitchSelect" class="logo-switcher-label mb-0">
                    <i class="fas fa-image text-primary"></i> Logo:
                </label>
                <select id="logoSwitchSelect" class="logo-select-input">
                    <option value="large" data-src="<?php echo htmlspecialchars($logo_large ?: $logo_small); ?>" <?php echo $logo_type === 'large' ? 'selected' : ''; ?>>Large Logo</option>
                    <option value="small" data-src="<?php echo htmlspecialchars($logo_small ?: $logo_large); ?>" <?php echo $logo_type === 'small' ? 'selected' : ''; ?>>Small Logo</option>
                    <option value="centered" data-src="<?php echo htmlspecialchars($logo_large ?: $logo_small); ?>">Centered Banner</option>
                    <option value="none" data-src="">Hide Logo</option>
                </select>
            </div>

            <!-- Action Buttons -->
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn-print-action" id="btnPrintDossier">
                    <i class="fas fa-print"></i> Print / Save as PDF
                </button>
                <button type="button" class="btn-close-action" id="btnCloseDossier">
                    <i class="fas fa-times"></i> Close
                </button>
            </div>
        </div>
    </div>

    <!-- Main Printable Dossier Sheet -->
    <div class="dossier-sheet">

        <!-- Institutional Header -->
        <div class="inst-header d-flex justify-content-between align-items-center" id="instHeaderContainer">
            <div class="d-flex align-items-center gap-3 header-brand-wrap" id="headerBrandWrap">
                <img src="<?php echo htmlspecialchars($active_logo); ?>" class="inst-logo <?php echo $logo_type === 'small' ? 'inst-logo-small' : 'inst-logo-large'; ?>" id="instLogoImg" alt="Logo" style="<?php echo empty($active_logo) ? 'display: none;' : ''; ?>">
                <div class="inst-text-wrap">
                    <h3 class="fw-bold text-dark mb-0" id="instTitleDisplay" style="letter-spacing: -0.5px;"><?php echo htmlspecialchars($inst_name); ?></h3>
                    <?php if (!empty($inst_address) || !empty($inst_phone)): ?>
                        <p class="text-muted small mb-0 mt-1">
                            <?php if (!empty($inst_address)) echo htmlspecialchars($inst_address); ?>
                            <?php if (!empty($inst_address) && !empty($inst_phone)) echo ' • '; ?>
                            <?php if (!empty($inst_phone)) echo 'Tel: ' . htmlspecialchars($inst_phone); ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="text-end header-meta-right">
                <span class="badge bg-dark bg-opacity-10 text-dark border px-3 py-1 rounded-pill fw-bold text-uppercase" style="font-size: 0.72rem;">
                    Academic Dossier
                </span>
                <p class="text-muted mb-0 mt-1" style="font-size: 0.72rem;">Issued: <?php echo date('d M Y, h:i A'); ?></p>
            </div>
        </div>

        <!-- Student Identity Profile Box -->
        <div class="info-card mb-3">
            <div class="d-flex flex-row align-items-center gap-3">
                <img src="<?php echo htmlspecialchars($avatar); ?>" class="student-photo-box" alt="<?php echo htmlspecialchars($dossier['student']['name']); ?>">
                <div class="flex-grow-1">
                    <div class="d-flex justify-content-between align-items-start pb-3">
                        <div>
                            <h4 class="fw-bold text-dark mb-2"><?php echo htmlspecialchars($dossier['student']['name']); ?></h4>
                            <div class="d-flex flex-wrap gap-2">
                                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-2.5 py-1.5 rounded">
                                    Roll No: <strong><?php echo htmlspecialchars($dossier['student']['roll_no']); ?></strong>
                                </span>
                                <span class="badge bg-secondary bg-opacity-10 text-secondary border px-2.5 py-1.5 rounded">
                                    Class: <strong><?php echo htmlspecialchars($dossier['student']['class_name']); ?><?php if (!empty($dossier['student']['section'])) echo ' (' . htmlspecialchars($dossier['student']['section']) . ')'; ?></strong>
                                </span>
                                <?php if (!empty($dossier['student']['gender'])): ?>
                                    <span class="badge bg-light text-dark border px-2.5 py-1.5 rounded">
                                        Gender: <?php echo htmlspecialchars(ucfirst($dossier['student']['gender'])); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="text-end">
                            <span class="badge bg-<?php echo $standing_badge; ?> bg-opacity-10 text-<?php echo $standing_badge; ?> border border-<?php echo $standing_badge; ?> border-opacity-25 px-3 py-1.5 rounded-pill fw-bold" style="font-size: 0.8rem;">
                                <?php echo htmlspecialchars($standing); ?>
                            </span>
                        </div>
                    </div>

                    <div class="row g-2 pt-3 border-top text-muted" style="font-size: 0.78rem;">
                        <div class="col-4">
                            <strong>Father / Guardian:</strong> <?php echo htmlspecialchars($dossier['student']['father_name'] ?? 'N/A'); ?>
                        </div>
                        <div class="col-4">
                            <strong>Contact Phone:</strong> <?php echo htmlspecialchars($dossier['student']['phone'] ?? ($dossier['student']['parent_phone'] ?? 'N/A')); ?>
                        </div>
                        <div class="col-4">
                            <strong>Email:</strong> <?php echo htmlspecialchars($dossier['student']['email'] ?? 'N/A'); ?>
                        </div>
                        <?php if (!empty($dossier['student']['cnic'])): ?>
                            <div class="col-4">
                                <strong>CNIC / B-Form:</strong> <?php echo htmlspecialchars($dossier['student']['cnic']); ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($dossier['student']['enrollment_date'])): ?>
                            <div class="col-4">
                                <strong>Enrollment Date:</strong> <?php echo date('d M Y', strtotime($dossier['student']['enrollment_date'])); ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($dossier['student']['address'])): ?>
                            <div class="col-4">
                                <strong>Address:</strong> <?php echo htmlspecialchars($dossier['student']['address']); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Academic & Attendance KPI Row -->
        <div class="row g-2 mb-3">
            <div class="col-3">
                <div class="kpi-tile">
                    <div class="kpi-val text-primary"><?php echo number_format((float)$dossier['perf_stats']['avg_percentage'], 1); ?>%</div>
                    <div class="kpi-lbl">Academic Average</div>
                </div>
            </div>
            <div class="col-3">
                <div class="kpi-tile">
                    <div class="kpi-val text-success"><?php echo $dossier['attendance_percentage']; ?>%</div>
                    <div class="kpi-lbl">Attendance Rate</div>
                </div>
            </div>
            <div class="col-3">
                <div class="kpi-tile">
                    <div class="kpi-val text-warning">#<?php echo $dossier['class_rank']; ?></div>
                    <div class="kpi-lbl">Class Rank (of <?php echo (int)$dossier['total_students_in_class']; ?>)</div>
                </div>
            </div>
            <div class="col-3">
                <div class="kpi-tile">
                    <div class="kpi-val <?php echo $dossier['fee_summary']['status'] === 'CLEAR' ? 'text-success' : 'text-danger'; ?>">
                        <?php echo $dossier['fee_summary']['status']; ?>
                    </div>
                    <div class="kpi-lbl">
                        <?php echo $dossier['fee_summary']['status'] === 'CLEAR' ? 'Dues Cleared' : 'Bal: ' . INST_CURRENCY_SYMBOL . ' ' . number_format($dossier['fee_summary']['balance']); ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Subject-Wise Mastery Breakdown -->
        <div class="mb-3">
            <div class="section-heading">
                <i class="fas fa-book-open"></i> Subject Academic Performance & Grades
            </div>
            <table class="table table-bordered table-custom mb-0">
                <thead>
                    <tr>
                        <th style="width: 35%;">Subject Name</th>
                        <th class="text-center" style="width: 15%;">Assessments</th>
                        <th class="text-center" style="width: 18%;">Average Score</th>
                        <th class="text-center" style="width: 18%;">Score Range</th>
                        <th class="text-center" style="width: 14%;">Grade</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($dossier['subject_perf'])): ?>
                        <tr>
                            <td colspan="5" class="text-center py-3 text-muted">
                                <em>No graded subject assessment records found for this student in the current session.</em>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($dossier['subject_perf'] as $sp):
                            $avg = (float)$sp['avg_percentage'];
                            $grade = 'F'; $grade_class = 'danger';
                            if ($avg >= 90) { $grade = 'A+'; $grade_class = 'success'; }
                            elseif ($avg >= 80) { $grade = 'A'; $grade_class = 'success'; }
                            elseif ($avg >= 70) { $grade = 'B'; $grade_class = 'primary'; }
                            elseif ($avg >= 60) { $grade = 'C'; $grade_class = 'info'; }
                            elseif ($avg >= 50) { $grade = 'D'; $grade_class = 'warning'; }
                        ?>
                            <tr>
                                <td class="fw-bold text-dark"><?php echo htmlspecialchars($sp['subject_name']); ?></td>
                                <td class="text-center"><?php echo (int)$sp['exam_count']; ?></td>
                                <td class="text-center fw-bold"><?php echo number_format($avg, 1); ?>%</td>
                                <td class="text-center text-muted small"><?php echo number_format((float)$sp['min_percentage'], 0); ?>% - <?php echo number_format((float)$sp['max_percentage'], 0); ?>%</td>
                                <td class="text-center">
                                    <span class="badge bg-<?php echo $grade_class; ?> bg-opacity-10 text-<?php echo $grade_class; ?> border border-<?php echo $grade_class; ?> border-opacity-25 px-2 py-1 rounded">
                                        <?php echo $grade; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Attendance & Homework Summary Grid -->
        <div class="row g-3 mb-3">
            <!-- Attendance Breakdown -->
            <div class="col-6">
                <div class="section-heading">
                    <i class="fas fa-calendar-check"></i> Attendance Record Breakdown
                </div>
                <table class="table table-bordered table-custom mb-0">
                    <tbody>
                        <tr>
                            <td class="text-muted fw-bold">Total Working Days</td>
                            <td class="text-end fw-bold"><?php echo (int)$dossier['attendance_stats']['total_days']; ?> Days</td>
                        </tr>
                        <tr>
                            <td class="text-success"><i class="fas fa-check-circle me-1"></i> Present Days</td>
                            <td class="text-end text-success fw-bold"><?php echo (int)$dossier['attendance_stats']['present']; ?></td>
                        </tr>
                        <tr>
                            <td class="text-danger"><i class="fas fa-times-circle me-1"></i> Absent Days</td>
                            <td class="text-end text-danger fw-bold"><?php echo (int)$dossier['attendance_stats']['absent']; ?></td>
                        </tr>
                        <tr>
                            <td class="text-warning"><i class="fas fa-clock me-1"></i> Late Arrivals</td>
                            <td class="text-end text-warning fw-bold"><?php echo (int)$dossier['attendance_stats']['late']; ?></td>
                        </tr>
                        <tr>
                            <td class="text-info"><i class="fas fa-notes-medical me-1"></i> Excused Leaves</td>
                            <td class="text-end text-info fw-bold"><?php echo (int)$dossier['attendance_stats']['excused']; ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Fee & Billing Overview -->
            <div class="col-6">
                <div class="section-heading">
                    <i class="fas fa-receipt"></i> Fee Account Overview
                </div>
                <table class="table table-bordered table-custom mb-0">
                    <tbody>
                        <tr>
                            <td class="text-muted fw-bold">Total Invoiced Fees</td>
                            <td class="text-end fw-bold"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($dossier['fee_summary']['total_billed'], 2); ?></td>
                        </tr>
                        <tr>
                            <td class="text-success"><i class="fas fa-check-double me-1"></i> Total Paid to Date</td>
                            <td class="text-end text-success fw-bold"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($dossier['fee_summary']['total_paid'], 2); ?></td>
                        </tr>
                        <tr>
                            <td class="<?php echo $dossier['fee_summary']['balance'] > 0 ? 'text-danger' : 'text-success'; ?> fw-bold">
                                Outstanding Balance
                            </td>
                            <td class="text-end <?php echo $dossier['fee_summary']['balance'] > 0 ? 'text-danger' : 'text-success'; ?> fw-bold">
                                <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($dossier['fee_summary']['balance'], 2); ?>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-muted fw-bold">Billing Status</td>
                            <td class="text-end">
                                <span class="badge <?php echo $dossier['fee_summary']['status'] === 'CLEAR' ? 'bg-success' : 'bg-danger'; ?> bg-opacity-10 <?php echo $dossier['fee_summary']['status'] === 'CLEAR' ? 'text-success' : 'text-danger'; ?> border px-2 py-1 rounded">
                                    <?php echo $dossier['fee_summary']['status']; ?>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Institutional Signatures & Verification -->
        <div class="mt-4 pt-3 border-top">
            <div class="row text-center">
                <div class="col-4">
                    <div class="signature-line">
                        Class Teacher Signature
                    </div>
                </div>
                <div class="col-4">
                    <div class="official-seal-box">
                        Official Seal
                    </div>
                    <div style="font-size: 0.72rem; color: #64748b; font-weight: 600;">
                        Institution Seal / Stamp
                    </div>
                </div>
                <div class="col-4">
                    <div class="signature-line">
                        Principal / Head of Institution
                    </div>
                </div>
            </div>
        </div>

        <!-- System Footer -->
        <div class="text-center text-muted mt-3 pt-2" style="font-size: 0.68rem; border-top: 1px solid #f1f5f9;">
            This academic dossier is an official institutional document generated via ScholarAIMS ERP. Verification Token: <code><?php echo htmlspecialchars($dossier['student']['student_token'] ?? $dossier['student']['roll_no']); ?></code>
        </div>
    </div>

    <!-- Interactive Scripts -->
    <script nonce="<?php echo CSP_NONCE; ?>">
        document.getElementById('btnPrintDossier')?.addEventListener('click', function() {
            window.print();
        });
        document.getElementById('btnCloseDossier')?.addEventListener('click', function() {
            window.close();
        });

        // Live Logo Switcher with LocalStorage Persistence
        const logoSelect = document.getElementById('logoSwitchSelect');
        const logoImg = document.getElementById('instLogoImg');
        const instHeader = document.getElementById('instHeaderContainer');

        function applyLogoFormat(val) {
            if (!logoSelect || !logoImg || !instHeader) return;
            const selectedOpt = logoSelect.querySelector('option[value="' + val + '"]');
            if (!selectedOpt) return;
            const src = selectedOpt.dataset.src;

            if (val === 'none' || !src) {
                logoImg.style.display = 'none';
                instHeader.classList.remove('header-centered');
            } else if (val === 'centered') {
                logoImg.src = src;
                logoImg.style.display = 'block';
                logoImg.className = 'inst-logo inst-logo-centered mb-2';
                instHeader.classList.add('header-centered');
            } else if (val === 'small') {
                logoImg.src = src;
                logoImg.style.display = 'block';
                logoImg.className = 'inst-logo inst-logo-small';
                instHeader.classList.remove('header-centered');
            } else {
                logoImg.src = src;
                logoImg.style.display = 'block';
                logoImg.className = 'inst-logo inst-logo-large';
                instHeader.classList.remove('header-centered');
            }
        }

        if (logoSelect && logoImg && instHeader) {
            // Restore from LocalStorage on page load
            try {
                const savedPref = localStorage.getItem('scholaraims_dossier_logo_pref');
                if (savedPref && logoSelect.querySelector('option[value="' + savedPref + '"]')) {
                    logoSelect.value = savedPref;
                    applyLogoFormat(savedPref);
                }
            } catch (e) {
                console.error('LocalStorage error:', e);
            }

            logoSelect.addEventListener('change', function() {
                const val = this.value;
                applyLogoFormat(val);
                try {
                    localStorage.setItem('scholaraims_dossier_logo_pref', val);
                } catch (e) {
                    console.error('LocalStorage error:', e);
                }
            });
        }

        // Clean Address Bar URL
        try {
            const currentPath = window.location.pathname;
            const currentSearch = window.location.search;
            const token = <?php echo json_encode($dossier['student']['username'] ?? $dossier['student']['student_token'] ?? ''); ?>;
            const sid = <?php echo json_encode((string)(int)$student_id); ?>;

            if (currentPath.includes('/student_management/print_student_dossier.php') || currentSearch.includes('student_token=&') || currentPath.endsWith('print_student_dossier.php')) {
                let cleanUrl = currentPath.replace(/\/student_management\/print_student_dossier\.php.*/, '/print-dossier');
                if (!cleanUrl.includes('/print-dossier')) {
                    cleanUrl = cleanUrl.replace(/print_student_dossier\.php/, 'print-dossier');
                }
                if (token) {
                    cleanUrl = cleanUrl.replace(/\/print-dossier.*$/, '/print-dossier/' + encodeURIComponent(token));
                } else if (sid) {
                    cleanUrl = cleanUrl.replace(/\/print-dossier.*$/, '/print-dossier?student_id=' + encodeURIComponent(sid));
                }
                window.history.replaceState(null, '', cleanUrl);
            }
        } catch (e) {
            console.error('URL Clean error:', e);
        }
    </script>
</body>
</html>
