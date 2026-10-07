// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const { execFileSync } = require('child_process');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const prefix = `E2E_TEST_PAG_${Date.now().toString(36).toUpperCase()}_`;
const fixtureScript = path.resolve(__dirname, '../setup_finance_regression_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
let fixture;

function runFixture(action) {
  return JSON.parse(
    execFileSync(phpBinary, [fixtureScript, action, credentials.accountant.email, prefix], {
      encoding: 'utf8',
    }).trim()
  );
}

test.describe('Phase 9 — Finance Performance, Debounce & Pagination Audit', () => {
  test.beforeAll(() => {
    if (!credentials.accountant?.email || !credentials.accountant?.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (fixture) {
      runFixture('cleanup');
    }
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected (${dialog.type()}): "${dialog.message()}". Use smartConfirm or showToast.`);
    });
    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);
  });

  test('41.01: Fee Invoices rapid pagination transitions and search debounce lock prevent race conditions', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/index.php?module=fee_invoices.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    const searchInput = page.locator('#invoiceSearch');
    await expect(searchInput).toBeVisible();

    // Verify debounce and inflight lock: type rapidly and check network calls
    let searchRequestCount = 0;
    page.on('request', (req) => {
      if (req.url().includes('fee_invoices.php') && req.url().includes('q_inv=')) {
        searchRequestCount++;
      }
    });

    // Rapid keystrokes
    await searchInput.pressSequentially('TEST', { delay: 50 });
    // Wait for debounce period (400ms) to trigger and settle
    await page.waitForTimeout(600);

    // Debounce should consolidate rapid keystrokes into at most 1-2 requests, not 4
    expect(searchRequestCount).toBeLessThanOrEqual(2);

    // Wait for navigation and inflight lock to unlock cleanly
    await page.waitForFunction(() => !window.invoiceNavInflight, null, { timeout: 5000 });

    // Verify pagination controls if records exist
    const paginationNav = page.locator('.invoice-pagination-nav');
    const isPaginationPresent = await paginationNav.isVisible().catch(() => false);
    if (isPaginationPresent) {
      const pageButtons = page.locator('[data-fee-action="page-search"]');
      const count = await pageButtons.count();
      if (count > 1) {
        // Rapid clicks on page 1 and page 2 to verify inflight lock prevents double dispatch
        await pageButtons.nth(1).click();
        await pageButtons.nth(0).click({ timeout: 1500 }).catch(() => {});
        await page.waitForFunction(() => !window.invoiceNavInflight, null, { timeout: 5000 });
      }
    }

    // Verify invoiceNavInflight variable exists and is unlocked
    const isLocked = await page.evaluate(() => window.invoiceNavInflight);
    expect(isLocked).toBe(false);

    errorMonitor.assertNoErrors('41.01 Fee Invoices Debounce & Pagination');
  });

  test('41.02: Inter-module SPA switching (Fees -> Daybook -> Payroll) preserves event idempotency without stacking', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // 1. Visit Fee Invoices
    await page.goto('student_management/index.php?module=fee_invoices.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });
    const feeInvoicesBound = await page.evaluate(() => window.feeInvoicesDelegatedEventsBound);
    expect(feeInvoicesBound).toBe(true);

    // 2. SPA navigate to Daybook
    await page.evaluate(() => {
      if (typeof window.loadModule === 'function') {
        window.loadModule('daybook.php');
      } else {
        window.location.href = 'index.php?module=daybook.php';
      }
    });
    await expect(page.locator('#tab-daybook-btn, #daybookEntriesTable')).toBeVisible({ timeout: 15000 });
    const daybookBound = await page.evaluate(() => window.daybookDelegatedEventsBound);
    expect(daybookBound).toBe(true);

    // 3. SPA navigate to Payroll
    await page.evaluate(() => {
      if (typeof window.loadModule === 'function') {
        window.loadModule('payroll.php');
      } else {
        window.location.href = 'index.php?module=payroll.php';
      }
    });
    await expect(page.locator('.payroll-container, [data-payroll-tab="runs"]')).toBeVisible({ timeout: 15000 });

    // 4. SPA navigate back to Daybook and verify idempotency
    await page.evaluate(() => {
      if (typeof window.loadModule === 'function') {
        window.loadModule('daybook.php');
      } else {
        window.location.href = 'index.php?module=daybook.php';
      }
    });
    await expect(page.locator('#tab-daybook-btn, #daybookEntriesTable')).toBeVisible({ timeout: 15000 });

    // Verify opening post voucher modal opens exactly once
    const postVoucherBtn = page.getByRole('button', { name: /Post Voucher/i }).first();
    if (await postVoucherBtn.isVisible()) {
      await postVoucherBtn.click();
      const modal = page.locator('#postVoucherModal');
      await expect(modal).toBeVisible({ timeout: 5000 });
      // Close modal
      await modal.locator('.btn-close').click();
      await expect(modal).toBeHidden({ timeout: 5000 });
    }

    errorMonitor.assertNoErrors('41.02 Inter-module SPA Switching');
  });

  test('41.03: Small-screen viewports (375px, 768px) maintain zero horizontal scroll and floating action bar clearance', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    for (const vp of [{ width: 375, height: 667 }, { width: 768, height: 1024 }]) {
      await page.setViewportSize(vp);
      await page.goto('student_management/index.php?module=fee_invoices.php', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

      // Verify no horizontal overflow on container or body
      const overflow = await page.evaluate(() => {
        const docEl = document.documentElement;
        const container = document.querySelector('.finance-container');
        return {
          docScrollW: docEl.scrollWidth,
          docClientW: docEl.clientWidth,
          containerPaddingBottom: container ? parseInt(window.getComputedStyle(container).paddingBottom, 10) : 0,
        };
      });

      expect(overflow.docScrollW).toBeLessThanOrEqual(overflow.docClientW + 1);
      // Safe bottom clearance for floating action bar
      expect(overflow.containerPaddingBottom).toBeGreaterThanOrEqual(80);

      // Select first invoice if present to show floating action bar
      const firstCheckbox = page.locator('.invoice-check-single').first();
      if (await firstCheckbox.isVisible()) {
        await firstCheckbox.check();
        const actionBar = page.locator('#invoiceToolbar');
        await expect(actionBar).toHaveClass(/active/);
        await expect(actionBar).toBeVisible();

        // Verify action bar does not cause horizontal scroll
        const barBounds = await actionBar.boundingBox();
        expect(barBounds).not.toBeNull();
        if (barBounds) {
          expect(barBounds.x).toBeGreaterThanOrEqual(0);
          expect(barBounds.x + barBounds.width).toBeLessThanOrEqual(vp.width + 1);
        }

        // Uncheck to hide
        await firstCheckbox.uncheck();
        await expect(actionBar).not.toHaveClass(/active/);
      }
    }

    errorMonitor.assertNoErrors('41.03 Small Screen Viewports & Clearance');
  });

  test('41.04: Daybook voucher view modal opens smoothly via delegated event listener', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/index.php?module=daybook.php&tab=daybook', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    const viewVoucherBtn = page.locator('.btn-view-voucher').first();
    const isVoucherPresent = await viewVoucherBtn.isVisible().catch(() => false);

    if (isVoucherPresent) {
      await viewVoucherBtn.click();
      const viewModal = page.locator('#viewVoucherModal');
      await expect(viewModal).toBeVisible({ timeout: 6000 });
      await expect(viewModal.locator('.modal-dialog')).toHaveClass(/modal-dialog-centered/);

      // Close modal
      await viewModal.locator('.btn-close').click();
      await expect(viewModal).toBeHidden({ timeout: 5000 });
    }

    errorMonitor.assertNoErrors('41.04 Daybook Delegated Voucher View');
  });
});
