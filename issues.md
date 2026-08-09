# ScholarAIMS Security and Logic Audit - Current Issues

Audit refresh date: 2026-08-10

This file documents the issues that are still confirmed or strongly supported by the current codebase state. Several earlier findings have already been fixed and are listed separately at the end so they are not confused with active defects.

## Summary

- Total active issues found: 5
- Critical: 0
- High: 0
- Medium: 4
- Low: 1
- Informational: 0
- Inline handler scan: 0 PHP/HTML inline event-handler attributes found with `rg "\son[a-z]+\s*=|onclick=|onchange=|onsubmit=|onkeyup="`.

Most dangerous remaining vulnerabilities:

- Hardcoded email-based role escalation in the global session bootstrap.
- Secret/key material present inside the project tree.
- Public registration flow uses global tenant/session queries instead of institution-scoped context.
- Public upload flow relies on file extension only and stores files under a web-accessible directory.
- Account/security POST flows in `auth/` lack CSRF validation.

Most important business-logic risks:

- A registration can be attached to the wrong active session/institution in a multi-tenant deployment.
- Duplicate applicant checks are global, so one institution can block another institution's applicant by email.
- License revocation is not checked on every request because local validation can be trusted for up to one hour.

Highest-risk modules:

- `includes/session_config.php`
- `registration-portal/api/register.php`
- `auth/`
- `includes/license_helper.php`
- `student_management/settings/install_addon.php`

---

## High Severity

### SA-HIGH-001 - Hardcoded Email Grants Institution Admin Role

1. Issue ID: SA-HIGH-001
2. Issue title: Hardcoded email-based role escalation
3. Severity: High
4. Category / CWE: CWE-266 Incorrect Privilege Assignment; CWE-269 Improper Privilege Management
5. Affected file(s): `includes/session_config.php`
6. Exact function, endpoint, or relevant line/location: Global session bootstrap, lines 37-38
7. Description: The session bootstrap forcefully sets `$_SESSION['role'] = 'institution_admin'` whenever the logged-in email equals a hardcoded address.
8. Why it is a problem: Role should come from trusted database authorization state, not from a hardcoded email comparison in a shared include.
9. Technical/root-cause analysis: `session_config.php` is required by many protected endpoints. Any special-case role assignment here affects the entire application.
10. Possible attack or failure scenario: If this email account is compromised, reassigned, mistakenly created in another tenant, or spoofed through a session/data bug, the account receives institution admin privileges regardless of normal role configuration.
11. Impact: Unauthorized access to admin modules, student/staff records, finance settings, permissions, and operational controls.
12. Evidence from the code:

```php
// includes/session_config.php:37-38
if (isset($_SESSION['email']) && $_SESSION['email'] === 'aniqueali000@gmail.com') {
    $_SESSION['role'] = 'institution_admin';
}
```

13. Recommended fix: Remove the hardcoded override completely. Resolve roles only from the users/roles tables and permission assignments.
14. Example secure implementation or remediation guidance:

```php
$stmt = $conn->prepare('SELECT role FROM users WHERE id = ? AND institution_id = ? LIMIT 1');
$stmt->bind_param('ii', $_SESSION['user_id'], $_SESSION['institution_id']);
$stmt->execute();
$_SESSION['role'] = $stmt->get_result()->fetch_assoc()['role'] ?? 'staff';
```

15. Related files/workflows that should also be reviewed: `includes/app_context.php`, `checkPermission()`, staff management, role management, login/session regeneration.

---

### SA-HIGH-002 - Secret and Key Material Exists Inside the Project Tree

