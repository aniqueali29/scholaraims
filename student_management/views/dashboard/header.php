<?php
/**
 * Role-Aware Dashboard - Welcome Header Banner Partial
 */
$sessionName = htmlspecialchars($institution['active_session'] ?? $session_name ?? $institution['session_name'] ?? $institution['active_session_name'] ?? '');
$instName    = htmlspecialchars($institution['institution_name'] ?? $institution['name'] ?? 'ScholarAIMS Digital Campus');
$dashView    = $capabilities['dashboard_view'] ?? 'super_admin';
$isRegOpen   = !empty($is_registration_open);

[$heading, $caption] = match ($dashView) {
    'faculty' => ['Faculty Workstation', 'Your classes, grading, quizzes and academic workload'],
    'finance' => ['Finance & Accounts', 'Collections, receivables, fee recovery and institution payroll'],
    'admissions' => ['Admissions & Registration', 'Seat reservations, fee readiness, admission completion and confirmation'],
    'library' => ['Library Operations', 'Circulation, inventory health, reservations and overdue follow-up'],
    default => [
        'Welcome back, ' . htmlspecialchars($_SESSION['name'] ?? 'Admin') . '!',
        $instName . ($sessionName ? ' · Session ' . $sessionName : ''),
    ],
};
$dashboardOptions = array_merge($capabilities['allowed_views'] ?? [], $capabilities['dashboard_links'] ?? []);
include __DIR__ . '/dashboard_banner.php';
if ($dashView === 'super_admin' && isset($overview)) {
    include __DIR__ . '/executive_overview.php';
}
