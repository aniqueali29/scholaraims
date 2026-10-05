// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Email Center', () => {
  const credentials = getTestCredentials();

  test.beforeEach(async ({ page }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
    await page.goto('student_management/email_center.php', { waitUntil: 'domcontentloaded' });
  });

  test('renders email activity filter tabs and metrics', async ({ page }) => {
    await expect(page.locator('.email-center')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Email Center' })).toBeVisible();

    const allTab = page.locator('.ec-tab[data-ec-status-filter=""]');
    const failedTab = page.locator('.ec-tab[data-ec-status-filter="failed"]');
    const sentTab = page.locator('.ec-tab[data-ec-status-filter="sent"]');
    const pendingTab = page.locator('.ec-tab[data-ec-status-filter="pending"]');

    await expect(page.locator('.ec-metric')).toHaveCount(4);
    await expect(page.locator('#ecTestSettingsBtn')).toHaveCount(0);
    await expect(page.locator('#ecMetricTotal')).toHaveText(/^\d+$/);
    await expect(page.locator('#ecMetricSent')).toHaveText(/^\d+$/);
    await expect(page.locator('#ecMetricFailed')).toHaveText(/^\d+$/);
    await expect(page.locator('#ecMetricQueued')).toHaveText(/^\d+$/);
    await expect(page.locator('#ecRecordsList')).not.toContainText('Loading records...');
    if (await page.locator('#ecRecordsList thead').count()) {
      await expect(page.locator('#ecRecordsList thead')).toContainText('Created');
      await expect(page.locator('#ecRecordsList thead')).toContainText('Processed');
    }

    await expect(allTab).toHaveClass(/active/);
    await expect(allTab).toHaveAttribute('aria-selected', 'true');

    await failedTab.click();
    await expect(failedTab).toHaveClass(/active/);
    await expect(failedTab).toHaveAttribute('aria-selected', 'true');
    await expect(allTab).not.toHaveClass(/active/);
    for (const status of await page.locator('#ecRecordsList .ec-status').allTextContents()) {
      expect(['failed', 'bounced', 'dead_letter', 'uncertain']).toContain(status.trim().toLowerCase());
    }

    await pendingTab.click();
    await expect(pendingTab).toHaveClass(/active/);
    await expect(pendingTab).toHaveAttribute('aria-selected', 'true');
    await expect(failedTab).not.toHaveClass(/active/);
    for (const status of await page.locator('#ecRecordsList .ec-status').allTextContents()) {
      expect(['pending', 'processing', 'queued']).toContain(status.trim().toLowerCase());
    }

    await sentTab.click();
    await expect(sentTab).toHaveClass(/active/);
    await expect(sentTab).toHaveAttribute('aria-selected', 'true');
    for (const status of await page.locator('#ecRecordsList .ec-status').allTextContents()) {
      expect(['sent', 'provider_accepted', 'delivered']).toContain(status.trim().toLowerCase());
    }
  });

  test('SMS monitor uses immutable Email Center-style history controls', async ({ page }) => {
    await page.goto('student_management/sms_debug.php', { waitUntil: 'domcontentloaded' });

    await expect(page.locator('.sms-debug-wrapper.email-center')).toBeVisible();
    await expect(page.locator('.sms-debug-wrapper .ec-metric')).toHaveCount(4);
    await expect(page.locator('[data-sms-status-filter=""]')).toHaveClass(/active/);
    await expect(page.locator('#smsPageSize')).toBeVisible();
    await expect(page.locator('#smsRefreshRecords')).toBeVisible();
    await expect(page.locator('#selectAllSms, .sms-row-check, #btnDeleteSelected')).toHaveCount(0);
    if (await page.locator('#smsQueueTable thead').count()) {
      await expect(page.locator('#smsQueueTable thead')).toContainText('Type');
      await expect(page.locator('#smsQueueTable thead')).toContainText('Recipient / Item');
      await expect(page.locator('#smsQueueTable thead')).toContainText('Subject / Value');
      await expect(page.locator('#smsQueueTable thead')).toContainText('Created');
      await expect(page.locator('#smsQueueTable thead')).toContainText('Processed');
      await expect(page.locator('#smsQueueTable thead')).not.toContainText('Phone');
    }
  });

  test('pretty URL loads Email Center content through the SPA', async ({ page }) => {
    await page.goto('email-center', { waitUntil: 'domcontentloaded' });

    await expect(page.locator('.email-center')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Email Center' })).toBeVisible();
    await expect(page.getByText('Unknown email center action.')).toHaveCount(0);
  });

});

test('Email Center retry remains single-flight after repeated SPA script loads', async ({ page }) => {
  await page.setContent(`
    <div class="email-center" data-csrf="test-token">
      <button type="button" id="ecRetryFailedBtn">Retry Failed</button>
      <button type="button" id="ecProcessQueueBtn">Send Pending</button>
      <strong id="ecMetricTotal">0</strong>
      <strong id="ecMetricSent">0</strong>
      <strong id="ecMetricFailed">0</strong>
      <strong id="ecMetricQueued">0</strong>
      <input id="ecRecordSearch">
      <select id="ecPageSize"><option value="10">10</option></select>
      <button type="button" id="ecRefreshRecords">Refresh</button>
      <div id="ecRecordsList"></div>
    </div>
  `);

  await page.evaluate(() => {
    window.__emailCenterRetryRequests = 0;
    window.showToast = () => {};
    window.fetch = async (url, options = {}) => {
      if (options.method === 'POST') {
        window.__emailCenterRetryRequests++;
        await new Promise(resolve => setTimeout(resolve, 250));
        return { json: async () => ({ success: true, message: 'Retry request accepted.' }) };
      }
      if (String(url).includes('action=overview')) {
        return { json: async () => ({ success: true, lifecycle: { failed: 1, pending: 0, delivered: 0 } }) };
      }
      return {
        json: async () => ({
          success: true,
          activity: [],
          pagination: { total: 0, total_pages: 1, page: 1 }
        })
      };
    };
  });

  const emailCenterScript = path.resolve(__dirname, '../../../student_management/assets/js/email_center.js');
  for (let load = 0; load < 3; load++) {
    await page.addScriptTag({ path: emailCenterScript });
  }

  await page.locator('#ecRetryFailedBtn').click({ clickCount: 2, delay: 10 });
  await expect.poll(() => page.evaluate(() => window.__emailCenterRetryRequests)).toBe(1);
  await page.waitForTimeout(350);
  expect(await page.evaluate(() => window.__emailCenterRetryRequests)).toBe(1);
});
