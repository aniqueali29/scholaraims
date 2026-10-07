// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test('technology actions use an anchored three-dot menu', async ({ page }) => {
  const credentials = getTestCredentials();
  test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin test credentials are required.');

  await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  await page.goto('student_management/index.php?module=departments.php', { waitUntil: 'domcontentloaded' });

  const tile = page.locator('.tech-pill').first();
  await expect(tile).toBeVisible();
  await tile.scrollIntoViewIfNeeded();

  const trigger = tile.locator('.tech-action-menu > button');
  const menu = tile.locator('.tech-action-menu .dropdown-menu');
  await trigger.click();
  await expect(menu).toBeVisible();
  await expect(menu).toContainText('Edit Program');
  await expect(menu).toContainText('Remove Program');

  const triggerBox = await trigger.boundingBox();
  const menuBox = await menu.boundingBox();
  expect(triggerBox).not.toBeNull();
  expect(menuBox).not.toBeNull();
  const gap = Math.min(
    Math.abs(menuBox.y - (triggerBox.y + triggerBox.height)),
    Math.abs(triggerBox.y - (menuBox.y + menuBox.height))
  );
  expect(gap).toBeLessThanOrEqual(12);

  await tile.locator('.js-open-edit-tech').click();
  await expect(page.locator('#editTechModal')).toBeVisible();
});
