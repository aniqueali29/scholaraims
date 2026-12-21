// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const subjectPrefix = 'E2E_TEST_Subject_' + require('crypto').randomBytes(5).toString('hex') + '_';
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
const projectRoot = path.resolve(__dirname, '../..');

// The portal intentionally has no permanent delete action. Remove only this worker's local fixtures.
function cleanupTestSubjects() {
  execFileSync(phpBinary, ['-r', `
    require 'connection/db_config.php';
    if (!in_array($servername, ['localhost','127.0.0.1'], true)) throw new RuntimeException('Local fixtures only');
    $admin = $conn->prepare("SELECT institution_id FROM users WHERE email=?");
    $admin->execute([$argv[1]]);
    $tenants = array_unique(array_column($admin->get_result()->fetch_all(MYSQLI_ASSOC), 'institution_id'));
    if (count($tenants) !== 1) throw new RuntimeException('Ambiguous fixture tenant');
    $tenant = reset($tenants);
    $prefix = $argv[2];
    $conn->begin_transaction();
    $match = "LEFT(TRIM(LEADING '=' FROM s.subject_name),CHAR_LENGTH(?))=?";
    foreach ([
      "DELETE t FROM timetables t JOIN subjects s ON t.subject_id=s.id AND t.institution_id=s.institution_id WHERE s.institution_id=? AND $match",
      "DELETE s FROM subjects s WHERE s.institution_id=? AND $match",
      "DELETE s FROM subject_catalog s LEFT JOIN subjects m ON s.id=m.catalog_id AND m.institution_id=s.institution_id WHERE s.institution_id=? AND $match AND m.id IS NULL"
    ] as $sql) {
      if (!$conn->prepare($sql)->execute([$tenant,$prefix,$prefix])) throw new RuntimeException('Fixture cleanup failed');
    }
    $conn->commit();
  `, credentials.admin.email, subjectPrefix], { cwd: projectRoot });
}

async function selectFirstValue(select) {
  const value = await select.locator('option:not([value=""]):not([disabled])').first().getAttribute('value');
  expect(value, `Expected an available option in ${await select.getAttribute('name')}`).toBeTruthy();
  await select.selectOption(value, { force: true });
  return value;
}

async function availableValues(select) {
  return select.locator('option:not([value=""]):not([disabled])').evaluateAll(options =>
    options.map(option => option.value).filter(Boolean)
  );
}

async function postSubjectForm(page, fields) {
  return page.evaluate(async formFields => {
    const csrfElement = document.querySelector('input[name="csrf_token"], meta[name="csrf-token"]');
    const csrfToken = csrfElement?.getAttribute('value') || csrfElement?.getAttribute('content') || '';
    const formData = new FormData();
    Object.entries(formFields).forEach(([name, value]) => formData.append(name, String(value)));
    formData.append('csrf_token', csrfToken);
    formData.append('ajax', '1');

    const endpoint = formFields.action === 'save_slot' ? 'timetables.php' : 'subjects.php';
    const response = await fetch(endpoint + '?ajax=1', {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      body: formData,
    });

    return response.json();
  }, fields);
}

async function postSubjectAction(page, action, subjectId) {
  return postSubjectForm(page, { action, subject_id: subjectId });
}

async function loadSubjects(page, search = '', archived = false) {
  const params = new URLSearchParams();
  if (search) params.set('search', search);
  if (archived) params.set('archive', 'archived');
  const url = `subjects.php?${params.toString()}`;
  const responsePromise = page.waitForResponse(response =>
    response.url().includes('subjects.php') && response.request().method() === 'GET'
  );
  await page.evaluate(moduleUrl => window.loadModule?.(moduleUrl), url);
  await responsePromise;
  await expect(page.locator('#subjectSearch')).toHaveValue(search);
}

