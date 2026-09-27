// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

test.describe('Phase 4.3 — Finance Settings Real Browser QA Suite', () => {
  test.beforeAll(() => {
    if (!fs.existsSync(screenshotDir)) {
      fs.mkdirSync(screenshotDir, { recursive: true });
    }
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');

    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected (${dialog.type()}): "${dialog.message()}". ScholarAIMS must use smartConfirm or showToast.`);
    });

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
  });

  test('42.01: Clean URL /finance-settings loads directly, displays all 6 operational tabs, and renders canonical header', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('finance-settings', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#financeSettingsTabs')).toBeVisible({ timeout: 15000 });

    const headerTitle = page.locator('.head-header');
    await expect(headerTitle).toBeVisible();
    await expect(headerTitle).toContainText('Finance Settings');
    await expect(headerTitle).toContainText('Policy Configuration');

    const expectedTabs = [
      { selector: 'button[data-tab-name="voucher_bank"]', label: 'Voucher & Bank' },
      { selector: 'button[data-tab-name="challan_print"]', label: 'Challan & Print' },
      { selector: 'button[data-tab-name="salary_policy"]', label: 'Salary & Deductions' },
      { selector: 'button[data-tab-name="tax_statutory"]', label: 'Tax & Statutory' },
      { selector: 'button[data-tab-name="eobi_policy"]', label: 'EOBI Policies' },
      { selector: 'button[data-tab-name="data_import"]', label: 'Data Import' }
    ];

    for (const t of expectedTabs) {
      const btn = page.locator(t.selector);
      await expect(btn).toBeVisible();
      await expect(btn).toContainText(t.label);
    }

    await expect(page.locator('button[data-tab-name="voucher_bank"]')).toHaveClass(/active/);
    await expect(page.locator('#tab-voucher-bank')).toBeVisible();
    await expect(page.locator('#tab-voucher-bank')).toHaveClass(/active/);

    await page.locator('#page-loader').waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {});
    await page.waitForTimeout(400);

    await page.screenshot({ path: path.join(screenshotDir, '01_finance_settings_desktop_clean_url.png'), fullPage: true });
    errorMonitor.assertNoErrors();
  });

  test('42.02: Finance sidebar menu opens Finance Settings via SPA router and updates active nav state', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('dashboard', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(500);

    const financeGroupToggle = page.locator('a[data-group="finance"]');
    await expect(financeGroupToggle).toBeVisible({ timeout: 8000 });
    const isExpanded = await financeGroupToggle.getAttribute('aria-expanded');
    if (isExpanded !== 'true') {
      await financeGroupToggle.click();
      await page.waitForTimeout(300);
    }

    const financeSettingsLink = page.locator('a.sidebar-link[data-module="finance_settings"]');
    await expect(financeSettingsLink).toBeVisible({ timeout: 8000 });
    await financeSettingsLink.click();

    await expect(page.locator('#financeSettingsTabs')).toBeVisible({ timeout: 12000 });
    await expect(financeSettingsLink).toHaveClass(/active/);

    expect(page.url()).toContain('finance-settings');
    errorMonitor.assertNoErrors();
  });

  test('42.03: Legacy settings URLs redirect cleanly to dedicated Finance Settings tabs', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('finance?tab=settings', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#financeSettingsTabs')).toBeVisible({ timeout: 15000 });
    expect(page.url()).toContain('finance-settings');
    expect(page.url()).toContain('tab=voucher_bank');
    await expect(page.locator('#tab-voucher-bank')).toBeVisible();
    await expect(page.locator('#tab-voucher-bank')).toHaveClass(/active/);

    await page.goto('payroll?tab=settings', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#financeSettingsTabs')).toBeVisible({ timeout: 15000 });
    expect(page.url()).toContain('finance-settings');
    expect(page.url()).toContain('tab=salary_policy');
    await expect(page.locator('#tab-salary-policy')).toBeVisible();
    await expect(page.locator('#tab-salary-policy')).toHaveClass(/active/);

    await page.goto('student_management/fees.php?tab=settings', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#financeSettingsTabs')).toBeVisible({ timeout: 15000 });
    expect(page.url()).toContain('finance-settings');
    expect(page.url()).toContain('tab=voucher_bank');
    await expect(page.locator('#tab-voucher-bank')).toBeVisible();
    await expect(page.locator('#tab-voucher-bank')).toHaveClass(/active/);

    await page.goto('student_management/payroll.php?tab=settings', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#financeSettingsTabs')).toBeVisible({ timeout: 15000 });
    expect(page.url()).toContain('finance-settings');
    expect(page.url()).toContain('tab=salary_policy');
    await expect(page.locator('#tab-salary-policy')).toBeVisible();
    await expect(page.locator('#tab-salary-policy')).toHaveClass(/active/);

    errorMonitor.assertNoErrors();
  });

  test('42.04: Responsive rendering on Mobile (375x667) and Desktop (1280x720) viewports', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // Mobile Viewport Check
    await page.setViewportSize({ width: 375, height: 667 });
    await page.goto('finance-settings', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#financeSettingsTabs')).toBeVisible({ timeout: 15000 });

    await page.locator('#page-loader').waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {});
    await page.waitForTimeout(600);

    const hasHorizontalScroll = await page.evaluate(() => {
      return document.documentElement.scrollWidth > window.innerWidth;
    });
    expect(hasHorizontalScroll).toBe(false);

    await page.screenshot({ path: path.join(screenshotDir, '02_finance_settings_mobile_view.png') });

    // Desktop Viewport Check
    await page.setViewportSize({ width: 1280, height: 720 });
    await page.waitForTimeout(400);
    await page.screenshot({ path: path.join(screenshotDir, '03_finance_settings_desktop_view.png') });

    errorMonitor.assertNoErrors();
  });

  test('42.05: Voucher logo upload UI renders cleanly with dropzone and helper guidelines', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('finance-settings?tab=voucher_bank', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#voucherBankForm')).toBeVisible({ timeout: 15000 });

    const logoPreview = page.locator('#voucherBankForm .fs-logo-preview');
    await expect(logoPreview).toBeVisible();

    const fileInput = page.locator('#voucherBankForm input[name="voucher_logo"]');
    await expect(fileInput).toBeAttached();

    await expect(page.locator('#voucherBankForm')).toContainText('VOUCHER BRAND LOGO');
    await expect(page.locator('#voucherBankForm')).toContainText('Max 2MB');

    errorMonitor.assertNoErrors();
  });

  test('42.06: Tab switching, AJAX saves with toast feedback, and cross-section non-wiping', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('finance-settings', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#financeSettingsTabs')).toBeVisible({ timeout: 15000 });
    await page.locator('#page-loader').waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {});

    // 1. Voucher & Bank tab
    await page.locator('button[data-tab-name="voucher_bank"]').click();
    await expect(page.locator('#tab-voucher-bank')).toBeVisible();
    await expect(page.locator('#tab-voucher-bank')).toHaveClass(/active/);

    const bankNameInput = page.locator('#voucherBankForm input[name="bank_name"]');
    const testBankName = `QA_Bank_${Date.now()}`;
    await bankNameInput.fill(testBankName);

    const submitBankBtn = page.locator('#voucherBankForm button[type="submit"]');
    await submitBankBtn.click();

    const toastElem = page.locator('.toast, #toast-container, .alert-toast, .toast-body');
    await expect(toastElem.first()).toBeVisible({ timeout: 8000 });
    await page.waitForTimeout(1000);

    // 2. Challan & Print tab
    await page.locator('button[data-tab-name="challan_print"]').click();
    await expect(page.locator('#tab-challan-print')).toBeVisible();
    await expect(page.locator('#tab-challan-print')).toHaveClass(/active/);
    await page.screenshot({ path: path.join(screenshotDir, '04_tab_challan_print.png') });

    const paddingInput = page.locator('#challanPrintForm input[name="challan_line_padding"]');
    await paddingInput.fill('4');
    const lateFeeEnabled = page.locator('#challanPrintForm input[name="late_fee_enabled"]');
    const lateFeeApplyOnPrint = page.locator('#challanPrintForm input[name="late_fee_apply_on_print"]');
    await expect(lateFeeEnabled).toBeVisible();
    await expect(lateFeeApplyOnPrint).toBeVisible();
    await lateFeeEnabled.uncheck({ force: true });
    await lateFeeApplyOnPrint.uncheck({ force: true });

    const submitChallanBtn = page.locator('#challanPrintForm button[type="submit"]');
    await submitChallanBtn.click();
    await expect(toastElem.first()).toBeVisible({ timeout: 8000 });
    await page.waitForTimeout(1000);

    await page.reload({ waitUntil: 'domcontentloaded' });
    await page.locator('button[data-tab-name="challan_print"]').click();
    await expect(page.locator('#tab-challan-print')).toBeVisible();
    await expect(lateFeeEnabled).not.toBeChecked();
    await expect(lateFeeApplyOnPrint).not.toBeChecked();

    // Verify voucher bank settings were preserved
    await page.locator('button[data-tab-name="voucher_bank"]').click();
    await expect(page.locator('#tab-voucher-bank')).toBeVisible();
    await expect(page.locator('#tab-voucher-bank')).toHaveClass(/active/);
    await expect(bankNameInput).toHaveValue(testBankName);

    // 3. Salary Policy tab
    await page.locator('button[data-tab-name="salary_policy"]').click();
    await expect(page.locator('#tab-salary-policy')).toBeVisible();
    await expect(page.locator('#tab-salary-policy')).toHaveClass(/active/);
    await page.screenshot({ path: path.join(screenshotDir, '05_tab_salary_policy.png') });

    const basicRateInput = page.locator('#payrollPolicyForm input[name="basic_rate_percent"]');
    await basicRateInput.fill('60');

    const submitSalaryBtn = page.locator('#payrollPolicyForm button[type="submit"]');
    await submitSalaryBtn.click();
    await expect(toastElem.first()).toBeVisible({ timeout: 8000 });
    await page.waitForTimeout(1000);

    // 4. Tax Statutory tab
    await page.locator('button[data-tab-name="tax_statutory"]').click();
    await expect(page.locator('#tab-tax-statutory')).toBeVisible();
    await expect(page.locator('#tab-tax-statutory')).toHaveClass(/active/);
    await page.screenshot({ path: path.join(screenshotDir, '06_tab_tax_statutory.png') });

    const submitTaxBtn = page.locator('#taxPolicyForm button[type="submit"]');
    await submitTaxBtn.click();
    await expect(toastElem.first()).toBeVisible({ timeout: 8000 });
    await page.waitForTimeout(1000);

    // Verify salary policy was preserved
    await page.locator('button[data-tab-name="salary_policy"]').click();
    await expect(page.locator('#tab-salary-policy')).toBeVisible();
    await expect(page.locator('#tab-salary-policy')).toHaveClass(/active/);
    await expect(basicRateInput).toHaveValue('60');

    errorMonitor.assertNoErrors();
  });

  test('42.07: EOBI, Income Tax, and SESSI modals open, have interactive fields, and close cleanly', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('finance-settings?tab=eobi_policy', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#tab-eobi-policy')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#tab-eobi-policy')).toHaveClass(/active/);
    await page.locator('#page-loader').waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {});

    // 1. EOBI Modal
    const btnAddEobi = page.locator('button[data-bs-target="#eobiPolicyModal"]');
    await expect(btnAddEobi).toBeVisible();
    await btnAddEobi.click();

    const eobiModal = page.locator('#eobiPolicyModal');
    await expect(eobiModal).toBeVisible({ timeout: 5000 });
    await expect(eobiModal.locator('input[name="slab_name"]')).toBeVisible();
    await page.screenshot({ path: path.join(screenshotDir, '07_modal_eobi.png') });

    await eobiModal.locator('button[data-bs-dismiss="modal"]').first().click();
    await expect(eobiModal).not.toBeVisible({ timeout: 5000 });

    // 2. Tax & SESSI Modals in Tax Tab
    await page.locator('button[data-tab-name="tax_statutory"]').click();
    await expect(page.locator('#tab-tax-statutory')).toBeVisible();
    await expect(page.locator('#tab-tax-statutory')).toHaveClass(/active/);

    const btnAddTaxSlab = page.locator('button[data-bs-target="#taxSlabModal"]');
    await expect(btnAddTaxSlab).toBeVisible();
    await btnAddTaxSlab.click();

    const taxModal = page.locator('#taxSlabModal');
    await expect(taxModal).toBeVisible({ timeout: 5000 });
    await expect(taxModal.locator('input[name="slab_name"]')).toBeVisible();
    await page.screenshot({ path: path.join(screenshotDir, '08_modal_tax_slab.png') });

    await taxModal.locator('button[data-bs-dismiss="modal"]').first().click();
    await expect(taxModal).not.toBeVisible({ timeout: 5000 });

    const btnAddSessi = page.locator('button[data-bs-target="#sessiPolicyModal"]');
    await expect(btnAddSessi).toBeVisible();
    await btnAddSessi.click();

    const sessiModal = page.locator('#sessiPolicyModal');
    await expect(sessiModal).toBeVisible({ timeout: 5000 });
    await expect(sessiModal.locator('input[name="policy_name"]')).toBeVisible();
    await page.screenshot({ path: path.join(screenshotDir, '09_modal_sessi.png') });

    await sessiModal.locator('button[data-bs-dismiss="modal"]').first().click();
    await expect(sessiModal).not.toBeVisible({ timeout: 5000 });

    errorMonitor.assertNoErrors();
  });

  test('42.08: Data Import tab displays CSV dropzone, guidelines, and template download link', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('finance-settings?tab=data_import', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#tab-data-import')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#tab-data-import')).toHaveClass(/active/);
    await page.locator('#page-loader').waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {});
    await page.waitForTimeout(400);

    const importDropzone = page.locator('#tab-data-import .fs-import-dropzone');
    await expect(importDropzone).toBeVisible();
    await expect(page.locator('#importFinanceForm input[name="csv_file"]')).toBeAttached();

    const downloadLink = page.locator('a[href*="action=download_csv_template"]');
    await expect(downloadLink).toBeVisible();
    await expect(downloadLink).toContainText('Download Sample CSV');

    await expect(page.locator('#tab-data-import')).toContainText('Import Guidelines');

    await page.screenshot({ path: path.join(screenshotDir, '10_tab_data_import.png') });

    errorMonitor.assertNoErrors();
  });
});
