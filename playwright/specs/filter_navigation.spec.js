const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

// Use a staff fixture with two technologies and access to all three Learning pages.
test('Learning filters remain on their own page after SPA navigation', async ({ page }) => {
  const { staff } = getTestCredentials();
  test.skip(!staff.email || !staff.password, 'Requires a staff fixture');
  await new AuthHelper(page).login(staff.email, staff.password, '/student_management');
  await page.goto('student_management/index.php?module=online_classes.php');
  await expect(page.locator('.online-classes-page-wrap #filterClass')).toBeVisible();

  for (const [module, route, classKey] of [
    ['homework.php', 'assignments', 'class'],
    ['quizzes.php', 'quizzes', 'class'],
    ['online_classes.php', 'online-classes', 'class_name'],
  ]) {
    await page.evaluate(file => window.loadModule(file), module);
    const onPage = url => url.pathname.endsWith('/' + route);
    await expect(page).toHaveURL(onPage);
    const [year] = await page.locator('#filterClass').selectOption({ index: 1 });
    await expect(page).toHaveURL(url => onPage(url) && url.searchParams.get(classKey) === year);
    const [program] = await page.locator('#filterDeptTech').selectOption({ index: 1 });
    await expect(page).toHaveURL(url => onPage(url) && url.searchParams.get('filter_dt') === program);
    await expect(page.locator('#filterClass')).toHaveValue(year);
    const search = page.locator('#searchInput');
    await search.fill('E2E_TEST_filter');
    await search.press('Enter');
    if (module !== 'homework.php') {
      await expect(page).toHaveURL(url => onPage(url) && url.searchParams.get('search') === 'E2E_TEST_filter');
    }
    await expect(page).toHaveURL(onPage);
  }
});
