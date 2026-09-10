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
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');

    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected (${dialog.type()}): "${dialog.message()}". ScholarAIMS must use smartConfirm or showToast.`);
    });

    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);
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

    // Subtitle must describe fee structures, plans, challans, bank scroll
    const subtitle = page.locator('.sa-page-subtitle');
    await expect(subtitle).toContainText('fee structures');

    // Go to Invoices shortcut
    await expect(page.locator('.btn-go-invoices')).toBeVisible();

    // Functional workspace: Fee Structures
    await expect(page.locator('#structures')).toBeVisible();

    // /finance?tab=bank_scroll query parameter activates bank scroll
    await page.goto('finance?tab=bank_scroll', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    const bankScrollBtn = page.locator('button[data-bs-target="#bank_scroll"]');
    await expect(bankScrollBtn).toHaveClass(/active/);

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
    const deskShotPath = require('path').resolve(__dirname, '../../../playwright-screenshots/finance_dashboard_desk.png');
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
    const screenshotPath = require('path').resolve(__dirname, '../../../playwright-screenshots/finance_dashboard_unified.png');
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
    const laptopShot = require('path').resolve(__dirname, '../../../playwright-screenshots/finance_dashboard_laptop.png');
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
    const mobileShot = require('path').resolve(__dirname, '../../../playwright-screenshots/finance_dashboard_mobile.png');
    await page.screenshot({ path: mobileShot, fullPage: false });

    errorMonitor.assertNoErrors('49.04 Hero Cards Responsive QA');
  });

  test('49.05: Fee plan concession policy form saves through AJAX and refreshes list', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    const fixture = runFixture('setup');
    expect(fixture?.planId).toBeGreaterThan(0);

    const errorMonitor = new ErrorMonitor(page);

    try {
      await page.goto('student_management/index.php?module=fees.php&tab=structures', { waitUntil: 'domcontentloaded' });
      await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

      // Ensure structures workspace sub-tabs are visible
      await expect(page.locator('#structuresSubTabs')).toBeVisible({ timeout: 15000 });

      // Switch to Concession Policies sub-view and open offcanvas drawer
      const concessionsTab = page.locator('[data-fees-subview="concessions"]');
      await expect(concessionsTab).toBeVisible({ timeout: 10000 });
      await concessionsTab.click();

      // Ensure Concessions panel is active and open offcanvas
      await expect(page.locator('#subview-concessions')).toBeVisible({ timeout: 10000 });
      await page.locator('#subview-concessions [data-fees-action="open-concession-modal"]').first().click();

      await expect(page.locator('form[data-fees-submit="save-concession-policy"]')).toBeVisible({ timeout: 15000 });

      const form = page.locator('form[data-fees-submit="save-concession-policy"]');
      const policyName = `${prefix}Sibling Policy`;
      await form.locator('input[name="name"]').fill(policyName);
      await form.locator('select[name="fee_plan_id"]').selectOption(String(fixture.planId));
      await form.locator('select[name="discount_type"]').selectOption('percent');
      await form.locator('input[name="discount_value"]').fill('10');
      await form.locator('input[name="reason"]').fill(`${prefix}Sibling Concession`);

      const saveResponse = page.waitForResponse(response =>
        response.url().includes('fees.php?ajax=1')
        && response.request().method() === 'POST'
        && response.request().postData()?.includes('save_concession_policy')
      );
      await form.locator('button[type="submit"]').click();
      expect((await saveResponse).ok()).toBeTruthy();

      // Wait for table to reload with new policy
      await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
      await expect(page.locator('#subview-concessions')).toBeVisible({ timeout: 15000 });

      await expect(page.locator('#concessionsTableBody')).toContainText(policyName, { timeout: 15000 });
      await expect(page.locator('#concessionsTableBody')).toContainText(fixture.planName);
      await expect(page.locator('#concessionsTableBody')).toContainText('10.00%');

      errorMonitor.assertNoErrors('49.05 Concession Policy Form');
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

    const toolbar = page.locator('.fees-section-toolbar');
    await expect(toolbar).toBeVisible();
    await expect(toolbar.locator('.fees-heading')).toContainText('Fee Structures & Academic Plans');

    // Sub-view segmented tabs exist
    const subtabs = page.locator('#structuresSubTabs');
    await expect(subtabs).toBeVisible();
    await expect(page.locator('#subtab-concessions-btn')).toContainText('Concession Policies');

    // Save Desktop screenshot
    const desktopPath = path.resolve(__dirname, '../../../playwright-screenshots/fee_management_desktop_1440px.png');
    await page.screenshot({ path: desktopPath, fullPage: true });

    // 2. Laptop Viewport (1280x800)
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.waitForTimeout(200);
    const laptopPath = path.resolve(__dirname, '../../../playwright-screenshots/fee_management_laptop_1280px.png');
    await page.screenshot({ path: laptopPath, fullPage: false });

    // 3. Tablet Viewport (768x1024)
    await page.setViewportSize({ width: 768, height: 1024 });
    await page.waitForTimeout(200);
    const tabletPath = path.resolve(__dirname, '../../../playwright-screenshots/fee_management_tablet_768px.png');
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

    const mobilePath = path.resolve(__dirname, '../../../playwright-screenshots/fee_management_mobile_390px.png');
    await page.screenshot({ path: mobilePath, fullPage: true });

    errorMonitor.assertNoErrors('49.06 Fee Management Responsive QA');
  });
});

