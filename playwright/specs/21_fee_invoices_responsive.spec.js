// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const operatorCredentials = credentials.admin;
const widths = [320, 360, 375, 390, 768, 1024, 1440];
const prefix = `E2E_TEST_INV_${Date.now().toString(36).toUpperCase()}_`;
const fixtureScript = path.resolve(__dirname, '../setup_fee_invoice_responsive_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, operatorCredentials.email, prefix], { encoding: 'utf8' }).trim());
}

async function openInvoices(page, width = 1280, search = prefix, limit = 25) {
  await page.setViewportSize({ width, height: 900 });
  const query = new URLSearchParams({ module: 'fee_invoices.php', q_inv: search, f_sess: 'all', limit: String(limit) });
  await page.goto(`student_management/index.php?${query}`, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });
  await expect(page.locator('#invoice-list-fragment')).toBeVisible({ timeout: 15000 });
}

async function openInvoiceFilters(page) {
  const trigger = page.locator('[data-bs-toggle="offcanvas"][data-bs-target="#invoiceFilterDrawer"]');
  if (await trigger.isVisible() && !(await page.locator('#invoiceFilterDrawer.show').count())) {
    await trigger.click();
    await expect(page.locator('#invoiceFilterDrawer.show')).toBeVisible();
  }
}

async function expectModalFrom(page, action, modalId) {
  if (action === 'open-scanner-modal') await openInvoiceFilters(page);
  const trigger = page.locator(`[data-fee-action="${action}"]`).first();
  if (!(await trigger.isVisible())) {
    const createBtn = page.locator('.invoice-btn-create');
    if (await createBtn.isVisible()) {
      await createBtn.tap();
      await page.waitForTimeout(200);
    }
  }
  await page.locator(`[data-fee-action="${action}"]`).first().tap();
  await expect(page.locator(`#${modalId}`)).toBeVisible();
  await closeModal(page, modalId);
}

async function closeModal(page, modalId) {
  const modal = page.locator(`#${modalId}`);
  const dismiss = modal.locator('.btn-close:visible, [data-bs-dismiss="modal"]:visible').first();
  await expect(dismiss).toBeVisible({ timeout: 5000 });
  await dismiss.click();
  try {
    await expect(modal).toBeHidden({ timeout: 5000 });
  } catch (error) {
    await page.keyboard.press('Escape');
    await expect(modal).toBeHidden({ timeout: 15000 });
  }
  await page.locator('.modal-backdrop').waitFor({ state: 'detached', timeout: 15000 }).catch(() => {});
}

