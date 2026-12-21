<section class="rn-card p-3 p-md-4 mb-4">
    <h2 class="fw-bold fs-5">Academic shifts <span class="badge rounded-pill bg-primary-subtle text-primary ms-2" id="shiftCount"><?= count(array_filter($shiftCatalog, fn($row) => $row['active'])) ?> active</span></h2>
    <p class="text-muted mt-3">Active shifts appear in admissions and roll number settings. Disable an old shift to keep its records. Changing a code affects future roll numbers and may start a new sequence.</p>
    <?php if (!$canManageShifts): ?><p class="small text-muted">Institution-wide academic access is required to edit shifts.</p><?php endif; ?>
    <form id="academicShifts">
        <fieldset <?= $canManageShifts ? '' : 'disabled' ?>>
        <div id="shiftRows">
        <?php foreach ($shiftCatalog as $name => $row): ?>
            <div class="row g-2 align-items-center mb-2">
                <label class="col-6 col-md-5">Shift name<input class="form-control" data-field="name" readonly value="<?= htmlspecialchars($name) ?>"></label>
                <label class="col-3">Code<input class="form-control" data-field="code" maxlength="20" required value="<?= htmlspecialchars($row['code']) ?>"></label>
                <label class="col-auto"><input class="form-check-input" type="checkbox" data-field="active" <?= $row['active'] ? 'checked' : '' ?>> Active</label>
            </div>
        <?php endforeach; ?>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <button type="button" class="btn btn-outline-primary rounded-pill" id="addShift">+ Add shift</button>
            <button type="submit" class="btn btn-primary rounded-pill">Save shifts</button>
        </div>
        </fieldset>
    </form>
</section>
