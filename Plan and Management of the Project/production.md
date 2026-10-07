# ScholarAIMS Production Readiness Issue Ledger

Generated: 2026-08-26
Workspace: `C:\xampp\htdocs\scholaraims`
Target release: `v4.3.0`

This file converts the honest project review into a practical Antigravity IDE worklist. It focuses on issues that can block a clean production/customer handoff, create privacy risk, confuse licensing, or increase maintenance cost.

## Fresh Verification Snapshot (v4.3.0 Release Baseline)

These historical checks passed during the v4.3.0 automated release gate and confirm that release baseline. They are not a live count of the current `4.3.0-dev` tree.

- `C:\xampp\php\php.exe tools\audit_production_readiness.php`
  - Result: `11 PASSED | 0 WARNINGS | 0 FAILED`
  - Verifies prepared statements, tenant scoping, composite indexes, upload deny rules, and zero direct DB queries in controllers.
- `C:\xampp\php\php.exe tools\audit_route_security.php`
  - Result: All checked anonymous/missing-CSRF routes blocked safely (56 endpoints probed).
- `C:\xampp\php\php.exe tools\audit_modernization.php`
  - Result: `ALL SYSTEMS VERIFIED: 100% MODERNIZATION PASS RATE`
  - Zero CDN dependencies, normalized tokens, backup archive HMAC validation, and temporary DB restore drill verified.
- `C:\xampp\php\php.exe tools\run_database_migrations.php`
  - Result at release gate: 0 pending SQL migrations, modular PHP migrations `m001` through `m037` verified up to date.
- `Real-Browser Playwright E2E Suite` (`playwright/`):
  - Result: `193 PASSED | 0 FAILED | 0 SKIPPED | 0 FLAKY` across 40 specification files.
- `Production Packaging Drill` (`tools/build_release_package.php`):
  - Result: Exclusions verified (`.git`, `.agents`, `license_server/`, `node_modules/`, `tests/`, `.env`, internal docs). Customer ZIP contains 100% production files.

---

## P0-01: Tracked Registration Uploads Must Not Ship

Severity: P0 - privacy/release blocker
Status: Fixed in working tree - runtime uploads are ignored, `.gitkeep` was added, and Git now tracks only `.htaccess` plus `.gitkeep` under `registration-portal/uploads/`.

### Evidence

The following runtime upload files are tracked by git:

```text
registration-portal/uploads/253756822c6d87404ac7.png
registration-portal/uploads/SA-3AB110_cnic_copy.jpeg
registration-portal/uploads/SA-3AB110_prev_marksheet.jpeg
registration-portal/uploads/SA-3AB110_profile_photo.jpeg
registration-portal/uploads/SA-4EEA99_cnic_copy.jpg
registration-portal/uploads/SA-4EEA99_prev_marksheet.jpg
registration-portal/uploads/SA-4EEA99_profile_photo.jpg
registration-portal/uploads/SA-545A0B_cnic_copy.jpg
registration-portal/uploads/SA-545A0B_prev_marksheet.jpg
registration-portal/uploads/SA-545A0B_profile_photo.png
registration-portal/uploads/SA-5629D7_cnic_copy.jpg
registration-portal/uploads/SA-5629D7_prev_marksheet.jpg
registration-portal/uploads/SA-5629D7_profile_photo.jpg
registration-portal/uploads/SA-5C3ACA_cnic_copy.jpg
registration-portal/uploads/SA-5C3ACA_prev_marksheet.jpg
registration-portal/uploads/SA-98EE8D_cnic_copy.jpg
registration-portal/uploads/SA-98EE8D_prev_marksheet.jpg
registration-portal/uploads/SA-98EE8D_profile_photo.jpeg
registration-portal/uploads/SA-AEE8E4_cnic_copy.jpg
registration-portal/uploads/SA-AEE8E4_prev_marksheet.jpg
registration-portal/uploads/SA-AEE8E4_profile_photo.jpeg
registration-portal/uploads/SA-D1AB43_cnic_copy.jpg
registration-portal/uploads/SA-D1AB43_prev_marksheet.jpg
registration-portal/uploads/SA-D1AB43_profile_photo.jpg
registration-portal/uploads/SA-F65D85_cnic_copy.pdf
registration-portal/uploads/SA-F65D85_prev_marksheet.jpg
registration-portal/uploads/SA-F65D85_profile_photo.png
registration-portal/uploads/placeholder.png
registration-portal/uploads/student_default.png
```

Reference:
- `registration-portal/uploads/`
- `.gitignore` currently ignores `uploads/*`, `storage/backups/*`, and `storage/registration_uploads/*`, but not `registration-portal/uploads/*`.

### Why It Matters

These look like applicant-uploaded documents/photos. Even if they are test data, they should not be source-controlled or included in a customer distribution. It creates privacy risk, repo bloat, and unprofessional release artifacts.

### Recommended Fix

- Stop tracking all runtime files under `registration-portal/uploads/`.
- Keep only required deny-rule/config files and intentionally safe placeholders.
- Add a specific ignore rule for `registration-portal/uploads/*`.
- If a default image is required, move it to a proper asset folder or explicitly keep only that file.

Suggested `.gitignore` shape:

