# ScholarAIMS ERP Security and Code Audit

Audit date: 2026-08-10  
Scope reviewed: first-party PHP entry points, auth/session helpers, admin/student modules, public registration portal, APIs, uploads, backups, installer/configuration, and database-touching workflows. Vendor CSS/JS assets were deprioritized.

## Summary

Total issues found: 16

Severity counts:
- Critical: 4
- High: 6
- Medium: 4
- Low: 1
- Informational: 1

Most dangerous vulnerabilities:
- Public unauthenticated attendance purge endpoint can truncate production attendance tables.
- Multiple direct admin modules mutate registration/card-builder configuration without enforcing login, role, permission, or CSRF.
- Committed production secrets include SMTP password, Google OAuth client secret, and application encryption key.
- Registration upload SQL is built with attacker-controlled multipart field names.

Most important logical/business issues:
- Admission approval, deletion, and enrollment can be triggered outside the intended admin UI.
- Student admissions can create student user accounts and mark applications approved without a server-side admin authorization gate.
- Messenger/search APIs allow any authenticated account to send or enumerate sensitive ERP data unless separately blocked by UI.
- License enforcement fails open when the remote server is unreachable.

Highest-risk modules:
- Root maintenance utilities: `purge_attendance.php`
- Registration/admissions: `student_management/student_admissions.php`, `student_management/registration_builder.php`, `registration-portal/api/register.php`
- Admin designers: `student_management/admit_card_builder.php`, `student_management/id_card_builder.php`
- Messaging/search APIs: `student_management/api/send_custom_sms.php`, `student_management/api/global_search.php`
- Configuration/licensing: `.env`, `includes/license_helper.php`, `connection/db_config.php`

---

## Critical

### SA-CRIT-001: Public destructive attendance purge endpoint

Severity: Critical  
Category / CWE: CWE-306 Missing Authentication, CWE-862 Missing Authorization, CWE-732 Incorrect Permission Assignment  
Affected file(s): `purge_attendance.php`  
Location: request guard at lines 11-18; destructive SQL at lines 22, 29, 35, 40

Description: `purge_attendance.php` is a web-reachable utility that only requires `?confirm=true` before truncating attendance tables and deleting queued attendance SMS records.

Why it is a problem: Anyone who can reach the application can permanently destroy attendance records without logging in.

Technical/root-cause analysis: The file includes only `connection/db_config.php`. It does not include `session_config.php`, does not check `$_SESSION['user_id']`, does not check role/permission, and does not require CSRF or a one-time admin confirmation token. The confirmation is a static GET parameter.

Possible attack or failure scenario: An attacker visits `/scholaraims/purge_attendance.php?confirm=true`. The script runs `TRUNCATE TABLE global_attendance`, `TRUNCATE TABLE global_attendance_sms_logs`, deletes attendance SMS queue rows, and resets `last_absence_alert_date`.

Impact: Full loss of attendance history, SMS audit disruption, regulatory/parent reporting failure, and possible operational outage.

Evidence from the code:
- `purge_attendance.php:11-18` checks only `$_GET['confirm'] === 'true'`.
- `purge_attendance.php:22` truncates `global_attendance`.
- `purge_attendance.php:29` truncates `global_attendance_sms_logs`.
- `purge_attendance.php:35` deletes queued attendance SMS rows.

Recommended fix: Delete this file from production. If a purge tool is truly required, move it outside webroot or behind CLI-only execution, require explicit `institution_admin`/`super_admin`, POST-only CSRF, typed scope selection, audit logging, and backup creation before purge.

Example secure implementation:

```php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
```

Related files/workflows to review: attendance reports, global attendance SMS logs, backup/restore workflows, deployment checklist for temporary scripts.

### SA-CRIT-002: Admissions workflow lacks server-side authentication, authorization, and CSRF

Severity: Critical  
Category / CWE: CWE-306 Missing Authentication, CWE-862 Missing Authorization, CWE-352 CSRF, CWE-639 IDOR  
Affected file(s): `student_management/student_admissions.php`  
Location: action handler lines 13-105 and 245-307

