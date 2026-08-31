-- Idempotent migration: TOTP secrets are encrypted by the application;
-- recovery codes are stored only as password hashes.
SET @dbname = DATABASE();

SET @statement = (
    SELECT IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE table_schema = @dbname AND table_name = 'admins' AND column_name = 'two_factor_secret'),
        'SELECT 1',
        'ALTER TABLE admins ADD COLUMN two_factor_secret TEXT NULL AFTER role'
    )
);
PREPARE addTwoFactorSecret FROM @statement;
EXECUTE addTwoFactorSecret;
DEALLOCATE PREPARE addTwoFactorSecret;

SET @statement = (
    SELECT IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE table_schema = @dbname AND table_name = 'admins' AND column_name = 'two_factor_recovery_codes'),
        'SELECT 1',
        'ALTER TABLE admins ADD COLUMN two_factor_recovery_codes TEXT NULL AFTER two_factor_secret'
    )
);
PREPARE addTwoFactorRecoveryCodes FROM @statement;
EXECUTE addTwoFactorRecoveryCodes;
DEALLOCATE PREPARE addTwoFactorRecoveryCodes;

SET @statement = (
    SELECT IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE table_schema = @dbname AND table_name = 'admins' AND column_name = 'two_factor_enabled'),
        'SELECT 1',
        'ALTER TABLE admins ADD COLUMN two_factor_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER two_factor_recovery_codes'
    )
);
PREPARE addTwoFactorEnabled FROM @statement;
EXECUTE addTwoFactorEnabled;
DEALLOCATE PREPARE addTwoFactorEnabled;

SET @statement = (
    SELECT IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE table_schema = @dbname AND table_name = 'admins' AND column_name = 'two_factor_confirmed_at'),
        'SELECT 1',
        'ALTER TABLE admins ADD COLUMN two_factor_confirmed_at DATETIME NULL AFTER two_factor_enabled'
    )
);
PREPARE addTwoFactorConfirmedAt FROM @statement;
EXECUTE addTwoFactorConfirmedAt;
DEALLOCATE PREPARE addTwoFactorConfirmedAt;
