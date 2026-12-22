<?php
/**
 * ScholarAIMS - Registration Service
 * 
 * Provides business logic for the Online Admission & Registration Form Builder subsystem:
 * - Form steps & custom fields schema management
 * - Dynamic ordering & conditional field logic
 * - Session registration accessibility windows
 * - Global admission portal status & fee/challan payment configurations
 */

require_once(__DIR__ . '/app_context.php');

class RegistrationService {
    private const FIELD_TYPES = ['text', 'number', 'email', 'tel', 'date', 'textarea', 'dropdown', 'checkbox', 'file'];

    private static function validateFieldConfig(string $label, string $name, string $type): ?string {
        if ($label === '') {
            return 'Field label is required.';
        }
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/', $name)) {
            return 'Field key must start with a letter and use only letters, numbers, and underscores.';
        }
        return in_array($type, self::FIELD_TYPES, true) ? null : 'Invalid field type.';
    }

    /**
     * Fetch complete registration builder dataset for an institution.
     */
    public static function getRegistrationBuilderData(mysqli $conn, int $inst_id): array {
        // Fetch institution payment & portal configurations
        $stmtInst = $conn->prepare("SELECT institution_name, registration_fee, challan_instructions, bank_details, support_link, currency_symbol, currency_name, is_registration_active, enable_registration_payment FROM institutions WHERE id = ?");
        $stmtInst->bind_param("i", $inst_id);
        $stmtInst->execute();
        $instData = $stmtInst->get_result()->fetch_assoc() ?: [];
        $stmtInst->close();

        // Fetch form steps scoped to institution
        $stepsMap = [];
        $stmtSteps = $conn->prepare("SELECT * FROM reg_form_steps WHERE inst_id = ? ORDER BY step_number ASC");
        if ($stmtSteps) {
            $stmtSteps->bind_param("i", $inst_id);
            $stmtSteps->execute();
            $resSteps = $stmtSteps->get_result();
            while ($step = $resSteps->fetch_assoc()) {
                $step['fields'] = [];
                $stepsMap[(int)$step['id']] = $step;
            }
            $stmtSteps->close();
        }

        // Fetch all fields for institution steps in a single bulk query
        if (!empty($stepsMap)) {
            $stmtF = $conn->prepare("SELECT f.* FROM reg_form_fields f JOIN reg_form_steps s ON f.step_id = s.id WHERE s.inst_id = ? ORDER BY s.step_number ASC, f.sort_order ASC");
            if ($stmtF) {
                $stmtF->bind_param("i", $inst_id);
                $stmtF->execute();
                $resF = $stmtF->get_result();
                while ($f = $resF->fetch_assoc()) {
                    $stepId = (int)$f['step_id'];
                    if (isset($stepsMap[$stepId])) {
                        $stepsMap[$stepId]['fields'][] = $f;
                    }
                }
                $stmtF->close();
            }
        }
        $steps = array_values($stepsMap);

        // Fetch academic sessions with registration status
        $sessions = [];
        $stmtSess = $conn->prepare("SELECT s.*, c.is_registration_open FROM academic_sessions s LEFT JOIN reg_session_configs c ON s.id = c.session_id WHERE s.institution_id = ? ORDER BY s.id DESC");
        $stmtSess->bind_param("i", $inst_id);
        $stmtSess->execute();
        $resSess = $stmtSess->get_result();
        while ($s = $resSess->fetch_assoc()) {
            $sessions[] = $s;
        }
        $stmtSess->close();

        return [
            'instData'        => $instData,
            'currencySymbol'  => !empty($instData['currency_symbol']) ? $instData['currency_symbol'] : 'Rs.',
            'isRegActive'     => !empty($instData['is_registration_active']) ? 1 : 0,
            'enablePayment'   => isset($instData['enable_registration_payment']) ? (int)$instData['enable_registration_payment'] : 1,
            'steps'           => $steps,
            'sessions'        => $sessions
        ];
    }

    /**
     * Add a new form step.
     */
    public static function addStep(mysqli $conn, int $inst_id, string $title, string $desc, string $userEmail): array {
        $title = trim($title);
        $desc = trim($desc);

        if (empty($title)) {
            return ['success' => false, 'message' => 'Step title is required.'];
        }

        $stmtMax = $conn->prepare("SELECT COALESCE(MAX(step_number), 0) AS max_step FROM reg_form_steps WHERE inst_id = ?");
        $stmtMax->bind_param("i", $inst_id);
        $stmtMax->execute();
        $res = $stmtMax->get_result();
        $max = ($res && $row = $res->fetch_assoc()) ? (int)$row['max_step'] : 0;
        $next = $max + 1;
        $stmtMax->close();

        $stmt = $conn->prepare("INSERT INTO reg_form_steps (inst_id, step_number, title, description, is_active) VALUES (?, ?, ?, ?, 1)");
        $stmt->bind_param("iiss", $inst_id, $next, $title, $desc);
        if ($stmt->execute()) {
            $newId = $stmt->insert_id;
            $stmt->close();
            logAdminAction($conn, $inst_id, $userEmail, "REG_STEP_ADD", "Added registration step: $title (ID: $newId)");
            return ['success' => true, 'id' => $newId];
        }

        $err = $conn->error;
        $stmt->close();
        return ['success' => false, 'message' => $err];
    }

    /**
     * Rename an existing form step.
     */
    public static function renameStep(mysqli $conn, int $inst_id, int $step_id, string $title, string $userEmail): array {
        $title = trim($title);
        if (empty($title)) {
            return ['success' => false, 'message' => 'Step title is required.'];
        }

        $stmtChk = $conn->prepare("SELECT id FROM reg_form_steps WHERE id = ? AND inst_id = ?");
        $stmtChk->bind_param("ii", $step_id, $inst_id);
        $stmtChk->execute();
        if ($stmtChk->get_result()->num_rows === 0) {
            $stmtChk->close();
            return ['success' => false, 'message' => 'Step not found or access denied.'];
        }
        $stmtChk->close();

        $stmt = $conn->prepare("UPDATE reg_form_steps SET title = ? WHERE id = ? AND inst_id = ?");
        $stmt->bind_param("sii", $title, $step_id, $inst_id);
        if ($stmt->execute()) {
            $stmt->close();
            logAdminAction($conn, $inst_id, $userEmail, "REG_STEP_RENAME", "Renamed step ID: $step_id to '$title'");
            return ['success' => true];
        }

        $err = $conn->error;
        $stmt->close();
        return ['success' => false, 'message' => $err];
    }

    /**
     * Delete a step and all its associated fields, renumbering remaining steps.
     */
    public static function deleteStep(mysqli $conn, int $inst_id, int $step_id, string $userEmail): array {
        $stmtChk = $conn->prepare("SELECT id, title FROM reg_form_steps WHERE id = ? AND inst_id = ?");
        $stmtChk->bind_param("ii", $step_id, $inst_id);
        $stmtChk->execute();
        $res = $stmtChk->get_result();
        if (!$res || $res->num_rows === 0) {
            $stmtChk->close();
            return ['success' => false, 'message' => 'Step not found or access denied.'];
        }
        $stepInfo = $res->fetch_assoc();
        $stepTitle = $stepInfo['title'] ?? 'Step';
        $stmtChk->close();

        $conn->begin_transaction();
        try {
            // Delete fields
            $stmtF = $conn->prepare("DELETE f FROM reg_form_fields f JOIN reg_form_steps s ON f.step_id = s.id WHERE s.id = ? AND s.inst_id = ?");
            $stmtF->bind_param("ii", $step_id, $inst_id);
            $stmtF->execute();
            $stmtF->close();

            // Delete step
            $stmtS = $conn->prepare("DELETE FROM reg_form_steps WHERE id = ? AND inst_id = ?");
            $stmtS->bind_param("ii", $step_id, $inst_id);
            $stmtS->execute();
            $stmtS->close();

            // Renumber remaining steps
            $stmtAll = $conn->prepare("SELECT id FROM reg_form_steps WHERE inst_id = ? ORDER BY step_number ASC");
            $stmtAll->bind_param("i", $inst_id);
            $stmtAll->execute();
            $resAll = $stmtAll->get_result();

            $stmtU = $conn->prepare("UPDATE reg_form_steps SET step_number = ? WHERE id = ? AND inst_id = ?");
            $i = 1;
            while ($row = $resAll->fetch_assoc()) {
                $sId = (int)$row['id'];
                $stmtU->bind_param("iii", $i, $sId, $inst_id);
                $stmtU->execute();
                $i++;
            }
            $stmtU->close();
            $stmtAll->close();

            $conn->commit();
            logAdminAction($conn, $inst_id, $userEmail, "REG_STEP_DELETE", "Deleted registration step '$stepTitle' (ID: $step_id) and reordered steps.");
            return ['success' => true];
        } catch (Exception $e) {
            $conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Reorder steps.
     */
    public static function reorderSteps(mysqli $conn, int $inst_id, array $ordered_ids, string $userEmail): array {
        $stmt = $conn->prepare("UPDATE reg_form_steps SET step_number = ? WHERE id = ? AND inst_id = ?");
        foreach ($ordered_ids as $index => $id) {
            $stepNumber = $index + 1;
            $stepId = (int)$id;
            $stmt->bind_param("iii", $stepNumber, $stepId, $inst_id);
            $stmt->execute();
        }
        $stmt->close();
        logAdminAction($conn, $inst_id, $userEmail, "REG_STEP_REORDER", "Reordered registration form steps.");
        return ['success' => true];
    }

    /**
     * Add a new field to a step.
     */
    public static function addField(mysqli $conn, int $inst_id, int $step_id, array $data, string $userEmail): array {
        $label = trim($data['label'] ?? '');
        $name = trim($data['name'] ?? '');
        $type = $data['type'] ?? 'text';
        $placeholder = $data['placeholder'] ?? '';
        $required = !empty($data['required']) ? 1 : 0;
        $options = $data['options'] ?? '';
        $is_conditional = !empty($data['is_conditional']) ? 1 : 0;
        $logic_rules = ($is_conditional && isset($data['logic_rules'])) ? $data['logic_rules'] : null;

        $validationError = self::validateFieldConfig($label, $name, $type);
        if ($validationError !== null) {
            return ['success' => false, 'message' => $validationError];
        }

        // Verify step ownership
        $stmtV = $conn->prepare("SELECT id FROM reg_form_steps WHERE id = ? AND inst_id = ?");
        $stmtV->bind_param("ii", $step_id, $inst_id);
        $stmtV->execute();
        if ($stmtV->get_result()->num_rows === 0) {
            $stmtV->close();
            return ['success' => false, 'message' => 'Target step does not belong to your institution.'];
        }
        $stmtV->close();

        $stmtM = $conn->prepare("SELECT COALESCE(MAX(sort_order), 0) AS max_sort FROM reg_form_fields WHERE step_id = ?");
        $stmtM->bind_param("i", $step_id);
        $stmtM->execute();
        $res = $stmtM->get_result();
        $max = ($res && $row = $res->fetch_assoc()) ? (int)$row['max_sort'] : 0;
        $next = $max + 1;
        $stmtM->close();

        $stmt = $conn->prepare("INSERT INTO reg_form_fields (step_id, field_label, field_name, field_type, placeholder, is_required, sort_order, field_options, is_conditional, logic_rules, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
        $stmt->bind_param("issssissis", $step_id, $label, $name, $type, $placeholder, $required, $next, $options, $is_conditional, $logic_rules);
        if ($stmt->execute()) {
            $stmt->close();
            logAdminAction($conn, $inst_id, $userEmail, "REG_FIELD_ADD", "Added field '$label' ($name) to step ID: $step_id");
            return ['success' => true];
        }

        $err = $conn->error;
        $stmt->close();
        return ['success' => false, 'message' => $err];
    }

    /**
     * Update an existing field.
     */
    public static function updateField(mysqli $conn, int $inst_id, int $field_id, array $data, string $userEmail): array {
        $label = trim($data['label'] ?? '');
        $name = trim($data['name'] ?? '');
        $type = $data['type'] ?? 'text';
        $placeholder = $data['placeholder'] ?? '';
        $required = !empty($data['required']) ? 1 : 0;
        $options = $data['options'] ?? '';
        $is_conditional = !empty($data['is_conditional']) ? 1 : 0;
        $logic_rules = ($is_conditional && isset($data['logic_rules'])) ? $data['logic_rules'] : null;

        $validationError = self::validateFieldConfig($label, $name, $type);
        if ($validationError !== null) {
            return ['success' => false, 'message' => $validationError];
        }

        // Verify field ownership via parent step
        $stmtV = $conn->prepare("SELECT f.id FROM reg_form_fields f JOIN reg_form_steps s ON f.step_id = s.id WHERE f.id = ? AND s.inst_id = ?");
        $stmtV->bind_param("ii", $field_id, $inst_id);
        $stmtV->execute();
        if ($stmtV->get_result()->num_rows === 0) {
            $stmtV->close();
            return ['success' => false, 'message' => 'Field not found or access denied.'];
        }
        $stmtV->close();

        $stmt = $conn->prepare("UPDATE reg_form_fields f JOIN reg_form_steps s ON f.step_id = s.id SET f.field_label = ?, f.field_name = ?, f.field_type = ?, f.placeholder = ?, f.is_required = ?, f.field_options = ?, f.is_conditional = ?, f.logic_rules = ? WHERE f.id = ? AND s.inst_id = ?");
        $stmt->bind_param("ssssisisii", $label, $name, $type, $placeholder, $required, $options, $is_conditional, $logic_rules, $field_id, $inst_id);
        if ($stmt->execute()) {
            $stmt->close();
            logAdminAction($conn, $inst_id, $userEmail, "REG_FIELD_UPDATE", "Updated field '$label' ($name) ID: $field_id");
            return ['success' => true];
        }

        $err = $conn->error;
        $stmt->close();
        return ['success' => false, 'message' => $err];
    }

    /**
     * Delete a field.
     */
    public static function deleteField(mysqli $conn, int $inst_id, int $field_id, string $userEmail): array {
        $stmtChk = $conn->prepare("SELECT f.field_label, f.field_name FROM reg_form_fields f JOIN reg_form_steps s ON f.step_id = s.id WHERE f.id = ? AND s.inst_id = ?");
        $stmtChk->bind_param("ii", $field_id, $inst_id);
        $stmtChk->execute();
        $res = $stmtChk->get_result();
        if (!$res || $res->num_rows === 0) {
            $stmtChk->close();
            return ['success' => false, 'message' => 'Field not found or access denied.'];
        }
        $fInfo = $res->fetch_assoc();
        $fLabel = $fInfo['field_label'] ?? 'Unknown';
        $stmtChk->close();

        $stmtDel = $conn->prepare("DELETE f FROM reg_form_fields f JOIN reg_form_steps s ON f.step_id = s.id WHERE f.id = ? AND s.inst_id = ?");
        $stmtDel->bind_param("ii", $field_id, $inst_id);
        $stmtDel->execute();
        $stmtDel->close();

        logAdminAction($conn, $inst_id, $userEmail, "REG_FIELD_DELETE", "Deleted registration field: $fLabel (ID: $field_id)");
        return ['success' => true];
    }

    /**
     * Reorder fields within a step.
     */
    public static function reorderFields(mysqli $conn, int $inst_id, array $ordered_ids, string $userEmail): array {
        $stmt = $conn->prepare("UPDATE reg_form_fields f JOIN reg_form_steps s ON f.step_id = s.id SET f.sort_order = ? WHERE f.id = ? AND s.inst_id = ?");
        foreach ($ordered_ids as $index => $id) {
            $sortOrder = $index + 1;
            $fieldId = (int)$id;
            $stmt->bind_param("iii", $sortOrder, $fieldId, $inst_id);
            $stmt->execute();
        }
        $stmt->close();
        logAdminAction($conn, $inst_id, $userEmail, "REG_FIELD_REORDER", "Reordered fields in a registration step.");
        return ['success' => true];
    }

    /**
     * Toggle registration open/closed status for a specific academic session.
     */
    public static function toggleSessionRegistration(mysqli $conn, int $inst_id, int $session_id, int $status, string $userEmail): array {
        $stmtS = $conn->prepare("SELECT name FROM academic_sessions WHERE id = ? AND institution_id = ?");
        $stmtS->bind_param("ii", $session_id, $inst_id);
        $stmtS->execute();
        $res = $stmtS->get_result();
        $session = $res ? $res->fetch_assoc() : null;
        $stmtS->close();
        if (!$session) {
            return ['success' => false, 'message' => 'Select a valid academic session.'];
        }
        $sessName = $session['name'];
        $stmtCfg = $conn->prepare("INSERT INTO reg_session_configs (session_id, is_registration_open)
            SELECT id, ? FROM academic_sessions WHERE id = ? AND institution_id = ?
            ON DUPLICATE KEY UPDATE is_registration_open = ?");
        $stmtCfg->bind_param("iiii", $status, $session_id, $inst_id, $status);
        $saved = $stmtCfg->execute();
        $stmtCfg->close();
        if (!$saved) {
            return ['success' => false, 'message' => 'Could not update session registration.'];
        }

        logAdminAction($conn, $inst_id, $userEmail, "REG_SESSION_TOGGLE", "Toggled registration " . ($status ? 'ON' : 'OFF') . " for session: $sessName");
        return ['success' => true];
    }

    /**
     * Toggle global portal active/offline switch.
     */
    public static function toggleGlobalRegistration(mysqli $conn, int $inst_id, int $status, string $userEmail): array {
        $stmt = $conn->prepare("UPDATE institutions SET is_registration_active = ? WHERE id = ?");
        $stmt->bind_param("ii", $status, $inst_id);
        if ($stmt->execute()) {
            $stmt->close();
            logAdminAction($conn, $inst_id, $userEmail, "REG_GLOBAL_TOGGLE", "Toggled global registration portal " . ($status ? 'ON' : 'OFF'));
            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }
            return ['success' => true];
        }

        $err = $conn->error;
        $stmt->close();
        return ['success' => false, 'message' => $err];
    }

    public static function savePortalSection(mysqli $conn, int $instId, array $input, string $actor): array {
        $section = $input['section'] ?? '';
        if ($section === 'fee') {
            $amount = $input['registration_fee'] ?? null;
            if (!is_string($amount) || !preg_match('/^[0-9]+(?:[.][0-9]{1,2})?$/D', $amount)) {
                return ['success' => false, 'message' => 'Enter a non-negative amount with up to two decimal places.'];
            }
            $enabled = isset($input['enable_registration_payment']) ? 1 : 0;
            $stmt = $conn->prepare('UPDATE institutions SET registration_fee = ?, enable_registration_payment = ? WHERE id = ?');
            $stmt->bind_param('sii', $amount, $enabled, $instId);
        } elseif ($section === 'instructions' && is_string($input['bank_details'] ?? null)) {
            $instructions = $input['bank_details'];
            $stmt = $conn->prepare('UPDATE institutions SET challan_instructions = ? WHERE id = ?');
            $stmt->bind_param('si', $instructions, $instId);
        } elseif ($section === 'support' && is_string($input['support_link'] ?? null)) {
            $link = trim($input['support_link']);
            if ($link !== '' && (!filter_var($link, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $link))) {
                return ['success' => false, 'message' => 'Use an HTTP or HTTPS support link.'];
            }
            $stmt = $conn->prepare('UPDATE institutions SET support_link = ? WHERE id = ?');
            $stmt->bind_param('si', $link, $instId);
        } else {
            return ['success' => false, 'message' => 'Invalid portal settings.'];
        }

        $saved = $stmt->execute();
        $stmt->close();
        if (!$saved) return ['success' => false, 'message' => 'Could not save portal settings.'];
        unset($_SESSION['institution_cache']);
        logAdminAction($conn, $instId, $actor, 'REG_PAYMENT_CONFIG', "Updated registration portal $section settings.");
        return ['success' => true];
    }

    /**
     * Save portal registration fee, instructions, bank details, and support link.
     */
    public static function savePaymentSettings(mysqli $conn, int $inst_id, float $fee, string $bank_details, string $support_link, int $enable_payment, string $userEmail): array {
        $stmt = $conn->prepare("UPDATE institutions SET registration_fee = ?, challan_instructions = ?, support_link = ?, enable_registration_payment = ? WHERE id = ?");
        $stmt->bind_param("dssii", $fee, $bank_details, $support_link, $enable_payment, $inst_id);
        if ($stmt->execute()) {
            $stmt->close();
            logAdminAction($conn, $inst_id, $userEmail, "REG_PAYMENT_CONFIG", "Updated registration payment settings. Fee: $fee, Payment Enabled: " . ($enable_payment ? 'Yes' : 'No'));
            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }
            return ['success' => true];
        }

        $err = $conn->error;
        $stmt->close();
        return ['success' => false, 'message' => $err];
    }

    /**
     * Reset registration steps and fields to the system standard default template.
     */
    public static function resetToDefault(mysqli $conn, int $inst_id, string $userEmail): array {
        $conn->begin_transaction();
        try {
            // Delete fields belonging to this institution's steps only
            $stmtDelF = $conn->prepare("DELETE f FROM reg_form_fields f JOIN reg_form_steps s ON f.step_id = s.id WHERE s.inst_id = ?");
            $stmtDelF->bind_param("i", $inst_id);
            $stmtDelF->execute();
            $stmtDelF->close();

            // Delete steps for this institution only
            $stmtDelS = $conn->prepare("DELETE FROM reg_form_steps WHERE inst_id = ?");
            $stmtDelS->bind_param("i", $inst_id);
            $stmtDelS->execute();
            $stmtDelS->close();

            // Default steps definition
            $defaultSteps = [
                [
                    'number' => 1,
                    'title'  => 'Personal Details',
                    'desc'   => 'Provide your personal and contact information.',
                    'fields' => [
                        ['Full Name',         'full_name',       'text',     'e.g. Ali Hassan',        1, null],
                        ['Father Name',       'father_name',     'text',     'e.g. Hassan Ali',        1, null],
                        ['Date of Birth',     'date_of_birth',   'date',     '',                       1, null],
                        ['Gender',            'gender',          'dropdown', 'Select Gender',          1, 'Male,Female,Other'],
                        ['CNIC / B-Form No.', 'cnic',            'text',     'e.g. 35201-1234567-1',   1, null],
                        ['Email Address',     'email',           'email',    'e.g. ali@email.com',     1, null],
                        ['Phone Number',      'phone',           'tel',      'e.g. 03001234567',       1, null],
                        ['Home Address',      'address',         'textarea', 'Enter full home address', 0, null],
                    ],
                ],
                [
                    'number' => 2,
                    'title'  => 'Academic Information',
                    'desc'   => 'Provide your previous academic records.',
                    'fields' => [
                        ['Previous Qualification', 'prev_qualification', 'text',     'e.g. Matric, FSc',              1, null],
                        ['Board / University',     'board_university',   'text',     'e.g. FBISE',                    1, null],
                        ['Passing Year',           'passing_year',       'number',   'e.g. 2023',                     1, null],
                        ['Obtained Marks',         'obtained_marks',     'number',   'e.g. 850',                      0, null],
                        ['Total Marks',            'total_marks',        'number',   'e.g. 1100',                     0, null],
                    ],
                ],
                [
                    'number' => 3,
                    'title'  => 'Document Upload',
                    'desc'   => 'Upload required supporting documents.',
                    'fields' => [
                        ['Profile Photo',           'profile_photo',   'file', 'Upload passport-size photo', 1, null],
                        ['CNIC / B-Form Copy',      'cnic_copy',       'file', 'Upload scanned copy',        1, null],
                        ['Previous Marksheet',      'prev_marksheet',  'file', 'Upload marksheet / DMC',     1, null],
                    ],
                ],
                [
                    'number' => 4,
                    'title'  => 'Review & Submit',
                    'desc'   => 'Review all provided information before final submission.',
                    'fields' => [
                        ['Terms & Conditions', 'terms_agreed', 'checkbox', 'I agree to the terms and conditions', 1, null],
                    ],
                ],
            ];

            foreach ($defaultSteps as $s) {
                $stmt = $conn->prepare("INSERT INTO reg_form_steps (inst_id, step_number, title, description, is_active) VALUES (?, ?, ?, ?, 1)");
                $stmt->bind_param('iiss', $inst_id, $s['number'], $s['title'], $s['desc']);
                $stmt->execute();
                $stepId = $stmt->insert_id;
                $stmt->close();

                $sort = 1;
                foreach ($s['fields'] as $f) {
                    $stmt2 = $conn->prepare("INSERT INTO reg_form_fields (step_id, field_label, field_name, field_type, placeholder, is_required, sort_order, field_options, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
                    $stmt2->bind_param('issssiss', $stepId, $f[0], $f[1], $f[2], $f[3], $f[4], $sort, $f[5]);
                    $stmt2->execute();
                    $stmt2->close();
                    $sort++;
                }
            }

            $conn->commit();
            logAdminAction($conn, $inst_id, $userEmail, "REG_RESET", "Reset registration form to default configuration.");
            return ['success' => true];
        } catch (Exception $e) {
            $conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
