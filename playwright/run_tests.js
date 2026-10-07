/**
 * ScholarAIMS E2E Test Suite Runner
 * Executes Playwright tests with formatted terminal output
 */

const { execSync } = require('child_process');
const path = require('path');

console.log("=================================================================");
console.log(" EXECUTING SCHOLARAIMS E2E BROWSER TEST SUITE");
console.log("=================================================================\n");

try {
  const npxCmd = process.platform === 'win32' ? 'npx.cmd' : 'npx';
  execSync(`${npxCmd} playwright test`, {
    cwd: __dirname,
    stdio: 'inherit',
    env: { ...process.env }
  });
  console.log("\n[SUCCESS] All Playwright E2E tests executed successfully.");
  process.exit(0);
} catch (err) {
  console.error("\n[FAILURE] Playwright test suite encountered failures.");
  process.exit(err.status || 1);
}
