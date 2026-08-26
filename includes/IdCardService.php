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
        $classes = [];
        $stmtC = $conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND class_name IS NOT NULL AND class_name != '' ORDER BY class_name ASC");
        $stmtC->bind_param("i", $inst_id);
        $stmtC->execute();
        $resC = $stmtC->get_result();
        while($r = $resC->fetch_assoc()) {
            $classes[] = $r['class_name'];
        }
        $stmtC->close();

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
        $title    = strip_tags($post['card_title'] ?? '');
        $validity = strip_tags($post['validity_label'] ?? '');
        $footer   = strip_tags($post['footer_text'] ?? '');
        $sig      = strip_tags($post['signature_label'] ?? '');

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
        $s_roll    = !empty($post['show_roll']) ? 1 : 0;
        $s_dept    = !empty($post['show_department']) ? 1 : 0;
        $s_prog    = !empty($post['show_program']) ? 1 : 0;
        $s_blood   = !empty($post['show_blood_group']) ? 1 : 0;
        $s_phone   = !empty($post['show_phone']) ? 1 : 0;
        $s_border  = !empty($post['show_border']) ? 1 : 0;
        $s_l_bg    = !empty($post['show_logo_bg']) ? 1 : 0;
        $s_b_blood = !empty($post['show_back_blood']) ? 1 : 0;
        $s_b_sess  = !empty($post['show_back_session']) ? 1 : 0;
        $s_b_dates = !empty($post['show_back_dates']) ? 1 : 0;
        $s_b_addr  = !empty($post['show_back_address']) ? 1 : 0;
        $s_b_phone = !empty($post['show_back_phone']) ? 1 : 0;
        $s_b_fees  = !empty($post['show_back_fees']) ? 1 : 0;
        $exp_m     = (int)($post['expiry_months'] ?? 24);
        $b_terms   = $post['back_terms'] ?? '';
        $b_footer  = $post['back_footer_text'] ?? '';
        $b_bg_col  = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['back_footer_bg_color'] ?? '') ? $post['back_footer_bg_color'] : '#1e3a8a';
        $b_tx_col  = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['back_footer_text_color'] ?? '') ? $post['back_footer_text_color'] : '#ffffff';
        $l_style   = $post['logo_style'] ?? 'normal';

        $upd = $conn->prepare("UPDATE id_card_configs SET
            card_title=?, validity_label=?, footer_text=?, signature_label=?,
            header_bg_color=?, header_text_color=?, accent_color=?, card_bg_color=?,
            footer_bg_color=?, footer_text_color=?, border_color=?,
            signature_path=?, signature_height=?, logo_bg_color=?,
            back_terms=?, back_footer_text=?, back_footer_bg_color=?, back_footer_text_color=?,
            show_photo=?, show_qr=?, show_logo=?, show_roll=?,
            show_department=?, show_program=?, show_blood_group=?, show_phone=?, show_border=?, show_logo_bg=?,
            show_back_blood=?, show_back_session=?, show_back_dates=?, show_back_address=?, show_back_phone=?, show_back_fees=?,
            expiry_months=?, logo_style=?
            WHERE institution_id = ?");

        $upd->bind_param("ssssssssssssisssssiiiiiiiiiiiiiiiiisi",
            $title, $validity, $footer, $sig,
            $h_bg, $h_text, $accent, $c_bg,
            $f_bg, $f_text, $b_color, $sig_path,
            $sig_h,
            $l_bg, $b_terms, $b_footer, $b_bg_col, $b_tx_col,
            $s_photo, $s_qr, $s_logo, $s_roll,
            $s_dept, $s_prog, $s_blood, $s_phone, $s_border, $s_l_bg,
            $s_b_blood, $s_b_sess, $s_b_dates, $s_b_addr, $s_b_phone, $s_b_fees,
            $exp_m, $l_style, $inst_id);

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
    public static function countStudents(mysqli $conn, int $inst_id, int $dept_id, int $tech_id, int $sess_id, string $class_name = '', string $section = ''): array {
        $where = "WHERE institution_id = ?";
        $params = [$inst_id];
        $types = "i";

        if ($dept_id > 0) {
            $where .= " AND department_id = ?";
            $params[] = $dept_id;
            $types .= "i";
        }
        if ($tech_id > 0) {
            $where .= " AND technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        if ($sess_id > 0) {
            $where .= " AND session_id = ?";
            $params[] = $sess_id;
            $types .= "i";
        }
        if ($class_name !== '') {
            $where .= " AND class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }
        if ($section !== '') {
            $where .= " AND section = ?";
            $params[] = $section;
            $types .= "s";
        }

        $sql = "SELECT COUNT(*) as total FROM students $where AND status = 'active'";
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
    public static function loadStudents(mysqli $conn, int $inst_id, array $institution, int $dept_id, int $tech_id, int $sess_id, string $fee_filter, string $class_name = '', string $section = ''): array {
        $where = "WHERE institution_id = ?";
        $params = [$inst_id];
        $types = "i";

        if ($dept_id > 0) {
            $where .= " AND department_id = ?";
            $params[] = $dept_id;
            $types .= "i";
        }
        if ($tech_id > 0) {
            $where .= " AND technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        if ($sess_id > 0) {
            $where .= " AND session_id = ?";
            $params[] = $sess_id;
            $types .= "i";
        }
        if ($class_name !== '') {
            $where .= " AND class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }
        if ($section !== '') {
            $where .= " AND section = ?";
            $params[] = $section;
            $types .= "s";
        }

        $sql = "SELECT id, roll_no, name FROM students $where AND status = 'active' ORDER BY roll_no";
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
            $html .= '<div class="p-3 bg-light border-bottom d-flex flex-wrap align-items-center justify-content-between gap-3">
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
                $html .= '<div class="list-group-item student-row-item align-items-center gap-3 py-2.5 px-3" data-search="' . $searchStr . '" style="display: flex;">
                            <input type="checkbox" class="form-check-input student-checkbox mt-0" name="student_ids[]" value="' . $s['id'] . '">
                            <div class="flex-grow-1">
                                <div class="fw-bold small text-dark">' . htmlspecialchars($s['name']) . '</div>
                                <div class="text-muted small" style="font-size: 0.78rem;">Roll No: ' . htmlspecialchars($s['roll_no']) . '</div>
                            </div>
                          </div>';
            }
            $html .= '<div class="p-3 sticky-bottom bg-white border-top shadow-sm">
                        <button type="button" id="printSelectedBtn" class="btn btn-primary w-100 fw-bold rounded-pill py-2.5 d-flex align-items-center justify-content-center gap-2">
                            <i class="ti ti-printer"></i> Generate Print Batch
                        </button>
                      </div>';
        }
        $stmt->close();
        return ['success' => true, 'html' => $html];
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
                'dept_name' => 'Comp. Science',
                'tech_name' => 'BSCS',
                'session_name' => '2025-2026',
                'blood_group' => 'O+',
                'phone' => '+92-300-1234567',
                'photo' => '',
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
            WHERE s.id IN ($placeholders) AND s.institution_id = ?";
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
        $fSql = "SELECT SUM(total_amount - IFNULL(discount_amount, 0)) as total_payable, SUM(paid_amount) as total_paid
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
