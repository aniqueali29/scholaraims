<?php
/**
 * FeeInvoiceService - Student Fee Invoices & Challan Lifecycle Management Service
 * ScholarAIMS ERP Finance Module
 *
 * Handles:
 * - Single and bulk fee invoice creation, token generation, challan sequencing
 * - Invoices overview querying, filtering, search, and pagination
 * - Invoice lifecycle operations (delete, bulk delete, bulk mark paid, split installments)
 * - Discount adjustments with proportional line-item allocation
 * - Automated late fee scanning and application
 * - Invoice notifications (email resend, SMS resend with phone normalization)
 * - CSV invoice export with strict formula injection sanitization
 * - Multi-tenant isolation, database transactions, and audit logging
 */

require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/sms_helper.php';
require_once __DIR__ . '/MessagingQueueService.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/AcademicClassService.php';
require_once __DIR__ . '/FeeCatalogService.php';
require_once __DIR__ . '/InvoiceStatusPolicy.php';
require_once __DIR__ . '/FeeConcessionService.php';
require_once __DIR__ . '/AdmissionPaymentGateService.php';
require_once __DIR__ . '/PaymentMethodService.php';
require_once __DIR__ . '/FeePaymentService.php';
require_once __DIR__ . '/FeeCarryForwardService.php';
require_once __DIR__ . '/FeeCollectionReconciliationService.php';
require_once __DIR__ . '/FeeSettingsService.php';

class FeeInvoiceService {
    private const BULK_ACTION_LIMIT = 200;
    private const NOTIFICATION_IDEMPOTENCY_WINDOW_SECONDS = 300;
    private const LEGACY_PACKAGE_TITLE_PATTERN = '^[0-9]+(st|nd|rd|th)[[:space:]]+Year[[:space:]]*-[[:space:]]*(Admission[[:space:]]*&[[:space:]]*Tuition([[:space:]]+Fee)?|Fee[[:space:]]+Package|([0-9]+(st|nd|rd|th)[[:space:]]+)?Installment|Outstanding[[:space:]]+Package[[:space:]]+Balance)$';

    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $instTz;
    private FeeCatalogService $catalogService;
    private FeeConcessionService $concessionService;
    private string $challanSerialPattern = '';

