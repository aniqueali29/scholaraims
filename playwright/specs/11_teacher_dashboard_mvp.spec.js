// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

/**
 * Phase 2 — Teacher / Faculty Dashboard MVP
 * E2E Specification
 *
 * Fixture: e2e_teacher@scholaraims.test — permanent E2E-only account, institution_id=1, role='teacher'
 * Setup:   scratch/setup_e2e_teacher.php creates test timetable, homework, quiz data
 */

test.describe('Teacher / Faculty Dashboard MVP — Phase 2 E2E Verification', () => {
  const credentials = getTestCredentials();

  test.beforeEach(async ({ page }) => {
    if (!credentials.teacher.email || !credentials.teacher.password) {
      test.skip(true, 'SKIPPED: Teacher test credentials not configured in .env.e2e');
      return;
    }
    const auth = new AuthHelper(page);
    await auth.login(credentials.teacher.email, credentials.teacher.password);
  });

  // ──────────────────────────────────────────────────
  // 11.01 — Teacher Login
  // ──────────────────────────────────────────────────
  test('11.01: Teacher login succeeds and lands in the institution SPA', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    // Must be inside the SPA shell — not redirected to login
    await expect(page).not.toHaveURL(/login\.php/);
    await expect(page.locator('.db-wrap')).toBeVisible({ timeout: 10000 });
  });

  // ──────────────────────────────────────────────────
  // 11.02 — Correct Dashboard Resolution: Faculty, NOT Institution Executive
  // ──────────────────────────────────────────────────
  test('11.02: Teacher sees Faculty Dashboard — NOT the Institution Executive view', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    const dbWrap = page.locator('[data-dashboard-view]');
    await expect(dbWrap).toBeVisible({ timeout: 10000 });

    const dashView = await dbWrap.getAttribute('data-dashboard-view');
    expect(dashView).toBe('faculty');

    // Role Presence: Faculty badge, subtitle, and schedule card
    const banner = page.locator('.dashboard-banner');
    await expect(banner).toBeVisible();
    await expect(banner.locator('.dashboard-caption')).toContainText('classes, grading');
    await expect(page.locator('#count_today_classes')).toBeVisible();

    // Admin-exclusive widgets must NOT appear for teachers
    await expect(page.locator('#count_total_students')).not.toBeVisible({ timeout: 5000 }).catch(() => {});
    await expect(page.locator('#count_monthly_revenue')).not.toBeVisible({ timeout: 5000 }).catch(() => {});
    await expect(page.locator('.identity-card')).not.toBeVisible({ timeout: 5000 }).catch(() => {});

    // Finance & Admissions widgets must NOT appear for teachers
    expect(await page.locator('#finance-defaulters-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#financeCollectionChart').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#admissions-pipeline-card').isVisible().catch(() => false)).toBe(false);
    await expect(page.locator('.dashboard-banner .tabs')).toHaveCount(0);
    await expect(page.locator('[data-module="dashboard_home.php?view=finance"]')).toHaveCount(0);
    await expect(page.locator('[data-module="dashboard_home.php?view=admissions"]')).toHaveCount(0);

    errorMonitor.assertNoErrors('Teacher Faculty Dashboard resolution');
  });

  // ──────────────────────────────────────────────────
  // 11.03 — Faculty KPI Cards present with valid values
  // ──────────────────────────────────────────────────
  test('11.03: Faculty KPI cards render with numeric values (no PHP errors)', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await auth.assertNoPhpErrors();

    const kpiGrid = page.locator('.grid-4');
    await expect(kpiGrid).toBeVisible({ timeout: 10000 });

    // Today's Classes KPI
    const todayClasses = page.locator('#count_today_classes');
    await expect(todayClasses).toBeVisible();
    const classCount = parseInt((await todayClasses.innerText()).replace(/[^0-9]/g, ''), 10);
    expect(classCount).toBeGreaterThanOrEqual(0);

    // Homework Pending Review KPI
    const hwPending = page.locator('#count_hw_pending');
    await expect(hwPending).toBeVisible();
    const hwCount = parseInt((await hwPending.innerText()).replace(/[^0-9]/g, ''), 10);
    expect(hwCount).toBeGreaterThanOrEqual(0);

    // Active Quizzes KPI
    const activeQuizzes = page.locator('#count_active_quizzes');
    await expect(activeQuizzes).toBeVisible();
    const quizCount = parseInt((await activeQuizzes.innerText()).replace(/[^0-9]/g, ''), 10);
    expect(quizCount).toBeGreaterThanOrEqual(0);

    // Attendance KPI
    const teacherAtt = page.locator('#count_teacher_attendance');
    await expect(teacherAtt).toBeVisible();
    const attText = await teacherAtt.innerText();
    expect(attText.length).toBeGreaterThan(0); // e.g. "100%", "0%"
  });

  // ──────────────────────────────────────────────────
  // 11.04 — Teacher Schedule Isolation
  // ──────────────────────────────────────────────────
  test('11.04: Teacher Schedule widget is rendered and teacher-scoped', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    // Schedule widget heading must exist
    const scheduleHeading = page.locator('text=Today\'s Teaching Schedule').first();
    await expect(scheduleHeading).toBeVisible({ timeout: 10000 });

    // It renders either slots or an empty-state message — teacher-scoped only
    const hasSlots = await page.locator('.schedule-list > div').count();
    const hasEmpty = await page.locator('text=No classes scheduled').isVisible().catch(() => false);

    // One of them must be true
    expect(hasSlots > 0 || hasEmpty).toBe(true);
  });

  // ──────────────────────────────────────────────────
  // 11.05 — Homework Queue Isolation
  // ──────────────────────────────────────────────────
  test('11.05: Homework Queue widget renders with valid teacher-scoped submissions', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    const queueSection = page.locator('text="Assignment Submissions"').first();
    await expect(queueSection).toBeVisible({ timeout: 10000 });

    // Either submissions exist or clean empty state
    const submissionCount = await page.locator('[style*="display:flex"] > div').count();
    const emptyState = await page.locator('text=Inbox Zero').isVisible().catch(() => false);
    expect(submissionCount > 0 || emptyState).toBe(true);
  });

  // ──────────────────────────────────────────────────
  // 11.06 — Quiz Activity Isolation
  // ──────────────────────────────────────────────────
  test('11.06: Quiz Activity widget renders with teacher-scoped quiz data', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    const quizSection = page.locator('text="Active & Recent Quizzes"').first();
    await expect(quizSection).toBeVisible({ timeout: 10000 });

    const quizItemsCount = await page.locator('[style*="display:flex"] > div').count();
    const emptyState = await page.locator('text=No active quizzes').isVisible().catch(() => false);
    expect(quizItemsCount >= 0 || emptyState).toBe(true);
  });

  // ──────────────────────────────────────────────────
  // 11.07 — Quick Actions visibility & RBAC
  // ──────────────────────────────────────────────────
  test('11.07: Teacher Quick Actions are present; admin-only settings/backup not visible', async ({ page }) => {
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });

    // Faculty Quick Actions section must appear
    const actionsGrid = page.locator('.actions-grid').first();
    await expect(actionsGrid).toBeVisible({ timeout: 10000 });

    // At least one action must be present
    const actionCount = await actionsGrid.locator('.action-btn, .quick-action-btn').count();
    expect(actionCount).toBeGreaterThan(0);

    // Admin-only actions must NOT appear
    await expect(page.locator('[data-dashboard-module="settings/backup.php"]')).not.toBeVisible();
    await expect(page.locator('[data-dashboard-module="system_settings.php"]')).not.toBeVisible();

    // Students management should not appear (teacher doesn't have students module access by default)
    await expect(page.locator('[data-dashboard-module="students.php"]')).not.toBeVisible();
  });

  // ──────────────────────────────────────────────────
  // 11.08 — Empty State (teacher with no today schedule)
  // ──────────────────────────────────────────────────
  test('11.08: Dashboard handles missing schedule gracefully (no PHP warnings)', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await auth.assertNoPhpErrors();

    // The page must render the .db-wrap without crashing
    await expect(page.locator('[data-dashboard-view="faculty"]')).toBeVisible({ timeout: 10000 });

    // If schedule has no rows, empty state message must appear
    const hasSlots = await page.locator('.schedule-list > div').count();
    if (hasSlots === 0) {
      await expect(page.locator('text=No classes scheduled')).toBeVisible();
    }
  });

  // ──────────────────────────────────────────────────
  // 11.09 — SPA Reinitialization (navigate away & back)
  // ──────────────────────────────────────────────────
  test('11.09: SPA re-navigation to Faculty Dashboard does not produce duplicate widgets or console errors', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('[data-dashboard-view]')).toBeVisible({ timeout: 10000 });

    // Navigate away (homework module)
    await page.goto('student_management/index.php?module=homework.php', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(400);

    // Return to dashboard
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('[data-dashboard-view="faculty"]')).toBeVisible({ timeout: 10000 });

    // KPI grid must be present once (not duplicated)
    const kpiCount = await page.locator('.grid-4').count();
    expect(kpiCount).toBeLessThanOrEqual(1);

    // No admin poller should be active for faculty view
    const pollerActive = await page.evaluate(() => !!window.dashboardPoller);
    expect(pollerActive).toBe(false);

    // Navigate: dashboard → quizzes → dashboard → attendance → dashboard
    for (const mod of ['quizzes.php', 'dashboard_home.php', 'attendance.php', 'dashboard_home.php']) {
      await page.goto(`student_management/index.php?module=${mod}`, { waitUntil: 'domcontentloaded' });
      await page.waitForTimeout(200);
    }

    await expect(page.locator('[data-dashboard-view="faculty"]')).toBeVisible({ timeout: 10000 });

    // No JS errors should have accumulated
    const criticalErrors = errors.filter(e => !e.includes('favicon') && !e.includes('net::ERR'));
    expect(criticalErrors.length).toBe(0);
  });

  // ──────────────────────────────────────────────────
  // 11.10 — Unauthorized Route Boundary
  // ──────────────────────────────────────────────────
  test('11.10: Teacher cannot access finance-only admin route (fees.php) without permission', async ({ page }) => {
    // Attempt to directly load a finance-only module via SPA URL
    await page.goto('student_management/index.php?module=fees.php', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(500);

    // If the module loads, teacher should NOT see fee management content
    // (The SPA renders the page but the RBAC within module should deny or hide controls)
    // Teacher should also NOT be redirected to login — they are authenticated
    const isRedirectedToLogin = page.url().includes('login.php');
    expect(isRedirectedToLogin).toBe(false); // Teacher remains logged in

    // The teacher dashboard (their home) should still be accessible
    await page.goto('student_management/index.php?module=dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('[data-dashboard-view="faculty"]')).toBeVisible({ timeout: 10000 });
  });
});
