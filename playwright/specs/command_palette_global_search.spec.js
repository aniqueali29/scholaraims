const { test, expect } = require('@playwright/test');
const path = require('path');

if (process.env.E2E_SYSTEM_CHROME === '1') test.use({ channel: 'chrome', video: 'off' });

test('global palette finds permitted pages and current-page content', async ({ page }) => {
  await page.setContent(`
    <style>.search-modal-overlay{display:none}.search-modal-overlay.is-open{display:block}</style>
    <aside class="left-sidebar">
      <a class="sidebar-link" data-module="students.php"><span class="hide-menu">Students</span><i class="ti ti-users"></i></a>
      <a class="sidebar-link" data-module="roll_number_settings.php"><span class="hide-menu">Roll Number Settings</span><i class="ti ti-number"></i></a>
    </aside>
    <main id="module-content">
      <input placeholder="Search students">
      <div class="custom-panel"><span id="pattern-heading">Institutional Pattern Configuration</span></div>
      <table><tbody><tr id="hadi-row"><td>Hadi Khan</td><td>DAE-1042</td></tr></tbody></table>
    </main>
    <div id="searchOverlay" class="search-modal-overlay"><input id="globalSearchInput"><button id="globalSearchClearBtn"></button><div id="searchResults"></div></div>
  `);
  await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/vendors/jquery/jquery.min.js') });
  await page.evaluate(() => {
    window.fetch = () => Promise.resolve({ json: () => Promise.resolve([]) });
    window.loadModule = url => { window.__loadedModule = url; };
  });
  await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/app_command_palette.js') });

  await page.evaluate(() => window.toggleSearchModal());
  await page.locator('#globalSearchInput').fill('roll number');
  await page.locator('#globalSearchInput').press('Enter');
  await expect(page.locator('#searchResults').getByText('Roll Number Settings', { exact: true })).toBeVisible();
  await page.locator('#searchResults').getByText('Roll Number Settings', { exact: true }).click();
  await expect.poll(() => page.evaluate(() => window.__loadedModule)).toBe('roll_number_settings.php');

  await page.evaluate(() => window.toggleSearchModal());
  await page.locator('#globalSearchInput').fill('Hadi');
  await page.locator('#globalSearchInput').press('Enter');
  await expect(page.locator('#searchResults').getByText('Hadi Khan', { exact: true })).toBeVisible();
  await page.locator('#searchResults').getByText('Hadi Khan', { exact: true }).click();
  await expect(page.locator('#hadi-row')).toHaveClass(/sa-global-search-hit/);

  await page.evaluate(() => window.toggleSearchModal());
  await page.locator('#globalSearchInput').fill('Institutional Pattern Configuration');
  await page.locator('#globalSearchInput').press('Enter');
  const patternResult = page.locator('#searchResults .search-item')
    .filter({ has: page.locator('.search-item-type', { hasText: 'this page' }) })
    .filter({ hasText: 'Institutional Pattern Configuration' });
  await expect(patternResult).toBeVisible();
  await patternResult.click();
  await expect(page.locator('#pattern-heading')).toHaveClass(/sa-global-search-hit/);
});
