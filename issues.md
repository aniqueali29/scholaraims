# ScholarAIMS Security and Logic Audit - Current Status

Audit refresh date: 2026-08-10

## Summary

- Total active issues found: 2
- Critical: 0
- High: 0
- Medium: 1
- Low: 1
- Informational: 0
- Inline handler scan: 0 PHP/HTML inline event-handler attributes found with `rg "\son[a-z]+\s*=|onclick=|onchange=|onsubmit=|onkeyup="`.

Important operational note:

- `APP_KEY`, `LICENSE_HMAC_SECRET`, and `ADDON_SIGNING_SECRET` were moved out of project `.env` and set as Windows user environment variables.
- Restart Apache/XAMPP so PHP receives those environment variables.
- After restart, do not put live secrets back into `.env`.

## Fixed In This Pass

### SA-HIGH-001 - Application Key Remains in Project `.env`

Status: Fixed.

- Removed the live `APP_KEY` from `.env`.
- Set `APP_KEY`, `LICENSE_HMAC_SECRET`, and `ADDON_SIGNING_SECRET` as Windows user environment variables.
- Removed hardcoded license HMAC fallback from `includes/license_helper.php`.
- Removed the hardcoded license server secret from `license_server/config.php`.
- `license_helper.php` and the license server now fail closed when the signing secret is missing.

Files changed:

- `.env`
- `includes/license_helper.php`
- `license_server/config.php`

### SA-HIGH-002 - Public Registration Tenant Resolution Unsafe Global Fallbacks

Status: Fixed.

- Added `includes/registration_context.php`.
- Registration now resolves institution by session/configured institution/host match/single-institution safe case.
- Multi-institution deployments without deterministic context now fail closed instead of selecting the first institution.
- Registration API no longer falls back to a global active session.

Files changed:

- `includes/registration_context.php`
- `registration-portal/index.php`
- `registration-portal/api/get_config.php`
- `registration-portal/api/register.php`
- `.env`

### SA-MED-001 - Registration Uploads Web-Accessible

Status: Fixed.

- New applicant uploads now write to `storage/registration_uploads/`.
- Added deny rules to `storage/.htaccess` and `registration-portal/uploads/.htaccess`.
- Updated attachment viewing/export/admit-card/backup paths to resolve private uploads while retaining old-file compatibility.

Files changed:

- `registration-portal/api/register.php`
- `student_management/api/view_attachment.php`
- `student_management/api/export_attachments.php`
- `registration-portal/print_admit_card.php`
- `includes/BackupEngine.php`
- `storage/.htaccess`
- `registration-portal/uploads/.htaccess`

### SA-MED-002 - CSP Inline Style Attributes Still Allowed

Status: Partially mitigated; migration remaining.

- Inline JavaScript attributes remain blocked with `script-src-attr 'none'`.
- Inline `<style>` blocks are now nonce-only through `style-src 'self' 'nonce-...'`.
- Inline CSS attributes remain allowed with `style-src-attr 'unsafe-inline'` because the current UI still depends on inline `style=""` attributes for layout and image sizing.
- Removing inline CSS now breaks the dashboard UI, including oversized institutional logos.
- Current scan found 1,830 `style=` attributes across PHP/HTML files.
- First migration batch completed: `student_management/index.php` now has 0 `style=` attributes, covering the main dashboard shell, sidebar logo, profile avatar, search empty state, and compose messenger shell.
- Fix by migrating inline style attributes to CSS classes component by component, then set `style-src-attr 'none'`.

Files changed:

- `includes/security_headers.php`

### SA-MED-003 - Add-on Installer Uses General APP Key

Status: Fixed.

- Add-on package signatures now use dedicated `ADDON_SIGNING_SECRET`.
- Existing ZIP size, decompressed size, file-count, path, and extension checks remain in place.
- Installer fails closed if the add-on signing secret is missing.

Files changed:

- `student_management/settings/install_addon.php`

### SA-LOW-001 - License Revocation Cache Delay

Status: Open by design for usability.

- `LicenseHelper::enforce()` now trusts the signed local license cache during normal page loads.
- Remote verification now runs on manual sync, a locally blocked license, or when the local cache is older than 24 hours.
- This prevents repeated license prompts on every reload/session while keeping periodic revocation checks.

Files changed:

- `includes/license_helper.php`

## Previously Fixed / Closed

- Critical public destructive `purge_attendance.php`: file/path no longer found.
- `student_management/student_admissions.php` missing auth/permission/CSRF: fixed.
- `student_management/registration_builder.php` missing auth/permission/CSRF: fixed.
- `student_management/admit_card_builder.php` and `student_management/id_card_builder.php` missing auth/permission/CSRF: fixed.
- SQL injection through registration upload field names: fixed.
- `student_management/api/send_custom_sms.php` missing CSRF/permission checks: fixed.
- `student_management/api/global_search.php` unauthenticated broad enumeration: fixed.
- Backup restore ZIP path traversal: fixed.
- License fail-open on unreachable server: fixed.
- Inline event-handler attributes: fixed.
- Hardcoded email role override in `includes/session_config.php`: fixed.
- Auth/account POST CSRF in `auth/`: fixed.
- Registration duplicate email check: fixed.
- CSP inline script attributes: fixed.
- Attachment viewer inline document rendering: fixed.
- Add-on ZIP bomb/path basics: fixed.

## Verification Performed

- PHP lint passed for all touched PHP files.
- Targeted scan found no remaining live `APP_KEY`, license HMAC secret, add-on signing secret, old license fallback key, unsafe CSP script attributes, old global registration session fallback, or add-on signing with `APP_ENCRYPTION_KEY`.
- CSP is now hardened for script attributes and nonce-protected style blocks; inline style attributes remain the only active CSP compatibility issue.
- Windows user environment variable presence confirmed by length for `APP_KEY`, `LICENSE_HMAC_SECRET`, and `ADDON_SIGNING_SECRET`.
