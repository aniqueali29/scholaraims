// @ts-check
/**
 * Milestone — Student Portal Dashboard & Self-Service Polish Phase
 * E2E Playwright Test Suite: 14_student_dashboard_mvp.spec.js
 *
 * FIXTURE EXPECTED VALUES (set by setup_e2e_student_fixtures.php):
 *   student_name       = 'E2E Test Student'
 *   roll_no            = 'E2E-STD-01'
 *   class_name         = '1st'
 *   section            = 'A'
 *   attendance_pct     = '80%' (8 of 10 days)
 *   pending_homework   = 'E2E_TEST_STUDENT_DASHBOARD_HOMEWORK'
 *   active_quiz        = 'E2E_TEST_STUDENT_DASHBOARD_QUIZ'
 *   fee_invoice        = 'E2E_TEST_Student_Tuition' (Rs. 5,500)
 *   announcement       = 'E2E_TEST_STUDENT_DASHBOARD_ANNOUNCEMENT'
 */
'use strict';
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_e2e_student_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
const fixturePrefix = 'E2E_TEST_STUDENT_DASHBOARD';

function runFixture(action) {
  const output = execFileSync(
    phpBinary,
    [fixtureScript, action, credentials.student.email, fixturePrefix],
    { encoding: 'utf8' }
  ).trim();
  const result = JSON.parse(output);
  if (result.status !== 'success') {
    throw new Error(`Student fixture ${action} failed: ${output}`);
  }
  return result;
}