1. Issue ID: SA-HIGH-002
2. Issue title: Application secrets and license HMAC key are stored in code/webroot
3. Severity: High
4. Category / CWE: CWE-798 Use of Hard-coded Credentials; CWE-312 Cleartext Storage of Sensitive Information
5. Affected file(s): `.env`, `includes/license_helper.php`, `connection/db_config.php`
6. Exact function, endpoint, or relevant line/location: `.env:33`, `includes/license_helper.php:16`, `connection/db_config.php:58-63`
7. Description: Key material is present in files under the project directory, including `APP_KEY` in `.env` and a static license HMAC secret in `license_helper.php`.
8. Why it is a problem: If the web server, backup, repository, or file manager exposes these files, attackers can decrypt/sign application data or forge license verification tokens.
9. Technical/root-cause analysis: The code uses environment variables when available, but the environment file itself lives in the deployable project tree. The license helper also embeds a static secret directly in PHP source.
10. Possible attack or failure scenario: An attacker obtains `.env` or source code from misconfigured hosting, backup archives, debug tools, or repository access, then uses the keys to forge local license storage or decrypt protected values.
11. Impact: License bypass, secret compromise, lateral compromise of integrations, and loss of trust in encrypted local state.
12. Evidence from the code:

```php
// includes/license_helper.php:16
private static $secret_key = '...';

// connection/db_config.php:58-63
if (!defined('APP_ENCRYPTION_KEY')) {
    $appKey = $_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: '';
    define('APP_ENCRYPTION_KEY', $appKey);
}
```

13. Recommended fix: Move secrets outside the webroot and repository. Inject them through server environment variables or a protected deployment secret manager.
14. Example secure implementation or remediation guidance:

```php
$secret = getenv('LICENSE_HMAC_SECRET');
if (!$secret || strlen($secret) < 32) {
    throw new RuntimeException('Missing license signing secret');
}
```

15. Related files/workflows that should also be reviewed: `.htaccess`, deployment scripts, backups, `license_server/`, `includes/BackupEngine.php`, hosting file manager permissions.

---

### SA-HIGH-003 - Auth and Account Security POST Flows Lack CSRF Tokens

1. Issue ID: SA-HIGH-003
2. Issue title: Login, password reset, OTP, and 2FA forms do not validate CSRF tokens
3. Severity: High
4. Category / CWE: CWE-352 Cross-Site Request Forgery
5. Affected file(s): `auth/login.php`, `auth/reset_pass.php`, `auth/verify_reset_otp.php`, `auth/new_password.php`, `auth/setup_2fa.php`, `auth/verify_2fa.php`
6. Exact function, endpoint, or relevant line/location: POST handlers at `auth/login.php:25`, `auth/reset_pass.php:17`, `auth/verify_reset_otp.php:20`, `auth/new_password.php:16`, `auth/setup_2fa.php:37`, `auth/verify_2fa.php:13`
7. Description: Multiple authentication and account-security endpoints process POST requests without checking a CSRF token.
8. Why it is a problem: Attackers can cause a victim browser to submit account-security actions, increasing the risk of login CSRF, reset flow abuse, 2FA disable attempts, or unwanted verification submissions.
9. Technical/root-cause analysis: Protected application modules now commonly use `$_SESSION['csrf_token']` and `hash_equals`, but the `auth/` flows have not been brought to the same baseline.
10. Possible attack or failure scenario: A signed-in user visits a malicious page that auto-submits a POST to disable or alter 2FA setup state, or triggers reset/OTP attempts against a target account.
11. Impact: Account workflow abuse, noisy reset/OTP events, possible account takeover support paths, and weaker 2FA protection.
12. Evidence from the code:

```php
// auth/setup_2fa.php:37-39
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['enable'])) {
        $code = trim($_POST['code']);
```

13. Recommended fix: Add a CSRF token to every auth form and validate with `hash_equals` before processing POST state.
14. Example secure implementation or remediation guidance:

```php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        exit('Invalid CSRF token');
    }
}
```

15. Related files/workflows that should also be reviewed: `includes/session_config.php`, reset-token expiry, OTP rate limiting, 2FA backup/recovery flows.

---

### SA-HIGH-004 - Public Registration Uses Global Session and Institution Queries

