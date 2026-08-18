# STEP 30 — BASELINE AUDIT REPORT
## Academic Session Manager AJAX (`student_management/session_manager_ajax.php`)

**Audit Date:** 2026-08-17  
**Auditor:** Antigravity  
**Subsystem:** Academic Session / Term Management Subsystem  
**Status:** **PHASE 1 BASELINE LOCKED ⛔ (Awaiting Approval)**

---

## 1. EXECUTIVE METRICS & FILE COMPOSITION

| Metric | Target File Value | Subsystem Context |
|---|---|---|
| **File Path** | [`student_management/session_manager_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/session_manager_ajax.php) | Central AJAX backend for multi-term session switching, creation, activation, OTP verification, and cascading deletion |
| **Total Lines** | **393 lines** | 100% PHP Backend Controller |
| **Total Bytes** | **17,423 bytes** | Pure JSON API |
| **PHP Logic (Direct SQL & Transactions)** | ~340 lines (86.5%) | Contains direct multi-table cascading deletions, dual-layer rate limiting, and transaction lifecycles |
| **Direct Raw SQL Queries in Controller** | **17 prepared statements** | 0% Service Layer delegation |
| **Transactions Present** | **2 multi-query transactions** | `activate_session` (2 UPDATEs), `delete_session` (6 cascading DELETEs) |
| **Service Layer Coverage** | **0%** (`SessionService` does not yet exist) | Target: 100% delegation via `includes/SessionService.php` |
| **`step30_verify.php` Baseline Tests** | **52 / 52 PASSED (100%)** | Full baseline assertion coverage |

---

## 2. COMPLETE AJAX ACTION INVENTORY

### Action 1: `get_all_sessions`
- **Method**: `POST` (or `GET`)
- **Purpose**: Returns full list of academic sessions for the institution, including active flags and date bounds, alongside the canonical effective session ID.
- **Parameters**: `csrf_token` (on POST)
- **Response Contract (JSON)**:
  ```json
  {
    "sessions": [
      {
        "id": 1,
        "name": "2025-2026",
        "is_active": 1,
        "start_date": "2025-01-01",
        "end_date": "2025-12-31"
      }
    ],
    "active_id": 1
  }
  ```

---

### Action 2: `create_session`
- **Method**: `POST`
- **Purpose**: Creates a new inactive academic session record.
- **Parameters**: `name` (string, required), `csrf_token` (string, required).
- **Access Gate**: Admin only (`admin`, `super_admin`, `institution_admin`).
- **Validation**:
  1. Checks for non-empty string.
  2. Duplicate name check: `SELECT id FROM academic_sessions WHERE institution_id = ? AND name = ?`.
- **Response Contract (JSON)**:
  - Success: `{ "success": true, "message": "Session created" }`
  - Conflict: `{ "success": false, "message": "Session already exists" }` (HTTP 409)

---

### Action 3: `switch_session`
- **Method**: `POST`
- **Purpose**: Sets a temporary browser-session override for the current user without modifying global database state.
- **Parameters**: `session_id` (int, required), `csrf_token` (string, required).
- **Behavior Matrix**:
  - `session_id === 0`: Auto Active mode. Unsets `$_SESSION['override_session_id'][$institution_id]`, evicts `$_SESSION['institution_cache']`.
  - `session_id === ALL_TIME_SENTINEL` (-1): All Time view. Sets `$_SESSION['override_session_id'][$institution_id] = -1`.
  - `session_id > 0`: Validates session belongs to `institution_id`, sets `$_SESSION['override_session_id'][$institution_id] = $session_id`, evicts `$_SESSION['institution_cache']`.
- **Response Contract (JSON)**:
  - Success: `{ "success": true, "message": "Temporary view switched to ..." }`

---

### Action 4: `activate_session`
- **Method**: `POST`
- **Purpose**: Permanently designates an academic session as the institution's global System Active default (`is_active = 1`).
- **Parameters**: `session_id` (int, required), `csrf_token` (string, required).
- **Access Gate**: Admin only (`admin`, `super_admin`, `institution_admin`).
- **Transaction Flow**:
  1. Validates session existence & institution ownership.
  2. `begin_transaction()`.
  3. `UPDATE academic_sessions SET is_active = 0 WHERE institution_id = ?`.
  4. `UPDATE academic_sessions SET is_active = 1 WHERE id = ? AND institution_id = ?`.
  5. `commit()`.
  6. Invalidates `$_SESSION['institution_cache']`.
  7. Audit logs `SESSION_ACTIVATE` via `logAdminAction()`.
- **Response Contract (JSON)**:
  - Success: `{ "success": true, "message": "'...' is now the System Active session." }`

---

### Action 5: `send_delete_otp`
- **Method**: `POST`
- **Purpose**: Generates and emails a 6-digit one-time password required for high-risk permanent session deletion.
- **Parameters**: `session_id` (int, required), `csrf_token` (string, required).
- **Access Gate**: Admin only.
- **Rate Limiting**:
  - User limiter: `u_{email}` — max 3 requests / 300 seconds.
  - Institution limiter: `inst_{institution_id}` — max 10 requests / 300 seconds.
- **Behavior**: Generates `random_int(100000, 999999)`, saves in `$_SESSION['delete_session_otp']` with 300s TTL and attempt tracker (`attempts = 0`), sends email via `EmailService::sendSessionDeleteOTP($to, $otp)`.
- **Response Contract (JSON)**:
  - Success: `{ "success": true, "message": "OTP sent to user@domain.com" }`
  - Too Many Requests: `{ "success": false, "message": "Too many OTP requests..." }` (HTTP 429)

---

### Action 6: `delete_session`
- **Method**: `POST`
- **Purpose**: Permanently purges an inactive academic session along with all cascading student, performance, attendance, homework, and quiz records.
- **Parameters**: `session_id` (int, required), `otp` (string, required), `csrf_token` (string, required).
- **Access Gate**: Admin only.
- **Security & OTP Validation**:
  - Verifies institution ownership.
  - Rate limits verification failures: `u_{email}` max 5 failed attempts / 1800s.
  - Validates OTP expiration (< 300s).
  - Validates session matching OTP (`target_session_id === $session_id`).
  - Max 3 failed attempts before code invalidation.
  - Constant-time verification: `hash_equals((string)$otp_data['code'], $otp_input)`.
  - Active Session Lockout: Blocks deletion if `is_active == 1` (HTTP 403).
- **Transaction & Cascade Purge**:
  1. `begin_transaction()`
  2. `DELETE FROM performance WHERE student_id IN (SELECT id FROM students WHERE session_id = ?)`
  3. `DELETE FROM attendance WHERE student_id IN (SELECT id FROM students WHERE session_id = ?)`
  4. `DELETE FROM homework WHERE session_id = ?`
  5. `DELETE FROM quizzes WHERE session_id = ?`
  6. `DELETE FROM students WHERE session_id = ?`
  7. `DELETE FROM academic_sessions WHERE id = ?`
  8. `commit()`
  9. Audit logs `SESSION_DELETE` via `logAdminAction()`.
  10. Clears OTP session state.
- **Response Contract (JSON)**:
  - Success: `{ "success": true, "message": "Session and all related data deleted successfully" }`

---

## 3. COMPLETE RAW SQL QUERY INVENTORY

| # | Query Template | Purpose | Tables Accessed | Scope & Binding |
|---|---|---|---|---|
| 1 | `SELECT institution_id FROM users WHERE id = ?` | User institution lookup | `users` | `i` (`$u_id`) |
| 2 | `SELECT id, name, is_active, start_date, end_date FROM academic_sessions WHERE institution_id = ? ORDER BY start_date DESC` | List all sessions | `academic_sessions` | `i` (`$institution_id`) |
| 3 | `SELECT id FROM academic_sessions WHERE institution_id = ? AND name = ?` | Name collision check | `academic_sessions` | `is` (`$institution_id`, `$name`) |
| 4 | `INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)` | Session record creation | `academic_sessions` | `iss` (`$institution_id`, `$name`, `$name`) |
| 5 | `SELECT id, name FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1` | Switch view validation | `academic_sessions` | `ii` (`$session_id`, `$institution_id`) |
| 6 | `SELECT id, name FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1` | Activation ownership check | `academic_sessions` | `ii` (`$session_id`, `$institution_id`) |
| 7 | `UPDATE academic_sessions SET is_active = 0 WHERE institution_id = ?` | [Tx] Deactivate all sessions | `academic_sessions` | `i` (`$institution_id`) |
| 8 | `UPDATE academic_sessions SET is_active = 1 WHERE id = ? AND institution_id = ?` | [Tx] Activate target session | `academic_sessions` | `ii` (`$session_id`, `$institution_id`) |
| 9 | `SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?` | OTP target check | `academic_sessions` | `ii` (`$session_id`, `$institution_id`) |
| 10 | `SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?` | Delete ownership check | `academic_sessions` | `ii` (`$session_id`, `$institution_id`) |
| 11 | `SELECT id, is_active FROM academic_sessions WHERE id = ? AND institution_id = ?` | Active delete lockout | `academic_sessions` | `ii` (`$session_id`, `$institution_id`) |
| 12 | `DELETE FROM performance WHERE student_id IN (SELECT id FROM students WHERE session_id = ?)` | [Tx] Cascade performance delete | `performance`, `students` | `i` (`$session_id`) |
| 13 | `DELETE FROM attendance WHERE student_id IN (SELECT id FROM students WHERE session_id = ?)` | [Tx] Cascade attendance delete | `attendance`, `students` | `i` (`$session_id`) |
| 14 | `DELETE FROM homework WHERE session_id = ?` | [Tx] Cascade homework delete | `homework` | `i` (`$session_id`) |
| 15 | `DELETE FROM quizzes WHERE session_id = ?` | [Tx] Cascade quiz delete | `quizzes` | `i` (`$session_id`) |
| 16 | `DELETE FROM students WHERE session_id = ?` | [Tx] Cascade students delete | `students` | `i` (`$session_id`) |
| 17 | `DELETE FROM academic_sessions WHERE id = ?` | [Tx] Delete session record | `academic_sessions` | `i` (`$session_id`) |

---

## 4. TRANSACTION & ATOMICITY AUDIT

> [!IMPORTANT]
> **Transaction Safety Invariant**:
> Session activation and deletion represent destructive or global state changes. Transaction atomicity must be preserved with 100% integrity. If any step fails during session activation or cascade purge, `ROLLBACK` must execute immediately to prevent orphaned student, quiz, homework, or grade records.

- **`activate_session` Transaction**:
  - `begin_transaction()`
  - Step 1: Deactivate all institution sessions (`UPDATE ... is_active = 0 WHERE institution_id = ?`)
  - Step 2: Activate target session (`UPDATE ... is_active = 1 WHERE id = ? AND institution_id = ?`)
  - `commit()`
  - `rollback()` on any `Throwable`/`Exception`.
- **`delete_session` Transaction**:
  - `begin_transaction()`
  - 6-step dependency cascade: `performance` ➔ `attendance` ➔ `homework` ➔ `quizzes` ➔ `students` ➔ `academic_sessions`.
  - `commit()`
  - `rollback()` on any `Throwable`/`Exception`.

---

## 5. SECURITY & ACCESS CONTROL CONTRACTS

1. **Authentication Gate**: Requires valid `$_SESSION['user_id']` and `$_SESSION['email']`. Responds with HTTP 401 JSON.
2. **Student Role Gate**: Blocks orphaned student sessions (`$_SESSION['role'] === 'student' && empty($_SESSION['student_id'])`).
3. **Role Authorization**: Actions `create_session`, `activate_session`, `send_delete_otp`, and `delete_session` are restricted to `['admin', 'super_admin', 'institution_admin']`.
4. **CSRF Validation**: All POST actions validate `hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])`.
5. **Rate Limiting**:
   - Dual-layer rate limiting on OTP dispatch (`DatabaseRateLimiter` on `u_{email}` and `inst_{id}`).
   - Verification failure rate limiting (`otp_verify_fail`).
6. **OTP Protection**: Constant-time `hash_equals()`, 5-minute expiry, max 3 attempts before code invalidation.
7. **Active Session Lockout**: Prevents deletion of the system-active session (`is_active == 1`).
8. **Audit Logging**: Logs all `SESSION_CREATE`, `SESSION_ACTIVATE`, and `SESSION_DELETE` events via `logAdminAction()`.

---

## 6. CLIENT JAVASCRIPT CALLERS (`includes/layout/session_manager.php`)

[`includes/layout/session_manager.php`](file:///c:/xampp/htdocs/scholaraims/includes/layout/session_manager.php):
- `window.sessMgrLoad()`: Dispatches `POST session_manager_ajax.php` (`action: 'get_all_sessions'`).
- `window.sessMgrSwitch()`: Dispatches `POST session_manager_ajax.php` (`action: 'switch_session'`).
- `window.sessMgrCreate()`: Dispatches `POST session_manager_ajax.php` (`action: 'create_session'`).
- `window.sessMgrActivate()`: Dispatches `POST session_manager_ajax.php` (`action: 'activate_session'`).
- `window.sessMgrSendOtp()`: Dispatches `POST session_manager_ajax.php` (`action: 'send_delete_otp'`).
- `window.sessMgrDelete()`: Dispatches `POST session_manager_ajax.php` (`action: 'delete_session'`).

---

## 7. PROTECTED CERTIFIED DEPENDENCIES (STEPS 19–29)

The following certified modules must remain 100% intact and regression-free:
- [`student_management/performance_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/performance_ajax.php) (Step 29)
- [`student_management/settings/module_management.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/module_management.php) (Step 28)
- [`student_management/attendance_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/attendance_ajax.php) (Step 27)
- [`student_management/staff_library.php`](file:///c:/xampp/htdocs/scholaraims/student_management/staff_library.php) (Step 26)
- [`student_management/fees.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php) (Step 25)
- [`student_management/fee_reports.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php) (Step 24)
- [`student_management/student_admissions.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_admissions.php) (Step 20)
- [`student_management/students.php`](file:///c:/xampp/htdocs/scholaraims/student_management/students.php) (Step 19)

---

## 8. RISK ASSESSMENT

| Risk Factor | Level | Notes |
|---|---|---|
| **Transaction Rollback Integrity** | **CRITICAL** | Failure during session activation or cascading deletion must execute complete rollback without leaving partially modified state. |
| **Multi-Tenant Scoping in Cascades** | **HIGH** | The cascade delete queries must verify and isolate records strictly to the owning institution to prevent cross-institution deletion. |
| **Active Session Lockout** | **HIGH** | Deleting the active session could cause system-wide crashes. The active session guard (`is_active == 1`) must remain enforced in the service. |
| **OTP Expiration & Attempt Counter** | **HIGH** | OTP validation rules (`hash_equals`, 300s TTL, max 3 attempts) must be preserved identically. |
| **Browser Session Override Invariant** | **MEDIUM** | Institution-keyed session override (`$_SESSION['override_session_id'][$institution_id]`) and cache eviction (`unset($_SESSION['institution_cache'])`) must remain intact. |

---

## 9. RECOMMENDED PHASE 2 DECOMPOSITION SCOPE

1. **Service Layer Creation** ([`includes/SessionService.php`](file:///c:/xampp/htdocs/scholaraims/includes/SessionService.php)):
   - `getAllSessions(mysqli $conn, int $institutionId): array`
   - `createSession(mysqli $conn, int $institutionId, string $name, string $userEmail, string $userRole): array`
   - `switchSession(mysqli $conn, int $institutionId, int $sessionId): array`
   - `activateSession(mysqli $conn, int $institutionId, int $sessionId, string $userEmail, string $userRole): array`
   - `sendDeleteOtp(mysqli $conn, int $institutionId, int $sessionId, string $userEmail, string $userRole): array`
   - `deleteSession(mysqli $conn, int $institutionId, int $sessionId, string $otpInput, string $userEmail, string $userRole): array`
2. **Controller Slimming** ([`student_management/session_manager_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/session_manager_ajax.php)):
   - Reduce from **393 lines** down to **< 90 lines** (**~77% reduction**).
   - Zero raw SQL queries in controller.

