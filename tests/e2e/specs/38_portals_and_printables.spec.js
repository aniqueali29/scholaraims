// @ts-check
/**
 * ScholarAIMS — Phase 4.7 Portals and Printables E2E Test Suite
 * Validates Student Portal SPA navigation, Registration Portal public status tracking,
 * and base-path portability across all printable engines without external CDN dependencies.
 */
'use strict';
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Phase 4.7 — Portals and Printables Verification', () => {

  // ──────────────────────────────────────────────────────────────────────────
  // 38.01 — Registration Portal & Public Applicant Status Tracking
  // ──────────────────────────────────────────────────────────────────────────
  test('38.01: Public registration portal and applicant tracking load cleanly with 0 CDN dependencies', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // 1. Gateway Index
    const response = await page.goto('registration-portal/index.php', { waitUntil: 'domcontentloaded' });
    expect(response?.status()).toBe(200);

    const html = await page.content();
    expect(html).not.toContain('cdnjs.cloudflare.com');
    expect(html).not.toContain('fonts.googleapis.com');
    expect(html).not.toContain('cdn.jsdelivr.net');

    // Verify main card / container rendered
    const portalContainer = page.locator('#registration-form, #regForm, .registration-card, .closed-container, .container');
    await expect(portalContainer.first()).toBeVisible({ timeout: 10000 });

    // 2. Tracking Page
    const trackResponse = await page.goto('registration-portal/verify.php', { waitUntil: 'domcontentloaded' });
    expect(trackResponse?.status()).toBe(200);

    const trackHtml = await page.content();
    expect(trackHtml).not.toContain('cdnjs.cloudflare.com');
    expect(trackHtml).not.toContain('fonts.googleapis.com');

    errorMonitor.assertNoErrors('Registration Portal Load');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 38.02 — Student Portal Navigation Across Core Modules
  // ──────────────────────────────────────────────────────────────────────────
  test('38.02: Student portal shell loads and navigates across SPA tabs', async ({ page }) => {
    if (!credentials.student?.email || !credentials.student?.password) {
      test.skip(true, 'SKIPPED: Student credentials not configured in .env.e2e');
      return;
    }

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.student.email, credentials.student.password, 'student_portal.php');

    await page.goto('student_management/student_portal.php#overview', { waitUntil: 'domcontentloaded' });
    await expect(page).not.toHaveURL(/login\.php/);
    await expect(page.locator('#content-area')).toBeVisible({ timeout: 10000 });

    // Verify base tag in DOM
    const baseTag = await page.locator('base').getAttribute('href');
    expect(baseTag).toContain('student_management/');

    // Check notification dropdown and profile
    await expect(page.locator('.portal-notifications')).toBeVisible();
    await expect(page.locator('#sidebar')).toBeVisible();

    // Navigate to Attendance
    await page.goto('student_management/student_portal.php#attendance', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#content-area')).toBeVisible();

    // Navigate to Subjects
    await page.goto('student_management/student_portal.php#subjects', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#content-area')).toBeVisible();

    // Navigate to Timetable
    await page.goto('student_management/student_portal.php#timetable', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#content-area')).toBeVisible();

    // Navigate to Homework
    await page.goto('student_management/student_portal.php#homework', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#content-area')).toBeVisible();

    // Navigate to Quizzes
    await page.goto('student_management/student_portal.php#quizzes', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#content-area')).toBeVisible();

    errorMonitor.assertNoErrors('Student Portal SPA Navigation');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 38.03 — Student Fee View & Printable Challan Engine
  // ──────────────────────────────────────────────────────────────────────────
  test('38.03: Student fees view renders and challan print engine conforms to base-path portability', async ({ page }) => {
    if (!credentials.student?.email || !credentials.student?.password) {
      test.skip(true, 'SKIPPED: Student credentials not configured in .env.e2e');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.student.email, credentials.student.password, 'student_portal.php');

    await page.goto('student_management/student_portal.php#fees', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#content-area')).toBeVisible({ timeout: 10000 });

    // Assert fee table and print button are present
    const printBtn = page.locator('button:has-text("Print Challan")').first();
    await expect(printBtn).toBeVisible({ timeout: 10000 });

    // Click Print Challan and wait for popup page due to target="_blank"
    const [challanPage] = await Promise.all([
      page.context().waitForEvent('page'),
      printBtn.click()
    ]);
    await challanPage.waitForLoadState('domcontentloaded');

    expect(challanPage.url()).toMatch(/(print_challan\.php|bank-voucher\/\d+|print-challan)/);

    // Verify voucher structure (3 copies: Bank, Office, Student)
    await expect(challanPage.locator('.voucher-column').first()).toBeVisible({ timeout: 10000 });
    const voucherCopies = challanPage.locator('.voucher-column');
    expect(await voucherCopies.count()).toBeGreaterThanOrEqual(3);

    // Verify base-path portability
    const baseHref = await challanPage.locator('base').getAttribute('href');
    expect(baseHref).toContain('student_management/');

    // Verify zero external CDN links in rendered print document
    const challanHtml = await challanPage.content();
    expect(challanHtml).not.toContain('cdnjs.cloudflare.com');
    expect(challanHtml).not.toContain('fonts.googleapis.com');
    expect(challanHtml).not.toContain('cdn.jsdelivr.net');
    await challanPage.close();
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 38.04 — Printable Engines Base-Path & CDN Boundary Audit
  // ──────────────────────────────────────────────────────────────────────────
  test('38.04: Printable engines render with base-path portability and zero CDN leaks', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    // 1. Registration Portal Admit Card Preview
    const admitRes = await page.goto('registration-portal/print_admit_card.php?ref_id=PREVIEW', { waitUntil: 'domcontentloaded' });
    expect(admitRes?.status()).toBe(200);

    const admitHtml = await page.content();
    expect(admitHtml).toContain('Admit Card');
    expect(admitHtml).not.toContain('cdnjs.cloudflare.com');
    expect(admitHtml).not.toContain('fonts.googleapis.com');

    // 2. Registration Portal Print Challan
    const regChallanRes = await page.goto('registration-portal/print_challan.php', { waitUntil: 'domcontentloaded' });
    expect(regChallanRes?.status()).toBe(200);

    const regChallanHtml = await page.content();
    expect(regChallanHtml).not.toContain('cdnjs.cloudflare.com');
    expect(regChallanHtml).not.toContain('fonts.googleapis.com');

    errorMonitor.assertNoErrors('Printable Engines CDN & Base-Path Audit');
  });

});
