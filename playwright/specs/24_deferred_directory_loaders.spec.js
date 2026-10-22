// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Deferred directory loaders', () => {
  test('academic and admission students render their shell before loading results', async ({ page }) => {
    test.skip(!credentials.admissions?.email || !credentials.admissions?.password, 'Admissions test credentials not configured');
    await new AuthHelper(page).login(credentials.admissions.email, credentials.admissions.password);
    await page.route(/students\.php(?:\?|$)/, async route => {
      await new Promise(resolve => setTimeout(resolve, 700));
      await route.continue();
    });

    for (const context of ['academic', 'admission']) {
      await page.goto(`student_management/index.php?module=students.php&context=${context}`, { waitUntil: 'domcontentloaded' });
      await expect(page.locator('.sa-route-skeleton')).toBeVisible();
      await expect(page.locator('#studentsResultsRegion.students-loading-shell')).toBeVisible();
      await expect(page.locator('#studentsResultsRegion:not(.students-loading-shell)')).toBeVisible({ timeout: 15000 });
      await expect(page.locator('.students-loading-shell')).toHaveCount(0);
    }
  });

  test('invoices renders its shell before loading the invoice content', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    await new AuthHelper(page).login(credentials.accountant.email, credentials.accountant.password);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.route(/fee_invoices\.php(?:\?|$)/, async route => {
      await new Promise(resolve => setTimeout(resolve, 700));
      await route.continue();
    });

    await page.goto('student_management/index.php?module=fee_invoices.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.sa-route-skeleton')).toBeVisible();
    await expect(page.locator('#invoiceDeferredRoot.invoice-loading-shell')).toBeVisible();
    await expect(page.locator('#invoice-list-fragment')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#invoiceSearch')).toBeVisible();
    await expect(page.locator('#invoiceDeferredRoot')).not.toHaveAttribute('aria-busy');
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1);
  });
});
