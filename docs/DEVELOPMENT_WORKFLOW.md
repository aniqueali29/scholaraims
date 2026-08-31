# ScholarAIMS — Feature Development Workflow & Standards

This document establishes the mandatory development, testing, and reporting protocol for implementing any new feature, bug fix, or module in ScholarAIMS.

---

## 1. Pre-Implementation Protocol

Before writing or modifying any code:

1. **Inspect Existing Architecture**:
   - Review the relevant controller (`student_management/`, `auth/`), domain service (`includes/*Service.php`), view templates (`student_management/views/`), frontend scripts (`assets/js/`), stylesheets (`assets/css/`), and database tables.
2. **Search for Existing Reusable Logic**:
   - Look for existing helper methods in `SecurityHelper.php`, `DepartmentService.php`, `FeeService.php`, `StaffService.php`, etc. Avoid creating redundant helper functions or services.
3. **Analyze Impact Boundaries**:
   - **Database**: Does the feature require new columns or tables?
   - **Tenant Scoping**: Is every SQL query strictly scoped by `institution_id`?
   - **RBAC & Permissions**: Which roles (`admin`, `staff`, `student`) or module slugs require authorization in `app_context.php`?
   - **CSRF & Auth**: Are all state-changing endpoints protected by CSRF token checks and session verification?
   - **SPA Lifecycle**: How will the SPA router load and reinitialize this module without breaking event listeners or causing duplicate requests?
   - **Release Boundaries**: Does this change introduce any test-only files that need exclusion in `tools/build_release_package.php`?

---

## 2. Implementation Standards

### Tier Architecture
```text
Controller Layer (Thin Entry Point & Route Handling)
        ↓
Service Layer (Domain Logic, Validation, & Prepared SQL)
        ↓
View Partials (Clean HTML Presentation & Reusable Components)
```

- **Controllers**: Keep minimal. Authenticate session, verify CSRF, check permissions via `checkPermission($slug)`, call the domain service, and include the view template.
- **Domain Services**: All business logic, input sanitization, calculation, and database transactions live here. Never execute inline SQL queries inside controller or view files.
- **Views**: Focus purely on DOM rendering. Avoid inline JavaScript; leverage external JS modules and standard CSS tokens from `app_shell.css`.
- **Prepared Statements Standard**: 100% of database queries must use prepared statements (`$conn->prepare()`, `bind_param()`, or service helper wrappers). Never concatenate variables into SQL strings.

---

## 3. Database & Migration Standards

When a feature introduces database changes:

1. **Idempotent Migration**:
   - Add a new migration script under `includes/migrations/list/m{NUM}_{description}.php`.
   - Ensure the migration is idempotent (e.g., checks `SHOW COLUMNS` or `SHOW TABLES` before executing `ALTER TABLE` or `CREATE TABLE`).
   - Return `true` upon successful execution.
2. **Canonical Schema Update**:
   - Update `install/schema.sql` so that fresh customer installations automatically include the new tables, columns, or indexes.
3. **Verification**:
   - Test the upgrade path by executing `tools/run_database_migrations.php`.
   - Test the fresh-install path against an empty test database.
   - **Rule**: Never apply changes only to the local development database.

---

## 4. SPA & Frontend Integration Standards

Every new or modified module must integrate cleanly with `assets/js/app_router.js`:

1. **Event Listener Deduplication**:
   - When binding events in module JS files (e.g., modal submit buttons, table actions), ensure listeners are not attached multiple times when navigating back and forth in the SPA.
   - Use event delegation on stable container elements (e.g., `document.addEventListener('click', ...)` with class matches) or unbind previous listeners prior to binding.
2. **AJAX & SPA Navigation**:
   - Controllers must detect AJAX requests via `isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')`.
   - Non-AJAX browser direct GET requests must redirect safely into the main SPA shell (`index.php?module={controller}.php`).
3. **No Native Dialogs**:
   - Never use native `alert()`, `confirm()`, or `prompt()`.
   - Use `showToast('Message', 'success' | 'error')` for transient notifications.
   - Use `smartConfirm('Message', onConfirmCallback)` for destructive action confirmations.
4. **Modal & Backdrop Hygiene**:
   - Ensure Bootstrap modals close cleanly and remove `.modal-backdrop` elements from the DOM on dismissal.

---

## 5. Proportional Testing Strategy

Select the appropriate testing tier based on change scope:

### Tier 1: Small Isolated Edits (Bug fixes, minor UI tweaks)
- Run PHP syntax check (`php -l`).
- Run targeted unit test or affected Playwright spec (e.g., `npx playwright test specs/05_crud_departments.spec.js`).

### Tier 2: Medium Features (New module action, service enhancements)
- Run feature-specific unit tests.
- Run affected SPA navigation specs (`specs/02_spa_navigation.spec.js`).
- Run role boundary tests (`specs/04_authorization.spec.js`).
- Run security route check (`php tools/audit_route_security.php`).

### Tier 3: Major Milestones & Release Packages
- Run modernization validation (`php tools/audit_modernization.php`).
- Run production readiness audit (`php tools/audit_production_readiness.php`).
- Run security route check (`php tools/audit_route_security.php`).
- Run license resolution audit (`php tools/test_license_endpoint_resolution.php`).
- Run full Playwright test suite (`npx playwright test`).
- Generate production package (`php tools/build_release_package.php`).
- Run fresh customer installation verification (`specs/release_fresh_install.spec.js`).

### Test Data Management
- Prefix all temporary test records with `DEV_TEST_`, `E2E_TEST_`, or `RELEASE_TEST_`.
- Always clean up temporary records in test teardown blocks.
- Never overwrite, truncate, or delete real customer data.

---

## 6. Feature Completion Report Format

Upon completing any feature implementation or significant bug fix, provide a structured completion report covering:

```markdown
### Feature Completion Report: [Feature Name]

1. **Feature Implemented**: Summary of what was created or changed.
2. **Files Created**: List of all new files.
3. **Files Modified**: List of all edited files with brief rationale.
4. **Database / Migration Changes**: Migrations created, schema updates, index additions.
5. **Permissions & Role Changes**: Permissions added, default role capabilities.
6. **Security Considerations**: CSRF, tenant scoping, input validation, CSP compliance.
7. **Tests Executed**: Specific test commands or Playwright specs executed.
8. **Passed / Failed / Skipped Counts**: Explicit test results (e.g., 6 passed, 0 failed).
9. **Regressions Discovered**: Any regressions encountered and how they were resolved.
10. **Cleanup Status**: Confirmation of temporary test data purge.
11. **Remaining Limitations**: Any known constraints or future considerations.
12. **Baseline Readiness Verdict**: `READY FOR BASELINE` or `ACTION REQUIRED`.
```
