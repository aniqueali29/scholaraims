// @ts-check
'use strict';
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Admissions operational dashboard', () => {
  test.beforeEach(async ({ page }) => {
    if (!credentials.admissions?.email || !credentials.admissions?.password) {
      test.skip(true, 'Admissions credentials are not configured.');
      return;
    }
    await new AuthHelper(page).login(credentials.admissions.email, credentials.admissions.password);
  });

  test('13.01: admissions user receives the authorized Admissions dashboard', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    const dashboard = page.locator('[data-dashboard-view="admissions"]');
    await expect(dashboard).toBeVisible({ timeout: 10000 });
    await expect(page.locator('.dashboard-caption')).toContainText('Seat reservations, fee readiness');
    await expect(page.locator('#admissions-kpi-grid')).toBeVisible();
    await expect(page.locator('#finance-defaulters-card')).toHaveCount(0);
    await expect(page.locator('#teacher-schedule-card')).toHaveCount(0);
    await expect(page.locator('.dashboard-banner .tabs')).toHaveCount(0);
    await expect(page.locator('[data-module="dashboard_home.php?view=finance"]')).toHaveCount(0);
    await expect(page.locator('[data-module="dashboard_home.php?view=admissions"]')).toHaveCount(1);
  });

  test('13.02: KPI row represents canonical workflow and hold stages', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    const cards = page.locator('#admissions-kpi-grid .admission-kpi-card');
    await expect(cards).toHaveCount(6);
    for (const label of [
      'Confirmed Admissions',
      'Awaiting Initial Fees',
      'Details Missing',
      'Ready to Confirm',
      'Active Seat Holds',
      'Expiring in 24 Hours',
    ]) {
      await expect(page.locator('#admissions-kpi-grid')).toContainText(label);
    }
    const values = await cards.locator('.admission-kpi-value').allTextContents();
    expect(values.every(value => /^\d[\d,]*$/.test(value.trim()))).toBe(true);
  });

  test('13.03: workflow funnel shows the four authoritative lifecycle stages', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    const pipeline = page.locator('#admissions-pipeline-card');
    await expect(pipeline).toBeVisible();
    await expect(pipeline.locator('.adm-pipe-item')).toHaveCount(4);
    for (const label of ['Awaiting Payment', 'Details Missing', 'Ready to Confirm', 'Confirmed']) {
      await expect(pipeline).toContainText(label);
    }
    await expect(pipeline.locator('[data-dashboard-module^="admission_reports.php"]')).toHaveCount(5);
  });

  test('13.04: priority queue contains only actionable records and safe drill-downs', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    const queue = page.locator('#admissions-queue-card');
    await expect(queue).toBeVisible();
    await expect(queue).not.toContainText('Confirmed', { useInnerText: true });
    const links = queue.locator('[data-dashboard-module]');
    expect(await links.count()).toBeGreaterThan(0);
    const targets = await links.evaluateAll(nodes => nodes.map(node => node.getAttribute('data-dashboard-module') || ''));
    expect(targets.every(target => target.startsWith('students.php?') || target.startsWith('admission_reports.php?'))).toBe(true);
  });

  test('13.05: capacity and online applications remain separately identified', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#admissions-programs-card')).toBeVisible();
    expect(await page.locator('.admission-capacity-row').count()).toBeGreaterThan(0);
    await expect(page.locator('#admission-health-card')).toContainText('Online applications');
    await expect(page.locator('#admission-health-card')).toContainText('Separate from institutional admissions');
    const body = await page.locator('[data-dashboard-view="admissions"]').innerText();
    expect(body).not.toContain('E2E-TENANT2-999');
    expect(body).not.toContain('Foreign Tenant Applicant');
  });

  test('13.06: quick actions expose only routes the admissions user can open', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    const actions = page.locator('#admissions-quick-actions [data-dashboard-module]');
    await expect(actions.first()).toBeVisible({ timeout: 10000 });
    expect(await actions.count()).toBeGreaterThan(0);
    const valid = [
      'admission_form_vouchers.php',
      'students.php?context=admission&status=all',
      'admission_collect_fees.php',
      'admission_reports.php',
    ];
    const targets = await actions.evaluateAll(nodes => nodes.map(node => node.getAttribute('data-dashboard-module')));
    expect(targets.every(target => valid.includes(target))).toBe(true);
    for (const target of targets) {
      await page.evaluate(url => window.loadModule(url, null, false), target);
      await page.waitForFunction(() => !document.querySelector('#module-content.is-loading'));
      await expect(page.locator('#module-content')).not.toContainText('Access Denied.');
    }
  });

  test('13.07: dashboard renders without PHP or critical browser errors', async ({ page }) => {
    const auth = new AuthHelper(page);
    const monitor = new ErrorMonitor(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#admissions-kpi-grid')).toBeVisible();
    await expect(page.locator('#admissions-pipeline-card')).toBeVisible();
    await expect(page.locator('#admissions-queue-card')).toBeVisible();
    await expect(page.locator('#admissions-programs-card')).toBeVisible();
    await expect(page.locator('#admission-health-card')).toBeVisible();
    await auth.assertNoPhpErrors();
    monitor.assertNoErrors('Admissions operational dashboard');
  });

  test('13.08: mobile dashboard has no page overflow and stacks action records', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#admissions-kpi-grid')).toBeVisible();
    const layout = await page.evaluate(() => {
      const cell = document.querySelector('.admissions-queue-table tbody td');
      return {
        overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
        cellDisplay: cell ? getComputedStyle(cell).display : null,
      };
    });
    expect(layout.overflow).toBe(false);
    if (layout.cellDisplay !== null) expect(layout.cellDisplay).toBe('grid');
  });

  test('13.09: repeated SPA navigation does not start the admin telemetry poller', async ({ page }) => {
    await page.goto('student_management/index.php?module=admission_reports.php', { waitUntil: 'domcontentloaded' });
    for (let i = 0; i < 3; i++) {
      await page.evaluate(() => window.loadModule('dashboard_home.php?view=admissions', null, false));
      await page.locator('#admissions-kpi-grid').waitFor();
      await page.evaluate(() => window.loadModule('students.php?context=admission&status=all', null, false));
      await page.locator('#module-content').waitFor();
    }
    await page.evaluate(() => window.loadModule('dashboard_home.php?view=admissions', null, false));
    await page.locator('#admissions-kpi-grid').waitFor();
    expect(await page.evaluate(() => window.dashboardPoller === null)).toBe(true);
  });

  test('13.10: admissions user cannot switch to an unauthorized dashboard view', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php&view=super_admin', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('[data-dashboard-view="admissions"]')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('.dashboard-banner .tabs')).toHaveCount(0);
  });
});
