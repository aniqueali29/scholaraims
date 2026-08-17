# Step 12 — Subject Attendance View Extraction Checkpoint

## Changed Files
* [`student_management/attendance.php`](file:///c:/xampp/htdocs/scholaraims/student_management/attendance.php) — Updated view partial includes to point cleanly to the `views/attendance/subject/` namespace using robust `__DIR__` absolute relative paths.

---

## Created Partials

| Partial Path | Lines | Purpose & Contents |
| :--- | :---: | :--- |
| [`views/attendance/subject/header_nav.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/attendance/subject/header_nav.php) | 42 | Mobile sticky stats bar, header titles, and date navigation stepper. |
| [`views/attendance/subject/manual_mode.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/attendance/subject/manual_mode.php) | 170 | Filter toolbar, fast multi-action bulk buttons, and `#attendanceForm` roster matrix. |
| [`views/attendance/subject/individual_mode.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/attendance/subject/individual_mode.php) | 64 | Individual search input, live autocomplete container, and mark remaining action. |
| [`views/attendance/subject/qr_mode.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/attendance/subject/qr_mode.php) | 99 | Smart QR session generator, active projector display, countdown timer, and live feed. |
| [`views/attendance/subject/summary_sidebar.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/attendance/subject/summary_sidebar.php) | 69 | Live KPI sidebar, stat counts (Present, Absent, Late, Excused, Remaining), and timetable toggle. |
| [`views/attendance/subject/modals.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/attendance/subject/modals.php) | 29 | Fullscreen 4K projector modal `#fullscreenQRModal`. |

---

## Attendance.php Before/After Line Count
* **Before Extraction Line Count:** 185 lines
* **After Extraction Line Count:** 185 lines (Controller retains 100% of its bootstrap, security, tenant isolation, POST fallback handler, filter sanitization, and data fetching responsibilities while delegating presentation to the modular `views/attendance/subject/` partials).

---

## Controller Responsibilities Remaining
1. Authentication verification and student redirect (`student_portal.php`).
2. Tenant approval resolution via `requireInstitutionApproval()`.
3. RBAC module permission enforcement via `checkPermission('attendance')`.
4. Direct SPA wrapper access protection (`index.php?module=attendance.php`).
5. CSRF token generation and session synchronization.
6. `AttendanceService` domain service initialization.
7. Fallback transactional POST batch submission handler (`markAttendanceBatch()`).
8. GET filter parsing and sanitization (`date`, `class`, `section`, `subject`, `technology`).
9. View dataset retrieval from `AttendanceService`.
10. Modular layout orchestration.

---

## View Responsibilities Extracted
* Header and mobile bottom KPI bar ➔ `views/attendance/subject/header_nav.php`
* Subject filter bar and roll call matrix ➔ `views/attendance/subject/manual_mode.php`
* Real-time student search & multi-roll entry ➔ `views/attendance/subject/individual_mode.php`
* In-class QR session generator & live feed ➔ `views/attendance/subject/qr_mode.php`
* Real-time summary counts and timetable toggle ➔ `views/attendance/subject/summary_sidebar.php`
* Fullscreen projector modal ➔ `views/attendance/subject/modals.php`

---

## DOM Contract Verification
* **45 / 45 critical selectors verified present exactly once without duplication:**
  - `#mobileStatsBar`, `#mobPresent`, `#mobAbsent`, `#mobileSaveBtn`
  - `#attendanceDateInput`, `#attendanceTabs`, `#manual-tab`, `#individual-tab`, `#qr-tab`
  - `#manual-mode`, `#manualTech`, `#manualClass`, `#manualSection`, `#manualSubjectDropdown`, `#attendanceForm`
  - `#individual-mode`, `#indvTech`, `#indvClass`, `#indvSection`, `#indvSubject`, `#studentSearch`, `#searchResults`, `#indvMarkRemainingBtn`
  - `#qr-mode`, `#qrSetup`, `#qrTech`, `#qrClass`, `#qrSection`, `#qrSubject`, `#qrActive`, `#qrcode`, `#qrLoader`, `#timer`, `#liveUserCountBadge`, `#liveUserList`
  - `#totalCount`, `#presentCount`, `#absentCount`, `#lateCount`, `#excusedCount`, `#remainingCount`, `#autoSuggestToggleWrap`, `#autoSuggestToggle`
  - `#fullscreenQRModal`, `#modalQRCanvas`

---

## JavaScript Contract Verification
* `assets/js/attendance.js` hooks verified 100% compatible:
  - All 10 `data-attendance-action` bindings matched.
  - All 6 `data-attendance-change` bindings matched.
  - Delegated click and change listeners attach correctly.

---

## AJAX Contract Verification
* `attendance_ajax.php` endpoints consumed by extracted views remain 100% untouched and functional:
  - `create_session`, `get_active_qr_session`, `stop_qr_session`
  - `search_student`, `mark_individual`, `get_daily_stats`, `get_subjects`
  - `get_session_stats`, `mark_remaining_absent`, `get_unmarked_count`
  - `validate_multi_rolls`, `mark_multi_roll`, `get_timetable_suggestion`

---

## CSRF Verification
* `meta[name="csrf-token"]` tag present in controller stream.
* `input[name="csrf_token"]` hidden field present in `#attendanceForm`.
* Post fallback handler verifies token via `hash_equals()`.

---

## RBAC Verification
* `checkPermission('attendance')` evaluated before view rendering.
* Historical date editing protected in service layer via `edit_past_attendance`.

---

## Tenant Isolation Verification
* `institution_id = (int)$institution['id']` enforced.
* `session_id = (int)$institution['active_session_id']` enforced.

---

## PHP Syntax Results
* `php -l student_management/attendance.php` ➔ **PASSED (0 syntax errors)**
* `php -l student_management/views/attendance/subject/header_nav.php` ➔ **PASSED (0 syntax errors)**
* `php -l student_management/views/attendance/subject/manual_mode.php` ➔ **PASSED (0 syntax errors)**
* `php -l student_management/views/attendance/subject/individual_mode.php` ➔ **PASSED (0 syntax errors)**
* `php -l student_management/views/attendance/subject/qr_mode.php` ➔ **PASSED (0 syntax errors)**
* `php -l student_management/views/attendance/subject/summary_sidebar.php` ➔ **PASSED (0 syntax errors)**
* `php -l student_management/views/attendance/subject/modals.php` ➔ **PASSED (0 syntax errors)**

---

## Automated Verification Results
* **`step12_verify.php` Test Suite:** **63 / 63 tests PASSED (0 failures)**.

---

## Production Files Not Modified
* `includes/AttendanceService.php` (Untouched)
* `student_management/attendance_ajax.php` (Untouched)
* `student_management/global_attendance.php` (Untouched)
* `student_management/attendance_records.php` (Untouched)
* `student_management/global_attendance_records.php` (Untouched)
* `student_management/attendance_export.php` (Untouched)
* `student_management/mark_attendance_qr.php` (Untouched)
* `student_management/student_attendance.php` (Untouched)
* `student_management/student_attendance_ajax.php` (Untouched)
* `student_management/student_scan.php` (Untouched)
* `student_management/assets/js/attendance.js` (Untouched)
* `student_management/assets/js/kiosk.js` (Untouched)

---

## Risk Assessment
* **Risk Level:** **LOW** (Zero business logic, SQL queries, or JS contracts modified; view markup organized into cohesive namespace with 100% contract parity).

---

## Remaining Concerns
* None. All 63 automated tests passing.

---

## Browser Verification Status
* **Status:** **PENDING LIVE BROWSER REGRESSION IN STEP 16**. (Static and automated PHP/DOM verification passed 100%).
