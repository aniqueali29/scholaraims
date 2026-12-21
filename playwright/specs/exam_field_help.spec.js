const {test,expect}=require('@playwright/test');
const {execFileSync}=require('node:child_process');
const assets='../student_management/assets/';


test.use({hasTouch:true});

test('Dynamic examination filters stay plain beside guided form fields',async({page})=>{
    await page.route('http://localhost/**',route=>route.fulfill({contentType:'text/html',
        body:'<main id="academic-policies"></main><div id="exam-guide-content"></div>'}));
    await page.goto('http://localhost/DEV_TEST_filters');
    await page.addScriptTag({path:assets+'js/exam_field_help.js'});
    await page.locator('#academic-policies').evaluate(root=>{
        for (const key of ['find','find-advice','seat-search','entry-search','permit-search','person','release-search']) {
            root.insertAdjacentHTML('beforeend','<input id="ap-'+key+'">');
        }
        for (const key of ['entry-status','permit-status','release-filter','revision','paper-scope','reference','kind']) {
            root.insertAdjacentHTML('beforeend','<select id="ap-'+key+'"></select>');
        }
        root.insertAdjacentHTML('beforeend','<input type="search" name="code"><label>Code<input name="code"></label>');
    });
    await expect(page.locator('label .exam-guide-icon')).toHaveCount(1);
    await expect(page.locator('.exam-guide-icon')).toHaveCount(1);
    await expect(page.locator('.exam-guide-control')).toHaveCount(0);
});

function render(view) {
    // Connect only to the explicit test schema. Never load the installation DB configuration.
    const php=view==='roster' ? `
        $base='../student_management/views/';
        define('CSP_NONCE','DEV_TEST');
        $_SESSION['csrf_token']='DEV_TEST';
        $is_examination_context=$can_request_dispatch=$can_review_dispatch=true;
        $students_context='examination';
        $is_suspended=$is_restricted_role=false;
        $active_session_id=$session_filter=0;
        $classes=$sections=$sessions=$all_technologies=$user_tech_ids=[];
        $class_filter=$section_filter=$technology_filter=$search_roll='';
        $status_filter='active';
        require $base.'students/filters.php';
        echo '<div id="studentResultsWrap"><div class="students-table-toolbar"><strong>Students</strong></div><input type="checkbox" id="selectAllTable"></div></form></div>';
        require $base.'students/modals/student_export_modal.php';
    ` : view==='dispatch' ? `
        $base='../student_management/views/students/modals/';
        $can_request_dispatch=$can_review_dispatch=$can_manage_examination_students=true;
        require $base.'sbte_registration_modal.php';
        require $base.'sbte_corrections.php';
    ` : `
        $base='../student_management/views/';
        if (!defined('CSP_NONCE')) define('CSP_NONCE','DEV_TEST');
        if (getenv('E2E_EXAM_HELP')!=='1' && in_array($argv[1],['reports','summary'],true)) {
            function getAssetVersion(){return 'DEV_TEST';}
            $filterOptions=array_fill_keys(['sessions','technologies','classes','sections'],[]);
            $filters=['sessionId'=>0,'technologyId'=>0,'className'=>'','section'=>'','dateBasis'=>'issue',
                'dateFrom'=>'','dateTo'=>'','overdueDays'=>7,'cohort'=>'active','status'=>'all','search'=>''];
            $report=['offset'=>0,'rows'=>[],'breakdown'=>[],'total'=>0,'truncated'=>false,
                'summary'=>array_fill_keys(['total','not_issued','awaiting_return','received','sent','overdue',
                    'late_fees','registration_fees','total_fees','students_with_late_fees'],0)];
        } else {
            if (getenv('DB_HOST')!=='127.0.0.1' || !preg_match('/^DEV_TEST_exam_[a-z0-9]+$/i',getenv('DB_NAME'))
                || !getenv('DB_PORT') || !getenv('DB_USER')) exit(2);
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            $conn=new mysqli('127.0.0.1',getenv('DB_USER'),getenv('DB_PASS'),getenv('DB_NAME'),(int)getenv('DB_PORT'));
            if (strcasecmp($conn->query('SELECT DATABASE()')->fetch_row()[0],getenv('DB_NAME'))) exit(3);
            require '../includes/AdmitCardService.php';
            require '../includes/SbteRegistrationService.php';
            $conn->begin_transaction();
            try {
                $name='DEV_TEST_guide_'.bin2hex(random_bytes(5));
                $email=$name.'@example.invalid';
                $create=$conn->prepare('INSERT INTO institutions (institution_name,email,approval_status) VALUES (?,?,"approved")');
                $create->bind_param('ss',$name,$email);
                $create->execute();
                $tenant=$conn->insert_id;
                if ($argv[1]==='card') {
                    $config=AdmitCardService::getAdmitCardBuilderData($conn,$tenant,[])['config'];
                    require $base.'admit_cards/designer_tabs.php';
                } else {
                    $service=new SbteRegistrationService($conn,$tenant);
                    $report=$service->buildReport([]);
                    $filterOptions=$service->getReportFilterOptions();
                    $filters=$report['filters'];
                }
            } finally { $conn->rollback(); }
        }
        if ($argv[1]!=='card') {
            $currency='Rs.';
            $reportValidationError='';
            $allowedPageSizes=[25,50,100,250];
            $perPage=50;
            $page=$totalPages=1;
            $isAjax=true;
            $e=static fn($x)=>htmlspecialchars((string)$x,ENT_QUOTES,'UTF-8');
            require $base.($argv[1]==='summary'?'sbte_registration_summary/summary_layout.php':'sbte_registration_reports/reports_layout.php');
        }
    `;
    return execFileSync(process.env.PHP_BINARY||'php',['-r',php,view],{encoding:'utf8'});
}

