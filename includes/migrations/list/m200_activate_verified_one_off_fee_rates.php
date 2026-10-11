<?php
/**
 * Migration m200: Activate canonical one-off templates with verified legacy rates.
 *
 * Rates are taken from the current FoxPro fee catalogue and the latest repeated
 * values in other_fee.dbf. Variable/ambiguous heads intentionally remain
 * inactive until management configures an institution-specific amount.
 */

return function (mysqli $conn): bool {
    $verifiedRates = [
        'PROSPECTUS_FORM' => 1000.00,
        'REGISTRATION' => 2400.00,
        'EXAM_FORM' => 100.00,
        'REPEATER_EXAM' => 100.00,
        'REPEATER' => 1000.00,
        'DIPLOMA_PROCESSING' => 200.00,
        'EXEMPTION' => 2080.00,
        'ID_CARD' => 150.00,
        'UNIFORM' => 1500.00,
        'PROJECT' => 1000.00,
        'STUDY_VISIT' => 1000.00,
        'CONVOCATION' => 3000.00,
        'GOWN_RENT' => 1500.00,
        'SHIFT_TRANSFER' => 3000.00,
        'PROGRAM_TRANSFER' => 3000.00,
    ];

    $updateHead = $conn->prepare(
        'UPDATE fee_heads SET default_amount = ?, is_active = 1 '
        . 'WHERE institution_id = ? AND head_code = ? AND default_amount <= 1'
    );
    $updateTemplate = $conn->prepare(
        "UPDATE fee_structures fs
         JOIN fee_heads fh ON fh.id = fs.fee_head_id AND fh.institution_id = fs.institution_id
         SET fs.amount = ?, fs.is_active = 1
         WHERE fs.institution_id = ? AND fh.head_code = ?
           AND fs.frequency = 'one-time'
           AND fs.amount <= 1"
    );
    if (!$updateHead || !$updateTemplate) {
        return false;
    }

    $institutions = $conn->query('SELECT id FROM institutions');
    if (!$institutions) {
        return false;
    }

    while ($institution = $institutions->fetch_assoc()) {
        $institutionId = (int)$institution['id'];
        foreach ($verifiedRates as $headCode => $amount) {
            $updateHead->bind_param('dis', $amount, $institutionId, $headCode);
            if (!$updateHead->execute()) {
                return false;
            }

            $updateTemplate->bind_param('dis', $amount, $institutionId, $headCode);
            if (!$updateTemplate->execute()) {
                return false;
            }
        }
    }

    $updateHead->close();
    $updateTemplate->close();

    return true;
};
