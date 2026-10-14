// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const classesScript = path.resolve(__dirname, '../../student_management/assets/js/classes.js');

test('add section preloads the required class academic year', async ({ page }) => {
  await page.setContent(`
    <button class="js-btn-add-section" data-class-name="1st Year" data-academic-year="1">Add Section</button>
    <div id="addClassModal">
      <input id="newClassSetupInput">
      <input id="newClassYearInput" required>
      <input id="newSectionSetupInput">
      <div id="newClassSetupLockedNote" class="d-none"></div>
    </div>
  `);
  await page.addScriptTag({ path: classesScript });
  await page.locator('.js-btn-add-section').click();

  const yearInput = page.locator('#newClassYearInput');
  await expect(yearInput).toHaveValue('1');
  await expect(yearInput).toHaveAttribute('required', '');
  await expect(yearInput).toHaveAttribute('readonly', '');
});

test.describe('Student section management', () => {
  const credentials = getTestCredentials();

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin test credentials are required.');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
    await page.goto('student_management/index.php?module=manage_classes.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.class-map-card').first()).toBeVisible();
  });

  test('loads technology scope and roster without overflowing the viewport', async ({ page }) => {
    const firstClassCard = page.locator('.class-map-card').first();
    await firstClassCard.scrollIntoViewIfNeeded();
    const classMenuButton = firstClassCard.locator('.class-map-head .class-action-menu > button');
    const classMenu = firstClassCard.locator('.class-map-head .class-action-dropdown');
    await classMenuButton.click();
    await expect(classMenu).toBeVisible();
    await expect(classMenu).toContainText('Manage Student Sections');
    await expect(classMenu).toContainText('Remove Class');
    const triggerBox = await classMenuButton.boundingBox();
    const menuBox = await classMenu.boundingBox();
    expect(triggerBox).not.toBeNull();
    expect(menuBox).not.toBeNull();
    const menuGap = Math.min(
      Math.abs(menuBox.y - (triggerBox.y + triggerBox.height)),
      Math.abs(triggerBox.y - (menuBox.y + menuBox.height))
    );
    expect(menuGap).toBeLessThanOrEqual(12);
    const manageAction = firstClassCard.locator('.js-btn-manage-sections');
    await manageAction.hover();
    await expect(manageAction).toHaveCSS('color', 'rgb(255, 255, 255)');
    await expect(manageAction.locator('i')).toHaveCSS('color', 'rgb(255, 255, 255)');
    await manageAction.click();
    const modal = page.locator('#manageStudentSectionsModal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.technology-choice').first()).toBeVisible();

    const desktopBox = await modal.locator('.section-management-modal').boundingBox();
    expect(desktopBox).not.toBeNull();
    expect(desktopBox.y).toBeGreaterThanOrEqual(0);
    expect(desktopBox.y + desktopBox.height).toBeLessThanOrEqual(720);

    await modal.locator('.js-section-technology').first().check();
    await modal.locator('#sectionManagementNext').click();
    await expect(modal.locator('[data-section-step="2"]')).toBeVisible();
    await expect(modal.locator('#sectionCountStrip')).toContainText('Loaded');

    await modal.locator('.btn-close').click();
    await page.setViewportSize({ width: 390, height: 844 });
    await firstClassCard.locator('.class-map-head .class-action-menu > button').click();
    await page.locator('.js-btn-manage-sections').first().click();
    await expect(modal).toBeVisible();
    const mobileBox = await modal.locator('.section-management-modal').boundingBox();
    expect(mobileBox).not.toBeNull();
    expect(mobileBox.x).toBeGreaterThanOrEqual(0);
    expect(mobileBox.x + mobileBox.width).toBeLessThanOrEqual(390);
    expect(mobileBox.y + mobileBox.height).toBeLessThanOrEqual(844);
  });

});
