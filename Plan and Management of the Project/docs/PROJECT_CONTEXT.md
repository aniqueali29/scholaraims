# ScholarAIMS — Project Context & System Architecture

## 1. Product Status & Baseline

ScholarAIMS is an **actively developed PHP/MySQL web application** with a verified stable release baseline (**`v4.3.0`** at commit `8ad452d`, building on historical baseline `v4.2.0` at `aad3505`).

- **Current State**: The core domain modules (Students, Admissions, Fees, Invoices, Attendance, Timetables, Subjects, Departments, Homework, Quizzes, Performance, Library, Staff, Institution Profile, Backups, Registration Portal, and Licensing) have undergone modernization, security hardening, browser E2E validation, and fresh-customer installation verification. The current development tree contains 61 Playwright spec files; historical release notes preserve the exact v4.3.0 release-gate counts.
- **Ongoing Development**: This verified baseline serves as the reliable foundation for ongoing feature development, integrations, and UI/UX improvements.
- **Release Versioning Hygiene**:
  - **Released Baseline**: `v4.3.0` at commit `8ad452d` (preceded by historical baseline `v4.2.0` at commit `aad3505`).
  - **Current Release Candidate**: `v4.4.0-rc4` (`SA_VERSION = '4.4.0-rc4'`) in `includes/version.php`. The released baseline remains `v4.3.0`. Uncommitted working-tree changes must not be described as part of HEAD or as a "clean" repository when untracked/modified files exist.
  - **Packaging Rule**: Once a version has been released, changed source code must never be packaged under that same released version number. `tools/build_release_package.php` outputs development archives as `scholaraims-v{version}.zip` (e.g. `scholaraims-v4.3.0-dev.zip`) and refuses to overwrite existing production archives without explicit flags.

---

## 2. System Architecture

ScholarAIMS follows a strict, modular **Three-Tier Architecture**:

```text
HTTP Request / SPA Router
        ↓
Thin Controller Layer (student_management/*.php, auth/*.php, registration-portal/*.php)
        ↓
Domain Service Layer (includes/*Service.php)
        ↓
View Partials & UI Components (student_management/views/*, auth/views/*)
```

### Core Architecture Components

1. **Thin Controllers**: Entry points that authenticate sessions, verify CSRF tokens, evaluate module permissions via `checkPermission()`, delegate business logic to the domain services, and load views.
2. **Domain Service Layer**: Encapsulates all SQL execution, tenant boundary scoping, validation, and data transformations:
   - `AuthService.php`: Login, 2FA, session lifecycle, password policies.
   - `StudentService.php`: Student directory, enrollment, profile management.
   - `DepartmentService.php`: Academic departments and programs.
   - `FeeService.php`: Fee plans, invoices, transactions, challan generation.
   - `AttendanceService.php`: Subject/daily attendance records and QR validation.
   - `TimetableService.php`: Class scheduling, room allocations.
   - `QuizService.php` & `HomeworkService.php`: Academic assessment workflows.
   - `LibraryService.php`: Book inventory, borrowing, analytics.
   - `StaffService.php` & `RoleService.php`: Staff accounts and custom RBAC permissions.
   - `RegistrationPortalService.php`: Public admissions application processing.
   - `BackupService.php`: Automated encrypted system backups and restore drills.
   - `DashboardService.php`: Aggregated institution analytics and KPI metrics.
3. **SPA Application Shell**:
   - The shell (`student_management/index.php`) loads module views dynamically via `assets/js/app_router.js`.
   - Supports seamless client-side navigation (`window.loadModule()`), top-loading progress indicator, browser history pushState, and dynamic module reinitialization without full page reloads.
4. **Multi-Tenant Model**:
   - Every database query strictly filters by `institution_id` to enforce complete institutional boundary isolation.
   - `super_admin` is the highest customer-portal role and remains strictly scoped to one `institution_id`; it has no cross-tenant or licensing-controller authority.
5. **Database Schema & Migrations**:
   - Canonical fresh-install schema: `install/schema.sql`.
   - Upgrade migration pipeline: `includes/migrations/list/m*.php` managed via `tools/run_database_migrations.php`.
   - All migrations are deterministic and idempotent.

### Institution-Owned Roles and Staff Organization

- Authority roles are institution-owned records. Starter roles are provisioned once during installation, remain fully editable, and are never recreated after deletion.
- Runtime access is resolved from the institution role's permission set or an explicit user override; role names such as `admin` and `accountant` are not the canonical permission source.
- A role with assigned staff cannot be deleted. Staff must first be transferred, and at least one role must retain Roles & Permissions Management access to prevent administrative lockout.
- Staff always belong to a primary organizational department. Academic program assignment is optional, allowing non-teaching staff to belong directly to departments such as Finance, Admissions, or Examinations while teaching staff may additionally be assigned to DAE programs.
- Organizational departments are role-backed: an institution role explicitly marked as a **Department Head role** creates the corresponding staff department. Roles continue to govern access, while the linked department record governs staff placement. The system does not invent preset organizational departments, and the head flag or role cannot be removed while staff remain assigned to its department.

