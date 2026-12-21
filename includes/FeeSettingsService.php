<?php
/**
 * FeeSettingsService - Global Finance, Voucher, Banking, and Challan Configuration Service
 * ScholarAIMS ERP Finance Module
 *
 * Handles:
 * - Encryption & Decryption of sensitive finance keys
 * - Global finance & attendance settings retrieval and caching
 * - Institution-level banking and voucher settings persistence
 * - Challan print configuration, copy labels, and late fee penalty rules
 * - Multi-tenant scoping strictly bounded by institution_id
 */

require_once __DIR__ . '/AuditEventService.php';

class FeeSettingsService {
    private mysqli $conn;
    private int $institutionId;
    private static array $financeSettingsCache = [];
    private ?int $actorUserId = null;
    private ?AuditEventWriterInterface $auditService = null;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    public function setActorUserId(?int $actorUserId): self {
        $this->actorUserId = $actorUserId;
        return $this;
    }

    public function setAuditService(?AuditEventWriterInterface $auditService): self {
        $this->auditService = $auditService;
        return $this;
    }

    private static function maskAccountNumber(?string $accountNumber): string {
        $num = trim((string)$accountNumber);
        if ($num === '') return '';
        $len = strlen($num);
        if ($len <= 4) return str_repeat('*', $len);
        return str_repeat('*', $len - 4) . substr($num, -4);
    }

    private function recordAudit(
        string $actionCode,
        string $targetType,
        int|string|null $targetId,
        string $summary,
        array $changes = [],
        array $metadata = [],
        ?int $actorUserId = null
    ): bool {
        $actorId = $actorUserId ?: ($this->actorUserId ?: (isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null));
        $event = [
            'institution_id' => $this->institutionId,
            'action_code' => $actionCode,
            'module' => 'finance',
            'target_type' => $targetType,
            'target_id' => $targetId,
            'target_label' => 'Institution #' . $this->institutionId,
            'summary' => $summary,
            'details' => $summary,
            'changes' => $changes,
            'metadata' => $metadata,
            'outcome' => 'success',
            'severity' => 'warning',
            'retention_class' => 'critical',
        ];
        if ($actorId !== null && $actorId > 0) {
            $event['actor_user_id'] = $actorId;
        } else {
            $event['system_identity'] = 'finance-service';
        }
        $writer = $this->auditService ?: new AuditEventService($this->conn);
        return $writer->record($event);
    }

    /**
     * Decrypt encrypted API keys using application master key
     */
    public function decryptApiKey(?string $encrypted): string {
        if (empty($encrypted)) return '';
        try {
            $data = base64_decode($encrypted);
            if (strlen($data) < 16) return '';
            $iv = substr($data, 0, 16);
            $encrypted_text = substr($data, 16);

            if (!defined('APP_ENCRYPTION_KEY')) {
                 error_log("CRITICAL: APP_ENCRYPTION_KEY missing. Cannot decrypt sensitive data.");
                 return '';
            }

            $key = hash('sha256', APP_ENCRYPTION_KEY . $this->institutionId, true);
            $decrypted = openssl_decrypt($encrypted_text, 'AES-256-CBC', $key, 0, $iv);
            return ($decrypted === false) ? '' : $decrypted;
        } catch (Throwable $e) {
            error_log("Exception in FeeService::decryptApiKey: " . $e->getMessage());
            return '';
        }
    }

    /**
     * Get global finance / attendance settings for the institution
     */
    public function getFinanceSettings(): array {
        if (isset(self::$financeSettingsCache[$this->institutionId])) {
            return self::$financeSettingsCache[$this->institutionId];
        }
        $defaults = [
            'enable_sms' => 0,
            'messaging_mode' => 'sms',
            'enable_sms_fees' => 1,
            'late_fee_type' => 'fixed',
            'late_fee_value' => 0.0,
            'late_fee_grace_days' => 0,
            'late_fee_enabled' => 0,
            'late_fee_apply_on_print' => 0,
            'admission_collect_form_vouchers_enabled' => 1,
            'admission_collect_shift_transfer_enabled' => 1,
            'admission_collect_student_invoices_enabled' => 0,
            'provisional_admission_enabled' => 1,
            'provisional_seat_hold_hours' => 72,
            'admission_form_voucher_due_date' => null,
            'admission_package_due_date' => null,
            'tuition_first_due_date' => null,
            'shift_transfer_due_date' => null,
            'technology_transfer_due_date' => null,
            'one_off_invoice_due_date' => null,
            'bulk_invoice_due_date' => null,
            'small_payment_due_days' => 4,
            'small_payment_counted_weekdays' => '1111111',
            'small_payment_closure_dates' => '',
            'lifecycle_transfer_auto_cancel_days' => 0,
            'invoice_due_days' => 10,
            'allow_historical_fee_receipts' => 0,
            'billing_cycle_start_month' => 7,
            'billing_final_settlement_month' => 4,
            'billing_default_due_days' => 15,
            'billing_final_settlement_enabled' => 1,
            'billing_catch_up_policy' => 'one_current_charge',
        ];
        $stmt = $this->conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = array_merge($defaults, $stmt->get_result()->fetch_assoc() ?? []);
        $stmt->close();
        self::$financeSettingsCache[$this->institutionId] = $res;
        return $res;
    }

    public function getDueDateDefaults(?DateTimeZone $timezone = null): array {
        $timezone ??= new DateTimeZone('Asia/Karachi');
        $today = new DateTimeImmutable('now', $timezone);
        $periods = $this->getDuePeriodDefaults();
        $smallDueDate = $this->countSmallPaymentDueDate($today, $periods);
        $invoiceDueDate = $today->modify('+' . $periods['invoice_due_days'] . ' days')->format('Y-m-d');
        return [
            'admission_form_voucher_due_date' => $smallDueDate,
            'admission_package_due_date' => $invoiceDueDate,
            'tuition_first_due_date' => $invoiceDueDate,
            'shift_transfer_due_date' => $smallDueDate,
            'technology_transfer_due_date' => $smallDueDate,
            'one_off_invoice_due_date' => $invoiceDueDate,
            'bulk_invoice_due_date' => $invoiceDueDate,
        ];
    }

