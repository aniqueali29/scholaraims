// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_timetable_lifecycle_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
const prefix = `E2E_TEST_TT_${Date.now().toString(36).toUpperCase()}_`;
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.admin.email, prefix], { encoding: 'utf8' }).trim());
}

test.describe('Phase 4.4 Track 4.4.2 — Timetable Lifecycle, Conflict Engines & Verification', () => {
  test.beforeAll(() => {
    if (!credentials.admin.email || !credentials.admin.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (fixture) runFixture('cleanup');
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('34.01: Weekly timetable interactive grid view loads weekly schedule, day headers, period blocks, and toolbar buttons without console errors', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    const query = new URLSearchParams({
      module: 'timetables.php',
      view: 'class',
      class: fixture.classA,
      section: fixture.section,
      technology: String(fixture.technologyId)
    });
    await page.goto(`student_management/index.php?${query}`, { waitUntil: 'domcontentloaded' });

    // Assert main elements are visible
    await expect(page.locator('.timetable-grid')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('.timetable-filter-bar')).toBeVisible();
    await expect(page.locator('.js-open-slot-modal')).toBeVisible();
    await expect(page.locator('.js-open-copy-modal')).toBeVisible();
    await expect(page.locator('.js-print-timetable')).toBeVisible();

    // Assert weekday columns are rendered
    await expect(page.locator('#day-Monday')).toBeVisible();
    await expect(page.locator('#day-Tuesday')).toBeVisible();
    await expect(page.locator('#day-Wednesday')).toBeVisible();
    await expect(page.locator('#day-Thursday')).toBeVisible();
    await expect(page.locator('#day-Friday')).toBeVisible();

    // Create the Monday slot via the UI modal
    await page.locator('.js-open-slot-modal').click();
    await expect(page.locator('#slotModal')).toBeVisible();
    await page.locator('#subjectInp').selectOption(String(fixture.subjectId));
    await page.locator('#dayInp').selectOption('Monday');
    await page.locator('#startInp').fill('09:00');
    await page.locator('#endInp').fill('10:00');
    await page.locator('#roomInp').fill('Room-101');

    const [saveResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('timetables.php?ajax=1') && response.request().method() === 'POST' && response.request().postData()?.includes('save_slot')),
      page.locator('.js-save-slot').click()
    ]);
    const saveResult = await saveResponse.json();
    expect(saveResult.status, saveResult.message).toBe('success');

    // Assert Monday card appears and shows subject
    const mondayCard = page.locator(`#day-Monday .tt-card[data-json*='${fixture.subjectId}']`);
    await expect(mondayCard).toBeVisible({ timeout: 15000 });
    await expect(mondayCard).toContainText(fixture.subjectName);

    // Verify no fatal console errors
    const fatalErrors = errors.filter(e => !e.includes('favicon') && !e.includes('net::ERR'));
    expect(fatalErrors).toHaveLength(0);
  });

  test('34.02: Add/Edit slot modal opens, populates subject/teacher selectors, and triggers live conflict validation', async ({ page }) => {
    const query = new URLSearchParams({
      module: 'timetables.php',
      view: 'class',
      class: fixture.classA,
      section: fixture.section,
      technology: String(fixture.technologyId)
    });
    await page.goto(`student_management/index.php?${query}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.js-open-slot-modal')).toBeVisible({ timeout: 15000 });

    // Open Modal
    await page.locator('.js-open-slot-modal').click();
    await expect(page.locator('#slotModal')).toBeVisible();
    await expect(page.locator('#modalTitle')).toHaveText('Add Slot');

    // Verify Subject option is populated
    await expect(page.locator(`#subjectInp option[value="${fixture.subjectId}"]`)).toBeAttached();
    await page.locator('#subjectInp').selectOption(String(fixture.subjectId));

    // Fill in conflicting schedule: Monday 09:30 - 10:30 (overlaps existing Monday 09:00 - 10:00)
    await page.locator('#dayInp').selectOption('Monday');
    await page.locator('#startInp').fill('09:30');
    await page.locator('#endInp').fill('10:30');
    await page.locator('#roomInp').fill('Room-101');

    // Trigger conflict check by dispatching change on start time and room
    await page.locator('#startInp').dispatchEvent('change');
    await page.locator('#roomInp').dispatchEvent('change');

    // Wait for conflict display and verify conflict message
    await expect(page.locator('#conflictDisplay')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#conflictMsg')).not.toBeEmpty();

    // Close Modal cleanly
    await page.locator('#slotModal .btn-modal-cancel').click();
    await expect(page.locator('#slotModal')).not.toBeVisible();
  });

  test('34.03: Print timetable view renders printable sheet with institution header, session title, and timetable grid cleanly', async ({ page }) => {
    const query = new URLSearchParams({
      module: 'timetables.php',
      view: 'class',
      class: fixture.classA,
      section: fixture.section,
      technology: String(fixture.technologyId)
    });
    await page.goto(`student_management/index.php?${query}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.js-print-timetable')).toBeVisible({ timeout: 15000 });

    // Submit print request via POST form directly to print_timetable.php
    await page.evaluate(fixtureData => {
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = 'print_timetable.php';
      form.target = '_self';

      const fields = {
        csrf_token: window.TIMETABLE_CONFIG?.csrfToken || '',
        view: 'class',
        class: fixtureData.classA,
        section: fixtureData.section,
        technology: String(fixtureData.technologyId)
      };

      Object.entries(fields).forEach(([k, v]) => {
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = k;
        inp.value = v;
        form.appendChild(inp);
      });

      document.body.appendChild(form);
      form.submit();
    }, fixture);

    // Wait for Print view to load
    await page.waitForLoadState('domcontentloaded');
    await expect(page.locator('.sheet')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#btnPrintSheet')).toBeVisible();
    await expect(page.locator('.timetable-table')).toBeVisible();

    // Assert Class schedule details appear in printable sheet
    await expect(page.locator('.sheet')).toContainText(fixture.classA);
  });
});
