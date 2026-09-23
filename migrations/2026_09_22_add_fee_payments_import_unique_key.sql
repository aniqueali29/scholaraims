-- ScholarAIMS Migration: 2026_09_22_add_fee_payments_import_unique_key
--
-- Step 1: Normalize empty-string transaction_ref values to NULL.
--   MySQL unique indexes treat NULL as distinct (two NULLs never collide), but two
--   empty strings in the same institution WILL collide. Normalizing first is safe
--   because the application always sets a meaningful ref or leaves the column NULL.
--
-- Step 2: Add the unique index so the FoxPro all-data migration runner can use
--   ON DUPLICATE KEY UPDATE idempotently on fee_payments.
--   FoxPro-imported refs always begin with 'ADM-P-', 'OF1-P-', or 'OF2-P-'.
--
-- Idempotent: run_database_migrations.php silently ignores 'Duplicate key name'.

UPDATE `fee_payments` SET `transaction_ref` = NULL WHERE `transaction_ref` = '';

ALTER TABLE `fee_payments`
    ADD UNIQUE INDEX `uq_inst_txref` (`institution_id`, `transaction_ref`);
