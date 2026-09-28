// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_admission_confirmation_fixture.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
const prefix = `E2E_ADM_CONF_${Date.now().toString(36).toUpperCase()}`;
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.admin.email, prefix], { encoding: 'utf8' }).trim());
}

function studentsUrl(status) {
  return `student_management/students.php?status=${encodeURIComponent(status)}&search_roll=${encodeURIComponent(fixture.roll_no)}`;
}

async function openStudentMenu(page, studentId) {
  const menuToggle = page.locator(`#studentActionsMenu${studentId}`).first();
  await expect(menuToggle).toBeVisible({ timeout: 10000 });
  await menuToggle.click();
}

test.describe('Admission payment to final confirmation workflow', () => {
  test.beforeAll(() => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (credentials.admin?.email && credentials.admin?.password) {
      runFixture('cleanup');
    }
  });

  test('requires fee payment before final admission confirmation and uniform form printing', async ({ page }) => {
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);

    await page.goto(studentsUrl('pending_payment'), { waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('networkidle').catch(() => {});
    await expect(page.getByText(fixture.name)).toBeVisible({ timeout: 10000 });

    await openStudentMenu(page, fixture.student_id);
    await expect(page.getByRole('button', { name: /Confirm Admission/i })).toHaveCount(0);
    await expect(page.getByRole('link', { name: /Uniform Form/i })).toHaveCount(0);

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
    expect(premature.message).toMatch(/before fee collection/i);

    const beforeUniform = await page.request.get(`print-uniform-form?student_id=${fixture.student_id}`);
    expect(beforeUniform.status()).toBe(403);

    const paid = runFixture('pay');
    expect(paid.payment.status).toBe('success');
    expect(paid.fixture.student_status).toBe('pending_confirmation');
    expect(Number(paid.fixture.blocked)).toBe(1);

    await page.goto(studentsUrl('pending_confirmation'), { waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('networkidle').catch(() => {});
    await expect(page.locator('.badge-pro', { hasText: 'PENDING CONFIRMATION' })).toBeVisible({ timeout: 10000 });

    const afterPaymentUniform = await page.request.get(`print-uniform-form?student_id=${fixture.student_id}`);
    expect(afterPaymentUniform.status()).toBe(200);

    await openStudentMenu(page, fixture.student_id);
    await expect(page.getByRole('link', { name: /Uniform Form/i })).toBeVisible();
    await page.getByRole('button', { name: /Confirm Admission/i }).click();
    await expect(page.locator('#smartConfirmModal')).toBeVisible({ timeout: 8000 });
    await page.locator('#smartConfirmBtn').click();

    await expect(page.locator('.toast:has-text("Admission confirmed")')).toBeVisible({ timeout: 10000 });
    await expect.poll(() => runFixture('status').student_status).toBe('active');

    const confirmed = runFixture('status');
    expect(Number(confirmed.blocked)).toBe(0);
    expect(confirmed.admission_status).toBe('active');
    expect(confirmed.history.map(row => row.action_type)).toEqual(expect.arrayContaining(['payment_confirmed', 'confirm_admission']));
  });
});
