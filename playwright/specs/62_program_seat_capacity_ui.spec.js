// @ts-check
'use strict';
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_seat_capacity_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
const prefix = `CAP${Date.now().toString(36).toUpperCase()}`;
let fixture;

function runFixture(action, extraArgs = []) {
  const args = [fixtureScript, action, credentials.admin.email, prefix, ...extraArgs];
  return JSON.parse(execFileSync(phpBinary, args, { encoding: 'utf8' }).trim());
}

test.describe('Feature: Program Seat Capacity Enforcement & Live UI Tracking', () => {
  test.beforeAll(() => {
    if (!credentials.admin.email || !credentials.admin.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (!credentials.admin.email || !credentials.admin.password) return;
    runFixture('cleanup');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 62.01 — Departments UI: Capacity Badges and Edit Modal Binding
  // ──────────────────────────────────────────────────────────────────────────
  test('62.01: Program card renders occupancy/capacity and Edit modal accurately populates capacity', async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
    const errorMonitor = new ErrorMonitor(page);
    errorMonitor.ignoreUrls(/dashboard_home\.php/i);

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    // Navigate to Departments module via SPA router
    await page.evaluate(async () => {
      if (typeof window['loadModule'] === 'function') {
        await window['loadModule']('departments.php');
      }
    });

    const moduleContainer = page.locator('.dept-card, .dept-card-horizontal, .page-header, #module-content');
    await expect(moduleContainer.first()).toBeVisible({ timeout: 15000 });

    // Locate our test program card / pill
    const techPill = page.locator(`.tech-pill:has-text("${fixture.techName}")`).first();
    await expect(techPill).toBeVisible({ timeout: 10000 });

    // Verify capacity badge text "0 / 1 seats · 1 available"
    await expect(techPill.locator('.program-years dt')).toHaveText(['Year 1', 'Year 2', 'Year 3']);
    await expect(techPill.locator('.program-years dd')).toHaveText(['0', '0', '0']);
    await expect(techPill).toContainText('Annual intake');
    const capBadge = techPill.locator('.tech-capacity-badge');
    await expect(capBadge).toBeVisible();
    await expect(capBadge).toContainText('0 / 1 seats');
    await expect(capBadge).toContainText('1 available');
    expect(await techPill.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);

    // Click Edit Technology button (.js-open-edit-tech)
    await techPill.locator('.btn-action-dim').click();
    const editBtn = techPill.locator('.js-open-edit-tech');
    await editBtn.click();

    // Verify Edit Modal is open and capacity input has the value '1'
    const editModal = page.locator('#editTechModal');
    await expect(editModal).toBeVisible({ timeout: 5000 });

    const capInput = editModal.locator('#editTechSeatCapacity');
    await expect(capInput).toBeVisible();
    await expect(capInput).toHaveValue('1');

    // Close the modal
    const closeBtn = editModal.locator('.btn-close, button:has-text("Cancel")').first();
    await closeBtn.click();
    await expect(editModal).not.toBeVisible({ timeout: 5000 });

    errorMonitor.assertNoErrors('62.01 Departments Capacity UI');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 62.02 — Direct registration is retired in favor of provisional admissions
  // ──────────────────────────────────────────────────────────────────────────
  test('62.02: Add Student route redirects to the paid-voucher admission workflow', async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
    const errorMonitor = new ErrorMonitor(page);
    errorMonitor.ignoreUrls(/dashboard_home\.php/i);

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    await page.goto('student_management/index.php?module=student_create.php', { waitUntil: 'domcontentloaded' });

    await expect(page).toHaveURL(/admission-form-vouchers|admission_form_vouchers\.php/, { timeout: 10000 });
    await expect(page.locator('#createStudentForm')).toHaveCount(0);
    await expect(page.getByText(/Admission Intake/i).first()).toBeVisible({ timeout: 10000 });

    errorMonitor.assertNoErrors('62.02 Direct Student Registration Guard');
  });

  test('62.03: Archive and restore a program across SPA refreshes', async ({page}) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
    await page.evaluate(() => window.loadModule('departments.php'));
    const pill = page.locator('.tech-pill').filter({hasText:fixture.techName});
    await pill.locator('.btn-action-dim').click();
    const archive = pill.locator('[data-action="archive_technology"]');
    const id = await archive.getAttribute('data-id');
    await archive.click();
    await page.locator('#smartConfirmModal #smartConfirmBtn').click();
    await expect(pill).toHaveCount(0);
    await page.locator('.program-archive summary').click();
    const restore = page.locator(`.program-archive [data-action="restore_technology"][data-id="${id}"]`);
    await restore.click();
    await page.locator('#smartConfirmModal #smartConfirmBtn').click();
    await expect(pill).toBeVisible();
    await expect(restore).toHaveCount(0);
    await expect(pill.locator('.tech-capacity-badge')).toContainText('1 available');
  });
});
