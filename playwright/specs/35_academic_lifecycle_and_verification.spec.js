// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_academic_lifecycle_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
const prefix = `E2E_TEST_ACAD_${Date.now().toString(36).toUpperCase()}_`;
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.admin.email, prefix], { encoding: 'utf8' }).trim());
}

test.describe('Phase 4.4 Track 4.4.3 — Academics & Performance Operations Verification', () => {
  test.beforeAll(() => {
    if (!credentials.admin.email || !credentials.admin.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (fixture) runFixture('cleanup');
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('35.01: Homework management module loads assignment table, opens creation modal, validates audience cascade, and assigns homework', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=homework.php', { waitUntil: 'domcontentloaded' });

    // Assert main elements are visible
    await expect(page.locator('#homeworkTable')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#searchInput')).toBeVisible();
    await expect(page.locator('.js-homework-filter').first()).toBeVisible();

    // Open Create Assignment Modal
    const openModalBtn = page.locator('.js-reset-homework-modal, .floating-add-btn[title="Create Assignment"]').first();
    await expect(openModalBtn).toBeVisible();
    await openModalBtn.click();

    const modal = page.locator('#addHomeworkModal');
    await expect(modal).toBeVisible();

    // Select Program & Class
    const deptTechVal = `${fixture.deptId}_${fixture.technologyId}`;
    const deptTechInput = page.locator('#deptTechInput');
    if (await deptTechInput.isVisible()) {
      await deptTechInput.selectOption(deptTechVal);
      await page.waitForTimeout(300);
    }

    await page.selectOption('#classInput', fixture.className);
    await page.waitForTimeout(300);

    // Enter title & due date (7 days in future)
    const hwTitle = `${prefix}Homework_1`;
    await page.fill('input[name="title"]', hwTitle);

    const futureDate = new Date(Date.now() + 7 * 86400000).toISOString().split('T')[0];
    await page.fill('input[name="due_date"]', futureDate);

    // Strict Subject Cascade Verification
    const subjectSelect = page.locator('#subjectSelect');
    const subjOption = subjectSelect.locator(`option[value="${fixture.subjectId}"]`);
    await expect(subjOption).toHaveCount(1, { timeout: 10000 });
    await subjectSelect.selectOption(String(fixture.subjectId));

    // Fill description
    await page.fill('textarea[name="description"]', 'Please complete the assigned problems.');

    // Assert Audience Preview is rendered
    await expect(page.locator('#homeworkAudiencePreview')).toBeVisible();

    // Submit Form
    await page.click('#homeworkSubmitButton');

    // Modal closes upon success
    await expect(modal).not.toBeVisible({ timeout: 15000 });

    // Assert new homework is rendered in homework table
    await expect(page.locator(`text=${hwTitle}`)).toBeVisible({ timeout: 15000 });
    expect(runFixture('verify').homeworkLinks).toBeGreaterThanOrEqual(1);

    const fatalErrors = errors.filter(e => !e.includes('favicon') && !e.includes('Chart'));
    expect(fatalErrors).toEqual([]);
  });

  test('35.01b: Quiz builder publishes a grade-linked quiz for the selected audience', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=create_quiz.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#quizForm')).toBeVisible({ timeout: 15000 });

    await page.selectOption('#deptTechSelect', `${fixture.deptId}_${fixture.technologyId}`);
    await page.selectOption('#classSelect', fixture.className);
    await expect(page.locator('#sectionSelect option[value="A"]')).toHaveCount(1, { timeout: 10000 });
    await page.selectOption('#sectionSelect', fixture.section);
    await expect(page.locator(`#subjectSelect option[value="${fixture.subjectId}"]`)).toHaveCount(1, { timeout: 10000 });
    await page.selectOption('#subjectSelect', String(fixture.subjectId));

    const quizTitle = `${prefix}Quiz_1`;
    await page.fill('input[name="title"]', quizTitle);
    await page.fill('textarea[name="description"]', 'Browser-created quiz verification.');
    await page.fill('textarea[name="questions[0][text]"]', 'Which answer is correct?');
    await page.fill('input[name="questions[0][options][A]"]', 'Correct');
    await page.fill('input[name="questions[0][options][B]"]', 'Incorrect B');
    await page.fill('input[name="questions[0][options][C]"]', 'Incorrect C');
    await page.fill('input[name="questions[0][options][D]"]', 'Incorrect D');
    await page.check('input[name="questions[0][correct]"][value="A"]');

    await expect(page.locator('#quizAudiencePreview')).toHaveClass(/is-valid/, { timeout: 10000 });
    await expect(page.locator('#publishQuizButton')).toBeEnabled();
    await Promise.all([
      page.waitForURL(/\/quizzes(?:\?|$)/, { timeout: 15000 }),
      page.locator('#publishQuizButton').click(),
    ]);

    await expect(page.getByText(quizTitle, { exact: true })).toBeVisible({ timeout: 15000 });
    expect(runFixture('verify').quizLinks).toBeGreaterThanOrEqual(1);
    const fatalErrors = errors.filter(e => !e.includes('favicon') && !e.includes('Chart'));
    expect(fatalErrors).toEqual([]);
  });

  test('35.02: Online class module loads class list, validates audience controls, and schedules a live session', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=online_classes.php', { waitUntil: 'domcontentloaded' });

    // Assert main elements
    await expect(page.locator('#onlineClassesTable')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#filterClass')).toBeVisible();
    await expect(page.locator('#btnFloatingAddOnlineClass')).toBeVisible();

    // Open Modal
    await page.click('#btnFloatingAddOnlineClass');
    const modal = page.locator('#addClassModal');
    await expect(modal).toBeVisible();

    // Select Program & Class & Section
    const deptTechVal = `${fixture.deptId}_${fixture.technologyId}`;
    const deptTechSelect = page.locator('#deptTechSelectOnline');
    if (await deptTechSelect.isVisible()) {
      await deptTechSelect.selectOption(deptTechVal);
      await page.waitForTimeout(300);
    }

    await page.selectOption('#classSelectOnline', fixture.className);
    await page.waitForTimeout(300);
    await page.selectOption('#sectionSelect', fixture.section);
    await page.waitForTimeout(300);

    // Fill details
    const classTitle = `${prefix}Live_Session_1`;
    await page.fill('input[name="title"]', classTitle);

    // Strict Subject Cascade Verification
    const subjectOption = page.locator(`#subjectSelectOnline option[value="${fixture.subjectId}"]`);
    await expect(subjectOption).toHaveCount(1, { timeout: 10000 });
    await page.selectOption('#subjectSelectOnline', String(fixture.subjectId));

    const futureClassDate = new Date(Date.now() + 10 * 86400000).toISOString().split('T')[0];
    await page.fill('input[name="class_date"]', futureClassDate);
    await page.fill('input[name="start_time"]', '15:30');
    await page.fill('input[name="duration_minutes"]', '45');
    await page.fill('input[name="meeting_url"]', 'https://meet.google.com/abc-defg-hij');

    // Audience preview
    await expect(page.locator('#onlineClassAudiencePreview')).toBeVisible();

    // Submit
    await page.click('#scheduleOnlineClassButton');

    // Modal closes upon success
    await expect(modal).not.toBeVisible({ timeout: 15000 });

    // Verify online class appears in table
    await expect(page.locator(`text=${classTitle}`)).toBeVisible({ timeout: 15000 });

    const fatalErrors = errors.filter(e => !e.includes('favicon') && !e.includes('Chart'));
    expect(fatalErrors).toEqual([]);
  });

  test('35.03: Performance analytics and gradebook loads KPIs, student roster, and risk policy modal', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=performance.php', { waitUntil: 'domcontentloaded' });

    // Assert main sections
    await expect(page.locator('#performanceFilterForm')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#perf-stats-container')).toBeVisible();
    await expect(page.locator('#performanceTable')).toBeVisible();

    // Select test cohort in filters
    await page.selectOption('#filter-class', fixture.className);
    await page.waitForTimeout(300);
    await page.selectOption('#filter-section', fixture.section);

    // Apply filters
    await page.click('#btnApplyPerfFilters');

    // Assert roster renders student names inside tbody
    const tbody = page.locator('#performanceTableBody');
    await expect(tbody.getByText(`${fixture.prefix}Student_1`)).toBeVisible({ timeout: 15000 });
    await expect(tbody.getByText(`${fixture.prefix}Student_2`)).toBeVisible({ timeout: 15000 });

    // Test Risk Policy modal trigger
    await page.click('#btnOpenRiskPolicyModal');
    const riskModal = page.locator('#academicRiskModal');
    await expect(riskModal).toBeVisible();
    await page.waitForTimeout(500);

    // Close modal
    await riskModal.locator('[data-bs-dismiss="modal"]').first().click();
    await expect(riskModal).not.toBeVisible({ timeout: 10000 });

    const fatalErrors = errors.filter(e => !e.includes('favicon') && !e.includes('Chart'));
    expect(fatalErrors).toEqual([]);
  });
});
