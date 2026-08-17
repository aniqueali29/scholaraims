# Attendance Subsystem — Step 12 Pre-Extraction Inventory

## 1. Scope & Target
* **Target Controller:** `student_management/attendance.php` (185 lines)
* **Target View Namespace:** `student_management/views/attendance/subject/`
* **Objective:** Cleanly separate the subject attendance presentation layer into modular view partials under `views/attendance/subject/`, maintaining 100% PHP, DOM, and JavaScript contract parity.

---

## 2. PHP Variables Consumed by Presentation Layer

| Variable | Type / Source | Consuming Partials | Purpose |
| :--- | :--- | :--- | :--- |
| `$csrf_token` | `string` (Session) | `manual_mode.php`, `attendance.php` | CSRF protection for POST form and AJAX requests |
| `$selected_date` | `string` (`YYYY-MM-DD`) | `header_nav.php`, `manual_mode.php` | Active date for attendance registration |
| `$class_filter` | `string` (Sanitized GET) | `header_nav.php`, `manual_mode.php` | Selected class filter |
| `$section_filter` | `string` (Sanitized GET) | `header_nav.php`, `manual_mode.php` | Selected section filter |
| `$subject_filter` | `int` (Sanitized GET) | `header_nav.php`, `manual_mode.php` | Selected subject filter ID |
| `$technology_filter` | `int` (Sanitized GET) | `manual_mode.php`, `individual_mode.php`, `qr_mode.php` | Selected technology / department ID |
| `$active_tab` | `string` (`manual-mode` / `individual-mode`) | `attendance.php`, `header_nav.php`, `manual_mode.php`, `individual_mode.php` | Determines initially active pill tab |
| `$all_technologies` | `array` (`AttendanceService::getTechnologies`) | `manual_mode.php`, `individual_mode.php`, `qr_mode.php` | Dropdown options for technologies |
| `$classes` | `array` (`AttendanceService::getClasses`) | `manual_mode.php`, `individual_mode.php`, `qr_mode.php` | Dropdown options for classes |
| `$sections` | `array` (`AttendanceService::getSections`) | `manual_mode.php`, `individual_mode.php`, `qr_mode.php` | Dropdown options for sections |
| `$subjects` | `array` (`AttendanceService::getSubjectsForClass`) | `manual_mode.php` | Active subjects for selected class |
| `$students` | `array` (`AttendanceService::getStudentsForAttendance`) | `manual_mode.php` | Student roster with marked status & notes |
| `$stats` | `array` (`AttendanceService::getAttendanceStats`) | `header_nav.php`, `summary_sidebar.php` | Total, Present, Absent, Late, Excused, Remaining counts |

---

## 3. DOM & JavaScript Contract Inventory

### A. Critical Container & Control IDs
* `#mobileStatsBar`, `#mobPresent`, `#mobAbsent`, `#mobileSaveBtn` (Mobile floating action/stats bar)
* `#attendanceDateInput` (Date stepper input)
* `#attendanceTabs`, `#manual-tab`, `#individual-tab`, `#qr-tab` (Main navigation tabs)
* `#manual-mode`, `#manualTech`, `#manualClass`, `#manualSection`, `#manualSubjectDropdown`, `#attendanceForm` (Manual mode register)
* `#individual-mode`, `#indvTech`, `#indvClass`, `#indvSection`, `#indvSubject`, `#studentSearch`, `#searchResults`, `#indvMarkRemainingBtn` (Individual search & batch roll marker)
* `#qr-mode`, `#qrSetup`, `#qrTech`, `#qrClass`, `#qrSection`, `#qrSubject`, `#qrActive`, `#qrcode`, `#qrLoader`, `#timer`, `#liveUserCountBadge`, `#liveUserList` (Smart QR projector)
* `#totalCount`, `#presentCount`, `#absentCount`, `#lateCount`, `#excusedCount`, `#remainingCount`, `#autoSuggestToggleWrap`, `#autoSuggestToggle` (KPI Summary sidebar)
* `#fullscreenQRModal`, `#modalQRCanvas` (Fullscreen 4K projector modal)

### B. JavaScript Data Action Attributes (`data-attendance-action`)
* `data-attendance-action="load-module"` ➔ Asynchronous date navigation
* `data-attendance-action="save-manual"` ➔ Submits `#attendanceForm`
* `data-attendance-action="mark-all"` ➔ Bulk toggle all students present/absent
* `data-attendance-action="mark-remaining"` ➔ Marks unrecorded students absent
* `data-attendance-action="start-qr"` ➔ Creates and starts dynamic classroom QR session
* `data-attendance-action="toggle-fullscreen-qr"` ➔ Opens ultra-HD projector modal
* `data-attendance-action="stop-session"` ➔ Invalidates active QR session
* `data-attendance-action="toggle-auto-suggest"` ➔ Timetable auto-suggest toggle
* `data-attendance-action="select-student"` ➔ Selects autocomplete suggestion
* `data-attendance-action="mark-multi-roll"` ➔ Triggers fast multi-roll batch marker

### C. JavaScript Change Event Attributes (`data-attendance-change`)
* `data-attendance-change="filter-attendance"` ➔ Re-queries roster on dropdown change
* `data-attendance-change="manual-subject"` ➔ Updates active subject context
* `data-attendance-change="individual-filter"` ➔ Cascades subject dropdown in individual mode
* `data-attendance-change="trigger-search"` ➔ Re-runs real-time search
* `data-attendance-change="qr-filter"` ➔ Cascades subject dropdown in QR mode
* `data-attendance-change="suggest-toggle"` ➔ Synchronizes timetable toggle

---

## 4. Extraction Boundary Definition
* `views/attendance/subject/header_nav.php` ➔ Header title and unified date stepper.
* `views/attendance/subject/manual_mode.php` ➔ Filter bar, bulk actions, and `#attendanceForm` roster matrix.
* `views/attendance/subject/individual_mode.php` ➔ Real-time student search and fast multi-roll marker.
* `views/attendance/subject/qr_mode.php` ➔ Dynamic QR projector and live check-in feed.
* `views/attendance/subject/summary_sidebar.php` ➔ Live KPI sidebar, stat rings, and timetable toggle.
* `views/attendance/subject/modals.php` ➔ Fullscreen 4K projector modal `#fullscreenQRModal`.
