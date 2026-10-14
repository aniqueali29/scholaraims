<?php
/**
 * Migration: Bank Scroll Upload and Reconciliation Tables
 *
 * NOTE: Bank Scroll Reconciliation was temporarily retired in v4.3.0.
 * To maintain clean schema parity between fresh installs (install/schema.sql)
 * and incremental migrations, table creation is bypassed on new migration runs.
 * Existing databases that already executed m056 retain their tables safely as dormant tables.
 */
return function(mysqli $conn): bool {
    // Bank Scroll Reconciliation is retired in v4.3.0+.
    // Historical tables are preserved if they already exist, but no longer created on fresh migrations.
    return true;
};
