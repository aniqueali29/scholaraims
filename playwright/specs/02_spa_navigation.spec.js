// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Phase 3 — SPA Navigation & Module Integrity', () => {
  const credentials = getTestCredentials();

  test.beforeEach(async ({ page }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
  });

  const modulesToTest = [
    { name: 'Dashboard', file: 'dashboard_home.php', expectedSelector: '#module-content, .dashboard-container, .card' },
    { name: 'Students', file: 'students.php', expectedSelector: '#module-content, table, .table-responsive, .student-card' },
    { name: 'Alumni Directory', file: 'alumni.php', expectedSelector: '#alumniPage, .alumni-directory-card' },
    { name: 'Admissions', file: 'student_admissions.php', expectedSelector: '#module-content, form, .admission-form, .card' },
    { name: 'Fees Management', file: 'fees.php', expectedSelector: '#module-content, .nav-tabs, #feesTab, .card' },
    { name: 'Fee Invoices', file: 'fee_invoices.php', expectedSelector: '#module-content, table, .invoice-table, .card' },
    { name: 'Subject Attendance', file: 'attendance.php', expectedSelector: '#module-content, .attendance-wrapper, form, .card' },
    { name: 'Attendance Records', file: 'attendance_records.php', expectedSelector: '#module-content, table, .card' },
    { name: 'Timetables', file: 'timetables.php', expectedSelector: '#module-content, .timetable-grid, .card, form' },
    { name: 'Subjects', file: 'subjects.php', expectedSelector: '#module-content, table, .subject-card, .card' },
    { name: 'Departments', file: 'departments.php', expectedSelector: '#module-content, .dept-card, .department-grid, .card' },
    { name: 'Assignments', file: 'homework.php', expectedSelector: '#module-content, .homework-card, table, .card' },
    { name: 'Quizzes', file: 'quizzes.php', expectedSelector: '#module-content, .quiz-card, table, .card' },
    { name: 'Internal Assessments', file: 'academic_policies.php?workspace=assessments', expectedSelector: '#gradingTabs, #schemesContainer' },
    { name: 'Performance', file: 'performance.php', expectedSelector: '#module-content, .performance-container, table, .card' },
    { name: 'Library', file: 'library_books.php', expectedSelector: '#module-content, table, .book-card, .card' },
    { name: 'Staff Management', file: 'settings/staff_management.php', expectedSelector: '#module-content, table, .staff-card, .card' },
    { name: 'Institution Profile', file: 'institution_profile.php', expectedSelector: '#module-content, form, .institution-form, .card' },
    { name: 'License Status', file: 'license_status.php', expectedSelector: '#module-content, .license-status, .card' },
  ];

  for (const mod of modulesToTest) {
    test(`02.SPA: Navigate to ${mod.name} (${mod.file})`, async ({ page }) => {
      const auth = new AuthHelper(page);
      const errorMonitor = new ErrorMonitor(page);

      // Wait for the initial dashboard before asking the router to reload it.
      if (mod.file === 'dashboard_home.php') {
        await expect(page.locator('#module-content .db-wrap')).toBeVisible({ timeout: 15000 });
      }
      // Trigger SPA module navigation
      const navSuccess = await page.evaluate(async (targetModule) => {
        if (typeof window['loadModule'] === 'function') {
          await new Promise((resolve) => {
            const timeout = window.setTimeout(resolve, 20000);
            window.addEventListener('scholaraims:module-loaded', () => {
              window.clearTimeout(timeout);
              resolve();
            }, { once: true });
            window['loadModule'](targetModule);
          });
          return true;
        } else {
          // Find and click matching sidebar link
          const link = document.querySelector(`a[data-module="${targetModule}"], a[href*="${targetModule}"]`);
          if (link) {
            link.click();
            return true;
          }
          return false;
        }
      }, mod.file);

      if (!navSuccess) {
        // Direct route fallback if not found in current sidebar role
        await page.goto(`student_management/${mod.file}`, { waitUntil: 'domcontentloaded' });
      }

      // Wait for module container content to render
      const container = page.locator('#module-content');
      await expect(container).toBeVisible({ timeout: 15000 });

      // Wait until loading indicator finishes
      await page.waitForFunction(() => {
        const topLoader = document.getElementById('top-loader');
        return !topLoader || topLoader.style.display === 'none' || !topLoader.classList.contains('active');
      }, { timeout: 10000 }).catch(() => {});

      // Verify non-blank SPA state: Container must contain text and HTML elements
      const containerHtml = await container.innerHTML();
      expect(containerHtml.trim().length).toBeGreaterThan(15);
      expect(containerHtml).not.toContain('Module Load Error');

      // Verify representative element selector
      const targetElement = page.locator(mod.expectedSelector);
      await expect(targetElement.first()).toBeVisible({ timeout: 10000 });

      if (mod.name === 'Assessment Setup') {
        await expect(page.locator('#schemesContainer .spinner-border')).toHaveCount(0, { timeout: 10000 });
        await expect(page.locator('#schemesContainer')).not.toContainText('Loading brilliant schemes...');
      }

      // Verify zero PHP fatal errors, warnings, notices in DOM
      await auth.assertNoPhpErrors();

      // Verify zero console errors or failed assets
      errorMonitor.assertNoErrors(`Module: ${mod.name} (${mod.file})`);
    });
  }

  test('02.SPA: Clean module route survives a browser reload', async ({ page }) => {
    await page.goto('departments', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#module-content .sa-module-page')).toBeVisible({ timeout: 15000 });

    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('#module-content .sa-module-page')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#module-content')).not.toBeEmpty();
  });

  test('02.SPA: Alumni directory supports student-style card and table layouts', async ({ page }) => {
    await page.goto('alumni', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#alumniPage')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('.alumni-filter-bar')).toBeVisible();
    await expect(page.locator('.alumni-kpi-card')).toHaveCount(4);
    await expect(page.locator('#submenu-academic a[data-module="alumni.php"]')).toHaveCount(1);
    await expect(page.locator('#submenu-attendance a[data-module="alumni.php"]')).toHaveCount(0);

    const grid = page.locator('#alumniGrid');
    if (await grid.count()) {
      await page.locator('[data-alumni-layout="card"]').click();
      await expect(grid).not.toHaveClass(/is-list-view/);
      await page.locator('[data-alumni-layout="list"]').click();
      await expect(grid).toHaveClass(/is-list-view/);
      await expect(page.locator('#alumniResultsWrap')).toHaveClass(/is-list-view/);
      await expect(page.locator('.alumni-person-copy > span').first()).not.toContainText(/\bold\b/i);
    }
  });

  test('02.SPA: Alumni directory remains usable across desktop, tablet, and phone widths', async ({ page }) => {
    await page.goto('alumni', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#alumniPage')).toBeVisible({ timeout: 15000 });

    for (const viewport of [
      { width: 1440, height: 900 },
      { width: 820, height: 1180 },
      { width: 390, height: 844 },
    ]) {
      await page.setViewportSize(viewport);
      await page.locator(`[data-alumni-layout="${viewport.width >= 1200 ? 'list' : 'card'}"]`).click();

      const layout = await page.locator('#alumniPage').evaluate((root) => {
        const filterBar = root.querySelector('.alumni-filter-bar');
        const search = root.querySelector('.alumni-search-wrap');
        const results = root.querySelector('#alumniResultsWrap');
        const action = root.querySelector('.alumni-card-action .btn');
        const tableButton = root.querySelector('[data-alumni-layout="list"]');
        const image = root.querySelector('.alumni-person img');
        const cards = Array.from(root.querySelectorAll('.alumni-card'));
        const kpis = Array.from(root.querySelectorAll('.alumni-kpi-card'));
        const firstCard = cards[0]?.getBoundingClientRect();
        const secondCard = cards[1]?.getBoundingClientRect();
        const firstKpi = kpis[0]?.getBoundingClientRect();
        const secondKpi = kpis[1]?.getBoundingClientRect();
        const resultsRect = results?.getBoundingClientRect();
        const actionRect = action?.getBoundingClientRect();
        return {
          rootFits: root.scrollWidth <= root.clientWidth + 1,
          filterFits: !filterBar || filterBar.scrollWidth <= filterBar.clientWidth + 1,
          actionFits: !resultsRect || !actionRect || actionRect.right <= resultsRect.right + 1,
          searchWidth: search?.getBoundingClientRect().width || 0,
          cardSameRow: !!firstCard && !!secondCard && Math.abs(firstCard.top - secondCard.top) < 2,
          kpiSameRow: !!firstKpi && !!secondKpi && Math.abs(firstKpi.top - secondKpi.top) < 2,
          tableButtonVisible: !!tableButton && getComputedStyle(tableButton).display !== 'none',
          imageLoaded: !image || (image.complete && image.naturalWidth > 0),
        };
      });

      expect(layout.rootFits).toBe(true);
      expect(layout.filterFits).toBe(true);
      expect(layout.actionFits).toBe(true);
      expect(layout.searchWidth).toBeGreaterThan(150);
      expect(layout.imageLoaded).toBe(true);
      expect(layout.tableButtonVisible).toBe(viewport.width >= 1200);
      if (viewport.width === 390) {
        expect(layout.cardSameRow).toBe(false);
        expect(layout.kpiSameRow).toBe(false);
      }
    }
  });

  test('02.SPA: Admission Students keeps Admission parent active after reload', async ({ page }) => {
    const admissionToggle = page.locator('#sidebarnav a[data-group="admission"]');
    await admissionToggle.click();
    const admissionStudentsLink = page.locator('#submenu-admission a.sidebar-link[href*="students.php?context=admission"]');
    await admissionStudentsLink.click();
    await expect(page).toHaveURL(/\/students(?:$|\?)/, { timeout: 10000 });
    await expect(page.locator('#module-content')).not.toBeEmpty({ timeout: 15000 });

    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('#module-content')).not.toBeEmpty({ timeout: 15000 });
    await expect(admissionToggle).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('#sidebarnav a[data-group="academic"]')).toHaveAttribute('aria-expanded', 'false');
    await expect(admissionStudentsLink).toHaveClass(/active/);
  });

  test('02.SPA: Long sidebar user names do not overlap logout', async ({ page }) => {
    const name = page.locator('.sidebar-user-name');
    const logout = page.locator('.sidebar-logout-btn');

    await name.evaluate((element) => {
      element.textContent = 'Engr. Muhammad Akhtar Zafar — Long Account Name';
    });

    const layout = await page.evaluate(() => {
      const nameElement = document.querySelector('.sidebar-user-name');
      const logoutElement = document.querySelector('.sidebar-logout-btn');
      const nameRect = nameElement.getBoundingClientRect();
      const logoutRect = logoutElement.getBoundingClientRect();
      const styles = getComputedStyle(nameElement);

      return {
        nameRight: nameRect.right,
        logoutLeft: logoutRect.left,
        isTruncated: nameElement.scrollWidth > nameElement.clientWidth,
        overflow: styles.overflow,
        textOverflow: styles.textOverflow,
        whiteSpace: styles.whiteSpace,
      };
    });

    expect(layout.nameRight).toBeLessThanOrEqual(layout.logoutLeft);
    expect(layout.isTruncated).toBe(true);
    expect(layout.overflow).toBe('hidden');
    expect(layout.textOverflow).toBe('ellipsis');
    expect(layout.whiteSpace).toBe('nowrap');
    await expect(logout).toBeVisible();
  });

  test('02.SPA: Add Staff and Manage Access share the same permission hierarchy', async ({ page }) => {
    await page.goto('staff-management', { waitUntil: 'domcontentloaded' });
    const editor = page.locator('#addStaffForm [data-permission-editor]');
    const access = page.locator('#manageAccessModal [data-permission-editor]');
    await expect(editor).toBeAttached({ timeout: 15000 });
    const values = root => root.locator('.access-perm').evaluateAll(inputs => inputs.map(input => input.value));
    const grants = await values(editor);
    expect(grants.length).toBeGreaterThanOrEqual(65);
    expect(new Set(grants).size).toBe(grants.length);
    expect(await values(access)).toEqual(grants);
    await page.evaluate(() => window.openAddStaffModal());
    await page.locator('#add-permissions-tab-btn').click();
    await expect(editor).not.toHaveAttribute('inert');
    await expect(editor.locator('.access-list h6')).toHaveText([
      'Dashboards', 'Academic', 'Attendance', 'Learning', 'Admissions & Lifecycle',
      'Finance & Payroll', 'Online Admissions', 'Registration & Examinations',
      'Library', 'Communication', 'Administration & Security',
    ]);
    const section = editor.locator('[data-permission-section]');
    if (await section.isVisible()) await section.selectOption({ label: 'Finance & Payroll' });
    else await editor.getByRole('button', { name: /Finance & Payroll/ }).click();
    await expect(editor.getByRole('heading', { name: 'Finance & Payroll' })).toBeVisible();
    const original = await access.locator('.access-perm:checked').count();
    await editor.locator('[data-checked="0"]').click();
    await expect(editor.locator('.access-perm:checked')).toHaveCount(0);
    await expect(access.locator('.access-perm:checked')).toHaveCount(original);
  });
});
