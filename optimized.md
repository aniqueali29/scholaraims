# ScholarAIMS Architectural Modularization & Deconstruction Roadmap (`optimized.md`)

> **Master Plan:** Complete deconstruction of monolithic files into Service-Layer architecture, externalized CSS/JS assets, and clean view partials across all subsystems.

---

## 1. Executive Status Dashboard

| Domain | Files Targeted | Monolithic Lines | Current Status | Completed Modules |
| :--- | :---: | :---: | :---: | :--- |
| **Finance & Billing** | 3 | 9,484 lines | **100% Complete** | `fees.php` (6,842 ➔ 393 lines)<br>`print_challan.php` (582 ➔ 73 lines)<br>`fee_invoices.php` (2,095 ➔ 116 lines) |
| **Student Directory** | 2 | 6,087 lines | **100% Complete** | `students.php` (5,246 ➔ 345 lines)<br>`student_admissions.php` (841 ➔ 112 lines) |
| **Timetable & Scheduling** | 5 | 6,366 lines | **100% Complete** | `timetables.php` (2,648 ➔ 208 lines)<br>`subjects.php` (984 ➔ 134 lines)<br>`manage_classes.php` (694 ➔ 110 lines)<br>`print_timetable.php` (1,078 ➔ 74 lines)<br>`departments.php` (962 ➔ 88 lines) |
| **Attendance & Scanners** | 5 | 8,791 lines | **100% Complete** | **Attendance & Scanners (`attendance.php`, `attendance_records.php`, `global_attendance.php`, `global_attendance_records.php`)**: **100% Complete** (Optimized SQL indexing, modularized partials, classic 2-column glassmorphism layout restored 1:1, slide-out mobile offcanvas filter drawers, slice pagination) |
| **Academic & LMS** | 8 | 9,226 lines | **100% Complete** | `homework.php` (1,495 ➔ 195 lines)<br>`homework_review.php` (1,223 ➔ 264 lines)<br>`online_classes.php` (944 ➔ 198 lines)<br>`quizzes.php` (704 ➔ 140 lines)<br>`create_quiz.php` (964 ➔ 160 lines)<br>`take_quiz.php` (1,376 ➔ 160 lines)<br>`quiz_results.php` (963 ➔ 170 lines)<br>`performance.php` (1,038 ➔ 92 lines) |
| **Administration & Staff** | 10 | 12,736 lines | **100% Complete** | `institution_profile.php` (1,943 ➔ 138 lines)<br>`staff_management.php` (1,700 ➔ 95 lines)<br>`save_staff.php` (792 ➔ 80 lines)<br>`staff_profile.php` (848 ➔ 85 lines)<br>`system_backups.php` (1,611 ➔ 134 lines)<br>`registration_builder.php` (1,652 ➔ 116 lines)<br>`id_card_builder.php` (1,570 ➔ 95 lines)<br>`qr_generator.php` (1,590 ➔ 85 lines)<br>`admit_card_builder.php` (1,330 ➔ 85 lines)<br>`dashboard_home.php` (1,491 ➔ 110 lines)<br>`announcements.php` (801 ➔ 82 lines) |
| **Library Management** | 3 | 2,187 lines | **100% Complete** | `library_books.php` (823 ➔ 88 lines)<br>`library_transactions.php` (837 ➔ 96 lines)<br>`library_analytics.php` (530 ➔ 48 lines) |
| **Communication & SMS** | 2 | 2,094 lines | **100% Complete** | `sms_debug.php` (1,388 ➔ 110 lines)<br>`sms_report.php` (706 ➔ 95 lines) |
| **Security & Auditing** | 2 | 925 lines | **100% Complete** | `audit_logs.php` (598 ➔ 78 lines)<br>`license_status.php` (327 ➔ 120 lines) |

---

## 2. Timetable & Schedule Management Subsystem (Priority 1) - **100% Complete**

This subsystem handles class schedules, teacher slot assignments, room availability, automatic conflict detection, subject allocations, class/section centralized renaming, and PDF/printable schedules.

```
┌─────────────────────────────────────────────────────────────────────────────────────────┐
│                           Timetable Subsystem Architecture                              │
├────────────────────────────────┬────────────────────────────────────────────────────────┤
│ Controllers                    │ timetables.php, subjects.php, manage_classes.php,       │
│                                │ print_timetable.php                                    │
│ Service Layer                  │ includes/TimetableService.php                          │
│ Extracted CSS                  │ timetables.css, subjects.css, classes.css,             │
│                                │ print_timetable.css                                    │
│ Extracted JS                   │ timetables.js, subjects.js, classes.js,                │
│                                │ print_timetable.js                                     │
│ View Partials                  │ views/timetables/, views/subjects/, views/classes/     │
└────────────────────────────────┴────────────────────────────────────────────────────────┘
```

