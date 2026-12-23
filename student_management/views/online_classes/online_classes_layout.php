<?php
/**
 * ScholarAIMS - Online Classes Presentation Layout Shell
 * Extracted View Partial (Step 54)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
require_once __DIR__ . '/../layout/page_header.php';
?>
<link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/page_header.css') ? filemtime(__DIR__ . '/../../assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/online_classes.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/online_classes.css') ? filemtime(__DIR__ . '/../../assets/css/online_classes.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<link rel="stylesheet" href="assets/css/learning_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/learning_workspace.css') ?>">
<div class="sa-module-page learn-page online-classes-page-wrap">
    <?php if (!empty($flash_text)): ?>
    <script nonce="<?= CSP_NONCE; ?>">
    if (typeof window.showToast === 'function') {
        window.showToast(<?php echo json_encode($flash_text); ?>, <?php echo json_encode($flash_type); ?>);
    }
    </script>
    <?php endif; ?>

    <header class="learn-head">
        <div><h2>Online classes</h2><p>Schedule live sessions and manage meeting links.</p></div>
        <button type="button" class="btn btn-primary" id="btnFloatingAddOnlineClass"><i class="fas fa-plus" aria-hidden="true"></i> Schedule class</button>
    </header>
    <section class="learn-register">
        <h3><i class="fas fa-video" aria-hidden="true"></i>Class schedule <span><?= (int)$total_records ?></span></h3>
    <div class="online-classes-controls-row">
            <select id="filterClass" aria-label="Class" class="pro-filter-select shadow-none" style="width: 140px; min-width: 140px;">
                <option value="">All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>>
                        Class <?php echo htmlspecialchars($c); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select id="filterSection" class="pro-filter-select shadow-none" style="width: 140px; min-width: 140px;" aria-label="Filter online classes by section">
                <option value="">All Sections</option>
                <?php foreach ($filter_sections as $section): ?>
                    <option value="<?php echo htmlspecialchars($section, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $section_filter === $section ? 'selected' : ''; ?>>Section <?php echo htmlspecialchars($section); ?></option>
                <?php endforeach; ?>
            </select>

            <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
                <select id="filterDeptTech" aria-label="Program" class="pro-filter-select shadow-none" style="width: 180px; min-width: 180px;">
                    <option value=""><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Programs'; ?></option>
                    <?php foreach ($departments as $dept): 
                        if ($is_restricted_role) {
                            $has_prog = false;
                            foreach ($dept['programs'] as $prog) {
                                if (in_array($prog['id'], $user_tech_ids)) { $has_prog = true; break; }
                            }
                            if (!$has_prog) continue;
                        }
                    ?>
                        <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                            <?php if (!$is_restricted_role): ?>
                                <option value="<?php echo $dept['id']; ?>_" <?php echo ($filter_dt == $dept['id'] . '_') ? 'selected' : ''; ?>>Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                            <?php endif; ?>
                            <?php foreach ($dept['programs'] as $prog): 
                                if ($is_restricted_role && !in_array($prog['id'], $user_tech_ids)) continue;
                            ?>
                                <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>" <?php echo ($filter_dt == $dept['id'] . '_' . $prog['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($prog['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <div class="pro-search-box">
                <i class="fas fa-search pro-search-icon"></i>
                <input type="text" id="searchInput" aria-label="Search online classes" class="form-control pro-search-input shadow-none" placeholder="Search classes..." value="<?= htmlspecialchars($search_filter, ENT_QUOTES, 'UTF-8') ?>">
                <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
            </div>
    </div>
        <?php include __DIR__ . '/list_table.php'; ?>
    </section>
</div>

<!-- Schedule Modal Partial -->
<?php include(__DIR__ . '/add_modal.php'); ?>

<script src="assets/js/online_classes.js?v=<?php echo file_exists(__DIR__ . '/../../assets/js/online_classes.js') ? filemtime(__DIR__ . '/../../assets/js/online_classes.js') : time(); ?>" nonce="<?= CSP_NONCE; ?>"></script>
<script nonce="<?= CSP_NONCE; ?>">
if (typeof window.initOnlineClasses === 'function') {
    window.initOnlineClasses({
        classSections: <?php echo json_encode($class_sections); ?>,
        subjects: <?php echo json_encode($subjects); ?>,
        csrfToken: <?php echo json_encode($csrf_token); ?>
    });
}
</script>
