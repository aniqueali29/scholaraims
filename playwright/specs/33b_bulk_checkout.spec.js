const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

test('bulk checkout previews the selected date and sends one administrative correction', async ({ page }) => {
  const app = path.resolve(__dirname, '../../student_management');
  const modals = execFileSync(process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe', [
    '-r', '$canConfigureAttendance = true; require "views/attendance/kiosk/scanner_modals.php";',
  ], { cwd: app, encoding: 'utf8' });
  const submissions = [];
  await page.route('http://bulk-checkout.test/**', async route => {
    if (route.request().url().endsWith('/')) {
      return route.fulfill({ contentType: 'text/html', body: `<!doctype html>
        <meta name="csrf-token" content="test-csrf">
        <input type="date" id="selectedDate" value="2026-12-08">
        <button data-bs-toggle="modal" data-bs-target="#bulkCheckoutModal">Bulk Checkout</button>${modals}` });
    }
    const data = route.request().postData() || '';
    if (data.includes('preview_bulk_checkout')) {
      expect(data).toContain('date=2026-12-08');
      expect(data).toContain('csrf_token=test-csrf');
      return route.fulfill({ json: { success: true, count: 73, latest_checkin: '09:40:00', fingerprint: 'fixture-preview' } });
    }
    if (data.includes('name="action"') && data.includes('\r\n\r\nbulk_checkout\r\n')) {
      submissions.push(data);
      return route.fulfill({ json: { success: true, message: 'Closed 73 open check-ins as administrative checkouts.' } });
    }
    return route.fulfill({ json: { success: true, logs: [] } });
  });
  await page.goto('http://bulk-checkout.test/');
  await page.addStyleTag({ path: path.join(app, 'assets/vendors/bootstrap/css/bootstrap.min.css') });
  await page.addScriptTag({ path: path.join(app, 'assets/vendors/bootstrap/js/bootstrap.bundle.min.js') });
  await page.addScriptTag({ path: path.join(app, 'assets/js/kiosk.js') });
  await page.getByRole('button', { name: 'Bulk Checkout', exact: true }).click();
  await expect(page.locator('#bulkCheckoutPreview')).toContainText('73 open check-ins on 2026-12-08');
  expect(submissions).toHaveLength(0);
  await page.getByLabel('Checkout time', { exact: true }).fill('13:20');
  await page.getByLabel('Reason for correction').fill('DEV_TEST administrative closure');
  await page.getByRole('button', { name: 'Close open check-ins' }).click();
  await expect(page.locator('#bulkCheckoutModal')).toBeHidden();
  expect(submissions).toHaveLength(1);
  for (const value of ['2026-12-08', '13:20', 'fixture-preview', 'test-csrf', 'DEV_TEST administrative closure']) {
    expect(submissions[0]).toContain(value);
  }
});
