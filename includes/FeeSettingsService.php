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

class FeeSettingsService {
    private mysqli $conn;
    private int $institutionId;
    private static array $financeSettingsCache = [];

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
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
            'provisional_admission_enabled' => 1,
            'provisional_seat_hold_hours' => 72,
        ];
        $stmt = $this->conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = array_merge($defaults, $stmt->get_result()->fetch_assoc() ?? []);
        $stmt->close();
        self::$financeSettingsCache[$this->institutionId] = $res;
        return $res;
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
        $gasStmt = $this->conn->prepare("SELECT enable_sms, messaging_mode, enable_sms_fees, sms_template_fees, late_fee_type, late_fee_value, late_fee_grace_days, late_fee_enabled, late_fee_apply_on_print, admission_collect_form_vouchers_enabled, admission_collect_shift_transfer_enabled, provisional_admission_enabled, provisional_seat_hold_hours FROM global_attendance_settings WHERE institution_id = ?");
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

        $this->conn->begin_transaction();
        try {
            unset(self::$financeSettingsCache[$this->institutionId]);

            // 1. Update or Insert global_attendance_settings
            $chk = $this->conn->prepare("SELECT id FROM global_attendance_settings WHERE institution_id = ?");
            $chk->bind_param("i", $this->institutionId);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();

            if ($exists) {
                $upd = $this->conn->prepare("UPDATE global_attendance_settings SET enable_sms=?, messaging_mode=?, enable_sms_fees=?, sms_template_fees=?, late_fee_type=?, late_fee_value=?, late_fee_grace_days=?, late_fee_enabled=?, late_fee_apply_on_print=?, admission_collect_form_vouchers_enabled=?, admission_collect_shift_transfer_enabled=?, provisional_admission_enabled=?, provisional_seat_hold_hours=? WHERE institution_id=?");
                $upd->bind_param("isissdiiiiiiii", $enable_sms, $msg_mode, $sms_fees, $template_fees, $late_fee_type, $late_fee_value, $grace_days, $late_fee_enabled, $late_fee_apply_on_print, $admission_collect_form_vouchers_enabled, $admission_collect_shift_transfer_enabled, $provisional_admission_enabled, $provisional_seat_hold_hours, $this->institutionId);
                $upd->execute();
                $upd->close();
            } else {
                $ins = $this->conn->prepare("INSERT INTO global_attendance_settings (institution_id, enable_sms, messaging_mode, enable_sms_fees, sms_template_fees, late_fee_type, late_fee_value, late_fee_grace_days, late_fee_enabled, late_fee_apply_on_print, admission_collect_form_vouchers_enabled, admission_collect_shift_transfer_enabled, provisional_admission_enabled, provisional_seat_hold_hours) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->bind_param("iisissdiiiiiii", $this->institutionId, $enable_sms, $msg_mode, $sms_fees, $template_fees, $late_fee_type, $late_fee_value, $grace_days, $late_fee_enabled, $late_fee_apply_on_print, $admission_collect_form_vouchers_enabled, $admission_collect_shift_transfer_enabled, $provisional_admission_enabled, $provisional_seat_hold_hours);
                $ins->execute();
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
            $instStmt->execute();
            $instStmt->close();

            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }

            $this->conn->commit();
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
        $provisional_admission_enabled = array_key_exists('provisional_admission_enabled', $params)
            ? (int)(bool)$params['provisional_admission_enabled']
            : (int)($currentSettings['provisional_admission_enabled'] ?? 1);
        $provisional_seat_hold_hours = array_key_exists('provisional_seat_hold_hours', $params)
            ? max(1, min(720, (int)$params['provisional_seat_hold_hours']))
            : max(1, min(720, (int)($currentSettings['provisional_seat_hold_hours'] ?? 72)));

        $this->conn->begin_transaction();
        try {
            unset(self::$financeSettingsCache[$this->institutionId]);

            // 1. Update only late fee fields in global_attendance_settings without overwriting SMS configuration
            $chk = $this->conn->prepare("SELECT id FROM global_attendance_settings WHERE institution_id = ?");
            $chk->bind_param("i", $this->institutionId);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();

            if ($exists) {
                $upd = $this->conn->prepare("UPDATE global_attendance_settings SET late_fee_type = ?, late_fee_value = ?, late_fee_grace_days = ?, late_fee_enabled = ?, late_fee_apply_on_print = ?, admission_collect_form_vouchers_enabled = ?, admission_collect_shift_transfer_enabled = ?, provisional_admission_enabled = ?, provisional_seat_hold_hours = ? WHERE institution_id = ?");
                $upd->bind_param("sdiiiiiiii", $late_fee_type, $late_fee_value, $grace_days, $late_fee_enabled, $late_fee_apply_on_print, $admission_collect_form_vouchers_enabled, $admission_collect_shift_transfer_enabled, $provisional_admission_enabled, $provisional_seat_hold_hours, $this->institutionId);
                $upd->execute();
                $upd->close();
            } else {
                $ins = $this->conn->prepare("INSERT INTO global_attendance_settings (institution_id, late_fee_type, late_fee_value, late_fee_grace_days, late_fee_enabled, late_fee_apply_on_print, admission_collect_form_vouchers_enabled, admission_collect_shift_transfer_enabled, provisional_admission_enabled, provisional_seat_hold_hours) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->bind_param("isdiiiiiii", $this->institutionId, $late_fee_type, $late_fee_value, $grace_days, $late_fee_enabled, $late_fee_apply_on_print, $admission_collect_form_vouchers_enabled, $admission_collect_shift_transfer_enabled, $provisional_admission_enabled, $provisional_seat_hold_hours);
                $ins->execute();
                $ins->close();
            }

            // 2. Update institutions challan printing columns without touching banking, logo, or fee policy defaults.
            $instStmt = $this->conn->prepare("UPDATE institutions SET challan_instructions = ?, challan_copy_labels = ?, challan_line_padding = ?, challan_serial_pattern = ?, challan_sequence_scope = ? WHERE id = ?");
            $instStmt->bind_param("ssissi", $challan_instructions, $challan_copy_labels, $challan_line_padding, $challan_serial_pattern, $challan_sequence_scope, $this->institutionId);
            $instStmt->execute();
            $instStmt->close();

            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }

            $this->conn->commit();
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