*For complete modularization details and service layer mappings, refer to [optimized.md](file:///c:/xampp/htdocs/scholaraims/optimized.md).*

---

## 3. Security Baseline

ScholarAIMS implements comprehensive enterprise-grade application security:

- **100% Local Vendored Assets**: Zero external CDN runtime dependencies (`cdnjs`, `jsdelivr`, `googleapis`). All CSS/JS/fonts are hosted locally.
- **Modern Dialog & Notification System**: Native browser dialogs (`alert()`, `confirm()`, `prompt()`) are eliminated in favor of `showToast()` and in-page modal dialogs (`smartConfirm()`).
- **Session & Cookie Hardening**: Enforces `HttpOnly`, `SameSite=Lax`, strict session regeneration, and structured session timeouts (`includes/session_config.php`).
- **Strict Content Security Policy (CSP)**: Nonced scripts and restricted script/style sources (`includes/security_headers.php`).
- **Centralized Upload Validation**: Validates file MIME types, extensions, and magic bytes via `includes/SecurityHelper.php`.
- **Upload Execution Protection**: PHP script execution is blocked inside `uploads/`, `storage/`, and add-on directories via Apache `.htaccess` and Nginx configurations.
- **Cryptographic Backups**: Backups utilize the `SA_ENC_V1` format with AES-256-CBC payload encryption and HMAC-SHA256 integrity verification. Current backup archives contain the SQL dump, consolidated `uploads/` tree, and local license cache metadata needed for disaster recovery.
- **Fail-Closed Permissions**: `checkPermission()` and `isModuleEnabled()` fail closed if session or institution contexts are missing.

*For detailed security controls, threat models, and audit records, refer to [security.md](file:///c:/xampp/htdocs/scholaraims/security.md).*

---

## 4. Licensing Architecture

ScholarAIMS maintains strict architectural separation between the customer portal and the licensing controller:

```text
Customer Node A ──┐
Customer Node B ──┼──> Central Licensing Controller (https://scholaraims.pro/api/verify-license.php)
Customer Node C ──┘
```

1. **Independent Controller**: The `license_server/` application is an independent controller hosted centrally at `https://scholaraims.pro/`. It is **never** included in customer release packages.
2. **Separate Account Hierarchies**: A customer installation creates one portal `super_admin` for its institution. The central licensing controller separately uses `owner`, `admin`, and `support`; those accounts are not portal users and never inherit portal permissions.
3. **Deterministic Endpoint Resolution**:
   - **Explicit Override** (development/testbeds only): `LICENSE_VERIFY_URL` or `LICENSE_SERVER_URL` in `.env`.
   - **Production Default**: `https://scholaraims.pro/api/verify-license.php`.
   - **No Hostname Detection**: The portal hostname (`localhost`, `127.0.0.1`, LAN IP, domain) **never** triggers a local controller fallback.
4. **Single Authority & Outages**:
   - Only one authoritative licensing endpoint is contacted per installation.
   - If the remote licensing authority is temporarily unreachable, the portal relies on local encrypted cache (`config/license.key`, AES-256-CBC + HMAC-SHA256) and grace periods; it never attempts alternate or fallback endpoints.

---

## 5. Verification & Testing Infrastructure

The repository includes a multi-tiered validation suite:

1. **Modernization Validation Suite** (`tools/audit_modernization.php`):
   - PHP and JavaScript syntax integrity.
   - UI and CSS consistency audit (geometry, tokens, header normalization).
   - Backup archive HMAC integrity and full SQL restore drill.
2. **Production Readiness Audit** (`tools/audit_production_readiness.php`):
   - Direct database query elimination in controllers/views.
   - Multi-tenant isolation boundary checks.
   - N+1 query elimination and composite index verification.
   - Session hardening, prepared SQL standards, and upload execution deny rules.
3. **Security Route Probes** (`tools/audit_route_security.php`):
   - Verifies unauthenticated and missing-CSRF requests to sensitive endpoints return 401, 403, or safe 302 redirects.
4. **License Resolution Test Suite** (`tools/test_license_endpoint_resolution.php`):
   - Unit verification of URL validation, normalization, and endpoint resolution rules across all environment scenarios.
5. **Real-Browser Playwright E2E Suite** (`playwright/`):
   - 61 Playwright spec files under `playwright/specs/`, including historical release-gate specs and newer development regression packs.
   - Comprehensive coverage across authentication, CSRF protection, mathematical CAPTCHA, SPA reinitialization, master data CRUD, attendance lifecycle & QR scanning, fee reconciliation, academic operations, library stock auditing, staff payroll/communication, student portals, and printables.
   - Recorded release gates should state their own executed pass/fail counts; do not treat the file count as proof of a current green suite.
6. **Fresh Customer Installation Suite** (`playwright/specs/release_fresh_install.spec.js`):
   - Validates end-to-end extraction and execution of the production release ZIP on an isolated database from zero-state.

---

## 6. Environment Separation Model

ScholarAIMS maintains three distinct environment tiers:

1. **Development Environment** (`C:\xampp\htdocs\scholaraims`):
   - Active development workspace with local tooling, test suites, `.env` configurations, and debugging helpers.
2. **Testing / Staging Environment** (`C:\xampp\htdocs\scholaraims_release_test`):
   - Isolated webroot and database used exclusively for verifying package extraction, installer execution, and customer deployment behavior.
3. **Production Distribution Package** (`dist/scholaraims-v{VERSION}-production.zip`):
   - Clean, customer-ready distribution archive generated by `tools/build_release_package.php`.
   - Excludes all development, test, controller, and internal artifacts (`license_server/`, `tests/`, `node_modules/`, `.env`, reports, scratch scripts).
