# ScholarAIMS Security Review

Updated: 2026-08-20  
Scope: whole-project source review of installer, license activation, CSP, secrets, uploads/add-ons, auth/session controls, deployment deny rules, and public entry points.

Do not paste live session cookies, real license payloads, `.env` secrets, SMTP credentials, or `config/license.key` contents into this file.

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
- `tools/package_release.php:48`
- `.htaccess:11`
- `.htaccess:107`
- `license_server/.htaccess:10`
- `nginx_security.conf.example:33`
- `web.config:25`

Resolution:
- **Separate Controller App**: `license_server/` is the dedicated ScholarAIMS licensing controller website for paid account/license administration, not a customer-portal module.
- **Customer Release Boundary**: Customer release packaging script (`tools/package_release.php`) strictly excludes `license_server/`, `install/install.lock`, `config/license.key`, and internal test/audit harnesses from customer distributions.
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

### P2 - External CDN Dependence Increases Supply-Chain Risk

Status: **Partially Resolved (`intl-tel-input` vendored locally; broader CDN surface remains)**

Files:
- `includes/security_headers.php:37`
- `includes/security_headers.php:41`
- `includes/security_headers.php:42`
- `includes/security_headers.php:43`
- `install/index.php:178`
- `install/index.php:179`
- `install/index.php:411`
- `student_management/views/layout/app_head.php:48`
- `student_management/views/layout/app_head.php:50`

Issue:
The app allows and uses third-party CDNs for scripts, CSS, fonts, icons, QR images, and avatars. Many tags do not use SRI. If a CDN asset or allowed host is compromised, the CSP allowlist gives it script/style execution authority.

Progress:
- Vendored `intl-tel-input` assets under `student_management/assets/vendors/intl-tel-input/`.
- Replaced `intl-tel-input` CSS/JS references in student/staff layouts and phone initializers with local `assets/vendors/intl-tel-input/...` paths.
- Removed `style-src 'unsafe-inline'` from `includes/security_headers.php`; `style-src-attr 'unsafe-inline'` remains separately tracked under the CSP style finding.

Fix:
- Vendor critical JS/CSS locally.
- Use Subresource Integrity for any CDN resource that must remain.
- Avoid third-party QR/avatar calls for sensitive student/admin data; generate locally where practical.

Verify:
- Main app can run without `cdn.jsdelivr.net`, `cdnjs.cloudflare.com`, and `code.jquery.com`.
- Any remaining CDN `<script>`/`<link>` has pinned version and SRI where supported.

### P2 - Web-Served Upload/Add-On Directories Depend On Server Rules

Status: **Partially Resolved (script execution blocked by server rules; direct web-serving boundary remains)**

Files:
- `includes/security.php:204`
- `includes/HomeworkService.php:608`
- `includes/HomeworkService.php:621`
- `includes/HomeworkService.php:629`
- `includes/RegistrationPortalService.php:183`
- `includes/RegistrationPortalService.php:202`
- `includes/RegistrationPortalService.php:247`
- `includes/ModuleService.php:254`
- `includes/ModuleService.php:320`
- `includes/ModuleService.php:345`
- `includes/ModuleService.php:399`
- `uploads/.htaccess`
- `registration-portal/uploads/.htaccess`
- `.htaccess:13`
- `nginx_security.conf.example:42`
- `student_management/addons/.htaccess:7`

Issue:
Upload validation is much better than raw extension checks in several paths, and add-on ZIPs are signed and sanitized. The remaining risk is deployment: homework uploads and add-ons are still stored under web-served paths such as `uploads/submissions/` and `student_management/addons/`. If Apache/Nginx/IIS execution-deny rules are missing, a missed validator or future upload path could become remote code execution.