---

## 10. LOCKED BASELINE METRICS

| Metric | Baseline Lock Value |
|---|---|
| `session_manager_ajax.php` Lines | **393** |
| `session_manager_ajax.php` Bytes | **17,423** |
| AJAX Actions Handled | **6** (`get_all_sessions`, `create_session`, `switch_session`, `activate_session`, `send_delete_otp`, `delete_session`) |
| Raw SQL Queries in Controller | **17** |
| Transactions Handled | **2** (`activate_session`, `delete_session`) |
| Service Layer Calls in Controller | **0** |
| `step30_verify.php` Baseline Tests | **52 / 52 PASSED (100%)** |

---

## 11. STEP 30 CERTIFICATION ✅

| Metric | Baseline | Post-Refactor | Result |
|---|---|---|---|
| `session_manager_ajax.php` Lines | 393 | **87** | **-306 lines (-77.9%)** |
| Raw Action SQL in Controller | 17 | **0** | **100% Service Delegated** |
| Transactions Encapsulated | 2 | **2** | `activateSession`, `deleteSession` in `includes/SessionService.php` |
| Service Layer Delegation | 0% | **100% (6/6 actions)** | Encapsulated in `includes/SessionService.php` |
| Security, OTP & Rate Limiting | Procedural | **Hardened Service** | Dual-layer limiter, constant-time `hash_equals`, active lockout |
| `step30_verify.php` Tests | 52 | **61** | **61 / 61 PASSED (100%)** |
| Status | In Progress | **CERTIFIED** | ✅ |