### Deconstructed Modules:

#### 1. [`student_management/timetables.php`](file:///c:/xampp/htdocs/scholaraims/student_management/timetables.php)
* **Reduction:** **2,648 ➔ 208 lines** (92.1% reduction)
* **Architecture:** Delegated to `TimetableService.php`, `assets/css/timetables.css`, `assets/js/timetables.js`, `views/timetables/`.

#### 2. [`student_management/subjects.php`](file:///c:/xampp/htdocs/scholaraims/student_management/subjects.php)
* **Reduction:** **984 ➔ 134 lines** (86.4% reduction)
* **Architecture:**
  - **Service:** `TimetableService::getSubjectDropdownData()`, `getSubjectsList()`, `addSubject()`, `deleteSubject()`, `forceDeleteSubject()`
  - **Stylesheet:** `student_management/assets/css/subjects.css`
  - **Client JS:** `student_management/assets/js/subjects.js` (Smart delete confirm, actionable dependency toast, async submission)
  - **View Partials:** `views/subjects/form.php`, `views/subjects/list.php`

#### 3. [`student_management/manage_classes.php`](file:///c:/xampp/htdocs/scholaraims/student_management/manage_classes.php)
* **Reduction:** **694 ➔ 110 lines** (84.1% reduction)
* **Architecture:**
  - **Service:** `TimetableService::getClassManagementOverview()`, `renameClass()`, `renameSection()` (Atomic multi-table transaction across 9+ tables)
  - **Stylesheet:** `student_management/assets/css/classes.css`
  - **Client JS:** `student_management/assets/js/classes.js` (Rename modals, async submissions, toast feedback)
  - **View Partials:** `views/classes/overview.php`, `views/classes/class_list.php`, `views/classes/section_list.php`, `views/classes/modals.php`

#### 4. [`student_management/print_timetable.php`](file:///c:/xampp/htdocs/scholaraims/student_management/print_timetable.php)
* **Reduction:** **1,078 ➔ 74 lines** (93.1% reduction)
* **Architecture:**
  - **Service:** `TimetableService::getPrintTimetableData()` (Session name, base64 logo embedding, schedule matrix aggregation, teacher/class filtering)
  - **Stylesheet:** `student_management/assets/css/print_timetable.css` (Screen-only toolbar + A4 landscape print CSS rules)
  - **Client JS:** `student_management/assets/js/print_timetable.js`
  - **View Partials:** `views/timetables/print_toolbar.php`, `views/timetables/print_sheet.php`

#### 5. [`student_management/departments.php`](file:///c:/xampp/htdocs/scholaraims/student_management/departments.php)
* **Reduction:** **962 ➔ 88 lines** (90.9% reduction)
* **Architecture:**
  - **Service:** `DepartmentService::getDepartmentsData()`, `addDepartment()`, `editDepartment()`, `deleteDepartment()`, `addTechnology()`, `editTechnology()`, `deleteTechnology()`
  - **Stylesheet:** `student_management/assets/css/departments.css`
  - **Client JS:** `student_management/assets/js/departments.js` (Delegated event handling, AJAX modals, dependency checks)
  - **View Partials:** `views/departments/header.php`, `views/departments/analytics_kpi.php`, `views/departments/department_cards.php`, `views/departments/modals.php`

---

## 3. Attendance & Physical Scanner Subsystem (Priority 2)

Handles RFID card scanning, barcode check-in, daily multi-period attendance, monthly percentage matrices, holiday calendars, and SMS absence alerts.

