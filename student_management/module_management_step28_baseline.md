# STEP 28 — BASELINE AUDIT REPORT
## Module Management (`student_management/settings/module_management.php`)

**Audit Date:** 2026-08-17  
**Auditor:** Antigravity  
**Subsystem:** Administration & Settings Subsystem (Priority 4)  
**Status:** **PHASE 1 BASELINE LOCKED ⛔ (Awaiting Approval)**

---

## 1. EXECUTIVE METRICS & FILE COMPOSITION

| Metric | Target File Value | Companion Files | Subsystem Total |
|---|---|---|---|
| **File Path** | [`student_management/settings/module_management.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/module_management.php) | `save_modules.php`<br>`install_addon.php`<br>`remove_addon.php` | 4 files |
| **Total Lines** | **549 lines** | 122 + 206 + 73 = 401 lines | **950 lines** |
| **Total Bytes** | **22,195 bytes** | 5,097 + 7,914 + 2,725 = 15,736 bytes | **37,931 bytes** |
| **PHP Logic (Controller)** | ~130 lines (23.7%) | 401 lines | ~531 lines |
| **Inline CSS (`<style>`)** | ~108 lines (19.7%) | 0 lines | ~108 lines |
| **HTML DOM Markup** | ~97 lines (17.7%) | 0 lines | ~97 lines |
| **Inline JavaScript (`<script>`)** | ~213 lines (38.8%) | 0 lines | ~213 lines |
| **Raw SQL Queries in View** | **0** | 2 queries | 2 queries |
| **Service Layer Coverage** | **0%** (ad-hoc inline array) | 0% | 0% |

---

## 2. COMPLETE REQUEST & ACTION INVENTORY

### A. Primary View Render (`module_management.php`)
- **HTTP Methods**: `GET` / `POST` (supports `?ajax=1`, `HTTP_X_REQUESTED_WITH`, `APP_SHELL_LOADED`).
- **Access Gate**:
  - `isset($_SESSION['user_id'])` ➔ redirects to `getLoginUrl($_SERVER['REQUEST_URI'])`.
  - `checkPermission('module_management')` ➔ redirects to `../index.php`.
  - `requireInstitutionApproval($conn, '../institution_register.php')` ➔ verifies active institution.
- **Data Extracted**:
  - `$institution['enabled_modules']` (comma-separated string split into array).
  - `$institution['has_pro_sms_addon']` (boolean flag for Pro SMS Addon card).
- **Core Catalog**:
  - Hardcoded array of 13 modules (`students`, `attendance`, `performance`, `finance`, `academics`, `registration`, `admit_cards`, `id_cards`, `qr_generator`, `announcements`, `core_setup`, `timetable`, `library`).

### B. Module Configuration Update (`settings/save_modules.php`)
- **Action**: `update_modules`
- **Method**: `POST`
- **Security**: Auth check (`$_SESSION['user_id']`), CSRF validation (`hash_equals`), permission check (`checkPermission('module_management')`), institution approval.
- **Parameters**: `action`, `modules` (comma-separated string of slugs), `csrf_token`.
- **Validation**:
  1. Whitelist validation against 34 valid slugs.
  2. Dependency resolution (`parent_map`: sub-modules automatically activate their parent module).
  3. Core anti-lockout enforcement: `students` is always forced into enabled modules.
- **Persistence & Side Effects**:
  - `UPDATE institutions SET enabled_modules = ? WHERE id = ?`
  - Invalidate session cache: `unset($_SESSION['institution_cache'])`.
  - Audit logging: `logAdminAction($conn, $institution_id, $_SESSION['email'], "MODULE_CONFIG_UPDATE", ...)`.
- **Response**: JSON `{ "success": true|false, "message": "..." }`.

### C. Addon Package Installation (`settings/install_addon.php`)
- **Method**: `POST` (`multipart/form-data`)
- **Security**: Auth check, CSRF validation, permission check (`checkPermission('module_management')`), institution approval.
- **Parameters**: `addon_zip` (`$_FILES`), `csrf_token`.
- **Integrity & Security Controls**:
  - File extension check: `.zip` only.
  - Package size limit: <= 10MB.
  - Max file count limit: <= 200 files.
  - Decompressed size limit: <= 50MB.
  - Zip Slip path traversal mitigation: `isSafeAddonEntry($filename)`.
  - Digital signature verification against public store manifest.
- **Response**: JSON `{ "success": true|false, "message": "..." }`.

### D. Addon Removal (`settings/remove_addon.php`)
- **Method**: `POST`
- **Security**: Auth check, CSRF validation, permission check (`checkPermission('module_management')`), institution approval.
- **Parameters**: `addon` (`sms_pro`), `csrf_token`.
- **Logic**:
  - Validates addon slug (`sms_pro`).
  - Recursively removes physical files (`student_management/addons/sms_pro`).
  - Resets institution DB flag: `UPDATE institutions SET has_pro_sms_addon = 0 WHERE id = ?`.
  - Clears `$_SESSION['institution_cache']`.
  - Audit log: `logAdminAction($conn, $institution_id, $_SESSION['email'], "ADDON_REMOVE", ...)`.
- **Response**: JSON `{ "success": true|false, "message": "..." }`.

---

## 3. COMPLETE SQL INVENTORY

| Query | Location | Scope | Parameters | Description |
|---|---|---|---|---|
| `UPDATE institutions SET enabled_modules = ? WHERE id = ?` | `save_modules.php` | `$institution_id` | `si` (modules_str, id) | Persists global enabled modules string. |
| `UPDATE institutions SET has_pro_sms_addon = 0 WHERE id = ?` | `remove_addon.php` | `$institution_id` | `i` (id) | Resets Pro SMS addon flag upon uninstallation. |
| `SELECT * FROM institutions WHERE id = ?` | `app_context.php` via `requireInstitutionApproval` | `$institution_id` | `i` (id) | Validates approval & loads institution record. |

**Assessment:** All SQL queries strictly adhere to parameterized prepared statements with explicit tenant scoping (`institution_id = ?`).

---

## 4. SERVICE BOUNDARY & COVERAGE AUDIT

### Current State
- `includes/InstitutionService.php` contains profile and branding retrieval, but does **not** manage module catalogs, sub-module dependency hierarchies, or addon life cycles.
- `includes/app_context.php` contains `isModuleEnabled($module, $institution)` and `checkPermission($module)`.
- The module catalog definition and dependency logic are currently duplicated in `module_management.php` (lines 32–128) and `save_modules.php` (lines 39–84).

### Recommended Service Boundary
Create [`includes/ModuleService.php`](file:///c:/xampp/htdocs/scholaraims/includes/ModuleService.php) encapsulating:
1. `getModuleCatalog(): array` — Returns the canonical 13 module definitions with icons, descriptions, colors, and sub-modules.
2. `getFlatModuleList(): array` — Returns all valid module and sub-module slugs.
3. `getEnabledModules(array $institution): array` — Parses and normalizes enabled modules.
4. `updateEnabledModules(int $institutionId, array $rawModules, int $userId, string $userEmail): array` — Whitelist validation, parent dependency resolution, core `students` retention, database update, cache invalidation, and audit logging.
5. `removeAddon(int $institutionId, string $addonSlug, string $userEmail): array` — Directory deletion, database flag reset, cache invalidation, and audit logging.

---

## 5. SECURITY & TENANT CONTRACTS

1. **Authentication Gate**: User session must be verified via `$_SESSION['user_id']`.
2. **Permission Check**: Must enforce `checkPermission('module_management')` at both view and API action levels.
3. **Institution Approval**: Enforced via `requireInstitutionApproval()`.
4. **Tenant Isolation**: Updates must only modify `institutions WHERE id = ?` for the authenticated institution.
5. **CSRF Protection**: Form submissions require valid `csrf_token` checked via `hash_equals()`.
6. **Core Anti-Lockout Invariant**: The `students` module must **never** be disabled, preventing administrative lockouts.
7. **Cache Coherency**: `$_SESSION['institution_cache']` must be cleared upon any configuration change so subsequent requests re-evaluate permissions immediately.

---

## 6. DOM / UI & JAVASCRIPT CONTRACTS

### CSS Tokens & Selectors
- `.module-card`, `.module-card:hover`, `.module-icon-box`, `.module-content`, `.module-title`, `.module-desc`
- Dynamic icon background colors: `.module-icon-{slug}` (`background: {color}15; color: {color};`)
- `.border-dashed`, `.status-badge`, `.btn-save-settings`, `.premium-addon-card`, `.premium-addon-icon`, `.remove-addon-btn`, `.addon-upload-card`, `.addon-upload-icon`, `.addon-upload-input`, `.module-dependency-disabled`, `.dep-warn`
- Responsive breakpoints (`@media (max-width: 576px)`).

### DOM IDs & Data Attributes
- Action Buttons: `[data-module-action="save-settings"]`, `[data-module-action="remove-addon"]` (`data-addon="sms_pro"`), `[data-module-action="trigger-addon-upload"]`
- Toggles: `.module-toggle` (`id="mod_{key}"`, `data-module="{key}"`, `data-subs="{sub_modules}"`), `#addon_sms_pro`
- File Input: `#addonZip` (`[data-module-change="addon-upload"]`, `accept=".zip"`)
- CSRF Token Container: `#csrf_token_val`
- Dependency Elements: `#mod_registration`, `#mod_admit_cards`, `.module-dependency-disabled`, `.dep-warn`

### Client JavaScript Functions & Event Architecture
- `saveModuleSettings(event)`: Collects enabled modules and sub-modules, sends `POST settings/save_modules.php`, handles toast and reload.
- `handlePluginUpload(input)`: Validates `.zip` extension, uploads to `POST settings/install_addon.php`.
- `updateDependencyUI()`: Interlocks `admit_cards` with `registration` module toggle state.
- `removeAddon(addon, btn)`: Prompts confirmation via `smartConfirm()`, sends `POST settings/remove_addon.php`.
- Single Delegated Event Binding Guard: `window.moduleManagementDelegatedEventsBound`.

---

## 7. PROTECTED DEPENDENCIES & INVARIANTS

The following previously certified modules and systems must remain untouched and verified during Step 28:
- [`student_management/attendance_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/attendance_ajax.php) (Step 27)
- [`student_management/staff_library.php`](file:///c:/xampp/htdocs/scholaraims/student_management/staff_library.php) (Step 26)
- [`student_management/fees.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php) (Step 25)
- [`student_management/fee_reports.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php) (Step 24)
- [`student_management/student_admissions.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_admissions.php) (Step 20)
- [`student_management/students.php`](file:///c:/xampp/htdocs/scholaraims/student_management/students.php) (Step 19)
- [`student_management/student_library.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_library.php) (Step 17)
- [`student_management/id_card_print.php`](file:///c:/xampp/htdocs/scholaraims/student_management/id_card_print.php) (Step 21)
- [`student_management/registration_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/registration_builder.php) (Step 22)
- [`student_management/id_card_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/id_card_builder.php) (Step 23)

---

## 8. RISK ASSESSMENT

| Risk Factor | Level | Notes |
|---|---|---|
| **Anti-Lockout Invariant** | **CRITICAL** | If `students` module is omitted, users could lose access to core navigation. The service layer must permanently force `students` to be retained. |
| **Dependency Resolution** | **HIGH** | Sub-modules (e.g. `fee_invoices`, `admit_cards`) rely on their parent modules (`finance`, `registration`). The service must enforce bi-directional activation/deactivation consistency. |
| **Session Cache Staleness** | **HIGH** | `$_SESSION['institution_cache']` must be cleared so sidebar and routing immediately reflect changed module states. |
| **Zip Slip & File Upload Security** | **HIGH** | Addon package installation in `install_addon.php` must maintain all path sanitization (`isSafeAddonEntry`) and size/count thresholds. |
| **UI Event Binding** | **LOW** | Single-event delegation guard (`window.moduleManagementDelegatedEventsBound`) must be preserved in external JS. |

---

## 9. RECOMMENDED PHASE 2 DECOMPOSITION SCOPE

### 1. Service Layer ([`includes/ModuleService.php`](file:///c:/xampp/htdocs/scholaraims/includes/ModuleService.php)):
- Define `getModuleCatalog()`, `getFlatModuleList()`, `getEnabledModules()`, `updateEnabledModules()`, and `removeAddon()`.
- Eliminate catalog and dependency duplication between `module_management.php` and `save_modules.php`.

### 2. Stylesheet Extraction ([`student_management/assets/css/module_management.css`](file:///c:/xampp/htdocs/scholaraims/student_management/assets/css/module_management.css)):
- Extract ~108 lines of inline CSS into a dedicated asset stylesheet.

### 3. JavaScript Extraction ([`student_management/assets/js/module_management.js`](file:///c:/xampp/htdocs/scholaraims/student_management/assets/js/module_management.js)):
- Extract ~213 lines of inline JavaScript into a modular client controller with delegated event listeners.

### 4. View Decomposition ([`student_management/views/settings/modules/`](file:///c:/xampp/htdocs/scholaraims/student_management/views/settings/modules/)):
- `header.php` — Title, description, and "Save Changes" action button.
- `catalog_grid.php` — 13-module grid cards with icons, badges, and toggle switches.
- `premium_addons.php` — Pro SMS gateway addon card and .zip addon installer dropzone.

### 5. Controller Slimming ([`student_management/settings/module_management.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/module_management.php)):
- Reduce from **549 lines** down to **< 60 lines** (**~89% reduction**).

---

## 10. LOCKED BASELINE METRICS

| Metric | Baseline Lock Value |
|---|---|
| `module_management.php` Lines | **549** |
| `module_management.php` Bytes | **22,195** |
| Core Modules in Catalog | **13** |
| Sub-Modules Mapped | **15** |
| Addon Endpoints Handled | **3** (`save_modules.php`, `install_addon.php`, `remove_addon.php`) |
| `step28_verify.php` Baseline Tests | **65 / 65 PASSED (100%)** |

---

## 11. STEP 28 CERTIFICATION ✅

| Metric | Baseline | Post-Refactor | Result |
|---|---|---|---|
| `module_management.php` Lines | 549 | **43** | **-506 lines (-92.2%)** |
| Inline CSS (`<style>`) | ~108 lines | **0 lines** | Extracted to `assets/css/module_management.css` |
| Inline JS (`<script>`) | ~213 lines | **0 lines** | Extracted to `assets/js/module_management.js` |
| Service Layer Delegation | 0% | **100%** | Encapsulated in `includes/ModuleService.php` |
| View Partials | 0 | **3** | `header.php`, `catalog_grid.php`, `premium_addons.php` |
| Anti-Lockout Invariant | Hardcoded in view | **Enforced in Service** | `students` permanently retained |
| `step28_verify.php` Tests | 65 | **70** | **70 / 70 PASSED (100%)** |
| Status | In Progress | **CERTIFIED** | ✅ |

