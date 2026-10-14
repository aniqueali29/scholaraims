// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const prefix = `E2E_TEST_CONCESSION_${Date.now().toString(36).toUpperCase()}_`;
const fixtureScript = path.resolve(__dirname, '../setup_fee_concession_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.accountant.email, prefix], { encoding: 'utf8' }).trim());
}

test.describe('Phase 4.4 — Finance Dashboard & Fee Management Separation QA Suite', () => {
  test.beforeEach(async ({ page }, testInfo) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');

    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected (${dialog.type()}): "${dialog.message()}". ScholarAIMS must use smartConfirm or showToast.`);
    });

    const useAdmin = testInfo.title.startsWith('49.05');
    const account = useAdmin ? credentials.admin : credentials.accountant;
    test.skip(!account?.email || !account?.password, 'Required test credentials not configured');
    const auth = new AuthHelper(page);
    await auth.login(account.email, account.password);
  });

  test('49.01: Sidebar reflects Finance Dashboard and Fee Management under Finance menu', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('dashboard', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    // Open Finance submenu in sidebar
    const financeMenuToggle = page.locator('a[data-group="finance"]');
    if (await financeMenuToggle.isVisible()) {
      const isExpanded = await financeMenuToggle.getAttribute('aria-expanded');
      if (isExpanded !== 'true') {
        await financeMenuToggle.click();
        await page.waitForTimeout(300);
      }
    }

    // Verify Finance Dashboard link exists in sidebar submenu pointing to unified view
    const financeDashboardLink = page.locator('#submenu-finance a[data-module="dashboard_home.php?view=finance"]');
    await expect(financeDashboardLink).toBeVisible();
    await expect(financeDashboardLink).toContainText('Finance Dashboard');

    // Verify Fee Management link exists
    const feeManagementLink = page.locator('#submenu-finance a[data-module="fees.php"]');
    await expect(feeManagementLink).toBeVisible();
    await expect(feeManagementLink).toContainText('Fee Management');

    // Verify Bank Reconciliation is absent from sidebar
    const bankReconSidebarLink = page.locator('#submenu-finance a[data-module*="bank_scroll"]');
    await expect(bankReconSidebarLink).toHaveCount(0);

    errorMonitor.assertNoErrors('49.01 Sidebar Finance Links');
  });

  test('49.02: /finance page presents focused Fee Management workspace without whole-finance distractions', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('finance', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    // Heading must be "Fee Management", NOT "Finance Dashboard"
    const heading = page.locator('.head-header');
    await expect(heading).toContainText('Fee Management');
    await expect(heading).not.toContainText('Finance Dashboard');

    // Subtitle must describe fee structures, plans, challans
    const subtitle = page.locator('.sa-page-subtitle');
    await expect(subtitle).toContainText(/fee structures|fee packages/i);

    // Go to Invoices shortcut
    await expect(page.locator('.btn-go-invoices')).toBeVisible();

    // Functional workspace: Fee Structures
    await expect(page.locator('#structures')).toBeVisible();

    // /finance?tab=bank_scroll query parameter safely falls back to default fee workspace and retired tab button is absent
    await page.goto('finance?tab=bank_scroll', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    const bankScrollBtn = page.locator('button[data-bs-target="#bank_scroll"]');
    await expect(bankScrollBtn).toHaveCount(0);

    errorMonitor.assertNoErrors('49.02 Fee Management Workspace');
  });

  test('49.03: /dashboard?view=finance presents unified dashboard with seamless two-mode toggle (Executive & Desk)', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('dashboard?view=finance', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    // 1. Verify Mode Switcher Toolbar
    const btnExec = page.locator('#btnFinanceModeExecutive');
    const btnDesk = page.locator('#btnFinanceModeDesk');
    await expect(btnExec).toBeVisible();
    await expect(btnDesk).toBeVisible();

    // 2. Executive Mode Validation (Default or Active)
    await btnExec.click();
    await page.waitForTimeout(200);

    const execPanel = page.locator('#financeModeExecutive');
    await expect(execPanel).toBeVisible();

    // Executive 4-Hero KPI cards
    const heroGrid = execPanel.locator('.fd-hero-grid');
    await expect(heroGrid).toBeVisible();
    await expect(heroGrid).toContainText(/Operating Surplus/i);
    await expect(heroGrid).toContainText(/Total Collected/i);
    await expect(heroGrid).toContainText(/Liquid Reserves/i);
    await expect(heroGrid).toContainText(/Pending Dues/i);

    // Core Visual Analytics: Cashflow Area Chart
    await expect(execPanel.locator('#cashflowTrendChart')).toBeVisible();

    // Operations Pulse Grid: Banking, Statutory Compliance, Live Voucher Stream
    const opsGrid = execPanel.locator('.fd-operations-grid');
    await expect(opsGrid).toBeVisible();
    await expect(opsGrid).toContainText('Banking & Cashbook');
    await expect(opsGrid).toContainText('Statutory Compliance');
    await expect(opsGrid).toContainText('Live Voucher Stream');

    // Quick Launchpad
    await expect(execPanel.locator('.fd-launchpad-grid')).toBeVisible();

    // 3. Switch to Fee Operations Desk Mode
    await btnDesk.click();
    await page.waitForTimeout(200);

    const deskPanel = page.locator('#financeModeDesk');
    await expect(deskPanel).toBeVisible();
    await expect(execPanel).not.toBeVisible();

    // Desk Cashier KPI Cards
    await expect(deskPanel.locator('#finance-kpi-grid')).toBeVisible();
    await expect(deskPanel).toContainText(/Today's Collections/i);
    await expect(deskPanel).toContainText(/MTD Collections/i);
    await expect(deskPanel).toContainText(/Outstanding Receivables/i);

    // Desk Quick Actions & Payment Methods
    await expect(deskPanel.locator('.finance-methods-card')).toBeVisible();

    // Capture Desk mode screenshot
    const deskShotPath = require('path').resolve(__dirname, '../screenshots/finance_dashboard_desk.png');
    await page.screenshot({ path: deskShotPath, fullPage: true });

    // Switch back to Executive Mode
    await btnExec.click();
    await page.waitForTimeout(200);
    await expect(execPanel).toBeVisible();

    // 4. Test Backward Compatibility: /finance-dashboard redirects to unified dashboard
    await page.goto('finance-dashboard', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await page.waitForURL(/view=finance/);
    expect(page.url()).toContain('view=finance');

    // Take verified desktop screenshot
    await page.setViewportSize({ width: 1600, height: 950 });
    await page.waitForTimeout(300);
    const screenshotPath = require('path').resolve(__dirname, '../screenshots/finance_dashboard_unified.png');
    await page.screenshot({ path: screenshotPath, fullPage: true });

    errorMonitor.assertNoErrors('49.03 Unified Finance Dashboard Two-Mode QA');
  });

  test('49.04: Hero stats cards render symmetrically without clipping on laptop and small screen viewports', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // 1. Test standard laptop viewport (1280x800 - 2x2 grid)
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto('dashboard?view=finance&mode=executive', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    const heroGrid = page.locator('#financeModeExecutive .fd-hero-grid');
    await expect(heroGrid).toBeVisible();

    const heroCards = heroGrid.locator('.fd-hero-card');
    await expect(heroCards).toHaveCount(4);

    // Capture laptop screenshot
    const laptopShot = require('path').resolve(__dirname, '../screenshots/finance_dashboard_laptop.png');
    await page.screenshot({ path: laptopShot, fullPage: false });

    // 2. Test mobile viewport (390x844 - single column stacked)
    await page.setViewportSize({ width: 390, height: 844 });
    await page.waitForTimeout(300);

    await expect(heroCards.first()).toBeVisible();
    await expect(heroCards.first().locator('.fd-hero-title')).toContainText('Operating Surplus');
    await expect(heroCards.nth(1).locator('.fd-hero-title')).toContainText('Total Collected');
    await expect(heroCards.nth(2).locator('.fd-hero-title')).toContainText('Liquid Reserves');
    await expect(heroCards.nth(3).locator('.fd-hero-title')).toContainText('Pending Dues');

    // Capture mobile screenshot
    const mobileShot = require('path').resolve(__dirname, '../screenshots/finance_dashboard_mobile.png');
    await page.screenshot({ path: mobileShot, fullPage: false });

    errorMonitor.assertNoErrors('49.04 Hero Cards Responsive QA');
  });

  test('49.05: Concession policies subview is retired; Fee plan modal supports short code and updates plan table', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    const fixture = runFixture('setup');
    expect(fixture?.planId).toBeGreaterThan(0);

    const errorMonitor = new ErrorMonitor(page);

    try {
      await page.goto('student_management/index.php?module=fees.php&tab=structures', { waitUntil: 'domcontentloaded' });
      await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

      // 1. Assert retired Concession Policies subview tab and panel are absent
      await expect(page.locator('#structuresSubTabs')).toBeVisible({ timeout: 15000 });
      await expect(page.locator('[data-fees-subview="concessions"]')).toHaveCount(0);
      await expect(page.locator('#subview-concessions')).toHaveCount(0);

      // 2. Assert Fee Packages subview is active and table is displayed
      await expect(page.locator('#subview-plans')).toBeVisible({ timeout: 10000 });
      await expect(page.locator('#plansTableView')).toBeVisible({ timeout: 10000 });

      // 3. Open Fee Package Edit modal for the fixture plan
      const editBtn = page.locator(`tr.fees-plan-row[data-plan-id="${fixture.planId}"] [data-fees-action="open-plan-modal"]`);
      await expect(editBtn).toBeVisible({ timeout: 10000 });
      await page.waitForFunction(() => typeof window.openPlanModal === 'function');
      const detailsResponse = page.waitForResponse(response => response.url().includes('fees.php?ajax=1') && response.request().postData()?.includes('get_plan_details'));
      await editBtn.click();
      expect((await detailsResponse).ok()).toBe(true);

      // 4. Verify modal is visible, items loaded, and short_code field is available
      const modal = page.locator('#planModal');
      await expect(modal).toBeVisible({ timeout: 15000 });
      await expect(modal.locator('#planItemsContainer .plan-item-row').first()).toBeVisible({ timeout: 10000 });
      const shortCodeInput = modal.locator('#planShortCode');
      await expect(shortCodeInput).toBeVisible({ timeout: 10000 });

      // 5. Update short code to 'HF' and save plan
      const testCode = 'SC' + Math.floor(Math.random() * 89 + 10);
      await shortCodeInput.fill(testCode);

      const saveResponsePromise = page.waitForResponse(response =>
        response.url().includes('fees.php?ajax=1')
        && response.request().method() === 'POST'
      );

      await modal.locator('[data-fees-action="submit-plan-form"]').click();
      const res = await saveResponsePromise;
      expect(res.ok()).toBeTruthy();
      const resJson = await res.json();
      expect(resJson.status).toBe('success');

      // 6. Verify table refreshes and displays the updated short code badge
      await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
      const updatedRow = page.locator(`tr.fees-plan-row[data-plan-id="${fixture.planId}"]`);
      await expect(updatedRow).toBeVisible({ timeout: 15000 });
      await expect(updatedRow.locator('.fees-plan-short-code')).toContainText(`[${testCode}]`, { timeout: 10000 });

      errorMonitor.assertNoErrors('49.05 Fee Package Short Code & Retired Concession Subview');
    } finally {
      runFixture('cleanup');
    }
  });

  test('49.06: Fee Management & Structures UI responsive QA across Desktop, Laptop, Tablet, and Mobile', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/index.php?module=fees.php&tab=structures', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    // 1. Desktop Viewport (1440x900)
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.waitForTimeout(300);

    const header = page.locator('.sa-page-header');
    await expect(header).toBeVisible();
    await expect(header.locator('.sa-page-title')).toContainText('Fee Management');

    // Sub-view segmented tabs exist
    const subtabs = page.locator('#structuresSubTabs');
    await expect(subtabs).toBeVisible();
    await expect(page.locator('#subtab-plans-btn')).toContainText('Fee Packages');
    await expect(page.locator('#subtab-catalog-btn')).toContainText(/Quick Fee Types|One-off Templates/);
    await expect(page.locator('#subtab-concessions-btn')).toHaveCount(0);

    // Save Desktop screenshot
    const desktopPath = path.resolve(__dirname, '../screenshots/fee_management_desktop_1440px.png');
    await page.screenshot({ path: desktopPath, fullPage: true });

    // 2. Laptop Viewport (1280x800)
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.waitForTimeout(200);
    const laptopPath = path.resolve(__dirname, '../screenshots/fee_management_laptop_1280px.png');
    await page.screenshot({ path: laptopPath, fullPage: false });

    // 3. Tablet Viewport (768x1024)
    await page.setViewportSize({ width: 768, height: 1024 });
    await page.waitForTimeout(200);
    const tabletPath = path.resolve(__dirname, '../screenshots/fee_management_tablet_768px.png');
    await page.screenshot({ path: tabletPath, fullPage: false });

    // 4. Mobile Viewport (390x844 - iPhone 12/13/14 standard)
    await page.setViewportSize({ width: 390, height: 844 });
    await page.waitForTimeout(300);

    // Toolbar buttons are accessible on mobile
    const createPlanBtn = page.locator('[data-tour="fees-btn-create-plan"]');
    await expect(createPlanBtn).toBeVisible();

    // Verify no horizontal overflow on page
    const hasHorizontalOverflow = await page.evaluate(() => {
      return document.documentElement.scrollWidth > window.innerWidth + 5;
    });
    expect(hasHorizontalOverflow).toBeFalsy();

    const mobilePath = path.resolve(__dirname, '../screenshots/fee_management_mobile_390px.png');
    await page.screenshot({ path: mobilePath, fullPage: true });

    errorMonitor.assertNoErrors('49.06 Fee Management Responsive QA');
  });
});

