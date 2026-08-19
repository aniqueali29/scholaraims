<?php
/**
 * View Partial: Library Books Toolbar & Category Filter
 */
?>
<div class="card border-0 shadow-sm rounded-4 mb-4 lib-filter-card">
    <div class="card-body p-3 p-md-3.5">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            
            <!-- Category Pills -->
            <div class="lib-category-pills">
                <button type="button" class="lib-cat-pill <?= empty($active_category) ? 'active' : '' ?>" data-category="">
                    <i class="ti ti-grid-dots"></i> All (<?= $total_records ?>)
                </button>
                <?php foreach ($categories as $cat): ?>
                    <button type="button" class="lib-cat-pill <?= ($active_category === $cat) ? 'active' : '' ?>" data-category="<?= htmlspecialchars($cat) ?>">
                        <?= htmlspecialchars($cat) ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <!-- Search & Controls: Anchored to Right Side -->
            <div class="lib-toolbar-controls d-flex align-items-center gap-2.5 ms-auto justify-content-end">
                <div class="search-input-wrapper position-relative" style="min-width: 260px; max-width: 380px; width: 100%;">
                    <i class="ti ti-search position-absolute start-0 top-50 translate-middle-y ms-3 text-muted" style="pointer-events: none; z-index: 5; font-size: 0.95rem;"></i>
                    <input type="text" id="bookSearchInput" class="form-control rounded-pill search-input-clearable lib-search-control" placeholder="Search title, author, ISBN..." value="<?= htmlspecialchars($active_search) ?>">
                    <?php if (!empty($active_search)): ?>
                        <button type="button" class="btn btn-sm btn-link text-muted position-absolute end-0 top-50 translate-middle-y me-2 p-0 text-decoration-none" id="clearSearchBtn" style="z-index: 10;"><i class="ti ti-x"></i></button>
                    <?php endif; ?>
                </div>

                <select id="bookPerPageSelect" class="form-select rounded-pill lib-per-page-select" style="width: auto; min-width: 125px;">
                    <option value="10" <?= $per_page == 10 ? 'selected' : '' ?>>10 / page</option>
                    <option value="25" <?= $per_page == 25 ? 'selected' : '' ?>>25 / page</option>
                    <option value="50" <?= $per_page == 50 ? 'selected' : '' ?>>50 / page</option>
                    <option value="100" <?= $per_page == 100 ? 'selected' : '' ?>>100 / page</option>
                </select>
            </div>

        </div>
    </div>
</div>
