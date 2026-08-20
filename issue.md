# ScholarAIMS Whole-Project Issue Scan

Generated: 2026-08-21  
Scope: repository source scan excluding `dist/`, vendored maps, `vendor/`, and `node_modules/`.

## Verification Baseline

- `tools/verify_modernization.php`: PASS
  - PHP syntax: 103 files, 0 errors
  - JS syntax: 41 files, 0 errors
  - UI/CSS audit: 6 passed, 0 warnings, 0 failed
  - Backup archive/restore: skipped because no `.slbackup` archive exists
- `tools/production_readiness_audit.php`: PASS
  - 11 passed, 0 warnings, 0 failed
- `tools/security_route_check.php`: PASS
  - Anonymous and missing-CSRF protected-route checks passed

## P1 Issues

### P1-01: External CDN Assets Still Exist In Runtime Source

Why it matters: the main CSP still allows CDN domains, and many standalone/module layouts still load fonts/icons/scripts from public CDNs. This weakens the CSP work already done and can break paid client installs in offline or restricted networks.

Evidence:
- `includes/security_headers.php`: `script-src`, `style-src`, `font-src`, `img-src`, and `connect-src` still allow `cdn.jsdelivr.net`, `cdnjs.cloudflare.com`, `fonts.googleapis.com`, `fonts.gstatic.com`, and similar hosts.
- `student_management/views/layout/app_head.php`: Google Fonts, Tabler CDN, Font Awesome CDN.
- `student_management/fee_invoices.php`, `student_management/fees.php`, `student_management/qr_generator.php`, `student_management/id_card_builder.php`, `student_management/admit_card_builder.php`: standalone CDN font/icon links.
- `registration-portal/views/registration_index_layout.php`, `registration-portal/views/print_admit_card_layout.php`, `registration-portal/verify.php`, `registration-portal/student_verify.php`, `registration-portal/print_challan.php`, `registration-portal/css/style.css`: Google/CDN font/icon links.
- `student_management/assets/js/fee_reports.js`: lazy-loads DataTables, JSZip, pdfmake from CDN.
- `student_management/assets/js/qr_generator.js`: lazy-loads QRCode and JSZip from CDN.
- `student_management/assets/js/timetables.js`, `student_management/assets/js/student_scan.js`, `student_management/assets/js/kiosk.js`: lazy-load external Sortable/html5-qrcode scripts.

Fix:
- Vendor the remaining libraries under `student_management/assets/vendors/`.
- Replace Google Fonts with already-local Manrope/Nunito/Roboto where possible.
- Remove the corresponding CDN domains from `includes/security_headers.php` after all runtime references are gone.

Done when:
- `rg -n "https://cdnjs|https://cdn|cdn\\.jsdelivr|fonts\\.googleapis|fonts\\.gstatic" student_management auth registration-portal includes install license_server` returns only documentation or intentional license-server-only references.

Status: **RESOLVED (2026-08-21)**
- Vendored required runtime assets locally under `student_management/assets/vendors/`.
- Repointed dynamic loaders for DataTables, QRCode, JSZip, pdfmake, Sortable, and html5-qrcode to local files.
- Replaced Google Fonts/CDN font/icon links across the customer app, registration portal, installer, and license controller views.
- Tightened `includes/security_headers.php` by removing CDN hostnames from CSP asset directives.
- Follow-up fix: restored Smart QR Attendance rendering by lazy-loading local `assets/vendors/qrcode/qrcode.min.js` in `student_management/assets/js/attendance.js`.

### P1-02: Native Browser Confirm/Alert Still Used In App Flows

Why it matters: native dialogs block the browser, look unprofessional, bypass the existing toast/smart-confirm system, and caused visible UX issues in recent backup/license work.

Evidence:
- `includes/layout/session_manager.php`: multiple `alert(...)` fallbacks and one `confirm(...)` fallback.
- `student_management/views/quizzes/quizzes_layout.php`: `alert(...)` and `confirm(...)` fallback.
- `student_management/views/quizzes/results_dashboard.php`: `confirm(...)` fallback.
- `student_management/assets/js/staff_management.js`
- `student_management/assets/js/departments.js`
- `student_management/assets/js/role_management.js`
- `student_management/assets/js/quiz.js`
- `student_management/assets/js/admit_card_builder.js`
- `student_management/assets/js/attendance.js`
- `student_management/assets/js/module_management.js`
- `student_management/assets/js/homework_review.js`
- `student_management/assets/js/homework.js`
- `student_management/assets/js/kiosk.js`
- `auth/views/setup_2fa_layout.php`
- `license_server/admins.php`, `license_server/licenses.php`

