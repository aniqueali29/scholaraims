# STEP 40 — BASELINE AUDIT REPORT
## Student Profile Controller (`student_management/student_profile.php`)

**Audit Date:** 2026-08-18  
**Auditor:** Antigravity  
**Subsystem:** Student Portal Subsystem (Priority 2)  
**Status:** **CERTIFIED ✅ (Step 40 Complete)**

---

## 1. TARGET FILE & SELECTION RATIONALE

[`student_management/student_profile.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_profile.php) was selected as the **#1 highest-value candidate for Step 40** because:
1. **Core Student Portal Profile Hub**: At **249 lines (12.5 KB)**, it is the primary controller for authenticated students to view their demographic, academic, contact details, and dynamic avatar in the Student Portal.
2. **Decomposition Outcome**: Unified student profile retrieval with `LEFT JOIN users u ON s.username = u.username` for `user_email`, encapsulated profile updates in `handleStudentProfileUpdate()`, dynamic avatar URL resolution ladder in `getStudentAvatarUrl()`, extracted view layout into `views/student_profile/profile_form_layout.php`, and slimmed controller down from **249 lines** to **63 lines** (**-74.7% reduction**, **0 raw SQL queries**).


---

## 2. EXECUTIVE METRICS & FILE COMPOSITION

| Metric | Target File Value | Subsystem Context |
|---|---|---|
| **File Path** | [`student_management/student_profile.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_profile.php) | Student Portal Profile Controller |
| **Total Lines** | **249 lines** | Monolithic controller + form processing + avatar resolution + HTML view |
| **Total Bytes** | **12,551 bytes** | Auth, CSRF, direct prepared SQL, avatar search, embedded HTML |
| **PHP Logic Percentage** | ~94 lines (37.8%) | Session check, CSRF, POST update handler, avatar logic, query |
| **HTML / Form DOM Percentage** | ~155 lines (62.2%) | Profile card, avatar img, details list, form fields, action buttons, script |
| **Actions / Routes** | **2 actions** | `GET` (view profile) & `POST` (`action=update_profile`) |
| **Direct Database Queries** | **3 prepared queries** | 0% service layer delegation |
| **`step40_verify.php` Baseline Tests** | **60 / 60 PASSED (100%)** | Full baseline assertion coverage |

---

## 3. CANDIDATE COMPARISON

| Candidate | Lines | Bytes | SQL Queries | Responsibilities | Service Coverage | Risk | Priority |
|---|---:|---:|---:|---|---:|---|---|
| [`student_management/student_profile.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_profile.php) | **249** | **12.5 KB** | **3** | Student portal profile details, avatar resolution, profile updates, AJAX responses | **0%** | Low | 🥇 **#1 (Selected)** |
| [`student_management/sms_worker.php`](file:///c:/xampp/htdocs/scholaraims/student_management/sms_worker.php) | 236 | 9.8 KB | 16 | Background SMS cron queue processor | 0% | High | 🥈 #2 |
| [`student_management/timetables.php`](file:///c:/xampp/htdocs/scholaraims/student_management/timetables.php) | 208 | 8.8 KB | 0 | Timetables view / management | 0% | Low | 🥉 #3 |
| [`student_management/admin_view_student_modal.php`](file:///c:/xampp/htdocs/scholaraims/student_management/admin_view_student_modal.php) | 207 | 7.9 KB | 0 | Modal view for student details | 0% | Low | #4 |
| [`student_management/settings/install_addon.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/install_addon.php) | 206 | 7.7 KB | 2 | Addon zip unpacker and schema installer | 0% | Med | #5 |

---

## 4. COMPLETE ACTION / ENDPOINT INVENTORY

| Action / Route | HTTP Method | Purpose | Parameters | Response Format |
|---|---|---|---|---|
| View Profile | `GET` | Fetch and display student profile information, avatar, academic info | None (uses session) | HTML layout |
| Update Profile (`action=update_profile`) | `POST` | Process profile update submission with CSRF validation | `action=update_profile`, `csrf_token`, `phone` (optional/disabled) | HTML alert or JSON `{ status: '...', message: '...' }` (when `?ajax=1`) |

---

## 5. COMPLETE DATABASE QUERY INVENTORY