1. Issue ID: SA-HIGH-004
2. Issue title: Registration submission is not scoped to the current institution/domain
3. Severity: High
4. Category / CWE: CWE-639 Authorization Bypass Through User-Controlled Key; CWE-284 Improper Access Control
5. Affected file(s): `registration-portal/api/register.php`
6. Exact function, endpoint, or relevant line/location: `registration-portal/api/register.php:19`, `registration-portal/api/register.php:27`
7. Description: The public registration API picks the first active academic session and first institution globally instead of deriving the institution from the current portal/domain/context.
8. Why it is a problem: In a multi-tenant ERP, public submissions must be bound to the correct institution. Global `LIMIT 1` queries can attach applications to the wrong tenant.
9. Technical/root-cause analysis: The endpoint includes `session_config.php`, but it does not call a portal-specific institution resolver before selecting session/payment settings.
10. Possible attack or failure scenario: A hosted domain for Institution B submits an applicant, but the database's first active session belongs to Institution A. The applicant then appears under Institution A's admissions workflow.
11. Impact: Data leakage, incorrect admission records, broken payment requirements, wrong fee amount, and cross-tenant business corruption.
12. Evidence from the code:

```php
// registration-portal/api/register.php:19
$sessionRes = $conn->query("SELECT id FROM academic_sessions WHERE is_active = 1 LIMIT 1");

// registration-portal/api/register.php:27
$instRes = $conn->query("SELECT registration_fee, enable_registration_payment FROM institutions LIMIT 1");
```

13. Recommended fix: Resolve institution from the registration portal context and query only rows for that institution.
14. Example secure implementation or remediation guidance:

```php
$institution = resolveRegistrationInstitution($conn, $_SERVER['HTTP_HOST']);
$stmt = $conn->prepare('SELECT id FROM academic_sessions WHERE institution_id = ? AND is_active = 1 LIMIT 1');
$stmt->bind_param('i', $institution['id']);
```

15. Related files/workflows that should also be reviewed: registration landing page, admission review, payment settings, `student_management/student_admissions.php`, custom-domain routing.

---

### SA-HIGH-005 - Public Registration Uploads Validate Extension Only

1. Issue ID: SA-HIGH-005
2. Issue title: Uploaded applicant files are accepted by extension without MIME/content validation or size limits
3. Severity: High
4. Category / CWE: CWE-434 Unrestricted Upload of File with Dangerous Type
5. Affected file(s): `registration-portal/api/register.php`, `registration-portal/uploads/`
6. Exact function, endpoint, or relevant line/location: Upload directory creation at lines 71-73; allowed extensions and move at lines 89-106
7. Description: Applicant uploads are allowed based on filename extension only. There is no `finfo` MIME validation, file-size limit, malware/content scanning, or per-field upload policy.
8. Why it is a problem: Attackers can upload spoofed content with allowed extensions, oversized files, or malicious documents. The upload directory is web-accessible.
9. Technical/root-cause analysis: The code trusts `pathinfo($file['name'], PATHINFO_EXTENSION)` and immediately calls `move_uploaded_file`.
10. Possible attack or failure scenario: A malicious file named `proof.pdf` or `photo.jpg` is uploaded with active content or a huge payload, then later viewed/downloaded by staff.
11. Impact: Stored malicious content, browser/plugin exploitation risk, storage exhaustion, backup bloat, and malware exposure to staff.
12. Evidence from the code:

```php
// registration-portal/api/register.php:89-106
$allowedExtensions = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx', 'webp'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if (!in_array($ext, $allowedExtensions)) {
    continue;
}
move_uploaded_file($file['tmp_name'], $targetPath);
```

13. Recommended fix: Enforce max file size, per-field allowed MIME types, `finfo` validation, randomized filenames, and store uploads outside webroot or serve through an authorization-checking controller.
14. Example secure implementation or remediation guidance:

```php
$maxBytes = 5 * 1024 * 1024;
if ($file['size'] > $maxBytes) {
    throw new RuntimeException('File too large');
}
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file['tmp_name']);
$allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
if (!isset($allowed[$mime])) {
    throw new RuntimeException('Invalid file type');
}
$fileName = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
```

15. Related files/workflows that should also be reviewed: `student_management/api/view_attachment.php`, `student_management/api/export_attachments.php`, backup upload restore, admission detail preview.

---

## Medium Severity

### SA-MED-001 - Content Security Policy Still Allows Unsafe Inline Execution Surface