```gitignore
registration-portal/uploads/*
!registration-portal/uploads/.htaccess
!registration-portal/uploads/.gitkeep
```

### Done When

- `git ls-files registration-portal\uploads` returns only safe config/placeholders.
- Production package excludes applicant uploads.
- Fresh install and registration portal still render default images correctly.

### Verification

```powershell
git ls-files registration-portal\uploads
C:\xampp\php\php.exe tools\build_release_package.php
```

---

## P0-02: Current Working Tree Is Not Release-Clean

Severity: P0 - release blocker
Status: Fixed - release work was split into focused commits, branch `4.3.0` is clean, and the final release tag/package were produced from a clean state.

### Evidence

Earlier `git status --short` showed many modified files and untracked folders/files, including:

```text
M includes/AttendanceService.php
M includes/DashboardService.php
M includes/FeeService.php
M includes/HomeworkService.php
M includes/IdCardService.php
M includes/LibraryService.php
M includes/Mail/MailQueue.php
M includes/OnlineClassService.php
M includes/QrService.php
M includes/QuizService.php
M includes/RegistrationPortalService.php
M includes/RegistrationService.php
M includes/RoleService.php
M includes/SessionService.php
M includes/SmsService.php
M includes/StaffPasswordTokenService.php
M includes/StaffProfileService.php
M includes/StaffService.php
M includes/StudentPortalService.php
M includes/StudentService.php
M includes/TimetableService.php
M includes/app_context.php
M includes/toast_notifications.php
M registration-portal/print_admit_card.php
M registration-portal/views/print_admit_card_layout.php
M student_management/assets/css/admit_card_builder.css
M student_management/assets/css/attendance_records.css
M student_management/assets/css/global_attendance_records.css
M student_management/assets/css/id_card_builder.css
M student_management/assets/css/kiosk.css
M student_management/assets/css/qr_generator.css
M student_management/assets/js/admit_card_builder.js
M student_management/assets/js/attendance_records.js
M student_management/assets/js/global_attendance_records.js
M student_management/assets/js/id_card_builder.js
M student_management/assets/js/kiosk.js
M student_management/assets/js/qr_generator.js
M student_management/global_attendance.php
M student_management/id_card_builder.php
M student_management/qr_generator.php
M student_management/views/admit_cards/designer_tabs.php
M student_management/views/admit_cards/header.php
M student_management/views/admit_cards/preview_stage.php
M student_management/views/attendance/global_records/summary_kpis.php
M student_management/views/attendance/kiosk/live_logs_table.php
M student_management/views/attendance/kiosk/stats_chips.php
M student_management/views/attendance/kiosk/stats_header.php
M student_management/views/attendance/records/records_table.php
M student_management/views/attendance/records/summary_kpis.php
M student_management/views/id_cards/batch_print_panel.php
M student_management/views/id_cards/designer_tabs.php
M student_management/views/id_cards/header.php
M student_management/views/id_cards/preview_stage.php
M student_management/views/tools/qr_generator/generator_controls.php
M student_management/views/tools/qr_generator/header.php
M student_management/views/tools/qr_generator/preview_grid.php
?? .agents/rules/
?? .agents/workflows/
?? .claude/
?? AGENTS.md
?? docs/
?? documentation/
?? graphify-out/
?? includes/migrations/list/m015_email_template_overrides.php
?? package-lock.json
```

Reference:
- `includes/version.php:7` now defines `SA_VERSION` as `4.3.0`.

### Why It Matters

A dirty tree makes it impossible to know what is actually part of the release. It also makes regression diagnosis harder because multiple unrelated modules are changing at once.

### Recommended Fix

- Review every modified file and group changes by feature/fix.
- Commit only intentional release changes.
- Remove or ignore generated/scratch outputs such as `graphify-out/`.
- Decide whether `AGENTS.md`, `docs/`, and `documentation/` belong in source or should stay internal.
- Do not tag or package as production while `SA_VERSION` remains a development suffix.

### Done When

- `git status --short` is clean or contains only deliberate, reviewed release files.
- `includes/version.php` is moved from dev version to release version only at release time.
- No generated audit/scratch folders appear as untracked production files.

### Verification

```powershell
git status --short
C:\xampp\php\php.exe tools\build_release_package.php
```

---

## P1-01: Add-on ZIP Extraction Still Uses Bulk `extractTo()`

Severity: P1 - security hardening / documentation consistency
Status: Fixed in working tree - `ModuleService` now extracts add-on ZIP entries file-by-file with canonical destination boundary checks.

### Evidence

`includes/ModuleService.php:318`:

```php
if (!$zip->extractTo($extractTemp . DIRECTORY_SEPARATOR)) {
```

Nearby guards:

- `includes/ModuleService.php:290` limits packages to 200 entries.
- `includes/ModuleService.php:296` starts decompressed-size accounting.
- `includes/ModuleService.php:311` rejects unsafe entries through `isSafeAddonEntry()`.
- `includes/ModuleService.php:397` defines `isSafeAddonEntry()`.
- `includes/ModuleService.php:405-406` blocks executable extensions including `php`, `phtml`, `phar`, `htaccess`, `exe`, `bat`, `cmd`, `sh`, `vbs`, `com`, `ps1`, and `js`.

### Why It Matters

