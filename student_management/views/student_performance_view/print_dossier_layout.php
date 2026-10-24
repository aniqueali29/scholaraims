<?php
/**
 * ScholarAIMS - Student Academic Dossier & Performance Report Print Layout
 * Clean, printable presentation view for student academic dossiers.
 */
$student = $dossier['student'] ?? [];
$dossierField = static function (string $key, string $fallback = 'N/A') use ($student): string {
    $value = trim((string)($student[$key] ?? ''));
    return $value !== '' ? $value : $fallback;
};
$dossierDate = static function (string $key) use ($student): string {
    $value = trim((string)($student[$key] ?? ''));
    if ($value === '' || preg_match('/^0{4}-0{2}-0{2}/', $value)) {
        return 'N/A';
    }
    $time = strtotime($value);
    return $time ? date('d M Y', $time) : 'N/A';
};
$dossierLocation = static function () use ($student): string {
    $parts = array_filter([
        trim((string)($student['domicile_province'] ?? '')),
        trim((string)($student['domicile_city'] ?? '')),
        trim((string)($student['domicile_district'] ?? '')),
        trim((string)($student['domicile_town'] ?? '')),
    ]);
    return $parts ? implode(' / ', $parts) : 'N/A';
};
$concessionApproval = is_array($dossier['concession_approval'] ?? null) ? $dossier['concession_approval'] : [];
$concessionStatus = strtolower(trim((string)($concessionApproval['status'] ?? '')));
$requestedConcession = trim((string)($concessionApproval['requested_concession_type'] ?? ''));
$printConcession = $dossierField('concession_type', 'None');
if ($requestedConcession !== '' && $concessionStatus === 'approved') {
    $printConcession = $requestedConcession;
} elseif ($requestedConcession !== '' && $concessionStatus === 'pending') {
    $printConcession .= ' (' . $requestedConcession . ' requested — Pending approval)';
}
$dossierDateTime = static function ($value): string {
    $value = trim((string)($value ?? ''));
    $time = $value !== '' ? strtotime($value) : false;
    return $time ? date('d M Y, h:i A', $time) : 'N/A';
};
$printShift = $dossierField('shift');
$printAdmissionDetails = [
    'Admission / Form No' => $dossierField('admission_form_no'),
    'Session' => $dossierField('session_name'),
    'Enrollment Date' => $dossierDate('enrollment_date'),
    'Shift' => $printShift,
    'Program Group' => $dossierField('department_name'),
    'Technology / Program' => $dossierField('technology_name'),
];
$printTechnologyTransferFromRoll = trim((string)($student['technology_transfer_from_roll'] ?? ''));
if ($printTechnologyTransferFromRoll !== '') {
    $printAdmissionDetails['COT'] = $printTechnologyTransferFromRoll;
}
$printShiftTransferFromRoll = trim((string)($student['shift_transfer_from_roll'] ?? ''));
if ($printShiftTransferFromRoll !== '') {
    $printAdmissionDetails['COS'] = $printShiftTransferFromRoll;
}
$printAdmissionDetails['Concession / Scholarship'] = $printConcession;
$printAdmissionDetails['Remarks'] = $dossierField('admission_remarks');
$printDetailGroups = [
    'Personal & Contact Record' => [
        'Date of Birth' => $dossierDate('dob'),
        'CNIC / B-Form' => $dossierField('cnic'),
        'Nationality' => $dossierField('nationality'),
        'Place of Birth' => $dossierField('place_of_birth'),
        'Domicile' => $dossierLocation(),
        'Religion' => $dossierField('religion'),
        'Student Phone' => $dossierField('phone'),
        'Father / Guardian Phone' => $dossierField('parent_phone'),
        'Residential Address' => $dossierField('address'),
        'Permanent Address' => $dossierField('permanent_address'),
    ],
    'Admission & Program Record' => $printAdmissionDetails,
    'Previous Academic Record' => [
        'Record Status' => (strtolower($dossierField('previous_academic_record_status', 'complete')) === 'pending' ? 'Pending (Documents Awaited)' : 'Complete'),
        'Exam Passed' => $dossierField('ssc_exam_passed'),
        'Board' => $dossierField('ssc_board'),
        'Roll / Seat No' => $dossierField('ssc_roll_no'),
        'Passing Year' => $dossierField('ssc_passing_year'),
        'Marks Obtained' => $dossierField('ssc_marks_obtained'),
        'Total Marks' => $dossierField('ssc_total_marks'),
        'Percentage' => $dossierField('ssc_grade'),
        'Grade' => $dossierField('ssc_letter_grade'),
    ],
];
$printDocChecks = [
    'docs_provisional_certificate' => 'Provisional Certificate',
    'docs_marks_sheet' => 'Marks Sheet',
    'docs_photographs' => '4 x Photographs',
    'docs_cnic_bform' => 'CNIC / Form-B',
    'docs_migration_certificate' => 'Migration Certificate',
];
$submittedDocs = array_filter($printDocChecks, static function ($label, $key) use ($student): bool {
    return !empty($student[$key]);
}, ARRAY_FILTER_USE_BOTH);
$rawPrintStatus = strtolower(trim((string)($student['admission_status'] ?? $student['status'] ?? 'active')));
$printStatusMap = [
    'active' => 'Active',
    'pending_payment' => 'Pending Payment',
    'pending_transfer' => 'Pending Transfer',
    'frozen' => 'Frozen',
    'cancelled' => 'Cancelled',
    'dropout' => 'Dropout',
    'completed' => 'Completed',
];
$printStatusLabel = $printStatusMap[$rawPrintStatus] ?? ucwords(str_replace('_', ' ', $rawPrintStatus !== '' ? $rawPrintStatus : 'active'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Record - <?php echo htmlspecialchars($dossier['student']['name']); ?> (<?php echo htmlspecialchars($dossier['student']['roll_no']); ?>)</title>
    <base href="<?php echo htmlspecialchars($portalBaseUrl); ?>">
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">

    <style nonce="<?php echo CSP_NONCE; ?>">
        @page {
            size: A4 portrait;
            margin: 5mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', system-ui, -apple-system, BlinkMacSystemFont, Roboto, sans-serif;
            background-color: #f1f5f9;
            color: #111111;
            font-size: 11px;
            line-height: 1.28;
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
            width: 194mm;
            min-height: 281mm;
            margin: 16px auto 28px;
            background: #ffffff;
            padding: 8mm;
            border-radius: 0;
            box-shadow: 0 8px 18px rgba(0, 0, 0, 0.08);
            border: 1px solid #d4d4d4;
        }

        .inst-header {
            border-bottom: 2px solid #2563eb;
            padding-bottom: 8px;
            margin-bottom: 8px;
            transition: all 0.2s ease;
        }

        .inst-logo {
            object-fit: contain;
            transition: all 0.2s ease;
        }

        .inst-logo-large {
            max-height: 48px;
            max-width: 140px;
        }

        .inst-logo-small {
            max-height: 36px;
            max-width: 48px;
        }

        .inst-logo-centered {
            max-height: 52px;
            max-width: 180px;
            margin: 0 auto 5px;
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
            width: 62px;
            height: 62px;
            border-radius: 4px;
            border: 1px solid #b8b8b8;
            object-fit: cover;
            background: #ffffff;
            flex-shrink: 0;
        }

        .identity-print-badge {
            display: inline-flex;
            align-items: center;
            font-weight: 800;
            border-radius: 4px;
            padding: 1px 6px;
            font-size: 0.64rem;
            line-height: 1.15;
            background: #f8fafc;
            color: #111827;
            border: 1px solid #d1d5db;
            min-height: 19px;
        }

        .info-card {
            background: #ffffff;
            border: 1px solid #c9c9c9;
            border-radius: 0;
            padding: 8px 10px;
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
            background-color: #ffffff !important;
            color: #333333;
            font-size: 0.68rem;
            text-transform: uppercase;
            letter-spacing: 0;
            font-weight: 600;
            padding: 5px 7px;
            border-color: #d4d4d4;
        }

        .table-custom td {
            padding: 5px 7px;
            border-color: #d4d4d4;
            vertical-align: middle;
            font-size: 0.72rem;
        }

        .record-card {
            background: #ffffff;
            border: 1px solid #c7c7c7;
            border-radius: 0;
            padding: 7px 8px;
            page-break-inside: avoid;
        }

        .record-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 5px 12px;
        }

        .record-item {
            border-bottom: 1px solid #d0d0d0;
            padding-bottom: 3px;
            min-width: 0;
        }

        .record-item-wide {
            grid-column: 1 / -1;
        }

        .record-item-remarks .record-value {
            white-space: pre-line;
            line-height: 1.2;
        }

        .record-label {
            display: block;
            color: #333333;
            font-size: 0.6rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0;
            margin-bottom: 1px;
        }

        .record-value {
            display: block;
            color: #333333;
            font-size: 0.72rem;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .doc-pill {
            border: 1px solid #c7c7c7;
            border-radius: 0;
            padding: 5px 7px;
            font-size: 0.68rem;
            font-weight: 600;
            color: #333333;
            background: #ffffff;
        }

        .doc-pill.is-done {
            color: #333333;
            background: #ffffff;
            border-color: #c7c7c7;
        }

        .section-heading {
            font-size: 0.72rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #333333;
            margin-bottom: 5px;
            display: block;
        }

        .signature-line {
            border-top: 1px solid #999999;
            margin-top: 26px;
            padding-top: 4px;
            text-align: center;
            font-size: 0.68rem;
            font-weight: 600;
            color: #333333;
        }

        .official-seal-box {
            width: 86px;
            height: 46px;
            border: 1px solid #b8b8b8;
            border-radius: 0;
            margin: 0 auto 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.58rem;
            color: #555555;
            text-transform: uppercase;
        }

        .dossier-sheet .mb-4,
        .dossier-sheet .mb-3 {
            margin-bottom: 7px !important;
        }

        .dossier-sheet .mb-2 {
            margin-bottom: 4px !important;
        }

        .dossier-sheet .mt-4 {
            margin-top: 10px !important;
        }

        .dossier-sheet .pt-3 {
            padding-top: 7px !important;
        }

        .dossier-sheet h4 {
            font-size: 1rem;
            letter-spacing: 0;
            text-transform: uppercase;
        }

        .dossier-sheet .text-primary,
        .dossier-sheet .text-secondary,
        .dossier-sheet .text-success,
        .dossier-sheet .text-danger,
        .dossier-sheet .text-warning,
        .dossier-sheet .text-info,
        .dossier-sheet .text-muted,
        .dossier-sheet .text-dark {
            color: #333333 !important;
        }

        .dossier-sheet .badge {
            color: #333333 !important;
            background: #ffffff !important;
            border: 1px solid #c7c7c7 !important;
            border-radius: 0 !important;
        }

        .dossier-sheet .border,
        .dossier-sheet .border-top {
            border-color: #d4d4d4 !important;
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
                min-height: auto !important;
            }
            .dossier-sheet.dossier-single-page {
                break-after: avoid;
                page-break-after: avoid;
            }
            .dossier-sheet.dossier-single-page .identity-summary-details {
                display: none !important;
            }
            .dossier-sheet.dossier-single-page .student-photo-box {
                width: 58px;
                height: 58px;
            }
            .dossier-sheet.dossier-single-page .inst-header {
                padding-bottom: 5px;
                margin-bottom: 5px;
            }
            .dossier-sheet.dossier-single-page .info-card,
            .dossier-sheet.dossier-single-page .record-card {
                padding: 5px 8px;
            }
            .dossier-sheet.dossier-single-page .record-grid {
                gap: 3px 9px;
            }
            .dossier-sheet.dossier-single-page .mb-3 {
                margin-bottom: 5px !important;
            }
            .dossier-sheet.dossier-single-page .mb-2 {
                margin-bottom: 3px !important;
            }
            .dossier-sheet.dossier-single-page .pb-3,
            .dossier-sheet.dossier-single-page .pt-3 {
                padding-top: 4px !important;
                padding-bottom: 4px !important;
            }
            .dossier-sheet.dossier-single-page .mt-4 {
                margin-top: 6px !important;
            }
            .dossier-sheet.dossier-single-page .section-heading {
                margin-bottom: 3px;
                font-size: 0.74rem;
            }
            .dossier-sheet.dossier-single-page .record-item {
                padding-bottom: 3px;
            }
            .dossier-sheet.dossier-single-page .record-label {
                font-size: 0.62rem;
            }
            .dossier-sheet.dossier-single-page .record-value {
                font-size: 0.73rem;
                line-height: 1.18;
            }
            .dossier-sheet.dossier-single-page .record-item-remarks .record-value {
                font-size: 0.68rem;
                line-height: 1.12;
            }
            .dossier-sheet.dossier-single-page .record-card > .fw-bold {
                font-size: 0.84rem !important;
            }
            .dossier-sheet.dossier-single-page .doc-pill,
            .dossier-sheet.dossier-single-page .table-custom td {
                padding-top: 3px;
                padding-bottom: 3px;
                font-size: 0.7rem;
            }
            .dossier-sheet.dossier-single-page .signature-line {
                margin-top: 18px;
                font-size: 0.68rem;
            }
            .dossier-sheet.dossier-single-page .official-seal-box {
                height: 36px;
            }
            .dossier-sheet.dossier-single-page > .text-center.text-muted {
                margin-top: 5px !important;
                padding-top: 4px !important;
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
                    <i class="fas fa-file-invoice"></i> Student Record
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
    <div class="dossier-sheet dossier-single-page" id="studentDossierSheet">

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
                    Student Record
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
                                <span class="identity-print-badge">
                                    Roll No: <strong><?php echo htmlspecialchars($dossier['student']['roll_no']); ?></strong>
                                </span>
                                <span class="identity-print-badge">
                                    Class: <strong><?php echo htmlspecialchars($dossier['student']['class_name']); ?><?php if (!empty($dossier['student']['section'])) echo ' (' . htmlspecialchars($dossier['student']['section']) . ')'; ?></strong>
                                </span>
                                <?php if ($printShift !== 'N/A'): ?>
                                    <span class="identity-print-badge">
                                        Shift: <strong><?php echo htmlspecialchars($printShift); ?></strong>
                                    </span>
                                <?php endif; ?>
                                <span class="identity-print-badge">
                                    Status: <strong><?php echo htmlspecialchars($printStatusLabel); ?></strong>
                                </span>
                                <?php if (!empty($dossier['student']['gender'])): ?>
                                    <span class="badge bg-light text-dark border px-2.5 py-1.5 rounded">
                                        Gender: <?php echo htmlspecialchars(ucfirst($dossier['student']['gender'])); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="text-end">
                            <span class="badge px-3 py-1.5 fw-bold" style="font-size: 0.72rem;">Office File Copy</span>
                        </div>
                    </div>

                    <div class="row g-2 pt-3 border-top text-muted identity-summary-details" style="font-size: 0.78rem;">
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
                        <?php $summaryEnrollmentDate = $dossierDate('enrollment_date'); ?>
                        <?php if ($summaryEnrollmentDate !== 'N/A'): ?>
                            <div class="col-4">
                                <strong>Enrollment Date:</strong> <?php echo htmlspecialchars($summaryEnrollmentDate); ?>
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

        <!-- Student Admission & Physical Record Details -->
        <div class="mb-3">
            <div class="section-heading">
                Student Admission Record
            </div>
            <?php foreach ($printDetailGroups as $groupTitle => $items): ?>
                <div class="record-card mb-2">
                    <div class="fw-bold text-dark mb-2" style="font-size: 0.86rem;"><?php echo htmlspecialchars($groupTitle); ?></div>
                    <div class="record-grid">
                        <?php foreach ($items as $label => $value): ?>
                            <?php $isRemarks = $label === 'Remarks'; ?>
                            <div class="record-item<?php echo $isRemarks ? ' record-item-wide record-item-remarks' : ''; ?>">
                                <span class="record-label"><?php echo htmlspecialchars($label); ?></span>
                                <span class="record-value"><?php echo htmlspecialchars($value); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (!empty($concessionApproval)): ?>
                <?php
                $approvalStatusLabel = ucfirst($concessionStatus ?: 'unknown');
                $approvalItems = [
                    'Request / Reference No.' => $concessionApproval['authority_reference'] ?? 'N/A',
                    'Requested Concession' => $requestedConcession ?: 'N/A',
                    'Approval Status' => $approvalStatusLabel,
                    'Requested By' => $concessionApproval['requested_by_name'] ?? 'N/A',
                    'Requested On' => $dossierDateTime($concessionApproval['requested_at'] ?? null),
                    'Assigned Approver(s)' => $concessionApproval['assigned_approver_names'] ?? 'N/A',
                ];
                if ($concessionStatus === 'approved') {
                    $approvalItems['Approved By'] = $concessionApproval['approved_by_name'] ?? 'N/A';
                    $approvalItems['Approved On'] = $dossierDateTime($concessionApproval['approved_at'] ?? null);
                } elseif ($concessionStatus === 'rejected') {
                    $approvalItems['Rejected By'] = $concessionApproval['rejected_by_name'] ?? 'N/A';
                    $approvalItems['Rejected On'] = $dossierDateTime($concessionApproval['rejected_at'] ?? null);
                }
                ?>
                <div class="record-card mb-2">
                    <div class="fw-bold text-dark mb-2" style="font-size: 0.86rem;">Concession Approval Record</div>
                    <div class="record-grid">
                        <?php foreach ($approvalItems as $label => $value): ?>
                            <div class="record-item">
                                <span class="record-label"><?php echo htmlspecialchars($label); ?></span>
                                <span class="record-value"><?php echo htmlspecialchars(trim((string)$value) !== '' ? (string)$value : 'N/A'); ?></span>
                            </div>
                        <?php endforeach; ?>
                        <div class="record-item record-item-wide">
                            <span class="record-label">Concession Reason</span>
                            <span class="record-value"><?php echo htmlspecialchars((string)($concessionApproval['reason'] ?? 'N/A')); ?></span>
                        </div>
                        <?php if (!empty($concessionApproval['external_reference'])): ?>
                            <div class="record-item record-item-wide">
                                <span class="record-label">External Office-Order Reference</span>
                                <span class="record-value"><?php echo htmlspecialchars((string)$concessionApproval['external_reference']); ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if ($concessionStatus === 'rejected' && !empty($concessionApproval['rejection_reason'])): ?>
                            <div class="record-item record-item-wide">
                                <span class="record-label">Rejection Reason</span>
                                <span class="record-value"><?php echo htmlspecialchars((string)$concessionApproval['rejection_reason']); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="mb-3">
            <div class="section-heading">
                Documents Submitted
            </div>
            <div class="row g-2">
                <?php if (!empty($submittedDocs)): ?>
                <?php foreach ($submittedDocs as $key => $label): ?>
                    <div class="col">
                        <div class="doc-pill is-done">
                            <?php echo htmlspecialchars($label); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-12">
                        <div class="doc-pill">No documents marked as submitted.</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Fee & Billing Overview -->
        <div class="mb-3">
            <div class="section-heading">
                Fee Account Overview
            </div>
            <table class="table table-bordered table-custom fee-overview-table mb-0">
                <colgroup>
                    <col style="width: 30%;">
                    <col style="width: 20%;">
                    <col style="width: 30%;">
                    <col style="width: 20%;">
                </colgroup>
                <tbody>
                    <tr>
                        <td class="text-muted fw-bold">Total Invoiced Fees</td>
                        <td class="text-end fw-bold"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($dossier['fee_summary']['total_billed'], 2); ?></td>
                        <td class="fw-bold">Total Paid to Date</td>
                        <td class="text-end fw-bold"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($dossier['fee_summary']['total_paid'], 2); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Outstanding Balance</td>
                        <td class="text-end fw-bold"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($dossier['fee_summary']['balance'], 2); ?></td>
                        <td class="text-muted fw-bold">Billing Status</td>
                        <td class="text-end">
                            <span class="badge border px-2 py-1">
                                <?php echo $dossier['fee_summary']['status']; ?>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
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
            This student record is generated via ScholarAIMS ERP. Verification Token: <code><?php echo htmlspecialchars($dossier['student']['student_token'] ?? $dossier['student']['roll_no']); ?></code>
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
