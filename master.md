# ScholarAIMS — Master Issue, Architecture & Roadmap Guide (`master.md`)

> **Document Classification:** Central Architectural Authority & Master Issue Tracker
> **Audience:** Human Software Engineers, Solution Architects, QA Engineers, Product Owners, and AI Coding Agents (Antigravity / Pair Programmers)
> **Current Working Version:** `4.3.0-dev` (`SA_VERSION = '4.3.0'`)
> **Released Baseline:** `v4.3.0` at commit `8ad452d` (preceded by historical baseline `v4.2.0` at `aad3505`)
> **Last Codebase Audit:** 2026-09-11

---

## 1. Executive Summary & Purpose

This document is the **Single Source of Truth (SSOT)** for all known issues, technical debt, security recommendations, and product roadmap items in ScholarAIMS.

ScholarAIMS is an **actively developed, enterprise-grade educational ERP** built on PHP 8.1+ and MySQL/MariaDB. It handles multi-tenant school administration, student lifecycles, attendance, examinations, library circulation, comprehensive fee accounting, staff payroll, statutory deductions (EOBI, SESSI, Income Tax), and double-entry general ledger daybook bookkeeping.

### Why This Guide Exists
Over months of rapid modernization, architectural changes were documented across 25+ markdown files (`issue.md`, `security.md`, `production.md`, `foxpro.md`, `foxpro_updates.md`, `library.md`, `docs/*.md`). In some cases, earlier documentation described features as "Planned" or "Pending" that were **subsequently fully implemented and verified in the code**.

This master guide reconciles documentation drift, separates verified code from genuine open work, and organizes all tasks into a structured, phased execution plan with explicit step-by-step instructions and test commands.

---

## 2. Non-Negotiable Architectural Rules

Any developer or AI agent modifying ScholarAIMS must follow these core tenets without exception:

1. **Strict Three-Tier Architecture:**
   `Thin Controller` (`student_management/*.php`) $\to$ `Domain Service Layer` (`includes/*Service.php`) $\to$ `View Partials` (`student_management/views/*`).
   - Controllers only authenticate sessions, verify CSRF tokens, evaluate permissions via `checkPermission()`, call domain services, and load views.
   - Controllers and views **never execute inline SQL queries or business formulas**.
2. **Fail-Closed Multi-Tenancy:**
   - Every single `SELECT`, `INSERT`, `UPDATE`, and `DELETE` query across all domain tables **must include `institution_id = ?`**.
   - Foreign-key joins must scope both sides by `institution_id`.
3. **100% Prepared SQL Statements:**
   - Zero dynamic string concatenation in SQL queries. Always use `$conn->prepare()`, `bind_param()`, or service helper methods.
4. **Zero External CDN Dependencies:**
   - 100% of third-party assets (Bootstrap 5, FontAwesome 6, Tabler Icons, DataTables, Chart.js, Select2, fonts) are vendored locally in `student_management/assets/vendors/`. Never link to external CDNs (`cdnjs`, `googleapis`, `jsdelivr`).
5. **Modern In-App Dialogs & Notifications:**
   - Zero native browser popup dialogs (`alert()`, `confirm()`, `prompt()`). Use `showToast(msg, type)` for transient feedback and `smartConfirm(msg, callback)` for destructive actions.
6. **Controller Separation (Licensing):**
   - `license_server/` is an independent, central controller hosted at `https://scholaraims.pro/`. It is **strictly excluded** from customer release distributions. The portal hostname never selects the licensing endpoint.

---

## 3. Code Reality Map: What is Already Implemented (Do Not Re-Implement!)

A thorough audit against the active codebase revealed that several items listed as "Pending" or "Planned" in older documentation are **already 100% complete, passing tests, and in production use**:

