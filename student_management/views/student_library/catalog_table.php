<div class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4">
    <!-- Filter Row -->
    <div class="row g-3 mb-4">
        <div class="col-md-7">
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0 rounded-start-pill ps-3"><i class="fas fa-search text-muted"></i></span>
                <input type="text" id="libSearch" class="form-control bg-light border-start-0 rounded-end-pill py-2" placeholder="Search by Book Title, Author, ISBN..." value="<?php echo htmlspecialchars($libraryData['search']); ?>">
            </div>
        </div>
        <div class="col-md-5">
            <select id="libCategory" class="form-select bg-light rounded-pill py-2">
                <option value="">All Categories</option>
                <?php foreach ($libraryData['categories'] as $cat): ?>
                    <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $libraryData['category_filter'] === $cat ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($cat); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <!-- Table -->
    <div class="table-responsive">
        <table class="table align-middle table-hover mb-0">
            <thead class="bg-light text-muted text-uppercase fs-7">
                <tr>
                    <th class="rounded-start-3 border-0">Book Title</th>
                    <th class="border-0">Author</th>
                    <th class="border-0">Category</th>
                    <th class="border-0">Rack</th>
                    <th class="border-0">Availability</th>
                    <th class="rounded-end-3 border-0 text-end pe-3">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($libraryData['books'])): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">
                            <i class="fas fa-book-open fa-3x mb-3 text-secondary opacity-50"></i>
                            <p class="mb-0">No books found in the catalog matching your filters.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($libraryData['books'] as $b): 
                        $avail = (int)$b['available_qty'];
                        $is_reserved = in_array((int)$b['id'], $libraryData['active_reservations'], true);
                    ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($b['title']); ?></div>
                                <small class="text-muted">ISBN: <?php echo htmlspecialchars($b['isbn'] ?? 'N/A'); ?></small>
                            </td>
                            <td><span class="text-secondary"><?php echo htmlspecialchars($b['author'] ?? 'Unknown'); ?></span></td>
                            <td><span class="badge bg-light text-dark border rounded-pill px-3 py-1"><?php echo htmlspecialchars($b['category'] ?? 'General'); ?></span></td>
                            <td><span class="badge bg-secondary bg-opacity-10 text-secondary border rounded-pill px-2 py-1"><?php echo htmlspecialchars($b['location_rack'] ?? '-'); ?></span></td>
                            <td>
                                <?php if ($avail > 0): ?>
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded-pill px-3 py-1 fw-bold">
                                        <i class="fas fa-check-circle me-1"></i> Available (<?php echo $avail; ?>)
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill px-3 py-1 fw-bold">
                                        <i class="fas fa-times-circle me-1"></i> Checked Out
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-3">
                                <?php if ($avail > 0): ?>
                                    <button class="btn btn-sm btn-outline-primary rounded-pill px-3" disabled title="Visit library physically to borrow this available title.">
                                        <i class="fas fa-info-circle me-1"></i> In Stock
                                    </button>
                                <?php elseif ($is_reserved): ?>
                                    <button class="btn btn-sm btn-secondary rounded-pill px-3" disabled>
                                        <i class="fas fa-clock me-1"></i> Waitlisted
                                    </button>
                                <?php else: ?>
                                    <button class="btn btn-sm btn-primary rounded-pill px-3 js-reserve-btn" data-book-id="<?php echo (int)$b['id']; ?>" data-title="<?php echo htmlspecialchars($b['title']); ?>">
                                        <i class="fas fa-bookmark me-1"></i> Reserve
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
