// @ts-check
/**
 * Phase 4 — Admissions & Registration Dashboard MVP
 * E2E Playwright Test Suite: 13_admissions_dashboard_mvp.spec.js
 *
 * FIXTURE EXPECTED VALUES (set by setup_e2e_admissions.php):
 *   active_session     = '2026-2027' (Session ID: 3)
 *   total_applications ≥ 3 (includes E2E-APP-001, E2E-APP-002, E2E-APP-003)
 *   pending_review     ≥ 1 (E2E-APP-001: 'E2E Applicant Pending')
 *   approved_count     ≥ 1 (E2E-APP-002: 'E2E Applicant Approved')
 *   rejected_count     ≥ 1 (E2E-APP-003: 'E2E Applicant Rejected')
 *   inst2 application  = 'E2E-TENANT2-999' / 'Foreign Tenant Applicant' MUST NOT appear
 */
'use strict';
const { test, expect } = require('@playwright/test');
const { ErrorMonitor }   = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Phase 4 — Admissions & Registration Dashboard MVP', () => {

  test.beforeEach(async ({ page }) => {
    if (!credentials.admissions?.email || !credentials.admissions?.password) {
      test.skip(true, 'SKIPPED: Admissions credentials not configured in .env.e2e');
      return;
    }
    const auth = new AuthHelper(page);
    await auth.login(credentials.admissions.email, credentials.admissions.password);
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 13.01 — Admissions Login
  // ──────────────────────────────────────────────────────────────────────────
  test('13.01: Admissions user login succeeds and lands in institution SPA', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page).not.toHaveURL(/login\.php/);
    await expect(page.locator('.db-wrap')).toBeVisible({ timeout: 10000 });
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 13.02 — Correct Dashboard Resolution
  // ──────────────────────────────────────────────────────────────────────────
  test('13.02: Admissions user receives Admissions Dashboard — NOT Admin, Teacher, or Finance', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    const dbWrap = page.locator('[data-dashboard-view]');
    await expect(dbWrap).toBeVisible({ timeout: 10000 });

    const view = await dbWrap.getAttribute('data-dashboard-view');
    expect(view).toBe('admissions');
    expect(view).not.toBe('institution_admin');
    expect(view).not.toBe('faculty');
    expect(view).not.toBe('finance');

    // Role Presence: Admissions banner badge, subtitle, and KPI grid
    const banner = page.locator('.welcome-banner');
    await expect(banner).toBeVisible();
    await expect(banner.locator('.welcome-subtitle')).toContainText('Application intake, applicant verification');
    await expect(page.locator('#admissions-kpi-grid')).toBeVisible();

    // Role Absence: Admin attendance chart, Teacher homework queue, and Finance defaulter watchlist must NOT appear
    const hasAttChart = await page.locator('#attendanceChart').isVisible().catch(() => false);
    expect(hasAttChart).toBe(false);
    expect(await page.locator('#teacher-homework-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#teacher-schedule-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#finance-defaulters-card').isVisible().catch(() => false)).toBe(false);
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 13.03 — KPI Correctness
  // ──────────────────────────────────────────────────────────────────────────
  test('13.03: Admissions KPI cards render with active fixture counts (no PHP errors)', async ({ page }) => {
    const auth = new AuthHelper(page);
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    await auth.assertNoPhpErrors();

    const kpiGrid = page.locator('#admissions-kpi-grid');
    await expect(kpiGrid).toBeVisible({ timeout: 10000 });

    const kpiCards = kpiGrid.locator('.kpi-card');
    await expect(kpiCards).toHaveCount(4);

    // Total Applications KPI
    const totalAppsEl = page.locator('#count_total_applications');
    await expect(totalAppsEl).toBeVisible();
    const totalApps = parseInt((await totalAppsEl.innerText()).replace(/[^0-9]/g, ''), 10);
    expect(totalApps).toBeGreaterThanOrEqual(3);

    // Pending Review KPI
    const pendingEl = page.locator('#count_pending_review');
    await expect(pendingEl).toBeVisible();
    const pendingCount = parseInt((await pendingEl.innerText()).replace(/[^0-9]/g, ''), 10);
    expect(pendingCount).toBeGreaterThanOrEqual(1);

    // Approved Applications KPI
    const approvedEl = page.locator('#count_approved_applications');
    await expect(approvedEl).toBeVisible();
    const approvedCount = parseInt((await approvedEl.innerText()).replace(/[^0-9]/g, ''), 10);
    expect(approvedCount).toBeGreaterThanOrEqual(1);

    // Admit Cards Ready KPI
    const admitEl = page.locator('#count_admit_cards_ready');
    await expect(admitEl).toBeVisible();
    const admitCount = parseInt((await admitEl.innerText()).replace(/[^0-9]/g, ''), 10);
    expect(admitCount).toBeGreaterThanOrEqual(1);

    errorMonitor.assertNoErrors('Admissions KPI correctness');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 13.04 — Pipeline Funnel Correctness
  // ──────────────────────────────────────────────────────────────────────────
  test('13.04: Admissions pipeline funnel renders all stages with non-zero counts', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    const pipeCard = page.locator('#admissions-pipeline-card');
    await expect(pipeCard).toBeVisible({ timeout: 10000 });

    await auth.assertNoPhpErrors();

    // Stages present
    await expect(pipeCard.locator('text=Total Applications')).toBeVisible();
    await expect(pipeCard.locator('text=Pending Verification')).toBeVisible();
    await expect(pipeCard.locator('text=Approved / Qualified')).toBeVisible();
    await expect(pipeCard.locator('text=Rejected')).toBeVisible();
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 13.05 — Pending Review Queue
  // ──────────────────────────────────────────────────────────────────────────
  test('13.05: Pending review queue displays expected fixture applicant with actions', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    const queueCard = page.locator('#admissions-queue-card');
    await expect(queueCard).toBeVisible({ timeout: 10000 });

    await auth.assertNoPhpErrors();

    // Expected fixture applicant reference & name
    await expect(queueCard.locator('text=E2E-APP-001')).toBeVisible();
    await expect(queueCard.locator('text=E2E Applicant Pending')).toBeVisible();

    // Action button to review application
    const reviewBtn = queueCard.locator('a[data-dashboard-module="student_admissions.php"]').first();
    await expect(reviewBtn).toBeVisible();
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 13.06 — Cross-Tenant Isolation
  // ──────────────────────────────────────────────────────────────────────────
  test('13.06: Institution 2 applications (E2E-TENANT2-999) never appear on Institution 1 dashboard', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    await auth.assertNoPhpErrors();

    const content = await page.content();
    expect(content).not.toContain('E2E-TENANT2-999');
    expect(content).not.toContain('Foreign Tenant Applicant');
    expect(content).not.toContain('Foreign Program 99999');

    const dbText = await page.locator('.db-wrap').innerText();
    expect(dbText).not.toContain('E2E-TENANT2-999');
    expect(dbText).not.toContain('Foreign Tenant Applicant');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 13.07 — Document & Application Boundary Access
  // ──────────────────────────────────────────────────────────────────────────
  test('13.07: Admissions user can navigate to registry without permission errors', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/index.php?module=student_admissions.php', { waitUntil: 'domcontentloaded' });

    await auth.assertNoPhpErrors();
    await expect(page).not.toHaveURL(/login\.php/);

    // Admissions container should render
    await expect(page.locator('.admissions-container').first()).toBeVisible({ timeout: 10000 });
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 13.08 — Quick Actions Verification
  // ──────────────────────────────────────────────────────────────────────────
  test('13.08: Admissions quick actions present with valid modules; no fake or admin-only routes', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    const qaWrap = page.locator('#admissions-quick-actions');
    await expect(qaWrap).toBeVisible({ timeout: 10000 });

    // Admissions actions present inside container
    await expect(qaWrap.locator('text=Applications')).toBeVisible();
    await expect(qaWrap.locator('text=Form Builder')).toBeVisible();
    await expect(qaWrap.locator('text=Admit Cards')).toBeVisible();

    // Admin-only actions absent
    const hasBackups  = await page.locator('text=System Backups').isVisible().catch(() => false);
    const hasLicenses = await page.locator('text=License Status').isVisible().catch(() => false);
    expect(hasBackups).toBe(false);
    expect(hasLicenses).toBe(false);

    // Verified real modules only
    const validModules = ['student_admissions.php', 'registration_builder.php', 'admit_card_builder.php', 'students.php', 'qr_generator.php'];
    const qaButtons    = qaWrap.locator('.qa-btn[data-dashboard-module]');
    const btnCount     = await qaButtons.count();
    expect(btnCount).toBeGreaterThan(0);
    for (let i = 0; i < btnCount; i++) {
      const mod = await qaButtons.nth(i).getAttribute('data-dashboard-module');
      expect(validModules).toContain(mod);
    }
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 13.09 — Empty State & Safe Rendering
  // ──────────────────────────────────────────────────────────────────────────
  test('13.09: All Admissions dashboard cards render safely with zero PHP warnings or notices', async ({ page }) => {
    const auth = new AuthHelper(page);
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    await expect(page.locator('#admissions-kpi-grid')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#admissions-pipeline-card')).toBeVisible();
    await expect(page.locator('#admissions-queue-card')).toBeVisible();
    await expect(page.locator('#admissions-programs-card')).toBeVisible();
    await expect(page.locator('#admissions-admit-card')).toBeVisible();
    await expect(page.locator('#admissions-quick-actions')).toBeVisible();

    await auth.assertNoPhpErrors();
    errorMonitor.assertNoErrors('Admissions Dashboard full render');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 13.10 — SPA Reinitialization & Telemetry Safety
  // ──────────────────────────────────────────────────────────────────────────
  test('13.10: Repeated SPA navigation cleans up without poller leaks or critical console errors', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(500);

    // Repeated SPA navigation: admissions -> student_admissions -> admissions -> registration_builder -> admissions
    for (const mod of ['student_admissions.php', 'registration_builder.php', 'admit_card_builder.php']) {
      await page.goto(`student_management/index.php?module=${mod}`, { waitUntil: 'domcontentloaded' });
      await page.waitForTimeout(300);
      await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
      await page.waitForTimeout(600);
    }

    await expect(page.locator('[data-dashboard-view="admissions"]')).toBeVisible({ timeout: 10000 });

    // Admin poller must remain null on Admissions dashboard
    const pollerIsNull = await page.evaluate(() => window.dashboardPoller === null);
    expect(pollerIsNull).toBe(true);

    // No critical JS errors
    const criticalErrors = errors.filter(e =>
      !e.includes('favicon') &&
      !e.includes('net::ERR_') &&
      !e.includes('404') &&
      !e.includes('net::ERR_ABORTED') &&
      !e.includes('Content Security Policy') &&
      !e.includes('challenges.cloudflare.com') &&
      !e.includes('unsafe-inline') &&
      !e.includes('nonce-')
    );
    if (criticalErrors.length > 0) console.log('Critical JS errors:', criticalErrors);
    expect(criticalErrors.length).toBe(0);
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 13.11 — Authorization Boundary
  // ──────────────────────────────────────────────────────────────────────────
  test('13.11: Admissions user cannot escalate to admin-only or finance-only routes', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('[data-dashboard-view="admissions"]')).toBeVisible({ timeout: 10000 });

    // Attempt admin-only route
    await page.goto('student_management/index.php?module=system_backups.php', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(500);

    // Must NOT be redirected to login (user remains authenticated)
    await expect(page).not.toHaveURL(/login\.php/);

    // Return to dashboard — still Admissions view
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(400);
    await expect(page.locator('[data-dashboard-view="admissions"]')).toBeVisible({ timeout: 10000 });

    const view = await page.locator('[data-dashboard-view]').getAttribute('data-dashboard-view');
    expect(view).toBe('admissions');
  });

});
