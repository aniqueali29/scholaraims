# ScholarAIMS Security & Stability Review

Review date: 2026-08-12  
Scope reviewed: PHP/MySQL application files, routing, auth/session helpers, public registration portal, admin modules, license server, backup engine, upload handling, and deployment controls.

This is a source-level review, not a live penetration test. Findings below are based on code paths inspected in this workspace.

## Executive Summary

The project has several solid security primitives already: prepared statements in many auth/data paths, bcrypt password verification, CSRF helpers, session hardening, HMAC-backed encryption helpers, CSP/security headers, upload MIME checks in the registration API, and backup archive integrity checks.

Most source-code issues found in the initial pass have been remediated. The remaining work is mostly production hardening plus the final admin-side CSP cleanup. Current highest priorities are:

1. Externalize `student_management/student_admissions.php` CSS/JS.
2. Restore per-response CSP nonces and remove inline style allowances after that final cleanup.
3. Move `.env`, installer files, and the license server out of the public web root for production.
4. Add signed short-lived tokens or POST+CSRF for sensitive exports/downloads that remain GET-triggered.
5. Run route regression checks with anonymous, student, low-privilege staff, and institution admin sessions.

## Remediation Progress

Fixed in this pass:

1. `student_management/create_library_schema.php` is now CLI-only and returns 403 over HTTP.
2. `student_management/library_books.php` now requires login, `library` permission, and CSRF for write actions.
3. `student_management/library_transactions.php` now requires login, `library` permission, and CSRF for write actions.
4. `license_server/api/activate.php` now rejects unknown purchase codes instead of auto-creating licenses.
5. Backup download tokens now use a single session-bound token scheme and no longer accept the legacy stable token.
6. `student_management/id_card_print.php` now requires login and `id_card_builder` permission.
7. Student-only pages now enforce student/demo role boundaries before using cached student IDs.
8. Student library reservations now require CSRF.
9. Public registration submit/email-check/status-check APIs now have database-backed IP rate limits.
10. Registration upload directories are created with `0755` instead of `0777`.
11. Attachment serving no longer treats SVG as an inline-safe image type.
12. Session secure cookies can now be forced via `SESSION_SECURE_COOKIE=true`.
13. CSP hosts are allowlisted, but CSP nonces remain session-stable because the legacy AJAX module loader depends on parent/module nonce reuse.
14. Login throttling now considers both IP and account identifier.
15. Unknown-user and wrong-password login messages are now generic.
16. The obsolete `X-XSS-Protection` header was removed from `.htaccess`.
17. Backup restore now requires a file-bound, 5-minute OTP and logs OTP requests, blocked attempts, restore starts, failures, and successes.
18. Direct-route payroll, salary, timetable, QR generator, audit log, library analytics/export/bulk, SMS debug, and staff library pages now have explicit login/permission or role checks.
19. `includes/student_security_helpers.php` now refuses cached student IDs unless the session belongs to a real student or demo session.
20. `student_management/performance_ajax.php` and `student_management/attendance_export.php` now require an authenticated user ID before permission checks.
21. `student_management/create_quiz.php` now requires authenticated users and `quizzes` permission before quiz creation/editing.
22. `student_management/take_quiz.php` and `student_management/mark_attendance_qr.php` now use the central student resolver instead of trusting cached `student_id` alone.
23. `student_management/student_attendance_ajax.php` now uses the hardened session config and requires CSRF for QR attendance POSTs.
24. `student_management/student_scan.php` now sends CSRF with QR attendance requests.
25. `student_management/session_manager_ajax.php` now requires `user_id`, resolves institution by user ID, uses `random_int()` for OTPs, and no longer returns debug OTPs in production email failures.
26. `student_management/setup_wizard_ajax.php` now limits initial session setup to privileged owner/admin roles instead of all staff/teachers.
27. `student_management/sms_worker.php` now requires `sms_monitoring` or `attendance` permission for web-triggered queue processing.
28. `student_management/staff_profile.php` avatar upload now requires CSRF and validates detected MIME type against the extension allowlist.
29. `student_management/license_status.php` now requires authenticated `institution_admin` or `super_admin` role.
30. `student_management/license_failed.php` now uses constant-time CSRF comparison.
31. Backup table creation now lives in `includes/migrations/list/m004_backup_tables.php`; `includes/create_backup_schema.php` only runs the migration pipeline and seeds default backup settings.
32. Library table creation now lives in `includes/migrations/list/m005_library_tables.php`; the old library schema script is CLI-only and delegates to migrations.
33. `student_management/institution_profile.php` no longer runs `ALTER TABLE` during page load.
34. `student_management/registration_builder.php` no longer resets table `AUTO_INCREMENT` counters during form reset.
35. `install/.htaccess` now denies all web access, and `license_server/.htaccess` now blocks non-API license-server pages from direct browsing while leaving `license_server/api/` reachable.
36. Global CSP now uses explicit source allowlists instead of broad `https:` defaults for `default-src`, `img-src`, `connect-src`, and `frame-src`.
37. `student_management/take_quiz.php` now has a tightened page-specific CSP and no longer allows unused analytics/tag-manager domains.
38. `includes/security_headers.php` keeps script sources nonce/allowlist controlled, but uses the session-stable nonce required by AJAX-loaded portal modules.
39. `tools/security_route_check.php` now provides a lightweight route regression check. Run anonymous/missing-CSRF checks with `php tools/security_route_check.php --base-url=http://localhost/scholaraims`, or wrong-role checks with `php tools/security_route_check.php --base-url=http://localhost/scholaraims --label=student --cookie="Scholaraims_session=..."`.
40. Running the route checker with a real student `Scholaraims_session` exposed two regressions. `student_management/audit_logs.php` and `student_management/performance_ajax.php` now return explicit 403 responses for wrong-role access, and `performance_ajax.php` no longer leaks a PHP warning/local path before authorization completes.
41. Fixed the student portal UI regression from CSP hardening by restoring session-stable nonce behavior for legacy AJAX modules, moving injected module `<style>` blocks into `<head>`, and allowing legacy inline styling while script sources remain nonce/allowlist controlled.
42. Started the CSP cleanup path safely: `student_management/student_overview.php` dashboard CSS now lives in `student_management/assets/css/student_overview.css`, dashboard navigation JavaScript is handled by the parent portal click delegate, and the overview module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
43. Fixed the remaining student portal module styling regression by reading CSP nonces through the DOM `nonce` property instead of `getAttribute('nonce')` before cloning AJAX-loaded `<style>` and `<script>` tags. This lets legacy module styles apply without weakening CSP.
44. `student_management/student_timetables.php` CSS now lives in `student_management/assets/css/student_timetables.css`; the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
45. `student_management/student_attendance.php` CSS now lives in `student_management/assets/css/student_attendance.css`, its progress-width helper lives in `student_management/assets/js/student_attendance.js`, and the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
46. `student_management/student_fees_view.php` CSS now lives in `student_management/assets/css/student_fees.css`; the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
47. `student_management/student_homework.php` CSS now lives in `student_management/assets/css/student_homework.css`, its modal/submission behavior lives in `student_management/assets/js/student_homework.js`, and the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
48. `student_management/student_quizzes.php` CSS now lives in `student_management/assets/css/student_quizzes.css`; duplicate inline module-loader JavaScript was removed because `student_management/student_portal.php` already handles `.js-btn-load-module` clicks, and the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
49. `student_management/student_library.php` CSS now lives in `student_management/assets/css/student_library.css`, tab/filter/reservation behavior lives in `student_management/assets/js/student_library.js`, CSRF is passed through a `data-csrf-token` attribute, and the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
50. `student_management/student_online_classes.php` CSS now lives in `student_management/assets/css/student_online_classes.css`, class-detail modal behavior lives in `student_management/assets/js/student_online_classes.js`, AJAX loads no longer inject third-party font/icon links, and the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
51. `student_management/student_announcements.php` CSS now lives in `student_management/assets/css/student_announcements.css`, AJAX loads no longer inject third-party font/icon links, priority class output is allowlisted to known values, and the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
52. `student_management/student_subjects_view.php` CSS now lives in `student_management/assets/css/student_subjects.css`, AJAX loads no longer inject third-party font/icon links, and the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
53. `student_management/student_profile.php` CSS now lives in `student_management/assets/css/student_profile.css`, form submission/toast behavior lives in `student_management/assets/js/student_profile.js`, AJAX loads no longer inject third-party font/icon links, and the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
54. `student_management/student_quiz_review.php` CSS now lives in `student_management/assets/css/student_quiz_review.css`, progress-width behavior lives in `student_management/assets/js/student_quiz_review.js`, duplicate module-loader JavaScript was removed, and the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
55. `student_management/student_scan.php` CSS now lives in `student_management/assets/css/student_scan.css`, QR scanner behavior lives in `student_management/assets/js/student_scan.js`, CSRF is passed through a `data-csrf-token` attribute, scanner result messages are rendered through DOM text nodes, and the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
56. `student_management/student_performance.php` CSS now lives in `student_management/assets/css/student_performance.css`, chart initialization lives in `student_management/assets/js/student_performance.js`, chart data is passed through escaped `data-*` attributes, grade colors use allowlisted CSS classes, AJAX loads no longer inject third-party font/icon links, and the module no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
57. `student_management/student_performance_view.php` CSS now lives in `student_management/assets/css/student_performance_view.css`, chart/export behavior lives in `student_management/assets/js/student_performance_view.js`, chart/export data is passed through escaped `data-*` attributes, progress widths are applied by external JavaScript, and the view no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
58. `student_management/student_portal.php` shell CSS now lives in `student_management/assets/css/student_portal_shell.css`, theme/sidebar boot code lives in `student_management/assets/js/student_portal_theme_boot.js` and `student_management/assets/js/student_portal_body_boot.js`, portal routing/theme/sidebar logic lives in `student_management/assets/js/student_portal_shell.js`, logout URL is passed through a `data-logout-url` attribute, and the portal shell no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
59. Post-cleanup scan of `student_management/student_*.php` shows the student portal shell and student-facing modules are now externalized. The only `student_*.php` file still matching inline `<style>`, inline `<script>`, or `style` attributes is the larger admin-side `student_management/student_admissions.php`.

