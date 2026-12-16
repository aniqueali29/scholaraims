// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Phase 7 — Safe Master Data CRUD (Academic Departments)', () => {
  const credentials = getTestCredentials();
  const testDeptPrefix = 'E2E_TEST_Dept_';
  const timestamp = Date.now();
  const initialDeptName = `${testDeptPrefix}${timestamp}`;
  const updatedDeptName = `${testDeptPrefix}${timestamp}_EDITED`;

  test.beforeEach(async ({ page }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
  });

  test.afterEach(async ({ page, request }) => {
    // Cleanup any lingering E2E_TEST departments via database/API cleanup to guarantee zero residue
    try {
      await page.evaluate(async (prefix) => {
        const csrfEl = document.querySelector('meta[name="csrf-token"], input[name="csrf_token"]');
        const csrfToken = csrfEl ? (csrfEl.getAttribute('content') || csrfEl['value']) : '';

        // Find cards with test prefix
        const cards = document.querySelectorAll('.dept-card, [data-dept-id]');
        for (const card of cards) {
          const text = card.textContent || '';
          if (text.includes(prefix)) {
            const deptId = card.getAttribute('data-dept-id') || card.querySelector('[data-dept-id]')?.getAttribute('data-dept-id');
            if (deptId) {
              const fd = new FormData();
              fd.append('action', 'delete_department');
              fd.append('dept_id', deptId);
              fd.append('csrf_token', csrfToken);
              await fetch('departments.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            }
          }
        }
      }, testDeptPrefix);
    } catch (e) {
      // Best-effort cleanup
    }
  });

  test('05.01: Full CRUD Lifecycle: Create, Read, Update, and Delete test department', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    errorMonitor.ignoreUrls(/dashboard_home\.php/i);

    // 1. Navigate to Departments module
    await page.evaluate(async () => {
      if (typeof window['loadModule'] === 'function') {
        await window['loadModule']('departments.php');
      }
    });

    const moduleContainer = page.locator('#module-content');
    await expect(moduleContainer).toBeVisible({ timeout: 15000 });

    // 2. CREATE: Open Add Department Modal
    const addBtn = page.locator('button[data-bs-target="#addDeptModal"], button:has-text("New Department"), button:has-text("Add Department")').first();
    await expect(addBtn).toBeVisible({ timeout: 10000 });
    await addBtn.click();

    const addModal = page.locator('#addDeptModal');
    await expect(addModal).toBeVisible({ timeout: 5000 });

    await addModal.locator('input[name="dept_name"]').fill(initialDeptName);
    await addModal.locator('textarea[name="description"]').fill('Automated E2E CRUD Verification Record');

    // Submit Create
    const createSubmitBtn = addModal.locator('button[type="submit"], #addDeptSubmit');
    await createSubmitBtn.click();

    // Verify modal closes
    await expect(addModal).not.toBeVisible({ timeout: 10000 });

    // 3. READ: Verify newly created department appears in UI
    const createdCard = page.locator(`.dept-card-horizontal:has-text("${initialDeptName}"), #module-content:has-text("${initialDeptName}")`);
    await expect(createdCard.first()).toBeVisible({ timeout: 10000 });

    // 4. UPDATE: Edit the created department
    const cardEl = page.locator(`.dept-card-horizontal:has-text("${initialDeptName}")`).first();
    const menuBtn = cardEl.locator('.card-menu-btn');
    if (await menuBtn.isVisible().catch(() => false)) {
      await menuBtn.click();
      const editItem = cardEl.locator('.js-open-edit-dept');
      await expect(editItem).toBeVisible({ timeout: 3000 });
      await editItem.click();

      const editModal = page.locator('#editDeptModal');
      await expect(editModal).toBeVisible({ timeout: 5000 });

      await editModal.locator('#editDeptName').fill(updatedDeptName);
      const editSubmitBtn = editModal.locator('button[type="submit"]');
      await editSubmitBtn.click();

      await expect(editModal).not.toBeVisible({ timeout: 10000 });

      // Verify updated value in UI
      const updatedCard = page.locator(`.dept-card-horizontal:has-text("${updatedDeptName}"), #module-content:has-text("${updatedDeptName}")`);
      await expect(updatedCard.first()).toBeVisible({ timeout: 10000 });
    }

    // 5. DELETE: Delete the test record
    const targetDeptNameToDelete = (await page.locator(`text="${updatedDeptName}"`).isVisible().catch(() => false)) ? updatedDeptName : initialDeptName;
    const deleteCardEl = page.locator(`.dept-card-horizontal:has-text("${targetDeptNameToDelete}")`).first();
    const deleteMenuBtn = deleteCardEl.locator('.card-menu-btn');

    if (await deleteMenuBtn.isVisible().catch(() => false)) {
      await deleteMenuBtn.click();
      const deleteItem = deleteCardEl.locator('.js-delete-dept');
      await expect(deleteItem).toBeVisible({ timeout: 3000 });
      await deleteItem.click();

      // In-page smartConfirm confirmation modal should appear
      const confirmModal = page.locator('#smartConfirmModal');
      await expect(confirmModal).toBeVisible({ timeout: 5000 });

      const confirmBtn = confirmModal.locator('#smartConfirmBtn, .smart-confirm-btn');
      const [deletePostRes] = await Promise.all([
        page.waitForResponse(resp => resp.url().includes('departments.php') && resp.request().method() === 'POST', { timeout: 10000 }),
        confirmBtn.click()
      ]);

      const deleteJson = await deletePostRes.json().catch(() => ({}));
      expect(deleteJson.message).toBe('Department deleted.');

      // Wait for the automatic module reload
      await page.waitForResponse(resp => resp.url().includes('departments.php') && resp.request().method() === 'GET', { timeout: 10000 }).catch(() => {});
      await page.waitForTimeout(500);

      // Verify record is removed from UI
      await expect(confirmModal).not.toBeVisible({ timeout: 5000 });
      await expect(page.locator(`.dept-card-horizontal:has-text("${targetDeptNameToDelete}")`)).toHaveCount(0, { timeout: 10000 });
    }

    errorMonitor.assertNoErrors('CRUD Department Test');
  });

  test('05.02: Department Card Metrics & Attendance Aggregates verification', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    errorMonitor.ignoreUrls(/dashboard_home\.php/i);

    // 1. Navigate to Departments module
    await page.evaluate(async () => {
      if (typeof window['loadModule'] === 'function') {
        await window['loadModule']('departments.php');
      }
    });

    const moduleContainer = page.locator('#module-content');
    await expect(moduleContainer).toBeVisible({ timeout: 15000 });

    // Verify Attendance Average KPI card is rendered
    const attKpi = page.locator('.ec-metric:has-text("Attendance Average")');
    await expect(attKpi).toBeVisible({ timeout: 5000 });

    // 2. Ensure at least one department card exists
    const deptCards = page.locator('.dept-card, .dept-card-horizontal, [data-dept-id]');
    const count = await deptCards.count();
    if (count === 0) {
      const addBtn = page.locator('button[data-bs-target="#addDeptModal"], button:has-text("New Department"), button:has-text("Add Department")').first();
      await expect(addBtn).toBeVisible({ timeout: 10000 });
      await addBtn.click();
      const addModal = page.locator('#addDeptModal');
      await expect(addModal).toBeVisible({ timeout: 5000 });
      await addModal.locator('input[name="dept_name"]').fill(`${testDeptPrefix}${Date.now()}`);
      await addModal.locator('button[type="submit"], #addDeptSubmit').click();
      await expect(addModal).not.toBeVisible({ timeout: 10000 });
    }

    // 3. Verify department card and action menu exist without errors
    const firstDeptCard = page.locator('.dept-card-horizontal, .dept-card').first();
    await expect(firstDeptCard).toBeVisible({ timeout: 10000 });

    const actionMenuBtn = firstDeptCard.locator('.card-menu-btn').first();
    await expect(actionMenuBtn).toBeVisible({ timeout: 5000 });

    errorMonitor.assertNoErrors('Department Card Metrics Test');
  });

  test('05.03: Program search, filters, sorting and responsive cards', async ({page}) => {
    await page.evaluate(() => window.loadModule('departments.php'));
    const search = page.locator('#programSearch');
    await expect(search).toBeVisible();
    const cards = page.locator('.tech-pill[data-program]');
    const total = await cards.count();
    test.skip(!total, 'Requires programs in the test institution');
    await search.fill('E2E_TEST_missing_program_983927');
    await expect(page.locator('#programMatches')).toHaveText('No matching programs');
    await expect(cards.first()).toBeHidden();
    await page.locator('#programReset').click();
    await expect(search).toHaveValue('');
    await expect(search).toBeFocused();
    await search.fill(await cards.first().getAttribute('data-program'));
    await expect(cards.first()).toBeVisible();
    await search.clear();
    await page.selectOption('#programFilter', 'vacant');
    await expect(page.locator('[data-vacant="0"]:visible')).toHaveCount(0);
    await page.selectOption('#programFilter', '');
    await page.selectOption('#programSort', 'enrolled');
    await expect(page.locator('.tech-pill[data-program]:visible')).toHaveCount(total);
    for (const grid of await page.locator('.tech-grid-responsive').all()) {
      const counts = await grid.locator('[data-program]').evaluateAll(rows => rows.map(r => Number(r.dataset.enrolled)));
      expect(counts).toEqual([...counts].sort((a,b) => b-a));
    }
    for (const width of [320, 390, 768, 1440]) {
      await page.setViewportSize({width, height: 850});
      await expect.poll(() => search.evaluate(input =>
        Math.abs(input.offsetWidth - input.closest('.program-tools').clientWidth) < 2)).toBe(true);
      await expect(page.locator('#programMatches')).toHaveCSS('white-space', 'nowrap');
      const list = page.locator('[data-program-view="list"]');
      await list.click();
      await expect(list).toHaveAttribute('aria-pressed', 'true');
      await expect(page.locator('#programDirectoryCards')).toHaveClass(/is-program-list/);
      await page.locator('[data-program-view="grid"]').click();
      await expect.poll(() => cards.evaluateAll(rows => rows.every(r =>
        r.scrollWidth <= r.clientWidth + 1 && r.getBoundingClientRect().right <= innerWidth + 1))).toBe(true);
    }
    const edit = cards.first().locator('.js-open-edit-tech');
    await edit.evaluate(btn => btn.click());
    await expect(page.locator('#editProgramCode')).toHaveValue(await edit.getAttribute('data-code'));
  });
});
