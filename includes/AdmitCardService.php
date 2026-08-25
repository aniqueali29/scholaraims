<?php
/**
 * ScholarAIMS - Admit Card Service
 * 
 * Provides business logic for the Examination & Admission Admit Card Designer:
 * - Admit card layout, headers, branding, and color configuration
 * - Custom field labels and examination rules management
 * - Default configuration resetting and security audit logging
 */

require_once(__DIR__ . '/app_context.php');

class AdmitCardService {

    /**
     * Fetch or initialize admit card builder configuration for an institution.
     */
    public static function getAdmitCardBuilderData(mysqli $conn, int $inst_id, array $institution): array {
        $stmt = $conn->prepare("SELECT * FROM admit_card_configs WHERE institution_id = ? LIMIT 1");
        $stmt->bind_param("i", $inst_id);
        $stmt->execute();
        $configRes = $stmt->get_result();
        if ($configRes->num_rows === 0) {
            $stmt->close();
            $stmt = $conn->prepare("INSERT INTO admit_card_configs (institution_id, instructions, header_bg_color, header_text_color, primary_color) VALUES (?, '<li>This admit card is provisional and subject to document verification.</li><li>Bring a printed copy during all visits to the institution.</li><li>The Reference ID is required for all future correspondence.</li>', '#1e3a8a', '#ffffff', '#2563eb')");
            $stmt->bind_param("i", $inst_id);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare("SELECT * FROM admit_card_configs WHERE institution_id = ? LIMIT 1");
            $stmt->bind_param("i", $inst_id);
            $stmt->execute();
            $configRes = $stmt->get_result();
        }
        $config = $configRes->fetch_assoc() ?: [];
        $stmt->close();
        $config['logo_style'] = $config['logo_style'] ?? 'normal';

        $instName = $institution['institution_name'] ?? 'ScholarAIMS Institute';
        $instAddress = $institution['address'] ?? '123 Academic St, Education City';
        $instPhone = $institution['phone'] ?? '+92 300 1234567';
        $instLogo = !empty($institution['logo_path']) ? '../' . ltrim($institution['logo_path'], '/') : '';

        return [
            'config'      => $config,
            'instName'    => $instName,
            'instAddress' => $instAddress,
            'instPhone'   => $instPhone,
            'instLogo'    => $instLogo
        ];
    }

