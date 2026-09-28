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
                    i.id as invoice_id, i.session_id, i.student_id, i.title, i.total_amount, i.paid_amount, i.status, i.due_date,
                    i.created_at as issue_date, i.consumer_number, i.challan_sequence_no, i.late_fee_applied,
                    s.name as student_name, s.father_name, s.roll_no, s.class_name,
                    inst.institution_name as inst_name, inst.logo_path, inst.voucher_logo_url,
                    inst.bank_name, inst.account_title, inst.account_number, inst.challan_instructions,
                    inst.challan_copy_labels, inst.challan_line_padding, inst.challan_serial_pattern, inst.challan_sequence_scope
                FROM fee_invoices i
                LEFT JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                LEFT JOIN institutions inst ON i.institution_id = inst.id
                WHERE i.token = ? AND i.student_id = ? AND i.institution_id = ?";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) return null;
            $stmt->bind_param("sii", $token, $sid, $this->institutionId);
        } else {
            $sql = "SELECT
                    i.id as invoice_id, i.session_id, i.student_id, i.title, i.total_amount, i.paid_amount, i.status, i.due_date,
                    i.created_at as issue_date, i.consumer_number, i.challan_sequence_no, i.late_fee_applied,
                    s.name as student_name, s.father_name, s.roll_no, s.class_name,
                    inst.institution_name as inst_name, inst.logo_path, inst.voucher_logo_url,
                    inst.bank_name, inst.account_title, inst.account_number, inst.challan_instructions,
                    inst.challan_copy_labels, inst.challan_line_padding, inst.challan_serial_pattern, inst.challan_sequence_scope
                FROM fee_invoices i
                LEFT JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                LEFT JOIN institutions inst ON i.institution_id = inst.id
                WHERE i.token = ? AND i.institution_id = ?";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) return null;
            $stmt->bind_param("si", $token, $this->institutionId);
        }

        $stmt->execute();
        $data = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$data) return null;

        // Double-check student IDOR
        if ($isStudentRole && (int)($data['student_id'] ?? 0) !== (int)$studentId) {
            return null;
        }

        // Auto-Penalty Engine: Just-in-Time Late Fee Application
        if (($data['late_fee_applied'] ?? 0) == 0
            && ($data['status'] ?? '') !== 'paid'
            && (float)($data['paid_amount'] ?? 0) < (float)$data['total_amount']) {
            $policy_stmt = $this->conn->prepare("SELECT late_fee_enabled, late_fee_apply_on_print, late_fee_type, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
            if ($policy_stmt) {
                $policy_stmt->bind_param("i", $this->institutionId);
                $policy_stmt->execute();
                $policy = $policy_stmt->get_result()->fetch_assoc();
                $policy_stmt->close();

                if ($policy && !empty($policy['late_fee_enabled']) && !empty($policy['late_fee_apply_on_print']) && floatval($policy['late_fee_value'] ?? 0) > 0) {
                    $grace = intval($policy['late_fee_grace_days'] ?? 0);
                    $due_dt = new DateTime($data['due_date']);
                    $today = new DateTime('now', $this->instTz);

                    $threshold = clone $due_dt;
                    if ($grace > 0) $threshold->modify("+$grace days");

                    if ($today->format('Y-m-d') > $threshold->format('Y-m-d')) {
                        $fee_rate = floatval($policy['late_fee_value']);
                        $fee_amt = ($policy['late_fee_type'] === 'fixed') ? $fee_rate : ($data['total_amount'] * ($fee_rate / 100));
                        $fee_amt = round($fee_amt, 2);

                        $upd = $this->conn->prepare("UPDATE fee_invoices SET total_amount = total_amount + ?, late_fee_applied = 1, late_fee_amount = ?, title = CONCAT(title, ' + Late Fee') WHERE id = ? AND institution_id = ? AND status != 'paid' AND paid_amount < total_amount AND late_fee_applied = 0");
                        if ($upd) {
                            $upd->bind_param("ddii", $fee_amt, $fee_amt, $data['invoice_id'], $this->institutionId);
                            if ($upd->execute() && $upd->affected_rows > 0) {
                                $data['total_amount'] += $fee_amt;
                                $data['title'] .= ' + Late Fee';
                            }
                            $upd->close();
                        }
                    }
                }
            }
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
        $amount_in_words = self::numberToWords((float)$data['total_amount'], $currency_name);
        $copies = self::parseChallanCopies($data['challan_copy_labels'] ?? '');

        // Phase 4: Fetch itemized lines for challan layout
        $invItems = [];
        $itmStmt = $this->conn->prepare("SELECT fee_head_title, category_type, amount FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ? ORDER BY sort_order ASC, id ASC");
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
        $sql = "SELECT i.id as invoice_id, i.token, i.session_id, i.student_id, i.title, i.total_amount, i.paid_amount, i.status, i.due_date, i.created_at as issue_date,
                       i.consumer_number, i.challan_sequence_no, i.late_fee_applied, s.name as student_name, s.father_name, s.roll_no, s.class_name,
                       inst.institution_name as inst_name, inst.logo_path, inst.voucher_logo_url, inst.bank_name,
                       inst.account_title, inst.account_number, inst.challan_instructions,
                       inst.challan_copy_labels, inst.challan_serial_pattern
                FROM fee_invoices i
                LEFT JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                LEFT JOIN institutions inst ON i.institution_id = inst.id
                WHERE i.token IN ($placeholders) AND i.institution_id = ?";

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

        // Fetch late fee policy
        $policy = null;
        $policy_stmt = $conn->prepare("SELECT late_fee_enabled, late_fee_apply_on_print, late_fee_type, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
        if ($policy_stmt) {
            $policy_stmt->bind_param("i", $instId);
            $policy_stmt->execute();
            $policy = $policy_stmt->get_result()->fetch_assoc();
            $policy_stmt->close();
        }

        $timezone = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
        $today = new DateTime('now', $timezone);

        $upd_stmt = null;
        if ($policy && !empty($policy['late_fee_enabled']) && !empty($policy['late_fee_apply_on_print']) && floatval($policy['late_fee_value'] ?? 0) > 0) {
            $upd_stmt = $conn->prepare("UPDATE fee_invoices SET total_amount = total_amount + ?, late_fee_applied = 1, late_fee_amount = ?, title = CONCAT(title, ' + Late Fee') WHERE id = ? AND institution_id = ? AND status != 'paid' AND paid_amount < total_amount AND late_fee_applied = 0");
        }

        // Fetch fee_invoice_items for all loaded invoices
        $invoiceIds = array_column($invoices, 'invoice_id');
        $itemsByInvoice = [];
        if (!empty($invoiceIds)) {
            $itmPlaceholders = implode(',', array_fill(0, count($invoiceIds), '?'));
            $itmTypes = str_repeat('i', count($invoiceIds)) . 'i';
            $itmParams = array_merge($invoiceIds, [$instId]);
            $itmStmt = $conn->prepare("SELECT invoice_id, fee_head_title, category_type, amount FROM fee_invoice_items WHERE invoice_id IN ($itmPlaceholders) AND institution_id = ? ORDER BY sort_order ASC, id ASC");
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

        foreach ($invoices as &$data) {
            $data['items'] = $itemsByInvoice[$data['invoice_id']] ?? [];

            // Just-in-Time Late Fee Application
            if (($data['late_fee_applied'] ?? 0) == 0
                && ($data['status'] ?? '') !== 'paid'
                && (float)($data['paid_amount'] ?? 0) < (float)$data['total_amount']
                && $upd_stmt) {
                $grace = intval($policy['late_fee_grace_days'] ?? 0);
                $due_dt = new DateTime($data['due_date']);
                $threshold = clone $due_dt;
                if ($grace > 0) $threshold->modify("+$grace days");

                if ($today->format('Y-m-d') > $threshold->format('Y-m-d')) {
                    $fee_rate = floatval($policy['late_fee_value']);
                    $fee_amt = ($policy['late_fee_type'] === 'fixed') ? $fee_rate : ($data['total_amount'] * ($fee_rate / 100));
                    $fee_amt = round($fee_amt, 2);

                    $inv_id = (int)$data['invoice_id'];
                    $upd_stmt->bind_param("ddii", $fee_amt, $fee_amt, $inv_id, $instId);
                    if ($upd_stmt->execute() && $upd_stmt->affected_rows > 0) {
                        $data['total_amount'] += $fee_amt;
                        $data['title'] .= ' + Late Fee';
                    }
                }
            }

            $currency_name = defined('INST_CURRENCY_NAME') ? INST_CURRENCY_NAME : 'PKR';
            $data['amount_in_words'] = self::numberToWords((float)$data['total_amount'], $currency_name);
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

        if ($upd_stmt) {
            $upd_stmt->close();
        }

        return $invoices;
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
}