for(const view of ['card','dispatch','summary','reports','roster']){
    test('Exam guides on '+view,async({page})=>{
        test.skip(view==='card' && process.env.E2E_EXAM_HELP!=='1','Requires a disposable local exam schema');
        const markup=render(view).replace(/<script[^>]*>[\s\S]*?<\/script>|<link[^>]*>/gi,'');
        await page.route('http://localhost/**',route=>route.fulfill({contentType:'text/html',
            body:markup+(markup.includes('id="exam-guide-content"')?'':'<div id="exam-guide-content"></div>')}));
        await page.goto('http://localhost/DEV_TEST_exam_'+view);
        for(const style of ['vendors/bootstrap/css/bootstrap.min.css','css/exam_field_help.css'])
            await page.addStyleTag({path:assets+style});
        await page.addScriptTag({path:assets+'js/exam_field_help.js'});
        if (view==='roster') {
            await page.addStyleTag({path:assets+'css/students.css'});
            await page.addStyleTag({path:assets+'css/responsive_filter_drawer.css'});
            await page.addScriptTag({path:assets+'vendors/bootstrap/js/bootstrap.bundle.min.js'});
        }
        if (view==='dispatch') {
            await page.addScriptTag({path:assets+'vendors/bootstrap/js/bootstrap.bundle.min.js'});
            await page.evaluate(()=>new bootstrap.Modal('#sbteRegistrationModal').show());
        }
        if (view==='summary' || view==='reports') {
            await expect(page.locator('.sbte-report-page select').first()).toBeAttached();
            await expect(page.locator('.exam-guide-icon,.exam-guide-control')).toHaveCount(0);
            return;
        }
        if (view==='dispatch') {
            await expect(page.locator('#sbteQueueStatus')).not.toHaveAttribute('aria-describedby',/exam-guide/);
        }
        const scope=view==='roster'?page.locator('#studentExportForm'):page;
        const missing=await scope.locator('input:not([type=hidden]),select,textarea').evaluateAll(controls=>
            controls.filter(c=>c.id!=='sbteQueueStatus' && !c.getAttribute('aria-describedby')?.includes('exam-guide-')).map(c=>c.id||c.name));
        expect(missing).toEqual([]);
        const icon=page.locator('.exam-guide-icon:visible').first();
        for (const width of [320,1280]) {
            await page.setViewportSize({width,height:640});
            if (view==='roster' && width===320) {
                await page.locator('[data-bs-target="#studentFilterDrawer"][data-bs-toggle]').click();
                await expect(page.locator('#studentFilterDrawer')).toHaveClass(/show/);
            }
            if (view==='roster') {
                await expect(page.locator('.examination-roster .exam-guide-icon, #studentFilterDrawer .exam-guide-icon')).toHaveCount(0);
                await expect(page.locator('#liveSearch')).toBeVisible();
                await expect(page.locator('#selectAllTable')).not.toHaveAttribute('aria-describedby',/exam-guide/);
                continue;
            }
            await icon.tap();
            await expect(page.getByRole('tooltip')).toBeInViewport({ratio:0.99});
            await page.keyboard.press('Escape');
            await expect(page.getByRole('tooltip')).toHaveCount(0);
        }
        if (view==='card') {
            const toggle=page.locator('#in_show_logo');
            const checked=await toggle.isChecked();
            await toggle.locator('..').locator('.exam-guide-icon').click();
            expect(await toggle.isChecked()).toBe(checked);
        }
    });
}
