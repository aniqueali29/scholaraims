// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Audit logs classification and access', () => {
  const credentials = getTestCredentials();

  test('admin sees separated activity and authentication views', async ({ page }) => {
    test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin credentials are not configured');
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));

    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
    await page.waitForURL(/(dashboard|student_management)/, { timeout: 15000 }).catch(() => {});
    await page.goto('student_management/audit_logs.php', { waitUntil: 'domcontentloaded' });

    await expect(page.getByRole('tab', { name: 'All Activity' })).toBeVisible();
    await expect(page.getByRole('tab', { name: 'Admin Activity' })).toHaveAttribute('aria-selected', 'true');
    await expect(page.getByRole('tab', { name: 'Staff & User Activity' })).toBeVisible();
    await expect(page.getByRole('tab', { name: 'Student Activity' })).toBeVisible();
    await expect(page.getByRole('tab', { name: 'Login History' })).toBeVisible();
    await expect(page.getByText('Student actions', { exact: true })).toBeVisible();
    await expect(page.getByText('Failed logins', { exact: true })).toBeVisible();
    await expect(page.locator('input[name="date_from"]')).toBeVisible();
    await expect(page.locator('input[name="date_to"]')).toBeVisible();
    await expect(page.locator('select[name="module"]')).toBeVisible();
    await expect(page.locator('select[name="outcome"]')).toBeVisible();
    await expect(page.locator('select[name="action_filter"] optgroup').first()).toHaveAttribute('label', /\S+/);
    await page.locator('select[name="outcome"]').selectOption('success');
    await page.getByRole('button', { name: 'Apply' }).click();
    await expect(page.locator('select[name="outcome"]')).toHaveValue('success');
    await expect(page.getByRole('link', { name: 'Clear' })).toBeVisible();
    await page.getByRole('link', { name: 'Clear' }).click();
    await expect(page).not.toHaveURL(/outcome=/);
    await page.waitForLoadState('domcontentloaded');
    await expect(page.locator('.audit-refresh-status')).toContainText(/Last refreshed \d{2}:\d{2} (AM|PM) \S+/);
    await page.setViewportSize({ width: 390, height: 844 });
    const mobileTable = page.locator('.audit-data-table');
    await expect(mobileTable).toHaveCSS('display', 'block');
    expect(await page.locator('.audit-table-scroll').evaluate((element) => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    await expect(page.locator('.audit-data-table tbody td[data-label="Account"]').first()).toBeVisible();
    await page.setViewportSize({ width: 1280, height: 900 });

    await page.getByRole('button', { name: 'Export', exact: true }).click();
    const pdfPreviewPromise = page.waitForEvent('popup');
    await page.getByRole('button', { name: 'Export with PDF' }).click();
    const pdfPreview = await pdfPreviewPromise;
    await pdfPreview.waitForLoadState('domcontentloaded');
    await expect(pdfPreview).toHaveURL(/\/preview\?.*source=audit_logs.*doc_type=pdf/);
    await expect(pdfPreview.getByRole('heading', { name: 'Administrator Audit Events' })).toBeVisible();
    await expect(pdfPreview.locator('.invoice-report-table thead th')).toHaveCount(9);
    await expect(pdfPreview.getByRole('columnheader', { name: 'Actor / Account / Role' })).toBeVisible();
    await expect(pdfPreview.getByRole('columnheader', { name: 'Masked Identifier' })).toHaveCount(0);
    await expect(pdfPreview.getByRole('columnheader', { name: 'Request ID' })).toHaveCount(0);
    await pdfPreview.close();

    await page.getByRole('button', { name: 'Export', exact: true }).click();
    const previewPromise = page.waitForEvent('popup');
    await page.getByRole('button', { name: 'Export with CSV' }).click();
    const preview = await previewPromise;
    await preview.waitForLoadState('domcontentloaded');
    await expect(preview).toHaveURL(/\/preview\?.*source=audit_logs.*doc_type=csv/);
    await expect(preview.getByRole('heading', { name: 'Administrator Audit Events' })).toBeVisible();
    await expect(preview.getByRole('columnheader', { name: 'Masked Identifier' })).toBeVisible();
    const downloadPromise = preview.waitForEvent('download');
    await preview.getByRole('button', { name: 'Download .CSV' }).click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toMatch(/^audit-admin-\d{8}-\d{6}\.csv$/);
    const exportPath = await download.path();
    const exportCsv = fs.readFileSync(exportPath, 'utf8');
    expect(exportCsv).toContain('Masked Identifier');
    expect(exportCsv).not.toContain(credentials.admin.email);
    await preview.close();
    const firstIdentifier = (await page.locator('.audit-data-table .audit-email').first().textContent() || '').trim();
    expect(firstIdentifier).toContain('@');
    expect(firstIdentifier).not.toContain('***');
    const detailsButton = page.getByRole('button', { name: 'View details' }).first();
    await expect(detailsButton).toBeVisible();
    await detailsButton.click();
    const detailsDialog = page.getByRole('dialog', { name: 'Event details' });
    await expect(detailsDialog).toBeVisible();
    await expect(detailsDialog.getByText(firstIdentifier, { exact: true })).toBeVisible();
    await expect(detailsDialog.getByText('Request ID', { exact: true })).toBeVisible();
    await detailsDialog.getByRole('button', { name: 'Close event details' }).click();
    await expect(detailsDialog).toBeHidden();

    await page.getByRole('tab', { name: 'All Activity' }).click();
    await expect(page.getByRole('tab', { name: 'All Activity' })).toHaveAttribute('aria-selected', 'true');

    await page.getByRole('tab', { name: 'Login History' }).click();
    await expect(page.locator('select[name="actor_filter"]')).toBeVisible();
    await expect(page.locator('select[name="module"]')).toHaveCount(0);
    await expect(page.locator('select[name="actor_filter"] option[value="unknown"]')).toHaveText('Unknown Attempts');
    await expect(page.locator('th', { hasText: 'EVENT / REASON' })).toBeVisible();
    await expect(page.locator('.audit-data-table .audit-email', { hasText: credentials.admin.email }).first()).toBeVisible();
    await page.locator('select[name="actor_filter"]').selectOption('students');
    await page.getByRole('button', { name: 'Apply' }).click();
    await expect(page.locator('select[name="actor_filter"]')).toHaveValue('students');
    expect(errors).toEqual([]);
  });

  test('accountant cannot access institution-wide security trails', async ({ page }) => {
    test.skip(!credentials.accountant.email || !credentials.accountant.password, 'Accountant credentials are not configured');
    await new AuthHelper(page).login(credentials.accountant.email, credentials.accountant.password);
    await page.goto('student_management/audit_logs.php', { waitUntil: 'domcontentloaded' });
    // The shell may redirect to the first permitted module. Check the actual data endpoint too.
    const denied = await page.request.get('student_management/audit_logs.php?ajax=1', { maxRedirects: 0 });
    expect(denied.status()).toBe(403);
    expect(await denied.text()).toMatch(/access denied|do not have (?:permission|access)/i);
    await expect(page.getByRole('tab', { name: 'All Activity' })).toHaveCount(0);
    await expect(page.getByRole('tab', { name: 'Admin Activity' })).toHaveCount(0);
    const previewResponse = await page.goto('student_management/preview.php?source=audit_logs&doc_type=csv&tab=admin', { waitUntil: 'domcontentloaded' });
    expect(previewResponse?.status()).toBe(403);
    await expect(page.getByText(/access denied/i)).toBeVisible();
  });
});
