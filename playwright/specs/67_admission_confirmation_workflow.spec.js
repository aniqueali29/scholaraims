// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_admission_confirmation_fixture.php');
const provisionalAdmissionScript = path.resolve(__dirname, '../../student_management/assets/js/provisional_admission.js');
const admissionVouchersScript = path.resolve(__dirname, '../../student_management/assets/js/admission_form_vouchers.js');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
const prefix = `E2E_ADM_CONF_${Date.now().toString(36).toUpperCase()}`;
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.admin.email, prefix], { encoding: 'utf8' }).trim());
}

function studentsUrl(status) {
  return `student_management/students.php?context=admission&admission_queue=${status==='pending_payment'?'awaiting_payment':''}&status=${encodeURIComponent(status)}&search_roll=${encodeURIComponent(fixture.roll_no)}`;
}

test('Pay at Once hides the tuition installment field', async ({ page }) => {
  await page.setContent(`
    <section data-provisional-admission data-class-sections="{}">
      <select id="provisionalClass"><option value="">Select class</option></select>
      <select id="provisionalSection"></select>
      <div data-provisional-fee-row data-billing-mode="installments">
        <select id="provisionalTuitionBillingMode">
          <option value="installments">Installments</option>
          <option value="one_time">Pay at Once</option>
        </select>
        <div class="fee-plan-col-installments">
          <input id="provisionalInstallments" name="installment_count" value="8" required>
        </div>
      </div>
    </section>
  `);
  await page.addScriptTag({ path: provisionalAdmissionScript });

  const mode = page.locator('#provisionalTuitionBillingMode');
  const field = page.locator('.fee-plan-col-installments');
  const input = page.locator('#provisionalInstallments');
  await mode.selectOption('one_time');
  await expect(field).toBeHidden();
  await expect(input).toBeDisabled();
  await expect(input).not.toHaveAttribute('required', '');

  await mode.selectOption('installments');
  await expect(field).toBeVisible();
  await expect(input).toBeEnabled();
  await expect(input).toHaveAttribute('required', '');
});

test('tuition installment terms are prefilled and recalculate until manually overridden', async ({ page }) => {
  await page.setContent(`
    <section data-provisional-admission data-class-sections="{}">
      <select id="provisionalClass"><option value="">Select class</option></select>
      <select id="provisionalSection"></select>
      <div data-provisional-fee-row data-billing-mode="installments">
        <select id="provisionalTuitionPlan">
          <option value="1" data-amount="40000" selected>Annual Tuition</option>
        </select>
        <select id="provisionalTuitionBillingMode"><option value="installments">Installments</option></select>
        <input id="provisionalInstallments" value="8">
        <input id="provisionalFirstAmount">
        <input id="provisionalRecurringAmount">
      </div>
    </section>
  `);
  await page.addScriptTag({ path: provisionalAdmissionScript });

  await expect(page.locator('#provisionalInstallments')).toHaveValue('8');
  await expect(page.locator('#provisionalFirstAmount')).toHaveValue('5000.00');
  await expect(page.locator('#provisionalRecurringAmount')).toHaveValue('5000.00');

  await page.locator('#provisionalInstallments').fill('10');
  await expect(page.locator('#provisionalFirstAmount')).toHaveValue('4000.00');
  await expect(page.locator('#provisionalRecurringAmount')).toHaveValue('4000.00');

  await page.locator('#provisionalFirstAmount').fill('6000');
  await page.locator('#provisionalInstallments').fill('8');
  await expect(page.locator('#provisionalFirstAmount')).toHaveValue('6000');
  await expect(page.locator('#provisionalRecurringAmount')).toHaveValue('5000.00');
});