    private function countSmallPaymentDueDate(DateTimeImmutable $today, array $periods): string {
        $mask = (string)$periods['small_payment_counted_weekdays'];
        $closures = array_fill_keys(array_filter(preg_split('/\R/', (string)$periods['small_payment_closure_dates']) ?: []), true);
        $remaining = (int)$periods['small_payment_due_days'];
        $date = $today;
        while ($remaining > 0) {
            $date = $date->modify('+1 day');
            if ($mask[(int)$date->format('N') - 1] === '1' && !isset($closures[$date->format('Y-m-d')])) $remaining--;
        }
        return $date->format('Y-m-d');
    }

    public function getDuePeriodDefaults(): array {
        $settings = $this->getFinanceSettings();
        return [
            'small_payment_due_days' => max(0, min(365, (int)($settings['small_payment_due_days'] ?? 4))),
            'small_payment_counted_weekdays' => (string)($settings['small_payment_counted_weekdays'] ?? '1111111'),
            'small_payment_closure_dates' => (string)($settings['small_payment_closure_dates'] ?? ''),
            'lifecycle_transfer_auto_cancel_days' => max(0, min(365, (int)($settings['lifecycle_transfer_auto_cancel_days'] ?? 0))),
            'invoice_due_days' => max(0, min(365, (int)($settings['invoice_due_days'] ?? 10))),
            'scheduled_installment_due_days' => max(0, min(365, (int)($settings['billing_default_due_days'] ?? 15))),
            'allow_historical_fee_receipts' => !empty($settings['allow_historical_fee_receipts']) ? 1 : 0,
        ];
    }

