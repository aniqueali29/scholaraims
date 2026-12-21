const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

async function selectFirstNonEmpty(select) {
  const values = await select.locator('option').evaluateAll(options => options.map(option => option.value).filter(Boolean));
  if (values.length === 0) return false;
  await select.selectOption(values[0]);
  return true;
}

async function findValidAudience(page, previewSelector, programSelector, classSelector) {
  const program = page.locator(programSelector);
  const classSelect = page.locator(classSelector);
  const programValues = await program.locator('option').evaluateAll(options => options.map(option => option.value).filter(Boolean));
  const classValues = await classSelect.locator('option').evaluateAll(options => options.map(option => option.value).filter(Boolean));

  for (const programValue of programValues.slice(0, 8)) {
    await program.selectOption(programValue);
    for (const classValue of classValues.slice(0, 12)) {
      const responsePromise = page.waitForResponse(response => response.request().method() === 'POST' && /(?:homework|create_quiz)\.php/.test(response.url()), { timeout: 5000 });
      await classSelect.selectOption(classValue);
      await responsePromise.catch(() => null);
      const preview = page.locator(previewSelector);
      await expect(preview).not.toContainText('Checking', { timeout: 5000 });
      if (await preview.evaluate(element => element.classList.contains('is-valid'))) return true;
    }
  }
  return false;
}

test.describe('Academic audience workflow regression', () => {
  let consoleErrors;

  test.beforeEach(async ({ page }) => {
    consoleErrors = [];
    page.on('console', message => {
      if (message.type() === 'error') consoleErrors.push(message.text());
    });
    const credentials = getTestCredentials();
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test.afterEach(async ({ page }) => {
    await new AuthHelper(page).assertNoPhpErrors();
    expect(consoleErrors, consoleErrors.join('\n')).toEqual([]);
  });

  test('online class modal validates audience and future defaults', async ({ page }) => {
    await page.goto('student_management/index.php?module=online_classes.php', { waitUntil: 'domcontentloaded' });
    await page.locator('#btnFloatingAddOnlineClass').click();
    await expect(page.locator('#addOnlineClassForm')).toBeVisible();
    await expect(page.locator('#onlineClassAudiencePreview')).not.toContainText('Checking', { timeout: 5000 });
    await expect(page.locator('#onlineClassAudiencePreview')).toHaveClass(/is-valid/);
    await expect(page.locator('#scheduleOnlineClassButton')).toBeEnabled();

    const future = await page.locator('#addOnlineClassForm').evaluate(form => {
      const start = new Date(`${form.class_date.value}T${form.start_time.value}:00`);
      return start.getTime() > Date.now();
    });
    expect(future).toBe(true);
    await expect(page.locator('[name="duration_minutes"]')).toHaveAttribute('min', '5');
    await expect(page.locator('[name="duration_minutes"]')).toHaveAttribute('max', '480');
  });

  test('homework modal cascades audience and reports recipients', async ({ page }) => {
    await page.goto('student_management/index.php?module=homework.php', { waitUntil: 'domcontentloaded' });
    await page.locator('.js-reset-homework-modal').click();
    await expect(page.locator('#homeworkAssignmentForm')).toBeVisible();
    await expect(page.locator('#homeworkSubmitButton')).toHaveText('Create Assignment');

    const valid = await findValidAudience(page, '#homeworkAudiencePreview', '#deptTechInput', '#classInput');
    expect(valid).toBe(true);
    await expect(page.locator('#homeworkAudiencePreview')).toContainText(/active student/);
    await expect(page.locator('#sectionSelectHW option')).not.toHaveCount(0);
    await expect(page.locator('#subjectSelect option')).not.toHaveCount(0);
    await expect(page.locator('[name="due_date"]')).toHaveAttribute('min', /\d{4}-\d{2}-\d{2}/);
  });

  test('quiz builder cascades audience and enforces publish constraints', async ({ page }) => {
    await page.goto('student_management/index.php?module=create_quiz.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#quizForm')).toBeVisible();

    const valid = await findValidAudience(page, '#quizAudiencePreview', '#deptTechSelect', '#classSelect');
    expect(valid).toBe(true);
    await expect(page.locator('#quizAudiencePreview')).toContainText(/active student/);
    await expect(page.locator('#sectionSelect option')).not.toHaveCount(0);
    await expect(page.locator('#subjectSelect option')).not.toHaveCount(0);
    await expect(page.locator('[name="duration"]')).toHaveAttribute('min', '1');
    await expect(page.locator('[name="duration"]')).toHaveAttribute('max', '480');
    await expect(page.locator('#publishQuizButton')).toBeEnabled();

    const future = await page.locator('#quizForm').evaluate(form => {
      const start = new Date(`${form.start_date.value}T${form.start_time.value}:00`);
      return start.getTime() > Date.now();
    });
    expect(future).toBe(true);
  });

  test('audience workflows remain usable on a narrow viewport', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });

    await page.goto('student_management/index.php?module=online_classes.php', { waitUntil: 'domcontentloaded' });
    await page.locator('#btnFloatingAddOnlineClass').click();
    await expect(page.locator('#addOnlineClassForm')).toBeVisible();
    expect(await page.locator('#addOnlineClassForm').evaluate(element => element.getBoundingClientRect().width <= window.innerWidth)).toBe(true);
    await page.locator('#addClassModal .btn-close').click();

    await page.goto('student_management/index.php?module=homework.php', { waitUntil: 'domcontentloaded' });
    await page.locator('.js-reset-homework-modal').click();
    await expect(page.locator('#homeworkAssignmentForm')).toBeVisible();
    expect(await page.locator('#homeworkAssignmentForm').evaluate(element => element.getBoundingClientRect().width <= window.innerWidth)).toBe(true);
    await page.locator('#addHomeworkModal .btn-close').click();

    await page.goto('student_management/index.php?module=create_quiz.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#quizForm')).toBeVisible();
    expect(await page.locator('#quizForm').evaluate(element => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBe(true);
    await expect(page.locator('#publishQuizButton')).toBeVisible();
  });
});
