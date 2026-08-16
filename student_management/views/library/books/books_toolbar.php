<?php
/**
 * View Partial: Library Books Toolbar & Category Filter
 */
?>
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-3">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
            
            <!-- Category Pills -->
            <div class="lib-category-pills">
                <a href="#" class="lib-cat-pill <?= empty($active_category) ? 'active' : '' ?>" data-category="">
                    <i class="ti ti-grid-dots"></i> All (<?= $total_records ?>)
                </a>
                <?php foreach ($categories as $cat): ?>
                    <a href="#" class="lib-cat-pill <?= ($active_category === $cat) ? 'active' : '' ?>" data-category="<?= htmlspecialchars($cat) ?>">
                        <?= htmlspecialchars($cat) ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Search & Controls: Theme Rounded-Pill Style -->
            <div class="d-flex align-items-center gap-2 flex-nowrap ms-auto">
                <div class="position-relative d-flex align-items-center" style="min-width: 220px; max-width: 280px;">
                    <span class="position-absolute start-0 top-50 translate-middle-y ms-3 text-muted" style="pointer-events: none;"><i class="ti ti-search"></i></span>
                    <input type="text" id="bookSearchInput" class="form-control rounded-pill ps-5 py-2 border shadow-xs search-input-clearable font-size-13" placeholder="Search title, author, ISBN..." value="<?= htmlspecialchars($active_search) ?>">
                    <?php if (!empty($active_search)): ?>
                        <button type="button" class="btn btn-sm btn-link text-muted position-absolute end-0 top-50 translate-middle-y me-2 p-0 text-decoration-none" id="clearSearchBtn"><i class="ti ti-x"></i></button>
                    <?php endif; ?>
                </div>

                <select id="bookPerPageSelect" class="form-select rounded-pill border shadow-xs py-2 ps-3 pe-4 text-nowrap font-size-13" style="width: auto; min-width: 120px;">
                    <option value="10" <?= $per_page == 10 ? 'selected' : '' ?>>10 / page</option>
                    <option value="25" <?= $per_page == 25 ? 'selected' : '' ?>>25 / page</option>
                    <option value="50" <?= $per_page == 50 ? 'selected' : '' ?>>50 / page</option>
                    <option value="100" <?= $per_page == 100 ? 'selected' : '' ?>>100 / page</option>
                </select>
            </div>

        </div>
    </div>
</div>
