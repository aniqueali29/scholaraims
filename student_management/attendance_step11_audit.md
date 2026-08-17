# Attendance Subsystem — Step 11 Deep Audit

## 1. Architecture Overview
The ScholarAIMS Attendance Subsystem is a dual-tier attendance tracking infrastructure serving both academic classroom instruction and institutional campus security:
* **Academic Tier (Subject-Wise Attendance):** Period-by-period roll calls, single-click toggle updates (`P`, `A`, `L`, `E`), fast multi-roll tag entry, timetable-aware subject auto-suggestion, and dynamic QR session generation for in-class student mobile scanning.
* **Institutional Tier (Global Kiosk & Gate Scanner):** Campus entrance check-in/check-out supporting hardware USB barcode scanners, webcam video QR scanning, live check-in log streaming, automated absent cutoff triggers, audio synthesizers, and automated SMS/WhatsApp alerts to guardians.

---

## 2. File Inventory

| File Path | Type | Lines | Status & Responsibility |
| :--- | :--- | :---: | :--- |
| `includes/AttendanceService.php` | Domain Service | 1,180 | Core business logic, batch marking, kiosk check-in, statistics, and SMS triggers |
| `student_management/attendance_ajax.php` | AJAX Router | 1,184 | Monolithic router handling 15 distinct subject attendance actions |
| `student_management/attendance.php` | Controller/View | 185 | Subject attendance filter bar, roll call matrix, and fast multi-marker |
| `student_management/global_attendance.php` | Controller/View | 416 | Live kiosk scanner, camera feed, real-time check-in logs, and settings |
| `student_management/attendance_records.php` | Controller/View | 128 | Subject attendance monthly analytics, date range filters, and heatmaps |
| `student_management/global_attendance_records.php` | Controller/View | 76 | Daily campus gate check-in logs and date range drilldowns |
| `student_management/attendance_export.php` | Exporter | 246 | PDF and Excel attendance report generator |
| `student_management/mark_attendance_qr.php` | Receiver | 168 | Mobile student receiver for scanning dynamic classroom QR tokens |
| `student_management/student_attendance.php` | Portal View | 49 | Student Portal self-service attendance view |
| `student_management/student_attendance_ajax.php` | Portal Endpoint | 152 | Student Portal attendance data provider |
| `student_management/student_scan.php` | Kiosk View | 92 | Dedicated fullscreen student scanner kiosk |
| `student_management/assets/js/attendance.js` | Client Script | 953 | Subject attendance client engine and multi-roll modal |
| `student_management/assets/js/kiosk.js` | Client Script | 686 | Live camera QR scanner and audio chime controller |
| `student_management/assets/js/attendance_records.js` | Client Script | 575 | Historical subject records and monthly drilldowns |
| `student_management/assets/js/global_attendance_records.js` | Client Script | 501 | Daily gate records and export triggers |
| `student_management/assets/js/student_scan.js` | Client Script | 134 | Fullscreen kiosk scan client |
| `student_management/assets/js/student_attendance.js` | Client Script | 9 | Student portal client initializer |
| `student_management/assets/css/attendance.css` | Stylesheet | 501 | Subject attendance matrix and badge styling |
| `student_management/assets/css/attendance_records.css` | Stylesheet | 286 | Subject analytics records styling |
| `student_management/assets/css/global_attendance_records.css` | Stylesheet | 257 | Daily gate logs styling |
| `student_management/assets/css/student_attendance.css` | Stylesheet | 183 | Student portal attendance styling |
| `student_management/assets/css/student_scan.css` | Stylesheet | 76 | Kiosk fullscreen styling |

---

## 3. AttendanceService Method Inventory

