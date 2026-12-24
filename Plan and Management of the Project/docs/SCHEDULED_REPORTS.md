# Scheduled reports

Open Core → Scheduled Reports or use the shortcut in Background tasks. The owner can create up to 20 schedules, edit, pause, resume, run immediately or delete them. Deleting a schedule stops future runs. Generated summaries remain available for 90 days. History lists the latest 50 runs. Background tasks → Exports includes up to 20 recent runs alongside other exports.

## Scope and timing

A schedule keeps its original academic session and uses the institution timezone captured on save. Daily reports cover today through the run time. Weekly and monthly reports cover the last 7 and 30 calendar days including today. Monthly run dates are limited to days 1–28. Overdue schedules run once when the worker resumes. A generation error schedules a retry after 15 minutes.

- Attendance counts daily scan records by status. Staff need institution-wide scanner access and scan record permission.
- Admission intake counts vouchers by issue date and workflow stage. Staff need institution-wide academic scope and admission reports access.
- Fee collections show gross captured payments and paid admission form fees by payment method. Outstanding dues show unpaid invoice balances at run time. Both require finance report access and export permission.

The worker rechecks access and pauses schedules that lose authorization. Owners can open results via Task Center, print or save PDF from the browser, or download Excel. Optional notices use the verified owner's address and the staff management email policy. They contain a sign-in link and no report data. Email status is separate from generation status.

## Installation

Existing installations need the normal database migration runner in tools/run_database_migrations.php through m348_scheduled_reports. Fresh installations use install/schema.sql. The existing email queue worker checks up to 20 due schedules per institution on each invocation. Schedule it once per minute. Keep APP_URL configured for notices.

When email is disabled and only report generation is needed, run `php tools/run_email_queue_worker.php --reports-only` every minute. This mode skips mail delivery, security alerts and admission maintenance. Keep any existing maintenance jobs in place.

## Isolated verification

Use a disposable loopback MariaDB instance on port 33548 with a data directory named DEV_TEST_reports_348 and an empty DEV_TEST_reports database. Import install/schema.sql followed by tests/DEV_TEST_scheduled_reports.sql. Set DEV_TEST_REPORT_PORT to 33548. Run these checks sequentially.

1. Run `php tests/test_scheduled_reports.php` from the project root for generation, permissions and mock email delivery. The test starts two PHP workers against the same locked schedule, checks pause handling and forces a failure after queueing to verify rollback.
2. Run `php tests/test_scheduled_report_session.php` from the project root for staff sign-in, session enforcement, mixed task history and expiry.
3. From playwright run `node helpers/check_scheduled_reports.js` for browser coverage. The fixture serves the page on a temporary loopback port and routes actions to the isolated PHP service. It uses local assets and a synthetic session. It does not exercise the Apache login page or licensing endpoint.

Discard the test instance after verification.
