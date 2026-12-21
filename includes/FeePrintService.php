<?php
/**
 * FeePrintService - Challan & Fee Voucher Printing Engine
 *
 * Dedicated domain service responsible for:
 * - Print challan assembly (single & bulk)
 * - Number-to-words currency conversion with fractional paisa and boundary support
 * - Challan serial pattern formatting
 * - Configurable challan copy parsing
 * - Just-in-time automated late fee calculation for printable vouchers
 *
 * Extracted from FeeService as part of Phase 2.5 of the ScholarAIMS ERP
 * Modular Service-Layer Architecture refactoring.
 */

require_once __DIR__ . '/url_helpers.php';

class FeePrintService {
    private mysqli $conn;
    private int $institutionId;
    private DateTimeZone $instTz;

    public function __construct(mysqli $conn, int $institutionId, ?DateTimeZone $instTz = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->instTz = $instTz ?? new DateTimeZone('Asia/Karachi');
    }

    public static function hasPendingConcession(mysqli $conn, int $institutionId, int $invoiceId): bool {
        $stmt = $conn->prepare("SELECT EXISTS(
            SELECT 1 FROM fee_invoices i
            LEFT JOIN student_fee_plan_assignments a ON a.id = i.fee_assignment_id AND a.institution_id = i.institution_id
            LEFT JOIN fee_plans fp ON fp.id = i.fee_plan_id AND fp.institution_id = i.institution_id
            JOIN fee_exemptions e ON e.institution_id = i.institution_id AND e.student_id = i.student_id
                AND e.session_id = i.session_id AND e.status = 'pending'
            WHERE i.institution_id = ? AND i.id = ? AND i.total_amount - i.paid_amount > 0.009
              AND ((e.requested_concession_type <> 'Exempted' AND
                    (a.financial_purpose = 'tuition' OR (a.id IS NULL AND (fp.plan_type = 'tuition' OR EXISTS
                        (SELECT 1 FROM fee_invoice_items item WHERE item.institution_id = i.institution_id AND item.invoice_id = i.id AND item.category_type IN ('tuition','tuition_academic'))))))
                OR (e.requested_concession_type = 'Exempted' AND
                    (e.requested_fee_scope = 'both' OR e.requested_fee_scope = a.financial_purpose OR
                     (a.id IS NULL AND e.requested_fee_scope = fp.plan_type))))
        ) AS pending_concession");
        if (!$stmt) throw new RuntimeException('Unable to verify pending concession for printing.');
        $stmt->bind_param('ii', $institutionId, $invoiceId);
        $stmt->execute();
        $pending = (bool)$stmt->get_result()->fetch_column();
        $stmt->close();
        return $pending;
    }

    /**
     * Format a challan serial according to pattern tokens
     */
    public static function formatChallanSerial(array $row, string $pattern): string {
        $issueDate = !empty($row['issue_date']) ? (string)$row['issue_date'] : date('Y-m-d');
        try {
            $issueDt = new DateTime($issueDate);
        } catch (Exception $e) {
            $issueDt = new DateTime();
        }
        $invoiceId = (int)($row['invoice_id'] ?? $row['id'] ?? 0);
        $sequence = !empty($row['challan_sequence_no']) ? (int)$row['challan_sequence_no'] : $invoiceId;

        if (empty($row['challan_sequence_no']) && !empty($row['consumer_number'])) {
            return (string)$row['consumer_number'];
        }

        if ($pattern === '' && !empty($row['roll_voucher_no'])) {
            return (string)$row['roll_voucher_no'];
        }

        if ($pattern === '' && !empty($row['consumer_number'])) {
            return (string)$row['consumer_number'];
        }

        if ($pattern === '') {
            return $issueDt->format('ymd') . str_pad((string)$invoiceId, 6, '0', STR_PAD_LEFT);
        }

        return str_replace(
            ['{YEAR_4}', '{YEAR_2}', '{MONTH}', '{INVOICE_ID}', '{STUDENT_ID}', '{CONSUMER_NUMBER}', '{SEQ}', '{SEQ_PAD4}', '{SEQ_PAD6}'],
            [$issueDt->format('Y'), $issueDt->format('y'), $issueDt->format('m'), (string)$invoiceId, (string)($row['student_id'] ?? ''), (string)($row['consumer_number'] ?? ''), (string)$sequence, str_pad((string)$sequence, 4, '0', STR_PAD_LEFT), str_pad((string)$sequence, 6, '0', STR_PAD_LEFT)],
            $pattern
        );
    }

    /**
     * Parse Challan Copies from newline-separated string
     */
    public static function parseChallanCopies(?string $raw): array {
        $defaultCopies = ['Bank Copy', 'Office Copy', 'Student/Cust File Copy', 'Student/Customer Copy'];
        if (empty($raw)) {
            return $defaultCopies;
        }
        $copies = array_filter(array_map('trim', explode("\n", str_replace("\r", "", $raw))));
        $copies = !empty($copies) ? array_values($copies) : $defaultCopies;

        return array_slice($copies, 0, 4);
    }