| Method Signature | Visibility | Return Type | Description & Purpose |
| :--- | :---: | :---: | :--- |
| `__construct(mysqli $conn, int $institution_id, int $session_id = -1, int $user_id = 0)` | `public` | `void` | Initializes tenant DB connection, active session ID, and user context. |
| `getTechnologies()` | `public` | `array` | Fetches active technologies/departments for institution filter dropdowns. |
| `getClasses()` | `public` | `array` | Fetches unique classes registered in current active session. |
| `getSections()` | `public` | `array` | Fetches unique class sections. |
| `getSubjectsForClass(string $class_name, string $section = '', int $tech_id = 0, string $day_of_week = '')` | `public` | `array` | Returns subjects assigned to class/section, with optional day-of-week timetable filtering. |
| `getStudentsForAttendance(string $date, int $subject_id, string $class_name, string $section = '', int $tech_id = 0)` | `public` | `array` | Fetches student roll roster joined with existing attendance status for given subject & date. |
| `getAttendanceStats(string $date, int $subject_id, string $class_name = '', string $section = '', int $tech_id = 0)` | `public` | `array` | Calculates aggregate counts for Present, Absent, Late, Leave, and Unmarked. |
| `markAttendanceBatch(string $date, int $subject_id, array $attendance_data, array $remarks_data = [])` | `public` | `array` | Transactional bulk upsert of subject attendance records; enqueues auto-absent SMS alerts. |
| `getGlobalAttendanceSettings()` | `public` | `array` | Reads institution attendance rules, cutoff hours, debounce times, and SMS flags. |
| `triggerAutomatedAbsents(array $settings, string $selected_date, bool $force = false)` | `public` | `bool` | Evaluates absent cutoff times; automatically marks unmarked students absent and enqueues SMS. |
| `processKioskScan(string $roll_no, string $target_date, array $settings, string $user_role = '')` | `public` | `array` | Processes RFID/Barcode/QR badge scans for daily gate entry/exit. |
| `normalizePhone(string $phone)` | `public` | `string` | Cleanses and formats international phone numbers for SMS gateway compliance. |
| `fetchScanLogs(string $target_date, int $page = 1, int $limit = 100, string $search = '')` | `public` | `array` | Returns paginated daily scan records for live kiosk dashboard. |
| `getAttendanceHistory(array $filters)` | `public` | `array` | Queries historical period attendance matrix across date ranges for analytics. |
| `getAttendanceSessionDetails(string $date, string $class_name, string $section = '', int $subject_id = 0)` | `public` | `array` | Detailed student-by-student drilldown for a historical class session. |
| `getGlobalAttendanceHistory(array $filters)` | `public` | `array` | Paginated logs of campus-wide gate scans with department/class filtering. |
| `getGlobalAttendanceDetails(string $date, string $class_name, string $section = '')` | `public` | `array` | Detailed breakdown of student check-in and check-out timestamps for a specific date. |
| `getStudentAttendanceSummary(int $student_id, string $type = 'daily', int $page = 1, int $limit = 50)` | `public` | `array` | Returns student portal attendance metrics, overall percentage, and detailed records. |

---

## 4. AttendanceService Consumer Map

```mermaid
graph TD
    Service[AttendanceService.php]
    
    Service -->|getStudentsForAttendance, markAttendanceBatch| Att[attendance.php]
    Service -->|getSubjectsForClass, markAttendanceBatch, getAttendanceStats| Ajax[attendance_ajax.php]
    Service -->|processKioskScan, triggerAutomatedAbsents, fetchScanLogs| Global[global_attendance.php]
    Service -->|getAttendanceHistory, getAttendanceSessionDetails| Rec[attendance_records.php]
    Service -->|getGlobalAttendanceHistory, getGlobalAttendanceDetails| GRec[global_attendance_records.php]
    Service -->|getStudentAttendanceSummary| StuAjax[student_attendance_ajax.php]
    Service -->|getAttendanceStats| Dash[DashboardService.php]
```

---

## 5. attendance.php Responsibility Map
`student_management/attendance.php` (185 lines) is structured as:
* **Bootstrap & Auth (Lines 1–39):** Verifies user session, rejects students to `student_portal.php`, checks `checkPermission('attendance')`, enforces SPA AJAX wrapper redirection (`index.php?module=attendance.php`).
* **CSRF & Service Init (Lines 46–54):** Initializes `$csrf_token` and `AttendanceService`.
* **POST Batch Handler (Lines 55–107):** Fallback form handler for non-AJAX / full-page POSTs via `markAttendanceBatch()`.
* **Filter Extraction (Lines 109–128):** Sanitizes `date`, `class`, `section`, `subject`, `technology` and queries dropdown data.
* **Layout Partials (Lines 130–185):**
  - `views/attendance/header_nav.php`
  - `views/attendance/manual_mode.php`
  - `views/attendance/individual_mode.php`
  - `views/attendance/qr_mode.php`
  - `views/attendance/summary_sidebar.php`
  - `views/attendance/modals.php`

