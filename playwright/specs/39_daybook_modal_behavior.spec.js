// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();

async function openDaybook(page, tab = 'daybook') {
  const query = new URLSearchParams({ module: 'daybook.php', tab });
  await page.goto(`student_management/index.php?${query}`, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });
  await expect(page.getByRole('heading', { name: /Accounting Daybook/i })).toBeVisible();
}

async function assertCenteredScrollableModal(page, modalId) {
  const modal = page.locator(`#${modalId}`);
  await expect(modal).toBeVisible({ timeout: 8000 });
  await page.waitForFunction((selector) => {
    const dialog = document.querySelector(selector + ' .modal-dialog');
    return dialog && getComputedStyle(dialog).transform === 'none';
  }, '#' + modalId);

  const metrics = await modal.evaluate((el) => {
    const dialog = el.querySelector('.modal-dialog');
    const content = el.querySelector('.modal-content');
    const body = el.querySelector('.modal-body');
    const footer = el.querySelector('.modal-footer');
    const dialogRect = dialog.getBoundingClientRect();
    const bodyStyle = getComputedStyle(body);
    const contentStyle = getComputedStyle(content);
    const viewportH = window.innerHeight;
    const dialogCenter = dialogRect.top + (dialogRect.height / 2);
    return {
      hasCenteredClass: dialog.classList.contains('modal-dialog-centered'),
      hasScrollableClass: dialog.classList.contains('modal-dialog-scrollable'),
      top: dialogRect.top,
      bottom: dialogRect.bottom,
      viewportH,
      centerDelta: Math.abs(dialogCenter - viewportH / 2),
      bodyOverflowY: bodyStyle.overflowY,
      contentMaxHeight: contentStyle.maxHeight,
      footerVisible: !!footer && footer.getBoundingClientRect().bottom <= viewportH + 1,
    };
  });

  expect(metrics.hasCenteredClass).toBe(true);
  expect(metrics.hasScrollableClass).toBe(true);
  expect(metrics.top).toBeGreaterThanOrEqual(0);
  expect(metrics.bottom).toBeLessThanOrEqual(metrics.viewportH + 1);
  expect(metrics.centerDelta).toBeLessThanOrEqual(20);
  expect(['auto', 'scroll']).toContain(metrics.bodyOverflowY);
  expect(metrics.contentMaxHeight).not.toBe('none');
  expect(metrics.footerVisible).toBe(true);
}