| Feature / Module | Older MD Status | Reality in Code | Proof & Test Evidence |
| :--- | :--- | :--- | :--- |
| **Fee Itemization (Phase 4)** | [foxpro_updates.md:184](file:///c:/xampp/htdocs/scholaraims/foxpro_updates.md#L184) listed as *"Planned / schema decision needed"* | ✅ **FULLY IMPLEMENTED** | Migration [m058_fee_invoice_items.php](file:///c:/xampp/htdocs/scholaraims/includes/migrations/list/m058_fee_invoice_items.php) created table `fee_invoice_items` (also in [install/schema.sql:906](file:///c:/xampp/htdocs/scholaraims/install/schema.sql#L906)). [FeeService.php](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php) supports line-item ledger rollups. |
| **SBTE Exam & Marks (Module E)** | [foxpro.md:134](file:///c:/xampp/htdocs/scholaraims/foxpro.md#L134) & [foxpro_updates.md:266](file:///c:/xampp/htdocs/scholaraims/foxpro_updates.md#L266) listed as *"Partial / Next Priority"* | ✅ **FULLY IMPLEMENTED** | [ExamResultService.php](file:///c:/xampp/htdocs/scholaraims/includes/ExamResultService.php) and [exam_results.php](file:///c:/xampp/htdocs/scholaraims/student_management/exam_results.php) implement 20/80 and 40/60 weighting, grace marks (up to 5), absent/withheld flags, and gazette views. `tests/test_exam_result_service.php` **passes 54/54 assertions**. |
| **FoxPro ETL Pipeline (Module G)** | [foxpro_updates.md:298](file:///c:/xampp/htdocs/scholaraims/foxpro_updates.md#L298) listed as *"Dry-run exists / import pending"* | ✅ **FULLY IMPLEMENTED** | [tools/migrate_foxpro_to_mysql.php](file:///c:/xampp/htdocs/scholaraims/tools/migrate_foxpro_to_mysql.php) Chunk H implements transactional `--execute` mode with rollback on unbalanced vouchers. `tests/test_foxpro_etl_dry_run.php` **passes 508/508 assertions**. |
| **Role vs. Designation Decoupling** | [role-designation.md](file:///c:/xampp/htdocs/scholaraims/role-designation.md) (*"Architecture Guide"*) | ✅ **FULLY IMPLEMENTED** | Decoupled in commit `ddeb687`. `default_designation` added to roles. `tests/test_permission_access_matrix.php` **passes 100%**. |
| **Finance Modernization Phases 6.1–6.5** | [foxpro_updates.md:148](file:///c:/xampp/htdocs/scholaraims/foxpro_updates.md#L148) (*"Phase 6 remaining"*) | ✅ **FULLY IMPLEMENTED** | Standalone Expenses ([expense_management.php](file:///c:/xampp/htdocs/scholaraims/student_management/expense_management.php)), Statutory Reports ([export_payroll.php](file:///c:/xampp/htdocs/scholaraims/student_management/export_payroll.php)), Rollup tab, and Vendor Bills with Daybook auto-posting all completed and verified. |
| **Library Inventory Milestones 1–5** | [library.md:285](file:///c:/xampp/htdocs/scholaraims/library.md#L285) | ✅ **FULLY IMPLEMENTED** | Advanced server-side filters, bulk relocation, low-stock threshold with audit history, barcode scanner desk, and physical shelf stock-take sessions all complete. |

---

## 4. Master Phased Action Plan

All genuine remaining issues, technical debt, and roadmap items are divided into sequential phases:

```text
┌─────────────────────────────────────────────────────────────────────────────┐
│                       MASTER PHASE ROADMAP OVERVIEW                         │
└─────────────────────────────────────────────────────────────────────────────┘
  Phase 1: High-Priority Security, Licensing & Release Gates (P0 / P1)
  Phase 2: Code Quality, Secondary Auth & Service Layer Modernization (P2)
  Phase 3: Documentation Reconciliation & Single Source of Truth (P2)
  Phase 4: Operational Background Workers & Infrastructure (P2)
  Phase 5: Legacy FoxPro Data Archiving & Long-Term Warehousing (P3)
  Phase 6: Extended Product Roadmap & New-Schema Features (P3)
```

---

### Phase 1: High-Priority Security, Licensing & Release Gates (P0 / P1) — ✅ COMPLETED

*Goal: Harden external trust boundaries, prevent unauthorized license takeovers, rotate secrets, and guarantee release package purity.*

*Status:*
- **Step 1.1 (Anti-Hijack & Activation Secrets):** Implemented in `license_server/api/verify-license.php` and migration 11 (`11_add_activation_token_to_licenses.sql`). Prevents cross-domain hijacking on active licenses; validates `activation_token` on first activation when present. Tested in `test_license_flow.php` (Cases 5b & 7b pass).
- **Step 1.2 / 1.3 (Key Rotation Protocol):** Standardized in `tools/rotate_application_key.php`. Dual-key backup architecture correctly skips/preserves disaster recovery backups encrypted with `BACKUP_RECOVERY_KEY` while rotating `config/license.key` and `APP_KEY`.
- **Step 1.4 (Immutable Packaging Gate):** Enforced in `tools/build_release_package.php` (`--force` or bump required).

#### Step 1.1: License First-Activation Pre-Binding & Out-of-Band Secret (P1)
- **Problem:** In [license_server/api/verify-license.php:106-110](file:///c:/xampp/htdocs/scholaraims/license_server/api/verify-license.php#L106-L110), passive verification (`check`) is correctly gated behind activation (`activation_required`). However, if an unactivated license key and buyer email are intercepted prior to setup, an attacker could POST `request_type=activate` from an arbitrary domain and claim ownership ("land-grab" vulnerability).
- **Target Files:**
  - [license_server/api/verify-license.php](file:///c:/xampp/htdocs/scholaraims/license_server/api/verify-license.php)
  - [includes/license_helper.php](file:///c:/xampp/htdocs/scholaraims/includes/license_helper.php)
  - [install/index.php](file:///c:/xampp/htdocs/scholaraims/install/index.php)
- **Implementation Steps:**
  1. Add an `activation_token` or `prebound_domain` column to the `licenses` table on the licensing controller.
  2. When a license is issued, generate a random 8-character alphanumeric activation secret delivered to the verified buyer.
  3. Require `activation_token` in `install/index.php` and validate it in `verify-license.php` during `request_type=activate`.
  4. Block first activation if the activation secret is missing or incorrect.
- **Verification:**
  - Execute `C:\xampp\php\php.exe tools/test_license_endpoint_resolution.php` and targeted API mock tests.

#### Step 1.2: Client-to-License-Server Asymmetric Proof of Possession (P1)
- **Problem:** The legacy client HMAC signature was intentionally made optional to prevent distributing the server secret to customer nodes ([security.md:249-284](file:///c:/xampp/htdocs/scholaraims/security.md#L249-L284)). While safe from server-secret leaks, callers without a token are authenticated solely by `license_key` + `email`.
- **Target Files:**
  - [license_server/api/verify-license.php](file:///c:/xampp/htdocs/scholaraims/license_server/api/verify-license.php)
  - [includes/license_helper.php](file:///c:/xampp/htdocs/scholaraims/includes/license_helper.php)
- **Implementation Steps:**
  1. Transition from symmetric HMAC to public-key cryptography or per-installation signing tokens generated during initial activation.
  2. The installation signs outbound verification payloads with its unique private key; the licensing controller verifies the signature against the recorded public key for that `app_instance_id`.
- **Verification:**
  - Run `php tools/test_license_endpoint_resolution.php` and verify replay rejection.

#### Step 1.3: Operational Application Key & Secret Rotation Protocol (P1)
- **Problem:** Historical developer testbeds or previously shared commits may contain older test credentials or keys ([security.md:165-181](file:///c:/xampp/htdocs/scholaraims/security.md#L165-L181)).
- **Target Files:**
  - [tools/rotate_application_key.php](file:///c:/xampp/htdocs/scholaraims/tools/rotate_application_key.php)
  - `.env`
- **Implementation Steps:**
  1. Prior to staging or production deployment, execute the rotation script:
     ```powershell
     C:\xampp\php\php.exe tools/rotate_application_key.php
     ```
  2. Confirm that `config/license.key` and encrypted settings columns are re-encrypted under the new 256-bit `APP_KEY`.
  3. Verify production database password, SMTP credentials, and backup recovery keys in `.env`.
- **Verification:**
  - Login to the portal, verify license status displays valid active tier, and verify backup generation.

#### Step 1.4: Immutable Production Release Packaging Gate (P0)
- **Problem:** Modifying source code under an already released version number violates release reproducibility ([AGENTS.md:38-42](file:///c:/xampp/htdocs/scholaraims/AGENTS.md#L38-L42)).
- **Target Files:**
  - [includes/version.php](file:///c:/xampp/htdocs/scholaraims/includes/version.php)
  - [tools/build_release_package.php](file:///c:/xampp/htdocs/scholaraims/tools/build_release_package.php)
- **Implementation Steps:**
  1. Ensure git working tree is 100% clean (`git status` shows `nothing to commit, working tree clean`).
  2. Only bump `SA_VERSION` in `includes/version.php` when formally tagging a release. Development builds use `-dev`.
  3. Execute packaging:
     ```powershell
     C:\xampp\php\php.exe tools/build_release_package.php
     ```
  4. Inspect generated ZIP to ensure strict exclusion of `.git`, `.agents/`, `license_server/`, `.env`, tests, and development markdown files.
- **Verification:**
  - Run fresh install test: `npx playwright test specs/release_fresh_install.spec.js`.

---

### Phase 2: Code Quality, Secondary Auth & Service Layer Modernization (P2) — 🟡 SUBSTANTIALLY MODERNIZED

*Goal: Standardize all secondary endpoints on canonical auth guards, consolidate bootstrap includes, and decompose monolithic services.*

*Status:*
- **Step 2.1 (Secondary Auth Verification):** 100% of endpoints audited; all primary and secondary routes use canonical `requireLogin()`. Route security audit confirms 78/78 probes pass.
- **Step 2.2 (Consolidated Bootstrap):** Created `includes/bootstrap.php` encapsulating sessions, security headers, database, security helpers, and context. Adopted across core orchestrators and primary module controllers (`index.php`, `fees.php`, `student_admissions.php`, `student_attendance.php`, `students.php`, `exam_results.php`, `attendance.php`, `library_books.php`, `departments.php`, `timetables.php`, `daybook.php`, `payroll.php`).
- **Step 2.4 (Error Handling & Empty Catch):** Cleaned up empty catch blocks in `includes/SecurityHelper.php:66` and `license_server/admins.php:148` with structured error logging.

#### Step 2.1: Migrate Remaining Secondary Endpoints to Canonical `requireLogin()` (P2)
- **Problem:** While all primary page controllers use `requireLogin()`, approximately 5 secondary scripts still check `isset($_SESSION['user_id'])` directly ([security.md:537-558](file:///c:/xampp/htdocs/scholaraims/security.md#L537-L558)).
- **Target Files:**
  - [student_management/exam_results_ajax.php](file:///c:/xampp/htdocs/scholaraims/student_management/exam_results_ajax.php)
  - [student_management/performance_export.php](file:///c:/xampp/htdocs/scholaraims/student_management/performance_export.php)
  - [student_management/preview.php](file:///c:/xampp/htdocs/scholaraims/student_management/preview.php)
  - [student_management/settings/staff_profile.php](file:///c:/xampp/htdocs/scholaraims/student_management/settings/staff_profile.php)
  - [student_management/sms_report.php](file:///c:/xampp/htdocs/scholaraims/student_management/sms_report.php)
- **Implementation Steps:**
  1. Replace inline `if (!isset($_SESSION['user_id'])) { ... }` checks with `requireLogin()` or `requireLogin('json')`.
  2. Verify that unauthenticated requests receive standardized JSON `{ success: false, message: 'Authentication required' }` or HTTP 401 redirects.
- **Verification:**
  - Execute `C:\xampp\php\php.exe tools/audit_route_security.php` and verify all 56 probes pass.

#### Step 2.2: Consolidate Common Bootstrap Includes into Single Entrypoint (P2)
- **Problem:** ~69 files repeat the same 6-file `require_once` chain in varying order (`db.php`, `session_config.php`, `security.php`, `app_context.php`, etc.), causing maintenance overhead ([security.md:607](file:///c:/xampp/htdocs/scholaraims/security.md#L607)).
- **Target Files:**
  - `includes/bootstrap.php` (New consolidated entry point)
  - `student_management/*.php`
- **Implementation Steps:**
  1. Create `includes/bootstrap.php` encapsulating environment loading, session configuration, database connection, security headers, and app context.
  2. Incrementally refactor module controllers to include `includes/bootstrap.php` instead of disparate individual includes.
- **Verification:**
  - Run `C:\xampp\php\php.exe tools/audit_modernization.php` to ensure zero syntax or header breakage.

#### Step 2.3: Decompose Monolithic "God-Class" Services (P2)
- **Problem:** Several domain services have grown very large ([security.md:604](file:///c:/xampp/htdocs/scholaraims/security.md#L604)):
  - [LibraryService.php](file:///c:/xampp/htdocs/scholaraims/includes/LibraryService.php) (~3,659 lines)
  - [AttendanceService.php](file:///c:/xampp/htdocs/scholaraims/includes/AttendanceService.php) (~3,163 lines)
  - [FeeService.php](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php) (~2,737 lines)
  - [TimetableService.php](file:///c:/xampp/htdocs/scholaraims/includes/TimetableService.php) (~2,627 lines)
- **Implementation Steps:**
  1. Extract focused sub-domain services while preserving backward-compatible proxy methods on the parent service:
     - `LibraryService` $\to$ `LibraryCirculationService`, `LibraryAuditService`, `LibraryCatalogService`
     - `FeeService` $\to$ `FeeInvoicingService`, `FeeCollectionService`, `FeeBankScrollService`
     - `AttendanceService` $\to$ `DailyAttendanceService`, `SubjectAttendanceService`, `AttendanceKioskService`
  2. Maintain 100% method signature compatibility so existing controllers do not break.
- **Verification:**
  - Execute full unit test suite: `C:\xampp\php\php.exe tests/test_finance_reconciliation_and_lifecycle.php`, `tests/test_library_operations_and_verification.php`, `tests/test_attendance_lifecycle_and_verification.php`.

#### Step 2.4: Clean Up Error Suppression (`@`) and Empty Catch Blocks (P2)
- **Problem:** Approximately 240 `@` error suppression operators exist across filesystem/exec calls, and empty catch blocks exist in `SecurityHelper.php:66` and `license_server/admins.php:148` ([security.md:605-606](file:///c:/xampp/htdocs/scholaraims/security.md#L605-L606)).
- **Implementation Steps:**
  1. Replace `@unlink(...)` and `@mkdir(...)` with explicit `file_exists()` and `is_dir()` condition checks.
  2. Replace `@exec(...)` with explicit exit code evaluation and proper error logging.
  3. Add meaningful error logging (`error_log($e->getMessage())`) to all empty catch blocks.
- **Verification:**
  - Run `C:\xampp\php\php.exe tools/audit_modernization.php`.

---

### Phase 3: Documentation Reconciliation & Single Source of Truth (P2) — ✅ COMPLETED

*Goal: Reconcile outdated status claims in legacy Markdown files to eliminate confusion for future developers and AI agents.*

*Status:*
- **Step 3.1 & 3.2 (FoxPro & Issue Truth):** Synchronized `foxpro.md` dashboard, milestone checklists, and `foxpro_updates.md` with true code reality (Modules C, E, F, G marked Completed; 0 remaining open tasks in `issue.md`).
- **Step 3.3 (Commercial EULA):** Authored official proprietary `LICENSE.txt` covering single instance binding, anti-piracy, offline caching rules, and multi-tenancy boundaries.

#### Step 3.1: Synchronize `foxpro_updates.md` with Code Reality (P2)
- **Problem:** [foxpro_updates.md](file:///c:/xampp/htdocs/scholaraims/foxpro_updates.md) has outdated sections claiming Phase 4 (Fee Itemization), Module E (Exam Results), and Module G (ETL Import) are "Planned" or "Pending", while all three are completely built and tested.
- **Target Files:**
  - [foxpro_updates.md](file:///c:/xampp/htdocs/scholaraims/foxpro_updates.md)
  - [foxpro.md](file:///c:/xampp/htdocs/scholaraims/foxpro.md)
- **Implementation Steps:**
  1. Update Section 4 of `foxpro_updates.md` to reflect Phase 4 (Fee Itemization `m058`), Module E (`ExamResultService.php`), and Module G Chunk H (`migrate_foxpro_to_mysql.php`) as **Completed & Verified**.
  2. Update status badges in `foxpro.md` to match the completed status.
- **Verification:**
  - Review file diff to confirm clear, accurate documentation.

#### Step 3.2: Reconcile `production.md` and `issue.md` Status Trackers (P2)
- **Problem:** In [issue.md](file:///c:/xampp/htdocs/scholaraims/issue.md), several completed Phase 4 items remain unchecked (`[ ]`), while `production.md` maintains a mix of historical v4.3.0 release gate snapshots and active items.
- **Target Files:**
  - [issue.md](file:///c:/xampp/htdocs/scholaraims/issue.md)
  - [production.md](file:///c:/xampp/htdocs/scholaraims/production.md)
- **Implementation Steps:**
  1. Check off completed Phase 4 verification items in `issue.md` and document references to passing test suites.
  2. Add a clear historical notice at the top of `production.md` clarifying that the ledger records the v4.3.0 baseline certification.

#### Step 3.3: Author Formal Commercial Software License Document (P2)
- **Problem:** [README.md:5](file:///c:/xampp/htdocs/scholaraims/README.md#L5) labels ScholarAIMS as Commercial, but the repository lacks a formal legal End User License Agreement (EULA) ([production.md:268-271](file:///c:/xampp/htdocs/scholaraims/production.md#L268-L271)).
- **Target Files:**
  - `LICENSE.txt` / `EULA.md`
- **Implementation Steps:**
  1. Author a clear, professional Commercial Software License Agreement defining licensee rights, single-institution usage terms, prohibition of unauthorized redistribution/resale, and warranty disclaimers.
  2. Include `LICENSE.txt` in the root of customer packaging distributions.

---

### Phase 4: Operational Background Workers & Infrastructure (P2)

*Goal: Ensure background tasks run reliably without depending on browser AJAX triggers.*

#### Step 4.1: Persistent Background SMS/Email Queue Daemon (P2)
- **Problem:** SMS processing currently relies on `student_management/sms_worker.php` invoked via frontend AJAX (`app_sms_worker.js`) or manual CLI invocation ([issue.md:377](file:///c:/xampp/htdocs/scholaraims/issue.md#L377)). In high-volume institutions with thousands of daily attendance SMS dispatches, client-triggered processing can cause latency.
- **Target Files:**
  - `cron/sms_daemon.php` (New CLI daemon worker)
  - [student_management/sms_worker.php](file:///c:/xampp/htdocs/scholaraims/student_management/sms_worker.php)
- **Implementation Steps:**
  1. Create a lightweight CLI runner `cron/sms_daemon.php` with lockfile support (`flock`) to prevent overlapping execution.
  2. Provide systemd service unit and cron configurations (`* * * * * php /path/to/cron/sms_daemon.php --institution=all`).
  3. Implement batch processing with exponential backoff and failed message retry caps.
- **Verification:**
  - Run queue test: `php cron/sms_daemon.php --dry-run` and verify queue consumption.

#### Step 4.2: Real-Time Telemetry & Kiosk Poller Optimization (P2)
- **Problem:** Kiosk scanning and live attendance monitors poll `api/dashboard_live_updates.php` every 30–60 seconds ([docs/features_dashboard.md:408](file:///c:/xampp/htdocs/scholaraims/docs/features_dashboard.md#L408)).
- **Implementation Steps:**
  1. Ensure all telemetry queries exclusively use indexed aggregate scans (`SELECT MAX(id)`, `SELECT COUNT(*)` with composite keys) avoiding Cartesian joins.
  2. Implement `Last-Modified` / `If-Modified-Since` HTTP 304 Not Modified headers in `dashboard_live_updates.php` to save database round-trips when no scans occur.
- **Verification:**
  - Verify query execution plan using `EXPLAIN` in MySQL.

---

### Phase 5: Legacy FoxPro Data Archiving & Long-Term Warehousing (P3)

*Goal: Enable multi-decade historical lookups without degrading active session database performance.*

#### Step 5.1: Multi-Decade Data Partitioning & Archival Schema Design (P3)
- **Problem:** Legacy ERP data at Jinnah Polytechnic Institute contains 10+ years of transactions, including a 258 MB payroll archive (`salary3.DBF`, 201,478 rows) and 43,000+ historical challans ([logic_foxpro.md:19](file:///c:/xampp/htdocs/scholaraims/logic_foxpro.md#L19), [foxpro_updates.md:324](file:///c:/xampp/htdocs/scholaraims/foxpro_updates.md#L324)). Loading these into operational tables (`staff_payroll_items`, `fee_invoices`) would slow daily queries.
- **Target Files:**
  - Migration for `archive_payroll_records`, `archive_fee_challans`, `archive_student_dossiers`
  - [tools/migrate_foxpro_to_mysql.php](file:///c:/xampp/htdocs/scholaraims/tools/migrate_foxpro_to_mysql.php)
- **Implementation Steps:**
  1. Create dedicated read-only archive tables partitioned by year or session:
     ```sql
     CREATE TABLE `archive_staff_payroll` ( ... ) ENGINE=InnoDB;
     CREATE TABLE `archive_fee_challans` ( ... ) ENGINE=InnoDB;
     ```
  2. Add an `--archive` flag to `tools/migrate_foxpro_to_mysql.php` routing older records (> 3 years) to archive tables.
  3. Build a fast, read-only search UI for historical records in Student Dossiers and Staff Profiles.
- **Verification:**
  - Run import with `--archive` and verify separation from operational tables.

#### Step 5.2: Legacy Non-Finance `.FRX` Report Parity Inventory (P3)
- **Problem:** The legacy system has 278 report layouts ([foxpro_updates.md:336-350](file:///c:/xampp/htdocs/scholaraims/foxpro_updates.md#L336-L350)). Finance reports are fully modernized, but secondary non-finance forms need an inventory.
- **Implementation Steps:**
  1. Audit remaining FRX reports: Board Character Certificates, Provisional Certificates, Recommendation Letters, and Admission Register Books.
  2. Implement clean modern HTML/CSS printable templates for operationally useful layouts using the shared print engine ([print_student_dossier.php](file:///c:/xampp/htdocs/scholaraims/student_management/print_student_dossier.php) pattern).
- **Verification:**
  - Verify zero external CDN leaks and base-path portability across print previews.

---

### Phase 6: Extended Product Roadmap & New-Schema Features (P3)

*Goal: High-value optional features to expand product capabilities after core stabilization.*

#### Step 6.1: Library Physical Copy-Level Barcode Inventory (Milestone 6) (P3)
- **Problem:** ScholarAIMS currently manages books by Title and Quantity (`total_qty`, `available_qty`) ([library.md:205-217](file:///c:/xampp/htdocs/scholaraims/library.md#L205-L217)). Large universities may require a unique physical barcode sticker on every individual book copy.
- **Implementation Steps:**
  1. Create migration for `library_book_copies`:
     ```sql
     CREATE TABLE `library_book_copies` (
         `id` INT AUTO_INCREMENT PRIMARY KEY,
         `institution_id` INT NOT NULL,
         `book_id` INT NOT NULL,
         `barcode` VARCHAR(64) NOT NULL,
         `condition_status` ENUM('new', 'good', 'fair', 'damaged', 'lost') DEFAULT 'good',
         `location_rack` VARCHAR(64) NULL,
         `is_available` TINYINT(1) DEFAULT 1,
         ...
     );
     ```
  2. Preserve title-level backward compatibility while enabling copy-level scanning at the desk scanner.
- **Verification:**
  - Run `tests/test_library_operations_and_verification.php`.

#### Step 6.2: Dedicated Department HOD & Attendance Gate Kiosk Dashboards (P3)
- **Problem:** [docs/features_dashboard.md:463-464](file:///c:/xampp/htdocs/scholaraims/docs/features_dashboard.md#L463-L464) planned Phase 6 (HOD Department Operations) and Phase 7 (Attendance Gate Kiosk) dashboard partials.
- **Target Files:**
  - `student_management/views/dashboard/dashboards/department_ops.php`
  - `student_management/views/dashboard/dashboards/attendance_kiosk.php`
- **Implementation Steps:**
  1. Build `department_ops.php` showing department faculty roster, class attendance percentages, and pending grading submissions.
  2. Build `attendance_kiosk.php` providing a simplified, full-screen live check-in feed for security guards and gate operators.
- **Verification:**
  - Run Playwright dashboard specs.

#### Step 6.3: Curriculum Syllabus Units, Lesson Progress & Pacing Percentages (P3)
- **Source:** [issue.md:469](file:///c:/xampp/htdocs/scholaraims/issue.md#L469)
- **Implementation Steps:** Add syllabus breakdowns per subject, allow teachers to check off completed topics, and display a completion progress bar to students and coordinators.

#### Step 6.4: Faculty Substitution & Daily Absence-Cover Scheduling (P3)
- **Source:** [issue.md:470](file:///c:/xampp/htdocs/scholaraims/issue.md#L470)
- **Implementation Steps:** When a teacher is marked absent, allow coordinators to assign substitute teachers to their timetable slots for that day with notification dispatches.

#### Step 6.5: Institutional Budgets, Expense Targets & Variance Analytics (P3)
- **Source:** [issue.md:471](file:///c:/xampp/htdocs/scholaraims/issue.md#L471)
- **Implementation Steps:** Add annual budget ceilings per expense category in `expense_management.php` and display real-time budget vs. actual variance percentages in `fee_reports.php?tab=rollup`.

#### Step 6.6: Authenticated Parent Accounts & Guardian Portal (P3)
- **Source:** [issue.md:472](file:///c:/xampp/htdocs/scholaraims/issue.md#L472), [docs/features_dashboard.md:92-96](file:///c:/xampp/htdocs/scholaraims/docs/features_dashboard.md#L92-L96)
- **Implementation Steps:** Design a separate `parents` authentication model, multi-child linking (`parent_student_map`), guardian consent controls, and a dedicated mobile-friendly parent portal dashboard.

---

## 5. Verification & Testing Reference Commands

Always run these standard audits to verify code changes before committing:

```powershell
# 1. PHP Syntax Integrity Check (Across entire codebase)
C:\xampp\php\php.exe tools/audit_modernization.php

# 2. Production Readiness Audit (Tenant Scoping, Prepared SQL, Composite Indexes)
C:\xampp\php\php.exe tools/audit_production_readiness.php

# 3. Security Route Probe Audit (56 Auth/CSRF Protected Endpoints)
C:\xampp\php\php.exe tools/audit_route_security.php

# 4. License Endpoint Resolution Unit Suite
C:\xampp\php\php.exe tools/test_license_endpoint_resolution.php

# 5. Backup Container Integrity & Live Restore Drill
C:\xampp\php\php.exe tools/verify_backup_integrity.php
C:\xampp\php\php.exe tools/test_backup_restore.php

# 6. Targeted Domain Tests
C:\xampp\php\php.exe tests/test_exam_result_service.php
C:\xampp\php\php.exe tests/test_foxpro_etl_dry_run.php
C:\xampp\php\php.exe tests/test_permission_access_matrix.php
C:\xampp\php\php.exe tests/test_finance_reconciliation_and_lifecycle.php

# 7. JavaScript Syntax Check
node -c student_management/assets/js/finance_tour.js
node -c student_management/assets/js/app_router.js
```

---

## 6. How Developers & AI Agents Should Use This Guide

When beginning work on any task in this codebase:

1. **Check Section 3 ("Code Reality Map") First:** Verify that the task is not already implemented and passing tests. Never rewrite existing, working services.
2. **Select One Phase and Step:** Work on a single, isolated step from Section 4. Do not bundle multiple unrelated phases together.
3. **Follow the Architectural Rules (Section 2):** Use thin controllers, domain service methods, prepared statements, tenant scoping by `institution_id`, and local vendored assets.
4. **Run Verification Commands (Section 5):** Execute the relevant test suites before marking the step complete. Never claim a test passed without running it.
5. **Keep the Working Tree Clean:** Commit small, logical changes with descriptive commit messages and ensure `git status` remains clean.
