<?php
/**
 * Homework Subsystem Presentation Shell Partial - Step 52 Refactored
 * 
 * ScholarAIMS Enterprise Architecture
 * Preserves stylesheet links, CSRF meta tags, window JavaScript data bindings
 * (scholarHomeworkSections, scholarHomeworkSubjects), sub-partial includes
 * (header.php, table.php, modals.php), toast feedback alerts, and assets/js/homework.js.
 */
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/homework.css?v=<?php echo file_exists('assets/css/homework.css') ? filemtime('assets/css/homework.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<script nonce="<?= CSP_NONCE; ?>">
    window.scholarHomeworkSections = <?php echo json_encode($class_sections); ?>;
    window.scholarHomeworkSubjects = <?php echo json_encode($all_subjects); ?>;
</script>

<link rel="stylesheet" href="assets/css/learning_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/learning_workspace.css') ?>">
<div class="sa-module-page learn-page homework-page-wrap">
    <header class="learn-head">
        <div><h2>Assignments</h2><p>Create assignments and track submissions across classes.</p></div>
        <button type="button" class="btn btn-primary js-reset-homework-modal"><i class="fas fa-plus" aria-hidden="true"></i> Create assignment</button>
    </header>
    <section class="learn-register">
        <h3><i class="fas fa-book-reader" aria-hidden="true"></i>Assignment register <span><?= (int)$total_records ?></span></h3>
    <?php include(__DIR__ . '/header.php'); ?>

    <?php if ($message): ?>
        <script nonce="<?= CSP_NONCE; ?>">
            (function() {
                const msg = <?php echo json_encode($message); ?>;
                const type = <?php echo json_encode($messageType === 'success' ? 'success' : 'error'); ?>;
                if (typeof window.showToast === 'function') {
                    window.showToast(msg, type);
                }
            })();
        </script>
    <?php endif; ?>

    <?php include(__DIR__ . '/table.php'); ?>
    </section>
</div>

<?php include(__DIR__ . '/modals.php'); ?>

<script src="assets/js/homework.js?v=<?php echo file_exists('assets/js/homework.js') ? filemtime('assets/js/homework.js') : time(); ?>"></script>