1. Issue ID: SA-MED-001
2. Issue title: CSP keeps `unsafe-inline` for script attributes and styles
3. Severity: Medium
4. Category / CWE: CWE-79 Cross-Site Scripting Defense-in-Depth Weakness
5. Affected file(s): `includes/security_headers.php`
6. Exact function, endpoint, or relevant line/location: CSP construction at lines 44-47
7. Description: Inline event handlers have been removed from PHP/HTML files, but the CSP still includes `script-src-attr 'unsafe-inline'`, `style-src 'unsafe-inline'`, and `style-src-attr 'unsafe-inline'`.
8. Why it is a problem: CSP should now be tightened to make future XSS harder. Leaving unsafe inline allowances weakens the protection gained by removing inline handlers.
9. Technical/root-cause analysis: The project now injects nonces into `<script>` and `<style>` tags, but attribute-level inline JavaScript is still allowed.
10. Possible attack or failure scenario: A future HTML injection bug adds an `onclick` or similar event attribute that executes because `script-src-attr` still allows inline attributes.
11. Impact: Reduced XSS blast-radius protection and higher risk from future template bugs.
12. Evidence from the code:

```php
// includes/security_headers.php:44-47
$csp .= "script-src 'self' 'nonce-{$cspNonce}' ...; ";
$csp .= "script-src-attr 'unsafe-inline'; ";
$csp .= "style-src 'self' 'unsafe-inline' 'nonce-{$cspNonce}' ...; ";
$csp .= "style-src-attr 'unsafe-inline'; ";
```

13. Recommended fix: Change `script-src-attr` to `'none'`. Gradually remove inline style attributes or add a temporary, documented style migration plan.
14. Example secure implementation or remediation guidance:

```php
$csp .= "script-src-attr 'none'; ";
$csp .= "style-src 'self' 'nonce-{$cspNonce}' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com; ";
```

15. Related files/workflows that should also be reviewed: all templates with `style=""`, dynamic HTML insertion in JavaScript, toast/modal helpers.

---

### SA-MED-002 - Duplicate Registration Email Check Is Global

1. Issue ID: SA-MED-002
2. Issue title: Applicant email uniqueness is checked across all institutions/sessions
3. Severity: Medium
4. Category / CWE: CWE-200 Information Exposure; CWE-840 Business Logic Error
5. Affected file(s): `registration-portal/api/register.php`
6. Exact function, endpoint, or relevant line/location: Duplicate email check at lines 33-46
7. Description: The duplicate email query checks `reg_submission_data` globally and does not filter by institution or active registration session.
8. Why it is a problem: The same applicant email may legitimately apply to different institutions, sessions, or programs. A global duplicate check can leak that an email already exists and block valid submissions.
9. Technical/root-cause analysis: The duplicate query joins `reg_submissions`, but does not join `academic_sessions` with an institution filter.
10. Possible attack or failure scenario: An attacker submits known email addresses and receives a duplicate response, confirming those people applied before. A real applicant is blocked because their email exists in another tenant.
11. Impact: Privacy leakage and lost/blocked registrations.
12. Evidence from the code:

```php
// registration-portal/api/register.php:35-37
$checkStmt = $conn->prepare("SELECT d.submission_id FROM reg_submission_data d
    JOIN reg_submissions s ON d.submission_id = s.id
    WHERE d.field_name = 'email' AND d.field_value = ?");
```

13. Recommended fix: Scope duplicate checks to the resolved institution and current academic session or explicitly define a unique policy by institution/session.
14. Example secure implementation or remediation guidance:

```php
WHERE d.field_name = 'email'
  AND d.field_value = ?
  AND s.session_id = ?
```

15. Related files/workflows that should also be reviewed: admission status lookup, student enrollment, registration builder custom fields.

---

### SA-MED-003 - Add-on Installer Has Weak Package Hardening Controls

