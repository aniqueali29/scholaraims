'use strict';

const path = require('path');
const { test, expect } = require('@playwright/test');

test('Recovered paid form keeps evidence visible after a server validation error', async ({ page }) => {
  await page.setContent(`<form class="js-recovered-payment-form" action="admission_form_vouchers.php" data-ajax-self>
    <input name="payment_state" value="paid" class="js-recover-payment-state">
    <div class="js-recover-payment-evidence"><input name="deposit_reference" value="E2E_TEST_CASHBOOK"></div>
    <div class="js-recovered-form-error d-none"></div>
    <button type="submit">Submit</button>
  </form>`);
  await page.evaluate(() => {
    window.fetch = async (_url, request) => {
      window.submittedEvidence = request.body.get('deposit_reference');
      return { json: async () => ({ status: 'error', message: 'Reference needs Finance review.' }) };
    };
  });
  await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/admission_form_vouchers.js') });
  await page.getByRole('button', { name: 'Submit' }).click();
  await expect(page.locator('.js-recovered-form-error')).toHaveText('Reference needs Finance review.');
  await expect(page.locator('[name="deposit_reference"]')).toHaveValue('E2E_TEST_CASHBOOK');
  expect(await page.evaluate(() => window.submittedEvidence)).toBe('E2E_TEST_CASHBOOK');
});
