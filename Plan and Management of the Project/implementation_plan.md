# Implementation Plan — Phase 5: Automated Release Gate (P0)

Execute the end-to-end automated release gate verification for ScholarAIMS v4.3.0 Release Candidate to guarantee 100% test passing rate, zero regression, flawless backup/restore drills, and pristine release packaging readiness.

---

## 1. Scope & Release Gate Objectives

According to [issue.md](file:///c:/xampp/htdocs/scholaraims/issue.md#L260-L275), the automated release gate requires:
1. **Encrypted Backup Integrity & Restore Verification**:
   - Verify `tools/verify_backup_integrity.php` against a newly generated encrypted `.slbackup` container.
   - Run `tools/test_backup_restore.php` against an isolated temporary database/storage target.
2. **Database Migration Runner Idempotency**:
   - Run `tools/run_database_migrations.php` twice consecutively to ensure zero schema drift.
3. **Automated Audits**:
   - `tools/audit_modernization.php`: 0 errors.
   - `tools/audit_production_readiness.php`: 0 warnings, 0 failures.
   - `tools/test_license_endpoint_resolution.php`: 100% pass.
4. **Complete Playwright Real-Browser Suite**:
   - Run all 40+ Playwright specifications (`playwright/specs/`) with 0 failures.
   - Investigate any skipped tests.
   - Run targeted flake audit to ensure login/CSRF and SPA lifecycles remain solid.
5. **Fresh Customer Installation Specification**:
   - Run `playwright/specs/release_fresh_install.spec.js` against an isolated test database and webroot.
6. **Standalone PHP Regression Drill**:
   - Run all multi-tenant domain service test suites (`tests/test_*`).
7. **Git & Release Hygiene**:
   - Verify `git diff --check` and clean up any temporary files or test records.

---

## 2. Working Tree Changes for Phase 5

### A. Backup Package Integrity Fix
- **File**: [`includes/BackupEngine.php`](file:///c:/xampp/htdocs/scholaraims/includes/BackupEngine.php#L657)
- **Change**: When packaging uploads in environments without prior user uploads, add `uploads/.placeholder` into `uploads.zip`.
- **Rationale**: `tools/verify_backup_integrity.php` strictly requires an `uploads.zip` container in the decrypted archive. In fresh installations or testing environments where no files have yet been uploaded, PHP's `ZipArchive` refuses to write a 0-byte zip file without entries. Adding `uploads/.placeholder` ensures the zip file is cleanly created and satisfies the backup contract.

### B. CLI Backup Tooling
- **File**: [`tools/create_backup.php`](file:///c:/xampp/htdocs/scholaraims/tools/create_backup.php)
- **Decision for User Review**:
  - *Option 1*: Retain `tools/create_backup.php` as a standard CLI utility (similar to `tools/run_database_migrations.php`, `tools/rotate_application_key.php`, and `tools/verify_backup_integrity.php`) for administrative and release automation.
  - *Option 2*: Remove `tools/create_backup.php` and use an inline PHP CLI invocation for backup generation during release drills.

### C. License Server Semantics
- Reverted [`license_server/config.php`](file:///c:/xampp/htdocs/scholaraims/license_server/config.php) back to `HTTP 500` on missing/invalid `.env` file, preserving correct server misconfiguration semantics.

---

## 3. Verification & Execution Steps

1. **Verify Backup Integrity & Restore**:
   - Run `tools/verify_backup_integrity.php` and `tools/test_backup_restore.php`.
2. **Run Migration Runner Idempotency**:
   - Run `tools/run_database_migrations.php` twice.
3. **Execute Full Playwright Suite**:
   - `npx playwright test --workers=1` across all specifications.
4. **Execute Fresh Install E2E Specification**:
   - `npx playwright test specs/release_fresh_install.spec.js`.
5. **Run Full PHP Standalone Regression Suites**:
   - Execute all domain service test suites in `tests/`.
6. **Teardown & Git Hygiene**:
   - Clean up any generated backup artifacts or test databases, run `git status` and `git diff --check`.