---

## 6. attendance_ajax.php Complete Action Contract Matrix

| # | Action Name | Method | Required Params | CSRF | Permission | Service / DB Operations | JSON Response Schema |
| :-: | :--- | :---: | :--- | :---: | :---: | :--- | :--- |
| **1** | `create_session` | POST | `class_name` | Yes | `attendance` | Inserts into `attendance_sessions` with 30m TTL | `{success: true, token: str, qr_url: str, expires_at: str}` |
| **2** | `get_active_qr_session` | POST | — | Yes | `attendance` | Queries active non-expired session | `{success: true, token: str, qr_url: str, expires_at: str, class_name: str, ...}` |
| **3** | `stop_qr_session` | POST | — | Yes | `attendance` | Sets `expires_at = NOW() - 5s` | `{success: true, message: str}` |
| **4** | `search_student` | POST | `class_name` or `query` | Yes | `attendance` | Queries students JOIN attendance table | `{success: true, students: [...], date: str}` |
| **5** | `mark_individual` | POST | `student_id`, `subject_id`, `status` | Yes | `attendance` | Upserts `attendance` record | `{success: true, stats: {...}, status: str}` |
| **6** | `get_daily_stats` | POST | `subject_id`, `date` | Yes | `attendance` | `AttendanceService::getAttendanceStats` | `{success: true, stats: {present, absent, late, leave, total}}` |
| **7** | `get_subjects` | POST | `class_name` | Yes | `attendance` | `AttendanceService::getSubjectsForClass` | `{success: true, subjects: [{id, subject_name, code}, ...]}` |
| **8** | `get_session_stats` | POST | `class_name`, `date` | Yes | `attendance` | Queries total, marked, unmarked | `{success: true, total: int, marked: int, unmarked: int, percentage: float}` |
| **9** | `get_attendance_history` | POST | `start_date`, `end_date` | Yes | `attendance` | `AttendanceService::getAttendanceHistory` | `{success: true, data: [...], summary: {...}}` |
| **10** | `get_attendance_details` | POST | `date`, `class_name` | Yes | `attendance` | `AttendanceService::getAttendanceSessionDetails` | `{success: true, session: {...}, students: [...]}` |
| **11** | `mark_remaining_absent` | POST | `class_name`, `subject_id`, `date` | Yes | `attendance` | Bulk inserts 'absent' for unrecorded | `{success: true, marked_count: int, message: str}` |
| **12** | `get_unmarked_count` | POST | `class_name`, `subject_id`, `date` | Yes | `attendance` | Counts students without attendance record | `{success: true, unmarked_count: int}` |
| **13** | `validate_multi_rolls` | POST | `roll_numbers`, `class_name` | Yes | `attendance` | Validates roll number strings | `{success: true, valid_students: [...], invalid_rolls: [...]}` |
| **14** | `mark_multi_roll` | POST | `roll_numbers`, `status`, `subject_id` | Yes | `attendance` | Bulk batch mark by roll numbers | `{success: true, marked_count: int, stats: {...}}` |
| **15** | `get_timetable_suggestion` | POST | `date` | Yes | `attendance` | Queries active timetable period | `{success: true, suggestion: {class_name, section, subject_id}}` |

---

## 7. Global Attendance / Kiosk Flow
1. Operator loads `global_attendance.php`.
2. `kiosk.js` initializes audio synthesizer chimes (`crystal_beep`, `pleasant_chime`, `voice_alert`) and Html5QrcodeScanner.
3. Card/badge scan triggers `process_scan` POST request.
4. `AttendanceService::processKioskScan()` identifies whether scan is Morning Check-In or Afternoon Check-Out based on configured time slots.
5. Record upserted in `daily_attendance`; SMS alert enqueued in `sms_queue` if auto-send is enabled.
6. Kiosk prepends entry to `#scanLogsTable` with dynamic color badge and plays confirmation chime.

---

