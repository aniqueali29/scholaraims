# ScholarAIMS — Project Directory & File Structure

This document outlines the organized repository structure, classification of directories/files, and component boundaries for ScholarAIMS.

---

## 1. Top-Level Directory Map

```text
scholaraims/
├── auth/                 # Authentication gateway, 2FA, OTP verification, password recovery
├── student_management/   # Main customer ERP application (controllers, views, assets)
├── registration-portal/  # Public multi-step applicant registration portal & printable views
├── includes/             # Core domain services, security helpers, app context, migrations
├── api/                  # Specialized AJAX API endpoints (streaming, search, status)
├── config/               # Protected configuration and local encrypted license store
├── connection/           # Database configuration and connection factory (db_config.php)
├── install/              # Fresh customer installation wizard & canonical schema (schema.sql)
├── license_server/       # Standalone central licensing controller (excluded from release)
├── tools/                # Internal modernization, security, audit, migration, & release CLI tools
├── tests/                # PHP unit, integration, security, and release tests
├── playwright/           # Browser E2E specs, fixtures, screenshots, results, and reports
├── Plan and Management of the Project/ # Internal project documentation and plans
├── storage/              # Protected storage for encrypted backups & registration documents
├── uploads/              # Runtime media uploads (institution logos, homework attachments)
├── dist/                 # Generated production distribution ZIP archives
├── cron/                 # Background maintenance workers (backups, overdue notices)
└── plugin/               # Official add-on packages storage
```

---

## 2. Directory Details & Purpose

### Core Runtime Components
- **`auth/`**:
  - Thin controllers (`login.php`, `logout.php`, `setup_2fa.php`, `verify_2fa.php`, `reset_pass.php`).
  - View layouts (`views/login_layout.php`, `views/setup_2fa_layout.php`).
  - CAPTCHA generation (`captcha_gen.php`).
- **`student_management/`**:
  - Single-Page Application (SPA) shell (`index.php`) and top router (`assets/js/app_router.js`).
  - 18 core domain controllers (Students, Admissions, Fees, Invoices, Attendance, Timetables, Subjects, Departments, Homework, Quizzes, Performance, Library, Staff, Profile, Backups, License Status, etc.).
  - Modular presentation view partials (`views/attendance/`, `views/students/`, `views/fees/`, `views/layout/`, etc.).
  - Vendored client assets (`assets/vendors/`: Bootstrap, Font Awesome 6, Tabler Icons, DataTables, QRCode, PDFMake, JSZip).
- **`registration-portal/`**:
  - Public-facing admission portal for external applicant intake.
  - Multi-step client wizard (`index.php`, `js/script.js`).
  - Printable fee challan (`print_challan.php`) and admit card (`print_admit_card.php`).
- **`includes/`**:
  - 14 Domain Services (`AuthService`, `StudentService`, `DepartmentService`, `FeeService`, `AttendanceService`, `TimetableService`, `QuizService`, `HomeworkService`, `LibraryService`, `StaffService`, `BackupService`, `DashboardService`, etc.).
  - Security and utility helpers (`SecurityHelper.php`, `AttachmentService.php`, `license_helper.php`, `session_config.php`, `security_headers.php`, `version.php`).
  - **Runtime Migration Subsystem** (`includes/migrations/` and `MigrationRunner.php`): The single canonical pipeline of programmatic, idempotent PHP migrations under `list/`, executed on demand and tracked in `schema_version`.
- **`plugin/`**:
  - **Installable Add-on Package Repository**: Storage for official distributable add-on ZIP archives (e.g., `OFFICIAL_Pro_SMS_Addon.zip`) ready for institutional deployment.
- **`student_management/addons/`**:
  - **Installed Runtime Add-ons**: Target directory for extracted, active add-on extensions managed by `ModuleService.php` (`installAddon()`, `removeAddon()`). Protected with `.htaccess` execution denial rules.
- **`api/`**:
  - **Unified Application API Suite**: Centralized shared API endpoints for authenticated file streaming (`view_avatar.php`, `view_attachment.php`, `view_homework_file.php`), live telemetry (`check_status.php`, `dashboard_live_updates.php`), search (`global_search.php`), and admission processing. Note: No fragmented `student_management/api/` exists; all modules consume root `../api/`.

### Protected Configuration & Storage
- **`config/`**:
  - Protected via `.htaccess` (`Deny from all`).
  - Encrypted local license cache (`license.key`).
