<?php
/**
 * View Partial: Library Books Toolbar & Advanced Multi-Field Filters
 */
require_once __DIR__ . '/../../layout/responsive_filter_drawer.php';
$startItem = $total_records > 0 ? (($current_page - 1) * $per_page + 1) : 0;
$endItem = min($current_page * $per_page, $total_records);
$libraryBookActiveFilterCount = (int)(trim((string)$active_search) !== '')
    + (int)(trim((string)$active_category) !== '')
    + (int)(trim((string)$active_rack) !== '')
    + (int)(trim((string)$active_source) !== '')
    + (int)(!in_array((string)$active_stock_status, ['', 'all'], true))
    + (int)(!in_array((string)$active_sort, ['', 'newest'], true))
    + (int)((int)$per_page !== 10);
?>
<div class="card border-0 shadow-sm rounded-4 mb-4 lib-filter-card">
    <div class="card-body p-3 p-md-3.5">
        <div class="d-flex flex-column gap-3">
            
            <!-- Filter Controls Grid -->
            <?php ob_start(); ?>
            <div class="lib-books-toolbar-row d-flex align-items-center justify-content-between gap-2.5">
                
                <!-- Search Input: Triggers on Enter or Search Button Click -->
                <div class="search-input-wrapper position-relative flex-grow-1" style="min-width: 240px; max-width: 380px;">
                    <i class="ti ti-search position-absolute start-0 top-50 translate-middle-y ms-3 text-muted" style="pointer-events: none; z-index: 5; font-size: 0.95rem;"></i>
                    <input type="text" id="bookSearchInput" class="form-control rounded-pill search-input-clearable lib-search-control" placeholder="Search title, author, ISBN, rack..." value="<?= htmlspecialchars($active_search, ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
                    <?php if (!empty($active_search)): ?>
                        <button type="button" class="btn btn-sm btn-link text-muted position-absolute end-0 top-50 translate-middle-y me-2 p-0 text-decoration-none" id="clearSearchBtn" title="Clear search" style="z-index: 10;"><i class="ti ti-x"></i></button>
                    <?php endif; ?>
                </div>

                <!-- Dropdowns & Clear Controls -->
                <div class="lib-toolbar-controls d-flex align-items-center gap-2 ms-auto">
                    
                    <!-- Category Select -->
                    <select id="bookCategorySelect" class="form-select rounded-pill lib-filter-select" style="min-width: 155px; width: auto;" title="Filter by Category">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>" <?= ($active_category === $cat) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <!-- Rack / Location Select -->
                    <select id="bookRackSelect" class="form-select rounded-pill lib-filter-select" style="min-width: 145px; width: auto;" title="Filter by Shelf Location">
                        <option value="">All Racks</option>
                        <?php foreach ($racks as $r): ?>
                            <option value="<?= htmlspecialchars($r, ENT_QUOTES, 'UTF-8') ?>" <?= ($active_rack === $r) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($r, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <!-- Acquisition Source Select -->
                    <select id="bookSourceSelect" class="form-select rounded-pill lib-filter-select" style="min-width: 140px; width: auto;" title="Filter by Acquisition Source">
                        <option value="">All Sources</option>
                        <?php foreach ($sources as $src): ?>
                            <option value="<?= htmlspecialchars($src, ENT_QUOTES, 'UTF-8') ?>" <?= ($active_source === $src) ? 'selected' : '' ?>>
                                <?= htmlspecialchars(ucwords(str_replace('_', ' ', $src)), ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <!-- Stock Status Select -->
                    <select id="bookStockSelect" class="form-select rounded-pill lib-filter-select" style="min-width: 140px; width: auto;" title="Filter by Availability">
                        <option value="all" <?= ($active_stock_status === 'all' || empty($active_stock_status)) ? 'selected' : '' ?>>All Stock</option>
                        <option value="available" <?= ($active_stock_status === 'available') ? 'selected' : '' ?>>In Stock (&gt;0)</option>
                        <option value="low_stock" <?= ($active_stock_status === 'low_stock') ? 'selected' : '' ?>>Low Stock (1–2)</option>
                        <option value="out_of_stock" <?= ($active_stock_status === 'out_of_stock') ? 'selected' : '' ?>>Out of Stock (0)</option>
                    </select>

                    <!-- Sort Order Select -->
                    <select id="bookSortSelect" class="form-select rounded-pill lib-filter-select" style="min-width: 145px; width: auto;" title="Sort Catalog">
                        <option value="newest" <?= ($active_sort === 'newest' || empty($active_sort)) ? 'selected' : '' ?>>Newest First</option>
                        <option value="title_asc" <?= ($active_sort === 'title_asc') ? 'selected' : '' ?>>Title: A &rarr; Z</option>
                        <option value="title_desc" <?= ($active_sort === 'title_desc') ? 'selected' : '' ?>>Title: Z &rarr; A</option>
                        <option value="available_qty_desc" <?= ($active_sort === 'available_qty_desc') ? 'selected' : '' ?>>Most Available</option>
                        <option value="available_qty_asc" <?= ($active_sort === 'available_qty_asc') ? 'selected' : '' ?>>Least Available</option>
                        <option value="rack_asc" <?= ($active_sort === 'rack_asc') ? 'selected' : '' ?>>Rack Location</option>
                        <option value="isbn_asc" <?= ($active_sort === 'isbn_asc') ? 'selected' : '' ?>>ISBN Code</option>
                        <option value="oldest" <?= ($active_sort === 'oldest') ? 'selected' : '' ?>>Oldest First</option>
                    </select>

                    <!-- Per Page Select -->
                    <select id="bookPerPageSelect" class="form-select rounded-pill lib-per-page-select" style="width: auto; min-width: 110px;" title="Rows per page">
                        <option value="10" <?= $per_page == 10 ? 'selected' : '' ?>>10 / page</option>
                        <option value="25" <?= $per_page == 25 ? 'selected' : '' ?>>25 / page</option>
                        <option value="50" <?= $per_page == 50 ? 'selected' : '' ?>>50 / page</option>
                        <option value="100" <?= $per_page == 100 ? 'selected' : '' ?>>100 / page</option>
                    </select>

                    <!-- Clear Filters Button -->
                    <?php if (!empty($has_filters)): ?>
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-3 py-2 btn-sm lib-btn-clear-filters d-inline-flex align-items-center gap-1.5" id="clearFiltersBtn" title="Reset all search filters">
                            <i class="ti ti-filter-off"></i> <span class="d-none d-sm-inline">Clear</span>
                        </button>
                    <?php endif; ?>

                </div>
            </div>
            <?php
            $libraryBookFilterControls = ob_get_clean();
            renderResponsiveFilterDrawer([
                'id' => 'libraryBookFilterDrawer',
                'title' => 'Filter library books',
                'content' => $libraryBookFilterControls,
                'active_count' => $libraryBookActiveFilterCount,
            ]);
            ?>

            <!-- Results Summary Bar -->
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 pt-2 border-top">
                <div class="text-muted small lib-results-count">
                    <?php if ($total_records > 0): ?>
                        Showing <strong class="text-dark"><?= $startItem ?>&ndash;<?= $endItem ?></strong> of <strong class="text-dark"><?= number_format($total_records) ?></strong> titles
                    <?php else: ?>
                        <span class="text-muted">No matching titles</span>
                    <?php endif; ?>
                    <?php if (!empty($has_filters)): ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill ms-1.5 py-1 px-2.5 small fw-semibold">Filtered</span>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>
</div>