test('tuition package selector excludes concession and scholarship records', async ({ page }) => {
  await page.route('**/eligible-plans*', route => route.fulfill({
    contentType: 'application/json',
    body: JSON.stringify({ status: 'success', plans: [
      { id: 1, formatted_label: '[ADM] Admission Package', plan_type: 'admission', total_amount: 20000 },
      { id: 2, formatted_label: '[REG] Tuition Package', plan_type: 'tuition', total_amount: 40000, discount_policies: [
        { id: 10, name: 'Lump-sum Payment 5% (2026-2027)', discount_type: 'percent', discount_value: 5, payment_condition: 'lump_sum', academic_year_no: 1, session_id: 3 },
        { id: 11, name: 'Lump-sum Payment 10% (2026-2027)', discount_type: 'percent', discount_value: 10, payment_condition: 'lump_sum', academic_year_no: 1, session_id: 3 },
        { id: 12, name: 'Lump-sum Payment 15% (2026-2027)', discount_type: 'percent', discount_value: 15, payment_condition: 'lump_sum', academic_year_no: 1, session_id: 3 }
      ] },
      { id: 3, formatted_label: '[QF] Quarter Freeship', plan_type: 'scholarship', total_amount: 30000 }
    ] })
  }));
  await page.setContent(`
    <base href="http://localhost/scholaraims/student_management/">
    <section data-provisional-admission data-class-sections="{}" data-plans-url="eligible-plans" data-session-id="3">
      <select id="provisionalClass"><option value="1st Year" data-academic-year="0" selected>1st Year</option></select>
      <select id="provisionalSection"></select>
      <select id="provisionalTechnology"><option value="1" selected>Program</option></select>
      <select id="provisionalAdmissionPlan" class="provisional-fee-plan-select"></select>
      <div data-provisional-fee-row data-billing-mode="installments">
        <select id="provisionalTuitionPlan" class="provisional-fee-plan-select"></select>
        <select id="provisionalTuitionDiscountPolicy"></select>
        <select id="provisionalTuitionBillingMode"><option value="one_time">Pay at Once</option></select>
        <input id="provisionalInstallments" value="8">
        <input id="provisionalFirstAmount">
        <input id="provisionalRecurringAmount">
      </div>
    </section>
  `);
  await page.addScriptTag({ path: provisionalAdmissionScript });

  await expect(page.locator('#provisionalTuitionPlan option')).toHaveText(['Select tuition package', '[REG] Tuition Package']);
  await expect(page.locator('#provisionalTuitionPlan')).not.toContainText('Freeship');
  await page.locator('#provisionalTuitionPlan').selectOption('2');
  await expect(page.locator('#provisionalTuitionDiscountPolicy option')).toHaveCount(4);
  await expect(page.locator('#provisionalTuitionDiscountPolicy')).toContainText('Lump-sum Payment 10% (2026-2027)');
});

test('reserve seat submit button shows and restores its loader state', async ({ page }) => {
  await page.route('**/provisional_admission.php?ajax=1&modal=1', async route => {
    await new Promise(resolve => setTimeout(resolve, 500));
    await route.abort();
  });
  await page.setContent(`
    <base href="http://localhost/scholaraims/student_management/">
    <style>.spinner-border { display: inline-block; width: 1rem; height: 1rem; }</style>
    <form class="js-provisional-admission-form">
      <button type="submit"><i class="fas fa-file-invoice-dollar"></i> Reserve Seat &amp; Generate Fee Challans</button>
    </form>
  `);
  await page.addScriptTag({ path: admissionVouchersScript });

  const button = page.getByRole('button');
  await button.click();
  await expect(button).toBeDisabled();
  await expect(button).toHaveAttribute('aria-busy', 'true');
  await expect(button.locator('.spinner-border')).toBeVisible();
  await expect(button).toContainText('Processing...');

  await expect(button).toBeEnabled();
  await expect(button).not.toHaveAttribute('aria-busy', 'true');
  await expect(button).toContainText('Reserve Seat & Generate Fee Challans');
});

test('provisional admission validation errors use the shared toast', async ({ page }) => {
  await page.route('**/provisional_admission.php?ajax=1&modal=1', route => route.fulfill({
    contentType: 'text/html',
    body: '<div data-provisional-admission data-result-status="error"><div class="alert alert-danger">Concession requests require a reason of at least 5 characters.</div></div>'
  }));
  await page.setContent(`
    <base href="http://localhost/scholaraims/student_management/">
    <div id="provisionalAdmissionModal"><div data-provisional-modal-body>
      <form class="js-provisional-admission-form"><button type="submit">Submit</button></form>
    </div></div>
    <div id="testToast"></div>
    <script>window.showToast = (message, type) => { document.querySelector('#testToast').textContent = type + ':' + message; };</script>
  `);
  await page.addScriptTag({ path: admissionVouchersScript });

  await page.getByRole('button', { name: 'Submit' }).click();

  await expect(page.locator('#testToast')).toHaveText('danger:Concession requests require a reason of at least 5 characters.');
  await expect(page.locator('#provisionalAdmissionModal .alert-danger')).toHaveCount(0);
});

async function openStudentMenu(page, studentId) {
  const menuToggle = page.locator(`#studentActionsMenu${studentId}`).first();
  await expect(menuToggle).toBeVisible({ timeout: 10000 });
  await menuToggle.click();
}

