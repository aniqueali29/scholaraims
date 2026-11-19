// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');

test('staff handover renders a pre-filled A4 form', async ({ page }) => {
  const root = path.resolve(__dirname, '../..');
  const html = execFileSync('C:/xampp/php/php.exe', [path.join(root, 'playwright/helpers/staff_handover_fixture.php')], { encoding: 'utf8' });
  await page.setContent(html);
  await page.addStyleTag({ path: path.join(root, 'student_management/assets/css/staff_access_handover.css') });

  await expect(page.locator('.handover-identity')).toContainText('E2E_TEST_Staff Member');
  await expect(page.getByRole('heading', { name: 'ScholarAIMS Access & Service Handover' })).toBeVisible();
  await expect(page.locator('.work-rows [contenteditable="true"]')).toHaveCount(3);
  await expect(page.locator('.signatures tbody tr')).toHaveCount(3);
  await expect(page.locator('.acknowledgement')).toContainText('CSIT Department');
  await page.pdf({ path: path.join(root, 'playwright/test-results/staff-access-handover.pdf'), printBackground: true, preferCSSPageSize: true });
});