test.describe('Phase 4.3 — Daybook browser modal behavior', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    await new AuthHelper(page).login(credentials.accountant.email, credentials.accountant.password);
  });

  test('39.01: Post Voucher modal opens centered, internally scrollable, and initializes ledger rows', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await openDaybook(page, 'daybook');

    await page.getByRole('button', { name: /Post Voucher/i }).first().click();
    await assertCenteredScrollableModal(page, 'postVoucherModal');
    await expect(page.locator('#pvEntriesTbody .pv-entry-row')).toHaveCount(2);
    await expect(page.locator('#postVoucherModal .modal-footer')).toBeVisible();

    await page.locator('#postVoucherModal .btn-close').click();
    await expect(page.locator('#postVoucherModal')).toBeHidden({ timeout: 5000 });
    errorMonitor.assertNoErrors('39.01 Post Voucher Modal');
  });

  test('39.02: Account and Voucher Type modals open centered with compact wide layouts', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await openDaybook(page, 'accounts');

    await page.locator('#tab-accounts-btn').click();
    await page.locator('#btnOpenAddAccount').click();
    await assertCenteredScrollableModal(page, 'accountModal');
    await expect(page.locator('#accountModal .modal-dialog')).toHaveClass(/modal-lg/);
    await expect(page.locator('#acc_code')).toBeVisible();
    await expect(page.locator('#acc_opening_balance')).toBeVisible();
    await page.locator('#accountModal .btn-close').click();
    await expect(page.locator('#accountModal')).toBeHidden({ timeout: 5000 });

    await page.locator('#tab-types-btn').click();
    await page.locator('#btnOpenAddVoucherType').click();
    await assertCenteredScrollableModal(page, 'voucherTypeModal');
    await expect(page.locator('#voucherTypeModal .modal-dialog')).toHaveClass(/modal-lg/);
    await expect(page.locator('#vt_type_code')).toBeVisible();
    await expect(page.locator('#vt_prefix')).toBeVisible();

    errorMonitor.assertNoErrors('39.02 Daybook Config Modals');
  });

  test('39.03: Post Voucher modal interactive flows, live balancing, and balanced submission with CSRF', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    let nativeDialogAppeared = false;
    page.on('dialog', dialog => {
      nativeDialogAppeared = true;
      dialog.dismiss();
    });

    await openDaybook(page, 'daybook');

    // 1. Open Post Voucher modal
    await page.getByRole('button', { name: /Post Voucher/i }).first().click();
    const modal = page.locator('#postVoucherModal');
    await expect(modal).toBeVisible();

    // Verify minimum 2 rows initialized
    const rows = modal.locator('#pvEntriesTbody .pv-entry-row');
    await expect(rows).toHaveCount(2);

    // 2. Add row and verify count 3
    await modal.locator('#btnAddEntryRow').click();
    await expect(rows).toHaveCount(3);

    // 3. Remove row and verify count 2
    await rows.nth(2).locator('.btn-remove-row').click();
    await expect(rows).toHaveCount(2);

    // 4. Try removing row when only 2 remain -> minimum 2 enforced
    await rows.nth(1).locator('.btn-remove-row').click();
    await expect(rows).toHaveCount(2);
    await expect(page.locator('.toast-container')).toContainText(/must contain at least 2 ledger entries/i);

    // 5. Mutual exclusion between debit and credit
    const row0Debit = rows.nth(0).locator('.pv-debit-input');
    const row0Credit = rows.nth(0).locator('.pv-credit-input');
    await row0Debit.fill('1500');
    await expect(row0Debit).toHaveValue('1500');
    await row0Credit.fill('2000');
    await expect(row0Debit).toHaveValue('');
    await expect(row0Credit).toHaveValue('2000');

    // 6. Test Unbalanced calculation
    await row0Credit.fill('');
    await row0Debit.fill('5000');
    const row1Credit = rows.nth(1).locator('.pv-credit-input');
    await row1Credit.fill('3000');

    const badge = modal.locator('#pvBalanceBadge');
    await expect(badge).toHaveText(/Unbalanced/i);
    await expect(modal.locator('#btnSubmitVoucher')).toBeDisabled();

    // 7. Make balanced
    await row1Credit.fill('5000');
    await expect(badge).toHaveText(/Balanced/i);
    await expect(modal.locator('#btnSubmitVoucher')).toBeEnabled();

    // 8. Select accounts and post balanced voucher
    await rows.nth(0).locator('.pv-account-select').selectOption({ index: 1 });
    await rows.nth(1).locator('.pv-account-select').selectOption({ index: 2 });
    await modal.locator('#pv_voucher_type').selectOption({ index: 1 });
    await modal.locator('#pv_description').fill('E2E Automated Voucher Posting Test');

    // Prevent full page reload during assertion
    await page.evaluate(() => {
      window.location.reload = () => {};
    });

    let postVoucherPayload = null;
    await page.route('**/daybook.php', async route => {
      const request = route.request();
      if (request.method() === 'POST') {
        const postData = request.postData() || '';
        if (postData.includes('post_voucher')) {
          postVoucherPayload = postData;
        }
      }
      await route.continue();
    });

    await modal.locator('#btnSubmitVoucher').click();
    await expect(page.locator('.toast-container')).toContainText(/posted successfully/i, { timeout: 8000 });

    expect(postVoucherPayload).toBeTruthy();
    expect(postVoucherPayload).toContain('csrf_token');
    expect(postVoucherPayload).toContain('entries');
    expect(nativeDialogAppeared).toBe(false);
    errorMonitor.assertNoErrors('39.03 Post Voucher Interactive');
  });

  test('39.04: Account Head modal mutual exclusion, validation, and creation flow', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    let nativeDialogAppeared = false;
    page.on('dialog', dialog => {
      nativeDialogAppeared = true;
      dialog.dismiss();
    });

    await openDaybook(page, 'accounts');
    await page.locator('#tab-accounts-btn').click();
    await page.locator('#btnOpenAddAccount').click();
    const modal = page.locator('#accountModal');
    await expect(modal).toBeVisible();

    // Mutual exclusion: Cash vs Bank
    const isCash = modal.locator('#acc_is_cash');
    const isBank = modal.locator('#acc_is_bank');
    await isCash.check();
    expect(await isCash.isChecked()).toBe(true);
    await isBank.check();
    expect(await isBank.isChecked()).toBe(true);
    expect(await isCash.isChecked()).toBe(false);

    // Form submission validation & valid save
    const uniqueSuffix = Date.now().toString().slice(-4);
    await modal.locator('#acc_code').fill(`TEST_ACC_${uniqueSuffix}`);
    await modal.locator('#acc_name').fill(`E2E Operational Test Account ${uniqueSuffix}`);
    await modal.locator('#acc_opening_balance').fill('750.00');

    await page.evaluate(() => {
      window.location.reload = () => {};
    });

    let accountSavePayload = null;
    await page.route('**/daybook.php', async route => {
      const request = route.request();
      if (request.method() === 'POST') {
        const postData = request.postData() || '';
        if (postData.includes('save_account')) {
          accountSavePayload = postData;
        }
      }
      await route.continue();
    });

    await modal.locator('#btnSaveAccount').click();
    await expect(page.locator('.toast-container')).toContainText(/Account saved successfully/i, { timeout: 8000 });

    expect(accountSavePayload).toBeTruthy();
    expect(accountSavePayload).toContain('csrf_token');
    expect(nativeDialogAppeared).toBe(false);
    errorMonitor.assertNoErrors('39.04 Account Head Flow');
  });

  test('39.05: Voucher Type modal mutual exclusion and creation flow', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    let nativeDialogAppeared = false;
    page.on('dialog', dialog => {
      nativeDialogAppeared = true;
      dialog.dismiss();
    });

    await openDaybook(page, 'types');
    await page.locator('#tab-types-btn').click();
    await page.locator('#btnOpenAddVoucherType').click();
    const modal = page.locator('#voucherTypeModal');
    await expect(modal).toBeVisible();

    // Mutual exclusion: Affects Cashbook vs Affects Bankbook
    const affectsCash = modal.locator('#vt_affects_cash');
    const affectsBank = modal.locator('#vt_affects_bank');
    await affectsCash.check();
    expect(await affectsCash.isChecked()).toBe(true);
    await affectsBank.check();
    expect(await affectsBank.isChecked()).toBe(true);
    expect(await affectsCash.isChecked()).toBe(false);

    // Fill valid voucher type
    const uniqueCode = 'VT' + Date.now().toString().slice(-3);
    await modal.locator('#vt_type_code').fill(uniqueCode);
    await modal.locator('#vt_prefix').fill(uniqueCode);
    await modal.locator('#vt_label').fill(`E2E Custom Voucher Type ${uniqueCode}`);

    await page.evaluate(() => {
      window.location.reload = () => {};
    });

    let voucherTypePayload = null;
    await page.route('**/daybook.php', async route => {
      const request = route.request();
      if (request.method() === 'POST') {
        const postData = request.postData() || '';
        if (postData.includes('save_voucher_type')) {
          voucherTypePayload = postData;
        }
      }
      await route.continue();
    });

    await modal.locator('#btnSaveVoucherType').click();
    await expect(page.locator('.toast-container')).toContainText(/Voucher type saved successfully/i, { timeout: 8000 });

    expect(voucherTypePayload).toBeTruthy();
    expect(voucherTypePayload).toContain('csrf_token');
    expect(nativeDialogAppeared).toBe(false);
    errorMonitor.assertNoErrors('39.05 Voucher Type Flow');
  });

  test('39.06: Automated Mappings tab rendering and save with CSRF', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    let nativeDialogAppeared = false;
    page.on('dialog', dialog => {
      nativeDialogAppeared = true;
      dialog.dismiss();
    });

    await openDaybook(page, 'mappings');
    await page.locator('#tab-mappings-btn').click();
    const mappingsPane = page.locator('#pane-mappings');
    await expect(mappingsPane).toBeVisible();

    const mappingSelects = mappingsPane.locator('.mapping-account-select');
    await expect(mappingSelects.first()).toBeVisible();

    await page.evaluate(() => {
      window.location.reload = () => {};
    });

    let mappingPayload = null;
    await page.route('**/daybook.php', async route => {
      const request = route.request();
      if (request.method() === 'POST') {
        const postData = request.postData() || '';
        if (postData.includes('save_account_mapping')) {
          mappingPayload = postData;
        }
      }
      await route.continue();
    });

    await mappingsPane.locator('#btnSaveMappingsTop').click();
    await expect(page.locator('.toast-container')).toContainText(/Account mappings updated successfully/i, { timeout: 8000 });

    expect(mappingPayload).toBeTruthy();
    expect(mappingPayload).toContain('csrf_token');
    expect(nativeDialogAppeared).toBe(false);
    errorMonitor.assertNoErrors('39.06 Automated Mappings Flow');
  });

  test('39.07: Daybook reconciliation date filter and Today button live refresh', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    let nativeDialogAppeared = false;
    page.on('dialog', dialog => {
      nativeDialogAppeared = true;
      dialog.dismiss();
    });

    await openDaybook(page, 'daybook');
    const dateInput = page.locator('#daybookDateInput');
    await expect(dateInput).toBeVisible();

    // 1. Change reconciliation date to a specific date
    await dateInput.fill('2026-02-15');
    await dateInput.dispatchEvent('change');
    await expect(page.locator('.toast-container')).toContainText(/Reconciliation updated for 2026-02-15/i, { timeout: 8000 });

    // 2. Click Today shortcut
    const todayStr = new Date().toISOString().split('T')[0];
    await page.locator('#btnTodayShortcut').click();
    await expect(dateInput).toHaveValue(todayStr);
    await expect(page.locator('.toast-container')).toContainText(new RegExp(`Reconciliation updated for ${todayStr}`, 'i'), { timeout: 8000 });

    expect(nativeDialogAppeared).toBe(false);
    errorMonitor.assertNoErrors('39.07 Date Filter Flow');
  });

  test('39.08: Endpoint security guards reject missing or invalid CSRF and reject GET mutations', async ({ page }) => {
    await openDaybook(page, 'daybook');

    // 1. POST without CSRF token
    const resNoCsrf = await page.request.post('student_management/daybook.php', {
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      form: { action: 'save_account', account_code: 'ATTACK_ACC' }
    });
    const jsonNoCsrf = await resNoCsrf.json();
    expect(jsonNoCsrf.success).toBe(false);
    expect(jsonNoCsrf.message).toMatch(/CSRF/i);

    // 2. POST with forged invalid CSRF token
    const resBadCsrf = await page.request.post('student_management/daybook.php', {
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      form: { action: 'save_account', csrf_token: 'forged_csrf_token_value_xyz', account_code: 'ATTACK_ACC' }
    });
    const jsonBadCsrf = await resBadCsrf.json();
    expect(jsonBadCsrf.success).toBe(false);
    expect(jsonBadCsrf.message).toMatch(/CSRF/i);

    // 3. GET request must not mutate state
    const resGet = await page.request.get('student_management/daybook.php?action=save_account&account_code=ATTACK_GET');
    const textGet = await resGet.text();
    expect(textGet).not.toContain('Account saved successfully');
  });
});


