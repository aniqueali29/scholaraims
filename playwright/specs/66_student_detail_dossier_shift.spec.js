// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_lifecycle_transfer_fixture.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
const prefix = `E2E_DETAIL_${Date.now().toString(36).toUpperCase()}`;
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.admin.email, prefix], { encoding: 'utf8' }).trim());
}

test.describe('Student detail and dossier shift display', () => {
  test.beforeAll(() => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (credentials.admin?.email && credentials.admin?.password) {
      runFixture('cleanup');
    }
  });

  test('student detail and print dossier show current shift without runtime errors', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);

    await page.goto(
      `student_management/student_performance_view.php?student_id=${fixture.studentId}&from=students.php&group=admission`,
      { waitUntil: 'domcontentloaded' }
    );
    await expect(page.locator('.profile-card')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('.profile-card')).toContainText(fixture.name);
    await expect(page.locator('.profile-card .badge').filter({ hasText: /Shift:\s*Morning/i })).toBeVisible();
    await expect(page.locator('.card', { hasText: 'Admission & Program' })).toContainText(/Shift\s*Morning/i);
    await expect(page.getByRole('link', { name: /Back to Students/i })).toBeVisible();
    errorMonitor.assertNoErrors('Student detail shift display');

    const printPage = await page.context().newPage();
    const printMonitor = new ErrorMonitor(printPage);
    await printPage.goto(`print-dossier?student_id=${fixture.studentId}`, { waitUntil: 'domcontentloaded' });
    await printPage.waitForLoadState('domcontentloaded');
    await expect(printPage.locator('.dossier-sheet')).toBeVisible({ timeout: 10000 });
    await expect(printPage.locator('.identity-print-badge').filter({ hasText: /Shift:\s*Morning/i })).toBeVisible();
    await expect(printPage.locator('.record-card', { hasText: 'Admission & Program Record' })).toContainText(/SHIFT\s*Morning/i);
    await expect(printPage.locator('.record-card', { hasText: 'Concession Approval Record' })).toBeVisible();
    await printPage.emulateMedia({ media: 'print' });
    const pdf = await printPage.pdf({ preferCSSPageSize: true, printBackground: true });
    const pageCount = (pdf.toString('latin1').match(/\/Type\s*\/Page\b/g) || []).length;
    expect(pageCount).toBe(1);
    printMonitor.assertNoErrors('Print dossier shift display');
  });
});
