<?php
/**
 * ScholarAIMS - Admissions Filter Toolbar Partial
 */
if (!defined('CSP_NONCE')) exit;
require_once __DIR__ . '/../layout/responsive_filter_drawer.php';

$admissionActiveFilterCount = (int)(trim((string)($search ?? '')) !== '')
    + (int)(trim((string)($status_filter ?? '')) !== '')
    + (int)((int)($session_filter ?? 0) > 0)
    + (int)((string)($archive_filter ?? 'active') !== 'active')
    + (int)(trim((string)($assignee_filter ?? '')) !== '')
    + (int)(trim((string)($document_filter ?? '')) !== '')
    + (int)(trim((string)($date_from ?? '')) !== '')
    + (int)(trim((string)($date_to ?? '')) !== '')
    + (int)($score_min !== null)
    + (int)($score_max !== null)
    + (int)((int)($per_page ?? 25) !== 25);

ob_start();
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
            <option value="under_review" <?php echo ($status_filter === 'under_review') ? 'selected' : ''; ?>>Under Review</option>
            <option value="approved" <?php echo ($status_filter === 'approved') ? 'selected' : ''; ?>>Approved</option>
            <option value="enrolled" <?php echo ($status_filter === 'enrolled') ? 'selected' : ''; ?>>Enrolled</option>
            <option value="rejected" <?php echo ($status_filter === 'rejected') ? 'selected' : ''; ?>>Rejected</option>
            <option value="withdrawn" <?php echo ($status_filter === 'withdrawn') ? 'selected' : ''; ?>>Withdrawn</option>
            <option value="duplicate" <?php echo ($status_filter === 'duplicate') ? 'selected' : ''; ?>>Duplicate</option>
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
    <div class="filter-group filter-group-narrow">
        <label class="filter-label">Records</label>
        <select name="archive" class="filter-input">
            <option value="active" <?php echo $archive_filter === 'active' ? 'selected' : ''; ?>>Active</option>
            <option value="archived" <?php echo $archive_filter === 'archived' ? 'selected' : ''; ?>>Archived</option>
        </select>
    </div>
    <div class="filter-group filter-group-narrow">
        <label class="filter-label">Reviewer</label>
        <select name="assignee" class="filter-input">
            <option value="">All Reviewers</option>
            <option value="mine" <?php echo $assignee_filter === 'mine' ? 'selected' : ''; ?>>Assigned to Me</option>
            <option value="unassigned" <?php echo $assignee_filter === 'unassigned' ? 'selected' : ''; ?>>Unassigned</option>
            <?php foreach ($reviewers as $reviewer): ?>
                <option value="<?php echo (int)$reviewer['id']; ?>" <?php echo $assignee_filter === (string)$reviewer['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($reviewer['name'], ENT_QUOTES, 'UTF-8'); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-group filter-group-narrow">
        <label class="filter-label">Documents</label>
        <select name="document_status" class="filter-input">
            <option value="">All Documents</option>
            <?php foreach (['pending' => 'Pending', 'complete' => 'Complete', 'verified' => 'Verified', 'failed' => 'Failed'] as $value => $label): ?>
                <option value="<?php echo $value; ?>" <?php echo $document_filter === $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-group filter-group-narrow">
        <label class="filter-label">From Date</label>
        <input type="date" name="date_from" value="<?php echo htmlspecialchars($date_from, ENT_QUOTES, 'UTF-8'); ?>" class="filter-input">
    </div>
    <div class="filter-group filter-group-narrow">
        <label class="filter-label">To Date</label>
        <input type="date" name="date_to" value="<?php echo htmlspecialchars($date_to, ENT_QUOTES, 'UTF-8'); ?>" class="filter-input">
    </div>
    <div class="filter-group filter-group-narrow">
        <label class="filter-label">Min Score</label>
        <input type="number" name="score_min" min="0" max="100" step="0.1" value="<?php echo $score_min === null ? '' : htmlspecialchars((string)$score_min, ENT_QUOTES, 'UTF-8'); ?>" class="filter-input" placeholder="0">
    </div>
    <div class="filter-group filter-group-narrow">
        <label class="filter-label">Max Score</label>
        <input type="number" name="score_max" min="0" max="100" step="0.1" value="<?php echo $score_max === null ? '' : htmlspecialchars((string)$score_max, ENT_QUOTES, 'UTF-8'); ?>" class="filter-input" placeholder="100">
    </div>
    <div class="filter-group filter-group-narrow">
        <label class="filter-label">Per Page</label>
        <select name="per_page" class="filter-input">
            <?php foreach ([25, 50, 100] as $size): ?>
                <option value="<?php echo $size; ?>" <?php echo $per_page === $size ? 'selected' : ''; ?>><?php echo $size; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-actions">
        <button type="submit" class="btn-filter">
            <i class="fas fa-filter me-2"></i>Filter
        </button>
        <button type="button" class="btn-reset" data-admissions-action="reset-filters" title="Reset Filters" aria-label="Reset filters">
            <i class="fas fa-undo-alt"></i>
        </button>
    </div>
</form>
<?php
$admissionFilterControls = ob_get_clean();
renderResponsiveFilterDrawer([
    'id' => 'admissionFilterDrawer',
    'title' => 'Filter admission applications',
    'content' => $admissionFilterControls,
    'active_count' => $admissionActiveFilterCount,
]);
?>
