// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_admission_confirmation_fixture.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';

function runFixture(action, prefix) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.admin.email, prefix], { encoding: 'utf8' }).trim());
}

test('Admission Intake separates form payment from provisional admission payment stage', async ({ page }) => {
  test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
  test.setTimeout(90_000);

  const prefix = `E2E_INTAKE_STAGE_${Date.now().toString(36).toUpperCase()}`;
  let fixture;
  try {
    fixture = runFixture('setup', prefix);
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
    await page.setViewportSize({ width: 1900, height: 900 });
    await page.goto(`student_management/admission_form_vouchers.php?q=${encodeURIComponent(fixture.voucher_ref)}`, { waitUntil: 'domcontentloaded' });

    await expect(page.locator('.admission-intake-stage-nav')).toBeVisible();
    await expect(page.getByRole('link', { name: /All Records 1/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /Apply Filters/i })).toBeVisible();
    const filterGeometry = await page.locator('.admission-intake-filters').evaluate((form) => {
      const primaryFields = [...form.querySelectorAll('.admission-intake-filter:not(.admission-intake-filter-search)')].map((element) => element.getBoundingClientRect());
      const search = form.querySelector('.admission-intake-filter-search')?.getBoundingClientRect();
      const searchInput = form.querySelector('.admission-intake-filter-search .form-control')?.getBoundingClientRect();
      const actions = form.querySelector('.admission-intake-filter-actions')?.getBoundingClientRect();
      const formRect = form.getBoundingClientRect();
      return {
        primaryFieldTops: primaryFields.map((box) => Math.round(box.top)),
        primaryFieldBottom: Math.max(...primaryFields.map((box) => box.bottom)),
        searchTop: search?.top || 0,
        searchInputBottom: searchInput?.bottom || 0,
        actionsTop: actions?.top || 0,
        actionsBottom: actions?.bottom || 0,
        actionsRight: actions?.right || 0,
        formRight: formRect.right,
      };
    });
    expect(new Set(filterGeometry.primaryFieldTops).size).toBe(1);
    expect(filterGeometry.searchTop).toBeGreaterThan(filterGeometry.primaryFieldBottom);
    expect(filterGeometry.actionsTop).toBeGreaterThan(filterGeometry.primaryFieldBottom);
    expect(Math.abs(filterGeometry.searchInputBottom - filterGeometry.actionsBottom)).toBeLessThanOrEqual(2);
    expect(Math.abs(filterGeometry.actionsRight - filterGeometry.formRight)).toBeLessThanOrEqual(2);

    const initialRow = page.locator('tr', { hasText: fixture.voucher_ref });
    await initialRow.getByRole('button', { name: /Create (Provisional )?Admission/i }).click();
    const modal = page.locator('#provisionalAdmissionModal');
    await expect(modal).toBeVisible();
    await modal.locator('#provisionalTechnology').selectOption(String(fixture.technology_id));
    await modal.locator('#provisionalClass').selectOption(fixture.class_name);
    await modal.locator('#provisionalSection').selectOption(fixture.section);
    await modal.locator('#provisionalAdmissionPlan').selectOption(String(fixture.admission_plan_id));
    await modal.locator('#provisionalTuitionPlan').selectOption(String(fixture.tuition_plan_id));
    await modal.getByRole('button', { name: /Reserve Seat.*Generate Fee Challans/i }).click();
    await expect(modal.locator('.alert').first()).toContainText(/Seat reserved and admission fee challans generated/i);
    await modal.locator('.modal-header .btn-close').click();

    const pendingRow = page.locator('tr', { hasText: fixture.voucher_ref });
    await expect(pendingRow).toContainText('Rs. 1,000.00');
    await expect(pendingRow).toContainText('PAID');
    await expect(pendingRow).toContainText('ADMISSION FEES PENDING');
    await expect(pendingRow).toContainText('Admission fee');
    await expect(pendingRow).toContainText(/First tuition installment|Tuition fee/);
    await expect(pendingRow).toContainText('Seat hold until');
    await expect(pendingRow.getByRole('link', { name: /Challans/i }).first()).toBeVisible();
    await pendingRow.getByRole('button', { name: /More actions/i }).click();
    await expect(pendingRow.getByRole('link', { name: /Open Admission/i })).toBeVisible();
    await expect(pendingRow.getByRole('link', { name: /Print Original Form/i })).toBeVisible();

    fixture = { ...fixture, ...runFixture('status', prefix) };
    const paid = runFixture('pay', prefix);
    expect(paid.payment.status).toBe('success');
    await page.goto(`student_management/admission_form_vouchers.php?q=${encodeURIComponent(fixture.voucher_ref)}`, { waitUntil: 'domcontentloaded' });

    const paidRow = page.locator('tr', { hasText: fixture.voucher_ref });
    await expect(paidRow).toContainText('READY TO CONFIRM');
    await expect(paidRow).toContainText('Continue admission details and final confirmation.');
    await expect(paidRow.getByRole('link', { name: /Continue/i })).toBeVisible();
    await paidRow.getByRole('button', { name: /More actions/i }).click();
    await expect(paidRow.getByRole('link', { name: /View Fee Challans/i })).toBeVisible();
  } finally {
    if (fixture) {
      runFixture('cleanup', prefix);
    }
  }
});
