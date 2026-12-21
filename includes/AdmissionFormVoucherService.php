<?php
/**
 * AdmissionFormVoucherService
 *
 * Pre-admission form fee vouchers. These are intentionally separate from
 * student fee invoices because the student record may not exist yet.
 */

require_once __DIR__ . '/FeePrintService.php';
require_once __DIR__ . '/FeeCatalogService.php';
require_once __DIR__ . '/url_helpers.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/PaymentMethodService.php';
require_once __DIR__ . '/DaybookService.php';
require_once __DIR__ . '/AuditEventService.php';
require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/AdmissionPaymentGateService.php';
require_once __DIR__ . '/FeeSettingsService.php';
require_once __DIR__ . '/FeeInvoiceService.php';
require_once __DIR__ . '/PaymentChannelPolicyService.php';
require_once __DIR__ . '/PaymentReferenceService.php';

class AdmissionFormVoucherService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $instTz;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $instTz = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->instTz = $instTz ?? new DateTimeZone('Asia/Karachi');
    }

    private function validatePaymentDate(?string $paymentDate): string {
        $today = new DateTimeImmutable('today', $this->instTz);
        $value = trim((string)$paymentDate);
        if ($value === '') return $today->format('Y-m-d');

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->instTz);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$parsed || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $parsed->format('Y-m-d') !== $value) {
            throw new DomainException('Received date must be a valid calendar date.');
        }
        if ($parsed > $today) {
            throw new DomainException('Received date cannot be in the future.');
        }
        return $value;
    }

    private function assertPaymentSourceMutable(int $voucherId, ?string $paymentMethod = null): void {
        if ($paymentMethod === 'online_gateway') {
            throw new DomainException('This admission form was paid from authenticated provider evidence and cannot be changed here. Use the dedicated audited provider correction workflow.');
        }

        $stmt = $this->conn->prepare("SELECT 1
            FROM admission_form_bank_claims c
            WHERE c.institution_id=? AND c.voucher_id=? AND c.status='verified'
            UNION ALL
            SELECT 1
            FROM fee_bank_scroll_rows br
            WHERE br.institution_id=? AND br.matched_admission_form_voucher_id=? AND br.match_status IN ('posted','resolved')
            LIMIT 1");
        if (!$stmt) throw new RuntimeException('Unable to verify the admission-form payment source.');
        $stmt->bind_param(
            'iiii',
            $this->institutionId,
            $voucherId,
            $this->institutionId,
            $voucherId
        );
        $stmt->execute();
        $finalEvidence = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if ($finalEvidence) {
            throw new DomainException('This admission-form payment is linked to final provider or bank evidence and cannot be changed here. Reverse the source through its dedicated audited workflow first.');
        }
    }

    private function buildListWhere(array $filters, string &$types, array &$params): array {
        $where = ['v.institution_id = ?'];
        $types = 'i';
        $params = [$this->institutionId];

        // Voucher numbers identify a record across sessions. An exact lookup must
        // also find a recovered record filed under a different session or status.
        $exactVoucher = strtoupper(trim((string)($filters['q'] ?? '')));
        if (preg_match('/^V-[0-9]{1,12}$/', $exactVoucher)) {
            $where[] = 'v.voucher_no = ?';
            $types .= 's';
            $params[] = $exactVoucher;
            return $where;
        }
        if (preg_match('/^F-[0-9]{5,}$/', $exactVoucher)) {
            $where[] = "EXISTS (SELECT 1 FROM emergency_receipts paper_search
                WHERE paper_search.institution_id = v.institution_id
                  AND paper_search.target_kind = 'form_voucher' AND paper_search.target_id = v.id
                  AND paper_search.status = 'reconciled' AND paper_search.receipt_code = ?)";
            $types .= 's';
            $params[] = $exactVoucher;
            return $where;
        }

        $status = trim((string)($filters['status'] ?? 'all'));
        if ($status !== '' && $status !== 'all' && in_array($status, ['unpaid', 'paid', 'cancelled'], true)) {
            $where[] = 'v.status = ?';
            $types .= 's';
            $params[] = $status;
        }

        $admissionStage = trim((string)($filters['admission_stage'] ?? 'all'));
        if ($admissionStage === 'ready_fee_setup') {
            $where[] = "v.status = 'paid' AND v.workflow_status = 'form_paid' AND (v.student_id IS NULL OR v.student_id = 0)";
        } elseif ($admissionStage === 'waitlisted') {
            $where[] = "v.workflow_status = 'waitlisted'";
        } elseif ($admissionStage === 'pending_payment') {
            $where[] = "v.workflow_status = 'provisional' AND EXISTS (SELECT 1 FROM students stage_student WHERE stage_student.id = v.student_id AND stage_student.institution_id = v.institution_id AND stage_student.status = 'pending_payment')";
        } elseif ($admissionStage === 'pending_confirmation') {
            $where[] = "v.workflow_status = 'provisional' AND EXISTS (SELECT 1 FROM students stage_student WHERE stage_student.id = v.student_id AND stage_student.institution_id = v.institution_id AND stage_student.status = 'pending_confirmation')";
        } elseif (in_array($admissionStage, ['converted', 'expired'], true)) {
            $where[] = 'v.workflow_status = ?';
            $types .= 's';
            $params[] = $admissionStage;
        }

        $lifecycleStatus = trim((string)($filters['lifecycle_status'] ?? 'all'));
        if ($lifecycleStatus !== '' && $lifecycleStatus !== 'all' && in_array($lifecycleStatus, ['active', 'completed', 'cancelled', 'dropped_out', 'transferred', 'frozen'], true)) {
            $where[] = "EXISTS (
                SELECT 1 FROM student_admissions sa_filter
                WHERE sa_filter.institution_id = v.institution_id
                  AND sa_filter.student_id = v.student_id
                  AND (v.session_id IS NULL OR sa_filter.academic_session_id = v.session_id)
                  AND sa_filter.status = ?
            )";
            $types .= 's';
            $params[] = $lifecycleStatus;
        }

        $origin = trim((string)($filters['origin'] ?? 'all'));
        if ($origin === 'historical') {
            $where[] = 'v.is_historical = 1';
        } elseif ($origin === 'current') {
            $where[] = 'v.is_historical = 0';
        }

        $sessionId = (int)($filters['session_id'] ?? 0);
        if ($sessionId > 0) {
            $where[] = 'v.session_id = ?';
            $types .= 'i';
            $params[] = $sessionId;
        }

        $technologyId = (int)($filters['technology_id'] ?? 0);
        if ($technologyId > 0) {
            $where[] = 'v.technology_id = ?';
            $types .= 'i';
            $params[] = $technologyId;
        } else {
            $departmentId = (int)($filters['department_id'] ?? 0);
            if ($departmentId > 0) {
                $where[] = 'EXISTS (
                    SELECT 1 FROM technologies filter_technology
                    WHERE filter_technology.id = v.technology_id
                      AND filter_technology.dept_id = ?
                )';
                $types .= 'i';
                $params[] = $departmentId;
            }
        }

        $dateFrom = $this->safeDate((string)($filters['date_from'] ?? ''), '');
        if ($dateFrom !== '') {
            $where[] = 'v.issue_date >= ?';
            $types .= 's';
            $params[] = $dateFrom;
        }

        $dateTo = $this->safeDate((string)($filters['date_to'] ?? ''), '');
        if ($dateTo !== '') {
            $where[] = 'v.issue_date <= ?';
            $types .= 's';
            $params[] = $dateTo;
        }

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
            $similarNamePattern = null;
            if (preg_match('/^[A-Za-z ]{5,60}$/D', $q) && preg_match('/[A-Za-z]{5}/', $q)) {
                $collapsed = preg_replace('/([a-z])\1+/i', '$1', strtolower($q));
                $similarNamePattern = str_replace(' ', '[[:space:]]+', preg_replace('/[a-z]/', '$0+', preg_replace('/ +/', ' ', $collapsed)));
            }
            $where[] = '(v.voucher_no LIKE ? OR v.legacy_form_no LIKE ? OR v.candidate_name LIKE ? OR v.candidate_name_at_issue LIKE ? OR v.father_name LIKE ? OR v.phone LIKE ?
                OR EXISTS (
                    SELECT 1 FROM students search_student
                    WHERE search_student.id = v.student_id
                      AND search_student.institution_id = v.institution_id
                      AND (search_student.name LIKE ? OR search_student.roll_no LIKE ?)
                )' . ($similarNamePattern !== null ? ' OR LOWER(v.candidate_name) REGEXP ? OR LOWER(v.candidate_name_at_issue) REGEXP ?
                OR EXISTS (SELECT 1 FROM students similar_student WHERE similar_student.id = v.student_id
                    AND similar_student.institution_id = v.institution_id AND LOWER(similar_student.name) REGEXP ?)' : '') . ')';
            $types .= 'ssssssss';
            array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
            if ($similarNamePattern !== null) {
                $types .= 'sss';
                array_push($params, $similarNamePattern, $similarNamePattern, $similarNamePattern);
            }
        }

        return $where;
    }

    public function count(array $filters = []): int {
        $types = '';
        $params = [];
        $where = $this->buildListWhere($filters, $types, $params);

        $sql = "SELECT COUNT(*) AS total
                FROM admission_form_vouchers v
                LEFT JOIN technologies t ON t.id = v.technology_id
                LEFT JOIN departments td ON td.id = t.dept_id AND td.institution_id = v.institution_id
                WHERE " . implode(' AND ', $where);
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $total = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        return $total;
    }

    public function countAccountingExceptions(): int {
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS total FROM admission_form_vouchers v
            WHERE v.institution_id = ? AND v.status = 'paid' AND v.is_historical = 0
              AND NOT EXISTS (SELECT 1 FROM accounting_vouchers av
                  WHERE av.institution_id = v.institution_id AND av.source_module = 'admission_form_voucher'
                    AND av.source_id = v.id AND av.status = 'posted')");
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $total = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        return $total;
    }

    public function getStageSummary(array $filters = []): array {
        $filters['admission_stage'] = 'all';
        $types = '';
        $params = [];
        $where = $this->buildListWhere($filters, $types, $params);

        $sql = "SELECT
                    COUNT(*) AS total,
                    COALESCE(SUM(v.status = 'paid' AND v.workflow_status = 'form_paid' AND (v.student_id IS NULL OR v.student_id = 0)), 0) AS ready_fee_setup,
                    COALESCE(SUM(v.workflow_status = 'provisional' AND stage_student.status = 'pending_payment'), 0) AS pending_payment,
                    COALESCE(SUM(v.workflow_status = 'provisional' AND stage_student.status = 'pending_confirmation'), 0) AS pending_confirmation,
                    COALESCE(SUM(v.workflow_status = 'converted'), 0) AS converted
                FROM admission_form_vouchers v
                LEFT JOIN students stage_student
                  ON stage_student.id = v.student_id
                 AND stage_student.institution_id = v.institution_id
                WHERE " . implode(' AND ', $where);
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return ['total' => 0, 'ready_fee_setup' => 0, 'pending_payment' => 0, 'pending_confirmation' => 0, 'converted' => 0];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $summary = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        return array_map('intval', [
            'total' => $summary['total'] ?? 0,
            'ready_fee_setup' => $summary['ready_fee_setup'] ?? 0,
            'pending_payment' => $summary['pending_payment'] ?? 0,
            'pending_confirmation' => $summary['pending_confirmation'] ?? 0,
            'converted' => $summary['converted'] ?? 0,
        ]);
    }

    public function list(array $filters = [], int $page = 1, int $limit = 300, ?int $offsetOverride = null): array {
        $types = '';
        $params = [];
        $where = $this->buildListWhere($filters, $types, $params);

        $page = max(1, $page);
        $limit = max(1, min(2000, $limit));
        $offset = $offsetOverride === null ? (($page - 1) * $limit) : max(0, $offsetOverride);

        $sql = "SELECT v.*, s.session_name, CASE WHEN td.id IS NULL THEN NULL ELSE t.name END AS technology_name,
                        (SELECT paper.receipt_code FROM emergency_receipts paper
                         WHERE paper.institution_id = v.institution_id AND paper.target_kind = 'form_voucher'
                           AND paper.target_id = v.id AND paper.status = 'reconciled'
                         ORDER BY paper.id DESC LIMIT 1) AS paper_receipt_code,
                        EXISTS (SELECT 1 FROM accounting_vouchers av
                                WHERE av.institution_id = v.institution_id
                                  AND av.source_module = 'admission_form_voucher'
                                  AND av.source_id = v.id AND av.status = 'posted') AS accounting_posted,
                        st.name AS linked_student_name, st.roll_no AS linked_roll_no,
                        st.status AS linked_student_status,
                        sa.status AS linked_admission_status,
                        sa.roll_number AS linked_admission_roll_no,
                        sa.cancellation_date AS linked_cancellation_date,
                        sa.cancellation_reason AS linked_cancellation_reason,
                        sa.seat_reserved_until,
                        fe.status AS exemption_status,
                        fe.authority_reference AS exemption_request_number,
                        fe.requested_concession_type AS concession_request_type,
                        fe.requested_fee_scope AS concession_request_scope,
                        EXISTS (
                            SELECT 1
                            FROM admission_form_voucher_reissues avr
                            WHERE avr.institution_id = v.institution_id
                              AND avr.voucher_id = v.id
                        ) AS has_reissue_history,
                        (SELECT GROUP_CONCAT(u.name ORDER BY u.name SEPARATOR ', ')
                         FROM fee_exemption_assignees fea
                         INNER JOIN users u ON u.id = fea.approver_user_id AND u.institution_id = fea.institution_id
                         WHERE fea.exemption_id = fe.id AND fea.institution_id = fe.institution_id AND fea.assignment_status = 'pending'
                        ) AS assigned_approver_names,
                        CASE WHEN v.workflow_status = 'waitlisted' THEN (
                            SELECT COUNT(*)
                            FROM admission_form_vouchers w
                            WHERE w.institution_id = v.institution_id
                              AND w.session_id = v.session_id
                              AND w.technology_id = v.technology_id
                              AND w.status = 'paid'
                              AND w.workflow_status = 'waitlisted'
                              AND w.waitlisted_at IS NOT NULL
                              AND (w.student_id IS NULL OR w.student_id = 0)
                              AND (w.waitlisted_at < v.waitlisted_at OR (w.waitlisted_at = v.waitlisted_at AND w.id <= v.id))
                        ) ELSE NULL END AS waitlist_position
                FROM admission_form_vouchers v
                LEFT JOIN academic_sessions s ON s.id = v.session_id AND s.institution_id = v.institution_id
                LEFT JOIN technologies t ON t.id = v.technology_id
                LEFT JOIN departments td ON td.id = t.dept_id AND td.institution_id = v.institution_id
                LEFT JOIN students st ON st.id = v.student_id AND st.institution_id = v.institution_id
                LEFT JOIN student_admissions sa
                  ON sa.id = (
                      SELECT sa2.id
                      FROM student_admissions sa2
                      WHERE sa2.institution_id = v.institution_id
                        AND sa2.student_id = v.student_id
                        AND (v.session_id IS NULL OR sa2.academic_session_id = v.session_id)
                      ORDER BY (sa2.status IN ('pending_payment','pending_confirmation','active')) DESC, sa2.id DESC
                      LIMIT 1
                 )
                 AND sa.institution_id = v.institution_id
                LEFT JOIN fee_exemptions fe
                  ON fe.institution_id = v.institution_id
                 AND fe.student_id = v.student_id
                 AND fe.session_id = v.session_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY v.id DESC
                LIMIT ? OFFSET ?";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $types .= 'ii';
        $params[] = $limit;
        $params[] = $offset;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $provisionalStudentIds = [];
        foreach ($rows as $row) {
            if (($row['workflow_status'] ?? '') === 'provisional' && (int)($row['student_id'] ?? 0) > 0) {
                $provisionalStudentIds[] = (int)$row['student_id'];
            }
        }
        if ($provisionalStudentIds) {
            $eligibilityByStudent = (new AdmissionPaymentGateService(
                $this->conn,
                $this->institutionId,
                $this->instTz
            ))->getEligibilityForStudents($provisionalStudentIds);
            foreach ($rows as &$row) {
                $studentId = (int)($row['student_id'] ?? 0);
                if (($row['workflow_status'] ?? '') !== 'provisional' || !isset($eligibilityByStudent[$studentId])) {
                    continue;
                }
                $eligibility = $eligibilityByStudent[$studentId];
                $row['provisional_payment_complete'] = !empty($eligibility['eligible']);
                $row['provisional_requirements_configured'] = !empty($eligibility['requirements_configured']);
                $row['provisional_admission_paid'] = !empty($eligibility['admission_paid']);
                $row['provisional_admission_installments'] = !empty($eligibility['admission_installments']);
                $row['provisional_tuition_held'] = !empty($eligibility['tuition_held']);
                $row['provisional_tuition_first_paid'] = !empty($eligibility['tuition_first_paid']);
                $row['provisional_fee_summary'] = is_array($eligibility['fee_summary'] ?? null)
                    ? $eligibility['fee_summary']
                    : [];
                $row['provisional_next_invoice'] = is_array($eligibility['next_invoice'] ?? null)
                    ? $eligibility['next_invoice']
                    : null;
                $row['provisional_challan_tokens'] = array_values(array_filter(array_map(
                    'strval',
                    $eligibility['challan_tokens'] ?? []
                )));
            }
            unset($row);
        }

        $confirmedStudentIds = [];
        foreach ($rows as $row) {
            if (($row['workflow_status'] ?? '') === 'converted' && (int)($row['student_id'] ?? 0) > 0) {
                $confirmedStudentIds[] = (int)$row['student_id'];
            }
        }
        if ($confirmedStudentIds) {
            $feeSummaries = $this->getConfirmedFeeSummaries($confirmedStudentIds);
            foreach ($rows as &$row) {
                $key = (int)($row['student_id'] ?? 0) . ':' . (int)($row['session_id'] ?? 0);
                if (($row['workflow_status'] ?? '') === 'converted' && isset($feeSummaries[$key])) {
                    $row['confirmed_fee_summary'] = $feeSummaries[$key];
                }
            }
            unset($row);
        }
        return $rows;
    }

    private function getConfirmedFeeSummaries(array $studentIds): array {
        $studentIds = array_values(array_unique(array_map('intval', $studentIds)));
        if (!$studentIds) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $summaries = [];

        $contractStmt = $this->conn->prepare("SELECT a.id, a.student_id, a.session_id, a.contract_net_amount
            FROM student_fee_plan_assignments a
            WHERE a.institution_id = ?
              AND a.student_id IN ({$placeholders})
              AND a.status = 'active'
              AND a.contract_net_amount IS NOT NULL");
        if ($contractStmt) {
            $params = array_merge([$this->institutionId], $studentIds);
            $contractStmt->bind_param('i' . str_repeat('i', count($studentIds)), ...$params);
            $contractStmt->execute();
            $assignments = $contractStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $contractStmt->close();

            $assignmentKeys = [];
            foreach ($assignments as $assignment) {
                $assignmentId = (int)$assignment['id'];
                $key = (int)$assignment['student_id'] . ':' . (int)$assignment['session_id'];
                $assignmentKeys[$assignmentId] = $key;
                if (!isset($summaries[$key])) {
                    $summaries[$key] = ['academic_total' => 0.0, 'paid_total' => 0.0, 'outstanding_total' => 0.0];
                }
                $summaries[$key]['academic_total'] += (float)$assignment['contract_net_amount'];
            }

            if ($assignmentKeys) {
                $assignmentIds = array_keys($assignmentKeys);
                $assignmentPlaceholders = implode(',', array_fill(0, count($assignmentIds), '?'));
                $paymentStmt = $this->conn->prepare("SELECT payment_rows.fee_assignment_id, SUM(payment_rows.paid_amount) AS paid_total
                    FROM (
                        SELECT fi.fee_assignment_id, fi.paid_amount
                        FROM fee_invoices fi
                        WHERE fi.institution_id = ?
                          AND fi.fee_assignment_id IN ({$assignmentPlaceholders})
                          AND fi.status NOT IN ('cancelled','exempted')
                        UNION ALL
                        SELECT fii.fee_assignment_id, fii.paid_amount
                        FROM fee_invoice_items fii
                        JOIN fee_invoices legacy
                          ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                        WHERE fii.institution_id = ?
                          AND fii.fee_assignment_id IN ({$assignmentPlaceholders})
                          AND legacy.fee_assignment_id IS NULL
                          AND legacy.status NOT IN ('cancelled','exempted')
                    ) payment_rows
                    GROUP BY payment_rows.fee_assignment_id");
                if ($paymentStmt) {
                    $paymentParams = array_merge([$this->institutionId], $assignmentIds, [$this->institutionId], $assignmentIds);
                    $paymentTypes = 'i' . str_repeat('i', count($assignmentIds)) . 'i' . str_repeat('i', count($assignmentIds));
                    $paymentStmt->bind_param($paymentTypes, ...$paymentParams);
                    if ($paymentStmt->execute()) {
                        foreach ($paymentStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $payment) {
                            $key = $assignmentKeys[(int)$payment['fee_assignment_id']] ?? null;
                            if ($key !== null) {
                                $summaries[$key]['paid_total'] += (float)$payment['paid_total'];
                            }
                        }
                    } else {
                        $summaries = [];
                    }
                    $paymentStmt->close();
                } else {
                    $summaries = [];
                }
            }

            foreach ($summaries as &$summary) {
                $summary['outstanding_total'] = max(0.0, $summary['academic_total'] - $summary['paid_total']);
            }
            unset($summary);
        }

        $stmt = $this->conn->prepare("
            SELECT fi.student_id, fi.session_id,
                   SUM(fi.total_amount) AS academic_total,
                   SUM(fi.paid_amount) AS paid_total,
                   SUM(GREATEST(0, fi.total_amount - fi.paid_amount)) AS outstanding_total
            FROM fee_invoices fi
            LEFT JOIN fee_plans fp
              ON fp.id = fi.fee_plan_id
             AND fp.institution_id = fi.institution_id
            WHERE fi.institution_id = ?
              AND fi.student_id IN ({$placeholders})
              AND fi.status != 'cancelled'
              AND (
                    fp.plan_type IN ('admission', 'tuition', 'monthly', 'scholarship')
                    OR EXISTS (
                        SELECT 1
                        FROM fee_invoice_items fii
                        WHERE fii.institution_id = fi.institution_id
                          AND fii.invoice_id = fi.id
                          AND fii.category_type = 'tuition_academic'
                    )
              )
            GROUP BY fi.student_id, fi.session_id
        ");
        if (!$stmt) {
            return [];
        }
        $params = array_merge([$this->institutionId], $studentIds);
        $stmt->bind_param('i' . str_repeat('i', count($studentIds)), ...$params);
        $stmt->execute();
        $summaryRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($summaryRows as $summary) {
            $key = (int)$summary['student_id'] . ':' . (int)$summary['session_id'];
            if (isset($summaries[$key])) continue;
            $summaries[$key] = [
                'academic_total' => (float)$summary['academic_total'],
                'paid_total' => (float)$summary['paid_total'],
                'outstanding_total' => (float)$summary['outstanding_total'],
            ];
        }
        return $summaries;
    }

    public function getFilterOptions(): array {
        $sessions = [];
        $stmt = $this->conn->prepare("SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        if ($stmt) {
            $stmt->bind_param("i", $this->institutionId);
            $stmt->execute();
            $sessions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        $technologies = [];
        $stmt = $this->conn->prepare("SELECT t.id, t.name FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE d.institution_id = ? ORDER BY t.name ASC");
        if ($stmt) {
            $stmt->bind_param("i", $this->institutionId);
            $stmt->execute();
            $technologies = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        return ['sessions' => $sessions, 'technologies' => $technologies];
    }

    public function getDefaultFormFee(): float {
        $catalog = new FeeCatalogService($this->conn, $this->institutionId);
        $templateAmount = $catalog->getOneOffTemplateAmount(['admission', 'form'], ['ADMISSION']);
        if ($templateAmount !== null && $templateAmount > 0) {
            return $templateAmount;
        }

        $stmt = $this->conn->prepare("SELECT registration_fee FROM institutions WHERE id = ?");
        if (!$stmt) {
            return 1000.00;
        }
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        $fee = (float)($row['registration_fee'] ?? 0);
        return $fee > 0 ? $fee : 1000.00;
    }

    private function allocateVoucherNo(?int $sessionId, string $issueDate, int $recordId): string {
        $sequence = (new FeeInvoiceService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz))
            ->getNextChallanSequenceNo($sessionId);
        $stmt = $this->conn->prepare('SELECT challan_serial_pattern FROM institutions WHERE id = ?');
        if (!$stmt) {
            throw new RuntimeException('Unable to load the configured voucher-number pattern.');
        }
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $pattern = trim((string)($stmt->get_result()->fetch_assoc()['challan_serial_pattern'] ?? ''));
        $stmt->close();
        if ($pattern === '') {
            return 'AF-' . str_pad((string)$recordId, 5, '0', STR_PAD_LEFT);
        }
        $voucherNo = FeePrintService::formatChallanSerial([
            'id' => $recordId,
            'issue_date' => $issueDate,
            'challan_sequence_no' => $sequence,
        ], $pattern);
        if ($voucherNo === '' || str_contains($voucherNo, '{')) {
            throw new RuntimeException('The configured voucher-number pattern could not be resolved.');
        }
        return $voucherNo;
    }

    private function normalizeRecoveryVoucherInput(array $data): array {
        $input = [
            'number' => strtoupper(trim((string)($data['voucher_no'] ?? ''))),
            'name' => trim((string)($data['candidate_name'] ?? '')),
            'father' => trim((string)($data['father_name'] ?? '')),
            'reference' => trim((string)($data['evidence_reference'] ?? '')),
            'reason' => trim((string)($data['reason'] ?? '')),
            'session_id' => (int)($data['session_id'] ?? 0),
            'technology_id' => (int)($data['technology_id'] ?? 0),
            'amount' => filter_var($data['amount'] ?? null, FILTER_VALIDATE_FLOAT),
            'issue_date' => trim((string)($data['issue_date'] ?? '')),
            'due_date' => trim((string)($data['due_date'] ?? '')),
        ];
        $input['technology_id'] = $input['technology_id'] > 0 ? $input['technology_id'] : null;
        if (!preg_match('/^V-[0-9]{1,12}$/', $input['number']) || $input['name'] === '' || mb_strlen($input['name']) > 150
            || mb_strlen($input['father']) > 150 || $input['reference'] === '' || mb_strlen($input['reference']) > 100
            || mb_strlen($input['reason']) < 10 || mb_strlen($input['reason']) > 500 || $input['amount'] === false || $input['amount'] <= 0
            || !$this->belongsToInstitution('academic_sessions', $input['session_id'])
            || ($input['technology_id'] !== null && !$this->technologyBelongsToInstitution($input['technology_id']))) {
            throw new DomainException('Enter the printed voucher, candidate, amount, session, evidence reference and correction reason.');
        }
        foreach ([$input['issue_date'], $input['due_date']] as $date) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $this->instTz);
            if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                throw new DomainException('Enter valid issue and due dates from the paper voucher.');
            }
        }
        if ($input['due_date'] < $input['issue_date'] || $input['issue_date'] > (new DateTimeImmutable('today', $this->instTz))->format('Y-m-d')) {
            throw new DomainException('Check the original issue and due dates.');
        }
        return $input;
    }

    public function create(array $data, string $createdBy): array {
        $candidateName = substr(trim((string)($data['candidate_name'] ?? '')), 0, 150);
        if ($candidateName === '') {
            return ['status' => 'error', 'message' => 'Candidate name is required.'];
        }

        $fatherName = substr(trim((string)($data['father_name'] ?? '')), 0, 150);
        $phone = substr(trim((string)($data['phone'] ?? '')), 0, 40);
        $email = strtolower(substr(trim((string)($data['email'] ?? '')), 0, 255));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'error', 'message' => 'Enter a valid candidate email or leave it blank.'];
        }
        $notes = substr(trim((string)($data['notes'] ?? '')), 0, 255);
        $amount = round($this->getDefaultFormFee(), 2);
        if ($amount <= 0) {
            return ['status' => 'error', 'message' => 'Voucher amount must be greater than zero.'];
        }
        if ($amount > 100000) {
            return ['status' => 'error', 'message' => 'Voucher amount is too high. Please check the amount.'];
        }

        $sessionId = (int)($data['session_id'] ?? 0);
        if ($sessionId <= 0) {
            $sessionId = $this->activeSessionId ?: null;
        }
        $technologyId = (int)($data['technology_id'] ?? 0);
        $technologyId = $technologyId > 0 ? $technologyId : null;
        if ($technologyId === null) {
            return ['status' => 'error', 'message' => 'Technology / Program is required for admission form vouchers.'];
        }

        if ($sessionId !== null && !$this->belongsToInstitution('academic_sessions', $sessionId)) {
            return ['status' => 'error', 'message' => 'Invalid academic session.'];
        }
        if ($technologyId !== null && !$this->technologyBelongsToInstitution($technologyId)) {
            return ['status' => 'error', 'message' => 'Invalid technology/program.'];
        }

        $issueDate = $this->safeDate($data['issue_date'] ?? '', (new DateTime('now', $this->instTz))->format('Y-m-d'));
        $dueDateDefault = (new FeeSettingsService($this->conn, $this->institutionId))
            ->getDueDateDefaults($this->instTz)['admission_form_voucher_due_date'];
        $dueDate = $dueDateDefault;
        $token = bin2hex(random_bytes(24));

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("INSERT INTO admission_form_vouchers
                (institution_id, session_id, technology_id, voucher_no, token, candidate_name, candidate_name_at_issue, father_name, phone, email, amount, paid_amount, status, issue_date, due_date, notes, created_by)
                VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, 0, 'unpaid', ?, ?, ?, ?)");
            if (!$stmt) {
                throw new RuntimeException($this->conn->error);
            }
            $stmt->bind_param(
                "iiissssssdssss",
                $this->institutionId,
                $sessionId,
                $technologyId,
                $token,
                $candidateName,
                $candidateName,
                $fatherName,
                $phone,
                $email,
                $amount,
                $issueDate,
                $dueDate,
                $notes,
                $createdBy
            );
            if (!$stmt->execute()) {
                throw new RuntimeException($stmt->error);
            }
            $id = (int)$stmt->insert_id;
            $stmt->close();

            $voucherNo = '';
            for ($attempt = 0; $attempt < 100; $attempt++) {
                $candidate = $this->allocateVoucherNo($sessionId, $issueDate, $id);
                $numberCheck = $this->conn->prepare('SELECT 1 FROM admission_form_vouchers WHERE institution_id = ? AND voucher_no = ? LIMIT 1');
                if (!$numberCheck) {
                    throw new RuntimeException($this->conn->error);
                }
                $numberCheck->bind_param('is', $this->institutionId, $candidate);
                $numberCheck->execute();
                $alreadyUsed = (bool)$numberCheck->get_result()->fetch_row();
                $numberCheck->close();
                if (!$alreadyUsed) {
                    $voucherNo = $candidate;
                    break;
                }
            }
            if ($voucherNo === '') {
                throw new RuntimeException('Unable to allocate an unused admission form voucher number.');
            }
            $upd = $this->conn->prepare("UPDATE admission_form_vouchers SET voucher_no = ? WHERE id = ? AND institution_id = ?");
            if (!$upd) {
                throw new RuntimeException($this->conn->error);
            }
            $upd->bind_param("sii", $voucherNo, $id, $this->institutionId);
            if (!$upd->execute()) {
                throw new RuntimeException($upd->error);
            }
            $upd->close();

            if (!logAdminAction($this->conn, $this->institutionId, $createdBy, 'ADMISSION_FORM_VOUCHER_CREATE', "Created admission form voucher {$voucherNo} for {$candidateName} (Amount: {$amount})")) {
                throw new RuntimeException('Unable to record voucher creation audit.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit admission form voucher.');
            return ['status' => 'success', 'message' => 'Admission form voucher created.', 'id' => $id, 'voucher_no' => $voucherNo, 'token' => $token];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Admission form voucher create failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to create admission form voucher.'];
        }
    }

    /** Restore the printed identity of a deleted form voucher as a locked historical record. */
    public function recoverDeleted(array $data, string $actor): array {
        try {
            $input = $this->normalizeRecoveryVoucherInput($data);
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
        ['number' => $number, 'name' => $name, 'father' => $father, 'reference' => $reference,
            'reason' => $reason, 'session_id' => $sessionId, 'technology_id' => $technologyId,
            'amount' => $amount, 'issue_date' => $issueDate, 'due_date' => $dueDate] = $input;

        $this->conn->begin_transaction();
        try {
            $check = $this->conn->prepare('SELECT id FROM admission_form_vouchers WHERE institution_id = ? AND voucher_no = ? LIMIT 1 FOR UPDATE');
            $check->bind_param('is', $this->institutionId, $number);
            $check->execute();
            $existing = $check->get_result()->fetch_assoc();
            $check->close();
            if ($existing) throw new DomainException('That voucher number already exists. No record was changed.');

            $prefix = 'Created admission form voucher ' . $number . ' for ';
            $createLike = $prefix . '%';
            $create = $this->conn->prepare("SELECT id, details, created_at FROM admin_logs WHERE institution_id = ? AND action = 'ADMISSION_FORM_VOUCHER_CREATE' AND details LIKE ? ORDER BY id DESC LIMIT 1");
            $create->bind_param('is', $this->institutionId, $createLike);
            $create->execute();
            $creation = $create->get_result()->fetch_assoc();
            $create->close();
            $deletePrefix = 'Deleted unpaid admission form voucher ' . $number . ' for ';
            $deleteLike = $deletePrefix . '%';
            $delete = $this->conn->prepare("SELECT id, details, created_at FROM admin_logs WHERE institution_id = ? AND action = 'ADMISSION_FORM_VOUCHER_DELETE' AND details LIKE ? ORDER BY id DESC LIMIT 1");
            $delete->bind_param('is', $this->institutionId, $deleteLike);
            $delete->execute();
            $deletion = $delete->get_result()->fetch_assoc();
            $delete->close();
            if (!$creation || !$deletion || (int)$deletion['id'] <= (int)$creation['id']) {
                throw new DomainException('The original creation and deletion audit trail could not be verified.');
            }
            $details = (string)$creation['details'];
            if (!str_starts_with($details, $prefix) || !preg_match('/^(.+) \(Amount: ([0-9]+(?:\.[0-9]+)?)\)$/', substr($details, strlen($prefix)), $matches)
                || strcasecmp(trim($matches[1]), $name) !== 0 || abs((float)$matches[2] - (float)$amount) > 0.009) {
                throw new DomainException('Candidate name or amount does not match the original creation audit.');
            }
            if (!str_starts_with((string)$deletion['details'], $deletePrefix)
                || strcasecmp(trim(rtrim(substr((string)$deletion['details'], strlen($deletePrefix)), '.')), $name) !== 0) {
                throw new DomainException('Candidate name does not match the deletion audit.');
            }
            $token = bin2hex(random_bytes(24));
            $notes = mb_substr('Recovered historical record; evidence: ' . $reference, 0, 255);
            $auditId = (int)$deletion['id'];
            $insert = $this->conn->prepare("INSERT INTO admission_form_vouchers
                (institution_id, session_id, technology_id, voucher_no, token, candidate_name, candidate_name_at_issue,
                 father_name, amount, issue_date, due_date, notes, legacy_source, legacy_record_no, is_historical,
                 status, workflow_status, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'deleted_voucher_recovery', ?, 1, 'cancelled', 'cancelled', ?)");
            $insert->bind_param('iiisssssdsssis', $this->institutionId, $sessionId, $technologyId, $number, $token,
                $name, $name, $father, $amount, $issueDate, $dueDate, $notes, $auditId, $actor);
            if (!$insert->execute()) throw new RuntimeException($insert->error);
            $newId = (int)$insert->insert_id;
            $insert->close();
            $audit = "Recovered deleted voucher {$number} as locked historical record ID {$newId}; original create log {$creation['id']}, delete log {$auditId}; evidence {$reference}; reason {$reason}. No payment or accounting entry restored.";
            if (!logAdminAction($this->conn, $this->institutionId, $actor, 'ADMISSION_FORM_VOUCHER_RECOVER', $audit)) {
                throw new RuntimeException('Recovery audit could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Recovery could not be committed.');
            return ['status' => 'success', 'message' => "Voucher {$number} was recovered as a cancelled historical record in the selected session. Search its exact number to find it. Payment still needs separate reconciliation.", 'id' => $newId];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ($e instanceof DomainException) return ['status' => 'error', 'message' => $e->getMessage()];
            error_log('Deleted form voucher recovery failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to recover this voucher. Check its number and audit trail.'];
        }
    }

    /** Recover the printed identity, then verify a retained receipt only when requested. */
    public function recoverDeletedWithPayment(array $data, string $actor, int $actorId): array {
        $paymentState = (string)($data['payment_state'] ?? 'unverified');
        if (!in_array($paymentState, ['unverified', 'paid'], true)) {
            return ['status' => 'error', 'message' => 'Choose whether the original payment is verified.'];
        }
        if ($paymentState === 'paid') {
            $reference = trim((string)($data['deposit_reference'] ?? ''));
            $reason = trim((string)($data['payment_reason'] ?? ''));
            if (mb_strlen($reference) < 5 || mb_strlen($reference) > 100
                || mb_strlen($reason) < 10 || mb_strlen($reason) > 500
                || !PaymentMethodService::isAllowed(PaymentMethodService::normalize((string)($data['payment_method'] ?? '')))
                || ($data['retained_confirmed'] ?? '') !== '1') {
                return ['status' => 'error', 'message' => 'Enter the original payment details and confirm Finance verified the retained money.'];
            }
            try {
                $this->validatePaymentDate((string)($data['received_date'] ?? ''));
            } catch (DomainException $error) {
                return ['status' => 'error', 'message' => $error->getMessage()];
            }
        }
        $recovered = $this->recoverDeleted($data, $actor);
        if (($recovered['status'] ?? '') !== 'success' || $paymentState !== 'paid') return $recovered;

        $result = $this->reconcileRecoveredPayment((int)$recovered['id'], [
            'deposit_reference' => $data['deposit_reference'] ?? '',
            'received_date' => $data['received_date'] ?? '',
            'payment_method' => $data['payment_method'] ?? '',
            'reason' => $data['payment_reason'] ?? '',
            'retained_confirmed' => $data['retained_confirmed'] ?? '',
        ], $actor, $actorId);
        if (($result['status'] ?? '') !== 'success') {
            return ['status' => 'error', 'id' => $recovered['id'], 'message' =>
                'Voucher recovered as a locked record, but payment remains unverified: ' . ($result['message'] ?? 'Finance review is required.')];
        }
        return ['status' => 'success', 'id' => $recovered['id'], 'message' =>
            "Voucher {$data['voucher_no']} recovered and its original receipt reconciled. It remains locked from collection and admission."];
    }

    /** Reconstruct a paid voucher lost after a verified database restore, without weakening deleted-record recovery. */
    public function recoverDatabaseRestorePaid(array $data, string $actor, int $actorId): array {
        if ($actorId <= 0 || ($data['retained_confirmed'] ?? '') !== '1') {
            return ['status' => 'error', 'message' => 'Finance must verify the retained payment before disaster recovery.'];
        }
        try {
            $input = $this->normalizeRecoveryVoucherInput($data);
            $receivedDate = $this->validatePaymentDate((string)($data['received_date'] ?? ''));
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
        if ($input['technology_id'] === null) {
            return ['status' => 'error', 'message' => 'Select the verified program for an admission-eligible recovery.'];
        }
        $paymentReference = trim((string)($data['deposit_reference'] ?? ''));
        $paymentReason = trim((string)($data['payment_reason'] ?? ''));
        $method = PaymentMethodService::normalize((string)($data['payment_method'] ?? ''));
        if (mb_strlen($paymentReference) < 5 || mb_strlen($paymentReference) > 100
            || mb_strlen($paymentReason) < 10 || mb_strlen($paymentReason) > 500
            || !PaymentMethodService::isAllowed($method) || $method === 'online_gateway') {
            return ['status' => 'error', 'message' => 'Enter the verified original payment method, reference and correction reason.'];
        }
        if ($receivedDate < $input['issue_date']) {
            return ['status' => 'error', 'message' => 'Receipt date cannot precede the printed voucher issue date.'];
        }

        $this->conn->begin_transaction();
        try {
            $check = $this->conn->prepare('SELECT id FROM admission_form_vouchers WHERE institution_id = ? AND voucher_no = ? LIMIT 1 FOR UPDATE');
            $check->bind_param('is', $this->institutionId, $input['number']);
            $check->execute();
            $existing = $check->get_result()->fetch_assoc();
            $check->close();
            if ($existing) throw new DomainException('That voucher number already exists. No record was changed.');

            $auditLike = '%' . $input['number'] . '%';
            $auditCheck = $this->conn->prepare("SELECT id FROM admin_logs WHERE institution_id = ?
                AND action IN ('ADMISSION_FORM_VOUCHER_CREATE','ADMISSION_FORM_VOUCHER_DELETE')
                AND details LIKE ? LIMIT 1 FOR UPDATE");
            $auditCheck->bind_param('is', $this->institutionId, $auditLike);
            $auditCheck->execute();
            $hasOriginalAudit = (bool)$auditCheck->get_result()->fetch_assoc();
            $auditCheck->close();
            if ($hasOriginalAudit) {
                throw new DomainException('Original voucher audit exists. Use the ordinary deleted-voucher recovery instead.');
            }

            $ledgerSuffix = '% - ' . $input['number'];
            $descriptionLike = '% for ' . $input['number'] . '%';
            $postingCheck = $this->conn->prepare("SELECT av.id FROM accounting_vouchers av
                WHERE av.institution_id = ? AND av.status = 'posted'
                  AND (av.description LIKE ? OR EXISTS (
                      SELECT 1 FROM accounting_ledger_entries ale
                      WHERE ale.institution_id = av.institution_id AND ale.voucher_id = av.id
                        AND ale.description LIKE ?
                  )) LIMIT 1 FOR UPDATE");
            $postingCheck->bind_param('iss', $this->institutionId, $descriptionLike, $ledgerSuffix);
            $postingCheck->execute();
            $hasPosting = (bool)$postingCheck->get_result()->fetch_assoc();
            $postingCheck->close();
            if ($hasPosting) throw new DomainException('Accounting already references this printed voucher. Finance must investigate before recovery.');

            $token = bin2hex(random_bytes(24));
            $notes = mb_substr('Database restore recovery; evidence: ' . $input['reference'], 0, 255);
            $insert = $this->conn->prepare("INSERT INTO admission_form_vouchers
                (institution_id, session_id, technology_id, voucher_no, token, candidate_name, candidate_name_at_issue,
                 father_name, amount, issue_date, due_date, notes, legacy_source, is_historical,
                 status, workflow_status, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'database_restore_recovery', 0, 'unpaid', 'form_issued', ?)");
            $insert->bind_param('iiisssssdssss', $this->institutionId, $input['session_id'], $input['technology_id'],
                $input['number'], $token, $input['name'], $input['name'], $input['father'], $input['amount'],
                $input['issue_date'], $input['due_date'], $notes, $actor);
            if (!$insert->execute()) throw new RuntimeException('Unable to reconstruct the missing voucher.');
            $newId = (int)$insert->insert_id;
            $insert->close();

            $paymentNotes = mb_substr('Database restore recovery; evidence ' . $input['reference'] . '; ' . $paymentReason, 0, 500);
            $payment = $this->markPaid($newId, $actor, $method, $paymentNotes, $receivedDate, null, true, [
                'outer_transaction' => true,
                'payment_reference' => $paymentReference,
            ]);
            if (($payment['status'] ?? '') !== 'success') {
                throw new DomainException((string)($payment['message'] ?? 'The verified payment could not be restored.'));
            }
            if (empty($payment['accounting']['success'])) {
                throw new DomainException((string)($payment['accounting']['message'] ?? 'Accounting must be configured before recovery.'));
            }

            $accountingVoucher = (string)($payment['accounting']['voucher_no'] ?? '');
            $audit = "Reconstructed paid admission form voucher {$input['number']} after database restore as active record ID {$newId}; "
                . "original received {$receivedDate}; method {$method}; payment reference {$paymentReference}; "
                . "evidence {$input['reference']}; reason {$input['reason']}; payment reason {$paymentReason}; "
                . "accounting voucher {$accountingVoucher}.";
            if (!logAdminAction($this->conn, $this->institutionId, $actor, 'ADMISSION_FORM_VOUCHER_DISASTER_RECOVER', $audit)) {
                throw new RuntimeException('Unable to record the disaster-recovery audit.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit voucher disaster recovery.');
            return ['status' => 'success', 'id' => $newId, 'message' =>
                "Paid voucher {$input['number']} was reconstructed, posted to accounting and restored for admission processing."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ($e instanceof DomainException) return ['status' => 'error', 'message' => $e->getMessage()];
            error_log('Admission form database-restore recovery failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to reconstruct this paid voucher. No recovery changes were saved.'];
        }
    }

    /** Record a retained historical receipt without reopening a recovered voucher for collection or admission. */
    public function reconcileRecoveredPayment(int $id, array $data, string $actor, int $actorId): array {
        $reference = trim((string)($data['deposit_reference'] ?? ''));
        $reason = trim((string)($data['reason'] ?? ''));
        $method = PaymentMethodService::normalize((string)($data['payment_method'] ?? ''));
        try {
            $receivedDate = $this->validatePaymentDate((string)($data['received_date'] ?? ''));
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
        if ($id <= 0) return ['status' => 'error', 'message' => 'Select a recovered voucher and try again.'];
        if (mb_strlen($reference) < 5 || mb_strlen($reference) > 100) {
            return ['status' => 'error', 'message' => 'Enter the real cashbook or bank deposit reference (5–100 characters).'];
        }
        if (!PaymentMethodService::isAllowed($method)) {
            return ['status' => 'error', 'message' => 'Select the original payment method.'];
        }
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a correction reason of 10–500 characters.'];
        }
        if (($data['retained_confirmed'] ?? '') !== '1') {
            return ['status' => 'error', 'message' => 'Finance must confirm the original money was retained and has no existing accounting posting.'];
        }
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT id, voucher_no, amount, status, workflow_status, issue_date, legacy_record_no
                FROM admission_form_vouchers WHERE institution_id = ? AND id = ? AND legacy_source = 'deleted_voucher_recovery'
                AND is_historical = 1 AND student_id IS NULL LIMIT 1 FOR UPDATE");
            $stmt->bind_param('ii', $this->institutionId, $id);
            $stmt->execute();
            $voucher = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$voucher || $voucher['status'] !== 'cancelled' || $voucher['workflow_status'] !== 'cancelled') {
                throw new DomainException('Only a locked, unreconciled recovered voucher can be verified.');
            }
            if ($receivedDate < $voucher['issue_date']) {
                throw new DomainException('Receipt date cannot precede the original voucher issue date.');
            }
            $number = (string)$voucher['voucher_no'];
            $revertLike = 'Reverted paid admission form voucher ' . $number . ' to unpaid.%';
            $createLike = 'Created admission form voucher ' . $number . ' for %';
            $audit = $this->conn->prepare("SELECT id FROM admin_logs WHERE institution_id = ?
                AND action = 'ADMISSION_FORM_VOUCHER_REVERT_PAID' AND details LIKE ? AND id < ?
                AND id > COALESCE((SELECT MAX(created.id) FROM admin_logs created
                    WHERE created.institution_id = admin_logs.institution_id
                      AND created.action = 'ADMISSION_FORM_VOUCHER_CREATE'
                      AND created.details LIKE ? AND created.id < ?), 0)
                ORDER BY id DESC LIMIT 1");
            $audit->bind_param('isisi', $this->institutionId, $revertLike, $voucher['legacy_record_no'], $createLike, $voucher['legacy_record_no']);
            $audit->execute();
            $reversal = $audit->get_result()->fetch_assoc();
            $audit->close();
            if (!$reversal) throw new DomainException('The original payment reversal audit is missing. Finance must investigate before reconciling.');

            // A posted entry bearing this printed voucher number must be investigated, never duplicated.
            $entrySuffix = '% - ' . $number;
            $duplicate = $this->conn->prepare("SELECT av.id FROM accounting_ledger_entries ale
                JOIN accounting_vouchers av ON av.id = ale.voucher_id AND av.institution_id = ale.institution_id
                WHERE ale.institution_id = ? AND av.status = 'posted' AND av.source_module = 'admission_form_voucher'
                AND ale.description LIKE ? LIMIT 1 FOR UPDATE");
            $duplicate->bind_param('is', $this->institutionId, $entrySuffix);
            $duplicate->execute();
            $hasPosting = (bool)$duplicate->get_result()->fetch_assoc();
            $duplicate->close();
            if ($hasPosting) throw new DomainException('A posted accounting entry already references this voucher. Resolve it before reconciliation.');

            $paidAt = $receivedDate . ' 12:00:00';
            $notes = mb_substr('Historical receipt reconciliation; ' . $reference . '; ' . $reason, 0, 500);
            $update = $this->conn->prepare("UPDATE admission_form_vouchers SET status = 'paid', paid_amount = amount,
                payment_method = ?, payment_notes = ?, paid_at = ?, fee_verified = 1, updated_at = CURRENT_TIMESTAMP
                WHERE institution_id = ? AND id = ? AND status = 'cancelled' AND workflow_status = 'cancelled'
                AND legacy_source = 'deleted_voucher_recovery' AND is_historical = 1");
            $update->bind_param('sssii', $method, $notes, $paidAt, $this->institutionId, $id);
            $update->execute();
            $changed = $update->affected_rows;
            $update->close();
            if ($changed !== 1) throw new DomainException('The recovered voucher was changed by another user. Refresh and review it.');

            $posting = (new DaybookService($this->conn, $this->institutionId, $actorId))
                ->postAdmissionFormCollectionVoucher($id, $actorId, false, (new DateTimeImmutable('today', $this->instTz))->format('Y-m-d'));
            if (empty($posting['success'])) throw new DomainException($posting['message'] ?? 'Accounting posting failed.');
            $auditText = "Reconciled retained historical receipt for {$number}; original received {$receivedDate}; "
                . "method {$method}; evidence {$reference}; reason {$reason}; reversal log {$reversal['id']}; "
                . "accounting voucher {$posting['voucher_no']}. Record remains locked from collection and admission.";
            if (!logAdminAction($this->conn, $this->institutionId, $actor, 'ADMISSION_FORM_VOUCHER_RECONCILE', $auditText)) {
                throw new RuntimeException('Unable to record reconciliation audit.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit reconciliation.');
            return ['status' => 'success', 'message' => "Original receipt for {$number} verified and posted to accounting. The recovered voucher remains locked."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ($e instanceof DomainException) return ['status' => 'error', 'message' => $e->getMessage()];
            error_log('Historical form receipt reconciliation failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to reconcile this recovered voucher. No payment was recorded.'];
        }
    }

    public function correctCandidateName(int $id, string $name, string $verifiedAgainst, string $reason, string $userEmail): array {
        $name = trim(strip_tags($name));
        $reason = trim(strip_tags($reason));
        if ($id <= 0 || $name === '' || mb_strlen($name) > 150) {
            return ['status' => 'error', 'message' => 'Enter a candidate name of up to 150 characters.'];
        }
        if (!in_array($verifiedAgainst, ['marksheet', 'cnic_bform', 'other_document'], true)) {
            return ['status' => 'error', 'message' => 'Select the document used to verify the name.'];
        }
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a correction reason between 10 and 500 characters.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare('SELECT voucher_no, candidate_name, student_id, status, workflow_status, is_historical
                FROM admission_form_vouchers WHERE id = ? AND institution_id = ? FOR UPDATE');
            if (!$stmt) throw new RuntimeException('Unable to read admission form voucher.');
            $stmt->bind_param('ii', $id, $this->institutionId);
            $stmt->execute();
            $voucher = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$voucher) throw new DomainException('Admission form voucher not found.');
            if ($voucher['status'] !== 'paid' || $voucher['workflow_status'] !== 'form_paid'
                || (int)$voucher['student_id'] > 0 || (int)$voucher['is_historical'] === 1) {
                throw new DomainException('Only a paid, unlinked current admission form can be corrected before admission creation.');
            }
            $oldName = (string)$voucher['candidate_name'];
            if ($oldName === $name) throw new DomainException('The verified name is already recorded.');

            $update = $this->conn->prepare('UPDATE admission_form_vouchers SET candidate_name = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?');
            if (!$update) throw new RuntimeException('Unable to prepare name correction.');
            $update->bind_param('sii', $name, $id, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                $update->close();
                throw new RuntimeException('Unable to save name correction.');
            }
            $update->close();
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_FORM_CANDIDATE_NAME_CORRECTED',
                "Corrected candidate name on paid form voucher {$voucher['voucher_no']} (ID {$id}): {$oldName} -> {$name}. Verified against {$verifiedAgainst}. Reason: {$reason}")) {
                throw new RuntimeException('Unable to record the name correction audit.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit name correction.');
            return ['status' => 'success', 'message' => 'Candidate name corrected. The original name remains in the voucher history.'];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Admission form name correction failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to correct the candidate name.'];
        }
    }

    public function markPaid(int $id, string $userEmail, string $method = 'cash', ?string $paymentNotes = null, ?string $paymentDate = null, ?array $paperVoucher = null, bool $bankVerified = false, array $execution = []): array {
        $manageTransaction = empty($execution['outer_transaction']);
        $directStaffConfirmation = !empty($execution['direct_staff_confirmation']);
        $paymentReference = mb_substr(trim((string)($execution['payment_reference'] ?? '')), 0, 150);
        $paymentReference = $paymentReference !== '' ? $paymentReference : null;
        if ($id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid voucher.'];
        }
        $method = PaymentMethodService::normalize($method);
        if (!PaymentMethodService::isAllowed($method)) {
            return ['status' => 'error', 'message' => 'Invalid payment method selected.'];
        }
        if ($method === 'online_gateway') {
            return ['status' => 'error', 'message' => 'Verified online payments can only be posted from authenticated provider evidence.'];
        }
        if (PaymentMethodService::isBankMethod($method) && !$bankVerified && !$directStaffConfirmation) {
            return ['status' => 'error', 'message' => 'Admission-form bank and deposit-slip payments cannot be marked paid before bank reconciliation. Use cash collection here.'];
        }
        if ($directStaffConfirmation && (new PaymentChannelPolicyService($this->conn, $this->institutionId))->requiresManualBankReconciliation()) {
            return ['status' => 'error', 'message' => 'Direct staff confirmation is disabled because this institution requires bank reconciliation.'];
        }
        if ($directStaffConfirmation && PaymentMethodService::isBankMethod($method) && $paymentReference === null) {
            return ['status' => 'error', 'message' => 'A bank transaction, voucher, or deposit-slip reference is required.'];
        }
        $paymentNotes = trim((string)$paymentNotes);
        if (mb_strlen($paymentNotes) > 500) {
            return ['status' => 'error', 'message' => 'Payment remarks cannot exceed 500 characters.'];
        }
        $paymentNotes = $paymentNotes !== '' ? $paymentNotes : null;
        try {
            $receivedDate = $this->validatePaymentDate($paymentDate);
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
        $paidAt = $receivedDate . ' ' . (new DateTimeImmutable('now', $this->instTz))->format('H:i:s');

        $emailDelivery = ['status' => 'skipped', 'accepted' => false, 'message' => 'No candidate email address.'];
        $accounting = ['success' => false, 'message' => 'Accounting voucher posting failed.'];
        try {
            if ($manageTransaction) $this->conn->begin_transaction();
            if ($paymentReference !== null) {
                $duplicate = $this->conn->prepare("SELECT payment_reference FROM admission_form_vouchers WHERE institution_id=? AND payment_reference=? AND id<>? UNION ALL SELECT transaction_ref FROM fee_payments WHERE institution_id=? AND transaction_ref=? LIMIT 1");
                $duplicate->bind_param('isiis', $this->institutionId, $paymentReference, $id, $this->institutionId, $paymentReference);
                $duplicate->execute();
                $referenceUsed = (bool)$duplicate->get_result()->fetch_column();
                $duplicate->close();
                if ($referenceUsed) throw new DomainException('This bank or provider payment reference has already been used.');
                (new PaymentReferenceService($this->conn, $this->institutionId))->reserve($paymentReference, 'admission_form_voucher', $id);
            }
            $paperReceipt = null;
            if ($paperVoucher !== null) {
                $code = strtoupper(trim((string)($paperVoucher['code'] ?? '')));
                $verification = strtoupper(trim((string)($paperVoucher['verification'] ?? '')));
                $receiptStmt = $this->conn->prepare("SELECT r.id,r.status,r.created_at,b.session_id,b.created_at batch_created_at
                    FROM emergency_receipts r JOIN emergency_receipt_batches b ON b.id=r.batch_id AND b.institution_id=r.institution_id
                    WHERE r.institution_id=? AND r.receipt_code=? AND r.verification_code=? LIMIT 1 FOR UPDATE");
                $receiptStmt->bind_param('iss', $this->institutionId, $code, $verification);
                $receiptStmt->execute(); $paperReceipt = $receiptStmt->get_result()->fetch_assoc(); $receiptStmt->close();
                if (!$paperReceipt || $paperReceipt['status'] !== 'available') throw new DomainException('Paper voucher is invalid or already used.');
                if (!empty($paperReceipt['session_id']) && (int)$paperReceipt['session_id'] !== (int)$this->activeSessionId) throw new DomainException('Paper voucher belongs to another academic session.');
                $issuedDate = substr((string)($paperReceipt['created_at'] ?: $paperReceipt['batch_created_at']), 0, 10);
                if ($issuedDate !== '' && $receivedDate < $issuedDate) throw new DomainException('Received date cannot be earlier than the paper voucher issue date.');
            }
            $stmt = $this->conn->prepare("UPDATE admission_form_vouchers
                SET status = 'paid', workflow_status = 'form_paid', paid_amount = amount, payment_method = ?, payment_reference = ?, payment_notes = ?, fee_verified = 1, paid_at = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND status = 'unpaid' AND (student_id IS NULL OR student_id = 0)");
            if (!$stmt) {
                throw new RuntimeException('Unable to update voucher.');
            }
            $stmt->bind_param("ssssii", $method, $paymentReference, $paymentNotes, $paidAt, $id, $this->institutionId);
            $stmt->execute();
            $ok = $stmt->affected_rows > 0;
            $stmt->close();
            if (!$ok) {
                if ($manageTransaction) $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Voucher not found or already processed.'];
            }

            if ($paperReceipt !== null) {
                $voucherStmt = $this->conn->prepare("SELECT voucher_no,amount,session_id FROM admission_form_vouchers WHERE id=? AND institution_id=? LIMIT 1");
                $voucherStmt->bind_param('ii', $id, $this->institutionId);
                $voucherStmt->execute(); $formVoucher = $voucherStmt->get_result()->fetch_assoc(); $voucherStmt->close();
                if (!$formVoucher || (int)$formVoucher['session_id'] !== (int)$this->activeSessionId) throw new DomainException('Form voucher belongs to another academic session.');
                $receiptId = (int)$paperReceipt['id']; $amount = (float)$formVoucher['amount'];
                if (abs(round((float)($paperVoucher['amount'] ?? 0), 2) - $amount) > .009) throw new DomainException('Amount written on the paper voucher must match the admission form fee.');
                $paperNote = 'Admission form ' . $formVoucher['voucher_no'];
                $receiptStmt = $this->conn->prepare("UPDATE emergency_receipts SET status='reconciled',amount=?,received_date=?,notes=?,fee_purpose='admission',handwritten_fee_description='Admission form fee',target_kind='form_voucher',target_id=?,reconciled_by=?,reconciled_at=NOW() WHERE id=? AND institution_id=? AND status='available'");
                $receiptStmt->bind_param('dssiiii', $amount, $receivedDate, $paperNote, $id, $paperVoucher['actor_id'], $receiptId, $this->institutionId);
                $receiptStmt->execute(); $updated = $receiptStmt->affected_rows; $receiptStmt->close();
                if ($updated !== 1) throw new DomainException('Paper voucher was already used.');
                if (!(new AuditEventService($this->conn))->record(['institution_id'=>$this->institutionId,'actor_user_id'=>(int)$paperVoucher['actor_id'],'action_code'=>'EMERGENCY_RECEIPT_RECONCILED','module'=>'finance','target_type'=>'emergency_receipt','target_id'=>$receiptId,'summary'=>'Controlled paper voucher collected for admission form '.$formVoucher['voucher_no'],'details'=>'Admission form fee collected using paper voucher.','metadata'=>['form_voucher_id'=>$id,'paper_voucher_code'=>$code,'amount'=>$amount],'severity'=>'warning','retention_class'=>'critical'])) throw new RuntimeException('Unable to record paper voucher audit.');
            }

            $methodLabel = PaymentMethodService::label($method);
            $auditRemark = $paymentNotes !== null ? ' Remarks: ' . $paymentNotes : '';
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_FORM_VOUCHER_COLLECT', "Marked admission form voucher ID {$id} as paid via {$methodLabel} on {$receivedDate}.{$auditRemark}")) {
                throw new RuntimeException('Unable to record voucher collection audit.');
            }
            $accounting = (new DaybookService($this->conn, $this->institutionId))->postAdmissionFormCollectionVoucher($id, null, false);
            if (empty($accounting['success']) && empty($accounting['setup_missing'])) {
                throw new DomainException($accounting['message'] ?? 'Accounting voucher posting failed.');
            }

            $mailStmt = $this->conn->prepare(
                "SELECT v.voucher_no, v.token, v.candidate_name, v.email, v.amount, i.institution_name
                 FROM admission_form_vouchers v
                 JOIN institutions i ON i.id = v.institution_id
                 WHERE v.id = ? AND v.institution_id = ?
                 LIMIT 1"
            );
            if ($mailStmt) {
                $mailStmt->bind_param('ii', $id, $this->institutionId);
                $mailStmt->execute();
                $voucher = $mailStmt->get_result()->fetch_assoc();
                $mailStmt->close();
                if ($voucher && filter_var($voucher['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                    $receiptUrl = EmailService::getAppBaseUrl(
                        'print-admission-form-voucher?token=' . rawurlencode((string)$voucher['token']) . '&document=receipt'
                    );
                    $emailDelivery = EmailService::sendPaymentConfirmation(
                        $this->institutionId,
                        (string)$voucher['email'],
                        (string)$voucher['candidate_name'],
                        'Admission Form Fee',
                        (float)$voucher['amount'],
                        'paid',
                        (string)$voucher['voucher_no'],
                        (string)$voucher['institution_name'],
                        $receiptUrl,
                        [
                            'business_type' => 'admission_form_voucher',
                            'business_id' => (string)$id,
                            'transactional_outbox' => true,
                        ]
                    );
                    if (($emailDelivery['status'] ?? '') === 'failed') {
                        throw new RuntimeException('Receipt email could not be staged for delivery.');
                    }
                }
            }
            if ($manageTransaction && !$this->conn->commit()) throw new RuntimeException('Unable to commit admission form collection.');
        } catch (Throwable $e) {
            if ($manageTransaction) $this->conn->rollback();
            error_log('Admission form voucher payment failed: ' . $e->getMessage());
            if ($e instanceof mysqli_sql_exception && (int)$e->getCode() === 1062) {
                return ['status' => 'error', 'message' => 'This bank or provider payment reference has already been used.'];
            }
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to mark the voucher as paid.'];
        }

        if ($manageTransaction) $emailDelivery = EmailService::dispatchStagedResult($this->institutionId, $emailDelivery);
        $message = 'Voucher marked as paid.';
        if (!empty($accounting['voucher_no'])) {
            $message .= ' Accounting voucher: ' . $accounting['voucher_no'] . '.';
        } elseif (empty($accounting['success'])) {
            $message .= ' Accounting notice: ' . ($accounting['message'] ?? 'voucher not posted');
        }

        $deliveryLabels = [
            'provider_accepted' => ' Receipt email accepted by the email provider.',
            'delivered' => ' Receipt email delivered.',
            'queued' => ' Receipt email queued.',
            'simulated' => ' Receipt email simulated; no message was delivered.',
            'failed' => ' Receipt email could not be delivered.',
        ];
        $deliveryStatus = (string)($emailDelivery['status'] ?? 'failed');
        if ($deliveryStatus === 'skipped') {
            $deliveryReason = strtolower((string)($emailDelivery['message'] ?? ''));
            $message .= str_contains($deliveryReason, 'no candidate email')
                ? ' Receipt email skipped because no valid candidate email is recorded.'
                : ' Receipt email skipped because Finance email delivery is disabled.';
        } else {
            $message .= $deliveryLabels[$deliveryStatus] ?? $deliveryLabels['failed'];
        }

        return [
            'status' => 'success',
            'message' => $message,
            'accounting' => $accounting,
            'email_delivery' => $emailDelivery,
        ];
    }

    public function retryAccountingPosting(int $id, string $userEmail): array {
        if ($id <= 0) return ['status' => 'error', 'message' => 'Invalid voucher.'];
        try {
            $this->conn->begin_transaction();
            $stmt = $this->conn->prepare("SELECT id, voucher_no FROM admission_form_vouchers WHERE id = ? AND institution_id = ? AND status = 'paid' AND is_historical = 0 FOR UPDATE");
            $stmt->bind_param('ii', $id, $this->institutionId);
            $stmt->execute();
            $voucher = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$voucher) throw new DomainException('Paid form voucher not found.');
            $posted = (new DaybookService($this->conn, $this->institutionId))->postAdmissionFormCollectionVoucher($id, null, false);
            if (empty($posted['success'])) {
                if (!empty($posted['already_posted'])) throw new DomainException('Accounting entry is already posted.');
                throw new DomainException($posted['message'] ?? 'Accounting posting failed.');
            }
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_FORM_VOUCHER_ACCOUNTING_RETRY',
                "Posted accounting voucher {$posted['voucher_no']} for admission form voucher {$voucher['voucher_no']} (ID {$id}).")) {
                throw new RuntimeException('Unable to record accounting repair audit.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit accounting repair.');
            return ['status' => 'success', 'message' => 'Accounting entry posted: ' . $posted['voucher_no'] . '.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to post the accounting entry.'];
        }
    }

    public function reissue(int $id, string $newDueDate, string $reason, string $userEmail, int $actorUserId = 0): array {
        $reason = trim($reason);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($newDueDate), $this->instTz);
        $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
        if ($id <= 0 || $date === false || $date->format('Y-m-d') !== $newDueDate || $newDueDate < $today) {
            return ['status' => 'error', 'message' => 'Select a valid replacement due date of today or later.'];
        }
        if (strlen($reason) < 5 || strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a clear reissue reason (5-500 characters).'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT id, session_id, voucher_no, token, due_date, amount, paid_amount, status, candidate_name
                FROM admission_form_vouchers WHERE id = ? AND institution_id = ? FOR UPDATE");
            $stmt->bind_param('ii', $id, $this->institutionId);
            $stmt->execute();
            $voucher = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$voucher) throw new DomainException('Admission form voucher not found or access denied.');
            if ((string)$voucher['status'] !== 'unpaid' || (float)$voucher['paid_amount'] > 0.009) {
                throw new DomainException('Only an unpaid admission form voucher without payment history can be reissued.');
            }
            if ($newDueDate <= (string)$voucher['due_date']) {
                throw new DomainException('The replacement due date must be later than the current due date.');
            }

            $newVoucherNo = $this->allocateVoucherNo(isset($voucher['session_id']) ? (int)$voucher['session_id'] : null, $today, $id);
            $newToken = bin2hex(random_bytes(24));
            $actorId = $actorUserId > 0 ? $actorUserId : null;
            $oldVoucherNo = (string)$voucher['voucher_no'];
            $oldToken = (string)$voucher['token'];
            $oldDueDate = (string)$voucher['due_date'];

            $history = $this->conn->prepare("INSERT INTO admission_form_voucher_reissues
                (institution_id, voucher_id, old_voucher_no, new_voucher_no, old_token, new_token, old_due_date, new_due_date, reason, reissued_by_user_id, reissued_by_email)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $history->bind_param('iisssssssis', $this->institutionId, $id, $oldVoucherNo, $newVoucherNo, $oldToken, $newToken, $oldDueDate, $newDueDate, $reason, $actorId, $userEmail);
            if (!$history->execute() || $history->affected_rows !== 1) {
                $error = $history->error;
                $history->close();
                throw new RuntimeException('Unable to preserve the previous admission voucher. ' . $error);
            }
            $history->close();

            $update = $this->conn->prepare("UPDATE admission_form_vouchers
                SET voucher_no = ?, token = ?, issue_date = ?, due_date = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?");
            $update->bind_param('ssssii', $newVoucherNo, $newToken, $today, $newDueDate, $id, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                $error = $update->error;
                $update->close();
                throw new RuntimeException('Unable to activate the replacement admission voucher. ' . $error);
            }
            $update->close();

            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_FORM_VOUCHER_REISSUED', "Reissued {$oldVoucherNo} as {$newVoucherNo}; due date {$oldDueDate} -> {$newDueDate}. Reason: {$reason}")) {
                throw new RuntimeException('Unable to record the admission voucher reissue audit event.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the admission voucher reissue.');
            return [
                'status' => 'success',
                'message' => "Admission form voucher {$newVoucherNo} issued. The previous voucher is now invalid.",
                'id' => $id,
                'voucher_no' => $newVoucherNo,
                'token' => $newToken,
                'due_date' => $newDueDate,
            ];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Admission form voucher reissue failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to reissue the admission form voucher. No records were changed.'];
        }
    }

    public function cancel(int $id, string $userEmail): array {
        if ($id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid voucher.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("UPDATE admission_form_vouchers
                SET status = 'cancelled', workflow_status = 'cancelled', updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND status = 'unpaid' AND (student_id IS NULL OR student_id = 0)");
            if (!$stmt) throw new RuntimeException('Unable to prepare voucher cancellation.');
            $stmt->bind_param('ii', $id, $this->institutionId);
            $stmt->execute();
            $ok = $stmt->affected_rows === 1;
            $stmt->close();
            if (!$ok) throw new DomainException('Only unused unpaid vouchers can be cancelled.');
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_FORM_VOUCHER_CANCEL', "Cancelled unpaid admission form voucher ID {$id}.")) {
                throw new RuntimeException('Unable to record voucher cancellation audit.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit voucher cancellation.');
            return ['status' => 'success', 'message' => 'Voucher cancelled.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to cancel voucher.'];
        }
    }

    public function deleteUnpaid(int $id, string $userEmail): array {
        if ($id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid voucher.'];
        }

        $stmt = $this->conn->prepare("
            SELECT voucher_no, candidate_name,
                   EXISTS (SELECT 1 FROM admission_form_voucher_reissues r WHERE r.voucher_id = admission_form_vouchers.id AND r.institution_id = admission_form_vouchers.institution_id) AS has_reissue_history
            FROM admission_form_vouchers
            WHERE id = ? AND institution_id = ? AND status = 'unpaid' AND (student_id IS NULL OR student_id = 0)
            LIMIT 1
        ");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Unable to load voucher.'];
        }
        $stmt->bind_param("ii", $id, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return ['status' => 'error', 'message' => 'Only unused unpaid vouchers can be deleted.'];
        }
        if (!empty($row['has_reissue_history'])) {
            return ['status' => 'error', 'message' => 'A reissued admission voucher cannot be deleted because its audit history must be retained.'];
        }

        $this->conn->begin_transaction();
        try {
            $del = $this->conn->prepare("DELETE FROM admission_form_vouchers WHERE id = ? AND institution_id = ? AND status = 'unpaid' AND (student_id IS NULL OR student_id = 0)");
            if (!$del) throw new RuntimeException('Unable to prepare voucher deletion.');
            $del->bind_param('ii', $id, $this->institutionId);
            $del->execute();
            $ok = $del->affected_rows === 1;
            $del->close();
            if (!$ok) throw new DomainException('Voucher could not be deleted.');
            $voucherNo = (string)($row['voucher_no'] ?? ('ID ' . $id));
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_FORM_VOUCHER_DELETE', "Deleted unpaid admission form voucher {$voucherNo} for " . (string)($row['candidate_name'] ?? 'candidate') . ".")) {
                throw new RuntimeException('Unable to record voucher deletion audit.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit voucher deletion.');
            return ['status' => 'success', 'message' => 'Unpaid voucher deleted.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to delete voucher.'];
        }
    }

    public function revertPaid(int $id, string $confirmVoucherNo, string $reason, string $userEmail, int $actorUserId = 0): array {
        if ($id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid voucher.'];
        }

        $reason = substr(trim($reason), 0, 255);
        if ($reason === '') {
            return ['status' => 'error', 'message' => 'Revert reason is required.'];
        }

        $stmt = $this->conn->prepare("
            SELECT id, voucher_no, candidate_name, student_id, status, is_historical, payment_method
            FROM admission_form_vouchers
            WHERE id = ? AND institution_id = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Unable to load voucher.'];
        }
        $stmt->bind_param("ii", $id, $this->institutionId);
        $stmt->execute();
        $voucher = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$voucher || strtolower((string)$voucher['status']) !== 'paid') {
            return ['status' => 'error', 'message' => 'Only paid vouchers can be reverted.'];
        }
        if ((int)$voucher['is_historical'] === 1) {
            return ['status' => 'error', 'message' => 'A reconciled historical receipt requires a separate audited finance correction.'];
        }
        if (!empty($voucher['student_id'])) {
            return ['status' => 'error', 'message' => 'This voucher is linked to an admitted student and cannot be reverted here.'];
        }
        $paperStmt = $this->conn->prepare("SELECT 1 FROM emergency_receipts WHERE institution_id=? AND target_kind='form_voucher' AND target_id=? AND status='reconciled' LIMIT 1");
        $paperStmt->bind_param('ii', $this->institutionId, $id);
        $paperStmt->execute(); $hasPaperPayment = (bool)$paperStmt->get_result()->fetch_column(); $paperStmt->close();
        if ($hasPaperPayment) return ['status'=>'error','message'=>'This form fee was collected on a controlled paper voucher. Reconcile a finance reversal before reverting it.'];

        $voucherNo = (string)$voucher['voucher_no'];
        if (!hash_equals($voucherNo, trim($confirmVoucherNo))) {
            return ['status' => 'error', 'message' => 'Voucher number confirmation did not match.'];
        }

        $this->conn->begin_transaction();
        try {
            $this->assertPaymentSourceMutable($id, (string)($voucher['payment_method'] ?? ''));
            $upd = $this->conn->prepare("
                UPDATE admission_form_vouchers
                SET status = 'unpaid', workflow_status = 'form_issued', paid_amount = 0.00, payment_method = NULL, payment_reference = NULL, payment_notes = NULL, fee_verified = 0, paid_at = NULL, waitlisted_at = NULL, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND status = 'paid' AND (student_id IS NULL OR student_id = 0)
            ");
            if (!$upd) {
                throw new RuntimeException('Unable to prepare voucher reversion.');
            }
            $upd->bind_param("ii", $id, $this->institutionId);
            $upd->execute();
            $ok = $upd->affected_rows > 0;
            $upd->close();
            if (!$ok) {
                throw new DomainException('Voucher could not be reverted.');
            }

            $actorId = $actorUserId;
            if ($actorId <= 0 && $userEmail !== '') {
                $uStmt = $this->conn->prepare("SELECT id FROM users WHERE institution_id = ? AND email = ? LIMIT 1");
                if ($uStmt) {
                    $uStmt->bind_param("is", $this->institutionId, $userEmail);
                    $uStmt->execute();
                    $uRow = $uStmt->get_result()->fetch_assoc();
                    $uStmt->close();
                    if ($uRow) {
                        $actorId = (int)$uRow['id'];
                    }
                }
            }

            $accounting = (new DaybookService($this->conn, $this->institutionId, $actorId))->voidAdmissionFormCollectionVoucher($id, $reason, false, $actorId);
            if (empty($accounting['success'])) {
                throw new RuntimeException($accounting['message'] ?? 'Unable to reverse the accounting voucher.');
            }

            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_FORM_VOUCHER_REVERT_PAID', "Reverted paid admission form voucher {$voucherNo} to unpaid. Reason: {$reason}")) {
                throw new RuntimeException('Unable to record voucher reversion audit.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit voucher reversion.');
            return ['status' => 'success', 'message' => 'Voucher reverted to unpaid.', 'accounting' => $accounting];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Admission form paid reversion failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to revert the paid voucher. Please try again or contact an administrator.'];
        }
    }

    public function findByRef(string $ref): array {
        $ref = substr(trim($ref), 0, 50);
        if ($ref === '') {
            return ['status' => 'error', 'message' => 'Enter an Admission Form Voucher #.'];
        }

        $searchId = (int)str_replace('#', '', $ref);
        $stmt = $this->conn->prepare("
            SELECT v.*, s.session_name, CASE WHEN td.id IS NULL THEN NULL ELSE t.name END AS technology_name,
                   st.name AS linked_student_name, st.roll_no AS linked_roll_no
            FROM admission_form_vouchers v
            LEFT JOIN academic_sessions s ON s.id = v.session_id AND s.institution_id = v.institution_id
            LEFT JOIN technologies t ON t.id = v.technology_id
            LEFT JOIN departments td ON td.id = t.dept_id AND td.institution_id = v.institution_id
            LEFT JOIN students st ON st.id = v.student_id AND st.institution_id = v.institution_id
            WHERE v.institution_id = ? AND (v.id = ? OR v.voucher_no = ?)
            LIMIT 1
        ");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Unable to search admission form voucher.'];
        }
        $stmt->bind_param("iis", $this->institutionId, $searchId, $ref);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            $old = $this->conn->prepare("SELECT v.voucher_no
                FROM admission_form_voucher_reissues r
                JOIN admission_form_vouchers v ON v.id = r.voucher_id AND v.institution_id = r.institution_id
                WHERE r.institution_id = ? AND r.old_voucher_no = ?
                ORDER BY r.id DESC LIMIT 1");
            $old->bind_param('is', $this->institutionId, $ref);
            $old->execute();
            $replacement = $old->get_result()->fetch_assoc();
            $old->close();
            if ($replacement) {
                return [
                    'status' => 'error',
                    'message' => 'This admission form voucher was superseded. Use ' . (string)$replacement['voucher_no'] . '.',
                    'replacement_voucher_no' => (string)$replacement['voucher_no'],
                ];
            }
            return ['status' => 'error', 'message' => 'Admission Form Voucher not found.'];
        }

        $claim = $this->conn->prepare("SELECT id,status,deposit_reference,claim_date FROM admission_form_bank_claims
            WHERE institution_id=? AND voucher_id=? ORDER BY id DESC LIMIT 1");
        $voucherId = (int)$row['id'];
        $claim->bind_param('ii', $this->institutionId, $voucherId);
        $claim->execute();
        $row['bank_claim'] = $claim->get_result()->fetch_assoc() ?: null;
        $claim->close();

        return ['status' => 'success', 'voucher' => $row];
    }

    public function createBankClaimByRef(string $ref, string $userEmail, int $actorUserId, string $method, string $depositReference, ?string $paymentNotes = null, ?string $paymentDate = null): array {
        $found = $this->findByRef($ref);
        if (($found['status'] ?? '') !== 'success') return $found;
        $voucher = $found['voucher'];
        $method = PaymentMethodService::normalize($method);
        $depositReference = mb_substr(trim($depositReference), 0, 100);
        if (!PaymentMethodService::isAllowed($method) || !PaymentMethodService::isBankMethod($method)) return ['status' => 'error', 'message' => 'Select a voucher or bank payment method.'];
        if ($depositReference === '') return ['status' => 'error', 'message' => 'Enter the bank transaction, voucher, or deposit-slip reference.'];
        try {
            $claimDate = $this->validatePaymentDate($paymentDate);
            $notes = mb_substr(trim((string)$paymentNotes), 0, 500);
            $referenceKey = mb_substr(mb_strtolower((string)preg_replace('/[^A-Za-z0-9]/u', '', $depositReference)), 0, 100);
            $requestKey = 'form_' . hash('sha256', $this->institutionId . '|' . (int)$voucher['id'] . '|' . $referenceKey . '|' . $claimDate);
            $this->conn->begin_transaction();
            $lock = $this->conn->prepare("SELECT id,session_id,amount,status,is_historical FROM admission_form_vouchers WHERE id=? AND institution_id=? FOR UPDATE");
            $voucherId = (int)$voucher['id'];
            $lock->bind_param('ii', $voucherId, $this->institutionId);
            $lock->execute();
            $current = $lock->get_result()->fetch_assoc();
            $lock->close();
            if (!$current || (string)$current['status'] !== 'unpaid' || (int)$current['is_historical'] === 1) throw new DomainException('This admission form voucher is not open for bank verification.');
            $prior = $this->conn->prepare('SELECT id,status FROM admission_form_bank_claims WHERE institution_id=? AND request_key=? LIMIT 1');
            $prior->bind_param('is', $this->institutionId, $requestKey);
            $prior->execute();
            $existing = $prior->get_result()->fetch_assoc();
            $prior->close();
            if ($existing) {
                $this->conn->rollback();
                return ['status' => 'success', 'message' => 'This admission-form bank claim was already submitted.', 'claim_id' => (int)$existing['id'], 'claim_status' => (string)$existing['status']];
            }
            $sessionId = (int)($current['session_id'] ?? $this->activeSessionId ?? 0);
            $amount = (float)$current['amount'];
            $insert = $this->conn->prepare("INSERT INTO admission_form_bank_claims (institution_id,session_id,voucher_id,claimed_amount,payment_method,deposit_reference,reference_key,claim_date,request_key,notes,created_by) VALUES (?,NULLIF(?,0),?,?,?,?,?,?,?,?,?)");
            $insert->bind_param('iiidssssssi', $this->institutionId, $sessionId, $voucherId, $amount, $method, $depositReference, $referenceKey, $claimDate, $requestKey, $notes, $actorUserId);
            if (!$insert->execute()) throw new RuntimeException('Unable to save the admission-form bank claim.');
            $claimId = (int)$this->conn->insert_id;
            $insert->close();
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'BANK_DEPOSIT_CLAIM_CREATED', "Created pending admission-form bank claim #{$claimId} for voucher {$voucher['voucher_no']}; amount {$amount}; reference {$depositReference}")) throw new RuntimeException('The bank claim audit could not be recorded.');
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Bank claim saved as Verification Pending. The admission form remains unpaid until bank confirmation.', 'claim_id' => $claimId, 'claim_status' => 'pending'];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Admission form bank claim failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The admission-form bank claim could not be saved.'];
        }
    }

    public function collectByRef(string $ref, string $userEmail, string $method = 'cash', ?string $paymentNotes = null, ?string $paymentDate = null, int $actorUserId = 0, string $depositReference = ''): array {
        $found = $this->findByRef($ref);
        if (($found['status'] ?? '') !== 'success') {
            return $found;
        }

        $voucher = $found['voucher'];
        $status = strtolower((string)($voucher['status'] ?? ''));
        if ($status === 'paid') {
            return ['status' => 'error', 'message' => 'Admission Form Voucher is already paid.'];
        }
        if ($status === 'cancelled') {
            return ['status' => 'error', 'message' => 'Admission Form Voucher is cancelled.'];
        }

        if (!PaymentMethodService::isBankMethod($method)) {
            return $this->markPaid((int)$voucher['id'], $userEmail, $method, $paymentNotes, $paymentDate);
        }
        if ((new PaymentChannelPolicyService($this->conn, $this->institutionId))->requiresManualBankReconciliation()) {
            return $this->createBankClaimByRef($ref, $userEmail, $actorUserId, $method, $depositReference, $paymentNotes, $paymentDate);
        }
        $depositReference = trim($depositReference);
        if ($depositReference === '') return ['status' => 'error', 'message' => 'Enter the bank transaction, voucher, or deposit-slip reference.'];
        $directNote = 'Direct staff confirmation. Bank reference: ' . mb_substr($depositReference, 0, 100);
        if (trim((string)$paymentNotes) !== '') $directNote .= '. ' . trim((string)$paymentNotes);
        return $this->markPaid((int)$voucher['id'], $userEmail, $method, mb_substr($directNote, 0, 500), $paymentDate, null, false, [
            'direct_staff_confirmation' => true,
            'payment_reference' => $depositReference,
        ]);
    }

    public function confirmPendingBankClaimDirectly(int $claimId, int $actorUserId, string $userEmail): array
    {
        if ($claimId <= 0) return ['status' => 'error', 'message' => 'Invalid bank claim.'];
        if ((new PaymentChannelPolicyService($this->conn, $this->institutionId))->requiresManualBankReconciliation()) {
            return ['status' => 'error', 'message' => 'Direct staff confirmation is disabled because this institution requires bank reconciliation.'];
        }
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT c.id,c.voucher_id,c.payment_method,c.deposit_reference,c.claim_date,c.claimed_amount,v.voucher_no,v.amount,v.paid_amount,v.status
                FROM admission_form_bank_claims c
                JOIN admission_form_vouchers v ON v.id=c.voucher_id AND v.institution_id=c.institution_id
                WHERE c.id=? AND c.institution_id=? AND c.status='pending' AND c.bank_scroll_row_id IS NULL
                LIMIT 1 FOR UPDATE");
            $stmt->bind_param('ii', $claimId, $this->institutionId);
            $stmt->execute();
            $claim = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$claim) throw new DomainException('This pending admission-form bank claim is no longer available.');
            if ((string)$claim['status'] !== 'unpaid' || abs((float)$claim['claimed_amount'] - ((float)$claim['amount'] - (float)$claim['paid_amount'])) > 0.009) {
                throw new DomainException('The claim no longer matches the voucher balance. Review it in reconciliation.');
            }
            $note = 'Direct staff confirmation of pending claim #' . $claimId . '. Bank reference: ' . (string)$claim['deposit_reference'];
            $paid = $this->markPaid(
                (int)$claim['voucher_id'],
                $userEmail,
                (string)$claim['payment_method'],
                mb_substr($note, 0, 500),
                (string)$claim['claim_date'],
                null,
                false,
                [
                    'outer_transaction' => true,
                    'direct_staff_confirmation' => true,
                    'payment_reference' => (string)$claim['deposit_reference'],
                ]
            );
            if (($paid['status'] ?? '') !== 'success') throw new DomainException((string)($paid['message'] ?? 'Unable to post the voucher payment.'));
            $update = $this->conn->prepare("UPDATE admission_form_bank_claims SET status='verified',resolution_reason='Direct staff confirmation; reconciliation disabled',resolved_by=?,resolved_at=NOW() WHERE id=? AND institution_id=? AND status='pending'");
            $update->bind_param('iii', $actorUserId, $claimId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('Unable to finalize the direct bank claim.');
            $update->close();
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'BANK_DEPOSIT_CLAIM_CONFIRMED_DIRECT', "Directly confirmed admission-form bank claim #{$claimId} for {$claim['voucher_no']}; reference {$claim['deposit_reference']}.")) {
                throw new RuntimeException('Unable to record the direct-confirmation audit.');
            }
            $this->conn->commit();
            if (isset($paid['email_delivery'])) $paid['email_delivery'] = EmailService::dispatchStagedResult($this->institutionId, $paid['email_delivery']);
            $paid['message'] = 'Payment confirmed directly. The admission form is now paid and the pending bank claim is closed.';
            return $paid;
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('[AdmissionFormVoucherService::confirmPendingBankClaimDirectly] ' . $e->getMessage());
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'The pending bank claim could not be confirmed directly.'];
        }
    }

    public function lookupPaperFormPayment(string $paperCode, string $verificationCode, string $formReference): array {
        $found = $this->findByRef($formReference);
        if (($found['status'] ?? '') !== 'success') return $found;
        $voucher = $found['voucher'];
        if ($voucher['status'] !== 'unpaid' || !empty($voucher['student_id'])) return ['status'=>'error','message'=>'This form voucher is already paid or no longer available for collection.'];
        if ((int)$voucher['session_id'] !== (int)$this->activeSessionId) return ['status'=>'error','message'=>'Form voucher belongs to another academic session.'];
        $paperCode = strtoupper(trim($paperCode)); $verificationCode = strtoupper(trim($verificationCode));
        $stmt = $this->conn->prepare("SELECT r.id,r.receipt_code,r.status,b.session_id FROM emergency_receipts r JOIN emergency_receipt_batches b ON b.id=r.batch_id AND b.institution_id=r.institution_id WHERE r.institution_id=? AND r.receipt_code=? AND r.verification_code=? LIMIT 1");
        $stmt->bind_param('iss', $this->institutionId, $paperCode, $verificationCode);
        $stmt->execute(); $receipt = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$receipt || $receipt['status'] !== 'available') return ['status'=>'error','message'=>'Paper voucher code is invalid or already used.'];
        if (!empty($receipt['session_id']) && (int)$receipt['session_id'] !== (int)$this->activeSessionId) return ['status'=>'error','message'=>'Paper voucher belongs to another academic session.'];
        return ['status'=>'success','type'=>'form_voucher','receipt'=>$receipt,'form_voucher'=>$voucher];
    }

    public function collectPaperFormPayment(string $paperCode, string $verificationCode, string $formReference, string $userEmail, int $actorUserId, float $writtenAmount, ?string $paymentDate = null): array {
        $matched = $this->lookupPaperFormPayment($paperCode, $verificationCode, $formReference);
        if (($matched['status'] ?? '') !== 'success') return $matched;
        $voucher = $matched['form_voucher'];
        return $this->markPaid((int)$voucher['id'], $userEmail, 'cash', 'Controlled paper voucher ' . strtoupper(trim($paperCode)), $paymentDate,
            ['code'=>$paperCode,'verification'=>$verificationCode,'actor_id'=>$actorUserId,'amount'=>$writtenAmount]);
    }

    /** Correct only the received date of a paid admission-form voucher and its daybook posting. */
    public function adjustPaymentDate(int $voucherId, string $newDate, string $reason, int $actorUserId, string $actorEmail): array {
        if ($voucherId <= 0) return ['status' => 'error', 'message' => 'Invalid admission form voucher ID.'];
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a correction reason between 5 and 500 characters.'];
        }
        try {
            $newDate = $this->validatePaymentDate($newDate);
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT voucher_no, candidate_name, paid_amount, paid_at, status, is_historical, payment_method
                FROM admission_form_vouchers
                WHERE id = ? AND institution_id = ? FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Unable to prepare the admission-form date correction.');
            $stmt->bind_param('ii', $voucherId, $this->institutionId);
            $stmt->execute();
            $voucher = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$voucher) throw new DomainException('Admission form voucher not found or access denied.');
            if ((int)$voucher['is_historical'] === 1) throw new DomainException('Historical receipt corrections require finance review.');
            if (($voucher['status'] ?? '') !== 'paid' || empty($voucher['paid_at'])) {
                throw new DomainException('Only a paid admission form received date can be corrected.');
            }
            $this->assertPaymentSourceMutable($voucherId, (string)($voucher['payment_method'] ?? ''));
            $oldPaidAt = (string)$voucher['paid_at'];
            $oldDate = substr($oldPaidAt, 0, 10);
            if ($oldDate === $newDate) throw new DomainException('The selected received date is already recorded.');

            $voucherStmt = $this->conn->prepare("SELECT id, fiscal_year FROM accounting_vouchers
                WHERE institution_id = ? AND source_module = 'admission_form_voucher' AND source_id = ? AND status = 'posted'
                LIMIT 1 FOR UPDATE");
            if (!$voucherStmt) throw new RuntimeException('Unable to verify the linked accounting voucher.');
            $voucherStmt->bind_param('ii', $this->institutionId, $voucherId);
            $voucherStmt->execute();
            $accountingVoucher = $voucherStmt->get_result()->fetch_assoc();
            $voucherStmt->close();
            if ($accountingVoucher && (string)$accountingVoucher['fiscal_year'] !== substr($newDate, 0, 4)) {
                throw new DomainException('A posted payment cannot be moved to another fiscal year.');
            }

            $time = preg_match('/\s(\d{2}:\d{2}:\d{2})$/', $oldPaidAt, $match) ? $match[1] : '00:00:00';
            $newPaidAt = $newDate . ' ' . $time;
            $update = $this->conn->prepare("UPDATE admission_form_vouchers SET paid_at = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND status = 'paid'");
            if (!$update) throw new RuntimeException('Unable to prepare the received-date update.');
            $update->bind_param('sii', $newPaidAt, $voucherId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                $update->close();
                throw new RuntimeException('Unable to update the admission-form received date.');
            }
            $update->close();

            if ($accountingVoucher) {
                $accountingVoucherId = (int)$accountingVoucher['id'];
                $updateVoucher = $this->conn->prepare("UPDATE accounting_vouchers SET voucher_date = ?, updated_at = CURRENT_TIMESTAMP
                    WHERE id = ? AND institution_id = ? AND status = 'posted'");
                $updateVoucher->bind_param('sii', $newDate, $accountingVoucherId, $this->institutionId);
                if (!$updateVoucher->execute() || $updateVoucher->affected_rows !== 1) {
                    $updateVoucher->close();
                    throw new RuntimeException('Unable to synchronize the accounting voucher date.');
                }
                $updateVoucher->close();

                $updateEntries = $this->conn->prepare("UPDATE accounting_ledger_entries SET entry_date = ?
                    WHERE voucher_id = ? AND institution_id = ?");
                $updateEntries->bind_param('sii', $newDate, $accountingVoucherId, $this->institutionId);
                if (!$updateEntries->execute()) {
                    $updateEntries->close();
                    throw new RuntimeException('Unable to synchronize the accounting ledger date.');
                }
                $updateEntries->close();
            }

            $details = "Corrected admission form voucher {$voucher['voucher_no']} received date for {$voucher['candidate_name']}, amount {$voucher['paid_amount']}: {$oldDate} -> {$newDate}. Actor user ID: {$actorUserId}. Reason: {$reason}";
            if (!logAdminAction($this->conn, $this->institutionId, $actorEmail, 'ADMISSION_FORM_PAYMENT_DATE_CORRECTED', $details)) {
                throw new RuntimeException('Admission-form date correction audit evidence could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the admission-form received-date correction.');
            return ['status' => 'success', 'message' => 'Admission form received date corrected successfully.'];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Admission form payment date correction failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to correct the admission form received date.'];
        }
    }

    public function checkVoucherNo(string $voucherNo): array {
        $voucherNo = substr(trim($voucherNo), 0, 50);
        if ($voucherNo === '') {
            return ['status' => 'empty', 'message' => 'Enter a Form Voucher number.'];
        }

        $stmt = $this->conn->prepare("
            SELECT v.id, v.voucher_no, v.status, v.student_id, v.session_id, v.technology_id,
                   v.candidate_name, v.father_name, v.phone, v.email, v.amount, v.paid_amount,
                   st.name AS linked_student_name, st.roll_no AS linked_roll_no
            FROM admission_form_vouchers v
            LEFT JOIN students st ON st.id = v.student_id AND st.institution_id = v.institution_id
            WHERE v.institution_id = ? AND v.voucher_no = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Unable to check voucher.'];
        }
        $stmt->bind_param("is", $this->institutionId, $voucherNo);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return ['status' => 'not_found', 'message' => 'Form Voucher not found.'];
        }

        $status = strtolower((string)($row['status'] ?? ''));
        if (!empty($row['student_id'])) {
            $label = trim((string)($row['linked_student_name'] ?? '') . ' ' . (string)($row['linked_roll_no'] ?? ''));
            return ['status' => 'used', 'message' => 'Already used' . ($label !== '' ? ': ' . $label : '.')];
        }
        if ($status === 'paid') {
            return [
                'status' => 'paid',
                'message' => 'Paid and ready for admission.',
                'voucher' => [
                    'voucher_no' => (string)$row['voucher_no'],
                    'candidate_name' => (string)($row['candidate_name'] ?? ''),
                    'father_name' => (string)($row['father_name'] ?? ''),
                    'phone' => (string)($row['phone'] ?? ''),
                    'email' => (string)($row['email'] ?? ''),
                    'session_id' => (int)($row['session_id'] ?? 0),
                    'technology_id' => (int)($row['technology_id'] ?? 0),
                    'amount' => (float)($row['amount'] ?? 0),
                    'paid_amount' => (float)($row['paid_amount'] ?? 0),
                ],
            ];
        }
        if ($status === 'cancelled') {
            return ['status' => 'cancelled', 'message' => 'This voucher is cancelled.'];
        }

        return ['status' => 'unpaid', 'message' => 'Voucher exists but is not paid yet.'];
    }

    public function getPrintableByToken(string $token): ?array {
        $token = trim($token);
        if ($token === '' || strlen($token) < 32 || strlen($token) > 64 || !preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
            return null;
        }

        $sql = "SELECT v.id AS invoice_id, v.session_id, v.candidate_name AS student_name, v.father_name,
                       (SELECT paper.receipt_code FROM emergency_receipts paper
                        WHERE paper.institution_id = v.institution_id AND paper.target_kind = 'form_voucher'
                          AND paper.target_id = v.id AND paper.status = 'reconciled'
                        ORDER BY paper.id DESC LIMIT 1) AS paper_receipt_code,
                       '' AS roll_no, 'Admission Form Fee' AS title, v.amount AS total_amount,
                       v.paid_amount, v.payment_method, v.payment_notes, v.paid_at, v.status,
                       v.due_date, v.issue_date, v.voucher_no AS consumer_number,
                       v.voucher_no, NULL AS challan_sequence_no, CASE WHEN td.id IS NULL THEN NULL ELSE t.name END AS class_name,
                       inst.institution_name AS inst_name, inst.address AS inst_address,
                       inst.phone AS inst_phone, inst.email AS inst_email,
                       inst.logo_path, inst.voucher_logo_url,
                       inst.bank_name, inst.account_title, inst.account_number, inst.challan_instructions,
                       inst.challan_copy_labels, inst.challan_line_padding, inst.challan_serial_pattern,
                       sess.session_name
                FROM admission_form_vouchers v
                LEFT JOIN technologies t ON t.id = v.technology_id
                LEFT JOIN departments td ON td.id = t.dept_id AND td.institution_id = v.institution_id
                LEFT JOIN academic_sessions sess ON sess.id = v.session_id AND sess.institution_id = v.institution_id
                JOIN institutions inst ON inst.id = v.institution_id
                WHERE v.token = ? AND v.institution_id = ? AND v.status != 'cancelled'
                  AND (v.legacy_source IS NULL OR v.legacy_source != 'deleted_voucher_recovery')
                LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("si", $token, $this->institutionId);
        $stmt->execute();
        $data = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$data) {
            return null;
        }

        $logoSrc = !empty($data['voucher_logo_url']) ? $data['voucher_logo_url'] : ($data['logo_path'] ?? '');
        if (!empty($logoSrc) && strpos($logoSrc, 'http') === false) {
            $logoSrc = rtrim(getAppBaseUrl(), '/') . '/' . ltrim($logoSrc, '/');
        }

        return [
            'data' => $data,
            'bank_name' => !empty($data['bank_name']) ? $data['bank_name'] : 'Any Scheduled Bank',
            'acc_title' => !empty($data['account_title']) ? $data['account_title'] : ($data['inst_name'] ?? ''),
            'acc_num' => !empty($data['account_number']) ? $data['account_number'] : '-------------------',
            'logo_src' => $logoSrc,
            'amount_in_words' => FeePrintService::numberToWords((float)$data['total_amount'], defined('INST_CURRENCY_NAME') ? INST_CURRENCY_NAME : 'Rupees'),
            'copies' => FeePrintService::parseChallanCopies($data['challan_copy_labels'] ?? ''),
            'items' => [
                ['fee_head_title' => 'Admission Form Fee', 'amount' => (float)$data['total_amount']]
            ],
            'line_item_padding' => max(1, (int)($data['challan_line_padding'] ?? 1))
        ];
    }

    public function getSupersededVoucherByToken(string $token): ?array {
        $token = trim($token);
        if ($token === '' || strlen($token) < 32 || strlen($token) > 64 || !preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
            return null;
        }
        $stmt = $this->conn->prepare("SELECT old_voucher_no, new_voucher_no, new_due_date
            FROM admission_form_voucher_reissues
            WHERE institution_id = ? AND old_token = ?
            ORDER BY id DESC LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param('is', $this->institutionId, $token);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    public static function resolvePublicInstitution(mysqli $conn, string $token): ?array {
        $stmt = $conn->prepare("SELECT inst.*
            FROM institutions inst
            WHERE EXISTS (SELECT 1 FROM admission_form_vouchers v WHERE v.institution_id = inst.id AND v.token = ?)
               OR EXISTS (SELECT 1 FROM admission_form_voucher_reissues r WHERE r.institution_id = inst.id AND r.old_token = ?)
            LIMIT 1");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ss", $token, $token);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    private function belongsToInstitution(string $table, int $id): bool {
        $stmt = $this->conn->prepare("SELECT id FROM {$table} WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("ii", $id, $this->institutionId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }

    private function technologyBelongsToInstitution(int $id): bool {
        $stmt = $this->conn->prepare("SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("ii", $id, $this->institutionId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }

    private function safeDate(string $date, string $fallback): string {
        $date = trim($date);
        if ($date === '') {
            return $fallback;
        }
        $dt = DateTime::createFromFormat('Y-m-d', $date, $this->instTz);
        return $dt ? $dt->format('Y-m-d') : $fallback;
    }
}