Description: The admissions controller performs status updates, deletes applications, views applicant details, prepares enrollment data, creates student user accounts, inserts student records, and marks submissions approved without a top-level login/permission/CSRF check.

Why it is a problem: Direct POST requests can bypass the SPA sidebar and intended admin UI. `session_config.php` configures sessions but does not require login. `requireInstitutionApproval()` checks institution status, not user identity or module permission.

Technical/root-cause analysis: `student_admissions.php` includes config/session helpers and then immediately handles `$_POST['action']`. There is no `isset($_SESSION['user_id'])`, no `checkPermission('registration_records')`, and no CSRF validation before action dispatch.

Possible attack or failure scenario:
- POST `action=delete&id=123` deletes an application.
- POST `action=update_status&id=123&status=approved` changes an applicant state.
- POST `action=complete_enrollment` creates a student login and student profile, then updates the submission as approved.

Impact: Unauthorized admission approvals/rejections, applicant PII disclosure, deletion of admission records, unauthorized student account creation, and audit trail pollution.

Evidence from the code:
- `student_management/student_admissions.php:13-14` enters action handling on `isset($_POST['action'])`.
- `student_management/student_admissions.php:21-33` updates submission status.
- `student_management/student_admissions.php:72-83` deletes submissions.
- `student_management/student_admissions.php:92-101` returns submission data.
- `student_management/student_admissions.php:245-307` creates user/student records and marks approval.

Recommended fix: Add a central guard before action handling and page rendering: require login, block students, require `registration_records` or a dedicated admissions permission, require POST CSRF for all mutations and sensitive reads, and re-check institution ownership in every action.

Example secure implementation:

```php
if (empty($_SESSION['user_id']) || !checkPermission('registration_records')) {
    http_response_code(403);
    exit('Forbidden');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit('Invalid CSRF token');
}
```

Related files/workflows to review: `registration_builder.php`, `api/export_attachments.php`, `api/view_attachment.php`, admission approval emails, student account creation.

### SA-CRIT-003: Registration form builder is directly mutable without login, permission, or CSRF

Severity: Critical  
Category / CWE: CWE-306 Missing Authentication, CWE-862 Missing Authorization, CWE-352 CSRF  
Affected file(s): `student_management/registration_builder.php`  
Location: startup lines 1-13; action handlers from line 14 onward

Description: The registration form builder claims “Only institution admins/staff can manage registration form,” but there is no login or permission enforcement before POST actions.

Why it is a problem: An unauthenticated or low-privilege requester can modify the public admissions form schema, add malicious fields, alter required fields, or disrupt admissions.

Technical/root-cause analysis: The file calls `requireInstitutionApproval($conn)` and then dispatches `$_POST['action']`. It does not call `checkPermission('registration_form')`, does not verify `$_SESSION['user_id']`, and no CSRF check appears before `add_step`, `add_field`, or `update_field`.

Possible attack or failure scenario: An attacker posts `action=add_field` with a misleading field name/label, causing all future applicants to submit attacker-defined data or bypass required business fields.

Impact: Admissions data corruption, applicant privacy exposure, broken workflows, and possible downstream SQL/XSS risks if malicious field names are consumed elsewhere.

Evidence from the code:
- `student_management/registration_builder.php:6` comment says this is an admin/staff function.
- `student_management/registration_builder.php:7-8` only checks institution approval.
- `student_management/registration_builder.php:14-31` handles `add_step`.
- `student_management/registration_builder.php:34-63` handles `add_field`.
- `student_management/registration_builder.php:66-80` starts `update_field`.

Recommended fix: Require `$_SESSION['user_id']`, block students, require `checkPermission('registration_form')`, and enforce CSRF before all POST actions.

Related files/workflows to review: `registration-portal/index.php`, `registration-portal/api/register.php`, admissions export/import, form field rendering.

### SA-CRIT-004: Admit card and ID card builders allow unauthenticated configuration changes

