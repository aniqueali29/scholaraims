<?php
/**
 * ScholarAIMS - Admissions Filter Toolbar Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Filter Bar -->
<form id="filterForm" method="GET" class="filter-bar" data-ajax-self="true">
    <div class="filter-group">
        <label class="filter-label">Search Applicant</label>
        <div class="search-box position-relative d-flex align-items-center">
            <input type="text" name="search" value="<?php echo htmlspecialchars($search ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="filter-input search-input-clearable" placeholder="Name or Ref ID...">
            <button type="button" class="btn-search-clear <?php echo empty($search) ? '' : 'is-visible'; ?>" style="<?php echo empty($search) ? 'display:none !important;' : 'display:inline-flex !important;'; ?>" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
        </div>
    </div>
    <div class="filter-group filter-group-narrow">
        <label class="filter-label">Status</label>
        <select name="status" class="filter-input">
            <option value="">All Statuses</option>
            <option value="pending" <?php echo ($status_filter === 'pending') ? 'selected' : ''; ?>>Pending</option>
            <option value="approved" <?php echo ($status_filter === 'approved') ? 'selected' : ''; ?>>Approved</option>
            <option value="rejected" <?php echo ($status_filter === 'rejected') ? 'selected' : ''; ?>>Rejected</option>
        </select>
    </div>
    <div class="filter-group filter-group-narrow">
        <label class="filter-label">Academic Session</label>
        <select name="session_id" class="filter-input">
            <option value="">All Sessions</option>
            <?php foreach ($available_sessions as $s): ?>
                <option value="<?php echo (int)$s['id']; ?>" <?php echo ($session_filter == $s['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8'); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="d-flex gap-2">
        <button type="submit" class="btn-filter">
            <i class="fas fa-filter me-2"></i>Filter
        </button>
        <button type="button" class="btn-reset" data-admissions-action="reset-filters" title="Reset Filters">
            <i class="fas fa-undo-alt"></i>
        </button>
    </div>
</form>
