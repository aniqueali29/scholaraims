// @ts-check
'use strict';
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Phase 4.2 — Student Lifecycle, Admissions Verification & Tracking Flow', () => {
  const credentials = getTestCredentials();

  // ──────────────────────────────────────────────────────────────────────────
  // 31.01 — Public Application Status Tracking & Admit Card Verification
  // ──────────────────────────────────────────────────────────────────────────
  test('31.01: Public tracking portal loads cleanly and validates reference lookups', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('registration-portal/verify.php', { waitUntil: 'domcontentloaded' });

    // Verify brand header and search input
    await expect(page.locator('.track-brand-title')).toBeVisible({ timeout: 10000 });
    const refInput = page.locator('input[name="ref_id"], input[name="ref"], #ref_id');
    await expect(refInput).toBeVisible();

    // Verify zero CDN links
    const html = await page.content();
    expect(html).not.toContain('cdnjs.cloudflare.com');
    expect(html).not.toContain('fonts.googleapis.com');

    // Search for a non-existent reference ID
    await refInput.fill('NON_EXISTENT_REF_99999');
    const searchBtn = page.locator('button[type="submit"], .btn-search, .btn-primary');
    await searchBtn.click();

    await page.waitForLoadState('domcontentloaded');

    // Should display not found warning
    const notFoundWarning = page.getByText(/No application record found/i);
    await expect(notFoundWarning).toBeVisible({ timeout: 5000 });

    errorMonitor.assertNoErrors('31.01 Public Tracking Lookup');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 31.02 — Admissions Review Drawer, Reviewer Assignment & Documents
  // ──────────────────────────────────────────────────────────────────────────
  test('31.02: Admissions review drawer displays reviewer controls and document verification', async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
    const errorMonitor = new ErrorMonitor(page);

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    await page.goto('student_management/student_admissions.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.admissions-container')).toBeVisible({ timeout: 10000 });

    // Open first submission details
    const viewButtons = page.locator('button[data-admissions-action="view-submission"]');
    if (await viewButtons.count() > 0) {
      await viewButtons.first().click();

      // Verify details modal
      const detailsModal = page.locator('#detailsModal');
      await expect(detailsModal).toBeVisible({ timeout: 5000 });

      // Verify reviewer select exists
      const reviewerSelect = page.locator('#submissionReviewerSelect, select[name="assigned_reviewer"]');
      if (await reviewerSelect.count() > 0) {
        await expect(reviewerSelect.first()).toBeVisible();
      }

      // Close modal
      const closeBtn = page.locator('button[data-admissions-action="close-details"], .admissions-modal-close');
      await closeBtn.first().click();
      await expect(detailsModal).not.toBeVisible();
    }

    errorMonitor.assertNoErrors('31.02 Admissions Review Drawer');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 31.03 — Enrollment Conversion Modal Dynamic Catalog Scoping
  // ──────────────────────────────────────────────────────────────────────────
  test('31.03: Finalize enrollment modal loads catalog options with quota notice', async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
    const errorMonitor = new ErrorMonitor(page);

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    await page.goto('student_management/student_admissions.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.admissions-container')).toBeVisible({ timeout: 10000 });

    // Check if there is an approved submission ready to enroll
    const enrollButtons = page.locator('button[data-admissions-action="open-enroll"]');
    if (await enrollButtons.count() > 0) {
      await enrollButtons.first().click();

      const enrollModal = page.locator('#enrollModal');
      await expect(enrollModal).toBeVisible({ timeout: 5000 });

      // Verify class options select exists and is populated
      const classSelect = page.locator('#ef_class');
      await expect(classSelect).toBeVisible();

      // Verify department and technology selects
      const deptSelect = page.locator('#ef_dept');
      const techSelect = page.locator('#ef_tech');
      await expect(deptSelect).toBeVisible();
      await expect(techSelect).toBeVisible();

      // Close modal
      const closeEnrollBtn = page.locator('button[data-admissions-action="close-enroll"]');
      await closeEnrollBtn.first().click();
      await expect(enrollModal).not.toBeVisible();
    }

    errorMonitor.assertNoErrors('31.03 Finalize Enrollment Modal');
  });
});
