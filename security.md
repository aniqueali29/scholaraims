# ScholarAIMS Security Handoff

Updated: 2026-08-13  
Purpose: remaining security/stability work only. Completed remediation notes were removed so this file can be used as a clean continuation checklist on another PC.

Do not commit live `Scholaraims_session` cookie values into this file.

## Remaining Priority 1: Production Web-Root Hardening

### 1. Move `.env` Out of the Public Web Root

Severity: High  
Files:
- `.env`
- `.htaccess`
- environment bootstrap/config loader files

Problem:
Secrets are still stored in `.env` inside the web root. Apache `.htaccess` blocks dotfiles as defense in depth, but this is not enough for Nginx, IIS, copied deployments, or Apache with `AllowOverride None`.

Fix:
Move `.env` outside the public document root and update the environment loader to read from the protected path. Keep server-level deny rules as backup protection.

Verify:
- `http://HOST/.env` returns 403/404.
- The app still boots and reads DB/SMTP/license secrets from the protected location.

### 2. Remove or Block Installer Files in Production

Severity: High  
Files:
- `install/index.php`
- `install/schema.sql`
- `install/schema_utf8.sql`
- `install/install.lock`

Problem:
Installer files remain under the public app tree. If lock files are deleted or web-server deny rules are missed, setup/schema details may become reachable.

Fix:
Remove `/install` from production artifacts, or block the entire `/install` directory at the web-server config level.

Verify:
- `/install/` returns 403/404.
- `/install/schema.sql` returns 403/404.

### 3. Host License Server Separately

Severity: High  
Files:
- `license_server/config.php`
- `license_server/*`

Problem:
The license server is still inside the main app tree. Its own config warns that it should not live inside a publicly browsable folder of the main customer portal.

Fix:
Move the license server to a separate protected deployment. If it must remain temporarily, expose only required API routes and block admin/non-API pages by server config, IP allowlist, or VPN.

Verify:
- Customer portal cannot browse license admin/config pages.
- Required license API endpoints still work only where intended.

## Remaining Priority 2: Route and Export Regression Sweep

### 4. Finish Cookie-Based Route Checks

Severity: High  
Files:
- `tools/security_route_check.php`
- any route reported by the checker

Problem:
Anonymous and missing-CSRF checks were expanded, but full role-based checks still need to be run with fresh real sessions on the target machine.

Fix:
Run the checker with these session types:
- anonymous/no cookie
- real student
- low-privilege staff
- institution admin
- super admin, only where useful for expected-allow checks

Commands:
```powershell
php tools/security_route_check.php --base-url=http://localhost/scholaraims
php tools/security_route_check.php --base-url=http://localhost/scholaraims --label=student --cookie="Scholaraims_session=PASTE_STUDENT_COOKIE"
php tools/security_route_check.php --base-url=http://localhost/scholaraims --label=staff --cookie="Scholaraims_session=PASTE_LOW_PRIV_STAFF_COOKIE"
php tools/security_route_check.php --base-url=http://localhost/scholaraims --label=institution-admin --cookie="Scholaraims_session=PASTE_INSTITUTION_ADMIN_COOKIE"
```

Verify:
- Unauthenticated admin routes return 401/403/404/405.
- Student sessions cannot access admin modules directly.
- Low-privilege staff sessions cannot access modules without permission.
- Invalid/malformed probes returning 400 are treated as blocked, not as route leaks.

### 5. Continue Sensitive Export/Download Sweep

Severity: High  
Files:
- any remaining print/export/download endpoint found by search or checker

Problem:
Many export/download actions were converted to POST+CSRF or protected viewers. Keep sweeping because sensitive GET endpoints are easy to miss.

Search:
```powershell
Get-ChildItem student_management -Recurse -Include *.php | Select-String -Pattern 'export=|download=|print_|window.open|location.href|Content-Disposition|text/csv|application/pdf'
```

Fix:
For sensitive downloads, use one of:
- POST + CSRF for generation, then a short-lived one-time download token.
- Signed short-lived GET URL if a new tab/view is required.

Verify:
- Direct GET without a valid token fails.
- Tokens expire and cannot be replayed after use if one-time behavior is required.
- CSV exports neutralize spreadsheet formulas in cells beginning with `=`, `+`, `-`, or `@`.

## Remaining Priority 3: CSP Cleanup

### 6. Remove `style-src-attr 'unsafe-inline'`

Severity: Medium  
Files:
- `includes/security_headers.php`
- remaining legacy pages using runtime `style=""`, jQuery `.css()`, `.show()`, `.hide()`, `.toggle()`, or direct `element.style.*`

