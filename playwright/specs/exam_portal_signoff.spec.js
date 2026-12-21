const {test,expect}=require('@playwright/test');
const {checkGazette,checkTranscript}=require('../helpers/exam_release_check');

// Run headed, one worker, against a local isolated installation with a published fixture.
// The operator signs in through the normal UI. No credentials or sessions are persisted.
test.use({trace:'off',video:'off',screenshot:'off'});
const isolated=process.env.E2E_EXAM_LOCAL_PROXY;
if (isolated) {
    if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(isolated)) throw Error('Expected loopback test proxy');
    test.use({proxy:{server:isolated,bypass:'<-loopback>'}});
}
for (const role of ['staff','student']) {
    test('Examination portal acceptance for '+role,async({page,baseURL})=>{
        test.skip(process.env.E2E_EXAM_SIGNOFF!=='1','Requires a dedicated local sign-off installation');
        test.setTimeout(isolated?65000:300000);
        expect(['localhost','127.0.0.1']).toContain(new URL(baseURL).hostname);
        const failures=[];
        page.on('response',response=>{
            const url=new URL(response.url());
            if (url.origin===new URL(baseURL).origin && response.status()>=400) {
                failures.push(response.status()+' '+url.pathname);
            }
        });
        const fixture=process.env.E2E_EXAM_POLICY;
        expect(fixture).toMatch(/^(DEV_TEST_|E2E_TEST_|RELEASE_TEST_)[A-Z0-9_]+$/);
        if (isolated) {
            const {AuthHelper}=require('../helpers/auth.helper');
            const response=await page.goto('login');
            expect(response.headers()['x-exam-fixture']).toMatch(/^[a-z0-9]{6,}$/);
            expect('dev_test_exam_'+response.headers()['x-exam-fixture']).toBe(process.env.DB_NAME.toLowerCase());
            const account=role==='staff'?'admin':'student';
            const password=process.env.E2E_EXAM_FIXTURE_PASSWORD;
            expect(Boolean(password && password.length>=32)).toBe(true);
            await new AuthHelper(page).login('DEV_TEST_A03_'+account+'@example.invalid',password,role==='staff'?'/dashboard':'/portal','login');
        } else {
            console.log('Sign in with the isolated '+role+' test account and complete verification.');
            await page.goto('auth/login.php',{waitUntil:'domcontentloaded'});
        }
        await page.waitForURL(role==='staff'?/\/(?:dashboard|academic-policies)(?:[?#]|$)|\/dashboard_home\.php/:/\/portal(?:[?#]|$)|\/student_portal\.php/,{timeout:180000});
        for (const width of [1280,375]) {
            await page.setViewportSize({width,height:800});
            if (role==='staff') {
                await page.goto('academic-policies?policy_status=all');
                await expect(page.locator('#academic-policies #ap-search')).toBeVisible();
                const panel=page.locator('#academic-policies');
                await panel.locator('#ap-search').fill(fixture);
                const row=panel.locator('#ap-list .ap-row').filter({has:page.getByText(fixture,{exact:true})});
                await row.locator('[data-do=open]').click();
                await expect(panel.getByText('Version history',{exact:true})).toBeVisible();
                await panel.locator('[data-do=back]').first().click();
                await expect(panel.locator('#ap-search')).toBeVisible();
                await page.goto('academic-policies?workspace=results');
                await checkGazette(page,fixture);
            } else {
                await page.goto('portal#performance');
                await checkTranscript(page,fixture);
            }
            expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
        }
        expect(failures).toEqual([]);
    });
}