## Home PC Handoff: Remaining Work

Use this section as the continuation checklist when moving the work to another PC.

### A. Finish Remaining Inline CSP Cleanup

Status:
- Student portal modules are done.
- `student_management/student_portal.php` shell is done.
- `student_management/student_admissions.php` still has inline CSS, inline JS, and many `style=` attributes.

Next file:
- `student_management/student_admissions.php`

Known remaining scan points:
- Inline `<style>` block around lines 498-659.
- Inline `<script>` block beginning around line 959.
- Many inline `style=` attributes in KPI cards, tables, modals, pagination, export confirmation HTML, dynamic field rendering, and generated modal HTML strings.

Safe approach:
1. Create `student_management/assets/css/student_admissions.css`.
2. Create `student_management/assets/js/student_admissions.js`.
3. Move static CSS from the inline `<style>` block into the CSS file.
4. Replace static `style=` attributes with CSS classes.
5. Replace dynamic color styles with allowlisted CSS classes, not raw color strings.
6. Move admission actions/export/modal JavaScript into the JS file.
7. Pass required PHP values through escaped `data-*` attributes or hidden inputs.
8. Avoid embedding PHP strings inside JavaScript.
9. Re-run lint and inline scans.

Verification commands:
```powershell
php -l student_management/student_admissions.php
php -l student_management/student_portal.php
Get-ChildItem student_management -Filter 'student_*.php' | ForEach-Object { $matches = Select-String -Path $_.FullName -Pattern '<style|</style>|<script(?! src=)|style='; if ($matches) { "`n$($_.Name)"; $matches | Select-Object -First 12 | ForEach-Object { "  $($_.LineNumber): $($_.Line.Trim())" }; if ($matches.Count -gt 12) { "  ... $($matches.Count - 12) more" } } }
php tools/security_route_check.php --base-url=http://localhost/scholaraims
```

### B. Tighten CSP After Inline Cleanup

Do this only after `student_admissions.php` is clean and browser testing passes.

Files:
- `includes/security_headers.php`
- `includes/session_config.php`
- `student_management/assets/js/student_portal_shell.js`

Current temporary state:
- `includes/security_headers.php` still has `style-src 'unsafe-inline'`.
- `includes/security_headers.php` still has `style-src-attr 'unsafe-inline'`.
- `includes/session_config.php` still defines `CSP_NONCE` from `$_SESSION['csp_nonce']`, so the nonce is session-stable.
- `student_portal_shell.js` still contains `activateInjectedStyles()` for legacy modules, but it should become unnecessary once all modules are externalized.

Target state:
1. Generate a fresh CSP nonce per response in `includes/session_config.php`.
2. Remove `style-src 'unsafe-inline'` from `includes/security_headers.php`.
3. Remove or tighten `style-src-attr 'unsafe-inline'`.
4. Keep only required style hosts: `'self'`, `https://cdn.jsdelivr.net`, `https://cdnjs.cloudflare.com`, `https://fonts.googleapis.com`.
5. Remove `activateInjectedStyles()` from `student_portal_shell.js` if no AJAX-loaded module emits `<style>`.

