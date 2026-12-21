// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const studentsScript = path.resolve(__dirname, '../../student_management/assets/js/students.js');

test('missing admission details draft preserves disabled academic fields and clears after save', async ({ page }) => {
  await page.goto('auth/login.php', { waitUntil: 'domcontentloaded' });
  await page.setContent(`
    <form id="editStudentForm" data-provisional="1" data-draft-ready="1" data-record-updated-at="2026-11-04 10:00:00">
      <input name="student_id" value="101">
      <input name="admission_id" value="202">
      <input name="address" id="edit_address">
      <input name="phone" id="edit_phone">
      <input name="parent_phone" id="edit_parent_phone">
      <input name="email" id="edit_email">
      <div id="edit_email_availability"></div>
      <select name="department_id" id="edit_department_id"><option value="4">Engineering</option></select>
      <select name="technology_id" id="edit_technology_id"><option value="8" data-dept="4">Electrical</option></select>
      <input name="class_name" id="edit_class_name" value="1st Year">
      <select name="section" id="edit_section"></select>
      <input name="roll_no" id="edit_roll_no">
      <div id="edit_roll_number_hint"></div>
      <input type="checkbox" name="skip_previous_academic" id="edit_skip_previous_academic" value="1">
      <input name="previous_academic_record_status" id="edit_previous_academic_record_status">
      <div id="edit_academic_record_pending_note"></div>
      <div id="edit_academic_record_status_badge"></div>
      <div id="edit_academic_record_fields_wrap">
        <div id="edit_academic_record_overlay"></div>
        <div id="edit_academic_record_fields">
          <input name="ssc_exam_passed" id="edit_ssc_exam_passed">
          <select id="edit_ssc_exam_passed_choice"><option value="SSC/KHI">SSC/KHI</option></select>
          <input id="edit_ssc_exam_passed_other">
          <input name="ssc_roll_no" id="edit_ssc_roll_no">
        </div>
      </div>
      <input name="domicile_province" id="edit_domicile_province">
      <input name="domicile_city" id="edit_domicile_city">
      <input name="domicile_district" id="edit_domicile_district">
      <input name="domicile_town" id="edit_domicile_town">
      <input id="edit_domicile_location_display">
      <div class="fee-plans-builder-card"><input name="fee_plan_test" value="must-not-save"></div>
      <input type="file" name="student_image">
    </form>
  `);
  await page.evaluate(() => {
    window.scholarStudentClassSections = { '1st Year': ['A', 'B'] };
    window.currentCsrfToken = 'test';
    window.fetch = async () => ({ ok: true, json: async () => ({ available: true, locations: {} }) });
    window.showToast = () => {};
    window.bootstrap = { Modal: { getOrCreateInstance: () => ({ show() {}, hide() {} }) } };
  });

  const source = fs.readFileSync(studentsScript, 'utf8').replace(
    '    function setEditEmailAvailability',
    '    window.__admissionDraftTest = { saveEditStudentDraft, scheduleEditStudentDraft, clearEditStudentDraft, restoreEditStudentDraft };\n\n    function setEditEmailAvailability'
  );
  await page.route('**/draft-test.js', route => route.fulfill({ contentType: 'application/javascript', body: source }));
  await page.addScriptTag({ url: new URL('draft-test.js', test.info().project.use.baseURL).href });

  await page.locator('#edit_address').fill('Draft address');
  await page.locator('#edit_ssc_roll_no').fill('SSC-DRAFT-1');
  await page.locator('#edit_skip_previous_academic').check();
  await page.evaluate(() => window.__admissionDraftTest.scheduleEditStudentDraft(document.getElementById('editStudentForm')));
  await page.waitForTimeout(300);

  const stored = await page.evaluate(() => JSON.parse(sessionStorage.getItem('scholaraims:admission-details-draft:v1:101:202')));
  expect(stored.fields.address).toBe('Draft address');
  expect(stored.fields.ssc_roll_no).toBe('SSC-DRAFT-1');
  expect(stored.fields.skip_previous_academic).toBe(true);
  expect(stored.fields.fee_plan_test).toBeUndefined();
  expect(stored.fields.student_image).toBeUndefined();

  await page.locator('#edit_address').fill('');
  await page.locator('#edit_skip_previous_academic').uncheck();
  await page.evaluate(() => window.__admissionDraftTest.restoreEditStudentDraft(document.getElementById('editStudentForm')));
  await expect(page.locator('#edit_address')).toHaveValue('Draft address');
  await expect(page.locator('#edit_ssc_roll_no')).toHaveValue('SSC-DRAFT-1');
  await expect(page.locator('#edit_skip_previous_academic')).toBeChecked();

  await page.evaluate(() => window.__admissionDraftTest.clearEditStudentDraft(document.getElementById('editStudentForm')));
  expect(await page.evaluate(() => sessionStorage.getItem('scholaraims:admission-details-draft:v1:101:202'))).toBeNull();
});
