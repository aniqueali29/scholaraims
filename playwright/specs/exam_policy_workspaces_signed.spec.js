const {test,expect}=require('@playwright/test');
const {spawn}=require('node:child_process');
const {once}=require('node:events');
const {randomBytes}=require('node:crypto');
const {createInterface}=require('node:readline');
const {AuthHelper}=require('../helpers/auth.helper');

test.use({trace:'off',video:'off',screenshot:'off'});
const proxy=process.env.E2E_EXAM_LOCAL_PROXY;
if (proxy && /^http:\/\/127\.0\.0\.1:\d+$/.test(proxy)) test.use({proxy:{server:proxy,bypass:'<-loopback>'}});

test('Signed-in academic policy and exam workspace navigation',async({browser,page,baseURL})=>{
    test.skip(process.env.E2E_POLICY_WORKSPACES!=='1','Requires a disposable local exam installation');
    test.setTimeout(360000);
    page.setDefaultTimeout(15000);
    page.setDefaultNavigationTimeout(45000);
    expect(proxy).toMatch(/^http:\/\/127\.0\.0\.1:\d+$/);
    expect(['localhost','127.0.0.1']).toContain(new URL(baseURL).hostname);
    const verify=async p=>{
        await p.route('**/*',r=>new URL(r.request().url()).origin===new URL(baseURL).origin?r.continue():r.abort());
        const response=await p.goto('login');
        const marker=response.headers()['x-exam-fixture'];
        expect(marker).toMatch(/^[a-z0-9]{6,}$/);
        expect(process.env.DB_NAME.toLowerCase()).toBe('dev_test_exam_'+marker);
    };
    await verify(page);
    const password=randomBytes(24).toString('hex');
    const fixture=spawn(process.env.PHP_BINARY||'php',['tests/test_academic_policy_versions.php','--portal-fixture','--workspace-check'],
        {cwd:'..',env:{...process.env,E2E_EXAM_FIXTURE_PASSWORD:password},stdio:['pipe','pipe','inherit']});
    const closed=once(fixture,'close');
    try {
        let ready=false;
        for await (const line of createInterface({input:fixture.stdout})) {
            if (line==='DEV_TEST_A03_READY') { ready=true;break; }
        }
        expect(ready).toBe(true);
        const limited=await browser.newPage({baseURL,proxy:{server:proxy,bypass:'<-loopback>'}});
        try {
            await verify(limited);
            await new AuthHelper(limited).login('DEV_TEST_limited@example.invalid',password,'/dashboard','login');
            await limited.goto('academic-policies?workspace=overview');
            await expect(limited.locator('#academic-policies .ap-overview')).toContainText('Institution-wide Academic Access (Examinations only)');
            await expect(limited.locator('#sidebarnav [data-module$="workspace=calendar"]')).toHaveCount(0);
            await expect(limited.locator('#sidebarnav [data-module$="workspace=teaching"]')).toBeAttached();
        } finally { await limited.close(); }
        await new AuthHelper(page).login('DEV_TEST_A03_staff@example.invalid',password,'/dashboard','login');
        await expect(page).toHaveURL(/\/(?:examination-)?dashboard(?:[?#]|$)/);
        const root=page.locator('#academic-policies');
        const action=name=>root.locator('[data-do="'+name+'"]:visible').first().click({timeout:8000});
        const fits=async key=>{
            console.log('Checked',key,page.viewportSize().width);
            await expect(root.locator('.ap-error'),key).toBeHidden();
            expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),key).toBe(true);
        };
        await page.goto('academic-policies?workspace=overview');
        await expect(page.locator('#sidebarnav [data-module$="workspace=calendar"]')).toBeAttached();
        await expect(root).toHaveAttribute('data-calendar-requirements','[]');
        await page.click('#ap-tool-toggle');
        await action('setup');
        await root.locator('.ap-steps [data-id="2"]').click();
        await root.locator('[data-module$="workspace=impact"]').click();
        await expect(page.locator('#ap-session')).toBeVisible();
        await expect(page.locator('#submenu-policy-tools [data-module$="workspace=impact"]')).toHaveClass(/active/);
        await page.goto('academic-policies?workspace=overview');
        await page.click('#ap-tool-toggle');
        await action('assignments');
        await expect(root.locator('#ap-planner')).toBeVisible();
        await expect(root.locator('.ap-steps')).toHaveCount(0);
        await action('back');
        await page.goto('academic-policies?workspace=overview');
        await page.click('#ap-tool-toggle');
        await action('new');
        await root.locator('.ap-steps [data-id="4"]').click();
        await root.locator('[name=sample]').first().fill('50');
        await root.locator('[name=sample]').last().fill('75');
        await action('trial');
        await expect(root.locator('#ap-trial-result')).toContainText('Final 70.00%');
        await action('cancelDraft');
        await page.locator('#smartConfirmBtn').click();
        await expect(root.locator('#ap-list')).toBeVisible();
        for (const width of [1280,375]) {
            await page.setViewportSize({width,height:840});
            for (const [route,selector] of [
                ['examination-dashboard','.examination-dashboard'],
                ['students?context=examination','.examination-roster'],
                ['sbte-registration-reports','#sbteReportSearch'],
                ['sbte-registration-summary','#sbteSummaryFilterHeading'],
                ['admit-cards','.admit-builder-wrap']
            ]) {
                const response=await page.goto(route);
                expect(response.status(),route).toBe(200);
                await expect(page.locator(selector),route).toBeAttached();
                await expect(page.locator('[data-module="exam_results.php"]')).toHaveCount(0);
                await fits(route);
            }
            for (const key of ['overview','policies','calendar','eligibility','marks','results','analytics']) {
                await page.goto('academic-policies?'+(key==='policies'?'policy_status=all':'workspace='+key));
                await expect(root).toHaveAttribute('data-workspace',key);
                await expect(root.locator('.ap-card').first()).toBeVisible();
                await expect(root.locator('.ap-steps')).toHaveCount(0);
                await fits(key);
                const refresh=root.locator('#ap-tools > [aria-label="Refresh"]');
                await expect(refresh).toBeVisible();
                const heading=await root.locator('.sa-page-title').boundingBox();
                const controls=await root.locator('#ap-tools').boundingBox();
                expect(controls.x,key).toBeGreaterThanOrEqual(heading.x+heading.width-1);
                expect(Math.abs(controls.y-heading.y),key).toBeLessThan(14);
                await refresh.click();
                await expect(root).not.toHaveAttribute('aria-busy','true');
                await fits(key+' refreshed');
                if(key==='overview') {
                    await root.locator('[data-module$="policy_status=approved"]').click();
                    await expect(root.locator('#ap-state')).toHaveValue('approved');
                }
                if(key==='calendar'){
                    await action('newpaper');
                    await expect(root.locator('#ap-session')).toBeDisabled();
                    await fits('paper registration');
                    await action('papers');
                }
                if(key==='eligibility'){
                    await action('eligibilitysummary');
                    await expect(root.locator('#entry-health-title')).toBeVisible();
                    await fits('eligibility summary');
                }
                if(key==='marks'){
                    await action('teaching');
                    await expect(root).toContainText('Open marking windows');
                    await fits('marking windows');
                }
                if(key==='analytics'||key==='results'){
                    await action('gazette');
                    await expect(root).toContainText('Published gazette');
                    await fits('gazette');
                }
            }
        }
    } finally {
        fixture.stdin.end();
        expect((await closed)[0]).toBe(0);
    }
});