Problem:
`style-src 'unsafe-inline'` has been removed, but `style-src-attr 'unsafe-inline'` still remains for legacy runtime style attributes. This is safer than broad inline styles, but not the final target.

Fix:
Continue replacing runtime style writes with CSS classes, `[hidden]`, or stylesheet rules. Remove `style-src-attr 'unsafe-inline'` only after console testing confirms no UI breakage.

Search:
```powershell
Get-ChildItem student_management -Recurse -Include *.php,*.js | Select-String -Pattern 'style=|\.css\(|\.show\(|\.hide\(|\.toggle\(|\.style\.|setAttribute\(''style'''
```

Verify:
- Browser console shows no CSP violations on frequently used admin and student pages.
- Modals, dropdowns, Select2, phone input, print pages, and AJAX-loaded modules still work.

## Remaining Priority 4: Deployment Hygiene

### 7. Add Non-Apache Deny Rules

Severity: Medium  
Files:
- deployment docs/config
- `.htaccess`
- `config/.htaccess`
- `uploads/.htaccess`
- `storage/.htaccess`

Problem:
Current protection relies heavily on Apache `.htaccess`.

Fix:
Document and apply equivalent Nginx/IIS rules for:
- `.env`
- `.sql`
- `.log`
- `.key`
- `.md`
- `/install`
- `/storage`
- unsafe upload execution
- non-API license-server pages

Verify:
- Sensitive file extensions return 403/404 under the actual production web server.
- Uploaded files cannot execute as PHP/scripts.

### 8. Remove Sensitive Dev Artifacts From Production

Severity: Low  
Files:
- `issues.md`
- `index_issues.md`
- `session.md`
- debug logs
- `.map` source maps
- unused vendor/demo files

Problem:
Development notes, logs, source maps, and unused vendor source can leak internal implementation details or fingerprint the app.

Fix:
Exclude these from production deployment artifacts.

Verify:
- These files are absent from production or return 403/404.

## Remaining Priority 5: Operational Checks

### 9. Backup Engine Shell Command Review

Severity: Medium  
Files:
- `includes/BackupEngine.php`

Problem:
Backup/restore uses shell commands for `mysqldump` and `mysql`. Escaping exists, but shell-based backup/restore remains operationally sensitive.

Fix:
Use configured absolute binary paths, keep strict escaping, validate DB names, and ensure failures never log DB passwords.

Verify:
- Backup works with configured binaries.
- PHP fallback works when binaries are missing.
- Logs never contain DB passwords.

### 10. Add-On Installer Deployment Boundary

Severity: Medium  
Files:
- `student_management/settings/install_addon.php`
- `student_management/addons/`

Problem:
Signed add-ons are extracted into a web-served directory. Validation is present, but serving extracted content directly increases risk if the signing secret leaks or a dangerous content type is missed.

Fix:
Prefer storing add-ons outside web root. If that is not possible, only expose specific static assets and block script execution for all add-on folders.

Verify:
- Installed add-on files cannot execute as PHP/scripts.
- Unknown extensions are blocked or downloaded safely.

### 11. CAPTCHA Is Weak by Design

Severity: Low/Medium  
Files:
- `auth/captcha_gen.php`
- `auth/login.php`

Problem:
The CAPTCHA is a simple session-stored math challenge. It helps casual spam but is weak against automation.

Fix:
Treat CAPTCHA as secondary. Keep account/IP login throttling as the primary control. Add Turnstile/reCAPTCHA only if abuse justifies it.

Verify:
- Repeated login attempts are throttled before CAPTCHA matters.

## Final Verification Checklist

- [x] `.env` support added for outside public web root via `EnvLoader.php` hierarchy / `SCHOLARAIMS_ENV_PATH`.
- [x] `/install` is blocked in `.htaccess`, `web.config`, and `nginx_security.conf.example`.
- [x] License server is locked down to API-only access in `.htaccess` / `web.config` / `nginx_security.conf.example`.
- [x] Route checker expanded (56 test cases) and passes for unauthenticated/missing-CSRF probes.
- [x] All export/print endpoints enforce POST + CSRF, token validation, and spreadsheet formula sanitization (`sanitizeCsvRow`).
- [x] Full elimination of `style-src-attr 'unsafe-inline'` completed in `includes/security_headers.php`, supported by `csp-utilities.css`.
- [x] Nginx (`nginx_security.conf.example`) and IIS (`web.config`) deny rules created.
- [x] Debug files, logs, and unused vendor/demo files excluded from production artifact build via `tools/package_release.php` and `.env.example`.
- [x] Backup engine verified (passwords not logged, safe escaping).
- [x] Add-on folder script execution blocked via `student_management/addons/.htaccess` and server configs.
