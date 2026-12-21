const {test,expect}=require('@playwright/test');
const {spawn}=require('node:child_process');
const {once}=require('node:events');
const {randomBytes}=require('node:crypto');
const {createInterface}=require('node:readline');
const {AuthHelper}=require('../helpers/auth.helper');

test.use({trace:'off',video:'off',screenshot:'off'});
const proxy=process.env.E2E_EXAM_LOCAL_PROXY;
if (proxy && /^http:\/\/127\.0\.0\.1:\d+$/.test(proxy)) test.use({proxy:{server:proxy,bypass:'<-loopback>'}});

test('Signed-in staff use all three optional policy tools',async({browser,page,baseURL})=>{
    test.skip(process.env.E2E_OPTIONAL_TOOLS!=='1','Requires a disposable local exam installation');
    test.setTimeout(240000);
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
    const fixture=spawn(process.env.PHP_BINARY||'php',['tests/test_academic_policy_versions.php','--optional-tools-fixture'],
        {cwd:'..',env:{...process.env,E2E_EXAM_FIXTURE_PASSWORD:password},stdio:['pipe','pipe','inherit']});
    const closed=once(fixture,'close');
    const reviewer=await browser.newPage({baseURL,proxy:{server:proxy,bypass:'<-loopback>'},viewport:{width:375,height:820}});
    let completed=false;
    try {
        let data;
        for await (const line of createInterface({input:fixture.stdout})) {
            if (line.startsWith('DEV_TEST_TOOLS_READY ')) { data=JSON.parse(line.slice(line.indexOf(' ')+1));break; }
        }
        expect(data).toBeDefined();
        const login=async(p,role)=>{
            await new AuthHelper(p).login('DEV_TEST_tools_'+role+'@example.invalid',password,'/dashboard','login');
            await p.goto('academic-policies?workspace=overview');
            await expect(p.locator('#academic-policies')).toHaveAttribute('data-institution',String(data.tenant));
            await expect(p.locator('#ap-tool-toggle')).toBeVisible();
        };
        const act=(p,a)=>p.locator('#academic-policies:not([aria-busy]) [data-do="'+a+'"]:visible').first().click();
        const click=(p,text)=>p.getByText(text,{exact:true}).filter({visible:true}).first().click();
        const confirm=async(p,a)=>{await act(p,a);await click(p,'Confirm');};
        const tool=async(p,a)=>{
            const link=p.locator('#submenu-policy-tools a[data-module$="workspace='+a+'"]');
            await expect(link).toHaveCount(1);
            if (p.viewportSize().width<1200) await p.click('#headerCollapse');
            const toggle=p.locator('.policy-tools-toggle');
            if (await toggle.getAttribute('aria-expanded')!=='true') await toggle.click();
            await link.click({timeout:8000});
            await expect(p).toHaveURL(new RegExp('workspace='+a));
            await expect(link).toHaveClass(/active/);
            await expect(p.locator('#academic-policies')).toHaveAttribute('data-workspace',a);
            await expect(p.locator('#academic-policies .ap-steps')).toHaveCount(0);
            if (process.env.POLICY_SHOTS && a==='impact') {
                await p.waitForSelector('#ap-session');
                await link.scrollIntoViewIfNeeded();
                await p.locator('.policy-tools-group').screenshot({path:'screenshots/optional-group.png'});
            }
        };
        const fits=async p=>expect(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);

        await login(page,'maker');
        await verify(reviewer);
        await login(reviewer,'reviewer');
        await expect(reviewer.locator('#submenu-policy-tools a')).toHaveCount(2);
        await expect(page.locator('#submenu-policy-tools a')).toHaveCount(3);
        const retired=async p=>{
            await expect(p.locator('#sidebarnav [data-module="exam_results.php"]')).toHaveCount(0);
            const statuses=await p.evaluate(async base=>{
                const responses=[];
                for(const path of ['exam-results','student_management/exam_results.php',
                    'student_management/index.php?module=exam_results.php','student_management/exam_results_ajax.php']){
                    const response=await fetch(new URL(path,base),path.endsWith('_ajax.php')?
                        {method:'POST',body:JSON.stringify({action:'save_policy'})}:{});
                    responses.push(response.status);
                }
                return responses;
            },baseURL);
            expect(statuses).toEqual([410,410,410,410]);
        };
        await retired(page);
        const gone=page.waitForResponse(r=>r.url().includes('exam_results.php') && r.status()===410,{timeout:15000});
        await page.evaluate(()=>{ window.loadModule('exam_results.php'); });
        await gone;
        await expect.poll(()=>page.evaluate(()=>window.currentModule)).not.toMatch(/^exam_results/);
        await expect(page.locator('.exam-results-container')).toHaveCount(0);
        await expect(page.locator('#academic-policies .ap-card').first()).toBeVisible();
        await expect(page.locator('#ap-tool-toggle')).toBeVisible();
        await expect(page.locator('#ap-tool-list [data-do=impact]')).toHaveCount(0);
        await tool(page,'impact');
        await page.selectOption('#ap-session',String(data.session));
        await page.selectOption('#ap-program',String(data.tech));
        await page.selectOption('#ap-subject',String(data.subject));
        await click(page,'Scenario →');
        await act(page,'compare');
        const report=page.locator('#ap-report');
        await expect(report).toContainText('DEV_TEST_Math');
        await act(page,'myimpact');
        await expect(page.locator('.ap-status')).toContainText('no queued');
        await expect(report).toContainText('DEV_TEST_Math');
        await click(page,'← Scenario');
        await act(page,'queueimpact');
        await expect(report).toContainText('Queued for scoring');
        await act(page,'advanceimpact');
        await expect(report).toContainText('Checking source records');
        await page.reload();
        await act(page,'advanceimpact');
        await expect(report).toContainText('Verified summary at completion');
        await expect(report).toContainText('8 results processed');
        await click(page,'← Selection');
        await click(page,'Scenario →');
        await act(page,'compare');
        await act(page,'myimpact');
        await expect(report).toContainText('Verified summary at completion');
        await page.reload();
        await act(page,'returnComparison');
        await expect(report).toContainText('DEV_TEST_Math');
        await confirm(page,'requestpilot');
        await expect(page.locator('.ap-status')).toContainText('Pilot submitted');
        await tool(page,'pilots');
        await expect(page.locator('.ap-pilot .ap-chip')).toHaveText('Awaiting review');
        await expect(page.locator('[data-do=approvepilot]')).toHaveCount(0);

        await tool(reviewer,'pilots');
        await click(reviewer,'Rules & history →');
        await expect(reviewer.locator('.ap-pilot')).toContainText('DEV_TEST_tools_maker');
        await fits(reviewer);
        await click(reviewer,'Decision →');
        const reason=reviewer.locator('.ap-pilot textarea');
        await reason.fill('DEV_TEST independent review');
        await reviewer.reload();
        await expect(reason).toHaveValue('DEV_TEST independent review');
        await confirm(reviewer,'approvepilot');
        await expect(reviewer.locator('.ap-pilot .ap-chip')).toHaveText('Active');
        await page.reload();
        await click(page,'Rules & history →');
        await expect(page.locator('.ap-pilot')).toContainText('DEV_TEST_tools_reviewer');
        await act(page,'runpilot');
        await expect(report).toContainText('DEV_TEST_Math');
        await click(reviewer,'Rules & history →');
        await click(reviewer,'Decision →');
        await reason.fill('DEV_TEST stop rehearsal');
        await confirm(reviewer,'stoppilot');
        await expect(reviewer.locator('.ap-pilot .ap-chip')).toHaveText('Stopped');

        await act(page,'pilots');
        await tool(page,'legacy');
        await page.setViewportSize({width:375,height:820});
        await act(page,'legacyrows');
        await expect(page.locator('.ap-mark').first()).toBeVisible();
        await act(page,'legacy');
        await act(page,'inspectlegacy');
        await page.selectOption('#ap-target-program',String(data.tech));
        await page.selectOption('#ap-target-session',String(data.session));
        await page.selectOption('[data-source-fee]',String(data.item));
        await act(page,'maplegacy');
        await expect(page.locator('#ap-conversion-review')).toContainText('DEV_TEST_item');
        await page.reload();
        await expect(page.locator('#ap-conversion-review')).toContainText('DEV_TEST_item');
        await fits(page);
        await click(page,'Create draft →');
        await confirm(page,'convertlegacy');
        await expect(page.locator('.ap-detail')).toContainText('LEGACY_'+data.old);
        await fits(page);
        for (const role of ['resultsOnly','policiesOnly']) {
            const limited=await browser.newPage({baseURL,proxy:{server:proxy,bypass:'<-loopback>'}});
            try {
                await verify(limited);
                await new AuthHelper(limited).login('DEV_TEST_tools_'+role+'@example.invalid',password,'/dashboard','login');
                if(role==='policiesOnly'){
                    await limited.goto('academic-policies?workspace=overview');
                    await expect(limited.locator('#academic-policies')).toBeVisible();
                }
                await retired(limited);
            } finally { await limited.close(); }
        }
        completed=true;
    } finally {
        fixture.stdin.end(completed?'verify\n':'');
        await reviewer.close();
        expect((await closed)[0]).toBe(0);
    }
});
