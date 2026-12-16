// Render the actual PHP partial with synthetic data and local assets. No sign-in or database required.
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

function renderSubjects() {
  return execFileSync(process.env.PHP_BINARY || 'C:/xampp/php/php.exe', ['-r', `
    define('CSP_NONCE', 'test');
    function getAssetVersion() { return 1; }
    $isAjax = $can_manage_catalog = $can_manage_subjects = true;
    $is_restricted_role = false;
    $user_tech_ids = $subject_catalog = [];
    $filter_sections = $all_sections = ['A','B'];
    $all_classes = ['1st Year','2nd Year'];
    $section_classes = ['A'=>['1st Year'], 'B'=>['2nd Year']];
    $all_technologies = [['id'=>1,'tech_name'=>'CIT','dept_name'=>'Technology']];
    $subject_teachers = [['id'=>1,'name'=>'DEV_TEST_One','programs'=>'1'],['id'=>2,'name'=>'DEV_TEST_Two','programs'=>'2']];
    $archive_filter = 'active';
    $assigned_teacher_filter = $technology_filter = 0;
    $class_filter = $section_filter = $search_filter = $message = $subject_export_url = $subject_template_url = '';
    $subject_catalog_total = 2;
    $subject_stats = ['total'=>3, 'assigned'=>0, 'unscheduled'=>3];
    foreach (['CH 132','CH 152','PHY 132'] as $i=>$code) {
        $subjects[] = ['catalog_id'=>$i===2 ? 2 : 1, 'id'=>$i+1, 'subject_name'=>$i===2 ? 'Physics' : 'Chemistry',
            'section'=>'', 'class_name'=>'1st Year', 'teacher_name'=>'', 'tech_name'=>'Tech '.$i, 'technology_id'=>$i+1,
            'subject_type'=>'both', 'code'=>$code, 'weekly_periods'=>4, 'credit_hours'=>2, 'is_scheduled'=>1,
            'homework_usage'=>0, 'performance_usage'=>0, 'quiz_usage'=>0,
            'schedule'=>['complete'=>false,'label'=>'Partial · A 1/4, B 0/4']];
    }
    include 'views/subjects/subjects_layout.php';
  `], { cwd: path.resolve(__dirname, '../../student_management'), encoding: 'utf8' });
}

for (const width of [390, 1280]) {
  test('Subject cards and mapping choices at ' + width + 'px', async ({page}) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.setViewportSize({width, height:844});
    const html = renderSubjects();
    await page.route('**/subjects-fixture', route => route.fulfill({
      contentType:'text/html',
      body: '<!doctype html><link rel="stylesheet" href="assets/vendors/bootstrap/css/bootstrap.min.css">' +
        '<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>' + html
    }));
    await page.goto('student_management/subjects-fixture');
    await expect(page.locator('.subject-group-card')).toHaveCount(2);
    await expect(page.locator('.subject-list-count')).toContainText('2 subjects');
    await page.getByRole('button',{name:'Toggle mappings for Chemistry'}).click();
    const row = page.locator('.subject-mapping-row').last();
    await expect(row).toBeVisible();
    for (const text of ['CH 152','Theory + Practical','4 periods/week','Partial']) await expect(row).toContainText(text);
    await expect(row.locator('.subject-scope')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
    await page.locator('[data-subject-view="list"]').click();
    await expect(page.locator('.subjects-list-grid')).toHaveClass(/is-list-view/);
    await page.locator('.subject-page-actions [data-bs-target="#addSubjectModal"]').click();
    const modal = page.locator('#addSubjectModal');
    await expect(modal).toBeVisible();
    await modal.locator('[name="class_name"]').selectOption('1st Year');
    await modal.locator('[name="technology_id"]').selectOption('1');
    await expect(modal.locator('[name="section"] option[value="B"]')).toBeDisabled();
    await expect(modal.locator('[name="teacher_id"] option[value="2"]')).toBeDisabled();
    await expect(modal.locator('[name="teacher_id"] option[value="1"]')).toBeEnabled();
    expect(errors).toEqual([]);
  });
}
