// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const modules = [
  { route: 'students.php', drawer: '#studentFilterDrawer', control: '#classFilter' },
  { route: 'student_admissions.php', drawer: '#admissionFilterDrawer', control: '#filterForm' },
  { route: 'admission_form_vouchers.php', drawer: '#admissionIntakeFilterDrawer', control: '.admission-intake-filters' },
  { route: 'audit_logs.php', drawer: '#auditFilterDrawer', control: '#auditFilterForm' },
  { route: 'library_books.php', drawer: '#libraryBookFilterDrawer', control: '#bookSearchInput' },
];

test.describe('Responsive filter drawer — batch 1', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  for (const width of [320, 768, 1280]) {
    test(`filters remain usable without page overflow at ${width}px`, async ({ page }) => {
      await page.setViewportSize({ width, height: 900 });

      for (const module of modules) {
        await page.goto(`student_management/index.php?module=${module.route}`, { waitUntil: 'domcontentloaded' });
        await expect(page.locator(module.drawer)).toHaveCount(1);
        await expect(page.locator(module.control)).toHaveCount(1);

        const trigger = page.locator(`[data-bs-toggle="offcanvas"][data-bs-target="${module.drawer}"]`);
        if (width < 992) {
          await expect(trigger).toBeVisible();
          await expect(page.locator(module.control)).toBeHidden();
          await trigger.click();
          await expect(page.locator(module.control)).toBeVisible();
          await expect(page.locator(`${module.drawer} .offcanvas-body`)).toHaveCSS('overflow-x', 'hidden');
          await page.locator(`${module.drawer} .btn-close`).click();
          await expect(page.locator(module.drawer)).not.toHaveClass(/show/);
        } else {
          await expect(trigger).toBeHidden();
          await expect(page.locator(module.control)).toBeVisible();
        }

        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(overflow).toBeLessThanOrEqual(1);
      }
    });
  }
});
