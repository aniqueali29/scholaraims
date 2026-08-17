# Attendance Subsystem — Step 14 Pre-Extraction Inventory (Attendance Records & Analytics)

## 1. Scope & Targets
* **Target Controller 1:** `student_management/attendance_records.php` (128 lines) — Subject attendance historical records & analytics.
* **Target Controller 2:** `student_management/global_attendance_records.php` (76 lines) — Global physical gate scanner historical logs.
* **Target View Namespaces:**
  - `student_management/views/attendance/records/` (Subject attendance records partials)
  - `student_management/views/attendance/global_records/` (Global gate attendance records partials)
* **Objective:** Verify and consolidate the modular decomposition of historical attendance analytics views while preserving 100% contract compliance with backend data providers and frontend client controllers (`attendance_records.js`, `global_attendance_records.js`).

---

## 2. Controller & Business Logic Boundaries

### A. `attendance_records.php`
* **Lines 1–23:** Session bootstrap, authentication check, and student portal role redirect.
* **Lines 24–30:** Tenant validation (`requireInstitutionApproval`) and AJAX detection.
* **Lines 31–36:** RBAC module permission gate (`checkPermission('attendance')`).
* **Lines 37–43:** SPA direct-hit route wrapper (`index.php?module=attendance_records.php`).
* **Lines 44–49:** CSRF token generation (`$_SESSION['csrf_token']`).
* **Lines 50–106:** Service initialization (`AttendanceService`) and filter options population:
  - `$classes` via `AttendanceService::getClasses()`
  - `$sections` via `AttendanceService::getSections()`
  - `$technologies` via tenant department join
  - `$subjects` via `subjects` table filtered by `institution_id`
  - `$all_students` filtered by `institution_id`, `session_id`, and `status = 'active'`
* **Lines 107–128:** View partial orchestration and asset includes.

### B. `global_attendance_records.php`
* **Lines 1–23:** Session bootstrap, authentication check, and student portal role redirect.
* **Lines 24–30:** Tenant validation (`requireInstitutionApproval`) and AJAX detection.
* **Lines 31–36:** RBAC module permission gate (`checkPermission('attendance')`).
* **Lines 37–43:** SPA direct-hit route wrapper (`index.php?module=global_attendance_records.php`).
* **Lines 44–49:** CSRF token generation (`$_SESSION['csrf_token']`).
* **Lines 50–55:** Service initialization and filter options (`$classes`, `$sections`, `$technologies`).
* **Lines 56–76:** View partial orchestration and asset includes.

---

## 3. View Partials Architecture & Boundaries

The audit confirmed that rather than a flat unstructured file set, the presentation layer is optimally decomposed into two domain-specific namespaces:

### Namespace 1: `views/attendance/records/` (Subject Attendance Records)
1. **`header_filters.php` (46 lines):** Responsive page header, mobile filter offcanvas toggle, export dropdown (PDF & CSV hooks `.js-export-attendance`), and refresh button (`.js-load-history`).
2. **`summary_kpis.php` (52 lines):** 4 responsive glass KPI pulse panels (`#stat-avg-attendance`, `#stat-total-sessions`, `#stat-avg-late`, `#stat-at-risk`).
3. **`records_table.php` (159 lines):** Desktop sidebar / mobile offcanvas filter form (`#filter-date-start`, `#filter-date-end`, `#filter-technology`, `#filter-subject`, `#filter-class`, `#filter-section`, `#filter-student`), search input (`#record-search`), records table (`#attendanceHistoryTable`, `#history-body`), and pagination controls (`#attPaginationControls`, `#attPageSizeSelect`, `#attPaginationNav`).
4. **`session_modal.php` (90 lines):** Detailed session drill-down modal dialog (`#recordDetailsModal`, `#detail-title`, `#detail-present`, `#detail-absent`, `#detail-late`, `#modal-search`, `#modal-filter-status`, `#modal-filter-technology`, `#modal-filter-subject`, `#detail-body`).

