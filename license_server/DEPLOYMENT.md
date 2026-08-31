# License Server Deployment Checklist

Use this checklist when moving the central controller to `https://scholaraims.pro/`.

## 1. Web Server

- Serve the controller over HTTPS only and redirect HTTP to HTTPS at the web-server level.
- Keep `license_server/.env` outside version control and readable only by the web-service account.
- Enable the included `.htaccess` rules, or reproduce their protections in Nginx:
  - deny `.env`, SQL, log, and backup files;
  - deny the `cron/` and `migrations/` paths from web requests;
  - disable directory indexes.
- Verify `https://scholaraims.pro/cron/purge_rate_limits.php` returns `403`.

## 2. Environment

Set these in `license_server/.env` on the production host:

```env
LICENSE_SERVER_DB_HOST=localhost
LICENSE_SERVER_DB_NAME=scholaraims_cms
LICENSE_SERVER_DB_USER=scholaraims_license
LICENSE_SERVER_DB_PASS=replace_with_a_unique_password
LICENSE_SERVER_SECRET=replace_with_a_random_32_plus_character_secret
LICENSE_SERVER_SETUP_SECRET=replace_with_a_different_random_32_plus_character_secret
LICENSE_SERVER_SESSION_TIMEOUT=1800

SMTP_ENABLED=true
SMTP_HOST=...
SMTP_PORT=587
SMTP_USERNAME=...
SMTP_PASSWORD=...
SMTP_FROM_EMAIL=noreply@scholaraims.pro
SMTP_FROM_NAME=Scholar Aims
```

Never copy a customer portal `.env` into this directory.

## 3. Database

1. Run `database-user.sql.example` as the database administrator after replacing its password placeholder.
2. Apply every SQL file in `migrations/` as a database administrator, in filename order.
3. Confirm the runtime user has only `SELECT`, `INSERT`, `UPDATE`, and `DELETE` on the license-server database.

## 4. Cron Jobs

Use absolute paths on the production host. Configure these scheduled commands in Hestia or system cron:

```cron
15 * * * * /usr/bin/php /path/to/license_server/cron/purge_rate_limits.php >> /path/to/license_server/storage/cron-rate-limits.log 2>&1
0 8 * * * /usr/bin/php /path/to/license_server/cron/expiry_reminders.php >> /path/to/license_server/storage/cron-expiry-reminders.log 2>&1
```

Create `license_server/storage/` outside the public web root when possible, and make it writable only by the scheduled-job account.

## 5. Go-Live Checks

1. Sign in with an owner account, enable 2FA, and download recovery codes.
2. Test a fresh password plus authenticator login and one recovery-code login.
3. Test owner reset of a secondary admin's 2FA.
4. Enable the owner-controlled mandatory 2FA policy only after all active admins have enrolled.
5. Run `php tests/test_license_two_factor.php` and `php tests/test_license_flow.php --skip-email` from a protected shell.