async function searchSubjects(page, search) {
  const responsePromise = page.waitForResponse(response =>
    response.url().includes('subjects.php') && response.request().method() === 'GET'
  );
  await page.locator('#subjectSearch').fill(search);
  await page.locator('#subjectSearch').press('Enter');
  await responsePromise;
  await expect(page.locator('#subjectSearch')).toHaveValue(search);
}

async function selectSubjectFilter(page, selector, value) {
  const responsePromise = page.waitForResponse(response =>
    response.url().includes('subjects.php') && response.request().method() === 'GET'
  );
  await page.locator(selector).selectOption(value);
  await responsePromise;
  await expect(page).toHaveURL(/\/subjects(?:\?|$)/);
  await expect(page.locator(selector)).toHaveValue(value);
}

async function openSubjectAction(card, selector) {
  await card.locator('.subject-menu-btn').first().click();
  const action = card.locator(selector).first();
  await expect(action).toBeVisible();
  return action;
}

test.describe('Phase 2.2 — Subject lifecycle', () => {
  let subjectId = '';

  test.beforeEach(async ({ page }) => {
    subjectId = '';
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
    await page.goto('student_management/index.php?module=subjects.php', { waitUntil: 'domcontentloaded' });
    await page.waitForURL(/\/subjects(?:\?|$)/);
    await expect(page.locator('.js-add-subject-form')).toBeAttached({ timeout: 15000 });
    await expect(page.getByRole('button', { name: 'Add Subject' })).toBeVisible();
  });

  test.afterEach(() => {
    if (credentials.admin.email && credentials.admin.password) cleanupTestSubjects();
  });

  test('19.01: create, edit assignment, enforce schedule safety, and preserve history', async ({ page }) => {
    const suffix = Date.now().toString(36).toUpperCase();
    const initialName = `${subjectPrefix}${suffix}`;
    const updatedName = `${initialName}_EDITED`;
    const initialCode = `E2E-${suffix}`.slice(0, 20);
    const updatedCode = `U-${suffix}`.slice(0, 20);
    const addForm = page.locator('.js-add-subject-form');
    const className = await selectFirstValue(addForm.locator('[name="class_name"]'));
    const technologyId = credentials.teacher.technologyId;
    expect(technologyId, 'Dedicated E2E teacher must have a configured program').toMatch(/^\d+$/);
    await addForm.locator('[name="technology_id"]').selectOption(technologyId, { force: true });

    const sectionOptions = addForm.locator('[name="section"] option:not([value=""]):not([disabled])');
    await expect(sectionOptions.first()).toBeAttached();
    const section = await sectionOptions.first().getAttribute('value');
    await addForm.locator('[name="section"]').selectOption(section, { force: true });

    const teacherSelect = addForm.locator('[name="teacher_id"]');
    const teacherId = await teacherSelect.locator('option:not([disabled])').filter({hasText:'E2E Test Teacher'}).first().getAttribute('value');
    const teacherName = (await teacherSelect.locator(`option[value="${teacherId}"]`).textContent())?.trim() || '';

    const createResult = await postSubjectForm(page, {
      action: 'add_subject',
      subject_name: initialName,
      code: initialCode,
      subject_type: 'theory',
      credit_hours: 3,
      weekly_periods: 4,
      class_name: className,
      section,
      technology_id: technologyId,
      teacher_id: teacherId,
    });
    expect(createResult.status, createResult.message).toBe('success');
    subjectId = String(createResult.subject_id || '');
    await page.waitForTimeout(300);
    await loadSubjects(page, initialName);

    let subjectCard = page.locator(`.js-edit-subject[data-subject-id="${subjectId}"]`).locator('xpath=ancestor::*[contains(@class,"subject-group-card")]');
    await expect(subjectCard).toBeVisible({ timeout: 15000 });
    await expect(subjectCard).toContainText(initialCode);
    await expect(subjectCard).toContainText(teacherName);
    await expect(subjectCard).toContainText('3 credits · 4 periods/week');
    await expect(subjectCard).toContainText('Unscheduled');

    const updatedCatalog = await postSubjectForm(page, {
      action: 'add_catalog_subject',
      subject_name: updatedName,
      code: updatedCode,
      subject_type: 'both',
      credit_hours: 5,
      weekly_periods: 6,
    });
    expect(updatedCatalog.status, updatedCatalog.message).toBe('success');
    await loadSubjects(page, initialName);
    subjectCard = page.locator(`.js-edit-subject[data-subject-id="${subjectId}"]`).locator('xpath=ancestor::*[contains(@class,"subject-group-card")]');

    const editButton = await openSubjectAction(subjectCard, '.js-edit-subject');
    expect(subjectId).toMatch(/^\d+$/);
    await editButton.click();

    const editModal = page.locator('#editSubjectModal');
    await expect(editModal).toBeVisible();
    await editModal.locator('#editCatalogSubjectSelect').selectOption(String(updatedCatalog.catalog_id));
    await editModal.locator('#editSubjectTeacher').selectOption('');

    const [updateResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('subjects.php?ajax=1') && response.request().method() === 'POST'),
      editModal.locator('button[type="submit"]').click(),
    ]);
    const updateResult = await updateResponse.json();
    expect(updateResult.status, updateResult.message).toBe('success');
    await page.waitForTimeout(300);
    await loadSubjects(page, updatedName);

    subjectCard = page.locator('.subject-group-card').filter({ hasText: updatedName });
    await expect(subjectCard).toBeVisible({ timeout: 15000 });
    await expect(subjectCard).toContainText(updatedCode);
    await expect(subjectCard).toContainText('Theory + Practical');
    await expect(subjectCard).toContainText('5 credits · 6 periods/week');
    await expect(subjectCard).not.toContainText(teacherName);

    const scheduled = await postSubjectForm(page, {
      action: 'save_slot', subject_id: subjectId, class_name: className, technology_id: technologyId,
      section, day: 'Sunday', start_time: '07:00', end_time: '07:15',
    });
    expect(scheduled.status, scheduled.message).toBe('success');
    const archiveResult = await postSubjectAction(page, 'archive_subject', subjectId);
    expect(archiveResult.status).toBe('error');
    expect(archiveResult.message).toMatch(/timetable.*slot/i);

    const deleteResult = await postSubjectAction(page, 'delete_subject', subjectId);
    expect(deleteResult.status).toBe('error');
    expect(deleteResult.message).toMatch(/archive/i);
    const forceDeleteResult = await postSubjectAction(page, 'force_delete_subject', subjectId);
    expect(forceDeleteResult.status).toBe('error');
    await loadSubjects(page, updatedName);
    await expect(page.locator('.subject-group-card').filter({ hasText: updatedName })).toContainText('Partial');
  });

  test('19.02: CSV import reports row errors and export neutralizes formulas', async ({ page }) => {
    const suffix = Date.now().toString(36).toUpperCase();
    const subjectName = `=${subjectPrefix}CSV_${suffix}`;
    const subjectCode = `CSV-${suffix}`.slice(0, 20);
    const addForm = page.locator('.js-add-subject-form');
    const className = await selectFirstValue(addForm.locator('[name="class_name"]'));
    const technologyId = credentials.teacher.technologyId;
    await addForm.locator('[name="technology_id"]').selectOption(technologyId, { force: true });
    const teacherSelect = addForm.locator('[name="teacher_id"]');
    const teacherId = await teacherSelect.locator('option:not([disabled])').filter({hasText:'E2E Test Teacher'}).first().getAttribute('value');
    const teacherName = (await teacherSelect.locator(`option[value="${teacherId}"]`).textContent())?.trim() || '';
    const header = 'Subject,Code,Class,Section,Program,Program ID,Type,Credit Hours,Weekly Periods,Teacher,Teacher ID,Status';
    const rows = [
      [subjectName, subjectCode, className, '', '', technologyId, 'both', 2, 3, '', teacherId, 'Active'],
      [subjectName, subjectCode, className, '', '', technologyId, 'both', 2, 3, '', teacherId, 'Active'],
      [`${subjectPrefix}BadProgram_${suffix}`, '', className, '', '', 2147483647, 'theory', 1, 1, '', '', 'Active'],
      [`${subjectPrefix}BadTeacher_${suffix}`, '', className, '', '', technologyId, 'theory', 1, 1, '', 2147483647, 'Active'],
      ['', '', className, '', '', technologyId, 'theory', 1, 1, '', '', 'Active'],
    ];
    const csv = `\uFEFF${header}\n${rows.map(row => row.join(',')).join('\n')}\n`;

    await page.getByRole('button', { name: 'Import / Export' }).click();
    await page.getByRole('button', { name: 'Import Subjects' }).click();
    const importModal = page.locator('#importSubjectsModal');
    await expect(importModal).toBeVisible();
    await importModal.locator('[name="subjects_csv"]').setInputFiles({
      name: 'subjects.csv',
      mimeType: 'text/csv',
      buffer: Buffer.from(csv, 'utf8'),
    });

    await importModal.getByRole('button', { name: 'Scan & Preview' }).click();
    await expect(importModal.locator('tbody tr')).toHaveCount(5);
    await importModal.locator('[data-review-filter="error"]').click();
    await expect(importModal.locator('tbody tr:visible')).toHaveCount(3);
    await expect(importModal.getByRole('button', { name: 'Import 1 mapping' })).toBeEnabled();
    const [importResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('subjects.php?ajax=1') && response.request().method() === 'POST'),
      importModal.locator('button[type="submit"]').click(),
    ]);
    const importResult = await importResponse.json();
    expect(importResult.status, importResult.message).toBe('success');
    expect(importResult.message).toContain('Imported 1 subject; skipped 1 duplicate.');
    expect(importResult.message).toContain('Row 4: invalid program');
    expect(importResult.message).toContain('Row 5: invalid teacher');
    expect(importResult.message).toContain('Row 6: subject and class are required');
    await expect(importModal.getByRole('status')).toContainText('1 imported · 4 skipped');
    await expect(importModal.locator('tbody tr')).toHaveCount(4);
    await importModal.locator('[data-review-filter=duplicate]').click();
    await expect(importModal.locator('tbody tr:visible')).toContainText('Repeated mapping from row 2');
    await importModal.locator('[data-review-filter=error]').click();
    await expect(importModal.locator('tbody tr:visible')).toHaveCount(3);
    await expect(importModal.locator('tbody tr:visible').first()).toContainText('invalid program');
    await importModal.getByRole('button', {name: 'Close', exact: true}).last().click();

    await page.waitForTimeout(300);
    await loadSubjects(page, subjectName);
    const importedCard = page.locator('.subject-group-card').filter({ hasText: subjectName });
    await expect(importedCard).toBeVisible();
    await expect(importedCard).toContainText(subjectCode);
    await expect(importedCard).toContainText('Theory + Practical');
    await expect(importedCard).toContainText('2 credits · 3 periods/week');
    await expect(importedCard).toContainText(teacherName);
    await expect(importedCard).toContainText('Unscheduled');

    await page.getByRole('button', {name:'Import / Export'}).click();
    const [download] = await Promise.all([
      page.waitForEvent('download'),
      page.getByRole('link', {name:'Export Current View'}).click(),
    ]);
    expect(await download.failure()).toBeNull();
    const exported = await require('node:fs/promises').readFile(await download.path());
    expect(exported.subarray(0, 3).equals(Buffer.from([0xEF, 0xBB, 0xBF]))).toBe(true);
    const exportedText = exported.toString('utf8');
    expect(exportedText).toContain('Subject,Code,Class,Section,Program,"Program Code",Type,"Credit Hours","Weekly Periods","Teacher Email"');
    expect(exportedText).toContain(`'${subjectName}`);
  });

  test('19.03: manager filters isolate class, section, program, status, and teacher assignment', async ({ page }) => {
    const suffix = Date.now().toString(36).toUpperCase();
    const firstName = `${subjectPrefix}Filter_A_${suffix}`;
    const secondName = `${subjectPrefix}Filter_B_${suffix}`;
    const addForm = page.locator('.js-add-subject-form');
    const classValues = await availableValues(addForm.locator('[name="class_name"]'));
    expect(classValues.length, 'At least two active classes are required for filter isolation').toBeGreaterThanOrEqual(2);
    const [firstClass, secondClass] = classValues;
    const sectionValues = await availableValues(addForm.locator('[name="section"]'));
    const firstSection = sectionValues[0] || '';
    const secondSection = sectionValues[1] || '';
    const technologyId = credentials.teacher.technologyId;
    expect(technologyId, 'Dedicated E2E teacher must have a configured program').toMatch(/^\d+$/);
    await addForm.locator('[name="technology_id"]').selectOption(technologyId, { force: true });
    const teacherId = await addForm.locator('[name="teacher_id"] option').filter({ hasText: 'E2E Test Teacher' }).first().getAttribute('value');
    expect(teacherId, 'Dedicated E2E teacher must be available for Subject assignment').toMatch(/^\d+$/);

    const firstResult = await postSubjectForm(page, {
      action: 'add_subject',
      subject_name: firstName,
      class_name: firstClass,
      section: firstSection,
      technology_id: technologyId,
      teacher_id: teacherId,
    });
    expect(firstResult.status, firstResult.message).toBe('success');
    subjectId = String(firstResult.subject_id || '');

    const secondResult = await postSubjectForm(page, {
      action: 'add_subject',
      subject_name: secondName,
      class_name: secondClass,
      section: secondSection,
      technology_id: '',
      teacher_id: '',
    });
    expect(secondResult.status, secondResult.message).toBe('success');
    const secondId = String(secondResult.subject_id || '');
    const card = name => page.locator('.subject-group-card').filter({ hasText: name });

    // Keep the Students module's delegated listeners alive while exercising Subjects.
    await page.evaluate(() => window.loadModule('students.php'));
    await expect(page.locator('.students-page-wrap #classFilter')).toBeVisible();
    await expect.poll(() => page.evaluate(() => typeof window.filterStudents)).toBe('function');
    await loadSubjects(page);
    await searchSubjects(page, `${subjectPrefix}Filter_`);
    await expect(card(firstName)).toBeVisible();
    await expect(card(secondName)).toBeVisible();

    await selectSubjectFilter(page, '#classFilter', firstClass);
    await expect(card(firstName)).toBeVisible();
    await expect(card(secondName)).toHaveCount(0);

    if (secondSection) {
      await loadSubjects(page, `${subjectPrefix}Filter_`);
      await selectSubjectFilter(page, '#sectionFilter', secondSection);
      await expect(card(firstName)).toHaveCount(0);
      await expect(card(secondName)).toBeVisible();
    }

    await loadSubjects(page, `${subjectPrefix}Filter_`);
    await selectSubjectFilter(page, '#techFilter', technologyId);
    await expect(card(firstName)).toBeVisible();
    await expect(card(secondName)).toHaveCount(0);

    await loadSubjects(page, `${subjectPrefix}Filter_`);
    await selectSubjectFilter(page, '#teacherFilter', teacherId);
    await expect(card(firstName)).toBeVisible();
    await expect(card(secondName)).toHaveCount(0);

    await loadSubjects(page, `${subjectPrefix}Filter_`);
    await selectSubjectFilter(page, '#teacherFilter', 'unassigned');
    await expect(card(firstName)).toHaveCount(0);
    await expect(card(secondName)).toBeVisible();

    const archiveResult = await postSubjectAction(page, 'archive_subject', secondId);
    expect(archiveResult.status, archiveResult.message).toBe('success');
    await loadSubjects(page, `${subjectPrefix}Filter_`);
    await expect(card(firstName)).toBeVisible();
    await expect(card(secondName)).toHaveCount(0);

    await selectSubjectFilter(page, '#archiveFilter', 'archived');
    await expect(card(firstName)).toHaveCount(0);
    await expect(card(secondName)).toBeVisible();
    await expect(card(secondName)).toContainText('Archived');
  });

  test('19.04: teacher sees only assigned subjects and all direct mutations are rejected', async ({ page }) => {
    test.skip(!credentials.teacher.email || !credentials.teacher.password, 'SKIPPED: Teacher test credentials not configured');
    const suffix = Date.now().toString(36).toUpperCase();
    const assignedName = `${subjectPrefix}TeacherOwn_${suffix}`;
    const hiddenName = `${subjectPrefix}TeacherHidden_${suffix}`;
    const addForm = page.locator('.js-add-subject-form');
    const className = await selectFirstValue(addForm.locator('[name="class_name"]'));
    const technologyId = credentials.teacher.technologyId;
    expect(technologyId, 'Dedicated E2E teacher must have a configured program').toMatch(/^\d+$/);
    await addForm.locator('[name="technology_id"]').selectOption(technologyId, { force: true });
    const teacherOption = addForm.locator('[name="teacher_id"] option').filter({ hasText: 'E2E Test Teacher' }).first();
    const teacherId = await teacherOption.getAttribute('value');
    expect(teacherId, 'Dedicated E2E teacher must be available for Subject assignment').toMatch(/^\d+$/);

    const assignedResult = await postSubjectForm(page, {
      action: 'add_subject',
      subject_name: assignedName,
      class_name: className,
      technology_id: technologyId,
      teacher_id: teacherId,
    });
    expect(assignedResult.status, assignedResult.message).toBe('success');
    subjectId = String(assignedResult.subject_id || '');

    const hiddenResult = await postSubjectForm(page, {
      action: 'add_subject',
      subject_name: hiddenName,
      class_name: className,
      technology_id: technologyId,
    });
    expect(hiddenResult.status, hiddenResult.message).toBe('success');

    const auth = new AuthHelper(page);
    await auth.logout();
    await auth.login(credentials.teacher.email, credentials.teacher.password);
    await page.goto('student_management/index.php?module=subjects.php', { waitUntil: 'domcontentloaded' });
    await page.waitForURL(/\/subjects(?:\?|$)/);
    await expect(page.locator('#subjectSearch')).toBeVisible({ timeout: 15000 });
    await loadSubjects(page, `${subjectPrefix}Teacher`);

    const assignedCard = page.locator('.subject-group-card').filter({ hasText: assignedName });
    await expect(assignedCard).toBeVisible();
    await expect(page.locator('.subject-group-card').filter({ hasText: hiddenName })).toHaveCount(0);
    await expect(page.locator('.js-add-subject-form')).toHaveCount(0);
    await expect(page.locator('button[data-bs-target="#importSubjectsModal"]')).toHaveCount(0);
    await expect(page.locator('.subject-page-actions a[href*="export=csv"]')).toHaveCount(1);
    await expect(page.locator('#teacherFilter')).toHaveCount(0);
    await expect(assignedCard.locator('.js-edit-subject, .js-archive-subject, .js-restore-subject')).toHaveCount(0);

    for (const fields of [
      { action: 'add_subject', subject_name: `${subjectPrefix}Forged_${suffix}`, class_name: className, technology_id: technologyId },
      { action: 'update_subject', subject_id: subjectId, subject_name: `${assignedName}_FORGED` },
      { action: 'archive_subject', subject_id: subjectId },
      { action: 'delete_subject', subject_id: subjectId },
    ]) {
      const result = await postSubjectForm(page, fields);
      expect(result.status).toBe('error');
      expect(result.message).toBe('Teachers have read-only access to assigned subjects.');
    }
  });
});
