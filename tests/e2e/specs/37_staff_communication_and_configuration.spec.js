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
  const args = action === 'cleanup' 
    ? [fixtureScript, '--action=cleanup', adminEmailArg].filter(Boolean)
    : [fixtureScript, '--action=seed', adminEmailArg].filter(Boolean);
  const output = execFileSync(phpBinary, args, { encoding: 'utf8' }).trim();
  if (action === 'cleanup') return null;
  return JSON.parse(output);
}

test.describe('Phase 4.6 — Staff, Communication & Configuration Verification', () => {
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

  test('37.01: Staff Management loads personnel directory, filters by search, and displays role/program badges', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=settings/staff_management.php', { waitUntil: 'domcontentloaded' });

    // Verify main header and controls
    await expect(page.locator('.sa-module-page')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#staffSearchInput')).toBeVisible();
    await expect(page.locator('#roleFilter')).toBeVisible();
    await expect(page.locator('#deptFilter')).toBeVisible();

    // Search for active test staff member
    const searchInput = page.locator('#staffSearchInput');
    await searchInput.fill('Active_Teacher');
    await page.waitForTimeout(600);

    // Verify staff row exists
    const staffRow = page.locator('tr:has-text("Active_Teacher")');
    await expect(staffRow).toBeVisible({ timeout: 10000 });
    await expect(staffRow.locator('.staff-role-badge')).toBeVisible();
    await expect(staffRow.locator('.staff-department')).toContainText('Department');

    // Verify technology program badge is rendered
    await expect(staffRow.locator('.staff-tech-badge')).toBeVisible();

    // Ensure no uncaught fatal errors
    expect(errors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });

  test('37.02: Role & Authority Management loads system/custom role cards and opens permission matrix modal', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=settings/role_management.php', { waitUntil: 'domcontentloaded' });

    // Assert role cards container renders
    const pageContainer = page.locator('.sa-module-page');
    await expect(pageContainer).toBeVisible({ timeout: 15000 });

    // Check presence of custom role created by fixture
    const customRoleCard = page.locator('.card:has-text("Lab_Manager")');
    await expect(customRoleCard).toBeVisible({ timeout: 10000 });

    // Click edit on the custom role to open 24-module permission matrix modal
    const editBtn = customRoleCard.locator('[data-role-action="edit-role"]');
    await expect(editBtn).toBeVisible();
    await editBtn.click();

    // Modal should become visible and render permission checkboxes
    const editModal = page.locator('#editRoleModal');
    await expect(editModal).toBeVisible({ timeout: 10000 });
    await expect(editModal.locator('input[type="checkbox"][name="permissions[]"]')).toHaveCount(24);

    // Ensure save button is present
    await expect(editModal.locator('button[type="submit"]')).toBeVisible();

    // Close modal
    const closeBtn = editModal.locator('.btn-close');
    if (await closeBtn.isVisible()) {
      await closeBtn.click();
    }

    expect(errors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });

  test('37.03: Campus Announcements module loads notice board and verifies broadcast announcement', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=announcements.php', { waitUntil: 'domcontentloaded' });

    // Check announcement module elements
    const annContainer = page.locator('#announcementsContainer, .announcements-container, .announcement-card, tr:has-text("Examination Guidelines")');
    await expect(annContainer.first()).toBeVisible({ timeout: 15000 });

    // Verify test fixture announcement is listed
    const noticeText = page.locator('text=Examination Guidelines');
    await expect(noticeText.first()).toBeVisible({ timeout: 10000 });

    // Verify Add Announcement button is present
    const addBtn = page.locator('[data-bs-target="#newAnnouncementModal"], #btnNewAnnouncement, button:has-text("Announcement")');
    await expect(addBtn.first()).toBeVisible();

    expect(errors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });

  test('37.04: Module Configuration renders parent toggles and enforces dependency rules', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=settings/module_management.php', { waitUntil: 'domcontentloaded' });

    // Assert parent modules are visible
    await expect(page.locator('#mod_core_setup')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#mod_announcements')).toBeVisible();

    // Sub-modules must not be standalone root toggles
    await expect(page.locator('#mod_timetable')).toHaveCount(0);
    await expect(page.locator('#mod_communication_logs')).toHaveCount(0);

    // Save button must be accessible
    await expect(page.locator('[data-module-action="save-settings"]')).toBeVisible();

    const pageText = await page.locator('body').innerText();
    expect(pageText).not.toMatch(/(?:Warning|Notice|Fatal error):\s+.*\.php/i);
    expect(errors.filter(e => e.includes('Fatal error') || e.includes('Uncaught exception'))).toHaveLength(0);
  });
});
