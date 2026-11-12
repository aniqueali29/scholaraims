// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test('ID card builder exposes editable front and back content without overflow', async ({ page }) => {
  test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');

  await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  await page.setViewportSize({ width: 1900, height: 1000 });
  await page.goto('student_management/id_card_builder.php', { waitUntil: 'domcontentloaded' });

  const requiredFields = [
    'roll_label', 'father_label', 'program_group_label', 'technology_label', 'session_label',
    'back_details_heading', 'issue_date_label', 'validity_label', 'address_label',
    'student_phone_label', 'parent_phone_label', 'terms_heading', 'back_terms',
    'website_label', 'website_text', 'college_no_label', 'college_no_text',
    'college_whatsapp_label', 'college_whatsapp_text', 'back_footer_text',
    'show_watermark', 'watermark_size', 'watermark_opacity',
    'card_height',
    'card_width',
    'show_back_address', 'show_student_phone', 'show_parent_phone',
  ];
  for (const name of requiredFields) {
    await expect(page.locator(`[name="${name}"]`)).toBeAttached();
  }

  await expect(page.locator('#pvCardFront')).toContainText('Muhammad Ali');
  await expect(page.locator('#pvCardFront')).toContainText('2026-CS-101');
  await expect(page.locator('#pvCardFront')).toContainText('Farrukh Ali');
  await expect(page.locator('#pvCardFront')).toContainText('Comp. Science');
  await expect(page.locator('#pvCardFront')).toContainText('BSCS');
  await expect(page.locator('#pvCardFront')).toContainText('2025-2026');
  const originalCardHeight = await page.locator('[name="card_height"]').inputValue();
  const originalCardWidth = await page.locator('[name="card_width"]').inputValue();
  const collegeNoLabel = await page.locator('[name="college_no_label"]').inputValue();
  await expect(page.locator('#pvCardFront')).toHaveCSS('width', `${originalCardWidth}px`);
  await expect(page.locator('#pvCardFront')).toHaveCSS('height', `${originalCardHeight}px`);
  await expect(page.locator('#pvCardBack')).toHaveCSS('height', `${originalCardHeight}px`);

  await page.locator('#tabbtn-tab-theme').click();
  const watermarkSize = page.locator('[name="watermark_size"]');
  const watermarkOpacity = page.locator('[name="watermark_opacity"]');
  const originalWatermarkSize = await watermarkSize.inputValue();
  const originalWatermarkOpacity = await watermarkOpacity.inputValue();
  await watermarkSize.fill('130');
  await watermarkOpacity.fill('8');
  await page.locator('[name="card_height"]').fill('370');
  await page.locator('[name="card_width"]').fill('500');
  await expect(page.locator('#pvWatermark')).toHaveCSS('width', '130px');
  await expect(page.locator('#pvWatermark')).toHaveCSS('opacity', '0.08');
  await expect(page.locator('#pvCardFront')).toHaveCSS('height', '370px');
  await expect(page.locator('#pvCardBack')).toHaveCSS('height', '370px');
  await expect(page.locator('#pvCardFront')).toHaveCSS('width', '500px');
  await expect(page.locator('#pvCardBack')).toHaveCSS('width', '500px');
  await watermarkSize.fill(originalWatermarkSize);
  await watermarkOpacity.fill(originalWatermarkOpacity);
  await page.locator('[name="card_height"]').fill(originalCardHeight);
  await page.locator('[name="card_width"]').fill(originalCardWidth);

  await page.locator('#tabbtn-tab-layout').click();
  const studentPhoneSwitch = page.locator('[name="show_student_phone"]');
  const parentPhoneSwitch = page.locator('[name="show_parent_phone"]');
  await studentPhoneSwitch.uncheck();
  await expect(page.locator('#pvStudentPhoneBlock')).toBeHidden();
  await expect(page.locator('#pvParentPhoneBlock')).toBeVisible();
  await studentPhoneSwitch.check();
  await parentPhoneSwitch.uncheck();
  await expect(page.locator('#pvStudentPhoneBlock')).toBeVisible();
  await expect(page.locator('#pvParentPhoneBlock')).toBeHidden();
  await parentPhoneSwitch.check();

  await page.locator('#tabbtn-tab-identity').click();

  const fatherLabelInput = page.locator('[name="father_label"]');
  const originalFatherLabel = await fatherLabelInput.inputValue();
  const whatsappInput = page.locator('[name="college_whatsapp_text"]');
  const originalWhatsapp = await whatsappInput.inputValue();
  let savedTemporaryLabel = false;
  try {
    await fatherLabelInput.fill('DEV_TEST_Guardian Name');
    await whatsappInput.fill('+923001234567');
    await expect(page.locator('#pvFatherLabel')).toHaveText('DEV_TEST_Guardian Name');
    await expect(page.locator('#pvCollegeWhatsappText')).toHaveText('+923001234567');
    const saveResponse = page.waitForResponse((response) => response.url().includes('id_card_builder.php?ajax=1') && response.request().method() === 'POST');
    await page.locator('#saveIdBtn').click();
    expect((await (await saveResponse).json()).success).toBe(true);
    savedTemporaryLabel = true;
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('[name="father_label"]')).toHaveValue('DEV_TEST_Guardian Name');
    await expect(page.locator('[name="college_whatsapp_text"]')).toHaveValue('+923001234567');
  } finally {
    if (savedTemporaryLabel) {
      await page.locator('[name="father_label"]').fill(originalFatherLabel);
      await page.locator('[name="college_whatsapp_text"]').fill(originalWhatsapp);
      const restoreResponse = page.waitForResponse((response) => response.url().includes('id_card_builder.php?ajax=1') && response.request().method() === 'POST');
      await page.locator('#saveIdBtn').click();
      expect((await (await restoreResponse).json()).success).toBe(true);
    }
  }

  await expect(page.locator('#pvCardBack')).toContainText('IMPORTANT Details');
  await expect(page.locator('#pvCardBack')).toContainText('Instructions / Terms');
  await expect(page.locator('#pvCardBack')).toContainText('Phone Cell');
  await expect(page.locator('#pvCardBack')).toContainText('Parent Cell');
  await expect(page.locator('#pvCardBack')).toContainText('Website');
  await expect(page.locator('#pvCardBack')).toContainText(collegeNoLabel);
  await expect(page.locator('#pvCardBack')).toContainText('College WhatsApp');
  await expect(page.locator('.back-preview-links .back-link-item')).toHaveCount(3);

  await page.evaluate(() => {
    const grid = document.querySelector('.id-grid');
    if (!grid) return;
    const rect = grid.getBoundingClientRect();
    const gridTop = window.scrollY + rect.top;
    window.scrollTo(0, gridTop + Math.min(600, Math.max(200, rect.height / 3)));
  });
  const stickyStudio = await page.locator('.id-preview-sticky').boundingBox();
  const studioHeader = await page.locator('.id-preview-header').boundingBox();
  expect(stickyStudio).not.toBeNull();
  expect(studioHeader).not.toBeNull();
  expect(stickyStudio.y).toBeGreaterThanOrEqual(74);
  expect(studioHeader.y).toBeGreaterThanOrEqual(74);
  expect(studioHeader.y).toBeLessThan(page.viewportSize().height);
  await page.evaluate(() => window.scrollTo(0, 0));

  const geometry = await page.evaluate(() => {
    const front = document.querySelector('#pvCardFront');
    const back = document.querySelector('#pvCardBack');
    return {
      frontOverflowX: front ? front.scrollWidth - front.clientWidth : 999,
      frontOverflowY: front ? front.scrollHeight - front.clientHeight : 999,
      backOverflowX: back ? back.scrollWidth - back.clientWidth : 999,
      backOverflowY: back ? back.scrollHeight - back.clientHeight : 999,
    };
  });
  expect(geometry.frontOverflowX).toBeLessThanOrEqual(1);
  expect(geometry.frontOverflowY).toBeLessThanOrEqual(1);
  expect(geometry.backOverflowX).toBeLessThanOrEqual(1);
  expect(geometry.backOverflowY).toBeLessThanOrEqual(1);

  await page.goto('student_management/id_card_print.php?sample=1', { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.id-card').first()).toContainText('Father Name');
  await expect(page.locator('.id-card').first()).toContainText('Program Group');
  await expect(page.locator('.id-card').first()).toContainText('Technology');
  await expect(page.locator('.id-card').first()).toContainText('Session');
  await expect(page.locator('.id-card-back').first()).toContainText('IMPORTANT Details');
  await expect(page.locator('.id-card-back').first()).toContainText('Date Issue');
  await expect(page.locator('.id-card-back').first()).toContainText('Valid up to');
  await expect(page.locator('.id-card-back').first()).toContainText('Phone Cell');
  await expect(page.locator('.id-card-back').first()).toContainText('Parent Cell');
  await expect(page.locator('.id-card-back').first()).toContainText('Instructions / Terms');
  await expect(page.locator('.id-card-back').first()).toContainText('Website');
  await expect(page.locator('.id-card-back').first()).toContainText(collegeNoLabel);
  await expect(page.locator('.id-card-back').first()).toContainText('College WhatsApp');
  await expect(page.locator('.id-card-back').first().locator('.back-link-item')).toHaveCount(3);
  await expect(page.locator('.id-card').first()).toHaveCSS('height', `${originalCardHeight}px`);
  await expect(page.locator('.id-card').first()).toHaveCSS('width', `${originalCardWidth}px`);
  await expect(page.locator('.id-card-back').first()).toHaveCSS('height', `${originalCardHeight}px`);
  const screenPair = await page.locator('.card-bundle').first().evaluate((bundle) => {
    const front = bundle.querySelector('.id-card')?.getBoundingClientRect();
    const back = bundle.querySelector('.id-card-back')?.getBoundingClientRect();
    return { frontTop: front?.top, backTop: back?.top };
  });
  expect(screenPair.frontTop).toBeCloseTo(screenPair.backTop, 0);

  await page.emulateMedia({ media: 'print' });
  const printAlignment = await page.evaluate(() => {
    const grid = document.querySelector('.id-grid')?.getBoundingClientRect();
    const bundle = document.querySelector('.card-bundle')?.getBoundingClientRect();
    return {
      gridCenter: grid ? grid.left + (grid.width / 2) : 0,
      bundleCenter: bundle ? bundle.left + (bundle.width / 2) : 999,
    };
  });
  expect(printAlignment.bundleCenter).toBeCloseTo(printAlignment.gridCenter, 0);
  const printScale = await page.evaluate(() => Number.parseFloat(
    getComputedStyle(document.documentElement).getPropertyValue('--card-print-scale')
  ));
  const printedCardBox = await page.locator('.id-card').first().boundingBox();
  expect(printedCardBox).not.toBeNull();
  expect(printedCardBox.width).toBeCloseTo(Number(originalCardWidth) * printScale, 0);
  expect(printedCardBox.height).toBeCloseTo(Number(originalCardHeight) * printScale, 0);

  await page.evaluate(() => {
    const grid = document.querySelector('.id-grid');
    const bundle = grid?.querySelector('.card-bundle');
    if (!grid || !bundle) return;
    for (const extraBundle of [...grid.querySelectorAll('.card-bundle')].slice(1)) extraBundle.remove();
    for (let index = 1; index < 4; index++) grid.appendChild(bundle.cloneNode(true));
  });
  const printRowSpacing = await page.evaluate(() => {
    const grid = document.querySelector('.id-grid')?.getBoundingClientRect();
    const rows = [...document.querySelectorAll('.id-grid:first-child .card-bundle')]
      .map((row) => row.getBoundingClientRect());
    if (!grid || rows.length !== 4) return [];
    return [
      rows[0].top - grid.top,
      rows[1].top - rows[0].bottom,
      rows[2].top - rows[1].bottom,
      rows[3].top - rows[2].bottom,
      grid.bottom - rows[3].bottom,
    ];
  });
  expect(printRowSpacing).toHaveLength(5);
  expect(Math.max(...printRowSpacing) - Math.min(...printRowSpacing)).toBeLessThanOrEqual(1);
  const batchPdf = await page.pdf({ format: 'A4', preferCSSPageSize: true, printBackground: true });
  expect((batchPdf.toString('latin1').match(/\/Type\s*\/Page\b/g) || []).length).toBe(1);
  await page.evaluate(() => {
    const canvas = document.querySelector('.canvas');
    const firstPage = canvas?.querySelector('.id-grid');
    if (!canvas || !firstPage) return;
    const secondPage = firstPage.cloneNode(true);
    for (const extraBundle of [...secondPage.querySelectorAll('.card-bundle')].slice(1)) extraBundle.remove();
    canvas.appendChild(secondPage);
  });
  const fiveStudentLayout = await page.evaluate(() => {
    const pages = [...document.querySelectorAll('.id-grid')];
    return {
      pageCounts: pages.map((page) => page.querySelectorAll('.card-bundle').length),
      breakInside: pages.map((page) => getComputedStyle(page).breakInside),
    };
  });
  expect(fiveStudentLayout.pageCounts).toEqual([4, 1]);
  expect(fiveStudentLayout.breakInside).toEqual(['avoid-page', 'avoid-page']);
  const fiveStudentPdf = await page.pdf({ format: 'A4', preferCSSPageSize: true, printBackground: true });
  expect((fiveStudentPdf.toString('latin1').match(/\/Type\s*\/Page\b/g) || []).length).toBe(2);
  await page.emulateMedia({ media: 'screen' });

  const printGeometry = await page.evaluate(() => {
    const front = document.querySelector('.id-card');
    const back = document.querySelector('.id-card-back');
    return {
      frontOverflowX: front ? front.scrollWidth - front.clientWidth : 999,
      frontOverflowY: front ? front.scrollHeight - front.clientHeight : 999,
      backOverflowX: back ? back.scrollWidth - back.clientWidth : 999,
      backOverflowY: back ? back.scrollHeight - back.clientHeight : 999,
    };
  });
  expect(printGeometry.frontOverflowX).toBeLessThanOrEqual(1);
  expect(printGeometry.frontOverflowY).toBeLessThanOrEqual(1);
  expect(printGeometry.backOverflowX).toBeLessThanOrEqual(1);
  expect(printGeometry.backOverflowY).toBeLessThanOrEqual(1);
});
