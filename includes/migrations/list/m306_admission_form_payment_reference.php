<?php

/** Preserve and de-duplicate admission-form bank/provider payment evidence. */
return static function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM admission_form_vouchers LIKE 'payment_reference'");
    if ($column && $column->num_rows === 0
        && !$conn->query("ALTER TABLE admission_form_vouchers ADD payment_reference VARCHAR(150) NULL AFTER payment_method")) {
        throw new RuntimeException('m306 could not add the admission-form payment reference: ' . $conn->error);
    }

    $index = $conn->query("SHOW INDEX FROM admission_form_vouchers WHERE Key_name='uq_afv_inst_payment_ref'");
    if ($index && $index->num_rows === 0
        && !$conn->query('ALTER TABLE admission_form_vouchers ADD UNIQUE KEY uq_afv_inst_payment_ref (institution_id,payment_reference)')) {
        throw new RuntimeException('m306 could not protect admission-form payment references: ' . $conn->error);
    }
    return true;
};
