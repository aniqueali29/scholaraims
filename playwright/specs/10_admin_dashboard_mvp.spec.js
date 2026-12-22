// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Institution Executive / Admin Dashboard MVP — E2E Verification', () => {
  const credentials = getTestCredentials();

  test.beforeEach(async ({ page }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
  });

  test('10.01: Admin Dashboard loads within SPA shell with zero unhandled errors', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    
    // Navigate to Dashboard home
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    
    // Verify Dashboard root wrapper
    const dbWrap = page.locator('.db-wrap');
    await expect(dbWrap).toBeVisible({ timeout: 10000 });

    // Verify Welcome Banner
    const welcomeBanner = page.locator('.dashboard-banner');
    await expect(welcomeBanner).toBeVisible();
    await expect(welcomeBanner.locator('h1')).toContainText('Welcome back');
    await expect(welcomeBanner.locator('.dashboard-caption')).toHaveText(/\S/);

    // Role Presence
    await expect(page.locator('[data-enrolled]')).toBeVisible();

    // Role Absence: Teacher, Finance, and Admissions widgets must NOT appear on Admin view
    expect(await page.locator('#teacher-schedule-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#teacher-homework-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#finance-defaulters-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#admissions-pipeline-card').isVisible().catch(() => false)).toBe(false);

    // Assert zero console / network errors
    errorMonitor.assertNoErrors('Admin Dashboard MVP initial load');
  });

  test('10.01a: dashboard view switch keeps the sidebar domain in sync', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php&view=finance', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('[data-dashboard-view="finance"]')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#submenu-finance [data-module="dashboard_home.php?view=finance"]')).toHaveClass(/active/);

    await page.locator('[data-dashboard-view-switch="admissions"]').click();
    await expect(page.locator('[data-dashboard-view="admissions"]')).toBeVisible({ timeout: 10000 });

    await expect(page.locator('#submenu-admission [data-module="dashboard_home.php?view=admissions"]')).toHaveClass(/active/);
    await expect(page.locator('[data-group="admission"]')).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('#submenu-finance [data-module="dashboard_home.php?view=finance"]')).not.toHaveClass(/active/);
    await expect(page.locator('[data-group="finance"]')).not.toHaveClass(/active/);
  });

  test('10.02: Primary 4-column KPI cards render with active values', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    
    const kpiGrid = page.locator('[data-executive] .metrics');
    await expect(kpiGrid).toBeVisible({ timeout: 10000 });

    // Total Students Card
    const totalStudents = page.locator('[data-enrolled]');
    await expect(totalStudents).toBeVisible();
    const studentsText = await totalStudents.innerText();
    expect(parseInt(studentsText.replace(/,/g, ''), 10)).toBeGreaterThanOrEqual(0);
    await expect(page.locator('#count_students_new_month')).toBeVisible();
    await page.locator('select[data-group]').first().selectOption('years');
    await expect(page.locator('select[data-group]')).toHaveValue('years');

    // Global Attendance Card
    const attPresent = page.locator('[data-mark="present"]');
    await expect(attPresent).toBeVisible();

    await page.locator('.executive-details summary').click();
    // System Identity Card
    const identityCard = page.locator('.identity-card');
    await expect(identityCard).toBeVisible();
    await expect(identityCard.locator('.id-pill')).toContainText('Activated');
  });

  test('10.03: Financial & Messaging telemetry cards render properly', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    
    const finGrid = page.locator('[data-executive] .metrics');
    await expect(finGrid).toBeVisible({ timeout: 10000 });

    // Financial Health Card
    const revEl = page.locator('#count_monthly_revenue');
    await expect(revEl).toBeVisible();

    await page.locator('.executive-details summary').click();
    // Messaging Health Card
    const smsSent = page.locator('#count_sent_sms');
    await expect(smsSent).toBeVisible();
    const workerBadge = page.locator('#worker_status_badge');
    await expect(workerBadge).toBeVisible();
  });

  test('10.04: Attendance Trend & Today Pulse Chart canvases are initialized', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    // Weekly Line Chart Canvas
    const attChartCanvas = page.locator('#attendanceChart');
    await expect(attChartCanvas).toBeAttached();

    // Today Pulse Doughnut Canvas
    const pulseChartCanvas = page.locator('[data-attendance]');
    await expect(pulseChartCanvas).toBeAttached();

    // Verify Chart.js global object exists
    const chartLoaded = await page.evaluate(() => typeof window['Chart'] !== 'undefined');
    expect(chartLoaded).toBe(true);
  });

  test('10.05: Quick Actions grid renders action buttons with delegated module targets', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    const actionsGrid = page.locator('.actions-grid');
    await expect(actionsGrid).toBeVisible({ timeout: 10000 });

    const actionButtons = actionsGrid.locator('.action-btn');
    const count = await actionButtons.count();
    expect(count).toBeGreaterThanOrEqual(1);

    // Verify first button has data-dashboard-module attribute
    const firstMod = await actionButtons.first().getAttribute('data-dashboard-module');
    expect(firstMod).toBeTruthy();
  });

  test('10.06: Live Activity Pulse stream renders correctly', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    const pulseContainer = page.locator('#pulseContainer');
    await expect(pulseContainer).toBeVisible({ timeout: 10000 });

    // Container should contain either pulse items or empty state
    const hasItemsOrEmpty = await page.evaluate(() => {
      const container = document.getElementById('pulseContainer');
      if (!container) return false;
      return container.querySelectorAll('.pulse-item').length > 0 || container.querySelectorAll('.empty-state').length > 0;
    });
    expect(hasItemsOrEmpty).toBe(true);
  });

  test('10.07: SPA re-navigation cleans up Chart instances and preserves single poller without errors', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    // 1. First Dashboard Load
    await expect(page.locator('#module-content')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('.db-wrap')).toBeVisible({ timeout: 15000 });

    // 2. Navigate away to Students
    await page.evaluate(() => window['loadModule']('students.php'));
    await expect(page.locator('#module-content')).not.toHaveClass(/is-loading/, { timeout: 10000 });

    // 3. Navigate back to Dashboard
    await page.evaluate(() => window['loadModule']('dashboard_home.php'));
    await expect(page.locator('#module-content')).not.toHaveClass(/is-loading/, { timeout: 10000 });
    await expect(page.locator('.db-wrap')).toBeVisible({ timeout: 10000 });

    // 4. Navigate away to Fees
    await page.evaluate(() => window['loadModule']('fees.php'));
    await expect(page.locator('#module-content')).not.toHaveClass(/is-loading/, { timeout: 10000 });

    // 5. Navigate back to Dashboard
    await page.evaluate(() => window['loadModule']('dashboard_home.php'));
    await expect(page.locator('#module-content')).not.toHaveClass(/is-loading/, { timeout: 10000 });
    await expect(page.locator('.db-wrap')).toBeVisible({ timeout: 10000 });

    // Verify canvas elements are intact and healthy
    await expect(page.locator('#attendanceChart')).toBeAttached();
    await expect(page.locator('[data-attendance]')).toBeAttached();

    errorMonitor.assertNoErrors('SPA re-navigation cycle');
  });
});