- **`connection/`**:
  - Central MySQL connection loader (`db_config.php`) with environment-driven credentials.
- **`storage/`**:
  - `storage/backups/`: Encrypted `SA_ENC_V1` backup containers.
- **`uploads/`**:
  - Customer runtime upload directories (`homework/`, `institutions/`, `voucher_logos/`, `registration/`).
  - Hardened with `.htaccess` execution denial rules preventing script execution.

### Verification, Tooling & Testing
- **`tools/`**:
  - CLI test and audit runners (`audit_csp_nonces.php`, `audit_modernization.php`, `audit_performance.php`, `audit_production_readiness.php`, `audit_route_security.php`, `audit_ui_consistency.php`, `test_backup_restore.php`, `test_license_endpoint_resolution.php`, `verify_backup_integrity.php`).
  - Maintenance utilities (`build_release_package.php`, `download_vendor_assets.php`, `rotate_application_key.php`, `run_database_migrations.php`, `run_email_queue_worker.php`).
  - Shared browser-execution guard (`cli_only.php`).
- **`tests/`**:
  - PHP unit, integration, security, and release-package tests.
- **`playwright/`**:
  - Real-browser specs in `playwright/specs/` and reusable helpers in `playwright/helpers/`.
  - Suite configuration, runner, environment file, and PHP fixture setup scripts live directly in `playwright/`.
  - Generated screenshots, test results, and HTML reports stay in `playwright/screenshots/`, `playwright/test-results/`, and `playwright/report/` respectively.
  - Run Playwright commands from this directory. Do not create additional Playwright artifact folders elsewhere in the repository.

### Independent Licensing Controller
- **`license_server/`**:
  - Standalone central licensing controller application (`index.php`, `licenses.php`, `admins.php`, `api/verify-license.php`).
  - Completely independent from customer portal runtime; strictly excluded from customer distribution packages.

---

## 3. Root Files Map

| File | Type | Purpose |
| :--- | :--- | :--- |
| **`AGENTS.md`** | Instruction | Mandatory AI agent and developer operational guide. |
| **`README.md`** | Documentation | High-level project summary and quickstart guide. |
| **`issue.md`** | Tracker | Active actionable bug and enhancement tracker. |
| **`security.md`** | Reference | Threat model, cryptographic standards, and security audit log. |
| **`optimized.md`** | Architecture | Modular architecture mapping (18 sections, Steps 1–133). |
| **`RELEASE_CHECKLIST.md`** | Deployment | Customer release packaging checklist and verification drills. |
| **`index.php`** | Gateway | Root HTTP entry point redirecting to login/SPA shell. |
| **`license_failed.php`** | Forwarder | HTTP redirect forwarder to student management license screen. |
| **`.env.example`** | Template | Example environment configuration file. |
| **`.htaccess`** | Server Config | Apache routing, MIME headers, security headers, upload execution block. |
| **`nginx_security.conf.example`** | Server Config | Reference Nginx configuration for production hardening. |
| **`web.config`** | Server Config | IIS security and URL rewrite configuration. |
| **`robots.txt`** | Crawler Config | Disallow rules for search engines on sensitive portal paths. |

---

## 4. Component Classification Matrix

| Category | Directories / Files | Release Package Policy |
| :--- | :--- | :--- |
| **Production Runtime** | `auth/`, `student_management/`, `registration-portal/`, `includes/`, `api/`, `config/`, `connection/`, `install/`, `uploads/`, `storage/`, `cron/`, `plugin/`, `index.php`, `license_failed.php`, `.htaccess` | **INCLUDED** in customer ZIP |
| **Central Controller** | `license_server/` | **EXCLUDED** (hosted at `scholaraims.pro`) |
| **Internal Tooling** | `tools/` (except `cli_only.php`, `run_database_migrations.php`, and `run_email_queue_worker.php`) | **EXCLUDED** from customer ZIP |
| **Automated Tests** | `tests/`, `playwright/` | **EXCLUDED** from customer ZIP |
| **Internal Documentation** | `Plan and Management of the Project/`, `AGENTS.md` | **EXCLUDED** from customer ZIP |
| **Generated Artifacts** | `dist/`, `scratch/`, `.env`, `install/install.lock`, `config/license.key`, `config/backup_recovery.key`, runtime upload contents, backup archives | **EXCLUDED** from customer ZIP |