    /**
     * Save admit card designer settings.
     */
    public static function saveConfig(mysqli $conn, int $inst_id, array $post, int $configId, string $userEmail): array {
        $own = $conn->prepare("SELECT id FROM admit_card_configs WHERE id = ? AND institution_id = ?");
        $own->bind_param("ii", $configId, $inst_id);
        $own->execute();
        $own->store_result();
        if ($own->num_rows === 0) {
            $own->close();
            return ['success' => false, 'message' => 'Admit card configuration not found.'];
        }
        $own->close();

        $title    = strip_tags($post['card_title'] ?? 'ADMIT CARD');
        $subtitle = strip_tags($post['subtitle'] ?? 'Registration Session');
        $prov     = strip_tags($post['provisional_text'] ?? 'PROVISIONAL');
        $inst     = strip_tags($post['instructions'] ?? '', '<li><ul><ol><b><i><strong><u><br>');
        $sig      = strip_tags($post['signature_label'] ?? 'Issuing Authority');

        // Validate hex colors
        $h_bg     = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['header_bg_color'] ?? '') ? $post['header_bg_color'] : '#1e3a8a';
        $h_text   = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['header_text_color'] ?? '') ? $post['header_text_color'] : '#ffffff';
        $p_color  = preg_match('/^#[a-fA-F0-9]{3,6}$/', $post['primary_color'] ?? '') ? $post['primary_color'] : '#2563eb';

        $watermark   = strip_tags($post['watermark_text'] ?? 'PROVISIONAL');
        $qr          = isset($post['show_qr']) ? 1 : 0;
        $s_photo     = isset($post['show_photo']) ? 1 : 0;
        $s_logo      = isset($post['show_logo']) ? 1 : 0;
        $s_watermark = isset($post['show_watermark']) ? 1 : 0;
        $l_name      = strip_tags($post['label_name'] ?? 'Student Name');
        $l_father    = strip_tags($post['label_father'] ?? 'Father Name');
        $l_course    = strip_tags($post['label_course'] ?? 'Course / Program');
        $l_phone     = strip_tags($post['label_phone'] ?? 'Contact Number');
        $l_ref       = strip_tags($post['label_ref'] ?? 'Reference ID');
        $l_date      = strip_tags($post['label_date'] ?? 'Date of Issue');
        $l_status    = strip_tags($post['label_status'] ?? 'Status');
        $l_style     = $post['logo_style'] ?? 'normal';

        $stmt = $conn->prepare("UPDATE admit_card_configs SET 
            card_title=?, subtitle=?, provisional_text=?, instructions=?, 
            signature_label=?, header_bg_color=?, header_text_color=?, 
            primary_color=?, watermark_text=?, show_qr=?,
            show_photo=?, show_logo=?, show_watermark=?,
            label_name=?, label_father=?, label_course=?, label_phone=?, 
            label_ref=?, label_date=?, label_status=?, logo_style=?
            WHERE id=? AND institution_id=?");

        $stmt->bind_param("sssssssssiiiissssssssii",
            $title, $subtitle, $prov, $inst, 
            $sig, $h_bg, $h_text, 
            $p_color, $watermark, $qr,
            $s_photo, $s_logo, $s_watermark,
            $l_name, $l_father, $l_course, $l_phone,
            $l_ref, $l_date, $l_status, $l_style,
            $configId, $inst_id
        );

        if ($stmt->execute()) {
            $stmt->close();
            logAdminAction($conn, $inst_id, $userEmail, "ADMIT_CARD_CONFIG_UPDATE", "Updated Admit Card designer configuration.");
            return ['success' => true];
        }

        $err = $conn->error;
        $stmt->close();
        return ['success' => false, 'message' => $err];
    }

    /**
     * Reset admit card configuration to defaults.
     */
    public static function resetToDefault(mysqli $conn, int $inst_id, int $configId, string $userEmail): array {
        try {
            $own = $conn->prepare("SELECT id FROM admit_card_configs WHERE id = ? AND institution_id = ?");
            $own->bind_param("ii", $configId, $inst_id);
            $own->execute();
            $own->store_result();
            if ($own->num_rows === 0) {
                $own->close();
                return ['success' => false, 'message' => 'Admit card configuration not found.'];
            }
            $own->close();

            $stmt = $conn->prepare("UPDATE admit_card_configs SET 
                card_title='ADMIT CARD',
                subtitle='Registration Session',
                provisional_text='PROVISIONAL',
                instructions='<li>This admit card is provisional and subject to document verification.</li><li>Bring a printed copy during all visits to the institution.</li><li>The Reference ID is required for all future correspondence.</li>',
                signature_label='Issuing Authority',
                header_bg_color='#1e3a8a',
                header_text_color='#ffffff',
                primary_color='#2563eb',
                watermark_text='PROVISIONAL',
                show_qr=1,
                show_photo=1,
                show_logo=1,
                show_watermark=1,
                label_name='Student Name',
                label_father='Father Name',
                label_course='Course / Program',
                label_phone='Contact Number',
                label_ref='Reference ID',
                label_date='Date of Issue',
                label_status='Status',
                logo_style='normal'
                WHERE id=? AND institution_id=?");
            $stmt->bind_param("ii", $configId, $inst_id);
            if ($stmt->execute()) {
                $stmt->close();
                logAdminAction($conn, $inst_id, $userEmail, "ADMIT_CARD_CONFIG_RESET", "Reset Admit Card designer configuration to default.");
                return ['success' => true];
            }

            $err = $conn->error;
            $stmt->close();
            return ['success' => false, 'message' => $err];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
