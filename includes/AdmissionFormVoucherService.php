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
require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/AdmissionPaymentGateService.php';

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

    private function buildListWhere(array $filters, string &$types, array &$params): array {
        $where = ['v.institution_id = ?'];
        $types = 'i';
        $params = [$this->institutionId];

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
            $where[] = '(v.voucher_no LIKE ? OR v.legacy_form_no LIKE ? OR v.candidate_name LIKE ? OR v.father_name LIKE ? OR v.phone LIKE ?
                OR EXISTS (
                    SELECT 1 FROM students search_student
                    WHERE search_student.id = v.student_id
                      AND search_student.institution_id = v.institution_id
                      AND (search_student.name LIKE ? OR search_student.roll_no LIKE ?)
                ))';
            $types .= 'sssssss';
            array_push($params, $like, $like, $like, $like, $like, $like, $like);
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
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $summaries = [];

        $contractStmt = $this->conn->prepare("SELECT a.student_id, a.session_id,
                   SUM(a.contract_net_amount) AS academic_total,
                   SUM(
                       COALESCE((SELECT SUM(fi.paid_amount) FROM fee_invoices fi
                           WHERE fi.institution_id = a.institution_id
                             AND fi.fee_assignment_id = a.id
                             AND fi.status NOT IN ('cancelled','exempted')), 0)
                       + COALESCE((SELECT SUM(fii.paid_amount) FROM fee_invoice_items fii
                           JOIN fee_invoices legacy
                             ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                           WHERE fii.institution_id = a.institution_id
                             AND fii.fee_assignment_id = a.id
                             AND legacy.fee_assignment_id IS NULL
                             AND legacy.status NOT IN ('cancelled','exempted')), 0)
                   ) AS paid_total
            FROM student_fee_plan_assignments a
            WHERE a.institution_id = ?
              AND a.student_id IN ({$placeholders})
              AND a.status = 'active'
              AND a.contract_net_amount IS NOT NULL
            GROUP BY a.student_id, a.session_id");
        if ($contractStmt) {
            $params = array_merge([$this->institutionId], $studentIds);
            $contractStmt->bind_param('i' . str_repeat('i', count($studentIds)), ...$params);
            $contractStmt->execute();
            foreach ($contractStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $summary) {
                $total = (float)$summary['academic_total'];
                $paid = (float)$summary['paid_total'];
                $summaries[(int)$summary['student_id'] . ':' . (int)$summary['session_id']] = [
                    'academic_total' => $total,
                    'paid_total' => $paid,
                    'outstanding_total' => max(0.0, $total - $paid),
                ];
            }
            $contractStmt->close();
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
        $stmt = $this->conn->prepare("SELECT t.id, t.name FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ? ORDER BY t.name ASC");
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

    public function create(array $data, string $createdBy): array {
        $candidateName = substr(trim((string)($data['candidate_name'] ?? '')), 0, 150);
        if ($candidateName === '') {
            return ['status' => 'error', 'message' => 'Candidate name is required.'];
        }

        $fatherName = substr(trim((string)($data['father_name'] ?? '')), 0, 150);
        $phone = substr(trim((string)($data['phone'] ?? '')), 0, 40);
        $email = strtolower(substr(trim((string)($data['email'] ?? '')), 0, 255));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'error', 'message' => 'A valid candidate email is required.'];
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
        $dueDate = $this->safeDate($data['due_date'] ?? '', $issueDate);
        $token = bin2hex(random_bytes(24));

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("INSERT INTO admission_form_vouchers
                (institution_id, session_id, technology_id, voucher_no, token, candidate_name, father_name, phone, email, amount, paid_amount, status, issue_date, due_date, notes, created_by)
                VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, 0, 'unpaid', ?, ?, ?, ?)");
            if (!$stmt) {
                throw new RuntimeException($this->conn->error);
            }
            $stmt->bind_param(
                "iiisssssdssss",
                $this->institutionId,
                $sessionId,
                $technologyId,
                $token,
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

            $voucherNo = 'AF-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
            $upd = $this->conn->prepare("UPDATE admission_form_vouchers SET voucher_no = ? WHERE id = ? AND institution_id = ?");
            if (!$upd) {
                throw new RuntimeException($this->conn->error);
            }
            $upd->bind_param("sii", $voucherNo, $id, $this->institutionId);
            if (!$upd->execute()) {
                throw new RuntimeException($upd->error);
            }
            $upd->close();

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $createdBy, 'ADMISSION_FORM_VOUCHER_CREATE', "Created admission form voucher {$voucherNo} for {$candidateName} (Amount: {$amount})");
            return ['status' => 'success', 'message' => 'Admission form voucher created.', 'id' => $id, 'voucher_no' => $voucherNo, 'token' => $token];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Admission form voucher create failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to create admission form voucher.'];
        }
    }

    public function markPaid(int $id, string $userEmail, string $method = 'cash'): array {
        if ($id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid voucher.'];
        }
        $method = PaymentMethodService::normalize($method);
        if (!PaymentMethodService::isAllowed($method)) {
            return ['status' => 'error', 'message' => 'Invalid payment method selected.'];
        }

        $emailDelivery = ['status' => 'skipped', 'accepted' => false, 'message' => 'No candidate email address.'];
        $accounting = ['success' => false, 'message' => 'Accounting voucher posting failed.'];
        try {
            $this->conn->begin_transaction();
            $stmt = $this->conn->prepare("UPDATE admission_form_vouchers
                SET status = 'paid', workflow_status = 'form_paid', paid_amount = amount, payment_method = ?, fee_verified = 1, paid_at = NOW(), updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND status = 'unpaid' AND (student_id IS NULL OR student_id = 0)");
            if (!$stmt) {
                throw new RuntimeException('Unable to update voucher.');
            }
            $stmt->bind_param("sii", $method, $id, $this->institutionId);
            $stmt->execute();
            $ok = $stmt->affected_rows > 0;
            $stmt->close();
            if (!$ok) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Voucher not found or already processed.'];
            }

            $methodLabel = PaymentMethodService::label($method);
            logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_FORM_VOUCHER_COLLECT', "Marked admission form voucher ID {$id} as paid via {$methodLabel}.");
            try {
                $accounting = (new DaybookService($this->conn, $this->institutionId))->postAdmissionFormCollectionVoucher($id, null, false);
            } catch (Throwable $e) {
                error_log('Admission form collection accounting hook failed: ' . $e->getMessage());
                $accounting = ['success' => false, 'message' => 'Accounting voucher posting failed.'];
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
                    $voucherUrl = EmailService::getAppBaseUrl(
                        'print-admission-form-voucher?token=' . rawurlencode((string)$voucher['token'])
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
                        $voucherUrl,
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
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Admission form voucher payment failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to mark the voucher as paid.'];
        }

        $emailDelivery = EmailService::dispatchStagedResult($this->institutionId, $emailDelivery);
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
            'skipped' => ' Receipt email skipped because email delivery is disabled.',
            'failed' => ' Receipt email could not be delivered.',
        ];
        $message .= $deliveryLabels[$emailDelivery['status'] ?? 'failed'] ?? $deliveryLabels['failed'];

        return [
            'status' => 'success',
            'message' => $message,
            'accounting' => $accounting,
            'email_delivery' => $emailDelivery,
        ];
    }

    public function cancel(int $id, string $userEmail): array {
        if ($id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid voucher.'];
        }

        $stmt = $this->conn->prepare("UPDATE admission_form_vouchers
            SET status = 'cancelled', workflow_status = 'cancelled', updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND institution_id = ? AND status = 'unpaid' AND (student_id IS NULL OR student_id = 0)");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Unable to cancel voucher.'];
        }
        $stmt->bind_param("ii", $id, $this->institutionId);
        $stmt->execute();
        $ok = $stmt->affected_rows > 0;
        $stmt->close();

        if ($ok) {
            logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_FORM_VOUCHER_CANCEL', "Cancelled unpaid admission form voucher ID {$id}.");
            return ['status' => 'success', 'message' => 'Voucher cancelled.'];
        }

        return ['status' => 'error', 'message' => 'Only unused unpaid vouchers can be cancelled.'];
    }

    public function deleteUnpaid(int $id, string $userEmail): array {
        if ($id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid voucher.'];
        }

        $stmt = $this->conn->prepare("
            SELECT voucher_no, candidate_name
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

        $del = $this->conn->prepare("DELETE FROM admission_form_vouchers WHERE id = ? AND institution_id = ? AND status = 'unpaid' AND (student_id IS NULL OR student_id = 0)");
        if (!$del) {
            return ['status' => 'error', 'message' => 'Unable to delete voucher.'];
        }
        $del->bind_param("ii", $id, $this->institutionId);
        $del->execute();
        $ok = $del->affected_rows > 0;
        $del->close();

        if ($ok) {
            $voucherNo = (string)($row['voucher_no'] ?? ('ID ' . $id));
            logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_FORM_VOUCHER_DELETE', "Deleted unpaid admission form voucher {$voucherNo} for " . (string)($row['candidate_name'] ?? 'candidate') . ".");
            return ['status' => 'success', 'message' => 'Unpaid voucher deleted.'];
        }

        return ['status' => 'error', 'message' => 'Voucher could not be deleted.'];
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
            SELECT id, voucher_no, candidate_name, student_id, status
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
        if (!empty($voucher['student_id'])) {
            return ['status' => 'error', 'message' => 'This voucher is linked to an admitted student and cannot be reverted here.'];
        }

        $voucherNo = (string)$voucher['voucher_no'];
        if (!hash_equals($voucherNo, trim($confirmVoucherNo))) {
            return ['status' => 'error', 'message' => 'Voucher number confirmation did not match.'];
        }

        $this->conn->begin_transaction();
        try {
            $upd = $this->conn->prepare("
                UPDATE admission_form_vouchers
                SET status = 'unpaid', workflow_status = 'form_issued', paid_amount = 0.00, payment_method = NULL, fee_verified = 0, paid_at = NULL, waitlisted_at = NULL, updated_at = CURRENT_TIMESTAMP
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

            logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_FORM_VOUCHER_REVERT_PAID', "Reverted paid admission form voucher {$voucherNo} to unpaid. Reason: {$reason}");
            $this->conn->commit();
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
            return ['status' => 'error', 'message' => 'Admission Form Voucher not found.'];
        }

        return ['status' => 'success', 'voucher' => $row];
    }

    public function collectByRef(string $ref, string $userEmail, string $method = 'cash'): array {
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

        return $this->markPaid((int)$voucher['id'], $userEmail, $method);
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
                       '' AS roll_no, 'Admission Form Fee' AS title, v.amount AS total_amount,
                       v.paid_amount, v.status, v.due_date, v.issue_date, v.voucher_no AS consumer_number,
                       v.voucher_no, NULL AS challan_sequence_no, CASE WHEN td.id IS NULL THEN NULL ELSE t.name END AS class_name,
                       inst.institution_name AS inst_name, inst.logo_path, inst.voucher_logo_url,
                       inst.bank_name, inst.account_title, inst.account_number, inst.challan_instructions,
                       inst.challan_copy_labels, inst.challan_line_padding, inst.challan_serial_pattern,
                       sess.session_name
                FROM admission_form_vouchers v
                LEFT JOIN technologies t ON t.id = v.technology_id
                LEFT JOIN departments td ON td.id = t.dept_id AND td.institution_id = v.institution_id
                LEFT JOIN academic_sessions sess ON sess.id = v.session_id AND sess.institution_id = v.institution_id
                JOIN institutions inst ON inst.id = v.institution_id
                WHERE v.token = ? AND v.institution_id = ? AND v.status != 'cancelled'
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

    public static function resolvePublicInstitution(mysqli $conn, string $token): ?array {
        $stmt = $conn->prepare("SELECT inst.* FROM admission_form_vouchers v JOIN institutions inst ON inst.id = v.institution_id WHERE v.token = ? LIMIT 1");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("s", $token);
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
        $stmt = $this->conn->prepare("SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE t.id = ? AND d.institution_id = ? LIMIT 1");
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
