<?php

function timetable_common_section_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__);
$service = file_get_contents($root . '/includes/TimetableService.php');
$filters = file_get_contents($root . '/student_management/views/timetables/filters.php');
$modals = file_get_contents($root . '/student_management/views/timetables/modals.php');
$script = file_get_contents($root . '/student_management/assets/js/timetables.js');
$schema = file_get_contents($root . '/install/schema.sql');
$migration = file_get_contents($root . '/includes/migrations/list/m217_require_timetable_sections.php');

timetable_common_section_assert(
    !str_contains($filters, 'Common / All Sections'),
    'Timetable section filter still exposes the removed common section scope.'
);
timetable_common_section_assert(
    str_contains($service, "if (\$section === '')")
        && str_contains($service, "if (!empty(\$sections) && !in_array(\$selected_section, \$sections, true))"),
    'Timetable service does not require and default to a configured section.'
);
timetable_common_section_assert(
    !str_contains($script, "html += '<option value=\"\">All Sections</option>'"),
    'Timetable copy target still exposes the removed all-sections option.'
);
timetable_common_section_assert(
    !str_contains($modals, 'Common / All Sections')
        && str_contains($modals, 'id="sectionInp" class="form-select-clean js-check-conflicts" required')
        && str_contains($modals, 'id="toSectionInp" class="form-select-clean" required'),
    'Timetable slot forms do not require a configured section.'
);
timetable_common_section_assert(
    str_contains($modals, 'data-section=')
        && str_contains($script, "const sectionSelect = document.getElementById('sectionInp')")
        && str_contains($script, "e.target.matches('#sectionInp')")
        && str_contains($script, "const sectionMatches = optSection === '' || optSection === selectedSection"),
    'Timetable subject picker does not filter mappings by the selected section.'
);
timetable_common_section_assert(
    str_contains($schema, '`section` varchar(50) NOT NULL')
        && str_contains($schema, 'CONSTRAINT `chk_timetables_section` CHECK (TRIM(`section`) <> \'\')')
        && str_contains($migration, "UPDATE timetables SET section = 'A'")
        && str_contains($service, 'SELECT 1 FROM academic_class_sections WHERE institution_id = ? AND class_name = ? AND section = ? AND is_active = 1'),
    'Timetable schema or migration does not move Common slots to required Section A.'
);

echo "Timetable required-section checks passed.\n";
