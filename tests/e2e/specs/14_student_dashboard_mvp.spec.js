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
 *   pending_homework   = 'E2E Quantum Physics Assignment'
 *   active_quiz        = 'E2E Midterm Quiz 2026'
 *   fee_invoice        = 'Spring Term Tuition Fee 2026' (Rs. 5,500)
 *   announcement       = 'E2E Campus Spring Festival Announcement'
 */
'use strict';
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Milestone — Student Portal Dashboard & Self-Service Polish', () => {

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
    await expect(page.locator('.welcome-card')).toContainText('Hello, E2E Test Student!');
    await expect(page.locator('.welcome-card h1')).toHaveCSS('color', 'rgb(255, 255, 255)');
    await expect(page.locator('.welcome-card p')).toHaveCSS('color', 'rgb(255, 255, 255)');
    await expect(page.locator('.s-card')).toHaveCount(4);
    await expect(page.locator('.m-card').filter({ hasText: "Today's Schedule" })).toBeVisible();
    await expect(page.locator('.m-card').filter({ hasText: 'Online Classes Today' })).toBeVisible();
    await expect(page.locator('#sidebar')).toHaveCSS('width', '220px');
    await expect(page.locator('#sidebar')).toHaveCSS('padding-left', '26px');
    await expect(page.locator('#sidebar')).toHaveCSS('padding-top', '34px');
    await expect(page.locator('#sidebar')).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await expect(page.locator('#sidebar .nav-item').first().locator('.menu-icon')).toHaveClass(/mdi-view-dashboard-outline/);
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
    await page.goto('student_management/student_portal.php#quizzes', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-quizzes-page')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#content-area')).not.toContainText('PHP Error:');

    await page.goto('student_management/student_portal.php#scan', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-scan-page')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#qr-reader-container')).toHaveCSS('background-color', 'rgb(248, 250, 252)');
    await expect(page.locator('#scan-result-feedback')).toBeAttached();
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.02 — Role-Specific Visual Identity & Staff Dashboard Absence
  // ──────────────────────────────────────────────────────────────────────────
  test('14.02: Student receives Student Portal workspace — NOT Admin, Faculty, Finance, or Admissions', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    // Role Presence: Student Portal Badge & Welcome Header
    const badge = page.locator('.welcome-role-badge.badge-student');
    await expect(badge).toBeVisible();
    await expect(badge).toContainText('Student Portal');

    const welcomeTitle = page.locator('.welcome-title');
    await expect(welcomeTitle).toContainText('Welcome back, E2E Test Student!');

    const welcomeSub = page.locator('.welcome-subtitle');
    await expect(welcomeSub).toContainText('Class: 1st (A)');
    await expect(welcomeSub).toContainText('Roll: E2E-STD-01');

    // Role Absence: Staff dashboard widgets must NOT be in the student workspace
    expect(await page.locator('#attendanceChart').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#teacher-homework-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#finance-defaulters-card').isVisible().catch(() => false)).toBe(false);
    expect(await page.locator('#admissions-kpi-grid').isVisible().catch(() => false)).toBe(false);
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.03 — Top 4 KPI Cards
  // ──────────────────────────────────────────────────────────────────────────
  test('14.03: 4-Column Top KPI Cards render personal academic metrics', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#student-kpi-grid')).toBeVisible({ timeout: 10000 });

    const kpiGrid = page.locator('#student-kpi-grid');

    // KPI 1: Attendance
    const attKpi = kpiGrid.locator('.kpi-card').nth(0);
    await expect(attKpi).toContainText('My Attendance');
    await expect(attKpi).toContainText('80%');
    await expect(attKpi).toContainText('8 of 10 days attended');

    // KPI 2: Pending Homework
    const hwKpi = kpiGrid.locator('.kpi-card').nth(1);
    await expect(hwKpi).toContainText('Pending Homework');
    await expect(hwKpi).toContainText('1 Task');

    // KPI 3: Upcoming Quizzes
    const quizKpi = kpiGrid.locator('.kpi-card').nth(2);
    await expect(quizKpi).toContainText('Upcoming Quizzes');
    await expect(quizKpi).toContainText('1');

    // KPI 4: Fee Status
    const feeKpi = kpiGrid.locator('.kpi-card').nth(3);
    await expect(feeKpi).toContainText('Fee Status');
    await expect(feeKpi).toContainText('5,500');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.04 — Today's Classes & Timetable Schedule
  // ──────────────────────────────────────────────────────────────────────────
  test('14.04: Today\'s Classes & Timetable Schedule card renders periods and breaks', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const scheduleCard = page.locator('.db-card').filter({ hasText: 'Today\'s Classes' }).first();
    await expect(scheduleCard).toBeVisible();

    // Verify schedule periods
    await expect(scheduleCard).toContainText('9:00 AM - 10:00 AM');
    await expect(scheduleCard).toContainText('Lunch & Prayer Break');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.05 — Student Quick Actions Grid
  // ──────────────────────────────────────────────────────────────────────────
  test('14.05: Student Quick Actions Grid renders 8 direct module navigation buttons', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const qaCard = page.locator('.db-card').filter({ hasText: 'Student Quick Actions' }).first();
    await expect(qaCard).toBeVisible();

    const buttons = qaCard.locator('.action-btn.quick-action-btn');
    await expect(buttons).toHaveCount(8);

    await expect(qaCard).toContainText('Attendance');
    await expect(qaCard).toContainText('Homework');
    await expect(qaCard).toContainText('Quizzes');
    await expect(qaCard).toContainText('Timetable');
    await expect(qaCard).toContainText('Fee Challan');
    await expect(qaCard).toContainText('Notices');
    await expect(qaCard).toContainText('Live Class');
    await expect(qaCard).toContainText('Profile');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.06 — Pending Homework & Assignments Queue
  // ──────────────────────────────────────────────────────────────────────────
  test('14.06: Homework & Assignments card renders active assignments with submit action', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const hwCard = page.locator('.db-card').filter({ hasText: 'Homework & Assignments' }).first();
    await expect(hwCard).toBeVisible();

    await expect(hwCard).toContainText('E2E Quantum Physics Assignment');
    await expect(hwCard.locator('.badge').filter({ hasText: 'Pending' })).toBeVisible();
    await expect(hwCard.locator('button').filter({ hasText: 'Submit' })).toBeVisible();
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.07 — Active & Upcoming Quizzes Widget
  // ──────────────────────────────────────────────────────────────────────────
  test('14.07: Active & Upcoming Quizzes card renders quizzes with Start Quiz button', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const quizCard = page.locator('.db-card').filter({ hasText: 'Active & Upcoming Quizzes' }).first();
    await expect(quizCard).toBeVisible();

    await expect(quizCard).toContainText('E2E Midterm Quiz 2026');
    await expect(quizCard).toContainText('Marks: 25');
    await expect(quizCard.locator('button').filter({ hasText: 'Start Quiz' })).toBeVisible();
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.08 — Personal Fee Summary & Challan Download
  // ──────────────────────────────────────────────────────────────────────────
  test('14.08: Personal Fee Summary card displays unpaid invoice and Print Challan link', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const feeCard = page.locator('.db-card').filter({ hasText: 'Personal Fee Summary & Challan' }).first();
    await expect(feeCard).toBeVisible();

    await expect(feeCard).toContainText('Spring Term Tuition Fee 2026');
    await expect(feeCard).toContainText('UNPAID');
    await expect(feeCard).toContainText('5,500');

    // Print Challan button with valid token
    const printBtn = feeCard.locator('a[href*="print_challan.php?token="]');
    await expect(printBtn).toBeVisible();
    const href = await printBtn.getAttribute('href');
    expect(href).toContain('token=e2e_student_fee_invoice_test_token_2026_safe_32_bytes');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.09 — Campus Notice Board Feed
  // ──────────────────────────────────────────────────────────────────────────
  test('14.09: Campus Notice Board renders active broadcast notices with priority badge', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    const noticeCard = page.locator('.db-card').filter({ hasText: 'Campus Notice Board' }).first();
    await expect(noticeCard).toBeVisible();

    await expect(noticeCard).toContainText('E2E Campus Spring Festival Announcement');
    await expect(noticeCard.locator('.badge').filter({ hasText: 'URGENT' })).toBeVisible();
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 14.10 — Quick Action SPA Routing
  // ──────────────────────────────────────────────────────────────────────────
  test('14.10: Clicking Quick Action navigates to corresponding module via SPA hash', async ({ page }) => {
    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.student-overview-page')).toBeVisible({ timeout: 10000 });

    // Click Homework Quick Action
    const hwActionBtn = page.locator('.action-btn.quick-action-btn[data-module="student_homework.php"]');
    await expect(hwActionBtn).toBeVisible();
    await hwActionBtn.click();

    // Verify hash changed to #homework and homework content rendered
    await page.waitForTimeout(600);
    expect(page.url()).toContain('#homework');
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