Severity: Critical  
Category / CWE: CWE-306 Missing Authentication, CWE-862 Missing Authorization, CWE-352 CSRF  
Affected file(s): `student_management/admit_card_builder.php`, `student_management/id_card_builder.php`  
Location: `admit_card_builder.php` lines 1-36, 38-120; `id_card_builder.php` lines 1-13 and runtime schema/config section

Description: Card designer modules load institution configuration and handle POST configuration changes without requiring a logged-in admin or checking granular permissions.

Why it is a problem: Public or low-privilege users can alter official admit card/ID card templates, labels, colors, instructions, signatures, and displayed fields.

Technical/root-cause analysis: Both files call `requireInstitutionApproval()` and module enablement checks, but module enablement is not authentication. `admit_card_builder.php` handles `reset_to_default` and `save_config` POSTs without CSRF. `id_card_builder.php` similarly begins config/table setup without a visible login/permission guard.

Possible attack or failure scenario: An attacker changes admit card instructions or ID card terms/signature paths, causing official documents to contain fraudulent or disruptive information.

Impact: Credential/document integrity compromise, reputational damage, student verification issues, and administrative disruption.

Evidence from the code:
- `student_management/admit_card_builder.php:5-10` checks only institution/module state.
- `student_management/admit_card_builder.php:35-72` processes `reset_to_default`.
- `student_management/admit_card_builder.php:75-120` processes `save_config`.
- `student_management/id_card_builder.php:6-12` checks only institution/module state.

Recommended fix: Add server-side guards to both modules: require `id_card_builder` or `admit_card_builder` permission, require POST CSRF, and restrict uploads to validated images with ownership-bound storage.

Related files/workflows to review: `id_card_print.php`, `print_admit_card.php`, card signature upload handling, document verification links.

---

## High

### SA-HIGH-001: Production secrets and encryption keys are committed in webroot

Severity: High  
Category / CWE: CWE-798 Hardcoded Credentials, CWE-312 Cleartext Storage of Sensitive Information  
Affected file(s): `.env`, `connection/db_config.php`, `includes/license_helper.php`  
Location: `.env` lines 23, 29, 32; fallback keys in `db_config.php:59`, `license_helper.php:24`

Description: The repository contains live secrets including SMTP password, Google OAuth client secret, and `APP_KEY`. The application also falls back to a static encryption key if env keys are absent.

Why it is a problem: Anyone with repository or backup access can send email through the SMTP account, impersonate OAuth configuration, decrypt locally encrypted values/backups if the key is reused, and forge HMAC-based addon/license state.

Technical/root-cause analysis: `.env` is stored directly under the webroot and tracked in the working tree. `APP_ENCRYPTION_KEY` falls back to `SA_FALLBACK_KEY_2025`.

Possible attack or failure scenario: A leaked repo zip exposes `MAIL_PASS` and `GOOGLE_CLIENT_SECRET`; attacker uses SMTP for phishing or abuses OAuth credentials. If `.env` is missing in another deployment, encrypted data and backup protection fall back to a known public key.

Impact: Credential compromise, data decryption risk, email abuse, OAuth abuse, backup compromise.

Evidence from the code:
- `.env:23` contains `MAIL_PASS=...`.
- `.env:29` contains `GOOGLE_CLIENT_SECRET=...`.
- `.env:32` contains `APP_KEY=...`.
- `connection/db_config.php:59` and `includes/license_helper.php:24` use `SA_FALLBACK_KEY_2025`.

Recommended fix: Rotate all exposed credentials immediately. Remove `.env` from git history if this is a real repo. Store secrets outside webroot or in deployment secret storage. Fail closed if `APP_KEY` is missing.

Related files/workflows to review: backups, installer-generated `.env`, Google Drive integration, SMTP/email service.

### SA-HIGH-002: Hardcoded superadmin email overrides session role

Severity: High  
Category / CWE: CWE-266 Incorrect Privilege Assignment, CWE-269 Improper Privilege Management  
Affected file(s): `includes/session_config.php`  
Location: lines 35-38

Description: Any session whose email equals `aniqueali000@gmail.com` is forced to `institution_admin`.

