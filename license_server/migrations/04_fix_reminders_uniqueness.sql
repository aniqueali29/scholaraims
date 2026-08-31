-- Migration 04: Fix reminders uniqueness for renewals (Idempotent prepared statements)
SET @dbname = DATABASE();
SET @tablename = 'license_reminders';
SET @columnname = 'expiry_date';
SET @indexname = 'uniq_reminder';

-- 1. Safely drop the old index if it exists and the column doesn't exist yet
SET @preparedStatement1 = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE table_schema = @dbname 
      AND table_name = @tablename 
      AND index_name = @indexname
  ) > 0 AND (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE table_schema = @dbname 
      AND table_name = @tablename 
      AND column_name = @columnname
  ) = 0,
  CONCAT("ALTER TABLE `", @tablename, "` DROP INDEX `", @indexname, "`;"),
  "DO 0;"
));
PREPARE dropIdxIfNotExists FROM @preparedStatement1;
EXECUTE dropIdxIfNotExists;
DEALLOCATE PREPARE dropIdxIfNotExists;

-- 2. Safely add the column (and optionally index) if the column doesn't exist
SET @preparedStatement2 = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE table_schema = @dbname 
      AND table_name = @tablename 
      AND column_name = @columnname
  ) = 0,
  CONCAT("ALTER TABLE `", @tablename, "` ADD COLUMN `", @columnname, "` DATE NOT NULL AFTER `reminder_days`;"),
  "DO 0;"
));
PREPARE alterIfNotExists FROM @preparedStatement2;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- 3. Safely add the new index if it doesn't exist
SET @preparedStatement3 = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE table_schema = @dbname 
      AND table_name = @tablename 
      AND index_name = @indexname
  ) = 0,
  CONCAT("ALTER TABLE `", @tablename, "` ADD UNIQUE KEY `", @indexname, "` (`license_type`, `license_id`, `reminder_days`, `expiry_date`);"),
  "DO 0;"
));
PREPARE addIdxIfNotExists FROM @preparedStatement3;
EXECUTE addIdxIfNotExists;
DEALLOCATE PREPARE addIdxIfNotExists;