    /**
     * Convert numeric amount to words (e.g. PKR Three Thousand Five Hundred Only)
     */
    public static function numberToWords(float $number, string $currencyName = 'PKR'): string {
        $isNegative = $number < 0;
        $absNumber = abs($number);
        $integerPart = (int)$absNumber;
        $fractionalPart = (int)round(($absNumber - $integerPart) * 100);

        if ($integerPart === 0 && $fractionalPart === 0) {
            return $currencyName . " Zero Only";
        }

        $dictionary = [
            0 => 'Zero', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four',
            5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
            10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen',
            14 => 'Fourteen', 15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen',
            18 => 'Eighteen', 19 => 'Nineteen', 20 => 'Twenty', 30 => 'Thirty',
            40 => 'Forty', 50 => 'Fifty', 60 => 'Sixty', 70 => 'Seventy',
            80 => 'Eighty', 90 => 'Ninety', 100 => 'Hundred', 1000 => 'Thousand',
            1000000 => 'Million', 1000000000 => 'Billion', 1000000000000 => 'Trillion'
        ];

        $prefix = $isNegative ? 'Negative ' : '';
        $words = $integerPart > 0 ? self::convertSubNumberToWords($integerPart, $dictionary) : '';
        if ($fractionalPart > 0) {
            if ($fractionalPart >= 100) {
                $integerPart += 1;
                $fractionalPart = 0;
                $words = self::convertSubNumberToWords($integerPart, $dictionary);
                return $currencyName . " " . $prefix . $words . " Only";
            }
            $paisaWords = self::convertSubNumberToWords($fractionalPart, $dictionary);
            if ($integerPart > 0) {
                return $currencyName . " " . $prefix . $words . " and " . $paisaWords . " Paisa Only";
            } else {
                return $currencyName . " " . $prefix . $paisaWords . " Paisa Only";
            }
        }
        return $currencyName . " " . $prefix . $words . " Only";
    }

    private static function convertSubNumberToWords(int $number, array $dictionary): string {
        $hyphen = '-';
        $conjunction = ' and ';
        $separator = ', ';

        if ($number < 21) {
            return $dictionary[$number] ?? (string)$number;
        }
        if ($number < 100) {
            $tens = ((int)($number / 10)) * 10;
            $units = $number % 10;
            $str = $dictionary[$tens];
            if ($units) $str .= $hyphen . $dictionary[$units];
            return $str;
        }
        if ($number < 1000) {
            $hundreds = (int)($number / 100);
            $remainder = $number % 100;
            $str = $dictionary[$hundreds] . ' ' . $dictionary[100];
            if ($remainder) $str .= $conjunction . self::convertSubNumberToWords($remainder, $dictionary);
            return $str;
        }

        $baseUnit = (int)pow(1000, floor(log($number, 1000)));
        $numBaseUnits = (int)($number / $baseUnit);
        $remainder = $number % $baseUnit;
        $unitName = $dictionary[$baseUnit] ?? '';
        $str = self::convertSubNumberToWords($numBaseUnits, $dictionary) . ' ' . $unitName;
        if ($remainder) {
            $str .= ($remainder < 100 ? $conjunction : $separator) . self::convertSubNumberToWords($remainder, $dictionary);
        }
        return $str;
    }

    /**
     * Get complete printable data for a single invoice challan
     */
    public function getPrintChallanData(string $token, ?int $studentId, bool $isStudentRole, array $institution = []): ?array {
        // Foreign institution array validation
        if (!empty($institution['id']) && (int)$institution['id'] !== $this->institutionId) {
            return null;
        }

        $token = trim($token);
        if (empty($token) || strlen($token) < 32 || strlen($token) > 64 || !preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
            return null;
        }

        if ($isStudentRole) {
            $sid = (int)($studentId ?? 0);
            if ($sid <= 0) {
                return null;
            }
            $sql = "SELECT
                    i.id as invoice_id, i.session_id, i.student_id, i.title, i.total_amount, i.discount_amount, i.discount_reason, i.paid_amount, i.status, i.due_date,
                    i.billing_period_key, i.billing_run_key, i.fee_assignment_id, i.installment_no, i.installment_count, sfpa.billing_mode,
                    CASE
                        WHEN i.issued_at IS NOT NULL AND (i.due_date IS NULL OR DATE(i.issued_at) <= i.due_date) THEN i.issued_at
                        WHEN i.issued_at IS NULL AND (i.due_date IS NULL OR DATE(i.created_at) <= i.due_date) THEN i.created_at
                        ELSE NULL
                    END as issue_date,
                    i.consumer_number, i.challan_sequence_no, i.late_fee_applied,
                    s.name as student_name, s.father_name, s.roll_no, s.class_name,
                    inst.institution_name as inst_name, inst.logo_path, inst.voucher_logo_url,
                    inst.bank_name, inst.account_title, inst.account_number, inst.challan_instructions,
                    inst.challan_copy_labels, inst.challan_line_padding, inst.challan_serial_pattern, inst.challan_sequence_scope
                FROM fee_invoices i
                LEFT JOIN student_fee_plan_assignments sfpa ON sfpa.id = i.fee_assignment_id AND sfpa.institution_id = i.institution_id
                LEFT JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                LEFT JOIN institutions inst ON i.institution_id = inst.id
                WHERE i.token = ? AND i.student_id = ? AND i.institution_id = ?
                  AND i.status NOT IN ('cancelled', 'exempted')";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) return null;
            $stmt->bind_param("sii", $token, $sid, $this->institutionId);
        } else {
            $sql = "SELECT
                    i.id as invoice_id, i.session_id, i.student_id, i.title, i.total_amount, i.discount_amount, i.discount_reason, i.paid_amount, i.status, i.due_date,
                    i.billing_period_key, i.billing_run_key, i.fee_assignment_id, i.installment_no, i.installment_count, sfpa.billing_mode,
                    CASE
                        WHEN i.issued_at IS NOT NULL AND (i.due_date IS NULL OR DATE(i.issued_at) <= i.due_date) THEN i.issued_at
                        WHEN i.issued_at IS NULL AND (i.due_date IS NULL OR DATE(i.created_at) <= i.due_date) THEN i.created_at
                        ELSE NULL
                    END as issue_date,
                    i.consumer_number, i.challan_sequence_no, i.late_fee_applied,
                    s.name as student_name, s.father_name, s.roll_no, s.class_name,
                    inst.institution_name as inst_name, inst.logo_path, inst.voucher_logo_url,
                    inst.bank_name, inst.account_title, inst.account_number, inst.challan_instructions,
                    inst.challan_copy_labels, inst.challan_line_padding, inst.challan_serial_pattern, inst.challan_sequence_scope
                FROM fee_invoices i
                LEFT JOIN student_fee_plan_assignments sfpa ON sfpa.id = i.fee_assignment_id AND sfpa.institution_id = i.institution_id
                LEFT JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                LEFT JOIN institutions inst ON i.institution_id = inst.id
                WHERE i.token = ? AND i.institution_id = ?
                  AND i.status NOT IN ('cancelled', 'exempted')";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) return null;
            $stmt->bind_param("si", $token, $this->institutionId);
        }

        $stmt->execute();
        $data = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$data) return null;
        if (self::hasPendingConcession($this->conn, $this->institutionId, (int)$data['invoice_id'])) return null;

