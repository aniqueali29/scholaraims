const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { execSync } = require('child_process');

test.describe('Phase 13 — Repeated SPA Module Initialization & Event Listener Deduplication', () => {
  const credentials = getTestCredentials();
  let auth;

  test.beforeAll(() => {
    try {
      execSync('C:\\xampp\\php\\php.exe -r "require \'connection/db_config.php\'; $conn->query(\\"UPDATE app_settings SET setting_value=\'math\' WHERE setting_key=\'captcha_provider\'\\");"', { cwd: 'c:\\xampp\\htdocs\\scholaraims' });
    } catch (e) {}
  });

  test.afterAll(() => {
    try {
      execSync('C:\\xampp\\php\\php.exe -r "require \'connection/db_config.php\'; $conn->query(\\"DELETE FROM departments WHERE name LIKE \'E2E_%\'\\");"', { cwd: 'c:\\xampp\\htdocs\\scholaraims' });
    } catch (e) {}
  });

  test.beforeEach(async ({ page }) => {
    auth = new AuthHelper(page);
  });

  test('09.01: Repeated Departments SPA navigation maintains single event listener, single requests, single toasts, and zero console errors', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    // 1. Authenticate as Admin
    await auth.login(credentials.admin.email, credentials.admin.password);

    // 2. Execute SPA navigation cycle: Dashboard -> Departments -> Students -> Departments -> Fees -> Departments
    const sequence = [
      { name: 'Dashboard', file: 'dashboard_home.php' },
      { name: 'Departments', file: 'departments.php' },
      { name: 'Students', file: 'students.php' },
      { name: 'Departments', file: 'departments.php' },
      { name: 'Fees', file: 'fees.php' },
      { name: 'Departments', file: 'departments.php' },
    ];

    for (const step of sequence) {
      await page.evaluate((mod) => {
        if (typeof window.loadModule === 'function') {
          window.loadModule(mod);
        } else {
          throw new Error('window.loadModule is not defined');
        }
      }, step.file);

      await page.waitForResponse(resp => resp.url().includes(step.file) && resp.status() === 200, { timeout: 10000 });
      await page.waitForTimeout(300);
    }

    // 3. Verify event listeners are deduplicated / window.departmentHandlersBound is true
    const handlersBound = await page.evaluate(() => window.departmentHandlersBound);
    expect(handlersBound).toBe(true);

    // Track network requests to departments.php
    let addReqCount = 0;
    let editReqCount = 0;
    let deleteReqCount = 0;

    page.on('request', (req) => {
      if (req.url().includes('departments.php') && req.method() === 'POST') {
        const postData = req.postData() || '';
        if (postData.includes('action=add_department') || postData.includes('name="action"\r\n\r\nadd_department') || postData.includes('add_department')) {
          addReqCount++;
        }
        if (postData.includes('action=edit_department') || postData.includes('name="action"\r\n\r\nedit_department') || postData.includes('edit_department')) {
          editReqCount++;
        }
        if (postData.includes('action=delete_department') || postData.includes('name="action"\r\n\r\ndelete_department') || postData.includes('delete_department')) {
          deleteReqCount++;
        }
      }
    });

    const testTimestamp = Date.now();
    const testDeptName = `E2E_REINIT_Dept_${testTimestamp}`;
    const editedDeptName = `E2E_REINIT_Dept_${testTimestamp}_EDITED`;

    // 4. Test Add Action -> Verify EXACTLY 1 request and single toast
    const addBtn = page.locator('button[data-bs-target="#addDeptModal"], .btn-add-dept, button:has-text("Add Department")').first();
    await addBtn.click();

    const addModal = page.locator('#addDeptModal');
    await expect(addModal).toBeVisible({ timeout: 5000 });

    await addModal.locator('input[name="dept_name"]').fill(testDeptName);
    await addModal.locator('textarea[name="description"]').fill('Repeated SPA init verification record');

    const addSubmitBtn = addModal.locator('button[type="submit"], #addDeptSubmit').first();
    
    // Clear toast container to count new toasts
    await page.evaluate(() => {
      const container = document.querySelector('.toast-container');
      if (container) container.innerHTML = '';
    });

    const [addResponse] = await Promise.all([
      page.waitForResponse(resp => resp.url().includes('departments.php') && resp.request().method() === 'POST', { timeout: 10000 }),
      addSubmitBtn.click()
    ]);

    const addJson = await addResponse.json();
    expect(addJson.status).toBe('success');
    expect(addReqCount).toBe(1);

    // Verify exactly 1 toast appeared
    const toastsAfterAdd = page.locator('.toast-container .toast');
    await expect(toastsAfterAdd).toHaveCount(1, { timeout: 5000 });

    // Wait for module reload after add
    await page.waitForResponse(resp => resp.url().includes('departments.php') && resp.request().method() === 'GET', { timeout: 10000 }).catch(() => {});
    await page.waitForTimeout(500);

    const createdCard = page.locator(`.dept-card-horizontal:has-text("${testDeptName}")`);
    await expect(createdCard.first()).toBeVisible({ timeout: 10000 });

    // 5. Test Edit Action -> Verify EXACTLY 1 request and single toast
    const cardMenuBtn = createdCard.locator('.card-menu-btn').first();
    await cardMenuBtn.click();

    const editItem = createdCard.locator('.js-open-edit-dept').first();
    await expect(editItem).toBeVisible({ timeout: 3000 });
    await editItem.click();

    const editModal = page.locator('#editDeptModal');
    await expect(editModal).toBeVisible({ timeout: 5000 });

    await editModal.locator('input[name="dept_name"], #editDeptName').fill(editedDeptName);
    const editSubmitBtn = editModal.locator('button[type="submit"], #editDeptSubmit, button:has-text("Save Changes")').first();

    // Clear toast container to count new toasts
    await page.evaluate(() => {
      const container = document.querySelector('.toast-container');
      if (container) container.innerHTML = '';
    });

    const [editResponse] = await Promise.all([
      page.waitForResponse(resp => resp.url().includes('departments.php') && resp.request().method() === 'POST', { timeout: 10000 }),
      editSubmitBtn.click()
    ]);

    const editJson = await editResponse.json();
    expect(editJson.status).toBe('success');
    expect(editReqCount).toBe(1);

    const toastsAfterEdit = page.locator('.toast-container .toast');
    await expect(toastsAfterEdit).toHaveCount(1, { timeout: 5000 });

    // Wait for module reload after edit
    await page.waitForResponse(resp => resp.url().includes('departments.php') && resp.request().method() === 'GET', { timeout: 10000 }).catch(() => {});
    await page.waitForTimeout(500);

    const updatedCard = page.locator(`.dept-card-horizontal:has-text("${editedDeptName}")`);
    await expect(updatedCard.first()).toBeVisible({ timeout: 10000 });

    // 6. Test Delete Action -> Verify EXACTLY 1 request and single toast
    const updatedMenuBtn = updatedCard.locator('.card-menu-btn').first();
    await updatedMenuBtn.click();

    const deleteItem = updatedCard.locator('.js-delete-dept').first();
    await expect(deleteItem).toBeVisible({ timeout: 3000 });
    await deleteItem.click();

    const confirmModal = page.locator('#smartConfirmModal');
    await expect(confirmModal).toBeVisible({ timeout: 5000 });

    const confirmBtn = confirmModal.locator('#smartConfirmBtn, .smart-confirm-btn');

    // Clear toast container to count new toasts
    await page.evaluate(() => {
      const container = document.querySelector('.toast-container');
      if (container) container.innerHTML = '';
    });

    const [deleteResponse] = await Promise.all([
      page.waitForResponse(resp => resp.url().includes('departments.php') && resp.request().method() === 'POST', { timeout: 10000 }),
      confirmBtn.click()
    ]);

    const deleteJson = await deleteResponse.json();
    expect(deleteJson.status).toBe('success');
    expect(deleteReqCount).toBe(1);

    const toastsAfterDelete = page.locator('.toast-container .toast');
    await expect(toastsAfterDelete).toHaveCount(1, { timeout: 5000 });

    // Wait for reload after delete
    await page.waitForResponse(resp => resp.url().includes('departments.php') && resp.request().method() === 'GET', { timeout: 10000 }).catch(() => {});
    await page.waitForTimeout(500);

    await expect(page.locator(`.dept-card-horizontal:has-text("${editedDeptName}")`)).toHaveCount(0, { timeout: 10000 });

    // 7. Verify zero console and network errors
    errorMonitor.assertNoErrors('Repeated SPA Module Initialization Regression');
  });

  test('09.02: Repeated Admissions navigation keeps attachment downloads single and columns aligned', async ({ page }) => {
    await auth.login(credentials.admin.email, credentials.admin.password);
    await page.goto('student_management/index.php?module=student_admissions.php', { waitUntil: 'domcontentloaded' });
    await page.waitForFunction(() => typeof window.loadModule === 'function');

    for (const mod of ['student_admissions.php', 'students.php', 'student_admissions.php', 'student_admissions.php']) {
      await Promise.all([
        page.waitForResponse(resp => resp.url().includes(mod) && resp.status() === 200, { timeout: 10000 }),
        page.evaluate((moduleFile) => window.loadModule(moduleFile), mod)
      ]);
    }

    const firstRow = page.locator('.admissions-table tbody tr').first();
    await expect(firstRow).toBeVisible();
    await expect(firstRow.locator('td').nth(2).locator('[class*="eval-score-"]')).toHaveCount(1);
    await expect(firstRow.locator('td').nth(5).locator('[class*="document-"]')).toHaveCount(1);

    let downloadRequests = 0;
    await page.route('**/api/export_attachments.php', async route => {
      downloadRequests++;
      await route.fulfill({
        status: 404,
        contentType: 'application/json',
        body: JSON.stringify({ success: false, message: 'No uploaded attachments found.' })
      });
    });

    await firstRow.locator('[data-admissions-action="download-attachments"]').click();
    await expect.poll(() => downloadRequests).toBe(1);
    await expect(page.getByText('No uploaded attachments found.', { exact: true })).toHaveCount(1);
  });

  test('09.03: Portal search waits for Enter while Individual Attendance remains live', async ({ page }) => {
    await auth.login(credentials.admin.email, credentials.admin.password);
    await page.goto('student_management/index.php?module=students.php', { waitUntil: 'domcontentloaded' });

    const studentSearch = page.locator('#liveSearch');
    await expect(studentSearch).toBeVisible();

    const editStudentButton = page.locator('.js-btn-edit-student:not([disabled])').first();
    await expect(editStudentButton).toBeAttached();
    const editorResponsePromise = page.waitForResponse(response =>
      response.url().includes('/student_management/students.php')
        && response.request().method() === 'POST'
        && (response.request().postData() || '').includes('student_editor_data')
        && response.status() === 200
    );
    await editStudentButton.evaluate(button => window.editStudent(button));
    const editorResponse = await editorResponsePromise;
    const editorPayload = await editorResponse.json();
    expect(editorPayload.status).toBe('success');
    expect(editorPayload.student).not.toHaveProperty('password');
    await expect(page.locator('#editStudentModal')).toBeVisible();
    await expect(page.locator('#edit_name')).not.toHaveValue('');
    await page.locator('#editStudentModal .btn-close').first().click();
    await expect(page.locator('#editStudentModal')).toBeHidden();

    let studentSearchRequests = 0;
    page.on('request', request => {
      if (request.method() === 'GET' && request.url().includes('/student_management/students.php?')) {
        studentSearchRequests++;
      }
    });

    await studentSearch.fill(`E2E_ENTER_ONLY_${Date.now()}`);
    await page.waitForTimeout(650);
    expect(studentSearchRequests).toBe(0);

    const [studentFilterResponse] = await Promise.all([
      page.waitForResponse(response => response.url().includes('/student_management/students.php?') && response.url().includes('results_only=1') && response.status() === 200),
      studentSearch.press('Enter')
    ]);
    expect(studentSearchRequests).toBe(1);
    const studentFilterBody = await studentFilterResponse.text();
    expect(studentFilterBody).toContain('id="studentsResultsRegion"');
    expect(studentFilterBody).not.toContain('<script');
    expect(studentFilterBody).not.toContain('id="editStudentModal"');
    expect(studentFilterBody).not.toContain('data-father=');
    await expect(page.locator('#studentsResultsRegion')).toBeVisible();
    await expect(page.locator('#studentLimitFilter option[value="all"]')).toHaveCount(0);

    await Promise.all([
      page.waitForResponse(response => response.url().includes('/student_management/attendance.php') && response.status() === 200),
      page.evaluate(() => window.loadModule('attendance.php'))
    ]);

    const individualSearch = page.locator('#studentSearch');
    await expect(individualSearch).toBeVisible();

    let individualSearchRequests = 0;
    page.on('request', request => {
      const body = request.postData() || '';
      if (request.method() === 'POST' && request.url().includes('/student_management/attendance_ajax.php') && body.includes('search_student')) {
        individualSearchRequests++;
      }
    });

    await page.locator('#indvClass').selectOption({ index: 1 });
    await page.locator('#indvLecture').fill('09:00');
    await page.locator('#indvSubject option[value]:not([value=""]):not([value="0"])').first().waitFor({ state: 'attached' });
    await page.locator('#indvSubject').selectOption({ index: 1 });
    await individualSearch.fill(`E2E_LIVE_${Date.now()}`);
    await expect.poll(() => individualSearchRequests, { timeout: 3000 }).toBe(1);
  });
});
