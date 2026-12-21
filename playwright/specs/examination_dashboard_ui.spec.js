const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

for (const [width,registration,results] of [[320,true,true],[768,true,false],[960,false,true],[1440,true,true]]) {
  test('Examination dashboard at ' + width, async ({page}) => {
    const html = execFileSync(process.env.PHP_BINARY || (process.platform === 'win32' ? 'C:/xampp/php/php.exe' : 'php'), ['-r', `
      function getAssetVersion(){return 1;}
      $isAjax=true;
      $institution=['active_session'=>'2026-2027'];
      $activeSessionId=7;
      $dashboardOptions=array_fill_keys(['executive','faculty','finance','admissions','library','examinations'], []);
      $canViewStudents=${registration};
      $canUseExamResults=${results};
      $examinationTools=[];
      foreach (['Student Registration','Board Registration & Reports','Admit Card Designer','Academic Policies','Exam Calendar','Exam Eligibility','Marks & Verification','Results & Gazette','Exam Analytics'] as $label) {
        $examinationTools[]=['label'=>$label,'tone'=>'blue','icon'=>'ti ti-users','module'=>'example.php'];
      }
      $registrationSummary=['total'=>1858,'not_issued'=>1856,'sent'=>2,'received'=>0,'awaiting_return'=>0,'overdue'=>0];
      $examSummary=['records'=>0,'subjects'=>0,'passed'=>0,'failed'=>0,'not_entered'=>0,'absent'=>0,'withheld'=>0,'pass_rate'=>0];
      require '../student_management/views/examination_dashboard/layout.php';
    `], {encoding:'utf8'});
    await page.setViewportSize({width,height:1100});
    await page.route('http://localhost/**', route => {
      const path = new URL(route.request().url()).pathname;
      if (path === '/') return route.fulfill({contentType:'text/html',body:'<!doctype html>' + html});
      if (path.startsWith('/assets/vendors/tabler-icons/')) return route.fulfill({path:'../student_management'+path});
      return route.abort();
    });
    await page.goto('http://localhost/');
    await page.addStyleTag({url:'/assets/vendors/tabler-icons/tabler-icons.min.css'});
    for (const path of ['vendors/bootstrap/css/bootstrap.min.css','css/app_shell.css','css/dashboard_home.css','css/examination_dashboard.css']) {
      await page.addStyleTag({path:'../student_management/assets/'+path});
    }
    await expect(page.locator('.exam-tool')).toHaveCount(9);
    await expect(page.locator('.exam-stage')).toHaveCount(registration ? 4 : 0);
    await expect(page.locator('.exam-priority-row')).toHaveCount(Number(registration));
    if (registration) {
      await expect(page.locator('.exam-stage').first()).toContainText('99.9%');
      await expect(page.locator('.exam-stage').first()).toHaveAttribute('data-module',/not_issued&session=7/);
    }
    await expect(page.getByText('No grades')).toHaveCount(Number(results));
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    await page.evaluate(() => document.fonts.ready);
    expect(await page.evaluate(() => document.fonts.check('16px tabler-icons'))).toBe(true);
    await page.screenshot({path:'screenshots/exam-dashboard-'+width+'.png',fullPage:true});
  });
}
