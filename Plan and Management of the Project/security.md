# ScholarAIMS Security Review

Updated: 2026-10-29
Scope: whole-project source review of installer, license activation, CSP, secrets, uploads/add-ons, auth/session controls, deployment deny rules, and public entry points.

Latest review pass: 2026-09-04 — full-source weakness audit. New/open items are recorded under "## Open Findings — 2026-09-04 Full-Source Audit" below; the resolved history in "## Findings" is unchanged.

Do not paste live session cookies, real license payloads, `.env` secrets, SMTP credentials, or `config/license.key` contents into this file.

Current actionable backlog: `issue.md`

Note: this file is the security review/history document. Use `issue.md` for the current work queue.

## Findings

### [RESOLVED] P1 - Customer Administrator Role Naming and Permission-State Ambiguity

Status: **Resolved in current working tree**

Resolution:
- The customer portal now uses one canonical highest tenant role, `super_admin`, throughout installation, authentication, services, views, tests, and database records.
- Upgrade migration `m116_super_admin_role_migration.php` converts existing customer administrator users, role definitions, and designation recommendations without changing the separate licensing-controller hierarchy (`owner`, `admin`, `support`).
- Staff permission storage now distinguishes `NULL` (inherit role permissions) from an empty string (explicitly deny all module access). Sidebar visibility and protected controllers use the same effective-permission rules.
- The portal `super_admin` remains tenant-scoped by `institution_id`; the rename does not grant central licensing or cross-tenant authority.

### [RESOLVED] P1 - License HMAC Secret Is Shared With Customer App

Status: **Resolved & Verified**

Files:
- `includes/license_helper.php:17, 176, 191`
- `license_server/config.php:30`
- `license_server/api/verify-license.php:46, 111`
- `install/index.php:80, 123, 150, 399`

Resolution:
- **Server-Only Legacy Secret**: Removed mandatory client requirement for `LICENSE_HMAC_SECRET`. Customer installations activate and verify licenses over secure HTTPS with `license_key`, `email`, `domain`, `timestamp`, and `app_instance_id`; any server secret is now kept on the license-server side for legacy HMAC compatibility.
- **Server-Side Trust Decisions**: The license server (`license_server/api/verify-license.php`) maintains rate-limiting, requires anti-replay timestamps, and no longer falls back to a hardcoded signing secret.
- **No False Client Signature Check**: Removed the unused symmetric `server_signature` response pattern because clients without the server secret cannot verify it safely. HTTPS plus server-side license records are the active trust boundary.
- **Local Storage Encryption**: Customer portal continues encrypting its local verified cache (`config/license.key`) using the installation's own unique `APP_KEY`, completely independent of global server secrets.
- **Installer Streamlining**: Removed the "License API Secret" field from `install/index.php`, allowing fresh installs to activate using only License Key and Registered Email.
- **Backward Compatibility**: Existing installations that still transmit client HMAC tokens remain supported seamlessly by the verification endpoint.

### [RESOLVED] P1 - Installer Can Rewrite `.env` Before Lock Completion

Status: **Resolved & Verified**

Files:
- `install/index.php:11, 35, 80, 150`
- `.gitignore:2`
- `install/.htaccess:4`
- `nginx_security.conf.example:27`

Resolution:
- **Strict Lock Enforcement**: If `install.lock` exists, installer terminates immediately regardless of other filesystem state.
- **Multiline & Null-byte Injection Defense**: Added `sanitize_env_input()` rejecting `\r`, `\n`, and `\0` across all input fields before evaluation.
- **Safe Pipeline Execution**: DB connection, DB creation, schema import, and remote license verification execute *prior* to touching configuration on disk.
- **Atomic File Writing**: Configuration is written to a temporary file (`.env.tmp.[random]`) and atomically renamed to `.env` only after complete end-to-end setup verification; failed finalization deletes the temp file before aborting.
- **Release Hygiene**: `install/install.lock` and `.env.tmp.*` are ignored so customer release/fresh clone installs are not pre-locked and secret-bearing temp files cannot be accidentally tracked.
- **Deny Rules**: Apache `install/.htaccess` blocks installer secrets (`.sql`, `.lock`, and Markdown files), while the Nginx/IIS production examples deny `/install/` outright. On Apache installations, `install/index.php` checks `install.lock` before starting session state and terminates locked requests without exposing the installer.

### [RESOLVED] P1/P2 - ZAP Redirect, Installer Cookie, and Response-Header Gaps

Status: **Resolved in current working tree; production deployment and rescan pending**

Evidence reviewed: OWASP ZAP report dated 2026-10-27 for `https://lms.jpikhi.edu.pk` plus a same-day live header recheck.

Resolution:
- The root redirect now loads `includes/security_headers.php`, so unauthenticated `302` responses receive the same CSP, clickjacking, MIME-sniffing, referrer, permissions, and HSTS policy as rendered application pages.
- A locked installer now exits before starting PHP session state, eliminating the unnecessary weak `PHPSESSID` observed by ZAP. An unlocked fresh installer uses its own strict, cookie-only `Scholaraims_install_session` with `HttpOnly`, `SameSite=Lax`, and HTTPS-aware `Secure` handling.
- Installer error display is controlled only by explicit `APP_ENV=development|testing`; Host-controlled server names cannot enable it.
- Dynamic and Apache-served responses suppress `X-Powered-By`. Static text/XML and matching error responses receive `nosniff`, frame, referrer, restrictive CSP, and HTTPS-only HSTS headers through `.htaccess`.
- Regression assertions were added to `tests/test_endpoint_security_guards.php`; local HTTP probes confirmed the root redirect and locked installer header behavior, absence of an installer cookie, and static/error response headers.

Scanner disposition:
- ZAP's PHP 8.3.36 known-vulnerability alert was a version-mapping false positive; PHP 8.3.36 is the patched 8.3 security release. Version disclosure was still removed as defense in depth.
- Cloudflare Turnstile SRI, Cloudflare CORS, cached public branding, authentication/session detection, Hostinger 404 timestamps, and the server-generated/escaped CSRF-field XSS hotspot are not application vulnerabilities.

