// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');

const root = path.resolve(__dirname, '../..');
const shellScript = path.join(root, 'student_management/assets/js/app_shell.js');
const shellStyles = path.join(root, 'student_management/assets/css/app_shell.css');
const screenshotDir = path.join(root, 'playwright/screenshots');

const loaders = [
  ['Provisional Admission Modal', 'showProvisionalAdmissionDetails'],
  ['Performance Student Picker', 'showPerformanceStudentPicker'],
  ['Permanent-delete Dependency Preview', 'showPermanentDeleteDependencies'],
  ['Student Scan Result', 'showStudentScanResult'],
  ['Assigned Staff Members', 'showAssignedStaffMembers'],
];

async function mountGallery(page) {
  await page.setContent(`
    <main class="qa-gallery">
      ${loaders.map(([title, method], index) => `
        <section class="qa-surface">
          <h2>${title}</h2>
          <div id="loader-${index}" class="qa-target" data-loader="${method}"></div>
        </section>`).join('')}
    </main>
  `);
  await page.addStyleTag({ path: shellStyles });
  await page.addStyleTag({ content: `
    * { box-sizing: border-box; }
    html, body { margin: 0; background: #f3f6fb; color: #172033; font-family: Arial, sans-serif; }
    .qa-gallery { width: min(1320px, 100%); margin: 0 auto; padding: 20px; }
    .qa-surface { margin-bottom: 22px; overflow: hidden; border: 1px solid #dfe6ef; border-radius: 16px; background: #fff; }
    .qa-surface h2 { margin: 0; padding: 14px 18px; border-bottom: 1px solid #e8edf3; font-size: 16px; }
    .qa-target { min-width: 0; }
    @media (max-width: 430px) { .qa-gallery { padding: 10px; } .qa-surface h2 { padding: 12px 14px; font-size: 14px; } }
  ` });
  await page.addScriptTag({ path: shellScript });
  await page.evaluate(() => {
    document.querySelectorAll('[data-loader]').forEach(element => {
      const method = element.getAttribute('data-loader');
      window.SAOperationalLoaders[method](element);
    });
  });
}

for (const viewport of [
  { name: 'desktop', width: 1440, height: 1000 },
  { name: 'mobile', width: 390, height: 844 },
]) {
  test(`exact loader gallery stays faithful at ${viewport.name} width`, async ({ page }) => {
    await page.setViewportSize({ width: viewport.width, height: viewport.height });
    await mountGallery(page);

    await expect(page.locator('.sa-operational-loading-shell')).toHaveCount(loaders.length);
    await expect(page.locator('.qa-target[aria-busy="true"]')).toHaveCount(loaders.length);
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1);

    const circles = await page.locator('.sa-assigned-staff-loader-row .is-avatar, .is-student-scan-result .is-result-icon').evaluateAll(elements => elements.map(element => {
      const box = element.getBoundingClientRect();
      const radius = parseFloat(getComputedStyle(element).borderTopLeftRadius);
      return { className: element.className, width: box.width, height: box.height, radius };
    }));
    for (const circle of circles) {
      expect(Math.abs(circle.width - circle.height), `${circle.className} must stay circular (${circle.width}x${circle.height})`).toBeLessThanOrEqual(1);
      expect(circle.radius, `${circle.className} must keep a circular radius`).toBeGreaterThanOrEqual(circle.width / 2 - 1);
    }

    const bounds = await page.locator('.qa-surface').evaluateAll(elements => elements.map(element => {
      const box = element.getBoundingClientRect();
      return { left: box.left, right: box.right, viewport: document.documentElement.clientWidth };
    }));
    for (const box of bounds) {
      expect(box.left).toBeGreaterThanOrEqual(0);
      expect(box.right).toBeLessThanOrEqual(box.viewport + 1);
    }

    await page.screenshot({
      path: path.join(screenshotDir, `skeleton_phase_30_31_${viewport.name}.png`),
      fullPage: true,
      animations: 'disabled',
    });
  });
}
