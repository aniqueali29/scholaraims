<?php
declare(strict_types=1);

/** Entry points for the existing policy workflows. Each API still authorizes its own action. */
final class ExaminationNavigation
{
    /** Keep the overview separate from the ordered workflow steps. */
    public static function pages(): array
    {
        $steps = self::workflows();
        if (empty($_SESSION['impersonation']) && checkPermission('grading')) {
            $steps['assessments'] = [
                'label' => 'Internal Assessments', 'icon' => 'ti ti-adjustments-alt',
                'description' => 'Manage grading weights and manual exams for the selected session.',
                'module' => 'academic_policies.php?workspace=assessments',
            ];
        }
        if (!isset($steps['policies'])) return $steps;
        $steps['policies']['label'] = 'Scoring Policies';
        if (extension_loaded('bcmath') && PHP_INT_SIZE >= 8 && checkPermission('academic_policy_assign')
            && hasInstitutionWideExamScope() && checkPermission('exam_results')) {
            $tools = [
                'impact' => ['Impact Analysis', 'chart-line', 'Compare scoring rules against recorded results.'],
                'pilots' => ['Policy Pilots', 'flask', 'Review and run scheduled policy comparisons.'],
            ];
            if (checkPermission('academic_policy_edit') && checkPermission('exam_policy_convert')) {
                $tools['legacy'] = ['Legacy Policies', 'history', 'Review historical results and convert existing rules into drafts.'];
            }
            foreach ($tools as $key => [$label, $icon, $description]) {
                $steps[$key] = [
                    'label' => $label, 'description' => $description, 'icon' => 'ti ti-' . $icon,
                    'module' => 'academic_policies.php?workspace=' . $key, 'optional' => true,
                ];
            }
        }
        return ['overview' => [
            'label' => 'Academic Policies Dashboard',
            'description' => 'Review scoring policies and examination readiness.',
            'icon' => 'ti ti-dashboard',
            'module' => 'academic_policies.php?workspace=overview',
        ]] + $steps;
    }

    /** Shared by the sidebar and the signed-in policy dashboard. */
    public static function calendarRequirements(): array
    {
        $missing = [];
        if (!extension_loaded('bcmath') || PHP_INT_SIZE < 8) {
            $missing[] = 'Server requirement: 64-bit PHP with BCMath enabled';
        }
        if (!hasInstitutionWideExamScope()) $missing[] = RolePermissionCatalog::MODULES['exam_institution_wide'];
        foreach (['academic_policy_assign', 'exam_results'] as $permission) {
            if (!checkPermission($permission)) $missing[] = RolePermissionCatalog::MODULES[$permission];
        }
        if (!checkPermission('exam_cycle_manage') && !checkPermission('exam_roster_review')) {
            $missing[] = RolePermissionCatalog::MODULES['exam_cycle_manage'].' or '.RolePermissionCatalog::MODULES['exam_roster_review'];
        }
        return $missing;
    }

    public static function workflows(): array
    {
        if (!empty($_SESSION['impersonation'])) return [];
        $links = [];
        $add = static function (string $key, string $label, string $icon, string $description) use (&$links): void {
            $links[$key] = [
                'label' => $label, 'description' => $description, 'icon' => 'ti ti-' . $icon,
                'module' => 'academic_policies.php' . ($key === 'policies' ? '' : '?workspace=' . $key),
                'tone' => 'blue',
            ];
        };
        $view = checkPermission('academic_policy_view');
        $teach = checkPermission('exam_marks_enter');
        $cycles = $view && self::calendarRequirements() === [];
        if ($view) $add('policies', 'Academic Policies', 'adjustments', 'Manage scoring policies, assignments and approvals.');
        if ($cycles) {
            $add('calendar', 'Exam Calendar', 'calendar', 'Review exam times, rooms, invigilators and registration deadlines.');
            if (checkPermission('exam_eligibility')) {
                $add('eligibility', 'Exam Eligibility', 'clipboard-check', 'Review eligibility for frozen paper rosters.');
            }
        }
        if ($cycles && ($teach || checkPermission('exam_marks_verify'))) {
            $add('marks', 'Marks & Verification', 'pencil', 'Enter or review marks for frozen papers.');
        } elseif ($teach) {
            $add('teaching', 'My Exam Papers', 'pencil', 'Enter marks during assigned marking windows.');
        }
        if ($cycles && (checkPermission('exam_publish') || checkPermission('exam_audit_view'))) {
            $add('results', checkPermission('exam_audit_view') ? 'Results & Gazette' : 'Result Publication',
                'report', 'Review releases by exam cycle.');
        }
        if ($cycles) $add('analytics', 'Exam Analytics', 'chart-bar', 'Review roster readiness and published performance by program and paper.');
        return $links;
    }
}