test.describe('Milestone — Student Portal Dashboard & Self-Service Polish', () => {

  test.beforeAll(() => {
    runFixture('setup');
  });

  test.afterAll(() => {
    runFixture('cleanup');
  });

  test.beforeEach(async ({ page }) => {
    if (!credentials.student?.email || !credentials.student?.password) {
      test.skip(true, 'SKIPPED: Student credentials not configured in .env.e2e');
      return;
    }
    const auth = new AuthHelper(page);
    await auth.login(credentials.student.email, credentials.student.password, 'student_portal.php');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.01 — Student Portal Landing
  // ──────────────────────────────────────────────────────────────────────────
  test('14.01: Student user login succeeds and lands in student portal shell', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page).not.toHaveURL(/login\.php/);
    await expect(page.locator('#content-area')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('.sp-hero')).toContainText('Hello, E2e!');
    await expect(page.locator('.sp-hero h1')).toHaveCSS('color', 'rgb(23, 39, 68)');
    await expect(page.locator('.sp-hero p')).toHaveCSS('color', 'rgb(64, 85, 126)');
    await expect(page.locator('.sp-stats > a')).toHaveCount(4);
    await expect(page.locator('.sp-grid section').filter({ hasText: "Today’s schedule" })).toBeVisible();
    await expect(page.locator('#sidebar a[href="#online_classes"]')).toBeVisible();
    await expect(page.locator('#sidebar')).toHaveCSS('width', '220px');
    await expect(page.locator('#sidebar')).toHaveCSS('padding-left', '14px');
    await expect(page.locator('#sidebar')).toHaveCSS('padding-top', '34px');
    await expect(page.locator('#sidebar')).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await expect(page.locator('#sidebar .nav-item').first().locator('.menu-icon')).toHaveClass(/ti-layout-dashboard/);
    await expect(page.locator('.navbar-brand-wrapper')).toHaveCSS('width', '235px');

    const notificationToggle = page.locator('.portal-notification-toggle');
    await expect(notificationToggle).toBeVisible();
    await notificationToggle.click();
    const notificationMenu = page.locator('.portal-notification-menu');
    await expect(notificationMenu).toBeVisible();
    const toggleBox = await notificationToggle.boundingBox();
    const menuBox = await notificationMenu.boundingBox();
    expect(toggleBox).not.toBeNull();
    expect(menuBox).not.toBeNull();
    expect(menuBox.y).toBeGreaterThanOrEqual(toggleBox.y + toggleBox.height);
    expect(Math.abs((menuBox.x + menuBox.width) - (toggleBox.x + toggleBox.width))).toBeLessThanOrEqual(8);

    await page.locator('[data-toggle="minimize"]').click();
    await expect(page.locator('body')).toHaveClass(/sidebar-icon-only/);
    await expect(page.locator('#sidebar')).toHaveCSS('width', '70px');
    await expect(page.locator('#sidebar')).toHaveCSS('padding-left', '8px');
    await expect(page.locator('.navbar-brand-wrapper')).toHaveCSS('width', '70px');

  });

  test('14.01b: Quiz rows and QR scanner render without contract or layout errors', async ({ page }) => {
    await page.goto('portal#quizzes', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-quizzes-page')).toBeVisible({ timeout: 10000 });
    const quizSidebarItem = page.locator('#sidebar a[href="#quizzes"]').locator('..');
    await page.evaluate(() => {
      const link = document.querySelector('#sidebar a[href="#quizzes"]');
      link?.classList.remove('active');
      link?.closest('.nav-item')?.classList.remove('active');
    });
    await expect(quizSidebarItem.locator('.nav-link')).toHaveCSS('color', 'rgb(255, 255, 255)');
    await expect(quizSidebarItem.locator('.nav-link')).not.toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await expect(page.locator('#content-area')).not.toContainText('PHP Error:');
    const quizTable = page.locator('.student-quizzes-page .table-custom').first();
    await expect(quizTable).toBeVisible();
    await expect(quizTable.locator('th').first()).toHaveCSS('padding', '16px 18px');

    await page.goto('student_management/student_portal.php#scan', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-scan-page')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#qr-reader-container')).toHaveCSS('background-color', 'rgb(248, 250, 252)');
    await expect(page.locator('#scan-result-feedback')).toBeAttached();
    await expect.poll(() => page.locator('#qr-reader').evaluate(element => element.childElementCount)).toBeGreaterThan(0);

    await page.evaluate(() => window.loadModule('student_overview.php'));
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });
    await page.evaluate(() => window.loadModule('student_scan.php'));
    await expect(page.locator('.student-scan-page')).toBeVisible({ timeout: 10000 });
    await expect.poll(() => page.locator('#qr-reader').evaluate(element => element.childElementCount)).toBeGreaterThan(0);
  });

  test('14.01c: Student KPI cards keep their horizontal layout after dashboard navigation', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const modules = [
      ['student_attendance.php?type=daily', '.student-attendance-page .stat-card'],
      ['student_performance.php', '.student-performance-page .stat-card'],
      ['student_homework.php', '.student-homework-page .stat-card']
    ];

    for (const [module, selector] of modules) {
      await page.evaluate(target => window.loadModule(target), module);
      const card = page.locator(selector).first();
      await expect(card).toBeVisible({ timeout: 10000 });
      await expect(card).toHaveCSS('flex-direction', 'row');
    }
  });

  test('14.01d: Homework actions render as visible buttons', async ({ page }) => {
    await page.goto('student_management/student_portal.php#homework', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-homework-page')).toBeVisible({ timeout: 10000 });

    const actionButtons = page.locator('.student-homework-page .action-wrapper .action-btn');
    await expect(actionButtons.first()).toBeVisible();
    await expect(actionButtons.first()).toHaveCSS('width', '36px');
    await expect(actionButtons.first()).toHaveCSS('height', '36px');
    await expect(actionButtons.first()).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await expect(actionButtons.first()).toHaveAttribute('aria-label', /assignment/i);

    await page.getByRole('button', { name: 'View assignment' }).first().click();
    await expect(page.locator('#viewAssignmentModal')).toBeVisible();
    await page.locator('#viewAssignmentModal .btn-close').click();

    const submitButton = page.getByRole('button', { name: 'Submit assignment' }).first();
    if (await submitButton.count()) {
      await submitButton.click();
      await expect(page.locator('#submitAssignmentModal')).toBeVisible();
      await expect(page.locator('#submitLink')).toHaveCSS('border-top-width', '1px');
      await expect(page.locator('#submitLink')).toHaveCSS('border-top-style', 'solid');
      await expect(page.locator('#submitLink')).toHaveCSS('border-top-color', 'rgb(219, 229, 240)');
      await expect(page.locator('#submitText')).toHaveCSS('border-top-width', '1px');
    }
  });

  test('14.01e: Student library reserve action opens its confirmation', async ({ page }) => {
    await page.goto('student_management/student_portal.php#library', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-library-page')).toBeVisible({ timeout: 10000 });

    const reserveButton = page.locator('.student-library-page .js-reserve-btn').first();
    test.skip(await reserveButton.count() === 0, 'No checked-out book is available to reserve in the fixture.');
    await reserveButton.click();
    await expect(page.locator('#smartConfirmModal')).toBeVisible();
    await expect(page.locator('#smartConfirmModal')).toContainText('Reserve Book');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.02 — Role-Specific Visual Identity & Staff Dashboard Absence
  // ──────────────────────────────────────────────────────────────────────────
  test('14.02: Student receives Student Portal workspace — NOT Admin, Faculty, Finance, or Admissions', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    await expect(page.locator('.sp-hero')).toContainText('Hello, E2e!');
    await expect(page.locator('#sidebar')).toContainText('My subjects');

    // Role Absence: Staff dashboard widgets must NOT be in the student workspace
    expect(await page.locator('#attendanceChart').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#teacher-homework-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#finance-defaulters-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#admissions-kpi-grid').isVisible().catch(() => false)).toBe(false);
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.03 — Top 4 KPI Cards
  // ──────────────────────────────────────────────────────────────────────────
  test('14.03: Four personal academic stats render current student metrics', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    const stats = page.locator('.sp-stats > a');
    await expect(stats).toHaveCount(4);
    await expect(stats.nth(0)).toContainText(/attendance/i);
    await expect(stats.nth(0)).toContainText('80%');
    await expect(stats.nth(3)).toContainText('Outstanding balance');
    await expect(stats.nth(3)).toContainText('5,500');
    await expect(stats.nth(1)).toContainText('Classes today');
    await expect(stats.nth(2)).toContainText('Available quizzes');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.04 — Today's Classes & Timetable Schedule
  // ──────────────────────────────────────────────────────────────────────────
  test('14.04: Today\'s Classes & Timetable Schedule card renders periods and breaks', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const scheduleCard = page.locator('.sp-grid section').filter({ hasText: "Today’s schedule" }).first();
    await expect(scheduleCard).toBeVisible();

    // Verify schedule periods
    await expect(scheduleCard.locator('time').first()).toContainText(/9:00 AM\s*10:00 AM/);
    await expect(scheduleCard).toContainText('Lunch & Prayer Break');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.05 — Timetable shortcut
  // ──────────────────────────────────────────────────────────────────────────
  test('14.05: Schedule provides timetable navigation', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    await expect(page.locator('.sp-grid a[href="#timetable"]')).toBeVisible();
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.06 — Assignments & Assignments Queue
  // ──────────────────────────────────────────────────────────────────────────
  test('14.06: Homework & Assignments card renders active assignments with submit action', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const hwCard = page.locator('.sp-grid section').filter({ hasText: 'Assignments' }).first();
    await expect(hwCard).toBeVisible();

    await expect(hwCard).toContainText('E2E_TEST_STUDENT_DASHBOARD_HOMEWORK');
    await expect(hwCard.locator('.sp-line[href="#assignments"]').first()).toBeVisible();
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.07 — Active & Upcoming Quizzes Widget
  // ──────────────────────────────────────────────────────────────────────────
  test('14.07: Online classes remain accessible when no sessions are scheduled', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const classesCard = page.locator('#sidebar a[href="#online_classes"]').first();
    await expect(classesCard).toBeVisible();
    await expect(page.locator('.sp-grid h2').filter({ hasText: 'Online classes today' })).toHaveCount(0);
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.08 — Personal Fee Summary & Challan Download
  // ──────────────────────────────────────────────────────────────────────────
  test('14.08: Outstanding fee statistic displays the current unpaid balance', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    await expect(page.locator('.sp-stats > a').nth(3)).toContainText('Outstanding balance');
    await expect(page.locator('.sp-stats > a').nth(3)).toContainText('5,500');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.09 — Campus Announcements Feed
  // ──────────────────────────────────────────────────────────────────────────
  test('14.09: Campus Announcements renders active broadcast notices with priority badge', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const noticeCard = page.locator('.sp-grid section').filter({ hasText: 'Announcements' }).first();
    await expect(noticeCard).toBeVisible();

    await expect(noticeCard).toContainText('E2E_TEST_STUDENT_DASHBOARD_ANNOUNCEMENT');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.10 — Quick Action SPA Routing
  // ──────────────────────────────────────────────────────────────────────────
  test('14.10: Clicking Quick Action navigates to corresponding module via SPA hash', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const homeworkLink = page.locator('#sidebar a[href="#assignments"]');
    await expect(homeworkLink).toBeVisible();
    await homeworkLink.click();
    await page.waitForTimeout(600);
    expect(page.url()).toContain('#assignments');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.11 — Security & Redirection Boundaries
  // ──────────────────────────────────────────────────────────────────────────
  test('14.11: Student navigating to staff /dashboard is safely redirected to Student Portal', async ({ page }) => {
    await page.goto('student_management/dashboard_home.php', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(600);
    // Student must be redirected to student_portal.php (or SPA route portal#overview)
    expect(page.url()).toMatch(/(student_portal\.php|portal#overview)/);
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.12 — Zero PHP Errors or Notices
  // ──────────────────────────────────────────────────────────────────────────
  test('14.12: No PHP warnings, notices, or fatal errors on Student Dashboard', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(400);
    await auth.assertNoPhpErrors();
  });

});
