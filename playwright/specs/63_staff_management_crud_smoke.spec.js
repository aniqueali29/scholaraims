// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_staff_comm_config_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
let fixture;

function runFixture(action) {
  const adminEmailArg = credentials.admin?.email ? `--admin-email=${credentials.admin.email}` : '';
  const args = [fixtureScript, `--action=${action}`, adminEmailArg].filter(Boolean);
  const output = execFileSync(phpBinary, args, { encoding: 'utf8' }).trim();
  return action === 'seed' ? JSON.parse(output) : null;
}

async function assertStillOnStaffManagement(page) {
  await page.waitForLoadState('domcontentloaded').catch(() => {});
  expect(page.url()).not.toMatch(/\/dashboard(?:\?|$|#)/i);
  expect(page.url()).toMatch(/(?:staff-management|staff_management\.php)/i);
  await expect(page.locator('.sa-module-page')).toBeVisible({ timeout: 15000 });
}

async function openRowAction(page, rowText, action) {
  const row = page.locator('tr', { hasText: rowText }).first();
  await expect(row).toBeVisible({ timeout: 10000 });
  await row.locator('.action-btn').click();
  const menu = page.locator('.staff-dropdown.show').first();
  await expect(menu).toBeVisible();
  const menuBox = await menu.boundingBox();
  const viewport = page.viewportSize();
  expect(menuBox).not.toBeNull();
  expect(menuBox.y).toBeGreaterThanOrEqual(0);
  expect(menuBox.y + menuBox.height).toBeLessThanOrEqual(viewport.height);
  await menu.locator(`[data-staff-action="${action}"]`).first().click();
}

async function confirmSmart(page) {
  const modal = page.locator('#smartConfirmModal');
  await expect(modal).toBeVisible({ timeout: 5000 });
  await modal.locator('#smartConfirmBtn').click();
}

async function searchStaff(page, text) {
  const search = page.locator('#staffSearchInput');
  await search.fill(text);
  await search.press('Enter');
  await page.waitForTimeout(700);
}

async function selectFirstAvailableOption(select) {
  const value = await select.locator('option:not([value=""])').first().getAttribute('value');
  expect(value).toBeTruthy();
  await select.selectOption(value);
}

test.describe('Phase 4.7 — Staff Management critical CRUD smoke', () => {
  test.beforeAll(() => {
    if (!credentials.admin.email || !credentials.admin.password) return;
    fixture = runFixture('seed');
  });

  test.afterAll(() => {
    if (fixture) runFixture('cleanup');
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('63.01: add, edit, access, reset, deactivate, and delete stay inside Staff Management', async ({ page }) => {
    const nativeDialogs = [];
    const consoleErrors = [];
    page.on('dialog', dialog => {
      nativeDialogs.push(dialog.message());
      dialog.dismiss();
    });
    page.on('console', msg => {
      if (msg.type() === 'error') consoleErrors.push(msg.text());
    });

    const suffix = Date.now().toString().slice(-6);
    const staffName = `E2E_SCC_UI_Create_${suffix}`;
    const editedName = `${staffName}_Edited`;
    const username = `e2e.staff.${suffix}`;
    const editedUsername = `${username}.edited`;

    await page.goto('student_management/index.php?module=settings/staff_management.php', { waitUntil: 'domcontentloaded' });
    await assertStillOnStaffManagement(page);

    await page.locator('[data-staff-action="open-add"]').first().click();
    const addModal = page.locator('#addStaffModal');
    await expect(addModal).toBeVisible({ timeout: 10000 });
    await addModal.locator('input[name="name"]').fill(staffName);
    await addModal.locator('input[name="email"]').fill(`${staffName.toLowerCase()}@scholaraims.test`);
    await expect(addModal.locator('#add_username')).not.toHaveValue('');
    await addModal.locator('#add_username').fill(username);
    await addModal.locator('#add_staff_phone').fill('+923001234567');
    await addModal.locator('#add_role').selectOption('teacher');
    await addModal.locator('#add_staff_status').selectOption('active');
    await selectFirstAvailableOption(addModal.locator('#add_staff_department_id'));
    await addModal.locator('#add_department_tech').selectOption(`${fixture.department_id}|0`);
    await addModal.locator('#add_tech_select').selectOption(String(fixture.technology_id));
    await addModal.locator('[data-staff-submit="add-staff"] button[type="submit"], button[type="submit"]').last().click();

    const passwordModal = page.locator('#passwordDisplayModal');
    await expect(passwordModal).toBeVisible({ timeout: 15000 });
    await assertStillOnStaffManagement(page);
    await page.locator('#pwdModalCloseBtn').click();
    await assertStillOnStaffManagement(page);

    await searchStaff(page, staffName);
    await openRowAction(page, staffName, 'edit-staff');
    const editModal = page.locator('#editStaffModal');
    await expect(editModal).toBeVisible({ timeout: 10000 });
    await expect(editModal.locator('#edit_username')).toHaveValue(username);
    await editModal.locator('#edit_name').fill(editedName);
    await editModal.locator('#edit_username').fill(editedUsername);
    await editModal.locator('#edit_role').selectOption('teacher');
    await editModal.locator('#edit_department_tech').selectOption(`${fixture.department_id}|0`);
    await editModal.locator('#edit_tech_select').selectOption(String(fixture.technology_id));
    await editModal.locator('button[type="submit"]').last().click();
    await expect(editModal).toBeHidden({ timeout: 15000 });
    await assertStillOnStaffManagement(page);

    await searchStaff(page, editedName);
    await openRowAction(page, editedName, 'manage-access');
    const accessModal = page.locator('#manageAccessModal');
    await expect(accessModal).toBeVisible({ timeout: 10000 });
    const permissionBox = accessModal.locator('input.access-perm').first();
    if (await permissionBox.count()) {
      await permissionBox.setChecked(!(await permissionBox.isChecked()));
    }
    await accessModal.locator('button[type="submit"]').click();
    await expect(accessModal).toBeHidden({ timeout: 15000 });
    await assertStillOnStaffManagement(page);

    await searchStaff(page, editedName);
    await openRowAction(page, editedName, 'reset-password');
    const resetModal = page.locator('#resetPasswordModal');
    await expect(resetModal).toBeVisible({ timeout: 10000 });
    await expect(resetModal.locator('#reset_mode_link')).toBeChecked();
    await resetModal.locator('label[for="reset_mode_direct"]').click();
    await expect(resetModal.locator('#directPasswordFields')).toBeVisible();
    await resetModal.locator('#staff_new_password').fill(`E2E_Direct_${suffix}!`);
    await resetModal.locator('#staff_confirm_password').fill(`E2E_Direct_${suffix}!`);
    await expect(resetModal.locator('#resetPasswordSubmit')).toHaveText('Set New Password');
    await resetModal.locator('button[type="submit"]').click();
    await expect(passwordModal).toBeVisible({ timeout: 15000 });
    await expect(passwordModal.locator('#pwdModalTitle')).toHaveText('Password Updated');
    await expect(passwordModal.locator('#pwdModalDesc')).toContainText('older reset links are no longer valid');
    await expect(passwordModal.locator('#pwdResultTitle')).toHaveCount(0);
    await assertStillOnStaffManagement(page);
    await page.locator('#pwdModalCloseBtn').click();
    await assertStillOnStaffManagement(page);

    await searchStaff(page, editedName);
    const activeRow = page.locator('tr', { hasText: editedName }).first();
    await activeRow.locator('.action-btn').click();
    const activeMenu = page.locator('.staff-dropdown.show').first();
    await activeMenu.locator('[data-staff-action="toggle-status-submenu"]').click();
    await activeMenu.locator('[data-staff-action="change-status"][data-status="inactive"]').click();
    await confirmSmart(page);
    await page.waitForTimeout(1000);
    await assertStillOnStaffManagement(page);

    await page.locator('#staffStatusFilter').selectOption('inactive');
    await page.waitForTimeout(700);
    await searchStaff(page, editedName);
    const inactiveRow = page.locator('tr', { hasText: editedName }).first();
    await expect(inactiveRow).toBeVisible({ timeout: 10000 });
    await inactiveRow.locator('.action-btn').click();
    await page.locator('.staff-dropdown.show [data-staff-action="delete-staff"]').first().click();
    await confirmSmart(page);
    await page.waitForTimeout(1200);
    await assertStillOnStaffManagement(page);

    await searchStaff(page, editedName);
    await expect(page.locator('tr', { hasText: editedName })).toHaveCount(0);
    expect(nativeDialogs).toHaveLength(0);
    expect(consoleErrors.filter(e => /Fatal error|Uncaught|TypeError|ReferenceError/i.test(e))).toHaveLength(0);
  });
});