        require_once __DIR__ . '/FeeCarryForwardService.php';
        $priorOpen = FeeCarryForwardService::priorOpen($this->conn, $this->institutionId, $data);
        $priorBalance = array_sum(array_column($priorOpen, 'balance_amount'));
        $data['print_payable_amount'] = FeeCarryForwardService::payableAmount($data, $priorOpen);
        if ($priorBalance > 0) {
            $data['carried_installments'] = $priorOpen;
            $data['carried_balance'] = $priorBalance;
        }

        $emergencyReferences = self::getEmergencyVoucherReferences($this->conn, $this->institutionId, [(int)$data['invoice_id']]);
        self::applyEmergencyVoucherReference($data, $emergencyReferences[(int)$data['invoice_id']] ?? null);

        // Double-check student IDOR
        if ($isStudentRole && (int)($data['student_id'] ?? 0) !== (int)$studentId) {
            return null;
        }

        // Sanitize consumer number
        if (!empty($data['consumer_number']) && !preg_match('/^[A-Za-z0-9_-]+$/', $data['consumer_number'])) {
            $data['consumer_number'] = 'INVALID_FORMAT';
        }

        $bank_name = !empty($data['bank_name']) ? $data['bank_name'] : "Any Scheduled Bank";
        $acc_title = !empty($data['account_title']) ? $data['account_title'] : $data['inst_name'];
        $acc_num   = !empty($data['account_number']) ? $data['account_number'] : "-------------------";
        $logo_src  = !empty($data['voucher_logo_url']) ? $data['voucher_logo_url'] : $data['logo_path'];
        $logo_src  = !empty($logo_src) ? $logo_src : '';

        if (!empty($logo_src) && strpos($logo_src, 'http') === false) {
            $app_root_url = rtrim(getAppBaseUrl(), '/');
            $logo_src = rtrim($app_root_url, '/') . '/' . ltrim($logo_src, '/');
        }

        $rollBase = preg_replace('/[^A-Za-z0-9_-]/', '', preg_replace('/\s+/', '', trim((string)($data['roll_no'] ?? ''))));
        if ($rollBase !== '') {
            $rankStmt = $this->conn->prepare("SELECT COUNT(*) AS voucher_rank FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND session_id <=> ? AND id <= ?");
            if ($rankStmt) {
                $invId = (int)$data['invoice_id'];
                $sid = (int)$data['student_id'];
                $sessId = $data['session_id'] !== null ? (int)$data['session_id'] : null;
                $rankStmt->bind_param("iiii", $this->institutionId, $sid, $sessId, $invId);
                $rankStmt->execute();
                $rank = (int)($rankStmt->get_result()->fetch_assoc()['voucher_rank'] ?? 0);
                $rankStmt->close();
                if ($rank > 0) {
                    $data['roll_voucher_no'] = $rollBase . '_' . $rank;
                }
            }
        }

        $data['voucher_no'] = self::formatChallanSerial($data, trim((string)($data['challan_serial_pattern'] ?? '')));

        $currency_name = defined('INST_CURRENCY_NAME') ? INST_CURRENCY_NAME : 'PKR';
        $amount_in_words = self::numberToWords((float)($data['print_payable_amount'] ?? $data['total_amount']), $currency_name);
        $copies = self::parseChallanCopies($data['challan_copy_labels'] ?? '');

