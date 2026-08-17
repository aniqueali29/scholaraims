# Admissions & Student Management Subsystem — Step 17 Deep Architectural Audit

## 1. Executive Summary
This architectural audit examines the **Admissions, Student Directory, Public Registration Builder, and Student ID Card Studio** subsystems within ScholarAIMS ERP. 

The audit reveals that earlier architectural modernization passes have successfully deconstructed the four primary controllers ([`student_admissions.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_admissions.php), [`students.php`](file:///c:/xampp/htdocs/scholaraims/student_management/students.php), [`registration_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/registration_builder.php), and [`id_card_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/id_card_builder.php)) into thin controllers delegating business operations to dedicated domain services ([`AdmissionsService.php`](file:///c:/xampp/htdocs/scholaraims/includes/AdmissionsService.php), [`StudentService.php`](file:///c:/xampp/htdocs/scholaraims/includes/StudentService.php), [`RegistrationService.php`](file:///c:/xampp/htdocs/scholaraims/includes/RegistrationService.php), [`IdCardService.php`](file:///c:/xampp/htdocs/scholaraims/includes/IdCardService.php)) and including modular presentation layers.

However, several high-impact auxiliary endpoints and oversized modal aggregate files remain monolithic:
1. **[`admin_view_student_modal.php`](file:///c:/xampp/htdocs/scholaraims/student_management/admin_view_student_modal.php) (563 lines, 26.0 KB):** A monolithic AJAX modal endpoint executing 6+ ad-hoc database queries and rendering inline HTML tabs for 360-degree student profiles.
2. **[`views/students/modals.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/students/modals.php) (31.0 KB, 780 lines):** A single oversized partial combining 8 distinct modal dialogs (Add Student, Edit Student, Bulk Status, Bulk Delete, Reset Credentials, CSV Import, Bulk Promotion, Bulk Performance, and Account Suspension).
3. **[`id_card_print.php`](file:///c:/xampp/htdocs/scholaraims/student_management/id_card_print.php) (647 lines, 26.8 KB):** A monolithic standalone printable document engine.

---

## 2. Target Files & Scope Inventory

### Primary Scope Files
| File Path | Type | Lines | File Size | Description |
| :--- | :--- | :---: | :---: | :--- |
| [`student_management/student_admissions.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_admissions.php) | Controller | 164 | 6.0 KB | Online applicant submission review, status transitions, and enrollment controller. |
| [`student_management/students.php`](file:///c:/xampp/htdocs/scholaraims/student_management/students.php) | Controller | 345 | 14.7 KB | Student directory controller, bulk actions, filters, and credentials export. |
| [`student_management/registration_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/registration_builder.php) | Controller | 181 | 6.9 KB | Dynamic multi-step registration form builder and portal payment config. |
| [`student_management/id_card_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/id_card_builder.php) | Controller | 127 | 5.0 KB | Live student ID card studio and batch printing manager. |

### Secondary / Associated Auxiliary Endpoints
| File Path | Type | Lines | File Size | Description |
| :--- | :--- | :---: | :---: | :--- |
| [`student_management/admin_view_student_modal.php`](file:///c:/xampp/htdocs/scholaraims/student_management/admin_view_student_modal.php) | Mixed AJAX Endpoint | 563 | 26.0 KB | 360-degree comprehensive student modal (Overview, Attendance, Exams, Homework, Fees). |
| [`student_management/id_card_print.php`](file:///c:/xampp/htdocs/scholaraims/student_management/id_card_print.php) | Exporter / Print Template | 647 | 26.8 KB | Standalone A4/CR80 batch print layout engine with high-precision CSS. |
| [`student_management/admit_card_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/admit_card_builder.php) | Controller | 117 | 4.4 KB | Examination admit card designer controller. |
| [`student_management/qr_generator.php`](file:///c:/xampp/htdocs/scholaraims/student_management/qr_generator.php) | Controller | 93 | 3.5 KB | Bulk QR / Barcode badge sticker generator. |

### Core Domain Services & Shared Security Helpers
| File Path | Type | Lines | File Size | Responsibilities |
| :--- | :--- | :---: | :---: | :--- |
| [`includes/AdmissionsService.php`](file:///c:/xampp/htdocs/scholaraims/includes/AdmissionsService.php) | Domain Service | 574 | 26.9 KB | Applicant query filtering, document inspection, fuzzy department matching, enrollment transaction, CSV export. |
| [`includes/StudentService.php`](file:///c:/xampp/htdocs/scholaraims/includes/StudentService.php) | Domain Service | 1,148 | 54.2 KB | Student CRUD, unique username generation, credentials reset, bulk status, CSV import, promotion engine. |
| [`includes/RegistrationService.php`](file:///c:/xampp/htdocs/scholaraims/includes/RegistrationService.php) | Domain Service | 566 | 23.0 KB | Form step/field CRUD, Sortable drag-and-drop order updates, payment config, schema defaults. |
| [`includes/IdCardService.php`](file:///c:/xampp/htdocs/scholaraims/includes/IdCardService.php) | Domain Service | 148 | 6.8 KB | ID card studio configuration persistence, signature uploads, student filtering for batch printing. |
| [`includes/student_security_helpers.php`](file:///c:/xampp/htdocs/scholaraims/includes/student_security_helpers.php) | Security Helper | 344 | 15.2 KB | Upload mime-type validation, phone normalization, email verification, session student ID resolvers. |

### Frontend JavaScript Controllers
| File Path | Lines | File Size | Primary Responsibilities |
| :--- | :---: | :---: | :--- |
| [`student_management/assets/js/student_admissions.js`](file:///c:/xampp/htdocs/scholaraims/student_management/assets/js/student_admissions.js) | 598 | 27.8 KB | Applicant details modal, status transitions, rejection flow with reason dropdown, attachment ZIP download. |
| [`student_management/assets/js/students.js`](file:///c:/xampp/htdocs/scholaraims/student_management/assets/js/students.js) | 1,241 | 58.0 KB | Student directory table, multi-select, phone masking (`intl-tel-input`), modal bindings, live photo preview. |
| [`student_management/assets/js/registration_builder.js`](file:///c:/xampp/htdocs/scholaraims/student_management/assets/js/registration_builder.js) | 595 | 26.2 KB | Step/field CRUD modals, SortableJS drag-and-drop persistence, payment toggle triggers, session collapse. |
| [`student_management/assets/js/id_card_builder.js`](file:///c:/xampp/htdocs/scholaraims/student_management/assets/js/id_card_builder.js) | 522 | 21.4 KB | Real-time DOM preview canvas, 3D card flip rotation, color palette presets, batch print form dispatch. |

---

## 3. Architecture Classification

```mermaid
graph TD
    subgraph "Controllers (Already Modularized)"
        C1[student_admissions.php]
        C2[students.php]
        C3[registration_builder.php]
        C4[id_card_builder.php]
    end

    subgraph "Domain Services"
        S1[AdmissionsService.php]
        S2[StudentService.php]
        S3[RegistrationService.php]
        S4[IdCardService.php]
    end

    subgraph "Presentation Partials"
        V1[views/admissions/]
        V2[views/students/]
        V3[views/registration/]
        V4[views/id_cards/]
    end

    subgraph "Monolithic Auxiliaries (Extraction Candidates)"
        M1[admin_view_student_modal.php<br/>563 lines - Mixed Controller + View]
        M2[views/students/modals.php<br/>780 lines - 8 Monolithic Modals]
        M3[id_card_print.php<br/>647 lines - Pure Exporter/Printer]
    end

    C1 --> S1 & V1
    C2 --> S2 & V2
    C3 --> S3 & V3
    C4 --> S4 & V4
    C2 -.-> M1
```

### Detailed File Classification

| File | Classification | Details & Rationale |
| :--- | :--- | :--- |
| `student_admissions.php` | **ALREADY MODULARIZED** | Thin controller (164 lines). Handles auth/RBAC, delegates actions to `AdmissionsService.php`, renders 6 view partials in `views/admissions/`. |
| `students.php` | **ALREADY MODULARIZED** | Thin controller (345 lines). Handles auth/RBAC/timezone, delegates CRUD and bulk actions to `StudentService.php`, renders 3 partials in `views/students/`. |
| `registration_builder.php` | **ALREADY MODULARIZED** | Thin controller (181 lines). Handles auth/RBAC, delegates form builder actions to `RegistrationService.php`, renders 4 partials in `views/registration/`. |
| `id_card_builder.php` | **ALREADY MODULARIZED** | Thin controller (127 lines). Handles auth/RBAC, delegates studio operations to `IdCardService.php`, renders 4 partials in `views/id_cards/`. |
| `admin_view_student_modal.php` | **MIXED CONTROLLER + VIEW** | Monolithic AJAX endpoint (563 lines). Mixes 6 ad-hoc SQL queries with direct HTML rendering, tabs, and inline CSS/JS. **Prime candidate for Step 18 extraction.** |
| `views/students/modals.php` | **MIXED PRESENTATION AGGREGATE** | Oversized view partial (780 lines, 31.0 KB) combining 8 distinct modals into one file. Candidate for sub-partial splitting. |
| `id_card_print.php` | **PURE EXPORTER / PRINTER** | Standalone print engine (647 lines). Renders raw printable badge sheets with embedded fonts, barcodes, and print-media CSS. |
| `admit_card_builder.php` | **ALREADY MODULARIZED** | Thin controller (117 lines). Delegates to `AdmitCardService.php` and renders `views/admit_cards/`. |
| `qr_generator.php` | **ALREADY MODULARIZED** | Thin controller (93 lines). Delegates to `QrService.php` and renders `views/tools/qr_generator/`. |

---

## 4. Controller Responsibility Map

### 1. `student_admissions.php`
* **Auth & Gatekeeping (Lines 1–34):** Enforces user session, blocks student role, verifies AJAX status.
* **Tenant & RBAC (Lines 35–43):** Invokes `requireInstitutionApproval()`, extracts `$inst_id` and `$active_session_id`, enforces `checkPermission('registration_records')`.
* **CSRF Validation (Lines 45–50):** Validates CSRF token on POST requests via `hash_equals()`.
* **Action Routing (Lines 54–98):** Routes `update_status`, `delete`, `view_details`, `prepare_enrollment`, `complete_enrollment`, `export_csv` to `AdmissionsService`.
* **Query Overview (Lines 100–119):** Calls `$admissionsService->getOverview()` with pagination.
* **Layout Composition (Lines 120–163):** Includes `views/admissions/` partials and registers `assets/js/student_admissions.js`.

### 2. `students.php`
* **Auth & Gatekeeping (Lines 1–30):** Enforces session login, redirects students to `student_portal.php`.
* **RBAC & Tenant Check (Lines 32–67):** Enforces `checkPermission('students')`, handles suspended institution states, extracts `$institution_id`.
* **User Role Context (Lines 76–96):** Evaluates restricted roles (`teacher`, `staff`, `hod`, `coordinator`) and queries `$user_tech_ids` from `user_technologies`.
* **CSRF Initialization (Lines 98–100):** Ensures `$_SESSION['csrf_token']` is populated.
* **AJAX Fetch Router (Lines 105–126):** Handles `action_fetch: 'promotion_history'` and `action_fetch: 'students_by_class'`.
* **Form Action Handlers (Lines 128–230):** Dispatches `add_student`, `update_student`, `delete_student`, `bulk_status_update`, `bulk_delete`, `bulk_reset_export`, `import_csv`, `bulk_promote`, `save_bulk_performance`, `change_password`, `suspend_account` to `StudentService`.
* **Filter Extraction & Pagination (Lines 233–269):** Sanitizes query filters and requests `$studentService->getStudentsPaginated()` and `$studentService->getFilterOptions()`.
* **Layout Composition (Lines 271–345):** Includes `views/students/filters.php`, `student_table.php`, `modals.php`, injects CSP nonces, and registers `assets/js/students.js`.

### 3. `registration_builder.php`
* **Auth & Gatekeeping (Lines 1–34):** Enforces staff session, handles AJAX rejection format.
* **Tenant & RBAC (Lines 35–42):** Enforces `requireInstitutionApproval()` and `checkPermission('registration_form')`.
* **CSRF Validation (Lines 43–48):** Validates CSRF token on POST requests.
* **Action Dispatcher (Lines 50–127):** Dispatches `add_step`, `rename_step`, `delete_step`, `reorder_steps`, `add_field`, `update_field`, `delete_field`, `reorder_fields`, `toggle_session`, `toggle_global_registration`, `save_payment_settings`, `reset_to_default` to `RegistrationService`.
* **Data Aggregation (Lines 129–137):** Fetches schema definition via `RegistrationService::getRegistrationBuilderData()`.
* **Layout Composition (Lines 138–181):** Includes `views/registration/header.php`, `step_list.php`, `portal_controls.php`, `modals.php`, and registers `assets/js/registration_builder.js`.

### 4. `id_card_builder.php`
* **Auth & Gatekeeping (Lines 1–34):** Enforces staff session, handles JSON/HTML access denial.
* **Module Check & RBAC (Lines 35–46):** Verifies `isModuleEnabled('id_cards')` and `checkPermission('id_card_builder')`.
* **Action Dispatcher (Lines 47–74):** Dispatches `save_config` and `load_students` to `IdCardService`.
* **Data Retrieval (Lines 76–86):** Calls `IdCardService::getIdCardBuilderData()`.
* **Layout Composition (Lines 87–127):** Includes `views/id_cards/header.php`, `designer_tabs.php`, `preview_stage.php`, `batch_print_panel.php`, and registers `assets/js/id_card_builder.js`.

### 5. `admin_view_student_modal.php` (Auxiliary Endpoint)
* **Auth & Permission (Lines 1–27):** Verifies `$_SESSION['user_id']`, `checkPermission('students')`, and `requireInstitutionApproval()`.
* **Direct Database Queries (Lines 38–210):**
  - Fetches student row from `students` table (`WHERE id = ? AND institution_id = ?`).
  - Aggregates attendance statistics (`SUM(CASE status ...)`).
  - Fetches 30 recent attendance entries.
  - Aggregates exam metrics and averages from `performance` table.
  - Aggregates subject-wise marks from `performance` joined with `subjects`.
  - Fetches 10 recent homework assignments from `homework` joined with `subjects`.
  - Queries student fee invoices from `fee_invoices`.
  - Resolves linked user account from `users` table.
* **HTML Presentation (Lines 212–563):** Renders modal header, avatar, KPI summary chips, and 5 tab panes (`Overview`, `Attendance`, `Exams & Performance`, `Homework`, `Fees & Invoices`).

---

## 5. View Responsibility Map

### Existing View Structure in Workspace

```
student_management/views/
├── admissions/
│   ├── header.php             (Header title, action buttons, export CSV trigger)
│   ├── stats_cards.php        (KPI cards: Total Applications, Pending, Approved, Avg Score)
│   ├── filter_bar.php         (Search input, Status dropdown, Academic session dropdown)
│   ├── table.php              (Applicant roster table, pagination controls, action buttons)
│   ├── details_modal.php      (Applicant detailed form response viewer & rejection reason picker)
│   └── enroll_modal.php       (Student conversion / enrollment modal with section & fee plan)
├── students/
│   ├── filters.php            (Class, Section, Technology, Status, Search roll toolbar & quick action buttons)
│   ├── student_table.php      (Student grid cards, table view toggle, bulk checkbox selections, pagination)
│   └── modals.php             (8-in-1 aggregate: Add, Edit, Bulk Status, Bulk Delete, Reset, CSV Import, Promote, Suspend)
├── registration/
│   ├── header.php             (Builder title, status badge, reset to default button)
│   ├── step_list.php          (Accordion step architecture, field sortable list, add field buttons)
│   ├── portal_controls.php    (Public registration URL, session availability toggles, fee payment setup)
│   └── modals.php             (Add Step, Edit Step, Add Field, Edit Field modal dialogs)
└── id_cards/
    ├── header.php             (Studio header, save configuration button, sample card toggle)
    ├── designer_tabs.php      (Color presets, typography controls, field visibility toggles, signature upload)
    ├── preview_stage.php      (Live front/back interactive 3D ID card canvas with flip trigger)
    └── batch_print_panel.php  (Department/Session student roster filter, select-all checkboxes, batch print trigger)
```

---

## 6. PHP Variable Dependency Inventory

| Consuming View / Partial | Variable Name | Type / Source | Purpose |
| :--- | :--- | :--- | :--- |
| `views/admissions/header.php` | `$total_records` | `int` (Overview) | Displays total matching applicant count. |
| `views/admissions/stats_cards.php` | `$total_overall`, `$pending_count`, `$approved_count`, `$avg_score` | `int`/`float` | Renders top KPI metrics. |
| `views/admissions/filter_bar.php` | `$search`, `$status_filter`, `$session_filter`, `$available_sessions` | `string`/`array` | Form field states and session options. |
| `views/admissions/table.php` | `$submissions`, `$page`, `$total_pages`, `$per_page`, `$offset` | `array`/`int` | Roster rendering and pagination calculations. |
| `views/students/filters.php` | `$classes`, `$sections`, `$all_technologies`, `$all_departments`, `$class_filter`, `$section_filter`, `$status_filter` | `array`/`string` | Filter dropdown options and active selections. |
| `views/students/student_table.php`| `$students`, `$students_total`, `$students_total_pages`, `$students_page`, `$students_limit` | `array`/`int` | Student cards / rows and pagination links. |
| `views/students/modals.php` | `$classes`, `$sections`, `$all_technologies`, `$all_departments`, `$all_fee_plans`, `$sessions`, `$subjects` | `array` | Dropdowns inside Add, Edit, Promote, and Performance modals. |
| `views/registration/step_list.php`| `$steps`, `$currencySymbol` | `array`/`string` | Form steps, fields, validation types, and fee symbol. |
| `views/registration/portal_controls.php`| `$instData`, `$isRegActive`, `$enablePayment`, `$sessions` | `array`/`bool` | Registration switches, bank details, session toggles. |
| `views/id_cards/designer_tabs.php`| `$config`, `$main_logo`, `$small_logo` | `array`/`string` | ID card dimensions, hex color pickers, logo paths. |
| `views/id_cards/preview_stage.php`| `$config`, `$institution` | `array` | Default preview data (school name, phone, sample student). |
| `views/id_cards/batch_print_panel.php`| `$departments`, `$technologies`, `$sessions`, `$fee_structs` | `array` | Batch student filter dropdowns. |

---

## 7. DOM Contract Inventory

### 1. Admissions Management (`student_admissions.php`)
* **Containers & Forms:** `.admissions-container[data-csrf-token]`, `#filterForm`, `#modalDataContent`, `#rejectActionBlock`
* **Modal IDs:** `#detailsModal`, `#enrollModal`
* **Critical IDs:** `#modalRefId`, `#currentSubId`, `#rejectionReason`, `#btnRejectInit`, `#btnConvert`, `#enroll_student_id`, `#enroll_name`, `#enroll_email`, `#enroll_phone`, `#enroll_class`, `#enroll_section`, `#enroll_fee_plan`, `#enroll_roll_no`
* **Export & Action Selectors:** `onclick="exportCSV()"`, `onclick="refreshAdmissions()"`, `.btn-action-view`, `.btn-action-download`, `.btn-action-delete`

### 2. Students Directory (`students.php`)
* **Containers & Forms:** `#filterForm`, `#addStudentForm`, `#editStudentForm`, `#bulkStatusForm`, `#bulkDeleteForm`, `#bulkPromoteForm`, `#bulkResetExportForm`, `#importCsvForm`, `#bulkPerformanceForm`, `#changePasswordForm`, `#suspendAccountForm`
* **Modal IDs:** `#addStudentModal`, `#editStudentModal`, `#viewStudentModal`, `#bulkStatusModal`, `#bulkPromoteModal`, `#bulkResetExportModal`, `#importCsvModal`, `#bulkPerformanceModal`, `#changePasswordModal`, `#suspendAccountModal`
* **Critical Selection Selectors:** `#selectAllStudents`, `.student-select-chk`, `#selectedCount`, `.bulk-action-btn`
* **View Student Modal Body:** `#viewStudentModalBody` (Target for `admin_view_student_modal.php` AJAX injection)

### 3. Registration Builder (`registration_builder.php`)
* **Containers:** `.builder-container[data-csrf-token]`, `.builder-layout-grid`, `.sortable-steps`, `.sortable-fields[data-step-id]`
* **Modal IDs:** `#addStepModal`, `#editStepModal`, `#addFieldModal`, `#editFieldModal`, `#paymentSettingsModal`
* **Critical Classes & Badges:** `.step-item`, `.step-chevron`, `.step-fields-content`, `.step-field-badge`, `.btn-add-field`, `.btn-edit-field`, `.btn-delete-field`, `.btn-toggle-session`

### 4. ID Card Designer (`id_card_builder.php`)
* **Containers:** `.id-builder-wrap[data-csrf-token]`, `.id-grid`, `#pvCardContainer`, `#idCardPreviewTheme`, `#batchStudentList`
* **Form & Tab IDs:** `#idCardConfigForm`, `#tabGeneral`, `#tabColors`, `#tabFields`, `#tabBack`, `#tabSignature`
* **Interactive Canvas Elements:** `#pvFront`, `#pvBack`, `#pvPhoto`, `#pvName`, `#pvRoll`, `#pvDept`, `#pvBarcode`, `#pvQrCode`, `#chkAllStudents`, `.chk-student`, `#btnPrintSelected`

---

## 8. JavaScript Contract Inventory

### Global & Module Scoped Handlers

| Module Script | Function / Event Handler | Target Element / Selector | Expected Behavior |
| :--- | :--- | :--- | :--- |
| `student_admissions.js` | `window.exportCSV()` | `#filterForm` | Validates active filters, requests confirmation, submits POST `action: 'export_csv'`, triggers file download. |
| `student_admissions.js` | `window.viewSubmissionDetails(id, ref, status)` | `detailsModal`, `#modalDataContent` | Fetches JSON details via AJAX `action: 'view_details'`, builds sanitized DOM fields, opens modal. |
| `student_admissions.js` | `window.updateSubStatus(status, reason)` | `#detailsModal`, `#rejectionReason` | Dispatches `action: 'update_status'`, invokes `showToast()`, updates table row state. |
| `student_admissions.js` | `window.downloadAttachments(id, ref, btn)` | API `export_attachments.php` | Posts CSRF-authenticated payload, downloads ZIP archive blob. |
| `students.js` | `window.editStudent(btn)` | `btn.dataset.*`, `#editStudentForm` | Populates edit inputs from HTML5 `data-*` attributes, initializes `intl-tel-input`, shows modal. |
| `students.js` | `window.viewStudent(studentId)` | `#viewStudentModalBody` | Executes AJAX GET `admin_view_student_modal.php?student_id=...`, injects HTML response into modal. |
| `students.js` | `window.filterTechByDept(deptId, formId)` | `select[name="technology_id"]` | Dynamically filters technology options based on department matching `data-dept` attribute. |
| `students.js` | `window.bulkAction(actionType)` | `.student-select-chk:checked` | Collects selected student IDs, populates hidden inputs in respective bulk modals, triggers dialog. |
| `registration_builder.js` | `window.toggleBuilderStep(stepId)` | `#step-fields-{id}` | Toggles accordion expansion state and synchronizes open step IDs in `sessionStorage`. |
| `registration_builder.js` | `Sortable.create(...)` | `.sortable-steps`, `.sortable-fields` | Enables drag-and-drop ordering and dispatches `action: 'reorder_steps'` / `action: 'reorder_fields'`. |
| `id_card_builder.js` | `window.flipCard()` | `#pvCardContainer` | Toggles `.is-flipped` CSS class for 3D card perspective rotation. |
| `id_card_builder.js` | `window.applyPreviewTheme(values)` | `#idCardPreviewTheme` | Injects dynamic CSS rules into `<style nonce="...">` tag on input changes. |
| `id_card_builder.js` | `window.loadStudentsForPrint()` | `#batchStudentList` | Dispatches `action: 'load_students'` to fetch student list matching department/technology/session filters. |

---

## 9. AJAX / API Contract Inventory

| # | Endpoint URL | Action Name | Method | Required Parameters | Permission | Service Method / Handler | JSON Response Schema |
| :-: | :--- | :--- | :---: | :--- | :---: | :--- | :--- |
| **1** | `student_admissions.php` | `update_status` | POST | `id`, `status`, `reason` (opt) | `registration_records` | `AdmissionsService::updateStatus` | `{"success": true, "message": "..."}` |
| **2** | `student_admissions.php` | `delete` | POST | `id` | `registration_records` | `AdmissionsService::deleteSubmission` | `{"success": true, "message": "..."}` |
| **3** | `student_admissions.php` | `view_details` | POST | `id` | `registration_records` | `AdmissionsService::getSubmissionDetails` | `{"success": true, "data": [...]}` |
| **4** | `student_admissions.php` | `prepare_enrollment` | POST | `id` | `registration_records` | `AdmissionsService::prepareEnrollment` | `{"success": true, "data": {...}}` |
| **5** | `student_admissions.php` | `complete_enrollment` | POST | `submission_id`, `class_name`, `section`, `fee_plan_id` | `registration_records` | `AdmissionsService::completeEnrollment` | `{"success": true, "student_id": 123}` |
| **6** | `student_admissions.php` | `export_csv` | POST | Filter parameters | `registration_records` | `AdmissionsService::exportCsv` | Raw CSV Stream (`text/csv`) |
| **7** | `api/export_attachments.php` | N/A | POST | `id`, `csrf_token` | `registration_records` | Direct ZIP Archive Stream | Raw ZIP Stream (`application/zip`) |
| **8** | `students.php` | `promotion_history` | POST | `action_fetch: 'promotion_history'` | `students` | `StudentService::getPromotionHistory` | `[{"id": 1, "class": "..."}]` |
| **9** | `students.php` | `students_by_class` | POST | `action_fetch: 'students_by_class'`, `class` | `students` | `StudentService::getStudentsByClass` | `[{"id": 1, "name": "...", "roll": "..."}]` |
| **10** | `admin_view_student_modal.php`| N/A | GET | `student_id` | `students` | Direct SQL + Modal View | HTML Modal Fragment |
| **11** | `registration_builder.php` | `add_step` | POST | `title`, `description` | `registration_form` | `RegistrationService::addStep` | `{"success": true, "step_id": 12}` |
| **12** | `registration_builder.php` | `reorder_steps` | POST | `order` (array of IDs) | `registration_form` | `RegistrationService::reorderSteps` | `{"success": true}` |
| **13** | `registration_builder.php` | `add_field` | POST | `step_id`, `field_type`, `field_name`, `label`, `is_required` | `registration_form` | `RegistrationService::addField` | `{"success": true, "field_id": 45}` |
| **14** | `registration_builder.php` | `reorder_fields` | POST | `order` (array of IDs) | `registration_form` | `RegistrationService::reorderFields` | `{"success": true}` |
| **15** | `registration_builder.php` | `toggle_session` | POST | `session_id`, `status` | `registration_form` | `RegistrationService::toggleSessionRegistration` | `{"success": true}` |
| **16** | `registration_builder.php` | `toggle_global_registration` | POST | `status` | `registration_form` | `RegistrationService::toggleGlobalRegistration` | `{"success": true}` |
| **17** | `registration_builder.php` | `save_payment_settings` | POST | `registration_fee`, `bank_details`, `enable_registration_payment` | `registration_form` | `RegistrationService::savePaymentSettings` | `{"success": true}` |
| **18** | `id_card_builder.php` | `save_config` | POST | Form fields + `signature_image` | `id_card_builder` | `IdCardService::saveConfig` | `{"success": true, "message": "..."}` |
| **19** | `id_card_builder.php` | `load_students` | POST | `dept_id`, `tech_id`, `sess_id`, `fee_filter` | `id_card_builder` | `IdCardService::loadStudents` | `{"success": true, "students": [...]}` |
| **20** | `id_card_print.php` | N/A | POST | `ids` (comma separated or 'sample'), `csrf_token` | `id_card_builder` | Standalone Print Engine | HTML Print Document |

---

## 10. Security, RBAC & Tenant Isolation Audit

| Security Domain | Check Item | Status | Verification Detail |
| :--- | :--- | :---: | :--- |
| **Authentication** | Session active check | **PRESERVED** | `if (empty($_SESSION['user_id']))` checks across all 4 controllers and auxiliary endpoints. |
| **Role Restriction** | Student role rejection | **PRESERVED** | `$_SESSION['role'] === 'student'` redirects or denies access with HTTP 401/403. |
| **RBAC Permissions** | Dynamic permission keys | **PRESERVED** | Enforced via `checkPermission('registration_records')`, `checkPermission('students')`, `checkPermission('registration_form')`, and `checkPermission('id_card_builder')`. |
| **Tenant Isolation** | Institution approval & ID scoping | **PRESERVED** | All queries strictly bound with `institution_id = ?` and `requireInstitutionApproval($conn)`. |
| **Session Isolation** | Academic session scoping | **PRESERVED** | Queries joined on active session ID or verified against institution sessions. |
| **CSRF Validation** | Token synchronization & check | **PRESERVED** | Strict verification via `hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])`. |
| **CSP Compliance** | Nonce authorization | **PRESERVED** | All inline styles/scripts authorized via `nonce="<?= CSP_NONCE ?>"`. No nonces hardcoded. |
| **SQL Safety** | Prepared Statements | **PRESERVED** | 100% of parameterized data uses `mysqli_stmt` (`prepare`, `bind_param`, `execute`). |
| **Upload Security** | Image & file validation | **PRESERVED** | Uses `validateImageUploadSecure()` with magic byte inspection, filename sanitization, and size caps. |
| **Audit Logging** | Administrative action tracking | **PRESERVED** | Critical operations invoke `logAdminAction($conn, $inst_id, $userEmail, ...)` for forensic auditability. |

---

## 11. Proposed View Namespace Structure

```
student_management/views/
├── admissions/                         (Existing - Verified Clean)
│   ├── header.php
│   ├── stats_cards.php
│   ├── filter_bar.php
│   ├── table.php
│   ├── details_modal.php
│   └── enroll_modal.php
├── students/                           (Existing - Recommendation: Sub-partial decomposition)
│   ├── filters.php
│   ├── student_table.php
│   ├── student_view_modal.php          [PROPOSED STEP 18: Extracted from admin_view_student_modal.php]
│   └── modals/                         [PROPOSED: Splitting oversized modals.php (780 lines)]
│       ├── add_student_modal.php
│       ├── edit_student_modal.php
│       ├── bulk_status_modal.php
│       ├── bulk_promote_modal.php
│       ├── bulk_reset_modal.php
│       ├── import_csv_modal.php
│       ├── bulk_performance_modal.php
│       ├── change_password_modal.php
│       └── suspend_account_modal.php
├── registration/                       (Existing - Verified Clean)
│   ├── header.php
│   ├── step_list.php
│   ├── portal_controls.php
│   └── modals.php
└── id_cards/                           (Existing - Verified Clean)
    ├── header.php
    ├── designer_tabs.php
    ├── preview_stage.php
    └── batch_print_panel.php
```

---

## 12. Proposed Partials for Extraction Candidates

### Candidate 1: `student_management/admin_view_student_modal.php`
* **Current State:** Monolithic 563-line file combining data aggregation queries with tabbed HTML.
* **Proposed Architecture:**
  1. Move data queries into `StudentService::getStudent360Profile(int $studentId): array`.
  2. Create modular partials under `views/students/profile_modal/`:
     - `header_summary.php` (Avatar, Name, Roll, Dept, quick badges)
     - `tab_overview.php` (Basic demographics, contact, guardian info)
     - `tab_attendance.php` (Monthly attendance percentage, recent 30 days log)
     - `tab_performance.php` (Exam stats, subject-wise chart/averages, recent marks)
     - `tab_homework.php` (Recent assignments and submission statuses)
     - `tab_fees.php` (Recent fee vouchers, paid/pending invoice breakdown)

### Candidate 2: `student_management/views/students/modals.php`
* **Current State:** Monolithic 780-line partial containing 8 modal forms concatenated together.
* **Proposed Architecture:** Clean orchestrator file `views/students/modals.php` including focused partials from `views/students/modals/`.

---

## 13. Protected Dependencies

The following files are system-critical and must remain **UNTOUCHED** during future view modularization steps:

1. **Core Services:**
   - [`includes/StudentService.php`](file:///c:/xampp/htdocs/scholaraims/includes/StudentService.php)
   - [`includes/AdmissionsService.php`](file:///c:/xampp/htdocs/scholaraims/includes/AdmissionsService.php)
   - [`includes/RegistrationService.php`](file:///c:/xampp/htdocs/scholaraims/includes/RegistrationService.php)
   - [`includes/IdCardService.php`](file:///c:/xampp/htdocs/scholaraims/includes/IdCardService.php)
2. **Security & Helpers:**
   - [`includes/student_security_helpers.php`](file:///c:/xampp/htdocs/scholaraims/includes/student_security_helpers.php)
   - [`includes/security_headers.php`](file:///c:/xampp/htdocs/scholaraims/includes/security_headers.php)
   - [`includes/database_rate_limiter.php`](file:///c:/xampp/htdocs/scholaraims/includes/database_rate_limiter.php)
3. **Database Schema & APIs:**
   - Database tables: `students`, `users`, `reg_submissions`, `reg_submission_data`, `reg_form_steps`, `reg_form_fields`, `id_card_configs`, `attendance`, `performance`, `fee_invoices`.
   - APIs: `student_management/api/view_attachment.php`, `student_management/api/export_attachments.php`.
4. **Client-Side Scripts:**
   - `student_management/assets/js/students.js`
   - `student_management/assets/js/student_admissions.js`
   - `student_management/assets/js/registration_builder.js`
   - `student_management/assets/js/id_card_builder.js`

---

## 14. Risk Assessment Matrix

| Target Component | Lines | Architecture | View Coupling | Business Coupling | Security Sensitivity | Extraction Suitability | Risk Level | Recommended Order |
| :--- | :---: | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **`admin_view_student_modal.php`** | 563 | Mixed Controller + View | HIGH | MEDIUM | MEDIUM | HIGH | **LOW-MED** | **Step 18 (1st Target)** |
| **`views/students/modals.php`** | 780 | Mixed Presentation Aggregate | HIGH | LOW | LOW | HIGH | **LOW** | **Step 19 (2nd Target)** |
| **`id_card_print.php`** | 647 | Pure Exporter / Printer | HIGH | LOW | MEDIUM | MEDIUM | **LOW-MED** | **Step 20 (3rd Target)** |
| **`students.php`** | 345 | Already Modularized | LOW | HIGH | HIGH | COMPLETED | **LOW** | Completed Baseline |
| **`student_admissions.php`** | 164 | Already Modularized | LOW | HIGH | HIGH | COMPLETED | **LOW** | Completed Baseline |
| **`registration_builder.php`**| 181 | Already Modularized | LOW | HIGH | HIGH | COMPLETED | **LOW** | Completed Baseline |
| **`id_card_builder.php`** | 127 | Already Modularized | LOW | HIGH | HIGH | COMPLETED | **LOW** | Completed Baseline |

---

## 15. Recommended Step 18 Target

* **Recommended Target:** **[`student_management/admin_view_student_modal.php`](file:///c:/xampp/htdocs/scholaraims/student_management/admin_view_student_modal.php)**
* **Rationale:** 
  The four main controllers ([`students.php`](file:///c:/xampp/htdocs/scholaraims/student_management/students.php), [`student_admissions.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_admissions.php), [`registration_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/registration_builder.php), [`id_card_builder.php`](file:///c:/xampp/htdocs/scholaraims/student_management/id_card_builder.php)) have already been cleanly modularized into controllers + services + views.
  The highest-impact remaining monolithic script in the student domain is `admin_view_student_modal.php` (563 lines), which directly executes ad-hoc database queries and outputs a 400+ line HTML tabbed layout on every "View Profile" click in the student table. Deconstructing `admin_view_student_modal.php` into clean partials and delegating its 6 database queries to a dedicated method in `StudentService` will complete the pure MVC modernization of the student management subsystem.

---

## 16. Verification Results

All PHP controllers, services, and view partials within the Admissions and Student Management scope were subjected to syntax validation (`php -l`):

```
- student_management/student_admissions.php: PASSED (0 errors)
- student_management/students.php: PASSED (0 errors)
- student_management/registration_builder.php: PASSED (0 errors)
- student_management/id_card_builder.php: PASSED (0 errors)
- student_management/admin_view_student_modal.php: PASSED (0 errors)
- student_management/id_card_print.php: PASSED (0 errors)
- includes/AdmissionsService.php: PASSED (0 errors)
- includes/StudentService.php: PASSED (0 errors)
- includes/RegistrationService.php: PASSED (0 errors)
- includes/IdCardService.php: PASSED (0 errors)
- student_management/views/admissions/*.php (6 files): PASSED (0 errors)
- student_management/views/students/*.php (3 files): PASSED (0 errors)
- student_management/views/registration/*.php (4 files): PASSED (0 errors)
- student_management/views/id_cards/*.php (4 files): PASSED (0 errors)
```

**Total Files Verified:** **27 files / 27 PASSED (100% syntax compliance)**.

---

## 17. Production Files Modified

**NONE**

---

STEP 17 AUDIT COMPLETE — Awaiting approval for STEP 18.
