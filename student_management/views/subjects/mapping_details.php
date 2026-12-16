<fieldset class="col-12">
    <legend class="fs-6 fw-semibold mb-1">Teaching details</legend>
    <p class="small text-muted mb-2">These values apply only to this program, class and section.</p>
    <div class="row g-2">
        <label class="col-6 col-lg-3">Code
            <input name="code" class="form-control text-uppercase" maxlength="20" pattern="[A-Za-z0-9 \/\-]+" placeholder="Optional">
        </label>
        <label class="col-6 col-lg-3">Type
            <select name="subject_type" class="form-select">
                <option value="theory">Theory</option>
                <option value="practical">Practical</option>
                <option value="both">Both</option>
            </select>
        </label>
        <label class="col-6 col-lg-3">Credit hours
            <input name="credit_hours" class="form-control" type="number" min="1" max="20" placeholder="Optional">
        </label>
        <label class="col-6 col-lg-3">Periods/week
            <input name="weekly_periods" class="form-control" type="number" min="1" max="30" placeholder="Optional">
        </label>
    </div>
</fieldset>