        // Phase 4: Fetch itemized lines for challan layout
        $invItems = [];
        $itmStmt = $this->conn->prepare("SELECT item.fee_head_title, item.category_type, item.amount, item.discount_amount, sfpa.billing_mode AS assignment_billing_mode
            FROM fee_invoice_items item
            LEFT JOIN student_fee_plan_assignments sfpa ON sfpa.id = item.fee_assignment_id AND sfpa.institution_id = item.institution_id
            WHERE item.invoice_id = ? AND item.institution_id = ? ORDER BY item.sort_order ASC, item.id ASC");
        if ($itmStmt) {
            $invId = (int)$data['invoice_id'];
            $itmStmt->bind_param("ii", $invId, $this->institutionId);
            $itmStmt->execute();
            $invItems = $itmStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $itmStmt->close();
        }

        return [
            'data' => $data,
            'bank_name' => $bank_name,
            'acc_title' => $acc_title,
            'acc_num' => $acc_num,
            'logo_src' => $logo_src,
            'amount_in_words' => $amount_in_words,
            'copies' => $copies,
            'items' => $invItems,
            'line_item_padding' => max(0, (int)($data['challan_line_padding'] ?? 0))
        ];
    }

    /**
     * Fetch and process bulk voucher invoices data with just-in-time late fee calculation
     */
    public static function getBulkVoucherData(mysqli $conn, int $instId, array $tokens, array $institution, ?int $studentId = null, bool $isStudentRole = false): array {
        if (empty($tokens)) {
            return [];
        }

        // Foreign institution array validation
        if (!empty($institution['id']) && (int)$institution['id'] !== $instId) {
            return [];
        }

        // Student role requires a valid authenticated studentId
        if ($isStudentRole && ($studentId === null || $studentId <= 0)) {
            return [];
        }

        // Validate and clean token shapes
        $cleanedTokens = [];
        foreach ($tokens as $t) {
            $trimmed = trim((string)$t);
            if (strlen($trimmed) < 32 || strlen($trimmed) > 64 || !preg_match('/^[a-f0-9]{32,64}$/i', $trimmed)) {
                return [];
            }
            $cleanedTokens[] = $trimmed;
        }

        // Deduplicate tokens
        $uniqueTokens = array_values(array_unique($cleanedTokens));
        if (empty($uniqueTokens)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($uniqueTokens), '?'));
        $sql = "SELECT i.id as invoice_id, i.token, i.session_id, i.student_id, i.title, i.total_amount, i.discount_amount, i.discount_reason, i.paid_amount, i.status, i.due_date,
                       i.billing_period_key, i.installment_no, i.installment_count, sfpa.billing_mode,
                       CASE
                           WHEN i.issued_at IS NOT NULL AND (i.due_date IS NULL OR DATE(i.issued_at) <= i.due_date) THEN i.issued_at
                           WHEN i.issued_at IS NULL AND (i.due_date IS NULL OR DATE(i.created_at) <= i.due_date) THEN i.created_at
                           ELSE NULL
                       END as issue_date,
                       i.consumer_number, i.challan_sequence_no, i.late_fee_applied, s.name as student_name, s.father_name, s.roll_no, s.class_name,
                       inst.institution_name as inst_name, inst.logo_path, inst.voucher_logo_url, inst.bank_name,
                       inst.account_title, inst.account_number, inst.challan_instructions,
                       inst.challan_copy_labels, inst.challan_serial_pattern
                FROM fee_invoices i
                LEFT JOIN student_fee_plan_assignments sfpa ON sfpa.id = i.fee_assignment_id AND sfpa.institution_id = i.institution_id
                LEFT JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                LEFT JOIN institutions inst ON i.institution_id = inst.id
                WHERE i.token IN ($placeholders) AND i.institution_id = ?
                  AND i.status NOT IN ('cancelled', 'exempted')";

        $types = str_repeat('s', count($uniqueTokens)) . 'i';
        $params = array_merge($uniqueTokens, [$instId]);

        if ($isStudentRole) {
            $sql .= " AND i.student_id = ?";
            $types .= "i";
            $params[] = (int)$studentId;
        }

        $sql .= " ORDER BY i.id ASC";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $results = $stmt->get_result();

        $invoices = [];
        while ($row = $results->fetch_assoc()) {
            $invoices[] = $row;
        }
        $stmt->close();

        // Mixed-token / partial result fail-closed guard:
        // If the number of matching invoices does not equal the requested unique token count,
        // a token is foreign, cross-student, or invalid. Fail closed to prevent partial leaks.
        if (count($invoices) !== count($uniqueTokens)) {
            return [];
        }
        foreach ($invoices as $invoice) {
            if (self::hasPendingConcession($conn, $instId, (int)$invoice['invoice_id'])) return [];
        }

        $emergencyReferences = self::getEmergencyVoucherReferences($conn, $instId, array_map('intval', array_column($invoices, 'invoice_id')));
        foreach ($invoices as &$invoice) {
            self::applyEmergencyVoucherReference($invoice, $emergencyReferences[(int)$invoice['invoice_id']] ?? null);
        }
        unset($invoice);

