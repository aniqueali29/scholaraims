<?php
/**
 * Migration m199: Canonical one-off fee catalogue.
 *
 * Links reusable templates and immutable invoice lines to tenant-scoped fee
 * heads. Missing FoxPro-derived templates are created inactive with a zero
 * amount so each institution must configure pricing before use.
 */

return function (mysqli $conn): bool {
    $columnExists = static function (string $table, string $column) use ($conn): bool {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        if (!$stmt) return false;
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $exists = (int)$stmt->get_result()->fetch_row()[0] > 0;
        $stmt->close();
        return $exists;
    };

    if (!$columnExists('fee_structures', 'fee_head_id')
        && !$conn->query("ALTER TABLE fee_structures ADD COLUMN fee_head_id INT(11) NULL AFTER institution_id, ADD KEY idx_fee_structures_fee_head (institution_id, fee_head_id)")) {
        return false;
    }
    if (!$columnExists('fee_invoice_items', 'fee_head_id')
        && !$conn->query("ALTER TABLE fee_invoice_items ADD COLUMN fee_head_id INT(11) NULL AFTER fee_plan_item_id, ADD KEY idx_fee_invoice_items_fee_head (institution_id, fee_head_id)")) {
        return false;
    }
    $constraintExists = static function (string $name) use ($conn): bool {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = ?");
        if (!$stmt) return false;
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $exists = (int)$stmt->get_result()->fetch_row()[0] > 0;
        $stmt->close();
        return $exists;
    };
    if (!$constraintExists('fk_fee_structures_fee_head')
        && !$conn->query('ALTER TABLE fee_structures ADD CONSTRAINT fk_fee_structures_fee_head FOREIGN KEY (fee_head_id) REFERENCES fee_heads(id) ON DELETE SET NULL')) {
        return false;
    }
    if (!$constraintExists('fk_fee_invoice_items_fee_head')
        && !$conn->query('ALTER TABLE fee_invoice_items ADD CONSTRAINT fk_fee_invoice_items_fee_head FOREIGN KEY (fee_head_id) REFERENCES fee_heads(id) ON DELETE SET NULL')) {
        return false;
    }

    $heads = [
        ['ADMISSION', 'Admission Fee', 'tuition_academic', 'Admission and registration charges'],
        ['TUITION', 'Tuition Fee', 'tuition_academic', 'Regular academic tuition charges'],
        ['PROSPECTUS_FORM', 'Prospectus / Admission Form Fee', 'other_auxiliary', 'Prospectus and admission form charges'],
        ['REGISTRATION', 'Registration / SBTE Registration Fee', 'sbte_board', 'Institution or board registration charges'],
        ['EXAM_FORM', 'Examination Form Fee', 'sbte_board', 'Board examination form charges'],
        ['REPEATER_EXAM', 'Repeater Examination Fee', 'sbte_board', 'Repeater examination form charges'],
        ['REPEATER', 'Repeater Fee', 'sbte_board', 'Additional repeater charges'],
        ['DIPLOMA_PROCESSING', 'Diploma Processing Fee', 'sbte_board', 'Diploma processing charges'],
        ['EXEMPTION', 'Exemption Fee', 'sbte_board', 'Registration or examination exemption charges'],
        ['CERTIFICATE_LETTER', 'Certificate and Letter Fee', 'other_auxiliary', 'Certificates, attestations and official letters'],
        ['MARKSHEET_DOCUMENT', 'Marksheet and Document Fee', 'other_auxiliary', 'Marksheets, verification and document copies'],
        ['ID_CARD', 'Identity Card Fee', 'other_auxiliary', 'Institution or board identity-card charges'],
        ['UNIFORM', 'Uniform Fee', 'other_auxiliary', 'Student uniform charges'],
        ['PROJECT', 'Project Fee', 'other_auxiliary', 'Academic project charges'],
        ['STUDY_VISIT', 'Study Visit Fee', 'other_auxiliary', 'Study or industrial visit charges'],
        ['CONVOCATION', 'Convocation Fee', 'other_auxiliary', 'Convocation participation charges'],
        ['GOWN_RENT', 'Gown Rent', 'other_auxiliary', 'Convocation gown rental'],
        ['LATE_FEE', 'Late Fee', 'other_auxiliary', 'Late-payment surcharge'],
        ['SHIFT_TRANSFER', 'Shift Transfer Fee', 'other_auxiliary', 'Student shift-transfer charge'],
        ['PROGRAM_TRANSFER', 'Technology / Program Transfer Fee', 'other_auxiliary', 'Student technology or program-transfer charge'],
        ['SHORT_COURSE', 'Short Course / Training Fee', 'tuition_academic', 'Short-course and vocational training charges'],
        ['ONLINE_FEE', 'Online Fee', 'other_auxiliary', 'Online service or processing charge'],
        ['REFUND_ADJUSTMENT', 'Refund / Adjustment', 'other_auxiliary', 'Refund and financial adjustment classification'],
        ['OTHER_LEGACY', 'Other Legacy Fee', 'other_auxiliary', 'Unmapped legacy charge requiring review'],
    ];

    $institutions = $conn->query('SELECT id FROM institutions');
    if (!$institutions) return false;
    $findHead = $conn->prepare('SELECT id FROM fee_heads WHERE institution_id = ? AND (head_code = ? OR title = ?) ORDER BY head_code = ? DESC LIMIT 1');
    $insertHead = $conn->prepare('INSERT INTO fee_heads (institution_id, head_code, title, category_type, default_amount, is_active, is_system, description) VALUES (?, ?, ?, ?, 0, 1, 1, ?)');
    $findTemplate = $conn->prepare('SELECT id FROM fee_structures WHERE institution_id = ? AND title = ? LIMIT 1');
    $insertTemplate = $conn->prepare("INSERT INTO fee_structures (institution_id, fee_head_id, title, amount, frequency, category, description, is_active) VALUES (?, ?, ?, 0, 'one-time', ?, ?, 0)");
    $linkTemplate = $conn->prepare('UPDATE fee_structures SET fee_head_id = ? WHERE id = ? AND institution_id = ?');
    if (!$findHead || !$insertHead || !$findTemplate || !$insertTemplate || !$linkTemplate) return false;

    while ($institution = $institutions->fetch_assoc()) {
        $institutionId = (int)$institution['id'];
        foreach ($heads as [$code, $title, $categoryType, $description]) {
            $findHead->bind_param('isss', $institutionId, $code, $title, $code);
            if (!$findHead->execute()) return false;
            $headId = (int)($findHead->get_result()->fetch_assoc()['id'] ?? 0);
            if ($headId <= 0) {
                $insertHead->bind_param('issss', $institutionId, $code, $title, $categoryType, $description);
                if (!$insertHead->execute()) return false;
                $headId = (int)$conn->insert_id;
            }

            $findTemplate->bind_param('is', $institutionId, $title);
            if (!$findTemplate->execute()) return false;
            $templateId = (int)($findTemplate->get_result()->fetch_assoc()['id'] ?? 0);
            if ($templateId > 0) {
                $linkTemplate->bind_param('iii', $headId, $templateId, $institutionId);
                if (!$linkTemplate->execute()) return false;
            } else {
                $category = match ($categoryType) {
                    'sbte_board' => 'Board / Examination',
                    'tuition_academic' => 'Academic',
                    default => 'Other / Auxiliary',
                };
                $insertTemplate->bind_param('iisss', $institutionId, $headId, $title, $category, $description);
                if (!$insertTemplate->execute()) return false;
            }
        }

        $aliases = [
            'Admission Form Fee' => 'PROSPECTUS_FORM',
            'Technology Transfer Fee' => 'PROGRAM_TRANSFER',
        ];
        foreach ($aliases as $aliasTitle => $code) {
            $stmt = $conn->prepare('UPDATE fee_structures fs JOIN fee_heads fh ON fh.institution_id = fs.institution_id AND fh.head_code = ? SET fs.fee_head_id = fh.id WHERE fs.institution_id = ? AND fs.title = ?');
            if (!$stmt) return false;
            $stmt->bind_param('sis', $code, $institutionId, $aliasTitle);
            if (!$stmt->execute()) return false;
            $stmt->close();
        }

        $legacyTemplateLink = $conn->prepare("UPDATE fee_structures fs JOIN fee_heads fh ON fh.institution_id = fs.institution_id AND fh.head_code = 'OTHER_LEGACY' SET fs.fee_head_id = fh.id WHERE fs.institution_id = ? AND fs.fee_head_id IS NULL");
        if (!$legacyTemplateLink) return false;
        $legacyTemplateLink->bind_param('i', $institutionId);
        if (!$legacyTemplateLink->execute()) return false;
        $legacyTemplateLink->close();

        $planItemLink = $conn->prepare("UPDATE fee_invoice_items fii
            JOIN fee_plan_items fpi ON fpi.id = fii.fee_plan_item_id
            JOIN fee_plans fp ON fp.id = fpi.plan_id AND fp.institution_id = fii.institution_id
            JOIN fee_heads fh ON fh.id = fpi.fee_head_id AND fh.institution_id = fii.institution_id
            SET fii.fee_head_id = fh.id, fii.fee_head_code = COALESCE(fii.fee_head_code, fh.head_code)
            WHERE fii.institution_id = ? AND fii.fee_head_id IS NULL");
        if (!$planItemLink) return false;
        $planItemLink->bind_param('i', $institutionId);
        if (!$planItemLink->execute()) return false;
        $planItemLink->close();

        $exactItemLink = $conn->prepare("UPDATE fee_invoice_items fii
            JOIN fee_heads fh ON fh.institution_id = fii.institution_id
             AND (fh.head_code = fii.fee_head_code OR fh.title = fii.fee_head_title)
            SET fii.fee_head_id = fh.id, fii.fee_head_code = fh.head_code
            WHERE fii.institution_id = ? AND fii.fee_head_id IS NULL");
        if (!$exactItemLink) return false;
        $exactItemLink->bind_param('i', $institutionId);
        if (!$exactItemLink->execute()) return false;
        $exactItemLink->close();

        $legacyItemLink = $conn->prepare("UPDATE fee_invoice_items fii
            JOIN fee_heads fh ON fh.institution_id = fii.institution_id AND fh.head_code = 'OTHER_LEGACY'
            SET fii.fee_head_id = fh.id, fii.fee_head_code = COALESCE(fii.fee_head_code, fh.head_code)
            WHERE fii.institution_id = ? AND fii.fee_head_id IS NULL");
        if (!$legacyItemLink) return false;
        $legacyItemLink->bind_param('i', $institutionId);
        if (!$legacyItemLink->execute()) return false;
        $legacyItemLink->close();
    }

    return true;
};