### Namespace 2: `views/attendance/global_records/` (Global Gate Scanner Records)
1. **`header_filters.php` (35 lines):** Daily attendance header, mobile filter toggle (`#globalFilterSidebar`), export CSV button (`data-global-records-action="export"`), and refresh button (`data-global-records-action="refresh"`).
2. **`summary_kpis.php` (52 lines):** 4 responsive summary KPI cards (`#stat-avg-attendance`, `#stat-total-sessions`, `#stat-avg-late`, `#stat-at-risk`).
3. **`logs_table.php` (136 lines):** Responsive filter drawer (`#g-filter-start`, `#g-filter-end`, `#g-filter-tech`, `#g-filter-class`, `#g-filter-section`, `#g-filter-status`), search input (`#g-table-search`), history table (`#globalAttendanceTable`, `#global-history-body`), and slice pagination controls (`#gPaginationControls`, `#gPageSizeSelect`, `#gPaginationNav`).
4. **`details_modal.php` (53 lines):** Session details modal (`#globalRecordDetailsModal`, `#detail-title`, `#detail-present`, `#detail-absent`, `#detail-late`, `#detail-body`).

---

## 4. PHP Variables Consumed by Presentation Layer

| Variable | Type / Scope | Consuming Partials |
| :--- | :--- | :--- |
| `$csrf_token` | `string` (Session) | `attendance_records.php`, `global_attendance_records.php` |
| `$institution` | `array` (`requireInstitutionApproval`) | `records_table.php` (computes default session date bounds `$def_start`, `$def_end`) |
| `$technologies` | `array` (Department Join / Service) | `records_table.php`, `session_modal.php`, `logs_table.php` |
| `$subjects` | `array` (`SELECT * FROM subjects`) | `records_table.php` |
| `$classes` | `array` (`AttendanceService::getClasses`) | `records_table.php`, `logs_table.php` |
| `$sections` | `array` (`AttendanceService::getSections`) | `records_table.php`, `logs_table.php` |
| `$all_students` | `array` (Active Roster Query) | `records_table.php` |

---

## 5. Critical DOM Selectors & Contracts

### A. Subject Attendance Records (`attendance_records.js`)
* `#att_records_csrf`, `meta[name="csrf-token"]`
* `#filterSidebar`, `#filter-date-start`, `#filter-date-end`, `#filter-technology`, `#filter-subject`, `#filter-class`, `#filter-section`, `#filter-student`
* `.js-load-history`, `.js-export-attendance`
* `#stat-avg-attendance`, `#stat-total-sessions`, `#stat-avg-late`, `#stat-at-risk`
* `#record-search`, `#attendanceHistoryTable`, `#history-body`
* `#attPaginationControls`, `#attPageShowingStart`, `#attPageShowingEnd`, `#attPageTotalRecords`, `#attPageSizeSelect`, `#attPaginationNav`
* `#recordDetailsModal`, `#detail-title`, `#detail-subtitle`, `#detail-present`, `#detail-absent`, `#detail-late`, `#modal-search`, `#modal-filter-status`, `#modal-filter-technology`, `#modal-filter-subject`, `#detail-body`

### B. Global Attendance Records (`global_attendance_records.js`)
* `#global_att_csrf`, `meta[name="csrf-token"]`
* `#globalFilterSidebar`, `#g-filter-start`, `#g-filter-end`, `#g-filter-tech`, `#g-filter-class`, `#g-filter-section`, `#g-filter-status`
* `[data-global-records-action="refresh"]`, `[data-global-records-action="export"]`
* `#stat-avg-attendance`, `#stat-total-sessions`, `#stat-avg-late`, `#stat-at-risk`
* `#g-table-search`, `#globalAttendanceTable`, `#global-history-body`
* `#gPaginationControls`, `#gPageShowingStart`, `#gPageShowingEnd`, `#gPageTotalRecords`, `#gPageSizeSelect`, `#gPaginationNav`
* `#globalRecordDetailsModal`, `#detail-title`, `#detail-subtitle`, `#detail-present`, `#detail-absent`, `#detail-late`, `#detail-body`

---

## 6. AJAX Action Contracts
* `attendance_ajax.php?action=get_attendance_history`
* `attendance_ajax.php?action=get_attendance_details`
* `global_attendance.php?action=get_global_attendance_history`
* `global_attendance.php?action=get_global_attendance_details`
* `attendance_export.php` (Direct query parameters export)