        // Fetch fee_invoice_items for all loaded invoices
        $invoiceIds = array_column($invoices, 'invoice_id');
        $itemsByInvoice = [];
        if (!empty($invoiceIds)) {
            $itmPlaceholders = implode(',', array_fill(0, count($invoiceIds), '?'));
            $itmTypes = str_repeat('i', count($invoiceIds)) . 'i';
            $itmParams = array_merge($invoiceIds, [$instId]);
            $itmStmt = $conn->prepare("SELECT item.invoice_id, item.fee_head_title, item.category_type, item.amount, item.discount_amount, sfpa.billing_mode AS assignment_billing_mode
                FROM fee_invoice_items item
                LEFT JOIN student_fee_plan_assignments sfpa ON sfpa.id = item.fee_assignment_id AND sfpa.institution_id = item.institution_id
                WHERE item.invoice_id IN ($itmPlaceholders) AND item.institution_id = ? ORDER BY item.sort_order ASC, item.id ASC");
            if ($itmStmt) {
                $itmStmt->bind_param($itmTypes, ...$itmParams);
                $itmStmt->execute();
                $itmRes = $itmStmt->get_result();
                while ($itmRow = $itmRes->fetch_assoc()) {
                    $itemsByInvoice[$itmRow['invoice_id']][] = $itmRow;
                }
                $itmStmt->close();
            }
        }

        require_once __DIR__ . '/FeeCarryForwardService.php';
        $carriedByInvoice = FeeCarryForwardService::priorOpenMany($conn, $instId, array_map('intval', $invoiceIds));
        foreach ($invoices as &$data) {
            $data['items'] = $itemsByInvoice[$data['invoice_id']] ?? [];

            $priorOpen = $carriedByInvoice[(int)$data['invoice_id']] ?? [];
            $priorBalance = array_sum(array_column($priorOpen, 'balance_amount'));
            $data['print_payable_amount'] = FeeCarryForwardService::payableAmount($data, $priorOpen);
            if ($priorOpen) {
                $data['carried_installments'] = $priorOpen;
                $data['carried_balance'] = $priorBalance;
            }

            $currency_name = defined('INST_CURRENCY_NAME') ? INST_CURRENCY_NAME : 'PKR';
            $data['amount_in_words'] = self::numberToWords((float)($data['print_payable_amount'] ?? $data['total_amount']), $currency_name);
            $data['acc_num'] = !empty($data['account_number']) ? $data['account_number'] : "-------------------";
            $data['bank_name'] = !empty($data['bank_name']) ? $data['bank_name'] : "Any Scheduled Bank";

            $logo_src = !empty($data['voucher_logo_url']) ? $data['voucher_logo_url'] : ($data['logo_path'] ?? '');
            if (!empty($logo_src) && strpos($logo_src, 'http') === false) {
                $app_root_url = rtrim(getAppBaseUrl(), '/');
                $logo_src = $app_root_url . '/' . ltrim($logo_src, '/');
            }
            $data['resolved_logo_src'] = $logo_src;

            $rollBase = preg_replace('/[^A-Za-z0-9_-]/', '', preg_replace('/\s+/', '', trim((string)($data['roll_no'] ?? ''))));
            if ($rollBase !== '') {
                $rankStmt = $conn->prepare("SELECT COUNT(*) AS voucher_rank FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND session_id <=> ? AND id <= ?");
                if ($rankStmt) {
                    $invId = (int)$data['invoice_id'];
                    $sid = (int)$data['student_id'];
                    $sessId = $data['session_id'] !== null ? (int)$data['session_id'] : null;
                    $rankStmt->bind_param("iiii", $instId, $sid, $sessId, $invId);
                    $rankStmt->execute();
                    $rank = (int)($rankStmt->get_result()->fetch_assoc()['voucher_rank'] ?? 0);
                    $rankStmt->close();
                    if ($rank > 0) {
                        $data['roll_voucher_no'] = $rollBase . '_' . $rank;
                    }
                }
            }

            $data['voucher_no'] = self::formatChallanSerial($data, trim((string)($data['challan_serial_pattern'] ?? '')));
        }
        unset($data);

        return $invoices;
    }

