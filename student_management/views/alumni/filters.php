<?php
$selected = static fn(string $key, string|int $value): string => (string)($filters[$key] ?? '') === (string)$value ? ' selected' : '';
?>
<form class="alumni-filter-bar" id="alumniFilters" method="get" action="alumni.php">
    <div class="alumni-filter-primary">
        <label class="alumni-search-box">
            <span class="visually-hidden">Search alumni</span>
            <i class="fas fa-search" aria-hidden="true"></i>
            <input name="search" type="search" value="<?= htmlspecialchars((string)$filters['search'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Search name, roll number or username">
        </label>
        <select name="year" aria-label="Graduation year"><option value="">All years</option><?php foreach ($filterOptions['years'] as $year): ?><option value="<?= (int)$year ?>"<?= $selected('year', $year) ?>><?= (int)$year ?></option><?php endforeach; ?></select>
        <select name="technology" aria-label="Program"><option value="">All programs</option><?php foreach ($filterOptions['technologies'] as $tech): ?><option value="<?= (int)$tech['id'] ?>"<?= $selected('technology', $tech['id']) ?>><?= htmlspecialchars((string)$tech['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select>
        <select name="class" aria-label="Final class"><option value="">All classes</option><?php foreach ($filterOptions['classes'] as $class): ?><option value="<?= htmlspecialchars($class, ENT_QUOTES, 'UTF-8') ?>"<?= $selected('class', $class) ?>><?= htmlspecialchars($class, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select>
        <select name="entry_route" aria-label="Entry route"><option value="">All routes</option><option value="regular"<?= $selected('entry_route', 'regular') ?>>Regular</option><option value="direct_2nd_year"<?= $selected('entry_route', 'direct_2nd_year') ?>>Direct 2nd Year</option><option value="transfer"<?= $selected('entry_route', 'transfer') ?>>Transfer</option><option value="readmission"<?= $selected('entry_route', 'readmission') ?>>Re-admission</option></select>
    </div>
    <div class="alumni-filter-secondary">
        <select name="relationship" aria-label="Current relationship"><option value="">All relationships</option><option value="alumni_only"<?= $selected('relationship', 'alumni_only') ?>>Alumni only</option><option value="current_student"<?= $selected('relationship', 'current_student') ?>>Currently re-admitted</option></select>
        <select name="quality" aria-label="Data quality"><option value="">All quality states</option><option value="verified"<?= $selected('quality', 'verified') ?>>Verified</option><option value="needs_review"<?= $selected('quality', 'needs_review') ?>>Needs review</option></select>
        <select name="limit" aria-label="Records per page"><option value="12"<?= $selected('limit', 12) ?>>12 / page</option><option value="24"<?= $selected('limit', 24) ?>>24 / page</option><option value="48"<?= $selected('limit', 48) ?>>48 / page</option><option value="96"<?= $selected('limit', 96) ?>>96 / page</option></select>
        <div class="alumni-filter-actions">
            <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-2"></i>Apply</button>
            <a href="alumni.php" data-module="alumni.php" class="btn btn-light border"><i class="fas fa-rotate-left me-2"></i>Reset</a>
        </div>
    </div>
</form>