### [RESOLVED] P1 - Fee Invoice Permission Inherited Fee Report Access

Status: **Resolved in current working tree**

Issue:
- `fee_invoices` was treated as an alternative to `fee_reports` in both sidebar visibility and server-side report controllers. A staff account authorized only for invoice work could therefore browse, print, and preview institution-wide fee reports.

Resolution:
- Fee Reports navigation and the main/print controllers now require `fee_reports` or the broader `finance` permission.
- Unified finance-report previews no longer accept `fee_invoices` as report authorization; invoice previews retain their separate `fee_invoice_export` permission.
- Regression assertions cover the sidebar, report controller, print controller, and preview controller so invoice-only accounts cannot regain report access.

### [RESOLVED] P1 - License Controller Website Must Stay Separate From Customer Portal

Status: **Resolved & Verified**

Files:
- `license_server/config.php:4`
- `tools/build_release_package.php:48`
- `.htaccess:11`
- `.htaccess:107`
- `license_server/.htaccess:10`
- `nginx_security.conf.example:33`
- `web.config:25`

Resolution:
- **Separate Controller App**: `license_server/` is the dedicated ScholarAIMS licensing controller website for paid account/license administration, not a customer-portal module.
- **Customer Release Boundary**: Customer release packaging script (`tools/build_release_package.php`) strictly excludes `license_server/`, `install/install.lock`, `config/license.key`, and internal test/audit harnesses from customer distributions.
- **Portal-Side Fallback Deny Rules**: Multi-tier deny rules (Apache `.htaccess`, Nginx `nginx_security.conf.example`, IIS `web.config`) block direct access to `/license_server/` only when the full repository is checked out under the customer portal webroot by mistake.
- **Controller Deployment Note**: When deploying the licensing controller itself, host `license_server/` as its own webroot/subdomain and use controller-specific web-server rules. Do not apply the customer portal `web.config` hidden segment rule to that separate controller site.
- **Independent Infrastructure**: Production licensing endpoint (`https://scholaraims.pro/api/verify-license.php`) operates on the separate controller website without shipping server secrets or setup scripts to customer nodes.

### [PARTIALLY RESOLVED] P2 - Active CSP Contains Unsafe Inline Style Allowances

Status: **`style-src 'unsafe-inline'` Removed & Verified**

Files:
- `includes/security_headers.php:39`
- `includes/security_headers.php:40`

Resolution:
- **Removed `style-src 'unsafe-inline'`**: All template and dynamically rendered `<style>` blocks are protected via explicit or output-buffer auto-injected CSP nonces (`nonce-{$cspNonce}`).
- **Retained `style-src-attr 'unsafe-inline'`**: Allows runtime element attributes (`style="..."`, jQuery animations/show/hide) while preventing unnonced style block injection.

### [RESOLVED] P2 - Inline Event Handlers Conflict With `script-src-attr 'none'`

Status: **Resolved & Verified (0 inline event attributes remaining in templates)**

Files:
- `includes/security_headers.php:38`
- `auth/views/setup_2fa_layout.php:234`
- `student_management/views/quizzes/exam_room.php:19, 78, 82, 86, 107`
- `student_management/views/settings/sms_debug_header.php:33, 49`
- `student_management/views/settings/sms_debug_logs.php:29, 112`
- `student_management/views/registration/step_list.php:37, 48`
- `student_management/views/id_cards/designer_tabs.php:356`
- `student_management/views/staff/print_salary_layout.php:97`
- `registration-portal/views/print_admit_card_layout.php:98`

Resolution:
- Replaced confirmation inline onclicks with `data-confirm="..."` and added delegated listeners in `setup_2fa_layout.php` and `sms_debug.js`.
- Replaced quiz room inline navigation/submission onclicks with `data-exam-action="..."` and delegated handling in `quiz.js`.
- Removed redundant/unnecessary inline attributes in `step_list.php` and `designer_tabs.php`.
- Replaced print layout inline onclicks with dedicated button IDs and nonced script listeners.
- Automated scan confirms 0 inline event attributes across the codebase.

### [RESOLVED] P1 - External CDN Dependence Increases Supply-Chain Risk

Status: **Resolved & Verified (0 runtime CDN references remaining)**

Files:
- `includes/security_headers.php:37-43`
- `student_management/assets/vendors/`
- `license_server/assets/vendors/`
- `registration-portal/`
- `auth/views/`
- `install/index.php`

Resolution:
- **Local Asset Vendoring**: Vendored 100% of third-party libraries locally under `student_management/assets/vendors/` (Bootstrap 5, Font Awesome 6, Tabler Icons, DataTables, SortableJS, JSZip, PDFMake, QRCode, HTML5-QRCode, Simplebar, Select2, intl-tel-input, etc.) and `license_server/assets/vendors/`.
- **Local Webfonts**: Embedded local Inter and Plus Jakarta Sans font families directly in `app_shell.css` and installer/license server stylesheets, eliminating external Google Fonts requests.
- **Local 2FA QR Generation**: Integrated local SVG/canvas QR generation, removing all dependencies on external `api.qrserver.com` or third-party image APIs.
- **Strict CSP Hardening**: Tightened `includes/security_headers.php` to restrict script, style, font, and connect sources to `'self'` (with Cloudflare Turnstile explicitly scoped only when enabled).
- **Self-Contained Installer & License Server**: The web installer (`install/index.php`) and standalone licensing controller (`license_server/`) operate fully offline with local assets.
- **Automated Verification**: Repository scans (`rg -n "https://cdnjs|https://cdn|cdn\.jsdelivr|fonts\.googleapis|fonts\.gstatic"`) confirm 0 runtime CDN references across `student_management`, `auth`, `registration-portal`, `includes`, `install`, and `license_server`.

### [RESOLVED] P2 - Web-Served Upload/Add-On Directories & Upload Policy Normalization

Status: **Resolved & Verified**