Verification:
- Refresh the same page twice and confirm the nonce changes.
- Browser console has no CSP violations on:
  - `/scholaraims/portal#overview`
  - `/scholaraims/portal#library`
  - `/scholaraims/portal#scan`
  - `/scholaraims/portal#performance`
  - `/scholaraims/portal#profile`
- Student portal UI stays styled after hard refresh.
- QR scan page still loads the QR library.
- Charts still render.

### C. Deployment Hardening Still Required

Still open:

1. Move installer, `.env`, and license server out of the public web root for production deployment; local Apache deny rules were added as defense in depth.
2. Run cookie-based route checks with real student and low-privilege staff sessions, then add any newly discovered route gaps to this file.
3. Document equivalent Nginx/IIS deny rules for `.env`, `.sql`, `.log`, `.key`, `.md`, `/install`, `/storage`, and non-API license-server pages.
4. Run route checks with real cookies from:
   - anonymous browser
   - real student account
   - low-privilege staff account
   - institution admin account

Useful route-check command with a real cookie:
```powershell
php tools/security_route_check.php --base-url=http://localhost/scholaraims --label=student --cookie="Scholaraims_session=PASTE_REAL_COOKIE_HERE"
```

## Critical Issues

No unresolved critical source-code issues remain from the initial review after this remediation pass. Production deployment hardening items remain below.

