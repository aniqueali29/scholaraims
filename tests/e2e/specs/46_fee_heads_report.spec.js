// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

test.describe('Phase 4.3 — Other Fees / SBTE / Fee Heads Reporting Browser QA Suite', () => {
  test.beforeAll(() => {
    if (!fs.existsSync(screenshotDir)) {
      fs.mkdirSync(screenshotDir, { recursive: true });
    }
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');

    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected (${dialog.type()}): "${dialog.message()}". ScholarAIMS must use smartConfirm or showToast.`);
    });

    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);
  });

  test('46.01: Other Fees & Fee Heads tab renders notice banner, KPI summary cards, filter pills, and data table', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Verify all 4 tabs are present
    await expect(page.locator('#tab-collections-btn')).toBeVisible();
    await expect(page.locator('#tab-defaulters-btn')).toBeVisible();
    await expect(page.locator('#tab-reconciliation-btn')).toBeVisible();
    const feeHeadsTabBtn = page.locator('#tab-fee-heads-btn');
    await expect(feeHeadsTabBtn).toBeVisible();
    await expect(feeHeadsTabBtn).toContainText('Other Fees / Fee Heads');

    // Click Fee Heads tab
    await feeHeadsTabBtn.click();
    await expect(feeHeadsTabBtn).toHaveClass(/active/);
    const feeHeadsPane = page.locator('#tab-fee-heads');
    await expect(feeHeadsPane).toBeVisible();

    // Verify Tab Title & Itemization Notice Banner
    await expect(feeHeadsPane.locator('h5')).toContainText('Fee Heads & Category Analytics');
    const noticeBanner = feeHeadsPane.locator('.alert-info');
    await expect(noticeBanner).toBeVisible();
    await expect(noticeBanner).toContainText('Reporting Basis');
    await expect(noticeBanner).toContainText('fee_invoices.title');

    // Verify 4 KPI Summary Cards
    const statBoxes = feeHeadsPane.locator('.fee-head-stat-box');
    await expect(statBoxes).toHaveCount(4);
    await expect(statBoxes.nth(0)).toContainText('Fee Heads Active');
    await expect(statBoxes.nth(1)).toContainText('Total Net Billed');
    await expect(statBoxes.nth(2)).toContainText('Paid to Date');
    await expect(statBoxes.nth(3)).toContainText('Outstanding Balance');

    // Verify Classification Filter Pills
    const filterPills = feeHeadsPane.locator('.fee-head-filter-btn');
    await expect(filterPills).toHaveCount(4);
    await expect(feeHeadsPane.locator('[data-filter="all"]')).toBeVisible();
    await expect(feeHeadsPane.locator('[data-filter="tuition_academic"]')).toBeVisible();
    await expect(feeHeadsPane.locator('[data-filter="other_auxiliary"]')).toBeVisible();
    await expect(feeHeadsPane.locator('[data-filter="sbte_board"]')).toBeVisible();

    // Verify Table & Headers
    const table = page.locator('#feeHeadsTable');
    await expect(table).toBeVisible();
    const headers = await table.locator('thead th').allTextContents();
    const cleanHeaders = headers.map(h => h.trim().toUpperCase());
    expect(cleanHeaders).toContain('FEE HEAD / INVOICE TITLE');
    expect(cleanHeaders).toContain('TYPE');
    expect(cleanHeaders).toContain('INVOICES');
    expect(cleanHeaders).toContain('GROSS BILLED (PKR)');
    expect(cleanHeaders).toContain('DISCOUNTS (PKR)');
    expect(cleanHeaders).toContain('NET BILLED (PKR)');
    expect(cleanHeaders).toContain('PAID TO DATE (PKR)');
    expect(cleanHeaders).toContain('OUTSTANDING (PKR)');
    expect(cleanHeaders).toContain('COLLECTION RATE');

    await page.screenshot({ path: path.join(screenshotDir, '09_fee_heads_desktop_tab.png'), fullPage: false });
    errorMonitor.assertNoErrors();
  });

  test('46.02: Classification filter pills toggle visible rows cleanly', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    await page.locator('#tab-fee-heads-btn').click();
    await expect(page.locator('#tab-fee-heads')).toBeVisible();

    const allBtn = page.locator('[data-filter="all"]');
    const tuitionBtn = page.locator('[data-filter="tuition_academic"]');
    const otherBtn = page.locator('[data-filter="other_auxiliary"]');
    const sbteBtn = page.locator('[data-filter="sbte_board"]');

    // Click tuition filter
    await tuitionBtn.click();
    await expect(tuitionBtn).toHaveClass(/active/);
    await expect(allBtn).not.toHaveClass(/active/);

    // Click other auxiliary filter
    await otherBtn.click();
    await expect(otherBtn).toHaveClass(/active/);
    await expect(tuitionBtn).not.toHaveClass(/active/);

    // Click SBTE filter
    await sbteBtn.click();
    await expect(sbteBtn).toHaveClass(/active/);
    await expect(otherBtn).not.toHaveClass(/active/);

    // Reset to all
    await allBtn.click();
    await expect(allBtn).toHaveClass(/active/);

    errorMonitor.assertNoErrors();
  });

  test('46.03: 4-way tab navigation between Collections, Defaulters, Reconciliation, and Fee Heads', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // 1. Defaulters
    await page.locator('#tab-defaulters-btn').click();
    await expect(page.locator('#tab-defaulters')).toBeVisible();

    // 2. Bank Reconciliation
    await page.locator('#tab-reconciliation-btn').click();
    await expect(page.locator('#tab-reconciliation')).toBeVisible();
    await expect(page.locator('#bankScrollTable')).toBeVisible();

    // 3. Fee Heads
    await page.locator('#tab-fee-heads-btn').click();
    await expect(page.locator('#tab-fee-heads')).toBeVisible();
    await expect(page.locator('#feeHeadsTable')).toBeVisible();

    // 4. Back to Collections
    await page.locator('#tab-collections-btn').click();
    await expect(page.locator('#tab-collections')).toBeVisible();
    await expect(page.locator('#reportsTable')).toBeVisible();

    errorMonitor.assertNoErrors();
  });

  test('46.04: Other Fees & Fee Heads mobile view (390px) renders cleanly without page overflow', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Switch to Fee Heads tab on mobile
    const feeHeadsTabBtn = page.locator('#tab-fee-heads-btn');
    await feeHeadsTabBtn.scrollIntoViewIfNeeded();
    await feeHeadsTabBtn.click();
    await expect(page.locator('#tab-fee-heads')).toBeVisible();

    // Verify page has no global horizontal overflow
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);

    // Verify 4 summary cards stack
    const statBoxes = page.locator('.fee-head-stat-box');
    await expect(statBoxes).toHaveCount(4);

    await page.locator('#tab-fee-heads').scrollIntoViewIfNeeded();
    await page.screenshot({ path: path.join(screenshotDir, '10_fee_heads_mobile_390px.png'), fullPage: false });
    errorMonitor.assertNoErrors();
  });

  test('46.05: Populated fee heads table fits desktop container without horizontal overflow or awkward gaps', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports?filter=this_year', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    const feeHeadsTabBtn = page.locator('#tab-fee-heads-btn');
    await feeHeadsTabBtn.click();
    await expect(page.locator('#tab-fee-heads')).toBeVisible();

    const table = page.locator('#feeHeadsTable');
    await expect(table).toBeVisible();

    // Check that table does not overflow on desktop (1280px)
    const info = await page.evaluate(() => {
      const tbl = document.getElementById('feeHeadsTable');
      const container = tbl ? tbl.closest('.table-responsive') : null;
      const ths = tbl ? Array.from(tbl.querySelectorAll('thead th')).map(th => ({
        text: th.innerText.trim(),
        width: th.style.width,
        offsetWidth: th.offsetWidth,
        scrollWidth: th.scrollWidth,
        className: th.className
      })) : [];
      return {
        tableWidth: tbl ? tbl.offsetWidth : 0,
        tableScrollWidth: tbl ? tbl.scrollWidth : 0,
        containerWidth: container ? container.offsetWidth : 0,
        containerScrollWidth: container ? container.scrollWidth : 0,
        containerClientWidth: container ? container.clientWidth : 0,
        ths
      };
    });

    console.log('Layout diagnostics:', JSON.stringify(info, null, 2));
    const overflow = info.containerScrollWidth - info.containerClientWidth;
    console.log('Desktop fee heads table overflow:', overflow);
    expect(overflow).toBeLessThanOrEqual(2);

    await page.screenshot({ path: path.join(screenshotDir, '09b_fee_heads_desktop_populated.png'), fullPage: false });
    errorMonitor.assertNoErrors();
  });
});
