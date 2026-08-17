# Step 19 — Students Directory Modals Baseline Inventory

## 1. Overview & Baseline Metrics
* **Target File:** [`student_management/views/students/modals.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/students/modals.php)
* **Baseline Line Count:** **504 lines** (31,047 bytes)
* **Parent Controller:** [`student_management/students.php`](file:///c:/xampp/htdocs/scholaraims/student_management/students.php)
* **Client Script:** [`student_management/assets/js/students.js`](file:///c:/xampp/htdocs/scholaraims/student_management/assets/js/students.js)
* **Total Components in Aggregate:** 7 Modal Dialogs + 1 Floating Action Toolbar + 1 Generic Bulk Action Modal.

---

## 2. Modal & Component Inventory

| # | Component Name | DOM ID | Form ID | Purpose & Key Interactions |
| :-: | :--- | :--- | :--- | :--- |
| **1** | CSV Import Modal | `#importModal` | `#importStudentForm` | Drag-and-drop CSV upload, table preview, column validation, template download (`#downloadTemplateBtn`). |
| **2** | Student Promotion Modal | `#promoteModal` | `#promoteForm` | Bulk class/section promotion, alumni graduation, re-admissions, session selection (`name="target_session"`). |
| **3** | Promotion History Logs | `#promotionHistoryModal` | N/A | Paginated/scrollable audit logs of promotion & graduation events (`#promHistoryContent`). |
| **4** | Bulk Performance Marks Entry | `#bulkPerformanceModal` | `#bulkPerfForm` | Subject/class marks roster entry, exam date/type selector, quick bulk scoring. |
| **5** | Edit Student Profile | `#editStudentModal` | `#editStudentForm` | Complete student details editor, photo upload preview, department-technology filter linking. |
| **6** | Change Password | `#changePasswordModal` | (Inline POST) | Password reset dialog for individual student account (`#cp_student_id`). |
| **7** | Suspend / Activate Account | `#suspendAccountModal` | (Inline POST) | Account suspension toggle with disciplinary reason textarea (`#sa_reason`). |
| **8** | Floating Bulk Action Toolbar | `#bulkFloatingToolbar` | N/A | Floating bottom toolbar with dynamic student selection counters (`#floatDeleteText`, `#floatPromoteText`, `#floatPerfText`). |
| **9** | Bulk Action Confirmation | `#bulkConfirmModal` | N/A | Modal dialog for final confirmation of destructive bulk deletions or password exports (`#btnConfirmAction`). |

---

## 3. PHP Variable Dependency Inventory

| Partial File | Consumed PHP Variables | Variable Purpose |
| :--- | :--- | :--- |
| `import_csv_modal.php` | `$_SESSION['csrf_token']` | CSRF token for secure file upload submission |
| `bulk_promote_modal.php` | `$classes`, `$sections`, `$sessions`, `$institution`, `$_SESSION['csrf_token']` | Target class, section, and academic session options |
| `promotion_history_modal.php` | None (AJAX populated) | Dynamic audit log container |
| `bulk_performance_modal.php` | `$subjects`, `$classes`, `$_SESSION['csrf_token']` | Dropdown subject IDs and class names |
| `edit_student_modal.php` | `$all_departments`, `$all_technologies`, `$all_fee_plans`, `$is_restricted_role`, `$_SESSION['csrf_token']` | Department, technology, fee plan options, and role-based restrictions |
| `change_password_modal.php` | `$_SESSION['csrf_token']` | CSRF token for password update submission |
| `suspend_account_modal.php` | `$_SESSION['csrf_token']` | CSRF token for account status change |
| `bulk_floating_toolbar.php` | `$status_filter` | Conditional rendering for Re-Enroll vs Promote buttons |
| `bulk_confirm_modal.php` | None (DOM populated by JS) | Dynamic confirmation modal markup |

---

## 4. Critical DOM Identifiers & Selectors

### Forms & Action Payloads
* `#importStudentForm` ➔ `action: 'import_csv'` (multipart)
* `#promoteForm` ➔ `action: 'bulk_promote'`
* `#bulkPerfForm` ➔ `action: 'save_bulk_performance'`
* `#editStudentForm` ➔ `action: 'update_student'` (multipart)

### Key Input & Element IDs
* **CSV Import:** `#dropZone`, `#csvFileInput`, `#dropZoneContent`, `#fileInfo`, `#fileName`, `#fileStatus`, `#resetImportBtn`, `#csvPreviewContainer`, `#previewCount`, `#validationStatus`, `#previewTable`, `#btnImport`, `#downloadTemplateBtn`
* **Promote:** `#btnPromotionHistory`, `#promoteIdsContainer`, `#actionTypeContainer`, `#typePromote`, `#typeGraduate`, `#typeReadmit`, `#promoteFields`, `#promoteClassInput`, `#graduateAlert`
* **Performance:** `#perfFilterRow`, `#perfSubjectCol`, `#perfSubject`, `#perfClassCol`, `#perfClass`, `#perfExamType`, `#examTypeList`, `#perfDateCol`, `#perfDate`, `#hiddenSubjectId`, `#hiddenExamDate`, `#hiddenExamType`, `#perfStudentsContainer`, `#btnSubmitBulkPerf`
* **Edit Student:** `#edit_student_id`, `#edit_img_preview`, `#edit_image_input`, `#edit_roll_no`, `#edit_name`, `#edit_father_name`, `#edit_class_name`, `#edit_section`, `#edit_gender`, `#edit_dob`, `#edit_cnic`, `#edit_email`, `#edit_phone`, `#edit_parent_phone`, `#edit_department_id`, `#edit_technology_id`, `#edit_department_id_hidden`, `#edit_technology_id_hidden`, `#edit_fee_plan_id`, `#edit_address`, `#edit_created_at`, `#edit_updated_at`
* **Password:** `#cp_student_id`, `#cp_student_name`
* **Suspension:** `#sa_title`, `#sa_student_id`, `#sa_type`, `#sa_reason_div`, `#sa_reason`, `#sa_submit`
* **Toolbar:** `#bulkFloatingToolbar`, `#floatBtnStatus`, `#floatBtnResetExport`, `#floatBtnPerf`, `#floatPerfText`, `#floatBtnReenroll`, `#floatBtnPromote`, `#floatPromoteText`, `#floatBtnDelete`, `#floatDeleteText`, `#bulkDeleteBtn`
* **Confirm:** `#bulkModalHeader`, `#bulkModalTitle`, `#bulkModalBody`, `#btnConfirmAction`

---

## 5. Proposed Extraction Target Structure

```
student_management/views/students/
├── modals/
│   ├── import_csv_modal.php          (CSV dropzone, table previewer, column validator)
│   ├── bulk_promote_modal.php        (Batch promotion, alumni graduation, session selector)
│   ├── promotion_history_modal.php   (Audit log history dialog)
│   ├── bulk_performance_modal.php   (Subject examination marks matrix)
│   ├── edit_student_modal.php        (Complete student profile editor)
│   ├── change_password_modal.php     (Password update modal)
│   ├── suspend_account_modal.php     (Disciplinary account suspension modal)
│   ├── bulk_floating_toolbar.php     (Floating bottom batch action toolbar)
│   └── bulk_confirm_modal.php        (Confirmation dialog for batch actions)
└── modals.php                        (Clean 9-line orchestrator)
```