## High Issues

### 1. Install Directory Remains in Web Root

Severity: High  
Files:
- `install/index.php`
- `install/schema.sql`
- `install/schema_utf8.sql`
- `install/install.lock`

Problem:
The installer is locked when `.env` and `install/install.lock` exist, but installer code and schema dumps remain under the public web root. If the lock file is deleted accidentally, the installer becomes active again.

Impact:
Accidental deletion or deployment mistakes could expose setup flow and schema details. Schema files are currently blocked by root `.htaccess` for `.sql`, but this depends on Apache honoring `.htaccess`.

Fix:
Delete the installer from production after installation or deny the whole `/install` directory at the web server level.

Verification:
- `/install/` returns 403/404 in production.
- `/install/schema.sql` returns 403/404.

### 2. Root `.env` Exists in Web Root

Severity: High  
Files:
- `.env`
- `.htaccess`

Problem:
Secrets are stored in `.env` inside the web root. `.htaccess` attempts to block dotfiles and sensitive extensions, but this depends on Apache configuration. Nginx, misconfigured Apache, or copied deployments may expose it.

Impact:
Database credentials, SMTP credentials, app keys, license HMAC secrets, and add-on signing secrets could leak.

Fix:
Move `.env` outside the document root, or enforce web-server deny rules outside `.htaccess`.

Verification:
- `/.env` returns 403/404 under the actual production web server.
- App still loads environment variables from the new protected path.

### 3. License Server Is Inside Main App Tree

Severity: High  
Files:
- `license_server/config.php`
- `license_server/*`

Problem:
The license server config itself warns it should not be hosted inside a publicly browsable folder of the main site. In this repo, it is inside the app tree and includes DB constants/defaults.

Impact:
The licensing admin/API surface is exposed alongside the customer portal. Any weakness in the license server affects the main deployment, and vice versa.