## 8. QR Attendance Flow
1. Teacher clicks "Smart QR Mode" in `attendance.php`.
2. `attendance.js` triggers `create_session` AJAX request.
3. 32-character cryptographic token generated and stored in `attendance_sessions` with 30-minute expiry.
4. Animated QR code rendered on projector screen.
5. Students scan code via phone, hitting `mark_attendance_qr.php?token=...`.
6. `DatabaseRateLimiter` enforces max 5 scans per minute per IP.
7. Student eligibility verified against class/section; `attendance` record saved with `mode='qr'`.

---

## 9. Student Portal Attendance Flow
1. Student accesses `student_portal.php?module=student_attendance.php`.
2. `student_attendance.php` renders overall attendance percentage gauge and subject attendance breakdown.
3. `student_attendance_ajax.php` serves paginated monthly logs via `AttendanceService::getStudentAttendanceSummary()`.

---

## 10. Attendance Records & Export Flow
1. User filters historical records in `attendance_records.php` or `global_attendance_records.php`.
2. Client sends AJAX request for `get_attendance_history` or `get_global_attendance_history`.
3. Filtered data exported via `attendance_export.php` in CSV or PDF formats with tenant branding.

---

## 11. Database / Table Dependency Map

| Table Name | Operations | Queries / Joins |
| :--- | :--- | :--- |
| `attendance` | `INSERT`, `UPDATE`, `SELECT`, `DELETE` | Filtered by `institution_id`, `session_id`, `subject_id`, `date`. |
| `daily_attendance` | `INSERT`, `UPDATE`, `SELECT`, `DELETE` | Filtered by `institution_id`, `session_id`, `att_date`. |
| `attendance_sessions` | `INSERT`, `SELECT`, `UPDATE` | Dynamic tokens filtered by `token`, `institution_id`, `expires_at > NOW()`. |
| `global_attendance_settings` | `SELECT`, `INSERT ON DUPLICATE KEY UPDATE` | Keyed on `institution_id`. |
| `students` | `SELECT` | Joined on `s.id = a.student_id` with `status='active'`. |
| `subjects` | `SELECT` | Joined on `sub.id = a.subject_id`. |
| `timetables` | `SELECT` | Joined on class, section, day of week. |
| `sms_queue` | `INSERT`, `DELETE` | Enqueues parent alerts. |

---

## 12. Security, RBAC & CSRF Audit
* **Tenant Isolation:** Enforced on 100% of queries via `institution_id = ?` and `session_id = ?`.
* **RBAC:** All admin attendance views gated by `checkPermission('attendance')`.
* **Historical Editing:** Updating past dates verified against `checkPermission('edit_past_attendance')`.
* **CSRF Token:** All 15 AJAX actions validate `hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])`.

---

## 13. JavaScript Contract Matrix

| Global Function / Object | Source File | Caller / Scope | Status |
| :--- | :--- | :--- | :---: |
| `window.loadModule` | `app_router.js` | All attendance navigation triggers | Intact |
| `window.updateCsrfState` | `app_router.js` | Form submissions, AJAX response headers | Intact |
| `window.processSMSQueue` | `app_sms_worker.js` | Kiosk & batch attendance triggers | Intact |
| `initAttendanceManager` | `attendance.js` | Subject attendance module init | Intact |
| `initKioskScanner` | `kiosk.js` | Global attendance kiosk init | Intact |
| `initAttendanceRecords` | `attendance_records.js` | Subject records module init | Intact |
| `initGlobalAttendanceRecords` | `global_attendance_records.js` | Daily records module init | Intact |

---

## 14. DOM Contract Matrix
* `#attendanceForm`: Form wrapper for subject attendance.
* `#studentListTable`: Target table container for student roster.
* `#statsPresentCount`, `#statsAbsentCount`, `#statsLateCount`, `#statsLeaveCount`: Dynamic KPI widgets.
* `#multiRollModal`, `#multiRollInput`, `#btnApplyMultiRoll`: Fast multi-roll batch entry elements.
* `#qrModal`, `#qrcodeContainer`, `#qrCountdownTimer`: Dynamic QR projector elements.
* `#scannerWrapper`, `#reader`, `#scanLogsTable`: Kiosk live camera and scan streaming elements.
* `#kioskSettingsModal`, `#formKioskSettings`: Kiosk configuration modal.

---