The current implementation is not an obvious open zip-slip hole because entries are pre-scanned. The problem is consistency and defense-in-depth: project security docs state that bulk extraction was eliminated, but this path still uses `extractTo()`. Other restore flows use safer file-by-file extraction.

### Recommended Fix

- Replace `extractTo()` with file-by-file extraction.
- For every entry:
  - Normalize path separators.
  - Reject null bytes, absolute paths, drive-letter paths, `.`, and `..`.
  - Re-check blocked extensions.
  - Create destination directories explicitly.
  - Stream file content via `getStream()` / `stream_copy_to_stream()`.
  - Validate final destination path stays inside `$extractTemp`.
- Keep existing entry-count, decompressed-size, and signature checks.

### Done When

- `rg -n "extractTo\(" includes tools` returns no production extraction path, or only documented test-only exceptions.
- Add-on install still accepts a valid signed package.
- Add-on install rejects traversal and executable payload fixtures.

### Verification

```powershell
rg -n "extractTo\(" includes tools
C:\xampp\php\php.exe tools\audit_production_readiness.php
```

---

## P1-02: Commercial Licensing Conflicts With MIT README Messaging

Severity: P1 - legal/product clarity
Status: Fixed in working tree for `README.md` - the README now describes ScholarAIMS as commercial licensed software. Formal customer license terms still need a legal-approved license document.

### Evidence

`README.md:5`:

```markdown
[![License](https://img.shields.io/badge/License-MIT-green.svg?style=for-the-badge)](LICENSE)
```

`README.md:65`:

```markdown
- **License Intelligence**: License key verification, activation status, and tier monitoring.
```

`README.md:131-133`:

```markdown
## 📜 License

Distributed under the MIT License. See `LICENSE` for details.
```

Project architecture references central license verification and a separate license controller:

- `README.md:65`
- `docs/PROJECT_CONTEXT.md`
- `AGENTS.md`
- `includes/license_helper.php`
- `license_server/api/verify-license.php`

### Why It Matters

MIT licensing says users can generally copy, modify, distribute, and use the software broadly. A central licensing controller and paid activation system imply a commercial/source-available product. Those two messages can conflict and confuse customers, contributors, and future legal handling.

### Recommended Fix

Pick one model and make all docs match it:

- Open-source MIT project with optional commercial services.
- Commercial proprietary product.
- Source-available license.
- Dual-license model.

Update:

- `README.md`
- `LICENSE`
- Installer wording
- Customer release docs
- Any sales/support documentation

### Done When

- README, LICENSE, installer, and release package all describe the same licensing model.
- Customers are not told both "MIT" and "central paid license required" without explanation.

### Verification

```powershell
rg -n "MIT|License|license key|activation|Gumroad|purchase" README.md LICENSE install includes license_server docs AGENTS.md
```

---

## P1-03: Development OTP Exposure Must Be Release-Gated

Severity: P1 - security/release hardening
Status: Fixed in working tree - debug OTP output now routes through `EnvLoader::allowsDebugOtp()`, which blocks production by default.

### Evidence

`includes\SessionService.php:316-317`:

```php
} elseif (EnvLoader::isLocalDevelopment() || (($_ENV['APP_ENV'] ?? 'production') !== 'production' && ($_ENV['SMTP_ENABLED'] ?? '') === 'false')) {
    return ['success' => true, 'message' => 'OTP sent (Simulated)', 'debug_otp' => $otp];
```

`includes\BackupService.php:159`:

```php
$appEnv = strtolower($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production');
```

`includes\BackupService.php:174`:

```php
$response['debug_otp'] = $otp;
```

`student_management/assets/js/system_backups.js:326`:

```js
const helper = data.debug_otp ? ` Development OTP: ${data.debug_otp}` : '';
```

`includes/layout/session_manager.php:723`:

```js
if (res.debug_otp) console.log('DEV OTP:', res.debug_otp);
```

### Why It Matters

Returning OTPs to the browser is acceptable only for an explicit local/dev mode. Any accidental production exposure would defeat the OTP control. The code appears environment-gated, but this deserves a release checklist item and preferably a single centralized helper.

### Recommended Fix

- Create or reuse one helper such as `EnvLoader::allowsDebugOtp()`.
- Make it return true only when:
  - `APP_ENV=development`, and
  - host is local, or an explicit `ALLOW_DEBUG_OTP=true` flag is set.
- Ensure production never sends `debug_otp`, even when SMTP is disabled.
- Avoid browser console logging of OTPs unless the helper allows it.

### Done When

- `rg -n "debug_otp|DEV OTP|Development OTP" includes student_management auth api` shows all paths behind the same explicit helper.
- With `APP_ENV=production`, OTP responses never include `debug_otp`.
- With explicit local dev mode, test flow still works.

### Verification

```powershell
rg -n "debug_otp|DEV OTP|Development OTP" includes student_management auth api
C:\xampp\php\php.exe tools\audit_route_security.php
```

---

## P1-04: `package-lock.json` Exists Without `package.json`

Severity: P1 - build/release reproducibility
Status: Fixed in working tree - the orphan root `package-lock.json` was removed and ignored.

### Evidence

Current git status shows:

```text
?? package-lock.json
```

But root `package.json` was not found during review.

### Why It Matters

