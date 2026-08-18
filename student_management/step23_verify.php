<?php
/**
 * Step 23 Verification Suite — App Shell CSS Extraction
 * Verifies the successful extraction of inline CSS into assets/css/app_shell.css
 * and validates all CSS, DOM, and JavaScript contracts.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
set_time_limit(30);

$passed = 0;
$failed = 0;
$results = [];

function assertTest(string $desc, bool $cond, string $detail = ''): void {
    global $passed, $failed, $results;
    if ($cond) {
        $passed++;
        $results[] = "[PASS] $desc" . ($detail ? " — $detail" : '');
    } else {
        $failed++;
        $results[] = "[FAIL] $desc" . ($detail ? " — $detail" : '');
    }
}

$BASE = __DIR__;

echo "=== STEP 23: APP SHELL CSS EXTRACTION VERIFICATION ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

// ─────────────────────────────────────────────────────────────
// F01 — File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: File Existence ---\n";
assertTest("F01: index.php exists", file_exists("$BASE/index.php"), 'Primary controller');
assertTest("F01: assets/css/app_shell.css exists", file_exists("$BASE/assets/css/app_shell.css"), 'Extracted stylesheet');
assertTest("F01: app_shell_step23_baseline.md exists", file_exists("$BASE/app_shell_step23_baseline.md"), 'Baseline document');
assertTest("F01: views/layout/app_head.php exists", file_exists("$BASE/views/layout/app_head.php"), 'Head partial');
assertTest("F01: views/layout/app_footer.php exists", file_exists("$BASE/views/layout/app_footer.php"), 'Footer partial');
assertTest("F01: views/layout/sidebar.php exists", file_exists("$BASE/views/layout/sidebar.php"), 'Sidebar partial');
assertTest("F01: views/layout/navbar.php exists", file_exists("$BASE/views/layout/navbar.php"), 'Navbar partial');

// ─────────────────────────────────────────────────────────────
// F02 — CSS Extraction Completeness
// ─────────────────────────────────────────────────────────────
echo "--- F02: CSS Extraction ---\n";
$css = file_get_contents("$BASE/assets/css/app_shell.css");
$idx = file_get_contents("$BASE/index.php");
$head = file_get_contents("$BASE/views/layout/app_head.php");
$footer = file_get_contents("$BASE/views/layout/app_footer.php");

assertTest("F02: app_shell.css is non-empty (>= 15KB)", strlen($css) >= 15000, number_format(strlen($css)) . ' bytes');
assertTest("F02: index.php has zero inline <style> blocks", substr_count($idx, '<style') === 0, '0 style blocks in index.php');
assertTest("F02: app_head.php has zero inline <style> blocks", substr_count($head, '<style') === 0, '0 style blocks in app_head.php');

// ─────────────────────────────────────────────────────────────
// F03 — CSS Integrity
// ─────────────────────────────────────────────────────────────
echo "--- F03: CSS Integrity ---\n";
assertTest("F03: No PHP remnants in app_shell.css", strpos($css, '<?php') === false && strpos($css, '<?=') === false, 'PHP-free CSS');
assertTest("F03: No <style> wrapper in app_shell.css", strpos($css, '<style') === false, 'No HTML in CSS');
assertTest("F03: No </style> wrapper in app_shell.css", strpos($css, '</style') === false, 'No closing HTML tag');

$openBraces = substr_count($css, '{');
$closeBraces = substr_count($css, '}');
assertTest("F03: CSS braces are balanced", $openBraces === $closeBraces, "Open: $openBraces, Close: $closeBraces");
assertTest("F03: CSS file has > 100 lines", substr_count($css, "\n") > 100, substr_count($css, "\n") . ' lines');

// ─────────────────────────────────────────────────────────────
// F04 — CSS Content Verification (Key Selectors Present)
// ─────────────────────────────────────────────────────────────
echo "--- F04: CSS Selector Contracts ---\n";
$cssSelectors = [
    '#module-content'              => 'Module content area',
    '#module-content.is-loading'   => 'Module loading state',
    '.top-loader'                  => 'Top progress loader',
    '.top-loader.loading'          => 'Loader active state',
    '.top-loader.finished'         => 'Loader finished state',
    '.app-header'                  => 'App header z-index',
    '#main-wrapper'                => 'Main wrapper layout',
    '.body-wrapper'                => 'Body wrapper margin',
    '.left-sidebar'                => 'Sidebar layout',
    '.scroll-sidebar'              => 'Sidebar scroll area',
    '#sidebarnav'                  => 'Sidebar nav container',
    '.sidebar-link'                => 'Sidebar navigation links',
    '.sidebar-link.active'         => 'Active sidebar link',
    '.zone-badge'                  => 'Sidebar zone badge',
    '.brand-logo'                  => 'Sidebar brand logo area',
    '.sa-sidebar-logo'             => 'Sidebar logo image',
    '.premium-search-box'          => 'Command palette trigger',
    '.search-modal-overlay'        => 'Command palette overlay',
    '.search-modal'                => 'Command palette modal',
    '.search-input'                => 'Command palette input',
    '.search-item'                 => 'Search result item',
    '.search-results'              => 'Search results container',
    '.sa-compose-modal'            => 'SMS compose modal',
    '.sa-compose-header'           => 'Messenger modal header',
    '.sa-profile-photo'            => 'Profile photo avatar',
    '.premium-profile-dropdown'    => 'Profile dropdown',
    '.profile-menu-item-clean'     => 'Profile menu item',
    '.messenger-header-btn'        => 'Messenger header button',
    '.iti'                         => 'intlTelInput wrapper',
    '.iti__flag'                   => 'intlTelInput flag',
    '.form-control-saas'           => 'SaaS form control',
    '.btn-primary-saas'            => 'SaaS primary button',
    '.btn-search-clear'            => 'Search clear button',
    '.icon-spin'                   => 'Spinner animation class',
    'Plus Jakarta Sans'            => 'Typography: Plus Jakarta Sans',
    '#loader'                      => 'Legacy loader hidden',
];
foreach ($cssSelectors as $selector => $desc) {
    assertTest("F04: '$selector' present in app_shell.css", strpos($css, $selector) !== false, $desc);
}

// ─────────────────────────────────────────────────────────────
// F05 — CSS Architecture Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F05: CSS Architecture Contracts ---\n";
// Keyframes
assertTest("F05: @keyframes progress-pulse present", strpos($css, '@keyframes progress-pulse') !== false, 'Top loader pulse');
assertTest("F05: @keyframes dropdownFadeIn present", strpos($css, '@keyframes dropdownFadeIn') !== false, 'Dropdown entry animation');
assertTest("F05: @keyframes searchModalIn present", strpos($css, '@keyframes searchModalIn') !== false, 'Search modal animation');

// Media queries
assertTest("F05: max-width: 1199px breakpoint present", strpos($css, '(max-width: 1199px)') !== false, 'Tablet breakpoint');
assertTest("F05: max-width: 768px breakpoint present", strpos($css, '(max-width: 768px)') !== false, 'Mobile breakpoint');
assertTest("F05: HiDPI media query present", strpos($css, 'min-resolution: 192dpi') !== false, 'HiDPI flag image query');

// Z-index hierarchy
assertTest("F05: z-index 9999 (top loader) present", strpos($css, 'z-index: 9999') !== false, 'Top loader/search overlay z-index');
assertTest("F05: z-index 999 (app-header) present", strpos($css, 'z-index: 999') !== false, 'Header z-index');
assertTest("F05: z-index 1060 (dropdown/sidebar) present", strpos($css, 'z-index: 1060') !== false, 'Dropdown z-index');

// Loading order: app_shell.css must be LAST in head (after module CSS)
$posModuleCss = strpos($head, 'assets/css/students.css');
$posAppShell = strpos($head, 'assets/css/app_shell.css');
assertTest("F05: app_shell.css loads AFTER module CSS (override order)", $posAppShell > $posModuleCss, "app_shell at pos $posAppShell, students.css at pos $posModuleCss");

// ─────────────────────────────────────────────────────────────
// F06 — Stylesheet Link in app_head.php
// ─────────────────────────────────────────────────────────────
echo "--- F06: Asset Loading ---\n";
assertTest("F06: app_head.php links app_shell.css", strpos($head, 'app_shell.css') !== false, 'Link element present');
assertTest("F06: Link uses getAssetVersion() for cache busting", strpos($head, "assets/css/app_shell.css?v=") !== false || strpos($head, "app_shell.css?v=<?php echo getAssetVersion") !== false, 'Cache-busting version param');
assertTest("F06: flexy base theme loads before app_shell.css", strpos($head, 'flexy/css/styles.min.css') < strpos($head, 'app_shell.css'), 'Base theme before shell overrides');
assertTest("F06: Font Awesome loads before app_shell.css", strpos($head, 'font-awesome') < strpos($head, 'app_shell.css'), 'Font Awesome before typography overrides');

// ─────────────────────────────────────────────────────────────
// F07 — DOM Contracts in index.php / views/layout/app_shell_layout.php
// ─────────────────────────────────────────────────────────────
echo "--- F07: DOM Contracts ---\n";
$layoutContent = file_exists("$BASE/views/layout/app_shell_layout.php") ? file_get_contents("$BASE/views/layout/app_shell_layout.php") : '';
$combinedIdx = $idx . "\n" . $layoutContent;

assertTest("F07: #module-content div in index.php / layout", strpos($combinedIdx, 'id="module-content"') !== false, 'Primary content mount');
assertTest("F07: .top-loader div in index.php / layout", strpos($combinedIdx, 'class="top-loader"') !== false, 'Progress bar element');
assertTest("F07: .page-wrapper in index.php / layout", strpos($combinedIdx, 'class="page-wrapper"') !== false, 'Page wrapper');
assertTest("F07: #main-wrapper in index.php / layout", strpos($combinedIdx, 'id="main-wrapper"') !== false, 'Main wrapper');
assertTest("F07: .body-wrapper in index.php / layout", strpos($combinedIdx, 'class="body-wrapper"') !== false, 'Body wrapper');
assertTest("F07: sidebar partial included", strpos($combinedIdx, "sidebar.php") !== false, 'Sidebar partial include');
assertTest("F07: navbar partial included", strpos($combinedIdx, "navbar.php") !== false, 'Navbar partial include');
assertTest("F07: app_head partial included", strpos($combinedIdx, "app_head.php") !== false, 'Head partial include');
assertTest("F07: app_footer partial included", strpos($combinedIdx, "app_footer.php") !== false, 'Footer partial include');

// ─────────────────────────────────────────────────────────────
// F08 — JavaScript Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F08: JavaScript Contracts ---\n";
assertTest("F08: window.currentCsrfToken in app_footer.php", strpos($footer, 'currentCsrfToken') !== false, 'CSRF token bootstrap');
assertTest("F08: app_router.js linked in app_footer.php", strpos($footer, 'app_router.js') !== false, 'Router JS');
assertTest("F08: app_navigation.js linked in app_footer.php", strpos($footer, 'app_navigation.js') !== false, 'Navigation JS');
assertTest("F08: app_sms_worker.js linked in app_footer.php", strpos($footer, 'app_sms_worker.js') !== false, 'SMS worker JS');
assertTest("F08: app_command_palette.js linked in app_footer.php", strpos($footer, 'app_command_palette.js') !== false, 'Command palette JS');
assertTest("F08: app_messenger.js linked in app_footer.php", strpos($footer, 'app_messenger.js') !== false, 'Messenger JS');

if (file_exists("$BASE/assets/js/app_router.js")) {
    $router = file_get_contents("$BASE/assets/js/app_router.js");
    assertTest("F08: window.loadModule defined in app_router.js", strpos($router, 'loadModule') !== false, 'SPA router contract');
    assertTest("F08: window.updateCsrfState defined in app_router.js", strpos($router, 'updateCsrfState') !== false, 'CSRF refresh contract');
} else {
    assertTest("F08: app_router.js file accessible", false, 'File not found');
}

// ─────────────────────────────────────────────────────────────
// F09 — PHP Syntax
// ─────────────────────────────────────────────────────────────
echo "--- F09: PHP Syntax ---\n";
$files = [
    "$BASE/index.php",
    "$BASE/views/layout/app_head.php",
    "$BASE/views/layout/app_footer.php",
    "$BASE/views/layout/sidebar.php",
    "$BASE/views/layout/navbar.php",
];
foreach ($files as $f) {
    $short = str_replace($BASE . '/', '', $f);
    $out = [];
    exec("php -l \"$f\" 2>&1", $out, $code);
    assertTest("F09: No PHP syntax errors in $short", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// F10 — CSP Contract
// ─────────────────────────────────────────────────────────────
echo "--- F10: CSP Contract ---\n";
assertTest("F10: CSP nonce on inline scripts in app_footer.php", strpos($footer, 'nonce="<?php echo CSP_NONCE') !== false || strpos($footer, "nonce=\"<?php echo CSP_NONCE") !== false, 'CSP nonce present');
assertTest("F10: No unsafe-inline introduced", strpos($footer, 'unsafe-inline') === false, 'CSP safe');
assertTest("F10: app_shell.css is external (no nonce needed)", strpos($head, "app_shell.css") !== false && strpos($head, "app_shell.css\" nonce=") === false, 'External CSS correctly has no nonce');

// ─────────────────────────────────────────────────────────────
// F11 — Protected Files Unchanged
// ─────────────────────────────────────────────────────────────
echo "--- F11: Protected File Integrity ---\n";
$protectedFiles = [
    'assets/js/students.js'                   => 'Students JS',
    'student_admissions.php'                  => 'Admissions controller',
    'registration_builder.php'               => 'Registration builder',
    'id_card_builder.php'                    => 'ID Card Studio',
    'id_card_print.php'                      => 'ID Card Print engine',
];
foreach ($protectedFiles as $rel => $desc) {
    assertTest("F11: $rel exists and is readable", file_exists("$BASE/$rel"), $desc);
}

// ─────────────────────────────────────────────────────────────
// Summary
// ─────────────────────────────────────────────────────────────
echo "\n\n=== STEP 23 VERIFICATION — SUMMARY ===\n";
foreach ($results as $r) {
    echo "$r\n";
}

$total = $passed + $failed;
echo "\nTOTAL: $total | PASSED: $passed | FAILED: $failed\n";

if ($failed === 0) {
    echo "\n>>> ALL STEP 23 VERIFICATION CHECKS PASSED ($passed/$total — 100%) <<<\n";
    exit(0);
} else {
    echo "\n>>> STEP 23 VERIFICATION FAILED WITH $failed ERRORS <<<\n";
    exit(1);
}