Fix:
Host the license server separately, outside the main app document root. If it must remain, deny admin routes by IP/VPN and expose only required API endpoints.

Verification:
- Customer portal cannot browse license admin pages.
- License API remains available only where intended.

### 4. GET Download/Export Actions Lack CSRF or Signed One-Time URLs

Severity: High  
Files:
- `student_management/api/export_attachments.php`
- `student_management/system_backups.php`
- print/export endpoints such as challans, salary, timetable, reports

Problem:
Some GET endpoints generate exports/downloads. Some have ownership checks; some rely on role/session. GET endpoints are easy to trigger cross-site.

Impact:
CSRF cannot usually read the response cross-origin, but it can trigger expensive work, leak through browser downloads/history, or perform stateful side effects if mixed into an action endpoint.

Fix:
For sensitive downloads:
- Require a signed, short-lived token, or
- Use POST with CSRF for generation and a one-time download token for retrieval.

Verification:
- Direct GET without token fails for sensitive exports.
- Valid signed URL expires.

## Medium Issues

### 5. CSP Nonce Is Session-Stable Instead of Per-Response

Severity: Medium  
Files:
- `includes/session_config.php`
- `includes/security_headers.php`

Problem:
`csp_nonce` is stored in the session and reused. CSP nonces are strongest when generated per response.

Impact:
If a nonce leaks once, it can be reused for the session lifetime.

Fix:
Generate a new nonce for each response rather than caching it in `$_SESSION`.

Verification:
- Refreshing the same page shows a different nonce.
- Dynamic module loading still works.

### 6. CAPTCHA Is Math-Based and Session-Stored

Severity: Medium  
Files:
- `auth/captcha_gen.php`
- `auth/login.php`

Problem:
The CAPTCHA appears to be a simple math challenge stored in session. This helps against casual spam but is weak against automation.

Impact:
Credential stuffing can still automate solving unless stronger throttling exists.

Fix:
Treat CAPTCHA as secondary only. Strengthen rate limits first. Consider turnstile/reCAPTCHA only if abuse justifies it.

Verification:
- Automated repeated login attempts are throttled before CAPTCHA is relevant.

### 7. Add-On Installer Extracts Signed Content Into Web-Served Addons

Severity: Medium  
Files:
- `student_management/settings/install_addon.php`
- `student_management/addons/`

Problem:
The add-on installer does several good checks: ZIP extension, file count, decompressed size, unsafe paths, HMAC signature, extension stripping. It still extracts archive content into a web-served add-ons directory.

Impact:
If the signing secret leaks, or if a dangerous extension/content type is missed, this becomes a route to serving attacker-controlled files.

Fix:
Keep add-ons outside web root where possible. Store metadata/assets only. Do not serve arbitrary extracted content directly.

Verification:
- Installed add-on files cannot execute as scripts.
- Unknown file extensions are downloaded or blocked.

### 8. Backup Engine Uses Shell Commands for MySQL Dump/Restore

Severity: Medium  
Files:
- `includes/BackupEngine.php`

Problem:
The backup engine calls `exec()` for `mysqldump` and `mysql`. It uses escaping for credentials and has a PHP fallback, but shelling out remains sensitive.

Impact:
If credentials, binary paths, or DB names become tainted or misconfigured, backup/restore can fail or become command-sensitive. Operationally, this also depends on server binaries.

Fix:
Keep strict escaping. Prefer configured absolute binary paths. Ensure DB names remain validated. Log command failures without leaking passwords.

Verification:
- Backup and restore work when shell binaries are absent using fallback.
- Logs never include DB password.

## Low / Hygiene Issues

### 9. Sensitive Development/Debug Files Are Present

Severity: Low  
Files:
- `issues.md`
- `index_issues.md`
- `session.md`
- `student_management/settings/debug_staff.log`

Problem:
Audit notes and debug logs exist in the repo/app tree. `.htaccess` blocks `.md` and `.log`, but this depends on Apache.

Impact:
Could leak internal implementation details on misconfigured servers.

Fix:
Remove from production artifacts or deny at server level.

Verification:
- These files are absent from production or return 403/404.

### 10. Vendor Assets and Source Maps Are Public

