// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_timetable_teacher_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
const prefix = `E2E_TEST_TT_${Date.now().toString(36).toUpperCase()}_`;
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.admin.email, prefix], { encoding: 'utf8' }).trim());
}

async function postSlot(page, fields) {
  return page.evaluate(async slotFields => {
    const formData = new FormData();
    Object.entries(slotFields).forEach(([name, value]) => formData.append(name, String(value)));
    formData.append('action', 'save_slot');
    formData.append('csrf_token', window.TIMETABLE_CONFIG?.csrfToken || '');
    const response = await fetch('timetables.php?ajax=1', { method: 'POST', body: formData });
    return response.json();
  }, fields);
}

async function updateSubjectTeacher(page, teacherId) {
  return page.evaluate(async fields => {
    const formData = new FormData();
    Object.entries(fields).forEach(([name, value]) => formData.append(name, String(value)));
    formData.append('action', 'update_subject');
    formData.append('ajax', '1');
    formData.append('csrf_token', window.TIMETABLE_CONFIG?.csrfToken || '');
    const response = await fetch('subjects.php?ajax=1', { method: 'POST', body: formData });
    return response.json();
  }, {
    subject_id: fixture.mainSubjectId,
    subject_name: `${prefix}MAIN_SUBJECT`,
    subject_type: 'theory',
    code: '',
    credit_hours: '',
    weekly_periods: '',
    teacher_id: teacherId,
  });
}

test.describe('Phase 2.3 — Timetable teacher workflows', () => {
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
    const query = new URLSearchParams({ module: 'timetables.php', view: 'class', class: fixture.mainClass, technology: String(fixture.technologyId) });
    await page.goto(`student_management/index.php?${query}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.js-open-slot-modal')).toBeVisible({ timeout: 15000 });
  });

  test('20.01: default preselection, explicit override, repeat days, and clearing on edit', async ({ page }) => {
    await page.locator('.js-open-slot-modal').click();
    await expect(page.locator('#slotModal')).toBeVisible();
    await page.locator('#subjectInp').selectOption(String(fixture.mainSubjectId));
    await expect(page.locator('#staffInp')).toHaveValue(String(fixture.defaultTeacherId));
    await page.locator('#staffInp').selectOption(String(fixture.overrideTeacherId));
    await page.locator('#dayInp').selectOption('Monday');
    await page.locator('#startInp').fill('09:00');
    await page.locator('#endInp').fill('10:00');
    await page.locator('label[for="rep-Tuesday"]').click();
    await page.locator('label[for="rep-Wednesday"]').click();

    const [saveResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('timetables.php?ajax=1') && response.request().method() === 'POST' && response.request().postData()?.includes('save_slot')),
      page.locator('.js-save-slot').click(),
    ]);
    const saveResult = await saveResponse.json();
    expect(saveResult.status, saveResult.message).toBe('success');
    expect(saveResult.message).toContain('3 slots');

    for (const day of ['Monday', 'Tuesday', 'Wednesday']) {
      const card = page.locator(`#day-${day} .tt-card[data-json*='${fixture.mainSubjectId}']`);
      await expect(card).toHaveCount(1, { timeout: 15000 });
      expect(JSON.parse(await card.getAttribute('data-json')).staff_id).toBe(fixture.overrideTeacherId);
    }

    const mondayCard = page.locator(`#day-Monday .tt-card[data-json*='${fixture.mainSubjectId}']`);
    await mondayCard.click();
    await expect(page.locator('#modalTitle')).toHaveText('Edit Slot');
    await expect(page.locator('#staffInp')).toHaveValue(String(fixture.overrideTeacherId));
    await page.locator('#staffInp').selectOption('0');

    const [editResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('timetables.php?ajax=1') && response.request().method() === 'POST' && response.request().postData()?.includes('save_slot')),
      page.locator('.js-save-slot').click(),
    ]);
    const editResult = await editResponse.json();
    expect(editResult.status, editResult.message).toBe('success');

    const updatedMonday = page.locator(`#day-Monday .tt-card[data-json*='${fixture.mainSubjectId}']`);
    await expect(updatedMonday).toContainText('TBA', { timeout: 15000 });
    expect(JSON.parse(await updatedMonday.getAttribute('data-json')).staff_id).toBeNull();
  });

  test('20.02: teacher conflicts and blocked-teacher submissions are rejected', async ({ page }) => {
    const base = {
      technology_id: fixture.technologyId,
      section: 'A',
      day: 'Thursday',
      start_time: '11:00',
      end_time: '12:00',
      room_number: '',
    };
    const conflictSeed = await postSlot(page, {
      ...base,
      class_name: fixture.conflictClass,
      subject_id: fixture.conflictSubjectId,
      staff_id: fixture.overrideTeacherId,
    });
    expect(conflictSeed.status, conflictSeed.message).toBe('success');

    const conflict = await postSlot(page, {
      ...base,
      class_name: fixture.mainClass,
      subject_id: fixture.mainSubjectId,
      staff_id: fixture.overrideTeacherId,
    });
    expect(conflict.status).toBe('error');
    expect(conflict.message).toContain('Teacher busy on Thursday');

    const blocked = await postSlot(page, {
      ...base,
      day: 'Friday',
      class_name: fixture.mainClass,
      subject_id: fixture.mainSubjectId,
      staff_id: fixture.blockedTeacherId,
    });
    expect(blocked.status).toBe('error');
    expect(blocked.message).toContain('selected teacher is not valid');
    await expect(page.locator(`#staffInp option[value='${fixture.blockedTeacherId}']`)).toHaveCount(0);
  });

  test('20.03: changing the subject default teacher preserves existing timetable assignments', async ({ page }) => {
    const saved = await postSlot(page, {
      technology_id: fixture.technologyId,
      class_name: fixture.mainClass,
      subject_id: fixture.mainSubjectId,
      staff_id: fixture.defaultTeacherId,
      section: 'A',
      day: 'Saturday',
      start_time: '13:00',
      end_time: '14:00',
      room_number: '',
    });
    expect(saved.status, saved.message).toBe('success');

    const updated = await updateSubjectTeacher(page, fixture.overrideTeacherId);
    expect(updated.status, updated.message).toBe('success');

    const responsePromise = page.waitForResponse(response => response.url().includes('timetables.php') && response.request().method() === 'GET');
    await page.evaluate(({ className, technologyId }) => {
      window.loadModule(`timetables.php?view=class&class=${encodeURIComponent(className)}&technology=${technologyId}`);
    }, { className: fixture.mainClass, technologyId: fixture.technologyId });
    await responsePromise;

    const card = page.locator(`#day-Saturday .tt-card[data-json*='${fixture.mainSubjectId}']`);
    await expect(card).toHaveCount(1, { timeout: 15000 });
    const slot = JSON.parse(await card.getAttribute('data-json'));
    expect(slot.staff_id).toBe(fixture.defaultTeacherId);
    await expect(card).toContainText(`${prefix}DEFAULT`);
  });
});
