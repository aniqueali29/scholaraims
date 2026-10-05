-- Idempotent migration: require a one-time secret before binding an add-on license.
SET @dbname = DATABASE();
SET @statement = (
    SELECT IF(
        EXISTS (
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE table_schema = @dbname
              AND table_name = 'addon_licenses'
              AND column_name = 'activation_token'
        ),
        'SELECT 1',
        'ALTER TABLE addon_licenses ADD COLUMN activation_token VARCHAR(255) NULL AFTER app_instance_id'
    )
);
PREPARE addAddonActivationToken FROM @statement;
EXECUTE addAddonActivationToken;
DEALLOCATE PREPARE addAddonActivationToken;
