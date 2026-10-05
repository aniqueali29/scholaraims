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
require_once __DIR__ . '/FeeConcessionService.php';
require_once __DIR__ . '/AdmissionPaymentGateService.php';
require_once __DIR__ . '/PaymentMethodService.php';

class FeeInvoiceService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $instTz;
    private FeeCatalogService $catalogService;
    private FeeConcessionService $concessionService;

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

    /**
     * Get next dedicated challan sequence number based on institution scope
     */
    public function getNextChallanSequenceNo(?int $sessionId = null): ?int {
        $stmt = $this->conn->prepare("SELECT challan_sequence_scope FROM institutions WHERE id = ?");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $scope = $stmt->get_result()->fetch_assoc()['challan_sequence_scope'] ?? 'invoice';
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
            $upd->execute();
            $upd->close();
        } else {
            $seq = 1;
            $ins = $this->conn->prepare("INSERT INTO fee_challan_sequences (institution_id, scope_key, next_seq) VALUES (?, ?, 2)");
            $ins->bind_param("is", $this->institutionId, $scope_key);
            $ins->execute();
            $ins->close();
        }

        return $seq;
    }

    private function nextRollVoucherNo(int $studentId, string $rollNo, ?int $sessionId): string {
        $base = preg_replace('/[^A-Za-z0-9_-]/', '', preg_replace('/\s+/', '', trim($rollNo)));
        if ($base === '') {
            $base = 'STD' . $studentId;
        }

        $stmt = $this->conn->prepare("SELECT consumer_number FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND session_id <=> ? FOR UPDATE");
        if (!$stmt) {
            return $base . '_' . time();
        }
        $stmt->bind_param("iii", $this->institutionId, $studentId, $sessionId);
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

    private function resolvePlanDiscount(?int $feePlanId, float $grossAmount): array {
        if (!$feePlanId || $grossAmount <= 0) {
            return [0.0, null];
        }

        // Scholarship packages already have face-value discounted pricing; do not auto-apply policy concessions
        $pStmt = $this->conn->prepare("SELECT plan_type FROM fee_plans WHERE id = ? AND institution_id = ?");
        if ($pStmt) {
            $pStmt->bind_param("ii", $feePlanId, $this->institutionId);
            $pStmt->execute();
            $pRow = $pStmt->get_result()->fetch_assoc();
            $pStmt->close();
            if ($pRow && strtolower((string)($pRow['plan_type'] ?? '')) === 'scholarship') {
                return [0.0, null];
            }
        }

        $policy = $this->concessionService->getActiveConcessionPolicyForPlan($feePlanId);
        if (!$policy) {
            return [0.0, null];
        }

        $discount = $this->concessionService->calculateConcessionAmount($grossAmount, $policy);
        if ($discount <= 0) {
            return [0.0, null];
        }

        $label = trim((string)($policy['reason'] ?? ''));
        if ($label === '') {
            $label = trim((string)($policy['name'] ?? 'Fee concession'));
        }
        return [$discount, $label !== '' ? $label : 'Fee concession'];
    }

    /**
     * Create Single Invoice
     */
    public function createInvoice(int $studentId, string $title, float $amount, string $dueDate, ?int $feePlanId, int $userId, string $userEmail, array $institution, ?array $smsSettings = null, bool $hasActiveTransaction = false, ?array $selectedPlanItemIds = null, ?int $academicYearNo = null, float $presetDiscountAmount = 0.0, ?string $presetDiscountReason = null): array {
        if ($studentId <= 0) return ['status' => 'error', 'message' => 'Please select a valid student'];

        $verify_stmt = $this->conn->prepare("SELECT id, roll_no, session_id, admission_type, class_name FROM students WHERE id = ? AND institution_id = ?");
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
        $is_direct_entry = (($studentRow['admission_type'] ?? '') === 'direct_2nd_year');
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

        if ($feePlanId && $feePlanId > 0) {
            $p_stmt = $this->conn->prepare("SELECT name, total_amount, plan_type FROM fee_plans WHERE id = ? AND institution_id = ? AND is_active = 1");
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

            $piStmt = $this->conn->prepare("SELECT pi.id, pi.fee_head_id, pi.label, pi.amount, pi.academic_year_no, pi.skip_for_direct_entry, pi.sort_order, fh.category_type AS head_category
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
                if ($is_direct_entry && !empty($pir['skip_for_direct_entry'])) {
                    continue;
                }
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
        $discountAmount = round(min(max(0.0, $presetDiscountAmount), max(0.0, $grossAmount - 0.01)), 2);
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
                    WHERE student_id = ? AND institution_id = ? AND status = 'active'
                    ORDER BY id DESC LIMIT 1
                ");
                if ($saStmt) {
                    $saStmt->bind_param("ii", $studentId, $this->institutionId);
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
                        $discountAmount = round(min($grossAmount * $rate, $grossAmount - 0.01), 2);
                        $discountReason = "{$conc} Freeship concession";
                    }
                }
            }
        }
        if ($discountAmount > 0) {
            $amount = round(max(0.01, $grossAmount - $discountAmount), 2);
        }

        if (empty($title) || strlen($title) > 255) return ['status' => 'error', 'message' => 'Invoice title is required (max 255 chars)'];
        if ($amount <= 0 || $amount > 10000000) return ['status' => 'error', 'message' => 'Amount must be between 0 and 10,000,000'];

        $date_obj = DateTime::createFromFormat('Y-m-d', $dueDate);
        if (!$date_obj || $date_obj->format('Y-m-d') !== $dueDate) {
            return ['status' => 'error', 'message' => 'Invalid due date format'];
        }

        $token = bin2hex(random_bytes(32));

        if (!$hasActiveTransaction) {
            $this->conn->begin_transaction();
        }
        try {
            $consumer_number = $this->nextRollVoucherNo($studentId, $studentRollNo, $this->activeSessionId);
            $challan_seq = $this->getNextChallanSequenceNo($this->activeSessionId);
            $stmt = $this->conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, academic_year_no, title, due_date, total_amount, discount_amount, discount_reason, status, paid_amount, consumer_number, challan_sequence_no, token, email_sent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?, ?, 0)");
            $stmt->bind_param("iiiiissddssis", $this->institutionId, $this->activeSessionId, $studentId, $feePlanId, $academicYearNo, $title, $dueDate, $amount, $discountAmount, $discountReason, $consumer_number, $challan_seq, $token);
            if (!$stmt->execute()) {
                throw new Exception($stmt->error, $this->conn->errno);
            }
            $new_invoice_id = $this->conn->insert_id;
            $stmt->close();

            $itemInsStmt = $this->conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_plan_item_id, fee_head_title, category_type, amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)");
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
                    $sortOrder = (int)($pItem['sort_order'] ?? $idx);

                    $itemInsStmt->bind_param("iiissdi", $this->institutionId, $new_invoice_id, $planItemId, $pItem['label'], $itemCategory, $itemAmt, $sortOrder);
                    $itemInsStmt->execute();
                }
            } else {
                $itemCategory = FeeCatalogService::classifyFeeCategory($title);
                $nullPlanItemId = null;
                $zeroSort = 0;
                $itemInsStmt->bind_param("iiissdi", $this->institutionId, $new_invoice_id, $nullPlanItemId, $title, $itemCategory, $grossAmount, $zeroSort);
                $itemInsStmt->execute();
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
                $this->conn->commit();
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
            return ['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()];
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
            $dueDate = (new DateTime('now', $this->instTz))->modify('+10 days')->format('Y-m-d');
        }

        $token = bin2hex(random_bytes(32));

        if (!$hasActiveTransaction) {
            $this->conn->begin_transaction();
        }

        try {
            $consumer_number = $this->nextRollVoucherNo($studentId, $studentRollNo, $targetSessionId);
            $challan_seq = $this->getNextChallanSequenceNo($targetSessionId);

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

            // Insert single line item into fee_invoice_items
            $itemCategory = FeeCatalogService::classifyFeeCategory($title);
            $itemStmt = $this->conn->prepare("
                INSERT INTO fee_invoice_items (
                    institution_id, invoice_id, fee_plan_item_id, fee_head_title,
                    category_type, amount, discount_amount, paid_amount, sort_order
                ) VALUES (?, ?, NULL, ?, ?, ?, 0.00, 0.00, 0)
            ");
            if (!$itemStmt) {
                throw new Exception("Failed to prepare fee invoice items statement: " . $this->conn->error);
            }
            $itemStmt->bind_param(
                "iissd",
                $this->institutionId,
                $newInvoiceId,
                $title,
                $itemCategory,
                $amount
            );

            if (!$itemStmt->execute()) {
                throw new Exception("Failed to insert transfer fee invoice line item: " . $itemStmt->error);
            }
            $itemStmt->close();

            if (!empty($userEmail)) {
                logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_CREATE", "Created transfer fee invoice #$newInvoiceId ($title) for {$studentRow['name']} (Amount: $amount)");
            }

            if (!$hasActiveTransaction) {
                $this->conn->commit();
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
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Search Students for Quick Invoice
     */
    public function searchStudents(string $query): array {
        $q = substr(trim($query), 0, 100);
        if (strlen($q) < 1) return [];

        $stmt = $this->conn->prepare("SELECT s.id, s.name, s.class_name, s.roll_no as roll_number, t.name as tech_name
                                FROM students s
                                LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (
                                    SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
                                )
                                WHERE s.institution_id = ? AND (s.session_id = ? OR ? = -1) AND s.status = 'active'
                                AND (s.name LIKE ? OR s.roll_no LIKE ?) LIMIT 15");
        $search = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
        $stmt->bind_param("iiiss", $this->institutionId, $this->activeSessionId, $this->activeSessionId, $search, $search);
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
        $searchId = intval(str_replace('#', '', $ref));
        $stmt = $this->conn->prepare("SELECT i.id, i.student_id, i.title, i.due_date, i.total_amount, i.paid_amount, i.status, i.consumer_number, i.token, s.name as student_name, s.class_name, s.roll_no
                FROM fee_invoices i
                JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                WHERE i.institution_id = ? AND (i.id = ? OR i.consumer_number = ?)");
        $stmt->bind_param("iis", $this->institutionId, $searchId, $ref);
        $stmt->execute();
        $inv = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($inv) {
            if (!$includePaid && $inv['status'] === 'paid') {
                 return ['status' => 'error', 'message' => 'Voucher #' . $inv['id'] . ' is already fully paid'];
            }
            return ['status' => 'success', 'invoice' => $inv];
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

        // 1. Fee Structures (for bulk generate & invoice modals)
        $structures = [];
        $struct_stmt = $this->conn->prepare("SELECT fs.*, d.name as dept_name, t.name as tech_name
                                       FROM fee_structures fs
                                       LEFT JOIN departments d ON fs.department_id = d.id AND d.institution_id = fs.institution_id
                                       LEFT JOIN technologies t ON fs.technology_id = t.id AND EXISTS (
                                           SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = fs.institution_id
                                       )
                                       WHERE fs.institution_id = ?
                                         AND UPPER(COALESCE(NULLIF(fs.category, ''), 'GENERAL')) NOT IN ('TUITION', 'SCHOLARSHIP')
                                       ORDER BY fs.id DESC");
        $struct_stmt->bind_param("i", $inst_id);
        $struct_stmt->execute();
        $res = $struct_stmt->get_result();
        while ($r = $res->fetch_assoc()) $structures[] = $r;
        $struct_stmt->close();

        // 2. Fee Plans
        $fee_plans = [];
        $plans_stmt = $this->conn->prepare("SELECT id, name, plan_type FROM fee_plans WHERE institution_id = ? AND is_active = 1 AND plan_type <> 'scholarship' ORDER BY name ASC");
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

        // 6. Invoices Query with Multi-Criteria Filters & Pagination
        $q_inv = substr(trim($filters['q_inv'] ?? ''), 0, 100);
        $filter_dt = $filters['filter_dt'] ?? '';
        $dt_parts = explode('_', $filter_dt);
        $f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

        $page = max(1, $page);
        $limit = max(5, min(200, $limit));
        $offset = ($page - 1) * $limit;

        $f_sess = $filters['f_sess'] ?? '';
        $f_view_id = intval($filters['view_id'] ?? 0);
        $f_type = in_array(($filters['f_type'] ?? 'all'), ['all', 'student_invoices', 'admission_forms', 'shift_transfer', 'technology_transfer', 'transfer'], true)
            ? ($filters['f_type'] ?? 'all')
            : 'all';

        $where_clauses = ["i.institution_id = ?"];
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
                    $where_clauses[] = "i.session_id = ?";
                    $params[] = $sess_to_filter;
                    $types .= "i";
                }
            }
        }

        if ($q_inv !== '') {
            $q_inv_escaped = str_replace(['%', '_'], ['\\%', '\\_'], $q_inv);
            $search_val = "%" . $q_inv_escaped . "%";
            $where_clauses[] = "(i.consumer_number LIKE ? OR s.name LIKE ? OR CAST(i.id AS CHAR) LIKE ? OR s.roll_no LIKE ?)";
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $types .= "ssss";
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
        }

        $f_status = $filters['f_status'] ?? 'all';
        if (!empty($f_status) && $f_status !== 'all') {
            if ($f_status === 'installments') {
                $where_clauses[] = "(
                    COALESCE(i.installment_group_id, 0) > 0
                    OR COALESCE(i.installment_count, 0) > 1
                )";
            } else {
                $valid_statuses = ['paid', 'unpaid', 'partial', 'overdue'];
                if (in_array($f_status, $valid_statuses)) {
                    $where_clauses[] = "i.status = ?";
                    $params[] = $f_status;
                    $types .= "s";
                }
            }
        }

        $where_sql = " WHERE " . implode(" AND ", $where_clauses);

        // Count total - invoice overview is grouped by student.
        $count_joins = " JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id";
        if ($f_tech || $f_dept) {
            $count_joins .= " LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)";
        }
        $count_query = "SELECT COUNT(*) FROM (
                            SELECT i.student_id
                            FROM fee_invoices i" . $count_joins . $where_sql . "
                            GROUP BY i.student_id
                        ) grouped_student_rows";
        $count_stmt = $this->conn->prepare($count_query);
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_records = (int)($count_stmt->get_result()->fetch_row()[0] ?? 0);
        $total_pages = ceil($total_records / $limit);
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
                  " . $where_sql . "
                  GROUP BY i.student_id
                  ORDER BY representative_id DESC LIMIT ? OFFSET ?";

        $params_paginated = array_merge($params, [$limit, $offset]);
        $types_paginated = $types . "ii";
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
            $query = "SELECT i.*, s.name as student_name, s.class_name, s.roll_no, s.section,
                         COALESCE(NULLIF(st_sess.session_name, ''), st_sess.name) AS student_session_name,
                         t.name as tech_name, d.name as dept_name
                  FROM fee_invoices i
                  JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                  LEFT JOIN academic_sessions st_sess ON st_sess.id = s.session_id AND st_sess.institution_id = s.institution_id
                  LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (
                      SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
                  )
                  LEFT JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
                  " . $where_sql . " AND i.student_id IN ($studentPlaceholders)
                  ORDER BY FIELD(i.student_id, $studentPlaceholders), i.id DESC";

            $fieldParams = array_merge($params, $studentIds, $studentIds);
            $fieldTypes = $types . str_repeat('i', count($studentIds) * 2);
            $inv_stmt = $this->conn->prepare($query);
            $inv_stmt->bind_param($fieldTypes, ...$fieldParams);
            $inv_stmt->execute();
            $res = $inv_stmt->get_result();
            while ($r = $res->fetch_assoc()) $invoices[] = $r;
            $inv_stmt->close();
        }

        // 7. Group invoice rows by student into one expandable row.
        $studentRows = [];
        foreach ($invoices as $inv) {
            $studentRows[(int)$inv['student_id']][] = $inv;
        }

        $groupedInvoices = [];
        foreach ($studentRows as $studentId => $rows) {
            $tuitionInstallmentIndexes = [];
            foreach ($rows as $idx => $row) {
                $isPackageBalance = strcasecmp(trim((string)($row['title'] ?? '')), 'Outstanding Package Balance') === 0;
                $isTuitionPart = stripos((string)($row['title'] ?? ''), 'Tuition Fee') !== false;
                if (!$isPackageBalance && $isTuitionPart && preg_match('/^[0-9]{2}-[A-Z0-9-]+_([0-9]+)$/', (string)($row['consumer_number'] ?? ''), $m)) {
                    $tuitionInstallmentIndexes[] = $idx;
                }
            }
            usort($tuitionInstallmentIndexes, function($a, $b) use ($rows) {
                return ((int)$rows[$a]['id'] <=> (int)$rows[$b]['id']);
            });
            $rollInstallmentCount = count($tuitionInstallmentIndexes);
            foreach ($tuitionInstallmentIndexes as $seq => $idx) {
                $rows[$idx]['installment_no'] = $seq + 1;
                $rows[$idx]['installment_count'] = $rollInstallmentCount;
            }
            $isInstallmentSchedule = $rollInstallmentCount > 1 && $f_status === 'installments';
            if ($isInstallmentSchedule) {
                usort($rows, function($a, $b) {
                    return ((int)($a['installment_no'] ?? 0) <=> (int)($b['installment_no'] ?? 0)) ?: ((int)$a['id'] <=> (int)$b['id']);
                });
                foreach ($rows as $idx => $row) {
                    if (!empty($row['installment_no'])) {
                        $rows[$idx]['installment_count'] = $rollInstallmentCount;
                    }
                }
            }

            $totalAmount = 0.0;
            $paidAmount = 0.0;
            $unpaidCount = 0;
            $paidCount = 0;
            $nextDue = null;

            foreach ($rows as $row) {
                $rowTotal = (float)($row['total_amount'] ?? 0);
                $rowPaid = (float)($row['paid_amount'] ?? 0);
                $totalAmount += $rowTotal;
                $paidAmount += $rowPaid;

                $isPaid = ($row['status'] ?? '') === 'paid' || ($rowTotal > 0 && $rowPaid >= $rowTotal);
                if ($isPaid) {
                    $paidCount++;
                } else {
                    $unpaidCount++;
                    if (!empty($row['due_date']) && ($nextDue === null || strtotime($row['due_date']) < strtotime($nextDue))) {
                        $nextDue = $row['due_date'];
                    }
                }
            }

            $first = $rows[0];
            $groupedInvoices[] = [
                'id'                   => (int)($first['id'] ?? 0),
                'is_student_group'     => true,
                'student_group_id'     => 'student_' . $studentId,
                'invoice_children'     => $rows,
                'invoice_count'        => count($rows),
                'installment_display_count' => $rollInstallmentCount,
                'paid_invoice_count'   => $paidCount,
                'unpaid_invoice_count' => $unpaidCount,
                'is_installment_schedule' => $isInstallmentSchedule,
                'consumer_number'      => $isInstallmentSchedule ? ($rollInstallmentCount . ' installments') : (count($rows) . ' vouchers'),
                'student_id'           => $studentId,
                'student_name'         => $first['student_name'] ?? '',
                'class_name'           => $first['class_name'] ?? '',
                'roll_no'              => $first['roll_no'] ?? '',
                'student_session_name' => $first['student_session_name'] ?? '',
                'section'              => $first['section'] ?? '',
                'tech_name'            => $first['tech_name'] ?? '',
                'dept_name'            => $first['dept_name'] ?? '',
                'title'                => $isInstallmentSchedule
                    ? ($rollInstallmentCount . ' installment' . ($rollInstallmentCount === 1 ? '' : 's') . ($unpaidCount > 0 ? ' + ' . $unpaidCount . ' due' : ''))
                    : (count($rows) . ' invoice' . (count($rows) === 1 ? '' : 's')),
                'due_date'             => $nextDue ?? ($first['due_date'] ?? date('Y-m-d')),
                'total_amount'         => round($totalAmount, 2),
                'paid_amount'          => round($paidAmount, 2),
                'status'               => $paidAmount <= 0 ? 'unpaid' : ($paidAmount >= $totalAmount ? 'paid' : 'partial'),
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
            'fee_plans'         => $fee_plans,
            'class_list'        => $class_list,
            'sessions'          => $sessions,
            'departments'       => $departments,
            'active_session_id' => $active_sess_id,
            'q_inv'             => $q_inv,
            'f_sess'            => $f_sess,
            'f_status'          => $f_status,
            'f_type'            => $f_type,
            'filter_dt'         => $filter_dt
        ];
    }

    public function getBulkStudentCount(string $targetClass, ?int $deptId, ?int $techId): int {
        $query = "SELECT COUNT(*) as count FROM students s";
        if ($deptId) {
            $query .= " JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)";
        }
        require_once __DIR__ . '/LifecycleFeature.php';
        $query .= " WHERE s.institution_id = ? AND (s.session_id = ? OR ? IS NULL) AND LOWER(s.status) = 'active'";
        if (LifecycleFeature::isAvailable($this->conn)) {
            $query .= " AND (
                            NOT EXISTS (SELECT 1 FROM student_admissions sa_chk WHERE sa_chk.student_id = s.id)
                            OR EXISTS (SELECT 1 FROM student_admissions sa_act WHERE sa_act.student_id = s.id AND (sa_act.academic_session_id = s.session_id OR s.session_id IS NULL) AND sa_act.status = 'active')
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

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return intval($res['count'] ?? 0);
    }

    private function calculateBulkPlanAmount(int $planId, ?int $academicYearNo, bool $isDirectEntry): float {
        static $cache = [];
        $cacheKey = $this->institutionId . '|' . $planId . '|' . ($academicYearNo ?? 'all') . '|' . ($isDirectEntry ? 'direct' : 'regular');
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        $directFlag = $isDirectEntry ? 1 : 0;
        $stmt = $this->conn->prepare("
            SELECT COALESCE(SUM(pi.amount), 0) AS total
            FROM fee_plan_items pi
            JOIN fee_plans fp ON fp.id = pi.plan_id AND fp.institution_id = ?
            WHERE pi.plan_id = ?
              AND (? IS NULL OR pi.academic_year_no IS NULL OR pi.academic_year_no = ?)
              AND (? = 0 OR pi.skip_for_direct_entry = 0)
        ");
        $stmt->bind_param("iiiii", $this->institutionId, $planId, $academicYearNo, $academicYearNo, $directFlag);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $cache[$cacheKey] = (float)($row['total'] ?? 0);
        return $cache[$cacheKey];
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
        ?array $smsSettings
    ): array {
        if (!in_array($billingMode, ['auto', 'plan', 'fixed'], true)) {
            return ['status' => 'error', 'message' => 'Invalid billing mode.'];
        }

        $dateObj = DateTime::createFromFormat('Y-m-d', $dueDate);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $dueDate) {
            return ['status' => 'error', 'message' => 'Invalid Due Date format.'];
        }

        $st = null;
        $plan_data = null;

        if ($billingMode === 'fixed') {
            if (!$structureId) return ['status' => 'error', 'message' => 'Please select a fee structure'];
            $st_stmt = $this->conn->prepare("SELECT title, amount, frequency FROM fee_structures WHERE id=? AND institution_id=?");
            $st_stmt->bind_param("ii", $structureId, $this->institutionId);
            $st_stmt->execute();
            $st_res = $st_stmt->get_result();
            if ($st_res->num_rows === 0) return ['status' => 'error', 'message' => 'Invalid fee structure selected'];
            $st = $st_res->fetch_assoc();
            $st_stmt->close();
        } elseif ($billingMode === 'plan') {
            if (!$feePlanId || $feePlanId <= 0) return ['status' => 'error', 'message' => 'Please select a fee package'];
            $p_stmt = $this->conn->prepare("SELECT name, total_amount, plan_type FROM fee_plans WHERE id=? AND institution_id=? AND is_active = 1");
            $p_stmt->bind_param("ii", $feePlanId, $this->institutionId);
            $p_stmt->execute();
            $plan_data = $p_stmt->get_result()->fetch_assoc();
            $p_stmt->close();
            if (!$plan_data) return ['status' => 'error', 'message' => 'Invalid fee package selected'];
        }

        $directPlanAmount = null;
        $regularPlanAmount = null;
        if ($billingMode === 'plan' && $feePlanId) {
            $sum_stmt = $this->conn->prepare("
                SELECT
                    COALESCE(SUM(amount), 0) AS regular_total,
                    COALESCE(SUM(CASE WHEN skip_for_direct_entry = 0 THEN amount ELSE 0 END), 0) AS direct_total
                FROM fee_plan_items pi
                JOIN fee_plans fp ON fp.id = pi.plan_id
                WHERE pi.plan_id = ? AND fp.institution_id = ?
            ");
            $sum_stmt->bind_param("ii", $feePlanId, $this->institutionId);
            $sum_stmt->execute();
            $sumRow = $sum_stmt->get_result()->fetch_assoc() ?: [];
            $regularPlanAmount = floatval($sumRow['regular_total'] ?? 0);
            $directPlanAmount = floatval($sumRow['direct_total'] ?? 0);
            $sum_stmt->close();
            if ($regularPlanAmount <= 0) {
                return ['status' => 'error', 'message' => 'Selected fee package has no valid fee items'];
            }
            $plan_data['total_amount'] = $regularPlanAmount;
        }

        if ($billingMode === 'auto') {
            $query = "SELECT s.id, s.institution_id, s.session_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section, s.admission_type,
                             ap.fee_plan_id, fp.name as plan_title, fp.plan_type,
                             ps.regular_total as plan_amount, ps.regular_total as regular_plan_amount, ps.direct_total as direct_plan_amount,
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
                                 COALESCE(SUM(pi.amount), 0) AS regular_total,
                                 COALESCE(SUM(CASE WHEN pi.skip_for_direct_entry = 0 THEN pi.amount ELSE 0 END), 0) AS direct_total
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

        if ($deptId) {
            $query .= " JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id) ";
        }

        require_once __DIR__ . '/LifecycleFeature.php';
        $query .= " WHERE s.institution_id = ? AND (s.session_id = ? OR ? IS NULL) AND LOWER(s.status) = 'active'";
        if (LifecycleFeature::isAvailable($this->conn)) {
            $query .= " AND (
                            NOT EXISTS (SELECT 1 FROM student_admissions sa_chk WHERE sa_chk.student_id = s.id)
                            OR EXISTS (SELECT 1 FROM student_admissions sa_act WHERE sa_act.student_id = s.id AND (sa_act.academic_session_id = s.session_id OR s.session_id IS NULL) AND sa_act.status = 'active')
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

        $count = 0;
        $batch_size = 500;
        $current_batch = [];

        $now = new DateTime('now', $this->instTz);
        $year_prefix = $now->format('y');
        $month_prefix = $now->format('m');
        $sql_base = "INSERT IGNORE INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, academic_year_no, title, due_date, total_amount, discount_amount, discount_reason, status, paid_amount, consumer_number, challan_sequence_no, token) VALUES ";

        $process_batch = function($batch) use ($sql_base) {
            if (empty($batch)) return 0;
            $placeholders = implode(',', array_fill(0, count($batch), "(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?, ?)"));
            $final_sql = $sql_base . $placeholders;
            $stmt = $this->conn->prepare($final_sql);

            if (!$stmt) {
                error_log("Bulk Prepare Failed: " . $this->conn->error);
                throw new Exception("Database error during bulk insert.");
            }

            $b_types = ''; $b_params = [];
            foreach ($batch as $row) {
                $b_types .= "iiiiissddssis";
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
                $b_params[] = $row['consumer_number'];
                $b_params[] = $row['challan_sequence_no'];
                $b_params[] = $row['token'];
            }

            $stmt->bind_param($b_types, ...$b_params);
            $stmt->execute();
            $inserted = $stmt->affected_rows;
            $stmt->close();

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
                if ($fetchStmt) {
                    $fetchStmt->bind_param($tTypes, ...$tParams);
                    $fetchStmt->execute();
                    $fRes = $fetchStmt->get_result();
                    $createdInvoices = [];
                    while ($invRow = $fRes->fetch_assoc()) {
                        $createdInvoices[] = $invRow;
                    }
                    $fetchStmt->close();

                    if (!empty($createdInvoices)) {
                        $planIds = array_values(array_unique(array_filter(array_column($createdInvoices, 'fee_plan_id'), fn($pid) => !empty($pid) && (int)$pid > 0)));
                        $planItemsByPlan = [];
                        if (!empty($planIds)) {
                            $pPlaceholders = implode(',', array_fill(0, count($planIds), '?'));
                            $pTypes = str_repeat('i', count($planIds)) . 'i';
                            $pParams = array_merge($planIds, [$this->institutionId]);
                            $pStmt = $this->conn->prepare("SELECT pi.id, pi.plan_id, pi.label, pi.amount, pi.academic_year_no, pi.skip_for_direct_entry, pi.sort_order, fh.category_type AS head_category
                                                           FROM fee_plan_items pi
                                                           JOIN fee_plans fp ON pi.plan_id = fp.id
                                                           LEFT JOIN fee_heads fh ON pi.fee_head_id = fh.id AND fh.institution_id = fp.institution_id
                                                           WHERE pi.plan_id IN ($pPlaceholders) AND fp.institution_id = ?
                                                           ORDER BY pi.sort_order ASC, pi.id ASC");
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

                        $itemInsStmt = $this->conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_plan_item_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, 0.00, 0.00, ?)");
                        if ($itemInsStmt) {
                            foreach ($createdInvoices as $inv) {
                                $invId = (int)$inv['id'];
                                $invTotal = (float)$inv['total_amount'];
                                $invTitle = $inv['title'];
                                $planId = (int)($inv['fee_plan_id'] ?? 0);
                                $bMeta = $batchByToken[$inv['token']] ?? [];
                                $grossTotal = (float)($bMeta['gross_amount'] ?? $invTotal);
                                $discountTotal = (float)($bMeta['discount_amount'] ?? 0.0);
                                $isDirect = (($bMeta['admission_type'] ?? '') === 'direct_2nd_year');
                                $invoiceYearNo = !empty($bMeta['academic_year_no'] ?? $inv['academic_year_no'] ?? null) ? (int)($bMeta['academic_year_no'] ?? $inv['academic_year_no']) : null;

                                $rawPlanItems = $planItemsByPlan[$planId] ?? [];
                                $applicableItems = [];
                                foreach ($rawPlanItems as $pi) {
                                    if ($isDirect && !empty($pi['skip_for_direct_entry'])) {
                                        continue;
                                    }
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
                                        $sOrder = (int)($pItem['sort_order'] ?? $idx);

                                        $itemInsStmt->bind_param("iiissdi", $this->institutionId, $invId, $pItemId, $pItem['label'], $itemCat, $itemAmt, $sOrder);
                                        $itemInsStmt->execute();
                                    }
                                } else {
                                    $itemCat = FeeCatalogService::classifyFeeCategory($invTitle);
                                    $nullPItemId = null;
                                    $zeroSort = 0;
                                    $itemInsStmt->bind_param("iiissdi", $this->institutionId, $invId, $nullPItemId, $invTitle, $itemCat, $grossTotal, $zeroSort);
                                    $itemInsStmt->execute();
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
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $title = $row['plan_title'];
                $amount = floatval($row['plan_amount']);
                $academicYearNo = !empty($row['academic_year_no']) ? (int)$row['academic_year_no'] : null;
                if ($billingMode === 'plan' || $billingMode === 'auto') {
                    $amount = $this->calculateBulkPlanAmount((int)$row['fee_plan_id'], $academicYearNo, ($row['admission_type'] ?? '') === 'direct_2nd_year');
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
                        $discountAmount = round(min($grossAmount * $rate, $grossAmount - 0.01), 2);
                        $discountReason = "{$conc} Freeship concession";
                    }
                }
                if ($discountAmount > 0) {
                    $amount = round(max(0.01, $grossAmount - $discountAmount), 2);
                }

                $consumer_number = $this->nextRollVoucherNo((int)$row['id'], (string)($row['roll_no'] ?? ''), $row['session_id'] ?? $this->activeSessionId);
                $token = bin2hex(random_bytes(16));
                $challan_seq = $this->getNextChallanSequenceNo($row['session_id'] ?? $this->activeSessionId);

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
                    'consumer_number'     => $consumer_number,
                    'challan_sequence_no' => $challan_seq,
                    'token'               => $token,
                    'admission_type'      => $row['admission_type'] ?? ''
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

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "BULK_INVOICES_GENERATED", "Generated $count invoices for Class: $targetClass");
            return ['status' => 'success', 'message' => "Successfully generated $count invoices.", 'count' => $count];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Bulk generation failed: ' . $e->getMessage()];
        }
    }

    public function deleteInvoice(int $id, int $userId, string $userEmail): array {
        $this->conn->begin_transaction();
        try {
            $chk = $this->conn->prepare("SELECT id, title, total_amount, paid_amount, status FROM fee_invoices WHERE id=? AND institution_id=? FOR UPDATE");
            $chk->bind_param("ii", $id, $this->institutionId);
            $chk->execute();
            $inv_data = $chk->get_result()->fetch_assoc();
            $chk->close();

            if (!$inv_data) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Invoice not found or access denied.'];
            }

            if ($inv_data['paid_amount'] > 0 || $inv_data['status'] === 'paid' || $inv_data['status'] === 'partial') {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Cannot delete an invoice with recorded payments. Please reverse payments first.'];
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

            // Clean up itemized ledger rows if any (foreign key cascade safety)
            $delItems = $this->conn->prepare("DELETE FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ?");
            if ($delItems) {
                $delItems->bind_param("ii", $id, $this->institutionId);
                $delItems->execute();
                $delItems->close();
            }

            $del = $this->conn->prepare("DELETE FROM fee_invoices WHERE id=? AND institution_id=?");
            $del->bind_param("ii", $id, $this->institutionId);
            $del->execute();
            $del->close();

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_DELETE", "Deleted invoice #$id ({$inv_data['title']})");
            return ['status' => 'success', 'message' => 'Invoice deleted successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to delete invoice: ' . $e->getMessage()];
        }
    }

    public function bulkDeleteInvoices(array $ids, int $userId, string $userEmail): array {
        $sanitized_ids = array_filter(array_map('intval', $ids), fn($id) => $id > 0);
        if (empty($sanitized_ids)) {
            return ['status' => 'error', 'message' => 'No valid invoices selected'];
        }

        $this->conn->begin_transaction();
        try {
            $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));
            $types = str_repeat('i', count($sanitized_ids)) . 'i';
            $params = array_merge($sanitized_ids, [$this->institutionId]);

            // Guard against deleting any invoice that has payment history or is not unpaid
            $chkSql = "SELECT i.id FROM fee_invoices i
                       WHERE i.id IN ($placeholders) AND i.institution_id = ?
                         AND (i.paid_amount > 0 OR i.status != 'unpaid' OR EXISTS (
                             SELECT 1 FROM fee_payments p WHERE p.invoice_id = i.id AND p.institution_id = i.institution_id
                         )) LIMIT 1";
            $chkStmt = $this->conn->prepare($chkSql);
            $chkStmt->bind_param($types, ...$params);
            $chkStmt->execute();
            $hasPaymentHistory = $chkStmt->get_result()->num_rows > 0;
            $chkStmt->close();

            if ($hasPaymentHistory) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Cannot delete invoices with payment history or non-unpaid status.'];
            }

            // Clean up itemized ledger rows before deleting invoices
            $delItems = $this->conn->prepare("DELETE FROM fee_invoice_items WHERE invoice_id IN ($placeholders) AND institution_id = ?");
            if ($delItems) {
                $delItems->bind_param($types, ...$params);
                $delItems->execute();
                $delItems->close();
            }

            // Ensure no paid/partially-paid invoices are deleted
            $sql = "DELETE FROM fee_invoices WHERE id IN ($placeholders) AND institution_id = ? AND paid_amount = 0 AND status = 'unpaid'";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $deleted = $stmt->affected_rows;
            $stmt->close();

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "BULK_INVOICES_DELETED", "Deleted $deleted unpaid invoices.");
            return ['status' => 'success', 'message' => "Successfully deleted $deleted unpaid invoices."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Bulk deletion failed: ' . $e->getMessage()];
        }
    }

    public function bulkMarkPaid(array $ids, int $userId, string $userEmail, array $institution, string $method = 'cash'): array {
        $method = PaymentMethodService::normalize($method);
        if (!PaymentMethodService::isAllowed($method)) {
            return ['status' => 'error', 'message' => 'Invalid payment method selected.'];
        }
        $sanitized_ids = array_filter(array_map('intval', $ids), fn($id) => $id > 0);
        if (empty($sanitized_ids)) {
            return ['status' => 'error', 'message' => 'No valid invoices selected'];
        }

        $this->conn->begin_transaction();
        try {
            $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));
            $types = str_repeat('i', count($sanitized_ids)) . 'i';
            $params = array_merge($sanitized_ids, [$this->institutionId]);

            // Select unpaid invoices to mark paid with session and student identity
            $sel = $this->conn->prepare("SELECT id, session_id, student_id, total_amount, paid_amount FROM fee_invoices WHERE id IN ($placeholders) AND institution_id = ? AND status != 'paid' FOR UPDATE");
            $sel->bind_param($types, ...$params);
            $sel->execute();
            $res = $sel->get_result();
            $unpaid_invoices = [];
            while ($r = $res->fetch_assoc()) $unpaid_invoices[] = $r;
            $sel->close();

            $count = 0;
            $curr_date = (new DateTime('now', $this->instTz))->format('Y-m-d');

            $upd = $this->conn->prepare("UPDATE fee_invoices SET paid_amount = total_amount, status = 'paid' WHERE id = ? AND institution_id = ?");
            $updItems = $this->conn->prepare("UPDATE fee_invoice_items SET paid_amount = GREATEST(0, amount - discount_amount) WHERE invoice_id = ? AND institution_id = ?");
            $ins_pay = $this->conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, recorded_by, payment_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'captured')");

            $insertedPaymentIds = [];
            foreach ($unpaid_invoices as $inv) {
                $rem = round(floatval($inv['total_amount']) - floatval($inv['paid_amount']), 2);
                if ($rem > 0) {
                    $upd->bind_param("ii", $inv['id'], $this->institutionId);
                    $upd->execute();
                    $updItems->bind_param("ii", $inv['id'], $this->institutionId);
                    $updItems->execute();

                    $sess_id = !empty($inv['session_id']) ? (int)$inv['session_id'] : $this->activeSessionId;
                    $stud_id = !empty($inv['student_id']) ? (int)$inv['student_id'] : null;
                    $ins_pay->bind_param("iiiidsis", $this->institutionId, $sess_id, $inv['id'], $stud_id, $rem, $method, $userId, $curr_date);
                    $ins_pay->execute();
                    $insertedPaymentIds[] = (int)$this->conn->insert_id;
                    $count++;
                }
            }
            $upd->close();
            $updItems->close();
            $ins_pay->close();

            // Re-evaluate transfer requests and the two-payment admission gate.
            require_once __DIR__ . '/AdmissionTransferService.php';
            $transferService = new AdmissionTransferService($this->conn, $this->institutionId, $this->activeSessionId);
            $paymentGate = new AdmissionPaymentGateService($this->conn, $this->institutionId, $this->instTz);
            $affectedStudentIds = [];
            foreach ($sanitized_ids as $invId) {
                $invId = intval($invId);
                $transferService->completePaidTransferForInvoice($invId, $userId, $userEmail);
                $sStmt = $this->conn->prepare("SELECT student_id FROM fee_invoices WHERE id = ? AND institution_id = ?");
                $sStmt->bind_param("ii", $invId, $this->institutionId);
                $sStmt->execute();
                $sRow = $sStmt->get_result()->fetch_assoc();
                $sStmt->close();
                if (!$sRow) continue;
                $studentId = (int)$sRow['student_id'];
                if ($studentId > 0) {
                    $affectedStudentIds[$studentId] = true;
                }
            }
            foreach (array_keys($affectedStudentIds) as $studentId) {
                $paymentGate->reconcile((int)$studentId, $userId, $userEmail);
            }

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "BULK_MARK_PAID", "Marked $count invoices as paid via " . PaymentMethodService::label($method) . ".");

            // Automated Daybook hook: post CRV vouchers for bulk recorded cash payments
            if (!empty($insertedPaymentIds)) {
                try {
                    require_once __DIR__ . '/DaybookService.php';
                    $daybookService = new DaybookService($this->conn, $this->institutionId);
                    foreach ($insertedPaymentIds as $pid) {
                        $daybookService->postFeeCollectionVoucher($pid, $userId);
                    }
                } catch (Throwable $e) {
                    error_log("Daybook voucher posting in bulkMarkPaid exception: " . $e->getMessage());
                }
            }

            return ['status' => 'success', 'message' => "Successfully marked $count invoices as paid."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Bulk mark paid failed: ' . $e->getMessage()];
        }
    }

    public function bulkGetTokens(array $ids): array {
        $sanitized_ids = array_filter(array_map('intval', $ids), fn($id) => $id > 0);
        if (empty($sanitized_ids)) {
            return ['status' => 'error', 'message' => 'No valid invoices selected'];
        }

        $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));
        $types = str_repeat('i', count($sanitized_ids)) . 'i';
        $params = array_merge($sanitized_ids, [$this->institutionId]);

        $stmt = $this->conn->prepare("SELECT token FROM fee_invoices WHERE id IN ($placeholders) AND institution_id = ?");
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $tokens = [];
        while ($r = $res->fetch_assoc()) {
            if (!empty($r['token'])) $tokens[] = $r['token'];
        }
        $stmt->close();

        return ['status' => 'success', 'tokens' => $tokens];
    }

    public function resendInvoiceEmail(int $id, array $institution): array {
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

        $invoiceUrl = !empty($inv['token'])
            ? EmailService::getAppBaseUrl('print-challan?token=' . rawurlencode((string)$inv['token']))
            : null;

        $delivery = EmailService::sendFeeInvoice(
            $this->institutionId,
            $inv['student_email'],
            $inv['name'],
            $inv['title'],
            (float)$inv['total_amount'],
            $inv['due_date'],
            $inv['consumer_number'] ?: (int)$inv['id'],
            $institution['institution_name'] ?? 'Your Institution',
            $inv['roll_no'] ?? 'N/A',
            $invoiceUrl,
            ['business_type' => 'fee_invoice', 'business_id' => (string)$id]
        );

        if (empty($delivery['accepted'])) {
            return ['status' => 'error', 'message' => 'Invoice email was not dispatched: ' . ($delivery['message'] ?? $delivery['status'] ?? 'unknown delivery error')];
        }

        return ['status' => 'success', 'message' => "Invoice notification {$delivery['status']} for {$inv['student_email']}.", 'delivery' => $delivery];
    }

    public function resendInvoiceSMS(int $id, array $institution, ?array $smsSettings): array {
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

        $mode = $smsSettings['messaging_mode'] ?? 'sms';
        $queued = MessagingQueueService::enqueue(
            $this->conn,
            $this->institutionId,
            (int)$inv['student_id'],
            $target_contact,
            $msg,
            $mode,
            'fee',
            ['event_key' => 'fees', 'business_type' => 'fee_invoice', 'business_id' => (string)$id, 'template_key' => 'fees']
        );
        if (!empty($queued['success'])) {
            return ['status' => 'success', 'message' => !empty($queued['duplicate']) ? 'This fee notice is already queued.' : "Fee SMS notice queued for {$queued['phone']}."];
        }
        return ['status' => 'error', 'message' => $queued['message'] ?? 'Failed to enqueue SMS message.'];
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
            $stmt = $this->conn->prepare("SELECT total_amount, paid_amount, discount_amount, late_fee_applied FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
            $stmt->bind_param("ii", $id, $this->institutionId);
            $stmt->execute();
            $inv = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$inv) throw new Exception("Invoice not found");
            if ($inv['paid_amount'] > 0) throw new Exception("Cannot discount a partially or fully paid invoice.");
            if (isset($inv['discount_amount']) && $inv['discount_amount'] > 0) throw new Exception("A discount has already been applied to this invoice.");
            if (isset($inv['late_fee_applied']) && $inv['late_fee_applied'] == 1) throw new Exception("Cannot apply discount to an invoice with late fee penalties.");
            if ($amount >= $inv['total_amount']) throw new Exception("Discount cannot equal or exceed total invoice amount.");

            $new_total = $inv['total_amount'] - $amount;
            $upd = $this->conn->prepare("UPDATE fee_invoices SET total_amount = ?, discount_amount = ?, discount_reason = ? WHERE id = ? AND institution_id = ?");
            $upd->bind_param("ddsii", $new_total, $amount, $reason, $id, $this->institutionId);
            $upd->execute();
            $upd->close();
            $this->concessionService->allocateInvoiceDiscountToItems($id, $amount);

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_DISCOUNT_APPLIED", "Applied discount of $amount on invoice #$id. Reason: $reason");
            return ['status' => 'success', 'message' => 'Discount applied successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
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

    public function splitInvoice(int $id, int $parts, array $dueDates, string $userEmail, bool $hasActiveTransaction = false): array {
        if ($id <= 0 || $parts < 2 || $parts > 14) {
            return ['status' => 'error', 'message' => 'Invalid split parameters (2-14 installments allowed).'];
        }

        if (count($dueDates) !== $parts) {
            return ['status' => 'error', 'message' => "Exactly $parts due dates are required."];
        }

        foreach ($dueDates as $d) {
            $dObj = DateTime::createFromFormat('Y-m-d', $d);
            if (!$dObj || $dObj->format('Y-m-d') !== $d) {
                return ['status' => 'error', 'message' => "Invalid due date format: $d"];
            }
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

            if (!$inv) throw new Exception("Invoice not found");
            if ($inv['paid_amount'] > 0 || $inv['status'] === 'paid' || $inv['status'] === 'partial') {
                throw new Exception("Cannot split an invoice with existing payment records.");
            }
            $paymentStmt = $this->conn->prepare("SELECT 1 FROM fee_payments WHERE invoice_id = ? AND institution_id = ? LIMIT 1");
            $paymentStmt->bind_param('ii', $id, $this->institutionId);
            $paymentStmt->execute();
            $hasPaymentHistory = $paymentStmt->get_result()->num_rows > 0;
            $paymentStmt->close();
            if ($hasPaymentHistory) {
                throw new Exception("Cannot split an invoice with existing payment records.");
            }
            if (!empty($inv['installment_group_id'])) throw new Exception('This invoice is already part of an installment schedule.');
            if (!empty($inv['late_fee_applied'])) throw new Exception('Cannot split an invoice after a late fee has been applied.');

            $rollStmt = $this->conn->prepare("SELECT roll_no FROM students WHERE id = ? AND institution_id = ?");
            $rollStmt->bind_param("ii", $inv['student_id'], $this->institutionId);
            $rollStmt->execute();
            $studentRollNo = (string)($rollStmt->get_result()->fetch_assoc()['roll_no'] ?? '');
            $rollStmt->close();

            $itemStmt = $this->conn->prepare("SELECT fii.fee_plan_item_id, fii.fee_head_code, fii.fee_head_title, fii.category_type, fii.amount, fii.discount_amount, fii.sort_order, fpi.academic_year_no FROM fee_invoice_items fii LEFT JOIN fee_plan_items fpi ON fpi.id = fii.fee_plan_item_id WHERE fii.invoice_id = ? AND fii.institution_id = ? ORDER BY fii.sort_order, fii.id");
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
                $amountParts = self::splitMoney((float)$sourceItem['amount'], $parts);
                $discountParts = self::splitMoney((float)$sourceItem['discount_amount'], $parts);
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
            $academicYearNo = count($academicYears) === 1 ? (int)array_key_first($academicYears) : null;
            $baseTitle = preg_replace('/\s*\(Inst \d+\/\d+\)$/', '', $inv['title']);

            // Update original invoice to become Part 1
            $first_due = $dueDates[0] ?? $inv['due_date'];
            $first_title = $baseTitle . " (Inst 1/$parts)";

            $upd = $this->conn->prepare("UPDATE fee_invoices SET title = ?, total_amount = ?, discount_amount = ?, due_date = ?, installment_group_id = ?, installment_no = 1, installment_count = ?, academic_year_no = ? WHERE id = ? AND institution_id = ?");
            $upd->bind_param("sddsiiiii", $first_title, $partTotals[0], $partDiscounts[0], $first_due, $id, $parts, $academicYearNo, $id, $this->institutionId);
            $upd->execute();
            $upd->close();

            // Insert remainder parts
            $ins = $this->conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, installment_group_id, installment_no, installment_count, academic_year_no, title, due_date, total_amount, discount_amount, discount_reason, status, paid_amount, consumer_number, challan_sequence_no, token) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?, ?)");

            $invoiceIds = [$id];

            for ($i = 2; $i <= $parts; $i++) {
                $p_title = $baseTitle . " (Inst $i/$parts)";
                $p_due = $dueDates[$i - 1] ?? $inv['due_date'];
                $p_consumer = $this->nextRollVoucherNo((int)$inv['student_id'], $studentRollNo, $inv['session_id'] ?? $this->activeSessionId);
                $p_token = bin2hex(random_bytes(16));
                $p_challan_seq = $this->getNextChallanSequenceNo($inv['session_id'] ?? $this->activeSessionId);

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
                $ins->execute();
                $invoiceIds[] = (int)$this->conn->insert_id;
            }
            $ins->close();

            $deleteItems = $this->conn->prepare('DELETE FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ?');
            $deleteItems->bind_param('ii', $id, $this->institutionId);
            $deleteItems->execute();
            $deleteItems->close();
            $insertItem = $this->conn->prepare('INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_plan_item_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?)');
            foreach ($invoiceIds as $partIndex => $invoiceId) {
                foreach ($partItems[$partIndex] as $partItem) {
                    $planItemId = !empty($partItem['fee_plan_item_id']) ? (int)$partItem['fee_plan_item_id'] : null;
                    $headCode = $partItem['fee_head_code'] ?: null;
                    $sortOrder = (int)$partItem['sort_order'];
                    $insertItem->bind_param('iiisssddi', $this->institutionId, $invoiceId, $planItemId, $headCode, $partItem['fee_head_title'], $partItem['category_type'], $partItem['amount'], $partItem['discount_amount'], $sortOrder);
                    $insertItem->execute();
                }
            }
            $insertItem->close();

            if (!$hasActiveTransaction) {
                $this->conn->commit();
            }
            logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_SPLIT", "Split invoice #$id into $parts installments.");
            return ['status' => 'success', 'message' => "Invoice split into $parts installments successfully.", 'invoice_ids' => $invoiceIds];
        } catch (Throwable $e) {
            if (!$hasActiveTransaction) {
                $this->conn->rollback();
            }
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function scanLateFees(): array {
        try {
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
                  AND status != 'paid'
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
            return ['status' => 'error', 'message' => $e->getMessage()];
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

            if ($fee_type === 'percentage') {
                $upd_sql = "UPDATE fee_invoices
                            SET late_fee_amount = ROUND(total_amount * (? / 100), 2),
                                total_amount = total_amount + ROUND(total_amount * (? / 100), 2),
                                late_fee_applied = 1
                            WHERE institution_id = ?
                              AND (session_id = ? OR ? IS NULL)
                              AND status != 'paid'
                              AND paid_amount < total_amount
                              AND late_fee_applied = 0
                              AND DATE_ADD(due_date, INTERVAL ? DAY) < ?";
                $upd_stmt = $this->conn->prepare($upd_sql);
                $upd_stmt->bind_param("ddiiiis", $fee_val, $fee_val, $this->institutionId, $this->activeSessionId, $this->activeSessionId, $grace_days, $curr_date);
            } else {
                $upd_sql = "UPDATE fee_invoices
                            SET late_fee_amount = ?,
                                total_amount = total_amount + ?,
                                late_fee_applied = 1
                            WHERE institution_id = ?
                              AND (session_id = ? OR ? IS NULL)
                              AND status != 'paid'
                              AND paid_amount < total_amount
                              AND late_fee_applied = 0
                              AND DATE_ADD(due_date, INTERVAL ? DAY) < ?";
                $upd_stmt = $this->conn->prepare($upd_sql);
                $upd_stmt->bind_param("ddiiiis", $fee_val, $fee_val, $this->institutionId, $this->activeSessionId, $this->activeSessionId, $grace_days, $curr_date);
            }
            $upd_stmt->execute();
            $applied_count = $upd_stmt->affected_rows;
            $upd_stmt->close();

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "LATE_FEES_PROCESSED", "Processed automatic late fees on $applied_count overdue invoices.");
            return ['status' => 'success', 'message' => "Successfully applied late fee penalties to $applied_count overdue invoices."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to apply late fees: ' . $e->getMessage()];
        }
    }

    public function exportInvoicesCsv(array $filters): void {
        while (ob_get_level()) ob_end_clean();

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="invoices_export_' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-store, no-cache');
        header('Pragma: no-cache');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['ID', 'Reference', 'Session', 'Record Category', 'Student Name', 'Class', 'Technology/Program', 'Total Amount', 'Paid Amount', 'Status', 'Due Date', 'Created At']);

        $limit = max(1, min(10000, isset($filters['limit']) ? intval($filters['limit']) : 10000));
        $sanitize = function($val) {
            $str = (string)$val;
            if (preg_match('/^[=\+\-\@\t\r]/', $str)) {
                $str = "'" . $str;
            }
            return $str;
        };

        foreach ($this->getInvoicesForExport($filters, $limit) as $r) {
            fputcsv($output, [
                $r['id'],
                $sanitize($r['consumer_number'] ?? 'N/A'),
                $sanitize($r['session_name'] ?? 'N/A'),
                $sanitize($r['title']),
                $sanitize($r['student_name']),
                $sanitize($r['class_name']),
                $sanitize($r['prog_name']),
                number_format((float)$r['total_amount'], 2, '.', ''),
                number_format((float)$r['paid_amount'], 2, '.', ''),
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
        $f_type = in_array(($filters['f_type'] ?? 'all'), ['all', 'student_invoices', 'admission_forms', 'shift_transfer', 'technology_transfer', 'transfer'], true)
            ? ($filters['f_type'] ?? 'all')
            : 'all';

        $where_clauses = ["i.institution_id = ?"];
        $params = [$this->institutionId];
        $types = "i";

        if (!empty($f_sess) && $f_sess !== 'all') {
            $where_clauses[] = "i.session_id = ?";
            $params[] = intval($f_sess);
            $types .= "i";
        }

        if ($q_inv !== '') {
            $q_inv_escaped = str_replace(['%', '_'], ['\\%', '\\_'], $q_inv);
            $search_val = "%" . $q_inv_escaped . "%";
            $where_clauses[] = "(i.consumer_number LIKE ? OR s.name LIKE ? OR CAST(i.id AS CHAR) LIKE ? OR s.roll_no LIKE ?)";
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $types .= "ssss";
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
        }

        $valid_statuses = ['all', 'paid', 'unpaid', 'partial', 'overdue', 'cancelled', 'installments'];
        if (!in_array($f_status, $valid_statuses, true)) {
            return [];
        }

        if ($f_status === 'installments') {
            $where_clauses[] = "(
                COALESCE(i.installment_group_id, 0) > 0
                OR COALESCE(i.installment_count, 0) > 1
            )";
        } elseif (!empty($f_status) && $f_status !== 'all') {
            $where_clauses[] = "i.status = ?";
            $params[] = $f_status;
            $types .= "s";
        }

        $where_sql = " WHERE " . implode(" AND ", $where_clauses);

        $query = "SELECT i.id, i.consumer_number, sess.name as session_name, i.title, s.name as student_name, s.class_name,
                         COALESCE(t.name, d.name, 'N/A') as prog_name, i.total_amount, i.paid_amount, i.status, i.due_date, i.created_at
                  FROM fee_invoices i
                  JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                  LEFT JOIN academic_sessions sess ON i.session_id = sess.id AND sess.institution_id = i.institution_id
                  LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (
                      SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
                  )
                  LEFT JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
                  $where_sql
                  ORDER BY i.id DESC LIMIT ?";

        $limit = max(1, min(10000, $limit));
        $params[] = $limit;
        $types .= "i";

        $stmt = $this->conn->prepare($query);
        $invoices = [];
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        if (!in_array($f_type, ['shift_transfer', 'technology_transfer', 'transfer', 'student_invoices'], true) && in_array($f_status, ['all', '', 'paid', 'unpaid'], true)) {
            $voucherWhere = ["v.institution_id = ?"];
            $voucherParams = [$this->institutionId];
            $voucherTypes = "i";

            if (!empty($f_sess) && $f_sess !== 'all') {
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

            if (in_array($f_status, ['paid', 'unpaid'], true)) {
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

        return $invoices;
    }

    /**
     * Retrieve student portal fee invoices with class name and deduplication
     */
    public static function getStudentPortalInvoices(mysqli $conn, int $student_id, int $institution_id): array {
        $className = 'Class';
        $bread_stmt = $conn->prepare("SELECT class_name FROM students WHERE id = ? AND institution_id = ?");
        if ($bread_stmt) {
            $bread_stmt->bind_param("ii", $student_id, $institution_id);
            $bread_stmt->execute();
            $student_data = $bread_stmt->get_result()->fetch_assoc();
            $className = $student_data['class_name'] ?? 'Class';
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
                $key = 'INV_' . $row['id'];
                if (in_array($key, $seen_vouchers)) continue;
                $seen_vouchers[] = $key;
                $invoices[] = $row;
            }
            $stmt->close();
        }

        return [
            'class_name' => $className,
            'invoices'   => $invoices
        ];
    }
}
