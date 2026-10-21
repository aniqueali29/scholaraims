<?php
/**
 * Student Directory Modals Orchestrator View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */

// 1. CSV Import Modal
if (!empty($can_access_admission_form)) {
    require __DIR__ . '/modals/import_csv_modal.php';
}

// 2. Advanced Student Promotion (Retired: Refactored into dedicated Promotion Management workspace)
// 3. Promotion History & Audit Logs (Retired: Refactored into dedicated Promotion Management workspace)

// 4. Bulk Examination Marks Entry Modal
if (!empty($can_manage_student_performance)) {
    require __DIR__ . '/modals/bulk_performance_modal.php';
}

// 5. Edit Student Profile Modal
if (!empty($can_open_student_profile)) {
    require __DIR__ . '/modals/edit_student_modal.php';
}

if (!empty($is_examination_context) && !empty($can_view_examination_students)) {
    require __DIR__ . '/modals/sbte_registration_modal.php';
}

// 6. Change Student Password Modal
if (!empty($can_manage_student_credentials)) {
    require __DIR__ . '/modals/change_password_modal.php';
}

// 7. Suspend / Activate Student Account Modal
if (!empty($can_change_student_status)) {
    require __DIR__ . '/modals/suspend_account_modal.php';
}

if (!empty($can_permanently_delete_students)) {
    require __DIR__ . '/modals/permanent_delete_modal.php';
}

// 8. Floating Bulk Selection Action Toolbar
require __DIR__ . '/modals/bulk_floating_toolbar.php';

// 9. Generic Bulk Action Confirmation Modal
require __DIR__ . '/modals/bulk_confirm_modal.php';

// 10. Newly Created Student Credentials Modal
require __DIR__ . '/modals/new_credentials_modal.php';

// 11. Student directory export configuration
require __DIR__ . '/modals/student_export_modal.php';

// 12. Admission Lifecycle & Multi-Admission Timeline Modal
require_once __DIR__ . '/../../../includes/LifecycleFeature.php';
if (!empty($can_manage_lifecycle) && isset($conn) && $conn instanceof mysqli && LifecycleFeature::isAvailable($conn)) {
    require __DIR__ . '/modals/admission_lifecycle_modal.php';
}