Severity: Low  
Files:
- `student_management/flexy/libs/**`
- `student_management/assets/css/maps/*.map`

Problem:
Source maps and full vendor source are committed and likely public.

Impact:
Usually low, but increases app fingerprinting and reveals source structure.

Fix:
Remove source maps and unused vendor source from production builds.

Verification:
- `.map` files return 404 in production.

### 11. Hardcoded License Server DB Defaults

Severity: Low  
Files:
- `license_server/config.php`

Problem:
License server DB constants default to `root` with empty password and a fixed database name.

Impact:
Bad defaults can accidentally ship into production.

Fix:
Load these from environment and fail closed if unset.

Verification:
- Missing license DB env vars cause startup failure.

### 12. `.htaccess` Protection Is Apache-Specific

Severity: Low  
Files:
- `.htaccess`
- `config/.htaccess`
- `uploads/.htaccess`
- `storage/.htaccess`

Problem:
Sensitive-file and directory access controls rely heavily on `.htaccess`.

Impact:
Deploying under Nginx, IIS, or Apache with `AllowOverride None` can expose files.

Fix:
Document equivalent Nginx/IIS rules and enforce them in deployment templates.

Verification:
- Production server blocks `.env`, `.sql`, `.log`, `.key`, `.md`, `/storage`, and unsafe uploads.

## Positive Security Controls Observed

1. Passwords use `password_verify()` and installer uses `password_hash()`.
2. Many SQL paths use prepared statements.
3. CSRF helpers exist and are used in several auth/admin flows.
4. Session cookies set `HttpOnly`, `SameSite=Lax`, strict mode, and cookie-only sessions.
5. Security headers and CSP are present.
6. Registration upload handling validates MIME type and extension.
7. Attachment serving uses `basename()`, ownership checks, MIME detection, and forced download for most non-images.
8. Add-on installer validates ZIP structure and signature before extraction.
9. Backup archives use encryption/HMAC verification.
10. IP parsing avoids trusting proxy headers unless the proxy is trusted.

## Recommended Fix Order

### Step 1: Finish Remaining CSP Externalization

1. Externalize `student_management/student_admissions.php` CSS/JS.
2. Remove all remaining `style=` attributes from `student_admissions.php`.
3. Re-run the `student_*.php` inline scan until only safe external `<script src>` tags remain.
4. Browser-test admission list, filters, modals, export flow, and dynamic enrollment fields.

### Step 2: Tighten CSP

1. Generate CSP nonces per response.
2. Remove `style-src 'unsafe-inline'`.
3. Remove or tighten `style-src-attr 'unsafe-inline'`.
4. Remove legacy injected-style support from the student portal loader if no module emits inline `<style>`.

### Step 3: Route Authorization Regression Sweep

1. Run `tools/security_route_check.php` with anonymous, student, low-privilege staff, and institution admin cookies.
2. Add any newly discovered direct-route gaps to this file.
3. Require signed short-lived tokens or POST+CSRF for sensitive export/download endpoints that remain GET-triggered.

### Step 4: Deployment Hygiene

1. Remove installer files, debug notes/logs, source maps, and unused vendor sources from production artifacts.
2. Move `.env` outside the public document root.
3. Host the license server separately from customer portals.
4. Document Nginx/IIS equivalents for `.htaccess` deny rules.

## Quick Verification Checklist

- [ ] Unauthenticated request to every admin PHP file returns 401/403.
- [ ] Student role cannot access admin modules by direct URL.
- [ ] Staff without permission cannot access hidden modules by direct URL.
- [ ] Every POST write action rejects missing/invalid CSRF.
- [ ] `.env`, `.sql`, `.log`, `.key`, `.md`, and `/storage` are not web-accessible.
- [ ] `/install` is not web-accessible in production.
- [ ] `student_management/student_admissions.php` no longer emits inline `<style>`, inline `<script>`, or `style` attributes.
- [ ] CSP nonce changes on every page response.
- [ ] `style-src 'unsafe-inline'` and `style-src-attr 'unsafe-inline'` are removed or justified.
- [ ] Sensitive export/download endpoints require signed short-lived tokens or POST+CSRF.
- [ ] Backup and restore logs do not expose DB credentials.
