-- Idempotent migration: add optional activation_token to licenses table for out-of-band activation security.
SET @dbname = DATABASE();
SET @statement = (
    SELECT IF(
        EXISTS (
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE table_schema = @dbname
              AND table_name = 'licenses'
              AND column_name = 'activation_token'
        ),
        'SELECT 1',
        'ALTER TABLE licenses ADD COLUMN activation_token VARCHAR(255) NULL AFTER instance_id'
    )
);
PREPARE addActivationToken FROM @statement;
EXECUTE addActivationToken;
DEALLOCATE PREPARE addActivationToken;
