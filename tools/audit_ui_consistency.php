<?php
require_once __DIR__ . '/cli_only.php';
/**
 * ScholarAIMS — UI & CSS Layout Architecture Consistency Auditor
 *
 * Automated test suite to permanently enforce:
 *  1. Canonical container padding on the application shell (.body-wrapper > .container-fluid)
 *  2. Elimination of duplicate .head-header / .page-title-icon definitions in module stylesheets
 *  3. Elimination of nested .container / .container-fluid anti-patterns inside view templates
 *  4. Canonical page header flex geometry and typography consistency
 *  5. Elimination of body / #main-wrapper background conflicts in module stylesheets
 *
 * Exit code 0 on full pass, 1 on any regression.
 */

$root = dirname(__DIR__);
$cssDir = $root . '/student_management/assets/css';
$viewsDir = $root . '/student_management/views';

echo "=================================================================\n";
echo " SCHOLARAIMS UI & CSS CONSISTENCY AUDIT\n";
echo "=================================================================\n\n";

$passCount = 0;
$failCount = 0;
$warnings  = 0;

function report($name, $status, $details = '') {
    global $passCount, $failCount, $warnings;
    if ($status === 'PASS') {
        $passCount++;
        echo "  [PASS] $name\n";
    } elseif ($status === 'WARN') {
        $warnings++;
        echo "  [WARN] $name: $details\n";
    } else {
        $failCount++;
        echo "  [FAIL] $name: $details\n";
    }
}

// ─────────────────────────────────────────────────────────────
// 1. CANONICAL APPLICATION SHELL GEOMETRY
// ─────────────────────────────────────────────────────────────
echo "[1. APPLICATION SHELL GEOMETRY & PADDING]\n";
$appShellCss = file_get_contents($cssDir . '/app_shell.css');

$hasShellPadding = preg_match('/\.body-wrapper\s*>\s*\.container-fluid\s*\{[^}]*padding-top:\s*100px/is', $appShellCss);
if ($hasShellPadding) {
    report("App Shell Container-Fluid Padding Standard", "PASS");
} else {
    report("App Shell Container-Fluid Padding Standard", "FAIL", "Missing padding-top: 100px on .body-wrapper > .container-fluid");
}

$hasCanonicalTitle = strpos($appShellCss, '.head-header') !== false && strpos($appShellCss, '.page-title-icon') !== false;
if ($hasCanonicalTitle) {
    report("Canonical Page Title & Icon Tokens in app_shell.css", "PASS");
} else {
    report("Canonical Page Title & Icon Tokens in app_shell.css", "FAIL", "Missing canonical definitions");
}

// ─────────────────────────────────────────────────────────────
// 2. NO DUPLICATE HEAD-HEADER / PAGE-TITLE-ICON IN MODULE CSS
// ─────────────────────────────────────────────────────────────
echo "\n[2. NO REDUNDANT HEADER DEFINITIONS IN MODULE CSS]\n";

$moduleCssFiles = [
    'attendance.css',
    'attendance_records.css',
    'subjects.css',
    'timetables.css',
    'quiz.css',
    'online_classes.css',
    'dashboard_home.css'
];

$dupErrors = [];
foreach ($moduleCssFiles as $cssFile) {
    $path = $cssDir . '/' . $cssFile;
    if (!file_exists($path)) continue;
    $c = file_get_contents($path);
    
    // Check if module css redefines .head-header outside of responsive scaling
    if (preg_match('/(?:^|\})\s*\.head-header\s*\{[^}]*font-weight:\s*800/is', $c)) {
        $dupErrors[] = "$cssFile redefines .head-header";
    }
    if (preg_match('/(?:^|\})\s*\.page-title-icon\s*\{/is', $c)) {
        $dupErrors[] = "$cssFile redefines .page-title-icon";
    }
}

if (empty($dupErrors)) {
    report("0 Duplicate .head-header / .page-title-icon Overrides in Module CSS", "PASS");
} else {
    report("0 Duplicate .head-header / .page-title-icon Overrides in Module CSS", "FAIL", implode(', ', $dupErrors));
}

// ─────────────────────────────────────────────────────────────
// 3. NO BODY / MAIN-WRAPPER CONFLICTS IN MODULE CSS
// ─────────────────────────────────────────────────────────────
echo "\n[3. NO BODY/WRAPPER CONFLICTS IN MODULE CSS]\n";

