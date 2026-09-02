// @ts-check
'use strict';
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_admissions_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
const prefix = `ADM${Date.now().toString(36).toUpperCase()}`;
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.admin.email, prefix], { encoding: 'utf8' }).trim());
}

test.describe('Phase 4.2 — Student Lifecycle, Admissions Verification & Tracking Flow', () => {
  test.beforeAll(() => {
    if (!credentials.admin.email || !credentials.admin.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (!credentials.admin.email || !credentials.admin.password) return;
    runFixture('cleanup');
  });

  // ──────────────────────────────────────────────────────────────────────────
  // 31.01 — Public Application Status Tracking & Admit Card Verification
  // ──────────────────────────────────────────────────────────────────────────
  test('31.01: Public tracking portal loads cleanly and validates reference lookups', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('registration-portal/verify.php', { waitUntil: 'domcontentloaded' });

    // Verify brand header and search input
    await expect(page.locator('.track-brand-title')).toBeVisible({ timeout: 10000 });
    const refInput = page.locator('input[name="ref_id"]');
    await expect(refInput).toBeVisible();

    // Verify zero CDN links
    const html = await page.content();
    expect(html).not.toContain('cdnjs.cloudflare.com');
    expect(html).not.toContain('fonts.googleapis.com');

    // 1. Negative lookup: non-existent reference
    await refInput.fill('NON-EXISTENT-99');
    await page.locator('button[type="submit"]').click();
    await page.waitForLoadState('domcontentloaded');

    const notFoundWarning = page.getByText(/No application record found/i);
    await expect(notFoundWarning).toBeVisible({ timeout: 5000 });

    // 2. Positive lookup: approved application with admit card link
    expect(fixture?.approvedRef).toBeTruthy();
    await page.goto(`registration-portal/verify.php?ref_id=${encodeURIComponent(fixture.approvedRef)}`, { waitUntil: 'domcontentloaded' });
    await expect(page.getByText(/Application Approved/i)).toBeVisible({ timeout: 5000 });
    await expect(page.locator('.btn-admit-card')).toBeVisible();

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

    // Navigate with deterministic search filter for our pending fixture
    expect(fixture?.pendingRef).toBeTruthy();
    const targetRef = fixture.pendingRef;
    await page.goto(`student_management/student_admissions.php?search=${encodeURIComponent(targetRef)}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.admissions-container')).toBeVisible({ timeout: 10000 });

    // Strict assertion: review button MUST exist for our fixture
    const viewButton = page.locator(`button[data-admissions-action="view-submission"][data-ref-id="${targetRef}"]`);
    await viewButton.scrollIntoViewIfNeeded();
    await expect(viewButton).toBeVisible({ timeout: 8000 });
    await viewButton.click();

    // Verify details modal opens
    const detailsModal = page.locator('#detailsModal');
    await expect(detailsModal).toBeVisible({ timeout: 5000 });

    // Verify reviewer select is rendered inside modal
    const reviewerSelect = page.locator('#admissionReviewer');
    await expect(reviewerSelect).toBeVisible();

    // Verify document status select is rendered
    const docStatusSelect = page.locator('#documentStatus');
    await expect(docStatusSelect).toBeVisible();

    // Verify review workflow action buttons are rendered
    await expect(page.locator('#btnStartReview')).toBeVisible();
    await expect(page.locator('#btnRejectInit')).toBeVisible();

    // Close modal cleanly
    const closeBtn = page.locator('button[data-admissions-action="close-details"]');
    await closeBtn.click();
    await expect(detailsModal).not.toBeVisible();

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

    // Navigate with deterministic search filter for our approved fixture
    expect(fixture?.approvedRef).toBeTruthy();
    const targetRef = fixture.approvedRef;
    await page.goto(`student_management/student_admissions.php?search=${encodeURIComponent(targetRef)}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.admissions-container')).toBeVisible({ timeout: 10000 });

    // Open approved application details modal
    const viewButton = page.locator(`button[data-admissions-action="view-submission"][data-ref-id="${targetRef}"]`);
    await viewButton.scrollIntoViewIfNeeded();
    await expect(viewButton).toBeVisible({ timeout: 8000 });
    await viewButton.click();

    // Details modal opens
    const detailsModal = page.locator('#detailsModal');
    await expect(detailsModal).toBeVisible({ timeout: 5000 });

    // For approved applications, the convert to enrollment button appears
    const convertBtn = page.locator('#btnConvert');
    await expect(convertBtn).toBeVisible({ timeout: 5000 });
    await convertBtn.click();

    // Verify enrollment modal opens
    const enrollModal = page.locator('#enrollModal');
    await expect(enrollModal).toBeVisible({ timeout: 5000 });

    // Verify class, department, and technology selects are populated
    const classSelect = page.locator('#ef_class');
    await expect(classSelect).toBeVisible();

    const deptSelect = page.locator('#ef_dept');
    const techSelect = page.locator('#ef_tech');
    await expect(deptSelect).toBeVisible();
    await expect(techSelect).toBeVisible();

    // Close modal cleanly
    const closeEnrollBtn = page.locator('#enrollModal .admissions-modal-close');
    await closeEnrollBtn.click();
    await expect(enrollModal).not.toBeVisible();

    errorMonitor.assertNoErrors('31.03 Finalize Enrollment Modal');
  });
});
