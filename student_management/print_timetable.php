<?php
/**
 * ScholarAIMS - Institutional Timetable Printout Controller
 * Professional A4 Landscape printable schedule document.
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from 1,078-line monolith into Service-Layer Architecture.
 */

ob_start();
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/TimetableService.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl());
    exit;
}

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];

if (!checkPermission('timetable') && !checkPermission('subjects')) {
    http_response_code(403);
    die("Access denied.");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Method not allowed.");
}

if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    exit("Invalid security token.");
}

$institution_tz = !empty($institution['timezone']) ? $institution['timezone'] : 'UTC';
date_default_timezone_set($institution_tz);

$active_session_id = (int)($institution['active_session_id'] ?? getEffectiveSessionId($conn, $institution_id));
$timetableService = new TimetableService($conn, $institution_id, $active_session_id);

$printData = $timetableService->getPrintTimetableData($_POST, $institution);

$view_mode           = $printData['view_mode'];
$selected_class      = $printData['selected_class'];
$selected_section    = $printData['selected_section'];
$selected_teacher    = $printData['selected_teacher'];
$selected_technology = $printData['selected_technology'];
$logo_type           = $printData['logo_type'];
$session_name        = $printData['session_name'];
$all_classes         = $printData['all_classes'];
$all_teachers        = $printData['all_teachers'];
$all_technologies    = $printData['all_technologies'];
$tech_name           = $printData['tech_name'];
$teacher_name        = $printData['teacher_name'];
$slots_by_day        = $printData['slots_by_day'];
$display_days        = $printData['display_days'];
$doc_title           = $printData['doc_title'];
$target_label        = $printData['target_label'];
$target_value        = $printData['target_value'];
$sub_details         = $printData['sub_details'];
$logo_src            = $printData['logo_src'];
$portalBaseUrl       = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($doc_title . ' - ' . $target_value); ?> | ScholarAIMS</title>
    <base href="<?php echo htmlspecialchars($portalBaseUrl); ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/print_timetable.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php
    include(__DIR__ . '/views/timetables/print_toolbar.php');
    include(__DIR__ . '/views/timetables/print_sheet.php');
    ?>
    <script src="assets/js/print_timetable.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>"></script>
</body>
</html>