    public function __construct(
        mysqli $conn,
        int $institutionId,
        ?int $activeSessionId = null,
        ?DateTimeZone $instTz = null,
        ?FeeCatalogService $catalogService = null,
        ?FeeConcessionService $concessionService = null
    ) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->instTz = $instTz ?? new DateTimeZone('Asia/Karachi');
        $this->catalogService = $catalogService ?? new FeeCatalogService($this->conn, $this->institutionId);
        $this->concessionService = $concessionService ?? new FeeConcessionService($this->conn, $this->institutionId);
    }

    /** Retain the original challan reference inside the validated historical import transaction. */
    public function createHistoricalInvoice(int $student, string $ref, string $issued, string $due, float $total, int $actor): int {
        if (!$this->activeSessionId || $this->institutionId <= 0 || $actor <= 0 || $total <= 0) {
            throw new DomainException('Invalid historical invoice scope or amount.');
        }
        $title = 'Historical challan ' . $ref;
        $token = bin2hex(random_bytes(32));
        $stmt = $this->conn->prepare('INSERT INTO fee_invoices
            (institution_id,session_id,student_id,consumer_number,title,issued_at,due_date,total_amount,issued_by,token)
            SELECT institution_id,session_id,id,?,?,?,?,?,?,? FROM students
            WHERE institution_id=? AND session_id=? AND id=?');
        $stmt->bind_param('ssssdisiii', $ref, $title, $issued, $due, $total, $actor, $token,
            $this->institutionId, $this->activeSessionId, $student);
        if (!$stmt->execute() || $stmt->affected_rows !== 1) throw new RuntimeException('Historical invoice creation failed.');
        return (int)$stmt->insert_id;
    }

    /**
     * Get next dedicated challan sequence number based on institution scope
     */
    public function getNextChallanSequenceNo(?int $sessionId = null): ?int {
        $stmt = $this->conn->prepare("SELECT challan_sequence_scope, challan_serial_pattern FROM institutions WHERE id = ?");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $settings = $stmt->get_result()->fetch_assoc() ?: [];
        $scope = $settings['challan_sequence_scope'] ?? 'invoice';
        $this->challanSerialPattern = trim((string)($settings['challan_serial_pattern'] ?? ''));
        $stmt->close();

        if ($scope === 'invoice') {
            return null;
        }

        $scope_key = 'inst_' . $this->institutionId;
        if ($scope === 'year') {
            $scope_key = 'year_' . (new DateTime('now', $this->instTz))->format('Y');
        } elseif ($scope === 'session') {
            $sid = $sessionId ?: ($this->activeSessionId ?: 0);
            $scope_key = 'sess_' . $sid;
        }

        $chk = $this->conn->prepare("SELECT next_seq FROM fee_challan_sequences WHERE institution_id = ? AND scope_key = ? FOR UPDATE");
        $chk->bind_param("is", $this->institutionId, $scope_key);
        $chk->execute();
        $res = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($res) {
            $seq = (int)$res['next_seq'];
            $upd = $this->conn->prepare("UPDATE fee_challan_sequences SET next_seq = next_seq + 1 WHERE institution_id = ? AND scope_key = ?");
            $upd->bind_param("is", $this->institutionId, $scope_key);
            if (!$upd->execute() || $upd->affected_rows !== 1) {
                $error = $upd->error;
                $upd->close();
                throw new RuntimeException('Unable to advance the challan sequence. ' . $error);
            }
            $upd->close();
        } else {
            $seq = 1;
            $ins = $this->conn->prepare("INSERT INTO fee_challan_sequences (institution_id, scope_key, next_seq) VALUES (?, ?, 2)");
            $ins->bind_param("is", $this->institutionId, $scope_key);
            if (!$ins->execute() || $ins->affected_rows !== 1) {
                $error = $ins->error;
                $ins->close();
                throw new RuntimeException('Unable to create the challan sequence. ' . $error);
            }
            $ins->close();
        }

        return $seq;
    }

    private function nextRollVoucherNo(int $studentId, string $rollNo, ?int $sessionId): string {
        $base = preg_replace('/[^A-Za-z0-9_-]/', '', preg_replace('/\s+/', '', trim($rollNo)));
        if ($base === '') {
            $base = 'STD' . $studentId;
        }

        $stmt = $this->conn->prepare("SELECT consumer_number FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND session_id <=> ?
            UNION ALL
            SELECT old_consumer_number AS consumer_number FROM fee_voucher_reissues WHERE institution_id = ? AND student_id = ?
            UNION ALL
            SELECT new_consumer_number AS consumer_number FROM fee_voucher_reissues WHERE institution_id = ? AND student_id = ?");
        if (!$stmt) {
            return $base . '_' . time();
        }
        $stmt->bind_param("iiiiiii", $this->institutionId, $studentId, $sessionId, $this->institutionId, $studentId, $this->institutionId, $studentId);
        $stmt->execute();
        $res = $stmt->get_result();
        $max = 0;
        $pattern = '/^' . preg_quote($base, '/') . '_(\d+)$/';
        while ($row = $res->fetch_assoc()) {
            if (preg_match($pattern, (string)($row['consumer_number'] ?? ''), $m)) {
                $max = max($max, (int)$m[1]);
            }
        }
        $stmt->close();

        return $base . '_' . ($max + 1);
    }

    private function nextConsumerNumber(int $studentId, string $rollNo, ?int $sessionId, ?int $sequence): string {
        $rollVoucherNo = $this->nextRollVoucherNo($studentId, $rollNo, $sessionId);
        $pattern = $this->challanSerialPattern;
        if ($sequence === null || $pattern === '' || !preg_match('/\{SEQ(?:_PAD[46])?\}/', $pattern) || str_contains($pattern, '{INVOICE_ID}')) {
            return $rollVoucherNo;
        }

        $now = new DateTimeImmutable('now', $this->instTz);
        return str_replace(
            ['{YEAR_4}', '{YEAR_2}', '{MONTH}', '{STUDENT_ID}', '{CONSUMER_NUMBER}', '{SEQ}', '{SEQ_PAD4}', '{SEQ_PAD6}'],
            [$now->format('Y'), $now->format('y'), $now->format('m'), (string)$studentId, $rollVoucherNo, (string)$sequence, str_pad((string)$sequence, 4, '0', STR_PAD_LEFT), str_pad((string)$sequence, 6, '0', STR_PAD_LEFT)],
            $pattern
        );
    }

    private function resolvePlanDiscount(?int $feePlanId, float $grossAmount): array {
        // A policy configured for a package is an available choice, not a global
        // automatic discount. Student contracts must carry the selected policy ID
        // and immutable snapshot before any discount is applied.
        return [0.0, null];
    }

    private function isValidNewDueDate(string $dueDate): bool {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate, $this->instTz);
        $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
        return $date !== false && $date->format('Y-m-d') === $dueDate && $dueDate >= $today;
    }

    /**
     * Reconcile the derived invoice status without changing money or payment history.
     * Cancelled and exempted invoices are terminal workflow states and stay untouched.
     */
    public function syncOverdueStatuses(): int {
        $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
        $stmt = $this->conn->prepare("UPDATE fee_invoices
            SET status = CASE
                WHEN paid_amount + 0.009 >= total_amount THEN 'paid'
                WHEN due_date < ? THEN 'overdue'
                WHEN paid_amount > 0.009 THEN 'partial'
                ELSE 'unpaid'
            END
            WHERE institution_id = ?
              AND status NOT IN ('cancelled', 'exempted')
              AND status <> CASE
                  WHEN paid_amount + 0.009 >= total_amount THEN 'paid'
                  WHEN due_date < ? THEN 'overdue'
                  WHEN paid_amount > 0.009 THEN 'partial'
                  ELSE 'unpaid'
              END");
        $stmt->bind_param('sis', $today, $this->institutionId, $today);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to synchronize overdue invoice statuses. ' . $error);
        }
        $updated = $stmt->affected_rows;
        $stmt->close();
        return $updated;
    }

    /**
     * Create Single Invoice
     */
    public function createInvoice(int $studentId, string $title, float $amount, string $dueDate, ?int $feePlanId, int $userId, string $userEmail, array $institution, ?array $smsSettings = null, bool $hasActiveTransaction = false, ?array $selectedPlanItemIds = null, ?int $academicYearNo = null, float $presetDiscountAmount = 0.0, ?string $presetDiscountReason = null, ?array $billingContext = null, ?int $structureId = null): array {
        if ($studentId <= 0) return ['status' => 'error', 'message' => 'Please select a valid student'];

        $verify_stmt = $this->conn->prepare("SELECT id, roll_no, session_id, admission_type, class_name, technology_id FROM students WHERE id = ? AND institution_id = ?");
        $verify_stmt->bind_param("ii", $studentId, $this->institutionId);
        $verify_stmt->execute();
        $studentRow = $verify_stmt->get_result()->fetch_assoc();
        if (!$studentRow) {
            $verify_stmt->close();
            return ['status' => 'error', 'message' => 'Invalid student selected'];
        }
        $verify_stmt->close();

        // Admission Lifecycle Status Guard (only when lifecycle schema is installed)
        require_once __DIR__ . '/LifecycleFeature.php';
        if (LifecycleFeature::isAvailable($this->conn)) {
            require_once __DIR__ . '/StudentAdmissionService.php';
            $admSvc = new StudentAdmissionService($this->conn, $this->institutionId);
            $targetSessId = !empty($studentRow['session_id']) ? (int)$studentRow['session_id'] : $this->activeSessionId;
            $admRow = $admSvc->getCurrentAdmissionForContext($studentId, $targetSessId);
            if (!$admRow) {
                return ['status' => 'error', 'message' => 'Invoice creation blocked: no admission exists for the student in the selected academic session.'];
            }
            if ($admRow) {
                $admStatus = strtolower($admRow['status']);
                if (in_array($admStatus, ['cancelled', 'dropped_out', 'completed', 'transferred', 'inactive'], true)) {
                    return ['status' => 'error', 'message' => "Invoice creation blocked: Student admission is '$admStatus'."];
                }
                if ($admStatus === 'frozen') {
                    if (str_contains(strtolower($admRow['remarks'] ?? ''), 'continue_billing') === false) {
                        return ['status' => 'error', 'message' => "Invoice creation blocked: Student admission is currently frozen (billing paused)."];
                    }
                }
            }
        }
        $studentRollNo = (string)($studentRow['roll_no'] ?? '');
        $invoiceSessionId = (int)($studentRow['session_id'] ?? 0);
        if ($invoiceSessionId <= 0) {
            return ['status' => 'error', 'message' => 'The selected student is not linked to a valid academic session.'];
        }
        if ($academicYearNo === null && !empty($studentRow['class_name'])) {
            $yearStmt = $this->conn->prepare("SELECT academic_year_no FROM academic_classes WHERE institution_id = ? AND class_name = ? AND is_active = 1 LIMIT 1");
            if ($yearStmt) {
                $studentClass = (string)$studentRow['class_name'];
                $yearStmt->bind_param("is", $this->institutionId, $studentClass);
                $yearStmt->execute();
                $yearRow = $yearStmt->get_result()->fetch_assoc();
                $yearStmt->close();
                if (!empty($yearRow['academic_year_no'])) {
                    $academicYearNo = (int)$yearRow['academic_year_no'];
                }
            }
        }

        $planItems = [];
        $plan_data = null;
        $standaloneHeadId = null;
        $standaloneHeadCode = null;
        $standaloneHeadCategory = null;
        $contextAssignmentId = !empty($billingContext['assignment_id']) ? (int)$billingContext['assignment_id'] : null;
        $createImplicitAssignment = false;

        if ($feePlanId && $feePlanId > 0) {
            $activePlanSql = $contextAssignmentId ? '' : ' AND is_active = 1';
            $p_stmt = $this->conn->prepare("SELECT name, total_amount, plan_type FROM fee_plans WHERE id = ? AND institution_id = ?{$activePlanSql}");
            $p_stmt->bind_param("ii", $feePlanId, $this->institutionId);
            $p_stmt->execute();
            $plan_data = $p_stmt->get_result()->fetch_assoc();
            $p_stmt->close();
            if (!$plan_data) {
                return ['status' => 'error', 'message' => 'Invalid fee package selected'];
            }

            $submittedUniqueIds = null;
            if ($selectedPlanItemIds !== null) {
                $submittedUniqueIds = array_values(array_unique(array_filter(array_map('intval', $selectedPlanItemIds), fn($id) => $id > 0)));
                if (empty($submittedUniqueIds)) {
                    return ['status' => 'error', 'message' => 'Please select at least one fee package item'];
                }
            }

            $piStmt = $this->conn->prepare("SELECT pi.id, pi.fee_head_id, pi.label, pi.amount, pi.academic_year_no, pi.sort_order, fh.head_code, fh.category_type AS head_category
                                            FROM fee_plan_items pi
                                            JOIN fee_plans fp ON pi.plan_id = fp.id
                                            LEFT JOIN fee_heads fh ON pi.fee_head_id = fh.id AND fh.institution_id = fp.institution_id
                                            WHERE pi.plan_id = ? AND fp.institution_id = ?
                                            ORDER BY pi.sort_order ASC, pi.id ASC");
            if (!$piStmt) {
                return ['status' => 'error', 'message' => 'Failed to prepare fee package items query: ' . $this->conn->error];
            }
            $piStmt->bind_param("ii", $feePlanId, $this->institutionId);
            $piStmt->execute();
            $piRes = $piStmt->get_result();

            $filterIds = ($submittedUniqueIds !== null) ? array_flip($submittedUniqueIds) : null;

            while ($pir = $piRes->fetch_assoc()) {
                if ($academicYearNo !== null && !empty($pir['academic_year_no']) && (int)$pir['academic_year_no'] !== $academicYearNo) {
                    continue;
                }
                if ($filterIds !== null && !isset($filterIds[(int)$pir['id']])) {
                    continue;
                }
                $planItems[] = $pir;
            }
            $piStmt->close();

            if ($selectedPlanItemIds !== null) {
                if (empty($planItems)) {
                    return ['status' => 'error', 'message' => 'Please select at least one fee package item'];
                }
                if (count($planItems) !== count($submittedUniqueIds)) {
                    return ['status' => 'error', 'message' => 'One or more selected fee package items are invalid or not applicable'];
                }
            } else {
                if (empty($planItems)) {
                    return ['status' => 'error', 'message' => 'Selected fee package has no applicable fee items'];
                }
            }
            $title = $plan_data['name'];
            $amount = round((float)array_sum(array_column($planItems, 'amount')), 2);
        }

        $grossAmount = round($amount, 2);
        $discountAmount = round(min(max(0.0, $presetDiscountAmount), max(0.0, $grossAmount)), 2);
        $discountReason = $discountAmount > 0 ? ($presetDiscountReason ?: 'Fee concession') : null;

        if ($discountAmount <= 0) {
            [$discountAmount, $discountReason] = $this->resolvePlanDiscount($feePlanId, $grossAmount);
        }
        if ($discountAmount <= 0 && $plan_data) {
            $pType = strtolower((string)($plan_data['plan_type'] ?? ''));
            $pName = strtolower((string)($plan_data['name'] ?? ''));
            $isScholarship = ($pType === 'scholarship' || str_contains($pName, 'scholarship'));
            $isTuition = (!$isScholarship && ($pType === 'tuition' || str_contains($pName, 'tuition')));

            if ($isTuition) {
                $saStmt = $this->conn->prepare("
                    SELECT concession_type FROM student_admissions
                    WHERE student_id = ? AND institution_id = ? AND academic_session_id = ? AND status = 'active'
                    ORDER BY id DESC LIMIT 1
                ");
                if ($saStmt) {
                    $saStmt->bind_param("iii", $studentId, $this->institutionId, $invoiceSessionId);
                    $saStmt->execute();
                    $saRow = $saStmt->get_result()->fetch_assoc();
                    $saStmt->close();
                    $conc = trim((string)($saRow['concession_type'] ?? ''));
                    $rate = match($conc) {
                        'Quarter' => 0.25,
                        'Half'    => 0.50,
                        'Full'    => 0.75,
                        default   => 0.0
                    };
                    if ($rate > 0) {
                        $discountAmount = round(min($grossAmount * $rate, $grossAmount), 2);
                        $discountReason = "{$conc} Freeship concession";
                    }
                }
            }
        } elseif ($structureId !== null && $structureId > 0) {
            $templateStmt = $this->conn->prepare("SELECT fs.title, fs.amount, fs.fee_head_id, fh.head_code, fh.category_type
                FROM fee_structures fs
                LEFT JOIN fee_heads fh ON fh.id = fs.fee_head_id AND fh.institution_id = fs.institution_id AND fh.is_active = 1
                LEFT JOIN technologies st ON st.id = ?
                WHERE fs.id = ? AND fs.institution_id = ? AND fs.is_active = 1 AND fs.amount > 0
                  AND (fs.class_name IS NULL OR fs.class_name = '' OR TRIM(fs.class_name) = TRIM(?))
                  AND (fs.technology_id IS NULL OR fs.technology_id = ?)
                  AND (fs.department_id IS NULL OR fs.department_id = st.dept_id)
                LIMIT 1");
            if (!$templateStmt) return ['status' => 'error', 'message' => 'Unable to validate the selected one-off template'];
            $studentTechnologyId = !empty($studentRow['technology_id']) ? (int)$studentRow['technology_id'] : 0;
            $studentClassName = (string)($studentRow['class_name'] ?? '');
            $templateStmt->bind_param('iiisi', $studentTechnologyId, $structureId, $this->institutionId, $studentClassName, $studentTechnologyId);
            $templateStmt->execute();
            $template = $templateStmt->get_result()->fetch_assoc();
            $templateStmt->close();
            if (!$template) return ['status' => 'error', 'message' => 'The selected one-off template is inactive, unpriced, or not applicable to this student'];
            if (empty($template['fee_head_id']) || empty($template['head_code'])) {
                return ['status' => 'error', 'message' => 'The selected one-off template must be linked to an active fee head'];
            }
            $title = (string)$template['title'];
            $amount = (float)$template['amount'];
            $standaloneHeadId = (int)$template['fee_head_id'];
            $standaloneHeadCode = (string)$template['head_code'];
            $standaloneHeadCategory = (string)$template['category_type'];
        } else {
            // Legacy/manual one-off charges retain a stable reporting identity.
            // Exact catalogue titles win; otherwise they are explicitly marked
            // as OTHER_LEGACY instead of inventing a new head from free text.
            $headStmt = $this->conn->prepare("SELECT id, head_code, category_type FROM fee_heads
                WHERE institution_id = ? AND is_active = 1
                  AND (title = ? OR head_code = 'OTHER_LEGACY')
                ORDER BY title = ? DESC, head_code = 'OTHER_LEGACY' DESC LIMIT 1");
            if ($headStmt) {
                $headStmt->bind_param('iss', $this->institutionId, $title, $title);
                $headStmt->execute();
                $manualHead = $headStmt->get_result()->fetch_assoc();
                $headStmt->close();
                if ($manualHead) {
                    $standaloneHeadId = (int)$manualHead['id'];
                    $standaloneHeadCode = (string)$manualHead['head_code'];
                    $standaloneHeadCategory = (string)$manualHead['category_type'];
                }
            }
        }
        if ($discountAmount > 0) {
            $amount = round(max(0.0, $grossAmount - $discountAmount), 2);
        }

        // Backward-compatible service callers may still submit a package ID without
        // the modern assignment context. Never create an uncontracted package invoice:
        // attach it to the one active student contract, or create that contract in the
        // same transaction as the first charge. The contract cap then governs every
        // later date/selection instead of the old due-date-only duplicate check.
        if ($feePlanId && !$contextAssignmentId) {
            $activeAssignment = $this->conn->prepare("SELECT id FROM student_fee_plan_assignments
                WHERE institution_id = ? AND student_id = ? AND session_id = ? AND fee_plan_id = ?
                  AND status = 'active' AND contract_net_amount IS NOT NULL
                LIMIT 2");
            if (!$activeAssignment) return ['status' => 'error', 'message' => 'Unable to verify the student fee contract.'];
            $activeAssignment->bind_param('iiii', $this->institutionId, $studentId, $invoiceSessionId, $feePlanId);
            $activeAssignment->execute();
            $assignmentRows = $activeAssignment->get_result()->fetch_all(MYSQLI_ASSOC);
            $activeAssignment->close();
            if (count($assignmentRows) > 1) return ['status' => 'error', 'message' => 'Multiple active fee contracts require finance review before billing.'];
            if ($assignmentRows) {
                $contextAssignmentId = (int)$assignmentRows[0]['id'];
            } else {
                $createImplicitAssignment = true;
            }
            $periodSource = $selectedPlanItemIds === null ? 'all' : implode(',', array_values(array_unique(array_map('intval', $selectedPlanItemIds))));
            $billingContext = [
                'assignment_id' => $contextAssignmentId,
                // VARCHAR(32) leaves 14 characters after manual:YYYY-MM-DD:.
                // Match the prefix already stored by installations that truncated longer keys.
                'billing_period_key' => 'manual:' . $dueDate . ':' . substr(hash('sha256', $periodSource), 0, 14),
                'charge_amount' => $amount,
                'title' => $title,
            ];
        }

        $assignmentId = $contextAssignmentId;
        $billingPeriodKey = trim((string)($billingContext['billing_period_key'] ?? '')) ?: null;
        $chargeScope = ($assignmentId || $createImplicitAssignment) ? 'package' : 'standalone';
        if ($chargeScope === 'standalone' && in_array($standaloneHeadCategory, ['tuition', 'tuition_academic'], true)) {
            $hold = $this->conn->prepare("SELECT id FROM student_fee_plan_assignments
                WHERE institution_id = ? AND student_id = ? AND session_id = ? AND status = 'active'
                  AND financial_purpose = 'tuition' AND billing_mode = 'installments' AND next_due_date IS NULL LIMIT 1");
            if (!$hold) return ['status' => 'error', 'message' => 'Unable to verify tuition billing eligibility.'];
            $hold->bind_param('iii', $this->institutionId, $studentId, $invoiceSessionId);
            $hold->execute();
            $tuitionHeld = (bool)$hold->get_result()->fetch_assoc();
            $hold->close();
            if ($tuitionHeld) return ['status' => 'error', 'message' => 'Tuition billing starts after the admission balance is paid.'];
        }
        $installmentNo = !empty($billingContext['installment_no']) ? (int)$billingContext['installment_no'] : null;
        $installmentCount = !empty($billingContext['installment_count']) ? (int)$billingContext['installment_count'] : null;
        if ($assignmentId) {
            $assignmentCheck = $this->conn->prepare("SELECT a.id, a.session_id, a.contract_gross_amount, a.contract_discount_amount, a.contract_net_amount, a.discount_policy_snapshot,
                    COALESCE((SELECT SUM(fi.total_amount) FROM fee_invoices fi
                        WHERE fi.institution_id = a.institution_id AND fi.fee_assignment_id = a.id
                          AND fi.status NOT IN ('cancelled','exempted')), 0)
                    + COALESCE((SELECT SUM(fii.amount - fii.discount_amount)
                        FROM fee_invoice_items fii
                        JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                        WHERE fii.institution_id = a.institution_id AND fii.fee_assignment_id = a.id
                          AND legacy.fee_assignment_id IS NULL
                          AND legacy.status NOT IN ('cancelled','exempted')), 0) AS issued_total,
                    COALESCE((SELECT SUM(fi.discount_amount) FROM fee_invoices fi
                        WHERE fi.institution_id = a.institution_id AND fi.fee_assignment_id = a.id
                          AND fi.status NOT IN ('cancelled','exempted')), 0)
                    + COALESCE((SELECT SUM(fii.discount_amount)
                        FROM fee_invoice_items fii
                        JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                        WHERE fii.institution_id = a.institution_id AND fii.fee_assignment_id = a.id
                          AND legacy.fee_assignment_id IS NULL
                          AND legacy.status NOT IN ('cancelled','exempted')), 0) AS issued_discount
                FROM student_fee_plan_assignments a
                WHERE a.id = ? AND a.institution_id = ? AND a.student_id = ? AND a.fee_plan_id = ? AND a.status = 'active'
                LIMIT 1");
            $assignmentCheck->bind_param('iiii', $assignmentId, $this->institutionId, $studentId, $feePlanId);
            $assignmentCheck->execute();
            $assignmentRow = $assignmentCheck->get_result()->fetch_assoc();
            $assignmentCheck->close();
            if (!$assignmentRow || $billingPeriodKey === null) {
                return ['status' => 'error', 'message' => 'Invalid package billing arrangement.'];
            }
            $invoiceSessionId = (int)$assignmentRow['session_id'];
            if ($invoiceSessionId <= 0) {
                return ['status' => 'error', 'message' => 'The package assignment is not linked to a valid academic session.'];
            }

            $chargeAmount = round((float)($billingContext['charge_amount'] ?? 0), 2);
            $fullyDiscounted = (float)$assignmentRow['contract_net_amount'] <= 0.009
                && (float)$assignmentRow['contract_discount_amount'] > 0;
            $remainingUnbilled = round(max(0, (float)$assignmentRow['contract_net_amount'] - (float)$assignmentRow['issued_total']), 2);
            if (($chargeAmount <= 0 && !$fullyDiscounted) || $chargeAmount > $remainingUnbilled + 0.009) {
                return ['status' => 'error', 'message' => 'Package charge amount exceeds the remaining contract amount.'];
            }
            $amount = $chargeAmount;
            $remainingDiscount = round(max(0, (float)$assignmentRow['contract_discount_amount'] - (float)$assignmentRow['issued_discount']), 2);
            $discountAmount = 0.0;
            if ($remainingDiscount > 0) {
                $snapshot = json_decode((string)($assignmentRow['discount_policy_snapshot'] ?? ''), true);
                if (($snapshot['adjustment_mode'] ?? '') === 'future_amendment' && isset($snapshot['rate']) && (float)$snapshot['rate'] < 1) {
                    $rate = max(0.0, (float)$snapshot['rate']);
                    $discountAmount = $chargeAmount + 0.009 >= $remainingUnbilled
                        ? $remainingDiscount
                        : round($chargeAmount * $rate / max(.01, 1 - $rate), 2);
                } else {
                    $discountAmount = $chargeAmount + 0.009 >= $remainingUnbilled
                        ? $remainingDiscount
                        : round(((float)$assignmentRow['contract_discount_amount'] * $chargeAmount) / max(0.01, (float)$assignmentRow['contract_net_amount']), 2);
                }
                $discountAmount = min($remainingDiscount, max(0.0, $discountAmount));
            }
            $grossAmount = round($chargeAmount + $discountAmount, 2);
            $discountReason = null;
            if ($discountAmount > 0) {
                $snapshot = json_decode((string)($assignmentRow['discount_policy_snapshot'] ?? ''), true);
                $discountReason = trim((string)($snapshot['reason'] ?? $snapshot['name'] ?? 'Assigned payment discount'));
            }
            if (!empty($billingContext['title'])) {
                $title = mb_substr(trim((string)$billingContext['title']), 0, 255);
            }
        }

        if (empty($title) || strlen($title) > 255) return ['status' => 'error', 'message' => 'Invoice title is required (max 255 chars)'];
        $fullyWaived = $amount <= 0.009 && $grossAmount > 0 && $discountAmount + 0.009 >= $grossAmount;
        if (($amount <= 0 && !$fullyWaived) || $amount > 10000000) return ['status' => 'error', 'message' => 'Amount must be between 0 and 10,000,000'];

        $isInternalScheduledCharge = $hasActiveTransaction && $contextAssignmentId !== null;
        $parsedDueDate = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate, $this->instTz);
        $hasValidDueDate = $parsedDueDate !== false && $parsedDueDate->format('Y-m-d') === $dueDate;
        if ((!$isInternalScheduledCharge && !$this->isValidNewDueDate($dueDate)) || ($isInternalScheduledCharge && !$hasValidDueDate)) {
            return ['status' => 'error', 'message' => 'Due date must be today or a future date.'];
        }

        if ($assignmentId && $billingPeriodKey !== null) {
            $duplicate = $this->conn->prepare("SELECT id FROM fee_invoices
                WHERE institution_id = ? AND fee_assignment_id = ? AND billing_period_key = ?
                  AND status <> 'cancelled' LIMIT 1");
            $duplicate->bind_param('iis', $this->institutionId, $assignmentId, $billingPeriodKey);
            $duplicate->execute();
            $duplicateId = (int)($duplicate->get_result()->fetch_assoc()['id'] ?? 0);
            $duplicate->close();
            if ($duplicateId > 0) {
                return ['status' => 'error', 'message' => "This package billing period already has invoice #$duplicateId."];
            }
        }

        $token = bin2hex(random_bytes(32));

        if (!$hasActiveTransaction) {
            $this->conn->begin_transaction();
        }
        try {
            if ($createImplicitAssignment) {
                $planContractGross = round(max($grossAmount, (float)($plan_data['total_amount'] ?? 0)), 2);
                $planContractNet = $planContractGross;
                $purpose = match (strtolower((string)($plan_data['plan_type'] ?? ''))) {
                    'admission' => 'admission',
                    'tuition', 'scholarship' => 'tuition',
                    default => 'other',
                };
                $admissionId = isset($admRow['id']) ? (int)$admRow['id'] : null;
                $assignmentInsert = $this->conn->prepare("INSERT INTO student_fee_plan_assignments
                    (institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,
                     academic_year_no,start_date,first_due_date,contract_gross_amount,contract_discount_amount,
                     contract_net_amount,next_installment_no,next_due_date,status)
                    VALUES (?,?,?,?,?,?,'manual',?,?,?, ?,0,?,2,?,'active')");
                if (!$assignmentInsert) throw new RuntimeException('Unable to prepare the student fee contract.');
                $startDate = (new DateTimeImmutable('today', $this->instTz))->format('Y-m-d');
                $assignmentInsert->bind_param(
                    'iiiiisissdds',
                    $this->institutionId,
                    $invoiceSessionId,
                    $admissionId,
                    $studentId,
                    $feePlanId,
                    $purpose,
                    $academicYearNo,
                    $startDate,
                    $dueDate,
                    $planContractGross,
                    $planContractNet,
                    $dueDate
                );
                if (!$assignmentInsert->execute() || $assignmentInsert->affected_rows !== 1) {
                    $error = $assignmentInsert->error;
                    $assignmentInsert->close();
                    throw new RuntimeException('Unable to create the student fee contract. ' . $error);
                }
                $assignmentId = (int)$this->conn->insert_id;
                $assignmentInsert->close();
            }
            // Legacy service callers retain a NULL header assignment for backward
            // compatibility, but every line item is immutably linked to the new
            // contract. Contract issued-total queries already treat this as the
            // canonical legacy linkage, so later billing remains capped.
            $invoiceAssignmentId = $createImplicitAssignment ? null : $assignmentId;
            $challan_seq = $this->getNextChallanSequenceNo($invoiceSessionId);
            $consumer_number = $this->nextConsumerNumber($studentId, $studentRollNo, $invoiceSessionId, $challan_seq);
            $invoiceStatus = $fullyWaived ? 'exempted' : 'unpaid';
            $stmt = $this->conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, fee_assignment_id, billing_period_key, charge_scope, installment_no, installment_count, academic_year_no, title, due_date, total_amount, discount_amount, discount_reason, status, paid_amount, consumer_number, challan_sequence_no, token, email_sent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, 0)");
            $stmt->bind_param("iiiiissiiissddsssis", $this->institutionId, $invoiceSessionId, $studentId, $feePlanId, $invoiceAssignmentId, $billingPeriodKey, $chargeScope, $installmentNo, $installmentCount, $academicYearNo, $title, $dueDate, $amount, $discountAmount, $discountReason, $invoiceStatus, $consumer_number, $challan_seq, $token);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new Exception($stmt->error, $this->conn->errno);
            }
            $new_invoice_id = $this->conn->insert_id;
            $stmt->close();

            $itemInsStmt = $this->conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_plan_item_id, fee_head_id, fee_assignment_id, fee_head_code, fee_head_title, category_type, amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$itemInsStmt) {
                throw new Exception("Failed to prepare invoice items insert statement: " . $this->conn->error);
            }

            if (!empty($planItems)) {
                $planSum = floatval(array_sum(array_column($planItems, 'amount')));
                $totalAllocated = 0.0;
                $itemCount = count($planItems);

                foreach ($planItems as $idx => $pItem) {
                    $isLast = ($idx === $itemCount - 1);
                    $rawAmt = floatval($pItem['amount']);

                    if ($planSum <= 0 || $grossAmount == $planSum) {
                        $itemAmt = $rawAmt;
                    } else {
                        $itemAmt = $isLast ? round($grossAmount - $totalAllocated, 2) : round(($rawAmt / $planSum) * $grossAmount, 2);
                    }
                    $totalAllocated += $itemAmt;
                    $itemCategory = !empty($pItem['head_category']) ? $pItem['head_category'] : FeeCatalogService::classifyFeeCategory($pItem['label']);
                    $planItemId = (int)$pItem['id'];
                    $feeHeadId = !empty($pItem['fee_head_id']) ? (int)$pItem['fee_head_id'] : null;
                    $feeHeadCode = !empty($pItem['head_code']) ? (string)$pItem['head_code'] : null;
                    $sortOrder = (int)($pItem['sort_order'] ?? $idx);

                    $itemInsStmt->bind_param("iiiiisssdi", $this->institutionId, $new_invoice_id, $planItemId, $feeHeadId, $assignmentId, $feeHeadCode, $pItem['label'], $itemCategory, $itemAmt, $sortOrder);
                    if (!$itemInsStmt->execute() || $itemInsStmt->affected_rows !== 1) {
                        throw new RuntimeException('Unable to create an invoice line item. ' . $itemInsStmt->error);
                    }
                }
            } else {
                $itemCategory = $standaloneHeadCategory ?: FeeCatalogService::classifyFeeCategory($title);
                $nullPlanItemId = null;
                $zeroSort = 0;
                $itemInsStmt->bind_param("iiiiisssdi", $this->institutionId, $new_invoice_id, $nullPlanItemId, $standaloneHeadId, $assignmentId, $standaloneHeadCode, $title, $itemCategory, $grossAmount, $zeroSort);
                if (!$itemInsStmt->execute() || $itemInsStmt->affected_rows !== 1) {
                    throw new RuntimeException('Unable to create the invoice line item. ' . $itemInsStmt->error);
                }
            }
            $itemInsStmt->close();
            if ($discountAmount > 0) {
                $this->concessionService->allocateInvoiceDiscountToItems($new_invoice_id, $discountAmount);
            }

            $get_sname = $this->conn->prepare("SELECT name FROM students WHERE id = ? AND institution_id = ?");
            $get_sname->bind_param("ii", $studentId, $this->institutionId);
            $get_sname->execute();
            $s_name = $get_sname->get_result()->fetch_assoc()['name'] ?? 'Unknown Student';
            $get_sname->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_CREATE", "Created invoice #$new_invoice_id for $s_name (Student ID: $studentId) (Amount: $amount)");
            $delivery = ['status' => 'skipped', 'accepted' => false, 'message' => 'Notification is owned by the enclosing transaction.'];
            if (!$hasActiveTransaction) {
                $e_stmt = $this->conn->prepare("SELECT s.id, s.name, s.parent_phone, s.class_name, s.section, COALESCE(NULLIF(u.email, ''), s.email) as email FROM students s LEFT JOIN users u ON u.id = (SELECT u2.id FROM users u2 WHERE u2.institution_id = s.institution_id AND u2.role = 'student' AND u2.username IN (s.username, s.roll_no) ORDER BY (u2.username = s.username) DESC, u2.id DESC LIMIT 1) WHERE s.id = ? AND s.institution_id = ?");
                $e_stmt->bind_param("ii", $studentId, $this->institutionId);
                $e_stmt->execute();
                $e_row = $e_stmt->get_result()->fetch_assoc();
                $e_stmt->close();

                if ($e_row && !empty($e_row['email'])) {
                    $delivery = EmailService::sendFeeInvoice(
                        $this->institutionId,
                        $e_row['email'],
                        $e_row['name'],
                        $title,
                        $amount,
                        $dueDate,
                        $consumer_number,
                        $institution['institution_name'] ?? 'Your Institution',
                        'N/A',
                        null,
                        [
                            'business_type' => 'fee_invoice',
                            'business_id' => (string)$new_invoice_id,
                            'transactional_outbox' => true,
                        ]
                    );
                    if (($delivery['status'] ?? '') === 'failed') {
                        throw new RuntimeException('Invoice notification could not be staged for delivery.');
                    }
                }
                if (!$this->conn->commit()) {
                    throw new RuntimeException('Unable to commit the invoice.');
                }
                $delivery = EmailService::dispatchStagedResult($this->institutionId, $delivery);
            }

            return ['status' => 'success', 'message' => 'Invoice created successfully', 'invoice_id' => $new_invoice_id, 'email_delivery' => $delivery];
        } catch (Throwable $e) {
            if (!$hasActiveTransaction) {
                $this->conn->rollback();
            }
            if ($e->getCode() === 1062 || strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return ['status' => 'error', 'message' => 'Duplicate Entry: This student already has an invoice with this title and due date.'];
            }
            error_log('Invoice creation failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to create the invoice. No financial records were changed.'];
        }
    }

    /**
     * Create a one-time fee invoice/voucher for student lifecycle transfer actions.
     * Does NOT create or require a recurring fee plan package.
     */
    public function createLifecycleTransferInvoice(
        int $studentId,
        ?int $sessionId,
        string $title,
        float $amount,
        int $userId,
        string $userEmail = '',
        bool $hasActiveTransaction = true,
        ?string $dueDate = null
    ): array {
        if ($studentId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid student specified for transfer voucher.'];
        }
        if ($amount <= 0) {
            return ['status' => 'error', 'message' => 'Transfer fee amount must be greater than zero.'];
        }

        // Verify student exists within this tenant
        $verifyStmt = $this->conn->prepare("SELECT id, roll_no, session_id, name, class_name FROM students WHERE id = ? AND institution_id = ?");
        if (!$verifyStmt) {
            return ['status' => 'error', 'message' => 'Failed to prepare student verification: ' . $this->conn->error];
        }
        $verifyStmt->bind_param("ii", $studentId, $this->institutionId);
        $verifyStmt->execute();
        $studentRow = $verifyStmt->get_result()->fetch_assoc();
        $verifyStmt->close();

        if (!$studentRow) {
            return ['status' => 'error', 'message' => 'Student record not found in this institution.'];
        }

        $targetSessionId = $sessionId ?: (!empty($studentRow['session_id']) ? (int)$studentRow['session_id'] : $this->activeSessionId);
        $studentRollNo = (string)($studentRow['roll_no'] ?? '');

        // Resolve academic year number if available
        $academicYearNo = null;
        if (!empty($studentRow['class_name'])) {
            $yearStmt = $this->conn->prepare("SELECT academic_year_no FROM academic_classes WHERE institution_id = ? AND class_name = ? AND is_active = 1 LIMIT 1");
            if ($yearStmt) {
                $studentClass = (string)$studentRow['class_name'];
                $yearStmt->bind_param("is", $this->institutionId, $studentClass);
                $yearStmt->execute();
                $yearRow = $yearStmt->get_result()->fetch_assoc();
                $yearStmt->close();
                if (!empty($yearRow['academic_year_no'])) {
                    $academicYearNo = (int)$yearRow['academic_year_no'];
                }
            }
        }

        if (empty($dueDate)) {
            $defaults = (new FeeSettingsService($this->conn, $this->institutionId))->getDueDateDefaults($this->instTz);
            $dueDate = stripos($title, 'technology') !== false
                ? $defaults['technology_transfer_due_date']
                : $defaults['shift_transfer_due_date'];
        }
        if (!$this->isValidNewDueDate($dueDate)) {
            return ['status' => 'error', 'message' => 'Transfer invoice due date must be today or a future date.'];
        }

        $token = bin2hex(random_bytes(32));

        if (!$hasActiveTransaction) {
            $this->conn->begin_transaction();
        }

        try {
            $challan_seq = $this->getNextChallanSequenceNo($targetSessionId);
            $consumer_number = $this->nextConsumerNumber($studentId, $studentRollNo, $targetSessionId, $challan_seq);

            $stmt = $this->conn->prepare("
                INSERT INTO fee_invoices (
                    institution_id, session_id, student_id, fee_plan_id, academic_year_no,
                    title, due_date, total_amount, discount_amount, discount_reason,
                    status, paid_amount, consumer_number, challan_sequence_no, token, email_sent
                ) VALUES (?, ?, ?, NULL, ?, ?, ?, ?, 0.00, NULL, 'unpaid', 0.00, ?, ?, ?, 0)
            ");
            if (!$stmt) {
                throw new Exception("Failed to prepare fee invoice statement: " . $this->conn->error);
            }
            $stmt->bind_param(
                "iiiissdsis",
                $this->institutionId,
                $targetSessionId,
                $studentId,
                $academicYearNo,
                $title,
                $dueDate,
                $amount,
                $consumer_number,
                $challan_seq,
                $token
            );

            if (!$stmt->execute()) {
                throw new Exception("Failed to insert transfer fee invoice: " . $stmt->error);
            }
            $newInvoiceId = (int)$this->conn->insert_id;
            $stmt->close();

            // Insert a classified line item using the configured one-off template.
            $feeHeadId = null;
            $feeHeadCode = null;
            $itemCategory = FeeCatalogService::classifyFeeCategory($title);
            $headStmt = $this->conn->prepare("SELECT fh.id, fh.head_code, fh.category_type
                FROM fee_structures fs
                JOIN fee_heads fh ON fh.id = fs.fee_head_id AND fh.institution_id = fs.institution_id
                WHERE fs.institution_id = ? AND fs.title = ? LIMIT 1");
            if ($headStmt) {
                $headStmt->bind_param('is', $this->institutionId, $title);
                $headStmt->execute();
                $head = $headStmt->get_result()->fetch_assoc();
                $headStmt->close();
                if ($head) {
                    $feeHeadId = (int)$head['id'];
                    $feeHeadCode = (string)$head['head_code'];
                    $itemCategory = (string)$head['category_type'];
                }
            }
            $itemStmt = $this->conn->prepare("
                INSERT INTO fee_invoice_items (
                    institution_id, invoice_id, fee_plan_item_id, fee_head_id, fee_head_code, fee_head_title,
                    category_type, amount, discount_amount, paid_amount, sort_order
                ) VALUES (?, ?, NULL, ?, ?, ?, ?, ?, 0.00, 0.00, 0)
            ");
            if (!$itemStmt) {
                throw new Exception("Failed to prepare fee invoice items statement: " . $this->conn->error);
            }
            $itemStmt->bind_param(
                "iiisssd",
                $this->institutionId,
                $newInvoiceId,
                $feeHeadId,
                $feeHeadCode,
                $title,
                $itemCategory,
                $amount
            );

            if (!$itemStmt->execute() || $itemStmt->affected_rows !== 1) {
                throw new Exception("Failed to insert transfer fee invoice line item: " . $itemStmt->error);
            }
            $itemStmt->close();

            if (!empty($userEmail)) {
                logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_CREATE", "Created transfer fee invoice #$newInvoiceId ($title) for {$studentRow['name']} (Amount: $amount)");
            }

            if (!$hasActiveTransaction) {
                if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the transfer fee invoice.');
            }

            require_once __DIR__ . '/url_helpers.php';
            $printUrl = getAppBaseUrl() . 'print-challan?token=' . rawurlencode($token);

            return [
                'status' => 'success',
                'invoice_id' => $newInvoiceId,
                'token' => $token,
                'consumer_number' => $consumer_number,
                'print_url' => $printUrl
            ];
        } catch (Throwable $e) {
            if (!$hasActiveTransaction) {
                $this->conn->rollback();
            }
            if ($e->getCode() === 1062 || str_contains($e->getMessage(), 'Duplicate entry')) {
                return ['status' => 'error', 'message' => 'Duplicate Entry: This student already has an invoice with this title and due date.'];
            }
            error_log('Transfer fee invoice creation failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to create the transfer fee invoice. No financial records were changed.'];
        }
    }

    /**
     * Search Students for Quick Invoice
     */
    public function searchStudents(string $query): array {
        $q = substr(trim($query), 0, 100);
        if (strlen($q) < 1) return [];

        $sessionId = $this->activeSessionId ?? -1;
        $stmt = $this->conn->prepare("SELECT s.id, s.name,
                                       COALESCE(sa.class_name, s.class_name) AS class_name,
                                       COALESCE(sa.roll_number, s.roll_no) AS roll_number,
                                       t.name AS tech_name
                                FROM students s
                                LEFT JOIN student_admissions sa ON sa.id = (
                                    SELECT sa2.id
                                    FROM student_admissions sa2
                                    WHERE sa2.institution_id = s.institution_id
                                      AND sa2.student_id = s.id
                                      AND sa2.status IN ('active', 'pending_payment', 'pending_confirmation')
                                    ORDER BY sa2.id DESC
                                    LIMIT 1
                                )
                                LEFT JOIN technologies t ON COALESCE(sa.technology_id, s.technology_id) = t.id AND EXISTS (
                                    SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
                                )
                                WHERE s.institution_id = ?
                                  AND (
                                      (sa.id IS NOT NULL AND (? <= 0 OR sa.academic_session_id = ?))
                                      OR (
                                          sa.id IS NULL
                                          AND s.status = 'active'
                                          AND NOT EXISTS (
                                              SELECT 1 FROM student_admissions sa_check
                                              WHERE sa_check.institution_id = s.institution_id
                                                AND sa_check.student_id = s.id
                                          )
                                          AND (? <= 0 OR s.session_id = ?)
                                      )
                                  )
                                  AND (s.name LIKE ? OR COALESCE(sa.roll_number, s.roll_no) LIKE ? OR s.roll_no LIKE ?)
                                ORDER BY s.name, roll_number
                                LIMIT 15");
        $search = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
        $stmt->bind_param("iiiiisss", $this->institutionId, $sessionId, $sessionId, $sessionId, $sessionId, $search, $search, $search);
        $stmt->execute();
        $res = $stmt->get_result();
        $results = [];
        while ($row = $res->fetch_assoc()) $results[] = $row;
        $stmt->close();
        return $results;
    }

    /**
     * Find Invoice by Reference (Voucher ID or Consumer #)
     */
    public function findInvoiceByRef(string $ref, bool $includePaid = false): array {
        $ref = strtoupper(trim($ref));
        if (preg_match('/^F-\d{5,}$/', $ref)) {
            $emergency = $this->conn->prepare("SELECT i.id,i.student_id,i.title,i.due_date,i.total_amount,i.paid_amount,i.status,i.consumer_number,i.token,s.name student_name,s.class_name,s.roll_no,a.amount applied_amount,p.id payment_id
                FROM emergency_receipts r
                JOIN student_fee_credits c ON c.emergency_receipt_id=r.id AND c.institution_id=r.institution_id
                JOIN student_fee_credit_applications a ON a.credit_id=c.id AND a.institution_id=c.institution_id AND a.reversed_at IS NULL
                JOIN fee_payments p ON p.id=a.fee_payment_id AND p.institution_id=a.institution_id AND p.status='captured'
                JOIN fee_invoices i ON i.id=p.invoice_id AND i.institution_id=p.institution_id
                JOIN students s ON s.id=i.student_id AND s.institution_id=i.institution_id
                WHERE r.institution_id=? AND r.receipt_code=? ORDER BY a.id");
            $emergency->bind_param('is',$this->institutionId,$ref);
            $emergency->execute(); $linkedRows=$emergency->get_result()->fetch_all(MYSQLI_ASSOC); $emergency->close();
            if ($linkedRows) {
                $selected=null;
                foreach ($linkedRows as &$linked) {
                    $balance=(float)$linked['total_amount']-(float)$linked['paid_amount'];
                    $linked['status']=$balance<=0.009?'paid':((float)$linked['paid_amount']>0.009?'partial':'unpaid');
                    if ($selected === null && ($includePaid || $linked['status'] !== 'paid')) $selected=$linked;
                }
                unset($linked);
                if ($selected === null) {
                    $numbers=implode(', ',array_values(array_unique(array_column($linkedRows,'consumer_number'))));
                    return ['status'=>'error','message'=>"Emergency voucher {$ref} is already fully applied across official voucher(s): {$numbers}.",'emergency_allocations'=>$linkedRows];
                }
                return ['status'=>'success','invoice'=>$selected,'emergency_voucher'=>$ref,'emergency_allocations'=>$linkedRows];
            }
            return ['status'=>'error','message'=>'Emergency voucher found, but it has not yet been connected to an official fee invoice. Reconcile it from Emergency Receipts using its validation code and roll number.'];
        }
        $searchId = preg_match('/^#?\d+$/', $ref) ? (int)ltrim($ref, '#') : 0;
        $stmt = $this->conn->prepare("SELECT i.id, i.student_id, i.title, i.due_date, i.total_amount, i.paid_amount, i.status, i.consumer_number, i.token, s.name as student_name, s.class_name, s.roll_no
                FROM fee_invoices i
                JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                WHERE i.institution_id = ? AND (i.id = ? OR i.consumer_number = ?)");
        $stmt->bind_param("iis", $this->institutionId, $searchId, $ref);
        $stmt->execute();
        $inv = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($inv) {
            if (!in_array((string)$inv['status'], ['cancelled', 'exempted'], true)) {
                $balance = (float)$inv['total_amount'] - (float)$inv['paid_amount'];
                $inv['status'] = $balance <= 0.009
                    ? 'paid'
                    : ((!empty($inv['due_date']) && $inv['due_date'] < (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d'))
                        ? 'overdue'
                        : ((float)$inv['paid_amount'] > 0.009 ? 'partial' : 'unpaid'));
            }
            if (!$includePaid && $inv['status'] === 'paid') {
                 return ['status' => 'error', 'message' => 'Voucher #' . $inv['id'] . ' is already fully paid'];
            }
            return ['status' => 'success', 'invoice' => $inv];
        }

        $oldRef = $this->conn->prepare("SELECT fi.consumer_number
            FROM fee_voucher_reissues r
            JOIN fee_invoices fi ON fi.id = r.invoice_id AND fi.institution_id = r.institution_id
            WHERE r.institution_id = ? AND r.old_consumer_number = ?
            ORDER BY r.id DESC LIMIT 1");
        $oldRef->bind_param('is', $this->institutionId, $ref);
        $oldRef->execute();
        $replacement = $oldRef->get_result()->fetch_assoc();
        $oldRef->close();
        if ($replacement) {
            return [
                'status' => 'error',
                'message' => 'This voucher was superseded. Use the current voucher ' . (string)$replacement['consumer_number'] . '.',
                'replacement_consumer_number' => (string)$replacement['consumer_number'],
            ];
        }
        return ['status' => 'error', 'message' => 'Voucher not found. Please check the ID and try again.'];
    }

    public function getInvoiceTokenById(int $invoiceId, ?int $studentId = null): ?string {
        if ($invoiceId <= 0) return null;
        $sql = 'SELECT token FROM fee_invoices WHERE id = ? AND institution_id = ?';
        if ($studentId !== null) $sql .= ' AND student_id = ?';
        $stmt = $this->conn->prepare($sql . ' LIMIT 1');
        if (!$stmt) return null;
        if ($studentId !== null) {
            $stmt->bind_param('iii', $invoiceId, $this->institutionId, $studentId);
        } else {
            $stmt->bind_param('ii', $invoiceId, $this->institutionId);
        }
        $stmt->execute();
        $token = $stmt->get_result()->fetch_assoc()['token'] ?? null;
        $stmt->close();
        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * Get complete dataset for Invoices management view (fee_invoices.php)
     */
    public function getInvoicesOverview(array $filters = [], int $page = 1, int $limit = 25): array {
        $inst_id = $this->institutionId;
        $active_sess_id = $this->activeSessionId;
        $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
        $businessDateSql = "'" . $today . "'";

        // 1. Fee Structures (for bulk generate & invoice modals)
        $structures = [];
        $struct_stmt = $this->conn->prepare("SELECT fs.*, d.name as dept_name, t.name as tech_name,
                                              fh.head_code AS fee_head_code, fh.title AS fee_head_title
                                       FROM fee_structures fs
                                       JOIN fee_heads fh ON fh.id = fs.fee_head_id AND fh.institution_id = fs.institution_id AND fh.is_active = 1
                                       LEFT JOIN departments d ON fs.department_id = d.id AND d.institution_id = fs.institution_id
                                       LEFT JOIN technologies t ON fs.technology_id = t.id AND EXISTS (
                                           SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = fs.institution_id
                                       )
                                       WHERE fs.institution_id = ?
                                         AND fs.is_active = 1 AND fs.amount > 0
                                         AND UPPER(COALESCE(NULLIF(fs.category, ''), 'GENERAL')) NOT IN ('TUITION', 'SCHOLARSHIP')
                                       ORDER BY fs.id DESC");
        $struct_stmt->bind_param("i", $inst_id);
        $struct_stmt->execute();
        $res = $struct_stmt->get_result();
        while ($r = $res->fetch_assoc()) $structures[] = $r;
        $struct_stmt->close();

        $fee_heads = [];
        $headStmt = $this->conn->prepare("SELECT fh.id, fh.head_code,
                   GROUP_CONCAT(DISTINCT fs.title ORDER BY fs.title SEPARATOR ' / ') AS title,
                   fh.category_type
            FROM fee_structures fs
            JOIN fee_heads fh
              ON fh.id = fs.fee_head_id
             AND fh.institution_id = fs.institution_id
             AND fh.is_active = 1
            WHERE fs.institution_id = ?
              AND fs.is_active = 1
              AND fs.amount > 0
              AND UPPER(COALESCE(NULLIF(fs.category, ''), 'GENERAL')) NOT IN ('TUITION', 'SCHOLARSHIP')
            GROUP BY fh.id, fh.head_code, fh.category_type
            ORDER BY MIN(fs.sort_order), MIN(fs.title)");
        if ($headStmt) {
            $headStmt->bind_param('i', $inst_id);
            $headStmt->execute();
            $fee_heads = $headStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $headStmt->close();
        }

        // 2. Fee Plans
        $fee_plans = [];
        $plans_stmt = $this->conn->prepare("SELECT id, name, plan_type FROM fee_plans WHERE institution_id = ? AND is_active = 1 ORDER BY name ASC");
        $plans_stmt->bind_param("i", $inst_id);
        $plans_stmt->execute();
        $p_res = $plans_stmt->get_result();
        while ($r = $p_res->fetch_assoc()) $fee_plans[] = $r;
        $plans_stmt->close();

        // 3. Active Classes
        $configured = (new AcademicClassService($this->conn, $inst_id))->getActiveClasses();
        $class_list = array_column($configured, 'class_name');
        if (!$class_list) {
            $class_stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active' ORDER BY class_name ASC");
            $class_stmt->bind_param('i', $inst_id);
            $class_stmt->execute();
            $class_list = array_column($class_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name');
            $class_stmt->close();
        }

        // 4. Academic Sessions
        $sessions = [];
        $sess_stmt = $this->conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        $sess_stmt->bind_param("i", $inst_id);
        $sess_stmt->execute();
        $s_res = $sess_stmt->get_result();
        while ($r = $s_res->fetch_assoc()) $sessions[] = $r;
        $sess_stmt->close();

        // 5. Departments & Programs
        $departments = [];
        $dept_stmt = $this->conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name ASC");
        $dept_stmt->bind_param("i", $inst_id);
        $dept_stmt->execute();
        $dept_res = $dept_stmt->get_result();
        while ($r = $dept_res->fetch_assoc()) {
            $r['programs'] = [];
            $departments[$r['id']] = $r;
        }
        $dept_stmt->close();

        $prog_stmt = $this->conn->prepare("SELECT id, dept_id, name FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = ?) ORDER BY name ASC");
        $prog_stmt->bind_param("i", $inst_id);
        $prog_stmt->execute();
        $prog_res = $prog_stmt->get_result();
        while ($r = $prog_res->fetch_assoc()) {
            if (isset($departments[$r['dept_id']])) {
                $departments[$r['dept_id']]['programs'][] = $r;
            }
        }
        $prog_stmt->close();

        $readmission_filters = $this->getReadmissionInvoiceFilters();

        // 6. Invoices Query with Multi-Criteria Filters & Pagination
        $q_inv = substr(trim($filters['q_inv'] ?? ''), 0, 100);
        $filter_dt = $filters['filter_dt'] ?? '';
        $dt_parts = explode('_', $filter_dt);
        $f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

        $page = max(1, $page);
        $limit = max(5, min(!empty($filters['_export']) ? 50001 : 200, $limit));
        $offset = ($page - 1) * $limit;

        $f_sess = $filters['f_sess'] ?? '';
        $contractSessionId = null;
        $sessionFilterParamIndex = null;
        $f_view_id = intval($filters['view_id'] ?? 0);
        $f_type = (string)($filters['f_type'] ?? 'all');
        $readmissionSourceSessionId = preg_match('/^readmission:(\d+)$/', $f_type, $readmissionMatch)
            ? (int)$readmissionMatch[1]
            : 0;
        if (!in_array($f_type, ['all', 'student_invoices', 'admission_forms', 'shift_transfer', 'technology_transfer', 'transfer'], true)
            && $readmissionSourceSessionId <= 0) {
            $f_type = 'all';
        }

        $where_clauses = ["i.institution_id = ?", "NOT EXISTS (
            SELECT 1 FROM admission_form_vouchers reconciled_form
            WHERE reconciled_form.institution_id = i.institution_id
              AND reconciled_form.superseded_fee_invoice_id = i.id
        )"];
        $params = [$inst_id];
        $types = "i";

        if ($f_view_id > 0) {
            $where_clauses[] = "i.id = ?";
            $params[] = $f_view_id;
            $types .= "i";
        } else {
            if ($f_sess !== 'all') {
                $sess_to_filter = (!empty($f_sess)) ? intval($f_sess) : $active_sess_id;
                if ($sess_to_filter > 0) {
                    $contractSessionId = $sess_to_filter;
                    $where_clauses[] = "i.session_id = ?";
                    $sessionFilterParamIndex = count($params);
                    $params[] = $sess_to_filter;
                    $types .= "i";
                }
            }
        }

        if ($q_inv !== '') {
            $q_inv_escaped = str_replace(['%', '_'], ['\\%', '\\_'], $q_inv);
            $search_val = "%" . $q_inv_escaped . "%";
            $where_clauses[] = "(i.consumer_number LIKE ? OR s.name LIKE ? OR CAST(i.id AS CHAR) LIKE ? OR s.roll_no LIKE ? OR s.old_roll_no LIKE ? OR EXISTS (
                SELECT 1 FROM admission_form_vouchers afv_search
                WHERE afv_search.institution_id = i.institution_id
                  AND afv_search.student_id = i.student_id
                  AND afv_search.session_id <=> i.session_id
                  AND afv_search.voucher_no LIKE ?
            ))";
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $types .= "ssssss";
        }

        if ($f_tech) {
            $where_clauses[] = "s.technology_id = ?";
            $params[] = $f_tech;
            $types .= "i";
        } elseif ($f_dept) {
            $where_clauses[] = "t.dept_id = ?";
            $params[] = $f_dept;
            $types .= "i";
        }

        if ($f_type === 'admission_forms') {
            $where_clauses[] = "1 = 0";
        } elseif ($f_type === 'shift_transfer') {
            $where_clauses[] = "i.title = 'Shift Transfer Fee'";
        } elseif ($f_type === 'technology_transfer') {
            $where_clauses[] = "i.title = 'Technology Transfer Fee'";
        } elseif ($f_type === 'transfer') {
            $where_clauses[] = "i.title IN ('Shift Transfer Fee', 'Technology Transfer Fee')";
        } elseif ($f_type === 'student_invoices') {
            $where_clauses[] = "i.title NOT IN ('Shift Transfer Fee', 'Technology Transfer Fee')";
        } elseif ($readmissionSourceSessionId > 0) {
            $where_clauses[] = "EXISTS (
                SELECT 1
                FROM student_fee_plan_assignments readmit_assignment
                JOIN student_admissions readmit_admission
                  ON readmit_admission.id = readmit_assignment.admission_id
                 AND readmit_admission.institution_id = readmit_assignment.institution_id
                 AND readmit_admission.admission_type = 'readmission'
                JOIN student_admissions source_admission
                  ON source_admission.id = readmit_admission.previous_admission_id
                 AND source_admission.institution_id = readmit_admission.institution_id
                WHERE readmit_assignment.institution_id = i.institution_id
                  AND readmit_assignment.student_id = i.student_id
                  AND source_admission.academic_session_id = ?
                  AND (
                      readmit_assignment.id = i.fee_assignment_id
                      OR EXISTS (
                          SELECT 1 FROM fee_invoice_items readmit_item
                          WHERE readmit_item.institution_id = i.institution_id
                            AND readmit_item.invoice_id = i.id
                            AND readmit_item.fee_assignment_id = readmit_assignment.id
                      )
                  )
            )";
            $params[] = $readmissionSourceSessionId;
            $types .= 'i';
        }
        $feeHeadFilter = !empty($filters['_export']) ? trim((string)($filters['fee_head_id'] ?? '')) : '';
        $f_fee_head_id = max(0, (int)$feeHeadFilter);
        if ($feeHeadFilter === 'admission_tuition') {
            $where_clauses[] = "EXISTS (
                SELECT 1
                FROM fee_invoice_items fhi
                LEFT JOIN fee_heads fh_filter ON fh_filter.id = fhi.fee_head_id AND fh_filter.institution_id = fhi.institution_id
                WHERE fhi.institution_id = i.institution_id
                  AND fhi.invoice_id = i.id
                  AND COALESCE(NULLIF(fhi.fee_head_code, ''), fh_filter.head_code) = 'TUT-Y1-INS1'
            )";
        } elseif ($f_fee_head_id > 0) {
            $where_clauses[] = "EXISTS (SELECT 1 FROM fee_invoice_items fhi WHERE fhi.institution_id = i.institution_id AND fhi.invoice_id = i.id AND fhi.fee_head_id = ?)";
            $params[] = $f_fee_head_id;
            $types .= 'i';
        }

        $f_status = $filters['f_status'] ?? 'all';
        $validStatuses = ['all', 'paid', 'unpaid', 'partial', 'overdue', 'cancelled', 'exempted', 'installments'];
        if (!in_array($f_status, $validStatuses, true)) $f_status = 'all';
        $includeCancelled = filter_var($filters['include_cancelled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (!$includeCancelled && $f_status !== 'cancelled') {
            $where_clauses[] = "i.status <> 'cancelled'";
        }
        $groupHaving = '';
        $contractStatusJoin = '';
        $legacyPackageTitlePattern = self::LEGACY_PACKAGE_TITLE_PATTERN;
        if (in_array($f_status, ['cancelled', 'exempted'], true)) {
            $where_clauses[] = 'i.status = ?';
            $params[] = $f_status;
            $types .= 's';
        } elseif ($f_status === 'unpaid') {
            $where_clauses[] = "i.status NOT IN ('cancelled','exempted')
                AND i.total_amount - i.paid_amount > 0.009
                AND i.paid_amount <= 0.009
                AND (i.due_date IS NULL OR i.due_date >= {$businessDateSql})";
        } elseif ($f_status === 'installments') {
            // Include modern schedules plus verified FoxPro multi-payment
            // history. Grouping by invoice deliberately excludes annual
            // prepayments spread across separate academic-year invoices.
            $where_clauses[] = "(
                COALESCE(i.installment_group_id, 0) > 0
                OR EXISTS (
                    SELECT 1
                    FROM student_fee_plan_assignments sfpa_installment
                    WHERE sfpa_installment.id = i.fee_assignment_id
                      AND sfpa_installment.institution_id = i.institution_id
                      AND sfpa_installment.student_id = i.student_id
                      AND sfpa_installment.billing_mode IN ('installments','deferred')
                )
                OR EXISTS (
                    SELECT 1
                    FROM fee_payments fp_installment
                    JOIN fee_payments fp_installment_2
                      ON fp_installment_2.invoice_id = fp_installment.invoice_id
                     AND fp_installment_2.institution_id = fp_installment.institution_id
                     AND fp_installment_2.id > fp_installment.id
                     AND fp_installment_2.status = 'captured'
                     AND fp_installment_2.transaction_ref REGEXP '^ADM-P-[0-9]+-INS[0-9]+'
                    WHERE fp_installment.institution_id = i.institution_id
                      AND fp_installment.invoice_id = i.id
                      AND fp_installment.status = 'captured'
                      AND fp_installment.transaction_ref REGEXP '^ADM-P-[0-9]+-INS[0-9]+'
                )
            )";
        } elseif ($f_status !== 'all') {
            // These aggregates used to scan every tenant and academic session before
            // joining the selected invoice set. Keep them inside the same scope as
            // the current page so status filters remain fast as history grows.
            $packagePaymentScope = " AND package_invoice.institution_id = " . (int)$inst_id .
                ($contractSessionId !== null ? " AND package_invoice.session_id = " . (int)$contractSessionId : "");
            $contractStatusJoin = " LEFT JOIN (
                SELECT a.institution_id, a.student_id,
                       SUM(a.contract_net_amount) AS contract_total,
                       LEAST(
                           SUM(a.contract_net_amount),
                           MAX(COALESCE(package_paid.paid_amount, 0))
                       ) AS contract_paid,
                       MIN(a.next_due_date) AS contract_next_due
                FROM student_fee_plan_assignments a
                LEFT JOIN (
                    SELECT package_invoice.institution_id, package_invoice.student_id,
                           SUM(package_invoice.paid_amount) AS paid_amount
                    FROM fee_invoices package_invoice
                    WHERE package_invoice.status NOT IN ('cancelled','exempted')" . $packagePaymentScope . "
                      AND EXISTS (
                          SELECT 1 FROM student_fee_plan_assignments active_payment_assignment
                          WHERE active_payment_assignment.institution_id = package_invoice.institution_id
                            AND active_payment_assignment.student_id = package_invoice.student_id
                            AND active_payment_assignment.status = 'active'
                            AND active_payment_assignment.session_id <=> package_invoice.session_id
                      )
                      AND (
                          package_invoice.fee_assignment_id IS NOT NULL
                          OR COALESCE(package_invoice.installment_group_id, 0) > 0
                          OR TRIM(package_invoice.title) REGEXP '" . $legacyPackageTitlePattern . "'
                          OR EXISTS (
                              SELECT 1 FROM fee_invoice_items linked_item
                              WHERE linked_item.institution_id = package_invoice.institution_id
                                AND linked_item.invoice_id = package_invoice.id
                                AND linked_item.fee_assignment_id IS NOT NULL
                          )
                      )
                    GROUP BY package_invoice.institution_id, package_invoice.student_id
                ) package_paid ON package_paid.institution_id = a.institution_id
                    AND package_paid.student_id = a.student_id
                WHERE a.institution_id = " . (int)$inst_id . "
                  AND a.status = 'active' AND a.contract_net_amount IS NOT NULL" .
                ($contractSessionId !== null ? " AND a.session_id = " . (int)$contractSessionId : "") . "
                GROUP BY a.institution_id, a.student_id
            ) contract_status ON contract_status.institution_id = i.institution_id AND contract_status.student_id = i.student_id";
            $standaloneTotalSql = "SUM(CASE WHEN i.status NOT IN ('cancelled','exempted')
                AND i.fee_assignment_id IS NULL AND i.fee_plan_id IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM fee_invoice_items standalone_item
                    WHERE standalone_item.institution_id = i.institution_id
                      AND standalone_item.invoice_id = i.id
                      AND standalone_item.fee_assignment_id IS NOT NULL
                ) AND COALESCE(i.installment_group_id, 0) = 0
                  AND TRIM(i.title) NOT REGEXP '" . $legacyPackageTitlePattern . "'
                THEN i.total_amount ELSE 0 END)";
            $standalonePaidSql = "SUM(CASE WHEN i.status NOT IN ('cancelled','exempted')
                AND i.fee_assignment_id IS NULL AND i.fee_plan_id IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM fee_invoice_items standalone_item
                    WHERE standalone_item.institution_id = i.institution_id
                      AND standalone_item.invoice_id = i.id
                      AND standalone_item.fee_assignment_id IS NOT NULL
                ) AND COALESCE(i.installment_group_id, 0) = 0
                  AND TRIM(i.title) NOT REGEXP '" . $legacyPackageTitlePattern . "'
                THEN i.paid_amount ELSE 0 END)";
            $accountTotalSql = "CASE WHEN MAX(contract_status.contract_total) IS NOT NULL
                THEN MAX(contract_status.contract_total) + {$standaloneTotalSql}
                ELSE SUM(CASE WHEN i.status NOT IN ('cancelled','exempted') THEN i.total_amount ELSE 0 END) END";
            $accountPaidSql = "CASE WHEN MAX(contract_status.contract_total) IS NOT NULL
                THEN MAX(contract_status.contract_paid) + {$standalonePaidSql}
                ELSE SUM(CASE WHEN i.status NOT IN ('cancelled','exempted') THEN i.paid_amount ELSE 0 END) END";
            $accountStatusSql = "CASE
                WHEN ({$accountTotalSql}) <= 0 THEN
                    CASE WHEN SUM(i.status = 'exempted') > 0 THEN 'exempted' ELSE 'cancelled' END
                WHEN SUM(
                    i.status NOT IN ('cancelled','exempted')
                    AND i.total_amount - i.paid_amount > 0.009
                    AND i.due_date IS NOT NULL
                    AND i.due_date < {$businessDateSql}
                ) > 0 THEN 'overdue'
                WHEN ({$accountPaidSql}) <= 0.009 THEN 'unpaid'
                WHEN ({$accountPaidSql}) + 0.009 >= ({$accountTotalSql}) THEN 'paid'
                ELSE 'partial'
            END";
            $groupHaving = " HAVING {$accountStatusSql} = ?";
        }

        $where_sql = " WHERE " . implode(" AND ", $where_clauses);
        $groupParams = $params;
        $groupTypes = $types;
        if ($groupHaving !== '') {
            $groupParams[] = $f_status;
            $groupTypes .= 's';
        }

        // Count total - invoice overview is grouped by student.
        $count_joins = " JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id" . $contractStatusJoin;
        if ($f_tech || $f_dept) {
            $count_joins .= " LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)";
        }
        $count_query = "SELECT COUNT(*) FROM (
                            SELECT i.student_id
                            FROM fee_invoices i" . $count_joins . $where_sql . "
                            GROUP BY i.student_id" . $groupHaving . "
                        ) grouped_student_rows";
        $count_stmt = $this->conn->prepare($count_query);
        $count_stmt->bind_param($groupTypes, ...$groupParams);
        $count_stmt->execute();
        $total_records = (int)($count_stmt->get_result()->fetch_row()[0] ?? 0);
        $total_pages = max(1, (int)ceil($total_records / $limit));
        $page = min($page, $total_pages);
        $offset = ($page - 1) * $limit;
        $count_stmt->close();

        // Invoices data
        $invoices = [];
        $page_query = "SELECT i.student_id, MAX(i.id) AS representative_id
                  FROM fee_invoices i
                  JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                  LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (
                      SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
                  )
                  LEFT JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
                  " . $contractStatusJoin . "
                  " . $where_sql . "
                  GROUP BY i.student_id" . $groupHaving . "
                  ORDER BY representative_id DESC LIMIT ? OFFSET ?";

        $params_paginated = array_merge($groupParams, [$limit, $offset]);
        $types_paginated = $groupTypes . "ii";
        $page_stmt = $this->conn->prepare($page_query);
        $page_stmt->bind_param($types_paginated, ...$params_paginated);
        $page_stmt->execute();
        $page_res = $page_stmt->get_result();
        $studentIds = [];
        while ($r = $page_res->fetch_assoc()) {
            $studentIds[] = (int)$r['student_id'];
        }
        $page_stmt->close();

        if (!empty($studentIds)) {
            $studentPlaceholders = implode(',', array_fill(0, count($studentIds), '?'));
            $detailWhereSql = $where_sql;
            $detailParams = $params;
            $detailTypes = $types;
            if ($sessionFilterParamIndex !== null) {
                $detailWhereSql = str_replace(' AND i.session_id = ?', '', $detailWhereSql);
                array_splice($detailParams, $sessionFilterParamIndex, 1);
                $detailTypes = substr($detailTypes, 0, $sessionFilterParamIndex)
                    . substr($detailTypes, $sessionFilterParamIndex + 1);
            }
            $query = "SELECT i.*, COALESCE(i.issued_at, i.created_at) AS issue_date,
                         0 AS carried_balance,
                         s.name as student_name, s.father_name, s.class_name, s.roll_no, s.old_roll_no, s.section,
                         COALESCE((
                             SELECT sh_transfer.old_roll_number
                             FROM student_admission_status_history sh_transfer
                             WHERE sh_transfer.student_id = s.id
                               AND sh_transfer.institution_id = s.institution_id
                               AND sh_transfer.action_type = 'transfer_technology'
                             ORDER BY sh_transfer.id DESC
                             LIMIT 1
                         ), '') AS technology_transfer_from_roll,
                         CASE
                             WHEN NULLIF(TRIM(i.consumer_number), '') IS NULL OR BINARY TRIM(i.consumer_number) = BINARY TRIM(s.roll_no)
                             THEN COALESCE((
                                 SELECT NULLIF(TRIM(afv.voucher_no), '')
                                 FROM admission_form_vouchers afv
                                 WHERE afv.institution_id = i.institution_id
                                   AND afv.student_id = i.student_id
                                   AND afv.session_id <=> i.session_id
                                 ORDER BY afv.id DESC
                                 LIMIT 1
                             ), i.consumer_number)
                             ELSE i.consumer_number
                         END AS voucher_number,
                         COALESCE(NULLIF(st_sess.session_name, ''), st_sess.name) AS student_session_name,
                         t.name as tech_name, d.name as dept_name,
                         EXISTS (
                             SELECT 1
                             FROM student_fee_plan_assignments sfpa
                             WHERE sfpa.institution_id = i.institution_id
                               AND sfpa.student_id = i.student_id
                               AND sfpa.fee_plan_id = i.fee_plan_id
                               AND (
                                   (i.fee_assignment_id IS NOT NULL AND sfpa.id = i.fee_assignment_id)
                                   OR (
                                       i.fee_assignment_id IS NULL
                                       AND (
                                           COALESCE(i.installment_group_id, 0) > 0
                                           OR EXISTS (
                                               SELECT 1 FROM fee_invoice_items linked_item
                                               WHERE linked_item.institution_id = i.institution_id
                                                 AND linked_item.invoice_id = i.id
                                                 AND linked_item.fee_assignment_id = sfpa.id
                                           )
                                       )
                                   )
                               )
                               AND sfpa.status = 'active'
                               AND (sfpa.session_id IS NULL OR sfpa.session_id = i.session_id)
                         ) AS has_active_plan_assignment,
                         EXISTS (
                             SELECT 1 FROM student_fee_plan_assignments active_contract
                             WHERE active_contract.institution_id = i.institution_id
                               AND active_contract.student_id = i.student_id
                               AND active_contract.status = 'active'
                               AND active_contract.session_id <=> i.session_id
                         ) AS has_active_contract_session,
                         EXISTS (
                             SELECT 1 FROM fee_invoice_items linked_item
                             WHERE linked_item.institution_id = i.institution_id
                               AND linked_item.invoice_id = i.id
                               AND linked_item.fee_assignment_id IS NOT NULL
                         ) AS has_assignment_item,
                         EXISTS (
                             SELECT 1 FROM fee_payments fp
                             WHERE fp.institution_id = i.institution_id AND fp.invoice_id = i.id
                         ) AS has_payment_history,
                         (
                             SELECT MAX(fp_date.payment_date)
                             FROM fee_payments fp_date
                             WHERE fp_date.institution_id = i.institution_id
                               AND fp_date.invoice_id = i.id
                               AND fp_date.status = 'captured'
                         ) AS last_received_date,
                         (
                             SELECT COUNT(DISTINCT fp_legacy.transaction_ref)
                             FROM fee_payments fp_legacy
                             WHERE fp_legacy.institution_id = i.institution_id
                               AND fp_legacy.invoice_id = i.id
                               AND fp_legacy.status = 'captured'
                               AND fp_legacy.transaction_ref REGEXP '^ADM-P-[0-9]+-INS[0-9]+'
                          ) AS historical_installment_payments,
                          (
                              SELECT CONCAT('Re-admission from ', COALESCE(NULLIF(source_session.name, ''), source_session.session_name))
                              FROM student_fee_plan_assignments lifecycle_assignment
                              JOIN student_admissions lifecycle_admission
                                ON lifecycle_admission.id = lifecycle_assignment.admission_id
                               AND lifecycle_admission.institution_id = lifecycle_assignment.institution_id
                               AND lifecycle_admission.admission_type = 'readmission'
                              JOIN student_admissions source_admission
                                ON source_admission.id = lifecycle_admission.previous_admission_id
                               AND source_admission.institution_id = lifecycle_admission.institution_id
                              JOIN academic_sessions source_session
                                ON source_session.id = source_admission.academic_session_id
                               AND source_session.institution_id = lifecycle_admission.institution_id
                              WHERE lifecycle_assignment.institution_id = i.institution_id
                                AND lifecycle_assignment.student_id = i.student_id
                                AND (
                                    lifecycle_assignment.id = i.fee_assignment_id
                                    OR EXISTS (
                                        SELECT 1 FROM fee_invoice_items lifecycle_item
                                        WHERE lifecycle_item.institution_id = i.institution_id
                                          AND lifecycle_item.invoice_id = i.id
                                          AND lifecycle_item.fee_assignment_id = lifecycle_assignment.id
                                    )
                                )
                              LIMIT 1
                          ) AS admission_lifecycle_label,
                          (
                              SELECT CONCAT('Previous credit ', FORMAT(allocation.amount, 2), ' from ', COALESCE(NULLIF(source_session.name, ''), source_session.session_name))
                              FROM student_admission_credit_transfer_allocations allocation
                              JOIN student_admission_credit_transfers transfer
                                ON transfer.id = allocation.transfer_id
                               AND transfer.institution_id = allocation.institution_id
                              JOIN student_admissions source_admission
                                ON source_admission.id = transfer.source_admission_id
                               AND source_admission.institution_id = transfer.institution_id
                              JOIN academic_sessions source_session
                                ON source_session.id = source_admission.academic_session_id
                               AND source_session.institution_id = source_admission.institution_id
                              WHERE allocation.institution_id = i.institution_id
                                AND allocation.target_invoice_id = i.id
                              LIMIT 1
                          ) AS admission_credit_label
                  FROM fee_invoices i
                  JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                  LEFT JOIN academic_sessions st_sess ON st_sess.id = i.session_id AND st_sess.institution_id = i.institution_id
                  LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (
                      SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
                  )
                  LEFT JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
                  " . $detailWhereSql . " AND i.student_id IN ($studentPlaceholders)
                  ORDER BY FIELD(i.student_id, $studentPlaceholders), i.id DESC";

            $fieldParams = array_merge($detailParams, $studentIds, $studentIds);
            $fieldTypes = $detailTypes . str_repeat('i', count($studentIds) * 2);
            $inv_stmt = $this->conn->prepare($query);
            $inv_stmt->bind_param($fieldTypes, ...$fieldParams);
            $inv_stmt->execute();
            $res = $inv_stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                if (!in_array((string)$r['status'], ['cancelled', 'exempted'], true)) {
                    $balance = (float)$r['total_amount'] - (float)$r['paid_amount'];
                    $r['status'] = $balance <= 0.009
                        ? 'paid'
                        : ((!empty($r['due_date']) && $r['due_date'] < $today)
                            ? 'overdue'
                            : ((float)$r['paid_amount'] > 0.009 ? 'partial' : 'unpaid'));
                }
                $invoices[] = $r;
            }
            $inv_stmt->close();
        }

        $invoiceIds = array_values(array_unique(array_map('intval', array_column($invoices, 'id'))));
        $capturedPaymentsByInvoice = [];
        if ($invoiceIds) {
            $paymentPlaceholders = implode(',', array_fill(0, count($invoiceIds), '?'));
            $paymentStmt = $this->conn->prepare("SELECT invoice_id, payment_date, transaction_ref, amount
                FROM fee_payments
                WHERE institution_id = ?
                  AND status = 'captured'
                  AND invoice_id IN ({$paymentPlaceholders})
                ORDER BY payment_date, id");
            if ($paymentStmt) {
                $paymentParams = array_merge([$inst_id], $invoiceIds);
                $paymentTypes = 'i' . str_repeat('i', count($invoiceIds));
                $paymentStmt->bind_param($paymentTypes, ...$paymentParams);
                $paymentStmt->execute();
                $paymentResult = $paymentStmt->get_result();
                while ($paymentRow = $paymentResult->fetch_assoc()) {
                    $invoiceId = (int)$paymentRow['invoice_id'];
                    $reference = trim((string)($paymentRow['transaction_ref'] ?? ''));
                    $capturedPaymentsByInvoice[$invoiceId][] = [
                        'date' => (string)$paymentRow['payment_date'],
                        'reference' => $reference !== '' ? $reference : 'No reference',
                        'amount' => (float)$paymentRow['amount'],
                    ];
                }
                $paymentStmt->close();
            }
        }
        foreach ($invoices as &$invoice) {
            $invoice['captured_payments'] = $capturedPaymentsByInvoice[(int)$invoice['id']] ?? [];
        }
        unset($invoice);

        $carriedByInvoice = FeeCarryForwardService::priorOpenMany(
            $this->conn,
            $inst_id,
            array_column($invoices, 'id')
        );
        foreach ($invoices as &$invoice) {
            $invoice['carried_balance'] = round(array_sum(array_column(
                $carriedByInvoice[(int)$invoice['id']] ?? [],
                'balance_amount'
            )), 2);
        }
        unset($invoice);

        // 7. Group invoice rows by student into one expandable row.
        $studentRows = [];
        foreach ($invoices as $inv) {
            $studentRows[(int)$inv['student_id']][] = $inv;
        }

        $collectionSources = $studentIds
            ? (new FeeCollectionReconciliationService($this->conn, $inst_id))->getSourcesForStudents($studentIds, $contractSessionId)
            : [];
        $contractSummaries = [];
        if ($studentIds) {
            $contractPlaceholders = implode(',', array_fill(0, count($studentIds), '?'));
            $summaryPackagePaymentScope = " AND package_invoice.institution_id = " . (int)$inst_id .
                ($contractSessionId !== null ? " AND package_invoice.session_id = " . (int)$contractSessionId : "");
            $contractStmt = $this->conn->prepare("SELECT a.student_id,
                        COUNT(*) AS package_count,
                        SUM(a.contract_gross_amount) AS package_gross,
                        SUM(a.contract_discount_amount) AS package_discount,
                        SUM(a.contract_net_amount) AS package_total,
                        LEAST(
                            SUM(a.contract_net_amount),
                            MAX(COALESCE(package_payments.paid_amount, 0))
                        ) AS package_paid,
                        MIN(a.next_due_date) AS next_due_date
                    FROM student_fee_plan_assignments a
                    LEFT JOIN (
                        SELECT package_invoice.institution_id, package_invoice.student_id,
                               SUM(package_invoice.paid_amount) AS paid_amount
                        FROM fee_invoices package_invoice
                        WHERE package_invoice.status NOT IN ('cancelled','exempted')" . $summaryPackagePaymentScope . "
                          AND EXISTS (
                              SELECT 1 FROM student_fee_plan_assignments active_payment_assignment
                              WHERE active_payment_assignment.institution_id = package_invoice.institution_id
                                AND active_payment_assignment.student_id = package_invoice.student_id
                                AND active_payment_assignment.status = 'active'
                                AND active_payment_assignment.session_id <=> package_invoice.session_id
                          )
                          AND (
                              package_invoice.fee_assignment_id IS NOT NULL
                              OR COALESCE(package_invoice.installment_group_id, 0) > 0
                              OR TRIM(package_invoice.title) REGEXP '" . $legacyPackageTitlePattern . "'
                              OR EXISTS (
                                  SELECT 1 FROM fee_invoice_items linked_item
                                  WHERE linked_item.institution_id = package_invoice.institution_id
                                    AND linked_item.invoice_id = package_invoice.id
                                    AND linked_item.fee_assignment_id IS NOT NULL
                              )
                          )
                        GROUP BY package_invoice.institution_id, package_invoice.student_id
                    ) package_payments ON package_payments.institution_id = a.institution_id
                        AND package_payments.student_id = a.student_id
                    WHERE a.institution_id = ? AND a.status = 'active'" .
                    ($contractSessionId !== null ? " AND a.session_id = " . (int)$contractSessionId : "") . "
                      AND a.contract_net_amount IS NOT NULL
                      AND a.student_id IN ({$contractPlaceholders})
                    GROUP BY a.student_id");
            if ($contractStmt) {
                $contractParams = array_merge([$inst_id], $studentIds);
                $contractTypes = 'i' . str_repeat('i', count($studentIds));
                $contractStmt->bind_param($contractTypes, ...$contractParams);
                $contractStmt->execute();
                $contractResult = $contractStmt->get_result();
                while ($contractRow = $contractResult->fetch_assoc()) {
                    $contractSummaries[(int)$contractRow['student_id']] = $contractRow;
                }
                $contractStmt->close();
            }
        }

        $contractDiscounts = [];
        if ($studentIds) {
            $discountPlaceholders = implode(',', array_fill(0, count($studentIds), '?'));
            $discountStmt = $this->conn->prepare("SELECT a.student_id,
                        a.contract_gross_amount,
                        a.contract_discount_amount,
                        a.discount_policy_snapshot,
                        sa.concession_type
                    FROM student_fee_plan_assignments a
                    LEFT JOIN student_admissions sa
                      ON sa.id = a.admission_id
                     AND sa.institution_id = a.institution_id
                    WHERE a.institution_id = ? AND a.status = 'active'" .
                    ($contractSessionId !== null ? " AND a.session_id = " . (int)$contractSessionId : "") . "
                      AND a.contract_discount_amount > 0.009
                      AND a.student_id IN ({$discountPlaceholders})
                    ORDER BY a.student_id, a.id");
            if ($discountStmt) {
                $discountParams = array_merge([$inst_id], $studentIds);
                $discountTypes = 'i' . str_repeat('i', count($studentIds));
                $discountStmt->bind_param($discountTypes, ...$discountParams);
                $discountStmt->execute();
                $discountResult = $discountStmt->get_result();
                while ($discountRow = $discountResult->fetch_assoc()) {
                    $studentId = (int)$discountRow['student_id'];
                    $snapshot = json_decode((string)($discountRow['discount_policy_snapshot'] ?? ''), true);
                    $snapshot = is_array($snapshot) ? $snapshot : [];
                    $gross = (float)($discountRow['contract_gross_amount'] ?? 0);
                    $discount = (float)($discountRow['contract_discount_amount'] ?? 0);
                    $rate = (($snapshot['discount_type'] ?? '') === 'percent')
                        ? (float)($snapshot['discount_value'] ?? 0)
                        : ($gross > 0 ? round(($discount / $gross) * 100, 2) : 0.0);
                    $rateText = rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.');
                    $concessionType = strtolower(trim((string)($discountRow['concession_type'] ?? '')));
                    $concessionCodes = ['quarter' => 'QF', 'half' => 'HF', 'full' => 'FF'];
                    $policyName = trim((string)($snapshot['name'] ?? ''));
                    $isLumpSum = strtolower((string)($snapshot['payment_condition'] ?? '')) === 'lump_sum';

                    if (isset($concessionCodes[$concessionType])) {
                        $display = $concessionCodes[$concessionType] . ' — ' . $rateText . '% concession';
                        $policyName = $policyName !== '' ? $policyName : strtoupper($concessionType) . ' freeship';
                    } elseif ($isLumpSum) {
                        $display = $rateText . '% lump-sum discount';
                        $policyName = $policyName !== '' ? $policyName : 'Lump-sum payment discount';
                    } elseif ($policyName === '') {
                        continue;
                    } else {
                        $display = $rateText . '% ' . $policyName;
                    }

                    if (!isset($contractDiscounts[$studentId])) {
                        $contractDiscounts[$studentId] = ['labels' => [], 'policies' => [], 'rates' => []];
                    }
                    $contractDiscounts[$studentId]['labels'][$display] = true;
                    $contractDiscounts[$studentId]['policies'][$policyName] = true;
                    $contractDiscounts[$studentId]['rates'][$rateText . '%'] = true;
                }
                $discountStmt->close();
            }
        }

        $groupedInvoices = [];
        foreach ($studentRows as $studentId => $rows) {
            $representative = $rows[0];
            $ledgerSections = [
                'package' => ['label' => 'Current Fee Plan', 'count' => 0, 'total_amount' => 0.0, 'paid_amount' => 0.0, 'balance' => 0.0],
                'historical' => ['label' => 'Previous Session History', 'count' => 0, 'total_amount' => 0.0, 'paid_amount' => 0.0, 'balance' => 0.0],
                'standalone' => ['label' => 'Other Charges', 'count' => 0, 'total_amount' => 0.0, 'paid_amount' => 0.0, 'balance' => 0.0],
            ];
            $reschedulablePackageInvoices = [];
            $tuitionInstallmentIndexes = [];
            $historicalInstallmentPayments = 0;
            foreach ($rows as $idx => &$row) {
                $title = trim((string)($row['title'] ?? ''));
                $isTerminal = in_array((string)($row['status'] ?? ''), ['cancelled', 'exempted'], true);
                $isLegacyPackage = (bool)preg_match(
                    '/^\d+(?:st|nd|rd|th)\s+Year\s*-\s*(?:Admission\s*&\s*Tuition(?:\s+Fee)?|Fee\s+Package|(?:\d+(?:st|nd|rd|th)\s+)?Installment|Outstanding\s+Package\s+Balance)$/i',
                    $title
                );
                $isPackage = !empty($row['fee_assignment_id']) || !empty($row['installment_group_id'])
                    || !empty($row['has_assignment_item']) || $isLegacyPackage;
                $section = !$isPackage
                    ? 'standalone'
                    : (!empty($row['has_active_contract_session']) ? 'package' : 'historical');
                $row['ledger_section'] = $section;
                $row['can_reschedule'] = $section === 'package'
                    && !empty($row['fee_plan_id'])
                    && !empty($row['has_active_plan_assignment'])
                    && in_array(($row['status'] ?? ''), ['unpaid', 'overdue'], true)
                    && (float)($row['paid_amount'] ?? 0) <= 0
                    && empty($row['has_payment_history'])
                    && empty($row['late_fee_applied'])
                    && !empty($row['due_date']);
                if ($row['can_reschedule']) {
                    $reschedulablePackageInvoices[] = [
                        'id' => (int)$row['id'],
                        'title' => (string)$row['title'],
                        'consumer_number' => (string)($row['consumer_number'] ?? ''),
                        'due_date' => (string)$row['due_date'],
                    ];
                }
                $rowTotal = (float)($row['total_amount'] ?? 0);
                $rowPaid = (float)($row['paid_amount'] ?? 0);
                $row['balance_amount'] = round(max(0, $rowTotal - $rowPaid), 2);
                $row['payable_with_carry'] = round($row['balance_amount'] + max(0, (float)($row['carried_balance'] ?? 0)), 2);
                $ledgerSections[$section]['count']++;
                if (!$isTerminal) {
                    $ledgerSections[$section]['total_amount'] += $rowTotal;
                    $ledgerSections[$section]['paid_amount'] += $rowPaid;
                }

                if ((int)($row['installment_group_id'] ?? 0) > 0
                    || (!empty($row['fee_assignment_id']) && (int)($row['installment_count'] ?? 0) > 1)) {
                    $tuitionInstallmentIndexes[] = $idx;
                }
                $historicalInstallmentPayments = max($historicalInstallmentPayments, (int)($row['historical_installment_payments'] ?? 0));
            }
            unset($row);
            $contractSummary = $contractSummaries[$studentId] ?? null;
            $contractDiscount = $contractDiscounts[$studentId] ?? null;
            foreach ($ledgerSections as &$sectionTotals) {
                $sectionTotals['total_amount'] = round($sectionTotals['total_amount'], 2);
                $sectionTotals['paid_amount'] = round($sectionTotals['paid_amount'], 2);
                $sectionTotals['balance'] = round(max(0, $sectionTotals['total_amount'] - $sectionTotals['paid_amount']), 2);
            }
            unset($sectionTotals);

            usort($tuitionInstallmentIndexes, function($a, $b) use ($rows) {
                return ((int)$rows[$a]['id'] <=> (int)$rows[$b]['id']);
            });
            $rollInstallmentCount = count($tuitionInstallmentIndexes);
            $isInstallmentSchedule = $rollInstallmentCount > 1 && $f_status === 'installments';
            $isHistoricalInstallments = $historicalInstallmentPayments > 1 && $f_status === 'installments';
            if ($isInstallmentSchedule) {
                usort($rows, function($a, $b) {
                    return ((int)($a['installment_no'] ?? 0) <=> (int)($b['installment_no'] ?? 0)) ?: ((int)$a['id'] <=> (int)$b['id']);
                });
            } else {
                usort($rows, static function(array $a, array $b): int {
                    $sectionOrder = ['package' => 0, 'historical' => 1, 'standalone' => 2];
                    return (($sectionOrder[$a['ledger_section'] ?? 'standalone'] ?? 1) <=> ($sectionOrder[$b['ledger_section'] ?? 'standalone'] ?? 1))
                        ?: ((int)$b['id'] <=> (int)$a['id']);
                });
            }

            $totalAmount = 0.0;
            $paidAmount = 0.0;
            $unpaidCount = 0;
            $paidCount = 0;
            $nextDue = null;
            $latestIssueDate = null;
            $lastReceivedDate = null;
            $hasOverdue = false;
            $terminalStatuses = [];

            foreach ($rows as $row) {
                if (!empty($row['issue_date']) && ($latestIssueDate === null || $row['issue_date'] > $latestIssueDate)) {
                    $latestIssueDate = $row['issue_date'];
                }
                $rowTotal = (float)($row['total_amount'] ?? 0);
                $rowPaid = (float)($row['paid_amount'] ?? 0);
                $rowStatus = (string)($row['status'] ?? '');
                if (in_array($rowStatus, ['cancelled', 'exempted'], true)) {
                    $terminalStatuses[$rowStatus] = true;
                    continue;
                }
                $totalAmount += $rowTotal;
                $paidAmount += $rowPaid;
                if ($rowStatus === 'overdue') $hasOverdue = true;
                if (!empty($row['last_received_date']) && ($lastReceivedDate === null || $row['last_received_date'] > $lastReceivedDate)) {
                    $lastReceivedDate = $row['last_received_date'];
                }

                $isPaid = $rowStatus === 'paid' || ($rowTotal > 0 && $rowPaid >= $rowTotal);
                if ($isPaid) {
                    $paidCount++;
                } else {
                    $unpaidCount++;
                    if (!empty($row['due_date']) && ($nextDue === null || strtotime($row['due_date']) < strtotime($nextDue))) {
                        $nextDue = $row['due_date'];
                    }
                }
            }

            $listedTotalAmount = round($totalAmount, 2);
            $listedPaidAmount = round($paidAmount, 2);

            // The parent row is an account summary, not merely a sum of issued
            // vouchers.  Incremental billing deliberately leaves part of the
            // active package contract unbilled; omitting that amount made a
            // paid first challan look like a fully-paid package.  Keep exact
            // child totals for the expandable ledger, while presenting the
            // active contract plus genuine standalone charges on the parent.
            $useAccountContract = $contractSummary !== null
                && (in_array($f_type, ['all', 'student_invoices'], true) || $readmissionSourceSessionId > 0)
                && !in_array($f_status, ['cancelled', 'exempted'], true);
            if ($useAccountContract) {
                $contractTotal = round((float)$contractSummary['package_total'], 2);
                $contractPaid = round((float)$contractSummary['package_paid'], 2);
                $issuedPackageTotal = round((float)$ledgerSections['package']['total_amount'], 2);
                $totalAmount = round($contractTotal + (float)$ledgerSections['standalone']['total_amount'], 2);
                $paidAmount = round($contractPaid + (float)$ledgerSections['standalone']['paid_amount'], 2);
                $ledgerSections['package']['gross_amount'] = round((float)$contractSummary['package_gross'], 2);
                $ledgerSections['package']['discount_amount'] = round((float)$contractSummary['package_discount'], 2);
                $ledgerSections['package']['issued_total_amount'] = $issuedPackageTotal;
                $ledgerSections['package']['unbilled_amount'] = round(max(0, $contractTotal - $issuedPackageTotal), 2);
                $ledgerSections['package']['discount_label'] = $contractDiscount
                    ? implode(' + ', array_keys($contractDiscount['labels']))
                    : '';
                $ledgerSections['package']['total_amount'] = $contractTotal;
                $ledgerSections['package']['paid_amount'] = $contractPaid;
                $ledgerSections['package']['balance'] = round(max(0, $contractTotal - $contractPaid), 2);

                $contractDue = $contractSummary['next_due_date'] ?? null;
                if ($contractDue !== null && ($nextDue === null || strtotime($contractDue) < strtotime($nextDue))) {
                    $nextDue = $contractDue;
                }
            }

            $fullyDiscountedContract = $useAccountContract
                && (float)($contractSummary['package_gross'] ?? 0) > 0.009
                && (float)($contractSummary['package_total'] ?? 0) <= 0.009;
            $groupStatus = $fullyDiscountedContract
                ? 'exempted'
                : ($totalAmount <= 0 && $terminalStatuses
                    ? (isset($terminalStatuses['exempted']) ? 'exempted' : 'cancelled')
                : ($hasOverdue
                    ? 'overdue'
                    : ($paidAmount <= 0 ? 'unpaid' : ($paidAmount + 0.009 >= $totalAmount ? 'paid' : 'partial'))));

            $first = $representative;
            $groupedInvoices[] = [
                'id'                   => (int)($first['id'] ?? 0),
                'is_student_group'     => true,
                'student_group_id'     => 'student_' . $studentId,
                'invoice_children'     => $rows,
                'collection_sources'   => $collectionSources[$studentId] ?? [],
                'invoice_count'        => count($rows),
                'ledger_sections'      => $ledgerSections,
                'package_invoice_count' => $ledgerSections['package']['count'],
                'historical_invoice_count' => $ledgerSections['historical']['count'],
                'standalone_invoice_count' => $ledgerSections['standalone']['count'],
                'package_balance'      => $ledgerSections['package']['balance'],
                'package_issued_amount' => (float)($ledgerSections['package']['issued_total_amount'] ?? $ledgerSections['package']['total_amount']),
                'package_unbilled_amount' => (float)($ledgerSections['package']['unbilled_amount'] ?? 0),
                'standalone_balance'   => $ledgerSections['standalone']['balance'],
                'contract_gross_amount' => round((float)($contractSummary['package_gross'] ?? $ledgerSections['package']['total_amount']), 2),
                'contract_discount_amount' => round((float)($contractSummary['package_discount'] ?? 0), 2),
                'account_contract_summary' => $contractSummary ? [
                    'label' => 'Overall package contract',
                    'count' => (int)$contractSummary['package_count'],
                    'total_amount' => round((float)$contractSummary['package_total'], 2),
                    'paid_amount' => round((float)$contractSummary['package_paid'], 2),
                    'balance' => round(max(0, (float)$contractSummary['package_total'] - (float)$contractSummary['package_paid']), 2),
                    'next_due_date' => $contractSummary['next_due_date'] ?? null,
                ] : null,
                'is_filtered_scope' => !in_array($f_status, ['', 'all'], true),
                'concession_summary'   => $contractDiscount ? implode(' + ', array_keys($contractDiscount['labels'])) : '',
                'concession_policy'    => $contractDiscount ? implode(' + ', array_keys($contractDiscount['policies'])) : '',
                'concession_rate'      => $contractDiscount ? implode(' + ', array_keys($contractDiscount['rates'])) : '',
                'reschedulable_package_invoices' => $reschedulablePackageInvoices,
                'installment_display_count' => $isInstallmentSchedule ? $rollInstallmentCount : $historicalInstallmentPayments,
                'paid_invoice_count'   => $paidCount,
                'unpaid_invoice_count' => $unpaidCount,
                'is_installment_schedule' => $isInstallmentSchedule,
                'is_historical_installments' => $isHistoricalInstallments,
                'consumer_number'      => $isInstallmentSchedule
                    ? ($rollInstallmentCount . ' installments')
                    : ($isHistoricalInstallments
                        ? ($historicalInstallmentPayments . ' payments')
                        : (count($rows) === 1
                            ? (string)($rows[0]['voucher_number'] ?? $rows[0]['consumer_number'] ?? '—')
                            : (count($rows) . ' vouchers'))),
                'student_id'           => $studentId,
                'student_name'         => $first['student_name'] ?? '',
                 'father_name'          => $first['father_name'] ?? '',
                 'technology_transfer_from_roll' => $first['technology_transfer_from_roll'] ?? '',
                'class_name'           => $first['class_name'] ?? '',
                'roll_no'              => $first['roll_no'] ?? '',
                'old_roll_no'          => $first['old_roll_no'] ?? '',
                'student_session_name' => $first['student_session_name'] ?? '',
                'section'              => $first['section'] ?? '',
                'tech_name'            => $first['tech_name'] ?? '',
                'dept_name'            => $first['dept_name'] ?? '',
                'title'                => $isInstallmentSchedule
                    ? ($rollInstallmentCount . ' installment' . ($rollInstallmentCount === 1 ? '' : 's') . ($unpaidCount > 0 ? ' + ' . $unpaidCount . ' due' : ''))
                    : ($isHistoricalInstallments
                        ? ($historicalInstallmentPayments . ' recorded installment payments')
                        : (count($rows) . ' invoice' . (count($rows) === 1 ? '' : 's'))),
                'issue_date'           => $latestIssueDate ?? ($first['issue_date'] ?? null),
                'due_date'             => $nextDue ?? ($first['due_date'] ?? $today),
                'last_received_date'   => $lastReceivedDate,
                'listed_total_amount'  => $listedTotalAmount,
                'listed_paid_amount'   => $listedPaidAmount,
                'listed_balance_amount' => round(max(0, $listedTotalAmount - $listedPaidAmount), 2),
                'total_amount'         => round($totalAmount, 2),
                'paid_amount'          => round($paidAmount, 2),
                'balance_amount'       => round(max(0, $totalAmount - $paidAmount), 2),
                'status'               => $groupStatus,
                'token'                => $first['token'] ?? '',
                'session_id'           => $first['session_id'] ?? $active_sess_id,
                'fee_plan_id'          => $first['fee_plan_id'] ?? null,
            ];
        }

        return [
            'invoices'          => $groupedInvoices,
            'total_records'     => $total_records,
            'total_pages'       => $total_pages,
            'page'              => $page,
            'limit'             => $limit,
            'offset'            => $offset,
            'structures'        => $structures,
            'fee_heads'         => $fee_heads,
            'fee_plans'         => $fee_plans,
            'class_list'        => $class_list,
            'sessions'          => $sessions,
            'departments'       => $departments,
            'active_session_id' => $active_sess_id,
            'q_inv'             => $q_inv,
            'f_sess'            => $f_sess,
            'f_status'          => $f_status,
            'f_type'            => $f_type,
            'fee_head_id'       => $feeHeadFilter === 'admission_tuition' ? $feeHeadFilter : $f_fee_head_id,
            'readmission_filters' => $readmission_filters,
            'filter_dt'         => $filter_dt
        ];
    }

    private function getReadmissionInvoiceFilters(): array {
        $stmt = $this->conn->prepare("SELECT DISTINCT source_session.id AS source_session_id,
                COALESCE(NULLIF(source_session.name, ''), source_session.session_name) AS source_session_name
            FROM student_admissions readmit_admission
            JOIN student_admissions source_admission
              ON source_admission.id = readmit_admission.previous_admission_id
             AND source_admission.institution_id = readmit_admission.institution_id
            JOIN academic_sessions source_session
              ON source_session.id = source_admission.academic_session_id
             AND source_session.institution_id = readmit_admission.institution_id
            JOIN student_fee_plan_assignments assignment
              ON assignment.admission_id = readmit_admission.id
             AND assignment.institution_id = readmit_admission.institution_id
            WHERE readmit_admission.institution_id = ?
              AND readmit_admission.admission_type = 'readmission'
              AND (
                  EXISTS (
                      SELECT 1 FROM fee_invoices invoice
                      WHERE invoice.institution_id = assignment.institution_id
                        AND invoice.fee_assignment_id = assignment.id
                  )
                  OR EXISTS (
                      SELECT 1
                      FROM fee_invoice_items item
                      JOIN fee_invoices invoice ON invoice.id = item.invoice_id AND invoice.institution_id = item.institution_id
                      WHERE item.institution_id = assignment.institution_id
                        AND item.fee_assignment_id = assignment.id
                  )
              )
            ORDER BY source_session.id DESC");
        if (!$stmt) return [];
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return array_map(static fn(array $row): array => [
            'value' => 'readmission:' . (int)$row['source_session_id'],
            'label' => 'Re-admission from ' . (string)$row['source_session_name'],
        ], $rows);
    }

    public function getBulkStudentCount(string $targetClass, ?int $deptId, ?int $techId, ?int $structureId = null, ?string $dueDate = null): int {
        $structure = null;
        if ($structureId !== null && $structureId > 0) {
            $structureStmt = $this->conn->prepare("SELECT fs.title, fs.class_name, fs.department_id, fs.technology_id
                FROM fee_structures fs
                JOIN fee_heads fh ON fh.id = fs.fee_head_id AND fh.institution_id = fs.institution_id AND fh.is_active = 1
                WHERE fs.id = ? AND fs.institution_id = ? AND fs.is_active = 1 AND fs.amount > 0");
            if (!$structureStmt) return 0;
            $structureStmt->bind_param('ii', $structureId, $this->institutionId);
            $structureStmt->execute();
            $structure = $structureStmt->get_result()->fetch_assoc();
            $structureStmt->close();
            if (!$structure) return 0;
        }

        $query = "SELECT COUNT(*) as count FROM students s";
        if ($deptId || !empty($structure['department_id'])) {
            $query .= " JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)";
        }
        require_once __DIR__ . '/LifecycleFeature.php';
        $query .= " WHERE s.institution_id = ? AND (s.session_id = ? OR ? IS NULL) AND LOWER(s.status) = 'active'";
        if (LifecycleFeature::isAvailable($this->conn)) {
            $query .= " AND (
                            NOT EXISTS (SELECT 1 FROM student_admissions sa_chk WHERE sa_chk.student_id = s.id AND sa_chk.institution_id = s.institution_id)
                            OR EXISTS (SELECT 1 FROM student_admissions sa_act WHERE sa_act.student_id = s.id AND sa_act.institution_id = s.institution_id AND (sa_act.academic_session_id = s.session_id OR s.session_id IS NULL) AND sa_act.status = 'active')
                        )";
        }
        $params = [$this->institutionId, $this->activeSessionId, $this->activeSessionId];
        $types = "iii";

        if ($targetClass !== 'All') {
            $query .= " AND TRIM(s.class_name) = TRIM(?)";
            $params[] = $targetClass;
            $types .= "s";
        }

        if ($techId) {
            $query .= " AND s.technology_id = ?";
            $params[] = $techId;
            $types .= "i";
        } elseif ($deptId) {
            $query .= " AND t.dept_id = ?";
            $params[] = $deptId;
            $types .= "i";
        }

        if ($structure) {
            if (!empty($structure['class_name'])) {
                $query .= " AND TRIM(s.class_name) = TRIM(?)";
                $params[] = (string)$structure['class_name'];
                $types .= 's';
            }
            if (!empty($structure['technology_id'])) {
                $query .= " AND s.technology_id = ?";
                $params[] = (int)$structure['technology_id'];
                $types .= 'i';
            } elseif (!empty($structure['department_id'])) {
                $query .= " AND t.dept_id = ?";
                $params[] = (int)$structure['department_id'];
                $types .= 'i';
            }
            if ($dueDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
                $query .= " AND NOT EXISTS (
                    SELECT 1 FROM fee_invoices existing
                    WHERE existing.institution_id = s.institution_id
                      AND existing.student_id = s.id
                      AND existing.title = ?
                      AND existing.due_date = ?
                )";
                $params[] = (string)$structure['title'];
                $params[] = $dueDate;
                $types .= 'ss';
            }
        }

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return intval($res['count'] ?? 0);
    }

    public function getBulkOneOffRunPreview(
        ?int $structureId,
        string $targetClass,
        ?int $deptId,
        ?int $techId,
        string $dueDate
    ): array {
        if (!$structureId || $structureId <= 0) {
            return ['status' => 'error', 'message' => 'Please select a fee template.'];
        }
        if (!$this->isValidNewDueDate($dueDate)) {
            return ['status' => 'error', 'message' => 'Due date must be today or a future date.'];
        }

        $structureStmt = $this->conn->prepare("SELECT fs.id, fs.title, fs.amount, fs.class_name, fs.department_id, fs.technology_id,
                    fs.fee_head_id, fh.head_code, fh.title AS fee_head_title, fh.category_type AS head_category
                FROM fee_structures fs
                JOIN fee_heads fh
                  ON fh.id = fs.fee_head_id
                 AND fh.institution_id = fs.institution_id
                 AND fh.is_active = 1
                WHERE fs.id = ? AND fs.institution_id = ? AND fs.is_active = 1 AND fs.amount > 0");
        if (!$structureStmt) {
            return ['status' => 'error', 'message' => 'Unable to prepare the one-off fee preview.'];
        }
        $structureStmt->bind_param('ii', $structureId, $this->institutionId);
        $structureStmt->execute();
        $structure = $structureStmt->get_result()->fetch_assoc();
        $structureStmt->close();
        if (!$structure) {
            return ['status' => 'error', 'message' => 'The selected fee template is inactive or has no valid rate.'];
        }

        $query = "SELECT s.id AS student_id, s.session_id, s.name AS student_name, s.roll_no,
                         s.class_name, s.section, COALESCE(t.name, '') AS technology_name,
                         COALESCE(d.name, '') AS department_name
                  FROM students s
                  LEFT JOIN technologies t
                    ON t.id = s.technology_id
                   AND EXISTS (
                       SELECT 1 FROM departments td
                       WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
                   )
                  LEFT JOIN departments d
                    ON d.id = t.dept_id AND d.institution_id = s.institution_id
                  WHERE s.institution_id = ?
                    AND (s.session_id = ? OR ? IS NULL)
                    AND LOWER(s.status) = 'active'";
        require_once __DIR__ . '/LifecycleFeature.php';
        if (LifecycleFeature::isAvailable($this->conn)) {
            $query .= " AND (
                            NOT EXISTS (
                                SELECT 1 FROM student_admissions sa_chk
                                WHERE sa_chk.student_id = s.id AND sa_chk.institution_id = s.institution_id
                            )
                            OR EXISTS (
                                SELECT 1 FROM student_admissions sa_act
                                WHERE sa_act.student_id = s.id
                                  AND sa_act.institution_id = s.institution_id
                                  AND (sa_act.academic_session_id = s.session_id OR s.session_id IS NULL)
                                  AND sa_act.status = 'active'
                            )
                        )";
        }
        $query .= " AND NOT EXISTS (
                        SELECT 1 FROM fee_invoices existing
                        WHERE existing.institution_id = s.institution_id
                          AND existing.student_id = s.id
                          AND existing.title = ?
                          AND existing.due_date = ?
                    )";
        if (in_array((string)$structure['head_category'], ['tuition', 'tuition_academic'], true)) {
            $query .= " AND NOT EXISTS (SELECT 1 FROM student_fee_plan_assignments held
                WHERE held.institution_id = s.institution_id AND held.student_id = s.id
                  AND held.session_id = s.session_id AND held.status = 'active'
                  AND held.financial_purpose = 'tuition' AND held.billing_mode = 'installments'
                  AND held.next_due_date IS NULL)";
        }
        $params = [$this->institutionId, $this->activeSessionId, $this->activeSessionId, (string)$structure['title'], $dueDate];
        $types = 'iiiss';

        if ($targetClass !== 'All' && trim($targetClass) !== '') {
            $query .= ' AND TRIM(s.class_name) = TRIM(?)';
            $params[] = trim($targetClass);
            $types .= 's';
        }
        if ($techId) {
            $query .= ' AND s.technology_id = ?';
            $params[] = $techId;
            $types .= 'i';
        } elseif ($deptId) {
            $query .= ' AND t.dept_id = ?';
            $params[] = $deptId;
            $types .= 'i';
        }
        if (!empty($structure['class_name'])) {
            $query .= ' AND TRIM(s.class_name) = TRIM(?)';
            $params[] = (string)$structure['class_name'];
            $types .= 's';
        }
        if (!empty($structure['technology_id'])) {
            $query .= ' AND s.technology_id = ?';
            $params[] = (int)$structure['technology_id'];
            $types .= 'i';
        } elseif (!empty($structure['department_id'])) {
            $query .= ' AND t.dept_id = ?';
            $params[] = (int)$structure['department_id'];
            $types .= 'i';
        }
        $query .= ' ORDER BY s.roll_no, s.name, s.id';

        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Unable to prepare the one-off fee candidates.'];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $row['structure_id'] = $structureId;
            $row['title'] = (string)$structure['title'];
            $row['fee_head_code'] = (string)($structure['head_code'] ?? '');
            $row['fee_head_title'] = (string)($structure['fee_head_title'] ?? $structure['title']);
            $row['amount'] = round((float)$structure['amount'], 2);
            $row['due_date'] = $dueDate;
            $row['status_label'] = 'Ready';
            $rows[] = $row;
        }
        $stmt->close();

        $fingerprint = [
            'structure_id' => $structureId,
            'target_class' => $targetClass,
            'department_id' => $deptId,
            'technology_id' => $techId,
            'due_date' => $dueDate,
            'rows' => array_map(static fn(array $row): array => [
                (int)$row['student_id'],
                (int)($row['session_id'] ?? 0),
                number_format((float)$row['amount'], 2, '.', ''),
            ], $rows),
        ];
        $previewKey = hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_SLASHES) ?: '[]');

        return [
            'status' => 'success',
            'count' => count($rows),
            'total' => round(count($rows) * (float)$structure['amount'], 2),
            'preview_key' => $previewKey,
            'template' => [
                'id' => $structureId,
                'title' => (string)$structure['title'],
                'fee_head_code' => (string)($structure['head_code'] ?? ''),
                'fee_head_title' => (string)($structure['fee_head_title'] ?? $structure['title']),
                'amount' => round((float)$structure['amount'], 2),
            ],
            'rows' => $rows,
        ];
    }

    private function normalizeSelectedIds(array $ids): array {
        if (count($ids) > 5000) return [];
        $normalized = [];
        foreach ($ids as $id) {
            if ((is_int($id) || (is_string($id) && ctype_digit($id))) && (int)$id > 0) {
                $normalized[(int)$id] = (int)$id;
            }
        }
        $normalized = array_values($normalized);
        sort($normalized);
        return $normalized;
    }

    public function buildBulkOneOffPreviewCsv(
        ?int $structureId,
        string $targetClass,
        ?int $deptId,
        ?int $techId,
        string $dueDate,
        string $expectedPreviewKey,
        string $institutionName,
        ?array $selectedStudentIds = null
    ): array {
        $preview = $this->getBulkOneOffRunPreview($structureId, $targetClass, $deptId, $techId, $dueDate);
        if (($preview['status'] ?? '') !== 'success') return $preview;
        if ($expectedPreviewKey === '' || !hash_equals((string)$preview['preview_key'], $expectedPreviewKey)) {
            return ['status' => 'error', 'message' => 'The one-off fee candidates changed after preview. Preview again before exporting.'];
        }

        $previewRows = $preview['rows'] ?? [];
        if ($selectedStudentIds !== null) {
            $selection = $this->normalizeSelectedIds($selectedStudentIds);
            $eligibleIds = array_map(static fn(array $row): int => (int)$row['student_id'], $previewRows);
            if (!$selection) return ['status' => 'error', 'message' => 'Select at least one student.'];
            if (array_diff($selection, $eligibleIds)) return ['status' => 'error', 'message' => 'One or more selected students are no longer eligible. Preview again.'];
            $selectedLookup = array_fill_keys($selection, true);
            $previewRows = array_values(array_filter($previewRows, static fn(array $row): bool => isset($selectedLookup[(int)$row['student_id']])));
        }

        $template = $preview['template'] ?? [];
        $rows = [
            ['ScholarAIMS Bulk One-off Fee Preview'],
            ['Institution', $institutionName],
            ['Generated at', (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d H:i:s T')],
            ['Preview key', (string)$preview['preview_key']],
            ['Fee template', (string)($template['title'] ?? '')],
            ['Fee head', trim((string)($template['fee_head_code'] ?? '') . ' ' . (string)($template['fee_head_title'] ?? ''))],
            ['Due date', $dueDate],
            ['Target class', $targetClass],
            ['Ready students', count($previewRows)],
            ['Projected total', number_format(array_sum(array_map(static fn(array $row): float => (float)$row['amount'], $previewRows)), 2, '.', '')],
            [],
            ['Status', 'Student', 'Roll No', 'Class', 'Section', 'Program', 'Fee Head Code', 'Fee Head', 'Invoice Title', 'Due Date', 'Amount'],
        ];
        foreach ($previewRows as $row) {
            $rows[] = [
                'Ready',
                (string)($row['student_name'] ?? ''),
                (string)($row['roll_no'] ?? ''),
                (string)($row['class_name'] ?? ''),
                (string)($row['section'] ?? ''),
                (string)($row['technology_name'] ?: ($row['department_name'] ?? '')),
                (string)($row['fee_head_code'] ?? ''),
                (string)($row['fee_head_title'] ?? ''),
                (string)($row['title'] ?? ''),
                (string)($row['due_date'] ?? ''),
                number_format((float)($row['amount'] ?? 0), 2, '.', ''),
            ];
        }

        return [
            'status' => 'success',
            'filename' => 'bulk-one-off-preview-' . date('Ymd-His') . '.csv',
            'content' => $this->renderAuditCsv($rows),
        ];
    }

    public function buildScheduledBillingPreviewCsv(
        string $billingMonth,
        string $targetClass,
        ?int $deptId,
        ?int $techId,
        string $runType,
        ?int $studentId,
        string $expectedPreviewKey,
        string $institutionName,
        ?array $selectedAssignmentIds = null
    ): array {
        $preview = $this->getScheduledBillingRunPreview($billingMonth, $targetClass, $deptId, $techId, $runType, $studentId);
        if (($preview['status'] ?? '') !== 'success') return $preview;
        if ($expectedPreviewKey === '' || !hash_equals((string)$preview['preview_key'], $expectedPreviewKey)) {
            return ['status' => 'error', 'message' => 'The scheduled billing candidates changed after preview. Preview again before exporting.'];
        }

        $previewRows = $preview['rows'] ?? [];
        if ($selectedAssignmentIds !== null) {
            $selection = $this->normalizeSelectedIds($selectedAssignmentIds);
            $eligibleIds = array_map(static fn(array $row): int => (int)$row['assignment_id'], $previewRows);
            if (!$selection) return ['status' => 'error', 'message' => 'Select at least one scheduled challan.'];
            if (array_diff($selection, $eligibleIds)) return ['status' => 'error', 'message' => 'One or more selected arrangements are no longer eligible. Preview again.'];
            $selectedLookup = array_fill_keys($selection, true);
            $previewRows = array_values(array_filter($previewRows, static fn(array $row): bool => isset($selectedLookup[(int)$row['assignment_id']])));
        }

        $rows = [
            ['ScholarAIMS Scheduled Billing Preview'],
            ['Institution', $institutionName],
            ['Generated at', (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d H:i:s T')],
            ['Preview key', (string)$preview['preview_key']],
            ['Run type', str_replace('_', ' ', $runType)],
            ['Billing month', (string)($preview['month'] ?? $billingMonth)],
            ['Target class', $targetClass],
            ['Ready records', count($previewRows)],
            ['Skipped records', (int)($preview['skipped_count'] ?? 0)],
            ['New challans total', number_format(array_sum(array_map(static fn(array $row): float => (float)$row['balance_amount'], $previewRows)), 2, '.', '')],
            ['Account outstanding', number_format((float)($preview['account_outstanding_total'] ?? 0), 2, '.', '')],
            [],
            ['Status', 'Student', 'Roll No', 'Class', 'Section', 'Program', 'Package', 'Arrangement', 'Installment', 'Due Date', 'Existing Open', 'Unbilled', 'New Challan', 'Remaining After Charge', 'Account Outstanding'],
        ];
        foreach ($previewRows as $row) {
            $rows[] = [
                'Ready',
                (string)($row['student_name'] ?? ''),
                (string)($row['roll_no'] ?? ''),
                (string)($row['class_name'] ?? ''),
                (string)($row['section'] ?? ''),
                (string)($row['technology_name'] ?? ''),
                (string)($row['plan_name'] ?? ''),
                (string)($row['arrangement_label'] ?? ''),
                (string)($row['installment_no'] ?? '') . '/' . (string)($row['installment_count'] ?? ''),
                (string)($row['due_date'] ?? ''),
                number_format((float)($row['existing_open_amount'] ?? 0), 2, '.', ''),
                number_format((float)($row['unbilled_amount'] ?? 0), 2, '.', ''),
                number_format((float)($row['balance_amount'] ?? 0), 2, '.', ''),
                number_format((float)($row['remaining_after_charge'] ?? 0), 2, '.', ''),
                number_format((float)($row['account_outstanding_amount'] ?? 0), 2, '.', ''),
            ];
        }
        if (!empty($preview['skipped_reasons'])) {
            $rows[] = [];
            $rows[] = ['Exclusion summary', 'Count'];
            foreach ($preview['skipped_reasons'] as $reason => $count) {
                $rows[] = [str_replace('_', ' ', (string)$reason), (int)$count];
            }
        }

        return [
            'status' => 'success',
            'filename' => 'scheduled-billing-preview-' . preg_replace('/[^0-9-]/', '', (string)($preview['month'] ?? $billingMonth)) . '-' . date('His') . '.csv',
            'content' => $this->renderAuditCsv($rows),
        ];
    }

    private function renderAuditCsv(array $rows): string {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) throw new RuntimeException('Unable to create the CSV preview.');
        foreach ($rows as $row) {
            $safeRow = array_map(static function($value) {
                $text = (string)$value;
                return preg_match('/^[=+\-@\t\r]/', $text) ? "'" . $text : $text;
            }, $row);
            fputcsv($stream, $safeRow);
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);
        return $content === false ? '' : $content;
    }

    private function calculateBulkPlanAmount(int $planId, ?int $academicYearNo): float {
        static $cache = [];
        $cacheKey = $this->institutionId . '|' . $planId . '|' . ($academicYearNo ?? 'all');
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        $stmt = $this->conn->prepare("
            SELECT COALESCE(SUM(pi.amount), 0) AS total
            FROM fee_plan_items pi
            JOIN fee_plans fp ON fp.id = pi.plan_id AND fp.institution_id = ?
            WHERE pi.plan_id = ?
              AND (? IS NULL OR pi.academic_year_no IS NULL OR pi.academic_year_no = ?)
        ");
        $stmt->bind_param("iiii", $this->institutionId, $planId, $academicYearNo, $academicYearNo);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $cache[$cacheKey] = (float)($row['total'] ?? 0);
        return $cache[$cacheKey];
    }

    /**
     * Pure contract projection shared by single and bulk assigned-package billing.
     * It never trusts a browser total and never mutates financial state.
     */
    private static function projectAssignmentCharge(
        array $assignment,
        float $billedAmount,
        string $amountMode = 'scheduled',
        float $fixedAmount = 0.0
    ): array {
        $contractNet = round((float)($assignment['contract_net_amount'] ?? 0), 2);
        $unbilled = round(max(0, $contractNet - max(0, $billedAmount)), 2);
        if ($contractNet <= 0) {
            return ['status' => 'skipped', 'reason_code' => 'missing_contract_snapshot', 'message' => 'The package contract has no reconciled net amount.'];
        }
        if ($unbilled <= 0) {
            return ['status' => 'skipped', 'reason_code' => 'no_unbilled_balance', 'message' => 'The package has no unbilled balance.'];
        }

        $nextNo = (int)($assignment['next_installment_no'] ?? 0);
        $count = max(1, (int)($assignment['installment_count'] ?? 1));

        if ($amountMode === 'remaining') {
            $chargeAmount = $unbilled;
        } elseif ($amountMode === 'fixed') {
            $chargeAmount = round($fixedAmount, 2);
        } elseif ($amountMode === 'scheduled') {
            if ($nextNo < 1) {
                return ['status' => 'skipped', 'reason_code' => 'missing_next_installment', 'message' => 'The package has no next installment configured.'];
            }
            if ($nextNo > $count) {
                return ['status' => 'skipped', 'reason_code' => 'installment_count_exhausted', 'message' => 'The configured installment count has already been exhausted.'];
            }
            if (($assignment['billing_mode'] ?? '') === 'deferred') {
                $chargeAmount = $unbilled;
            } elseif (($assignment['billing_mode'] ?? '') === 'installments') {
                $chargeAmount = round((float)($nextNo === 1
                    ? ($assignment['first_installment_amount'] ?? 0)
                    : ($nextNo === 2 && ($assignment['second_installment_amount'] ?? null) !== null
                        ? $assignment['second_installment_amount']
                        : ($assignment['recurring_amount'] ?? 0))), 2);
                if ($chargeAmount <= 0) {
                    return ['status' => 'skipped', 'reason_code' => 'missing_scheduled_amount', 'message' => 'The next installment amount is not configured.'];
                }
                $chargeAmount = $nextNo === $count ? $unbilled : min($chargeAmount, $unbilled);
            } else {
                return ['status' => 'skipped', 'reason_code' => 'unsupported_billing_mode', 'message' => 'The package is not configured for scheduled billing.'];
            }
        } else {
            return ['status' => 'skipped', 'reason_code' => 'invalid_amount_mode', 'message' => 'The package charge amount mode is invalid.'];
        }

        if ($chargeAmount <= 0) {
            return ['status' => 'skipped', 'reason_code' => 'invalid_charge_amount', 'message' => 'The charge amount must be greater than zero.'];
        }
        if ($chargeAmount > $unbilled + 0.009) {
            return ['status' => 'skipped', 'reason_code' => 'charge_exceeds_unbilled', 'message' => 'The charge amount exceeds the unbilled package balance.'];
        }
        if ($amountMode === 'scheduled' && $nextNo >= $count && $chargeAmount + 0.009 < $unbilled) {
            return ['status' => 'skipped', 'reason_code' => 'final_installment_incomplete', 'message' => 'The final configured installment does not cover the remaining package balance.'];
        }

        return [
            'status' => 'ready',
            'reason_code' => null,
            'charge_amount' => round($chargeAmount, 2),
            'unbilled_amount' => $unbilled,
            'remaining_after_charge' => round(max(0, $unbilled - $chargeAmount), 2),
            'installment_no' => $nextNo,
            'installment_count' => $count,
        ];
    }

    public function createAssignmentCharge(
        int $studentId,
        int $assignmentId,
        string $amountMode,
        float $fixedAmount,
        string $dueDate,
        int $userId,
        string $userEmail,
        array $institution,
        ?array $smsSettings = null,
        bool $hasActiveTransaction = false,
        ?string $billingPeriodKey = null
    ): array {
        if (!in_array($amountMode, ['scheduled', 'fixed', 'remaining'], true)) {
            return ['status' => 'error', 'message' => 'Select a valid package charge amount.'];
        }

        if (!$hasActiveTransaction) $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT a.*, fp.name AS plan_name
                FROM student_fee_plan_assignments a
                JOIN fee_plans fp ON fp.id = a.fee_plan_id AND fp.institution_id = a.institution_id
                WHERE a.id = ? AND a.institution_id = ? AND a.student_id = ? AND a.status = 'active'
                FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Unable to load the package arrangement.');
            $stmt->bind_param('iii', $assignmentId, $this->institutionId, $studentId);
            $stmt->execute();
            $assignment = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$assignment || empty($assignment['contract_net_amount'])) {
                throw new DomainException('The selected package arrangement is unavailable or has not been reconciled.');
            }
            if (($assignment['financial_purpose'] ?? '') === 'tuition' && $assignment['next_due_date'] === null) {
                throw new DomainException('Tuition billing starts after the admission balance is paid.');
            }

            $sum = $this->conn->prepare("SELECT COALESCE(SUM(ledger.amount), 0) AS issued_total
                FROM (
                    SELECT total_amount AS amount FROM fee_invoices
                    WHERE institution_id = ? AND fee_assignment_id = ? AND status NOT IN ('cancelled','exempted')
                    UNION ALL
                    SELECT fii.amount - fii.discount_amount AS amount
                    FROM fee_invoice_items fii
                    JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                    WHERE fii.institution_id = ? AND fii.fee_assignment_id = ?
                      AND legacy.fee_assignment_id IS NULL
                      AND legacy.status NOT IN ('cancelled','exempted')
                ) ledger");
            $sum->bind_param('iiii', $this->institutionId, $assignmentId, $this->institutionId, $assignmentId);
            $sum->execute();
            $issuedTotal = round((float)($sum->get_result()->fetch_assoc()['issued_total'] ?? 0), 2);
            $sum->close();
            $projection = self::projectAssignmentCharge($assignment, $issuedTotal, $amountMode, $fixedAmount);
            if (($projection['status'] ?? '') !== 'ready') {
                throw new DomainException((string)($projection['message'] ?? 'This package cannot be billed.'));
            }
            $unbilled = (float)$projection['unbilled_amount'];
            $nextNo = (int)$projection['installment_no'];
            $count = (int)$projection['installment_count'];
            $chargeAmount = (float)$projection['charge_amount'];
            $title = (string)$assignment['plan_name'] . ($count > 1 ? " (Installment {$nextNo}/{$count})" : '');
            $create = $this->createInvoice(
                $studentId,
                $title,
                0.0,
                $dueDate,
                (int)$assignment['fee_plan_id'],
                $userId,
                $userEmail,
                $institution,
                $smsSettings,
                true,
                null,
                !empty($assignment['academic_year_no']) ? (int)$assignment['academic_year_no'] : null,
                0.0,
                null,
                [
                    'assignment_id' => $assignmentId,
                    'billing_period_key' => $billingPeriodKey ?: ('installment:' . $nextNo),
                    'charge_amount' => $chargeAmount,
                    'installment_no' => $nextNo,
                    'installment_count' => $count,
                    'title' => $title,
                ]
            );
            if (($create['status'] ?? '') !== 'success') {
                throw new DomainException((string)($create['message'] ?? 'Unable to create the package charge.'));
            }

            $leftAfterCharge = (float)$projection['remaining_after_charge'];
            $followingNo = $leftAfterCharge > 0 ? $nextNo + 1 : null;
            $followingDate = null;
            if ($followingNo !== null) {
                if ($followingNo > $count) {
                    throw new DomainException('The charge leaves an unbilled balance beyond the configured installment count.');
                }
                $base = new DateTimeImmutable($dueDate, $this->instTz);
                $day = (int)$base->format('d');
                $first = $base->modify('first day of +' . max(1, (int)$assignment['interval_months']) . ' month');
                $followingDate = $first->setDate((int)$first->format('Y'), (int)$first->format('m'), min($day, (int)$first->format('t')))->format('Y-m-d');
            }
            $advance = $this->conn->prepare('UPDATE student_fee_plan_assignments SET next_installment_no = ?, next_due_date = ? WHERE id = ? AND institution_id = ?');
            if (!$advance) throw new RuntimeException('Unable to prepare the package schedule advance.');
            $advance->bind_param('isii', $followingNo, $followingDate, $assignmentId, $this->institutionId);
            if (!$advance->execute() || $advance->affected_rows !== 1) {
                $error = $advance->error;
                $advance->close();
                throw new RuntimeException('Unable to advance the package schedule. ' . $error);
            }
            $advance->close();
            if (!$hasActiveTransaction && !$this->conn->commit()) throw new RuntimeException('Unable to commit the package charge.');
            return $create + ['charge_amount' => $chargeAmount, 'remaining_unbilled' => $leftAfterCharge];
        } catch (DomainException $e) {
            if (!$hasActiveTransaction) $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            if (!$hasActiveTransaction) $this->conn->rollback();
            error_log('Assignment charge creation failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to create the package charge. No financial records were changed.'];
        }
    }

    public function getPackageBalanceRunPreview(
        string $amountMode,
        float $fixedAmount,
        string $targetClass,
        ?int $deptId,
        ?int $techId,
        string $dueDate
    ): array {
        if (!in_array($amountMode, ['fixed', 'remaining'], true)) {
            return ['status' => 'error', 'message' => 'Select a valid package billing method.'];
        }
        if ($amountMode === 'fixed' && $fixedAmount <= 0) {
            return ['status' => 'error', 'message' => 'Enter a fixed amount greater than zero.'];
        }
        if (!$this->isValidNewDueDate($dueDate)) {
            return ['status' => 'error', 'message' => 'Due date must be today or a future date.'];
        }

        $sql = "SELECT a.id AS assignment_id, a.student_id, a.contract_net_amount,
                       a.next_installment_no, a.installment_count,
                       s.name AS student_name, s.roll_no,
                       COALESCE((SELECT SUM(i.total_amount) FROM fee_invoices i
                           WHERE i.institution_id = a.institution_id AND i.fee_assignment_id = a.id
                             AND i.status NOT IN ('cancelled','exempted')), 0)
                       + COALESCE((SELECT SUM(fii.amount - fii.discount_amount)
                           FROM fee_invoice_items fii
                           JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                           WHERE fii.institution_id = a.institution_id AND fii.fee_assignment_id = a.id
                             AND legacy.fee_assignment_id IS NULL
                             AND legacy.status NOT IN ('cancelled','exempted')), 0) AS billed_amount
                FROM student_fee_plan_assignments a
                JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id
                LEFT JOIN technologies t ON t.id = s.technology_id
                  AND EXISTS (
                      SELECT 1 FROM departments d_scope
                      WHERE d_scope.id = t.dept_id AND d_scope.institution_id = a.institution_id
                  )
                WHERE a.institution_id = ?
                  AND (? IS NULL OR a.session_id = ?)
                  AND a.status = 'active'
                  AND a.contract_net_amount IS NOT NULL
                  AND a.next_installment_no IS NOT NULL
                  AND (a.financial_purpose <> 'tuition' OR a.next_due_date IS NOT NULL)
                  AND NOT EXISTS (
                      SELECT 1 FROM fee_invoices prior
                      WHERE prior.institution_id = a.institution_id
                        AND prior.fee_assignment_id = a.id
                        AND prior.billing_period_key = ?
                  )
                  AND LOWER(s.status) = 'active'";
        $params = [$this->institutionId, $this->activeSessionId, $this->activeSessionId, 'bulk:' . $dueDate];
        $types = 'iiis';
        if ($targetClass !== 'All' && trim($targetClass) !== '') {
            $sql .= ' AND TRIM(s.class_name) = TRIM(?)';
            $params[] = trim($targetClass);
            $types .= 's';
        }
        if ($techId) {
            $sql .= ' AND s.technology_id = ?';
            $params[] = $techId;
            $types .= 'i';
        } elseif ($deptId) {
            $sql .= ' AND t.dept_id = ?';
            $params[] = $deptId;
            $types .= 'i';
        }
        $sql .= ' ORDER BY s.roll_no, a.id';

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return ['status' => 'error', 'message' => 'Unable to prepare the package billing preview.'];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        $skipped = [];
        $total = 0.0;
        while ($row = $result->fetch_assoc()) {
            $unbilled = round(max(0, (float)$row['contract_net_amount'] - (float)$row['billed_amount']), 2);
            if ($unbilled <= 0) continue;
            $amount = $amountMode === 'remaining' ? $unbilled : round(min($fixedAmount, $unbilled), 2);
            $nextNo = (int)$row['next_installment_no'];
            $count = max($nextNo, (int)$row['installment_count']);
            if ($nextNo >= $count && $amount + 0.009 < $unbilled) {
                $skipped[] = ['student_name' => $row['student_name'], 'roll_no' => $row['roll_no'], 'reason' => 'Final configured charge must cover the remaining balance.'];
                continue;
            }
            $row['unbilled_amount'] = $unbilled;
            $row['charge_amount'] = $amount;
            $row['due_date'] = $dueDate;
            $rows[] = $row;
            $total += $amount;
        }
        $stmt->close();

        $fingerprintRows = array_map(static fn(array $row): array => [
            (int)$row['assignment_id'],
            (int)$row['student_id'],
            number_format((float)$row['unbilled_amount'], 2, '.', ''),
            number_format((float)$row['charge_amount'], 2, '.', ''),
            (string)$row['due_date'],
        ], $rows);
        $previewKey = hash('sha256', json_encode($fingerprintRows, JSON_UNESCAPED_SLASHES) ?: '[]');

        return [
            'status' => 'success',
            'count' => count($rows),
            'total' => round($total, 2),
            'skipped_count' => count($skipped),
            'preview_key' => $previewKey,
            'rows' => $rows,
            'skipped' => $skipped,
        ];
    }

    public function issuePackageBalanceRun(
        string $amountMode,
        float $fixedAmount,
        string $targetClass,
        ?int $deptId,
        ?int $techId,
        string $dueDate,
        int $userId,
        string $userEmail,
        array $institution,
        ?array $smsSettings = null,
        string $expectedPreviewKey = '',
        bool $notifyEmail = false,
        bool $notifyPhone = false
    ): array {
        $preview = $this->getPackageBalanceRunPreview($amountMode, $fixedAmount, $targetClass, $deptId, $techId, $dueDate);
        if ($expectedPreviewKey === '' || !hash_equals((string)($preview['preview_key'] ?? ''), $expectedPreviewKey)) {
            return ['status' => 'error', 'message' => 'The package balances changed after preview. Preview the run again before issuing invoices.'];
        }
        if (($preview['status'] ?? '') !== 'success' || empty($preview['rows'])) {
            return ($preview['status'] ?? '') === 'success'
                ? ['status' => 'error', 'message' => 'No matching students have an unbilled assigned package balance.']
                : $preview;
        }

        $invoiceIds = [];
        $this->conn->begin_transaction();
        try {
            foreach ($preview['rows'] as $row) {
                $created = $this->createAssignmentCharge(
                    (int)$row['student_id'],
                    (int)$row['assignment_id'],
                    $amountMode,
                    (float)$row['charge_amount'],
                    $dueDate,
                    $userId,
                    $userEmail,
                    $institution,
                    $smsSettings,
                    true,
                    'bulk:' . $dueDate
                );
                if (($created['status'] ?? '') !== 'success') {
                    throw new RuntimeException((string)($created['message'] ?? 'Unable to create a package charge.'));
                }
                $invoiceIds[] = (int)$created['invoice_id'];
            }

            $tokens = [];
            if ($invoiceIds) {
                $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
                $tokenStmt = $this->conn->prepare("SELECT token FROM fee_invoices WHERE institution_id = ? AND id IN ($placeholders) ORDER BY id");
                $tokenTypes = 'i' . str_repeat('i', count($invoiceIds));
                $tokenParams = array_merge([$this->institutionId], $invoiceIds);
                $tokenStmt->bind_param($tokenTypes, ...$tokenParams);
                $tokenStmt->execute();
                $tokens = array_column($tokenStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'token');
                $tokenStmt->close();
            }
            $notification = $this->stageInvoiceNotifications($invoiceIds, $institution, $smsSettings, $notifyEmail, $notifyPhone, 'package_balance_challan');
            $count = count($invoiceIds);
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'PACKAGE_BALANCE_RUN_ISSUED', "Issued {$count} assigned-package invoices for Class: {$targetClass}")) {
                throw new RuntimeException('Package billing audit event could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the package billing run.');
            $notificationCounts = $this->dispatchStagedInvoiceEmails($notification);
            $message = "Successfully issued {$count} package invoices.";
            if ($notifyEmail || $notifyPhone) $message .= $this->formatInvoiceNotificationSummary($notificationCounts);
            return ['status' => 'success', 'message' => $message, 'count' => $count, 'tokens' => $tokens, 'notifications' => $notificationCounts];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Package balance run failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Package billing failed. No invoices were created.'];
        }
    }

    public function getScheduledBillingRunPreview(
        string $billingMonth,
        string $targetClass = 'All',
        ?int $deptId = null,
        ?int $techId = null,
        string $runType = 'monthly_installments',
        ?int $studentId = null
    ): array {
        $validRunTypes = ['monthly_installments', 'promised_balances', 'final_settlement'];
        if (!in_array($runType, $validRunTypes, true)) {
            return ['status' => 'error', 'message' => 'Select a valid scheduled billing run type.'];
        }

        $financeSettings = (new FeeSettingsService($this->conn, $this->institutionId))->getFinanceSettings();
        $cycleStartMonth = max(1, min(12, (int)($financeSettings['billing_cycle_start_month'] ?? 7)));
        $finalMonth = max(1, min(12, (int)($financeSettings['billing_final_settlement_month'] ?? 4)));
        if ($runType === 'final_settlement') {
            if (empty($financeSettings['billing_final_settlement_enabled'])) {
                return ['status' => 'error', 'message' => 'Final settlement is disabled in Finance Settings.'];
            }
            $billingMonth = $this->resolveFinalSettlementBillingMonth($cycleStartMonth, $finalMonth) ?? '';
            if ($billingMonth === '') {
                return ['status' => 'error', 'message' => 'The closing month could not be resolved from the active academic session. Configure the session dates before running final settlement.'];
            }
        }

        if (!preg_match('/^\d{4}-\d{2}$/', $billingMonth)) {
            return ['status' => 'error', 'message' => 'Select a valid billing month.'];
        }
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $billingMonth . '-01', $this->instTz);
        if (!$start || $start->format('Y-m') !== $billingMonth) {
            return ['status' => 'error', 'message' => 'Select a valid billing month.'];
        }
        $end = $start->modify('last day of this month');

        $dueDays = max(1, (int)($financeSettings['billing_default_due_days'] ?? 15));
        $minimumInvoiceDueDate = (new DateTimeImmutable('today', $this->instTz))
            ->modify('+' . $dueDays . ' days')
            ->format('Y-m-d');
        $selectedMonthDueDate = $start->modify('+' . $dueDays . ' days')->format('Y-m-d');
        $catchUpPolicy = (string)($financeSettings['billing_catch_up_policy'] ?? 'one_current_charge');
        if (!in_array($catchUpPolicy, ['one_current_charge', 'all_due_charges'], true)) {
            $catchUpPolicy = 'one_current_charge';
        }
        $selectedMonthNo = (int)$start->format('n');
        $cycleMonths = [];
        $cursorMonth = $cycleStartMonth;
        for ($i = 0; $i < 12; $i++) {
            $cycleMonths[] = $cursorMonth;
            if ($cursorMonth === $finalMonth) break;
            $cursorMonth = $cursorMonth === 12 ? 1 : $cursorMonth + 1;
        }
        if ($runType === 'final_settlement') {
            // The month is derived from Finance Settings and the active session above.
        } elseif (!in_array($selectedMonthNo, $cycleMonths, true)) {
            return ['status' => 'error', 'message' => 'The selected month is outside the configured billing cycle.'];
        }

        $sql = "SELECT a.id AS assignment_id, a.student_id, a.session_id, a.fee_plan_id,
                       a.billing_mode, a.installment_count, a.first_installment_amount,
                       a.second_installment_amount, a.recurring_amount, a.interval_months, a.academic_year_no,
                       a.contract_net_amount, a.next_installment_no, a.next_due_date,
                       a.arrangement_notes,
                       fp.name AS plan_name,
                       COALESCE(direct_totals.billed_amount, 0) + COALESCE(legacy_totals.billed_amount, 0) AS billed_amount,
                       COALESCE(direct_totals.paid_amount, 0) + COALESCE(legacy_totals.paid_amount, 0) AS paid_amount,
                       COALESCE(account_contract.contract_amount, 0) AS account_contract_amount,
                       COALESCE(account_direct_paid.paid_amount, 0) + COALESCE(account_legacy_paid.paid_amount, 0) AS account_paid_amount,
                       s.name AS student_name, s.roll_no, s.class_name, s.section,
                       COALESCE(t.name, '') AS technology_name
                FROM student_fee_plan_assignments a
                JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id
                JOIN fee_plans fp ON fp.id = a.fee_plan_id AND fp.institution_id = a.institution_id
                LEFT JOIN (
                    SELECT institution_id, fee_assignment_id,
                           SUM(total_amount) AS billed_amount,
                           SUM(paid_amount) AS paid_amount
                    FROM fee_invoices
                    WHERE fee_assignment_id IS NOT NULL
                      AND status NOT IN ('cancelled','exempted')
                    GROUP BY institution_id, fee_assignment_id
                ) direct_totals
                  ON direct_totals.institution_id = a.institution_id
                 AND direct_totals.fee_assignment_id = a.id
                LEFT JOIN (
                    SELECT fii.institution_id, fii.fee_assignment_id,
                           SUM(fii.amount - fii.discount_amount) AS billed_amount,
                           SUM(fii.paid_amount) AS paid_amount
                    FROM fee_invoice_items fii
                    JOIN fee_invoices legacy
                      ON legacy.id = fii.invoice_id
                     AND legacy.institution_id = fii.institution_id
                    WHERE fii.fee_assignment_id IS NOT NULL
                      AND legacy.fee_assignment_id IS NULL
                      AND legacy.status NOT IN ('cancelled','exempted')
                    GROUP BY fii.institution_id, fii.fee_assignment_id
                ) legacy_totals
                  ON legacy_totals.institution_id = a.institution_id
                 AND legacy_totals.fee_assignment_id = a.id
                LEFT JOIN (
                    SELECT institution_id, session_id, student_id,
                           SUM(contract_net_amount) AS contract_amount
                    FROM student_fee_plan_assignments
                    WHERE status = 'active'
                      AND (financial_purpose <> 'admission' OR billing_mode = 'installments')
                    GROUP BY institution_id, session_id, student_id
                ) account_contract
                  ON account_contract.institution_id = a.institution_id
                 AND account_contract.session_id <=> a.session_id
                 AND account_contract.student_id = a.student_id
                LEFT JOIN (
                    SELECT peer_assignment.institution_id, peer_assignment.session_id, peer_assignment.student_id,
                           SUM(peer_invoice.paid_amount) AS paid_amount
                    FROM student_fee_plan_assignments peer_assignment
                    JOIN fee_invoices peer_invoice
                      ON peer_invoice.institution_id = peer_assignment.institution_id
                     AND peer_invoice.fee_assignment_id = peer_assignment.id
                    WHERE peer_assignment.status = 'active'
                      AND (peer_assignment.financial_purpose <> 'admission' OR peer_assignment.billing_mode = 'installments')
                      AND peer_invoice.status NOT IN ('cancelled','exempted')
                    GROUP BY peer_assignment.institution_id, peer_assignment.session_id, peer_assignment.student_id
                ) account_direct_paid
                  ON account_direct_paid.institution_id = a.institution_id
                 AND account_direct_paid.session_id <=> a.session_id
                 AND account_direct_paid.student_id = a.student_id
                LEFT JOIN (
                    SELECT peer_assignment.institution_id, peer_assignment.session_id, peer_assignment.student_id,
                           SUM(peer_item.paid_amount) AS paid_amount
                    FROM student_fee_plan_assignments peer_assignment
                    JOIN fee_invoice_items peer_item
                      ON peer_item.institution_id = peer_assignment.institution_id
                     AND peer_item.fee_assignment_id = peer_assignment.id
                    JOIN fee_invoices peer_legacy
                      ON peer_legacy.id = peer_item.invoice_id
                     AND peer_legacy.institution_id = peer_item.institution_id
                    WHERE peer_assignment.status = 'active'
                      AND (peer_assignment.financial_purpose <> 'admission' OR peer_assignment.billing_mode = 'installments')
                      AND peer_legacy.fee_assignment_id IS NULL
                      AND peer_legacy.status NOT IN ('cancelled','exempted')
                    GROUP BY peer_assignment.institution_id, peer_assignment.session_id, peer_assignment.student_id
                ) account_legacy_paid
                  ON account_legacy_paid.institution_id = a.institution_id
                 AND account_legacy_paid.session_id <=> a.session_id
                 AND account_legacy_paid.student_id = a.student_id
                LEFT JOIN technologies t
                  ON t.id = s.technology_id
                 AND EXISTS (
                     SELECT 1 FROM departments d_scope
                     WHERE d_scope.id = t.dept_id AND d_scope.institution_id = a.institution_id
                 )
                WHERE a.institution_id = ?
                  AND (? IS NULL OR a.session_id = ?)
                  AND a.status = 'active'
                  AND (a.financial_purpose <> 'admission' OR a.billing_mode = 'installments')
                  AND (a.financial_purpose <> 'admission' OR s.status = 'active')
                  AND (a.financial_purpose <> 'tuition' OR a.next_due_date IS NOT NULL)
                  AND a.contract_net_amount IS NOT NULL";
        $params = [$this->institutionId, $this->activeSessionId, $this->activeSessionId];
        $types = 'iii';
        if ($runType === 'final_settlement') {
            // Closing month settles every active contract's unbilled balance,
            // but tuition cannot precede its admission-gated start month.
            $sql .= ' AND (a.financial_purpose <> \'tuition\' OR a.next_due_date <= ?)';
            $params[] = $end->format('Y-m-d');
            $types .= 's';
        } else {
            $sql .= ' AND a.next_due_date IS NOT NULL AND a.next_due_date <= ? AND a.next_installment_no IS NOT NULL';
            $params[] = $end->format('Y-m-d');
            $types .= 's';
            if ($runType === 'monthly_installments') {
                $sql .= " AND a.billing_mode = 'installments'";
            } else {
                $sql .= " AND a.billing_mode = 'deferred'";
            }
        }
        if ($targetClass !== 'All' && trim($targetClass) !== '') {
            $sql .= ' AND TRIM(s.class_name) = TRIM(?)';
            $params[] = trim($targetClass);
            $types .= 's';
        }
        if ($techId) {
            $sql .= ' AND s.technology_id = ?';
            $params[] = $techId;
            $types .= 'i';
        } elseif ($deptId) {
            $sql .= ' AND t.dept_id = ?';
            $params[] = $deptId;
            $types .= 'i';
        }
        if ($studentId !== null) {
            if ($studentId <= 0) return ['status' => 'error', 'message' => 'Select a valid student.'];
            $sql .= ' AND s.id = ?';
            $params[] = $studentId;
            $types .= 'i';
        }
        $sql .= ' ORDER BY a.next_due_date, s.roll_no, a.id';

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return ['status' => 'error', 'message' => 'Unable to prepare the scheduled billing preview.'];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        $total = 0.0;
        $accountOutstandingTotal = 0.0;
        $existingOpenCount = 0;
        $existingOpenTotal = 0.0;
        $coveredStudentIds = [];
        $unissued = 0;
        $skippedReasons = [];
        while ($row = $result->fetch_assoc()) {
            if ($runType === 'promised_balances' && mb_strlen(trim((string)($row['arrangement_notes'] ?? ''))) < 5) {
                $skippedReasons['missing_promise_note'] = ($skippedReasons['missing_promise_note'] ?? 0) + 1;
                continue;
            }
            $existingOpenAmount = round(max(0, (float)$row['billed_amount'] - (float)$row['paid_amount']), 2);
            if ($runType === 'final_settlement' && $existingOpenAmount > 0) {
                $existingOpenCount++;
                $existingOpenTotal += $existingOpenAmount;
                $coveredStudentIds[(int)$row['student_id']] = true;
            }
            $projectionMode = $runType === 'final_settlement' ? 'remaining' : 'scheduled';
            $projection = self::projectAssignmentCharge($row, (float)$row['billed_amount'], $projectionMode);
            if (($projection['status'] ?? '') !== 'ready') {
                if ($runType === 'final_settlement' && $existingOpenAmount > 0) {
                    $accountOutstandingTotal += $existingOpenAmount;
                }
                $reason = (string)($projection['reason_code'] ?? 'unknown');
                $skippedReasons[$reason] = ($skippedReasons[$reason] ?? 0) + 1;
                continue;
            }
            $nextNo = (int)$projection['installment_no'];
            $count = (int)$projection['installment_count'];
            $chargeAmount = (float)$projection['charge_amount'];
            $advanceCount = 1;
            if ($runType === 'monthly_installments' && $catchUpPolicy === 'all_due_charges') {
                $virtualBilled = (float)$row['billed_amount'] + $chargeAmount;
                $virtualNextNo = $nextNo + 1;
                $virtualDue = new DateTimeImmutable((string)$row['next_due_date'], $this->instTz);
                $intervalMonths = max(1, (int)$row['interval_months']);
                while ($virtualNextNo <= $count) {
                    $day = (int)$virtualDue->format('d');
                    $nextMonth = $virtualDue->modify('first day of +' . $intervalMonths . ' month');
                    $virtualDue = $nextMonth->setDate((int)$nextMonth->format('Y'), (int)$nextMonth->format('m'), min($day, (int)$nextMonth->format('t')));
                    if ($virtualDue > $end) break;
                    $virtualAssignment = $row;
                    $virtualAssignment['next_installment_no'] = $virtualNextNo;
                    $nextProjection = self::projectAssignmentCharge($virtualAssignment, $virtualBilled, 'scheduled');
                    if (($nextProjection['status'] ?? '') !== 'ready') break;
                    $nextCharge = (float)$nextProjection['charge_amount'];
                    $chargeAmount += $nextCharge;
                    $virtualBilled += $nextCharge;
                    $advanceCount++;
                    $virtualNextNo++;
                }
            }
            $row['balance_amount'] = round($chargeAmount, 2);
            $coveredStudentIds[(int)$row['student_id']] = true;
            $row['unbilled_amount'] = (float)$projection['unbilled_amount'];
            $row['existing_open_amount'] = $existingOpenAmount;
            $row['account_outstanding_amount'] = round(max(
                0,
                (float)$row['account_contract_amount'] - (float)$row['account_paid_amount']
            ), 2);
            $row['remaining_after_charge'] = round(max(0, (float)$projection['unbilled_amount'] - $chargeAmount), 2);
            $row['total_amount'] = $row['balance_amount'];
            $row['schedule_due_date'] = $row['next_due_date'];
            $scheduledDueDate = (string)($row['next_due_date'] ?? '');
            $row['due_date'] = $runType === 'final_settlement'
                ? max($minimumInvoiceDueDate, $selectedMonthDueDate)
                : ($scheduledDueDate < $minimumInvoiceDueDate ? $minimumInvoiceDueDate : $scheduledDueDate);
            $row['installment_no'] = $nextNo;
            $row['advance_count'] = $runType === 'final_settlement' ? max(1, $count - $nextNo + 1) : $advanceCount;
            $lastNo = min($count, $nextNo + $advanceCount - 1);
            if ($runType === 'final_settlement') {
                $row['title'] = (string)$row['plan_name'] . ' (Final Settlement ' . $billingMonth . ')';
                $row['billing_period_key'] = 'settlement:' . $billingMonth;
            } elseif ($runType === 'promised_balances') {
                $row['title'] = (string)$row['plan_name'] . ' (Promised Balance)';
                $row['billing_period_key'] = 'promise:' . $nextNo;
            } else {
                $range = $advanceCount > 1 ? $nextNo . '-' . $lastNo : (string)$nextNo;
                $row['title'] = (string)$row['plan_name'] . ' (Installment ' . $range . '/' . $count . ')';
                $row['billing_period_key'] = $advanceCount > 1 ? 'installments:' . $nextNo . '-' . $lastNo : 'installment:' . $nextNo;
            }
            $row['issued_at'] = null;
            $row['arrangement_label'] = $runType === 'final_settlement'
                ? 'Final settlement'
                : ($row['billing_mode'] === 'deferred' ? 'Promise balance' : 'Scheduled installment');
            $total += $row['balance_amount'];
            $accountOutstandingTotal += $row['account_outstanding_amount'];
            $unissued++;
            $rows[] = $row;
        }
        $stmt->close();

        $fingerprintRows = array_map(static fn(array $row): array => [
            (int)$row['assignment_id'],
            (int)$row['student_id'],
            (int)$row['installment_no'],
            (int)$row['advance_count'],
            (string)$row['due_date'],
            number_format((float)$row['balance_amount'], 2, '.', ''),
            (string)$row['billing_period_key'],
        ], $rows);
        $previewKey = hash('sha256', json_encode($fingerprintRows, JSON_UNESCAPED_SLASHES) ?: '[]');

        return [
            'status' => 'success',
            'month' => $billingMonth,
            'run_type' => $runType,
            'catch_up_policy' => $catchUpPolicy,
            'count' => count($rows),
            'unissued_count' => $unissued,
            'skipped_count' => array_sum($skippedReasons),
            'skipped_reasons' => $skippedReasons,
            'total' => round($total, 2),
            'account_outstanding_total' => round($accountOutstandingTotal, 2),
            'existing_open_count' => $existingOpenCount,
            'existing_open_total' => round($existingOpenTotal, 2),
            'covered_student_count' => count($coveredStudentIds),
            'preview_key' => $previewKey,
            'rows' => $rows,
        ];
    }

    private function resolveFinalSettlementBillingMonth(int $cycleStartMonth, int $finalMonth): ?string {
        if (!$this->activeSessionId) return null;

        $stmt = $this->conn->prepare('SELECT start_date, session_name, name FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1');
        if (!$stmt) return null;
        $stmt->bind_param('ii', $this->activeSessionId, $this->institutionId);
        $stmt->execute();
        $session = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$session) return null;

        $startYear = 0;
        $startDate = trim((string)($session['start_date'] ?? ''));
        if (preg_match('/^(\d{4})-\d{2}-\d{2}$/', $startDate, $matches)) {
            $startYear = (int)$matches[1];
        }
        if ($startYear < 1900) {
            $label = trim((string)($session['session_name'] ?? '') . ' ' . (string)($session['name'] ?? ''));
            if (preg_match('/\b((?:19|20)\d{2})\b/', $label, $matches)) {
                $startYear = (int)$matches[1];
            }
        }
        if ($startYear < 1900) return null;

        $closingYear = $finalMonth < $cycleStartMonth ? $startYear + 1 : $startYear;
        return sprintf('%04d-%02d', $closingYear, $finalMonth);
    }

    public function issueScheduledBillingRun(
        string $billingMonth,
        string $targetClass,
        ?int $deptId,
        ?int $techId,
        int $userId,
        string $userEmail,
        array $institution = [],
        ?array $smsSettings = null,
        bool $notifyEmail = false,
        bool $notifyPhone = false,
        string $expectedPreviewKey = '',
        string $runType = 'monthly_installments',
        ?int $studentId = null,
        ?array $selectedAssignmentIds = null
    ): array {
        $preview = $this->getScheduledBillingRunPreview($billingMonth, $targetClass, $deptId, $techId, $runType, $studentId);
        if (($preview['status'] ?? '') !== 'success') return $preview;
        $billingMonth = (string)($preview['month'] ?? $billingMonth);
        if ($expectedPreviewKey === '' || !hash_equals((string)($preview['preview_key'] ?? ''), $expectedPreviewKey)) {
            return ['status' => 'error', 'message' => 'The scheduled billing candidates changed after preview. Preview the run again before issuing challans.'];
        }
        $scheduledRows = $preview['rows'] ?? [];
        if ($selectedAssignmentIds !== null) {
            $selection = $this->normalizeSelectedIds($selectedAssignmentIds);
            $eligibleIds = array_map(static fn(array $row): int => (int)$row['assignment_id'], $scheduledRows);
            if (!$selection) return ['status' => 'error', 'message' => 'Select at least one scheduled challan.'];
            if (array_diff($selection, $eligibleIds)) return ['status' => 'error', 'message' => 'One or more selected arrangements are no longer eligible. Preview again.'];
            $selectedLookup = array_fill_keys($selection, true);
            $scheduledRows = array_values(array_filter($scheduledRows, static fn(array $row): bool => isset($selectedLookup[(int)$row['assignment_id']])));
        }
        if (!$scheduledRows) {
            return ['status' => 'success', 'message' => 'All matching scheduled challans were already issued.', 'count' => 0, 'tokens' => []];
        }

        $runKey = bin2hex(random_bytes(16));
        $emailDeliveries = [];
        $notificationCounts = [
            'email_accepted' => 0,
            'email_skipped' => 0,
            'phone_queued' => 0,
            'phone_skipped' => 0,
            'email_states' => [],
        ];
        $this->conn->begin_transaction();
        try {
            $issued = 0;
            $createdIds = [];
            $results = [];
            foreach ($scheduledRows as $row) {
                $assignmentId = (int)$row['assignment_id'];
                $expectedNo = (int)$row['installment_no'];
                $advanceCount = max(1, (int)($row['advance_count'] ?? 1));
                $lock = $this->conn->prepare("SELECT next_installment_no, next_due_date, installment_count, interval_months, billing_mode
                    FROM student_fee_plan_assignments
                    WHERE id = ? AND institution_id = ? AND status = 'active' FOR UPDATE");
                if (!$lock) throw new RuntimeException('Unable to prepare the scheduled arrangement lock.');
                $lock->bind_param('ii', $assignmentId, $this->institutionId);
                if (!$lock->execute()) {
                    $lock->close();
                    throw new RuntimeException('Unable to lock the scheduled arrangement for issuance.');
                }
                $lockResult = $lock->get_result();
                $current = $lockResult ? $lockResult->fetch_assoc() : null;
                $lock->close();
                if (!$current || (int)$current['next_installment_no'] !== $expectedNo || (string)$current['next_due_date'] !== (string)$row['schedule_due_date']) {
                    throw new DomainException('A scheduled billing candidate changed during issuance. No challans were issued; preview the run again.');
                }

                $create = $this->createInvoice(
                    (int)$row['student_id'],
                    (string)$row['title'],
                    (float)$row['balance_amount'],
                    (string)$row['due_date'],
                    (int)$row['fee_plan_id'],
                    $userId,
                    $userEmail,
                    $institution,
                    $smsSettings,
                    true,
                    null,
                    !empty($row['academic_year_no']) ? (int)$row['academic_year_no'] : null,
                    0.0,
                    null,
                    [
                        'assignment_id' => $assignmentId,
                        'billing_period_key' => (string)$row['billing_period_key'],
                        'charge_amount' => (float)$row['balance_amount'],
                        'installment_no' => $expectedNo,
                        'installment_count' => (int)$row['installment_count'],
                        'title' => (string)$row['title'],
                    ]
                );
                if (($create['status'] ?? '') !== 'success') {
                    throw new RuntimeException((string)($create['message'] ?? 'Unable to create a scheduled challan.'));
                }
                $invoiceId = (int)$create['invoice_id'];
                $markIssued = $this->conn->prepare('UPDATE fee_invoices SET issued_at = NOW(), issued_by = ?, billing_run_key = ? WHERE id = ? AND institution_id = ?');
                if (!$markIssued) throw new RuntimeException('Unable to prepare scheduled challan issuance.');
                $markIssued->bind_param('isii', $userId, $runKey, $invoiceId, $this->institutionId);
                if (!$markIssued->execute() || $markIssued->affected_rows !== 1) {
                    $error = $markIssued->error;
                    $markIssued->close();
                    throw new RuntimeException('Unable to mark a scheduled challan issued. ' . $error);
                }
                $markIssued->close();

                $nextNo = $expectedNo + $advanceCount <= (int)$current['installment_count'] ? $expectedNo + $advanceCount : null;
                $nextDate = null;
                if ($nextNo !== null && $current['billing_mode'] === 'installments') {
                    $base = new DateTimeImmutable((string)$current['next_due_date'], $this->instTz);
                    if ($runType === 'monthly_installments'
                        && ($preview['catch_up_policy'] ?? 'one_current_charge') === 'one_current_charge') {
                        $selectedMonth = new DateTimeImmutable($billingMonth . '-01', $this->instTz);
                        $scheduleDay = (int)$base->format('d');
                        $base = $selectedMonth->setDate(
                            (int)$selectedMonth->format('Y'),
                            (int)$selectedMonth->format('m'),
                            min($scheduleDay, (int)$selectedMonth->format('t'))
                        );
                    }
                    $day = (int)$base->format('d');
                    $monthsToAdvance = max(1, (int)$current['interval_months']) * $advanceCount;
                    $first = $base->modify('first day of +' . $monthsToAdvance . ' month');
                    $nextDate = $first->setDate((int)$first->format('Y'), (int)$first->format('m'), min($day, (int)$first->format('t')))->format('Y-m-d');
                }
                $advance = $this->conn->prepare('UPDATE student_fee_plan_assignments SET next_installment_no = ?, next_due_date = ? WHERE id = ? AND institution_id = ?');
                if (!$advance) throw new RuntimeException('Unable to prepare the scheduled arrangement advance.');
                $advance->bind_param('isii', $nextNo, $nextDate, $assignmentId, $this->institutionId);
                if (!$advance->execute() || $advance->affected_rows !== 1) {
                    $error = $advance->error;
                    $advance->close();
                    throw new RuntimeException('Unable to advance the scheduled arrangement. ' . $error);
                }
                $advance->close();
                $createdIds[] = $invoiceId;
                $results[] = ['student_id' => (int)$row['student_id'], 'assignment_id' => $assignmentId, 'invoice_id' => $invoiceId, 'status' => 'created'];
                $issued++;
            }

            $tokensStmt = $this->conn->prepare('SELECT token FROM fee_invoices WHERE institution_id = ? AND billing_run_key = ? ORDER BY due_date, id');
            if (!$tokensStmt) throw new RuntimeException('Unable to load issued challans.');
            $tokensStmt->bind_param('is', $this->institutionId, $runKey);
            $tokensStmt->execute();
            $tokens = array_column($tokensStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'token');
            $tokensStmt->close();

            if ($notifyEmail || $notifyPhone) {
                $noticeStmt = $this->conn->prepare("SELECT i.id, i.student_id, i.token, i.consumer_number, i.title,
                            i.due_date, i.total_amount, i.paid_amount,
                            s.name AS student_name, s.roll_no, s.class_name, s.section,
                            s.parent_phone, s.phone,
                            COALESCE(NULLIF(u.email, ''), NULLIF(s.email, '')) AS student_email
                        FROM fee_invoices i
                        JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
                        LEFT JOIN users u ON u.id = (
                            SELECT u2.id FROM users u2
                            WHERE u2.institution_id = i.institution_id
                              AND u2.role = 'student'
                              AND u2.username IN (s.username, s.roll_no)
                            ORDER BY (u2.username = s.username) DESC, u2.id DESC
                            LIMIT 1
                        )
                        WHERE i.institution_id = ? AND i.billing_run_key = ?
                        ORDER BY i.due_date, i.id");
                if (!$noticeStmt) throw new RuntimeException('Unable to prepare scheduled challan notifications.');
                $noticeStmt->bind_param('is', $this->institutionId, $runKey);
                $noticeStmt->execute();
                $noticeRows = $noticeStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $noticeStmt->close();

                foreach ($noticeRows as $invoice) {
                    $invoiceId = (int)$invoice['id'];
                    $balance = round(max(0, (float)$invoice['total_amount'] - (float)$invoice['paid_amount']), 2);

                    if ($notifyEmail) {
                        $recipient = trim((string)($invoice['student_email'] ?? ''));
                        if (filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                            $invoiceUrl = EmailService::getAppBaseUrl('print-challan?token=' . rawurlencode((string)$invoice['token']));
                            $delivery = EmailService::sendFeeInvoice(
                                $this->institutionId,
                                $recipient,
                                (string)$invoice['student_name'],
                                (string)$invoice['title'],
                                $balance,
                                (string)$invoice['due_date'],
                                $invoice['consumer_number'] ?: $invoiceId,
                                $institution['institution_name'] ?? 'Your Institution',
                                (string)($invoice['roll_no'] ?? 'N/A'),
                                $invoiceUrl,
                                [
                                    'business_type' => 'fee_invoice',
                                    'business_id' => (string)$invoiceId,
                                    'recipient_owner_type' => 'student',
                                    'recipient_owner_id' => (int)$invoice['student_id'],
                                    'idempotency_key' => 'scheduled_challan_' . $invoiceId,
                                    'transactional_outbox' => true,
                                ]
                            );
                            if (!empty($delivery['accepted'])) {
                                $notificationCounts['email_accepted']++;
                                $emailDeliveries[] = $delivery;
                            } else {
                                $notificationCounts['email_skipped']++;
                            }
                        } else {
                            $notificationCounts['email_skipped']++;
                        }
                    }

                    if ($notifyPhone) {
                        $phone = $this->normalizePhone((string)($invoice['parent_phone'] ?: ($invoice['phone'] ?? '')));
                        if ($phone === '' || empty($smsSettings['enable_sms']) || (isset($smsSettings['enable_sms_fees']) && empty($smsSettings['enable_sms_fees']))) {
                            $notificationCounts['phone_skipped']++;
                            continue;
                        }
                        $template = trim((string)($smsSettings['sms_template_fees'] ?? ''));
                        if ($template === '') {
                            $template = 'Fee Alert: [Student Name], your invoice for [Month] of [Amount] is due on [Due Date].';
                        }
                        $dueDate = (string)$invoice['due_date'];
                        $class = trim((string)($invoice['class_name'] ?? '') . (!empty($invoice['section']) ? ' (' . $invoice['section'] . ')' : ''));
                        $message = str_ireplace(
                            ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Amount]', '[Month]', '[Date]', '[Due Date]', '[Invoice #]', '[Invoice No]'],
                            [(string)$invoice['student_name'], $class, (string)($invoice['roll_no'] ?? ''), number_format($balance, 2), date('F Y', strtotime($dueDate)), date('d M Y', strtotime($dueDate)), date('d M Y', strtotime($dueDate)), '#' . $invoiceId, '#' . $invoiceId],
                            $template
                        );
                        $message = $this->appendVoucherLink($message, (string)($invoice['token'] ?? ''));
                        $queued = MessagingQueueService::enqueue(
                            $this->conn,
                            $this->institutionId,
                            (int)$invoice['student_id'],
                            $phone,
                            $message,
                            ($smsSettings['messaging_mode'] ?? 'sms') === 'whatsapp' ? 'whatsapp' : 'sms',
                            'fee',
                            [
                                'event_key' => 'fees',
                                'business_type' => 'fee_invoice',
                                'business_id' => (string)$invoiceId,
                                'template_key' => 'fees',
                                'idempotency_key' => 'scheduled_challan_' . $invoiceId,
                            ]
                        );
                        if (!empty($queued['success'])) {
                            $notificationCounts['phone_queued']++;
                        } else {
                            $notificationCounts['phone_skipped']++;
                        }
                    }
                }
            }

            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'SCHEDULED_BILLING_RUN_ISSUED', "Issued {$issued} {$runType} challans for {$billingMonth} (run {$runKey}).")) {
                throw new RuntimeException('Scheduled billing audit event could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the scheduled billing run.');

            foreach ($emailDeliveries as $index => $delivery) {
                $emailDeliveries[$index] = EmailService::dispatchStagedResult($this->institutionId, $delivery);
            }
            if ($emailDeliveries) {
                $notificationCounts['email_accepted'] = 0;
                foreach ($emailDeliveries as $delivery) {
                    $state = (string)($delivery['status'] ?? 'failed');
                    $notificationCounts['email_states'][$state] = ($notificationCounts['email_states'][$state] ?? 0) + 1;
                    if (!empty($delivery['accepted'])) {
                        $notificationCounts['email_accepted']++;
                    } else {
                        $notificationCounts['email_skipped']++;
                    }
                }
            }
            $message = "Issued {$issued} scheduled challans.";
            if ($notifyEmail || $notifyPhone) {
                $message .= " Email notices accepted: {$notificationCounts['email_accepted']}; phone notices queued: {$notificationCounts['phone_queued']}; skipped: "
                    . ($notificationCounts['email_skipped'] + $notificationCounts['phone_skipped']) . '.';
            }
            return [
                'status' => 'success',
                'message' => $message,
                'count' => $issued,
                'tokens' => $tokens,
                'run_type' => $runType,
                'billing_run_key' => $runKey,
                'results' => $results,
                'notifications' => $notificationCounts,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Scheduled billing run failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Scheduled billing run failed. No challans were issued.'];
        }
    }

    public function bulkGenerateInvoices(
        string $billingMode,
        ?int $feePlanId,
        ?int $structureId,
        float $customAmount,
        string $targetClass,
        ?int $deptId,
        ?int $techId,
        string $dueDate,
        int $userId,
        string $userEmail,
        array $institution,
        ?array $smsSettings,
        string $expectedPreviewKey = '',
        bool $notifyEmail = false,
        bool $notifyPhone = false,
        ?array $selectedStudentIds = null
    ): array {
        // Assigned packages already create their complete, balance-preserving
        // schedule at admission. Rebilling those package totals in bulk is unsafe.
        if ($billingMode === 'auto') {
            return ['status' => 'error', 'message' => 'Automatic package rebilling is disabled. Use the student payment schedule or a one-off charge.'];
        }
        if ($billingMode !== 'fixed') {
            return ['status' => 'error', 'message' => 'Fee packages must be billed from their assigned student contracts. Use package balance billing or scheduled challans.'];
        }

        if (!$this->isValidNewDueDate($dueDate)) {
            return ['status' => 'error', 'message' => 'Due date must be today or a future date.'];
        }

        $st = null;
        $plan_data = null;
        $expectedStudentIds = [];

        if ($billingMode === 'fixed') {
            if (!$structureId) return ['status' => 'error', 'message' => 'Please select a fee structure'];
            $st_stmt = $this->conn->prepare("SELECT fs.title, fs.amount, fs.frequency, fs.class_name, fs.department_id, fs.technology_id, fs.fee_head_id, fh.head_code, fh.category_type AS head_category
                FROM fee_structures fs
                JOIN fee_heads fh ON fh.id = fs.fee_head_id AND fh.institution_id = fs.institution_id AND fh.is_active = 1
                WHERE fs.id=? AND fs.institution_id=? AND fs.is_active = 1 AND fs.amount > 0");
            $st_stmt->bind_param("ii", $structureId, $this->institutionId);
            $st_stmt->execute();
            $st_res = $st_stmt->get_result();
            if ($st_res->num_rows === 0) return ['status' => 'error', 'message' => 'Invalid fee structure selected'];
            $st = $st_res->fetch_assoc();
            $st_stmt->close();

            $preview = $this->getBulkOneOffRunPreview($structureId, $targetClass, $deptId, $techId, $dueDate);
            if (($preview['status'] ?? '') !== 'success') return $preview;
            if ($expectedPreviewKey === '' || !hash_equals((string)($preview['preview_key'] ?? ''), $expectedPreviewKey)) {
                return ['status' => 'error', 'message' => 'The one-off fee candidates changed after preview. Preview the run again before issuing invoices.'];
            }
            $eligibleStudentIds = array_map(static fn(array $row): int => (int)$row['student_id'], $preview['rows'] ?? []);
            if ($selectedStudentIds !== null) {
                $selection = $this->normalizeSelectedIds($selectedStudentIds);
                if (!$selection) return ['status' => 'error', 'message' => 'Select at least one student.'];
                if (array_diff($selection, $eligibleStudentIds)) return ['status' => 'error', 'message' => 'One or more selected students are no longer eligible. Preview again.'];
                $expectedStudentIds = $selection;
            } else {
                $expectedStudentIds = $eligibleStudentIds;
            }
            sort($expectedStudentIds);
        } elseif ($billingMode === 'plan') {
            if (!$feePlanId || $feePlanId <= 0) return ['status' => 'error', 'message' => 'Please select a fee package'];
            $p_stmt = $this->conn->prepare("SELECT name, total_amount, plan_type FROM fee_plans WHERE id=? AND institution_id=? AND is_active = 1");
            $p_stmt->bind_param("ii", $feePlanId, $this->institutionId);
            $p_stmt->execute();
            $plan_data = $p_stmt->get_result()->fetch_assoc();
            $p_stmt->close();
            if (!$plan_data) return ['status' => 'error', 'message' => 'Invalid fee package selected'];
        }

        $regularPlanAmount = null;
        if ($billingMode === 'plan' && $feePlanId) {
            $sum_stmt = $this->conn->prepare("
                SELECT
                    COALESCE(SUM(amount), 0) AS regular_total
                FROM fee_plan_items pi
                JOIN fee_plans fp ON fp.id = pi.plan_id
                WHERE pi.plan_id = ? AND fp.institution_id = ?
            ");
            $sum_stmt->bind_param("ii", $feePlanId, $this->institutionId);
            $sum_stmt->execute();
            $sumRow = $sum_stmt->get_result()->fetch_assoc() ?: [];
            $regularPlanAmount = floatval($sumRow['regular_total'] ?? 0);
            $sum_stmt->close();
            if ($regularPlanAmount <= 0) {
                return ['status' => 'error', 'message' => 'Selected fee package has no valid fee items'];
            }
            $plan_data['total_amount'] = $regularPlanAmount;
        }

        if ($billingMode === 'auto') {
            $query = "SELECT s.id, s.institution_id, s.session_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section, s.admission_type,
                             ap.fee_plan_id, fp.name as plan_title, fp.plan_type,
                             ps.regular_total as plan_amount,
                             ac.academic_year_no,
                             sa_conc.concession_type
                      FROM students s
                      LEFT JOIN academic_classes ac ON ac.institution_id = s.institution_id AND ac.class_name = s.class_name AND ac.is_active = 1
                      LEFT JOIN student_admissions sa_conc ON sa_conc.id = (
                          SELECT sa_inner.id FROM student_admissions sa_inner
                          WHERE sa_inner.student_id = s.id AND sa_inner.institution_id = s.institution_id AND sa_inner.status = 'active'
                          ORDER BY sa_inner.id DESC LIMIT 1
                      )
                      JOIN (
                          SELECT a.student_id, a.fee_plan_id
                          FROM student_fee_plan_assignments a
                          WHERE a.institution_id = ? AND (a.session_id = ? OR ? IS NULL) AND a.status = 'active'
                          UNION ALL
                          SELECT s2.id AS student_id, s2.fee_plan_id
                          FROM students s2
                          WHERE s2.institution_id = ? AND (s2.session_id = ? OR ? IS NULL) AND s2.fee_plan_id IS NOT NULL AND s2.fee_plan_id > 0
                            AND NOT EXISTS (
                                SELECT 1 FROM student_fee_plan_assignments a2
                                WHERE a2.institution_id = s2.institution_id
                                  AND a2.student_id = s2.id
                                  AND a2.fee_plan_id = s2.fee_plan_id
                                  AND a2.status = 'active'
                            )
                      ) ap ON ap.student_id = s.id
                      JOIN fee_plans fp ON ap.fee_plan_id = fp.id AND fp.institution_id = s.institution_id AND fp.is_active = 1
                      JOIN (
                          SELECT pi.plan_id,
                                 COALESCE(SUM(pi.amount), 0) AS regular_total
                          FROM fee_plan_items pi
                          JOIN fee_plans fp2 ON fp2.id = pi.plan_id AND fp2.institution_id = ?
                          GROUP BY pi.plan_id
                      ) ps ON ps.plan_id = fp.id
                      LEFT JOIN fee_invoices i ON (s.id = i.student_id AND i.fee_plan_id = fp.id AND i.due_date = ? AND i.institution_id = s.institution_id AND i.institution_id = ?)
                      ";
            $params = [$this->institutionId, $this->activeSessionId, $this->activeSessionId, $this->institutionId, $this->activeSessionId, $this->activeSessionId, $this->institutionId, $dueDate, $this->institutionId];
            $types = "iiiiiiisi";
        } elseif ($billingMode === 'plan') {
            $query = "SELECT s.id, s.institution_id, s.session_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section, s.admission_type,
                             CAST(? AS UNSIGNED) as fee_plan_id, CAST(? AS CHAR) as plan_title, CAST(? AS DECIMAL(10,2)) as plan_amount, CAST(? AS CHAR) as plan_type,
                             ac.academic_year_no,
                             sa_conc.concession_type
                      FROM students s
                      LEFT JOIN academic_classes ac ON ac.institution_id = s.institution_id AND ac.class_name = s.class_name AND ac.is_active = 1
                      LEFT JOIN student_admissions sa_conc ON sa_conc.id = (
                          SELECT sa_inner.id FROM student_admissions sa_inner
                          WHERE sa_inner.student_id = s.id AND sa_inner.institution_id = s.institution_id AND sa_inner.status = 'active'
                          ORDER BY sa_inner.id DESC LIMIT 1
                      )
                      LEFT JOIN fee_invoices i ON (s.id = i.student_id AND i.fee_plan_id = ? AND i.due_date = ? AND i.institution_id = s.institution_id AND i.institution_id = ?)
                      ";
            $params = [$feePlanId, (string)$plan_data['name'], (float)$plan_data['total_amount'], (string)($plan_data['plan_type'] ?? ''), $feePlanId, $dueDate, $this->institutionId];
            $types = "isdsisi";
        } else {
            $query = "SELECT s.id, s.institution_id, s.session_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section, s.admission_type,
                             NULL as fee_plan_id, CAST(? AS CHAR) as plan_title, CAST(? AS DECIMAL(10,2)) as plan_amount, 'general' as plan_type,
                             ac.academic_year_no,
                             sa_conc.concession_type
                      FROM students s
                      LEFT JOIN academic_classes ac ON ac.institution_id = s.institution_id AND ac.class_name = s.class_name AND ac.is_active = 1
                      LEFT JOIN student_admissions sa_conc ON sa_conc.id = (
                          SELECT sa_inner.id FROM student_admissions sa_inner
                          WHERE sa_inner.student_id = s.id AND sa_inner.institution_id = s.institution_id AND sa_inner.status = 'active'
                          ORDER BY sa_inner.id DESC LIMIT 1
                      )
                      LEFT JOIN fee_invoices i ON (s.id = i.student_id AND i.title COLLATE utf8mb4_unicode_ci = CAST(? AS CHAR) COLLATE utf8mb4_unicode_ci AND i.due_date = ? AND i.institution_id = s.institution_id AND i.institution_id = ?)
                      ";
            $params = [(string)$st['title'], (float)$st['amount'], (string)$st['title'], $dueDate, $this->institutionId];
            $types = "sdssi";
        }

        if ($deptId || ($billingMode === 'fixed' && !empty($st['department_id']))) {
            $query .= " JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id) ";
        }

        require_once __DIR__ . '/LifecycleFeature.php';
        $query .= " WHERE s.institution_id = ? AND (s.session_id = ? OR ? IS NULL) AND LOWER(s.status) = 'active'";
        if (LifecycleFeature::isAvailable($this->conn)) {
            $query .= " AND (
                            NOT EXISTS (SELECT 1 FROM student_admissions sa_chk WHERE sa_chk.student_id = s.id AND sa_chk.institution_id = s.institution_id)
                            OR EXISTS (SELECT 1 FROM student_admissions sa_act WHERE sa_act.student_id = s.id AND sa_act.institution_id = s.institution_id AND (sa_act.academic_session_id = s.session_id OR s.session_id IS NULL) AND sa_act.status = 'active')
                        )";
        }
        $query .= " AND i.id IS NULL";
        $params[] = $this->institutionId;
        $params[] = $this->activeSessionId;
        $params[] = $this->activeSessionId;
        $types .= "iii";

        if ($targetClass !== 'All') {
            $query .= " AND TRIM(s.class_name) = TRIM(?)";
            $params[] = $targetClass;
            $types .= "s";
        }

        if ($techId) {
            $query .= " AND s.technology_id = ?";
            $params[] = $techId;
            $types .= "i";
        } elseif ($deptId) {
            $query .= " AND t.dept_id = ?";
            $params[] = $deptId;
            $types .= "i";
        }
        if ($billingMode === 'fixed' && !empty($st['class_name'])) {
            $query .= " AND TRIM(s.class_name) = TRIM(?)";
            $params[] = (string)$st['class_name'];
            $types .= 's';
        }
        if ($billingMode === 'fixed' && !empty($st['technology_id'])) {
            $query .= " AND s.technology_id = ?";
            $params[] = (int)$st['technology_id'];
            $types .= 'i';
        } elseif ($billingMode === 'fixed' && !empty($st['department_id'])) {
            $query .= " AND t.dept_id = ?";
            $params[] = (int)$st['department_id'];
            $types .= 'i';
        }
        if ($billingMode === 'fixed' && $selectedStudentIds !== null) {
            $query .= ' AND s.id IN (' . implode(',', array_fill(0, count($expectedStudentIds), '?')) . ')';
            foreach ($expectedStudentIds as $selectedStudentId) {
                $params[] = $selectedStudentId;
                $types .= 'i';
            }
        }

        $count = 0;
        $batch_size = 500;
        $current_batch = [];
        $createdInvoiceIds = [];

        $now = new DateTime('now', $this->instTz);
        $year_prefix = $now->format('y');
        $month_prefix = $now->format('m');
        $sql_base = "INSERT IGNORE INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, academic_year_no, title, due_date, total_amount, discount_amount, discount_reason, status, paid_amount, consumer_number, challan_sequence_no, token) VALUES ";

        $process_batch = function($batch) use ($sql_base, &$createdInvoiceIds) {
            if (empty($batch)) return 0;
            $placeholders = implode(',', array_fill(0, count($batch), "(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)"));
            $final_sql = $sql_base . $placeholders;
            $stmt = $this->conn->prepare($final_sql);

            if (!$stmt) {
                error_log("Bulk Prepare Failed: " . $this->conn->error);
                throw new Exception("Database error during bulk insert.");
            }

            $b_types = ''; $b_params = [];
            foreach ($batch as $row) {
                $b_types .= "iiiiissddsssis";
                $b_params[] = $row['institution_id'];
                $b_params[] = $row['session_id'];
                $b_params[] = $row['student_id'];
                $b_params[] = $row['fee_plan_id'];
                $b_params[] = $row['academic_year_no'];
                $b_params[] = $row['title'];
                $b_params[] = $row['due_date'];
                $b_params[] = $row['total_amount'];
                $b_params[] = $row['discount_amount'];
                $b_params[] = $row['discount_reason'];
                $b_params[] = $row['status'];
                $b_params[] = $row['consumer_number'];
                $b_params[] = $row['challan_sequence_no'];
                $b_params[] = $row['token'];
            }

            $stmt->bind_param($b_types, ...$b_params);
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new RuntimeException('Unable to insert the bulk invoice batch. ' . $error);
            }
            $inserted = $stmt->affected_rows;
            $stmt->close();
            if ($inserted !== count($batch)) {
                throw new RuntimeException('One or more bulk invoices changed or duplicated during generation. No partial batch was committed.');
            }

            // Phase 4: Persist fee_invoice_items for newly created invoices
            if ($inserted > 0) {
                $tokenList = array_column($batch, 'token');
                $batchByToken = [];
                foreach ($batch as $bRow) {
                    $batchByToken[$bRow['token']] = $bRow;
                }

                $tPlaceholders = implode(',', array_fill(0, count($tokenList), '?'));
                $tTypes = str_repeat('s', count($tokenList)) . 'i';
                $tParams = array_merge($tokenList, [$this->institutionId]);

                $fetchStmt = $this->conn->prepare("SELECT id, token, fee_plan_id, academic_year_no, total_amount, title FROM fee_invoices WHERE token IN ($tPlaceholders) AND institution_id = ?");
                if (!$fetchStmt) {
                    throw new RuntimeException('Unable to reload created bulk invoices.');
                }
                if ($fetchStmt) {
                    $fetchStmt->bind_param($tTypes, ...$tParams);
                    $fetchStmt->execute();
                    $fRes = $fetchStmt->get_result();
                    $createdInvoices = [];
                    while ($invRow = $fRes->fetch_assoc()) {
                        $createdInvoices[] = $invRow;
                        $createdInvoiceIds[] = (int)$invRow['id'];
                    }
                    $fetchStmt->close();

                    if (!empty($createdInvoices)) {
                        $planIds = array_values(array_unique(array_filter(array_column($createdInvoices, 'fee_plan_id'), fn($pid) => !empty($pid) && (int)$pid > 0)));
                        $planItemsByPlan = [];
                        if (!empty($planIds)) {
                            $pPlaceholders = implode(',', array_fill(0, count($planIds), '?'));
                            $pTypes = str_repeat('i', count($planIds)) . 'i';
                            $pParams = array_merge($planIds, [$this->institutionId]);
                            $pStmt = $this->conn->prepare("SELECT pi.id, pi.plan_id, pi.fee_head_id, pi.label, pi.amount, pi.academic_year_no, pi.sort_order, fh.head_code, fh.category_type AS head_category
                                                           FROM fee_plan_items pi
                                                           JOIN fee_plans fp ON pi.plan_id = fp.id
                                                           LEFT JOIN fee_heads fh ON pi.fee_head_id = fh.id AND fh.institution_id = fp.institution_id
                                                           WHERE pi.plan_id IN ($pPlaceholders) AND fp.institution_id = ?
                                                           ORDER BY pi.sort_order ASC, pi.id ASC");
                            if (!$pStmt) {
                                throw new RuntimeException('Unable to load bulk invoice package items.');
                            }
                            if ($pStmt) {
                                $pStmt->bind_param($pTypes, ...$pParams);
                                $pStmt->execute();
                                $pRes = $pStmt->get_result();
                                while ($pRow = $pRes->fetch_assoc()) {
                                    $planItemsByPlan[$pRow['plan_id']][] = $pRow;
                                }
                                $pStmt->close();
                            }
                        }

                        $itemInsStmt = $this->conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_plan_item_id, fee_head_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0.00, 0.00, ?)");
                        if (!$itemInsStmt) {
                            throw new RuntimeException('Unable to prepare bulk invoice line items.');
                        }
                        if ($itemInsStmt) {
                            foreach ($createdInvoices as $inv) {
                                $invId = (int)$inv['id'];
                                $invTotal = (float)$inv['total_amount'];
                                $invTitle = $inv['title'];
                                $planId = (int)($inv['fee_plan_id'] ?? 0);
                                $bMeta = $batchByToken[$inv['token']] ?? [];
                                $grossTotal = (float)($bMeta['gross_amount'] ?? $invTotal);
                                $discountTotal = (float)($bMeta['discount_amount'] ?? 0.0);
                                $invoiceYearNo = !empty($bMeta['academic_year_no'] ?? $inv['academic_year_no'] ?? null) ? (int)($bMeta['academic_year_no'] ?? $inv['academic_year_no']) : null;

                                $rawPlanItems = $planItemsByPlan[$planId] ?? [];
                                $applicableItems = [];
                                foreach ($rawPlanItems as $pi) {
                                    if ($invoiceYearNo !== null && !empty($pi['academic_year_no']) && (int)$pi['academic_year_no'] !== $invoiceYearNo) {
                                        continue;
                                    }
                                    $applicableItems[] = $pi;
                                }

                                if (!empty($applicableItems)) {
                                    $planSum = (float)array_sum(array_column($applicableItems, 'amount'));
                                    $totalAllocated = 0.0;
                                    $itemCount = count($applicableItems);

                                    foreach ($applicableItems as $idx => $pItem) {
                                        $isLast = ($idx === $itemCount - 1);
                                        $rawAmt = (float)$pItem['amount'];
                                        if (abs($planSum - $grossTotal) < 0.005 || $planSum <= 0.001) {
                                            $itemAmt = $isLast ? round($grossTotal - $totalAllocated, 2) : round($rawAmt, 2);
                                        } else {
                                            $itemAmt = $isLast ? round($grossTotal - $totalAllocated, 2) : round(($rawAmt / $planSum) * $grossTotal, 2);
                                        }
                                        $totalAllocated += $itemAmt;
                                        $itemCat = !empty($pItem['head_category']) ? $pItem['head_category'] : FeeCatalogService::classifyFeeCategory($pItem['label']);
                                        $pItemId = (int)$pItem['id'];
                                        $feeHeadId = !empty($pItem['fee_head_id']) ? (int)$pItem['fee_head_id'] : null;
                                        $feeHeadCode = !empty($pItem['head_code']) ? (string)$pItem['head_code'] : null;
                                        $sOrder = (int)($pItem['sort_order'] ?? $idx);

                                        $itemInsStmt->bind_param("iiiisssdi", $this->institutionId, $invId, $pItemId, $feeHeadId, $feeHeadCode, $pItem['label'], $itemCat, $itemAmt, $sOrder);
                                        if (!$itemInsStmt->execute() || $itemInsStmt->affected_rows !== 1) {
                                            throw new RuntimeException('Unable to create a bulk invoice line item. ' . $itemInsStmt->error);
                                        }
                                    }
                                } else {
                                    $itemCat = !empty($bMeta['fee_head_category']) ? (string)$bMeta['fee_head_category'] : FeeCatalogService::classifyFeeCategory($invTitle);
                                    $nullPItemId = null;
                                    $feeHeadId = !empty($bMeta['fee_head_id']) ? (int)$bMeta['fee_head_id'] : null;
                                    $feeHeadCode = !empty($bMeta['fee_head_code']) ? (string)$bMeta['fee_head_code'] : null;
                                    $zeroSort = 0;
                                    $itemInsStmt->bind_param("iiiisssdi", $this->institutionId, $invId, $nullPItemId, $feeHeadId, $feeHeadCode, $invTitle, $itemCat, $grossTotal, $zeroSort);
                                    if (!$itemInsStmt->execute() || $itemInsStmt->affected_rows !== 1) {
                                        throw new RuntimeException('Unable to create the bulk invoice line item. ' . $itemInsStmt->error);
                                    }
                                }
                            }
                            $itemInsStmt->close();
                            foreach ($createdInvoices as $inv) {
                                $bMeta = $batchByToken[$inv['token']] ?? [];
                                $discountTotal = (float)($bMeta['discount_amount'] ?? 0.0);
                                if ($discountTotal > 0) {
                                    $this->concessionService->allocateInvoiceDiscountToItems((int)$inv['id'], $discountTotal);
                                }
                            }
                        }
                    }
                }
            }

            return $inserted;
        };

        $this->conn->begin_transaction();
        try {
            $issuedStudentIds = [];
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $issuedStudentIds[] = (int)$row['id'];
                $title = $row['plan_title'];
                $amount = floatval($row['plan_amount']);
                $academicYearNo = !empty($row['academic_year_no']) ? (int)$row['academic_year_no'] : null;
                if ($billingMode === 'plan' || $billingMode === 'auto') {
                    $amount = $this->calculateBulkPlanAmount((int)$row['fee_plan_id'], $academicYearNo);
                }

                if (empty($title) || $amount <= 0) continue;
                $grossAmount = $amount;
                [$discountAmount, $discountReason] = $this->resolvePlanDiscount((int)$row['fee_plan_id'], $grossAmount);
                if ($discountAmount <= 0) {
                    $conc = trim((string)($row['concession_type'] ?? ''));
                    $pType = strtolower((string)($row['plan_type'] ?? ''));
                    $pName = strtolower((string)($row['plan_title'] ?? ''));
                    $isTuition = ($pType === 'tuition' || str_contains($pName, 'tuition'));
                    $isScholarship = ($pType === 'scholarship' || str_contains($pName, 'scholarship'));
                    if (!$isScholarship && $isTuition && in_array($conc, ['Quarter', 'Half', 'Full'], true)) {
                        $rate = match($conc) {
                            'Quarter' => 0.25,
                            'Half'    => 0.50,
                            'Full'    => 0.75,
                            default   => 0.0
                        };
                        $discountAmount = round(min($grossAmount * $rate, $grossAmount), 2);
                        $discountReason = "{$conc} Freeship concession";
                    }
                }
                if ($discountAmount > 0) {
                    $amount = round(max(0.0, $grossAmount - $discountAmount), 2);
                }

                $token = bin2hex(random_bytes(16));
                $challan_seq = $this->getNextChallanSequenceNo($row['session_id'] ?? $this->activeSessionId);
                $consumer_number = $this->nextConsumerNumber((int)$row['id'], (string)($row['roll_no'] ?? ''), $row['session_id'] ?? $this->activeSessionId, $challan_seq);

                $current_batch[] = [
                    'institution_id'      => $this->institutionId,
                    'session_id'          => $row['session_id'] ?? $this->activeSessionId,
                    'student_id'          => $row['id'],
                    'fee_plan_id'         => $row['fee_plan_id'],
                    'academic_year_no'    => $academicYearNo,
                    'title'               => $title,
                    'due_date'            => $dueDate,
                    'total_amount'        => $amount,
                    'gross_amount'        => $grossAmount,
                    'discount_amount'     => $discountAmount,
                    'discount_reason'     => $discountReason,
                    'status'              => $amount <= 0.009 && $discountAmount + 0.009 >= $grossAmount ? 'exempted' : 'unpaid',
                    'consumer_number'     => $consumer_number,
                    'challan_sequence_no' => $challan_seq,
                    'token'               => $token,
                    'admission_type'      => $row['admission_type'] ?? '',
                    'fee_head_id'         => $billingMode === 'fixed' ? ($st['fee_head_id'] ?? null) : null,
                    'fee_head_code'       => $billingMode === 'fixed' ? ($st['head_code'] ?? null) : null,
                    'fee_head_category'   => $billingMode === 'fixed' ? ($st['head_category'] ?? null) : null
                ];

                if (count($current_batch) >= $batch_size) {
                    $count += $process_batch($current_batch);
                    $current_batch = [];
                }
            }
            $stmt->close();

            if (!empty($current_batch)) {
                $count += $process_batch($current_batch);
            }

            sort($issuedStudentIds);
            if ($issuedStudentIds !== $expectedStudentIds) {
                throw new RuntimeException('The one-off fee candidates changed during issuance. No invoices were created; preview the run again.');
            }

            $notification = $this->stageInvoiceNotifications($createdInvoiceIds, $institution, $smsSettings, $notifyEmail, $notifyPhone, 'bulk_one_off_challan');
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit bulk invoice generation.');
            $notificationCounts = $this->dispatchStagedInvoiceEmails($notification);
            logAdminAction($this->conn, $this->institutionId, $userEmail, "BULK_INVOICES_GENERATED", "Generated $count invoices for Class: $targetClass");
            $message = "Successfully generated $count invoices.";
            if ($notifyEmail || $notifyPhone) $message .= $this->formatInvoiceNotificationSummary($notificationCounts);
            return ['status' => 'success', 'message' => $message, 'count' => $count, 'notifications' => $notificationCounts];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Bulk invoice generation failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Bulk invoice generation failed. No invoices were created.'];
        }
    }

    public function deleteInvoice(int $id, int $userId, string $userEmail): array {
        $this->conn->begin_transaction();
        try {
            $chk = $this->conn->prepare("SELECT id, fee_assignment_id, title, due_date, total_amount, paid_amount, status FROM fee_invoices WHERE id=? AND institution_id=? FOR UPDATE");
            $chk->bind_param("ii", $id, $this->institutionId);
            $chk->execute();
            $inv_data = $chk->get_result()->fetch_assoc();
            $chk->close();

            if (!$inv_data) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Invoice not found or access denied.'];
            }
            InvoiceStatusPolicy::assertAllowed((string)($inv_data['status'] ?? ''), 'delete');
            if (!empty($inv_data['fee_assignment_id'])) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Assigned-package invoices cannot be deleted because they advance a student contract. Edit the future arrangement instead.'];
            }

            $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
            if ($inv_data['paid_amount'] > 0 || $inv_data['status'] !== 'unpaid' || (string)($inv_data['due_date'] ?? '') < $today) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Only untouched, non-expired unpaid invoices can be deleted.'];
            }

            // Guard against deleting invoices with payment audit history (even if voided)
            $payChk = $this->conn->prepare("SELECT 1 FROM fee_payments WHERE invoice_id = ? AND institution_id = ? LIMIT 1");
            $payChk->bind_param("ii", $id, $this->institutionId);
            $payChk->execute();
            $hasPayments = $payChk->get_result()->num_rows > 0;
            $payChk->close();

            if ($hasPayments) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Cannot delete an invoice with payment audit history.'];
            }

            $transferChk = $this->conn->prepare("SELECT 1 FROM student_transfer_requests
                WHERE invoice_id = ? AND institution_id = ? LIMIT 1");
            $transferChk->bind_param('ii', $id, $this->institutionId);
            $transferChk->execute();
            $hasTransferHistory = $transferChk->get_result()->num_rows > 0;
            $transferChk->close();
            if ($hasTransferHistory) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'This voucher belongs to a pending admission transfer or retained transfer history and cannot be deleted.'];
            }

            $reissueChk = $this->conn->prepare("SELECT 1 FROM fee_voucher_reissues WHERE invoice_id = ? AND institution_id = ? LIMIT 1");
            $reissueChk->bind_param('ii', $id, $this->institutionId);
            $reissueChk->execute();
            $hasReissueHistory = $reissueChk->get_result()->num_rows > 0;
            $reissueChk->close();
            if ($hasReissueHistory) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'A reissued voucher cannot be deleted because its audit history must be retained.'];
            }

            // Clean up itemized ledger rows if any (foreign key cascade safety)
            $delItems = $this->conn->prepare("DELETE FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ?");
            if ($delItems) {
                $delItems->bind_param("ii", $id, $this->institutionId);
                if (!$delItems->execute()) {
                    $error = $delItems->error;
                    $delItems->close();
                    throw new RuntimeException('Unable to remove invoice line items. ' . $error);
                }
                $delItems->close();
            }

            $del = $this->conn->prepare("DELETE FROM fee_invoices WHERE id=? AND institution_id=?");
            $del->bind_param("ii", $id, $this->institutionId);
            if (!$del->execute() || $del->affected_rows !== 1) {
                $error = $del->error;
                $del->close();
                throw new RuntimeException('Unable to delete the invoice. ' . $error);
            }
            $del->close();

            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_DELETE", "Deleted invoice #$id ({$inv_data['title']})")) {
                throw new RuntimeException('Invoice deletion audit evidence could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit invoice deletion.');
            return ['status' => 'success', 'message' => 'Invoice deleted successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Invoice deletion failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to delete the invoice. No financial records were changed.'];
        }
    }

    public function bulkDeleteInvoices(array $ids, int $userId, string $userEmail): array {
        $sanitized_ids = array_values(array_unique(array_map('intval', $ids)));
        if (empty($sanitized_ids) || count($sanitized_ids) !== count($ids) || min($sanitized_ids) <= 0) {
            return ['status' => 'error', 'message' => 'No valid invoices selected'];
        }
        if (count($sanitized_ids) > self::BULK_ACTION_LIMIT) {
            return ['status' => 'error', 'message' => 'Select no more than ' . self::BULK_ACTION_LIMIT . ' invoices at a time.'];
        }

        $this->conn->begin_transaction();
        try {
            $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));
            $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
            $scopeTypes = str_repeat('i', count($sanitized_ids)) . 'i';
            $scopeParams = array_merge($sanitized_ids, [$this->institutionId]);
            $guardTypes = $scopeTypes . 's';
            $guardParams = array_merge($scopeParams, [$today]);

            // Serialize against payment/reissue/transfer workflows, which also lock invoice rows.
            $lockSql = "SELECT id FROM fee_invoices
                        WHERE id IN ($placeholders) AND institution_id = ?
                        ORDER BY id FOR UPDATE";
            $lockStmt = $this->conn->prepare($lockSql);
            if (!$lockStmt) throw new RuntimeException('Unable to lock selected invoices.');
            $lockStmt->bind_param($scopeTypes, ...$scopeParams);
            $lockStmt->execute();
            $lockedInvoices = $lockStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $lockStmt->close();
            if (count($lockedInvoices) !== count($sanitized_ids)) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'One or more selected invoices are missing or outside your institution.'];
            }

            // Match single-delete safety: expired invoices stay in the ledger and may be rescheduled.
            $chkSql = "SELECT i.id FROM fee_invoices i
                       WHERE i.id IN ($placeholders) AND i.institution_id = ?
                          AND (i.fee_assignment_id IS NOT NULL OR i.paid_amount > 0 OR i.status != 'unpaid' OR i.due_date IS NULL
                              OR i.due_date < ? OR i.late_fee_applied != 0 OR EXISTS (
                             SELECT 1 FROM fee_payments p WHERE p.invoice_id = i.id AND p.institution_id = i.institution_id
                         ) OR EXISTS (
                             SELECT 1 FROM student_transfer_requests tr
                             WHERE tr.invoice_id = i.id AND tr.institution_id = i.institution_id
                         ) OR EXISTS (
                             SELECT 1 FROM fee_voucher_reissues vr
                             WHERE vr.invoice_id = i.id AND vr.institution_id = i.institution_id
                         )) LIMIT 1";
            $chkStmt = $this->conn->prepare($chkSql);
            $chkStmt->bind_param($guardTypes, ...$guardParams);
            $chkStmt->execute();
            $hasProtectedHistory = $chkStmt->get_result()->num_rows > 0;
            $chkStmt->close();

            if ($hasProtectedHistory) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Only untouched standalone invoices can be deleted. Assigned-package invoices must remain in the student contract ledger.'];
            }

            // Clean up itemized ledger rows before deleting invoices
            $delItems = $this->conn->prepare("DELETE FROM fee_invoice_items WHERE invoice_id IN ($placeholders) AND institution_id = ?");
            if ($delItems) {
                $delItems->bind_param($scopeTypes, ...$scopeParams);
                if (!$delItems->execute()) {
                    $error = $delItems->error;
                    $delItems->close();
                    throw new RuntimeException('Unable to remove selected invoice line items. ' . $error);
                }
                $delItems->close();
            }

            // Ensure no paid/partially-paid invoices are deleted
            $sql = "DELETE FROM fee_invoices WHERE id IN ($placeholders) AND institution_id = ?
                     AND paid_amount = 0 AND status = 'unpaid' AND due_date IS NOT NULL
                     AND fee_assignment_id IS NULL AND due_date >= ? AND late_fee_applied = 0";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param($guardTypes, ...$guardParams);
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new RuntimeException('Unable to delete selected invoices. ' . $error);
            }
            $deleted = $stmt->affected_rows;
            $stmt->close();
            if ($deleted !== count($sanitized_ids)) {
                throw new RuntimeException('One or more selected invoices changed before deletion.');
            }

            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, "BULK_INVOICES_DELETED", "Deleted $deleted unpaid invoices.")) {
                throw new RuntimeException('Bulk invoice deletion audit evidence could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit bulk invoice deletion.');
            return ['status' => 'success', 'message' => "Successfully deleted $deleted unpaid invoices."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Bulk invoice deletion failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Bulk invoice deletion failed. No financial records were changed.'];
        }
    }

    public function bulkMarkPaid(array $ids, int $userId, string $userEmail, array $institution, string $method = 'cash', ?string $paymentDate = null, ?string $notes = null, ?string $transactionRef = null, array $payer = []): array {
        if (PaymentMethodService::isBankMethod($method)) {
            return ['status' => 'error', 'message' => 'Bank and voucher payments must be submitted individually for bank verification before they can be posted.'];
        }
        $method = PaymentMethodService::normalize($method);
        if (!PaymentMethodService::isAllowed($method)) {
            return ['status' => 'error', 'message' => 'Invalid payment method selected.'];
        }
        $sanitized_ids = array_values(array_unique(array_map('intval', $ids)));
        if (empty($sanitized_ids) || count($sanitized_ids) !== count($ids) || min($sanitized_ids) <= 0) {
            return ['status' => 'error', 'message' => 'No valid invoices selected'];
        }
        if (count($sanitized_ids) > self::BULK_ACTION_LIMIT) {
            return ['status' => 'error', 'message' => 'Select no more than ' . self::BULK_ACTION_LIMIT . ' invoices at a time.'];
        }

        $notes = trim((string)$notes);
        $transactionRef = trim((string)$transactionRef);
        if (mb_strlen($notes) > 500) return ['status' => 'error', 'message' => 'Payment remarks cannot exceed 500 characters.'];
        if (mb_strlen($transactionRef) > 75) return ['status' => 'error', 'message' => 'Bulk transaction reference cannot exceed 75 characters.'];
        if (PaymentMethodService::isBankMethod($method) && $transactionRef === '') {
            return ['status' => 'error', 'message' => 'Transaction reference is required for voucher, deposit slip, and bank transfer payments.'];
        }
        require_once __DIR__ . '/DaybookService.php';
        (new DaybookService($this->conn, $this->institutionId, $userId))->ensureDefaultVoucherTypes();
        $this->conn->begin_transaction();
        try {
            $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));
            $types = str_repeat('i', count($sanitized_ids)) . 'i';
            $params = array_merge($sanitized_ids, [$this->institutionId]);

            $scopeStmt = $this->conn->prepare("SELECT i.id, i.student_id, i.session_id, i.total_amount, i.paid_amount, i.status, s.name AS student_name
                FROM fee_invoices i
                JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
                WHERE i.id IN ($placeholders) AND i.institution_id = ? ORDER BY i.student_id, i.session_id, i.id");
            if (!$scopeStmt) throw new RuntimeException('Unable to verify selected invoice scopes.');
            $scopeStmt->bind_param($types, ...$params);
            $scopeStmt->execute();
            $selectedInvoices = $scopeStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $scopeStmt->close();
            if (count($selectedInvoices) !== count($sanitized_ids)) throw new DomainException('One or more selected invoices are missing or outside your institution.');
            $scopeKeys = [];
            foreach ($selectedInvoices as $scope) {
                $studentId = (int)($scope['student_id'] ?? 0);
                $sessionId = (int)($scope['session_id'] ?? 0);
                if ($studentId <= 0 || $sessionId <= 0) throw new DomainException('A selected invoice is not linked to a valid admission financial scope.');
                $scopeKeys[$studentId . ':' . $sessionId] = true;
                InvoiceStatusPolicy::assertAllowed((string)($scope['status'] ?? ''), 'bulk_mark_paid');
            }
            if (count($scopeKeys) !== 1) throw new DomainException('Bulk collection may include only vouchers for the same student and academic session.');
            if (trim((string)($payer['name'] ?? '')) === '') $payer['name'] = (string)($selectedInvoices[0]['student_name'] ?? 'Student');
            if (trim((string)($payer['relationship'] ?? '')) === '') $payer['relationship'] = 'student';

            $paymentService = new FeePaymentService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
            $paymentResults = [];
            $stagedDeliveries = [];
            $count = 0;
            foreach ($selectedInvoices as $index => $inv) {
                $rem = round(floatval($inv['total_amount']) - floatval($inv['paid_amount']), 2);
                if ($rem <= 0) throw new DomainException('A selected voucher has no outstanding balance.');
                $reference = $transactionRef === '' ? null : ($transactionRef . (count($selectedInvoices) > 1 ? '-' . ($index + 1) : ''));
                $result = $paymentService->recordPayment(
                    (int)$inv['id'], $rem, $method, $userId, $userEmail, $institution,
                    $paymentDate, $notes, false, $reference, null, $payer,
                    ['outer_transaction' => true]
                );
                if (($result['status'] ?? '') !== 'success') throw new DomainException((string)($result['message'] ?? 'A selected payment could not be recorded.'));
                $paymentResults[] = $result;
                array_push($stagedDeliveries, ...($result['staged_email_deliveries'] ?? []));
                $count++;
            }

            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, "BULK_MARK_PAID", "Marked $count invoices as paid via " . PaymentMethodService::label($method) . ".")) {
                throw new RuntimeException('Bulk payment audit evidence could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit bulk invoice payments.');
            foreach ($stagedDeliveries as $index => $delivery) $stagedDeliveries[$index] = EmailService::dispatchStagedResult($this->institutionId, $delivery);

            return ['status' => 'success', 'message' => "Successfully collected $count vouchers through the standard payment workflow.", 'payments' => $paymentResults, 'email_deliveries' => $stagedDeliveries];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Bulk mark paid failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Bulk payment failed. No financial records were changed.'];
        }
    }

    public function bulkGetTokens(array $ids): array {
        $sanitized_ids = array_values(array_unique(array_map('intval', $ids)));
        if (empty($sanitized_ids) || count($sanitized_ids) !== count($ids) || min($sanitized_ids) <= 0) {
            return ['status' => 'error', 'message' => 'No valid invoices selected'];
        }
        if (count($sanitized_ids) > self::BULK_ACTION_LIMIT) {
            return ['status' => 'error', 'message' => 'Select no more than ' . self::BULK_ACTION_LIMIT . ' invoices at a time.'];
        }

        $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));
        $types = str_repeat('i', count($sanitized_ids)) . 'i';
        $params = array_merge($sanitized_ids, [$this->institutionId]);

        $stmt = $this->conn->prepare("SELECT token FROM fee_invoices WHERE id IN ($placeholders) AND institution_id = ? AND status NOT IN ('cancelled', 'exempted')");
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $tokens = [];
        while ($r = $res->fetch_assoc()) {
            if (!empty($r['token'])) $tokens[] = $r['token'];
        }
        $stmt->close();

        if (count($tokens) !== count($sanitized_ids)) {
            return ['status' => 'error', 'message' => 'One or more selected invoices are missing, not printable, or outside your institution.'];
        }

        return ['status' => 'success', 'tokens' => $tokens];
    }

    public function resendInvoiceEmail(int $id, array $institution, int $actorUserId, string $actorEmail): array {
        if ($actorUserId <= 0) {
            return ['status' => 'error', 'message' => 'A valid notification actor is required.'];
        }
        $stmt = $this->conn->prepare("SELECT fi.*, s.name, s.roll_no, COALESCE(NULLIF(u.email, ''), s.email) as student_email
                                      FROM fee_invoices fi
                                      JOIN students s ON fi.student_id = s.id AND s.institution_id = fi.institution_id
                                      LEFT JOIN users u ON u.id = (
                                          SELECT u2.id FROM users u2
                                          WHERE u2.institution_id = fi.institution_id
                                            AND u2.role = 'student'
                                            AND u2.username IN (s.username, s.roll_no)
                                          ORDER BY (u2.username = s.username) DESC, u2.id DESC
                                          LIMIT 1
                                      )
                                      WHERE fi.id = ? AND fi.institution_id = ?");
        $stmt->bind_param("ii", $id, $this->institutionId);
        $stmt->execute();
        $inv = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$inv || empty($inv['student_email'])) {
            return ['status' => 'error', 'message' => 'Invoice or student email not found.'];
        }
        try {
            InvoiceStatusPolicy::assertAllowed((string)($inv['status'] ?? ''), 'send_notification');
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }

        $invoiceUrl = !empty($inv['token'])
            ? EmailService::getAppBaseUrl('print-challan?token=' . rawurlencode((string)$inv['token']))
            : null;
        $balanceAmount = round(max(0, (float)$inv['total_amount'] - (float)$inv['paid_amount']), 2);

        $windowKey = $this->notificationWindowKey('email', $id);
        try {
            $this->conn->begin_transaction();
            $delivery = EmailService::sendFeeInvoice(
                $this->institutionId,
                $inv['student_email'],
                $inv['name'],
                $inv['title'],
                $balanceAmount,
                $inv['due_date'],
                $inv['consumer_number'] ?: (int)$inv['id'],
                $institution['institution_name'] ?? 'Your Institution',
                $inv['roll_no'] ?? 'N/A',
                $invoiceUrl,
                [
                    'business_type' => 'fee_invoice',
                    'business_id' => (string)$id,
                    'idempotency_key' => $windowKey,
                    'transactional_outbox' => true,
                ],
                (float)$inv['total_amount'],
                (float)$inv['paid_amount']
            );

            if (empty($delivery['accepted'])) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Invoice email was not dispatched: ' . ($delivery['message'] ?? $delivery['status'] ?? 'unknown delivery error')];
            }
            if (!$this->recordNotificationAudit($id, 'email', $actorUserId, $actorEmail, $windowKey, $delivery)) {
                throw new RuntimeException('Unable to record the invoice notification audit event.');
            }
            if (!$this->conn->commit()) {
                throw new RuntimeException('Unable to commit the invoice notification request.');
            }
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Invoice email resend failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Invoice email could not be queued safely.'];
        }

        $delivery = EmailService::dispatchStagedResult($this->institutionId, $delivery);

        if (empty($delivery['accepted'])) {
            return ['status' => 'error', 'message' => 'Invoice email was not dispatched: ' . ($delivery['message'] ?? $delivery['status'] ?? 'unknown delivery error')];
        }

        return ['status' => 'success', 'message' => "Invoice notification {$delivery['status']} for {$inv['student_email']}.", 'delivery' => $delivery];
    }

    public function resendInvoiceSMS(int $id, array $institution, ?array $smsSettings, int $actorUserId, string $actorEmail): array {
        if ($actorUserId <= 0) {
            return ['status' => 'error', 'message' => 'A valid notification actor is required.'];
        }
        $stmt = $this->conn->prepare("SELECT fi.*, s.name as student_name, s.class_name, s.section, s.roll_no, s.parent_phone, s.phone
                                      FROM fee_invoices fi
                                      JOIN students s ON fi.student_id = s.id AND s.institution_id = fi.institution_id
                                      WHERE fi.id = ? AND fi.institution_id = ?");
        $stmt->bind_param("ii", $id, $this->institutionId);
        $stmt->execute();
        $inv = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$inv) {
            return ['status' => 'error', 'message' => 'Invoice not found.'];
        }
        try {
            InvoiceStatusPolicy::assertAllowed((string)($inv['status'] ?? ''), 'send_notification');
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }

        $raw_phone = !empty($inv['parent_phone']) ? $inv['parent_phone'] : ($inv['phone'] ?? '');
        $target_contact = $this->normalizePhone((string)$raw_phone);

        if (empty($target_contact)) {
            return ['status' => 'error', 'message' => 'No valid student or parent phone number found.'];
        }

        if (empty($smsSettings) || empty($smsSettings['enable_sms'])) {
            return ['status' => 'error', 'message' => 'SMS & WhatsApp messaging is disabled in Institution Profile.'];
        }

        if (isset($smsSettings['enable_sms_fees']) && (int)$smsSettings['enable_sms_fees'] === 0) {
            return ['status' => 'error', 'message' => 'Fees & Invoices SMS notifications are disabled in settings.'];
        }

        $template = !empty(trim((string)($smsSettings['sms_template_fees'] ?? '')))
            ? $smsSettings['sms_template_fees']
            : 'Fee Alert: [Student Name], your invoice for [Month] of [Amount] is due.';

        $s_class = ($inv['class_name'] ?? '') . (!empty($inv['section']) ? ' ('.$inv['section'].')' : '');
        $remaining_amount = max(0, (float)$inv['total_amount'] - (float)$inv['paid_amount']);
        $formatted_amount = number_format($remaining_amount, 2);
        $due_date_str = !empty($inv['due_date']) ? date('d M Y', strtotime($inv['due_date'])) : date('d M Y');
        $month_str = !empty($inv['due_date']) ? date('F Y', strtotime($inv['due_date'])) : date('F Y');

        $msg = str_ireplace(
            ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Amount]', '[Month]', '[Date]', '[Due Date]', '[Invoice #]', '[Invoice No]'],
            [$inv['student_name'] ?? '', $s_class, $inv['roll_no'] ?? '', $formatted_amount, $month_str, $due_date_str, $due_date_str, '#' . $inv['id'], '#' . $inv['id']],
            $template
        );
        $msg = $this->appendVoucherLink($msg, (string)($inv['token'] ?? ''));

        $mode = $smsSettings['messaging_mode'] ?? 'sms';
        $windowKey = $this->notificationWindowKey('sms', $id);
        $failureStage = 'transaction_start';
        try {
            $this->conn->begin_transaction();
            $failureStage = 'message_enqueue';
            $queued = MessagingQueueService::enqueue(
                $this->conn,
                $this->institutionId,
                (int)$inv['student_id'],
                $target_contact,
                $msg,
                $mode,
                'fee',
                [
                    'event_key' => 'fees',
                    'business_type' => 'fee_invoice',
                    'business_id' => (string)$id,
                    'template_key' => 'fees',
                    'idempotency_key' => $windowKey,
                ]
            );
            if (empty($queued['success'])) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => $queued['message'] ?? 'Failed to enqueue SMS message.'];
            }
            $failureStage = 'audit_record';
            if (!$this->recordNotificationAudit($id, $mode, $actorUserId, $actorEmail, $windowKey, $queued)) {
                throw new RuntimeException('Unable to record the invoice notification audit event.');
            }
            $failureStage = 'transaction_commit';
            if (!$this->conn->commit()) {
                throw new RuntimeException('Unable to commit the invoice notification request.');
            }
        } catch (Throwable $e) {
            $this->conn->rollback();
            $reference = strtoupper(substr(hash('sha256', $id . '|' . microtime(true) . '|' . random_bytes(8)), 0, 10));
            error_log("Invoice message resend failed [{$reference}] at {$failureStage}: " . get_class($e) . ': ' . $e->getMessage());
            return ['status' => 'error', 'message' => "Invoice message could not be queued safely. Reference: {$reference}"];
        }
        if (!empty($queued['success'])) {
            return ['status' => 'success', 'message' => !empty($queued['duplicate']) ? 'This fee notice is already queued.' : "Fee SMS notice queued for {$queued['phone']}."];
        }
        return ['status' => 'error', 'message' => $queued['message'] ?? 'Failed to enqueue SMS message.'];
    }

    private function notificationWindowKey(string $channel, int $invoiceId): string {
        $window = intdiv(time(), self::NOTIFICATION_IDEMPOTENCY_WINDOW_SECONDS);
        return "fee_invoice_notice:{$channel}:{$invoiceId}:{$window}";
    }

    private function appendVoucherLink(string $message, string $token): string {
        $token = trim($token);
        if (!preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
            return $message;
        }

        $url = EmailService::getAppBaseUrl('print-challan?token=' . rawurlencode($token));
        return rtrim($message) . "\nVoucher: " . $url;
    }

    private function recordNotificationAudit(int $invoiceId, string $channel, int $actorUserId, string $actorEmail, string $windowKey, array $delivery): bool {
        return (new AuditEventService($this->conn))->record([
            'institution_id' => $this->institutionId,
            'actor_user_id' => $actorUserId,
            'actor_email' => $actorEmail,
            'action_code' => 'FEE_INVOICE_NOTIFICATION_REQUESTED',
            'module' => 'fee',
            'target_type' => 'invoice',
            'target_id' => (string)$invoiceId,
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => 'Requested invoice notification resend',
            'metadata' => [
                'channel' => $channel,
                'delivery_status' => (string)($delivery['status'] ?? ($delivery['queued'] ?? false ? 'queued' : 'duplicate')),
                'duplicate' => !empty($delivery['duplicate']),
            ],
            // Keep the audit identity versioned separately from the queue identity.
            // Older releases used this key with different audit target semantics,
            // which can otherwise collide and roll back an otherwise valid resend.
            'idempotency_key' => $windowKey . ':audit:v2:actor:' . $actorUserId,
        ]);
    }

    private function stageInvoiceNotifications(array $invoiceIds, array $institution, ?array $smsSettings, bool $notifyEmail, bool $notifyPhone, string $idempotencyPrefix): array {
        $notification = [
            'counts' => ['email_accepted' => 0, 'email_skipped' => 0, 'phone_queued' => 0, 'phone_skipped' => 0, 'email_states' => []],
            'email_deliveries' => [],
        ];
        if ((!$notifyEmail && !$notifyPhone) || !$invoiceIds) return $notification;

        $invoiceIds = array_values(array_unique(array_filter(array_map('intval', $invoiceIds), static fn(int $id): bool => $id > 0)));
        foreach (array_chunk($invoiceIds, 500) as $idChunk) {
            $placeholders = implode(',', array_fill(0, count($idChunk), '?'));
            $stmt = $this->conn->prepare("SELECT i.id, i.student_id, i.token, i.consumer_number, i.title, i.due_date, i.total_amount, i.paid_amount,
                        s.name AS student_name, s.roll_no, s.class_name, s.section, s.parent_phone, s.phone,
                        COALESCE(NULLIF(u.email, ''), NULLIF(s.email, '')) AS student_email
                    FROM fee_invoices i
                    JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
                    LEFT JOIN users u ON u.id = (
                        SELECT u2.id FROM users u2
                        WHERE u2.institution_id = i.institution_id AND u2.role = 'student' AND u2.username IN (s.username, s.roll_no)
                        ORDER BY (u2.username = s.username) DESC, u2.id DESC LIMIT 1
                    )
                    WHERE i.institution_id = ? AND i.id IN ($placeholders) ORDER BY i.id");
            if (!$stmt) throw new RuntimeException('Unable to prepare invoice notifications.');
            $types = 'i' . str_repeat('i', count($idChunk));
            $params = array_merge([$this->institutionId], $idChunk);
            $stmt->bind_param($types, ...$params);
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new RuntimeException('Unable to load invoice notification recipients. ' . $error);
            }
            $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            foreach ($invoices as $invoice) {
                $invoiceId = (int)$invoice['id'];
                $balance = round(max(0, (float)$invoice['total_amount'] - (float)$invoice['paid_amount']), 2);
                if ($notifyEmail) {
                    $recipient = trim((string)($invoice['student_email'] ?? ''));
                    if (filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                        $delivery = EmailService::sendFeeInvoice(
                            $this->institutionId,
                            $recipient,
                            (string)$invoice['student_name'],
                            (string)$invoice['title'],
                            $balance,
                            (string)$invoice['due_date'],
                            $invoice['consumer_number'] ?: $invoiceId,
                            $institution['institution_name'] ?? 'Your Institution',
                            (string)($invoice['roll_no'] ?? 'N/A'),
                            EmailService::getAppBaseUrl('print-challan?token=' . rawurlencode((string)$invoice['token'])),
                            [
                                'business_type' => 'fee_invoice',
                                'business_id' => (string)$invoiceId,
                                'recipient_owner_type' => 'student',
                                'recipient_owner_id' => (int)$invoice['student_id'],
                                'idempotency_key' => $idempotencyPrefix . '_' . $invoiceId,
                                'transactional_outbox' => true,
                            ]
                        );
                        if (!empty($delivery['accepted'])) {
                            $notification['counts']['email_accepted']++;
                            $notification['email_deliveries'][] = $delivery;
                        } else $notification['counts']['email_skipped']++;
                    } else $notification['counts']['email_skipped']++;
                }

                if ($notifyPhone) {
                    $phone = $this->normalizePhone((string)($invoice['parent_phone'] ?: ($invoice['phone'] ?? '')));
                    if ($phone === '' || empty($smsSettings['enable_sms']) || (isset($smsSettings['enable_sms_fees']) && empty($smsSettings['enable_sms_fees']))) {
                        $notification['counts']['phone_skipped']++;
                        continue;
                    }
                    $template = trim((string)($smsSettings['sms_template_fees'] ?? '')) ?: 'Fee Alert: [Student Name], your invoice for [Month] of [Amount] is due on [Due Date].';
                    $dueDate = (string)$invoice['due_date'];
                    $class = trim((string)($invoice['class_name'] ?? '') . (!empty($invoice['section']) ? ' (' . $invoice['section'] . ')' : ''));
                    $message = str_ireplace(
                        ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Amount]', '[Month]', '[Date]', '[Due Date]', '[Invoice #]', '[Invoice No]'],
                        [(string)$invoice['student_name'], $class, (string)($invoice['roll_no'] ?? ''), number_format($balance, 2), date('F Y', strtotime($dueDate)), date('d M Y', strtotime($dueDate)), date('d M Y', strtotime($dueDate)), '#' . $invoiceId, '#' . $invoiceId],
                        $template
                    );
                    $message = $this->appendVoucherLink($message, (string)($invoice['token'] ?? ''));
                    $queued = MessagingQueueService::enqueue($this->conn, $this->institutionId, (int)$invoice['student_id'], $phone, $message,
                        ($smsSettings['messaging_mode'] ?? 'sms') === 'whatsapp' ? 'whatsapp' : 'sms', 'fee', [
                            'event_key' => 'fees', 'business_type' => 'fee_invoice', 'business_id' => (string)$invoiceId,
                            'template_key' => 'fees', 'idempotency_key' => $idempotencyPrefix . '_' . $invoiceId,
                        ]);
                    if (!empty($queued['success'])) $notification['counts']['phone_queued']++;
                    else $notification['counts']['phone_skipped']++;
                }
            }
        }
        return $notification;
    }

    private function dispatchStagedInvoiceEmails(array $notification): array {
        $counts = $notification['counts'] ?? [];
        $deliveries = $notification['email_deliveries'] ?? [];
        if (!$deliveries) return $counts;
        $counts['email_accepted'] = 0;
        foreach ($deliveries as $delivery) {
            try {
                $result = EmailService::dispatchStagedResult($this->institutionId, $delivery);
            } catch (Throwable $e) {
                error_log('Bulk invoice email dispatch failed after commit: ' . $e->getMessage());
                $result = ['accepted' => false, 'status' => 'failed'];
            }
            $state = (string)($result['status'] ?? 'failed');
            $counts['email_states'][$state] = ($counts['email_states'][$state] ?? 0) + 1;
            if (!empty($result['accepted'])) $counts['email_accepted']++;
            else $counts['email_skipped']++;
        }
        return $counts;
    }

    private function formatInvoiceNotificationSummary(array $counts): string {
        $skipped = (int)($counts['email_skipped'] ?? 0) + (int)($counts['phone_skipped'] ?? 0);
        return " Email notices accepted: " . (int)($counts['email_accepted'] ?? 0)
            . "; phone notices queued: " . (int)($counts['phone_queued'] ?? 0) . "; skipped: {$skipped}.";
    }

    public function normalizePhone(string $phone): string {
        if (empty($phone)) return '';
        $digits = preg_replace('/\D/', '', $phone);
        $len = strlen($digits);
        if ($len < 7 || $len > 15) {
            return '';
        }

        // Pakistani mobile numbers: 03XXXXXXXXX (11 digits) or 3XXXXXXXXX (10 digits)
        if ($len === 11 && $digits[0] === '0' && $digits[1] === '3') {
            return '+92' . substr($digits, 1);
        }
        if ($len === 10 && $digits[0] === '3') {
            return '+92' . $digits;
        }

        // International numbers with country code already present
        return '+' . $digits;
    }

    public function applyDiscount(int $id, float $amount, string $reason, string $userEmail): array {
        if ($id <= 0 || $amount <= 0 || $amount > 10000000) {
            return ['status' => 'error', 'message' => 'Invalid discount parameters.'];
        }
        if (empty($reason)) {
            return ['status' => 'error', 'message' => 'A reason for the discount is required for audit compliance.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT fee_assignment_id, total_amount, paid_amount, discount_amount, late_fee_applied, status FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
            $stmt->bind_param("ii", $id, $this->institutionId);
            $stmt->execute();
            $inv = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$inv) throw new DomainException("Invoice not found");
            InvoiceStatusPolicy::assertAllowed((string)($inv['status'] ?? ''), 'apply_discount');
            if (!empty($inv['fee_assignment_id'])) throw new DomainException('Apply concessions to the assigned package contract, not to an individual package invoice.');
            if ($inv['paid_amount'] > 0) throw new DomainException("Cannot discount a partially or fully paid invoice.");
            if (isset($inv['discount_amount']) && $inv['discount_amount'] > 0) throw new DomainException("A discount has already been applied to this invoice.");
            if (isset($inv['late_fee_applied']) && $inv['late_fee_applied'] == 1) throw new DomainException("Cannot apply discount to an invoice with late fee penalties.");
            if ($amount >= $inv['total_amount']) throw new DomainException("Discount cannot equal or exceed total invoice amount.");

            $new_total = $inv['total_amount'] - $amount;
            $upd = $this->conn->prepare("UPDATE fee_invoices SET total_amount = ?, discount_amount = ?, discount_reason = ? WHERE id = ? AND institution_id = ?");
            $upd->bind_param("ddsii", $new_total, $amount, $reason, $id, $this->institutionId);
            if (!$upd->execute() || $upd->affected_rows !== 1) {
                $error = $upd->error;
                $upd->close();
                throw new RuntimeException('Unable to apply the invoice discount. ' . $error);
            }
            $upd->close();
            $this->concessionService->allocateInvoiceDiscountToItems($id, $amount);

            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_DISCOUNT_APPLIED", "Applied discount of $amount on invoice #$id. Reason: $reason")) {
                throw new RuntimeException('Invoice discount audit evidence could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the invoice discount.');
            return ['status' => 'success', 'message' => 'Discount applied successfully.'];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Invoice discount failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to apply the invoice discount. No financial records were changed.'];
        }
    }

    private static function splitMoney(float $amount, int $parts): array {
        $cents = (int)round($amount * 100);
        $base = intdiv($cents, $parts);
        $remainder = $cents % $parts;
        $result = [];
        for ($i = 0; $i < $parts; $i++) $result[] = ($base + ($i < $remainder ? 1 : 0)) / 100;
        return $result;
    }

    private static function splitMoneyByWeights(float $amount, array $weights): array {
        $cents = (int)round($amount * 100);
        $weightTotal = array_sum($weights);
        if ($cents < 0 || $weightTotal <= 0 || array_filter($weights, static fn($weight): bool => (float)$weight < 0)) {
            throw new InvalidArgumentException('Installment allocation weights must be greater than zero.');
        }
        $allocated = 0;
        $parts = [];
        foreach ($weights as $index => $weight) {
            $exact = $cents * ((float)$weight / $weightTotal);
            $parts[$index] = ['cents' => (int)floor($exact), 'remainder' => $exact - floor($exact)];
            $allocated += $parts[$index]['cents'];
        }
        $order = array_keys($parts);
        usort($order, static fn(int $a, int $b): int => ($parts[$b]['remainder'] <=> $parts[$a]['remainder']) ?: ($a <=> $b));
        for ($i = 0; $i < $cents - $allocated; $i++) $parts[$order[$i % count($order)]]['cents']++;
        ksort($parts);
        return array_map(static fn(array $part): float => $part['cents'] / 100, $parts);
    }

    public function splitInvoice(int $id, int $parts, array $dueDates, string $userEmail, bool $hasActiveTransaction = false, ?array $partAmounts = null): array {
        if ($id <= 0 || $parts < 2 || $parts > 14) {
            return ['status' => 'error', 'message' => 'Invalid split parameters (2-14 installments allowed).'];
        }

        if (count($dueDates) !== $parts) {
            return ['status' => 'error', 'message' => "Exactly $parts due dates are required."];
        }

        $dueDates = array_values(array_map(static fn($date): string => trim((string)$date), $dueDates));
        $previousDueDate = null;
        foreach ($dueDates as $d) {
            if (!$this->isValidNewDueDate($d)) {
                return ['status' => 'error', 'message' => "Installment due date must be today or a future date: $d"];
            }
            if ($previousDueDate !== null && $d <= $previousDueDate) {
                return ['status' => 'error', 'message' => 'Installment due dates must be unique and in ascending order.'];
            }
            $previousDueDate = $d;
        }

        if (!$hasActiveTransaction) {
            $this->conn->begin_transaction();
        }
        try {
            $stmt = $this->conn->prepare("SELECT * FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
            $stmt->bind_param("ii", $id, $this->institutionId);
            $stmt->execute();
            $inv = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$inv) throw new DomainException("Invoice not found");
            InvoiceStatusPolicy::assertAllowed((string)($inv['status'] ?? ''), 'split');
            if (!empty($inv['fee_assignment_id'])) throw new DomainException('Assigned-package invoices cannot be split. Edit the student payment arrangement and issue future charges gradually.');
            if ($inv['paid_amount'] > 0 || $inv['status'] === 'paid' || $inv['status'] === 'partial') {
                throw new DomainException("Cannot split an invoice with existing payment records.");
            }
            $paymentStmt = $this->conn->prepare("SELECT 1 FROM fee_payments WHERE invoice_id = ? AND institution_id = ? LIMIT 1");
            $paymentStmt->bind_param('ii', $id, $this->institutionId);
            $paymentStmt->execute();
            $hasPaymentHistory = $paymentStmt->get_result()->num_rows > 0;
            $paymentStmt->close();
            if ($hasPaymentHistory) {
                throw new DomainException("Cannot split an invoice with existing payment records.");
            }
            if (!empty($inv['installment_group_id'])) throw new DomainException('This invoice is already part of an installment schedule.');
            if (!empty($inv['late_fee_applied'])) throw new DomainException('Cannot split an invoice after a late fee has been applied.');

            $customPartAmounts = null;
            if ($partAmounts !== null) {
                if (count($partAmounts) !== $parts) {
                    throw new DomainException("Exactly {$parts} installment amounts are required.");
                }
                $customPartAmounts = array_map(static fn($amount) => round((float)$amount, 2), array_values($partAmounts));
                if (array_filter($customPartAmounts, static fn($amount) => $amount <= 0)) {
                    throw new DomainException('Every installment amount must be greater than zero.');
                }
                if (abs(array_sum($customPartAmounts) - (float)$inv['total_amount']) > 0.01) {
                    throw new DomainException('Installment amounts must exactly equal the invoice balance.');
                }
            }

            $rollStmt = $this->conn->prepare("SELECT roll_no FROM students WHERE id = ? AND institution_id = ?");
            $rollStmt->bind_param("ii", $inv['student_id'], $this->institutionId);
            $rollStmt->execute();
            $studentRollNo = (string)($rollStmt->get_result()->fetch_assoc()['roll_no'] ?? '');
            $rollStmt->close();

            $itemStmt = $this->conn->prepare("SELECT fii.fee_plan_item_id, fii.fee_head_id, fii.fee_assignment_id, fii.fee_head_code, fii.fee_head_title, fii.category_type, fii.amount, fii.discount_amount, fii.sort_order, fpi.academic_year_no FROM fee_invoice_items fii LEFT JOIN fee_plan_items fpi ON fpi.id = fii.fee_plan_item_id WHERE fii.invoice_id = ? AND fii.institution_id = ? ORDER BY fii.sort_order, fii.id");
            $itemStmt->bind_param('ii', $id, $this->institutionId);
            $itemStmt->execute();
            $sourceItems = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $itemStmt->close();

            $headerDiscount = (float)($inv['discount_amount'] ?? 0);
            $expectedGross = (float)$inv['total_amount'] + $headerDiscount;
            $itemGross = (float)array_sum(array_column($sourceItems, 'amount'));
            $itemDiscount = (float)array_sum(array_column($sourceItems, 'discount_amount'));
            if (!$sourceItems || abs($itemGross - $expectedGross) > 0.01 || abs($itemDiscount - $headerDiscount) > 0.01) {
                $sourceItems = [[
                    'fee_plan_item_id' => null,
                    'fee_head_id' => null,
                    'fee_assignment_id' => $inv['fee_assignment_id'] ?? null,
                    'fee_head_code' => null,
                    'fee_head_title' => preg_replace('/\s*\(Inst \d+\/\d+\)$/', '', $inv['title']),
                    'category_type' => FeeCatalogService::classifyFeeCategory($inv['title']),
                    'amount' => $expectedGross,
                    'discount_amount' => $headerDiscount,
                    'sort_order' => 0,
                    'academic_year_no' => null,
                ]];
            }

            $partItems = array_fill(0, $parts, []);
            $partTotals = array_fill(0, $parts, 0.0);
            $partDiscounts = array_fill(0, $parts, 0.0);
            $academicYears = [];
            foreach ($sourceItems as $sourceItem) {
                if ($customPartAmounts !== null) {
                    $sourceNet = (float)$sourceItem['amount'] - (float)$sourceItem['discount_amount'];
                    $netParts = self::splitMoneyByWeights($sourceNet, $customPartAmounts);
                    $discountParts = self::splitMoneyByWeights((float)$sourceItem['discount_amount'], $customPartAmounts);
                    $amountParts = array_map(
                        static fn($net, $discount) => round($net + $discount, 2),
                        $netParts,
                        $discountParts
                    );
                } else {
                    $amountParts = self::splitMoney((float)$sourceItem['amount'], $parts);
                    $discountParts = self::splitMoney((float)$sourceItem['discount_amount'], $parts);
                }
                if (!empty($sourceItem['academic_year_no'])) $academicYears[(int)$sourceItem['academic_year_no']] = true;
                for ($partIndex = 0; $partIndex < $parts; $partIndex++) {
                    $partItem = $sourceItem;
                    $partItem['amount'] = $amountParts[$partIndex];
                    $partItem['discount_amount'] = $discountParts[$partIndex];
                    $partItems[$partIndex][] = $partItem;
                    $partDiscounts[$partIndex] += $discountParts[$partIndex];
                    $partTotals[$partIndex] += $amountParts[$partIndex] - $discountParts[$partIndex];
                }
            }
            if ($customPartAmounts !== null && !empty($partItems)) {
                foreach ($customPartAmounts as $partIndex => $targetAmount) {
                    $difference = round($targetAmount - $partTotals[$partIndex], 2);
                    if (abs($difference) >= 0.01) {
                        $partItems[$partIndex][0]['amount'] = round((float)$partItems[$partIndex][0]['amount'] + $difference, 2);
                        $partTotals[$partIndex] = round($partTotals[$partIndex] + $difference, 2);
                    }
                }
            }
            $academicYearNo = count($academicYears) === 1 ? (int)array_key_first($academicYears) : null;
            $baseTitle = preg_replace('/\s*\(Inst \d+\/\d+\)$/', '', $inv['title']);

            // Update original invoice to become Part 1
            $first_due = $dueDates[0] ?? $inv['due_date'];
            $first_title = $baseTitle . " (Inst 1/$parts)";

            $upd = $this->conn->prepare("UPDATE fee_invoices SET title = ?, total_amount = ?, discount_amount = ?, due_date = ?, installment_group_id = ?, installment_no = 1, installment_count = ?, academic_year_no = ? WHERE id = ? AND institution_id = ?");
            $upd->bind_param("sddsiiiii", $first_title, $partTotals[0], $partDiscounts[0], $first_due, $id, $parts, $academicYearNo, $id, $this->institutionId);
            if (!$upd->execute() || $upd->affected_rows !== 1) {
                $error = $upd->error;
                $upd->close();
                throw new RuntimeException('Unable to convert the invoice into installment one. ' . $error);
            }
            $upd->close();

            // Insert remainder parts
            $ins = $this->conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, installment_group_id, installment_no, installment_count, academic_year_no, title, due_date, total_amount, discount_amount, discount_reason, status, paid_amount, consumer_number, challan_sequence_no, token) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?, ?)");

            $invoiceIds = [$id];

            for ($i = 2; $i <= $parts; $i++) {
                $p_title = $baseTitle . " (Inst $i/$parts)";
                $p_due = $dueDates[$i - 1] ?? $inv['due_date'];
                $p_token = bin2hex(random_bytes(16));
                $p_challan_seq = $this->getNextChallanSequenceNo($inv['session_id'] ?? $this->activeSessionId);
                $p_consumer = $this->nextConsumerNumber((int)$inv['student_id'], $studentRollNo, $inv['session_id'] ?? $this->activeSessionId, $p_challan_seq);

                $ins->bind_param(
                    "iiiiiiiissddssis",
                    $this->institutionId,
                    $inv['session_id'],
                    $inv['student_id'],
                    $inv['fee_plan_id'],
                    $id,
                    $i,
                    $parts,
                    $academicYearNo,
                    $p_title,
                    $p_due,
                    $partTotals[$i - 1],
                    $partDiscounts[$i - 1],
                    $inv['discount_reason'],
                    $p_consumer,
                    $p_challan_seq,
                    $p_token
                );
                if (!$ins->execute() || $ins->affected_rows !== 1) {
                    throw new RuntimeException('Unable to create an installment invoice. ' . $ins->error);
                }
                $invoiceIds[] = (int)$this->conn->insert_id;
            }
            $ins->close();

            $deleteItems = $this->conn->prepare('DELETE FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ?');
            $deleteItems->bind_param('ii', $id, $this->institutionId);
            if (!$deleteItems->execute()) {
                $error = $deleteItems->error;
                $deleteItems->close();
                throw new RuntimeException('Unable to replace original invoice line items. ' . $error);
            }
            $deleteItems->close();
            $insertItem = $this->conn->prepare('INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_plan_item_id, fee_head_id, fee_assignment_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)');
            if (!$insertItem) throw new RuntimeException('Unable to prepare installment line items.');
            foreach ($invoiceIds as $partIndex => $invoiceId) {
                foreach ($partItems[$partIndex] as $partItem) {
                    $planItemId = !empty($partItem['fee_plan_item_id']) ? (int)$partItem['fee_plan_item_id'] : null;
                    $headId = !empty($partItem['fee_head_id']) ? (int)$partItem['fee_head_id'] : null;
                    $partAssignmentId = !empty($partItem['fee_assignment_id']) ? (int)$partItem['fee_assignment_id'] : null;
                    $headCode = $partItem['fee_head_code'] ?: null;
                    $sortOrder = (int)$partItem['sort_order'];
                    $insertItem->bind_param('iiiiisssddi', $this->institutionId, $invoiceId, $planItemId, $headId, $partAssignmentId, $headCode, $partItem['fee_head_title'], $partItem['category_type'], $partItem['amount'], $partItem['discount_amount'], $sortOrder);
                    if (!$insertItem->execute() || $insertItem->affected_rows !== 1) {
                        throw new RuntimeException('Unable to create an installment line item. ' . $insertItem->error);
                    }
                }
            }
            $insertItem->close();

            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_SPLIT", "Split invoice #$id into $parts installments.")) {
                throw new RuntimeException('Invoice split audit evidence could not be recorded.');
            }
            if (!$hasActiveTransaction && !$this->conn->commit()) throw new RuntimeException('Unable to commit the invoice split.');
            return ['status' => 'success', 'message' => "Invoice split into $parts installments successfully.", 'invoice_ids' => $invoiceIds];
        } catch (DomainException $e) {
            if (!$hasActiveTransaction) {
                $this->conn->rollback();
            }
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            if (!$hasActiveTransaction) {
                $this->conn->rollback();
            }
            error_log('Invoice split failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to split the invoice. No financial records were changed.'];
        }
    }

    /** Correct an invoice issue date while preserving the original issue time and audit history. */
    public function adjustIssueDate(int $invoiceId, string $newDate, string $reason, int $actorUserId, string $actorEmail): array {
        if ($invoiceId <= 0) return ['status' => 'error', 'message' => 'Invalid invoice ID.'];
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a correction reason between 5 and 500 characters.'];
        }
        $newDate = trim($newDate);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $newDate, $this->instTz);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$parsed || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $parsed->format('Y-m-d') !== $newDate) {
            return ['status' => 'error', 'message' => 'Issue date must be a valid calendar date.'];
        }
        if ($parsed > new DateTimeImmutable('today', $this->instTz)) {
            return ['status' => 'error', 'message' => 'Issue date cannot be in the future.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT i.title, i.due_date, i.issued_at, i.created_at, s.name AS student_name,
                    (SELECT MIN(p.payment_date) FROM fee_payments p WHERE p.invoice_id=i.id AND p.institution_id=i.institution_id AND p.status='captured') AS first_received_date
                FROM fee_invoices i
                JOIN students s ON s.id=i.student_id AND s.institution_id=i.institution_id
                WHERE i.id=? AND i.institution_id=? FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Unable to prepare the invoice issue-date correction.');
            $stmt->bind_param('ii', $invoiceId, $this->institutionId);
            $stmt->execute();
            $invoice = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$invoice) throw new DomainException('Invoice not found or access denied.');

            $oldIssuedAt = (string)($invoice['issued_at'] ?: $invoice['created_at']);
            $oldDate = substr($oldIssuedAt, 0, 10);
            if ($oldDate === $newDate) throw new DomainException('The selected issue date is already recorded.');
            if (!empty($invoice['due_date']) && $newDate > (string)$invoice['due_date']) {
                throw new DomainException('Issue date cannot be later than the invoice due date.');
            }
            if (!empty($invoice['first_received_date']) && $newDate > (string)$invoice['first_received_date']) {
                throw new DomainException('Issue date cannot be later than the first received date.');
            }

            $time = preg_match('/\s(\d{2}:\d{2}:\d{2})$/', $oldIssuedAt, $match) ? $match[1] : '00:00:00';
            $newIssuedAt = $newDate . ' ' . $time;
            $update = $this->conn->prepare('UPDATE fee_invoices SET issued_at=?, updated_at=CURRENT_TIMESTAMP WHERE id=? AND institution_id=?');
            if (!$update) throw new RuntimeException('Unable to prepare the invoice issue-date update.');
            $update->bind_param('sii', $newIssuedAt, $invoiceId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                $update->close();
                throw new RuntimeException('Unable to update the invoice issue date.');
            }
            $update->close();

            $details = "Corrected issue date for invoice #{$invoiceId} ({$invoice['student_name']} - {$invoice['title']}): {$oldDate} -> {$newDate}. Actor user ID: {$actorUserId}. Reason: {$reason}";
            if (!logAdminAction($this->conn, $this->institutionId, $actorEmail, 'FEE_INVOICE_ISSUE_DATE_CORRECTED', $details)) {
                throw new RuntimeException('Invoice issue-date correction audit evidence could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the invoice issue-date correction.');
            return ['status' => 'success', 'message' => 'Invoice issue date corrected successfully.'];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Invoice issue date correction failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to correct the invoice issue date.'];
        }
    }

    /**
     * Reissue one untouched fee voucher while preserving the financial invoice and its history.
     */
    public function reissueInvoiceVoucher(int $invoiceId, string $newDueDate, string $reason, int $actorUserId, string $actorEmail): array {
        $reason = trim($reason);
        $actorEmail = trim($actorEmail);
        if ($invoiceId <= 0 || !$this->isValidNewDueDate($newDueDate)) {
            return ['status' => 'error', 'message' => 'Select a valid invoice and a due date of today or later.'];
        }
        if (strlen($reason) < 5 || strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a clear reissue reason (5-500 characters).'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT i.*, s.roll_no,
                       EXISTS (SELECT 1 FROM fee_payments fp WHERE fp.institution_id = i.institution_id AND fp.invoice_id = i.id) AS has_payment_history
                FROM fee_invoices i
                JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
                WHERE i.id = ? AND i.institution_id = ? FOR UPDATE");
            $stmt->bind_param('ii', $invoiceId, $this->institutionId);
            $stmt->execute();
            $invoice = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$invoice) throw new DomainException('Invoice not found or access denied.');

            InvoiceStatusPolicy::assertAllowed((string)$invoice['status'], 'reschedule');
            if ((float)$invoice['paid_amount'] > 0.009 || !empty($invoice['has_payment_history'])) {
                throw new DomainException('A voucher with payment history cannot be reissued.');
            }
            if (!empty($invoice['late_fee_applied'])) {
                throw new DomainException('Remove or settle the late-fee adjustment before reissuing this voucher.');
            }
            $oldDueDate = (string)$invoice['due_date'];
            if ($newDueDate <= $oldDueDate) {
                throw new DomainException('The replacement due date must be later than the current due date.');
            }

            $sequence = $this->getNextChallanSequenceNo(isset($invoice['session_id']) ? (int)$invoice['session_id'] : null);
            $newConsumerNumber = $this->nextConsumerNumber(
                (int)$invoice['student_id'],
                (string)$invoice['roll_no'],
                isset($invoice['session_id']) ? (int)$invoice['session_id'] : null,
                $sequence
            );
            $newToken = bin2hex(random_bytes(24));
            $oldConsumerNumber = (string)($invoice['consumer_number'] ?? '');
            $oldToken = (string)($invoice['token'] ?? '');
            $actorId = $actorUserId > 0 ? $actorUserId : null;

            $history = $this->conn->prepare("INSERT INTO fee_voucher_reissues
                (institution_id, invoice_id, student_id, old_consumer_number, new_consumer_number, old_token, new_token, old_due_date, new_due_date, reason, reissued_by_user_id, reissued_by_email)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $history->bind_param('iiisssssssis', $this->institutionId, $invoiceId, $invoice['student_id'], $oldConsumerNumber, $newConsumerNumber, $oldToken, $newToken, $oldDueDate, $newDueDate, $reason, $actorId, $actorEmail);
            if (!$history->execute() || $history->affected_rows !== 1) {
                $error = $history->error;
                $history->close();
                throw new RuntimeException('Unable to preserve the previous voucher identity. ' . $error);
            }
            $reissueId = (int)$history->insert_id;
            $history->close();

            $update = $this->conn->prepare("UPDATE fee_invoices
                SET due_date = ?, status = 'unpaid', consumer_number = ?, challan_sequence_no = ?, token = ?, issued_at = NOW(), issued_by = ?, email_sent = 0
                WHERE id = ? AND institution_id = ?");
            $update->bind_param('ssisiii', $newDueDate, $newConsumerNumber, $sequence, $newToken, $actorId, $invoiceId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                $error = $update->error;
                $update->close();
                throw new RuntimeException('Unable to activate the replacement voucher. ' . $error);
            }
            $update->close();

            $audited = (new AuditEventService($this->conn))->record([
                'institution_id' => $this->institutionId,
                'actor_user_id' => $actorId,
                'actor_email' => $actorEmail,
                'action_code' => 'FEE_VOUCHER_REISSUED',
                'module' => 'fee',
                'target_type' => 'invoice',
                'target_id' => (string)$invoiceId,
                'outcome' => 'success',
                'severity' => 'notice',
                'retention_class' => 'critical',
                'summary' => 'Reissued fee voucher with a later due date',
                'metadata' => [
                    'old_consumer_number' => $oldConsumerNumber,
                    'new_consumer_number' => $newConsumerNumber,
                    'old_due_date' => $oldDueDate,
                    'new_due_date' => $newDueDate,
                    'reason' => $reason,
                ],
                'idempotency_key' => 'fee_voucher_reissue:' . $reissueId,
                'source_table' => 'fee_voucher_reissues',
                'source_id' => $reissueId,
            ]);
            if (!$audited) throw new RuntimeException('Unable to record the voucher reissue audit event.');
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the voucher reissue.');

            return [
                'status' => 'success',
                'message' => "Voucher {$newConsumerNumber} issued with due date {$newDueDate}. The previous voucher is now invalid.",
                'invoice_id' => $invoiceId,
                'consumer_number' => $newConsumerNumber,
                'token' => $newToken,
                'due_date' => $newDueDate,
            ];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Voucher reissue failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to reissue the voucher. No financial records were changed.'];
        }
    }

    public function bulkReissueInvoiceVouchers(array $ids, string $newDueDate, string $reason, int $actorUserId, string $actorEmail): array {
        $invoiceIds = array_values(array_unique(array_map('intval', $ids)));
        $reason = trim($reason);
        if (!$invoiceIds || count($invoiceIds) !== count($ids) || min($invoiceIds) <= 0) {
            return ['status' => 'error', 'message' => 'Select valid invoices to reissue.'];
        }
        if (count($invoiceIds) > self::BULK_ACTION_LIMIT) {
            return ['status' => 'error', 'message' => 'Select no more than ' . self::BULK_ACTION_LIMIT . ' invoices at a time.'];
        }
        if (!$this->isValidNewDueDate($newDueDate)) {
            return ['status' => 'error', 'message' => 'Select a replacement due date of today or later.'];
        }
        if (strlen($reason) < 5 || strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a clear reissue reason (5-500 characters).'];
        }

        $this->conn->begin_transaction();
        try {
            $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
            $types = str_repeat('i', count($invoiceIds)) . 'i';
            $params = array_merge($invoiceIds, [$this->institutionId]);
            $stmt = $this->conn->prepare("SELECT i.*, s.roll_no,
                       EXISTS (SELECT 1 FROM fee_payments fp WHERE fp.institution_id = i.institution_id AND fp.invoice_id = i.id) AS has_payment_history
                FROM fee_invoices i
                JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
                WHERE i.id IN ($placeholders) AND i.institution_id = ?
                ORDER BY i.id FOR UPDATE");
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            if (count($invoices) !== count($invoiceIds)) {
                throw new DomainException('One or more selected invoices are missing or outside your institution.');
            }
            foreach ($invoices as $invoice) {
                InvoiceStatusPolicy::assertAllowed((string)$invoice['status'], 'reschedule');
                if ((float)$invoice['paid_amount'] > 0.009 || !empty($invoice['has_payment_history'])) {
                    throw new DomainException('Invoice #' . (int)$invoice['id'] . ' has payment history and cannot be reissued.');
                }
                if (!empty($invoice['late_fee_applied'])) {
                    throw new DomainException('Invoice #' . (int)$invoice['id'] . ' has a late-fee adjustment and cannot be reissued.');
                }
                if ($newDueDate <= (string)$invoice['due_date']) {
                    throw new DomainException('The replacement due date must be later than every selected invoice due date.');
                }
            }

            $history = $this->conn->prepare("INSERT INTO fee_voucher_reissues
                (institution_id, invoice_id, student_id, old_consumer_number, new_consumer_number, old_token, new_token, old_due_date, new_due_date, reason, reissued_by_user_id, reissued_by_email)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $update = $this->conn->prepare("UPDATE fee_invoices
                SET due_date = ?, status = 'unpaid', consumer_number = ?, challan_sequence_no = ?, token = ?, issued_at = NOW(), issued_by = ?, email_sent = 0
                WHERE id = ? AND institution_id = ?");
            $actorId = $actorUserId > 0 ? $actorUserId : null;
            $auditService = new AuditEventService($this->conn);
            $tokens = [];
            foreach ($invoices as $invoice) {
                $invoiceId = (int)$invoice['id'];
                $studentId = (int)$invoice['student_id'];
                $sequence = $this->getNextChallanSequenceNo(isset($invoice['session_id']) ? (int)$invoice['session_id'] : null);
                $newConsumerNumber = $this->nextConsumerNumber($studentId, (string)$invoice['roll_no'], isset($invoice['session_id']) ? (int)$invoice['session_id'] : null, $sequence);
                $newToken = bin2hex(random_bytes(24));
                $oldConsumerNumber = (string)($invoice['consumer_number'] ?? '');
                $oldToken = (string)($invoice['token'] ?? '');
                $oldDueDate = (string)$invoice['due_date'];

                $history->bind_param('iiisssssssis', $this->institutionId, $invoiceId, $studentId, $oldConsumerNumber, $newConsumerNumber, $oldToken, $newToken, $oldDueDate, $newDueDate, $reason, $actorId, $actorEmail);
                if (!$history->execute() || $history->affected_rows !== 1) throw new RuntimeException('Unable to preserve a previous voucher identity. ' . $history->error);
                $reissueId = (int)$history->insert_id;

                $update->bind_param('ssisiii', $newDueDate, $newConsumerNumber, $sequence, $newToken, $actorId, $invoiceId, $this->institutionId);
                if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('Unable to activate a replacement voucher. ' . $update->error);

                if (!$auditService->record([
                    'institution_id' => $this->institutionId,
                    'actor_user_id' => $actorId,
                    'actor_email' => $actorEmail,
                    'action_code' => 'FEE_VOUCHER_REISSUED',
                    'module' => 'fee',
                    'target_type' => 'invoice',
                    'target_id' => (string)$invoiceId,
                    'outcome' => 'success',
                    'severity' => 'notice',
                    'retention_class' => 'critical',
                    'summary' => 'Reissued fee voucher in a bulk extension',
                    'metadata' => ['old_consumer_number' => $oldConsumerNumber, 'new_consumer_number' => $newConsumerNumber, 'old_due_date' => $oldDueDate, 'new_due_date' => $newDueDate, 'reason' => $reason],
                    'idempotency_key' => 'fee_voucher_reissue:' . $reissueId,
                    'source_table' => 'fee_voucher_reissues',
                    'source_id' => $reissueId,
                ])) throw new RuntimeException('Unable to record a voucher reissue audit event.');
                $tokens[] = $newToken;
            }
            $history->close();
            $update->close();
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the bulk voucher reissue.');
            logAdminAction($this->conn, $this->institutionId, $actorEmail, 'FEE_VOUCHER_REISSUED', 'Bulk-reissued ' . count($invoiceIds) . " vouchers through {$newDueDate}. Reason: {$reason}");
            return ['status' => 'success', 'message' => count($invoiceIds) . ' replacement vouchers issued successfully.', 'count' => count($invoiceIds), 'tokens' => $tokens];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Bulk voucher reissue failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Bulk voucher reissue failed. No financial records were changed.'];
        }
    }

    /**
     * Move due dates for existing, untouched package invoices without regenerating them.
     */
    public function reschedulePackageInvoices(int $studentId, array $invoiceIds, array $dueDates, string $reason, string $userEmail): array {
        $invoiceIds = array_values(array_map('intval', $invoiceIds));
        $dueDates = array_values(array_map(static fn($date): string => trim((string)$date), $dueDates));
        $reason = trim($reason);

        if ($studentId <= 0 || !$invoiceIds || count($invoiceIds) !== count($dueDates) || count($invoiceIds) > 50) {
            return ['status' => 'error', 'message' => 'Select a valid package schedule to reschedule.'];
        }
        if (count(array_unique($invoiceIds)) !== count($invoiceIds) || in_array(0, $invoiceIds, true)) {
            return ['status' => 'error', 'message' => 'The package schedule contains invalid or duplicate invoices.'];
        }
        if (strlen($reason) < 5 || strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a clear rescheduling reason (5-500 characters).'];
        }

        $previousDueDate = null;
        foreach ($dueDates as $date) {
            if (!$this->isValidNewDueDate($date)) {
                return ['status' => 'error', 'message' => 'Every new due date must be today or a future date.'];
            }
            if ($previousDueDate !== null && $date <= $previousDueDate) {
                return ['status' => 'error', 'message' => 'Package due dates must be unique and in ascending order.'];
            }
            $previousDueDate = $date;
        }

        $this->conn->begin_transaction();
        try {
            $studentStmt = $this->conn->prepare('SELECT id, name, roll_no FROM students WHERE id = ? AND institution_id = ? FOR UPDATE');
            $studentStmt->bind_param('ii', $studentId, $this->institutionId);
            $studentStmt->execute();
            $student = $studentStmt->get_result()->fetch_assoc();
            $studentStmt->close();
            if (!$student) throw new DomainException('Student not found.');

            $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
            $sql = "SELECT i.*,
                           EXISTS (
                               SELECT 1 FROM student_fee_plan_assignments sfpa
                               WHERE sfpa.institution_id = i.institution_id
                                 AND sfpa.student_id = i.student_id
                                 AND sfpa.fee_plan_id = i.fee_plan_id
                                  AND (
                                      (i.fee_assignment_id IS NOT NULL AND sfpa.id = i.fee_assignment_id)
                                      OR (
                                          i.fee_assignment_id IS NULL
                                          AND (
                                              COALESCE(i.installment_group_id, 0) > 0
                                              OR EXISTS (
                                                  SELECT 1 FROM fee_invoice_items linked_item
                                                  WHERE linked_item.institution_id = i.institution_id
                                                    AND linked_item.invoice_id = i.id
                                                    AND linked_item.fee_assignment_id = sfpa.id
                                              )
                                          )
                                      )
                                  )
                                 AND sfpa.status = 'active'
                                 AND (sfpa.session_id IS NULL OR sfpa.session_id = i.session_id)
                           ) AS has_active_plan_assignment,
                           EXISTS (
                               SELECT 1 FROM fee_payments fp
                               WHERE fp.institution_id = i.institution_id AND fp.invoice_id = i.id
                           ) AS has_payment_history
                    FROM fee_invoices i
                    WHERE i.institution_id = ? AND i.student_id = ? AND i.id IN ($placeholders)
                    FOR UPDATE";
            $stmt = $this->conn->prepare($sql);
            $params = array_merge([$this->institutionId, $studentId], $invoiceIds);
            $types = str_repeat('i', count($params));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            if (count($rows) !== count($invoiceIds)) throw new DomainException('One or more invoices do not belong to this student.');

            $rowsById = [];
            foreach ($rows as $row) $rowsById[(int)$row['id']] = $row;
            $changes = [];
            $update = $this->conn->prepare("UPDATE fee_invoices SET due_date = ?, status = 'unpaid' WHERE id = ? AND institution_id = ?");
            foreach ($invoiceIds as $index => $invoiceId) {
                $invoice = $rowsById[$invoiceId] ?? null;
                if (!$invoice || empty($invoice['fee_plan_id']) || empty($invoice['has_active_plan_assignment'])) {
                    throw new DomainException("Invoice #$invoiceId is not linked to the student's active fee package.");
                }
                InvoiceStatusPolicy::assertAllowed((string)($invoice['status'] ?? ''), 'reschedule');
                if ((float)$invoice['paid_amount'] > 0 || !empty($invoice['has_payment_history'])) {
                    throw new DomainException("Invoice #$invoiceId is locked because it has payment history.");
                }
                if (!empty($invoice['late_fee_applied'])) {
                    throw new DomainException("Invoice #$invoiceId is locked because a late fee has been applied.");
                }

                $newDate = $dueDates[$index];
                $oldDate = (string)$invoice['due_date'];
                if ($newDate !== $oldDate) {
                    $update->bind_param('sii', $newDate, $invoiceId, $this->institutionId);
                    if (!$update->execute() || $update->affected_rows !== 1) throw new Exception("Invoice #$invoiceId could not be rescheduled.");
                    $changes[] = ['invoice_id' => $invoiceId, 'from' => $oldDate, 'to' => $newDate];
                }
            }
            $update->close();

            if (!$changes) throw new DomainException('No due dates were changed.');
            $auditDetail = json_encode([
                'student_id' => $studentId,
                'roll_no' => $student['roll_no'] ?? '',
                'reason' => $reason,
                'changes' => $changes,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'PACKAGE_INVOICE_DUE_DATES_RESCHEDULED', $auditDetail ?: $reason)) {
                throw new RuntimeException('Invoice rescheduling audit evidence could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit invoice rescheduling.');

            return [
                'status' => 'success',
                'message' => count($changes) . ' package invoice due date' . (count($changes) === 1 ? '' : 's') . ' updated.',
                'updated_count' => count($changes),
            ];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Package invoice rescheduling failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to reschedule the package invoices. No financial records were changed.'];
        }
    }

    public function scanLateFees(): array {
        try {
            $this->syncOverdueStatuses();
            $s_stmt = $this->conn->prepare("SELECT late_fee_enabled, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
            $s_stmt->bind_param("i", $this->institutionId);
            $s_stmt->execute();
            $settings = $s_stmt->get_result()->fetch_assoc();
            $s_stmt->close();

            if (empty($settings['late_fee_enabled']) || (float)($settings['late_fee_value'] ?? 0) <= 0) {
                return ['status' => 'success', 'count' => 0, 'pending_vol' => 0.0, 'message' => 'Late fee penalties are disabled in Finance Settings.'];
            }

            $grace_days = intval($settings['late_fee_grace_days'] ?? 0);
            $curr_date = (new DateTime('now', $this->instTz))->format('Y-m-d');

            $q = "SELECT COUNT(*) as count, SUM(total_amount - paid_amount) as pending_vol
                  FROM fee_invoices
                  WHERE institution_id = ?
                  AND (session_id = ? OR ? IS NULL)
                  AND status IN ('unpaid','partial','overdue')
                  AND paid_amount < total_amount
                  AND late_fee_applied = 0
                  AND DATE_ADD(due_date, INTERVAL ? DAY) < ?";

            $stmt = $this->conn->prepare($q);
            $stmt->bind_param("iiiis", $this->institutionId, $this->activeSessionId, $this->activeSessionId, $grace_days, $curr_date);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            return ['status' => 'success', 'count' => intval($res['count'] ?? 0), 'pending_vol' => floatval($res['pending_vol'] ?? 0)];
        } catch (Throwable $e) {
            error_log('Late fee scan failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to scan late fees. Please try again or contact an administrator.'];
        }
    }

    public function applyLateFees(int $userId, string $userEmail, ?array $smsSettings): array {
        $this->conn->begin_transaction();
        try {
            $s_stmt = $this->conn->prepare("SELECT late_fee_enabled, late_fee_type, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ? FOR UPDATE");
            $s_stmt->bind_param("i", $this->institutionId);
            $s_stmt->execute();
            $settings = $s_stmt->get_result()->fetch_assoc();
            $s_stmt->close();

            $grace_days = intval($settings['late_fee_grace_days'] ?? 0);
            $fee_type = $settings['late_fee_type'] ?? 'fixed';
            $fee_val = floatval($settings['late_fee_value'] ?? 0);
            $curr_date = (new DateTime('now', $this->instTz))->format('Y-m-d');

            if (empty($settings['late_fee_enabled'])) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Late fee penalties are disabled in Finance Settings.'];
            }

            if ($fee_val <= 0) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Late fee penalty rate is set to 0 in Finance Settings.'];
            }

            $eligible = $this->conn->prepare("SELECT id, total_amount, paid_amount
                FROM fee_invoices
                WHERE institution_id = ?
                  AND (session_id = ? OR ? IS NULL)
                  AND status NOT IN ('paid','cancelled','exempted')
                  AND paid_amount < total_amount
                  AND late_fee_applied = 0
                  AND DATE_ADD(due_date, INTERVAL ? DAY) < ?
                FOR UPDATE");
            $eligible->bind_param("iiiis", $this->institutionId, $this->activeSessionId, $this->activeSessionId, $grace_days, $curr_date);
            $eligible->execute();
            $eligibleRows = $eligible->get_result()->fetch_all(MYSQLI_ASSOC);
            $eligible->close();

            $updateInvoice = $this->conn->prepare("UPDATE fee_invoices
                SET late_fee_amount = ?, total_amount = total_amount + ?, late_fee_applied = 1, status = 'overdue'
                WHERE id = ? AND institution_id = ? AND late_fee_applied = 0");
            $lateHeadStmt = $this->conn->prepare("SELECT id FROM fee_heads WHERE institution_id = ? AND head_code = 'LATE_FEE' AND is_active = 1 LIMIT 1");
            $lateHeadId = null;
            if ($lateHeadStmt) {
                $lateHeadStmt->bind_param('i', $this->institutionId);
                $lateHeadStmt->execute();
                $lateHeadId = ($lateHeadStmt->get_result()->fetch_assoc()['id'] ?? null);
                $lateHeadId = $lateHeadId !== null ? (int)$lateHeadId : null;
                $lateHeadStmt->close();
            }
            $insertItem = $this->conn->prepare("INSERT INTO fee_invoice_items
                (institution_id, invoice_id, fee_head_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order)
                VALUES (?, ?, ?, 'LATE_FEE', 'Late Fee', 'other_auxiliary', ?, 0, 0, 999)");
            $applied_count = 0;
            foreach ($eligibleRows as $invoice) {
                $lateFee = $fee_type === 'percentage'
                    ? round(max(0.0, (float)$invoice['total_amount'] - (float)$invoice['paid_amount']) * ($fee_val / 100), 2)
                    : round($fee_val, 2);
                if ($lateFee <= 0) continue;

                $invoiceId = (int)$invoice['id'];
                $updateInvoice->bind_param('ddii', $lateFee, $lateFee, $invoiceId, $this->institutionId);
                if (!$updateInvoice->execute() || $updateInvoice->affected_rows !== 1) {
                    throw new RuntimeException('Unable to update late fee invoice #' . $invoiceId . '.');
                }
                $insertItem->bind_param('iiid', $this->institutionId, $invoiceId, $lateHeadId, $lateFee);
                if (!$insertItem->execute() || $insertItem->affected_rows !== 1) {
                    throw new RuntimeException('Unable to create the late fee line item for invoice #' . $invoiceId . '.');
                }
                $applied_count++;
            }
            $updateInvoice->close();
            $insertItem->close();

            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, "LATE_FEES_PROCESSED", "Processed automatic late fees on $applied_count overdue invoices.")) {
                throw new RuntimeException('Late-fee audit evidence could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit late fee penalties.');
            return ['status' => 'success', 'message' => "Successfully applied late fee penalties to $applied_count overdue invoices."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Late fee application failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to apply late fees. No financial records were changed.'];
        }
    }

    public function exportInvoicesCsv(array $filters, ?callable $onPrepared = null): void {
        $limit = max(1, min(50000, isset($filters['limit']) ? intval($filters['limit']) : 50000));
        $rows = $this->getInvoicesForExport($filters, $limit + 1);
        if (count($rows) > $limit) {
            throw new RuntimeException("The filtered export exceeds {$limit} rows. Narrow the filters before exporting.");
        }
        if ($onPrepared !== null) {
            $onPrepared(count($rows));
        }

        while (ob_get_level()) ob_end_clean();

        header('Content-Type: text/csv; charset=UTF-8');
        $exportDate = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
        header('Content-Disposition: attachment; filename="invoices_export_' . $exportDate . '.csv"');
        header('Cache-Control: no-store, no-cache');
        header('Pragma: no-cache');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['ID', 'Reference', 'Session', 'Record Category', 'Student Name', 'Class', 'Technology/Program', 'Gross Amount', 'Discount', 'Net Amount', 'Paid Amount', 'Balance', 'Account Status', 'Invoice Status', 'Due Date', 'Created At']);

        $sanitize = function($val) {
            $str = (string)$val;
            if (preg_match('/^[=\+\-\@\t\r]/', $str)) {
                $str = "'" . $str;
            }
            return $str;
        };

        foreach ($rows as $r) {
            fputcsv($output, [
                $r['id'],
                $sanitize($r['consumer_number'] ?? 'N/A'),
                $sanitize($r['session_name'] ?? 'N/A'),
                $sanitize($r['title']),
                $sanitize($r['student_name']),
                $sanitize($r['class_name']),
                $sanitize($r['prog_name']),
                number_format((float)$r['total_amount'] + (float)($r['discount_amount'] ?? 0), 2, '.', ''),
                number_format((float)($r['discount_amount'] ?? 0), 2, '.', ''),
                number_format((float)$r['total_amount'], 2, '.', ''),
                number_format((float)$r['paid_amount'], 2, '.', ''),
                number_format((float)$r['balance_amount'], 2, '.', ''),
                strtoupper((string)($r['account_status'] ?? $r['status'])),
                strtoupper((string)$r['status']),
                $r['due_date'],
                $r['created_at']
            ]);
        }
        fclose($output);
        exit;
    }

    /**
     * Fetch filtered Invoices list for export / preview
     */
    public function getInvoicesForExport(array $filters, int $limit = 2000): array {
        $q_inv = substr(trim($filters['q_inv'] ?? ''), 0, 100);
        $filter_dt = $filters['filter_dt'] ?? '';
        $dt_parts = explode('_', $filter_dt);
        $f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
        $f_sess = $filters['f_sess'] ?? 'all';
        $f_status = $filters['f_status'] ?? 'all';
        if (!in_array($f_status, ['all', '', 'paid', 'unpaid', 'partial', 'overdue', 'cancelled', 'exempted', 'installments'], true)) {
            return [];
        }
        $f_type = (string)($filters['f_type'] ?? 'all');
        if (!in_array($f_type, ['all', 'student_invoices', 'admission_forms', 'shift_transfer', 'technology_transfer', 'transfer'], true)
            && !preg_match('/^readmission:\d+$/', $f_type)) {
            $f_type = 'all';
        }

        $limit = max(1, min(50001, $limit));
        $invoices = [];
        $feeHeadFilter = trim((string)($filters['fee_head_id'] ?? ''));
        $admissionTuitionFilter = $feeHeadFilter === 'admission_tuition';
        if ($feeHeadFilter !== '' && !$admissionTuitionFilter && !ctype_digit($feeHeadFilter)) return [];
        $feeHeadId = $admissionTuitionFilter ? 0 : max(0, (int)$feeHeadFilter);
        $feeHeadCode = '';
        if ($feeHeadId > 0) {
            $headStmt = $this->conn->prepare('SELECT head_code FROM fee_heads WHERE id = ? AND institution_id = ? AND is_active = 1');
            if (!$headStmt) return [];
            $headStmt->bind_param('ii', $feeHeadId, $this->institutionId);
            $headStmt->execute();
            $feeHeadCode = (string)($headStmt->get_result()->fetch_assoc()['head_code'] ?? '');
            $headStmt->close();
            if ($feeHeadCode === '') return [];
        }
        if ($f_type !== 'admission_forms') {
            $overviewFilters = $filters;
            $overviewFilters['_export'] = true;
            $overview = $this->getInvoicesOverview($overviewFilters, 1, $limit);
            foreach ($overview['invoices'] as $group) {
                foreach (($group['invoice_children'] ?? []) as $invoice) {
                    $invoice['session_name'] = $invoice['student_session_name'] ?? 'N/A';
                    $invoice['prog_name'] = $invoice['tech_name'] ?? $invoice['dept_name'] ?? 'N/A';
                    $invoice['account_status'] = $group['status'] ?? $invoice['status'];
                    $invoice['contract_gross_amount'] = $group['contract_gross_amount'] ?? $invoice['total_amount'];
                    $invoice['contract_discount_amount'] = $group['contract_discount_amount'] ?? $invoice['discount_amount'] ?? 0;
                    $invoice['concession_policy'] = $group['concession_policy'] ?? $invoice['discount_reason'] ?? '';
                    $invoice['concession_rate'] = $group['concession_rate'] ?? '';
                    $invoices[] = $invoice;
                    if (count($invoices) >= $limit) break 2;
                }
            }
        }

        $includeFormVouchersForHead = (!$admissionTuitionFilter && $feeHeadId === 0) || $feeHeadCode === 'PROSPECTUS_FORM';
        if ($includeFormVouchersForHead
            && !in_array($f_type, ['shift_transfer', 'technology_transfer', 'transfer', 'student_invoices'], true)
            && !str_starts_with($f_type, 'readmission:')
            && in_array($f_status, ['all', '', 'paid', 'unpaid', 'cancelled'], true)) {
            $voucherWhere = ["v.institution_id = ?"];
            $voucherParams = [$this->institutionId];
            $voucherTypes = "i";

            $exactFormVoucher = preg_match('/^V-[0-9]{1,12}$/i', $q_inv) === 1;
            if (!$exactFormVoucher && !empty($f_sess) && $f_sess !== 'all') {
                $voucherWhere[] = "v.session_id = ?";
                $voucherParams[] = intval($f_sess);
                $voucherTypes .= "i";
            }

            if ($q_inv !== '') {
                $q_inv_escaped = str_replace(['%', '_'], ['\\%', '\\_'], $q_inv);
                $search_val = "%" . $q_inv_escaped . "%";
                $voucherWhere[] = "(v.voucher_no LIKE ? OR v.candidate_name LIKE ? OR v.father_name LIKE ? OR v.phone LIKE ?)";
                array_push($voucherParams, $search_val, $search_val, $search_val, $search_val);
                $voucherTypes .= "ssss";
            }

            if ($f_tech) {
                $voucherWhere[] = "v.technology_id = ?";
                $voucherParams[] = $f_tech;
                $voucherTypes .= "i";
            } elseif ($f_dept) {
                $voucherWhere[] = "td.id = ?";
                $voucherParams[] = $f_dept;
                $voucherTypes .= "i";
            }

            if (in_array($f_status, ['paid', 'unpaid', 'cancelled'], true)) {
                $voucherWhere[] = "v.status = ?";
                $voucherParams[] = $f_status;
                $voucherTypes .= "s";
            }

            $voucherParams[] = $limit;
            $voucherTypes .= "i";
            $voucherSql = "SELECT CONCAT('F-', v.id) AS id, v.voucher_no AS consumer_number,
                                  COALESCE(NULLIF(sess.name, ''), sess.session_name, 'N/A') AS session_name,
                                  'Admission Form Fee' AS title, v.candidate_name AS student_name,
                                  'Admission Candidate' AS class_name,
                                  COALESCE(t.name, td.name, 'N/A') AS prog_name,
                                  v.amount AS total_amount, v.paid_amount, v.status, v.due_date, v.created_at
                           FROM admission_form_vouchers v
                           LEFT JOIN academic_sessions sess ON sess.id = v.session_id AND sess.institution_id = v.institution_id
                           LEFT JOIN technologies t ON t.id = v.technology_id
                           LEFT JOIN departments td ON td.id = t.dept_id AND td.institution_id = v.institution_id
                           WHERE " . implode(" AND ", $voucherWhere) . "
                           ORDER BY v.id DESC LIMIT ?";
            $voucherStmt = $this->conn->prepare($voucherSql);
            if ($voucherStmt) {
                $voucherStmt->bind_param($voucherTypes, ...$voucherParams);
                $voucherStmt->execute();
                $voucherRows = $voucherStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $voucherStmt->close();
                if (!empty($voucherRows)) {
                    $invoices = array_merge($invoices, $voucherRows);
                    usort($invoices, fn($a, $b) => strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? '')));
                    $invoices = array_slice($invoices, 0, $limit);
                }
            }
        }

        foreach ($invoices as &$invoice) {
            $invoice['balance_amount'] = ($invoice['status'] ?? '') === 'cancelled'
                ? 0.0
                : round(max(0, (float)($invoice['total_amount'] ?? 0) - (float)($invoice['paid_amount'] ?? 0)), 2);
            $invoice['account_status'] = $invoice['account_status'] ?? $invoice['status'] ?? 'unpaid';
        }
        unset($invoice);

        return $invoices;
    }

    /**
     * Retrieve student portal fee invoices with class name and deduplication
     */
    public static function getStudentAccountSummary(
        mysqli $conn,
        int $studentId,
        int $institutionId,
        ?int $sessionId = null
    ): array {
        $sessionId = $sessionId !== null && $sessionId > 0 ? $sessionId : null;
        $sessionSql = $sessionId !== null ? ' AND session_id = ?' : '';

        $contractSql = "SELECT SUM(contract_net_amount) AS total_amount, MIN(next_due_date) AS next_due_date
            FROM student_fee_plan_assignments
            WHERE institution_id = ? AND student_id = ? AND status = 'active'
              AND contract_net_amount IS NOT NULL{$sessionSql}";
        $contractStmt = $conn->prepare($contractSql);
        if (!$contractStmt) {
            throw new RuntimeException('Unable to load the student fee contract summary.');
        }
        if ($sessionId !== null) {
            $contractStmt->bind_param('iii', $institutionId, $studentId, $sessionId);
        } else {
            $contractStmt->bind_param('ii', $institutionId, $studentId);
        }
        $contractStmt->execute();
        $contract = $contractStmt->get_result()->fetch_assoc() ?: [];
        $contractStmt->close();

        $legacyPattern = self::LEGACY_PACKAGE_TITLE_PATTERN;
        $packagePaidSql = "SELECT COALESCE(SUM(i.paid_amount), 0) AS paid_amount
            FROM fee_invoices i
            WHERE i.institution_id = ? AND i.student_id = ?
              AND i.status NOT IN ('cancelled','exempted'){$sessionSql}
              AND (
                  i.fee_assignment_id IS NOT NULL
                  OR COALESCE(i.installment_group_id, 0) > 0
                  OR TRIM(i.title) REGEXP '{$legacyPattern}'
                  OR EXISTS (
                      SELECT 1 FROM fee_invoice_items linked_item
                      WHERE linked_item.institution_id = i.institution_id
                        AND linked_item.invoice_id = i.id
                        AND linked_item.fee_assignment_id IS NOT NULL
                  )
              )";
        $packagePaidStmt = $conn->prepare($packagePaidSql);
        if (!$packagePaidStmt) {
            throw new RuntimeException('Unable to load student package payments.');
        }
        if ($sessionId !== null) {
            $packagePaidStmt->bind_param('iii', $institutionId, $studentId, $sessionId);
        } else {
            $packagePaidStmt->bind_param('ii', $institutionId, $studentId);
        }
        $packagePaidStmt->execute();
        $packagePaid = (float)($packagePaidStmt->get_result()->fetch_assoc()['paid_amount'] ?? 0);
        $packagePaidStmt->close();

        $standaloneSql = "SELECT COALESCE(SUM(i.total_amount), 0) AS total_amount,
                    COALESCE(SUM(i.paid_amount), 0) AS paid_amount
            FROM fee_invoices i
            WHERE i.institution_id = ? AND i.student_id = ?
              AND i.status NOT IN ('cancelled','exempted'){$sessionSql}
              AND i.fee_assignment_id IS NULL
              AND i.fee_plan_id IS NULL
              AND COALESCE(i.installment_group_id, 0) = 0
              AND TRIM(i.title) NOT REGEXP '{$legacyPattern}'
              AND NOT EXISTS (
                  SELECT 1 FROM fee_invoice_items standalone_item
                  WHERE standalone_item.institution_id = i.institution_id
                    AND standalone_item.invoice_id = i.id
                    AND standalone_item.fee_assignment_id IS NOT NULL
              )";
        $standaloneStmt = $conn->prepare($standaloneSql);
        if (!$standaloneStmt) {
            throw new RuntimeException('Unable to load standalone student charges.');
        }
        if ($sessionId !== null) {
            $standaloneStmt->bind_param('iii', $institutionId, $studentId, $sessionId);
        } else {
            $standaloneStmt->bind_param('ii', $institutionId, $studentId);
        }
        $standaloneStmt->execute();
        $standalone = $standaloneStmt->get_result()->fetch_assoc() ?: [];
        $standaloneStmt->close();

        $hasContract = $contract['total_amount'] !== null;
        if ($hasContract) {
            $contractTotal = round((float)$contract['total_amount'], 2);
            $contractPaid = round(min($contractTotal, $packagePaid), 2);
            $totalAmount = round($contractTotal + (float)($standalone['total_amount'] ?? 0), 2);
            $paidAmount = round($contractPaid + (float)($standalone['paid_amount'] ?? 0), 2);
        } else {
            $totalAmount = round((float)($standalone['total_amount'] ?? 0), 2);
            $paidAmount = round((float)($standalone['paid_amount'] ?? 0), 2);
        }

        return [
            'total_amount' => $totalAmount,
            'paid_amount' => $paidAmount,
            'balance' => round(max(0, $totalAmount - $paidAmount), 2),
            'next_due_date' => $contract['next_due_date'] ?? null,
            'has_contract' => $hasContract,
        ];
    }

    public static function getStudentPortalInvoices(mysqli $conn, int $student_id, int $institution_id): array {
        $className = 'Class';
        $sessionId = null;
        $businessDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
        $timezoneStmt = $conn->prepare('SELECT timezone FROM institutions WHERE id = ? LIMIT 1');
        if ($timezoneStmt) {
            $timezoneStmt->bind_param('i', $institution_id);
            $timezoneStmt->execute();
            $timezoneName = (string)($timezoneStmt->get_result()->fetch_assoc()['timezone'] ?? 'Asia/Karachi');
            $timezoneStmt->close();
            try {
                $businessDate = (new DateTimeImmutable('now', new DateTimeZone($timezoneName)))->format('Y-m-d');
            } catch (Throwable $e) {
                // Keep the application default when a legacy timezone is invalid.
            }
        }
        $bread_stmt = $conn->prepare("SELECT class_name, session_id FROM students WHERE id = ? AND institution_id = ?");
        if ($bread_stmt) {
            $bread_stmt->bind_param("ii", $student_id, $institution_id);
            $bread_stmt->execute();
            $student_data = $bread_stmt->get_result()->fetch_assoc();
            $className = $student_data['class_name'] ?? 'Class';
            $sessionId = isset($student_data['session_id']) ? (int)$student_data['session_id'] : null;
            $bread_stmt->close();
        }

        $invoices = [];
        $stmt = $conn->prepare("SELECT * FROM fee_invoices WHERE student_id = ? AND institution_id = ? ORDER BY created_at DESC");
        if ($stmt) {
            $stmt->bind_param("ii", $student_id, $institution_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $seen_vouchers = [];
            while ($row = $result->fetch_assoc()) {
                if (!in_array((string)$row['status'], ['cancelled', 'exempted'], true)) {
                    $balance = (float)$row['total_amount'] - (float)$row['paid_amount'];
                    $row['status'] = $balance <= 0.009
                        ? 'paid'
                        : ((!empty($row['due_date']) && $row['due_date'] < $businessDate)
                            ? 'overdue'
                            : ((float)$row['paid_amount'] > 0.009 ? 'partial' : 'unpaid'));
                }
                $key = 'INV_' . $row['id'];
                if (in_array($key, $seen_vouchers)) continue;
                $seen_vouchers[] = $key;
                $invoices[] = $row;
            }
            $stmt->close();
        }

        return [
            'class_name' => $className,
            'invoices'   => $invoices,
            'account_summary' => self::getStudentAccountSummary(
                $conn,
                $student_id,
                $institution_id,
                $sessionId
            ),
        ];
    }
}