$bodyErrors = [];
foreach (['attendance.css', 'subjects.css', 'timetables.css'] as $cssFile) {
    $path = $cssDir . '/' . $cssFile;
    if (!file_exists($path)) continue;
    $c = file_get_contents($path);
    // Exclude print media blocks
    $screenOnly = preg_replace('/@media\s+print\s*\{.*?\}/is', '', $c);
    
    if (preg_match('/(?:^|\})\s*(?:body|\.body-wrapper|#main-wrapper)\s*\{[^}]*background/is', $screenOnly)) {
        $bodyErrors[] = "$cssFile overrides body background";
    }
}

if (empty($bodyErrors)) {
    report("0 Conflicting Body/Wrapper Rules in Module CSS", "PASS");
} else {
    report("0 Conflicting Body/Wrapper Rules in Module CSS", "FAIL", implode(', ', $bodyErrors));
}

// ─────────────────────────────────────────────────────────────
// 4. NO NESTED CONTAINER ANTI-PATTERNS IN VIEW LAYOUTS
// ─────────────────────────────────────────────────────────────
echo "\n[4. VIEW LAYOUT CONTAINER NORMALIZATION]\n";

$layoutFiles = [
    'attendance/attendance_layout.php',
    'subjects/subjects_layout.php',
    'performance/performance_layout.php',
    'homework/homework_layout.php',
    'announcements/announcements_layout.php',
    'quizzes/quizzes_layout.php',
    'online_classes/online_classes_layout.php',
    'classes/manage_classes_layout.php',
    'fees/fee_reports_layout.php',
    'library/books/books_layout.php',
    'library/transactions/transactions_layout.php',
    'attendance/kiosk/kiosk_layout.php',
];

$nestedErrors = [];
foreach ($layoutFiles as $rel) {
    $full = $viewsDir . '/' . $rel;
    if (!file_exists($full)) continue;
    $c = file_get_contents($full);
    
    if (preg_match('/<div\s+class="(?:\s*container\s+pt-4|\s*container-fluid\s+pt-4|\s*container-fluid\s+py-4|\s*container-fluid\s+px-4)/i', $c, $m)) {
        $nestedErrors[] = "$rel has nested: {$m[0]}";
    }
}

if (empty($nestedErrors)) {
    report("0 Nested Container Anti-Patterns in View Layouts", "PASS");
} else {
    report("0 Nested Container Anti-Patterns in View Layouts", "FAIL", implode(', ', $nestedErrors));
}

// ─────────────────────────────────────────────────────────────
// 5. CANONICAL PAGE HEADER MARKUP CONSISTENCY
// ─────────────────────────────────────────────────────────────
echo "\n[5. CANONICAL PAGE HEADER MARKUP]\n";

$headerFiles = [
    'attendance/subject/header_nav.php',
    'attendance/records/header_filters.php',
    'attendance/kiosk/kiosk_header.php',
    'attendance/global_records/header_filters.php',
    'performance/header.php',
    'homework/header.php',
    'announcements/header.php',
    'fees/overview_metrics.php',
    'fee_reports/header.php',
    'classes/overview.php',
    'departments/header.php',
    'admissions/header.php',
    'id_cards/header.php',
    'admit_cards/header.php',
    'tools/qr_generator/header.php',
    'settings/backups/backup_header.php',
];

$headerErrors = [];
foreach ($headerFiles as $rel) {
    $full = $viewsDir . '/' . $rel;
    if (!file_exists($full)) continue;
    $c = file_get_contents($full);
    
    $usesSharedHeader = strpos($c, 'renderPageHeader(') !== false;
    $hasHeadHeader = $usesSharedHeader || strpos($c, 'head-header') !== false;
    $hasPageTitleIcon = $usesSharedHeader || strpos($c, 'page-title-icon') !== false;
    
    if (!$hasHeadHeader || !$hasPageTitleIcon) {
        $headerErrors[] = "$rel (head-header: " . ($hasHeadHeader ? 'Y' : 'N') . ", page-title-icon: " . ($hasPageTitleIcon ? 'Y' : 'N') . ")";
    }
}

if (empty($headerErrors)) {
    report("100% Header Views Use Canonical .head-header + .page-title-icon", "PASS");
} else {
    report("100% Header Views Use Canonical .head-header + .page-title-icon", "FAIL", implode(', ', $headerErrors));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=================================================================\n";
echo sprintf("UI & CSS CONSISTENCY AUDIT: %d PASSED | %d WARNINGS | %d FAILED\n", $passCount, $warnings, $failCount);
echo "=================================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