1. Issue ID: SA-MED-003
2. Issue title: Signed add-on ZIP installation lacks size/count limits and relies on shared app key signing
3. Severity: Medium
4. Category / CWE: CWE-347 Improper Verification of Cryptographic Signature; CWE-409 Improper Handling of Highly Compressed Data
5. Affected file(s): `student_management/settings/install_addon.php`
6. Exact function, endpoint, or relevant line/location: ZIP validation/extraction lines 50-64; HMAC verification lines 74-84; recursive copy lines 94-104
7. Description: The installer validates path traversal and dangerous extensions, but it does not enforce upload size, ZIP entry count, decompressed size, or a separate vendor signing key. It signs packages with `APP_ENCRYPTION_KEY`.
8. Why it is a problem: Admin-only add-on installation is still a sensitive supply-chain path. A large or highly compressed archive can exhaust resources, and using the general app key as a package signing key increases blast radius if that key leaks.
9. Technical/root-cause analysis: The code iterates entries for path/extension safety, extracts to temp, verifies manifest HMAC, deletes some extensions, then recursively copies all remaining files into `student_management/addons`.
10. Possible attack or failure scenario: A malicious or compromised admin uploads an oversized ZIP that consumes disk/CPU, or an attacker with `APP_KEY` signs a malicious package that writes allowed but unsafe client-side assets/configuration into the add-ons directory.
11. Impact: Denial of service, unauthorized add-on activation, and supply-chain compromise risk.
12. Evidence from the code:

```php
// student_management/settings/install_addon.php:79-84
$expected_sig = hash_hmac('sha256', $module_name . '|' . $inst_id, APP_ENCRYPTION_KEY);
if ($provided_sig !== $expected_sig) {
    rrmdir($extract_temp);
    die(json_encode(['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.']));
}
```

13. Recommended fix: Use a dedicated add-on signing public/private key pair, enforce archive size and decompressed size limits, cap file count, and keep add-on package contents outside executable paths unless explicitly needed.
14. Example secure implementation or remediation guidance:

```php
if ($zip->numFiles > 200) {
    throw new RuntimeException('Too many files in add-on package');
}
if ($_FILES['addon_zip']['size'] > 10 * 1024 * 1024) {
    throw new RuntimeException('Add-on package too large');
}
```

15. Related files/workflows that should also be reviewed: `student_management/settings/remove_addon.php`, `student_management/addons/`, module management permissions.

---

### SA-MED-004 - License Revocation Can Remain Locally Trusted for Up to One Hour

1. Issue ID: SA-MED-004
2. Issue title: Local license cache allows delayed enforcement of revoked licenses
3. Severity: Medium
4. Category / CWE: CWE-613 Insufficient Session Expiration / Revocation Delay
5. Affected file(s): `includes/license_helper.php`
6. Exact function, endpoint, or relevant line/location: Local validation and recheck decision at lines 121-143
7. Description: After a local license file validates and the session has been verified, the helper can return true without contacting the license server until the timestamp is older than one hour.
8. Why it is a problem: A revoked license may remain usable for the cache window. This is not as dangerous as fail-open, but it is still a revocation delay.
9. Technical/root-cause analysis: `validateLicense()` uses local encrypted storage and only calls `syncWithServer()` on forced sync, missing session verification, timestamp older than 3600 seconds, surprise check, or locally blocked state.
10. Possible attack or failure scenario: A license is revoked in the license server, but a local installation keeps operating until the next scheduled validation.
11. Impact: Delayed license enforcement and possible unauthorized continued use.
12. Evidence from the code:

```php
// includes/license_helper.php:135-143
if ($is_force_sync || !$session_verified || (time() - $last_verify > 3600) || $surprise_check || $is_locally_blocked) {
    if (!self::syncWithServer(...)) {
        return false;
    }
}
$_SESSION['license_verified'] = true;
return true;
```

13. Recommended fix: For admin/dashboard entry points, force server validation more frequently or use a shorter cache TTL. For offline tolerance, show a grace countdown and log the event.
14. Example secure implementation or remediation guidance:

```php
$ttl = 300; // 5 minutes for admin areas
if (time() - $last_verify > $ttl) {
    return self::syncWithServer($license_key, $email, $storage);
}
```

15. Related files/workflows that should also be reviewed: license activation, `license_server/api/verify-license.php`, deployment domain propagation override.

---

## Low Severity

### SA-LOW-001 - Attachment Viewer Allows Inline Rendering of User-Controlled Documents

