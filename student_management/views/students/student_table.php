<?php
/**
 * Student Grid / Table & Pagination View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>

<div id="studentsResultsRegion" aria-live="polite">
<?php if (($students_context ?? 'academic') === 'admission'): ?>
    <?php
        $admissionSummaryCards = [
            'awaiting_payment' => ['Awaiting Payments', 'fa-receipt', 'secondary'],
            'details_missing' => ['Details Missing', 'fa-clipboard-list', 'warning'],
            'ready' => ['Ready to Confirm', 'fa-check-circle', 'success'],
            'confirmed' => ['Confirmed', 'fa-user-check', 'primary'],
        ];
    ?>
    <div class="sbte-summary-grid mb-4 admission-queue-filters" aria-label="Admission work queues">
        <?php foreach ($admissionSummaryCards as $queueKey => [$queueLabel, $queueIcon, $queueTone]): ?>
            <button type="button"
                class="sbte-summary-card is-<?php echo $queueTone; ?> js-admission-queue-filter<?php echo ($admission_queue_filter ?? '') === $queueKey ? ' is-active' : ''; ?>"
                data-admission-queue="<?php echo htmlspecialchars($queueKey, ENT_QUOTES, 'UTF-8'); ?>"
                aria-pressed="<?php echo ($admission_queue_filter ?? '') === $queueKey ? 'true' : 'false'; ?>">
                <span class="sbte-summary-icon"><i class="fas <?php echo htmlspecialchars($queueIcon, ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true"></i></span>
                <span><strong><?php echo (int)($admission_queue_counts[$queueKey] ?? 0); ?></strong><small><?php echo htmlspecialchars($queueLabel, ENT_QUOTES, 'UTF-8'); ?></small></span>
            </button>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if (($students_context ?? 'academic') === 'academic'): ?>
    <?php
        $academicSbteSummaryCards = [
            'all' => ['Total Students', 'fa-users', 'primary', (int)($sbte_status_counts['all'] ?? 0)],
            'not_issued' => ['Form Not Issued', 'fa-file-alt', 'secondary', (int)($sbte_status_counts['not_issued'] ?? 0)],
            'awaiting_return' => ['Awaiting Return', 'fa-clock', 'warning', (int)($sbte_status_counts['awaiting_return'] ?? 0)],
            'received' => ['Registration Received', 'fa-check-circle', 'success', (int)($sbte_status_counts['received'] ?? 0)],
        ];
    ?>
    <div class="sbte-summary-grid mb-4 academic-sbte-summary" aria-label="Student registration summary">
        <?php foreach ($academicSbteSummaryCards as $statusKey => [$statusLabel, $statusIcon, $statusTone, $statusCount]): ?>
            <button type="button"
                class="sbte-summary-card is-<?php echo $statusTone; ?> js-sbte-status-filter<?php echo ($sbte_status_filter ?? 'all') === $statusKey ? ' is-active' : ''; ?>"
                data-sbte-status="<?php echo $statusKey; ?>"
                aria-pressed="<?php echo ($sbte_status_filter ?? 'all') === $statusKey ? 'true' : 'false'; ?>">
                <span class="sbte-summary-icon"><i class="fas <?php echo $statusIcon; ?>" aria-hidden="true"></i></span>
                <span><strong><?php echo $statusCount; ?></strong><small><?php echo $statusLabel; ?></small></span>
            </button>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if (!empty($is_examination_context)): ?>
    <?php
        $sbteSummaryCards = [
            'all' => ['Total Students', 'fa-users', 'primary'],
            'not_issued' => ['Form Not Issued', 'fa-file-alt', 'secondary'],
            'awaiting_return' => ['Awaiting Return', 'fa-clock', 'warning'],
            'received' => ['REG Received', 'fa-check-circle', 'success'],
            'sent' => ['Sent to SBTE', 'fa-paper-plane', 'primary'],
        ];
    ?>
    <div class="sbte-summary-grid is-five mb-4" aria-label="SBTE registration summary">
        <?php foreach ($sbteSummaryCards as $statusKey => [$statusLabel, $statusIcon, $statusTone]): ?>
            <button type="button"
                class="sbte-summary-card is-<?php echo $statusTone; ?> js-sbte-status-filter<?php echo ($sbte_status_filter ?? 'all') === $statusKey ? ' is-active' : ''; ?>"
                data-sbte-status="<?php echo $statusKey; ?>"
                aria-pressed="<?php echo ($sbte_status_filter ?? 'all') === $statusKey ? 'true' : 'false'; ?>">
                <span class="sbte-summary-icon"><i class="fas <?php echo $statusIcon; ?>" aria-hidden="true"></i></span>
                <span><strong><?php echo (int)($sbte_status_counts[$statusKey] ?? 0); ?></strong><small><?php echo $statusLabel; ?></small></span>
            </button>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<!-- Students Grid -->
<?php if (empty($students)): ?>
    <div class="text-center py-5 glass-panel">
        <div class="opacity-25 mb-3">
            <i class="fas fa-user-graduate fa-4x"></i>
        </div>
        <?php if (!empty($student_scope_missing)): ?>
        <h4 class="text-muted">No program access assigned</h4>
        <p class="text-secondary mb-1">Your Students permission is active, but this account is not assigned to any academic program.</p>
        <p class="text-secondary small">Ask an administrator to open Staff Management &gt; Edit Profile and assign the permitted program(s).</p>
        <?php else: ?>
        <h4 class="text-muted">No students found</h4>
        <p class="text-secondary"><?php echo !empty($is_examination_context) ? 'No students match the selected SBTE registration filters.' : 'Start an admission from a paid form voucher.'; ?></p>
        <?php endif; ?>
        <?php if (empty($is_examination_context) && !empty($can_access_admission_form)): ?>
        <a href="admission-form-vouchers" class="btn btn-primary rounded-pill mt-2 js-btn-load-module" data-module="admission_form_vouchers.php">
            <i class="fas fa-clipboard-list me-2"></i>Admission Intake
        </a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <?php
        $students_from = $students_total > 0 ? $students_offset + 1 : 0;
        $students_to = min($students_offset + count($students), $students_total);
        $pagination_pages = array_values(array_unique(array_filter([
            1,
            $students_page - 2,
            $students_page - 1,
            $students_page,
            $students_page + 1,
            $students_page + 2,
            $students_total_pages,
        ], static fn(int $page): bool => $page >= 1 && $page <= $students_total_pages)));
        sort($pagination_pages);
        $sessionLabels = [];
        foreach ($sessions ?? [] as $sessionOption) {
            $sessionLabels[(int)($sessionOption['id'] ?? 0)] = (string)($sessionOption['session_name'] ?? $sessionOption['name'] ?? '');
        }
        $showMissingDetailsColumn = ($admission_queue_filter ?? '') === 'details_missing';
        $showAwaitingPaymentColumns = ($admission_queue_filter ?? '') === 'awaiting_payment';
    ?>
    <div class="student-results-wrap<?php echo !empty($is_examination_context) ? ' has-sbte-columns' : ($showMissingDetailsColumn ? ' has-missing-details' : ($showAwaitingPaymentColumns ? ' has-awaiting-payment' : '')); ?>" id="studentResultsWrap">
        <div class="students-table-toolbar">
            <strong>Students <span>(<?php echo (int)$students_from; ?>-<?php echo (int)$students_to; ?> of <?php echo (int)$students_total; ?>)</span></strong>
        </div>
        <div class="students-list-header" id="studentsListHeader" aria-hidden="true">
            <label class="list-head-check" for="selectAllTable" title="Select all students on this page">
                <input class="form-check-input" type="checkbox" id="selectAllTable">
                <span class="visually-hidden">Select all students on this page</span>
            </label>
            <span class="list-head-student">Student</span>
            <span>Roll No.</span>
            <?php if (!empty($is_examination_context)): ?>
            <span>Class / Session</span>
            <span>Form Details</span>
            <span>Bank Details</span>
            <span>SBTE Status</span>
            <span>Returned</span>
            <span>Sent to SBTE</span>
            <?php else: ?>
            <span>Status</span>
            <span><?php echo $showMissingDetailsColumn ? 'Class' : 'Account / Class'; ?></span>
            <?php if ($showMissingDetailsColumn): ?>
            <span>Missing Details</span>
            <?php elseif ($showAwaitingPaymentColumns): ?>
            <span>Payment Due</span>
            <span>Hold Until</span>
            <?php else: ?>
            <span>Session</span>
            <?php endif; ?>
            <span>Contact</span>
            <?php endif; ?>
            <span class="text-end">Actions</span>
        </div>
    <div class="row g-3" id="studentsGrid" data-layout="card">
        <?php foreach ($students as $student): ?>
            <?php
                $displayRoll = $student['admission_roll'] ?? $student['roll_no'] ?? '';
                $displayClass = $student['session_class_name'] ?? $student['class_name'] ?? '-';
                $baseSection = trim((string)($student['section'] ?? ''));
                $sessionSection = trim((string)($student['session_section'] ?? ''));
                $validSections = $class_sections[$displayClass] ?? [];
                $displaySection = $baseSection !== ''
                    ? $baseSection
                    : (($sessionSection !== '' && (empty($validSections) || in_array($sessionSection, $validSections, true))) ? $sessionSection : '-');
                $displayShift = trim((string)($student['admission_shift'] ?? $student['shift'] ?? ''));
                $shiftIcon = preg_match('/evening|night/i', $displayShift) ? 'fa-moon' : 'fa-sun';
                $concessionType = $student['concession_type'] ?? 'None';
                $concessionLabels = [
                    'Half'          => 'HF - Half Freeship',
                    'Quarter'       => 'QF - Quarter Freeship',
                    'Full'          => 'FF - Full Freeship',
                    'Exempted'      => 'EX - Exempted',
                    'Re-Adm'        => 'Re-Adm',
                    'Custom/Legacy' => 'Custom',
                ];
                $concessionLabel = $concessionLabels[$concessionType] ?? '';
                $admissionReadiness = $student['admission_readiness'] ?? null;
                $isAdmissionReady = !empty($admissionReadiness['complete']);
                $missingAdmissionFields = $admissionReadiness['missing_fields'] ?? [];
                $missingAdmissionMessage = implode(', ', $missingAdmissionFields);
                $paymentProgress = $student['admission_payment_progress'] ?? [];
                $admissionFeePaid = !empty($paymentProgress['admission_paid']);
                $admissionInstallments = !empty($paymentProgress['admission_installments']);
                $tuitionDeferred = $admissionInstallments || !empty($paymentProgress['tuition_held']);
                $tuitionFirstPaid = !empty($paymentProgress['tuition_first_paid']);
                $tuitionNet = (float)($paymentProgress['fee_summary']['tuition_total'] ?? 0);
                $tuitionGross = (float)($paymentProgress['fee_summary']['tuition_gross'] ?? 0);
                $tuitionDiscount = (float)($paymentProgress['fee_summary']['tuition_discount'] ?? 0);
                $tuitionWaived = $tuitionGross > 0.009 && $tuitionNet <= 0.009 && $tuitionDiscount + 0.009 >= $tuitionGross;
                $tuitionNeedsReview = $admissionInstallments && $tuitionNet <= 0.009 && !$tuitionWaived;
                $nextRequiredInvoice = $paymentProgress['next_invoice'] ?? null;
                $challanTokens = $paymentProgress['challan_tokens'] ?? [];
                $reservationUntil = trim((string)($student['seat_reserved_until'] ?? ''));
                $reservationExpired = $reservationUntil !== '' && strtotime($reservationUntil) <= time();
                $reservationCountdownLabel = '';
                $reservationDateLabel = '';
                $reservationTimeLabel = '';
                if ($reservationUntil !== '') {
                    try {
                        $reservationDate = new DateTimeImmutable($reservationUntil);
                        $reservationDateLabel = $reservationDate->format('d-M-Y');
                        $reservationTimeLabel = $reservationDate->format('h:i A');
                        if ($reservationExpired) {
                            $reservationCountdownLabel = 'Hold expired';
                        } else {
                            $daysLeft = (int)(new DateTimeImmutable('today'))->diff($reservationDate->setTime(0, 0))->format('%r%a');
                            $reservationCountdownLabel = $daysLeft <= 0
                                ? 'Due today'
                                : $daysLeft . ' day' . ($daysLeft === 1 ? '' : 's') . ' left';
                        }
                    } catch (Throwable) {
                        $reservationDateLabel = formatDisplayDateTime($reservationUntil);
                    }
                }
                $isHistoricalAdmission = !empty($student['historical_admission']);
                $isTransferredRollMatch = ($student['roll_search_match_type'] ?? '') === 'transferred_roll';
                $technologyTransferFromRoll = trim((string)($student['technology_transfer_from_roll'] ?? ''));
                $shiftTransferFromRoll = trim((string)($student['shift_transfer_from_roll'] ?? ''));
                $studentDob = trim((string)($student['dob'] ?? ''));
                $studentAge = null;
                if ($studentDob !== '' && $studentDob !== '0000-00-00') {
                    try {
                        $birthDate = new DateTimeImmutable($studentDob);
                        $today = new DateTimeImmutable('today');
                        if ($birthDate <= $today) $studentAge = $birthDate->diff($today)->y;
                    } catch (Throwable) {
                        $studentAge = null;
                    }
                }
                $studentGender = ucfirst(strtolower(trim((string)($student['gender'] ?? ''))));
                $studentCnic = trim((string)($student['cnic'] ?? ''));
                $studentPhone = trim((string)($student['phone'] ?? ''));
                $studentEmail = trim((string)($student['email'] ?? ''));
                $studentSessionId = (int)($student['admission_session_id'] ?? $student['session_id'] ?? 0);
                $studentSessionLabel = $sessionLabels[$studentSessionId] ?? '-';
                $sbteFormNumber = trim((string)($student['sbte_registration_form_number'] ?? ''));
                $sbteChallanNumber = trim((string)($student['sbte_challan_number'] ?? ''));
                $sbteFormIssueDate = formatDisplayDate($student['sbte_form_issue_date'] ?? null);
                $sbteBankDate = formatDisplayDate($student['sbte_bank_date'] ?? null);
                $sbteFees = $student['sbte_total_fees'] !== null ? number_format((float)$student['sbte_total_fees'], 2) : '—';
                $sbteLateFees = (float)($student['sbte_late_fee_total'] ?? 0);
                $sbtePaymentRounds = (int)($student['sbte_payment_rounds'] ?? 0);
                $sbteReturnedDate = formatDisplayDate($student['sbte_form_returned_date'] ?? null);
                $sbteForwardDate = formatDisplayDate($student['sbte_forward_date'] ?? null);
            ?>
            <div class="col-md-6 col-lg-4 student-item" data-name="<?php echo strtolower($student['name']); ?>" data-roll="<?php echo strtolower($displayRoll); ?>">
                <div class="student-card">
                    <div class="form-check card-checkbox">
                        <input class="form-check-input student-checkbox" type="checkbox" name="selected_students[]" value="<?php echo $student['id']; ?>" data-session-id="<?php echo (int)$studentSessionId; ?>">
                    </div>

                    <div class="d-flex align-items-start student-card-main">
                        <div class="student-avatar-wrap flex-shrink-0 me-3 position-relative">
                            <?php
                                $imageFile = basename((string)($student['student_image'] ?? ''));
                                $img_p = ($imageFile !== '' && !in_array($imageFile, ['placeholder.png', 'student_default.png'], true) && class_exists('AttachmentService') && AttachmentService::resolveFilePath($imageFile))
                                    ? (function_exists('getAppBaseUrl') ? getAppBaseUrl() : '../') . "attachment/" . rawurlencode($imageFile)
                                    : "assets/img/student_default.png";
                            ?>
                            <img src="<?php echo htmlspecialchars($img_p, ENT_QUOTES, 'UTF-8'); ?>" class="student-avatar-img shadow-sm" alt="Student" loading="lazy" decoding="async">
                        </div>
                        <div class="flex-grow-1 overflow-hidden student-details">

                            <div class="student-name" title="<?php echo htmlspecialchars(ucwords(strtolower($student['name'])), ENT_QUOTES, 'UTF-8'); ?>">
                                <h6 class="mb-0 text-truncate"><?php echo htmlspecialchars(ucwords(strtolower($student['name'])), ENT_QUOTES, 'UTF-8'); ?></h6>
                                <span class="student-demographics">
                                    <?php if ($showAwaitingPaymentColumns): ?>
                                    Student
                                    <?php if ($studentAge !== null): ?>&nbsp;&bull;&nbsp;<?php echo (int)$studentAge; ?> years<?php endif; ?>
                                    <?php if ($studentGender !== ''): ?>&nbsp;&bull;&nbsp;<?php echo htmlspecialchars($studentGender, ENT_QUOTES, 'UTF-8'); ?><?php endif; ?>
                                    <?php else: ?>
                                    <?php echo htmlspecialchars($studentGender !== '' ? $studentGender : 'Student', ENT_QUOTES, 'UTF-8'); ?>
                                    <?php if ($studentAge !== null): ?>&nbsp;&bull;&nbsp;<?php echo (int)$studentAge; ?> years<?php endif; ?>
                                    <?php endif; ?>
                                </span>
                            </div>

                            <!-- Badges Row -->
                            <div class="d-flex align-items-center gap-2 mb-3 student-badges">
                                <div class="student-roll-cell">
                                    <span class="badge-pro badge-pro-blue"><?php echo htmlspecialchars($displayRoll); ?></span>
                                    <?php if ($studentCnic !== ''): ?><span class="student-cell-subtext">CNIC: <?php echo htmlspecialchars($studentCnic, ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                                </div>
                                <div class="student-status-cell">
                                 <?php if ($technologyTransferFromRoll !== ''): ?>
                                     <span class="badge-pro student-transferred-roll-badge" style="background:#fff7ed;color:#c2410c;border:1px solid #fdba74;" title="COT means Change of Technology.">
                                         <i class="fas fa-exchange-alt"></i><span>COT: <?php echo htmlspecialchars($technologyTransferFromRoll, ENT_QUOTES, 'UTF-8'); ?></span>
                                     </span>
                                 <?php endif; ?>
                                 <?php if ($shiftTransferFromRoll !== ''): ?>
                                     <span class="badge-pro student-transferred-roll-badge" style="background:#fff7ed;color:#c2410c;border:1px solid #fdba74;" title="COS means Change of Shift.">
                                         <i class="fas fa-exchange-alt"></i><span>COS: <?php echo htmlspecialchars($shiftTransferFromRoll, ENT_QUOTES, 'UTF-8'); ?></span>
                                     </span>
                                 <?php endif; ?>
                                 <?php if (empty($is_examination_context)): ?>
                                 <?php if ($isTransferredRollMatch && !in_array($student['transferred_roll_match'], [$technologyTransferFromRoll, $shiftTransferFromRoll], true)): ?>
                                     <span class="badge-pro student-transferred-roll-badge" style="background:#fff7ed;color:#c2410c;border:1px solid #fdba74;" title="This search matched a previously held roll number.">
                                         <i class="fas fa-exchange-alt"></i><span>TRANSFERRED ROLL: <?php echo htmlspecialchars((string)$student['transferred_roll_match'], ENT_QUOTES, 'UTF-8'); ?></span>
                                     </span>
                                 <?php endif; ?>
                                 <?php
                                     $admStatus = strtolower($student['admission_status'] ?? $student['status'] ?? 'active');
                                 ?>
                                 <?php if ($admStatus === 'frozen'): ?>
                                     <span class="badge-pro" style="background:#e0f2fe;color:#0284c7;border:1px solid #7dd3fc;"><i class="fas fa-snowflake me-1"></i>FROZEN</span>
                                 <?php elseif ($admStatus === 'cancelled'): ?>
                                     <span class="badge-pro badge-pro-red"><i class="fas fa-times-circle me-1"></i>Cancelled</span>
                                 <?php elseif ($admStatus === 'dropped_out'): ?>
                                     <span class="badge-pro badge-pro-gold"><i class="fas fa-user-minus me-1"></i>Dropped Out</span>
                                 <?php elseif ($admStatus === 'completed'): ?>
                                     <span class="badge-pro" style="background:#f3e8ff;color:#7e22ce;border:1px solid #d8b4fe;"><i class="fas fa-user-graduate me-1"></i>Completed</span>
                                 <?php elseif ($admStatus === 'transferred'): ?>
                                     <span class="badge-pro" style="background:#fff1e8;color:#e45b13;border:1px solid #ffc49d;"><i class="fas fa-exchange-alt me-1"></i>Transferred</span>
                                 <?php elseif ($admStatus === 're_admitted'): ?>
                                     <span class="badge-pro" style="background:#ccfbf1;color:#0f766e;border:1px solid #5eead4;"><i class="fas fa-redo me-1"></i>Re-admitted</span>
                                 <?php elseif (($student['status'] ?? 'active') === 'pending_payment'): ?>
                                     <span class="badge-pro badge-pro-gold">Awaiting Payment</span>
                                 <?php elseif (($student['status'] ?? 'active') === 'pending_confirmation'): ?>
                                     <span class="badge-pro" style="background:#eaf2ff;color:#1769e0;border:1px solid #b8d2ff;"><?= $isAdmissionReady ? 'Ready to Confirm' : 'Details Missing' ?></span>
                                 <?php elseif (($student['status'] ?? 'active') === 'suspended'): ?>
                                     <span class="badge-pro badge-pro-red">Suspended</span>
                                 <?php else: ?>
                                     <span class="badge-pro badge-pro-green"><i class="fas fa-circle me-1"></i>Active</span>
                                 <?php endif; ?>
                                 <?php if (($student['previous_academic_record_status'] ?? '') === 'pending'): ?>
                                     <span class="badge-pro badge-pro-academic-pending" title="Previous Academic Record Pending"><i class="fas fa-clock me-1"></i>Acad. Pending</span>
                                 <?php endif; ?>
                                 <?php endif; ?>
                                 <?php if (!empty($is_examination_context) && isset($student['sbte_lifecycle_status'])): ?>
                                     <?php
                                         $sbteStatusMeta = [
                                             'not_issued' => ['Not Issued', 'fa-minus-circle', '#f8fafc', '#475569', '#cbd5e1'],
                                             'awaiting_return' => ['Awaiting Return', 'fa-clock', '#fff7ed', '#c2410c', '#fdba74'],
                                             'received' => ['REG Received', 'fa-check-circle', '#ecfdf5', '#047857', '#6ee7b7'],
                                             'sent' => ['Sent to SBTE', 'fa-paper-plane', '#eff6ff', '#1d4ed8', '#93c5fd'],
                                         ];
                                         [$sbteStatusLabel, $sbteStatusIcon, $sbteStatusBg, $sbteStatusColor, $sbteStatusBorder] = $sbteStatusMeta[$student['sbte_lifecycle_status']] ?? $sbteStatusMeta['not_issued'];
                                     ?>
                                     <span class="badge-pro" style="background:<?php echo $sbteStatusBg; ?>;color:<?php echo $sbteStatusColor; ?>;border:1px solid <?php echo $sbteStatusBorder; ?>;">
                                         <i class="fas <?php echo $sbteStatusIcon; ?> me-1"></i><?php echo $sbteStatusLabel; ?>
                                     </span>
                                 <?php endif; ?>
                                </div>
                            </div>

                            <!-- Unified Info Pill -->
                            <div class="d-flex gap-2 mb-3 student-info">
                                <div class="info-pill">
                                 <?php if (empty($is_examination_context) && !$showMissingDetailsColumn && !$showAwaitingPaymentColumns): ?>
                                 <div class="meta-text" title="Username">
                                    <i class="fas fa-user-circle"></i>
                                    <?php echo htmlspecialchars($student['username'] ?? '-'); ?>
                                 </div>
                                 <?php endif; ?>
                                    <span class="student-class-line">
                                        <i class="fas fa-book-open student-class-icon" aria-hidden="true"></i>
                                        <?php echo htmlspecialchars($displayClass); ?>
                                        <i class="fas fa-users student-section-icon" aria-hidden="true"></i>
                                        Sec <?php echo htmlspecialchars($displaySection); ?>
                                    </span>
                                    <?php if (!empty($is_examination_context)): ?>
                                        <span class="student-shift-line"><i class="fas fa-calendar-alt student-shift-icon" aria-hidden="true"></i><?php echo htmlspecialchars($studentSessionLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php elseif ($displayShift !== ''): ?>
                                        <span class="student-shift-line">
                                            <i class="fas <?php echo $shiftIcon; ?> student-shift-icon" aria-hidden="true"></i>
                                            Shift <?php echo htmlspecialchars($displayShift); ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (empty($is_examination_context) && $concessionLabel !== ''): ?>
                                        <span class="student-concession-inline">
                                            <i class="fas fa-award student-concession-icon" aria-hidden="true"></i>
                                            <?php echo htmlspecialchars($concessionLabel, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php if (!empty($is_examination_context)): ?>
                            <div class="sbte-form-cell">
                                <strong><?php echo htmlspecialchars($sbteFormNumber !== '' ? $sbteFormNumber : 'Not assigned', ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span>Issued: <?php echo htmlspecialchars($sbteFormIssueDate, ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="sbte-bank-cell">
                                <strong>Rs. <?php echo htmlspecialchars($sbteFees, ENT_QUOTES, 'UTF-8'); ?> total</strong>
                                <?php if ($sbteLateFees > 0): ?><span class="text-danger">Late: Rs. <?php echo number_format($sbteLateFees, 2); ?></span><?php endif; ?>
                                <span><i class="fas fa-receipt"></i><?php echo htmlspecialchars($sbteChallanNumber !== '' ? $sbteChallanNumber : 'No challan', ENT_QUOTES, 'UTF-8'); ?></span>
                                <span>Bank: <?php echo htmlspecialchars($sbteBankDate, ENT_QUOTES, 'UTF-8'); ?><?php echo $sbtePaymentRounds > 0 ? ' · ' . $sbtePaymentRounds . ' round' . ($sbtePaymentRounds === 1 ? '' : 's') : ''; ?></span>
                            </div>
                            <div class="sbte-returned-cell">
                                <strong><?php echo htmlspecialchars($sbteReturnedDate, ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span>From student</span>
                            </div>
                            <div class="sbte-sent-cell">
                                <strong><?php echo htmlspecialchars($sbteForwardDate, ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span>Board dispatch</span>
                            </div>
                            <?php elseif ($showMissingDetailsColumn): ?>
                            <div class="student-missing-details-cell" aria-label="Missing admission details">
                                <span class="missing-detail-pill is-complete"><i class="fas fa-check-circle"></i>Payment</span>
                                <?php $personalMissing = empty($admissionReadiness['personal_complete']) || empty($admissionReadiness['placement_complete']); ?>
                                <?php if ($personalMissing): ?>
                                    <span class="missing-detail-pill is-critical"><i class="fas fa-exclamation-circle"></i>Personal Info</span>
                                <?php endif; ?>
                                <?php if (empty($admissionReadiness['documents_complete'])): ?>
                                    <span class="missing-detail-pill is-warning"><i class="fas fa-exclamation-circle"></i>Documents</span>
                                <?php endif; ?>
                                <?php if (!empty($admissionReadiness['academic_deferred']) || empty($admissionReadiness['academic_complete'])): ?>
                                    <span class="missing-detail-pill is-warning"><i class="fas fa-exclamation-circle"></i>Academic</span>
                                <?php endif; ?>
                            </div>
                            <?php elseif ($showAwaitingPaymentColumns): ?>
                            <div class="student-payment-due-cell" aria-label="Required admission payment progress">
                                <span class="payment-due-pill <?php echo $admissionFeePaid ? 'is-paid' : 'is-due'; ?>">
                                    <i class="fas <?php echo $admissionFeePaid ? 'fa-check-circle' : 'fa-times-circle'; ?>"></i><?php echo $admissionInstallments ? 'Admission Deposit' : 'Admission Fee'; ?>
                                </span>
                                <span class="payment-due-pill <?php echo $tuitionFirstPaid || $tuitionWaived ? 'is-paid' : ($tuitionDeferred && !$tuitionNeedsReview ? '' : 'is-due'); ?>">
                                    <i class="fas <?php echo $tuitionFirstPaid || $tuitionWaived ? 'fa-check-circle' : ($tuitionDeferred && !$tuitionNeedsReview ? 'fa-clock' : 'fa-times-circle'); ?>"></i><?php echo $tuitionWaived ? 'Tuition Waived' : ($tuitionNeedsReview ? 'Tuition Review' : ($tuitionDeferred && !$tuitionFirstPaid ? 'Tuition Later' : 'Tuition #1')); ?>
                                </span>
                            </div>
                            <div class="student-hold-until-cell <?php echo $reservationExpired ? 'is-expired' : ''; ?>">
                                <?php if ($reservationUntil !== ''): ?>
                                <strong><i class="fas <?php echo $reservationExpired ? 'fa-triangle-exclamation' : 'fa-hourglass-half'; ?>"></i><?php echo htmlspecialchars($reservationCountdownLabel, ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span><?php echo htmlspecialchars($reservationDateLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if ($reservationTimeLabel !== ''): ?><span><?php echo htmlspecialchars($reservationTimeLabel, ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                                <?php else: ?>
                                <span>&mdash;</span>
                                <?php endif; ?>
                            </div>
                            <?php else: ?>
                            <div class="student-session-cell">
                                <strong><?php echo htmlspecialchars($studentSessionLabel, ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span class="student-cell-subtext <?php echo $studentSessionId === (int)($active_session_id ?? 0) ? 'is-active' : ''; ?>">
                                    <i class="fas fa-circle"></i><?php echo $studentSessionId === (int)($active_session_id ?? 0) ? 'Active' : 'Historical'; ?>
                                </span>
                            </div>
                            <?php endif; ?>

                            <?php if (empty($is_examination_context)): ?>
                            <div class="student-contact-cell">
                                <span title="<?php echo htmlspecialchars($studentPhone, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-phone"></i><?php echo htmlspecialchars($studentPhone !== '' ? $studentPhone : '-', ENT_QUOTES, 'UTF-8'); ?></span>
                                <span title="<?php echo htmlspecialchars($studentEmail, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-envelope"></i><?php echo htmlspecialchars($studentEmail !== '' ? $studentEmail : '-', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>

                            <?php if (!$showAwaitingPaymentColumns && ($student['status'] ?? '') === 'pending_payment'): ?>
                            <div class="small border-top pt-2 mb-2 d-flex flex-wrap gap-2 admission-payment-progress" aria-label="Required admission payment progress">
                                <span class="<?php echo $admissionFeePaid ? 'text-success' : 'text-danger'; ?>">
                                    <i class="fas <?php echo $admissionFeePaid ? 'fa-check-circle' : 'fa-times-circle'; ?> me-1"></i><?php echo $admissionInstallments ? 'Admission Deposit' : 'Admission Fee'; ?>
                                </span>
                                <span class="<?php echo $tuitionFirstPaid || $tuitionWaived ? 'text-success' : ($tuitionDeferred && !$tuitionNeedsReview ? 'text-muted' : 'text-danger'); ?>">
                                    <i class="fas <?php echo $tuitionFirstPaid || $tuitionWaived ? 'fa-check-circle' : ($tuitionDeferred && !$tuitionNeedsReview ? 'fa-clock' : 'fa-times-circle'); ?> me-1"></i><?php echo $tuitionWaived ? 'Tuition Waived' : ($tuitionNeedsReview ? 'Tuition Pricing Needs Review' : ($tuitionDeferred && !$tuitionFirstPaid ? 'Tuition After Admission' : 'Tuition #1')); ?>
                                </span>
                                <?php if (($student['status'] ?? '') === 'pending_payment' && $reservationUntil !== ''): ?>
                                <span class="<?php echo $reservationExpired ? 'text-danger' : 'text-muted'; ?>">
                                    <i class="fas <?php echo $reservationExpired ? 'fa-triangle-exclamation' : 'fa-hourglass-half'; ?> me-1"></i>
                                    <?php echo $reservationExpired ? (($admissionFeePaid || $tuitionFirstPaid) ? 'Hold expired: manual review' : 'Hold expired') : 'Held until ' . htmlspecialchars(formatDisplayDateTime($reservationUntil), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>

                            <?php if (!$showMissingDetailsColumn && ($student['status'] ?? '') === 'pending_confirmation' && is_array($admissionReadiness)): ?>
                            <div class="small border-top pt-2 mb-2 d-flex flex-wrap gap-2 admission-readiness" aria-label="Admission readiness checklist">
                                <span class="text-success"><i class="fas fa-check-circle me-1"></i>Payments</span>
                                <?php $detailsReady = !empty($admissionReadiness['personal_complete']) && !empty($admissionReadiness['placement_complete']); ?>
                                <span class="<?php echo $detailsReady ? 'text-success' : 'text-warning'; ?>">
                                    <i class="fas <?php echo $detailsReady ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> me-1"></i>Details
                                </span>
                                <?php if (!empty($admissionReadiness['academic_deferred'])): ?>
                                <span class="text-warning" title="Academic details were skipped and can be completed later"><i class="fas fa-clock me-1"></i>Academic deferred</span>
                                <?php else: ?>
                                <span class="<?php echo !empty($admissionReadiness['academic_complete']) ? 'text-success' : 'text-warning'; ?>">
                                    <i class="fas <?php echo !empty($admissionReadiness['academic_complete']) ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> me-1"></i>Academic
                                </span>
                                <?php endif; ?>
                                <span class="<?php echo !empty($admissionReadiness['documents_complete']) ? 'text-success' : 'text-warning'; ?>">
                                    <i class="fas <?php echo !empty($admissionReadiness['documents_complete']) ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> me-1"></i>Documents
                                </span>
                            </div>
                            <?php endif; ?>

                             <div class="d-flex justify-content-end student-actions">
                                 <?php
                                     $studentToken = trim((string)($student['username'] ?? $student['student_token'] ?? ''));
                                    $isProvisionalAdmission = empty($student['username'])
                                        && in_array((string)($student['status'] ?? ''), ['pending_payment', 'pending_confirmation'], true);
                                     $needsAdmissionDetails = !empty($can_access_admission_form)
                                         && ($student['status'] ?? 'active') === 'pending_confirmation'
                                         && !$isAdmissionReady;
                                     $studentPrintUrl = $studentToken !== ''
                                         ? 'print-dossier/' . rawurlencode($studentToken)
                                         : 'print-dossier?student_id=' . (int)$student['id'];
                                     $studentCsvUrl = 'preview?' . http_build_query([
                                         'source' => 'student_record',
                                         'doc_type' => 'csv',
                                         'student_id' => (int)$student['id'],
                                     ]);
                                     $uniformFormUrl = 'print-uniform-form?' . http_build_query([
                                         'student_id' => (int)$student['id'],
                                     ]);
                                     $studentMenuId = 'studentActionsMenu' . (int)$student['id'];
                                     $nextInvoiceId = (int)($nextRequiredInvoice['invoice_id'] ?? 0);
                                     $collectPaymentModule = $nextInvoiceId > 0
                                         ? 'fee_invoices.php?' . http_build_query(['view_id' => $nextInvoiceId, 'open_payment' => $nextInvoiceId])
                                         : '';
                                     $collectPaymentUrl = $nextInvoiceId > 0
                                         ? 'invoices?' . http_build_query(['view_id' => $nextInvoiceId, 'open_payment' => $nextInvoiceId])
                                         : '';
                                     $requiredChallansPaid = !empty($paymentProgress['eligible']);
                                     $challanPaidAmount = (float)($paymentProgress['fee_summary']['total_paid'] ?? 0);
                                     $challanOutstanding = (float)($paymentProgress['fee_summary']['total_outstanding'] ?? 0);
                                     $challanPaymentComplete = $requiredChallansPaid || ($challanPaidAmount > 0 && $challanOutstanding <= 0.009);
                                     $challanPaymentLabel = $challanPaymentComplete ? 'Paid' : ($challanPaidAmount > 0 ? 'Partial' : 'Unpaid');
                                     $challanPaymentClass = $challanPaymentComplete ? 'text-bg-success' : ($challanPaidAmount > 0 ? 'text-bg-warning' : 'text-bg-danger');
                                     $bulkChallanUrl = $challanTokens
                                         ? 'print-bulk-challans?' . http_build_query(['tokens' => implode(',', $challanTokens)])
                                         : '';
                                 ?>
                                 <div class="dropdown student-action-menu">
                                     <button type="button" class="card-action-btn student-action-menu-toggle" id="<?php echo htmlspecialchars($studentMenuId, ENT_QUOTES, 'UTF-8'); ?>" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" title="More actions">
                                         <i class="fas fa-ellipsis-h"></i>
                                     </button>
                                     <ul class="dropdown-menu dropdown-menu-end shadow-sm student-action-dropdown" aria-labelledby="<?php echo htmlspecialchars($studentMenuId, ENT_QUOTES, 'UTF-8'); ?>">
                                         <?php if (($_SESSION['role'] ?? '') === 'super_admin'): ?>
                                         <li>
                                             <button type="button" class="dropdown-item js-btn-impersonate-student"
                                                 data-student-id="<?php echo (int)$student['id']; ?>"
                                                 data-student-name="<?php echo htmlspecialchars((string)$student['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                                 <i class="fas fa-user-secret me-2 text-primary"></i>Login as Student
                                             </button>
                                         </li>
                                         <li><hr class="dropdown-divider"></li>
                                         <?php endif; ?>
                                         <?php if (!empty($student['admission_id']) && !empty($can_manage_lifecycle)): ?>
                                         <li>
                                             <button type="button" class="dropdown-item js-btn-lifecycle"
                                                 data-student-id="<?php echo htmlspecialchars($student['id']); ?>"
                                                 data-student-name="<?php echo htmlspecialchars($student['name'], ENT_QUOTES); ?>"
                                                 data-admission-id="<?php echo htmlspecialchars($student['admission_id'] ?? ''); ?>"
                                                 data-admission-status="<?php echo htmlspecialchars($admStatus); ?>">
                                                 <i class="fas fa-history me-2 text-primary"></i>Lifecycle
                                             </button>
                                         </li>
                                         <?php endif; ?>
                                         <?php if (!empty($can_collect_student_fees) && $collectPaymentModule !== ''): ?>
                                         <li>
                                             <a href="<?php echo htmlspecialchars($collectPaymentUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-module="<?php echo htmlspecialchars($collectPaymentModule, ENT_QUOTES, 'UTF-8'); ?>"
                                                 class="dropdown-item text-success js-btn-load-module">
                                                 <i class="fas fa-hand-holding-usd me-2"></i>Collect Payment
                                             </a>
                                         </li>
                                         <?php endif; ?>
                                         <?php if (!empty($can_collect_student_fees) && $bulkChallanUrl !== ''): ?>
                                         <li>
                                             <a href="<?php echo htmlspecialchars($bulkChallanUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" class="dropdown-item d-flex align-items-center justify-content-between gap-3">
                                                 <span><i class="fas fa-print me-2 text-secondary"></i>View / Print Challans</span>
                                                 <span class="badge rounded-pill <?php echo $challanPaymentClass; ?>">
                                                     <?php echo $challanPaymentLabel; ?>
                                                 </span>
                                             </a>
                                         </li>
                                         <?php endif; ?>
                                         <?php if (!empty($paymentProgress['concession_pending'])): ?>
                                         <li><span class="dropdown-item-text small text-warning-emphasis">Tuition challan on hold: concession approval pending</span></li>
                                         <?php endif; ?>
                                         <?php if (!empty($can_view_payment_lifecycle)): ?>
                                         <li>
                                             <button type="button" class="dropdown-item js-btn-payment-lifecycle"
                                                 data-student-id="<?php echo (int)$student['id']; ?>"
                                                 data-context="<?php echo htmlspecialchars($students_context, ENT_QUOTES, 'UTF-8'); ?>">
                                                 <i class="fas fa-calendar-check me-2 text-primary"></i>Payment Lifecycle
                                             </button>
                                         </li>
                                         <?php endif; ?>
                                         <?php if (!empty($can_view_student_fee_structure)): ?>
                                         <li><a class="dropdown-item" href="<?php echo htmlspecialchars(getAppBaseUrl() . 'student-fee-structure?student_id=' . (int)$student['id'], ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-file-invoice-dollar me-2 text-primary"></i>Fee Structure</a></li>
                                         <?php endif; ?>
                                         <?php if (!empty($can_open_student_profile)): ?>
                                         <li>
                                             <button type="button" class="dropdown-item js-btn-edit-student<?php echo $needsAdmissionDetails ? ' student-action-highlight js-btn-edit-missing-details' : ''; ?>" id="editStudentAction<?php echo (int)$student['id']; ?>"
                                     <?php echo $isHistoricalAdmission && empty($student_profile_read_only) ? 'disabled title="Historical admission records are read-only"' : ''; ?>
                                     data-id="<?php echo htmlspecialchars($student['id']); ?>"
                                     data-admission-id="<?php echo htmlspecialchars($student['admission_id'] ?? ''); ?>">
                                                 <i class="fas <?php echo !empty($student_profile_read_only) ? 'fa-eye' : 'fa-pen'; ?> me-2 text-secondary"></i><?php echo !empty($student_profile_read_only) ? 'View Details' : ($isHistoricalAdmission ? 'Historical Record (read-only)' : ($needsAdmissionDetails ? 'Complete Admission Details' : ($isProvisionalAdmission ? 'Complete Details' : 'Edit'))); ?>
                                             </button>
                                         </li>
                                         <?php endif; ?>
                                         <?php if (!empty($is_examination_context)): ?>
                                         <li>
                                             <button type="button" class="dropdown-item js-btn-sbte-registration"
                                                 data-student-id="<?php echo (int)$student['id']; ?>"
                                                 data-session-id="<?php echo (int)$studentSessionId; ?>">
                                                 <i class="fas fa-file-signature me-2 text-primary"></i>SBTE Registration
                                             </button>
                                         </li>
                                         <?php endif; ?>
                                         <?php if ($studentToken !== '' && !empty($can_view_student_dossier)): ?>
                                         <li>
                                             <button type="button" class="dropdown-item js-btn-view-details" data-username="<?php echo htmlspecialchars($studentToken, ENT_QUOTES, 'UTF-8'); ?>">
                                                 <i class="fas fa-chart-line me-2 text-secondary"></i>Details
                                             </button>
                                         </li>
                                         <?php endif; ?>
                                         <li>
                                             <a href="<?php echo htmlspecialchars($studentPrintUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="dropdown-item">
                                                 <i class="fas fa-file-pdf me-2 text-danger"></i>Export PDF
                                             </a>
                                         </li>
                                         <li>
                                             <a href="<?php echo htmlspecialchars($studentCsvUrl, ENT_QUOTES, 'UTF-8'); ?>" target="scholaraims_student_record_preview" class="dropdown-item">
                                                 <i class="fas fa-file-csv me-2 text-success"></i>Export CSV
                                             </a>
                                         </li>
                                         <?php if (!empty($can_export_student_id_card)): ?>
                                         <li>
                                             <button type="button" class="dropdown-item js-btn-export-id-card" data-student-id="<?php echo (int)$student['id']; ?>">
                                                 <i class="fas fa-id-card me-2 text-primary"></i>ID Card
                                             </button>
                                         </li>
                                         <?php endif; ?>
                                          <?php if (!empty($can_access_admission_form) && in_array(($student['status'] ?? 'active'), ['pending_confirmation', 'active'], true)): ?>
                                          <li>
                                              <a href="<?php echo htmlspecialchars($uniformFormUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="dropdown-item">
                                                  <i class="fas fa-tshirt me-2 text-primary"></i>Uniform Form
                                              </a>
                                          </li>
                                          <?php endif; ?>
                                         <?php if (!empty($can_access_admission_form) && ($student['status'] ?? 'active') === 'pending_confirmation'): ?>
                                         <?php if ($isAdmissionReady): ?>
                                         <li>
                                             <button type="button" class="dropdown-item text-success js-btn-confirm-admission"
                                                 data-student-id="<?php echo (int)$student['id']; ?>"
                                                 data-student-name="<?php echo htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                                 <i class="fas fa-check-circle me-2"></i>Confirm Admission
                                             </button>
                                         </li>
                                         <?php else: ?>
                                         <li>
                                             <button type="button" class="dropdown-item text-muted" disabled title="Complete required details before confirmation">
                                                 <i class="fas fa-lock me-2"></i>Confirm Admission
                                             </button>
                                         </li>
                                         <?php endif; ?>
                                         <?php endif; ?>
                                         <li><hr class="dropdown-divider"></li>
                                         <?php if (!empty($can_manage_student_credentials)): ?>
                                         <li>
                                             <button type="button" class="dropdown-item js-btn-change-pass" data-student-id="<?php echo $student['id']; ?>" data-student-name="<?php echo htmlspecialchars($student['name'], ENT_QUOTES); ?>">
                                                 <i class="fas fa-key me-2 text-secondary"></i>Password
                                             </button>
                                         </li>
                                         <?php endif; ?>
                                         <?php if (!empty($can_change_student_status)): ?>
                                         <li>
                                             <button type="button" class="dropdown-item text-danger js-btn-suspend" data-student-id="<?php echo $student['id']; ?>" data-student-status="<?php echo htmlspecialchars($student['status'] ?? 'active'); ?>" data-reason="<?php echo htmlspecialchars($student['suspension_reason'] ?? ''); ?>">
                                                 <i class="fas fa-ban me-2"></i>Suspend
                                             </button>
                                         </li>
                                         <?php endif; ?>
                                         <?php if (!empty($can_permanently_delete_students)): ?>
                                         <li>
                                             <button type="button" class="dropdown-item text-danger js-btn-permanent-delete"
                                                 data-student-id="<?php echo (int)$student['id']; ?>"
                                                 data-student-name="<?php echo htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-roll-no="<?php echo htmlspecialchars($student['roll_no'], ENT_QUOTES, 'UTF-8'); ?>">
                                                 <i class="fas fa-user-times me-2"></i>Permanently Remove
                                             </button>
                                         </li>
                                         <?php endif; ?>
                                     </ul>
                                 </div>
                             </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        </div>

        <?php if ($students_total_pages > 1): ?>
        <div class="students-pagination-wrap d-flex flex-column flex-md-row align-items-center justify-content-between gap-3">
            <label class="students-page-size" for="studentLimitFilter">
                <span>Show</span>
                <select id="studentLimitFilter" aria-label="Students per page">
                    <option value="12" <?php echo $students_limit === 12 ? 'selected' : ''; ?>>12</option>
                    <option value="24" <?php echo $students_limit === 24 ? 'selected' : ''; ?>>24</option>
                    <option value="48" <?php echo $students_limit === 48 ? 'selected' : ''; ?>>48</option>
                    <option value="96" <?php echo $students_limit === 96 ? 'selected' : ''; ?>>96</option>
                </select>
                <span>per page</span>
            </label>
            <nav class="students-pagination-nav" aria-label="Students pagination">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?php echo $students_page <= 1 ? 'disabled' : ''; ?>">
                            <button type="button" class="page-link js-student-page" data-page="<?php echo max(1, $students_page - 1); ?>" aria-label="Previous page"><i class="fas fa-chevron-left"></i></button>
                        </li>
                        <?php $previousPaginationPage = 0; ?>
                        <?php foreach ($pagination_pages as $p): ?>
                            <?php if ($previousPaginationPage > 0 && $p > $previousPaginationPage + 1): ?>
                                <li class="page-item disabled students-pagination-gap"><span class="page-link">&hellip;</span></li>
                            <?php endif; ?>
                            <li class="page-item <?php echo $p === $students_page ? 'active' : ''; ?>">
                                <button type="button" class="page-link js-student-page" data-page="<?php echo (int)$p; ?>"><?php echo (int)$p; ?></button>
                            </li>
                            <?php $previousPaginationPage = $p; ?>
                        <?php endforeach; ?>
                        <li class="page-item <?php echo $students_page >= $students_total_pages ? 'disabled' : ''; ?>">
                            <button type="button" class="page-link js-student-page" data-page="<?php echo min($students_total_pages, $students_page + 1); ?>" aria-label="Next page"><i class="fas fa-chevron-right"></i></button>
                        </li>
                    </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
</div>