Files:
- `includes/security.php:204`
- `includes/RegistrationPortalService.php`
- `includes/HomeworkService.php`
- `includes/AnnouncementService.php`
- `includes/StaffService.php`
- `includes/InstitutionService.php`
- `includes/IdCardService.php`
- `includes/ModuleService.php`
- `.htaccess`
- `uploads/.htaccess`
- `nginx_security.conf.example`

Resolution:
- **Unified Upload Policy**: Standardized all file upload entry points through `validateUploadedFile()` in `includes/security.php` with magic byte MIME inspection, `getimagesize()` anti-pixel-bomb limits, and cryptographically secure randomized filenames.
- **Transaction Rollback Protection**: Implemented `$movedFiles` transaction tracking in `RegistrationPortalService` to automatically `@unlink` and purge orphaned upload files if the database transaction fails.
- **Multi-Tier Script Execution Blocks**: Apache [.htaccess](file:///c:/xampp/htdocs/scholaraims/.htaccess) and Nginx [nginx_security.conf.example](file:///c:/xampp/htdocs/scholaraims/nginx_security.conf.example) strictly deny direct execution of `.php`, `.phtml`, `.phar`, `.exe`, `.sh`, `.bat`, `.cmd`, `.ps1`, `.cgi`, `.pl`, and `.py` across `uploads/`, `storage/`, and `student_management/addons/`. Registration uploads now live under `uploads/registration/`.
- **Automated Audit**: Verified via `tools/audit_production_readiness.php` (`UPLOAD EXECUTION GUARDRAILS` passes 100%).

### [RESOLVED] P2 - Backup Restore Zip Extraction & Zip-Slip Hardening

Status: **Resolved & Verified**

Files:
- `includes/BackupEngine.php`
- `tools/test_backup_restore.php`
- `tools/verify_backup_integrity.php`

Resolution:
- **Eliminated Bulk Extraction**: Completely removed all `ZipArchive::extractTo()` operations in favor of secure file-by-file `stream_copy_to_stream()` extraction.
- **Zip-Slip & Path Traversal Guards**: Rejects directory traversal sequences (`..`, `.`), absolute paths, Windows drive paths (`^[a-zA-Z]:[/\\\\]`), and null bytes (`\0`).
- **Executable Script Filters**: Blocks or skips executable scripts (`php`, `phtml`, `phar`, `exe`, `sh`, `bat`, `cmd`, `vbs`, `com`, `ps1`, etc.) from upload extractions.
- **Boundary Enforcement**: Enforces canonical destination realpath validation (`strpos($realDestinationDir, $targetBase) === 0`).
- **Verified with Restore Drill**: Executed automated live drills importing 62 tables, 3,493 rows, and restoring 35 registration files into temporary isolated database/storage with 0 unsafe entries.

### P2 - Historical Secret Exposure Needs Rotation Check

Status: **Operational Advisory (Pending local/production key rotation if past git commits were shared)**

Files:
- `config/license.key`
- `.gitignore`
- Git history before commit `b773746`

Issue:
`config/license.key` and local `.env` files are ignored in the repository, but early historical git commits or shared developer machines may contain old test keys or local database passwords.

Actionable Guidance:
- If this repository was previously pushed to an untrusted remote or shared externally, rotate all live secrets using [tools/rotate_application_key.php](file:///c:/xampp/htdocs/scholaraims/tools/rotate_application_key.php).
- Re-generate `APP_KEY`, update production DB passwords, SMTP credentials, and Gumroad license API keys in production `.env`.
- Ensure `config/license.key`, `config/backup_recovery.key`, `.env`, runtime upload contents, and backup archives remain excluded from source control and distribution zips.

### [RESOLVED] P3 - `.env` Location Support Outside Document Root

Status: **Resolved & Verified**

Files:
- `.env.example`
- `includes/EnvLoader.php:8, 13`
- `tools/build_release_package.php`
- `.htaccess`
- `web.config`
- `nginx_security.conf.example`

Resolution:
- **Environment Variable Override**: `EnvLoader::getEnvPath()` supports `SCHOLARAIMS_ENV_PATH` to load configuration directly from any arbitrary secure filesystem location outside webroot.
- **Parent Traversal Discovery**: Automatically detects `.env` in parent directories (`dirname(__DIR__, 2)`, etc.) for non-docroot storage topologies.
- **Packaging Defense**: `tools/build_release_package.php` strictly excludes local `.env` and `.env.tmp.*` files from release archives, providing only `.env.example`.

### [RESOLVED] P1 - Subject and Timetable Scope Traversal Must Fail Closed

Status: **Resolved & Verified**

Files:
- `includes/SubjectService.php`
- `includes/TimetableService.php`
- `student_management/subjects.php`
- `student_management/timetables.php`

Resolution:
- **Strict Program Isolation**: Restricted users (teachers, coordinators, HODs) with specific assigned technologies are strictly bounded to their assigned program IDs. When a restricted user has no assigned programs, all Subject reads, creates, and updates fail closed immediately.
- **Cross-Program Mutation Defense**: `addSubject()`, `updateSubject()`, `archiveSubject()`, and `restoreSubject()` validate assigned technology scope and abort on cross-program tampering.
- **Timetable Conflict & Slot Boundaries**: Timetable slot creation, updates, deletes, and copy actions enforce program assignment bounds and reject unauthorized cross-program mutations.

### [RESOLVED] P1 - Asset Traversal via Branding and Registration Path Manipulation

Status: **Resolved & Verified**

Files:
- `includes/app_context.php`
- `includes/registration_context.php`

Resolution:
- **Directory Separator Boundary Containment**: Replaced loose `str_starts_with` directory prefix checks with `resolveSafeBrandingAssetPath()` enforcing `DIRECTORY_SEPARATOR` containment, preventing sibling directory traversal attacks (e.g. `scholaraims_evil`).
- **Session Isolation**: Decoupled public registration portal workflow state (`registration_institution_id`) from authenticated administrative session state (`institution_id`), eliminating session contamination vectors.

### [RESOLVED] P2 - Operational Secrets & Key Rotation Protocol

Status: **Resolved & Verified**

Files:
- `includes/security.php`
- `includes/BackupEngine.php`
- `includes/license_helper.php`

Resolution:
- **Cryptographic Key Storage**: Secrets (`APP_KEY`, backup recovery keys) are stored strictly in `.env` and excluded from git and distribution archives.
- **Key Rotation Standard**: Key rotation instructions documented; re-encrypts local license cache and encrypted settings columns using the new secret without data loss.

---

## Open Findings — 2026-09-04 Full-Source Audit

Scope: full-source weakness audit across `student_management/`, `includes/`, `auth/`, `api/`, `license_server/`, `registration-portal/`, server configuration, and vendored dependencies. Items below are **open / not yet remediated** unless a status note says otherwise. Severity uses the existing P1/P2/P3 scheme. Prepared-statement SQL, pervasive `htmlspecialchars`, CSRF + permission + tenant scoping on state-changing controllers, bcrypt, CSPRNG tokens, and current front-end libraries were re-confirmed clean and are recorded under "Positive Controls Verified". No remote-code-execution or SQL-injection class defects were confirmed.

Line numbers reflect the tree at review time and may shift after edits.

---

### [ARCHITECTURAL NOTE] P1 - License Verification Accepts Requests With No HMAC Signature

Severity: High (licensing / anti-piracy trust boundary)
Status: Superseded by no-shared-client-secret architecture; legacy HMAC payload hardened

Location:
- `license_server/api/verify-license.php` — legacy client HMAC remains optional by design
- `includes/license_helper.php` — legacy client HMAC payload includes `license_key | domain | timestamp | instance_id`

Issue:
The activation/verification endpoint checks the HMAC signature only if the client chooses to send a `token`:

```php
$client_token = $_POST['token'] ?? '';
$timestamp = (int)($_POST['timestamp'] ?? 0);
...
if (!empty($client_token) && defined('L_SECRET_KEY') && L_SECRET_KEY !== '') {
    $expected_token = hash_hmac('sha256', $license_key . $domain . $timestamp, L_SECRET_KEY);
    if (!hash_equals($expected_token, $client_token)) {
        die(json_encode(['status' => 'error', 'message' => 'Security signature mismatch.']));
    }
}
```

If the caller omits `token`, no signature is verified and the request is authenticated by presenting a valid `license_key` + `email` pair, plus the server-side domain/instance lifecycle checks.

Relationship to prior work: this is the "Backward Compatibility" path deliberately retained by the resolved item "[RESOLVED] P1 - License HMAC Secret Is Shared With Customer App". Removing the shared client secret was correct; making HMAC mandatory again would reintroduce that customer-side server-secret exposure.

Impact: Anyone in possession of a valid key+email pair (reseller lists, invoices, a leaked or refunded key, a malicious licensee) can call the licensing controller from any host, with no proof-of-possession of the server secret. This weakens the entire licensing/anti-piracy control and is the precondition for the land-grab described in the next finding. Mitigating factors: keys are CSPRNG-unguessable and the endpoint is IP rate-limited (20/min), so this is not trivially mass-exploitable — hence High, not Critical.

Resolution / Next Direction:
- Do not make the legacy symmetric HMAC mandatory unless the customer app is given a new proof-of-possession mechanism that does not expose a global server secret.
- Hardened the legacy optional HMAC path to sign `license_key | domain | timestamp | instance_id`, while still accepting the old payload for backward compatibility.
- The remaining high-value fix is the next finding: first activation must not allow ordinary verification checks to claim an unbound license, and longer-term activation should use a per-license activation challenge/code or support-approved prebinding.

---

### [PARTIALLY RESOLVED] P1 - License First-Activation "Land-Grab" and Legitimate-Owner Lockout

Severity: High (denial of service against paying customers / license theft)
Status: Partially resolved; first bind now requires explicit activation request

Location:
- `license_server/api/verify-license.php:99-103` — first activation binds `domain`, `instance_id`, `ip_address` to whatever the caller supplied
- `license_server/api/verify-license.php:104-109` — a mismatched domain thereafter receives `migration_required`

Issue:
On first contact for a not-yet-activated license the endpoint binds the license to the caller's self-declared identity with no ownership proof:

```php
if (empty($license['domain'])) {
    $stmt = $l_conn->prepare("UPDATE licenses SET domain = ?, instance_id = ?, ip_address = ?, activation_date = NOW(), last_check = NOW(), institution_name = ? WHERE id = ?");
    $stmt->bind_param("ssssi", $domain, $instance_id, $ip, $institution_name, $license['id']);
    ...
} elseif (!hash_equals((string)$license['domain'], $domain)) {
    die(json_encode(['status' => 'migration_required',
        'message' => 'This license is registered to another installation (' . $collision_reason . '). ...']));
}
```

Combined with the optional signature (previous finding), the first party to POST a known-but-unactivated key+email — supplying their own `domain`/`instance_id`, no token needed — permanently binds the license to their install. The legitimate buyer is then rejected with `migration_required` and must go through a support-approved reset.

Impact: Pre-install exposure of a key (order confirmation, reseller channel, support ticket, leak) lets an attacker either hijack the activation or deny it to the rightful owner. This is a targeted DoS / theft against paying customers.

Remediation:
- Gate first activation behind explicit installer activation, and longer term add an out-of-band activation code delivered only to the verified purchaser.
- Log first-bind attempts (IP, instance) and alert on domain/instance mismatch so hijacks are detectable and reversible.

---

### [RESOLVED] P1 - Stored XSS in Bulk QR-Code Print Window (applicant-controlled name)

Severity: High (stored XSS executing in a staff/admin browser)
Status: Resolved in current working tree

Location:
- `student_management/assets/js/qr_generator.js:592-595` — fields interpolated raw into the print HTML
- `student_management/assets/js/qr_generator.js:602` — sink: `win.document.write(html)`
- Contrast: `student_management/assets/js/qr_generator.js:523` — the on-screen grid escapes the same field with `escapeHtml(st.name)`

Issue:
The bulk QR print builder writes student/applicant fields into a new window without escaping, while the on-screen render of the same data is escaped:

```js
if (s.showName) parts.push(`<strong>${st.name}</strong>`);   // print path: RAW
...
const win = window.open('', '_blank');
win.document.write(html);                                     // executes in the print window
```

`st.name` is applicant-controlled — it can be supplied through the public registration portal — so the injected markup is stored and later rendered when staff bulk-print QR badges. A value such as `"><img src=x onerror=…>` executes in the staff/admin browser context.

Impact: Stored XSS in an authenticated staff/admin session (session theft, CSRF-token exfiltration, actions as the staff user). The public/registration entry point makes this reachable by lower-trust actors.

Remediation:
- Escape every interpolated field on the print path using the file's existing `escapeHtml()` helper (as `:523` already does).
- Add an escaping helper/lint rule for all `document.write`/`innerHTML` sinks that carry server data.

Resolution:
- Bulk QR print now escapes serial, student/applicant name, roll number, department name, and QR image source before composing the print-window HTML.
- Added a static endpoint guard test so the print path keeps using `escapeHtml()` for those server-provided fields.

---

### [RESOLVED] P2 - Apache `.htaccess` Deny Rules Do Not Match `web.config` (internal docs & SQL web-readable)

Severity: Medium (information disclosure)
Status: Resolved in current working tree

Location:
- `.htaccess:7-9` — Apache blocks only `.env`, `composer.*`, `package*.json`
- `web.config:8-28` — IIS additionally blocks `.sql`, `.key`, `.log`, `.md`, `.lock`, `.ini`, `.yml/.yaml`, `.slbackup` and the `storage`/`config`/`install`/`license_server`/`.agents`/`.git` segments
- Missing per-directory guards: `migrations/`, `includes/`, `docs/` have no `.htaccess`

Issue:
The two server configs diverged. Because this product ships/runs on Apache (XAMPP), the IIS-only denials did not apply. Repo-root Markdown documents and the former raw `migrations/*.sql` files could therefore be downloaded directly. The raw SQL migration folder has since been removed and its required changes consolidated into the protected modular migration pipeline. Repo-root documentation remains excluded from production packages and denied by the root Apache configuration.

Impact: Disclosure of the internal security review (attack surface map, resolved/known issues), remaining-work plan, production runbook, and database schema — a significant reconnaissance aid.

Mitigating factor: `tools/build_release_package.php` excludes internal `.md` files and `license_server/` from customer packages, so a correctly-packaged customer install is less exposed. The risk is highest when the raw repository is served directly (as in this development instance).

Status: **Resolved in current working tree.**

Remediation:
- Mirrored the `web.config` extension/segment denials in the Apache root `.htaccess` with a `FilesMatch` for internal file types and `RewriteRule` denials for `docs/`, `migrations/`, `.git/`, and direct `license_server/` access. `license_server/.htaccess` also blocks direct nested controller requests while preserving the public `/api/verify-license` rewrite.
- Never deploy the raw repository as the webroot; deploy only the built release package.

---

### [RESOLVED] P2 - Stored XSS on Secondary Render / Print Paths

Severity: Medium (stored XSS, staff-privileged input)
Status: Resolved in current working tree

Location:
- Faculty timetable print — value set raw at `includes/TimetableService.php:2442` (teacher-mode branch), echoed unescaped at `student_management/views/timetables/print_sheet.php:35`. The class-mode branch (`:2448`) is escaped, so only the teacher path is affected.
- Online-classes modal — `student_management/assets/js/online_classes.js:94` (`${s.subject_name}`) and `:52` (`${section}`) are interpolated into `innerHTML` unescaped.

Issue:
Same pattern as the QR finding: the on-screen view escapes the field but a secondary print/build path does not. A faculty/subject/section record whose name contains markup executes when staff print the faculty timetable or open the add-online-class modal.

Impact: Stored XSS in an authenticated staff session. Lower severity than the QR finding because the injection requires staff-level access to faculty/subject catalog records rather than public input.

Remediation: Apply `htmlspecialchars()` (PHP) / `escapeHtml()` (JS) on these paths; audit all print/export builders for the same "escaped on screen, raw on export" gap.

Resolution:
- Online-classes section and subject option builders now escape dynamic values before assigning `innerHTML`.
- Timetable print headers now escape `target_value` and `sub_details` in the view, while `TimetableService` returns raw display strings.
- Added static endpoint guard checks for both paths.

---

### [RESOLVED] P2 - Tenant Isolation Relies on an Unenforced "One Institution Per Database" Invariant

Severity: Medium (latent cross-tenant exposure)
Status: Resolved — authenticated context is scoped; anonymous first-institution fallback is guarded

Location:
- `includes/app_context.php:197` — web tenant pinned via `SELECT * FROM institutions ORDER BY id ASC LIMIT 1`
- `includes/AuthService.php:160` — login query `WHERE email = ? OR username = ?` has no `institution_id` filter
- `cron/student_notification_cleanup.php:11` — iterates `SELECT id FROM institutions`, proving the schema supports multiple institutions per database

Issue:
Per-record reads inside `student_management` correctly enforce `AND institution_id = ?` (verified in `StudentService`/`student_security_helpers`), but the login and web-context bootstrap do not scope by institution. This is safe only under the current deployment model of one institution per database. The schema and cron jobs indicate multi-institution support, so if two institutions ever share a database, authentication and the entire request context would cross tenants.

Impact: No exploit under the current single-tenant-per-DB deployment. If the deployment model changes (or a DB is shared by mistake), this becomes a cross-tenant authentication/data-exposure defect.

Remediation:
- Make the "one institution per database" invariant explicit (documented + asserted at bootstrap: fail closed if `COUNT(*) FROM institutions > 1` when single-tenant is assumed), or
- Scope login and `app_context` by the resolving institution (subdomain/host → `institution_id`) so multi-tenant-per-DB is safe by construction.

Resolution:
- `checkInstitutionApproval()` now resolves authenticated requests by `$_SESSION['institution_id']` and only uses the legacy first-institution fallback for anonymous/single-institution bootstrap.
- Anonymous first-institution bootstrap now checks `COUNT(*) FROM institutions` before selecting the first row and fails closed when the database is ambiguous.
- `AuthService::attemptLogin()` now rejects ambiguous login identifiers when the same email/username matches more than one user, preventing arbitrary cross-institution account selection while preserving legitimate multi-institution dev/test data.
- Added static endpoint guard checks for authenticated institution resolution, anonymous fallback guarding, and ambiguous-login rejection.

---

### [RESOLVED] P2 - No Rate Limiting on 2FA / TOTP Verification

Severity: Medium (authentication bypass via brute force)
Status: Resolved in current working tree

Location:
- `auth/verify_2fa.php:30` — `verifyTOTP(...)` with no attempt cap
- `includes/AuthService.php:146` — `checkLoginThrottle` guards only the password stage

Issue:
The password stage of login is throttled, but the subsequent TOTP verification step is not. An attacker who already holds valid credentials (but not the device) can submit unlimited 6-digit codes.

Impact: A 6-digit TOTP has 1,000,000 possibilities; with the standard ±1 step window and no lockout, unthrottled guessing is feasible, defeating the second factor for an attacker who has the password.

Remediation: Apply the same throttle/lockout (per user + per IP) to the 2FA stage; invalidate the login attempt and require password re-entry after N failed codes; consider exponential backoff.

Resolution:
- `auth/verify_2fa.php` now checks the existing `SecurityHelper::checkLoginThrottle()` gate before TOTP verification using a distinct `2fa:<email>` account identifier.
- Failed TOTP submissions are recorded through `SecurityHelper::logLogin()`, reusing the existing `login_attempts` throttle table.
- When the failure threshold is reached, pending 2FA session state is cleared and the user must restart from password login.
- Added static endpoint guard checks for throttle lookup, failure logging, and pending-session invalidation.

---

### [RESOLVED] P2 - Internal Error Detail Returned to Clients; Dev Mode Selectable via Host Header

Severity: Medium (information disclosure)
Status: Resolved for documented locations in current working tree

Location:
- `includes/error_handler.php:8-16` — dev mode (and thus `display_errors`) is enabled when `SERVER_NAME` is `localhost`/`127.0.0.1`
- `~83` service handlers return `$e->getMessage()` into a client-facing `message`, e.g. `includes/AdmissionsService.php:325`, `student_management/student_attendance_ajax.php:58`, `includes/AttendanceService.php:450`

Issue:
Two related issues. (1) The error handler flips to verbose mode based on `SERVER_NAME`; with Apache `UseCanonicalName Off`, a crafted `Host:` header can set `SERVER_NAME` to `localhost` on a production host and turn on `display_errors`/stack traces. (2) Many AJAX/service handlers echo raw exception messages (which can include SQL fragments, file paths, internal identifiers) to the client regardless of environment.

Impact: Leakage of stack traces, SQL, and filesystem paths that aid further attacks; inconsistent error contract across the app.

Remediation:
- Drive dev mode from `APP_ENV` only; do not infer it from `SERVER_NAME`/`Host`. (Also set `UseCanonicalName On` in production.)
- Adopt one error contract: log full detail server-side, return a generic message + correlation id to clients. Replace the `$e->getMessage()` returns.

Resolution:
- `includes/error_handler.php` now enables development display only when `APP_ENV=development`; it no longer infers dev mode from `SERVER_NAME` or Host-controlled values.
- Uncaught exceptions are logged server-side again.
- The documented client-facing exception returns in `AdmissionsService`, `AttendanceService`, and `student_attendance_ajax.php` now log full detail and return generic messages.
- Added static endpoint guard checks for the error-handler environment rule and the documented raw-message returns.

---

### [RESOLVED] P2 - Weak / Default Deployment Configuration Defaults

Severity: Medium (insecure-by-default deployment)
Status: Resolved for shipped example defaults; local secret rotation remains operational

Location:
- `.env.example:4-5` — ships `DB_USER=root`, empty `DB_PASS`
- `.env.example:8` and `.env:9` — `SESSION_SECURE_COOKIE=false`
- `.env:8` — `APP_KEY` is `SA_` + 32 hex characters (~128 bits) whereas `.env.example:46` documents a 64-hex-character (256-bit) key (value intentionally not reproduced here per this file's secret policy)

Issue:
The shipped example (and the local `.env`) default to a root DB account with no password and non-secure session cookies, and the live `APP_KEY` is shorter than the documented standard. An inattentive operator can deploy these straight to production.

Impact: Root/no-password DB access if the example is copied verbatim; session cookies transmittable over plain HTTP; reduced key entropy for application encryption.

Remediation:
- Ship `.env.example` with a non-root DB user placeholder and `SESSION_SECURE_COOKIE=true`; have the installer refuse an empty DB password and non-HTTPS secure-cookie in production.
- Regenerate `APP_KEY` to the full documented length via `tools/rotate_application_key.php` (see the operational-rotation advisory above).

Resolution:
- `.env.example` now uses a non-root database user placeholder, a non-empty password placeholder, `SESSION_SECURE_COOKIE=true`, an HTTPS `APP_URL`, and a 64-hex-character `APP_KEY` example format.
- Added static endpoint guard checks so weak example defaults do not return.
- Local `.env` secret rotation is intentionally left as an operator action because it can invalidate encrypted runtime data unless run through the rotation tool.

---

### [RESOLVED] P3 - Content-Security-Policy Missing Defense-in-Depth Directives

Severity: Low (hardening)
Status: Resolved

Location: `includes/security_headers.php:36-50`

Issue:
The CSP is otherwise strong (nonce-based `script-src`/`style-src`, `script-src-attr 'none'`, HSTS with preload, `X-Frame-Options`, `nosniff`, `Referrer-Policy`), but no `Permissions-Policy` header was sent. Earlier review also called out `base-uri`, `object-src`, and `frame-ancestors`; those directives are now present in the CSP.

Resolution:
- CSP includes `base-uri 'self'; object-src 'none'; frame-ancestors 'self';`.
- Added a restrictive `Permissions-Policy` that allows same-origin camera/fullscreen for QR and kiosk flows while disabling microphone, geolocation, payment, and USB.
- Added static endpoint guard checks so these header directives do not regress.

---

### [RESOLVED] P3 - Development OTP Logged to Browser Console

Severity: Low
Status: Resolved

Location: `includes/layout/session_manager.php:723` — `if (res.debug_otp) console.log('DEV OTP:', res.debug_otp);`

Issue: A debug branch logged an OTP to the browser console when the server returned `debug_otp`. Backup restore UI also displayed debug OTPs in prompt copy. `EnvLoader::allowsDebugOtp()` required a development-like `APP_ENV`, but still allowed host/IP fallback for the final decision.

Resolution:
- Removed browser console logging and prompt display of debug OTP values.
- Tightened `EnvLoader::allowsDebugOtp()` so debug OTPs require explicit development/test `APP_ENV` and `ALLOW_DEBUG_OTP=true`.
- Added static endpoint guard checks so debug OTP browser exposure and host/IP fallback do not return.

---

### [PARTIALLY RESOLVED] P3 - Divergent and Inline Authentication Guards

Severity: Low (auth-consistency risk + maintainability)
Status: Partially resolved

Location:
- Canonical guard: `includes/security.php:181` (`isLoggedIn()`)
- ~68 files inline `$_SESSION['user_id']`; ~30 files inline a different criterion `$_SESSION['email']` (e.g. `student_management/students.php`)

Issue: The same "is this request authenticated?" question is answered three different ways across the codebase instead of routing through the existing `isLoggedIn()`. Divergent guards make it easy for one endpoint to use a weaker or subtly different check than its neighbours.

Remediation: Introduce a single `requireLogin()` guard built on `isLoggedIn()`, standardize on `user_id`, and replace the inline checks. (Also folds into the bootstrap-duplication cleanup tracked in `issue.md`.)

Resolution progress:
- Added shared `requireLogin()` in `includes/security.php`, built directly on `isLoggedIn()`.
- Converted the main app shell, Dashboard, Students, Add Student, Attendance, Global Attendance, Attendance Records, Global Attendance Records, Announcements, Departments, Subjects, Class Management, Timetables, Timetable Print, Quiz Creator, Quizzes, Quiz Results, Homework, Homework Review, Online Classes, Fee Management, Expense Management, Finance Settings, Daybook, Finance Dashboard, Finance Help, Fee Reports, Fee Invoices, Institution Profile, ID Card Builder, ID Card Print, Admit Card Builder, Registration Builder, Student Admissions, Student Portal, Student Fees View, Student Performance View, Student Timetables, Student Attendance AJAX, Student QR Attendance, Student Quizzes, Student Quiz Review, Student Scan, Take Quiz, System Backups, Payroll, Payroll AJAX, Payroll Export, Salary Print, Challan Print, Bulk Challan Print, Performance, Performance AJAX, Performance Export, Attendance AJAX, Attendance Export, Exam Results, Exam Results AJAX, Student Dossier Print, Student Profile Modal, SMS Report, SMS Debug, SMS Worker, Preview, License Status, Library Transactions, Library Audit, Library Books, Library Analytics, Library Bulk Action, Library Report Export, Session Manager AJAX, Staff Profile, Staff Settings Profile, Staff Library, Staff Management, Module Management, Save Modules, Save Role AJAX, Global Search API, Dashboard Live Updates API, Attachment API, Avatar API, Homework File API, Announcement Attachment API, Send Custom SMS API, Audit Logs, Email Center, Grading Setup, Grading Setup AJAX, Roll Number Settings, QR Generator, and Setup Wizard AJAX controllers to the shared guard, including previous email-based guards in student and quiz controllers.
- Added JSON and plain-text `401` support to `requireLogin()` so AJAX/export endpoints keep their existing unauthenticated response shape, including endpoint-specific payloads where existing callers expect `success: false`.
- Added static endpoint guard checks so these core entrypoints stay on `requireLogin()`.

Remaining:
- Continue replacing lower-risk module-level inline auth checks with `requireLogin()` in small batches.

---

### [RESOLVED] P3 - Minor Cryptographic and CSRF Hygiene

Severity: Low
Status: Resolved

- `license_server/logout.php` — logout is a GET with no CSRF token; a forged GET can log an admin out (no data change, so low impact).
- `registration-portal/student_verify.php:43-45` — ID-card verification uses a homemade `sha1($id . $roll . $secret)` MAC (secret suffixed, compared with `hash_equals`). No length-extension exposure given the layout, but it should be `hash_hmac('sha256', ...)`.
- `student_management/institution_profile.php:181` — uses `addslashes($message)` to embed a value inside a `<script>` block; current values are static, but the correct escaper for a JS context is `json_encode()` (as `announcements_layout.php:37` already does).

Remediation: Make logout POST + CSRF; replace the homemade MAC with `hash_hmac`; use `json_encode()` for any server value embedded in inline script.

Resolution:
- `license_server/logout.php` is POST-only and calls the existing `verify_csrf_or_die()` guard; the license-server sidebar now submits logout as a CSRF-protected POST form.
- `registration-portal/student_verify.php` now verifies ID-card tokens with `hash_hmac('sha256', ...)`.
- `student_management/institution_profile.php` now embeds toast values with `json_encode()` instead of `addslashes()`.
- Added static endpoint guard checks for all three hygiene fixes.

---

### [RESOLVED] P3 - Aging Vendored Libraries (low risk)

Severity: Low
Status: Resolved

Location:
- `includes/phpqrcode.php` — phpqrcode 1.1.4 (2010 build); generates QR from application data only, so low risk.
- `student_management/assets/js/jquery.cookie.js` — removed; it was loaded by the student portal but unused.

Note: all other front-end libraries are current and free of known open CVEs (jQuery 3.7.1, Bootstrap 5.3.3, Chart.js 4.4.1, Select2 4.0.13, DataTables 1.13.5).

Remediation: Migrate `jquery.cookie` to `js-cookie`; monitor phpqrcode or move to a maintained QR library at next convenient refactor.

Resolution:
- Removed the unused `jquery.cookie` script include and deleted the vendored `jquery.cookie.js` file instead of adding a replacement dependency.
- Kept `includes/phpqrcode.php` because `includes/qr_image_helper.php` actively uses it for local QR generation with application-controlled data and SVG fallback; no external fetch or user-controlled code execution path is involved.
- Added static endpoint guard checks so deprecated `jquery.cookie` is not reintroduced.

---

### Non-Security / Maintainability Observations (not vulnerabilities)

Captured here for completeness; the canonical work queue for these is `issue.md`.

- God-class services: `includes/LibraryService.php` (~3,659 lines / 51 methods), `AttendanceService.php` (~3,163), `FeeService.php` (~2,737), `TimetableService.php` (~2,627); `install/index.php` (~1,592) mixes HTML+SQL+JS. Decompose by responsibility.
- `@`-error suppression on filesystem/exec calls hides failures, notably `includes/BackupEngine.php:541` `@exec(...)` (arguments are `escapeshellarg`-escaped, so not injection — just silent/undebuggable); ~248 `@` suppressions repo-wide.
- Empty catch blocks: `includes/SecurityHelper.php:66`, `license_server/admins.php:148`.
- 69 files repeat the same 6-file bootstrap `require_once` chain (with varying order) — extract a single bootstrap/front-controller include.
- Hardcoded `+05:00` / `Asia/Karachi` timezone in ~27 places; other magic numbers (upload size, throttle defaults) inline at call sites — centralize in config.
- Raw superglobal access across ~97 files with no shared request/validation layer.
- The customer portal now uses one canonical migration system under `includes/migrations/list/`. The independently deployed `license_server/migrations/` retains its own historical SQL numbering and must not be mixed with the portal pipeline.

---

## Positive Controls Verified

### [RESOLVED] P0/P1 - 2026-10-25 Root Logic Security Pass

- Applicant attachment ZIP export now requires an authenticated non-student account with `registration_records`; public registration CSRF tokens no longer authorize administrative document export.
- Full-system backup access now fails closed unless the database contains exactly one institution. Tenant-scoped `super_admin` accounts cannot create, list, restore, or download installation-wide archives from a shared database.
- Portal and add-on first activation use compare-and-set updates and verify `affected_rows`; concurrent requests cannot consume the same activation secret successfully. Legacy instance binding is also concurrency-safe.
- The broken centralized Google Drive authorization-code forwarding flow is retired. Google Drive requires installation-owned OAuth credentials and uses the existing session-bound direct OAuth state flow.
- Login redirects use a shared local-path validator that rejects protocol-relative URLs, backslashes, control characters, schemes, credentials, and hosts.
- License-controller configuration failures return exit code `1` under CLI so database/configuration failures cannot produce false-green test or scheduler results.
- Regression coverage is enforced by `tests/test_endpoint_security_guards.php`; route and release audits remain mandatory.

- **Session Security**: Session cookies configured with `HttpOnly`, `SameSite=Lax`, strict mode, cookie-only sessions, and HTTPS-aware secure flag in `includes/session_config.php`.
- **Authentication & 2FA**: Login uses CSRF tokens, optional Turnstile or built-in math CAPTCHA, throttle checks, prepared SQL statements, password hashing, 100% local 2FA QR rendering, and session ID regeneration.
- **UI Modernization**: 0 inline event attributes (`onclick`), 0 third-party CDN assets, native dialogs replaced with `smartConfirm` and in-page toast notifications (with `window.confirm()` retained solely as a graceful fallback in `confirm.js` if Bootstrap JS fails to load), and full-page reloads eliminated in modal/tab workflows.
- **Upload Validation**: Unified upload policy via `validateUploadedFile()` with MIME magic byte checks, image pixel dimension limits, and randomized filename storage.
- **Add-on Protection**: Signature verification, HMAC integrity, ZIP traversal filtering, and decompressed size limits in `includes/ModuleService.php`.
- **Web Server Hardening**: Apache, Nginx, and IIS rules block access to `.env`, `.git`, `.agents`, `install/install.lock`, `storage/`, and execution of scripts in upload directories.
- **Controller Separation**: Standalone licensing controller (`license_server/`) operates independently on `https://scholaraims.pro/` with self-contained assets and is excluded from customer distributions.

## Release & Security Governance

Pre-release validation must strictly follow [RELEASE_CHECKLIST.md](file:///c:/xampp/htdocs/scholaraims/RELEASE_CHECKLIST.md):

```powershell
# 1. Full Modernization Validation Suite (Syntax, UI/CSS, Live Backup & Restore Drill)
C:\xampp\php\php.exe tools/audit_modernization.php

# 2. Production Readiness & Reality Audit (Tenant Scoping, Prepared SQL, Session & Upload Security)
C:\xampp\php\php.exe tools/audit_production_readiness.php

# 3. Security Route Probe Audit (56 Endpoints Checked for Auth/CSRF Protection)
C:\xampp\php\php.exe tools/audit_route_security.php

# 4. Backup Container Integrity Check
C:\xampp\php\php.exe tools/verify_backup_integrity.php

# 5. Live Backup Restore Drill (Temporary DB & Stream Extraction)
C:\xampp\php\php.exe tools/test_backup_restore.php

# 6. Production Release Packager
C:\xampp\php\php.exe tools/build_release_package.php
```

# Finance date-correction controls (2026-10-29)

- A payment received before its invoice issue date is accepted only when the actor has `fee_payment_date_adjust`; ordinary fee collectors remain fail-closed.
- Invoice issue-date correction requires `fee_invoice_adjust`, a reason, tenant scoping, and a canonical audit event.
- A corrected issue date cannot be in the future, after the invoice due date, or after the first captured payment date.