Why it is a problem: Authorization should be derived from trusted database role assignments, not a hardcoded email. If that email account is created, recovered, or compromised, it receives institution-admin privileges regardless of stored role.

Technical/root-cause analysis: Global session bootstrap mutates `$_SESSION['role']` on every request before authorization checks run.

Possible attack or failure scenario: An attacker obtains or creates a user with that email, logs in, and is upgraded to `institution_admin`, bypassing role management and audit expectations.

Impact: Full institution administration, privilege escalation, unauthorized access to staff/student/finance modules.

Evidence from the code:
- `includes/session_config.php:35` comment: “INSTANT OVERRIDE FOR SUPERADMIN”.
- `includes/session_config.php:36-37` checks the email and assigns `institution_admin`.

Recommended fix: Remove this override. Manage superadmins in the database with immutable role constraints and audited elevation workflows.

Related files/workflows to review: login role assignment, staff management, role management, audit logs.

### SA-HIGH-003: Registration upload path has SQL injection through multipart field names

Severity: High  
Category / CWE: CWE-89 SQL Injection  
Affected file(s): `registration-portal/api/register.php`  
Location: file loop lines 90-104

Description: Payment proof filename is interpolated directly into SQL. The filename includes `$key`, the multipart field name controlled by the requester.

Why it is a problem: Prepared statements are used elsewhere in the same file, but this one update bypasses parameter binding.

Technical/root-cause analysis: `$fileName = $refId . '_' . $key . '.' . $ext`; then `$conn->query("UPDATE reg_submissions SET payment_proof = '$fileName' WHERE id = $submissionId")`. Multipart field names can be crafted by a client and are not restricted to safe identifiers.

Possible attack or failure scenario: A crafted upload field name containing a quote and SQL fragment alters the payment proof update or causes SQL errors that leak behavior.

Impact: Registration data tampering, SQL error exposure, possible broader SQL injection depending on MySQL settings and driver behavior.

Evidence from the code:
- `registration-portal/api/register.php:90` iterates `foreach ($_FILES as $key => $file)`.
- `registration-portal/api/register.php:98` builds `$fileName` with `$key`.
- `registration-portal/api/register.php:104` interpolates `$fileName` into SQL.

Recommended fix: Whitelist field names and use a prepared statement for the payment proof update.

Example secure implementation:

```php
if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $key)) {
    continue;
}
$stmt = $conn->prepare("UPDATE reg_submissions SET payment_proof = ? WHERE id = ?");
$stmt->bind_param("si", $fileName, $submissionId);
$stmt->execute();
```

Related files/workflows to review: registration form builder field names, applicant attachment display, admissions enrollment.

### SA-HIGH-004: Global messenger endpoint lacks CSRF and permission checks

Severity: High  
Category / CWE: CWE-862 Missing Authorization, CWE-352 CSRF  
Affected file(s): `student_management/api/send_custom_sms.php`, `student_management/index.php`  
Location: API auth check line 8; request inputs lines 17-20 and 57-58; frontend caller omits CSRF

Description: The endpoint only checks that a user is logged in. It does not require `announcements`, `sms_monitoring`, or another messaging permission, and it does not validate CSRF.

Why it is a problem: Any authenticated account, including a student if they can hit the endpoint, can send or queue SMS/WhatsApp/email messages from the institution context. A malicious site can also trigger POSTs from a logged-in browser.

Technical/root-cause analysis: `send_custom_sms.php` accepts `phone`, `message`, `mode`, `email`, and `subject` from POST and directly sends/queues messages after only `isset($_SESSION['user_id'])`.

Possible attack or failure scenario: A student account sends abusive SMS/email to arbitrary recipients or a CSRF page makes an admin browser send a message.

Impact: Financial SMS costs, phishing/spam, reputation damage, privacy breach, polluted communication logs.

Evidence from the code:
- `student_management/api/send_custom_sms.php:8-10` only requires login.
- `student_management/api/send_custom_sms.php:17-20` reads message targets/content.
- `student_management/api/send_custom_sms.php:57-58` reads arbitrary email recipient/subject.

