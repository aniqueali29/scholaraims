# ScholarAIMS — Release Notes v4.3.0

- **Release Version**: `4.3.0`
- **Codename**: `Titan Evolution`
- **Build Identifier**: `20260902_v3`
- **Release Date**: September 3, 2026
- **License Authority**: `https://scholaraims.pro/api/verify-license.php`

---

## 1. Executive Summary

ScholarAIMS v4.3.0 is a major stabilization and enterprise-hardening release delivering automated schema migrations, zero-CDN architectural compliance, hardened multi-tenant isolation across registration portals and branding assets, and a fully consolidated 193-test browser E2E test gate with zero skipped or flaky tests.

---

## 2. Key Highlights & Architectural Improvements

### Automated Database Migration Runner (`tools/run_database_migrations.php`)
- Introduces an automated CLI migration runner supporting `--database=<name>` for zero-downtime upgrades and upgrade-copy testing.
- Tracks applied SQL migrations in `schema_migrations` with transaction atomicity and idempotent re-execution.
- Executes modular PHP migrations (`includes/migrations/list/`) automatically.

### Path Containment & Asset Boundary Hardening (`includes/app_context.php`)
- Replaced fragmented path validation with a unified `resolveSafeBrandingAssetPath()` helper.
- Enforces strict directory separator boundary containment (`DIRECTORY_SEPARATOR`) to fail-closed against sibling directory attacks (`scholaraims_evil`) and directory traversal.
- Hardens institution logo, small logo, and favicon asset resolution.

### Registration Session Isolation & Base-Path Portability
- Decoupled public registration workflows from administrative session state (`registration_institution_id` isolated from authenticated `institution_id`).
- Standardized asset linking across student portals and printables using base-path portability (`getAppBaseUrl()`).

### Real-Time Timetable Conflict Engine Hardening (`student_management/assets/js/timetables.js`)
- Fixed form action mutation in `checkConflicts()` using `FormData.set('action', ...)` to prevent multipart action collisions with slot save requests.
- Eliminated transient modal race conditions during rapid slot entry and conflict detection.

### Consolidated Real Browser Playwright Test Suite
- 40 numbered specification files (`specs/01_auth.spec.js` through `specs/38_portals_and_printables.spec.js`) covering 193 test cases.
- 100% passed on Chromium under local Windows execution (0 failures, 0 skipped, 0 flaky).

---

## 3. Database Schema Changes & Indexes

### Added SQL Migrations (`migrations/`)
- `2026_08_14_add_composite_performance_indexes.sql`:
  - Adds high-performance composite indexes on `attendance`, `timetables`, and `performance` tables.
  - Adds tracking table `schema_migrations` (`migration`, `applied_at`).

---

## 4. Upgrade Protocol

### Pre-Upgrade Requirements
1. Verify PHP version: **PHP 8.1 or higher** (`php -v`).
2. Verify MySQL/MariaDB version: **MySQL 8.0+** or **MariaDB 10.4+**.
3. Generate a complete pre-upgrade backup:
   ```bash
   php tools/create_backup.php
   ```
   Save the output `.slbackup` file in a secure external location.

### Upgrade Procedure
1. Extract the release package files over the existing installation (excluding `.env` and `config/license.key`).
2. Run the automated database migration runner:
   ```bash
   php tools/run_database_migrations.php
   ```
3. Verify output confirms:
   ```text
   Raw SQL migrations are already up to date.
   Modular PHP schema migrations are already up to date.
   ```
4. Clear browser caches or verify asset cache busting (`?v=20260902_v3`).

---

## 5. Rollback & Disaster Recovery

If unexpected anomalies arise after upgrade:
1. Revert webroot files to the previous version backup.
2. Restore database and storage state using the pre-upgrade `.slbackup` archive:
   ```bash
   php tools/test_backup_restore.php
   ```
3. Verify application health using:
   ```bash
   php tools/audit_production_readiness.php
   ```

---

## 6. Security & Environmental Baseline

- **External CDNs**: 0 external CDN dependencies (`cdnjs.cloudflare.com`, Google Fonts, etc.). All assets vendored locally.
- **Native Dialogs**: 0 browser `alert()`, `confirm()`, or `prompt()` calls. All user confirmations use `smartConfirm()` and `showToast()`.
- **Tenant Isolation**: Fail-closed scoping by `institution_id` across all database models.
- **Upload Hardening**: Script execution strictly blocked across `uploads/` and `storage/` in Apache `.htaccess`, Nginx, and IIS `web.config`.
