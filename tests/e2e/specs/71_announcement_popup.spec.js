// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const os = require('os');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_announcement_popup_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';

function fixture(action) {
  const args = [fixtureScript, `--action=${action}`, `--admin-email=${credentials.admin.email}`, `--student-email=${credentials.student.email}`];
  return JSON.parse(execFileSync(phpBinary, args, { encoding: 'utf8' }).trim());
}

test.describe('Announcement account popup', () => {
  test.beforeAll(() => {
    if (credentials.admin.email && credentials.admin.password) fixture('seed');
  });

  test.afterAll(() => {
    if (credentials.admin.email) fixture('cleanup');
  });

  test('enforces viewing time, remains in the viewport, and advances one at a time', async ({ page }) => {
    test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin test credentials not configured');
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => {
      if (message.type() === 'error') errors.push(message.text());
    });

    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
    const modal = page.locator('#accountAnnouncementModal');
    const button = page.locator('#accountAnnouncementAcknowledge');
    await expect(modal).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#accountAnnouncementTitle')).toContainText('Urgent browser check');
    await expect(button).toBeDisabled();

    let box = await modal.locator('.modal-content').boundingBox();
    expect(box).not.toBeNull();
    expect(box.y).toBeGreaterThanOrEqual(0);
    expect(box.y + box.height).toBeLessThanOrEqual(720);
    await page.screenshot({ path: path.join(os.tmpdir(), 'scholaraims-announcement-popup-desktop.png'), fullPage: false });

    await expect(button).toBeEnabled({ timeout: 8000 });
    await button.click();
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.locator('#accountAnnouncementTitle')).toContainText('Second browser check', { timeout: 5000 });
    await expect(modal).toBeVisible({ timeout: 5000 });
    box = await modal.locator('.modal-content').boundingBox();
    expect(box).not.toBeNull();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(390);
    expect(box.y + box.height).toBeLessThanOrEqual(844);
    await page.screenshot({ path: path.join(os.tmpdir(), 'scholaraims-announcement-popup-mobile.png'), fullPage: false });

    await expect(button).toBeEnabled({ timeout: 8000 });
    await button.click();
    await expect(modal).toBeHidden({ timeout: 5000 });
    expect(errors.filter(error => !error.includes('favicon'))).toHaveLength(0);
  });

  test('loads the same protected popup flow in the student portal shell', async ({ page }) => {
    test.skip(!credentials.student.email || !credentials.student.password, 'Student test credentials not configured');
    await new AuthHelper(page).login(credentials.student.email, credentials.student.password, 'student_portal.php');
    const modal = page.locator('#accountAnnouncementModal');
    const button = page.locator('#accountAnnouncementAcknowledge');
    await expect(modal).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#accountAnnouncementTitle')).toContainText('Student browser check');
    await expect(button).toBeDisabled();
    await expect(button).toBeEnabled({ timeout: 8000 });
    await button.click();
    await expect(modal).toBeHidden({ timeout: 5000 });
  });
});