Recommended fix: Require POST CSRF and `checkPermission('announcements') || checkPermission('sms_monitoring')`. Validate recipient ownership when `student_id` is provided, and rate-limit per user/institution.

Related files/workflows to review: global compose SMS modal in `student_management/index.php`, `sms_queue`, `sms_worker.php`.

### SA-HIGH-005: Debug schema endpoint is unauthenticated

Severity: High  
Category / CWE: CWE-200 Information Exposure, CWE-306 Missing Authentication  
Affected file(s): `student_management/api/debug_students_table.php`  
Location: lines 1-5

Description: The debug endpoint prints all columns and types from the `students` table without requiring login.

Why it is a problem: Schema disclosure helps attackers craft SQLi/IDOR payloads and reveals sensitive fields stored for students.

Technical/root-cause analysis: The file only includes the DB config and runs `SHOW COLUMNS FROM students`.

Possible attack or failure scenario: Attacker requests `/student_management/api/debug_students_table.php` and gets the student table schema.

Impact: Reconnaissance, privacy risk, easier exploitation of other flaws.

Evidence from the code:
- `student_management/api/debug_students_table.php:2` includes DB config.
- `student_management/api/debug_students_table.php:3` runs `SHOW COLUMNS FROM students`.
- No session or permission check exists in the file.

Recommended fix: Delete this endpoint. If debugging is needed, make it CLI-only or restrict to `super_admin` in development only.

Related files/workflows to review: other debug files such as `sms_debug.php`, logs under settings, deployment cleanup.

### SA-HIGH-006: Addon installer permits PHP/code deployment after weak archive validation

Severity: High  
Category / CWE: CWE-434 Unrestricted Upload of File with Dangerous Type, CWE-494 Download/Install of Code Without Integrity Check  
Affected file(s): `student_management/settings/install_addon.php`  
Location: extraction lines 45-57, command fallbacks lines 64-82, final copy line 133, recursive copy lines 150-158

Description: Users with `module_management` can upload a signed zip that is extracted and recursively copied into `student_management/addons`. The sanitizer removes executable extensions but does not block PHP/web-executable files or enforce a strict manifest file list.

Why it is a problem: A compromised `APP_KEY` or privileged account can install arbitrary web-accessible PHP under the application. Because `APP_KEY` is committed in `.env`, the HMAC package signature is not a strong trust boundary in this repo state.

Technical/root-cause analysis: The archive is only checked for `..` in filenames and manifest HMAC of `module|institution_id`. It then copies all remaining files except a small extension denylist (`exe`, `bat`, `cmd`, `sh`, `vbs`, `com`).

Possible attack or failure scenario: An attacker with module-management access or leaked `APP_KEY` uploads an addon containing `addons/sms_pro/backdoor.php`, then requests it via the web server.

Impact: Remote code execution, persistence, data theft.

Evidence from the code:
- `install_addon.php:57` extracts zip content.
- `install_addon.php:64-82` falls back to `tar`/PowerShell extraction.
- `install_addon.php:126-130` only deletes a few executable extensions.
- `install_addon.php:133` recursively copies extracted content into addons.

Recommended fix: Do not support arbitrary addon zip installation in production unless packages are signed with an offline private key. Enforce a manifest allowlist of exact paths and extensions, block `.php`, `.phtml`, `.htaccess`, and scripts, and store addon assets outside executable paths.

Related files/workflows to review: `student_management/addons`, plugin packaging, module loader, web server execution settings.

---

## Medium

### SA-MED-001: License verification fails open when license server is unreachable

Severity: Medium  
Category / CWE: CWE-703 Improper Check or Handling of Exceptional Conditions  
Affected file(s): `includes/license_helper.php`  
Location: lines 39, 188, 230

Description: If remote license checks fail because of network/server errors, the helper returns `true` for normal requests.

Why it is a problem: Licensing is a business-control boundary. Failing open allows unlicensed or blocked installations to continue operating during outages or deliberate egress blocking.

