# Scheduled reports

Open Core → Scheduled Reports or use the shortcut in Background tasks. The owner can create up to 20 schedules, edit, pause, resume, run immediately or delete them. Deleting a schedule stops future runs. Generated summaries remain available for 90 days. History lists the latest 50 runs. Background tasks → Exports includes up to 20 recent runs alongside other exports.

## Custom Report Builder

Choose a permitted source, name the report and select a grouping. Every source supports category, day and month. Enrollment also supports section and shift. The contains filter applies to the source category before grouping. Sort by label or record count. The grouping column stays first. Select other columns in display order. Deselect and reselect a column to move it to the end. Available measures include records, percentage of matching records, and first and last dates. Financial reports also support total, average, minimum and maximum amounts per group. Select at least one numeric measure. The overall average is calculated across matching records.

Add up to six conditions and match all or any of them. Text comparisons support contains, equals and excludes. Financial amount comparisons apply to individual records before aggregation. Date, category search, tenant and academic session restrictions always apply, even in Any mode.

Bar and line charts visualize a selected numeric column in the current sort order. For chronological trends, group by day or month and sort by label ascending. The print view plots up to 24 groups with the full table below it. Excel contains all selected data columns without a chart. Preview shows up to ten groups and totals for the entire selection without saving or sharing anything.

Choose On demand for a reusable template, then Run now to generate a snapshot. Edit the repeat interval to enable automatic delivery. Templates and schedules share the 20-item limit.

Automatic uses the timing rules below. Custom dates include both endpoints and stay fixed on repeat runs. Last N days includes the run date and supports 1–366 days. Previous calendar month uses the last complete month. Dates for outstanding balances and open loans filter current records by due date. Enrollment dates filter currently active students. These sources do not reconstruct past balances or historical enrollment.

## Recipient groups

Owners with Staff Management access can create personal groups of 1–50 other verified, active staff at the same institution. Select one group per report or leave Only me selected. At least one member must have source access when saving. Each run checks permissions again and shares the result through Task Center and Run history only with eligible members. Personal and group email are separate options, both off by default. Group email requires Staff Management, the permission to publish announcements and send messages, and enabled staff email. Each eligible recipient receives a separate sign-in link through the centralized mail service. Group addresses and report contents are omitted. The worker checks the recipient account, address, share, report permissions and sender permissions again before dispatch. Run details show initial email states. Use Email Center for later delivery events.

Opening or downloading requires current source access. Removing a member revokes their access to previous group runs. New members receive future runs only. Detach a group from every schedule and template before deleting it. Deleting a group removes its shared access while preserving owner history.

## Scope and timing

A schedule keeps its original academic session and uses the institution timezone captured on save. Daily reports cover today through the run time. Weekly and monthly reports cover the last 7 and 30 calendar days including today. Monthly run dates are limited to days 1–28. Overdue schedules run once when the worker resumes. A generation error schedules a retry after 15 minutes.

- Attendance counts daily scan records by status. Staff need institution-wide scanner access and scan record permission.
- Admission intake counts vouchers by issue date and workflow stage. Staff need institution-wide academic scope and admission reports access.
- Active students by class counts active records in the selected session at run time. Staff need institution-wide academic scope and academic directory access.
- Open student library loans counts unreturned loans for students in the selected session. It separates overdue, due today and upcoming items. Staff need library analytics or full library access. Staff loans are excluded.
- Fee collections show gross captured payments and paid admission form fees by payment method. Outstanding dues show unpaid invoice balances at run time. Both require finance report access and export permission.

The worker rechecks access and pauses schedules that lose authorization. Owners can open results via Task Center, print or save PDF from the browser, or download Excel. Optional notices use the verified owner's address and the staff management email policy. They contain a sign-in link and no report data. Email status is separate from generation status.

## Staff notifications

Workspace settings → In-app notifications controls the bell and dashboard widget. Announcements and approval requests start enabled. Report completion, report failures and personal library reminders are opt-in. The settings sync across devices. Muting an alert leaves the corresponding task, approval or loan in place.

Report notifications link to authorized runs in the current Task Center feed. Personal loan reminders appear the day before the due date, on the due date and when overdue. An overdue reminder stays read until its due date or status changes. These preferences do not change email delivery.

## Installation

Existing installations need the normal database migration runner in tools/run_database_migrations.php through m349_report_builder. Fresh installations use install/schema.sql. The existing email queue worker checks up to 20 due schedules per institution on each invocation. Schedule it once per minute. Keep APP_URL configured for notices.

When email is disabled and only report generation is needed, run `php tools/run_email_queue_worker.php --reports-only` every minute. This mode skips mail delivery, security alerts and admission maintenance. Keep any existing maintenance jobs in place.

## Isolated verification

Use a disposable loopback MariaDB instance on port 33548 with a data directory named DEV_TEST_reports_348 and an empty DEV_TEST_reports database. Import install/schema.sql followed by tests/DEV_TEST_scheduled_reports.sql. Set DEV_TEST_REPORT_PORT to 33548. Run these checks sequentially.

1. Run `php tests/test_scheduled_reports.php` from the project root for generation, permissions and mock email delivery. The test starts two PHP workers against the same locked schedule, checks pause handling and forces a failure after queueing to verify rollback.
2. Run `php tests/test_scheduled_report_session.php` from the project root for staff sign-in, session enforcement, mixed task history and expiry.
3. From playwright run `node helpers/check_scheduled_reports.js` for browser coverage. The fixture serves the page on a temporary loopback port and routes actions to the isolated PHP service. It uses local assets and a synthetic session. It does not exercise the Apache login page or licensing endpoint.

Discard the test instance after verification.
