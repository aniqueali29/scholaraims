# ScholarAIMS Architectural Modularization & Deconstruction Roadmap (`optimized.md`)

> **Master Plan:** Complete deconstruction of monolithic files into Service-Layer architecture, externalized CSS/JS assets, and clean view partials across all subsystems.

---

## 1. Executive Status Dashboard

| Domain | Files Targeted | Monolithic Lines | Current Status | Completed Modules |
| :--- | :---: | :---: | :---: | :--- |
| **Finance & Billing** | 3 | 9,484 lines | **100% Complete** | `fees.php` (6,842 ➔ 393 lines)<br>`print_challan.php` (582 ➔ 73 lines)<br>`fee_invoices.php` (2,095 ➔ 116 lines) |
| **Student Directory & Admissions** | 8 | 13,437 lines | **100% Complete** | `students.php` (5,246 ➔ 345 lines)<br>`student_admissions.php` (841 ➔ 164 lines)<br>`admin_view_student_modal.php` (562 ➔ 206 lines)<br>`id_card_print.php` (646 ➔ 198 lines)<br>`registration_builder.php` (1,652 ➔ 181 lines)<br>`id_card_builder.php` (1,570 ➔ 127 lines)<br>`admit_card_builder.php` (1,330 ➔ 117 lines)<br>`qr_generator.php` (1,590 ➔ 93 lines) |
| **Timetable & Scheduling** | 5 | 6,366 lines | **100% Complete** | `timetables.php` (2,648 ➔ 208 lines)<br>`subjects.php` (984 ➔ 134 lines)<br>`manage_classes.php` (694 ➔ 110 lines)<br>`print_timetable.php` (1,078 ➔ 74 lines)<br>`departments.php` (962 ➔ 88 lines) |
| **Attendance & Scanners** | 5 | 8,791 lines | **100% Complete** | `attendance.php` (2,893 ➔ 175 lines)<br>`global_attendance.php` (2,730 ➔ 260 lines)<br>`attendance_ajax.php` (1,184 ➔ 206 lines)<br>`attendance_records.php` (1,071 ➔ 88 lines)<br>`global_attendance_records.php` (857 ➔ 75 lines) |
| **Academic & LMS** | 10 | 10,010 lines | **100% Complete** | `homework.php` (1,495 ➔ 195 lines)<br>`homework_review.php` (1,223 ➔ 264 lines)<br>`online_classes.php` (944 ➔ 198 lines)<br>`quizzes.php` (704 ➔ 140 lines)<br>`create_quiz.php` (964 ➔ 160 lines)<br>`take_quiz.php` (1,376 ➔ 160 lines)<br>`quiz_results.php` (963 ➔ 170 lines)<br>`performance.php` (1,038 ➔ 92 lines)<br>`performance_ajax.php` (409 ➔ 63 lines)<br>`performance_export.php` (375 ➔ 71 lines) |
| **Administration & Staff** | 12 | 13,678 lines | **100% Complete** | `institution_profile.php` (1,943 ➔ 138 lines)<br>`staff_management.php` (1,700 ➔ 95 lines)<br>`save_staff.php` (792 ➔ 80 lines)<br>`staff_profile.php` (848 ➔ 85 lines)<br>`system_backups.php` (1,611 ➔ 58 lines)<br>`registration_builder.php` (1,652 ➔ 116 lines)<br>`id_card_builder.php` (1,570 ➔ 95 lines)<br>`qr_generator.php` (1,590 ➔ 85 lines)<br>`admit_card_builder.php` (1,330 ➔ 85 lines)<br>`dashboard_home.php` (1,491 ➔ 110 lines)<br>`announcements.php` (801 ➔ 82 lines)<br>`module_management.php` (549 ➔ 43 lines)<br>`session_manager_ajax.php` (393 ➔ 87 lines) |
| **Library Management** | 4 | 2,525 lines | **100% Complete** | `library_books.php` (823 ➔ 88 lines)<br>`library_transactions.php` (837 ➔ 96 lines)<br>`library_analytics.php` (530 ➔ 48 lines)<br>`library_report_export.php` (338 ➔ 32 lines) |
| **Communication & SMS** | 2 | 2,094 lines | **100% Complete** | `sms_debug.php` (1,388 ➔ 110 lines)<br>`sms_report.php` (706 ➔ 95 lines) |
| **Security & Auditing** | 3 | 1,503 lines | **100% Complete** | `audit_logs.php` (598 ➔ 78 lines)<br>`license_status.php` (327 ➔ 120 lines)<br>`role_management.php` (578 ➔ 100 lines) |
| **Student Portal Subsystem** | 8 | 3,239 lines | **100% Complete** | `student_portal.php` (381 ➔ 150 lines)<br>`student_performance_view.php` (787 ➔ 152 lines)<br>`student_homework.php` (459 ➔ 95 lines)<br>`student_library.php` (361 ➔ 82 lines)<br>`student_overview.php` (342 ➔ 49 lines)<br>`student_attendance.php` (328 ➔ 48 lines)<br>`student_online_classes.php` (308 ➔ 76 lines)<br>`student_quizzes.php` (276 ➔ 87 lines) |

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
| [`student_management/attendance_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/attendance_ajax.php) | **206 lines** *(was 1,184 lines)* | Central AJAX backend for subject & QR attendance, multi-roll bulk marking, history & pulse stats (15 actions). | **Completed:** `AttendanceService.php` (100% delegation, 0 raw SQL, Step 27 Certified ✅) |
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
| [`student_management/homework_review.php`](file:///c:/xampp/htdocs/scholaraims/student_management/homework_review.php) | **118 lines** *(was 1,223 lines)* | Grading submissions, PDF annotations, feedback remarks, marks entry, rate-limited AJAX, and CSV export. | **Completed:** `HomeworkService.php`<br>`views/homework/submission_review.php`<br>`views/homework/review_modals.php`<br>`views/homework/session_restricted_card.php` (Step 37 Certified ✅) |

| [`student_management/online_classes.php`](file:///c:/xampp/htdocs/scholaraims/student_management/online_classes.php) | **198 lines** *(was 944 lines)* | Zoom/Google Meet links, class live schedule, teacher room broadcasting. | **Completed:** `OnlineClassService.php`<br>`views/online_classes/` |
| [`student_management/performance_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/performance_ajax.php) | **63 lines** *(was 409 lines)* | Central AJAX backend for academic performance history & cascading session filter options (2 actions). | **Completed:** `includes/PerformanceService.php` (100% delegation, 0 raw SQL, Step 29 Certified ✅) |
| [`student_management/performance_export.php`](file:///c:/xampp/htdocs/scholaraims/student_management/performance_export.php) | **71 lines** *(was 375 lines)* | Central export engine for academic performance summaries, individual transcripts (CSV), and printable gradebooks (PDF/HTML). | **Completed:** `includes/PerformanceService.php`<br>`views/performance/export_print_layout.php` (Step 32 Certified ✅) |




---

## 5. Invoicing & Finance Subsystem (Priority 4) - **100% Complete**

| File | Size / Lines | Key Responsibilities | Target Service / Views / Status |
| :--- | :---: | :--- | :--- |
| [`student_management/fee_invoices.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_invoices.php) | **116 lines** *(was 2,095 lines)* | Bulk challan generation, monthly billing cycles, partial payments, discounts, single-row responsive filters, quick-action + dropdown menu. | **Completed:** `FeeService::getInvoicesOverview()`<br>`views/fees/invoices_header.php`<br>`views/fees/invoices_toolbar.php`<br>`views/fees/invoices_table.php`<br>`views/fees/invoices_action_bar.php`<br>`views/fees/invoices_modals.php`<br>`assets/css/fee_invoices.css`<br>`assets/js/fee_invoices.js` |
| [`student_management/print_challan.php`](file:///c:/xampp/htdocs/scholaraims/student_management/print_challan.php) | **73 lines** *(was 582 lines)* | 4-copy bank voucher / fee slip print layout with auto late-fee calculation. | **Completed:** `FeeService::getPrintChallanData()`<br>`views/fees/print_challan_template.php`<br>`assets/css/print_challan.css`<br>`assets/js/print_challan.js` |
| [`student_management/print_bulk_challans.php`](file:///c:/xampp/htdocs/scholaraims/student_management/print_bulk_challans.php) | **45 lines** *(was 298 lines)* | Central 4-part bank payment voucher generator for batch printing student fee challans. | **Completed:** `FeeService::getBulkVoucherData()`<br>`views/fees/bulk_challans_print_layout.php` (Step 36 Certified ✅) |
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
| [`student_management/session_manager_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/session_manager_ajax.php) | **87 lines** *(was 393 lines)* | Central AJAX backend for academic session switching, creation, system activation, OTP email verification, and cascade deletion (6 actions). | **Completed:** `includes/SessionService.php` (100% delegation, 0 raw action SQL, Step 30 Certified ✅) |



---

## 7. Library Management Subsystem (Priority 6) - **100% Complete**

| File | Size / Lines | Key Responsibilities | Completed Architecture |
| :--- | :---: | :--- | :--- |
| [`student_management/library_books.php`](file:///c:/xampp/htdocs/scholaraims/student_management/library_books.php) | **88 lines** *(was 823 lines)* | Book catalog, ISBN, rack locator, stock quantity tracking, category filtering. | **Completed:** `LibraryService.php`<br>`views/library/books/`<br>`assets/css/library.css`<br>`assets/js/library_books.js` |
| [`student_management/library_transactions.php`](file:///c:/xampp/htdocs/scholaraims/student_management/library_transactions.php) | **96 lines** *(was 837 lines)* | Book checkout/return, automatic fine calculation, lost book replacement penalties, email receipts. | **Completed:** `LibraryService.php`<br>`views/library/transactions/`<br>`assets/css/library.css`<br>`assets/js/library_transactions.js` |
| [`student_management/library_analytics.php`](file:///c:/xampp/htdocs/scholaraims/student_management/library_analytics.php) | **48 lines** *(was 530 lines)* | Circulation metrics, most borrowed titles, overdue book alerts, category breakdown. | **Completed:** `LibraryService.php`<br>`views/library/analytics/`<br>`assets/css/library.css`<br>`assets/js/library_analytics.js` |
| [`student_management/library_report_export.php`](file:///c:/xampp/htdocs/scholaraims/student_management/library_report_export.php) | **32 lines** *(was 338 lines)* | Central analytical reporting engine for library inventory, active lending, overdue books, borrower resolution, and print/PDF output. | **Completed:** `includes/LibraryService.php`<br>`views/library/report_print_layout.php` (Step 34 Certified ✅) |


---

## 8. Security, Auditing & Staff 360° Profile Studio (Priority 7) - **100% Complete**

| File | Size / Lines | Key Responsibilities | Completed Architecture |
| :--- | :---: | :--- | :--- |
| [`student_management/audit_logs.php`](file:///c:/xampp/htdocs/scholaraims/student_management/audit_logs.php) | **78 lines** *(was 598 lines)* | Unified security logs, administrative trail tracking, staff events, login attempt inspector, live filter dock, dynamic CSV export. | **Completed:** `includes/AuditService.php`<br>`views/audit_logs/`<br>`assets/css/audit_logs.css`<br>`assets/js/audit_logs.js` |
| [`student_management/license_status.php`](file:///c:/xampp/htdocs/scholaraims/student_management/license_status.php) | **120 lines** *(was 327 lines)* | Real-time license telemetry, plan tier analyzer, cloud entitlement sync, renewal alerts, 2-column glassmorphism layout. | **Completed:** `views/settings/license/`<br>`assets/css/license_status.css`<br>`assets/js/license_status.js` |
| [`student_management/staff_profile.php`](file:///c:/xampp/htdocs/scholaraims/student_management/staff_profile.php) | **85 lines** *(was 848 lines)* | Dual-mode studio: Personal profile management (bio, credentials, avatar upload, password strength) and Staff HR Dossier (`?id=...`). | **Completed:** `includes/StaffProfileService.php`<br>`views/staff/profile/`<br>`views/staff/dossier/`<br>`assets/css/staff_profile.css`<br>`assets/js/staff_profile.js` |
| [`student_management/settings/role_management.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/role_management.php) | **100 lines** *(was 578 lines: 34 view + 66 AJAX)* | Role-based authority access control (RBAC), 8 system roles auto-seeding, 24-module permission matrix, custom role lifecycle. | **Completed:** `includes/RoleService.php`<br>`views/settings/roles/` (4 partials)<br>`assets/css/role_management.css`<br>`assets/js/role_management.js` (Step 31 Certified ✅) |
| [`student_management/api/global_search.php`](file:///c:/xampp/htdocs/scholaraims/student_management/api/global_search.php) | **48 lines** *(was 354 lines)* | Central real-time search API engine across 7 database domains, intent detection, and universal Command Palette. | **Completed:** `includes/GlobalSearchService.php` (Step 35 Certified ✅) |





---

## 9. Standardization Rules for All Deconstructions

1. **Service Class Separation**:
   - Every domain receives a dedicated class in `includes/` (e.g. `TimetableService.php`, `AttendanceService.php`, `HomeworkService.php`, `StudentPortalService.php`).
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

---

## 10. Student Portal Subsystem (Priority 8) - **100% Complete**

The Student Portal Subsystem provides a student SPA environment alongside the administrative 360° academic performance dossier. All 8 primary files have been refactored into domain-driven services, clean view partials, and slim controllers.

```
┌─────────────────────────────────────────────────────────────────────────────────────────┐
│                          Student Portal Subsystem Architecture                          │
├────────────────────────────────┬────────────────────────────────────────────────────────┤
│ Controllers                    │ student_portal.php, student_overview.php,              │
│                                │ student_homework.php, student_library.php,             │
│                                │ student_attendance.php, student_online_classes.php,    │
│                                │ student_quizzes.php, student_performance_view.php      │
│ Domain Services                │ includes/StudentPortalService.php                      │
│                                │ includes/HomeworkService.php                           │
│                                │ includes/LibraryService.php                            │
│                                │ includes/AttendanceService.php                         │
│                                │ includes/OnlineClassService.php                        │
│                                │ includes/PerformanceService.php                        │
│                                │ includes/QuizService.php                               │
│ View Partials                  │ views/student_portal/, views/student_overview/,        │
│                                │ views/student_homework/, views/student_library/,       │
│                                │ views/student_attendance/,                             │
│                                │ views/student_online_classes/, views/student_quizzes/,  │
│                                │ views/student_performance_view/                        │
└────────────────────────────────┴────────────────────────────────────────────────────────┘
```

| File | Size / Lines | Key Responsibilities | Completed Architecture |
| :--- | :---: | :--- | :--- |
| [`student_management/student_portal.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_portal.php) | **150 lines** *(was 381 lines)* | Student SPA shell, multi-tier avatar resolver, branding logos, theme toggle, dynamic permission-checked sidebar navigation. | **Completed:** `includes/StudentPortalService.php`<br>`views/student_portal/`<br>`assets/js/student_portal_shell.js` |
| [`student_management/student_overview.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_overview.php) | **49 lines** *(was 342 lines)* | Student dashboard home tab, personalized welcome, attendance %, fee balance, today's periods, live classes & pending assignments. | **Completed:** `includes/StudentPortalService.php`<br>`views/student_overview/`<br>`assets/css/student_overview.css` |
| [`student_management/student_homework.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_homework.php) | **95 lines** *(was 459 lines)* | Assignment submission engine, magic-byte MIME validation, storage quota check, atomic upsert, view & submit modals. | **Completed:** `includes/HomeworkService.php`<br>`views/student_homework/`<br>`assets/css/student_homework.css`<br>`assets/js/student_homework.js` |
| [`student_management/student_library.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_library.php) | **82 lines** *(was 361 lines)* | Digital book catalog discovery, live availability, waitlist reservation engine, borrowing ledger & fine tracking. | **Completed:** `includes/LibraryService.php`<br>`views/student_library/`<br>`assets/css/student_library.css`<br>`assets/js/student_library.js` |
| [`student_management/student_attendance.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_attendance.php) | **48 lines** *(was 328 lines)* | Dual-mode student attendance tracker (physical RFID/gate daily scans vs subject-wise period records), pagination, progress bar. | **Completed:** `includes/AttendanceService.php`<br>`views/student_attendance/`<br>`assets/css/student_attendance.css`<br>`assets/js/student_attendance.js` |
| [`student_management/student_online_classes.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_online_classes.php) | **76 lines** *(was 308 lines)* | Live virtual class roster, real-time status calculation (Live Now / Upcoming / Ended), 1-click meeting launcher, details modal. | **Completed:** `includes/OnlineClassService.php`<br>`views/student_online_classes/`<br>`assets/css/student_online_classes.css`<br>`assets/js/student_online_classes.js` |
| [`student_management/student_quizzes.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_quizzes.php) | **87 lines** *(was 276 lines)* | Assessment schedule, anti-cheat exam rules, attempt tracking, review launcher, passed/failed history ledger. | **Completed:** `includes/QuizService.php`<br>`views/student_quizzes/`<br>`assets/css/student_quizzes.css` |
| [`student_management/student_performance_view.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_performance_view.php) | **152 lines** *(was 787 lines)* | Comprehensive student 360° academic dossier, class rank calculation, subject mastery charts, timeline trend, dynamic form attachments ZIP export. | **Completed:** `includes/PerformanceService.php`<br>`views/student_performance_view/`<br>`assets/css/student_performance_view.css`<br>`assets/js/student_performance_view.js` |
| [`student_management/student_performance.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_performance.php) | **32 lines** *(was 250 lines)* | Student portal academic performance overview, exam averages, 3-component composite score engine, Chart.js dataset, and exam history. | **Completed:** `PerformanceService::getStudentPerformanceOverview()`<br>`views/performance/student_performance_layout.php` (Step 38 Certified ✅) |


---

## 11. Admissions, Student Directory & Identity Studio Subsystem (Priority 9) - **100% Complete**

The Admissions & Student Management Subsystem handles applicant conversion pipelines, complete student lifecycles, interactive 360° profile modals, public registration schema builders, live ID card studios, and high-precision print engines. All 8 primary files have been refactored into domain-driven services, clean view partials, and slim controllers.

```
┌─────────────────────────────────────────────────────────────────────────────────────────┐
│                      Admissions & Student Management Architecture                       │
├────────────────────────────────┬────────────────────────────────────────────────────────┤
│ Controllers                    │ student_admissions.php, students.php,                  │
│                                │ admin_view_student_modal.php,                          │
│                                │ registration_builder.php, id_card_builder.php,         │
│                                │ id_card_print.php, admit_card_builder.php,             │
│                                │ qr_generator.php                                       │
│ Domain Services                │ includes/AdmissionsService.php                         │
│                                │ includes/StudentService.php                            │
│                                │ includes/RegistrationService.php                       │
│                                │ includes/IdCardService.php                             │
│                                │ includes/AdmitCardService.php                          │
│                                │ includes/QrService.php                                 │
│                                │ includes/student_security_helpers.php                  │
│ Extracted Stylesheets          │ assets/css/id_card_print.css                           │
│                                │ assets/css/registration_builder.css                    │
│                                │ assets/css/id_card_builder.css                         │
│                                │ assets/css/admit_card_builder.css                      │
│                                │ assets/css/qr_generator.css                            │
│ Extracted JS Controllers       │ assets/js/student_admissions.js                        │
│                                │ assets/js/students.js                                  │
│                                │ assets/js/registration_builder.js                      │
│                                │ assets/js/id_card_builder.js                           │
│ View Partials (42 total)       │ views/admissions/ (6 partials)                         │
│                                │ views/students/ (3 partials + 9 modals + 6 360-tabs)   │
│                                │ views/students/id_card/ (4 partials)                   │
│                                │ views/registration/ (4 partials)                       │
│                                │ views/id_cards/ (4 partials)                           │
│                                │ views/admit_cards/ (3 partials)                        │
│                                │ views/tools/qr_generator/ (3 partials)                 │
└────────────────────────────────┴────────────────────────────────────────────────────────┘
```

| File | Size / Lines | Key Responsibilities | Completed Architecture |
| :--- | :---: | :--- | :--- |
| [`student_management/student_admissions.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_admissions.php) | **164 lines** *(was 841 lines)* | Online applicant pipeline, document verification, multi-filter query engine, 1-click enroll modal, rejection workflows. | **Completed:** `includes/AdmissionsService.php`<br>`views/admissions/`<br>`assets/js/student_admissions.js` |
| [`student_management/students.php`](file:///c:/xampp/htdocs/scholaraims/student_management/students.php) | **345 lines** *(was 5,246 lines)* | Active student directory, advanced filter toolbar, table/card toggle views, intl-tel-input, bulk export/status actions. | **Completed:** `includes/StudentService.php`<br>`views/students/`<br>`assets/js/students.js` |
| [`student_management/admin_view_student_modal.php`](file:///c:/xampp/htdocs/scholaraims/student_management/admin_view_student_modal.php) | **57 lines** *(was 207 lines)* | Administrative 360° modal dossier (Overview, Attendance, Performance, Homework, Fees) with 0 raw SQL queries. | **Completed:** `StudentService::getStudent360Profile()`<br>`views/students/profile_modal/modal_layout.php` (Step 43 Certified ✅) |

| [`student_management/views/students/modals.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/students/modals.php) | **32 lines** *(was 504 lines)* | Lightweight orchestrator for 9 decoupled student directory dialogs (CSV import, promotion, marks matrix, edit, suspend). | **Completed:** `views/students/modals/` (9 modular partials) |
| [`student_management/id_card_print.php`](file:///c:/xampp/htdocs/scholaraims/student_management/id_card_print.php) | **198 lines** *(was 646 lines)* | High-precision CR-80 PVC ID card batch print engine with A4 portrait scaling and dynamic fee voucher status. | **Completed:** `views/students/id_card/`<br>`assets/css/id_card_print.css` |
| [`student_management/registration_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/registration_builder.php) | **181 lines** *(was 1,652 lines)* | Drag-and-drop public admission form schema builder, custom step designer, session availability rules. | **Completed:** `includes/RegistrationService.php`<br>`views/registration/`<br>`assets/js/registration_builder.js` |
| [`student_management/id_card_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/id_card_builder.php) | **127 lines** *(was 1,570 lines)* | Live 3D ID card studio, presets, palette sync, signature upload, QR & watermark embedding. | **Completed:** `includes/IdCardService.php`<br>`views/id_cards/`<br>`assets/js/id_card_builder.js` |
| [`student_management/admit_card_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/admit_card_builder.php) | **117 lines** *(was 1,330 lines)* | Examination & Admission Admit Card studio, live stage preview, custom instructions, theme presets. | **Completed:** `includes/AdmitCardService.php`<br>`views/admit_cards/`<br>`assets/js/admit_card_builder.js` |
| [`student_management/qr_generator.php`](file:///c:/xampp/htdocs/scholaraims/student_management/qr_generator.php) | **93 lines** *(was 1,590 lines)* | Bulk QR & Barcode generator, A4 sheet presets, CSV mapper, offline canvas QR engine, instant print & ZIP export. | **Completed:** `includes/QrService.php`<br>`views/tools/qr_generator/`<br>`assets/js/qr_generator.js` |
| [`student_management/fee_reports.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php) | **145 lines** *(was 502 lines)* | Financial reporting, date range presets, collection statistics, payment method breakdown, multi-format export. | **Completed:** `FeeService::getPaymentReport()`<br>`views/fee_reports/`<br>`assets/js/fee_reports.js`<br>`assets/css/fee_reports.css` |
| [`student_management/fees.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php) | **428 lines** *(was 474 lines)* | Primary finance orchestration controller, 33 AJAX actions (structures, plans, invoices, payments, late fees, payroll, settings). | **Completed:** `includes/FeeService.php` (100% delegation, 0 raw SQL)<br>`views/fees/` (6 partials + 14 modals)<br>`assets/js/fees.js` |
| [`student_management/staff_library.php`](file:///c:/xampp/htdocs/scholaraims/student_management/staff_library.php) | **58 lines** *(was 404 lines)* | Staff library portal, inventory discovery, rack locations, personal borrowing history, fine tracking. | **Completed:** `LibraryService::getStaffLibraryOverview()`<br>`views/staff_library/` (4 partials)<br>`assets/js/staff_library.js`<br>`assets/css/staff_library.css` |
| [`student_management/settings/module_management.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/module_management.php) | **43 lines** *(was 549 lines)* | Administrative module activation matrix, sub-module dependency trees, Pro SMS addon installer/uninstaller. | **Completed:** `includes/ModuleService.php`<br>`views/settings/modules/` (3 partials)<br>`assets/js/module_management.js`<br>`assets/css/module_management.css` (Step 28 Certified ✅) |
| [`student_management/performance_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/performance_ajax.php) | **63 lines** *(was 409 lines)* | Central AJAX backend for academic performance history & cascading session filter options (2 actions). | **Completed:** `includes/PerformanceService.php` (100% delegation, 0 raw SQL, Step 29 Certified ✅) |
| [`student_management/session_manager_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/session_manager_ajax.php) | **87 lines** *(was 393 lines)* | Central AJAX backend for academic session switching, creation, system activation, OTP email verification, and cascade deletion (6 actions). | **Completed:** `includes/SessionService.php` (100% delegation, 0 raw action SQL, Step 30 Certified ✅) |
| [`student_management/settings/role_management.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/role_management.php) | **100 lines** *(was 578 lines: 34 view + 66 AJAX)* | Role-based authority access control (RBAC), 8 system roles auto-seeding, 24-module permission matrix, custom role lifecycle. | **Completed:** `includes/RoleService.php`<br>`views/settings/roles/` (4 partials)<br>`assets/css/role_management.css`<br>`assets/js/role_management.js` (Step 31 Certified ✅) |
| [`student_management/performance_export.php`](file:///c:/xampp/htdocs/scholaraims/student_management/performance_export.php) | **71 lines** *(was 375 lines)* | Central export engine for academic performance summaries, individual transcripts (CSV), and printable gradebooks (PDF/HTML). | **Completed:** `includes/PerformanceService.php`<br>`views/performance/export_print_layout.php` (Step 32 Certified ✅) |
| [`student_management/system_backups.php`](file:///c:/xampp/htdocs/scholaraims/student_management/system_backups.php) | **58 lines** *(was 382 lines)* | Central disaster recovery controller, snapshot orchestrator, Google Drive cloud integration, and restore OTP verification engine. | **Completed:** `includes/BackupService.php`<br>`views/settings/backups/` (5 partials)<br>`assets/css/system_backups.css`<br>`assets/js/system_backups.js` (Step 33 Certified ✅) |
| [`student_management/library_report_export.php`](file:///c:/xampp/htdocs/scholaraims/student_management/library_report_export.php) | **32 lines** *(was 338 lines)* | Central analytical reporting engine for library inventory, active lending, overdue books, borrower resolution, and print/PDF output. | **Completed:** `includes/LibraryService.php`<br>`views/library/report_print_layout.php` (Step 34 Certified ✅) |
| [`student_management/api/global_search.php`](file:///c:/xampp/htdocs/scholaraims/student_management/api/global_search.php) | **48 lines** *(was 354 lines)* | Central real-time search API engine across 7 database domains, intent detection, and universal Command Palette. | **Completed:** `includes/GlobalSearchService.php` (Step 35 Certified ✅) |
| [`student_management/print_bulk_challans.php`](file:///c:/xampp/htdocs/scholaraims/student_management/print_bulk_challans.php) | **45 lines** *(was 298 lines)* | Central 4-part bank payment voucher generator for batch printing student fee challans. | **Completed:** `FeeService::getBulkVoucherData()`<br>`views/fees/bulk_challans_print_layout.php` (Step 36 Certified ✅) |
| [`student_management/homework_review.php`](file:///c:/xampp/htdocs/scholaraims/student_management/homework_review.php) | **118 lines** *(was 277 lines)* | Central submission review, grading, rate-limited AJAX, and marks entry controller. | **Completed:** `HomeworkService.php`<br>`views/homework/session_restricted_card.php` (Step 37 Certified ✅) |
| [`student_management/student_performance.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_performance.php) | **32 lines** *(was 250 lines)* | Student portal academic performance overview, exam averages, 3-component composite score engine, Chart.js dataset, and exam history. | **Completed:** `PerformanceService::getStudentPerformanceOverview()`<br>`views/performance/student_performance_layout.php` (Step 38 Certified ✅) |
| [`student_management/attendance_export.php`](file:///c:/xampp/htdocs/scholaraims/student_management/attendance_export.php) | **63 lines** *(was 246 lines)* | Central multi-format CSV and printable PDF/HTML export engine for historical student attendance records. | **Completed:** `AttendanceService::getAttendanceExportData()`<br>`views/attendance/export_print_layout.php` (Step 39 Certified ✅) |
| [`student_management/timetables.php`](file:///c:/xampp/htdocs/scholaraims/student_management/timetables.php) | **110 lines** *(was 208 lines)* | Institutional timetable management orchestrator, view mode router (`class`, `teacher`, `availability`), and 7 AJAX scheduling dispatchers. | **Completed:** `TimetableService::getTimetableDashboardData()`<br>`views/timetables/timetable_layout.php` (Step 42 Certified ✅) |
| [`student_management/admin_view_student_modal.php`](file:///c:/xampp/htdocs/scholaraims/student_management/admin_view_student_modal.php) | **57 lines** *(was 207 lines)* | Administrative 360° student dossier modal (Overview, Attendance, Performance, Homework, Fees) with 0 raw SQL queries. | **Completed:** `StudentService::getStudent360Profile()`<br>`views/students/profile_modal/modal_layout.php` (Step 43 Certified ✅) |
| [`student_management/settings/install_addon.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/install_addon.php) | **36 lines** *(was 206 lines)* | Addon package installer, ZIP bomb/traversal inspection, HMAC signature verification, and DB activation. | **Completed:** `ModuleService::installAddon()` (Step 44 Certified ✅) |
| [`student_management/attendance.php`](file:///c:/xampp/htdocs/scholaraims/student_management/attendance.php) | **185 lines** | Primary attendance management view shell, period grid, and daily batch register orchestrator. | **Planned Target:** `AttendanceService.php`<br>`views/attendance/attendance_layout.php` (Step 45 Candidate 🎯) |







































