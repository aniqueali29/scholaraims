<?php
$positionFilters = $student_position_filters ?? [];
$positionTechnologies = $student_position_filter_options['technologies'] ?? $available_technologies ?? [];
$positionClasses = $student_position_filter_options['classes'] ?? $class_year_options ?? [];
$positionShifts = $student_position_filter_options['shifts'] ?? [];
?>
<div class="col-12 col-sm-6 col-lg-2">
    <label class="report-filter-label" for="positionSession">Session</label>
    <select class="form-select report-form-control" id="positionSession" name="session_id">
        <?php include __DIR__ . '/session_options.php'; ?>
    </select>
</div>
<div class="col-12 col-sm-6 col-lg-2">
    <label class="report-filter-label" for="positionDateBasis">Date basis</label>
    <select class="form-select report-form-control" id="positionDateBasis" name="position_date_basis">
        <?php foreach (['received' => 'Payment received date', 'issue' => 'Invoice issue date', 'due' => 'Invoice due date'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($positionFilters['date_basis'] ?? 'received') === $value ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="col-12 col-sm-6 col-lg-2">
    <label class="report-filter-label" for="positionStartDate">From</label>
    <input class="form-control report-form-control" type="date" id="positionStartDate" name="position_start_date" value="<?= htmlspecialchars($positionFilters['start_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
</div>
<div class="col-12 col-sm-6 col-lg-2">
    <label class="report-filter-label" for="positionEndDate">To</label>
    <input class="form-control report-form-control" type="date" id="positionEndDate" name="position_end_date" value="<?= htmlspecialchars($positionFilters['end_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
</div>
<div class="col-12 col-sm-6 col-lg-2">
    <label class="report-filter-label" for="positionTechnology">Program</label>
    <select class="form-select report-form-control" id="positionTechnology" name="position_technology_id">
        <option value="0">All programs</option>
        <?php foreach ($positionTechnologies as $technology): ?>
            <option value="<?= (int)$technology['id'] ?>" <?= (int)($positionFilters['technology_id'] ?? 0) === (int)$technology['id'] ? 'selected' : '' ?>><?= htmlspecialchars($technology['name'], ENT_QUOTES, 'UTF-8') ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="col-12 col-sm-6 col-lg-2">
    <label class="report-filter-label" for="positionYear">Academic year</label>
    <select class="form-select report-form-control" id="positionYear" name="position_academic_year">
        <?php $selected_class_year = $positionFilters['academic_year'] ?? 'all'; $class_year_options = $positionClasses; include __DIR__ . '/class_year_options.php'; ?>
    </select>
</div>
<div class="col-12 col-sm-6 col-lg-2">
    <label class="report-filter-label" for="positionShift">Shift</label>
    <select class="form-select report-form-control" id="positionShift" name="position_shift">
        <?php foreach (array_merge(['all'], $positionShifts) as $value): $label = $value === 'all' ? 'All shifts' : $value; ?>
            <option value="<?= $value ?>" <?= ($positionFilters['shift'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
    </select>
</div>

