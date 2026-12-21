<section class="rn-card p-3 p-md-4 mb-4" id="academicShifts" data-revision="<?= AcademicShiftService::revision($shiftCatalog) ?>">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h2 class="fw-bold fs-5 mb-0">Academic shifts <span class="badge rounded-pill bg-primary-subtle text-primary ms-2" id="shiftCount"><?= count($activeShifts) ?> active</span></h2>
        <?php if ($canManageShifts): ?>
        <button type="button" class="btn btn-primary rounded-pill px-3" id="addShift"><i class="ti ti-plus" aria-hidden="true"></i> Add shift</button>
        <?php endif; ?>
    </div>
    <p class="text-muted mt-2 mb-3"><?= $canManageShifts ? 'Active shifts appear in admissions and roll number settings. Deactivate a shift to keep its history.' : 'Institution-wide academic access is required to edit shifts.' ?></p>
    <div class="table-responsive">
        <table class="table align-middle mb-0 rn-shifts">
            <thead class="table-light"><tr><th>Shift name</th><th>Code</th>
                <?php if ($canManageShifts): ?><th>Students</th><?php endif; ?>
                <th>Status</th>
                <?php if ($canManageShifts): ?><th class="text-end">Actions</th><?php endif; ?>
            </tr></thead>
            <tbody id="shiftRows">
            <?php foreach ($shiftCatalog as $name => $row): ?>
                <tr>
                    <th scope="row"><?= htmlspecialchars($name) ?></th>
                    <td><span class="badge bg-primary-subtle text-primary"><?= htmlspecialchars($row['code']) ?></span></td>
                    <?php if ($canManageShifts): ?>
                    <td data-students><?= (int)($shiftStudentCounts[strtolower($name)] ?? 0) ?></td>
                    <?php endif; ?>
                    <td><label class="form-check form-switch mb-0">
                        <input type="checkbox" role="switch" class="form-check-input" aria-label="Active shift <?= htmlspecialchars($name) ?>" <?= $row['active'] ? 'checked' : '' ?> <?= $canManageShifts ? '' : 'disabled' ?>>
                        <span><?= $row['active'] ? 'Active' : 'Inactive' ?></span>
                    </label></td>
                    <?php if ($canManageShifts): ?>
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-edit>Edit</button>
                        <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none" data-delete>Delete</button>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php if ($canManageShifts): ?>
<div class="modal fade" id="shiftEditor" tabindex="-1" aria-labelledby="shiftTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content rounded-4 border-0" novalidate>
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="shiftTitle">Add shift</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="shiftName">Shift name</label>
                <input class="form-control mb-3" id="shiftName" maxlength="20" required placeholder="Afternoon">
                <label class="form-label" for="shiftCode">Code</label>
                <input class="form-control text-uppercase" id="shiftCode" maxlength="20" required placeholder="A">
                <p class="form-text">Changing a code affects future roll numbers and may start a new sequence.</p>
                <label class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="shiftActive"> Active</label>
                <div class="text-danger small" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light rounded-pill" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill">Save shift</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
