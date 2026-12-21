<?php
/**
 * View Partial: Homework Header & Single-Row Filter Controls
 */
require_once __DIR__ . '/../layout/page_header.php';
?>
<?php ob_start(); ?>
    <div class="homework-controls-row">
        <!-- Class Filter Dropdown -->
        <select id="filterClass" class="pro-filter-select shadow-none js-homework-filter" style="width: 140px; min-width: 140px;">
            <option value="" <?php echo empty($class_filter) ? 'selected' : ''; ?>>All Classes</option>
            <?php foreach ($classes as $c): ?>
                <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>>
                    Class <?php echo htmlspecialchars($c); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select id="filterSection" class="pro-filter-select shadow-none js-homework-filter" style="width: 140px; min-width: 140px;" aria-label="Filter assignments by section">
            <option value="">All Sections</option>
            <?php foreach ($filter_sections as $section): ?>
                <option value="<?php echo htmlspecialchars($section, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $section_filter === $section ? 'selected' : ''; ?>>Section <?php echo htmlspecialchars($section); ?></option>
            <?php endforeach; ?>
        </select>

        <!-- Department / Technology Filter Dropdown -->
        <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
        <select id="filterDeptTech" class="pro-filter-select shadow-none js-homework-filter" style="width: 180px; min-width: 180px;">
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

        <!-- Search Input Box -->
        <div class="pro-search-box">
            <i class="fas fa-search pro-search-icon"></i>
            <input type="text" id="searchInput" class="form-control pro-search-input shadow-none" placeholder="Search assignments...">
            <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
        </div>
    </div>
<?php
$homeworkHeaderActions = ob_get_clean();
renderPageHeader([
    'icon' => 'fas fa-book-reader',
    'title' => 'Assignments',
    'subtitle' => 'Create assignments and track submissions across classes.',
    'actions' => $homeworkHeaderActions,
]);
?>
