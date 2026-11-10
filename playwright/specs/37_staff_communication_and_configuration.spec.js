// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_staff_comm_config_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
let fixture;

function runFixture(action) {
  const adminEmailArg = credentials.admin?.email ? `--admin-email=${credentials.admin.email}` : '';
  const args = action === 'cleanup' 
    ? [fixtureScript, '--action=cleanup', adminEmailArg].filter(Boolean)
    : [fixtureScript, '--action=seed', adminEmailArg].filter(Boolean);
  const output = execFileSync(phpBinary, args, { encoding: 'utf8' }).trim();
  if (action === 'cleanup') return null;
  return JSON.parse(output);
}

test.describe('Phase 4.6 — Staff, Communication & Configuration Verification', () => {
  test.beforeAll(() => {
    if (!credentials.admin.email || !credentials.admin.password) return;
    fixture = runFixture('seed');
  });

  test.afterAll(() => {
    if (fixture) runFixture('cleanup');
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('37.01: Staff Management loads personnel directory, filters by search, and displays role/program badges', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=settings/staff_management.php', { waitUntil: 'domcontentloaded' });

    // Verify main header and controls
    await expect(page.locator('.sa-module-page')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#staffSearchInput')).toBeVisible();
    await expect(page.locator('#roleFilter')).toBeVisible();
    await expect(page.locator('#deptFilter')).toBeVisible();

    // Search for active test staff member
    const searchInput = page.locator('#staffSearchInput');
    await searchInput.fill('Active_Teacher');
    await page.waitForTimeout(600);

    // Verify staff row exists
    const staffRow = page.locator('tr:has-text("Active_Teacher")');
    await expect(staffRow).toBeVisible({ timeout: 10000 });
    await expect(staffRow.locator('.staff-role-badge')).toBeVisible();
    await expect(staffRow.locator('.staff-academic-program')).toContainText('Department');

    // Verify technology program badge is rendered
    await expect(staffRow.locator('.staff-tech-badge')).toBeVisible();

    // Ensure no uncaught fatal errors
    expect(errors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });

  test('37.02: Role & Authority Management loads system/custom role cards and opens permission matrix modal', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=settings/role_management.php', { waitUntil: 'domcontentloaded' });

    // Assert the responsive role register renders.
    const pageContainer = page.locator('.sa-module-page');
    await expect(pageContainer).toBeVisible({ timeout: 15000 });

    // Check presence of custom role created by fixture
    const customRoleEntry = page.locator('.role-card-col:visible', { hasText: 'Lab_Manager' }).first();
    await expect(customRoleEntry).toBeVisible({ timeout: 10000 });

    // Click edit on the custom role to open permission matrix modal
    const editBtn = customRoleEntry.locator('[data-role-action="edit-role"]');
    await expect(editBtn).toBeVisible();
    await editBtn.click();

    // Modal should become visible and render the canonical permission catalog.
    const editModal = page.locator('#editRoleModal');
    await expect(editModal).toBeVisible({ timeout: 10000 });
    await expect.poll(
      () => editModal.locator('input[type="checkbox"][name="permissions[]"]').count(),
      { timeout: 10000 }
    ).toBeGreaterThan(44);

    // Ensure save button is present
    await expect(editModal.locator('button[type="submit"]')).toBeVisible();

    // Close modal
    const closeBtn = editModal.locator('.btn-close');
    if (await closeBtn.isVisible()) {
      await closeBtn.click();
    }

    expect(errors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });

  test('37.03: Campus Announcements module loads notice board and verifies broadcast announcement', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=announcements.php', { waitUntil: 'domcontentloaded' });

    // Check announcement module elements
    const annContainer = page.locator('#announcementsContainer, .announcements-container, .announcement-card, tr:has-text("Examination Guidelines")');
    await expect(annContainer.first()).toBeVisible({ timeout: 15000 });

    // Verify test fixture announcement is listed
    const noticeText = page.locator('text=Examination Guidelines');
    await expect(noticeText.first()).toBeVisible({ timeout: 10000 });

    // Verify Add Announcement button is present
    const addBtn = page.locator('[data-bs-target="#newAnnouncementModal"], #btnNewAnnouncement, button:has-text("Announcement")');
    await expect(addBtn.first()).toBeVisible();

    expect(errors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });

  test('37.04: Module Configuration renders parent toggles and enforces dependency rules', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=settings/module_management.php', { waitUntil: 'domcontentloaded' });

    // Assert parent modules are visible
    await expect(page.locator('#mod_core_setup')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#mod_announcements')).toBeVisible();

    // Sub-modules must not be standalone root toggles
    await expect(page.locator('#mod_timetable')).toHaveCount(0);
    await expect(page.locator('#mod_communication_logs')).toHaveCount(0);

    // Save button must be accessible
    await expect(page.locator('[data-module-action="save-all-settings"]')).toBeVisible();

    const pageText = await page.locator('body').innerText();
    expect(pageText).not.toMatch(/(?:Warning|Notice|Fatal error):\s+.*\.php/i);
    expect(errors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });

  test('37.05: Legacy Staff Salary tab in fees.php is retired in favor of dedicated Payroll & EOBI module', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    // 1. Verify fees.php gracefully defaults to structures when tab=salary is passed, with no legacy salary DOM
    await page.goto('student_management/index.php?module=fees.php&tab=salary', { waitUntil: 'domcontentloaded' });

    // Ensure Fee Structures tab is active and visible
    const structuresTab = page.locator('#structures');
    await expect(structuresTab).toBeVisible({ timeout: 15000 });

    // Assert legacy salary tab button and pane are absent from fees.php
    await expect(page.locator('#financeTabs button[data-bs-target="#salary"]')).toHaveCount(0);
    await expect(page.locator('#salary')).toHaveCount(0);
    await expect(page.locator('#payrollForm')).toHaveCount(0);

    // 2. Verify dedicated Payroll & EOBI console loads cleanly
    await page.goto('student_management/index.php?module=payroll.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#payrollTabs')).toBeVisible({ timeout: 15000 });
    await expect.poll(() => page.evaluate(() => typeof window.finalizePayrollRun)).toBe('function');
    await expect(page.locator('text=Staff Payroll & EOBI Compliance')).toBeVisible();
    await expect(page.locator('#payrollTabs')).toBeVisible();
    await expect(page.locator('button[data-bs-target="#tab-runs"]')).toBeVisible();
    await expect(page.locator('button[data-bs-target="#tab-structures"]')).toBeVisible();

    expect(errors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });

  test('37.06: Payroll browser guards year bounds and fails closed without smartConfirm', async ({ page }) => {
    await page.goto('student_management/index.php?module=payroll.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.sa-module-page')).toBeVisible({ timeout: 15000 });

    await page.locator('[data-bs-target="#compilePayrollModal"]').click();
    const yearInput = page.locator('#compilePayrollModal input[name="year"]');
    await expect(yearInput).toHaveAttribute('min', '2000');
    await expect(yearInput).toHaveAttribute('max', String(new Date().getFullYear() + 1));
    const finalizeButton = page.locator('.btn-finalize-run').first();
    if (await finalizeButton.count() === 0) {
      test.skip(true, 'No draft payroll run is available for finalize guard check.');
    }
    const runId = Number(await finalizeButton.getAttribute('data-run-id') || 0);
    expect(runId).toBeGreaterThan(0);

    await page.evaluate(() => {
      window.smartConfirm = undefined;
      window.__payrollFinalizeRequests = 0;
      const originalFetch = window.fetch.bind(window);
      window.fetch = (input, init) => {
        const url = typeof input === 'string' ? input : (input && input.url) || '';
        const body = init && init.body;
        if (String(url).includes('payroll_ajax.php') && body instanceof FormData && body.get('action') === 'finalize_payroll') {
          window.__payrollFinalizeRequests += 1;
        }
        return originalFetch(input, init);
      };
    });

    await page.evaluate(id => window.finalizePayrollRun(id), runId);
    await page.waitForTimeout(300);
    await expect.poll(() => page.evaluate(() => window.__payrollFinalizeRequests || 0)).toBe(0);
    await expect(page.locator('.toast-container')).toContainText(/Confirmation dialog is not available|Payroll was not finalized/i);
  });

  test('37.07: Monthly compilation modal validation, CSRF submission, and Salary Structures live breakdown', async ({ page }) => {
    let nativeDialogAppeared = false;
    page.on('dialog', dialog => {
      nativeDialogAppeared = true;
      dialog.dismiss();
    });

    const consoleErrors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') consoleErrors.push(msg.text());
    });

    // 1. Open Payroll & EOBI page
    await page.goto('student_management/index.php?module=payroll.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.sa-module-page')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('text=Staff Payroll & EOBI Compliance')).toBeVisible();

    // Verify 4 KPI overview cards render
    const kpiCards = page.locator('.row.g-3.mb-4 .payroll-card');
    await expect(kpiCards.filter({ hasText: 'Latest Payroll Net Volume' })).toBeVisible();
    await expect(kpiCards.filter({ hasText: 'Configured Staff' })).toBeVisible();
    await expect(kpiCards.filter({ hasText: 'Monthly EOBI Remittance' })).toBeVisible();
    await expect(kpiCards.filter({ hasText: 'Statutory Wage Ceiling' })).toBeVisible();

    // 2. Monthly Compilation Modal validation
    await page.locator('[data-bs-target="#compilePayrollModal"]').click();
    const modal = page.locator('#compilePayrollModal');
    await expect(modal).toBeVisible();

    const monthSelect = modal.locator('select[name="month"]');
    const yearInput = modal.locator('input[name="year"]');
    await expect(monthSelect).toBeVisible();
    await expect(yearInput).toBeVisible();
    await expect(yearInput).toHaveAttribute('min', '2000');

    // Test invalid year constraint and submit validation
    await yearInput.fill('1990');
    const isInvalid = await yearInput.evaluate(el => !el.checkValidity());
    expect(isInvalid).toBe(true);
    await modal.locator('form').evaluate(form => {
      form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
    });
    await expect(page.locator('.toast-container')).toContainText(/valid payroll year/i);

    // Test valid compilation flow with CSRF
    await page.evaluate(() => {
      window.location.reload = () => {};
      if (typeof window.loadModule === 'function') {
        window.loadModule = () => {};
      }
    });

    const currentYear = String(new Date().getFullYear());
    await yearInput.fill(currentYear);
    await monthSelect.selectOption('December');

    let compileRequestPayload = null;
    await page.route('**/payroll_ajax.php', async route => {
      const request = route.request();
      if (request.method() === 'POST') {
        const postData = request.postData() || '';
        if (postData.includes('generate_payroll')) {
          compileRequestPayload = postData;
        }
      }
      await route.continue();
    });

    await modal.locator('button[type="submit"]').click();
    await page.waitForTimeout(600);

    expect(compileRequestPayload).toBeTruthy();
    expect(compileRequestPayload).toContain('csrf_token');
    expect(compileRequestPayload).toContain('December');
    await expect(page.locator('.toast-container')).toBeVisible();

    // Close modal if still open
    await page.waitForTimeout(500);
    await page.evaluate(() => {
      const modalEl = document.getElementById('compilePayrollModal');
      if (modalEl && window.bootstrap && window.bootstrap.Modal) {
        const inst = bootstrap.Modal.getInstance(modalEl);
        if (inst) inst.hide();
      }
    });
    const isModalOpen = await page.locator('#compilePayrollModal.show').isVisible().catch(() => false);
    if (isModalOpen) {
      await page.locator('#compilePayrollModal .btn-close').click().catch(() => {});
    }
    await page.waitForTimeout(300);

    // 3. Salary Structures tab & live breakdown
    await page.locator('button[data-bs-target="#tab-structures"]').click();
    const structuresPane = page.locator('#tab-structures');
    await expect(structuresPane).toBeVisible();

    const grossInput = page.locator('#grossSalaryInput');
    await grossInput.fill('100000');
    const allocation = await page.evaluate(() => {
      const settings = window.payrollSettings || {};
      const rates = [
        Number(settings.basic_rate_percent || 63),
        Number(settings.house_rate_percent || 17),
        Number(settings.medical_rate_percent || 10),
        Number(settings.conveyance_rate_percent || 5),
      ];
      const amounts = rates.map(rate => Math.round(100000 * rate / 100));
      amounts.push(100000 - amounts.reduce((sum, amount) => sum + amount, 0));
      return amounts.map(amount => `Rs. ${amount.toLocaleString()}`);
    });
    await expect(page.locator('#lblBasic')).toHaveText(allocation[0]);
    await expect(page.locator('#lblHouse')).toHaveText(allocation[1]);
    await expect(page.locator('#lblMedical')).toHaveText(allocation[2]);
    await expect(page.locator('#lblConv')).toHaveText(allocation[3]);
    await expect(page.locator('#lblUtility')).toHaveText(allocation[4]);

    // Submit salary structure for fixture staff
    if (fixture && fixture.active_staff_id) {
      await page.locator('#structStaffSelect').selectOption(String(fixture.active_staff_id));
      await page.locator('#salaryStructureForm button[type="submit"]').click();
      await expect(page.locator('.toast-container')).toContainText(/Salary structure saved|configured successfully/i);
      await page.waitForTimeout(1000);
    }

    expect(nativeDialogAppeared).toBe(false);
    expect(consoleErrors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });

  test('37.08: Payroll Settings percentages, EOBI policies, and AJAX schedule loaders', async ({ page }) => {
    let nativeDialogAppeared = false;
    page.on('dialog', dialog => {
      nativeDialogAppeared = true;
      dialog.dismiss();
    });

    const consoleErrors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') consoleErrors.push(msg.text());
    });

    await page.goto('finance-settings?tab=salary_policy', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#tab-salary-policy')).toBeVisible({ timeout: 15000 });

    // 1. Salary policy is managed in the consolidated Finance Settings page
    const settingsPane = page.locator('#tab-salary-policy');

    // Verify percentage inputs render
    const basicRate = settingsPane.locator('input[name="basic_rate_percent"]');
    const houseRate = settingsPane.locator('input[name="house_rate_percent"]');
    await expect(basicRate).toBeVisible();
    await expect(houseRate).toBeVisible();

    // Submit invalid percentage total exceeding 100%
    await basicRate.fill('80');
    await houseRate.fill('30');
    await settingsPane.locator('#payrollPolicyForm button[type="submit"]').click();
    await expect(page.locator('.toast-container')).toContainText(/exceed 100%|Total allocation cannot exceed/i);

    // 2. AJAX schedule flows
    await page.goto('payroll', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#payrollTabs')).toBeVisible({ timeout: 15000 });
    await page.locator('button[data-bs-target="#tab-runs"]').click();
    const runId = fixture && fixture.payroll_run_id ? fixture.payroll_run_id : 1;

    // View Payroll Summary -> triggers Bank transfer schedule AJAX and switches tab
    await page.evaluate(id => window.viewPayrollSummary(id), runId);
    await expect(page.locator('#tab-bank')).toBeVisible({ timeout: 8000 });
    await expect(page.locator('#bankScheduleContent')).toBeVisible();

    // View EOBI Schedule -> triggers EOBI schedule AJAX and switches tab
    await page.evaluate(id => window.viewEobiSchedule(id), runId);
    await expect(page.locator('#tab-eobi')).toBeVisible({ timeout: 8000 });
    await expect(page.locator('#eobiScheduleContent')).toBeVisible();

    // 3. Test AJAX error resilience when server endpoint fails
    await page.route('**/payroll_ajax.php', async route => {
      const request = route.request();
      if (request.method() === 'POST' && (request.postData() || '').includes('get_eobi_schedule')) {
        await route.fulfill({
          status: 500,
          contentType: 'application/json',
          body: JSON.stringify({ status: 'error', message: 'Simulated EOBI server exception' })
        });
      } else {
        await route.continue();
      }
    });

    await page.evaluate(id => window.viewEobiSchedule(id), runId);
    await expect(page.locator('.toast-container')).toContainText(/Simulated EOBI server exception|Server error/i);

    expect(nativeDialogAppeared).toBe(false);
    expect(consoleErrors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });

  test('37.09: Finalize payroll interactive smartConfirm lifecycle and CSRF export/print endpoint guards', async ({ page }) => {
    let nativeDialogAppeared = false;
    page.on('dialog', dialog => {
      nativeDialogAppeared = true;
      dialog.dismiss();
    });

    const consoleErrors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') consoleErrors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=payroll.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#payrollTabs')).toBeVisible({ timeout: 15000 });
    await expect.poll(() => page.evaluate(() => typeof window.finalizePayrollRun)).toBe('function');

    const runId = fixture && fixture.payroll_run_id ? fixture.payroll_run_id : 0;
    expect(runId).toBeGreaterThan(0);

    // 1. Finalize Run smartConfirm interactive lifecycle
    let finalizePostCount = 0;
    await page.route('**/payroll_ajax.php', async route => {
      const request = route.request();
      if (request.method() === 'POST' && (request.postData() || '').includes('finalize_payroll')) {
        finalizePostCount++;
      }
      await route.continue();
    });

    // Trigger finalize
    await page.evaluate(id => window.finalizePayrollRun(id), runId);

    // Verify smartConfirm modal is visible
    const confirmModal = page.locator('#smartConfirmModal');
    await expect(confirmModal).toBeVisible();
    await expect(page.locator('#smartConfirmTitle')).toContainText('Finalize Payroll Run?');

    // Click Cancel -> modal closes, no POST request made
    const cancelBtn = confirmModal.locator('[data-smart-confirm-cancel]');
    await expect(cancelBtn).toBeVisible();
    await cancelBtn.click();
    await page.waitForTimeout(400);
    expect(finalizePostCount).toBe(0);

    // Trigger finalize again and confirm
    await page.evaluate(id => window.finalizePayrollRun(id), runId);
    await expect(confirmModal).toBeVisible();
    const confirmBtn = confirmModal.locator('#smartConfirmBtn');
    await confirmBtn.click();
    await page.waitForTimeout(800);
    expect(finalizePostCount).toBeGreaterThanOrEqual(1);

    // 2. Export & Print CSRF guards
    await page.locator('button[data-bs-target="#tab-reports"]').click();
    await expect(page.locator('#tab-reports a[href*="action=export_payroll_report"]')).toBeAttached();

    // Endpoint guard check: direct POST to export_payroll.php without CSRF is rejected (HTTP 403)
    const exportNoCsrf = await page.request.post('student_management/export_payroll.php', {
      form: { format: 'excel' }
    });
    expect(exportNoCsrf.status()).toBe(403);

    // Endpoint guard check: direct POST to export_payroll.php with invalid CSRF is rejected (HTTP 403)
    const exportBadCsrf = await page.request.post('student_management/export_payroll.php', {
      form: { format: 'excel', csrf_token: 'invalid_csrf_token_12345' }
    });
    expect(exportBadCsrf.status()).toBe(403);

    // Endpoint guard check: direct POST to print_salary.php without CSRF is rejected (HTTP 403)
    const printNoCsrf = await page.request.post('student_management/print_salary.php', {
      form: { id: '1' }
    });
    expect([401, 403]).toContain(printNoCsrf.status());

    // Endpoint guard check: direct POST to print_salary.php with invalid CSRF is rejected (HTTP 403)
    const printBadCsrf = await page.request.post('student_management/print_salary.php', {
      form: { id: '1', csrf_token: 'invalid_csrf_token_12345' }
    });
    expect([401, 403]).toContain(printBadCsrf.status());

    // Confirm zero native browser dialogs
    expect(nativeDialogAppeared).toBe(false);
    expect(consoleErrors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });

});