## 15. Cross-Project Caller Inventory
* `student_management/index.php` ➔ Sidebar navigation items: `attendance.php`, `global_attendance.php`, `attendance_records.php`, `global_attendance_records.php`.
* `student_management/views/layout/sidebar.php` ➔ Navigation permission gate `checkPermission('attendance')`.
* `includes/DashboardService.php` ➔ Queries `attendance` and `global_attendance` for daily executive summary charts.

---

## 16. Complete Dependency Graph

```mermaid
graph TD
    A[Admin App Shell] --> B[attendance.php]
    A --> C[global_attendance.php]
    A --> D[attendance_records.php]
    A --> E[global_attendance_records.php]
    
    B --> F[attendance.js]
    C --> G[kiosk.js]
    D --> H[attendance_records.js]
    E --> I[global_attendance_records.js]
    
    F --> J[attendance_ajax.php]
    G --> J
    H --> J
    I --> J
    
    J --> K[AttendanceService.php]
    K --> L[(attendance)]
    K --> M[(daily_attendance)]
    K --> N[(attendance_sessions)]
    K --> O[(global_attendance_settings)]
    K --> P[(sms_queue)]
```

---

## 17. Hidden Coupling & Risk Findings
1. **Dynamic Timetable Suggestions:** `get_timetable_suggestion` relies on server system clock and Day-of-Week matching against the `timetables` table; timezone offsets configured in `$institution['timezone']` must be synchronized before querying.
2. **Auto-Absentee Cutoff Automation:** `triggerAutomatedAbsents()` runs lazy evaluation on GET requests to `global_attendance.php`; extraction must preserve this background invocation trigger.
3. **Audio Feedback Chimes:** `kiosk.js` synthesizes Web Audio API sound frequencies directly in the browser; audio context must remain initialized on first user gesture.

---

## 18. Recommended Modularization Sequence

```mermaid
graph LR
    Step12[Step 12: Subject Attendance Views<br/>attendance.php] --> Step13[Step 13: Kiosk Views<br/>global_attendance.php]
    Step13 --> Step14[Step 14: Records Views<br/>attendance_records.php]
    Step14 --> Step15[Step 15: AJAX Action Router<br/>attendance_ajax.php]
    Step15 --> Step16[Step 16: Live Browser Verification Gate]
```

---

## 19. Risk Assessment Matrix

| Subsystem Component | Target File | Risk Level | Rationale & Mitigation |
| :--- | :--- | :---: | :--- |
| **Monolithic AJAX Router** | `attendance_ajax.php` | **HIGH** | Serves 15 action endpoints with high concurrency; preserve JSON response schemas and error codes verbatim. |
| **Core Domain Service** | `AttendanceService.php` | **HIGH** | Central service used system-wide; retain all 19 method signatures without parameter shifts. |
| **Live Gate Kiosk** | `global_attendance.php` | **MEDIUM** | Hardware scanner and camera feeds; preserve all video element IDs and auto-refresh intervals. |
| **QR Receiver** | `mark_attendance_qr.php` | **MEDIUM** | Mobile student check-in; preserve rate limiter and cryptographic token expiry checks. |
| **Subject Attendance** | `attendance.php` | **LOW** | Presentation markup deconstruction. |
| **Historical Records** | `attendance_records.php` | **LOW** | Presentation markup deconstruction. |

---

## 20. Step 12 Extraction Specification
* **Target:** `student_management/attendance.php`
* **Objective:** Deconstruct inline view presentation markups into dedicated partials under `student_management/views/attendance/` while reducing `attendance.php` to a clean, readable controller.
* **Preservation Constraints:** Retain all filter sanitization, RBAC permission checks, CSRF validation, and DOM IDs.

---

## 21. Verification Strategy
1. **PHP Syntax Checks:** `php -l` on all modified and newly created partial files.
2. **Automated Contract Suite:** Verify all 15 AJAX action endpoints and DOM element IDs.
3. **Interactive Browser Verification:** Validate filter loading, fast multi-roll marking, and QR modal triggers.

---

## 22. Rollback Strategy
Every extraction step is tracked via atomic commits and backup checkpoints. In the event of an unexpected regression, affected files can be immediately reverted to the pre-extraction baseline without impacting the rest of the application.