| File | Size / Lines | Key Responsibilities | Planned Target Service / Views |
| :--- | :---: | :--- | :--- |
| [`student_management/attendance.php`](file:///c:/xampp/htdocs/scholaraims/student_management/attendance.php) | **175 lines** *(was 2,893 lines)* | Subject/period attendance register, quick status toggles, batch marking. | **Completed:** `AttendanceService.php`<br>`views/attendance/` |
| [`student_management/global_attendance.php`](file:///c:/xampp/htdocs/scholaraims/student_management/global_attendance.php) | **260 lines** *(was 2,730 lines)* | RFID/Barcode kiosk scanner, real-time audio beeps, gate check-in/out. | **Completed:** `AttendanceService.php`<br>`views/attendance/kiosk/` |
| [`student_management/attendance_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/attendance_ajax.php) | **1,253 lines** (53.8 KB) | Raw AJAX endpoints for background scan logging and status updates. | Decouple into structured `api/v1/attendance_api.php`. |
| [`student_management/attendance_records.php`](file:///c:/xampp/htdocs/scholaraims/student_management/attendance_records.php) | **88 lines** *(was 1,071 lines)* | Historical attendance analytics, student breakdowns, CSV exports. | **Completed:** `AttendanceService.php`<br>`views/attendance/records/` |
| [`student_management/global_attendance_records.php`](file:///c:/xampp/htdocs/scholaraims/student_management/global_attendance_records.php) | **75 lines** *(was 857 lines)* | Daily physical RFID / barcode gate entry & exit records. | **Completed:** `AttendanceService.php`<br>`views/attendance/global_records/` |

---

## 4. Academic, LMS & Assessment Subsystem (Priority 3)

Handles online assignments, submissions, document reviews, interactive quizzes, automated grading, and marks registers.

| File | Size / Lines | Key Responsibilities | Planned Target Service / Views |
| :--- | :---: | :--- | :--- |
| [`student_management/homework.php`](file:///c:/xampp/htdocs/scholaraims/student_management/homework.php) | **195 lines** *(was 1,495 lines)* | Teacher homework creation, multi-attachment upload, deadline tracking. | **Completed:** `HomeworkService.php`<br>`views/homework/` |
| [`student_management/take_quiz.php`](file:///c:/xampp/htdocs/scholaraims/student_management/take_quiz.php) | **160 lines** *(was 1,376 lines)* | Student quiz taking engine, countdown timer, anti-cheat detection. | **Completed:** `QuizService.php`<br>`views/quizzes/exam_room.php` |
| [`student_management/create_quiz.php`](file:///c:/xampp/htdocs/scholaraims/student_management/create_quiz.php) | **160 lines** *(was 964 lines)* | Question builder, MCQs, true/false, negative marking, question banks. | **Completed:** `QuizService.php`<br>`views/quizzes/question_builder.php` |
| [`student_management/quiz_results.php`](file:///c:/xampp/htdocs/scholaraims/student_management/quiz_results.php) | **170 lines** *(was 963 lines)* | Quiz analytics, student leaderboard, score breakdown, answer reviews. | **Completed:** `QuizService.php`<br>`views/quizzes/results_dashboard.php` |
| [`student_management/quizzes.php`](file:///c:/xampp/htdocs/scholaraims/student_management/quizzes.php) | **140 lines** *(was 704 lines)* | Quiz management portal, filtering, paginated list. | **Completed:** `QuizService.php`<br>`views/quizzes/list_table.php` |
| [`student_management/homework_review.php`](file:///c:/xampp/htdocs/scholaraims/student_management/homework_review.php) | **264 lines** *(was 1,223 lines)* | Grading submissions, PDF annotations, feedback remarks, marks entry. | **Completed:** `HomeworkService.php`<br>`views/homework/` |
| [`student_management/online_classes.php`](file:///c:/xampp/htdocs/scholaraims/student_management/online_classes.php) | **198 lines** *(was 944 lines)* | Zoom/Google Meet links, class live schedule, teacher room broadcasting. | **Completed:** `OnlineClassService.php`<br>`views/online_classes/` |
| [`student_management/performance.php`](file:///c:/xampp/htdocs/scholaraims/student_management/performance.php) | **92 lines** *(was 1,038 lines)* | Academic performance analytics, strength radar charts, grade distribution trends, weighted index KPI cards, PDF/CSV secure exports. | **Completed:** `PerformanceService.php`<br>`views/performance/`<br>`assets/css/performance.css`<br>`assets/js/performance.js` |

---

## 5. Invoicing & Finance Subsystem (Priority 4) - **100% Complete**

| File | Size / Lines | Key Responsibilities | Target Service / Views / Status |
| :--- | :---: | :--- | :--- |
| [`student_management/fee_invoices.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_invoices.php) | **116 lines** *(was 2,095 lines)* | Bulk challan generation, monthly billing cycles, partial payments, discounts, single-row responsive filters, quick-action + dropdown menu. | **Completed:** `FeeService::getInvoicesOverview()`<br>`views/fees/invoices_header.php`<br>`views/fees/invoices_toolbar.php`<br>`views/fees/invoices_table.php`<br>`views/fees/invoices_action_bar.php`<br>`views/fees/invoices_modals.php`<br>`assets/css/fee_invoices.css`<br>`assets/js/fee_invoices.js` |
| [`student_management/print_challan.php`](file:///c:/xampp/htdocs/scholaraims/student_management/print_challan.php) | **73 lines** *(was 582 lines)* | 4-copy bank voucher / fee slip print layout with auto late-fee calculation. | **Completed:** `FeeService::getPrintChallanData()`<br>`views/fees/print_challan_template.php`<br>`assets/css/print_challan.css`<br>`assets/js/print_challan.js` |
| [`student_management/fees.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php) | **393 lines** *(was 6,842 lines)* | Financial overview KPI dashboard, dynamic fee plans, expense tracker, staff payroll. | **Completed:** `FeeService.php`<br>`views/fees/*`<br>`assets/css/fees.css`<br>`assets/js/fees.js` |

---

## 6. Administration, Staff & Hardware Subsystem (Priority 5) - **100% Complete**

| File | Size / Lines | Key Responsibilities | Planned Target Service / Views |
| :--- | :---: | :--- | :--- |
| [`student_management/institution_profile.php`](file:///c:/xampp/htdocs/scholaraims/student_management/institution_profile.php) | **138 lines** *(was 1,943 lines)* | School metadata, visual branding, logo uploads, session overview, SMTP (.env), encrypted SMS/WhatsApp gateway settings. | **Completed:** `includes/InstitutionService.php`<br>`views/settings/institution_profile/*`<br>`assets/css/institution_profile.css`<br>`assets/js/institution_profile.js` |
| [`student_management/settings/staff_management.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/staff_management.php) | **95 lines** *(was 1,700 lines)* | Staff/Teacher onboarding, plan limits, designation roles, granular module permissions, password resets, MIME avatars. | **Completed:** `includes/StaffService.php`<br>`settings/save_staff.php` (792 ➔ 80 lines)<br>`views/settings/staff/*`<br>`assets/css/staff_management.css`<br>`assets/js/staff_management.js` |
| [`student_management/system_backups.php`](file:///c:/xampp/htdocs/scholaraims/student_management/system_backups.php) | **134 lines** *(was 1,611 lines)* | Database snapshot creation, ZIP archiving, restore engine, cron settings, Google Drive sync. | **Completed:** `BackupEngine.php`<br>`views/settings/backups/`<br>`assets/css/system_backups.css`<br>`assets/js/system_backups.js` |
| [`student_management/registration_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/registration_builder.php) | **116 lines** *(was 1,652 lines)* | Dynamic public admission form field customizer, drag-and-drop schema, step manager, academic session availability, payment rules. | **Completed:** `includes/RegistrationService.php`<br>`views/registration/`<br>`assets/css/registration_builder.css`<br>`assets/js/registration_builder.js` |
| [`student_management/id_card_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/id_card_builder.php) | **95 lines** *(was 1,570 lines)* | WYSIWYG canvas card designer, 1-click curated presets, signature file upload with MIME checks, live front/back rotation, batch printing roster. | **Completed:** `includes/IdCardService.php`<br>`views/id_cards/`<br>`assets/css/id_card_builder.css`<br>`assets/js/id_card_builder.js` |
| [`student_management/qr_generator.php`](file:///c:/xampp/htdocs/scholaraims/student_management/qr_generator.php) | **85 lines** *(was 1,590 lines)* | Batch QR & Barcode generator, A4 sheet presets (Avery 30, Badges 24, Density 36), CSV mapper, offline fallback canvas QR, instant print & ZIP export. | **Completed:** `includes/QrService.php`<br>`views/tools/qr_generator/`<br>`assets/css/qr_generator.css`<br>`assets/js/qr_generator.js` |
| [`student_management/admit_card_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/admit_card_builder.php) | **85 lines** *(was 1,330 lines)* | Examination & Admission Admit Card Studio, watermark, live photo/QR boxes, custom rules HTML, 1-click theme presets, dirty state tracking. | **Completed:** `includes/AdmitCardService.php`<br>`views/admit_cards/`<br>`assets/css/admit_card_builder.css`<br>`assets/js/admit_card_builder.js` |
| [`student_management/dashboard_home.php`](file:///c:/xampp/htdocs/scholaraims/student_management/dashboard_home.php) | **110 lines** *(was 1,491 lines)* | Central Executive ERP Dashboard, real-time KPI aggregations, 7-day RFID attendance trends, live student activity pulse feed, setup wizard. | **Completed:** `includes/DashboardService.php`<br>`views/dashboard/`<br>`assets/css/dashboard_home.css`<br>`assets/js/dashboard_home.js` |

---

## 7. Library Management Subsystem (Priority 6) - **100% Complete**

| File | Size / Lines | Key Responsibilities | Completed Architecture |
| :--- | :---: | :--- | :--- |
| [`student_management/library_books.php`](file:///c:/xampp/htdocs/scholaraims/student_management/library_books.php) | **88 lines** *(was 823 lines)* | Book catalog, ISBN, rack locator, stock quantity tracking, category filtering. | **Completed:** `LibraryService.php`<br>`views/library/books/`<br>`assets/css/library.css`<br>`assets/js/library_books.js` |
| [`student_management/library_transactions.php`](file:///c:/xampp/htdocs/scholaraims/student_management/library_transactions.php) | **96 lines** *(was 837 lines)* | Book checkout/return, automatic fine calculation, lost book replacement penalties, email receipts. | **Completed:** `LibraryService.php`<br>`views/library/transactions/`<br>`assets/css/library.css`<br>`assets/js/library_transactions.js` |
| [`student_management/library_analytics.php`](file:///c:/xampp/htdocs/scholaraims/student_management/library_analytics.php) | **48 lines** *(was 530 lines)* | Circulation metrics, most borrowed titles, overdue book alerts, category breakdown. | **Completed:** `LibraryService.php`<br>`views/library/analytics/`<br>`assets/css/library.css`<br>`assets/js/library_analytics.js` |

---

## 8. Security, Auditing & Staff 360° Profile Studio (Priority 7) - **100% Complete**

| File | Size / Lines | Key Responsibilities | Completed Architecture |
| :--- | :---: | :--- | :--- |
| [`student_management/audit_logs.php`](file:///c:/xampp/htdocs/scholaraims/student_management/audit_logs.php) | **78 lines** *(was 598 lines)* | Unified security logs, administrative trail tracking, staff events, login attempt inspector, live filter dock, dynamic CSV export. | **Completed:** `includes/AuditService.php`<br>`views/audit_logs/`<br>`assets/css/audit_logs.css`<br>`assets/js/audit_logs.js` |
| [`student_management/license_status.php`](file:///c:/xampp/htdocs/scholaraims/student_management/license_status.php) | **120 lines** *(was 327 lines)* | Real-time license telemetry, plan tier analyzer, cloud entitlement sync, renewal alerts, 2-column glassmorphism layout. | **Completed:** `views/settings/license/`<br>`assets/css/license_status.css`<br>`assets/js/license_status.js` |
| [`student_management/staff_profile.php`](file:///c:/xampp/htdocs/scholaraims/student_management/staff_profile.php) | **85 lines** *(was 848 lines)* | Dual-mode studio: Personal profile management (bio, credentials, avatar upload, password strength) and Staff HR Dossier (`?id=...`). | **Completed:** `includes/StaffProfileService.php`<br>`views/staff/profile/`<br>`views/staff/dossier/`<br>`assets/css/staff_profile.css`<br>`assets/js/staff_profile.js` |
| [`student_management/settings/staff_profile.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/staff_profile.php) | **75 lines** *(was 578 lines)* | Staff HR Dossier viewer, institutional logo fallback, dynamic 16-module permission matrix, qualifications, payroll summary, CSV export. | **Completed:** `includes/StaffProfileService.php`<br>`views/staff/dossier/`<br>`assets/css/staff_profile.css`<br>`assets/js/staff_profile.js` |

---

## 9. Standardization Rules for All Deconstructions

1. **Service Class Separation**:
   - Every domain receives a dedicated class in `includes/` (e.g. `TimetableService.php`, `AttendanceService.php`, `HomeworkService.php`).
   - Controllers must never write raw SQL queries directly; they query the service layer.
2. **ACID Transaction Hardening**:
   - All multi-row inserts/updates (e.g., bulk scheduling, marks entry, fee structures) must be wrapped in `mysqli` transactions with automatic rollback on exception.
3. **No Embedded CSS/JS**:
   - CSS extracted to `student_management/assets/css/<module>.css`.
   - JavaScript extracted to `student_management/assets/js/<module>.js`.
   - Preload module stylesheets in `index.php` `<head>` using `getAssetVersion()` to prevent FOUC.
4. **View Partial Structure**:
   - View templates stored under `student_management/views/<module>/` divided into focused components (`filters.php`, `table.php`, `modals.php`).
5. **Route & Role Protection**:
   - Every file maintains `checkRolePermission()`, strict CSRF token validation, and CSP nonce binding.
