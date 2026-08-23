<?php
return function($conn) {
    // Check if inst_id already exists
    $chk = $conn->query("SHOW COLUMNS FROM reg_form_steps LIKE 'inst_id'");
    if ($chk && $chk->num_rows === 0) {
        $conn->query("ALTER TABLE reg_form_steps ADD COLUMN inst_id INT(11) NULL AFTER id");
        $conn->query("UPDATE reg_form_steps SET inst_id = (SELECT id FROM institutions ORDER BY id ASC LIMIT 1) WHERE inst_id IS NULL");
        $conn->query("ALTER TABLE reg_form_steps MODIFY COLUMN inst_id INT(11) NOT NULL");
        $conn->query("ALTER TABLE reg_form_steps ADD INDEX idx_reg_steps_inst_step (inst_id, step_number)");
        $conn->query("ALTER TABLE reg_form_steps ADD CONSTRAINT fk_reg_steps_institution FOREIGN KEY (inst_id) REFERENCES institutions (id) ON DELETE CASCADE");
    }
    return true;
};
