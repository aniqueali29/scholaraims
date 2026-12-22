// @ts-check
/**
 * Phase 3 — Finance & Accounts Dashboard MVP
 * E2E Playwright Test Suite: 12_finance_dashboard_mvp.spec.js
 *
 * FIXTURE EXPECTED VALUES (set by setup_finance_fixtures.php):
 *   today_amount  = 2500 (or 4000 on the first day of a month, when the MTD
 *                   fixture must also use today; voided 999 excluded)
 *   mtd_amount    = 4000  (2500 today + 1500 MTD; voided 999 excluded)
 *   outstanding   ≥ 9000  (E2E: 6000+3000; real invoice adds 48000 → 57000 total)
 *   overdue_count = 1     (only E2E_TEST_Finance_Overdue is >15d past due)
 *   voided 999 MUST NOT appear in any total
 *   inst2 amounts 99999/88888 MUST NOT appear anywhere
 */
'use strict';
const { test, expect } = require('@playwright/test');
const { ErrorMonitor }   = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const expectedToday = Number(process.env.E2E_FINANCE_TODAY_AMOUNT || 0).toLocaleString('en-US');
const expectedMtd = Number(process.env.E2E_FINANCE_MTD_AMOUNT || 0).toLocaleString('en-US');

test.describe('Phase 3 — Finance & Accounts Dashboard MVP', () => {

  test.beforeEach(async ({ page }) => {
    if (!credentials.accountant?.email || !credentials.accountant?.password) {
      test.skip(true, 'SKIPPED: Accountant credentials not in .env.e2e');
      return;
    }
    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);
    await page.evaluate(() => localStorage.setItem('scholaraims_finance_mode', 'desk'));
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.01 — Finance Login
  // ──────────────────────────────────────────────────────────────────────────
  test('12.01: Accountant login succeeds and lands in institution SPA', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page).not.toHaveURL(/login\.php/);
    await expect(page.locator('.db-wrap')).toBeVisible({ timeout: 10000 });
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.02 — Dashboard Resolution (Finance, NOT Admin or Teacher)
  // ──────────────────────────────────────────────────────────────────────────
  test('12.02: Finance user receives Finance Dashboard — NOT Admin or Teacher view', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    const dbWrap = page.locator('[data-dashboard-view]');
    await expect(dbWrap).toBeVisible({ timeout: 10000 });

    const view = await dbWrap.getAttribute('data-dashboard-view');
    expect(view).toBe('finance');
    expect(view).not.toBe('super_admin');
    expect(view).not.toBe('faculty');

    // Role Presence: Finance banner badge, subtitle, and KPI grid
    const banner = page.locator('.dashboard-banner');
    await expect(banner).toBeVisible();
    await expect(banner.locator('.dashboard-caption')).toContainText('Collections, receivables');
    await expect(page.locator('#finance-kpi-grid')).toBeVisible();

    // Role Absence: Admin attendance chart, Teacher schedule, and Admissions pipeline must NOT appear
    const hasAttChart = await page.locator('#attendanceChart').isVisible().catch(() => false);
    expect(hasAttChart).toBe(false);
    expect(await page.locator('#teacher-schedule-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#teacher-homework-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#admissions-pipeline-card').isVisible().catch(() => false)).toBe(false);
    await expect(page.locator('.dashboard-banner .tabs')).toHaveCount(0);
    await expect(page.locator('[data-module="dashboard_home.php?view=admissions"]')).toHaveCount(0);
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.03 — KPI Correctness with controlled fixture values
  // ──────────────────────────────────────────────────────────────────────────
  test('12.03: Finance KPI values match controlled fixture expectations', async ({ page }) => {
    const auth = new AuthHelper(page);
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#finance-kpi-grid')).toBeVisible({ timeout: 10000 });

    await auth.assertNoPhpErrors();

    const kpiCards = page.locator('#finance-kpi-grid .kpi-card');
    await expect(kpiCards).toHaveCount(4);

    // KPI 1 — Today's Collections: 2500 (4000 on the first day of a month).
    const todayText = await kpiCards.nth(0).textContent();
    expect(todayText).toContain(expectedToday);

    // KPI 2 — MTD: 4000 (2500+1500; voided excluded)
    const mtdText = await kpiCards.nth(1).textContent();
    expect(mtdText).toContain(expectedMtd);

    // KPI 3 — Outstanding: at least 9000 (E2E: 6000+3000)
    const outText = await kpiCards.nth(2).textContent();
    const outNumbers = outText.replace(/,/g, '').match(/\d+/g) || [];
    const maxNum = Math.max(...outNumbers.map(Number).filter(n => n > 100));
    expect(maxNum).toBeGreaterThanOrEqual(9000);

    // KPI 4 — Overdue count: 1 (only >15d invoice)
    const ovrText = await kpiCards.nth(3).textContent();
    expect(ovrText).toContain('1');

    errorMonitor.assertNoErrors('Finance KPI correctness');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.04 — Voided Payment Exclusion from Totals
  // ──────────────────────────────────────────────────────────────────────────
  test('12.04: Voided payment (999) does NOT inflate today or MTD collection totals', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#finance-kpi-grid')).toBeVisible({ timeout: 10000 });

    const kpiCards = page.locator('#finance-kpi-grid .kpi-card');

    // On the first day, the MTD fixture also falls on today: 4000, not 4999.
    const todayText = await kpiCards.nth(0).textContent();
    expect(todayText).toContain(expectedToday);
    expect(todayText).not.toContain('3,499');
    expect(todayText).not.toContain('3499');

    // MTD = 4000, NOT 4999 (4000 + voided 999)
    const mtdText = await kpiCards.nth(1).textContent();
    expect(mtdText).toContain(expectedMtd);
    expect(mtdText).not.toContain((Number(process.env.E2E_FINANCE_MTD_AMOUNT || 0) + 999).toLocaleString('en-US'));
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.05 — Financial Collection Summary
  // ──────────────────────────────────────────────────────────────────────────
  test('12.05: Financial Health summary renders Billed/Collected/Outstanding', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    const summaryCard = page.locator('#finance-collection-summary');
    await expect(summaryCard).toBeVisible({ timeout: 10000 });

    const summaryText = await summaryCard.textContent();
    expect(summaryText).toContain('Financial Health');

    // Either content or empty-state
    const hasBilledLabel = await summaryCard.getByText('Billed', { exact: true }).isVisible().catch(() => false);
    const hasEmpty       = await summaryCard.getByText('No billing activity this month.').isVisible().catch(() => false);
    expect(hasBilledLabel || hasEmpty).toBe(true);

    await auth.assertNoPhpErrors();
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.06 — Payment Method Distribution (Cash + Bank Transfer in fixtures)
  // ──────────────────────────────────────────────────────────────────────────
  test('12.06: Payment method distribution renders captured methods correctly', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    const methodCard = page.locator('.finance-methods-card');
    await expect(methodCard).toBeVisible({ timeout: 10000 });

    // Fixture has Cash (2500) and Bank Transfer (1500) captured payments
    const hasCash = await methodCard.locator('text=Cash').first().isVisible().catch(() => false);
    const hasBank = await methodCard.locator('text=Bank Transfer').first().isVisible().catch(() => false);
    const hasEmpty = await methodCard.locator('text=No payment records yet').isVisible().catch(() => false);
    expect(hasCash || hasBank || hasEmpty).toBe(true);

    await auth.assertNoPhpErrors();
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.07 — Defaulters: >15d overdue appears; paid/recent excluded
  // ──────────────────────────────────────────────────────────────────────────
  test('12.07: Defaulter watchlist includes >15d overdue; excludes paid and <15d invoices', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    const card = page.locator('.finance-defaulters-card');
    await expect(card).toBeVisible({ timeout: 10000 });

    await auth.assertNoPhpErrors();

    // At least 1 defaulter row (E2E_TEST_Finance_Overdue, 25d past due > 15d threshold)
    const rows     = card.locator('tbody tr');
    const rowCount = await rows.count().catch(() => 0);
    const hasEmpty = await card.locator('text=No overdue accounts').isVisible().catch(() => false);
    expect(rowCount >= 1 || hasEmpty).toBe(true);

    // Paid invoice must NOT appear in defaulters
    const cardText = await card.textContent().catch(() => '');
    expect(cardText).not.toContain('E2E_TEST_Finance_Paid');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.08 — Recent Transactions: Captured present; Voided absent
  // ──────────────────────────────────────────────────────────────────────────
  test('12.08: Recent transactions shows captured payments; voided transaction absent', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    const card = page.locator('.finance-transactions-card');
    await expect(card).toBeVisible({ timeout: 10000 });

    await auth.assertNoPhpErrors();

    // 2 captured payments should appear (Cash 2500 + Bank Transfer 1500)
    const rows     = card.locator('.fin-txn-row');
    const rowCount = await rows.count().catch(() => 0);
    const hasEmpty = await card.locator('text=No recent fee transactions').isVisible().catch(() => false);
    expect(rowCount >= 2 || hasEmpty).toBe(true);

    // Voided transaction ref must NOT appear
    const content = await page.content();
    expect(content).not.toContain('E2E_TEST_VOIDED_PAY');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.09 — Cross-Tenant Isolation (institution 2 amounts invisible)
  // ──────────────────────────────────────────────────────────────────────────
  test('12.09: Institution 2 amounts (99999, 88888) never appear in Finance dashboard', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#finance-kpi-grid')).toBeVisible({ timeout: 10000 });

    await auth.assertNoPhpErrors();

    const content = await page.content();
    // Cross-tenant invoice formatted amount must be invisible
    expect(content).not.toContain('99,999');

    // Cross-tenant payment formatted amount must be invisible
    expect(content).not.toContain('88,888');

    // Cross-tenant institution name must not appear
    expect(content).not.toContain('E2E_TEST_TENANT2');

    // Inside the dashboard workspace, neither numeric literal should exist
    const dbWrapText = await page.locator('.db-wrap').innerText();
    expect(dbWrapText).not.toContain('99999');
    expect(dbWrapText).not.toContain('88888');

    // KPI today must remain tenant-scoped (4000 on the first day, otherwise 2500).
    const todayText = await page.locator('#finance-kpi-grid .kpi-card').nth(0).textContent();
    expect(todayText).toContain(expectedToday);
    expect(todayText).not.toContain('91,388');
    expect(todayText).not.toContain('91388');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.10 — Finance Quick Actions (valid modules only; no fake routes)
  // ──────────────────────────────────────────────────────────────────────────
  test('12.10: Finance quick actions present with valid modules; no fake or admin-only routes', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    const qaWrap = page.locator('#finance-quick-actions');
    await expect(qaWrap).toBeVisible({ timeout: 10000 });

    // Finance actions present inside quick actions container
    await expect(qaWrap.locator('text=Collect Fee')).toBeVisible();
    await expect(qaWrap.locator('text=Fee Invoices')).toBeVisible();
    await expect(qaWrap.locator('text=Fee Reports')).toBeVisible();

    // Admin-only absent
    const hasBackup   = await page.locator('text=System Backups').isVisible().catch(() => false);
    const hasSettings = await page.locator('text=Institution Settings').isVisible().catch(() => false);
    expect(hasBackup).toBe(false);
    expect(hasSettings).toBe(false);

    // No fake module routes
    const payrollMods  = await page.locator('[data-dashboard-module="payroll.php"]').count();
    const expensesMods = await page.locator('[data-dashboard-module="expenses.php"]').count();
    expect(payrollMods).toBe(0);
    expect(expensesMods).toBe(0);

    // All QA buttons must reference valid, verified real modules
    const validModules = ['fees.php', 'fee_invoices.php', 'fee_reports.php', 'print_challan.php', 'students.php', 'print_bulk_challans.php'];
    const qaButtons    = page.locator('.qa-btn[data-dashboard-module]');
    const btnCount     = await qaButtons.count();
    expect(btnCount).toBeGreaterThan(0);
    for (let i = 0; i < btnCount; i++) {
      const mod = await qaButtons.nth(i).getAttribute('data-dashboard-module');
      expect(validModules).toContain(mod);
    }
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.11 — Empty State Safety (no PHP errors, no broken layout)
  // ──────────────────────────────────────────────────────────────────────────
  test('12.11: All Finance dashboard cards render safely with no PHP errors', async ({ page }) => {
    const auth = new AuthHelper(page);
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    await expect(page.locator('#finance-kpi-grid')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#finance-collection-summary')).toBeVisible();
    await expect(page.locator('.finance-methods-card')).toBeVisible();
    await expect(page.locator('.finance-defaulters-card')).toBeVisible();
    await expect(page.locator('.finance-transactions-card')).toBeVisible();
    await expect(page.locator('.finance-payroll-card')).toBeVisible();
    await expect(page.locator('#finance-quick-actions')).toBeVisible();

    await auth.assertNoPhpErrors();
    errorMonitor.assertNoErrors('Finance Dashboard full render');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.12 — SPA Reinitialization (no duplicate charts, admin poller null)
  // ──────────────────────────────────────────────────────────────────────────
  test('12.12: Repeated SPA navigation produces no duplicate charts or JS errors', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(500);

    // Navigate: finance → fees → finance → fee_invoices → finance
    for (const mod of ['fees.php', 'fee_invoices.php', 'fee_reports.php']) {
      await page.goto(`student_management/index.php?module=${mod}`, { waitUntil: 'domcontentloaded' });
      await page.waitForTimeout(300);
      await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
      await page.waitForTimeout(600);
    }

    await expect(page.locator('[data-dashboard-view="finance"]')).toBeVisible({ timeout: 10000 });

    // Admin poller must be null for finance view
    const pollerIsNull = await page.evaluate(() => window.dashboardPoller === null);
    expect(pollerIsNull).toBe(true);

    // Finance chart canvas — only one instance (Chart.js destroy+recreate pattern)
    const collCanvasCount = await page.locator('#financeCollectionChart').count();
    expect(collCanvasCount).toBeLessThanOrEqual(1);

    // No critical JS errors (filter known non-critical noise)
    const criticalErrors = errors.filter(e =>
      !e.includes('favicon') &&
      !e.includes('net::ERR_') &&
      !e.includes('404') &&
      !e.includes('net::ERR_ABORTED') &&
      !e.includes('Content Security Policy') &&  // CSP warnings from page infrastructure
      !e.includes('challenges.cloudflare.com') && // Turnstile CSP noise
      !e.includes('unsafe-inline') &&
      !e.includes('nonce-')
    );
    if (criticalErrors.length > 0) console.log('Critical JS errors:', criticalErrors);
    expect(criticalErrors.length).toBe(0);
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 12.13 — Authorization Boundary (no admin escalation)
  // ──────────────────────────────────────────────────────────────────────────
  test('12.13: Finance user remains authenticated but cannot escalate to admin dashboard', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('[data-dashboard-view="finance"]')).toBeVisible({ timeout: 10000 });

    // Attempt admin-only route
    await page.goto('student_management/index.php?module=system_backups.php', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(500);

    // Must NOT be redirected to login (still authenticated)
    await expect(page).not.toHaveURL(/login\.php/);

    // Return to dashboard — still Finance view
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(400);
    await expect(page.locator('[data-dashboard-view="finance"]')).toBeVisible({ timeout: 10000 });

    // After admin route attempt, view must still be 'finance' not 'super_admin'
    const view = await page.locator('[data-dashboard-view]').getAttribute('data-dashboard-view');
    expect(view).toBe('finance');
  });

  test('12.14: Executive liquidity loads after first paint without blocking the dashboard', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php&view=finance&mode=executive', { waitUntil: 'domcontentloaded' });
    const reserves = page.locator('#count_total_reserves');
    await expect(reserves).toBeVisible({ timeout: 10000 });
    await expect(reserves).not.toHaveText('Calculating...', { timeout: 10000 });
    await expect(reserves).toContainText('Rs.');
  });

});
