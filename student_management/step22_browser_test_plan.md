# Step 22 — Admissions & Student Management Browser Verification Plan

## 1. Objective & Scope
Verify that the architectural extractions across Steps 17–21 behave with 100% functional, visual, and operational parity in the live browser runtime environment.

### Target Modules & Pages
1. **Admissions Manager** (`student_management/student_admissions.php`)
   - Overview KPI cards, filter toolbar (Search, Status, Session).
   - Admissions data table / empty-state rendering.
   - Applicant details modal view and document preview.
   - Enrollment modal and rejection workflow hooks.
2. **Students Directory** (`student_management/students.php`)
   - Data grid and card view rendering with responsive styling.
   - Search filter, department/tech filter, session filter.
   - Interactive modals: Edit Student, Change Password, Suspend/Activate Account, Import CSV, Bulk Promote, Bulk Performance Entry.
   - Bottom floating selection toolbar (`#bulkFloatingToolbar`).
3. **Student 360° Profile Modal** (`student_management/admin_view_student_modal.php`)
   - Header summary banner (Photo, Name, Roll No, Class, Status chip).
   - Tab 1: Overview (Demographics, Guardian Details, Contact info).
   - Tab 2: Attendance (KPI counters, monthly breakdown).
   - Tab 3: Performance (Exam matrix, GPA/grades).
   - Tab 4: Homework (Assignments ledger, submission status).
   - Tab 5: Fee Invoices (Voucher ledger, paid/due amounts).
   - Print Profile Report button.
4. **Registration Form Builder** (`student_management/registration_builder.php`)
   - Schema designer stage and step management.
   - Drag-and-drop sortable components.
   - Field editor modals and portal settings.
5. **ID Card Studio** (`student_management/id_card_builder.php`)
   - WYSIWYG live 3D card preview stage.
   - Preset palettes and background color pickers.
   - Signature upload and QR display toggles.
6. **ID Card Print Engine** (`student_management/id_card_print.php`)
   - CR-80 PVC dimensions (85.6mm × 54mm equivalent scaled output).
   - Side-by-side Front and Back card bundle rendering.
   - Print toolbar and `window.print()` trigger.
7. **Admit Card Builder** (`student_management/admit_card_builder.php`)
   - Live stage preview and examination rule blocks.
8. **Bulk QR Generator** (`student_management/qr_generator.php`)
   - Grid canvas and printable layout.

---

## 2. Browser Test Matrix & Execution Sequence

| Test # | Subsystem Module | URL / Endpoint | Target Actions / Assertions | Expected Behavior |
| :---: | :--- | :--- | :--- | :--- |
| **T01** | **Session Setup** | `dev_test_session.php` | Initialize `institution_admin` session | Active session with CSRF token |
| **T02** | **Admissions Manager** | `student_admissions.php` | Load page, inspect KPI cards, filter bar, table | 200 OK, zero console errors, clean UI |
| **T03** | **Students Directory** | `students.php` | Load directory, check data rows, test search roll | Data rendered, search filters work |
| **T04** | **Student 360° Profile**| `admin_view_student_modal.php?id=344` | Open modal, switch tabs (Overview, Attendance, Fees, etc.) | Tabs render cleanly, AJAX returns HTML partials |
| **T05** | **Directory Modals** | `students.php` | Trigger Edit Modal, Promote Modal, Floating Toolbar | All 9 modal partials hook cleanly |
| **T06** | **Registration Builder**| `registration_builder.php` | Load form builder, verify steps and preview stage | Interactive form designer displays |
| **T07** | **ID Card Studio** | `id_card_builder.php` | Load studio, rotate card, inspect palette toggles | 3D live card previews Front/Back |
| **T08** | **ID Card Print** | `id_card_print.php?sample=1` | Load sample print engine, inspect Front & Back cards | CR-80 scaled cards render side-by-side |
| **T09** | **Admit Card Studio** | `admit_card_builder.php` | Load builder, check exam rules and preview | Stage loads with print options |
| **T10** | **Bulk QR Generator** | `qr_generator.php` | Load generator, test QR preview canvas | QR matrix rendered cleanly |