1. Issue ID: SA-LOW-001
2. Issue title: Uploaded documents are served inline instead of attachment/download
3. Severity: Low
4. Category / CWE: CWE-79 Stored Content Rendering Risk; CWE-116 Improper Output Encoding
5. Affected file(s): `student_management/api/view_attachment.php`
6. Exact function, endpoint, or relevant line/location: MIME detection and response headers at lines 69-98
7. Description: The attachment viewer performs ownership checks, but then serves files with `Content-Disposition: inline`. This includes PDFs and office documents uploaded by applicants or staff.
8. Why it is a problem: Inline rendering increases the chance that browser/plugin content is opened in the app origin. It is safer to force download for non-image files or serve from an isolated files domain.
9. Technical/root-cause analysis: The endpoint calculates MIME type using `finfo`, maps common extensions, then always sets an inline content disposition.
10. Possible attack or failure scenario: A staff member previews an uploaded PDF/document containing active content or browser exploit content inside the application origin.
11. Impact: Lower-probability client-side exposure, phishing content presentation, and origin confusion.
12. Evidence from the code:

```php
// student_management/api/view_attachment.php:92-98
header("Content-Type: " . $mimeType);
header("Content-Disposition: inline; filename=\"" . htmlspecialchars($filename, ENT_QUOTES) . "\"");
readfile($filepath);
```

13. Recommended fix: Render images inline only. Force `attachment` for PDFs, office documents, and unknown MIME types. Add `X-Content-Type-Options: nosniff`.
14. Example secure implementation or remediation guidance:

```php
$inlineTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
$disposition = in_array($mimeType, $inlineTypes, true) ? 'inline' : 'attachment';
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
```

15. Related files/workflows that should also be reviewed: `registration-portal/api/register.php`, export attachments, admission details modal.

---

## Closed Since Earlier Audit

These were previously reported but no longer appear active in the current codebase:

- Public destructive `purge_attendance.php` endpoint: file/path no longer found in the project scan.
- `student_management/student_admissions.php` missing auth/permission/CSRF: current file requires `session_config.php`, calls `requireInstitutionApproval()`, checks `checkPermission('registration_records')`, and validates CSRF for POST.
- `student_management/registration_builder.php` missing auth/permission/CSRF: current file requires institution approval, checks `registration_form`, and validates CSRF.
- `student_management/admit_card_builder.php` and `student_management/id_card_builder.php` missing auth/permission/CSRF: current files now include institution approval, permission checks, and CSRF validation.
- SQL injection through registration upload field names: current `registration-portal/api/register.php` validates file field names and uses prepared statements for `payment_proof` and submission data.
- `student_management/api/send_custom_sms.php` missing CSRF/permission checks: current file validates session, CSRF, institution approval, and messaging permissions.
- `student_management/api/global_search.php` broad unauthenticated enumeration: current file requires session, blocks student role, and gates search categories by permissions.
- Backup ZIP path traversal during restore: current `includes/BackupEngine.php` validates ZIP paths before `extractTo()` for both main archive and uploads archive.
- License verification fail-open when server is unreachable: current `includes/license_helper.php` returns false on cURL/license-server failure.
- Inline event-handler attributes in PHP/HTML: current scan found 0 matches.
- SA-HIGH-001 Hardcoded email role escalation: removed hardcoded email override from `includes/session_config.php`.
- SA-HIGH-002 Secret key material inside project tree: replaced hardcoded HMAC secret in `includes/license_helper.php` with dynamic environment-variable lookup (`LICENSE_HMAC_SECRET`) falling back to app encryption key.
- SA-HIGH-003 Auth and Account Security POST flows missing CSRF: added CSRF token fields and `verifyCSRFToken()` validation across `auth/setup_2fa.php` and `auth/verify_2fa.php`.
- SA-HIGH-004 Public registration global queries: updated `registration-portal/api/register.php` to resolve session and fee settings scoped to institution context.
- SA-HIGH-005 Public registration upload validation: added MIME type checking via `finfo` and a 5MB size limit to `registration-portal/api/register.php`.