test.describe('Phase 3.1 — Fee Invoices responsive UI', () => {
  test.use({ hasTouch: true });
  test.beforeAll(() => {
    if (!operatorCredentials?.email || !operatorCredentials?.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (fixture) runFixture('cleanup');
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!operatorCredentials?.email || !operatorCredentials?.password, 'Administrator test credentials not configured');
    await new AuthHelper(page).login(operatorCredentials.email, operatorCredentials.password);
  });

  for (const width of widths) {
    test(`21.${width}: layout stays usable at ${width}px`, async ({ page }) => {
      await openInvoices(page, width);

      const layout = await page.evaluate(() => {
        const visible = element => {
          const rect = element.getBoundingClientRect();
          const style = getComputedStyle(element);
          return style.display !== 'none' && style.visibility !== 'hidden' && rect.width > 0 && rect.height > 0;
        };
        const actions = [...document.querySelectorAll('.invoice-header-actions .btn')];
        const cards = [...document.querySelectorAll('.invoice-row')];
        const tableWrap = document.querySelector('.table-responsive-invoices');
        return {
          pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
          visibleActions: actions.filter(visible).length,
          actionsInViewport: actions.every(button => {
            const rect = button.getBoundingClientRect();
            return rect.left >= 0 && rect.right <= document.documentElement.clientWidth + 1;
          }),
          tableDisplay: getComputedStyle(document.querySelector('.invoice-table')).display,
          headDisplay: getComputedStyle(document.querySelector('.invoice-table thead')).display,
          rowDisplay: cards[0] ? getComputedStyle(cards[0]).display : '',
          rowsInViewport: cards.every(card => {
            const rect = card.getBoundingClientRect();
            return rect.left >= 0 && rect.right <= document.documentElement.clientWidth + 1;
          }),
          tableOverflowMode: getComputedStyle(tableWrap).overflowX,
        };
      });

      expect(layout.pageOverflow).toBeLessThanOrEqual(1);
      expect(layout.visibleActions).toBe(2);
      expect(layout.actionsInViewport).toBe(true);
      if (width < 992) {
        expect(layout.rowsInViewport).toBe(true);
        expect(layout.headDisplay).toBe('none');
        expect(layout.rowDisplay).toBe('grid');
        expect(layout.tableOverflowMode).toBe('visible');
      } else {
        expect(layout.headDisplay).not.toBe('none');
        expect(layout.rowDisplay).toBe('table-row');
        expect(layout.tableOverflowMode).toBe('auto');
      }
    });
  }

  test('21.07a: invoice rows show every captured payment date and reference', async ({ page }) => {
    await openInvoices(page, 1024);
    const targetId = fixture.invoiceIds[2];
    const summaryRow = page.locator(`.invoice-row.invoice-installment-summary[data-invoice-id="${targetId}"]`);
    const toggle = summaryRow.locator('.invoice-installment-toggle');
    if (await toggle.isVisible().catch(() => false)) await toggle.click();
    const row = page.locator(`.invoice-row.invoice-installment-child[data-invoice-id="${targetId}"]`);
    await expect(row).toBeVisible();
    const payments = row.locator('.invoice-payment-entry');
    await expect(payments).toHaveCount(2);
    await expect(payments.nth(0)).toContainText(`${prefix}PAYMENT_1`);
    await expect(payments.nth(1)).toContainText(`${prefix}PAYMENT_2`);
  });

  test('21.08: long content and large PKR values remain inside complete mobile cards', async ({ page }) => {
    await openInvoices(page, 320);
    const row = page.locator('.invoice-row').first();
    await expect(row).toBeVisible();
    await row.locator('.invoice-student-name').evaluate(element => {
      element.textContent = 'E2E_TEST_A_Very_Long_Student_Name_With_Expanded_Translated_Content';
    });
    await row.locator('.invoice-title-text span').evaluate(element => {
      element.textContent = 'E2E_TEST_Extremely_Long_Annual_Laboratory_Transport_and_Examination_Invoice_Title';
    });
    await row.locator('.invoice-val-amount').evaluate(element => {
      element.textContent = 'Rs. 9,999,999,999.99';
    });

    const metrics = await row.evaluate(element => {
      const rect = element.getBoundingClientRect();
      return {
        left: rect.left,
        right: rect.right,
        viewport: document.documentElement.clientWidth,
        clippedChildren: [...element.children].filter(child => child.scrollWidth > child.clientWidth + 1).map(child => child.className),
      };
    });
    expect(metrics.left).toBeGreaterThanOrEqual(0);
    expect(metrics.right).toBeLessThanOrEqual(metrics.viewport + 1);
    expect(metrics.clippedChildren).toEqual([]);
    await expect(row.locator('.invoice-cell-dates')).toBeVisible();
    await expect(row.locator('.invoice-cell-amount')).toBeVisible();
    await expect(row.locator('.invoice-cell-paid')).toBeVisible();
    await expect(row.locator('.invoice-cell-balance')).toBeVisible();
    await expect(row.locator('.invoice-cell-status')).toBeVisible();
    await expect(row.locator('.invoice-cell-action')).toBeVisible();
  });

  test('21.09: primary, filter, bulk, and row actions remain operable on mobile', async ({ page }) => {
    await openInvoices(page, 320);
    await expectModalFrom(page, 'open-voucher-ref', 'voucherRefModal');
    await expectModalFrom(page, 'show-create-invoice-modal', 'createInvoiceModal');
    await expectModalFrom(page, 'show-scheduled-billing-modal', 'scheduledBillingModal');
    await expectModalFrom(page, 'open-scanner-modal', 'scannerModal');

    await openInvoiceFilters(page);
    const exportButton = page.locator('[data-fee-action="open-export-modal"]');
    await exportButton.focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('#invoiceExportModal')).toBeVisible();
    await closeModal(page, 'invoiceExportModal');

    const drawer = page.locator('#invoiceFilterDrawer.show');
    if (await drawer.count()) {
      await drawer.locator('[data-bs-dismiss="offcanvas"]').click();
      await expect(drawer).toHaveCount(0);
    }
    const toggle = page.locator('.invoice-installment-toggle').first();
    if (await toggle.isVisible().catch(() => false)) {
      await toggle.tap();
      await page.waitForTimeout(200);
    }
    const firstRow = page.locator('.invoice-row.invoice-installment-child, .invoice-row:not(.invoice-installment-summary)').first();
    await firstRow.locator('.invoice-check').tap();
    await expect(page.locator('#invoiceToolbar')).toBeVisible();
    await expect(page.locator('#selectedCount')).toHaveText('1');
    await expect(firstRow).toHaveClass(/is-selected/);

    const moreButton = firstRow.locator('.invoice-btn-more');
    await moreButton.focus();
    await page.keyboard.press('Enter');
    await expect(firstRow.locator('.invoice-action-dropdown')).toBeVisible();

    const refresh = page.locator('[data-fee-action="refresh-module"]');
    const responsePromise = page.waitForResponse(response => response.url().includes('fee_invoices.php') && response.request().method() === 'GET');
    await page.keyboard.press('Escape');
    await firstRow.locator('.invoice-check').tap();
    await expect(page.locator('#invoiceToolbar')).not.toHaveClass(/active/);
    await openInvoiceFilters(page);
    await refresh.tap();
    await responsePromise;
    await expect(page.locator('.finance-container')).toBeVisible();
  });

  test('21.10: empty results retain filters and render an accessible empty state', async ({ page }) => {
    await openInvoices(page, 320, 'E2E_TEST_NO_INVOICE_CAN_MATCH_THIS');
    await expect(page.locator('.invoice-row')).toHaveCount(0);
    await expect(page.locator('.invoice-empty-row')).toContainText('No invoices found.');
    await expect(page.locator('#invoiceSearch')).toHaveValue('E2E_TEST_NO_INVOICE_CAN_MATCH_THIS');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);
  });

  test('21.11: pagination preserves page size and exposes loading and error states', async ({ page }) => {
    await openInvoices(page, 320, prefix, 10);
    await expect(page.locator('.invoice-row.invoice-installment-summary')).toHaveCount(10);
    await expect(page.locator('.invoice-pagination-info')).toContainText('Showing 1 to 10 of 13');

    let delayed = false;
    await page.route('**/student_management/fee_invoices.php*', async route => {
      if (!delayed) {
        delayed = true;
        await new Promise(resolve => setTimeout(resolve, 350));
      }
      await route.continue();
    });
    const pageResponse = page.waitForResponse(response => response.url().includes('fee_invoices.php') && response.request().method() === 'GET');
    await page.getByRole('button', { name: '2', exact: true }).click();
    await pageResponse;
    await expect(page.locator('#module-content')).not.toHaveClass(/is-loading/);
    await expect(page.locator('.invoice-row.invoice-installment-summary')).toHaveCount(3);
    await expect(page.locator('.invoice-pagination-info')).toContainText('Showing 11 to 13 of 13');

    await page.unroute('**/student_management/fee_invoices.php*');
    await page.route('**/student_management/fee_invoices.php*', route => route.fulfill({ status: 500, body: 'E2E_TEST forced module failure' }), { times: 1 });
    await openInvoiceFilters(page);
    await page.locator('[data-fee-action="refresh-module"]').click();
    await expect(page.locator('.toast, .sa-toast, #toast-container')).toContainText('Invoice refresh failed (500)');
    await expect(page.locator('#invoice-list-fragment')).not.toHaveClass(/is-loading/);
  });

  test('21.12: PDF and CSV exports submit current filters to the preview route', async ({ page }) => {
    for (const format of ['pdf', 'csv']) {
      await openInvoices(page, 390);
      await openInvoiceFilters(page);
    await page.locator('[data-fee-action="open-export-modal"]').click();
      const exportModal = page.locator('#invoiceExportModal');
      await expect(exportModal).toBeVisible();
      await expect(exportModal).toHaveClass(/show/);
      await page.locator(`#invoiceExportForm input[name="doc_type"][value="${format}"]`).check();
      await page.locator('#invoiceExportRecordType').selectOption('student_invoices');
      const invoiceUrlBeforeExport = page.url();
      const requestPromise = page.context().waitForEvent('request', { predicate: request => request.url().includes('/preview') && request.method() === 'POST' });
      await page.locator('#invoiceExportForm button[type="submit"]').click();
      const request = await requestPromise;
      const body = request.postData() || '';
      expect(body).toContain(`doc_type=${format}`);
      expect(body).toContain('export_record_type=student_invoices');
      expect(decodeURIComponent(body.replace(/\+/g, ' '))).toContain(`q_inv=${prefix}`);
      await expect.poll(() => page.url()).toBe(invoiceUrlBeforeExport);
      expect(new URL(page.url()).searchParams.has('doc_type')).toBe(false);
      expect(new URL(page.url()).searchParams.has('export_record_type')).toBe(false);
      expect(new URL(page.url()).searchParams.has('fee_head_id')).toBe(false);
    }
  });

  test('21.13: safe row actions open and destructive deletion removes only its fixture', async ({ page }) => {
    await openInvoices(page, 390);
    const targetId = fixture.invoiceIds[0];
    const summaryRow = page.locator(`.invoice-row.invoice-installment-summary[data-invoice-id="${targetId}"]`);
    const toggle = summaryRow.locator('.invoice-installment-toggle');
    if (await toggle.isVisible().catch(() => false)) {
      await toggle.click();
      await page.waitForTimeout(300);
    }
    const row = page.locator(`.invoice-row.invoice-installment-child[data-invoice-id="${targetId}"]`);
    await expect(row).toBeVisible();

    await row.locator('[data-fee-action="open-payment-modal"]').tap();
    const payModal = page.locator('#payModal');
    await expect(payModal).toBeVisible();
    await expect(payModal.locator('#paymentNotes')).toBeVisible();
    await expect(payModal.locator('#paymentNotes')).toHaveAttribute('maxlength', '500');
    await expect(payModal.locator('label[for="paymentNotes"]')).toContainText('OPTIONAL');
    const paymentBody = payModal.locator('.payment-modal-body');
    const paymentCancel = payModal.locator('.payment-cancel-btn');
    const paymentSubmit = payModal.locator('.payment-submit-btn');
    await expect(paymentCancel).toBeVisible();
    await expect(paymentCancel).toHaveAttribute('type', 'button');
    await expect(paymentCancel).toHaveAttribute('data-bs-dismiss', 'modal');
    await expect(paymentSubmit).toBeVisible();
    expect(await paymentSubmit.evaluate(button => button.getBoundingClientRect().height)).toBeLessThanOrEqual(44);
    expect(await paymentCancel.evaluate(button => button.getBoundingClientRect().width)).toBeGreaterThan(250);
    await paymentBody.evaluate(body => { body.scrollTop = body.scrollHeight; });
    await expect(paymentSubmit).toBeInViewport();
    await expect(paymentCancel).toBeInViewport();
    await page.setViewportSize({ width: 1024, height: 900 });
    expect(await paymentSubmit.evaluate(button => {
      const footer = button.closest('.payment-modal-footer');
      return footer ? button.getBoundingClientRect().width < footer.getBoundingClientRect().width : false;
    })).toBe(true);
    await closeModal(page, 'payModal');

    await row.locator('.invoice-btn-more').click();
    await row.locator('[data-fee-action="open-discount-modal"]').click();
    await expect(page.locator('#discountModal')).toBeVisible();
    await closeModal(page, 'discountModal');

    await row.locator('.invoice-btn-more').click();
    await row.locator('[data-fee-action="open-ledger"]').click();
    await expect(page.locator('#ledgerModal')).toBeVisible();
    await expect(page.locator('#ledgerStudentName')).toContainText(prefix);
    await page.locator('#ledgerPaymentsTab').click();
    await page.setViewportSize({ width: 390, height: 900 });
    const ledgerOverflow = await page.locator('#tab-payments .ledger-table-wrap').evaluate(element => ({
      overflow: element.scrollWidth - element.clientWidth,
      overflowX: getComputedStyle(element).overflowX,
    }));
    expect(ledgerOverflow.overflow).toBeLessThanOrEqual(1);
    expect(ledgerOverflow.overflowX).toBe('hidden');
    await closeModal(page, 'ledgerModal');
    await page.setViewportSize({ width: 1024, height: 900 });

    await row.locator('.invoice-btn-more').click();
    await row.locator('[data-fee-action="split-invoice"]').click();
    await expect(page.locator('#smartConfirmModal')).toBeVisible();
    await page.locator('#smartConfirmBtn').click();
    await expect(page.locator('#splitModal')).toBeVisible();
    await expect(page.locator('#datesContainer input[name="due_dates[]"]')).toHaveCount(2);
    await closeModal(page, 'splitModal');

    await row.locator('.invoice-btn-more').click();
    const deleteResponse = page.waitForResponse(response => response.url().includes('fees.php?ajax=1') && response.request().method() === 'POST' && response.request().postData()?.includes('delete_invoice'));
    await row.locator('[data-fee-action="delete-invoice"]').click();
    await expect(page.locator('#smartConfirmModal')).toBeVisible();
    await page.locator('#smartConfirmBtn').click();
    expect((await deleteResponse).ok()).toBe(true);
    await expect(page.locator(`.invoice-row[data-invoice-id="${targetId}"]`)).toHaveCount(0, { timeout: 15000 });
  });

  test('21.14: repeated SPA initialization keeps one delegated invoice action handler', async ({ page }) => {
    await openInvoices(page, 390);
    await page.waitForFunction(() => typeof window.loadModule === 'function');

    for (const moduleFile of ['dashboard_home.php', 'fee_invoices.php', 'dashboard_home.php', 'fee_invoices.php']) {
      await Promise.all([
        page.waitForResponse(response => response.url().includes(moduleFile) && response.status() === 200),
        page.evaluate(file => window.loadModule(file), moduleFile),
      ]);
    }

    expect(await page.evaluate(() => window.feeInvoicesDelegatedEventsBound)).toBe(true);
    let refreshRequests = 0;
    page.on('request', request => {
      if (request.method() === 'GET' && request.url().includes('fee_invoices.php')) refreshRequests++;
    });
    await expect(page.locator('#scheduledBillingModal')).toHaveCount(1);
    await expect(page.locator('link[href*="fee_invoices.css"]')).toHaveCount(1);
    const fragmentResponse = page.waitForResponse(response => response.url().includes('fragment=invoice-list') && response.request().method() === 'GET');
    await openInvoiceFilters(page);
    await page.locator('[data-fee-action="refresh-module"]').click();
    const response = await fragmentResponse;
    expect(await response.text()).not.toContain('scheduledBillingModal');
    await expect.poll(() => refreshRequests).toBe(1);
    await expect(page.locator('#scheduledBillingModal')).toHaveCount(1);
    await expect(page.locator('link[href*="fee_invoices.css"]')).toHaveCount(1);
  });

  test('21.15: scheduled and one-off billing modals share a responsive header and footer', async ({ page }) => {
    await openInvoices(page, 320);

    for (const [action, modalId] of [
      ['show-scheduled-billing-modal', 'scheduledBillingModal'],
      ['show-bulk-modal', 'bulkModal'],
    ]) {
      if (action === 'open-scanner-modal') await openInvoiceFilters(page);
  const trigger = page.locator(`[data-fee-action="${action}"]`).first();
      if (!(await trigger.isVisible())) {
        await page.locator('.invoice-btn-create').tap();
      }
      await trigger.tap();

      const modal = page.locator(`#${modalId}`);
      await expect(modal).toBeVisible();
      await expect(modal.locator('.billing-run-header')).toBeVisible();
      await expect(modal.locator('.billing-run-footer')).toBeVisible();

      const layout = await modal.evaluate(element => {
        const content = element.querySelector('.billing-run-modal');
        const footer = element.querySelector('.billing-run-footer');
        const buttons = [...footer.querySelectorAll('.btn')];
        const contentRect = content.getBoundingClientRect();
        const buttonRects = buttons.map(button => button.getBoundingClientRect());
        return {
          pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
          contentInsideViewport: contentRect.left >= 0 && contentRect.right <= document.documentElement.clientWidth + 1,
          contentFitsHeight: contentRect.height <= window.innerHeight,
          buttonsEqualWidth: Math.max(...buttonRects.map(rect => rect.width)) - Math.min(...buttonRects.map(rect => rect.width)) <= 2,
          buttonsStacked: buttonRects.every((rect, index) => index === 0 || rect.top > buttonRects[index - 1].top),
        };
      });

      expect(layout.pageOverflow).toBeLessThanOrEqual(1);
      expect(layout.contentInsideViewport).toBe(true);
      expect(layout.contentFitsHeight).toBe(true);
      expect(layout.buttonsEqualWidth).toBe(true);
      expect(layout.buttonsStacked).toBe(true);
      await closeModal(page, modalId);
    }
  });

  test('21.16: scheduled preview renders the complete eligible billing set', async ({ page }) => {
    await openInvoices(page, 1024);
    const rows = Array.from({ length: 260 }, (_, index) => ({
      student_name: `E2E_TEST_LOAD_MORE_${index + 1}`,
      roll_no: `ROLL-${index + 1}`,
      arrangement_label: 'Scheduled installment',
      installment_no: 2,
      installment_count: 8,
      due_date: '2026-11-01',
      existing_open_amount: 0,
      unbilled_amount: 35000,
      balance_amount: 5000,
      issued_at: null,
    }));
    await page.evaluate(previewRows => {
      const originalFetch = window.fetch.bind(window);
      window.fetch = (url, options) => {
        if (options?.body instanceof FormData && options.body.get('action') === 'preview_scheduled_billing_run') {
          return Promise.resolve(new Response(JSON.stringify({
            status: 'success', preview_key: 'E2E_TEST_LOAD_MORE', run_type: 'monthly_installments',
            count: 260, unissued_count: 260, total: 1300000, account_outstanding_total: 9100000,
            rows: previewRows,
          }), { status: 200, headers: { 'Content-Type': 'application/json' } }));
        }
        return originalFetch(url, options);
      };
    }, rows);

    const scheduledTrigger = page.locator('[data-fee-action="show-scheduled-billing-modal"]').first();
    if (!(await scheduledTrigger.isVisible())) await page.locator('.invoice-btn-create').click();
    await scheduledTrigger.click();
    await page.locator('[data-fee-action="preview-scheduled-billing"]').click();
    const tableRows = page.locator('#scheduledBillingRows > tr');
    await expect(tableRows).toHaveCount(260);
  });

  test('21.17: promised-balance setup supports safe student selection on mobile', async ({ page }) => {
    await openInvoices(page, 390);
    await page.evaluate(() => {
      const originalFetch = window.fetch.bind(window);
      window.fetch = (url, options) => {
        if (options?.body instanceof FormData && options.body.get('action') === 'get_promise_date_candidates') {
          return Promise.resolve(new Response(JSON.stringify({
            status: 'success', count: 2, blocked_open_count: 1,
            rows: [
              { assignment_id: 101, student_name: 'E2E_TEST Promise One', roll_no: 'P-1', plan_name: 'Tuition', unbilled_amount: 35000, has_existing_promise: false },
              { assignment_id: 102, student_name: 'E2E_TEST Promise Two', roll_no: 'P-2', plan_name: 'Tuition', unbilled_amount: 21000, promise_due_date: '2026-12-01', has_existing_promise: true },
            ],
          }), { status: 200, headers: { 'Content-Type': 'application/json' } }));
        }
        return originalFetch(url, options);
      };
    });

    const trigger = page.locator('[data-fee-action="show-scheduled-billing-modal"]').first();
    if (!(await trigger.isVisible())) await page.locator('.invoice-btn-create').tap();
    await trigger.tap();
    const modal = page.locator('#scheduledBillingModal');
    await modal.locator('[name="run_type"]').selectOption('promised_balances');
    await expect(modal.locator('#scheduledPromiseSetup')).toBeVisible();
    await expect(modal.locator('#scheduledBillingControls')).toBeVisible();
    await expect(modal.locator('#promiseManagerContent')).toBeHidden();
    await modal.locator('[data-fee-action="load-promise-candidates"]').click();
    await expect(modal.locator('#promiseManagerContent')).toBeVisible();
    await expect(modal.locator('#scheduledBillingControls')).toBeHidden();
    await expect(modal.locator('[data-fee-action="preview-scheduled-billing"]')).toBeHidden();
    await expect(modal.locator('.promise-candidate-check')).toHaveCount(2);
    await expect(modal.locator('#promiseCandidateSummary')).toContainText('1 excluded');
    await modal.locator('[data-fee-action="close-promise-manager"]').click();
    await expect(modal.locator('#scheduledBillingControls')).toBeVisible();
    await expect(modal.locator('#promiseManagerContent')).toBeHidden();
    await modal.locator('[data-fee-action="load-promise-candidates"]').click();
    await expect(modal.locator('.promise-candidate-check').nth(1)).toBeDisabled();
    await modal.locator('#bulkPromiseOverride').check();
    await expect(modal.locator('.promise-candidate-check').nth(1)).toBeEnabled();
    await modal.locator('#selectAllPromiseCandidates').check();
    await expect(modal.locator('#assignPromiseDatesBtn')).toContainText('(2)');

    const layout = await modal.evaluate(element => ({
      pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      modalOverflow: element.querySelector('.billing-run-modal').scrollWidth - element.querySelector('.billing-run-modal').clientWidth,
    }));
    expect(layout.pageOverflow).toBeLessThanOrEqual(1);
    expect(layout.modalOverflow).toBeLessThanOrEqual(1);
  });

  test('21.18: exempted invoices keep audit reasons without widening the table or offering payment', async ({ page }) => {
    await openInvoices(page, 1440);
    const targetId = fixture.invoiceIds[7];
    const summaryRow = page.locator(`.invoice-row.invoice-installment-summary[data-invoice-id="${targetId}"]`);
    const toggle = summaryRow.locator('.invoice-installment-toggle');
    if (await toggle.isVisible().catch(() => false)) {
      await toggle.click();
    }

    const row = page.locator(`.invoice-row.invoice-installment-child[data-invoice-id="${targetId}"]`);
    await expect(row).toBeVisible();
    const badge = row.locator('.invoice-discount-badge');
    await expect(badge).toHaveText(/Exempted\s*·\s*100%/);
    await expect(badge).toHaveAttribute('title', /Full fee waiver approved/);
    await expect(row.locator('[data-fee-action="open-payment-modal"]')).toHaveCount(0);

    const layout = await page.evaluate(() => ({
      pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      tableOverflow: document.querySelector('.invoice-table').scrollWidth - document.querySelector('.invoice-table').clientWidth,
    }));
    expect(layout.pageOverflow).toBeLessThanOrEqual(1);
    expect(layout.tableOverflow).toBeLessThanOrEqual(1);
  });
});
