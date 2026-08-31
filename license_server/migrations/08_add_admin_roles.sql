-- Idempotent migration: least-privilege roles for license-server operators.
SET @dbname = DATABASE();
SET @statement = (
    SELECT IF(
        EXISTS (
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE table_schema = @dbname
              AND table_name = 'admins'
              AND column_name = 'role'
        ),
        'SELECT 1',
        "ALTER TABLE admins ADD COLUMN role VARCHAR(16) NOT NULL DEFAULT 'owner' AFTER password_hash"
    )
);
PREPARE addAdminRole FROM @statement;
EXECUTE addAdminRole;
DEALLOCATE PREPARE addAdminRole;
