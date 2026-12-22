// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Module Management', () => {
  test.beforeEach(async ({ page }) => {
    if (!credentials.admin?.email || !credentials.admin?.password) {
      test.skip(true, 'SKIPPED: Admin credentials not configured in .env.e2e');
      return;
    }

    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('14.01: parent modules are the only configurable toggles', async ({ page }) => {
    await page.goto('student_management/index.php?module=settings/module_management.php', { waitUntil: 'domcontentloaded' });

    await expect(page.locator('#mod_core_setup')).toBeVisible();
    await expect(page.locator('#mod_announcements')).toBeVisible();
    await expect(page.locator('#mod_timetable')).toHaveCount(0);
    await expect(page.locator('#mod_communication_logs')).toHaveCount(0);

    await expect(page.locator('#mod_core_setup')).toHaveAttribute('data-subs', /timetable/);
    await expect(page.locator('#mod_announcements')).toHaveAttribute('data-subs', /communication_logs,email_center,sms_monitoring/);
    await expect(page.getByRole('heading', { name: 'Institution Modules' })).toBeVisible();
    await expect(page.locator('.module-config-row')).toHaveCount(12);
    await expect(page.locator('[data-module-details]')).toHaveCount(12);
    await expect(page.locator('#modules-institution .module-table-shell')).toHaveCount(4);
    const attendance = page.locator('#mod_attendance');
    const initial = await attendance.isChecked();
    await attendance.click();
    await expect(page.locator('.module-pending')).toHaveText('1 unsaved change');
    await page.locator('#modules-portal-tab').click();
    await expect(page.getByRole('heading', { name: 'Student Portal Modules' })).toBeVisible();
    await expect(page.locator('.portal-module-toggle')).toHaveCount(13);
    await expect(page.locator('#portal_mod_overview')).toBeVisible();
    await expect(page.locator('#portal_mod_profile')).toBeVisible();
    await expect(page.locator('[data-module-action="save-all-settings"]')).toHaveCount(1);
    await expect(page.locator('[data-module-action="save-settings"], [data-module-action="save-portal-settings"]')).toHaveCount(0);
    await expect(page.locator('#modules-portal .module-table-shell')).toHaveCount(4);
    await page.locator('#modules-addons-tab').click();
    await expect(page.locator('#modules-addons')).toBeVisible();
    await page.locator('#modules-institution-tab').click();
    await expect(attendance).toBeChecked({ checked: !initial });
    await attendance.click();
    await expect(page.locator('.module-pending')).toBeEmpty();
    const pageText = await page.locator('body').innerText();
    expect(pageText).not.toMatch(/(?:Warning|Notice|Fatal error):\s+.*\.php/i);
  });
});
