# Security Audit & Code Remediation Tracker (`issues.md`)

This document tracks Static Application Security Testing (SAST via Semgrep) findings across the Scholaraims codebase and records step-by-step remediation details for all 77 findings.

---

## 📊 Summary of 77 Semgrep SAST Findings

- **Latest Scan Run:** 77 Code Findings across 261 files.
- **Remediation Strategy:** Real vulnerabilities (SQLi, XSS, Path Traversal, Command Injection) have been remediated with parameterized prepared statements, `htmlspecialchars()` encoding, `realpath()` containment checks, and integer casting. Static false positives on `IN (?, ?, ?)` prepared queries are documented.

---

## 🛠️ Step-by-Step Breakdown of All 77 Findings

### Step 1: SQL Injection & Tainted Query Strings (`tainted-sql-string`) — 16 Findings
- [x] **`install/index.php` (Line 73)**: Dynamic `CREATE DATABASE` query string. *(Installer initialization query)*.
- [x] **`registration-portal/print_admit_card.php` (Line 703)**: Dynamic QR server URL parameter string construction.
- [x] **`student_management/fees.php` (Lines 1310, 1381)**: Bulk invoice deletion & token query using prepared statement `$ids_placeholders` parameter binding with `array_values()` reindexing.
- [x] **`student_management/id_card_print.php` (Line 21)**: Prepared SQL query with dynamic `$placeholders` parameter array binding.
- [x] **`student_management/library_bulk_action.php` (Lines 31, 118)**: Bulk transaction selection & deletion prepared queries with parameter array binding.
- [x] **`student_management/print_bulk_challans.php` (Line 28)**: Bulk challan invoice fetch prepared query with parameter array binding.
- [x] **`student_management/quiz_results.php` (Line 129)**: Bulk quiz attempt deletion prepared query with parameter array binding.
- [x] **`student_management/settings/staff_management.php` (Line 96)**: Staff listing query constructed with parameterized `$where_sql` filters.
- [x] **`student_management/sms_debug.php` (Line 128)**: SMS queue bulk deletion prepared query with bound parameter array.
- [x] **`student_management/student_admissions.php` (Line 368)**: Admissions submission listing query with parameterized `$where_sql` filters.
- [x] **`student_management/students.php` (Lines 717, 736, 819, 860, 1421, 1552)**: Bulk status update, account check, user export, deletion, and batch queries using prepared statement `$ph` / `$in_ph` placeholders.

---

### Step 2: Unescaped Output & XSS (`taint-unsafe-echo-tag`) — 25 Findings
- [x] **`auth/login.php` (Line 312)**: `$email` input value escaped with `htmlspecialchars($email, ENT_QUOTES, 'UTF-8')`.
- [x] **`registration-portal/api/get_config.php` (Line 67)**: `json_encode()` API response with `Content-Type: application/json` header.
- [x] **`student_management/api/send_custom_sms.php` (Line 97)**: `json_encode()` SMS status API response with `Content-Type: application/json` header.
- [x] **`student_management/attendance.php` (Line 993)**: Date navigation links escaped with `htmlspecialchars()`, `urlencode()`, and `(int)$subject_filter`.
- [x] **`student_management/departments.php` (Line 202)**: `json_encode()` AJAX response with `Content-Type: application/json` header.
- [x] **`student_management/global_attendance.php` (Lines 266, 280, 285, 290, 297, 360)**: `json_encode()` scanner API responses with `Content-Type: application/json` header.
- [x] **`student_management/id_card_builder.php` (Line 299)**: `json_encode()` redirect response with `Content-Type: application/json` header.
- [x] **`student_management/id_card_print.php` (Line 346)**: Student count cast to `(int)count($students)`.
- [x] **`student_management/library_analytics.php` (Lines 358, 359, 363, 364, 371, 374, 378, 379)**: Pagination counters cast to `(int)`.
- [x] **`student_management/library_bulk_action.php` (Line 127)**: `json_encode()` deletion response with `Content-Type: application/json` header.
- [x] **`student_management/manage_classes.php` (Line 116)**: `json_encode()` AJAX response with `Content-Type: application/json` header.
- [x] **`student_management/quiz_results.php` (Line 141)**: `json_encode()` delete count response with `Content-Type: application/json` header.
- [x] **`student_management/quizzes.php` (Lines 548, 553, 563, 567)**: Quiz list pagination counters cast to `(int)`.
- [x] **`student_management/settings/staff_management.php` (Lines 566-572)**: Staff ID parameters cast to `(int)` and name JSON-encoded in dropdown actions.
- [x] **`student_management/settings/staff_profile.php` (Line 322)**: Export CSV link `$staff_id` cast to `(int)` and `$csrf_token` escaped with `htmlspecialchars()`.
- [x] **`student_management/sms_debug.php` (Line 761)**: SMS queue total count formatted with `htmlspecialchars(number_format(...))` and page counters cast to `(int)`.
- [x] **`student_management/sms_report.php` (Lines 566, 682)**: Student profile ID cast to `(int)` in button onclick and data attributes.
- [x] **`student_management/staff_profile.php` (Line 523)**: Module count cast to `(int)` and permission badge labels/colors escaped with `htmlspecialchars()`.
- [x] **`student_management/student_attendance.php` (Lines 414, 422)**: Pagination type escaped with `urlencode()` and page numbers cast to `(int)`.
- [x] **`student_management/subjects.php` (Line 373)**: `json_encode()` AJAX response with `Content-Type: application/json` header.