    private static function getEmergencyVoucherReferences(mysqli $conn, int $institutionId, array $invoiceIds): array {
        $invoiceIds=array_values(array_unique(array_filter(array_map('intval',$invoiceIds),static fn(int $id): bool => $id>0)));
        if (!$invoiceIds) return [];
        $placeholders=implode(',',array_fill(0,count($invoiceIds),'?'));
        $types='i'.str_repeat('i',count($invoiceIds));
        $params=array_merge([$institutionId],$invoiceIds);
        $stmt=$conn->prepare("SELECT p.invoice_id,
                GROUP_CONCAT(DISTINCT COALESCE(r.receipt_code,sp.external_reference,c.source_reference) ORDER BY COALESCE(r.receipt_code,sp.external_reference,c.source_reference) SEPARATOR ', ') credit_source_references,
                GROUP_CONCAT(DISTINCT c.source_type ORDER BY c.source_type SEPARATOR ',') credit_source_types,
                SUM(a.amount) credit_paid_amount
            FROM student_fee_credit_applications a
            JOIN fee_payments p ON p.id=a.fee_payment_id AND p.institution_id=a.institution_id AND p.status='captured'
            JOIN student_fee_credits c ON c.id=a.credit_id AND c.institution_id=a.institution_id
            LEFT JOIN emergency_receipts r ON r.id=c.emergency_receipt_id AND r.institution_id=c.institution_id AND r.status='reconciled'
            LEFT JOIN fee_payment_suspense sp ON c.source_type='bank_suspense' AND sp.id=c.source_id AND sp.institution_id=c.institution_id
            WHERE a.institution_id=? AND a.reversed_at IS NULL AND p.invoice_id IN ($placeholders)
            GROUP BY p.invoice_id");
        if (!$stmt) return [];
        $stmt->bind_param($types,...$params); $stmt->execute(); $rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        $references=[];
        foreach ($rows as $row) $references[(int)$row['invoice_id']]=$row;
        return $references;
    }

    private static function applyEmergencyVoucherReference(array &$invoice, ?array $reference): void {
        $paid=(float)($invoice['paid_amount'] ?? 0);
        if (($invoice['status'] ?? '') !== 'paid' || $paid<=0 || !$reference || (float)($reference['credit_paid_amount'] ?? 0)+0.009<$paid) return;
        $codes=trim((string)($reference['credit_source_references'] ?? ''));
        if ($codes==='') return;
        $invoice['display_voucher_number']=$codes;
        $invoice['credit_source_references']=$codes;
        $invoice['credit_source_types']=(string)($reference['credit_source_types'] ?? '');
        if ($invoice['credit_source_types']==='emergency_receipt') $invoice['emergency_voucher_numbers']=$codes;
    }

    /**
     * Build read-only final-settlement account statements for one issued run.
     * Existing challans remain separate legal records; this only consolidates
     * their current open balances for review and printing.
     */
    public static function getFinalSettlementStatements(mysqli $conn, int $instId, string $runKey): array {
        $runKey = trim($runKey);
        if ($instId <= 0 || !preg_match('/^[a-f0-9]{32}$/i', $runKey)) {
            return [];
        }

        $runStmt = $conn->prepare("SELECT i.id, i.student_id, i.session_id, i.billing_period_key
            FROM fee_invoices i
            WHERE i.institution_id = ? AND i.billing_run_key = ?
              AND i.status NOT IN ('cancelled', 'exempted')
            ORDER BY i.student_id, i.session_id, i.id");
        if (!$runStmt) return [];
        $runStmt->bind_param('is', $instId, $runKey);
        $runStmt->execute();
        $issuedRows = $runStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $runStmt->close();
        if (!$issuedRows) return [];

        $accountKeys = [];
        foreach ($issuedRows as $row) {
            if (!str_starts_with((string)($row['billing_period_key'] ?? ''), 'settlement:')) {
                return [];
            }
            $studentId = (int)$row['student_id'];
            $sessionId = (int)$row['session_id'];
            if ($studentId <= 0 || $sessionId <= 0) return [];
            $accountKeys[$studentId . ':' . $sessionId] = [$studentId, $sessionId];
        }

        $statements = [];
        $invoiceStmt = $conn->prepare("SELECT i.id AS invoice_id, i.student_id, i.session_id, i.title, i.due_date,
                   i.total_amount, i.paid_amount, i.consumer_number, i.billing_run_key,
                    CASE
                        WHEN i.issued_at IS NOT NULL AND (i.due_date IS NULL OR DATE(i.issued_at) <= i.due_date) THEN i.issued_at
                        WHEN i.issued_at IS NULL AND (i.due_date IS NULL OR DATE(i.created_at) <= i.due_date) THEN i.created_at
                        ELSE NULL
                    END AS issue_date,
                    s.name AS student_name, s.roll_no, s.class_name,
                   ses.session_name
            FROM fee_invoices i
            JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
            LEFT JOIN academic_sessions ses ON ses.id = i.session_id AND ses.institution_id = i.institution_id
            WHERE i.institution_id = ? AND i.student_id = ? AND i.session_id = ?
              AND i.status NOT IN ('cancelled', 'exempted')
              AND (ROUND(i.total_amount - i.paid_amount, 2) > 0 OR i.billing_run_key = ?)
            ORDER BY i.due_date, i.id");
        if (!$invoiceStmt) return [];

        foreach ($accountKeys as [$studentId, $sessionId]) {
            $invoiceStmt->bind_param('iiis', $instId, $studentId, $sessionId, $runKey);
            $invoiceStmt->execute();
            $rows = $invoiceStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            if (!$rows) continue;

            $existingTotal = 0.0;
            $newTotal = 0.0;
            $hasRunInvoice = false;
            foreach ($rows as &$row) {
                $row['open_amount'] = round(max(0, (float)$row['total_amount'] - (float)$row['paid_amount']), 2);
                $row['is_new_settlement'] = hash_equals($runKey, (string)($row['billing_run_key'] ?? ''));
                if ($row['is_new_settlement']) {
                    $hasRunInvoice = true;
                    $newTotal += $row['open_amount'];
                } else {
                    $existingTotal += $row['open_amount'];
                }
            }
            unset($row);
            if (!$hasRunInvoice) continue;

            $head = $rows[0];
            $statements[] = [
                'student_id' => $studentId,
                'session_id' => $sessionId,
                'student_name' => (string)$head['student_name'],
                'roll_no' => (string)($head['roll_no'] ?? ''),
                'class_name' => (string)($head['class_name'] ?? ''),
                'session_name' => (string)($head['session_name'] ?? ''),
                'existing_open_total' => round($existingTotal, 2),
                'new_settlement_total' => round($newTotal, 2),
                'account_outstanding_total' => round($existingTotal + $newTotal, 2),
                'invoices' => $rows,
            ];
        }
        $invoiceStmt->close();

        return $statements;
    }

    /**
     * Resolve public institution record by fee invoice token
     */
    public static function resolvePublicInvoiceInstitution(mysqli $conn, string $token): ?array {
        $instStmt = $conn->prepare("
            SELECT inst.*
            FROM fee_invoices fi
            JOIN institutions inst ON inst.id = fi.institution_id
            WHERE fi.token = ? AND inst.approval_status IN ('approved', 'active')
            LIMIT 1
        ");
        if (!$instStmt) {
            return null;
        }
        $instStmt->bind_param("s", $token);
        $instStmt->execute();
        $institution = $instStmt->get_result()->fetch_assoc();
        $instStmt->close();
        return $institution ?: null;
    }

    /**
     * Resolve a student after a public two-factor identity check.
     * A roll number is never sufficient by itself: callers must also supply the
     * student's date of birth or a full student/father CNIC/B-Form number.
     */
    private static function resolvePublicVoucherStudent(mysqli $conn, string $rollNumber, string $verification): ?array {
        $rollNumber = trim($rollNumber);
        $verification = trim($verification);
        if ($rollNumber === '' || strlen($rollNumber) > 64 || $verification === '' || strlen($verification) > 32) {
            return null;
        }

        $verificationDate = null;
        $verificationDigits = preg_replace('/\D+/', '', $verification);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $verification);
        if ($date && $date->format('Y-m-d') === $verification) {
            $verificationDate = $verification;
        } elseif (strlen($verificationDigits) !== 13) {
            return null;
        }

        $studentStmt = $conn->prepare("
            SELECT s.id, s.institution_id, s.name, s.roll_no, s.dob, s.cnic, s.father_cnic,
                   inst.active_session_id
            FROM students s
            JOIN institutions inst ON inst.id = s.institution_id
            WHERE s.roll_no = ?
              AND inst.approval_status IN ('approved', 'active')
            LIMIT 10
        ");
        if (!$studentStmt) {
            return null;
        }
        $studentStmt->bind_param('s', $rollNumber);
        $studentStmt->execute();
        $result = $studentStmt->get_result();
        $matches = [];
        while ($student = $result->fetch_assoc()) {
            $verified = $verificationDate !== null
                ? hash_equals((string)($student['dob'] ?? ''), $verificationDate)
                : in_array($verificationDigits, [
                    preg_replace('/\D+/', '', (string)($student['cnic'] ?? '')),
                    preg_replace('/\D+/', '', (string)($student['father_cnic'] ?? '')),
                ], true);
            if ($verified) {
                $matches[] = $student;
            }
        }
        $studentStmt->close();

        if (count($matches) !== 1) {
            return null;
        }

        return $matches[0];
    }

    /**
     * Return the verified student's voucher history without exposing identity data.
     * Cancelled and exempted vouchers remain visible for an accurate history, but
     * only valid printable vouchers receive an action URL token.
     */
    public static function findPublicStudentVouchers(mysqli $conn, string $rollNumber, string $verification): ?array {
        $student = self::resolvePublicVoucherStudent($conn, $rollNumber, $verification);
        if ($student === null) {
            return null;
        }

        $studentId = (int)$student['id'];
        $institutionId = (int)$student['institution_id'];
        $invoiceStmt = $conn->prepare("
            SELECT fi.id, fi.session_id, fi.consumer_number, fi.title, fi.total_amount, fi.paid_amount,
                   fi.status, fi.due_date,
                   CASE
                       WHEN fi.issued_at IS NOT NULL AND (fi.due_date IS NULL OR DATE(fi.issued_at) <= fi.due_date) THEN fi.issued_at
                       WHEN fi.issued_at IS NULL AND (fi.due_date IS NULL OR DATE(fi.created_at) <= fi.due_date) THEN fi.created_at
                       ELSE NULL
                   END AS issue_date,
                   fi.token
            FROM fee_invoices fi
            JOIN institutions inst ON inst.id = fi.institution_id
            WHERE fi.institution_id = ?
              AND fi.student_id = ?
            ORDER BY (fi.session_id = inst.active_session_id) DESC,
                     COALESCE(fi.issued_at, fi.created_at) DESC,
                     fi.id DESC
            LIMIT 100
        ");
        if (!$invoiceStmt) {
            return null;
        }
        $invoiceStmt->bind_param('ii', $institutionId, $studentId);
        $invoiceStmt->execute();
        $result = $invoiceStmt->get_result();
        $vouchers = [];
        $activeSessionId = (int)($student['active_session_id'] ?? 0);
        $currentPayableCount = 0;
        $hasCurrentOpenBalance = false;
        while ($invoice = $result->fetch_assoc()) {
            $status = strtolower(trim((string)($invoice['status'] ?? 'unpaid')));
            $token = (string)($invoice['token'] ?? '');
            $total = (float)($invoice['total_amount'] ?? 0);
            $paid = (float)($invoice['paid_amount'] ?? 0);
            $canOpen = !in_array($status, ['cancelled', 'exempted'], true)
                && preg_match('/^[a-f0-9]{32,64}$/i', $token) === 1;
            if ((int)($invoice['session_id'] ?? 0) === $activeSessionId && !in_array($status, ['cancelled', 'exempted'], true)) {
                $currentPayableCount++;
                $hasCurrentOpenBalance = $hasCurrentOpenBalance || ($total - $paid) > 0.009;
            }

            $vouchers[] = [
                'id' => (int)$invoice['id'],
                'reference' => trim((string)($invoice['consumer_number'] ?? '')) ?: '#' . (int)$invoice['id'],
                'title' => trim((string)($invoice['title'] ?? '')) ?: 'Fee voucher',
                'total_amount' => $total,
                'paid_amount' => $paid,
                'balance_amount' => round(max(0, $total - $paid), 2),
                'status' => $status !== '' ? $status : 'unpaid',
                'due_date' => $status === 'paid' ? null : ($invoice['due_date'] ?? null),
                'issue_date' => $invoice['issue_date'] ?? null,
                'token' => $canOpen ? $token : null,
                'can_open' => $canOpen,
            ];
        }
        $invoiceStmt->close();

        require_once __DIR__ . '/FeeCarryForwardService.php';
        $carriedByInvoice = FeeCarryForwardService::priorOpenMany($conn, $institutionId, array_column($vouchers, 'id'));
        foreach ($vouchers as &$voucher) {
            $priorOpen = $carriedByInvoice[(int)$voucher['id']] ?? [];
            $voucher['carried_balance'] = round(array_sum(array_column($priorOpen, 'balance_amount')), 2);
            $voucher['payable_with_carry'] = FeeCarryForwardService::payableAmount($voucher, $priorOpen);
        }
        unset($voucher);

        $allIssuedPaid = $currentPayableCount > 0 && !$hasCurrentOpenBalance;
        $annualFeesPaid = false;
        if ($allIssuedPaid && $activeSessionId > 0) {
            $contractStmt = $conn->prepare("SELECT COUNT(*) AS contract_count,
                    COUNT(a.contract_net_amount) AS snapshot_count,
                    COALESCE(SUM(a.contract_net_amount), 0) AS contract_total,
                    COALESCE(SUM(
                        (SELECT COALESCE(SUM(fi.paid_amount), 0)
                           FROM fee_invoices fi
                          WHERE fi.institution_id = a.institution_id
                            AND fi.fee_assignment_id = a.id
                            AND fi.status NOT IN ('cancelled','exempted'))
                        + (SELECT COALESCE(SUM(fii.paid_amount), 0)
                             FROM fee_invoice_items fii
                             JOIN fee_invoices legacy
                               ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                            WHERE fii.institution_id = a.institution_id
                              AND fii.fee_assignment_id = a.id
                              AND legacy.fee_assignment_id IS NULL
                              AND legacy.status NOT IN ('cancelled','exempted'))
                    ), 0) AS contract_paid
                FROM student_fee_plan_assignments a
                WHERE a.institution_id = ? AND a.student_id = ? AND a.session_id = ?
                  AND a.status = 'active'");
            if ($contractStmt) {
                $contractStmt->bind_param('iii', $institutionId, $studentId, $activeSessionId);
                $contractStmt->execute();
                $contract = $contractStmt->get_result()->fetch_assoc() ?: [];
                $contractStmt->close();
                $contractCount = (int)($contract['contract_count'] ?? 0);
                $contractTotal = round((float)($contract['contract_total'] ?? 0), 2);
                $contractPaid = round((float)($contract['contract_paid'] ?? 0), 2);
                $annualFeesPaid = $contractCount > 0
                    && (int)($contract['snapshot_count'] ?? 0) === $contractCount
                    && $contractTotal > 0.009
                    && $contractPaid + 0.009 >= $contractTotal;
            }
        }

        return [
            'student' => [
                'name' => (string)($student['name'] ?? ''),
                'roll_no' => (string)($student['roll_no'] ?? ''),
            ],
            'vouchers' => $vouchers,
            'payment_status' => $annualFeesPaid ? 'annual_paid' : ($allIssuedPaid ? 'issued_paid' : null),
        ];
    }

    /**
     * Backward-compatible latest printable voucher lookup.
     */
    public static function findPublicVoucherToken(mysqli $conn, string $rollNumber, string $verification): ?string {
        $lookup = self::findPublicStudentVouchers($conn, $rollNumber, $verification);
        if ($lookup === null) {
            return null;
        }

        foreach ($lookup['vouchers'] as $voucher) {
            if (!empty($voucher['can_open']) && is_string($voucher['token'])) {
                return $voucher['token'];
            }
        }

        return null;
    }
}
