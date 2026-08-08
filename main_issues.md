# 🔐 ScholarAIMS — Semgrep Security Issues

> **Total Findings:** 118 code findings across 261 scanned files.
> Organized by vulnerability type and priority. All findings are marked **Blocking**.

---

## Table of Contents

1. [🔴 Critical — Command Injection](#1--critical--command-injection)
2. [🔴 Critical — SQL Injection (Tainted SQL String)](#2--critical--sql-injection-tainted-sql-string)
3. [🟠 High — Tainted Callable (Remote Code Execution Risk)](#3--high--tainted-callable-remote-code-execution-risk)
4. [🟠 High — Unsafe unlink() Usage](#4--high--unsafe-unlink-usage)
5. [🟡 Medium — Cross-Site Scripting / XSS (Unsafe Echo Tag)](#5--medium--cross-site-scripting--xss-unsafe-echo-tag)
6. [🟡 Medium — ReDoS via Non-Literal RegExp](#6--medium--redos-via-non-literal-regexp)
7. [🟡 Medium — Tainted Filename (SSRF Risk)](#7--medium--tainted-filename-ssrf-risk)

---

## 1. 🔴 Critical — Command Injection

**Rule:** `php.lang.security.tainted-command-injection` & `php.lang.security.exec-use`
**Risk:** An attacker can execute arbitrary OS commands by injecting malicious input into shell commands.
**Fix:** Avoid `exec()` with user input. If unavoidable, sanitize with `escapeshellarg()` / `escapeshellcmd()`.

### Affected Files

| # | File | Line | Code Snippet |
|---|------|------|--------------|
| 1 | `student_management/settings/install_addon.php` | 68 | `exec($cmd, $output, $return_var);` |
| 2 | `student_management/settings/install_addon.php` | 77 | `exec($cmd, $output, $return_var);` |

---

## 2. 🔴 Critical — SQL Injection (Tainted SQL String)

**Rule:** `php.lang.security.injection.tainted-sql-string`
**Risk:** User-controlled data is directly embedded into SQL strings, allowing attackers to steal or manipulate database data.
**Fix:** Replace string-interpolated SQL with **prepared statements** using `?` placeholders and `bind_param()`.

### Affected Files

| # | File | Line | Description |
|---|------|------|-------------|
| 1 | `install/index.php` | 73 | `CREATE DATABASE` query with interpolated `$escaped_db_name` |
| 2 | `registration-portal/print_admit_card.php` | 703 | QR URL built with `urlencode($currentUrl)` in SQL context |
| 3 | `student_management/fees.php` | 1311 | `DELETE FROM fee_invoices WHERE id IN ($ids_placeholders)` |
| 4 | `student_management/fees.php` | 1382 | `SELECT token FROM fee_invoices WHERE id IN ($ids_placeholders)` |
| 5 | `student_management/id_card_print.php` | 21–26 | `SELECT ... WHERE s.id IN ($placeholders)` |
| 6 | `student_management/library_bulk_action.php` | 31–40 | `SELECT ... WHERE t.id IN ($placeholders)` |
| 7 | `student_management/library_bulk_action.php` | 118 | `DELETE FROM library_transactions WHERE id IN ($placeholders)` |
| 8 | `student_management/print_bulk_challans.php` | 28–37 | `SELECT ... WHERE i.token IN ($placeholders)` |
| 9 | `student_management/quiz_results.php` | 129–131 | `DELETE ... WHERE qa.student_id IN ($placeholders)` |
| 10 | `student_management/settings/staff_management.php` | 96–105 | Dynamic `$where_sql` and `$sort_by $sort_order` injected into query |
| 11 | `student_management/sms_debug.php` | 128 | `DELETE FROM sms_queue WHERE id IN ($placeholders)` |

---

## 3. 🟠 High — Tainted Callable (Remote Code Execution Risk)

**Rule:** `php.lang.security.injection.tainted-callable`
**Risk:** A callable derived from user input is passed to `$conn->prepare()`, risking remote code execution.
**Fix:** Ensure that all SQL strings passed to `prepare()` use hardcoded structure with `?` placeholders only — never include user-controlled fragments.

### Affected Files

| # | File | Line | Code Snippet |
|---|------|------|--------------|
| 1 | `student_management/id_card_print.php` | 27 | `$stmt = $conn->prepare($sql);` |
| 2 | `student_management/library_bulk_action.php` | 42 | `$stmt_csv = $conn->prepare($sql);` |
| 3 | `student_management/library_bulk_action.php` | 119 | `$stmt_del = $conn->prepare($sql);` |
| 4 | `student_management/print_bulk_challans.php` | 39 | `$stmt = $conn->prepare($sql);` |
| 5 | `student_management/quiz_results.php` | 136 | `$stmt = $conn->prepare($sql);` |
| 6 | `student_management/settings/staff_management.php` | 110 | `$staff_stmt = $conn->prepare($staff_sql);` |
| 7 | `student_management/sms_debug.php` | 128 | `$stmt = $conn->prepare(...)` |

---

## 4. 🟠 High — Unsafe `unlink()` Usage

**Rule:** `php.lang.security.unlink-use`
**Risk:** Deleting files using paths derived from user input allows an attacker to delete arbitrary files on the server.
**Fix:** Validate all file paths before deletion. Use `realpath()` and verify the resolved path is within an expected directory (e.g., `strpos($realPath, $allowedDir) === 0`).

### Affected Files

| # | File | Line | Code Snippet |
|---|------|------|--------------|
| 1 | `student_management/announcements.php` | 191 | `@unlink($targetFile);` |
| 2 | `student_management/api/export_attachments.php` | 96 | `@unlink($filepath);` |
| 3 | `student_management/api/export_attachments.php` | 117 | `@unlink($filepath);` |
| 4 | `student_management/fees.php` | 1252 | `@unlink($real_old);` |
| 5 | `student_management/homework.php` | 245 | `@unlink($real_f); // Delete orphan` |
| 6 | `student_management/homework.php` | 404 | `@unlink($real_old);` |
| 7 | `student_management/homework.php` | 430 | `@unlink($targetFile);` |
| 8 | `student_management/settings/install_addon.php` | 125 | `@unlink($filePath);` (executable file check) |
| 9 | `student_management/settings/install_addon.php` | 169 | `unlink($dir . DIRECTORY_SEPARATOR . $object);` |
| 10 | `student_management/settings/remove_addon.php` | 48 | `@unlink($real_target);` |
| 11 | `student_management/settings/save_staff.php` | 453 | `@unlink($full_path)` (orphaned file) |
| 12 | `student_management/settings/save_staff.php` | 686 | `@unlink($full_path);` |
| 13 | `student_management/settings/save_staff.php` | 698 | `@unlink($target_avatar)` (avatar deletion) |
| 14 | `student_management/staff_profile.php` | 53 | `@unlink($real_old);` |

---

## 5. 🟡 Medium — Cross-Site Scripting / XSS (Unsafe Echo Tag)

**Rule:** `php.lang.security.taint-unsafe-echo-tag`
**Risk:** User-controlled data from `$_REQUEST` is output directly to the browser without HTML encoding, enabling XSS attacks.
**Fix:** Wrap all user-controlled output with `htmlspecialchars($var, ENT_QUOTES, 'UTF-8')`. For JSON responses, `json_encode()` is generally safe but verify input data is clean.

### Affected Files

| # | File | Lines | Notes |
|---|------|-------|-------|
| 1 | `auth/login.php` | 300 | `<?php echo $error_message; ?>` — no escaping |
| 2 | `registration-portal/api/get_config.php` | 67–76 | `echo json_encode([...])` with session/config data |
| 3 | `student_management/api/send_custom_sms.php` | 97–101 | `echo json_encode([...'recipient' => $clean_recipient])` |
| 4 | `student_management/attendance.php` | 993, 995 | Date nav links echoing `$selected_date`, `$class_filter`, etc. |
| 5 | `student_management/attendance.php` | 1455, 1724–1736, 1768–1769, 1875–1882, 1921 | Multiple JS variable assignments echoing PHP vars |
| 6 | `student_management/departments.php` | 202 | `echo json_encode($resp);` in AJAX response |
| 7 | `student_management/global_attendance.php` | 266 | `echo json_encode(['message' => "... $now ..."]);` |
| 8 | `student_management/homework_review.php` | 963, 968, 978, 1067, 1075, 1090 | `intval($hw_id)` in JS fetch calls and template literals |
| 9 | `student_management/id_card_print.php` | 346 | `<?= (int)count($students) ?>` inline output |
| 10 | `student_management/library_analytics.php` | 358–379 | Pagination links echoing `$tx_page`, `$tx_total_pages`, etc. |
| 11 | `student_management/library_bulk_action.php` | 127–130 | `echo json_encode([...'message' => "$deleted transaction(s)..."]);` |
| 12 | `student_management/manage_classes.php` | 116 | `echo json_encode($resp);` in AJAX response |
| 13 | `student_management/quiz_results.php` | 141, 774, 791, 808, 867 | `intval($quiz_id)` in JS and `echo json_encode(...)` |
| 14 | `student_management/settings/staff_profile.php` | 322 | `(int)$staff_id` in href — integer-cast but flagged |
| 15 | `student_management/sms_debug.php` | 761, 895, 905–906, 912, 924 | Pagination links, panel titles with user data |
| 16 | `student_management/sms_report.php` | 566, 682 | `(int)$student_id` in onclick and data attribute |
| 17 | `student_management/staff_profile.php` | (multiple) | User-controlled variables echoed in page |

---

## 6. 🟡 Medium — ReDoS via Non-Literal RegExp

**Rule:** `javascript.lang.security.audit.detect-non-literal-regexp`
**Risk:** Constructing `RegExp` objects from user input can trigger catastrophic backtracking, causing a Denial-of-Service (ReDoS).
**Fix:** Escape special regex characters before passing to `RegExp()`:
```js
const escaped = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
var substrRegex = new RegExp(escaped, 'i');
```

### Affected Files

| # | File | Line | Code Snippet |
|---|------|------|--------------|
| 1 | `student_management/assets/js/typeahead.js` | 11 | `var substrRegex = new RegExp(escapedQ, 'i');` |

---

## 7. 🟡 Medium — Tainted Filename (SSRF Risk)

**Rule:** `php.lang.security.injection.tainted-filename`
**Risk:** A filename derived from user input is used with `file_exists()` / `filemtime()`, risking server-side path traversal or SSRF.
**Fix:** Sanitize the file path with `basename()` to strip directory components, reconstruct the full path using a hardcoded base directory, then validate with `realpath()`.

### Affected Files

| # | File | Lines | Code Snippet |
|---|------|-------|--------------|
| 1 | `student_management/settings/staff_management.php` | 475, 477 | `file_exists($local_file)` / `filemtime($local_file)` |

---

## 📋 Summary Table

| Priority | Vulnerability Type | Files Affected | Total Findings |
|----------|--------------------|---------------|----------------|
| 🔴 Critical | Command Injection | 1 | 4 |
| 🔴 Critical | SQL Injection | 11 | 11 |
| 🟠 High | Tainted Callable (RCE) | 7 | 7 |
| 🟠 High | Unsafe `unlink()` | 10 | 14 |
| 🟡 Medium | XSS / Unsafe Echo | 17 | ~75 |
| 🟡 Medium | ReDoS (Non-Literal RegExp) | 1 | 1 |
| 🟡 Medium | Tainted Filename (SSRF) | 1 | 2 |
| **Total** | | | **~114** |

---

## 🛠️ Recommended Fix Order (Step by Step)

```
Step 1 ──▶ Fix Command Injection in install_addon.php              [Critical — 1 file, 2 exec() calls]
Step 2 ──▶ Fix SQL Injection — replace dynamic IN() placeholders   [Critical — 11 files, 11 findings]
Step 3 ──▶ Fix Tainted Callable — clean SQL before prepare()       [High — 7 files, 7 findings]
Step 4 ──▶ Fix unsafe unlink() — add realpath() boundary check     [High — 10 files, 14 findings]
Step 5 ──▶ Fix Tainted Filename in staff_management.php            [Medium — 1 file, 2 findings]
Step 6 ──▶ Fix ReDoS in typeahead.js — escape regex special chars  [Medium — 1 file, 1 finding]
Step 7 ──▶ Fix XSS echo tags — apply htmlspecialchars() / review   [Medium — 17 files, ~75 findings]
```

---

> **Legend:**
> - 🔴 **Critical** — Immediate exploitation risk, fix ASAP
> - 🟠 **High** — Serious risk, fix in current sprint
> - 🟡 **Medium** — Important, fix before next release
