// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const widths = [320, 360, 375, 390, 768, 1024, 1440];
const prefix = `E2E_TEST_INV_${Date.now().toString(36).toUpperCase()}_`;
const fixtureScript = path.resolve(__dirname, '../setup_fee_invoice_responsive_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.accountant.email, prefix], { encoding: 'utf8' }).trim());
}

async function openInvoices(page, width = 1280, search = prefix, limit = 25) {
  await page.setViewportSize({ width, height: 900 });
  const query = new URLSearchParams({ module: 'fee_invoices.php', q_inv: search, f_sess: 'all', limit: String(limit) });
  await page.goto(`student_management/index.php?${query}`, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });
}

async function expectModalFrom(page, action, modalId) {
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
    if (!credentials.accountant?.email || !credentials.accountant?.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (fixture) runFixture('cleanup');
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    await new AuthHelper(page).login(credentials.accountant.email, credentials.accountant.password);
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
      if (width < 768) {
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
    await expect(row.locator('.invoice-cell-due')).toBeVisible();
    await expect(row.locator('.invoice-cell-amount')).toBeVisible();
    await expect(row.locator('.invoice-cell-paid')).toBeVisible();
    await expect(row.locator('.invoice-cell-status')).toBeVisible();
    await expect(row.locator('.invoice-cell-action')).toBeVisible();
  });

  test('21.09: primary, filter, bulk, and row actions remain operable on mobile', async ({ page }) => {
    await openInvoices(page, 320);
    await expectModalFrom(page, 'open-voucher-ref', 'voucherRefModal');
    await expectModalFrom(page, 'show-create-invoice-modal', 'createInvoiceModal');
    await expectModalFrom(page, 'show-bulk-modal', 'bulkModal');
    await expectModalFrom(page, 'open-scanner-modal', 'scannerModal');

    const exportButton = page.locator('.sa-btn-export');
    await exportButton.focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('.sa-export-menu')).toBeVisible();
    await expect(page.locator('[data-fee-action="export-pdf"]')).toBeVisible();
    await expect(page.locator('[data-fee-action="export-csv"]')).toBeVisible();
    await page.keyboard.press('Escape');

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
    await openInvoices(page, 320, prefix, 5);
    await expect(page.locator('.invoice-row.invoice-installment-summary')).toHaveCount(5);
    await expect(page.locator('.invoice-pagination-info')).toContainText('Showing 1 to 5 of 8');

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
    await expect(page.locator('#module-content')).toHaveClass(/is-loading/);
    await pageResponse;
    await expect(page.locator('#module-content')).not.toHaveClass(/is-loading/);
    await expect(page.locator('.invoice-row.invoice-installment-summary')).toHaveCount(3);
    await expect(page.locator('.invoice-pagination-info')).toContainText('Showing 6 to 8 of 8');

    await page.unroute('**/student_management/fee_invoices.php*');
    await page.route('**/student_management/fee_invoices.php*', route => route.fulfill({ status: 500, body: 'E2E_TEST forced module failure' }), { times: 1 });
    await page.locator('[data-fee-action="refresh-module"]').click();
    await expect(page.locator('#module-content .alert-danger')).toContainText('Error loading content');
    await expect(page.locator('#module-content')).not.toHaveClass(/is-loading/);
  });

  test('21.12: PDF and CSV exports submit current filters to the preview route', async ({ page }) => {
    await openInvoices(page, 390);
    for (const format of ['pdf', 'csv']) {
      await page.locator('.sa-btn-export').click();
      const requestPromise = page.context().waitForEvent('request', { predicate: request => request.url().includes('/preview') && request.method() === 'POST' });
      await page.locator(`[data-fee-action="export-${format}"]`).click();
      const request = await requestPromise;
      const body = request.postData() || '';
      expect(body).toContain(`doc_type=${format}`);
      expect(decodeURIComponent(body.replace(/\+/g, ' '))).toContain(`q_inv=${prefix}`);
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
    await closeModal(page, 'payModal');

    await row.locator('.invoice-btn-more').click();
    await row.locator('[data-fee-action="open-discount-modal"]').click();
    await expect(page.locator('#discountModal')).toBeVisible();
    await closeModal(page, 'discountModal');

    await row.locator('.invoice-btn-more').click();
    await row.locator('[data-fee-action="open-ledger"]').click();
    await expect(page.locator('#ledgerModal')).toBeVisible();
    await expect(page.locator('#ledgerStudentName')).toContainText(prefix);
    await closeModal(page, 'ledgerModal');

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
});
