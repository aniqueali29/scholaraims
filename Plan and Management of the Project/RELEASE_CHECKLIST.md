# ScholarAIMS Release & Packaging Procedure

This document defines the formal pre-release validation and packaging pipeline for ScholarAIMS production distributions.

---

## 1. Architecture & Distribution Boundary

> [!IMPORTANT]
> **License Server Isolation**:
> The `license_server/` directory is an independent, stand-alone controller application hosted centrally at `https://scholaraims.pro/` for license issuance, domain verification, and remote activation.
> It contains its own self-contained assets in `license_server/assets/vendors/` and is **NEVER** distributed with the customer application package. The packaging script automatically excludes `license_server/`.

---

## 2. Pre-Release Validation Pipeline

Run the following command sequence from the project root prior to tagging or packaging any release:

```powershell
# 1. Full Modernization Validation Suite (Syntax, UI/CSS Tokens, Live Backup & Restore Drill)
C:\xampp\php\php.exe tools/audit_modernization.php

# 2. Production Readiness & Reality Audit (Tenant Scoping, Prepared SQL, Session & Upload Security)
C:\xampp\php\php.exe tools/audit_production_readiness.php

# 3. Security Route Probe Audit (56 Endpoints Checked for Auth/CSRF Protection)
C:\xampp\php\php.exe tools/audit_route_security.php

# 4. Backup Archive Structural Integrity Audit
C:\xampp\php\php.exe tools/verify_backup_integrity.php

# 5. Live Backup Restore Drill (Temporary DB & Stream Extraction Verification)
C:\xampp\php\php.exe tools/test_backup_restore.php
```

All audit suites must exit with code `0` and reporting `0 FAILED` / `0 WARNINGS`.

---

## 3. Production Release Packaging

Once all pre-flight audits pass, execute the packaging script:

```powershell
C:\xampp\php\php.exe tools/build_release_package.php
```

### Packaging Script Behavior
The packager automatically:
- Reads the semantic version from `includes/version.php` (`SA_VERSION`).
- Creates a clean distribution zip in `dist/scholaraims-v{VERSION}-production.zip`.
- **Excludes Sensitive & Development Artifacts**:
  - `.git`, `.agents/`, and developer tools
  - Active `.env` and `.env.tmp.*` local files (retains clean `.env.example`)
  - `config/license.key`, `config/backup_recovery.key`, and `install/install.lock`
  - `license_server/` (central licensing controller)
  - Runtime upload contents, root/database backups, generated exports, and customer backup archives while retaining security stubs such as `uploads/.htaccess` and `storage/backups/.htaccess`
  - Internal audit notes, test logs, and Markdown documentation (`issue.md`, `walkthrough.md`, `RELEASE_CHECKLIST.md`, etc.)
  - Internal release and rotation tooling

---

## 4. Production Deployment Checklist (For Customers & System Admins)

1. **Unpack Distribution**:
   Extract `scholaraims-v{VERSION}-production.zip` into the web server docroot (e.g. `/var/www/html/scholaraims` or `C:\xampp\htdocs\scholaraims`).

2. **Web Server Security Hardening**:
   - **Apache**: Ensure `AllowOverride All` is enabled so the root [.htaccess](file:///c:/xampp/htdocs/scholaraims/.htaccess) blocks script execution in `storage/` and protects sensitive directories.
   - **Nginx**: Include the rules from [nginx_security.conf.example](file:///c:/xampp/htdocs/scholaraims/nginx_security.conf.example).

3. **Web Installer Wizard**:
   - Navigate to `http://your-domain/install/index.php`.
   - Complete Database connection settings, Admin account setup, and Gumroad license verification.
   - The wizard creates `install/install.lock` and generates the production `.env` with a 256-bit `APP_KEY`.

4. **Environment Verification (`.env`)**:
   Verify the following keys in production `.env`:
   - `APP_ENV=production`
   - `APP_URL=https://your-domain/scholaraims` (Standardizes outbound links in emails)
   - `COOKIE_SECURE=true` (When deployed behind HTTPS/TLS)
   - `APP_KEY=<random-64-char-hex>`

5. **Email Queue Worker**:
   Configure one durable scheduler to run the packaged worker every minute. This is required when `MAIL_MODE=queue` and provides recovery for transient failures from synchronous high-priority admission mail.

   Linux cron example:
   ```bash
   * * * * * /usr/bin/php /var/www/html/scholaraims/tools/run_email_queue_worker.php 100 --daemon >> /var/log/scholaraims-email.log 2>&1
   ```

   Windows installation:
   ```powershell
   powershell -ExecutionPolicy Bypass -File tools\install_email_queue_scheduler.ps1
   ```

8. **Install the SMS/WhatsApp queue worker** (required whenever messaging is enabled):
   ```bash
   * * * * * /usr/bin/php /var/www/html/scholaraims/tools/run_sms_queue_worker.php 10 --daemon >> /var/log/scholaraims-messaging.log 2>&1
   ```
   On Windows/XAMPP, run once as an administrator:
   ```powershell
   powershell -ExecutionPolicy Bypass -File tools\install_sms_queue_scheduler.ps1
   ```
   Confirm `sms_worker_heartbeats.heartbeat_at` remains newer than 120 seconds;
   message delivery must not depend on an open browser session.

   The packaged `tools/install_queue_workers.sh` also schedules admission maintenance
   every five minutes. This expires stale provisional reservations and, when configured
   under Finance Settings → Due Periods, cancels fully unpaid overdue transfer vouchers
   so their destination rolls are released. On hosting panels that do not expose the
   `crontab` command, the existing scheduled email worker runs the same admission
   maintenance routine, so a separate browser request or second daemon is not required.

   Confirm Email Center reports `Worker healthy`. The runner uses a database singleton
   lock, writes a heartbeat every poll, releases ownership deterministically, recovers stale
   message leases, and retries only classified transient failures.

6. **Uncertain Email Reconciliation**:
   An `uncertain` email must never be retried blindly. After verifying its outcome
   in Brevo, reconcile it from a protected server shell:
   ```powershell
   C:\xampp\php\php.exe tools\reconcile_uncertain_email.php --institution=1 --message=<application-uuid> --outcome=delivered --provider-id=<brevo-message-id> --evidence="Brevo event reference and timestamp" --operator=<active-admin-email>
   ```
   Supported outcomes are `provider_accepted`, `delivered`, `bounced`, and
   `dead_letter`. Positive/provider outcomes require the Brevo message ID.

7. **Email Provider Events**:
   - Set `BREVO_WEBHOOK_TOKEN` to a unique random deployment secret. Never reuse an SMTP credential.
   - Configure Brevo's transactional webhook to POST over HTTPS to
     `https://your-domain/scholaraims/api/email_provider_webhook.php` with
     `Authorization: Bearer <BREVO_WEBHOOK_TOKEN>`.
   - Subscribe to request/sent, delivered, deferred, soft bounce, hard bounce, blocked,
     invalid, spam complaint, and unsubscribe events.
   - Send one controlled message and confirm its immutable application message ID moves
     from provider accepted to delivered (or the matching failure state) in Email Center.
     Replaying the same webhook event must not create a second provider-event record.
