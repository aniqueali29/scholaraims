// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test('location master and student picker support City then optional District', async ({ page }) => {
  test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
  await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);

  await page.goto('admission-locations', { waitUntil: 'domcontentloaded' });
  await expect(page.getByRole('heading', { name: 'Admission Locations' })).toBeVisible();
  await expect(page.locator('input[name="city"]').first()).toBeVisible();
  await expect(page.locator('input[name="district"]').first()).toHaveAttribute('placeholder', /Karachi Central/);
  await expect(page.locator('form input[name="action"][value="edit_location"]').first()).toBeAttached();
  await expect(page.getByRole('button', { name: 'Save' }).first()).toBeVisible();

  await page.goto('students?context=admission', { waitUntil: 'domcontentloaded' });
  await page.locator('.card-action-btn.student-action-menu-toggle').first().click();
  await page.locator('.js-btn-edit-student').first().click();
  await expect(page.locator('#editStudentModal')).toBeVisible();
  const editClass = await page.locator('#edit_class_name').inputValue();
  const expectedSections = await page.evaluate((className) => window.scholarStudentClassSections?.[className] || [], editClass);
  const displayedSections = await page.locator('#edit_section option').evaluateAll(options => options.slice(1).map(option => option.value));
  expect(await page.locator('#edit_section').evaluate(element => element.tagName)).toBe('SELECT');
  expect(displayedSections).toEqual(expectedSections);
  await page.locator('.js-location-picker[data-location-group="domicile"]').click();
  const modal = page.locator('#studentLocationPickerModal');
  await expect(modal).toBeVisible();
  await modal.locator('[data-location-type="province"][data-location-value="Sindh"]').click();
  await modal.locator('[data-location-type="city"][data-location-value="Karachi"]').click();
  await expect(modal.locator('[data-location-type="district"][data-location-value="Karachi Central"]')).toBeVisible();
  await expect(modal.locator('[data-location-type="district"][data-location-value="Karachi East"]')).toBeVisible();
  await modal.locator('[data-location-type="district"][data-location-value="Karachi Central"]').click();
  await expect(modal.locator('[data-location-type="area"][data-location-value="Nazimabad"]')).toBeVisible();
});
