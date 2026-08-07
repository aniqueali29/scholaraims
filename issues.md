# Security Audit & Code Analysis Report (`issues.md`)

This document provides a comprehensive breakdown of the code findings detected by static application security testing (SAST via Semgrep) across the codebase.

---

## 📊 Summary of Findings

- **Total Findings Analyzed:** 350 Code Findings
- **Target Files Scanned:** 521 files
- **Primary Categories Identified:**
  1. Unescaped Output & Inline JavaScript Injections (XSS)
  2. SQL String Interpolation & Query Construction (SQLi Risk)
  3. Cryptographic Output Validation Failures (`openssl_decrypt`)
  4. Disabled SSL Peer Verification (`CURLOPT_SSL_VERIFYPEER = false`)
  5. Active Debug Configuration in Production (`display_errors = 1`)
  6. Loose Type Equality & Type Juggling (`==` vs `===`)
  7. Dynamic Host Interpolation (SSRF Risk)

---

## 🔍 Detailed Categorized Findings & Step-by-Step Fixes

### 1. Cross-Site Scripting (XSS) & Unescaped Output
- **Rule ID:** `php.lang.security.taint-unsafe-echo-tag.taint-unsafe-echo-tag`
- **Impact:** High. Rendering unescaped variables directly into HTML or inline JavaScript blocks allows untrusted input to execute arbitrary scripts in user browsers.
- **Affected Files & Lines:**
  - `auth/login.php` (Line 312): `<input ... value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>">` *(Resolved at Line 303)*
  - `student_management/subjects.php` (Line 576): `const msg = "<?php echo addslashes($message); ?>";`
  - `student_management/take_quiz.php` (Lines 876, 877, 1083): `const attemptId = <?php echo $attempt_id; ?>;`
  - `registration-portal/print_admit_card.php` (Line 705): `<img src="<?php echo $qrUrl; ?>">`
  - `registration-portal/print_challan.php`
- **Step-by-Step Remediation:**
  1. For HTML output: Always wrap PHP outputs in `htmlspecialchars($var, ENT_QUOTES, 'UTF-8')`.
  2. For Inline JavaScript: Replace string concatenation/echo with `json_encode()`:
     ```javascript
     const msg = <?php echo json_encode($message); ?>;
     const attemptId = <?php echo json_encode((int)$attempt_id); ?>;
     ```

---

### 2. SQL String Construction & Dynamic Interpolation
- **Rule ID:** `php.lang.security.injection.tainted-sql-string.tainted-sql-string`
- **Impact:** High. Concatenating user variables directly into SQL queries opens the application to SQL Injection.
- **Affected Files & Lines:**
  - `student_management/take_quiz.php` (Lines 391-396): `ORDER BY RAND($seed)`
  - `student_management/timetables.php` (Line 761): Log message construction inside `logAdminAction()`
  - `registration-portal/api/get_config.php` (Line 21): `"SELECT ... WHERE session_id = " . intval($sessionId)`
  - `install/index.php` (Line 72): `CREATE DATABASE IF NOT EXISTS \`$db_name\``
- **Step-by-Step Remediation:**
  1. Convert concatenated query strings to Mysqli/PDO prepared statements:
     ```php
     $stmt = $conn->prepare("SELECT * FROM quiz_questions WHERE quiz_id = ? AND attempt_id = ?");
     $stmt->bind_param("ii", $quiz_id, $attempt_id);
     ```
  2. For dynamic numeric values like seeds, strictly enforce type casting: `(int)$seed`.

---

### 3. Cryptographic Output Validation (`openssl_decrypt`)
- **Rule ID:** `php.lang.security.audit.openssl-decrypt-validate.openssl-decrypt-validate`
- **Impact:** Medium. `openssl_decrypt` returns `false` on decryption failure or key mismatch. Unhandled false values lead to runtime type errors or silent failures.
- **Affected Files & Lines:**
  - `includes/SecurityHelper.php` (Line 235): `return openssl_decrypt(...)`
  - `includes/license_helper.php` (Lines 77, 232): `$plaintext = openssl_decrypt(...)`