Progress:
- Added `uploads/.htaccess` to disable directory listing/CGI execution and deny PHP/script-like extensions in the public uploads tree.
- Added `registration-portal/uploads/.htaccess` and a root `.htaccess` upload/add-on deny rewrite so registration upload legacy paths get the same script-execution block.
- Existing `student_management/addons/.htaccess` blocks executable files in add-on folders.
- Nginx guidance denies PHP/script-like execution under `uploads`, `registration-portal/uploads`, and `student_management/addons`.
- `tools/production_readiness_audit.php` now verifies the Apache/Nginx upload and add-on execution deny rules so these protections fail CI/release checks if removed.

Fix:
- Store all user uploads and extracted add-ons outside web root.
- Stream downloads through authenticated PHP controllers.
- Keep server-level PHP/script execution deny rules as defense in depth.

Verify:
- Uploading or placing a `.php`, `.phtml`, `.phar`, `.js`, or executable payload under upload/add-on paths cannot execute.
- Direct URL access to protected uploaded documents is blocked unless routed through an authorized download endpoint.
- `php tools/production_readiness_audit.php` reports `UPLOAD EXECUTION GUARDRAILS` as passing.

### P2 - Historical Secret Exposure Needs Rotation Check

Files:
- `config/license.key`
- `.gitignore`
- Git history before commit `b773746`

Issue:
`config/license.key` is now ignored locally, but it was previously tracked in Git. Even after removal from the current tree, any exposed Git history, copied zip, backup, or shared repo may still contain that encrypted local license payload.

Fix:
- Treat the old local license payload as exposed if this repo was shared outside the dev machine.
- Reissue/rotate the affected license and app encryption material if needed.
- Keep `config/license.key`, `.env`, backups, and logs out of source control and release artifacts.

Verify:
- `git status --ignored config/license.key` shows the file ignored.
- Public/private remotes do not expose historical secret blobs, or history is cleaned and dependent secrets are rotated.

### [RESOLVED] P3 - `.env` Location Support Outside Document Root

Status: **Resolved & Verified**

Files:
- `.env.example`
- `includes/EnvLoader.php:8, 13`
- `tools/package_release.php:45`
- `.htaccess:107`
- `web.config:9`
- `nginx_security.conf.example:5`

Resolution:
- **Environment Variable Override**: `EnvLoader::getEnvPath()` supports `SCHOLARAIMS_ENV_PATH` to load configuration directly from any arbitrary secure filesystem location outside webroot.
- **Parent Traversal Discovery**: Automatically detects `.env` in parent directories (`dirname(__DIR__, 2)`, etc.) for non-docroot storage topologies.
- **Packaging Defense**: `tools/package_release.php` strictly excludes local `.env` and `.env.tmp.*` files from release archives, providing only `.env.example`.

## Positive Controls Verified

- Session cookies are configured with `HttpOnly`, `SameSite=Lax`, strict mode, cookie-only sessions, and HTTPS-aware secure flag in `includes/session_config.php:16`.
- Login uses CSRF checks, CAPTCHA, throttle checks, prepared statements, password hashing, and session ID regeneration in `auth/login.php:27`, `auth/login.php:66`, and `includes/AuthService.php:89`.
- Upload validation has MIME/signature checks and image dimension checks in `includes/security.php:204`.
- Add-on installation checks extension, size, ZIP entry safety, decompressed size, HMAC signature, and dangerous extensions in `includes/ModuleService.php:254`.
- Apache/Nginx/IIS deny-rule examples exist for sensitive files, install directory, storage, and license server.

## Quick Next Order

1. [Completed] Remove the shared `LICENSE_HMAC_SECRET` requirement from customer installs.
2. [Completed] Make installer production-safe: strict lock enforcement, multiline/null-byte rejection, atomic .env write on success.
3. [Completed] Move `license_server/` packaging separation and deny rules.
4. [Completed] Remove inline event handlers blocked by CSP.
5. [Completed] Vendor critical CDN assets locally (`intl-tel-input`) and remove `style-src 'unsafe-inline'` from CSP.
