// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const subjectPrefix = 'E2E_TEST_Subject_';

async function selectFirstValue(select) {
  const value = await select.locator('option:not([value=""]):not([disabled])').first().getAttribute('value');
  expect(value, `Expected an available option in ${await select.getAttribute('name')}`).toBeTruthy();
  await select.selectOption(value);
  return value;
}

async function postSubjectForm(page, fields) {
  return page.evaluate(async formFields => {
    const csrfElement = document.querySelector('input[name="csrf_token"], meta[name="csrf-token"]');
    const csrfToken = csrfElement?.getAttribute('value') || csrfElement?.getAttribute('content') || '';
    const formData = new FormData();
    Object.entries(formFields).forEach(([name, value]) => formData.append(name, String(value)));
    formData.append('csrf_token', csrfToken);
    formData.append('ajax', '1');

    const response = await fetch('subjects.php?ajax=1', {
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
  await expect(page.locator(selector)).toHaveValue(value);
}

async function cleanupTestSubjects(page) {
  for (const archived of [false, true]) {
    await loadSubjects(page, subjectPrefix, archived);
    const ids = archived
      ? await page.locator('.archive-subject-form input[name="subject_id"]').evaluateAll(elements => elements.map(element => element.value))
      : await page.locator('.js-edit-subject[data-subject-id]').evaluateAll(elements => elements.map(element => element.dataset.subjectId));

    for (const id of ids.filter(Boolean)) {
      await postSubjectAction(page, 'force_delete_subject', id);
    }
  }
  await loadSubjects(page);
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
    await expect(page.locator('.js-add-subject-form')).toBeVisible({ timeout: 15000 });
    await cleanupTestSubjects(page);
  });

  test.afterEach(async ({ page }) => {
    try {
      if (!await page.locator('.js-add-subject-form').isVisible().catch(() => false)) {
        const auth = new AuthHelper(page);
        await auth.logout();
        await auth.login(credentials.admin.email, credentials.admin.password);
        await page.goto('student_management/index.php?module=subjects.php', { waitUntil: 'domcontentloaded' });
      }
      if (!page.url().includes('student_management')) {
        await page.goto('student_management/index.php?module=subjects.php', { waitUntil: 'domcontentloaded' });
      }
      await expect(page.locator('input[name="csrf_token"]').first()).toBeAttached({ timeout: 10000 });
      if (subjectId) await postSubjectAction(page, 'force_delete_subject', subjectId);
      await cleanupTestSubjects(page);
    } catch {
      // The test verifies deletion itself; this is only a final safety net.
    }
  });

  test('19.01: create, edit assignment, archive, restore, and safely delete', async ({ page }) => {
    const suffix = Date.now().toString(36).toUpperCase();
    const initialName = `${subjectPrefix}${suffix}`;
    const updatedName = `${initialName}_EDITED`;
    const initialCode = `E2E-${suffix}`.slice(0, 20);
    const updatedCode = `U-${suffix}`.slice(0, 20);
    const addForm = page.locator('.js-add-subject-form');

    await selectFirstValue(addForm.locator('[name="class_name"]'));
    await selectFirstValue(addForm.locator('[name="technology_id"]'));

    const sectionOptions = addForm.locator('[name="section"] option:not([value=""]):not([disabled])');
    if (await sectionOptions.count()) {
      await addForm.locator('[name="section"]').selectOption(await sectionOptions.first().getAttribute('value'));
    }

    const teacherSelect = addForm.locator('[name="teacher_id"]');
    const teacherId = await selectFirstValue(teacherSelect);
    const teacherName = (await teacherSelect.locator(`option[value="${teacherId}"]`).textContent())?.trim() || '';

    await addForm.locator('[name="subject_name"]').fill(initialName);
    await addForm.locator('[name="code"]').fill(initialCode);
    await addForm.locator('[name="subject_type"]').selectOption('theory');
    await addForm.locator('[name="credit_hours"]').fill('3');
    await addForm.locator('[name="weekly_periods"]').fill('4');

    const [createResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('subjects.php?ajax=1') && response.request().method() === 'POST'),
      addForm.locator('button[type="submit"]').click(),
    ]);
    const createResult = await createResponse.json();
    expect(createResult.status, createResult.message).toBe('success');
    await page.waitForTimeout(300);
    await loadSubjects(page, initialName);

    let subjectCard = page.locator('.subject-card').filter({ hasText: initialName });
    await expect(subjectCard).toBeVisible({ timeout: 15000 });
    await expect(subjectCard).toContainText(initialCode);
    await expect(subjectCard).toContainText(teacherName);
    await expect(subjectCard).toContainText('3 credits · 4 periods/week');

    const editButton = subjectCard.locator('.js-edit-subject');
    subjectId = await editButton.getAttribute('data-subject-id') || '';
    expect(subjectId).toMatch(/^\d+$/);
    await editButton.click();

    const editModal = page.locator('#editSubjectModal');
    await expect(editModal).toBeVisible();
    await editModal.locator('#editSubjectName').fill(updatedName);
    await editModal.locator('#editSubjectCode').fill(updatedCode);
    await editModal.locator('#editSubjectType').selectOption('both');
    await editModal.locator('#editSubjectCredits').fill('5');
    await editModal.locator('#editSubjectPeriods').fill('6');
    await editModal.locator('#editSubjectTeacher').selectOption('');

    const [updateResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('subjects.php?ajax=1') && response.request().method() === 'POST'),
      editModal.locator('button[type="submit"]').click(),
    ]);
    const updateResult = await updateResponse.json();
    expect(updateResult.status, updateResult.message).toBe('success');
    await page.waitForTimeout(300);
    await loadSubjects(page, updatedName);

    subjectCard = page.locator('.subject-card').filter({ hasText: updatedName });
    await expect(subjectCard).toBeVisible({ timeout: 15000 });
    await expect(subjectCard).toContainText(updatedCode);
    await expect(subjectCard).toContainText('both');
    await expect(subjectCard).toContainText('5 credits · 6 periods/week');
    await expect(subjectCard).not.toContainText(teacherName);

    await subjectCard.locator('.js-archive-subject').click();
    const confirmModal = page.locator('#smartConfirmModal');
    await expect(confirmModal).toBeVisible();

    const [archiveResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('subjects.php?ajax=1') && response.request().method() === 'POST'),
      confirmModal.locator('#smartConfirmBtn').click(),
    ]);
    const archiveResult = await archiveResponse.json();
    expect(archiveResult.status, archiveResult.message).toBe('success');
    await page.waitForTimeout(300);
    await loadSubjects(page, updatedName, true);
    const archivedCard = page.locator('.subject-card').filter({ hasText: updatedName });
    await expect(archivedCard).toBeVisible({ timeout: 15000 });
    await expect(archivedCard).toContainText('Archived');

    const [restoreResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('subjects.php?ajax=1') && response.request().method() === 'POST'),
      archivedCard.locator('.js-restore-subject').click(),
    ]);
    const restoreResult = await restoreResponse.json();
    expect(restoreResult.status, restoreResult.message).toBe('success');
    await page.waitForTimeout(300);
    await loadSubjects(page, updatedName);

    subjectCard = page.locator('.subject-card').filter({ hasText: updatedName });
    await expect(subjectCard).toBeVisible({ timeout: 15000 });

    const deleteResult = await postSubjectAction(page, 'delete_subject', subjectId);
    if (deleteResult.status === 'error') {
      expect(deleteResult.message).toMatch(/timetable entr(?:y|ies)/i);
      const forceDeleteResult = await postSubjectAction(page, 'force_delete_subject', subjectId);
      expect(forceDeleteResult.status, forceDeleteResult.message).toBe('success');
    } else {
      expect(deleteResult.status, deleteResult.message).toBe('success');
    }

    subjectId = '';
    await loadSubjects(page, updatedName);
    await expect(page.locator('.subject-card').filter({ hasText: updatedName })).toHaveCount(0, { timeout: 15000 });
  });

  test('19.02: clone copies metadata and teacher without code or timetable slots', async ({ page }) => {
    const suffix = Date.now().toString(36).toUpperCase();
    const sourceName = `${subjectPrefix}Clone_${suffix}`;
    const placeholderName = `${subjectPrefix}Target_${suffix}`;
    const sourceClass = `E2E_SRC_${suffix}`;
    const targetClass = `E2E_DST_${suffix}`;
    const sourceCode = `CL-${suffix}`.slice(0, 20);
    const addForm = page.locator('.js-add-subject-form');
    const technologyId = await selectFirstValue(addForm.locator('[name="technology_id"]'));
    const teacherSelect = addForm.locator('[name="teacher_id"]');
    const teacherId = await selectFirstValue(teacherSelect);
    const teacherName = (await teacherSelect.locator(`option[value="${teacherId}"]`).textContent())?.trim() || '';

    const sourceResult = await postSubjectForm(page, {
      action: 'add_subject',
      subject_name: sourceName,
      class_name: sourceClass,
      section: '',
      technology_id: technologyId,
      code: sourceCode,
      subject_type: 'both',
      credit_hours: 4,
      weekly_periods: 5,
      teacher_id: teacherId,
    });
    expect(sourceResult.status, sourceResult.message).toBe('success');
    subjectId = String(sourceResult.subject_id || '');

    const targetResult = await postSubjectForm(page, {
      action: 'add_subject',
      subject_name: placeholderName,
      class_name: targetClass,
      section: '',
      technology_id: technologyId,
    });
    expect(targetResult.status, targetResult.message).toBe('success');

    await loadSubjects(page, sourceName);
    await page.getByRole('button', { name: 'Clone' }).click();
    const cloneModal = page.locator('#cloneSubjectsModal');
    await expect(cloneModal).toBeVisible();
    await cloneModal.locator('[name="source_class"]').selectOption(sourceClass);
    await cloneModal.locator('[name="source_section"]').selectOption('');
    await cloneModal.locator('[name="source_technology"]').selectOption(technologyId);
    await cloneModal.locator('[name="target_class"]').selectOption(targetClass);
    await cloneModal.locator('[name="target_section"]').selectOption('');
    await cloneModal.locator('[name="target_technology"]').selectOption(technologyId);

    const [cloneResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('subjects.php?ajax=1') && response.request().method() === 'POST'),
      cloneModal.locator('button[type="submit"]').click(),
    ]);
    const cloneResult = await cloneResponse.json();
    expect(cloneResult.status, cloneResult.message).toBe('success');
    expect(cloneResult.message).toMatch(/Cloned 1 subject\./);

    await page.waitForTimeout(300);
    await loadSubjects(page, sourceName);
    const clonedCard = page.locator('.subject-card').filter({ hasText: sourceName }).filter({ hasText: `Cls ${targetClass}` });
    await expect(clonedCard).toBeVisible();
    await expect(clonedCard).toContainText('both');
    await expect(clonedCard).toContainText('4 credits · 5 periods/week');
    await expect(clonedCard).toContainText(teacherName);
    await expect(clonedCard).toContainText('Unsch.');
    await expect(clonedCard).not.toContainText(sourceCode);

    await page.getByRole('button', { name: 'Clone' }).click();
    await expect(cloneModal).toBeVisible();
    await cloneModal.locator('[name="source_class"]').selectOption(sourceClass);
    await cloneModal.locator('[name="source_technology"]').selectOption(technologyId);
    await cloneModal.locator('[name="target_class"]').selectOption(targetClass);
    await cloneModal.locator('[name="target_technology"]').selectOption(technologyId);

    const [duplicateResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('subjects.php?ajax=1') && response.request().method() === 'POST'),
      cloneModal.locator('button[type="submit"]').click(),
    ]);
    const duplicateResult = await duplicateResponse.json();
    expect(duplicateResult.status, duplicateResult.message).toBe('success');
    expect(duplicateResult.message).toMatch(/Cloned 0 subjects; skipped 1 duplicate\./);

    await page.waitForTimeout(300);
    await loadSubjects(page, sourceName);
    await expect(page.locator('.subject-card').filter({ hasText: sourceName }).filter({ hasText: `Cls ${targetClass}` })).toHaveCount(1);
  });

  test('19.03: CSV import reports row errors and export neutralizes formulas', async ({ page }) => {
    const suffix = Date.now().toString(36).toUpperCase();
    const subjectName = `${subjectPrefix}CSV_${suffix}`;
    const formulaClass = `=E2E_TEST_CLASS_${suffix}`;
    const subjectCode = `CSV-${suffix}`.slice(0, 20);
    const addForm = page.locator('.js-add-subject-form');
    const technologyId = await selectFirstValue(addForm.locator('[name="technology_id"]'));
    const teacherSelect = addForm.locator('[name="teacher_id"]');
    const teacherId = await selectFirstValue(teacherSelect);
    const teacherName = (await teacherSelect.locator(`option[value="${teacherId}"]`).textContent())?.trim() || '';
    const header = 'Subject,Code,Class,Section,Program,Program ID,Type,Credit Hours,Weekly Periods,Teacher,Teacher ID,Status';
    const rows = [
      [subjectName, subjectCode, formulaClass, '', '', technologyId, 'both', 2, 3, '', teacherId, 'Active'],
      [subjectName, subjectCode, formulaClass, '', '', technologyId, 'both', 2, 3, '', teacherId, 'Active'],
      [`${subjectPrefix}BadProgram_${suffix}`, '', formulaClass, '', '', 2147483647, 'theory', 1, 1, '', '', 'Active'],
      [`${subjectPrefix}BadTeacher_${suffix}`, '', formulaClass, '', '', technologyId, 'theory', 1, 1, '', 2147483647, 'Active'],
      ['', '', formulaClass, '', '', technologyId, 'theory', 1, 1, '', '', 'Active'],
    ];
    const csv = `\uFEFF${header}\n${rows.map(row => row.join(',')).join('\n')}\n`;

    await page.getByRole('button', { name: 'Import' }).click();
    const importModal = page.locator('#importSubjectsModal');
    await expect(importModal).toBeVisible();
    await importModal.locator('[name="subjects_csv"]').setInputFiles({
      name: 'subjects.csv',
      mimeType: 'text/csv',
      buffer: Buffer.from(csv, 'utf8'),
    });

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

    await page.waitForTimeout(300);
    await loadSubjects(page, subjectName);
    const importedCard = page.locator('.subject-card').filter({ hasText: subjectName });
    await expect(importedCard).toBeVisible();
    await expect(importedCard).toContainText(subjectCode);
    await expect(importedCard).toContainText('both');
    await expect(importedCard).toContainText('2 credits · 3 periods/week');
    await expect(importedCard).toContainText(teacherName);
    await expect(importedCard).toContainText('Unsch.');

    const [download] = await Promise.all([
      page.waitForEvent('download'),
      page.getByRole('link', { name: 'Export' }).click(),
    ]);
    const stream = await download.createReadStream();
    const chunks = [];
    for await (const chunk of stream) chunks.push(chunk);
    const exported = Buffer.concat(chunks);
    expect(exported.subarray(0, 3).equals(Buffer.from([0xEF, 0xBB, 0xBF]))).toBe(true);
    const exportedText = exported.toString('utf8');
    expect(exportedText).toContain('Subject,Code,Class,Section,Program,"Program ID",Type,"Credit Hours","Weekly Periods",Teacher,"Teacher ID",Status');
    expect(exportedText).toContain(`'=E2E_TEST_CLASS_${suffix}`);
  });

  test('19.04: manager filters isolate class, section, program, status, and teacher assignment', async ({ page }) => {
    const suffix = Date.now().toString(36).toUpperCase();
    const firstName = `${subjectPrefix}Filter_A_${suffix}`;
    const secondName = `${subjectPrefix}Filter_B_${suffix}`;
    const firstClass = `E2E_CLASS_A_${suffix}`;
    const secondClass = `E2E_CLASS_B_${suffix}`;
    const firstSection = `E2E_SEC_A_${suffix}`;
    const secondSection = `E2E_SEC_B_${suffix}`;
    const addForm = page.locator('.js-add-subject-form');
    const technologyId = await selectFirstValue(addForm.locator('[name="technology_id"]'));
    const teacherId = await selectFirstValue(addForm.locator('[name="teacher_id"]'));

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
    const card = name => page.locator('.subject-card').filter({ hasText: name });

    await loadSubjects(page);
    await searchSubjects(page, `${subjectPrefix}Filter_`);
    await expect(card(firstName)).toBeVisible();
    await expect(card(secondName)).toBeVisible();

    await selectSubjectFilter(page, '#classFilter', firstClass);
    await expect(card(firstName)).toBeVisible();
    await expect(card(secondName)).toHaveCount(0);

    await loadSubjects(page, `${subjectPrefix}Filter_`);
    await selectSubjectFilter(page, '#sectionFilter', secondSection);
    await expect(card(firstName)).toHaveCount(0);
    await expect(card(secondName)).toBeVisible();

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

  test('19.05: teacher sees only assigned subjects and all direct mutations are rejected', async ({ page }) => {
    test.skip(!credentials.teacher.email || !credentials.teacher.password, 'SKIPPED: Teacher test credentials not configured');
    const suffix = Date.now().toString(36).toUpperCase();
    const assignedName = `${subjectPrefix}TeacherOwn_${suffix}`;
    const hiddenName = `${subjectPrefix}TeacherHidden_${suffix}`;
    const className = `E2E_TEACHER_${suffix}`;
    const addForm = page.locator('.js-add-subject-form');
    const technologyId = credentials.teacher.technologyId;
    expect(technologyId, 'Dedicated E2E teacher must have a configured program').toMatch(/^\d+$/);
    await addForm.locator('[name="technology_id"]').selectOption(technologyId);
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
    await expect(page.locator('#subjectSearch')).toBeVisible({ timeout: 15000 });
    await searchSubjects(page, `${subjectPrefix}Teacher`);

    const assignedCard = page.locator('.subject-card').filter({ hasText: assignedName });
    await expect(assignedCard).toBeVisible();
    await expect(page.locator('.subject-card').filter({ hasText: hiddenName })).toHaveCount(0);
    await expect(page.locator('.js-add-subject-form')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Clone' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Import' })).toHaveCount(0);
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