Technical/root-cause analysis: `private static $FAIL_SOFT = true`; remote verification returns this value on curl/HTTP failure for non-sync checks.

Possible attack or failure scenario: A user blocks outbound access to the license server, preventing validation while the app continues to run.

Impact: Revenue/licensing bypass and inability to enforce blocked licenses reliably.

Evidence from the code:
- `includes/license_helper.php:39` sets fail-soft to true.
- `includes/license_helper.php:188` returns fail-soft on curl/HTTP failure.
- `includes/license_helper.php:230` returns fail-soft for invalid server response in non-sync context.

Recommended fix: Fail closed for blocked/expired local status and after a short grace period for network failures. Cache signed successful validations with expiry.

Related files/workflows to review: installer activation, license status UI, deployment environment network policy.

### SA-MED-002: OAuth gateway allows localhost return URLs in production

Severity: Medium  
Category / CWE: CWE-601 Open Redirect, CWE-346 Origin Validation Error  
Affected file(s): `api/oauth_gateway.php`  
Location: allowlist logic lines 43-45

Description: The OAuth gateway explicitly allows `localhost` and `127.0.0.1` return hosts, even when an app URL/current host is otherwise enforced.

Why it is a problem: In production, OAuth authorization codes can be redirected to local loopback URLs supplied by an attacker, enabling code interception in some user/browser environments.

Technical/root-cause analysis: The host validation accepts `$targetHost === 'localhost' || $targetHost === '127.0.0.1'` as allowed in both configured and fallback modes.

Possible attack or failure scenario: Attacker initiates OAuth with `return_url=http://localhost:.../capture`; the victim authorizes, and the gateway redirects the Google code to the loopback URL.

Impact: Google Drive authorization code leakage and account connection confusion.

Evidence from the code:
- `api/oauth_gateway.php:20` reads user-supplied `return_url`.
- `api/oauth_gateway.php:43-45` allows localhost/127.0.0.1.
- `api/oauth_gateway.php:109-120` appends `code` to the return URL and redirects.

Recommended fix: Allow localhost only in explicit development mode. In production, enforce exact registered hosts and store OAuth state server-side.

Related files/workflows to review: Google Drive adapter, backup Google Drive connection, environment `APP_URL`.

### SA-MED-003: CSP still permits inline scripts and styles

Severity: Medium  
Category / CWE: CWE-79 XSS Defense Weakness, CWE-693 Protection Mechanism Failure  
Affected file(s): `includes/security_headers.php`, `includes/session_config.php`  
Location: `security_headers.php` lines 16-17; nonce setup comment in `session_config.php:135`

Description: The global CSP includes `'unsafe-inline'` for scripts and styles, despite session code initializing CSP nonces.

Why it is a problem: Inline script execution makes stored/reflected XSS more damaging. This ERP renders many database-controlled labels, names, comments, and messages across admin/student pages.

Technical/root-cause analysis: `security_headers.php` builds `script-src 'self' 'unsafe-inline' ...` and `style-src 'self' 'unsafe-inline' ...`. The nonce generated in session config is not used in the CSP header.

Possible attack or failure scenario: If an attacker injects `<script>` into a poorly escaped field, the browser policy allows it.

Impact: Account takeover, data exfiltration, CSRF token theft from DOM, unauthorized admin actions.

Evidence from the code:
- `includes/security_headers.php:16` permits inline scripts.
- `includes/security_headers.php:17` permits inline styles.
- `includes/session_config.php:135` says nonce setup should allow removal of unsafe-inline, but the header still includes it.

Recommended fix: Add `nonce-...` to CSP and remove `'unsafe-inline'` after migrating inline scripts. For legacy pages, use a staged `Content-Security-Policy-Report-Only` rollout.

Related files/workflows to review: dynamic module HTML, registration builder field rendering, admissions modals, toast rendering.

### SA-MED-004: Public registration status endpoint discloses applicant email/name by reference ID

Severity: Medium  
Category / CWE: CWE-200 Information Exposure, CWE-359 Exposure of Private Personal Information  
Affected file(s): `registration-portal/api/check_status.php`, `registration-portal/verify.php`  
Location: `check_status.php` lines 10-55; `verify.php` lines 4-24 and approved display section

