'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

let baseHref = 'https://lms.example.edu/student_management/';
global.document = {
  querySelector(selector) {
    return selector === 'base[href]' ? { href: baseHref } : null;
  }
};
global.window = {
  location: {
    href: 'https://lms.example.edu/fee-reports/overview',
    pathname: '/fee-reports/overview'
  },
  SAUrls: {}
};

require(path.join(__dirname, '..', 'student_management', 'assets', 'js', 'app_urls.js'));

assert.equal(window.SAUrls.appBasePath(), '', 'Production nested reports must keep the domain root as app base');
assert.equal(
  window.SAUrls.studentManagement('fee_reports.php?report=overview'),
  '/student_management/fee_reports.php?report=overview',
  'Production report AJAX URL must not be nested below /fee-reports'
);
assert.equal(
  window.SAUrls.cleanModuleUrl('fee_reports.php?report=daily-cash', { fee_reports: 'fee-reports' }),
  '/fee-reports/daily-cash',
  'Production report display URL remains canonical'
);

const reportSlugs = [
  'overview',
  'daily-cash',
  'payments',
  'challan-register',
  'defaulters',
  'installment-balances',
  'fee-heads',
  'other-fees',
  'concessions',
  'student-ledger',
  'admit-card-clearance',
  'reconciliation'
];
for (const slug of reportSlugs) {
  window.location.href = 'https://lms.example.edu/fee-reports/' + slug;
  window.location.pathname = '/fee-reports/' + slug;
  assert.equal(window.SAUrls.appBasePath(), '', slug + ' must not become an application base path');
  assert.equal(
    window.SAUrls.studentManagement('fee_reports.php?report=' + slug),
    '/student_management/fee_reports.php?report=' + slug,
    slug + ' must resolve to the physical report controller'
  );
}

baseHref = 'http://localhost/scholaraims/student_management/';
window.location.href = 'http://localhost/scholaraims/fee-reports/overview';
window.location.pathname = '/scholaraims/fee-reports/overview';

assert.equal(window.SAUrls.appBasePath(), '/scholaraims', 'Subfolder installation base comes from the server-provided base URL');
assert.equal(
  window.SAUrls.studentManagement('fee_reports.php?report=payments'),
  '/scholaraims/student_management/fee_reports.php?report=payments',
  'Subfolder report AJAX URL keeps the installation folder exactly once'
);

const footer = fs.readFileSync(path.join(__dirname, '..', 'student_management', 'views', 'layout', 'app_footer.php'), 'utf8');
assert.match(footer, /app_urls\.js[^\r\n]+filemtime/, 'The shared URL helper must be cache-busted after a routing fix');

console.log('30 passed, 0 failed.');
