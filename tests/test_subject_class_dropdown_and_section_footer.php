<?php

function subject_class_ui_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__);
$service = file_get_contents($root . '/includes/TimetableService.php');
$modals = file_get_contents($root . '/student_management/views/classes/modals.php');

subject_class_ui_assert(
    str_contains($service, '$configured_class_names !== []')
        && str_contains($service, ': array_unique(array_merge($classes, $s_classes))'),
    'Subject class dropdown does not prefer configured classes with a legacy fallback.'
);

$cancel = strpos($modals, 'id="sectionManagementCancel"');
$back = strpos($modals, 'id="sectionManagementBack"');
$next = strpos($modals, 'id="sectionManagementNext"');
subject_class_ui_assert($cancel !== false && $back !== false && $next !== false, 'Section wizard footer controls are missing.');
subject_class_ui_assert($cancel < $back && $back < $next, 'Section wizard footer order must be Cancel, Back, Next.');

echo "Subject class dropdown and section footer checks passed.\n";