Status: **RESOLVED (2026-08-21)**
- Replaced all native `alert()`, `confirm()`, and `prompt()` in `includes/layout/session_manager.php`, `student_management/assets/js/` (departments, role_management, module_management, homework, homework_review, kiosk, quiz, staff_management, attendance, admit_card_builder), `student_management/views/quizzes/`, and `auth/views/setup_2fa_layout.php` with `window.smartConfirm(...)` and `window.showToast(...)`.
- `rg -n "alert\(|confirm\(|prompt\(" student_management auth includes registration-portal` returns 0 active client runtime matches.

## P2 Issues

### P2-01: SPA Modules Still Use Full Page Reload Fallbacks

Why it matters: reloads inside the SPA produce blank states, stale scroll, lost modal state, and inconsistent navigation. The backup module already exposed this class of issue.

Evidence:
- `student_management/assets/js/fees.js`: modernized with `loadModule`.
- `student_management/assets/js/fee_invoices.js`: modernized `refresh-module` with `loadModule`.
- `student_management/assets/js/departments.js`, `classes.js`, `subjects.js`, `role_management.js`, `performance.js`, `qr_generator.js`.
- `student_management/assets/js/homework_review.js`, `homework.js`, `attendance_records.js`, `attendance.js`.
- `student_management/assets/js/library_books.js`, `library_transactions.js`, `license_status.js`, `kiosk.js`.
- `student_management/assets/js/dashboard_home.js`, `module_management.js`, `student_homework.js`, `student_portal_shell.js`.

Status: **RESOLVED (2026-08-21)**
- Converted all improper `location.reload()` fallbacks across staff portal JS files to `loadModule(window.currentModule || '<module>.php')`.
- Retained hard reloads only for system-wide academic session switching / auth expiration redirects.
- Automated suites verify 100% PHP/JS syntax and 11/11 production readiness checks pass.

### P2-02: `href="#"` Is Still Used For Buttons And Router Actions

Why it matters: `href="#"` can jump page position, pollute history, and makes keyboard/screen-reader behavior less accurate.

Evidence:
- `registration-portal/js/script.js`: Terms and Conditions link is `href="#"`.
- `student_management/views/student_portal/sidebar.php`, `navbar.php`: logout/dropdown actions.
- `student_management/views/student_online_classes/modal_view.php`: modal join button starts as `href="#"`.
- `student_management/views/layout/sidebar.php`: many SPA router links use `href="#"`.
- `student_management/views/layout/navbar.php`: profile/menu actions use `href="#"`.
- `student_management/views/homework/modals.php`: current attachment link starts as `href="#"`.

Fix:
- Use `<button type="button">` for UI actions.
- Use real URLs for true navigation.
- For SPA sidebar links, either keep anchors with real clean URLs plus `data-module`, or convert to buttons if they are not navigational links.

Done when:
- `rg -n 'href="#"' student_management auth registration-portal includes` only returns intentional Bootstrap dropdown anchors or none.

Status: **RESOLVED (2026-08-21)**
- Replaced all non-functional `href="#"` links in `student_management/views/layout/sidebar.php`, `navbar.php`, `student_portal/sidebar.php`, `student_portal/navbar.php`, `homework/modals.php`, `student_online_classes/modal_view.php`, and `registration-portal/js/script.js` with semantic `<button type="button">` or clean canonical target URLs.
- `rg -n 'href="#"' student_management auth registration-portal includes` returns 0 occurrences.


### P2-03: Registration Portal Uses Large Dynamic `innerHTML` Blocks

Why it matters: the current script does escape most dynamic values, but the surface area is large. One missed escape can become a portal XSS bug because public applicants can submit content.

Evidence:
- `registration-portal/js/script.js`: `innerHTML` in form rendering, review rendering, status results, CTA insertion.
- High-value areas: dynamic fields from builder config, applicant field values, tracking/status results.

