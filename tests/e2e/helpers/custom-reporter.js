/**
 * Custom Terminal and Summary Reporter for ScholarAIMS E2E Suite
 */

class CustomReporter {
  constructor(options = {}) {
    this.options = options;
    this.results = [];
    this.categories = {
      'Authentication': { total: 0, passed: 0, failed: 0, skipped: 0 },
      'Dashboard & Shell': { total: 0, passed: 0, failed: 0, skipped: 0 },
      'SPA Navigation': { total: 0, passed: 0, failed: 0, skipped: 0 },
      'Console & Network Monitoring': { total: 0, passed: 0, failed: 0, skipped: 0 },
      'Custom Dialogs & UI': { total: 0, passed: 0, failed: 0, skipped: 0 },
      'Authorization & Roles': { total: 0, passed: 0, failed: 0, skipped: 0 },
      'Safe CRUD Lifecycle': { total: 0, passed: 0, failed: 0, skipped: 0 },
      'Registration Portal': { total: 0, passed: 0, failed: 0, skipped: 0 },
      'QR Dependencies & Scanner': { total: 0, passed: 0, failed: 0, skipped: 0 },
      '2FA UI & Local Rendering': { total: 0, passed: 0, failed: 0, skipped: 0 },
    };
  }

  onBegin(config, suite) {
    console.log("\n=================================================================");
    console.log(" SCHOLARAIMS REAL BROWSER PLAYWRIGHT E2E SUITE");
    console.log(` Base URL: ${config.projects[0]?.use?.baseURL || 'http://localhost/scholaraims'}`);
    console.log("=================================================================\n");
  }

  onTestEnd(test, result) {
    const title = test.title;
    const file = test.location.file;
    const status = result.status; // passed, failed, timedOut, skipped

    this.results.push({
      title,
      file,
      status,
      duration: result.duration,
      errors: result.errors
    });

    // Map test file / title to category
    let category = 'Dashboard & Shell';
    if (/auth/i.test(file)) category = 'Authentication';
    else if (/spa_navigation/i.test(file)) category = 'SPA Navigation';
    else if (/ui_components/i.test(file)) category = 'Custom Dialogs & UI';
    else if (/authorization/i.test(file)) category = 'Authorization & Roles';
    else if (/crud/i.test(file)) category = 'Safe CRUD Lifecycle';
    else if (/registration/i.test(file)) category = 'Registration Portal';
    else if (/qr_camera/i.test(file)) category = 'QR Dependencies & Scanner';
    else if (/2fa/i.test(file)) category = '2FA UI & Local Rendering';

    if (this.categories[category]) {
      this.categories[category].total++;
      if (status === 'passed') this.categories[category].passed++;
      else if (status === 'skipped') this.categories[category].skipped++;
      else this.categories[category].failed++;
    }
  }

  onEnd(result) {
    console.log("\n=================================================================");
    console.log(" SCHOLARAIMS BROWSER E2E AUDIT SUMMARY");
    console.log("=================================================================");

    let totalPassed = 0;
    let totalFailed = 0;
    let totalSkipped = 0;

    for (const [name, stats] of Object.entries(this.categories)) {
      if (stats.total === 0) continue;
      const dots = '.'.repeat(Math.max(2, 32 - name.length));
      let statusStr = 'PASS';
      if (stats.failed > 0) {
        statusStr = `FAIL (${stats.failed} failed)`;
      } else if (stats.skipped > 0 && stats.passed === 0) {
        statusStr = `SKIPPED (${stats.skipped} skipped)`;
      } else if (stats.skipped > 0) {
        statusStr = `PASS (${stats.passed} passed, ${stats.skipped} skipped)`;
      }

      console.log(` ${name} ${dots} ${statusStr}`);
      totalPassed += stats.passed;
      totalFailed += stats.failed;
      totalSkipped += stats.skipped;
    }

    console.log("-----------------------------------------------------------------");
    console.log(` Total Passed:  ${totalPassed}`);
    console.log(` Total Failed:  ${totalFailed}`);
    console.log(` Total Skipped: ${totalSkipped}`);
    console.log(` Suite Status:  ${result.status.toUpperCase()}`);
    console.log("=================================================================\n");
  }
}

module.exports = CustomReporter;
