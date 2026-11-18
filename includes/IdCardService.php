<?php
/**
 * ScholarAIMS - ID Card Service
 *
 * Provides business logic for the Student Identity Card Designer:
 * - Card layout and theme configuration management
 * - Official signature upload and strict MIME validation
 * - Dynamic student roster queries and batch print generation
 */

require_once(__DIR__ . '/app_context.php');
require_once(__DIR__ . '/security.php');
require_once(__DIR__ . '/AcademicClassService.php');

class IdCardService {

    /**
     * Fetch complete ID card builder dataset including institution config,
     * departments, technologies, academic sessions, and fee structures.
     */
    public static function getIdCardBuilderData(mysqli $conn, int $inst_id, array $institution): array {
        // Fetch or initialize ID card configuration
        $configQuery = $conn->prepare("SELECT * FROM id_card_configs WHERE institution_id = ?");
        $configQuery->bind_param("i", $inst_id);
        $configQuery->execute();
        $config = $configQuery->get_result()->fetch_assoc();
        $configQuery->close();

        if (!$config) {
            $insStmt = $conn->prepare("INSERT INTO id_card_configs (institution_id) VALUES (?)");
            if ($insStmt) {
                $insStmt->bind_param("i", $inst_id);
                $insStmt->execute();
                $insStmt->close();
            }
            $stmtInit = $conn->prepare("SELECT * FROM id_card_configs WHERE institution_id = ?");
            $stmtInit->bind_param("i", $inst_id);
            $stmtInit->execute();
            $config = $stmtInit->get_result()->fetch_assoc() ?: [];
            $stmtInit->close();
        }

        // Fetch Departments
        $stmtDepts = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name");
        $stmtDepts->bind_param("i", $inst_id);
        $stmtDepts->execute();
        $depts = $stmtDepts->get_result();
        $departments = [];
        while ($d = $depts->fetch_assoc()) {
            $departments[] = $d;
        }
        $stmtDepts->close();

        // Fetch Technologies (joined with departments for institution isolation)
        $stmtTechs = $conn->prepare("SELECT t.id, t.name, t.dept_id FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = ? ORDER BY t.name");
        $stmtTechs->bind_param("i", $inst_id);
        $stmtTechs->execute();
        $techs = $stmtTechs->get_result();
        $technologies = [];
        while ($t = $techs->fetch_assoc()) {
            $technologies[] = $t;
        }
        $stmtTechs->close();

        // Fetch Academic Sessions
        $stmtSess = $conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        $stmtSess->bind_param("i", $inst_id);
        $stmtSess->execute();
        $sessRes = $stmtSess->get_result();
        $sessions = [];
        while ($s = $sessRes->fetch_assoc()) {
            $sessions[] = $s;
        }
        $stmtSess->close();

        // Fetch Fee Structures
        $stmtFeeStructs = $conn->prepare("SELECT DISTINCT title FROM fee_structures WHERE institution_id = ? ORDER BY title ASC");
        $stmtFeeStructs->bind_param("i", $inst_id);
        $stmtFeeStructs->execute();
        $feeRes = $stmtFeeStructs->get_result();
        $fee_structs = [];
        while ($fs = $feeRes->fetch_assoc()) {
            $fee_structs[] = $fs;
        }
        $stmtFeeStructs->close();

        // Fetch Distinct Classes
        $configured = (new AcademicClassService($conn, $inst_id))->getActiveClasses();
        $classes = array_column($configured, 'class_name');
        if (!$classes) {
            $stmtC = $conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND class_name IS NOT NULL AND class_name != '' ORDER BY class_name ASC");
            $stmtC->bind_param('i', $inst_id);
            $stmtC->execute();
            $classes = array_column($stmtC->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name');
            $stmtC->close();
        }

        // Fetch Distinct Sections
        $sections = [];
        $stmtSec = $conn->prepare("SELECT DISTINCT section FROM students WHERE institution_id = ? AND section IS NOT NULL AND section != '' ORDER BY section ASC");
        $stmtSec->bind_param("i", $inst_id);
        $stmtSec->execute();
        $resSec = $stmtSec->get_result();
        while($r = $resSec->fetch_assoc()) {
            $sections[] = $r['section'];
        }
        $stmtSec->close();

        // Logo URLs
        $main_logo = getInstitutionLogo($institution);
        $small_logo = !empty($institution['logo_small_path']) ? '../' . $institution['logo_small_path'] : $main_logo;
        $current_logo = (($config['logo_style'] ?? 'normal') === 'small') ? $small_logo : $main_logo;

        return [
            'config'       => $config,
            'departments'  => $departments,
            'technologies' => $technologies,
            'sessions'     => $sessions,
            'classes'      => $classes,
            'sections'     => $sections,
            'fee_structs'  => $fee_structs,
            'main_logo'    => $main_logo,
            'small_logo'   => $small_logo,
            'current_logo' => $current_logo
        ];
    }

    /**
     * Save ID Card Designer settings with strict validation and image handling.
     */
    public static function saveConfig(mysqli $conn, int $inst_id, array $post, array $files, string $userEmail): array {
        $text = static function(string $key, string $default = '', int $max = 255) use ($post): string {
            return mb_substr(trim(strip_tags((string)($post[$key] ?? $default))), 0, $max);
        };

        $title    = $text('card_title', 'STUDENT ID CARD', 100);
        $validity = $text('validity_label', 'Valid up to', 50);
        $footer   = $text('footer_text', 'If found, please return to the institution.');
        $sig      = $text('signature_label', 'Principal / Controller', 100);
        $rollLabel = $text('roll_label', 'Roll No.', 50);
        $fatherLabel = $text('father_label', 'Father Name', 50);
        $programGroupLabel = $text('program_group_label', 'Program Group', 50);
        $technologyLabel = $text('technology_label', 'Technology', 50);
        $sessionLabel = $text('session_label', 'Session', 50);
        $backDetailsHeading = $text('back_details_heading', 'IMPORTANT Details', 100);
        $issueDateLabel = $text('issue_date_label', 'Date Issue', 50);
        $addressLabel = $text('address_label', 'Address', 50);
        $studentPhoneLabel = $text('student_phone_label', 'Phone Cell', 50);
        $parentPhoneLabel = $text('parent_phone_label', 'Parent Cell', 50);
        $termsHeading = $text('terms_heading', 'Instructions / Terms', 100);
        $websiteLabel = $text('website_label', 'Website', 50);
        $websiteText = $text('website_text');
        $collegeNoLabel = $text('college_no_label', 'College Cell', 50);
        $collegeNoText = $text('college_no_text', '', 100);
        $collegeWhatsappLabel = $text('college_whatsapp_label', 'College WhatsApp', 50);
        $collegeWhatsappText = $text('college_whatsapp_text', '', 100);

        // Fetch existing config for current signature fallback
        $stmtEx = $conn->prepare("SELECT signature_path FROM id_card_configs WHERE institution_id = ?");
        $stmtEx->bind_param("i", $inst_id);
        $stmtEx->execute();
        $exRes = $stmtEx->get_result()->fetch_assoc();
        $sig_path = $exRes['signature_path'] ?? null;
        $stmtEx->close();

        // Validate hex colors
        $h_bg     = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['header_bg_color'] ?? '') ? $post['header_bg_color'] : '#1e3a8a';
        $h_text   = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['header_text_color'] ?? '') ? $post['header_text_color'] : '#ffffff';
        $accent   = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['accent_color'] ?? '') ? $post['accent_color'] : '#2563eb';
        $c_bg     = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['card_bg_color'] ?? '') ? $post['card_bg_color'] : '#ffffff';
        $f_bg     = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['footer_bg_color'] ?? '') ? $post['footer_bg_color'] : '#1e3a8a';
        $f_text   = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['footer_text_color'] ?? '') ? $post['footer_text_color'] : '#ffffff';
        $b_color  = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['border_color'] ?? '') ? $post['border_color'] : '#000000';
        $l_bg     = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['logo_bg_color'] ?? '') ? $post['logo_bg_color'] : '#ffffff';
        $sig_h    = max(10, min(100, (int)($post['signature_height'] ?? 30)));

        // Handle Signature Upload (Strict MIME & Magic-Byte Validation)
        if (isset($files['signature_img']) && $files['signature_img']['error'] === UPLOAD_ERR_OK) {
            $validation = validateUploadedFile($files['signature_img'], ['image'], 2 * 1024 * 1024);
            if ($validation['valid']) {
                $dir = '../uploads/institutions/signatures/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $ext = $validation['ext'];
                $newName = 'sig_' . $inst_id . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                if (move_uploaded_file($files['signature_img']['tmp_name'], $dir . $newName)) {
                    $sig_path = 'uploads/institutions/signatures/' . $newName;
                } else {
                    return ['success' => false, 'message' => 'Failed to save signature image file to disk.'];
                }
            } else {
                return ['success' => false, 'message' => $validation['error']];
            }
        }

        $s_photo   = !empty($post['show_photo']) ? 1 : 0;
        $s_qr      = !empty($post['show_qr']) ? 1 : 0;
        $s_logo    = !empty($post['show_logo']) ? 1 : 0;
        $s_watermark = !empty($post['show_watermark']) ? 1 : 0;
        $watermark_size = max(80, min(220, (int)($post['watermark_size'] ?? 145)));
        $watermark_opacity = max(1, min(20, (int)($post['watermark_opacity'] ?? 12)));
        $card_height = max(320, min(480, (int)($post['card_height'] ?? 358)));
        $card_width = max(440, min(600, (int)($post['card_width'] ?? 480)));
        $s_roll    = !empty($post['show_roll']) ? 1 : 0;
        $s_father  = !empty($post['show_father_name']) ? 1 : 0;
        $s_dept    = !empty($post['show_department']) ? 1 : 0;
        $s_prog    = !empty($post['show_program']) ? 1 : 0;
        $s_session = !empty($post['show_front_session']) ? 1 : 0;
        $s_blood   = !empty($post['show_blood_group']) ? 1 : 0;
        $s_phone   = !empty($post['show_phone']) ? 1 : 0;
        $s_border  = !empty($post['show_border']) ? 1 : 0;
        $s_l_bg    = !empty($post['show_logo_bg']) ? 1 : 0;
        $s_b_blood = !empty($post['show_back_blood']) ? 1 : 0;
        $s_b_sess  = !empty($post['show_back_session']) ? 1 : 0;
        $s_b_dates = !empty($post['show_back_dates']) ? 1 : 0;
        $s_b_addr  = !empty($post['show_back_address']) ? 1 : 0;
        $s_student_phone = !empty($post['show_student_phone']) ? 1 : 0;
        $s_parent_phone = !empty($post['show_parent_phone']) ? 1 : 0;
        $s_b_phone = ($s_student_phone || $s_parent_phone) ? 1 : 0;
        $s_b_fees  = !empty($post['show_back_fees']) ? 1 : 0;
        $exp_m     = max(1, min(120, (int)($post['expiry_months'] ?? 12)));
        $b_terms   = $post['back_terms'] ?? '';
        $b_footer  = $post['back_footer_text'] ?? '';
        $b_bg_col  = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['back_footer_bg_color'] ?? '') ? $post['back_footer_bg_color'] : '#1e3a8a';
        $b_tx_col  = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['back_footer_text_color'] ?? '') ? $post['back_footer_text_color'] : '#ffffff';
        $l_style   = $post['logo_style'] ?? 'normal';

        $values = [
            'card_title' => ['s', $title],
            'validity_label' => ['s', $validity],
            'footer_text' => ['s', $footer],
            'signature_label' => ['s', $sig],
            'roll_label' => ['s', $rollLabel],
            'father_label' => ['s', $fatherLabel],
            'program_group_label' => ['s', $programGroupLabel],
            'technology_label' => ['s', $technologyLabel],
            'session_label' => ['s', $sessionLabel],
            'back_details_heading' => ['s', $backDetailsHeading],
            'issue_date_label' => ['s', $issueDateLabel],
            'address_label' => ['s', $addressLabel],
            'student_phone_label' => ['s', $studentPhoneLabel],
            'parent_phone_label' => ['s', $parentPhoneLabel],
            'terms_heading' => ['s', $termsHeading],
            'website_label' => ['s', $websiteLabel],
            'website_text' => ['s', $websiteText],
            'college_no_label' => ['s', $collegeNoLabel],
            'college_no_text' => ['s', $collegeNoText],
            'college_whatsapp_label' => ['s', $collegeWhatsappLabel],
            'college_whatsapp_text' => ['s', $collegeWhatsappText],
            'header_bg_color' => ['s', $h_bg],
            'header_text_color' => ['s', $h_text],
            'accent_color' => ['s', $accent],
            'card_bg_color' => ['s', $c_bg],
            'footer_bg_color' => ['s', $f_bg],
            'footer_text_color' => ['s', $f_text],
            'border_color' => ['s', $b_color],
            'signature_path' => ['s', $sig_path],
            'signature_height' => ['i', $sig_h],
            'logo_bg_color' => ['s', $l_bg],
            'back_terms' => ['s', $b_terms],
            'back_footer_text' => ['s', $b_footer],
            'back_footer_bg_color' => ['s', $b_bg_col],
            'back_footer_text_color' => ['s', $b_tx_col],
            'show_photo' => ['i', $s_photo],
            'show_qr' => ['i', $s_qr],
            'show_logo' => ['i', $s_logo],
            'show_watermark' => ['i', $s_watermark],
            'watermark_size' => ['i', $watermark_size],
            'watermark_opacity' => ['i', $watermark_opacity],
            'card_height' => ['i', $card_height],
            'card_width' => ['i', $card_width],
            'show_roll' => ['i', $s_roll],
            'show_father_name' => ['i', $s_father],
            'show_department' => ['i', $s_dept],
            'show_program' => ['i', $s_prog],
            'show_front_session' => ['i', $s_session],
            'show_blood_group' => ['i', $s_blood],
            'show_phone' => ['i', $s_phone],
            'show_border' => ['i', $s_border],
            'show_logo_bg' => ['i', $s_l_bg],
            'show_back_blood' => ['i', $s_b_blood],
            'show_back_session' => ['i', $s_b_sess],
            'show_back_dates' => ['i', $s_b_dates],
            'show_back_address' => ['i', $s_b_addr],
            'show_back_phone' => ['i', $s_b_phone],
            'show_student_phone' => ['i', $s_student_phone],
            'show_parent_phone' => ['i', $s_parent_phone],
            'show_back_fees' => ['i', $s_b_fees],
            'expiry_months' => ['i', $exp_m],
            'logo_style' => ['s', $l_style],
        ];
        $assignments = [];
        $types = '';
        $params = [];
        foreach ($values as $column => [$type, $value]) {
            $assignments[] = "`{$column}` = ?";
            $types .= $type;
            $params[] = $value;
        }
        $types .= 'i';
        $params[] = $inst_id;
        $upd = $conn->prepare('UPDATE `id_card_configs` SET ' . implode(', ', $assignments) . ' WHERE `institution_id` = ?');
        if (!$upd) {
            return ['success' => false, 'message' => $conn->error];
        }
        $upd->bind_param($types, ...$params);

        if ($upd->execute()) {
            $upd->close();
            logAdminAction($conn, $inst_id, $userEmail, "ID_CARD_CONFIG_UPDATE", "Updated Student ID Card designer configuration.");
            return ['success' => true];
        }

        $err = $conn->error;
        $upd->close();
        return ['success' => false, 'message' => $err];
    }

    /**
     * Count active students matching filters for pre-generation calculation.
     */
    public static function countStudents(mysqli $conn, int $inst_id, int $dept_id, int $tech_id, int $sess_id, string $class_name = '', string $section = '', string $cardStatus = ''): array {
        $where = "WHERE s.institution_id = ?";
        $params = [$inst_id];
        $types = "i";

        if ($dept_id > 0) {
            $where .= " AND s.department_id = ?";
            $params[] = $dept_id;
            $types .= "i";
        }
        if ($tech_id > 0) {
            $where .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        if ($sess_id > 0) {
            $where .= " AND s.session_id = ?";
            $params[] = $sess_id;
            $types .= "i";
        }
        if ($class_name !== '') {
            $where .= " AND s.class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }
        if ($section !== '') {
            $where .= " AND s.section = ?";
            $params[] = $section;
            $types .= "s";
        }

        if ($cardStatus === 'unmarked') $where .= ' AND cs.id IS NULL';
        elseif ($cardStatus === 'printed') $where .= " AND cs.status IN ('printed', 'delivered')";
        elseif ($cardStatus === 'delivered') {
            $where .= ' AND cs.status = ?';
            $params[] = $cardStatus;
            $types .= 's';
        }
        $sql = "SELECT COUNT(*) as total FROM students s LEFT JOIN student_id_card_status cs
            ON cs.institution_id = s.institution_id AND cs.student_id = s.id AND cs.session_id = s.session_id
            $where AND s.status = 'active'";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return ['success' => false, 'count' => 0, 'message' => $conn->error];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return [
            'success' => true,
            'count'   => (int)($res['total'] ?? 0)
        ];
    }

    /**
     * Query students for batch printing with filters including class and section.
     */
    public static function loadStudents(mysqli $conn, int $inst_id, array $institution, int $dept_id, int $tech_id, int $sess_id, string $fee_filter, string $class_name = '', string $section = '', string $cardStatus = ''): array {
        $where = "WHERE s.institution_id = ?";
        $params = [$inst_id];
        $types = "i";

        if ($dept_id > 0) {
            $where .= " AND s.department_id = ?";
            $params[] = $dept_id;
            $types .= "i";
        }
        if ($tech_id > 0) {
            $where .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        if ($sess_id > 0) {
            $where .= " AND s.session_id = ?";
            $params[] = $sess_id;
            $types .= "i";
        }
        if ($class_name !== '') {
            $where .= " AND s.class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }
        if ($section !== '') {
            $where .= " AND s.section = ?";
            $params[] = $section;
            $types .= "s";
        }

        if ($cardStatus === 'unmarked') $where .= ' AND cs.id IS NULL';
        elseif ($cardStatus === 'printed') $where .= " AND cs.status IN ('printed', 'delivered')";
        elseif ($cardStatus === 'delivered') {
            $where .= ' AND cs.status = ?';
            $params[] = $cardStatus;
            $types .= 's';
        }
        $sql = "SELECT s.id, s.roll_no, s.name, COALESCE(cs.status, 'unmarked') AS card_status
            FROM students s LEFT JOIN student_id_card_status cs
            ON cs.institution_id = s.institution_id AND cs.student_id = s.id AND cs.session_id = s.session_id
            $where AND s.status = 'active'
            ORDER BY LEFT(s.roll_no, LENGTH(s.roll_no) - LENGTH(SUBSTRING_INDEX(s.roll_no, '-', -1))),
                     CAST(SUBSTRING_INDEX(s.roll_no, '-', -1) AS UNSIGNED), s.roll_no, s.id";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database query failed: ' . $conn->error];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $html = '<div class="list-group list-group-flush border-0 m-0">';
        if ($res->num_rows === 0) {
            $html .= '<div class="text-center py-4 text-muted small"><i class="ti ti-users-minus fs-4 d-block mb-1 text-secondary"></i>No active students found matching criteria.</div>';
        } else {
            $html .= '<div class="id-card-roster-header p-3 bg-light border-bottom d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-2">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="selectAllStudents">
                                <label class="form-check-label small fw-bold text-dark user-select-none" for="selectAllStudents">Select All</label>
                            </div>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 small fw-bold" id="selectedStudentCountBadge">' . $res->num_rows . ' Students</span>
                        </div>
                        <div class="search-input-wrapper position-relative flex-grow-1" style="max-width: 320px;">
                            <i class="ti ti-search position-absolute text-muted" style="left: 12px; top: 50%; transform: translateY(-50%); font-size: 0.9rem; z-index: 5; pointer-events: none;"></i>
                            <input type="text" id="studentSearchInput" class="form-control rounded-pill bg-white border shadow-none search-input-clearable" placeholder="Search by name or roll no..." style="padding-left: 36px; padding-right: 34px; height: 36px; font-size: 0.84rem; width: 100%;">
                        </div>
                      </div>';
            while ($s = $res->fetch_assoc()) {
                $searchStr = htmlspecialchars(strtolower($s['name'] . ' ' . $s['roll_no']), ENT_QUOTES, 'UTF-8');
                $checkboxId = 'studentSelect' . (int)$s['id'];
                $cardLabel = ucfirst((string)$s['card_status']);
                $cardClass = $s['card_status'] === 'delivered' ? 'text-bg-success' : ($s['card_status'] === 'printed' ? 'text-bg-primary' : 'text-bg-secondary');
                $html .= '<label class="list-group-item student-row-item align-items-center gap-3 py-2.5 px-3" for="' . $checkboxId . '" data-search="' . $searchStr . '" style="display: flex;">
                            <input type="checkbox" class="form-check-input student-checkbox mt-0" id="' . $checkboxId . '" name="student_ids[]" value="' . (int)$s['id'] . '">
                            <div class="flex-grow-1">
                                <div class="fw-bold small text-dark">' . htmlspecialchars($s['name']) . '</div>
                                <div class="text-muted small" style="font-size: 0.78rem;">Roll No: ' . htmlspecialchars($s['roll_no']) . '</div>
                            </div>
                            <span class="badge ' . $cardClass . '">' . $cardLabel . '</span>
                          </label>';
            }
            $html .= '<div class="p-3 sticky-bottom bg-white border-top shadow-sm">
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm id-card-mark" data-status="unmarked">Mark unmarked</button>
                            <button type="button" class="btn btn-outline-primary btn-sm id-card-mark" data-status="printed">Mark printed</button>
                            <button type="button" class="btn btn-outline-success btn-sm id-card-mark" data-status="delivered">Mark delivered</button>
                        </div>
                        <button type="button" id="printSelectedBtn" class="btn btn-primary w-100 fw-bold rounded-pill py-2.5 d-flex align-items-center justify-content-center gap-2">
                            <i class="ti ti-printer"></i> Generate Print Batch
                        </button>
                      </div>';
        }
        $stmt->close();
        return ['success' => true, 'html' => $html];
    }

    public static function markCardStatus(mysqli $conn, int $instId, array $ids, string $status, string $actor): array {
        if (count($ids) > 200 || array_filter($ids, fn($id) => !is_scalar($id) || !ctype_digit((string)$id))) {
            return ['success' => false, 'message' => 'Select 1–200 valid students.'];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
        if (!$ids || count($ids) > 200 || !in_array($status, ['unmarked', 'printed', 'delivered'], true)) {
            return ['success' => false, 'message' => 'Select 1–200 students and a valid card status.'];
        }
        try {
            $conn->begin_transaction();
            $find = $conn->prepare("SELECT session_id FROM students WHERE institution_id = ? AND id = ? AND status = 'active' FOR UPDATE");
            $save = $conn->prepare("INSERT INTO student_id_card_status (institution_id, student_id, session_id, status, updated_by)
                VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), updated_at = CURRENT_TIMESTAMP, updated_by = VALUES(updated_by)");
            $clear = $conn->prepare('DELETE FROM student_id_card_status WHERE institution_id = ? AND student_id = ? AND session_id = ?');
            foreach ($ids as $id) {
                $find->bind_param('ii', $instId, $id);
                $find->execute();
                $student = $find->get_result()->fetch_assoc();
                if (!$student || (int)$student['session_id'] <= 0) throw new DomainException('One selected student is unavailable or has no session.');
                $sessionId = (int)$student['session_id'];
                if ($status === 'unmarked') {
                    $clear->bind_param('iii', $instId, $id, $sessionId);
                    $clear->execute();
                } else {
                    $save->bind_param('iiiss', $instId, $id, $sessionId, $status, $actor);
                    $save->execute();
                }
            }
            $find->close();
            $save->close();
            $clear->close();
            $conn->commit();
            logAdminAction($conn, $instId, $actor, 'ID_CARD_STATUS_UPDATE', 'Marked ID card status ' . $status . ' for student IDs ' . implode(',', $ids) . '.');
            return ['success' => true, 'message' => count($ids) . ' student card status' . (count($ids) === 1 ? '' : 'es') . ' updated.'];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => $e instanceof DomainException ? $e->getMessage() : 'Could not update card status.'];
        }
    }

    /**
     * Retrieve ID Card Configuration by institution ID
     */
    public static function getIdCardConfig(mysqli $conn, int $inst_id): ?array {
        $configRes = $conn->prepare("SELECT * FROM id_card_configs WHERE institution_id = ?");
        if (!$configRes) return null;
        $configRes->bind_param("i", $inst_id);
        $configRes->execute();
        $config = $configRes->get_result()->fetch_assoc();
        $configRes->close();
        return $config ?: null;
    }

    /**
     * Retrieve student records with joined department, technology, and session details for ID card print
     */
    public static function getStudentsForIdCardPrint(mysqli $conn, int $inst_id, array $ids, bool $isSample): array {
        if ($isSample) {
            $sampleStmt = $conn->prepare("SELECT s.*, d.name as dept_name, t.name as tech_name, asess.name as session_name
                FROM students s
                LEFT JOIN departments d ON s.department_id = d.id AND d.institution_id = s.institution_id
                LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
                LEFT JOIN academic_sessions asess ON s.session_id = asess.id AND asess.institution_id = s.institution_id
                WHERE s.institution_id = ? LIMIT 1");
            if ($sampleStmt) {
                $sampleStmt->bind_param("i", $inst_id);
                $sampleStmt->execute();
                $sampleStudent = $sampleStmt->get_result()->fetch_assoc();
                $sampleStmt->close();
                if ($sampleStudent) {
                    return [$sampleStudent];
                }
            }
            return [[
                'id' => 1,
                'name' => 'Muhammad Ali',
                'roll_no' => '2026-CS-101',
                'father_name' => 'Farrukh Ali',
                'dept_name' => 'Comp. Science',
                'tech_name' => 'BSCS',
                'session_name' => '2025-2026',
                'blood_group' => 'O+',
                'phone' => '03000000000',
                'parent_phone' => '0300000000',
                'address' => 'Students address here',
                'photo' => '',
                'enrollment_date' => date('Y-m-d'),
                'created_at' => date('Y-m-d')
            ]];
        }

        if (empty($ids)) return [];

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT s.*, d.name as dept_name, t.name as tech_name, asess.name as session_name
            FROM students s
            LEFT JOIN departments d ON s.department_id = d.id AND d.institution_id = s.institution_id
            LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
            LEFT JOIN academic_sessions asess ON s.session_id = asess.id AND asess.institution_id = s.institution_id
            WHERE s.id IN ($placeholders) AND s.institution_id = ?
            ORDER BY LEFT(s.roll_no, LENGTH(s.roll_no) - LENGTH(SUBSTRING_INDEX(s.roll_no, '-', -1))),
                     CAST(SUBSTRING_INDEX(s.roll_no, '-', -1) AS UNSIGNED), s.roll_no, s.id";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return [];

        $types = str_repeat('i', count($ids)) . 'i';
        $params = array_merge($ids, [$inst_id]);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $students ?: [];
    }

    /**
     * Calculate student fee status for ID card back side.
     */
    public static function getStudentFeeStatus(mysqli $conn, int $studentId, int $institutionId, string $feeFilter = ''): array {
        $fSql = "SELECT SUM(total_amount) as total_payable, SUM(paid_amount) as total_paid
                 FROM fee_invoices WHERE student_id = ? AND institution_id = ?";
        if (!empty($feeFilter)) {
            $fSql .= " AND title = ?";
        }
        $stmt = $conn->prepare($fSql);
        if (!$stmt) {
            return ['payable' => 0, 'paid' => 0, 'label' => 'N/A', 'class' => 'f-paid'];
        }
        if (!empty($feeFilter)) {
            $stmt->bind_param("iis", $studentId, $institutionId, $feeFilter);
        } else {
            $stmt->bind_param("ii", $studentId, $institutionId);
        }
        $stmt->execute();
        $fees = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $payable = (float)($fees['total_payable'] ?? 0);
        $paid = (float)($fees['total_paid'] ?? 0);

        $fLabel = "Unpaid";
        $fClass = "f-unpaid";
        if ($payable <= 0) {
            $fLabel = "N/A";
            $fClass = "f-paid";
        } elseif ($paid >= $payable) {
            $fLabel = "Full Paid";
            $fClass = "f-paid";
        } elseif ($paid > 0) {
            $fLabel = "Partial";
            $fClass = "f-partial";
        }

        return [
            'payable' => $payable,
            'paid' => $paid,
            'label' => $fLabel,
            'class' => $fClass
        ];
    }
}
