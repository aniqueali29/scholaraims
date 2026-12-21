// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test('copy timetable modal is wide, viewport-bound, and internally scrollable', async ({ page }) => {
  const credentials = getTestCredentials();
  test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin test credentials are required.');

  await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  await page.setViewportSize({ width: 1280, height: 720 });
  await page.goto('student_management/index.php?module=timetables.php', { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.js-open-copy-modal')).toBeVisible();
  await page.locator('.js-open-copy-modal').click();

  const modal = page.locator('#copyModal');
  const dialog = modal.locator('.copy-timetable-dialog');
  const body = modal.locator('.modal-body-clean');
  const footer = modal.locator('.copy-timetable-footer');
  await expect(modal).toBeVisible();
  await expect(footer).toBeVisible();
  await expect(footer.locator('.js-submit-copy')).toBeVisible();

  await dialog.evaluate(el => Promise.all(el.getAnimations().map(a => a.finished)));
  const desktopBox = await dialog.boundingBox();
  expect(desktopBox).not.toBeNull();
  expect(desktopBox.width).toBeGreaterThanOrEqual(850);
  expect(desktopBox.x).toBeGreaterThanOrEqual(0);
  expect(desktopBox.y).toBeGreaterThanOrEqual(0);
  expect(desktopBox.x + desktopBox.width).toBeLessThanOrEqual(1280);
  expect(desktopBox.y + desktopBox.height).toBeLessThanOrEqual(720);
  await expect(body).toHaveCSS('overflow-y', 'auto');

  await modal.locator('.btn-close').click();
  await page.setViewportSize({ width: 390, height: 844 });
  await page.locator('.js-open-copy-modal').click();
  await expect(modal).toBeVisible();
  await expect(footer).toBeVisible();
  await expect(footer.locator('.btn-modal-cancel')).toBeVisible();

  await dialog.evaluate(el => Promise.all(el.getAnimations().map(a => a.finished)));
  const mobileBox = await dialog.boundingBox();
  expect(mobileBox).not.toBeNull();
  expect(mobileBox.x).toBeGreaterThanOrEqual(0);
  expect(mobileBox.y).toBeGreaterThanOrEqual(0);
  expect(mobileBox.x + mobileBox.width).toBeLessThanOrEqual(390);
  expect(mobileBox.y + mobileBox.height).toBeLessThanOrEqual(844);
  await expect(body).toHaveCSS('overflow-y', 'auto');
});

test('slot subject selector renders one group per class', async ({ page }) => {
  const credentials = getTestCredentials();
  test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin test credentials are required.');

  await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  await page.goto('student_management/index.php?module=timetables.php', { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.js-open-slot-modal')).toBeVisible();
  await page.locator('.js-open-slot-modal').click();
  await expect(page.locator('#slotModal')).toBeVisible();

  const labels = await page.locator('#subjectInp optgroup').evaluateAll(groups =>
    groups.map(group => group.label.trim().toLowerCase())
  );
  expect(new Set(labels).size).toBe(labels.length);
});
