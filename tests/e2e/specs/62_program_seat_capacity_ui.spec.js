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
    const capBadge = techPill.locator('.tech-capacity-badge');
    await expect(capBadge).toBeVisible();
    await expect(capBadge).toContainText('0 / 1 seats');
    await expect(capBadge).toContainText('1 available');

    // Click Edit Technology button (.js-open-edit-tech)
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
  // 62.02 — Direct Student Registration: Live Feedback, Capacity Guard & Override
  // ──────────────────────────────────────────────────────────────────────────
  test('62.02: Add Student page displays live capacity, disables registration on full, and enables controlled override', async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
    const errorMonitor = new ErrorMonitor(page);
    errorMonitor.ignoreUrls(/dashboard_home\.php/i);

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    // 1. Navigate to Add Student page via SPA router
    await page.evaluate(async () => {
      if (typeof window['loadModule'] === 'function') {
        await window['loadModule']('student_create.php');
      }
    });

    const form = page.locator('#createStudentForm');
    await expect(form).toBeVisible({ timeout: 15000 });

    // Select Academic Session and our Test Program
    const sessSelect = page.locator('#create_session_id');
    if (await sessSelect.isVisible().catch(() => false)) {
      await sessSelect.selectOption(String(fixture.sessionId));
    }

    const techSelect = page.locator('#create_technology_id');
    await expect(techSelect).toBeVisible();
    await techSelect.selectOption(String(fixture.techId));

    // Wait for AJAX capacity check response
    const feedbackBox = page.locator('#techCapacityFeedback');
    await expect(feedbackBox).toBeVisible({ timeout: 10000 });

    // Capacity is 1 and occupancy is 0 -> should show "0 / 1 seats filled · 1 remaining (Near Full)"
    await expect(feedbackBox).toContainText('0 / 1 seats filled');
    await expect(feedbackBox).toContainText('1 remaining');

    // Submit button should NOT be disabled
    const submitBtn = page.locator('#btnSubmitStudent');
    await expect(submitBtn).toBeEnabled();

    // 2. Fill the seat using fixture (simulating another student taking the only seat)
    runFixture('fill_seat', [String(fixture.techId), String(fixture.sessionId)]);

    // Re-trigger capacity check by changing selection or re-selecting
    await techSelect.selectOption('');
    await techSelect.selectOption(String(fixture.techId));

    // Wait for updated full-capacity feedback
    await expect(feedbackBox).toContainText('Program is at Full Capacity', { timeout: 10000 });
    await expect(feedbackBox).toContainText('1 / 1 seats filled');

    // Normal registration must now be disabled on the submit button
    await expect(submitBtn).toBeDisabled();

    // Since logged in as admin, the override section must be visible
    const overrideSection = page.locator('#techCapacityOverrideSection');
    await expect(overrideSection).toBeVisible();

    const overrideCheckbox = page.locator('#create_override_quota');
    await expect(overrideCheckbox).toBeVisible();

    // Checking the override checkbox reveals the reason group; reason is required before submit is enabled
    await overrideCheckbox.check();
    const reasonInput = page.locator('#create_override_reason');
    await expect(reasonInput).toBeVisible();
    await expect(submitBtn).toBeDisabled();

    // Filling the override reason enables the submit button
    await reasonInput.fill('Special Academic Board Approval #E2E-CAP');
    await expect(submitBtn).toBeEnabled();

    // Clearing reason disables submit button again
    await reasonInput.fill('');
    await expect(submitBtn).toBeDisabled();

    // Refilling reason re-enables it
    await reasonInput.fill('Special Academic Board Approval #E2E-CAP');
    await expect(submitBtn).toBeEnabled();

    // Unchecking override checkbox disables submit button again
    await overrideCheckbox.uncheck();
    await expect(submitBtn).toBeDisabled();

    errorMonitor.assertNoErrors('62.02 Add Student Capacity Enforcement UI');
  });
});
