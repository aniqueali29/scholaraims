const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Subject directory UI', () => {
  test.beforeEach(async ({ page }) => {
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
    await page.goto('student_management/index.php?module=subjects.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.subjects-list-grid')).toBeVisible();
  });

  test('groups mappings and keeps controls usable', async ({ page }) => {
    await expect(page.locator('.subject-group-card').first()).toBeVisible();
    await expect(page.locator('body')).not.toContainText('Class Class');

    const grouped = page.locator('.subject-group-card.has-mappings').first();
    if (await grouped.count()) {
      await grouped.locator('.subject-mappings-toggle').click();
      await expect(grouped.locator('.subject-mapping-row').first()).toBeVisible();
    }

    const menuButton = page.locator('.subject-group-card:not(.has-mappings) .subject-menu-btn').first();
    if (await menuButton.count()) {
      await menuButton.click();
      await expect(menuButton.locator('xpath=..').locator('.dropdown-menu.show')).toBeVisible();
    }

    await page.locator('[data-subject-view="list"]').click();
    await expect(page.locator('.subjects-list-grid')).toHaveClass(/is-list-view/);

    await page.locator('.subject-page-actions [data-bs-target="#addSubjectModal"]').click();
    await expect(page.locator('#addSubjectModal')).toBeVisible();
    await expect(page.locator('#catalogSubjectSelect')).toBeVisible();
    expect(await page.locator('#catalogSubjectSelect option').count()).toBeGreaterThan(1);
  });

  test('fits a mobile viewport without horizontal overflow', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.reload();
    await expect(page.locator('.subject-group-card').first()).toBeVisible();

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(1);
  });

  test('loads the current section in the matching edit modal', async ({ page }) => {
    const editButton = page.locator('.js-edit-subject[data-section]:not([data-section=""])').first();
    await expect(editButton).toHaveCount(1);
    const expectedSection = await editButton.getAttribute('data-section');
    const expectedCatalog = await editButton.getAttribute('data-catalog-id');
    await editButton.evaluate(button => button.click());

    const modal = page.locator('#editSubjectModal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('#editSubjectSection')).toHaveValue(expectedSection);
    await expect(modal.locator('#editCatalogSubjectSelect')).toHaveValue(expectedCatalog);
    const box = await modal.locator('.modal-dialog').boundingBox();
    const viewport = page.viewportSize();
    expect(box.width).toBeLessThanOrEqual(820);
    expect(Math.abs((box.x + box.width / 2) - viewport.width / 2)).toBeLessThan(3);

    await modal.locator('[data-bs-dismiss="modal"]').first().click();
    await expect(modal).toBeHidden();
    await page.locator('.subject-page-actions [data-bs-target="#addSubjectModal"]').click();
    await expect(page.locator('#addSubjectModal')).toBeVisible();
    const addBox = await page.locator('#addSubjectModal .modal-dialog').boundingBox();
    expect(Math.abs(addBox.width - box.width)).toBeLessThan(1);
  });

  test('opens a class-wide mapping in the first configured timetable section', async ({ page }) => {
    const timetableButton = page.locator('.js-view-timetable[data-url*="section=&"]').first();
    await expect(timetableButton).toHaveCount(1);
    await timetableButton.evaluate(button => button.click());

    await expect(page.locator('.timetables-page-wrap')).toBeVisible();
    const sectionFilter = page.locator('.js-tt-filter[name="section"]');
    const first = await sectionFilter.locator('option').first().getAttribute('value');
    expect(first).toBeTruthy();
    await expect(sectionFilter).toHaveValue(first);
    await expect(sectionFilter.locator('option:checked')).toHaveText('Section ' + first);
    await expect(sectionFilter.locator('option[value=""]')).toHaveCount(0);
  });
});