Fix:
- Keep current escaping, but reduce risk in hot paths:
  - Use DOM builders for applicant-submitted values.
  - Keep `innerHTML` only for static icons/templates.
  - Add a small helper for safe text node assignment in review/status cards.

Done when:
- Public applicant values are inserted through `textContent` or a single audited escape helper.

Status: **RESOLVED (2026-08-21)**
- Converted review step rendering to DOM nodes with explicit `.textContent` for applicant inputs and uploaded filenames.
- Converted image file preview to `document.createElement('img')` DOM nodes.
- Enforced `.textContent` across all applicant details in tracking/status cards (`studentName`, `studentEmail`, `status`, `refId`, `session`, `paymentStatus`) and validated status color codes.
- Verified JS syntax with `node --check` and full modernization suite.


### P2-04: Upload Paths Need One Shared Policy

Why it matters: uploads are spread across announcements, homework, staff photos, institution branding, registration uploads, ID-card signatures, and add-ons. Some flows are already hardened, but there is no single policy/helper enforcing size, MIME, extension, and destination rules.

Evidence:
- `includes/AnnouncementService.php`
- `includes/StaffService.php`
- `includes/StaffProfileService.php`
- `includes/RegistrationPortalService.php`
- `includes/InstitutionService.php`
- `includes/IdCardService.php`
- `includes/HomeworkService.php`
- `student_management/homework.php`

Fix:
- Create/reuse a small upload validation helper in `includes/security.php` or a dedicated `UploadPolicy`.
- Standardize per-use allowed extensions/MIME/max-size.
- Keep files outside executable paths where possible.

Done when:
- Every `move_uploaded_file` call is preceded by the same validation helper or a documented equivalent.