| # | Query Purpose | Tables | Type | Parameters | Tenant/Session Filtering | Security Risk | Recommended Service Method |
|---|---|---|---|---|---|---|---|
| 1 | Phone check query | `students` | `SELECT` | `student_id` (int) | Enforced via `id = ?` | Low (Prepared) | `StudentPortalService::handleStudentProfileUpdate` |
| 2 | Profile update query | `students` | `UPDATE` | Dynamic params + `student_id`, `institution_id` | Strict `id = ? AND institution_id = ?` | Low (Prepared) | `StudentPortalService::handleStudentProfileUpdate` |
| 3 | Full student details query | `students`, `users`, `departments`, `technologies` | `SELECT` | `student_id` (int) | Enforced via `s.id = ?` | Low (Prepared) | `StudentPortalService::getStudentProfile` |

---

## 6. SECURITY & ACCESS CONTROL CONTRACTS

1. **Authentication Gate**: Requires student session resolved via `getStudentIdForSession($conn)`, responds with `Access Denied: Student Profile Not Found.` if missing.
2. **CSRF Validation Gate**: Validates CSRF token using `hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])`. Responds with JSON error if `?ajax=1`, or HTML alert otherwise.
3. **Tenant Isolation**: Mandatory `institution_id = ?` parameter binding in UPDATE query.
4. **Input Sanitization**: Fields rendered with `htmlspecialchars()`.
5. **Read-Only / Protected Fields**: Critical fields (Full Name, Father's Name, Academic Program, Technology, Email, Phone) are disabled for student modifications.

---

## 7. BUSINESS LOGIC & INVARIANTS

1. **Dynamic Avatar Fallback Ladder**:
   - Level 1: MD5 email hash check in `../uploads/avatars/` (`api/view_avatar.php?user_id=...&v=...`).
   - Level 2: Student table image in `../registration-portal/uploads/` (`api/view_attachment.php?file=...`).
   - Level 3: Default asset `assets/img/student_default.png`.
2. **Display Email Resolution**:
   - Uses `student.email` if not empty; falls back to `users.email` (`user_email`).
3. **Status Badges**:
   - `active` -> `badge-success`
   - `graduated` -> `badge-info`
   - `suspended` / `inactive` -> `badge-danger`

---

## 8. FRONTEND / EXTERNAL CONSUMERS

- [`student_management/assets/js/student_portal_shell.js`](file:///c:/xampp/htdocs/scholaraims/student_management/assets/js/student_portal_shell.js): Routes `#student_profile.php` and `profile` menu click to `student_profile.php`.
- [`student_management/views/student_portal/navbar.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/student_portal/navbar.php): Dropdown link to `#student_profile.php`.
- [`student_management/assets/js/student_profile.js`](file:///c:/xampp/htdocs/scholaraims/student_management/assets/js/student_profile.js): Intercepts `#formStudentProfile` submissions and submits via AJAX to `student_profile.php?ajax=1`.

---

## 9. EXISTING SERVICE-LAYER COVERAGE

[`includes/StudentPortalService.php`](file:///c:/xampp/htdocs/scholaraims/includes/StudentPortalService.php) already provides student portal utilities. It will be extended/unified with:
- Unifying `getStudentProfile(int $student_id): ?array` to join `users` table for `user_email`.
- Reusing `getStudentAvatarUrl(?array $student, ?string $user_email, int $user_id): string`.
- `handleStudentProfileUpdate(int $student_id, array $postData): array` to handle profile updates, change detection, and status response generation.

---

## 10. RECOMMENDED PHASE 2 DECOMPOSITION

1. **Service Layer Extension** ([`includes/StudentPortalService.php`](file:///c:/xampp/htdocs/scholaraims/includes/StudentPortalService.php)):
   - Update `getStudentProfile()` to include `u.email as user_email` via `LEFT JOIN users u ON s.username = u.username`.
   - Add `handleStudentProfileUpdate(int $student_id, array $postData): array`.
2. **View Extraction** ([`student_management/views/student_profile/profile_form_layout.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/student_profile/profile_form_layout.php)):
   - Extracted clean profile layout containing breadcrumb, profile card, details form, and toast container.
3. **Controller Slimming** ([`student_management/student_profile.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_profile.php)):
   - Slim down from **249 lines** to **< 45 lines** (**~82% reduction**), with **0 raw SQL queries** in controller.

---

## 11. REFACTORING & DECOMPOSITION METRICS

| Metric | Baseline | Post-Refactor | Delta |
|---|---|---|---|
| **`student_profile.php` Lines** | 249 lines | **63 lines** | **-186 lines (-74.7%)** |
| **`student_profile.php` Bytes** | 12,551 bytes | **2,283 bytes** | **-10.3 KB (-81.8%)** |
| **Direct SQL Queries in Controller** | 3 queries | **0 queries** | **100% Service Delegated** |
| **Service Layer Class** | `StudentPortalService.php` | `StudentPortalService.php` | `getStudentProfile`, `handleStudentProfileUpdate`, `getStudentAvatarUrl` |
| **View Partial** | Monolithic embedded HTML | `views/student_profile/profile_form_layout.php` | Clean profile form layout |
| **Verification Suite Tests** | 60 baseline tests | **64 post-refactor tests** | **64 / 64 PASSED (100%)** |
| **Regression Verification (Steps 25–40)** | 1,082 tests | **1,086 tests** | **1,086 / 1,086 PASSED (100%, 0 failures)** |

---

## 12. VERIFICATION SUITE RESULTS

```
=== STEP 40: STUDENT PROFILE POST-REFACTOR VERIFICATION SUITE ===
--- F01: Deliverable File Existence ---
--- F02: Controller Slimming & Zero Raw SQL ---
--- F03: PHP Syntax Lint ---
--- F04: Security & Access Control Gates ---
--- F05: Service Layer Method Declarations & Queries ---
--- F06: View Partial Layout & DOM Invariants ---
--- F07: Frontend Consumers Invariants ---
--- F08: Protected Certified Modules ---

=============================================================
STEP 40 POST-REFACTOR VERIFICATION SUMMARY
Total Tests: 64
Passed:      64
Failed:      0
Status:      ✅ ALL TESTS PASSED (Step 40 Certified)
=============================================================
```

Regression verification across all certified steps (Steps 25–40) (1,086 total assertions, 0 failures):
- `step40_verify.php` (**64 / 64 passed**)
- `step39_verify.php` (**61 / 61 passed**)
- `step38_verify.php` (**64 / 64 passed**)
- `step37_verify.php` (**62 / 62 passed**)
- `step36_verify.php` (**50 / 50 passed**)
- `step35_verify.php` (**55 / 55 passed**)
- `step34_verify.php` (**46 / 46 passed**)
- `step33_verify.php` (**74 / 74 passed**)
- `step32_verify.php` (**44 / 44 passed**)
- `step31_verify.php` (**58 / 58 passed**)
- `step30_verify.php` (**61 / 61 passed**)
- `step29_verify.php` (**43 / 43 passed**)
- `step28_verify.php` (**70 / 70 passed**)
- `step27_verify.php` (**80 / 80 passed**)
- `step26_verify.php` (**82 / 82 passed**)
- `step25_verify.php` (**172 / 172 passed**)

---

## 13. PROTECTED CERTIFIED DEPENDENCIES (STEPS 19–39)

- `attendance_export.php` & `AttendanceService.php` (Step 39)
- `student_performance.php` & `PerformanceService.php` (Step 38)
- `homework_review.php` & `HomeworkService.php` (Step 37)
- `print_bulk_challans.php` & `FeeService.php` (Step 36)
- `api/global_search.php` & `GlobalSearchService.php` (Step 35)
- `library_report_export.php` & `LibraryService.php` (Step 34)
- `system_backups.php` & `BackupService.php` (Step 33)
- `performance_export.php` (Step 32)
- `settings/role_management.php` & `RoleService.php` (Step 31)
- `session_manager_ajax.php` & `SessionService.php` (Step 30)
- `performance_ajax.php` & `PerformanceService.php` (Step 29)
- `settings/module_management.php` (Step 28)
- `attendance_ajax.php` & `AttendanceService.php` (Step 27)
- `staff_library.php` (Step 26)
- `fees.php` (Step 25)

---

## 14. STEP 40 CERTIFICATION ✅

- ✅ `student_management/student_profile.php` slimmed from **249 lines** to **63 lines** (-74.7%, 0 raw SQL).
- ✅ `includes/StudentPortalService.php` extended with unified `getStudentProfile()`, `handleStudentProfileUpdate()`, and avatar resolution.
- ✅ Standalone view partial `views/student_profile/profile_form_layout.php` created.
- ✅ Full regression suite verified across Steps 25–40 (**1,086 total assertions, 0 failures**).
- ✅ **Step 40 is CERTIFIED and locked as a protected dependency.**

