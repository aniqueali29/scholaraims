<?php

function subject_modal_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__);
$layout = file_get_contents($root . '/student_management/views/subjects/subjects_layout.php');
$form = file_get_contents($root . '/student_management/views/subjects/form.php');
$list = file_get_contents($root . '/student_management/views/subjects/list.php');
$script = file_get_contents($root . '/student_management/assets/js/subjects.js');
$styles = file_get_contents($root . '/student_management/assets/css/subjects.css');

subject_modal_assert(str_contains($layout, 'data-bs-target="#addSubjectModal"'), 'Subjects page does not expose the add-subject modal trigger.');
subject_modal_assert(str_contains($layout, 'floating-add-btn'), 'Subjects page does not use the timetable-style floating add button.');
subject_modal_assert(str_contains($form, 'id="addSubjectModal"'), 'Add Subject is not rendered as a modal.');
subject_modal_assert(str_contains($form, 'modal-dialog-centered'), 'Add Subject modal is not vertically centered.');
subject_modal_assert(str_contains($form, 'modal-dialog-scrollable'), 'Add Subject modal is not viewport-scrollable.');
subject_modal_assert(str_contains($form, 'class="modal-content js-add-subject-form"'), 'Add Subject form is not contained by the modal.');
subject_modal_assert(str_contains($form, 'name="catalog_id"'), 'Academic Subject modal does not select from the global catalog.');
subject_modal_assert(str_contains($form, 'id="addCatalogSubjectModal"'), 'Catalog Subject modal is missing.');
subject_modal_assert(str_contains($form, 'class="modal-content js-add-catalog-subject-form"'), 'Catalog Subject form is missing its delegated submit hook.');
subject_modal_assert(str_contains($list, '<div class="col-12">'), 'Subject list does not use the full content width.');
subject_modal_assert(str_contains($script, "'addCatalogSubjectModal' : 'addSubjectModal'"), 'Successful subject creation does not close the modal safely.');
subject_modal_assert(str_contains($styles, '.subject-add-dialog'), 'Add Subject modal viewport sizing is missing.');
subject_modal_assert(str_contains($layout, 'id="editSubjectSection"'), 'Edit Subject modal does not expose the mapping section.');
subject_modal_assert(str_contains($layout, 'id="editCatalogSubjectSelect"'), 'Edit Subject modal does not use the catalog subject dropdown.');
subject_modal_assert(str_contains($layout, 'id="editSubjectClass"'), 'Edit Subject modal does not expose the academic class selector.');
subject_modal_assert(str_contains($layout, 'id="editSubjectTechnology"'), 'Edit Subject modal does not expose the technology selector.');
subject_modal_assert(substr_count($form . $layout, 'modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg subject-add-dialog') >= 2, 'Add and Edit Academic Subject modals do not share the same dialog layout.');
subject_modal_assert(str_contains($list, "'data-section'"), 'Edit Subject action does not carry the current section.');
subject_modal_assert(str_contains($script, "getElementById('editSubjectSection').value"), 'Edit Subject modal does not preselect the current section.');
subject_modal_assert(str_contains($script, "getElementById('editCatalogSubjectSelect').value"), 'Edit Subject modal does not preselect the catalog subject.');

echo "Subject modal UI checks passed.\n";
