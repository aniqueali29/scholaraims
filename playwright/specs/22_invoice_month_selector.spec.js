const { test, expect } = require('@playwright/test');
const path = require('path');

if (process.env.E2E_SYSTEM_CHROME === '1') test.use({ channel: 'chrome', video: 'off' });

test('invoice month selector submits every selected month', async ({ page }) => {
  await page.setContent(`
    <form class="fee-report-filter-form" data-ajax-self="1">
      <input id="challanMonthPicker" type="month">
      <select name="challan_source"><option value="all">All</option><option value="invoices">Raised invoices only</option><option value="admissions">Admissions only</option></select>
      <div data-challan-selected-months></div>
      <button type="submit">Filter</button>
    </form>
  `);
  await page.evaluate(() => { window.loadModule = url => { window.reportUrl = url; }; });
  await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/fee_reports.js') });

  for (const month of ['2026-10', '2026-11']) {
    await page.locator('#challanMonthPicker').fill(month);
  }
  await expect(page.locator('[data-challan-month]')).toHaveCount(2);
  await expect(page.locator('#challanMonthPicker')).toHaveValue('2026-11');
  await page.locator('[name="challan_source"]').selectOption('admissions');
  await page.getByRole('button', { name: 'Filter' }).click();
  const months = await page.evaluate(() => new URLSearchParams(window.reportUrl.split('?')[1]).getAll('challan_months[]'));
  expect(months).toEqual(['2026-10', '2026-11']);
  expect(await page.evaluate(() => new URLSearchParams(window.reportUrl.split('?')[1]).get('challan_source'))).toBe('admissions');
  await expect(page.locator('#challanMonthPicker')).toHaveValue('2026-11');

  await page.getByRole('button', { name: 'Remove 2026-11' }).click();
  await expect(page.locator('[data-challan-month]')).toHaveCount(1);
  await expect(page.locator('#challanMonthPicker')).toHaveValue('2026-10');
});