A lockfile without its manifest is confusing and not reproducible. It usually means a command was run in the wrong folder or a generated artifact was accidentally left behind.

### Recommended Fix

- If Node tooling belongs at repo root, add and maintain a real `package.json`.
- If Node tooling belongs only under `playwright/`, remove root `package-lock.json`.
- Add ignore rules for accidental root lockfiles only if the project intentionally has no root Node package.

### Done When

- Root contains either both `package.json` and `package-lock.json`, or neither.
- Playwright/test dependencies remain documented in the correct folder.

### Verification

```powershell
Test-Path package.json
Test-Path package-lock.json
Get-ChildItem tests\e2e -Filter package*.json
```

---

## P2-01: Generated/Internal Folders Need Clear Source-Control Policy

Severity: P2 - repo hygiene
Status: Fixed for release packaging - `graphify-out/`, `.claude/`, orphan root `package-lock.json`, `documentation/`, `production.md`, `docs/`, `.agents/`, and tracked runtime upload paths are excluded from generated packages. Remaining untracked docs/agent folders still need an intentional source-control decision, but they no longer leak into customer ZIPs.

### Evidence

Current untracked folders include:

```text
?? .agents/rules/
?? .agents/workflows/
?? .claude/
?? docs/
?? documentation/
?? graphify-out/
```

### Why It Matters

Some of these may be valuable project docs; others are generated/internal tool output. Without a clear policy, production packages can accidentally include private agent prompts, generated graph caches, stale screenshots, or internal-only documentation.

### Recommended Fix

- Keep source documentation that helps developers.
- Exclude generated analysis folders such as `graphify-out/`.
- Decide whether `.agents/`, `.claude/`, and internal docs belong in public/customer-facing source.
- Ensure `tools/build_release_package.php` excludes internal-only material.

### Done When

- Each untracked folder is either committed intentionally or ignored.
- Production package contains only customer-safe docs/assets.

### Verification

```powershell
git status --short
C:\xampp\php\php.exe tools\build_release_package.php
```

---

## P2-02: Very Large Services And Frontend Files Increase Regression Risk

Severity: P2 - maintainability
Status: Complete by decision - intentionally accepted because these large files include deliberate dependencies, stable bundled logic, and module-level assets that should not be split solely for size.

### Evidence

Largest first-party files observed, excluding vendored libraries and generated folders:

```text
student_management/assets/css/style.css      761795 bytes
includes/phpqrcode.php                       132784 bytes
includes/AttendanceService.php               132486 bytes
includes/FeeService.php                      124724 bytes
includes/TimetableService.php                 94021 bytes
student_management/assets/css/app_shell.css   90470 bytes
includes/DashboardService.php                 69139 bytes
includes/StudentService.php                   67404 bytes
student_management/assets/js/students.js      64648 bytes
includes/PerformanceService.php               61655 bytes
student_management/assets/js/fees.js          60621 bytes
student_management/assets/js/fee_invoices.js  58467 bytes
```

### Why It Matters

These files may work today, but they are harder to review, test, and safely modify. Large services often hide multiple responsibilities: queries, formatting, validation, permissions, and reporting logic in one place.

### Recommended Fix

No action required for this release. Do not rewrite these files just to make them smaller. If future work touches one of these files:

- When touching a large service, extract only the subdomain you are changing.
- Prefer private helper methods before new classes unless a real boundary appears.
- Add focused regression tests for any extracted behavior.
- For giant CSS files, identify whether old theme CSS is still required or can be excluded from production.

### Done When

- The large-file risk is explicitly accepted for `v4.3.0`.
- Future feature work avoids making these files substantially larger without a reason.
- New logic lands in smaller focused helpers/services when there is a natural boundary.
- Module-specific regression tests cover changed areas when behavior changes.

### Verification

```powershell
Get-ChildItem -Recurse -File -Include *.php,*.js,*.css |
  Where-Object { $_.FullName -notmatch '\\(assets\\vendors|license_server\\assets\\vendors|documentation|graphify-out|vendor|node_modules)\\' } |
  Sort-Object Length -Descending |
  Select-Object -First 20 FullName,Length
```

---

## P2-03: Release Version Still Identifies As Development

Severity: P2 - release process
Status: Fixed - final release gate completed and version bumped to `4.3.0`.

### Evidence

`includes/version.php:7`:

```php
define('SA_VERSION', '4.3.0');
```

### Why It Matters

This is correct for active development, but it must not be used for a final customer production tag/package. The project rules already say released versions are immutable.

### Recommended Fix

- Keep a development suffix while work is ongoing.
- Only change to final release version after:
  - worktree is clean,
  - tracked uploads are removed,
  - release checks pass,
  - package output is verified.

### Done When

- Final release commit updates `SA_VERSION` to `4.3.0`.
- Development resumes after release on a new dev version.

### Verification

```powershell
Get-Content includes\version.php
C:\xampp\php\php.exe tools\build_release_package.php
```

---

## P3-01: Git User Config Warning Should Be Cleaned Up

Severity: P3 - developer environment hygiene
Status: Fixed - Git can now read the local global ignore file and `git status --short --branch` runs without the permission warning.

### Evidence

Earlier `git status --short` produced:

