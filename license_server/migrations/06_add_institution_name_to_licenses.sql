-- Idempotent migration: add the portal name reported during license verification.
SET @dbname = DATABASE();
SET @statement = (
    SELECT IF(
        EXISTS (
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE table_schema = @dbname
              AND table_name = 'licenses'
              AND column_name = 'institution_name'
        ),
        'SELECT 1',
        'ALTER TABLE licenses ADD COLUMN institution_name VARCHAR(191) NULL AFTER email'
    )
);
PREPARE addInstitutionName FROM @statement;
EXECUTE addInstitutionName;
DEALLOCATE PREPARE addInstitutionName;
