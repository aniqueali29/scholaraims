# ScholarAIMS Security Review

Updated: 2026-08-21  
Scope: whole-project source review of installer, license activation, CSP, secrets, uploads/add-ons, auth/session controls, deployment deny rules, and public entry points.

Do not paste live session cookies, real license payloads, `.env` secrets, SMTP credentials, or `config/license.key` contents into this file.

Current actionable backlog: `issue.md`

Note: this file is the security review/history document. Use `issue.md` for the current work queue.

## Findings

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
- **Deny Rules**: Retained Apache (`install/.htaccess`), Nginx (`nginx_security.conf.example`), and IIS rules denying public access to `/install/`.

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

## Positive Controls Verified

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