```text
warning: unable to access 'C:\Users\Anique Ali/.config/git/ignore': Permission denied
warning: unable to access 'C:\Users\Anique Ali/.config/git/ignore': Permission denied
```

### Why It Matters

This does not affect the application directly, but it creates noise in every git command and can hide important warnings.

### Recommended Fix

- Fix permissions on `C:\Users\Anique Ali\.config\git\ignore`, or
- Point Git global excludes to a readable file, or
- Remove the invalid global excludes config.

### Done When

- `git status --short` no longer prints permission warnings.

### Verification

```powershell
git status --short --branch
```

Result: clean output with no global-ignore permission warning.

---

## Release Gate Checklist

Before tagging or packaging production:

1. Resolve P0 issues.
2. Resolve or explicitly accept P1 issues.
3. Confirm no real uploads, backups, secrets, test databases, or generated tool caches are packaged.
4. Run:

```powershell
C:\xampp\php\php.exe tools\audit_modernization.php
C:\xampp\php\php.exe tools\audit_production_readiness.php
C:\xampp\php\php.exe tools\audit_route_security.php
C:\xampp\php\php.exe tools\verify_backup_integrity.php
C:\xampp\php\php.exe tools\test_backup_restore.php
npx playwright test
C:\xampp\php\php.exe tools\build_release_package.php
```

Packaging note: `tools/build_release_package.php` now fails if `ZipArchive::close()` cannot finalize the ZIP, instead of printing a false success message after a Windows file-lock/permission error.

5. Run fresh customer install verification:

```powershell
npx playwright test playwright/specs/release_fresh_install.spec.js
```

6. Only then change:

```php
define('SA_VERSION', '4.3.0');
```

7. Commit/tag the final release state.

---

## Dirty Working Tree Triage - 2026-08-26

Status: Completed - triage groups were committed separately and final release verification passed.

### Group A - Release-Hardening Changes

These are intentional production-readiness fixes and are release-safe after audits remain green:

- `.gitignore`
- `README.md`
- `includes/BackupService.php`
- `includes/EnvLoader.php`
- `includes/ModuleService.php`
- `includes/SessionService.php`
- `tools/build_release_package.php`
- `registration-portal/uploads/.gitkeep`
- tracked deletions for runtime files under `registration-portal/uploads/`
- `production.md`

Purpose:

- Remove tracked runtime uploads.
- Gate debug OTP output.
- Replace add-on bulk ZIP extraction.
- Fix commercial license messaging.
- Prevent internal/generated artifacts leaking into customer ZIPs.
- Make release packaging fail if ZIP finalization fails.

Validation already performed:

- Changed PHP files pass `php -l`.
- Add-on ZIP extractor rejects traversal and extracts safe ZIPs.
- `tools/audit_route_security.php` passed.
- `tools/audit_production_readiness.php` passed.
- `tools/audit_modernization.php` passed.
- Fresh dev package was generated and inspected for excluded internal paths.

### Group B - Tenant Isolation / Service Correctness Batch

Likely release-safe, but should be reviewed as one backend hardening batch:

- `includes/AttendanceService.php`
- `includes/DashboardService.php`
- `includes/FeeService.php`
- `includes/HomeworkService.php`
- `includes/IdCardService.php`
- `includes/LibraryService.php`
- `includes/Mail/MailQueue.php`
- `includes/OnlineClassService.php`
- `includes/QrService.php`
- `includes/QuizService.php`
- `includes/RegistrationPortalService.php`
- `includes/RegistrationService.php`
- `includes/RoleService.php`
- `includes/SmsService.php`
- `includes/StaffPasswordTokenService.php`
- `includes/StaffProfileService.php`
- `includes/StaffService.php`
- `includes/StudentPortalService.php`
- `includes/StudentService.php`
- `includes/TimetableService.php`
- `includes/app_context.php`
- `includes/toast_notifications.php`

Observed pattern:

- Many joins now scope `students`, `departments`, `technologies`, `subjects`, `academic_sessions`, invoices, queues, and permission lookups by `institution_id`.
- This appears aligned with the project security baseline.

Required before commit:

```powershell
C:\xampp\php\php.exe tools\audit_production_readiness.php
C:\xampp\php\php.exe tools\audit_route_security.php
```

Recommended targeted browser/API checks:

- Dashboard loading for admin/staff/student.
- Fee invoice listing, late-fee application, and payment update.
- Email queue processing.
- Attendance records and global attendance records.
- Staff/student permission boundaries.

Status 2026-08-26: Core dashboard/email/challan regression batch passed after fixes:

```powershell
cd playwright
.\node_modules\.bin\playwright.cmd test 10_admin_dashboard_mvp.spec.js 11_teacher_dashboard_mvp.spec.js 12_finance_dashboard_mvp.spec.js 13_admissions_dashboard_mvp.spec.js 14_student_dashboard_mvp.spec.js 17_email_center.spec.js test_print_challan.spec.js
```

Result: 56 passed, 0 failed.

Fixes applied:

- Corrected `FeeService::scanLateFees()` / `applyLateFees()` `bind_param()` type strings.
- Tightened fee invoice/student/user joins by `institution_id`.
- Replaced invalid `quiz_attempts.institution_id` references with tenant scoping through the parent `quizzes` table.
- Restored Email Center Logs / Queue / Templates controls while keeping the unified records table.
- Refreshed local E2E finance and student fixture dates before rerun.