    public function saveDueDateDefaults(array $params): array {
        $limits = [
            'small_payment_due_days' => [0, 365],
            'lifecycle_transfer_auto_cancel_days' => [0, 365],
            'invoice_due_days' => [0, 365],
            'scheduled_installment_due_days' => [1, 60],
        ];
        $keys = array_keys($limits);
        $values = [];
        foreach ($keys as $key) {
            $raw = trim((string)($params[$key] ?? ''));
            [$min, $max] = $limits[$key];
            if ($raw === '' || !ctype_digit($raw) || (int)$raw < $min || (int)$raw > $max) {
                return ['status' => 'error', 'message' => 'Due periods and transfer auto-cancellation must be 0–365 days; scheduled installments must be 1–60 days.'];
            }
            $values[$key] = (int)$raw;
        }
        $values['allow_historical_fee_receipts'] = !empty($params['allow_historical_fee_receipts']) ? 1 : 0;
        $weekdays = $params['small_payment_counted_weekdays'] ?? '1111111';
        if (!empty($params['small_payment_weekday_selection'])) {
            $selected = is_array($params['small_payment_weekdays'] ?? null) ? $params['small_payment_weekdays'] : [];
            $weekdays = implode('', array_map(static fn(int $day): string => in_array((string)$day, $selected, true) ? '1' : '0', range(1, 7)));
        }
        if (!is_string($weekdays) || !preg_match('/^[01]{7}$/', $weekdays) || !str_contains($weekdays, '1')) {
            return ['status' => 'error', 'message' => 'Select at least one counted weekday.'];
        }
        $rawClosures = str_replace(',', "\n", (string)($params['small_payment_closure_dates'] ?? ''));
        $closureDates = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $rawClosures) ?: []))));
        if (count($closureDates) > 366) return ['status' => 'error', 'message' => 'Enter no more than 366 closure dates.'];
        foreach ($closureDates as $date) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                return ['status' => 'error', 'message' => 'Closure dates must use YYYY-MM-DD, one per line.'];
            }
        }
        sort($closureDates);
        $values['small_payment_counted_weekdays'] = $weekdays;
        $values['small_payment_closure_dates'] = implode("\n", $closureDates);

        $current = $this->getDuePeriodDefaults();
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("INSERT INTO global_attendance_settings (
                institution_id, scanner_class_name, small_payment_due_days, lifecycle_transfer_auto_cancel_days, invoice_due_days, billing_default_due_days, allow_historical_fee_receipts,
                small_payment_counted_weekdays, small_payment_closure_dates
            ) VALUES (?, '', ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                small_payment_due_days = VALUES(small_payment_due_days),
                lifecycle_transfer_auto_cancel_days = VALUES(lifecycle_transfer_auto_cancel_days),
                invoice_due_days = VALUES(invoice_due_days),
                billing_default_due_days = VALUES(billing_default_due_days),
                allow_historical_fee_receipts = VALUES(allow_historical_fee_receipts),
                small_payment_counted_weekdays = VALUES(small_payment_counted_weekdays),
                small_payment_closure_dates = VALUES(small_payment_closure_dates)");
            if (!$stmt) throw new RuntimeException($this->conn->error);
            $stmt->bind_param('iiiiiiss', $this->institutionId, $values['small_payment_due_days'], $values['lifecycle_transfer_auto_cancel_days'], $values['invoice_due_days'], $values['scheduled_installment_due_days'], $values['allow_historical_fee_receipts'], $values['small_payment_counted_weekdays'], $values['small_payment_closure_dates']);
            if (!$stmt->execute()) throw new RuntimeException($stmt->error ?: 'Unable to update due-date defaults.');
            $stmt->close();

            $changes = [];
            foreach (array_merge($keys, ['allow_historical_fee_receipts', 'small_payment_counted_weekdays', 'small_payment_closure_dates']) as $key) {
                if (($current[$key] ?? null) !== $values[$key]) $changes[$key] = ['from' => $current[$key] ?? null, 'to' => $values[$key]];
            }
            if (!$this->recordAudit('FINANCE_DUE_DATE_DEFAULTS_UPDATED', 'finance_due_date_defaults', $this->institutionId,
                'Updated finance workflow due-date defaults', $changes, ['keys_updated' => array_keys($changes)],
                (int)($params['actor_user_id'] ?? 0) ?: null)) {
                throw new RuntimeException('Failed to record due-date settings audit event.');
            }
            unset(self::$financeSettingsCache[$this->institutionId]);
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Due-date defaults saved successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('[FeeSettingsService::saveDueDateDefaults] ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to save due-date defaults.'];
        }
    }

    private function isValidIsoDate(string $value): bool {
        if ($value === '') return false;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    public function getInstitutionFinanceSettings(): array {
        $stmt = $this->conn->prepare("SELECT * FROM institutions WHERE id = ?");
        if (!$stmt) return [];
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return $row;
    }

    /**
     * Save/Update global finance settings for the institution and challan/banking details
     * Hydrates missing fields from existing records to prevent accidental wiping.
     */
    public function saveFinanceSettings(array $params, array $files = []): array {
        $instRow = [];
        $instStmt = $this->conn->prepare("SELECT bank_name, account_title, account_number, registration_fee, challan_instructions, challan_copy_labels, challan_line_padding, challan_serial_pattern, challan_sequence_scope, lifecycle_shift_transfer_fee, lifecycle_technology_transfer_fee FROM institutions WHERE id = ?");
        if ($instStmt) {
            $instStmt->bind_param("i", $this->institutionId);
            $instStmt->execute();
            $instRow = $instStmt->get_result()->fetch_assoc() ?: [];
            $instStmt->close();
        }

        $gasRow = [];
        $gasStmt = $this->conn->prepare("SELECT enable_sms, messaging_mode, enable_sms_fees, sms_template_fees, late_fee_type, late_fee_value, late_fee_grace_days, late_fee_enabled, late_fee_apply_on_print, admission_collect_form_vouchers_enabled, admission_collect_shift_transfer_enabled, admission_collect_student_invoices_enabled, provisional_admission_enabled, provisional_seat_hold_hours FROM global_attendance_settings WHERE institution_id = ?");
        if ($gasStmt) {
            $gasStmt->bind_param("i", $this->institutionId);
            $gasStmt->execute();
            $gasRow = $gasStmt->get_result()->fetch_assoc() ?: [];
            $gasStmt->close();
        }

        $enable_sms = array_key_exists('enable_sms', $params) ? (int)(bool)$params['enable_sms'] : (int)($gasRow['enable_sms'] ?? 0);
        $msg_mode = array_key_exists('messaging_mode', $params) && in_array($params['messaging_mode'], ['sms', 'whatsapp'], true)
            ? $params['messaging_mode']
            : ($gasRow['messaging_mode'] ?? 'sms');
        $sms_fees = array_key_exists('enable_sms_fees', $params) ? (int)(bool)$params['enable_sms_fees'] : (int)($gasRow['enable_sms_fees'] ?? 0);
        $template_fees = array_key_exists('sms_template_fees', $params) ? trim((string)$params['sms_template_fees']) : ($gasRow['sms_template_fees'] ?? '');
        $late_fee_type = array_key_exists('late_fee_type', $params) && in_array($params['late_fee_type'], ['fixed', 'percentage'], true)
            ? $params['late_fee_type']
            : ($gasRow['late_fee_type'] ?? 'fixed');
        $late_fee_value = array_key_exists('late_fee_value', $params)
            ? max(0, floatval($params['late_fee_value']))
            : (array_key_exists('late_fee_amount', $params) ? max(0, floatval($params['late_fee_amount'])) : (float)($gasRow['late_fee_value'] ?? 0));
        $grace_days = array_key_exists('late_fee_grace_days', $params)
            ? max(0, intval($params['late_fee_grace_days']))
            : (array_key_exists('late_fee_grace', $params) ? max(0, intval($params['late_fee_grace'])) : (int)($gasRow['late_fee_grace_days'] ?? 0));
        $late_fee_enabled = array_key_exists('late_fee_enabled', $params)
            ? (int)(bool)$params['late_fee_enabled']
            : (int)($gasRow['late_fee_enabled'] ?? 0);
        $late_fee_apply_on_print = array_key_exists('late_fee_apply_on_print', $params)
            ? (int)(bool)$params['late_fee_apply_on_print']
            : (int)($gasRow['late_fee_apply_on_print'] ?? 0);
        $admission_collect_form_vouchers_enabled = array_key_exists('admission_collect_form_vouchers_enabled', $params)
            ? (int)(bool)$params['admission_collect_form_vouchers_enabled']
            : (int)($gasRow['admission_collect_form_vouchers_enabled'] ?? 1);
        $admission_collect_shift_transfer_enabled = array_key_exists('admission_collect_shift_transfer_enabled', $params)
            ? (int)(bool)$params['admission_collect_shift_transfer_enabled']
            : (int)($gasRow['admission_collect_shift_transfer_enabled'] ?? 1);
        $admission_collect_student_invoices_enabled = array_key_exists('admission_collect_student_invoices_enabled', $params)
            ? (int)(bool)$params['admission_collect_student_invoices_enabled']
            : (int)($gasRow['admission_collect_student_invoices_enabled'] ?? 0);
        $provisional_admission_enabled = array_key_exists('provisional_admission_enabled', $params)
            ? (int)(bool)$params['provisional_admission_enabled']
            : (int)($gasRow['provisional_admission_enabled'] ?? 1);
        $provisional_seat_hold_hours = array_key_exists('provisional_seat_hold_hours', $params)
            ? max(1, min(720, (int)$params['provisional_seat_hold_hours']))
            : max(1, min(720, (int)($gasRow['provisional_seat_hold_hours'] ?? 72)));

        $bank_name = array_key_exists('bank_name', $params) ? trim((string)$params['bank_name']) : ($instRow['bank_name'] ?? '');
        $account_title = array_key_exists('account_title', $params) ? trim((string)$params['account_title']) : ($instRow['account_title'] ?? '');
        $account_number = array_key_exists('account_number', $params) ? trim((string)$params['account_number']) : ($instRow['account_number'] ?? '');
        $registration_fee = array_key_exists('registration_fee', $params)
            ? max(0, floatval($params['registration_fee']))
            : (float)($instRow['registration_fee'] ?? 1000.00);
        $challan_instructions = array_key_exists('challan_instructions', $params)
            ? trim((string)$params['challan_instructions'])
            : (array_key_exists('challan_notes', $params) ? trim((string)$params['challan_notes']) : ($instRow['challan_instructions'] ?? ''));
        $challan_copy_labels = array_key_exists('challan_copy_labels', $params)
            ? trim((string)$params['challan_copy_labels'])
            : ($instRow['challan_copy_labels'] ?? "Bank Copy\nOffice Copy\nStudent/Cust File Copy\nStudent/Customer Copy");
        $challan_line_padding = array_key_exists('challan_line_padding', $params)
            ? max(0, min(20, intval($params['challan_line_padding'])))
            : (isset($instRow['challan_line_padding']) ? (int)$instRow['challan_line_padding'] : 1);
        $challan_serial_pattern = array_key_exists('challan_serial_pattern', $params)
            ? trim((string)$params['challan_serial_pattern'])
            : ($instRow['challan_serial_pattern'] ?? '');
        $challan_sequence_scope = array_key_exists('challan_sequence_scope', $params) && in_array($params['challan_sequence_scope'], ['invoice', 'institution', 'year', 'session'], true)
            ? $params['challan_sequence_scope']
            : ($instRow['challan_sequence_scope'] ?? 'invoice');
        $shift_transfer_fee = array_key_exists('lifecycle_shift_transfer_fee', $params)
            ? max(0, floatval($params['lifecycle_shift_transfer_fee']))
            : (float)($instRow['lifecycle_shift_transfer_fee'] ?? 3000.00);
        $tech_transfer_fee = array_key_exists('lifecycle_technology_transfer_fee', $params)
            ? max(0, floatval($params['lifecycle_technology_transfer_fee']))
            : (float)($instRow['lifecycle_technology_transfer_fee'] ?? 3000.00);

        // Logo upload handling
        $voucher_logo_url = null;
        if (!empty($files['voucher_logo']['tmp_name']) && ($files['voucher_logo']['error'] ?? 1) === UPLOAD_ERR_OK) {
            require_once(__DIR__ . '/security.php');
            $validation = validateUploadedFile($files['voucher_logo'], ['image'], 2 * 1024 * 1024);
            if (!$validation['valid']) {
                return ['status' => 'error', 'message' => $validation['error'] ?? 'Invalid voucher logo file.'];
            }
            $ext = $validation['ext'];
            $upload_dir = __DIR__ . '/../uploads/institutions/voucher_logos/';
            if (!file_exists($upload_dir)) {
                @mkdir($upload_dir, 0755, true);
            }
            $fname = 'voucher_' . uniqid() . '_' . time() . '.' . $ext;
            if (move_uploaded_file($files['voucher_logo']['tmp_name'], $upload_dir . $fname)) {
                $voucher_logo_url = 'uploads/institutions/voucher_logos/' . $fname;
            }
        }

        if (!$this->conn->begin_transaction()) throw new RuntimeException('Could not persist finance settings.');
        try {
            unset(self::$financeSettingsCache[$this->institutionId]);

            // 1. Update or Insert global_attendance_settings
            $chk = $this->conn->prepare("SELECT id FROM global_attendance_settings WHERE institution_id = ?");
            $chk->bind_param("i", $this->institutionId);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();

            if ($exists) {
                $upd = $this->conn->prepare("UPDATE global_attendance_settings SET enable_sms=?, messaging_mode=?, enable_sms_fees=?, sms_template_fees=?, late_fee_type=?, late_fee_value=?, late_fee_grace_days=?, late_fee_enabled=?, late_fee_apply_on_print=?, admission_collect_form_vouchers_enabled=?, admission_collect_shift_transfer_enabled=?, admission_collect_student_invoices_enabled=?, provisional_admission_enabled=?, provisional_seat_hold_hours=? WHERE institution_id=?");
                $upd->bind_param("isissdiiiiiiiii", $enable_sms, $msg_mode, $sms_fees, $template_fees, $late_fee_type, $late_fee_value, $grace_days, $late_fee_enabled, $late_fee_apply_on_print, $admission_collect_form_vouchers_enabled, $admission_collect_shift_transfer_enabled, $admission_collect_student_invoices_enabled, $provisional_admission_enabled, $provisional_seat_hold_hours, $this->institutionId);
                if (!$upd->execute()) throw new RuntimeException('Could not persist finance settings.');
                $upd->close();
            } else {
                $ins = $this->conn->prepare("INSERT INTO global_attendance_settings (institution_id, scanner_class_name, enable_sms, messaging_mode, enable_sms_fees, sms_template_fees, late_fee_type, late_fee_value, late_fee_grace_days, late_fee_enabled, late_fee_apply_on_print, admission_collect_form_vouchers_enabled, admission_collect_shift_transfer_enabled, admission_collect_student_invoices_enabled, provisional_admission_enabled, provisional_seat_hold_hours) VALUES (?, '', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->bind_param("iisissdiiiiiiii", $this->institutionId, $enable_sms, $msg_mode, $sms_fees, $template_fees, $late_fee_type, $late_fee_value, $grace_days, $late_fee_enabled, $late_fee_apply_on_print, $admission_collect_form_vouchers_enabled, $admission_collect_shift_transfer_enabled, $admission_collect_student_invoices_enabled, $provisional_admission_enabled, $provisional_seat_hold_hours);
                if (!$ins->execute()) throw new RuntimeException('Could not persist finance settings.');
                $ins->close();
            }

            // 2. Update institutions table with challan, one-time fees, and banking details
            if ($voucher_logo_url !== null) {
                $instStmt = $this->conn->prepare("UPDATE institutions SET bank_name = ?, account_title = ?, account_number = ?, registration_fee = ?, challan_instructions = ?, challan_copy_labels = ?, challan_line_padding = ?, challan_serial_pattern = ?, challan_sequence_scope = ?, lifecycle_shift_transfer_fee = ?, lifecycle_technology_transfer_fee = ?, voucher_logo_url = ? WHERE id = ?");
                $instStmt->bind_param("sssdssissddsi", $bank_name, $account_title, $account_number, $registration_fee, $challan_instructions, $challan_copy_labels, $challan_line_padding, $challan_serial_pattern, $challan_sequence_scope, $shift_transfer_fee, $tech_transfer_fee, $voucher_logo_url, $this->institutionId);
            } else {
                $instStmt = $this->conn->prepare("UPDATE institutions SET bank_name = ?, account_title = ?, account_number = ?, registration_fee = ?, challan_instructions = ?, challan_copy_labels = ?, challan_line_padding = ?, challan_serial_pattern = ?, challan_sequence_scope = ?, lifecycle_shift_transfer_fee = ?, lifecycle_technology_transfer_fee = ? WHERE id = ?");
                $instStmt->bind_param("sssdssissddi", $bank_name, $account_title, $account_number, $registration_fee, $challan_instructions, $challan_copy_labels, $challan_line_padding, $challan_serial_pattern, $challan_sequence_scope, $shift_transfer_fee, $tech_transfer_fee, $this->institutionId);
            }
            if (!$instStmt->execute()) throw new RuntimeException('Could not persist finance settings.');
            $instStmt->close();

            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }

            $changes = [];
            $checkKeys = [
                'enable_sms' => [(int)($gasRow['enable_sms'] ?? 0), $enable_sms],
                'messaging_mode' => [$gasRow['messaging_mode'] ?? 'sms', $msg_mode],
                'enable_sms_fees' => [(int)($gasRow['enable_sms_fees'] ?? 0), $sms_fees],
                'late_fee_type' => [$gasRow['late_fee_type'] ?? 'fixed', $late_fee_type],
                'late_fee_value' => [(float)($gasRow['late_fee_value'] ?? 0), $late_fee_value],
                'late_fee_grace_days' => [(int)($gasRow['late_fee_grace_days'] ?? 0), $grace_days],
                'late_fee_enabled' => [(int)($gasRow['late_fee_enabled'] ?? 0), $late_fee_enabled],
                'late_fee_apply_on_print' => [(int)($gasRow['late_fee_apply_on_print'] ?? 0), $late_fee_apply_on_print],
                'admission_collect_form_vouchers_enabled' => [(int)($gasRow['admission_collect_form_vouchers_enabled'] ?? 1), $admission_collect_form_vouchers_enabled],
                'admission_collect_shift_transfer_enabled' => [(int)($gasRow['admission_collect_shift_transfer_enabled'] ?? 1), $admission_collect_shift_transfer_enabled],
                'admission_collect_student_invoices_enabled' => [(int)($gasRow['admission_collect_student_invoices_enabled'] ?? 0), $admission_collect_student_invoices_enabled],
                'provisional_admission_enabled' => [(int)($gasRow['provisional_admission_enabled'] ?? 1), $provisional_admission_enabled],
                'provisional_seat_hold_hours' => [(int)($gasRow['provisional_seat_hold_hours'] ?? 72), $provisional_seat_hold_hours],
                'bank_name' => [$instRow['bank_name'] ?? '', $bank_name],
                'account_title' => [$instRow['account_title'] ?? '', $account_title],
                'account_number' => [self::maskAccountNumber($instRow['account_number'] ?? ''), self::maskAccountNumber($account_number)],
                'registration_fee' => [(float)($instRow['registration_fee'] ?? 1000.00), $registration_fee],
                'challan_instructions' => [$instRow['challan_instructions'] ?? '', $challan_instructions],
                'challan_copy_labels' => [$instRow['challan_copy_labels'] ?? '', $challan_copy_labels],
                'challan_line_padding' => [(int)($instRow['challan_line_padding'] ?? 1), $challan_line_padding],
                'challan_serial_pattern' => [$instRow['challan_serial_pattern'] ?? '', $challan_serial_pattern],
                'challan_sequence_scope' => [$instRow['challan_sequence_scope'] ?? 'invoice', $challan_sequence_scope],
                'lifecycle_shift_transfer_fee' => [(float)($instRow['lifecycle_shift_transfer_fee'] ?? 3000.00), $shift_transfer_fee],
                'lifecycle_technology_transfer_fee' => [(float)($instRow['lifecycle_technology_transfer_fee'] ?? 3000.00), $tech_transfer_fee],
            ];
            foreach ($checkKeys as $k => [$from, $to]) {
                if ($from !== $to) {
                    $changes[$k] = ['from' => $from, 'to' => $to];
                }
            }
            if ($voucher_logo_url !== null) {
                $changes['voucher_logo_updated'] = ['from' => false, 'to' => true];
            }
            $actorId = (int)($params['actor_user_id'] ?? 0);
            if (!$this->recordAudit(
                'FINANCE_SETTINGS_UPDATED',
                'institution_settings',
                $this->institutionId,
                'Updated institution finance and attendance configuration',
                $changes,
                ['keys_updated' => array_keys($changes)],
                $actorId ?: null
            )) {
                throw new RuntimeException("Failed to record audit event for finance settings update.");
            }

            if (!$this->conn->commit()) throw new RuntimeException('Could not persist finance settings.');
            return ['status' => 'success', 'message' => 'Settings saved successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to save settings: ' . $e->getMessage()];
        }
    }

    /**
     * Dedicated section-specific save for Voucher & Bank Settings.
     * Updates ONLY banking and logo fields without touching SMS, late fees, or challan print configuration.
     */
    public function saveVoucherBankSettings(array $params, array $files = []): array {
        $bank_name = isset($params['bank_name']) ? trim((string)$params['bank_name']) : '';
        $account_title = isset($params['account_title']) ? trim((string)$params['account_title']) : '';
        $account_number = isset($params['account_number']) ? trim((string)$params['account_number']) : '';

        // Logo upload handling
        $voucher_logo_url = null;
        if (!empty($files['voucher_logo']['tmp_name']) && ($files['voucher_logo']['error'] ?? 1) === UPLOAD_ERR_OK) {
            require_once(__DIR__ . '/security.php');
            $validation = validateUploadedFile($files['voucher_logo'], ['image'], 2 * 1024 * 1024);
            if (!$validation['valid']) {
                return ['status' => 'error', 'message' => $validation['error'] ?? 'Invalid voucher logo file.'];
            }
            $ext = $validation['ext'];
            $upload_dir = __DIR__ . '/../uploads/institutions/voucher_logos/';
            if (!file_exists($upload_dir)) {
                @mkdir($upload_dir, 0755, true);
            }
            $fname = 'voucher_' . uniqid() . '_' . time() . '.' . $ext;
            if (move_uploaded_file($files['voucher_logo']['tmp_name'], $upload_dir . $fname)) {
                $voucher_logo_url = 'uploads/institutions/voucher_logos/' . $fname;
            }
        }

        $oldBankRow = [];
        $oldStmt = $this->conn->prepare("SELECT bank_name, account_title, account_number FROM institutions WHERE id = ?");
        if ($oldStmt) {
            $oldStmt->bind_param("i", $this->institutionId);
            $oldStmt->execute();
            $oldBankRow = $oldStmt->get_result()->fetch_assoc() ?: [];
            $oldStmt->close();
        }

        $this->conn->begin_transaction();
        try {
            if ($voucher_logo_url !== null) {
                $stmt = $this->conn->prepare("UPDATE institutions SET bank_name = ?, account_title = ?, account_number = ?, voucher_logo_url = ? WHERE id = ?");
                $stmt->bind_param("ssssi", $bank_name, $account_title, $account_number, $voucher_logo_url, $this->institutionId);
            } else {
                $stmt = $this->conn->prepare("UPDATE institutions SET bank_name = ?, account_title = ?, account_number = ? WHERE id = ?");
                $stmt->bind_param("sssi", $bank_name, $account_title, $account_number, $this->institutionId);
            }
            $stmt->execute();
            $stmt->close();

            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }

            $changes = [];
            $checkKeys = [
                'bank_name' => [$oldBankRow['bank_name'] ?? '', $bank_name],
                'account_title' => [$oldBankRow['account_title'] ?? '', $account_title],
                'account_number' => [self::maskAccountNumber($oldBankRow['account_number'] ?? ''), self::maskAccountNumber($account_number)],
            ];
            foreach ($checkKeys as $k => [$from, $to]) {
                if ($from !== $to) {
                    $changes[$k] = ['from' => $from, 'to' => $to];
                }
            }
            if ($voucher_logo_url !== null) {
                $changes['voucher_logo_updated'] = ['from' => false, 'to' => true];
            }
            $actorId = (int)($params['actor_user_id'] ?? 0);
            if (!$this->recordAudit(
                'FINANCE_BANK_SETTINGS_UPDATED',
                'institution_bank_settings',
                $this->institutionId,
                'Updated voucher bank configuration',
                $changes,
                ['keys_updated' => array_keys($changes)],
                $actorId ?: null
            )) {
                throw new RuntimeException("Failed to record audit event for voucher bank settings update.");
            }

            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Voucher and bank settings saved successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to save voucher & bank settings: ' . $e->getMessage()];
        }
    }

    /**
     * Dedicated section-specific save for Challan & Invoice Print Settings.
     * Updates ONLY challan print columns and late fee penalty rules without touching banking details or SMS configuration.
     */
    public function saveChallanPrintSettings(array $params): array {
        $currentSettings = $this->getFinanceSettings();
        $challan_instructions = trim($params['challan_instructions'] ?? $params['challan_notes'] ?? '');
        $challan_copy_labels = trim($params['challan_copy_labels'] ?? "Bank Copy\nOffice Copy\nStudent/Cust File Copy\nStudent/Customer Copy");
        $challan_line_padding = isset($params['challan_line_padding']) ? max(0, min(20, intval($params['challan_line_padding']))) : 1;
        $challan_serial_pattern = trim($params['challan_serial_pattern'] ?? '');
        $challan_sequence_scope = in_array($params['challan_sequence_scope'] ?? '', ['invoice', 'institution', 'year', 'session'], true)
            ? $params['challan_sequence_scope']
            : 'invoice';

        $late_fee_type = in_array($params['late_fee_type'] ?? '', ['fixed', 'percentage'], true) ? $params['late_fee_type'] : 'fixed';
        $late_fee_value = max(0, floatval($params['late_fee_amount'] ?? $params['late_fee_value'] ?? 0));
        $grace_days = max(0, intval($params['late_fee_grace_days'] ?? $params['late_fee_grace'] ?? 0));
        $late_fee_enabled = !empty($params['late_fee_enabled']) ? 1 : 0;
        $late_fee_apply_on_print = !empty($params['late_fee_apply_on_print']) ? 1 : 0;
        $admission_collect_form_vouchers_enabled = !empty($params['admission_collect_form_vouchers_enabled']) ? 1 : 0;
        $admission_collect_shift_transfer_enabled = !empty($params['admission_collect_shift_transfer_enabled']) ? 1 : 0;
        $admission_collect_student_invoices_enabled = !empty($params['admission_collect_student_invoices_enabled']) ? 1 : 0;
        $provisional_admission_enabled = array_key_exists('provisional_admission_enabled', $params)
            ? (int)(bool)$params['provisional_admission_enabled']
            : (int)($currentSettings['provisional_admission_enabled'] ?? 1);
        $provisional_seat_hold_hours = array_key_exists('provisional_seat_hold_hours', $params)
            ? max(1, min(720, (int)$params['provisional_seat_hold_hours']))
            : max(1, min(720, (int)($currentSettings['provisional_seat_hold_hours'] ?? 72)));
        $billing_cycle_start_month = array_key_exists('billing_cycle_start_month', $params)
            ? (int)$params['billing_cycle_start_month']
            : (int)($currentSettings['billing_cycle_start_month'] ?? 7);
        $billing_final_settlement_month = array_key_exists('billing_final_settlement_month', $params)
            ? (int)$params['billing_final_settlement_month']
            : (int)($currentSettings['billing_final_settlement_month'] ?? 4);
        $billing_default_due_days = array_key_exists('billing_default_due_days', $params)
            ? (int)$params['billing_default_due_days']
            : (int)($currentSettings['billing_default_due_days'] ?? 15);
        $billing_final_settlement_enabled = array_key_exists('billing_final_settlement_enabled', $params)
            ? (int)(bool)$params['billing_final_settlement_enabled']
            : (int)($currentSettings['billing_final_settlement_enabled'] ?? 1);
        $billing_catch_up_policy = array_key_exists('billing_catch_up_policy', $params)
            ? trim((string)$params['billing_catch_up_policy'])
            : (string)($currentSettings['billing_catch_up_policy'] ?? 'one_current_charge');

        if ($billing_cycle_start_month < 1 || $billing_cycle_start_month > 12
            || $billing_final_settlement_month < 1 || $billing_final_settlement_month > 12) {
            return ['status' => 'error', 'message' => 'Billing cycle months must be between January and December.'];
        }
        if ($billing_default_due_days < 1 || $billing_default_due_days > 60) {
            return ['status' => 'error', 'message' => 'Default challan due days must be between 1 and 60.'];
        }
        if (!in_array($billing_catch_up_policy, ['one_current_charge', 'all_due_charges'], true)) {
            return ['status' => 'error', 'message' => 'Invalid billing catch-up policy.'];
        }

        $oldInstRow = [];
        $oldInstStmt = $this->conn->prepare("SELECT challan_instructions, challan_copy_labels, challan_line_padding, challan_serial_pattern, challan_sequence_scope FROM institutions WHERE id = ?");
        if ($oldInstStmt) {
            $oldInstStmt->bind_param("i", $this->institutionId);
            $oldInstStmt->execute();
            $oldInstRow = $oldInstStmt->get_result()->fetch_assoc() ?: [];
            $oldInstStmt->close();
        }

        if (!$this->conn->begin_transaction()) throw new RuntimeException('Could not persist finance settings.');
        try {
            unset(self::$financeSettingsCache[$this->institutionId]);

            // 1. Update only late fee fields in global_attendance_settings without overwriting SMS configuration
            $chk = $this->conn->prepare("SELECT id FROM global_attendance_settings WHERE institution_id = ?");
            $chk->bind_param("i", $this->institutionId);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();

            if ($exists) {
                $upd = $this->conn->prepare("UPDATE global_attendance_settings SET late_fee_type = ?, late_fee_value = ?, late_fee_grace_days = ?, late_fee_enabled = ?, late_fee_apply_on_print = ?, admission_collect_form_vouchers_enabled = ?, admission_collect_shift_transfer_enabled = ?, admission_collect_student_invoices_enabled = ?, provisional_admission_enabled = ?, provisional_seat_hold_hours = ?, billing_cycle_start_month = ?, billing_final_settlement_month = ?, billing_default_due_days = ?, billing_final_settlement_enabled = ?, billing_catch_up_policy = ? WHERE institution_id = ?");
                $upd->bind_param("sdiiiiiiiiiiiisi", $late_fee_type, $late_fee_value, $grace_days, $late_fee_enabled, $late_fee_apply_on_print, $admission_collect_form_vouchers_enabled, $admission_collect_shift_transfer_enabled, $admission_collect_student_invoices_enabled, $provisional_admission_enabled, $provisional_seat_hold_hours, $billing_cycle_start_month, $billing_final_settlement_month, $billing_default_due_days, $billing_final_settlement_enabled, $billing_catch_up_policy, $this->institutionId);
                if (!$upd->execute()) throw new RuntimeException('Could not persist finance settings.');
                $upd->close();
            } else {
                $ins = $this->conn->prepare("INSERT INTO global_attendance_settings (institution_id, scanner_class_name, late_fee_type, late_fee_value, late_fee_grace_days, late_fee_enabled, late_fee_apply_on_print, admission_collect_form_vouchers_enabled, admission_collect_shift_transfer_enabled, admission_collect_student_invoices_enabled, provisional_admission_enabled, provisional_seat_hold_hours, billing_cycle_start_month, billing_final_settlement_month, billing_default_due_days, billing_final_settlement_enabled, billing_catch_up_policy) VALUES (?, '', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->bind_param("isdiiiiiiiiiiiis", $this->institutionId, $late_fee_type, $late_fee_value, $grace_days, $late_fee_enabled, $late_fee_apply_on_print, $admission_collect_form_vouchers_enabled, $admission_collect_shift_transfer_enabled, $admission_collect_student_invoices_enabled, $provisional_admission_enabled, $provisional_seat_hold_hours, $billing_cycle_start_month, $billing_final_settlement_month, $billing_default_due_days, $billing_final_settlement_enabled, $billing_catch_up_policy);
                if (!$ins->execute()) throw new RuntimeException('Could not persist finance settings.');
                $ins->close();
            }

            // 2. Update institutions challan printing columns without touching banking, logo, or fee policy defaults.
            $instStmt = $this->conn->prepare("UPDATE institutions SET challan_instructions = ?, challan_copy_labels = ?, challan_line_padding = ?, challan_serial_pattern = ?, challan_sequence_scope = ? WHERE id = ?");
            $instStmt->bind_param("ssissi", $challan_instructions, $challan_copy_labels, $challan_line_padding, $challan_serial_pattern, $challan_sequence_scope, $this->institutionId);
            if (!$instStmt->execute()) throw new RuntimeException('Could not persist finance settings.');
            $instStmt->close();

            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }

            $changes = [];
            $checkKeys = [
                'challan_instructions' => [$oldInstRow['challan_instructions'] ?? '', $challan_instructions],
                'challan_copy_labels' => [$oldInstRow['challan_copy_labels'] ?? '', $challan_copy_labels],
                'challan_line_padding' => [(int)($oldInstRow['challan_line_padding'] ?? 1), $challan_line_padding],
                'challan_serial_pattern' => [$oldInstRow['challan_serial_pattern'] ?? '', $challan_serial_pattern],
                'challan_sequence_scope' => [$oldInstRow['challan_sequence_scope'] ?? 'invoice', $challan_sequence_scope],
                'late_fee_type' => [$currentSettings['late_fee_type'] ?? 'fixed', $late_fee_type],
                'late_fee_value' => [(float)($currentSettings['late_fee_value'] ?? 0), $late_fee_value],
                'late_fee_grace_days' => [(int)($currentSettings['late_fee_grace_days'] ?? 0), $grace_days],
                'late_fee_enabled' => [(int)($currentSettings['late_fee_enabled'] ?? 0), $late_fee_enabled],
                'late_fee_apply_on_print' => [(int)($currentSettings['late_fee_apply_on_print'] ?? 0), $late_fee_apply_on_print],
                'admission_collect_form_vouchers_enabled' => [(int)($currentSettings['admission_collect_form_vouchers_enabled'] ?? 1), $admission_collect_form_vouchers_enabled],
                'admission_collect_shift_transfer_enabled' => [(int)($currentSettings['admission_collect_shift_transfer_enabled'] ?? 1), $admission_collect_shift_transfer_enabled],
                'admission_collect_student_invoices_enabled' => [(int)($currentSettings['admission_collect_student_invoices_enabled'] ?? 0), $admission_collect_student_invoices_enabled],
                'provisional_admission_enabled' => [(int)($currentSettings['provisional_admission_enabled'] ?? 1), $provisional_admission_enabled],
                'provisional_seat_hold_hours' => [(int)($currentSettings['provisional_seat_hold_hours'] ?? 72), $provisional_seat_hold_hours],
                'billing_cycle_start_month' => [(int)($currentSettings['billing_cycle_start_month'] ?? 7), $billing_cycle_start_month],
                'billing_final_settlement_month' => [(int)($currentSettings['billing_final_settlement_month'] ?? 4), $billing_final_settlement_month],
                'billing_default_due_days' => [(int)($currentSettings['billing_default_due_days'] ?? 15), $billing_default_due_days],
                'billing_final_settlement_enabled' => [(int)($currentSettings['billing_final_settlement_enabled'] ?? 1), $billing_final_settlement_enabled],
                'billing_catch_up_policy' => [(string)($currentSettings['billing_catch_up_policy'] ?? 'one_current_charge'), $billing_catch_up_policy],
            ];
            foreach ($checkKeys as $k => [$from, $to]) {
                if ($from !== $to) {
                    $changes[$k] = ['from' => $from, 'to' => $to];
                }
            }
            $actorId = (int)($params['actor_user_id'] ?? 0);
            if (!$this->recordAudit(
                'CHALLAN_PRINT_SETTINGS_UPDATED',
                'challan_print_settings',
                $this->institutionId,
                'Updated challan and invoice print configuration',
                $changes,
                ['keys_updated' => array_keys($changes)],
                $actorId ?: null
            )) {
                throw new RuntimeException("Failed to record audit event for challan print settings update.");
            }

            if (!$this->conn->commit()) throw new RuntimeException('Could not persist finance settings.');
            return ['status' => 'success', 'message' => 'Challan and invoice print settings saved successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to save challan print settings: ' . $e->getMessage()];
        }
    }

    /**
     * Retrieve configured student lifecycle transfer fees for the institution.
     */
    public function getLifecycleTransferFees(): array {
        $stmt = $this->conn->prepare("SELECT lifecycle_shift_transfer_fee, lifecycle_technology_transfer_fee FROM institutions WHERE id = ?");
        if (!$stmt) {
            return ['shift_transfer_fee' => 3000.00, 'technology_transfer_fee' => 3000.00];
        }
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        $shiftFallback = isset($row['lifecycle_shift_transfer_fee']) ? (float)$row['lifecycle_shift_transfer_fee'] : 3000.00;
        $techFallback = isset($row['lifecycle_technology_transfer_fee']) ? (float)$row['lifecycle_technology_transfer_fee'] : 3000.00;

        require_once __DIR__ . '/FeeCatalogService.php';
        $catalog = new FeeCatalogService($this->conn, $this->institutionId);
        return [
            'shift_transfer_fee' => (float)$catalog->getOneOffTemplateAmount(['shift', 'transfer'], ['TRANSFER', 'LIFECYCLE'], $shiftFallback),
            'technology_transfer_fee' => (float)$catalog->getOneOffTemplateAmount(['technology', 'transfer'], ['TRANSFER', 'LIFECYCLE'], $techFallback)
        ];
    }
}
