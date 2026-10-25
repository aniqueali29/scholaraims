<?php
/**
 * Migration: Bank Scroll Upload and Reconciliation Tables
 *
 * NOTE: Bank Scroll Reconciliation was temporarily retired in v4.3.0.
 * To maintain clean schema parity between fresh installs (install/schema.sql)
 * and incremental migrations, table creation is bypassed on new migration runs.
 * Existing databases that already executed m056 retain their tables safely. The
 * staged workflow is restored by m242_bank_reconciliation_reenable.
 */
return function(mysqli $conn): bool {
    // Bank Scroll Reconciliation is retired in v4.3.0+.
    // Historical no-op retained for migration immutability; m242 owns the active schema.
    return true;
};