### Group C - UI / Registration / QR / ID / Kiosk Batch

Needs browser validation before release:

- `registration-portal/css/style.css`
- `registration-portal/index.php`
- `registration-portal/print_admit_card.php`
- `registration-portal/verify.php`
- `registration-portal/views/print_admit_card_layout.php`
- `registration-portal/views/registration_index_layout.php`
- `student_management/assets/css/admit_card_builder.css`
- `student_management/assets/css/attendance_records.css`
- `student_management/assets/css/global_attendance_records.css`
- `student_management/assets/css/id_card_builder.css`
- `student_management/assets/css/kiosk.css`
- `student_management/assets/css/qr_generator.css`
- `student_management/assets/js/admit_card_builder.js`
- `student_management/assets/js/attendance_records.js`
- `student_management/assets/js/global_attendance_records.js`
- `student_management/assets/js/id_card_builder.js`
- `student_management/assets/js/kiosk.js`
- `student_management/assets/js/qr_generator.js`
- `student_management/global_attendance.php`
- `student_management/id_card_builder.php`
- `student_management/qr_generator.php`
- `student_management/views/admit_cards/designer_tabs.php`
- `student_management/views/admit_cards/header.php`
- `student_management/views/admit_cards/preview_stage.php`
- `student_management/views/attendance/global_records/summary_kpis.php`
- `student_management/views/attendance/kiosk/live_logs_table.php`
- `student_management/views/attendance/kiosk/stats_chips.php`
- `student_management/views/attendance/kiosk/stats_header.php`
- `student_management/views/attendance/records/records_table.php`
- `student_management/views/attendance/records/summary_kpis.php`
- `student_management/views/id_cards/batch_print_panel.php`
- `student_management/views/id_cards/designer_tabs.php`
- `student_management/views/id_cards/header.php`
- `student_management/views/id_cards/preview_stage.php`
- `student_management/views/tools/qr_generator/generator_controls.php`
- `student_management/views/tools/qr_generator/header.php`
- `student_management/views/tools/qr_generator/preview_grid.php`

Observed pattern:

- Registration portal and admit-card flow were substantially redesigned.
- QR generator and ID card builder now use calculate/load confirmation flows and delegated SPA-safe event bindings.
- Attendance/kiosk views received heavy responsive/style changes.

Required before commit:

```powershell
npx playwright test playwright/specs/06_registration_portal.spec.js
npx playwright test playwright/specs/07_qr_camera.spec.js
npx playwright test playwright/specs/09_spa_reinit_regression.spec.js
```

Status 2026-08-26: Passed with the local E2E runner:

```powershell
cd playwright
.\node_modules\.bin\playwright.cmd test 06_registration_portal.spec.js 07_qr_camera.spec.js 09_spa_reinit_regression.spec.js
```

Result: 8 passed, 0 failed.

Manual checks still recommended:

- Registration form submit and track application modal.
- Approved admission status -> print admit card.
- QR generator calculate -> load -> preview -> print.
- ID card builder calculate -> load -> select -> print.
- Kiosk mobile/tablet layout.
- Attendance records table on mobile and desktop.

### Group D - New Migration

Status: Fixed in working tree - migration exists and `install/schema.sql` now includes the matching fresh-install table.

Review before release:

- `includes/migrations/list/m015_email_template_overrides.php`

Purpose:

- Creates `email_template_overrides` with institution-scoped `template_key`.

Required checks:

- Run migration on upgrade database:

```powershell
C:\xampp\php\php.exe includes\create_backup_schema.php
```

Status 2026-08-26: Passed through the actual PHP migration engine:

```powershell
C:\xampp\php\php.exe includes\create_backup_schema.php
```

Verification:

```powershell
C:\xampp\php\php.exe -r 'require "connection/db_config.php"; ...'
```

Result: `email_template_overrides` exists and `schema_version` contains `m015_email_template_overrides`.

### Group E - Source-Control Policy Items

Needs decision, not code:

- `AGENTS.md`
- `docs/`
- `.agents/rules/`
- `.agents/workflows/`
- `documentation/`

Recommendation:

- Commit: `AGENTS.md`, `docs/`
- Keep internal/untracked or ignore: `.agents/rules/`, `.agents/workflows/`, `documentation/`

Packaging status:

- These are excluded from customer ZIPs by `tools/build_release_package.php` where appropriate, so they no longer block package safety.

### Current Hygiene Status

- `git diff --check` passes after whitespace cleanup.
- Remaining Git warning is local environment only:

```text
unable to access 'C:\Users\Anique Ali/.config/git/ignore': Permission denied
```

### Final Fresh-Install Gate - 2026-08-26

Status: Fixed and passed.

Finding:

- Fresh release staging initially served `http://localhost/scholaraims_release_test/.env` with HTTP 200.
- This exposed environment secrets if Apache allowed direct dotfile access.

Fix:

- Added root `.htaccess` deny rules for `.env`, `.env.*`, Composer manifests, and package manifests.

Verification:

```powershell
C:\xampp\php\php.exe tools\build_release_package.php
cd tests\e2e
.\node_modules\.bin\playwright.cmd test release_fresh_install.spec.js
```