Description: Anyone with a reference ID can retrieve applicant name, email, status, payment status, and session information.

Why it is a problem: Reference IDs are short (`SA-` plus 6 hex-like characters in `register.php`) and are treated as bearer secrets. They are printed/sent to applicants and may be guessable or leak through screenshots/emails.

Technical/root-cause analysis: `check_status.php` requires only `ref_id`, fetches all `reg_submission_data`, and returns email/name. No rate limit, secondary verification, or CAPTCHA is present.

Possible attack or failure scenario: Attacker enumerates or collects reference IDs and queries applicant status and contact data.

Impact: Applicant PII leakage and admissions privacy breach.

Evidence from the code:
- `registration-portal/api/check_status.php:10` reads `ref_id`.
- `registration-portal/api/check_status.php:36-47` maps name/email fields.
- `registration-portal/api/check_status.php:49-62` returns the data.
- `registration-portal/verify.php:4-24` similarly loads record details by reference ID.

Recommended fix: Increase reference entropy, rate-limit status checks, require an additional applicant secret such as email/phone DOB, and return minimal status by default.

Related files/workflows to review: registration confirmation email, admit card print links, applicant portal UI.

---

## Low

### SA-LOW-001: Backup restore extracts archives without path traversal validation

Severity: Low  
Category / CWE: CWE-22 Path Traversal  
Affected file(s): `includes/BackupEngine.php`  
Location: restore extraction lines 547 and 650

Description: `BackupEngine::restoreBackup()` extracts the main backup zip and nested uploads zip without validating each archive entry path.

Why it is a problem: If an attacker can place or select a malicious backup archive, `ZipArchive::extractTo()` may write unexpected paths depending on zip entry names and platform behavior.

Technical/root-cause analysis: Addon installation checks filenames for `..`, but backup restore does not perform equivalent validation before extraction.

Possible attack or failure scenario: A malicious `.slbackup` or `.zip` containing traversal entries overwrites application files during restore.

Impact: File overwrite, possible code execution if a PHP file is placed in a web-executable path.

Evidence from the code:
- `includes/BackupEngine.php:547` extracts main archive to restore temp folder.
- `includes/BackupEngine.php:650` extracts uploads zip to registration uploads.

Recommended fix: Before extraction, iterate archive entries and reject absolute paths, drive letters, `..`, null bytes, symlinks, and disallowed extensions.

Related files/workflows to review: `system_backups.php` restore action, backup upload/import features if added later, Google Drive restore path.

---

## Informational

### SA-INFO-001: Runtime migrations and schema changes occur during normal requests

Severity: Informational  
Category / CWE: Operational Risk / Availability  
Affected file(s): `includes/app_context.php`, `student_management/id_card_builder.php`, `student_management/admit_card_builder.php`, `includes/SecurityHelper.php`  
Location: examples include `app_context.php` ALTERs, `id_card_builder.php` table/ALTER sequence, `SecurityHelper.php::ensureLoginTable()`

Description: Several request paths create or alter tables during normal user requests.

Why it is a problem: Runtime DDL can lock tables, fail under restricted DB users, produce partial schema states, and make deployments unpredictable.

Technical/root-cause analysis: The app mixes migrations with page execution and helper methods.

Possible attack or failure scenario: A regular page load triggers ALTER TABLE under load, causing slow requests or DB errors.

Impact: Availability and reliability risk, harder rollback and auditability.

Evidence from the code:
- `includes/app_context.php` performs `ALTER TABLE users ADD COLUMN IF NOT EXISTS ...`.
- `student_management/id_card_builder.php` creates and alters `id_card_configs` during page load.
- `includes/SecurityHelper.php::ensureLoginTable()` creates/alters `login_attempts`.

Recommended fix: Move all DDL into versioned migrations run by installer/deployment tooling. Runtime code should assume schema exists and fail with actionable errors.

Related files/workflows to review: `includes/migrations`, installer schema files, deployment process.
