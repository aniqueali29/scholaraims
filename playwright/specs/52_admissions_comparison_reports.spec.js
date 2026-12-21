// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

async function openReports(page, query = '') {
  const suffix = query ? `&${query}` : '';
  await page.goto(`student_management/index.php?module=admission_reports.php${suffix}`, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.admission-report-tabs')).toBeVisible({ timeout: 15000 });
}

test.describe('AR-G4/G5 - Admissions Comparison Reports UI and exports', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('52.01: report tabs separate form activity from actual admissions through SPA navigation', async ({ page }) => {
    await openReports(page);
    await expect(page.locator('.admission-report-tab.active')).toContainText('Form Vouchers');
    await expect(page.getByRole('region', { name: 'Form voucher scope' })).toContainText('Form voucher activity');
    await expect(page.locator('.funnel-context')).toContainText('promotions excluded');
    await expect(page.locator('.funnel-context')).toBeVisible();
    await expect(page.locator('.funnel-filter-panel')).toBeVisible();
    await expect(page.locator('.funnel-summary .comparison-summary-item')).toHaveCount(6);
    await expect(page.locator('.funnel-table-panel')).toHaveCount(2);
    await expect(page.getByText('Actionable Leads / Recent Vouchers')).toHaveCount(0);
    for (const heading of ['Form Voucher Status Summary', 'Form Sales by Program']) {
      const wrapper = page.locator('.funnel-table-panel').filter({ hasText: heading }).locator('.table-responsive');
      const overflow = await wrapper.evaluate(element => element.scrollWidth - element.clientWidth);
      expect(overflow).toBeLessThanOrEqual(1);
    }

    const comparisonResponse = page.waitForResponse(response => response.url().includes('admission_reports.php') && response.url().includes('report_view=comparison'));
    await page.getByRole('link', { name: 'Confirmed Admissions' }).click();
    await comparisonResponse;

    await expect(page.locator('.admission-report-tab.active')).toContainText('Confirmed Admissions');
    await expect(page.locator('#admissionsComparisonFilters')).toBeVisible();
    await expect(page.locator('.comparison-context')).toContainText('First Year and direct-entry admissions per session');
    await expect(page.locator('.comparison-context')).toContainText('2025-2026');
    await expect(page.locator('.comparison-context')).toContainText('2026-2027');
    await expect(page.locator('.comparison-table')).toBeVisible();
    await new AuthHelper(page).assertNoPhpErrors();
  });

  test('52.02: full-session mode renders reconciled totals and invalid comparisons fail visibly', async ({ page }) => {
    await openReports(page, 'report_view=comparison');
    const form = page.locator('#admissionsComparisonFilters');
    await form.locator('[name="current_session_id"]').selectOption({ label: '2026-2027 (Active)' });
    await form.locator('[name="comparison_session_id"]').selectOption({ label: '2025-2026' });
    await form.locator('[name="mode"]').selectOption('full_session');
    await expect(form.locator('[name="as_of_date"]')).toBeDisabled();

    const fullResponse = page.waitForResponse(response => response.url().includes('admission_reports.php') && response.url().includes('mode=full_session'));
    await form.getByRole('button', { name: 'Apply' }).click();
    await fullResponse;
    const previousTotal = (await page.locator('.comparison-summary-item').nth(0).locator('strong').innerText()).trim();
    const currentTotal = (await page.locator('.comparison-summary-item').nth(1).locator('strong').innerText()).trim();
    expect(Number(previousTotal.replace(/,/g, ''))).toBeGreaterThan(0);
    expect(Number(currentTotal.replace(/,/g, ''))).toBeGreaterThan(0);
    await expect(page.locator('.comparison-context')).toContainText(/Through 30[- ]Jun[- ]2026/);
    await expect(page.locator('.comparison-context')).toContainText(/Through \d{2}[- ]\w{3}[- ]2026/);
    await expect(page.locator('.comparison-table-heading')).toContainText('Completed prior session vs current intake to date');
    await expect(page.locator('.comparison-table tbody tr:not(.comparison-subtotal)')).toHaveCount(22);
    await expect(page.locator('.comparison-table tfoot')).toContainText(previousTotal);
    await expect(page.locator('.comparison-table tfoot')).toContainText(currentTotal);

    await page.locator('[name="admission_type"]').selectOption('transfer');
    const emptyResponse = page.waitForResponse(response => response.url().includes('admission_reports.php') && response.url().includes('admission_type=transfer'));
    await page.getByRole('button', { name: 'Apply' }).click();
    await emptyResponse;
    await expect(page.locator('.comparison-empty-note')).toBeVisible();
    await expect(page.locator('.comparison-table tbody tr:not(.comparison-subtotal)')).toHaveCount(22);

    const currentSession = await page.locator('[name="current_session_id"]').inputValue();
    await page.locator('[name="comparison_session_id"]').selectOption(currentSession);
    const invalidResponse = page.waitForResponse(response => response.url().includes('admission_reports.php') && response.url().includes('comparison_session_id=' + currentSession));
    await page.getByRole('button', { name: 'Apply' }).click();
    await invalidResponse;
    await expect(page.locator('[data-comparison-validation-error]')).toContainText('earlier comparison academic session');
  });

  test('52.03: comparison controls and table remain contained on a smaller viewport', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await openReports(page, 'report_view=comparison&mode=full_session');
    const layout = await page.evaluate(() => {
      const wrapper = document.querySelector('.comparison-table-panel .table-responsive');
      const table = document.querySelector('.comparison-table');
      const filterGrid = document.querySelector('.comparison-filter-grid');
      return {
        pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        overflowX: wrapper ? getComputedStyle(wrapper).overflowX : '',
        wrapperWidth: wrapper?.clientWidth || 0,
        tableWidth: table?.scrollWidth || 0,
        filterColumns: filterGrid ? getComputedStyle(filterGrid).gridTemplateColumns.split(' ').length : 0,
      };
    });
    expect(layout.pageOverflow).toBeLessThanOrEqual(1);
    expect(layout.overflowX).toBe('auto');
    expect(layout.tableWidth).toBeGreaterThan(layout.wrapperWidth);
    expect(layout.filterColumns).toBe(1);
    await expect(page.locator('.comparison-summary')).toBeVisible();
    await new AuthHelper(page).assertNoPhpErrors();
  });

  test('52.04: CSV and print previews preserve comparison totals and report context', async ({ page }) => {
    await openReports(page, 'report_view=comparison&mode=full_session');
    const form = page.locator('#admissionsComparisonFilters');
    await form.locator('[name="current_session_id"]').selectOption({ label: '2026-2027 (Active)' });
    await form.locator('[name="comparison_session_id"]').selectOption({ label: '2025-2026' });
    await form.locator('[name="mode"]').selectOption('full_session');
    const fullResponse = page.waitForResponse(response => response.url().includes('admission_reports.php') && response.url().includes('mode=full_session'));
    await form.getByRole('button', { name: 'Apply' }).click();
    await fullResponse;
    const previousTotal = (await page.locator('.comparison-summary-item').nth(0).locator('strong').innerText()).trim();
    const currentTotal = (await page.locator('.comparison-summary-item').nth(1).locator('strong').innerText()).trim();

    await page.getByRole('button', { name: 'Export' }).click();
    const csvHref = await page.getByRole('link', { name: 'CSV Preview' }).getAttribute('href');
    const pdfHref = await page.getByRole('link', { name: 'PDF Preview' }).getAttribute('href');
    expect(csvHref).toContain('source=admissions_comparison');
    expect(csvHref).toContain('doc_type=csv');
    expect(pdfHref).toContain('doc_type=pdf');
    const csvUrl = new URL(csvHref, page.url()).href;
    const pdfUrl = new URL(pdfHref, page.url()).href;

    await page.goto(csvUrl);
    await expect(page.locator('#csvPreviewTable thead')).toContainText('Previous Cutoff');
    await expect(page.locator('#csvPreviewTable tbody tr').last()).toContainText('Overall total');
    await expect(page.locator('#csvPreviewTable tbody tr').last()).toContainText(previousTotal);
    await expect(page.locator('#csvPreviewTable tbody tr').last()).toContainText(currentTotal);
    const downloadPromise = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Download .CSV' }).click();
    const download = await downloadPromise;
    const csv = fs.readFileSync(await download.path(), 'utf8');
    expect(csv.charCodeAt(0)).toBe(0xFEFF);
    expect(csv.replace(/\r\n/g, '')).not.toContain('\n');
    for (const line of csv.slice(1).split('\r\n')) {
      expect(line).toMatch(/^"(?:[^"]|"")*"(?:,"(?:[^"]|"")*")*$/);
    }

    await page.goto(pdfUrl);
    await expect(page.locator('.report-detail-grid')).toContainText('Count Basis');
    await expect(page.locator('.invoice-report-table thead')).not.toContainText('Row Type');
    await expect(page.locator('.invoice-report-table thead')).toContainText('Previous (25-26)');
    await expect(page.locator('.invoice-report-table thead')).toContainText('Current (26-27)');
    await expect(page.locator('.invoice-report-table tbody tr').last()).toContainText('Overall total');
    await expect(page.locator('.invoice-report-table .report-overall-total')).toContainText('Overall total');
    await expect(page.locator('.report-signatures')).toContainText('Principal / Authorized Signatory');
    await page.emulateMedia({ media: 'print' });
    const pdfBuffer = await page.pdf({
      format: 'A4',
      landscape: true,
      preferCSSPageSize: true,
      printBackground: true,
    });
    const pdfPageCount = (pdfBuffer.toString('latin1').match(/\/Type\s*\/Page\b/g) || []).length;
    expect(pdfPageCount).toBe(1);
    await new AuthHelper(page).assertNoPhpErrors();
  });

  test('52.05: single-session domicile-city report shows coverage and remains contained', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await openReports(page, 'report_view=comparison&report_mode=single');
    await expect(page.getByRole('link', { name: 'Single Session' })).toHaveClass(/active/);
    const form = page.locator('#admissionsComparisonFilters');
    await expect(form.locator('[name="session_id"]')).toBeVisible();
    await expect(form.locator('[name="comparison_session_id"]')).toHaveCount(0);
    await form.locator('[name="breakdown"]').selectOption('city');
    const cityResponse = page.waitForResponse(response => response.url().includes('admission_reports.php') && response.url().includes('breakdown=city'));
    await form.getByRole('button', { name: 'Apply' }).click();
    await cityResponse;

    await expect(page.locator('.city-coverage')).toBeVisible();
    await expect(page.locator('.city-coverage')).toContainText('Not Recorded');
    await expect(page.locator('#confirmedTableTitle')).toContainText('Domicile City Admissions');
    const total = (await page.locator('.comparison-table tfoot th').nth(1).innerText()).replace(/,/g, '').trim();
    const rowSum = await page.locator('.comparison-table tbody tr').evaluateAll(rows => rows.reduce((sum, row) => {
      const cells = row.querySelectorAll('td');
      return sum + Number((cells[1]?.textContent || '0').replace(/,/g, '').trim());
    }, 0));
    expect(rowSum).toBe(Number(total));
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1);

    await page.getByRole('button', { name: 'Export' }).click();
    const csvHref = await page.getByRole('link', { name: 'CSV Preview' }).getAttribute('href');
    const pdfHref = await page.getByRole('link', { name: 'PDF Preview' }).getAttribute('href');
    expect(csvHref).toContain('report_mode=single');
    expect(csvHref).toContain('breakdown=city');
    expect(pdfHref).toContain('doc_type=pdf');

    await page.goto(new URL(csvHref, page.url()).href);
    await expect(page.locator('#csvPreviewTable thead')).toContainText('Domicile City');
    await expect(page.locator('#csvPreviewTable tbody tr').last()).toContainText('Overall total');

    await page.goto(new URL(pdfHref, page.url()).href);
    await expect(page.locator('.report-detail-grid')).toContainText('City Data Coverage');
    await expect(page.locator('.invoice-report-table .report-overall-total')).toContainText('Overall total');
    await page.emulateMedia({ media: 'print' });
    const pdfBuffer = await page.pdf({ format: 'A4', landscape: true, preferCSSPageSize: true, printBackground: true });
    expect((pdfBuffer.toString('latin1').match(/\/Type\s*\/Page\b/g) || []).length).toBe(1);
    await new AuthHelper(page).assertNoPhpErrors();
  });

  test('52.06: admission workflow reconciles stages, actions, and exports', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await openReports(page, 'report_view=workflow');
    await expect(page.locator('.admission-report-tab.active')).toContainText('Admission Workflow');
    await expect(page.locator('#admissionWorkflowFilters')).toBeVisible();
    await expect(page.locator('.workflow-stage-summary')).toHaveCount(4);
    await expect(page.locator('.workflow-history-note')).toContainText(/Stage duration is unavailable|Status history/i);

    const stageCards = page.locator('.workflow-stage-summary');
    let selectedCard = null;
    let selectedCount = 0;
    for (let index = 0; index < await stageCards.count(); index++) {
      const count = Number((await stageCards.nth(index).locator('strong').innerText()).replace(/,/g, ''));
      if (count > 0) {
        selectedCard = stageCards.nth(index);
        selectedCount = count;
        break;
      }
    }
    expect(selectedCard).not.toBeNull();
    const stageResponse = page.waitForResponse(response => response.url().includes('admission_reports.php') && response.url().includes('report_view=workflow') && response.url().includes('stage='));
    await selectedCard.click();
    await stageResponse;
    await expect(page.locator('.workflow-table tbody tr')).toHaveCount(selectedCount);

    const firstAction = page.locator('.workflow-table tbody tr a[data-module]').first();
    const actionHref = await firstAction.getAttribute('href');
    expect(actionHref).toContain('context=admission');
    expect(actionHref).toContain('admission_queue=');
    expect(actionHref).toContain('search_roll=');

    const layout = await page.evaluate(() => {
      const wrapper = document.querySelector('.workflow-table-panel .table-responsive');
      const filterGrid = document.querySelector('.workflow-filter-grid');
      const searchLabel = document.querySelector('.workflow-search-field label')?.getBoundingClientRect();
      const searchInput = document.querySelector('.workflow-search-field input')?.getBoundingClientRect();
      return {
        pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        overflowX: wrapper ? getComputedStyle(wrapper).overflowX : '',
        filterColumns: filterGrid ? getComputedStyle(filterGrid).gridTemplateColumns.split(' ').length : 0,
        searchLabelAboveInput: !!searchLabel && !!searchInput && searchLabel.bottom <= searchInput.top,
        searchInputContained: !!searchInput && searchInput.right <= document.documentElement.clientWidth,
      };
    });
    expect(layout.pageOverflow).toBeLessThanOrEqual(1);
    expect(layout.overflowX).toBe('auto');
    expect(layout.filterColumns).toBe(1);
    expect(layout.searchLabelAboveInput).toBe(true);
    expect(layout.searchInputContained).toBe(true);

    await page.getByRole('button', { name: 'Export' }).click();
    const csvHref = await page.getByRole('link', { name: 'CSV Preview' }).getAttribute('href');
    const pdfHref = await page.getByRole('link', { name: 'PDF Preview' }).getAttribute('href');
    expect(csvHref).toContain('source=admission_workflow');
    expect(csvHref).toContain('doc_type=csv');
    expect(pdfHref).toContain('doc_type=pdf');

    await page.goto(new URL(csvHref, page.url()).href);
    await expect(page.locator('#csvPreviewTable thead')).toContainText('Current Stage');
    await expect(page.locator('#csvPreviewTable tbody tr')).toHaveCount(selectedCount);

    await page.goto(new URL(pdfHref, page.url()).href);
    await expect(page.locator('.report-detail-grid')).toContainText('History Coverage');
    await expect(page.locator('.invoice-report-table tbody tr')).toHaveCount(selectedCount);
    await new AuthHelper(page).assertNoPhpErrors();
  });
});