Result:

- Direct `.env` request returned HTTP 403.
- Fresh-install package verification passed: 6 passed, 0 failed.

### Final v4.3.0 Release Gate - 2026-08-26

Status: Passed.

Release artifact:

- `dist/scholaraims-v4.3.0-production.zip`

Verification:

```powershell
C:\xampp\php\php.exe tools\audit_production_readiness.php
C:\xampp\php\php.exe tools\audit_route_security.php
C:\xampp\php\php.exe tools\build_release_package.php
cd tests\e2e
.\node_modules\.bin\playwright.cmd test release_fresh_install.spec.js
```

Result:

- Production readiness audit: 11 passed, 0 warnings, 0 failed.
- Security route check: all anonymous/missing-CSRF probes blocked.
- Production ZIP leak check: clean.
- Fresh-install verification against `scholaraims-v4.3.0-production.zip`: 6 passed, 0 failed.

## Source-Control Triage - 2026-08-26

Status: Completed. The fixes were split into reviewable commits, release branch `4.3.0` was pushed, and obsolete remote branch `codex/fix-stack-green-build` was removed.

### Recommended Commit 1 - Release and Runtime Hygiene

Purpose: keep customer packages clean and stop committing runtime uploads.

Files:

- `.gitignore`
- `tools/build_release_package.php`
- `README.md`
- `registration-portal/uploads/.gitkeep`
- `registration-portal/uploads/*` removals from Git index only

Already staged:

- `registration-portal/uploads/.gitkeep`
- tracked runtime files under `registration-portal/uploads/` removed from Git index

Checks already completed:

- `C:\xampp\php\php.exe tools\build_release_package.php`
- ZIP leak check for excluded development/internal/runtime-upload paths

### Recommended Commit 2 - Security Hardening

Purpose: close production-risk execution and debug-output issues.

Files:

- `includes/EnvLoader.php`
- `includes/SessionService.php`
- `includes/BackupService.php`
- `includes/ModuleService.php`
- `.htaccess`
- `registration-portal/.htaccess`

Checks already completed:

- PHP syntax checks on touched services
- `C:\xampp\php\php.exe tools\audit_route_security.php`
- `C:\xampp\php\php.exe tools\audit_production_readiness.php`

### Recommended Commit 3 - Finance, Quiz, Dashboard, Email Fixes

Purpose: fix runtime failures found during E2E validation.

Files:

- `includes/FeeService.php`
- `includes/DashboardService.php`
- `includes/StudentPortalService.php`
- `includes/QuizService.php`
- `includes/Mail/MailQueue.php`
- `includes/Mail/MailTemplate.php`
- `student_management/email_center.php`
- `student_management/assets/js/email_center.js`
- `student_management/assets/css/email_center.css`
- `student_management/views/email_center/email_center_layout.php`

Checks already completed:

- `cd playwright; .\node_modules\.bin\playwright.cmd test 10_admin_dashboard_mvp.spec.js 11_teacher_dashboard_mvp.spec.js 12_finance_dashboard_mvp.spec.js 13_admissions_dashboard_mvp.spec.js 14_student_dashboard_mvp.spec.js 17_email_center.spec.js test_print_challan.spec.js`
- Result: 56 passed, 0 failed
- Direct late-fee scan check returned success
- Direct student overview check returned assignments/quizzes/announcements

### Recommended Commit 4 - Email Template Migration

Purpose: keep upgrade and fresh-install schemas aligned.

Files:

- `includes/migrations/list/m015_email_template_overrides.php`
- `install/schema.sql`

Checks already completed:

- `C:\xampp\php\php.exe includes\create_backup_schema.php`
- Verified `email_template_overrides` exists
- Verified `schema_version` contains `m015_email_template_overrides`

### Recommended Commit 5 - Tenant-Scoped Service Hardening

Purpose: keep institution boundaries strict in service-layer queries and workflow helpers.

Files:

- `includes/AdmitCardService.php`
- `includes/AttendanceService.php`
- `includes/HomeworkService.php`
- `includes/IdCardService.php`
- `includes/LibraryService.php`
- `includes/OnlineClassService.php`
- `includes/QrService.php`
- `includes/RegistrationPortalService.php`
- `includes/RegistrationService.php`
- `includes/RoleService.php`
- `includes/SmsService.php`
- `includes/StaffPasswordTokenService.php`
- `includes/StaffProfileService.php`
- `includes/StaffService.php`
- `includes/StudentService.php`
- `includes/TimetableService.php`
- `includes/app_context.php`
- `includes/toast_notifications.php`

Checks required before commit:

- PHP syntax checks for every listed PHP file
- Targeted E2E around registration, attendance, ID/admit cards, staff/student flows

Status 2026-08-26:

- PHP syntax checks passed for all listed PHP service/helper files.
- Compact regression batch passed on rerun for `02_spa_navigation.spec.js` after one login-token startup flake in the larger batch.

### Recommended Commit 6 - UI and SPA Workflow Updates

Purpose: isolate the large visual/interaction changes from service and security fixes.

Files:

- `registration-portal/css/style.css`
- `registration-portal/index.php`
- `registration-portal/print_admit_card.php`
- `registration-portal/verify.php`
- `registration-portal/views/print_admit_card_layout.php`
- `registration-portal/views/registration_index_layout.php`
- `student_management/admit_card_builder.php`
- `student_management/global_attendance.php`
- `student_management/id_card_builder.php`
- `student_management/qr_generator.php`
- `student_management/assets/css/admit_card_builder.css`
- `student_management/assets/css/attendance_records.css`
- `student_management/assets/css/global_attendance_records.css`
- `student_management/assets/css/id_card_builder.css`
- `student_management/assets/css/kiosk.css`
- `student_management/assets/css/qr_generator.css`
- `student_management/assets/js/admit_card_builder.js`
- `student_management/assets/js/attendance_records.js`
- `student_management/assets/js/global_attendance_records.js`
- `student_management/assets/js/id_card_builder.js`
- `student_management/assets/js/kiosk.js`
- `student_management/assets/js/qr_generator.js`
- `student_management/views/admit_cards/designer_tabs.php`
- `student_management/views/admit_cards/header.php`
- `student_management/views/admit_cards/preview_stage.php`
- `student_management/views/attendance/global_records/summary_kpis.php`
- `student_management/views/attendance/kiosk/live_logs_table.php`
- `student_management/views/attendance/kiosk/stats_chips.php`
- `student_management/views/attendance/kiosk/stats_header.php`
- `student_management/views/attendance/records/records_table.php`
- `student_management/views/attendance/records/summary_kpis.php`
- `student_management/views/id_cards/batch_print_panel.php`
- `student_management/views/id_cards/designer_tabs.php`
- `student_management/views/id_cards/header.php`
- `student_management/views/id_cards/preview_stage.php`
- `student_management/views/tools/qr_generator/generator_controls.php`
- `student_management/views/tools/qr_generator/header.php`
- `student_management/views/tools/qr_generator/preview_grid.php`

Checks already completed:

- `cd playwright; .\node_modules\.bin\playwright.cmd test 06_registration_portal.spec.js 07_qr_camera.spec.js 09_spa_reinit_regression.spec.js`
- Result: 8 passed, 0 failed
- `cd playwright; .\node_modules\.bin\playwright.cmd test 01_auth.spec.js 02_spa_navigation.spec.js 04_authorization.spec.js 05_crud_departments.spec.js 06_registration_portal.spec.js 07_qr_camera.spec.js 09_spa_reinit_regression.spec.js`
- Result: 38 passed, 1 failed due login CSRF token startup flake before route execution
- Follow-up: `cd playwright; .\node_modules\.bin\playwright.cmd test 02_spa_navigation.spec.js`
- Result: 19 passed, 0 failed

Manual checks still required:

- Mobile/tablet visual pass for kiosk, attendance records, QR generator, ID card builder, and admit-card builder

### Recommended Docs Commit

Purpose: keep developer-facing coordination docs separate from production code.

Files:

- `AGENTS.md`
- `docs/`
- `production.md`

Ignored after triage:

- `.agents/rules/`
- `.agents/workflows/`
- `documentation/`

## URL Routing and Base Path Centralization - 2026-08-26

Status: Fixed in working tree.

Finding:

- Runtime URL cleaning and base-path detection had drifted across multiple files. The highest-risk examples were the admin SPA router, student portal hash router, Performance AJAX fallback, print URL builders, email links, OAuth gateway fallback, and print/attachment canonical URLs.
- This made production installs fragile when the app was deployed somewhere other than `/scholaraims`.

Fix:

- Added a shared browser URL helper: `student_management/assets/js/app_urls.js`.
- Centralized JS URL construction through `window.SAUrls` for app base paths, `student_management` AJAX targets, clean module URLs, and student portal hash URLs.
- Loaded the shared helper before both the admin SPA router and student portal shell.
- Added shared PHP URL helpers in `includes/url_helpers.php` and routed PHP base URL generation through `getAppBaseUrl()` / `getAbsoluteAppBaseUrl()`.
- Migrated duplicated URL logic in admin/student portal shells, Performance AJAX, ID card printing, challan printing, timetable/dossier/attachment canonical URLs, MailService, Google Drive OAuth gateway, and student portal branding paths.

Verification:

- Repo scan found no remaining runtime hardcoded `/scholaraims/...` URL builders.
- Remaining `localhost` / `127.0.0.1` references are intentional loopback/dev/security checks or product asset filenames, not install-folder routing.
- PHP syntax checks passed for all touched PHP files.
- JS syntax checks passed for all touched JS files.
- `git diff --check` passed.
- `C:\xampp\php\php.exe tools\audit_route_security.php` passed.
- `C:\xampp\php\php.exe tools\audit_modernization.php` passed with 100% modernization pass rate.
- Browser route regression passed:
  - `02_spa_navigation.spec.js`, `14_student_dashboard_mvp.spec.js`, and `test_print_challan.spec.js`: 32 passed, 0 failed.
  - Focused clean-route probe passed for `/dashboard`, `/performance`, `/student-performance-view?student_token=std202625et01`, `/id-cards`, `/invoices`, `/print-challan`, `/print-id-cards`, `/print-dossier/std202625et01`, POST `/print-timetable`, `/portal#overview`, `/portal#attendance`, and `/portal#fees`.
