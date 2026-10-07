// @ts-check
'use strict';
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Phase 8 — Admissions Lifecycle, Funnel Analytics & Program Seat Quotas', () => {
  const credentials = getTestCredentials();

  test.beforeEach(async ({ page }) => {
    if (!credentials.admin?.email || !credentials.admin?.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured in .env.e2e');
      return;
    }
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 30.01 — Visual Funnel Pipeline & Quota Section Rendering
  // ──────────────────────────────────────────────────────────────────────────
  test('30.01: Admissions page loads with visual funnel pipeline and quota intake section', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/student_admissions.php', { waitUntil: 'domcontentloaded' });

    // Verify main page container and header
    await expect(page.locator('.admissions-container')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#admissions-stats-container')).toBeVisible();

    // Verify Visual Admissions Funnel Pipeline
    const funnelCard = page.locator('#admissions-funnel-container');
    await expect(funnelCard).toBeVisible();
    await expect(funnelCard.locator('.funnel-step')).toHaveCount(5);
    await expect(funnelCard.locator('#funnel-count-submitted')).toBeVisible();
    await expect(funnelCard.locator('#funnel-count-enrolled')).toBeVisible();

    // Verify Quota Intake section (if programs exist)
    const quotaSection = page.locator('#admissions-quota-container');
    if (await quotaSection.count() > 0) {
      await expect(quotaSection.locator('.quota-card').first()).toBeVisible();
    }

    errorMonitor.assertNoErrors('30.01 Page Load');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 30.02 — Application Inspection Drawer & Quota Banner
  // ──────────────────────────────────────────────────────────────────────────
  test('30.02: Opening application details modal renders review workflow & quota notice', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/student_admissions.php', { waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('networkidle').catch(() => {});
    errorMonitor.clear();

    // Look for view details buttons in table
    const viewButtons = page.locator('button[data-admissions-action="view-submission"]');
    if (await viewButtons.count() > 0) {
      await viewButtons.first().click();

      const modal = page.locator('#detailsModal');
      await expect(modal).toBeVisible({ timeout: 5000 });

      // Check for activity list, document review selector, and close button
      await expect(page.locator('#modalDataContent')).toBeVisible();
      await expect(page.locator('#documentStatus')).toBeVisible();
      await expect(page.locator('#admissionReviewer')).toBeVisible();

      // Close modal
      const closeBtn = modal.locator('[data-admissions-action="close-details"]');
      await closeBtn.click();
      await expect(modal).not.toBeVisible();
    }

    errorMonitor.assertNoErrors('30.02 Details Modal');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 30.03 — Enrollment Conversion Modal Quota Feedback
  // ──────────────────────────────────────────────────────────────────────────
  test('30.03: Enrollment modal exposes live program quota feedback', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/student_admissions.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.admissions-container')).toBeVisible({ timeout: 10000 });

    // Verify enrollment modal markup exists on the page
    const enrollModal = page.locator('#enrollModal');
    expect(await enrollModal.count()).toBe(1);

    // Verify seat quota badge elements exist inside enroll modal
    const quotaNotice = enrollModal.locator('#enrollSeatQuotaNotice');
    expect(await quotaNotice.count()).toBe(1);
    const quotaOverrideWrap = enrollModal.locator('#enrollSeatQuotaOverrideWrap');
    expect(await quotaOverrideWrap.count()).toBe(1);

    errorMonitor.assertNoErrors('30.03 Quota Feedback');
  });
});
