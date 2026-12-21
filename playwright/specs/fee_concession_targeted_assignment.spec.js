// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_fee_concession_targeted_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';

let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action], { encoding: 'utf8' }).trim());
}

async function loginAs(page, auth, email, password) {
  await page.context().clearCookies();
  await auth.login(email, password);
}

test.describe.serial('Fee concession targeted staff assignment workflow', () => {
  test.beforeAll(async () => {
    fixture = runFixture('setup');
  });

  test.afterAll(async () => {
    runFixture('cleanup');
  });

  test.beforeEach(async () => {
    test.setTimeout(180000);
  });

  // Scenario 1: Legacy case assignment ("Assignment Required" -> admin assigns approver)
  test('Scenario 1: Authorized admin assigns approvers to legacy pending case', async ({ page }) => {
    const auth = new AuthHelper(page);
    await loginAs(page, auth, credentials.admin.email, credentials.admin.password);

    // Verify discovery of legacy pending request in Assignment Required tab outside Finance
    await page.goto('student_management/my_approvals.php?tab=assignment_required', { waitUntil: 'domcontentloaded' });
    await auth.assertNoPhpErrors();
    await expect(page.getByRole('link', { name: /Assignment Required/ })).toHaveClass(/active/);
    await expect(page.locator('body')).toContainText(fixture.legacyCase.ref);
    await expect(page.locator('body')).not.toContainText(fixture.adminOwnCase.ref);

    await page.goto(`student_management/fee_concession_case.php?id=${fixture.legacyCase.id}`, { waitUntil: 'domcontentloaded' });
    await auth.assertNoPhpErrors();

    // Verify "Assignment required" banner is visible on legacy case
    const assignmentWarning = page.locator('.alert-warning');
    await expect(assignmentWarning).toBeVisible();
    await expect(assignmentWarning).toContainText('Assignment required');

    // Verify Assign Approvers section
    const assignSection = page.locator('#assignApproversSection');
    await expect(assignSection).toBeVisible();
    await expect(assignSection.locator('.card-header')).toContainText('Assign Approvers');

    // Test search filter input
    const filterInput = page.locator('#approverFilterInput');
    await filterInput.fill('Approver 1');
    const approver1Option = page.locator(`.approver-option:has(#assign_app_${fixture.users.approver1.id})`);
    await expect(approver1Option).toBeVisible();

    // Select Approver 1
    await page.locator(`#assign_app_${fixture.users.approver1.id}`).check();

    // Verify live count update
    await expect(page.locator('#approverSelectionCount')).toContainText('1 approver(s) selected');

    // Submit assignment
    await page.locator('#assignApproversForm button[type="submit"]').click();

    // Verify success flash and updated state
    await expect(page.locator('.alert-success')).toContainText('Approvers successfully assigned');
    await expect(page.locator('.alert-warning')).toHaveCount(0);
    await expect(assignSection.locator('.card-header')).toContainText('Reassign Approvers');
  });

  // Scenario 2: Reassignment and revoked approver denial after final decision
  test('Scenario 2: Administrator reassigns approvers and revoked approver is denied after decision', async ({ page }) => {
    const auth = new AuthHelper(page);
    await loginAs(page, auth, credentials.admin.email, credentials.admin.password);

    await page.goto(`student_management/fee_concession_case.php?id=${fixture.legacyCase.id}`, { waitUntil: 'domcontentloaded' });
    await auth.assertNoPhpErrors();

    // Replace Approver 1 with Approver 2
    await page.locator(`#assign_app_${fixture.users.approver1.id}`).uncheck();
    await page.locator(`#assign_app_${fixture.users.approver2.id}`).check();

    // Submit reassignment
    await page.locator('#assignApproversForm button[type="submit"]').click();

    await expect(page.locator('.alert-success')).toContainText(/Approvers successfully (?:reassigned|assigned)/);

    // Check that Approver 2 is now listed in the case sheet
    await expect(page.locator('.case-sheet')).toContainText(fixture.users.approver2.email);

    // Approver 2 approves legacyCase
    await loginAs(page, auth, fixture.users.approver2.email, fixture.password);
    await page.goto(`student_management/fee_concession_case.php?id=${fixture.legacyCase.id}`, { waitUntil: 'domcontentloaded' });
    await page.locator('.decision-action-approve button[type="submit"]').click();
    await page.waitForLoadState('domcontentloaded');
    await expect(page.locator('.status-stamp')).toContainText(/approved/i);

    // Revoked Approver 1 attempts to visit decided case -> HTTP 403 Forbidden
    await loginAs(page, auth, fixture.users.approver1.email, fixture.password);
    const revokedResponse = await page.goto(`student_management/fee_concession_case.php?id=${fixture.legacyCase.id}`, { waitUntil: 'domcontentloaded' });
    expect(revokedResponse?.status()).toBe(403);
    const revokedBody = await page.locator('body').innerText();
    expect(revokedBody).toContain('Access denied');
    expect(revokedBody).toContain('not an assigned approver');

    // Revoked approver is excluded from My Approvals
    await page.goto('student_management/my_approvals.php?tab=all', { waitUntil: 'domcontentloaded' });
    await auth.assertNoPhpErrors();
    await expect(page.locator('body')).not.toContainText(fixture.legacyCase.ref);

    await page.goto('student_management/my_approvals.php?tab=approved', { waitUntil: 'domcontentloaded' });
    await auth.assertNoPhpErrors();
    await expect(page.locator('body')).not.toContainText(fixture.legacyCase.ref);

    // Deciding approver (Approver 2) retains access
    await loginAs(page, auth, fixture.users.approver2.email, fixture.password);
    const deciderResponse = await page.goto(`student_management/fee_concession_case.php?id=${fixture.legacyCase.id}`, { waitUntil: 'domcontentloaded' });
    expect(deciderResponse?.status()).toBe(200);
    await expect(page.locator('.status-stamp')).toContainText(/approved/i);

    // Assignment manager (Admin) retains access
    await loginAs(page, auth, credentials.admin.email, credentials.admin.password);
    const adminResponse = await page.goto(`student_management/fee_concession_case.php?id=${fixture.legacyCase.id}`, { waitUntil: 'domcontentloaded' });
    expect(adminResponse?.status()).toBe(200);
    await expect(page.locator('.status-stamp')).toContainText(/approved/i);
  });

  // Scenario 3: Requester exclusion (requester sees no assign controls and cannot self-approve)
  test('Scenario 3: Requester is denied access to pending case file and self-decision', async ({ page }) => {
    const auth = new AuthHelper(page);
    await loginAs(page, auth, fixture.users.requester.email, fixture.password);

    const response = await page.goto(`student_management/fee_concession_case.php?id=${fixture.activeCase.id}`, { waitUntil: 'domcontentloaded' });
    
    // Strict separation of duties: HTTP 403 Forbidden
    expect(response?.status()).toBe(403);
    const bodyText = await page.locator('body').innerText();
    expect(bodyText).toContain('Access denied');
    expect(bodyText).toContain('Requesters cannot');
  });

  // Scenario 4: Assigned approver access (assigned approver sees case and decision controls)
  test('Scenario 4: Assigned approver sees case file and decision actions but no admin controls', async ({ page }) => {
    const auth = new AuthHelper(page);
    await loginAs(page, auth, fixture.users.approver1.email, fixture.password);

    const response = await page.goto(`student_management/fee_concession_case.php?id=${fixture.activeCase.id}`, { waitUntil: 'domcontentloaded' });
    expect(response?.status()).toBe(200);
    await auth.assertNoPhpErrors();

    // Authority Decision box must be visible to assigned approver
    const decisionBox = page.locator('.decision-box');
    await expect(decisionBox).toBeVisible();
    await expect(decisionBox.locator('button:has-text("Approve and Apply")')).toBeVisible();
    await expect(decisionBox.locator('button:has-text("Reject")')).toBeVisible();

    // Admin assign/reassign section must NOT be visible to ordinary assigned approvers
    await expect(page.locator('#assignApproversSection')).toHaveCount(0);
  });

  // Scenario 5: Unassigned approver denial (unassigned user receives 403 access denied)
  test('Scenario 5: Unassigned user with approve permission is denied access to pending case', async ({ page }) => {
    const auth = new AuthHelper(page);
    await loginAs(page, auth, fixture.users.unassigned.email, fixture.password);

    const response = await page.goto(`student_management/fee_concession_case.php?id=${fixture.activeCase.id}`, { waitUntil: 'domcontentloaded' });
    expect(response?.status()).toBe(403);

    const bodyText = await page.locator('body').innerText();
    expect(bodyText).toContain('Access denied');
    expect(bodyText).toContain('not an assigned approver');
  });

  // Scenario 6: First decision wins (approving closes peer assignment)
  test('Scenario 6: First decision finalizes case atomically and closes peer decision controls', async ({ page }) => {
    const auth = new AuthHelper(page);
    // Approver 1 approves active case
    await loginAs(page, auth, fixture.users.approver1.email, fixture.password);
    await page.goto(`student_management/fee_concession_case.php?id=${fixture.activeCase.id}`, { waitUntil: 'domcontentloaded' });

    await page.locator('.decision-action-approve button[type="submit"]').click();

    // Case becomes approved
    await expect(page.locator('.status-stamp')).toContainText(/approved/i);
    await expect(page.locator('.decision-box')).toHaveCount(0);

    // Peer Approver 2 visits the decided case
    await loginAs(page, auth, fixture.users.approver2.email, fixture.password);
    const peerResponse = await page.goto(`student_management/fee_concession_case.php?id=${fixture.activeCase.id}`, { waitUntil: 'domcontentloaded' });
    expect(peerResponse?.status()).toBe(200);

    // Case is already approved; decision controls are closed
    await expect(page.locator('.status-stamp')).toContainText(/approved/i);
    await expect(page.locator('.decision-box')).toHaveCount(0);

    // Unassigned approver visits the decided case -> receives HTTP 403 (assignment-based access control across all statuses)
    await loginAs(page, auth, fixture.users.unassigned.email, fixture.password);
    const unassignedDecidedResponse = await page.goto(`student_management/fee_concession_case.php?id=${fixture.activeCase.id}`, { waitUntil: 'domcontentloaded' });
    expect(unassignedDecidedResponse?.status()).toBe(403);
    const unassignedDecidedBody = await page.locator('body').innerText();
    expect(unassignedDecidedBody).toContain('Access denied');
    expect(unassignedDecidedBody).toContain('not an assigned approver');
  });

  // Scenario 7: My Approvals inbox visibility (case appears in assigned inbox, not unassigned inbox)
  test('Scenario 7: Decided case appears in assigned approver inbox and not in unassigned inbox', async ({ page }) => {
    const auth = new AuthHelper(page);

    // Approver 1 checks their approved tab in My Approvals
    await loginAs(page, auth, fixture.users.approver1.email, fixture.password);
    await page.goto('student_management/my_approvals.php?tab=approved', { waitUntil: 'domcontentloaded' });
    await auth.assertNoPhpErrors();

    await expect(page.locator('body')).toContainText(fixture.activeCase.ref);

    // Unassigned approver checks My Approvals
    await loginAs(page, auth, fixture.users.unassigned.email, fixture.password);
    await page.goto('student_management/my_approvals.php?tab=all', { waitUntil: 'domcontentloaded' });
    await auth.assertNoPhpErrors();

    // Case must NOT appear in unassigned user's inbox
    await expect(page.locator('body')).not.toContainText(fixture.activeCase.ref);
  });

  // Scenario 8: Absence of the case-file back button (only Export / Print PDF visible)
  test('Scenario 8: Case file presents only Export / Print PDF and has no My Approvals back button', async ({ page }) => {
    const auth = new AuthHelper(page);
    await loginAs(page, auth, fixture.users.approver1.email, fixture.password);

    await page.goto(`student_management/fee_concession_case.php?id=${fixture.activeCase.id}`, { waitUntil: 'domcontentloaded' });
    await auth.assertNoPhpErrors();

    // Verify absence of My Approvals back button
    await expect(page.locator('a[href*="my_approvals.php"]')).toHaveCount(0);
    await expect(page.locator('a:has-text("My Approvals")')).toHaveCount(0);

    // Verify presence of Export / Print PDF button
    const printBtn = page.locator('a:has-text("Export / Print PDF")');
    await expect(printBtn).toBeVisible();
    await expect(printBtn).toHaveAttribute('href', new RegExp(`fee-concession-case\\?id=${fixture.activeCase.id}&print=1`));
  });

  // Scenario 9: Finance module has no concession approval queue or decision controls
  test('Scenario 9: Finance fees view does not render concession approval queue or decision buttons', async ({ page }) => {
    const auth = new AuthHelper(page);
    await loginAs(page, auth, credentials.admin.email, credentials.admin.password);

    await page.goto('student_management/fees.php?subview=exemptions', { waitUntil: 'domcontentloaded' });
    await auth.assertNoPhpErrors();

    // subview=exemptions is normalized away from obsolete approvals queue
    await expect(page.locator('body')).not.toContainText('Exemption Approvals');
    await expect(page.locator('body')).not.toContainText('Concession Approval Queue');
    await expect(page.locator('button[name="action"][value="approve_fee_exemption"]')).toHaveCount(0);
    await expect(page.locator('button[name="action"][value="reject_fee_exemption"]')).toHaveCount(0);
  });
});
