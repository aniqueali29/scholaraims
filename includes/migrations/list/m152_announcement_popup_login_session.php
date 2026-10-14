<?php

return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM announcement_popup_acknowledgements LIKE 'login_session_hash'");
    if (!$column) throw new RuntimeException('m152 failed checking login session support: ' . $conn->error);
    if ($column->num_rows === 0 && !$conn->query(
        "ALTER TABLE announcement_popup_acknowledgements ADD COLUMN login_session_hash CHAR(64) NULL AFTER user_id"
    )) {
        throw new RuntimeException('m152 failed adding login session support: ' . $conn->error);
    }

    if (!$conn->query(
        "UPDATE announcement_popup_acknowledgements
         SET login_session_hash=SHA2(CONCAT('legacy:', id, ':', institution_id, ':', announcement_id, ':', user_id), 256)
         WHERE login_session_hash IS NULL OR login_session_hash=''"
    )) {
        throw new RuntimeException('m152 failed backfilling login sessions: ' . $conn->error);
    }

    $oldUnique = $conn->query("SHOW INDEX FROM announcement_popup_acknowledgements WHERE Key_name='uq_announcement_popup_account'");
    if (!$oldUnique) throw new RuntimeException('m152 failed checking legacy unique index: ' . $conn->error);
    if ($oldUnique->num_rows > 0 && !$conn->query('ALTER TABLE announcement_popup_acknowledgements DROP INDEX uq_announcement_popup_account')) {
        throw new RuntimeException('m152 failed removing legacy unique index: ' . $conn->error);
    }

    if (!$conn->query('ALTER TABLE announcement_popup_acknowledgements MODIFY login_session_hash CHAR(64) NOT NULL')) {
        throw new RuntimeException('m152 failed enforcing login session identity: ' . $conn->error);
    }

    $newUnique = $conn->query("SHOW INDEX FROM announcement_popup_acknowledgements WHERE Key_name='uq_announcement_popup_login'");
    if (!$newUnique) throw new RuntimeException('m152 failed checking login unique index: ' . $conn->error);
    if ($newUnique->num_rows === 0 && !$conn->query(
        'ALTER TABLE announcement_popup_acknowledgements ADD UNIQUE KEY uq_announcement_popup_login (institution_id, announcement_id, user_id, login_session_hash)'
    )) {
        throw new RuntimeException('m152 failed adding login unique index: ' . $conn->error);
    }

    $pending = $conn->query("SHOW INDEX FROM announcement_popup_acknowledgements WHERE Key_name='idx_announcement_popup_pending'");
    if (!$pending) throw new RuntimeException('m152 failed checking pending index: ' . $conn->error);
    if ($pending->num_rows > 0 && !$conn->query('ALTER TABLE announcement_popup_acknowledgements DROP INDEX idx_announcement_popup_pending')) {
        throw new RuntimeException('m152 failed replacing pending index: ' . $conn->error);
    }
    if (!$conn->query(
        'ALTER TABLE announcement_popup_acknowledgements ADD KEY idx_announcement_popup_pending (institution_id, user_id, login_session_hash, acknowledged_at, announcement_id)'
    )) {
        throw new RuntimeException('m152 failed adding pending index: ' . $conn->error);
    }

    return true;
};
