# Attendance Subsystem — Step 13 Pre-Extraction Inventory (Global Attendance Kiosk)

## 1. Scope & Target
* **Target Controller:** `student_management/global_attendance.php` (416 lines)
* **Target View Namespace:** `student_management/views/attendance/kiosk/`
* **Objective:** Extract presentation markup for the Kiosk Header, Stats Chips (`stats_header.php`), and Live Logs Table (`live_logs_table.php`), integrating cleanly with existing partials (`scanner_panel.php`, `scanner_modals.php`, `settings_modal.php`).

---

## 2. Controller & Business Logic Boundaries in `global_attendance.php`
* **Lines 1–40:** Authentication verification, tenant approval (`requireInstitutionApproval`), and RBAC permission check (`checkPermission('attendance')`).
* **Lines 41–44:** CSRF Token initialization via `generateCSRFToken()`.
* **Lines 45–68:** Service initialization (`AttendanceService`), settings loader, date sanitizer (`$selected_date`), and lazy absentee automation background trigger (`triggerAutomatedAbsents()`).
* **Lines 70–315:** POST AJAX Handlers (`process_scan`, `save_settings`, `delete_log`, `search_students`, `send_absence_alerts`, `get_global_attendance_history`, `get_global_attendance_details`).
* **Lines 316–386:** GET AJAX Endpoints (`fetch_logs`, `fetch_stats`).
* **Lines 387–416:** Presentation container, view partial orchestration, and client asset loading.

---

## 3. PHP Variables Consumed by Kiosk Presentation Layer

| Variable | Type / Source | Consuming Partials | Purpose |
| :--- | :--- | :--- | :--- |
| `$csrf_token` | `string` (Session) | `global_attendance.php`, `settings_modal.php`, `scanner_modals.php` | CSRF token for mutating AJAX calls |
| `$selected_date` | `string` (`YYYY-MM-DD`) | `stats_header.php`, `live_logs_table.php` | Active date for gate check-in logs |
| `$settings` | `array` (`AttendanceService::getGlobalAttendanceSettings`) | `stats_header.php`, `scanner_panel.php`, `settings_modal.php` | Kiosk rules, active windows, cutoff times, sound tone, camera facing mode |
| `$institution` | `array` (`requireInstitutionApproval`) | `global_attendance.php`, `settings_modal.php` | Tenant context and pro messaging addon status |

---

## 4. DOM & JavaScript Contract Inventory

### A. Critical IDs & Container Selectors
* `#selectedDate` ➔ Active date stepper input
* `#btnMarkAbsences` ➔ Bulk absence alerts trigger button
* `#statsRow`, `#stat-total`, `#stat-present`, `#stat-inprem`, `#stat-absent` ➔ KPI statistics chips
* `#smsQueueCol`, `#stat-pending-sms`, `#autoSendBadge`, `#btnProcessSms` ➔ Dynamic SMS queue status
* `#scannerWrapper`, `#qrInput`, `#scanResultOverlay`, `#scanResultIcon`, `#scanResultName`, `#scanResultMsg` ➔ Hardware scanner focus & visual feedback
* `#kioskLogsTable`, `#logsTableBody`, `#logSearchInput`, `#logsPagination` ➔ Live scan streaming table & search
* `#cameraModal`, `#reader`, `#cameraSelect` ➔ WebCam QR video scanner modal
* `#manualSearchModal`, `#manualStudentSearchInput`, `#manualSearchResults` ➔ Manual roll/name search modal
* `#settingsModal`, `#formKioskSettings` ➔ Kiosk configuration modal

### B. JavaScript Data Action Attributes (`data-global-attendance-action`)
* `data-global-attendance-action="nav-date"` ➔ Stepper navigation (-1/+1 day)
* `data-global-attendance-action="load-module"` ➔ Asynchronous module routing
* `data-global-attendance-action="send-absence-alerts"` ➔ Bulk absent marking
* `data-global-attendance-action="process-sms-queue"` ➔ Enqueued SMS dispatch trigger
* `data-global-attendance-action="focus-scanner"` ➔ Focuses `#qrInput`
* `data-global-attendance-action="clear-log-search"` ➔ Resets log filter
* `data-global-attendance-action="refresh-logs"` ➔ Real-time table refresh
* `data-global-attendance-action="delete-entry"` ➔ Deletes erroneous scan log
* `data-global-attendance-action="refresh-logs-page"` ➔ Paginated log view
* `data-global-attendance-action="stop-camera"` ➔ Halts camera video stream

---

## 5. View Partials Architecture

```
views/attendance/kiosk/
  ├── stats_header.php      (Header titles, date stepper, action buttons & KPI stats chips)
  ├── scanner_panel.php     (Live laser scanner view, pop-up feedback overlay & active time windows)
  ├── live_logs_table.php   (Real-time live scans log table, search filter & pagination)
  ├── settings_modal.php    (Kiosk system configuration modal)
  └── scanner_modals.php    (WebCam QR camera modal & manual student search modal)
```