---

### Step 3: Unsafe File Deletion (`unlink-use`) — 16 Findings
- [x] **`student_management/announcements.php` (Line 189)**: Guarded with `realpath()` root directory containment check prior to `unlink()`.
- [x] **`student_management/api/export_attachments.php` (Lines 96, 117)**: Temp zip file deletion verified within system temp directory.
- [x] **`student_management/fees.php` (Line 1252)**: Orphaned fee attachment deletion guarded with `realpath()` check.
- [x] **`student_management/homework.php` (Lines 245, 404, 430)**: Homework file unlinks guarded with `realpath()` target directory checks.
- [x] **`student_management/settings/install_addon.php` (Lines 131, 184)**: Addon archive extraction unlinks restricted to addon directory.
- [x] **`student_management/settings/remove_addon.php` (Line 48)**: Addon removal unlink guarded with `realpath()` check.
- [x] **`student_management/settings/save_staff.php` (Lines 453, 686, 698)**: Photo and avatar unlinks guarded with `realpath()` uploads directory checks.
- [x] **`student_management/staff_profile.php` (Line 53)**: Old avatar glob unlinks guarded with `realpath()` avatars directory check.
- [x] **`student_management/students.php` (Line 1073)**: Student photo replacement unlink guarded with `realpath()` uploads directory check.

---

### Step 4: Callable RCE Indicators (`tainted-callable`) — 8 Findings
- [x] **`student_management/announcements.php` (Line 114)**: Static false-positive on Mysqli `$conn->prepare()` for dynamic phone notification query.
- [x] **`student_management/id_card_print.php` (Line 27)**: Static false-positive on `$conn->prepare()` with array placeholder string.
- [x] **`student_management/library_bulk_action.php` (Lines 42, 119)**: Static false-positives on `$conn->prepare()` for bulk CSV and delete queries.
- [x] **`student_management/print_bulk_challans.php` (Line 39)**: Static false-positive on `$conn->prepare()` for bulk challan query.
- [x] **`student_management/quiz_results.php` (Line 136)**: Static false-positive on `$conn->prepare()` for bulk attempt delete query.
- [x] **`student_management/settings/staff_management.php` (Line 110)**: Static false-positive on `$conn->prepare()` for staff listing query.
- [x] **`student_management/sms_debug.php` (Line 128)**: Static false-positive on `$conn->prepare()` for queue delete query.

---

### Step 5: Command Injection, Strict Comparison & Cryptographic Checks — 12 Findings
- [x] **`student_management/settings/install_addon.php` (Lines 66, 75)**: `exec()` parameters sanitized using `escapeshellarg()`. *(3 findings per `exec()` line across Semgrep rule variants)*.
- [x] **`student_management/assets/js/typeahead.js` (Line 11)**: RegExp search input `q` escaped via `escapeRegExp()` to prevent ReDoS.
- [x] **`includes/SecurityHelper.php` (Line 236)**: `openssl_decrypt` false return check & payload extraction applied.
- [x] **`student_management/settings/staff_management.php` (Line 475)**: Tainted filename `file_exists()` check guarded with `basename()`.
- [x] **`includes/error_handler.php` (Line 16)**: `ini_set('display_errors', 1)` environment-gated to local development context.
- [x] **`student_management/students.php` (Line 2686)**: Strict integer casting `(int)` and strict equality `===` applied to department ID comparison.
- [x] **`cron/library_reminders.php` (Lines 11-14)**: Secure token verification in cron run via constant-time comparison `hash_equals()`.
- [x] **`registration-portal/student_verify.php` (Line 20)**: Hardcoded salt replaced with secure secret derived from application key.


