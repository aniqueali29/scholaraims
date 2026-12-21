// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Admission fee workflow toasts', () => {
  test.beforeEach(async ({ page }) => {
    if (!credentials.admin?.email || !credentials.admin?.password) {
      test.skip(true, 'SKIPPED: Admin credentials not configured in .env.e2e');
      return;
    }
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('Admission form fee create and collect use centralized toast notifications', async ({ page }) => {
    const unique = `E2E Toast Voucher ${Date.now()}`;

    await page.goto('student_management/index.php?module=admission_form_vouchers.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.sa-page-title:has-text("Admission Intake")')).toBeVisible({ timeout: 10000 });

    await page.locator('[data-bs-target="#issueFormVoucherModal"]:visible').click();
    const createModal = page.locator('#issueFormVoucherModal');
    await expect(createModal).toBeVisible({ timeout: 5000 });

    const createForm = createModal.locator('form');
    await createForm.locator('input[name="candidate_name"]').fill(unique);
    await createForm.locator('input[name="father_name"]').fill('E2E Toast Father');
    await createForm.locator('input[name="phone"]').fill('03001234567');
    await createForm.locator('input[name="email"]').fill(`toast_${Date.now()}@example.invalid`);

    const program = createForm.locator('select[name="technology_id"]');
    if (await program.isVisible().catch(() => false)) {
      const values = await program.locator('option').evaluateAll(options =>
        options.map(option => option.getAttribute('value') || '').filter(Boolean)
      );
      if (values.length > 0) {
        await program.selectOption(values[0]);
      }
    }

    await createForm.locator('button[type="submit"]').click();

    await expect(page.locator('.toast:has-text("Admission form voucher created")')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('.sa-module-page > .alert.alert-success, .sa-module-page > .alert.alert-danger')).toHaveCount(0);

    const row = page.locator('tr', { hasText: unique }).first();
    await expect(row).toBeVisible({ timeout: 10000 });
    const rowText = await row.innerText();
    const match = rowText.match(/V-\d{5,}/);
    expect(match, `Voucher reference missing from row: ${rowText}`).not.toBeNull();
    const voucherRef = match[0];

    await page.evaluate(() => { window.__admissionSpaMarker = 'still-here'; });
    await page.getByRole('link', { name: /Collect Fees/ }).click();
    await expect(page.getByRole('heading', { name: /Collect Fees$/ })).toBeVisible({ timeout: 10000 });
    await expect.poll(() => page.evaluate(() => window.__admissionSpaMarker || null)).toBe('still-here');

    await page.locator('input[name="ref"]').fill(voucherRef);
    await page.getByRole('button', { name: /find fee/i }).click();
    await expect(page.getByRole('heading', { name: /Collect Fees$/ })).toBeVisible({ timeout: 10000 });
    await expect(page.getByRole('link', { name: /all invoices/i })).toHaveCount(0);
    await expect(page.locator('.sa-module-page > .alert.alert-success, .sa-module-page > .alert.alert-danger')).toHaveCount(0);

    await page.locator('select[name="method"]:visible').selectOption({ label: 'Cash' });
    await page.getByRole('button', { name: /collect payment/i }).click();

    await expect(page.locator('.toast:has-text("Voucher marked as paid")')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('.sa-module-page > .alert.alert-success, .sa-module-page > .alert.alert-danger')).toHaveCount(0);
    await expect(page.locator('.sa-module-page .badge:has-text("PAID")')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('text=This form voucher is paid.')).toHaveCount(0);

    await page.goto(`student_management/index.php?module=admission_form_vouchers.php&q=${encodeURIComponent(voucherRef)}`, { waitUntil: 'domcontentloaded' });
    const paidRow = page.locator('tr', { hasText: voucherRef }).first();
    await expect(paidRow).toBeVisible({ timeout: 10000 });
    await expect(paidRow).toContainText(/Paid \d{2}-[A-Z][a-z]{2}-\d{4}/);
  });

  test('Legacy Add Student route cannot bypass the provisional workflow', async ({ page }) => {
    await page.goto('student_management/index.php?module=student_create.php', { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/admission-form-vouchers|admission_form_vouchers\.php/, { timeout: 10000 });
    await expect(page.locator('#createStudentForm')).toHaveCount(0);
  });
});
