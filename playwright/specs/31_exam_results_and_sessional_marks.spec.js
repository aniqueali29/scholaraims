// @ts-check
'use strict';
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Module E — Board Exam & Sessional Marks Module', () => {
  const credentials = getTestCredentials();

  test.beforeEach(async ({ page }) => {
    if (!credentials.admin?.email || !credentials.admin?.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured in .env.e2e');
      return;
    }
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
  });

  test('31.01: Exam Results page loads with header, KPI cards, and filter controls', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/exam_results.php', { waitUntil: 'domcontentloaded' });

    // Verify main container and header
    await expect(page.locator('.exam-results-container')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#pageTitleText')).toBeVisible();

    // Verify KPI metric cards
    await expect(page.locator('#examKpiRow')).toBeVisible();
    await expect(page.locator('#kpiTotalStudents')).toBeVisible();
    await expect(page.locator('#kpiPassedCount')).toBeVisible();
    await expect(page.locator('#kpiGraceCount')).toBeVisible();
    await expect(page.locator('#kpiNeedsAttentionCount')).toBeVisible();

    // Verify Filter controls
    await expect(page.locator('#selectSession')).toBeVisible();
    await expect(page.locator('#selectSubject')).toBeVisible();
    await expect(page.locator('#selectPolicy')).toBeVisible();
    await expect(page.locator('#inputRosterSearch')).toBeVisible();

    // Verify status filter pills
    await expect(page.locator('.status-filter-pill[data-status="all"]')).toBeVisible();
    await expect(page.locator('.status-filter-pill[data-status="pass"]')).toBeVisible();
    await expect(page.locator('.status-filter-pill[data-status="grace"]')).toBeVisible();
    await expect(page.locator('.status-filter-pill[data-status="fail"]')).toBeVisible();

    // Verify action buttons
    await expect(page.locator('#btnOpenPolicyModal')).toBeVisible();
    await expect(page.locator('#btnExportCsv')).toBeVisible();
    await expect(page.locator('#btnSaveAllMarks')).toBeVisible();

    errorMonitor.assertNoErrors('31.01 Page Load');
  });

  test('31.02: Exam Policy modal opens with component and admit-card clearance rule builders', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/exam_results.php', { waitUntil: 'domcontentloaded' });

    // Click to open policy modal
    await page.locator('#btnOpenPolicyModal').click();
    const modal = page.locator('#modalExamPolicy');
    await expect(modal).toBeVisible({ timeout: 5000 });

    // Verify preset selector and form inputs
    await expect(modal.locator('#policyPresetSelect')).toBeVisible();
    await expect(modal.locator('#policyNameInput')).toBeVisible();
    await expect(modal.locator('#policyPassPctInput')).toBeVisible();
    await expect(modal.locator('#policyGraceLimitInput')).toBeVisible();
    await expect(modal.locator('#componentsContainer')).toBeVisible();
    await expect(modal.locator('#clearanceRulesContainer')).toHaveCount(1);
    await expect(modal.locator('#btnAddClearanceRule')).toBeVisible();

    const initialRuleCount = await modal.locator('.clearance-rule-row').count();
    await modal.locator('#btnAddClearanceRule').click();
    await expect(modal.locator('.clearance-rule-row')).toHaveCount(initialRuleCount + 1);
    const addedRule = modal.locator('.clearance-rule-row').last();
    await expect(addedRule.locator('.clearance-rule-label')).toBeVisible();
    await expect(addedRule.locator('.clearance-rule-status')).toHaveValue('zero_balance');
    await addedRule.locator('[data-remove-clearance-rule]').click();
    await expect(modal.locator('.clearance-rule-row')).toHaveCount(initialRuleCount);

    // Close modal
    await modal.locator('[data-bs-dismiss="modal"]').first().click();
    await expect(modal).not.toBeVisible();

    errorMonitor.assertNoErrors('31.02 Policy Modal');
  });
});