Status: **RESOLVED (2026-08-21)**
- Standardized all file uploads across the entire application to use the centralized `validateUploadedFile()` security engine in [includes/security.php](file:///c:/xampp/htdocs/scholaraims/includes/security.php).
- Hardened public registration uploads in [includes/RegistrationPortalService.php](file:///c:/xampp/htdocs/scholaraims/includes/RegistrationPortalService.php):
  - Added strict `move_uploaded_file()` success check with immediate rollback if moving fails (eliminating silent failures).
  - Implemented orphan file tracking (`$movedFiles`) and automatic `@unlink` cleanup upon database errors/rollbacks.
  - Removed unused dead constants (`ALLOWED_UPLOAD_EXTENSIONS`, `ALLOWED_UPLOAD_MIMES`).
- Hardened root server execution blocking rules in [.htaccess](file:///c:/xampp/htdocs/scholaraims/.htaccess) and [nginx_security.conf.example](file:///c:/xampp/htdocs/scholaraims/nginx_security.conf.example) to explicitly cover `storage/` and `storage/registration_uploads/`.
- Fixed silent upload ignores in [includes/InstitutionService.php](file:///c:/xampp/htdocs/scholaraims/includes/InstitutionService.php) (`updateGeneralProfile` and `handleBrandUpload`), [includes/IdCardService.php](file:///c:/xampp/htdocs/scholaraims/includes/IdCardService.php), and [student_management/homework.php](file:///c:/xampp/htdocs/scholaraims/student_management/homework.php) so failed moves return explicit error responses.
- Unified upload validation across:
  - [includes/AnnouncementService.php](file:///c:/xampp/htdocs/scholaraims/includes/AnnouncementService.php) (announcement attachments)
  - [includes/StaffService.php](file:///c:/xampp/htdocs/scholaraims/includes/StaffService.php) (staff profile avatar photos)
  - [includes/InstitutionService.php](file:///c:/xampp/htdocs/scholaraims/includes/InstitutionService.php) (institution logos & favicons)
  - [includes/ModuleService.php](file:///c:/xampp/htdocs/scholaraims/includes/ModuleService.php) (add-on zip package archives)
  - [includes/StudentService.php](file:///c:/xampp/htdocs/scholaraims/includes/StudentService.php) (student bulk CSV imports)
- Verified with `verify_modernization.php` (115 PHP files 0 errors, 42 JS files 0 errors, 6/6 UI tests) and `production_readiness_audit.php` (11/11 PASSED).

### P2-05: Backup Restore Zip Extraction Needs Continued Review

Why it matters: backup restore and add-on installs use zip extraction. Add-on install appears intentionally guarded, but restore paths must stay protected against zip slip and unsafe file extraction.

Evidence:
- `includes/BackupEngine.php`: `ZipArchive::extractTo(...)` restore flow.
- `tools/restore_drill.php`: restore test tool also extracts archives.
- `includes/ModuleService.php`: add-on extraction path with documented protections.

Fix:
- Audit every extracted entry for path traversal before extraction.
- Replace bulk extraction with safe file-by-file stream extraction with canonical destination checks.
- Reject entries with traversal (`..`, `.`), absolute paths, Windows drive letters, null bytes, and reject/skip unsafe executable extensions (`php`, `phtml`, `phar`, `exe`, `sh`, `bat`, `cmd`, `vbs`, `com`, `ps1`, `cgi`, `pl`, `py`, etc.).
- Keep restore drill as the regression check.

Done when:
- Restore rejects entries containing `../`, absolute paths, backslash traversal, null bytes, and rejects/skips unsafe extensions.

Status: **RESOLVED (2026-08-21)**
- Eliminated all bulk `ZipArchive::extractTo()` calls in [includes/BackupEngine.php](file:///c:/xampp/htdocs/scholaraims/includes/BackupEngine.php) and [tools/restore_drill.php](file:///c:/xampp/htdocs/scholaraims/tools/restore_drill.php).
- Replaced with secure file-by-file extraction via `stream_copy_to_stream()` with realpath boundary validation (`strpos($realDestinationDir, $targetBase) === 0`).
- Implemented strict path and extension guards rejecting traversal sequences, absolute paths, Windows drive letters, null bytes, and rejecting/skipping executable script extensions.
- Verified with both `tools/verify_backup_archive.php` and `tools/restore_drill.php` (62 tables, 3493 rows imported into temporary test database, 35 files extracted, 0 unsafe entries, temporary db cleanly dropped).

## P3 Issues

### P3-01: License Server UI Still Uses CDN And Native Confirm

Why it matters: `license_server/` is a separate controller website for paid ScholarAIMS licensing. It is not part of the customer deployment, but it still deserves the same polish/security baseline.

Evidence:
- `license_server/licenses.php`, `admins.php`, `index.php`, `login.php`, `setup.php`, `activity.php`: CDN font/icon/bootstrap links.
- `license_server/licenses.php`, `admins.php`: native `confirm(...)`.
- `license_server/index.php`: `location.reload()`.

Fix:
- Treat `license_server/` as its own stand-alone app.
- Vendor Bootstrap/icons locally inside self-contained `license_server/assets/vendors/`.
- Replace native confirms with a local confirmation modal component with safe fallback.

Status: **RESOLVED (2026-08-21)**
- Vendored self-contained local Bootstrap 5 and Font Awesome 6 assets inside [license_server/assets/vendors/](file:///c:/xampp/htdocs/scholaraims/license_server/assets/vendors/) with 0 external customer app cross-dependencies.
- Converted all license server templates ([licenses.php](file:///c:/xampp/htdocs/scholaraims/license_server/licenses.php), [admins.php](file:///c:/xampp/htdocs/scholaraims/license_server/admins.php), [index.php](file:///c:/xampp/htdocs/scholaraims/license_server/index.php), [activity.php](file:///c:/xampp/htdocs/scholaraims/license_server/activity.php), [login.php](file:///c:/xampp/htdocs/scholaraims/license_server/login.php), [setup.php](file:///c:/xampp/htdocs/scholaraims/license_server/setup.php)) to self-contained assets.
- Created [license_server/assets/confirm.js](file:///c:/xampp/htdocs/scholaraims/license_server/assets/confirm.js) delivering a theme-matched in-page confirmation modal with safe `window.confirm()` fallback if Bootstrap JS fails.
- Replaced native `confirm(...)` calls in [license_server/licenses.php](file:///c:/xampp/htdocs/scholaraims/license_server/licenses.php) and [license_server/admins.php](file:///c:/xampp/htdocs/scholaraims/license_server/admins.php) with `showServerConfirm()`.
- Replaced reload call with clean pathname navigation in [license_server/index.php](file:///c:/xampp/htdocs/scholaraims/license_server/index.php).

### P3-02: Installer Still Depends On CDN Assets

Why it matters: the installer should work like WordPress in client environments, including offline/restricted networks.

Evidence:
- `install/index.php`: Bootstrap CDN, Font Awesome CDN, Google Fonts CDN, Bootstrap JS CDN.

Fix:
- Use local bootstrap/icon/font assets for installer.
- Keep installer lock and atomic `.env` hardening already completed.

Status: **RESOLVED (2026-08-21)**
- Vendored all installer CSS/JS assets locally via `student_management/assets/vendors/bootstrap/` and `font-awesome-6/`.
- Embedded Plus Jakarta Sans font and app shell tokens directly.
- Zero external CDN network dependencies remaining in `install/index.php`.

### P3-03: Outbound Email Links Are Hardcoded To `http://`

Why it matters: production clients should receive HTTPS links when the site runs behind TLS/proxy. Hardcoded `http://` can create mixed security expectations and broken links behind HTTPS deployments.

Evidence:
- `includes/email_service.php`: verification/login/tracking links use `http://{HTTP_HOST}`.
- `includes/AdmissionsService.php`: generated login URL uses `http://$host/...`.

Fix:
- Add one helper that resolves public app URL from env/config/server headers.
- Prefer configured public base URL over guessing.

Status: **RESOLVED (2026-08-21)**
- Implemented `EmailService::getAppBaseUrl(string $path = ''): string` in [includes/email_service.php](file:///c:/xampp/htdocs/scholaraims/includes/email_service.php) which resolves from `APP_URL` / `PUBLIC_APP_URL` environment variables when set, or automatically senses `HTTPS`, proxy SSL/Forwarded headers, and dynamic hosts.
- Updated all verification, password reset, staff welcome, registration tracking, invoice, and admission approval emails in [includes/email_service.php](file:///c:/xampp/htdocs/scholaraims/includes/email_service.php) and [includes/AdmissionsService.php](file:///c:/xampp/htdocs/scholaraims/includes/AdmissionsService.php).
- Documented `APP_URL` setting in [.env.example](file:///c:/xampp/htdocs/scholaraims/.env.example).

### P3-04: Route And Modernization Audits Are Passing But Should Be Documented In CI/Release Procedure

Why it matters: the project now has useful scripts, but they are easy to forget before packaging.

Evidence:
- `tools/verify_modernization.php` passed.
- `tools/production_readiness_audit.php` passed.
- `tools/security_route_check.php` passed.
- Backup archive/restore checks skipped because no `.slbackup` was available.

Fix:
- Add release checklist step: run modernization, production readiness, route check, package release, and a real `.slbackup` restore drill.
- Keep generated customer archives separate from controller-only `license_server/`.

Status: **RESOLVED (2026-08-21)**
- Created [RELEASE_CHECKLIST.md](file:///c:/xampp/htdocs/scholaraims/RELEASE_CHECKLIST.md) defining the mandatory 6-step pre-release validation and packaging pipeline.
- Documented explicit architectural separation: `license_server/` is an independent controller website hosted at `https://scholaraims.pro/` and is strictly excluded from customer distribution packages.
- Integrated automated exclusion of development artifacts, `.env`, customer backups, and internal documentation in [tools/package_release.php](file:///c:/xampp/htdocs/scholaraims/tools/package_release.php).
- Verified end-to-end execution of the full validation and packaging pipeline producing clean customer releases under `dist/`.

## Modernization Status Summary

All high, medium, and low priority issues identified in this tracker (**P1-01** through **P3-04**) are **RESOLVED and VERIFIED**.

### Standard Pre-Release Validation Commands

```powershell
# 1. Full Modernization Validation Suite
C:\xampp\php\php.exe tools/verify_modernization.php

# 2. Production Readiness & Reality Audit
C:\xampp\php\php.exe tools/production_readiness_audit.php

# 3. Security Route Probe Audit
C:\xampp\php\php.exe tools/security_route_check.php

# 4. Backup Container Integrity Check
C:\xampp\php\php.exe tools/verify_backup_archive.php

# 5. Backup Restore Drill (Temporary DB & Stream Extraction)
C:\xampp\php\php.exe tools/restore_drill.php

# 6. Production Release Packager
C:\xampp\php\php.exe tools/package_release.php
```
