<?php
/**
 * ScholarAIMS - Quiz Question Builder Presentation Layout Shell
 * Extracted View Partial (Step 55)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/page_header.css') ? filemtime(__DIR__ . '/../../assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/quiz.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/quiz.css') ? filemtime(__DIR__ . '/../../assets/css/quiz.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<!-- Question Builder Partial (Previous UI Restored) -->
<?php include(__DIR__ . '/question_builder.php'); ?>