- **Step-by-Step Remediation:**
  1. Always check for `false` before using decrypted results:
     ```php
     $decrypted = openssl_decrypt($encrypted, 'aes-256-cbc', $key, 0, $iv);
     if ($decrypted === false) {
         throw new Exception("Decryption failed or invalid key.");
     }
     return $decrypted;
     ```

---

### 4. Disabled SSL Peer Verification
- **Rule ID:** `php.lang.security.curl-ssl-verifypeer-off.curl-ssl-verifypeer-off`
- **Impact:** High. Disabling `CURLOPT_SSL_VERIFYPEER` allows Man-in-the-Middle (MitM) attacks during outbound API requests.
- **Affected Files & Lines:**
  - `includes/sms_helper.php` (Lines 30, 111, 174, 271): `curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);`
  - `includes/license_helper.php` (Line 155): `curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);`
- **Step-by-Step Remediation:**
  1. Remove `CURLOPT_SSL_VERIFYPEER = false` and enable default SSL verification:
     ```php
     curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
     curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
     ```
  2. Ensure the server environment has up-to-date CA root certificates (`cacert.pem`) configured in `php.ini`.

---

### 5. Debug Logging & Information Disclosure
- **Rule ID:** `php.lang.security.search-active-debug.search-active-debug`
- **Impact:** Medium. Displaying PHP errors on live environments discloses database structure, paths, and stack traces to visitors.
- **Affected Files & Lines:**
  - `includes/error_handler.php` (Line 16): `ini_set('display_errors', 1);`
  - `install/index.php` (Line 8): `ini_set('display_errors', 1);`
- **Step-by-Step Remediation:**
  1. Disable `display_errors` for production environments and enable file logging instead:
     ```php
     ini_set('display_errors', 0);
     ini_set('log_errors', 1);
     ```

---

### 6. Loose Equality & Type Juggling
- **Rule ID:** `php.lang.security.md5-loose-equality.md5-loose-equality`
- **Impact:** Medium. Loose equality (`==`) in PHP can trigger unexpected truthy comparisons (e.g. `'0e123' == '0e456'`).
- **Affected Files & Lines:**
  - `student_management/take_quiz.php` (Line 413): `if (!empty($q['is_flagged']) && $q['is_flagged'] == 1)`
  - Various template select options: `$_SESSION['department_id'] == $dept['id']`
- **Step-by-Step Remediation:**
  1. Replace `==` with strict equality `===`:
     ```php
     if (!empty($q['is_flagged']) && (int)$q['is_flagged'] === 1)
     ```

---

### 7. Server-Side Request Forgery (SSRF) & Host Interpolation
- **Rule ID:** `php.lang.security.injection.tainted-url-host.tainted-url-host`
- **Impact:** Medium. Constructing outbound URLs from dynamic HTTP request host headers allows attackers to manipulate redirect/request endpoints.
- **Affected Files & Lines:**
  - `registration-portal/print_admit_card.php` (Line 702): `$currentUrl = $protocol . "://" . $host . $dir ...`
- **Step-by-Step Remediation:**
  1. Use configured base domain constants (e.g., `APP_URL` from configuration) rather than reading `$_SERVER['HTTP_HOST']`.

---

## 🛠️ Recommended Phased Action Plan

| Phase | Target Area | Estimated Effort | Key Objective |
| :--- | :--- | :--- | :--- |
| **Phase 1** | SSL & Environment Config | Low (1-2 Hours) | Enable `CURLOPT_SSL_VERIFYPEER = true` and turn off `display_errors` in production. |
| **Phase 2** | XSS & Inline JS | Medium (3-5 Hours) | Convert inline JS `echo` to `json_encode()` and apply `htmlspecialchars()` across templates. |
| **Phase 3** | OpenSSL Decryption Guards | Low (1 Hour) | Add `false` check return validations in `SecurityHelper.php` and `license_helper.php`. |
| **Phase 4** | Prepared Statements | High (6-10 Hours) | Refactor raw dynamic SQL queries in quiz and portal modules to Mysqli prepared statements. |