test.describe('Paid form to final admission workflow', () => {
  test.beforeAll(() => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (credentials.admin?.email && credentials.admin?.password) {
      runFixture('cleanup');
    }
  });

  test('creates a provisional record, collects required fees, completes details, and issues login credentials', async ({ page, browser }) => {
    test.setTimeout(75_000);
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);

    await page.goto(`student_management/admission_form_vouchers.php?q=${encodeURIComponent(fixture.voucher_ref)}`, { waitUntil: 'domcontentloaded' });
    const admissionToggle = page.locator('#sidebarnav a[data-group="admission"]');
    const formVouchersLink = page.locator('#submenu-admission a[data-module="admission_form_vouchers.php"]');
    await expect(admissionToggle).toHaveAttribute('aria-expanded', 'true');
    await expect(formVouchersLink).toHaveClass(/active/);
    const voucherRow = page.locator('tr', { hasText: fixture.voucher_ref });
    await expect(voucherRow).toBeVisible();
    await voucherRow.getByRole('button', { name: /Create (Provisional )?Admission/i }).click();

    const provisionalModal = page.locator('#provisionalAdmissionModal');
    await expect(provisionalModal).toBeVisible();
    await expect(provisionalModal.getByText(fixture.name)).toBeVisible();
    await expect(page).toHaveURL(/\/admission-form-vouchers\?q=/);
    await provisionalModal.locator('#provisionalTechnology').selectOption(String(fixture.technology_id));
    await provisionalModal.locator('#provisionalClass').selectOption(fixture.class_name);
    await provisionalModal.locator('#provisionalSection').selectOption(fixture.section);
    await provisionalModal.locator('#provisionalAdmissionPlan').selectOption(String(fixture.admission_plan_id));
    await provisionalModal.locator('#provisionalTuitionPlan').selectOption(String(fixture.tuition_plan_id));
    await provisionalModal.getByRole('button', { name: /Reserve Seat.*Generate Fee Challans/i }).click();
    await expect(provisionalModal.locator('.alert').first()).toContainText(/Seat reserved and admission fee challans generated/i);
    await expect(provisionalModal.getByText(/PA-\d{2}-\d{6}/)).toBeVisible();
    await expect(page).toHaveURL(/\/admission-form-vouchers\?q=/);
    const printLink = provisionalModal.getByRole('link', { name: /Print Challans/i });
    await expect(printLink).toHaveAttribute('href', /print-bulk-challans\?tokens=/);
    const printResponse = await page.request.get(await printLink.getAttribute('href'));
    expect(printResponse.status()).toBe(200);

    await provisionalModal.locator('.modal-header .btn-close').click();
    await expect(provisionalModal).toBeHidden();
    const pendingVoucherRow = page.locator('tr', { hasText: fixture.voucher_ref });
    await expect(pendingVoucherRow.getByRole('button', { name: /Create (Provisional )?Admission/i })).toHaveCount(0);
    await expect(pendingVoucherRow).toContainText('ADMISSION FEES PENDING');
    await expect(pendingVoucherRow).toContainText('Admission fee');
    await expect(pendingVoucherRow).toContainText(/Tuition (#1|fee)/);
    await expect(pendingVoucherRow.getByRole('link', { name: /Challans/i }).first()).toBeVisible();

    fixture = { ...fixture, ...runFixture('status') };
    expect(fixture.roll_no).toMatch(/^PA-\d{2}-\d{6}$/);
    expect(fixture.username || '').toBe('');

    await page.goto(studentsUrl('pending_payment'), { waitUntil: 'domcontentloaded' });
    await expect(page.getByText(fixture.name)).toBeVisible({ timeout: 10000 });
    await expect(page.getByRole('button', { name: /Awaiting Payments/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /Details Missing/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /Ready to Confirm/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /Confirmed/i })).toBeVisible();

    const pendingCard = page.locator('.student-item', { hasText: fixture.name });
    await expect(pendingCard.locator('.student-payment-due-cell')).toContainText('Admission Fee');
    await expect(pendingCard.locator('.student-payment-due-cell')).toContainText('Tuition #1');
    await expect(pendingCard.locator('.student-hold-until-cell')).toBeVisible();

    await openStudentMenu(page, fixture.student_id);
    await expect(page.getByRole('button', { name: /Confirm Admission/i })).toHaveCount(0);
    await expect(page.getByRole('link', { name: /Uniform Form/i })).toHaveCount(0);
    await expect(page.getByRole('link', { name: /View \/ Print Challans/i })).toHaveAttribute('href', /print-bulk-challans\?tokens=/);
    await page.getByRole('link', { name: /Collect Payment/i }).click();
    await expect(page.locator('#payModal')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#payInvId')).toHaveValue(String(fixture.admission_invoice_id));

    await page.goto(studentsUrl('pending_payment'), { waitUntil: 'domcontentloaded' });

    const premature = await page.evaluate(async (studentId) => {
      const fd = new FormData();
      fd.append('action', 'bulk_status_update');
      fd.append('status_value', 'active');
      fd.append('selected_students[]', String(studentId));
      fd.append('csrf_token', window.currentCsrfToken || document.querySelector('input[name="csrf_token"]')?.value || '');
      const response = await fetch('students.php', {
        method: 'POST',
        body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });
      return response.json();
    }, fixture.student_id);
    expect(premature.status).toBe('error');
    expect(premature.message).toMatch(/before fee collection|Bulk status rewriting is disabled/i);

    const beforeUniform = await page.request.get(`print-uniform-form?student_id=${fixture.student_id}`);
    expect(beforeUniform.status()).toBe(403);

    const paid = runFixture('pay');
    expect(paid.payment.status).toBe('success');
    expect(paid.fixture.student_status).toBe('pending_confirmation');
    expect(paid.fixture.roll_no).not.toMatch(/^PA-/);
    expect(paid.fixture.username || '').toBe('');

    await page.goto(`student_management/admission_form_vouchers.php?q=${encodeURIComponent(fixture.voucher_ref)}`, { waitUntil: 'domcontentloaded' });
    const paidVoucherRow = page.locator('tr', { hasText: fixture.voucher_ref });
    await expect(paidVoucherRow).toContainText('READY TO CONFIRM');
    const continueAdmissionLink = paidVoucherRow.getByRole('link', { name: /Continue/i });
    await expect(continueAdmissionLink).toBeVisible();
    await continueAdmissionLink.click();
    await expect(page.getByRole('button', { name: /Details Missing/i })).toHaveAttribute('aria-pressed', 'true');

    await page.goto(studentsUrl('pending_confirmation'), { waitUntil: 'domcontentloaded' });
    await page.getByRole('button', { name: /Details Missing/i }).click();
    await expect(page.locator('.badge-pro', { hasText: 'Details Missing' })).toBeVisible({ timeout: 10000 });
    const studentCard = page.locator('.student-item', { hasText: paid.fixture.name });
    const readiness = studentCard.locator('.student-missing-details-cell');
    await expect(readiness).toContainText('Payment');
    await expect(readiness).toContainText('Personal Info');
    await expect(readiness).toContainText('Academic');
    await expect(readiness).not.toContainText('Documents');

    const afterPaymentUniform = await page.request.get(`print-uniform-form?student_id=${fixture.student_id}`);
    expect(afterPaymentUniform.status()).toBe(200);

    await openStudentMenu(page, fixture.student_id);
    await expect(page.getByRole('link', { name: /Uniform Form/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /Confirm Admission/i })).toBeDisabled();
    await page.getByRole('button', { name: /Complete (Missing|Admission) Details/i }).click();
    await expect(page.locator('#editStudentModal')).toBeVisible();
    await expect(page.locator('#editStudentModal').getByRole('link', { name: 'Add more locations from here' })).toHaveAttribute('href', 'admission-locations');
    await expect(page.locator('#edit_email_availability')).toContainText('Email is available.');
    await expect(page.locator('#editStudentModal')).toContainText('Personal Details');
    await expect(page.locator('#editStudentModal')).toContainText('Father / Guardian Details');
    await expect(page.locator('#editStudentModal')).toContainText('Academic Placement & Enrollment');
    await expect(page.locator('#editStudentModal')).toContainText('Previous Academic Record');
    await expect(page.locator('#editStudentModal')).toContainText('Documents Submitted');
    await expect(page.getByLabel('Upload Photo')).toHaveCount(1);
    await expect(page.getByRole('button', { name: /Live Photo/i })).toBeVisible();
    const placementTopRow = await Promise.all([
      '#edit_admission_form_no', '#edit_session_id', '#edit_department_id', '#edit_technology_id'
    ].map(async selector => (await page.locator(selector).boundingBox()).y));
    expect(Math.max(...placementTopRow) - Math.min(...placementTopRow)).toBeLessThan(8);
    expect((await page.locator('#edit_roll_no').boundingBox()).y).toBeGreaterThan(Math.max(...placementTopRow));
    await page.locator('#edit_shift').selectOption('Evening');
    await expect(page.locator('#edit_roll_no')).not.toHaveValue(paid.fixture.roll_no);
    await expect(page.locator('#edit_roll_no')).not.toHaveValue('');
    const updatedPlacementRollPreview = await page.locator('#edit_roll_no').inputValue();
    await page.locator('#edit_gender').selectOption('Female');
    await page.locator('#edit_dob').fill('2005-04-12');
    await page.locator('#edit_cnic').fill('12345-6789012-3');
    await page.locator('#edit_parent_phone').fill('03007654321');
    await page.locator('#edit_nationality').fill('Pakistani');
    await page.locator('#edit_place_of_birth').fill('Karachi');
    await page.locator('#edit_permanent_address').fill('E2E Permanent Address');
    await page.locator('#edit_skip_previous_academic').uncheck();
    await page.locator('#edit_ssc_exam_passed_choice').selectOption('Other');
    await page.locator('#edit_ssc_exam_passed_other').fill('SSC');
    await page.locator('#edit_ssc_board').selectOption('Matric');
    await page.locator('#edit_ssc_roll_no').fill('SSC-12345');
    await page.locator('#edit_ssc_passing_year').fill('2024');
    await page.locator('#edit_ssc_marks_obtained').fill('850');
    await page.locator('#edit_ssc_total_marks').fill('1100');
    await expect(page.locator('#edit_ssc_grade')).toHaveValue('77.27');
    await page.locator('#edit_ssc_letter_grade').selectOption('A+');
    await page.locator('#edit_docs_marks_sheet').check();
    await page.locator('#edit_docs_cnic_bform').check();
    await page.getByRole('button', { name: /Save Admission Details/i }).click();
    await expect(page.locator('.toast:has-text("updated")')).toBeVisible({ timeout: 10000 });
    const completedProfile = runFixture('status');
    expect(completedProfile.roll_no).toBe(updatedPlacementRollPreview);
    expect(completedProfile).toMatchObject({
      gender: 'Female',
      dob: '2005-04-12',
      cnic: '12345-6789012-3',
      parent_phone: '+923007654321',
      nationality: 'Pakistani',
      place_of_birth: 'Karachi',
      permanent_address: 'E2E Permanent Address',
      previous_academic_record_status: 'complete',
      ssc_exam_passed: 'SSC',
      ssc_board: 'Matric',
      ssc_roll_no: 'SSC-12345',
      ssc_passing_year: '2024',
      ssc_marks_obtained: '850',
      ssc_total_marks: '1100',
      ssc_grade: '77.27',
      ssc_letter_grade: 'A+',
      docs_marks_sheet: 1,
      docs_cnic_bform: 1,
    });

    await page.goto(studentsUrl('pending_confirmation'), { waitUntil: 'domcontentloaded' });
    const readyFilterResponse = page.waitForResponse(res => res.url().includes('students.php') && res.url().includes('admission_queue=ready'));
    await page.getByRole('button', { name: /Ready to Confirm/i }).click();
    await readyFilterResponse;
    await expect(page.locator('.badge-pro', { hasText: 'Ready to Confirm' })).toBeVisible();
    await openStudentMenu(page, fixture.student_id);
    await expect(page.getByRole('button', { name: /Confirm Admission/i })).toBeEnabled();
    await page.getByRole('button', { name: /Confirm Admission/i }).click();
    await expect(page.locator('#smartConfirmModal')).toBeVisible({ timeout: 8000 });
    await page.locator('#smartConfirmBtn').click();

    await expect(page.locator('.toast:has-text("Admission confirmed")')).toBeVisible({ timeout: 10000 });
    await expect.poll(() => runFixture('status').student_status).toBe('active');

    const confirmed = runFixture('status');
    expect(confirmed.admission_status).toBe('active');
    expect(confirmed.roll_no).toBe(completedProfile.roll_no);
    expect(confirmed.history.map(row => row.action_type)).toEqual(expect.arrayContaining(['provisional_admission', 'payment_confirmed', 'confirm_admission']));

    await page.goto(`student_management/students.php?context=admission&status=active&search_roll=${encodeURIComponent(confirmed.roll_no)}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-item', { hasText: confirmed.roll_no })).toBeVisible({ timeout: 10000 });
  });
});
