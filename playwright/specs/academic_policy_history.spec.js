const {test,expect}=require('@playwright/test');

for (const width of [375,1280]) {
    test('Unsaved policy survives browser history and delayed navigation '+width,async({page})=>{
        await page.setViewportSize({width,height:800});
        await page.route('https://router.test/dashboard',route=>route.fulfill({body:'<div id="top-loader"></div><div id="module-content"></div>'}));
        await page.goto('https://router.test/dashboard');
        await page.addScriptTag({path:'../student_management/assets/vendors/jquery/jquery.min.js'});
        await page.evaluate(()=>{
            window.appRouterConfig={initialModule:'dashboard_home.php'};
            window.smartConfirm=(title,message,ok)=>{window.approve=ok;};
            window.calls=[];
            jQuery.ajax=options=>{
                window.calls.push(options.url);
                const complete=()=>{
                    options.success(options.url.includes('academic_policies')?
                        '<div id="academic-policies" data-unsaved="1"><input id="mark" value="31"></div>':options.url);
                    options.complete?.();
                };
                if(options.url.includes('students')) window.delayed=complete;
                else setTimeout(complete,0);
                return {readyState:1,abort(){}};
            };
        });
        await page.addScriptTag({path:'../student_management/assets/js/app_router.js'});
        const body=page.locator('#module-content');
        await expect(body).toContainText('dashboard_home.php');
        await page.evaluate(()=>{window.loadModule('academic_policies.php');});
        await page.fill('#mark','82');
        const policy=page.url();
        await page.evaluate(()=>history.back());
        await page.waitForFunction(()=>!!window.approve);
        await expect(page).toHaveURL(policy);
        await expect(page.locator('#mark')).toHaveValue('82');
        await page.evaluate(()=>{window.approve=null; history.back();});
        await page.waitForFunction(()=>!!window.approve);
        await page.evaluate(()=>window.approve());
        await expect(body).toContainText('dashboard_home.php');
        await page.evaluate(()=>history.forward());
        await expect(page.locator('#mark')).toHaveValue('31');
        await page.evaluate(()=>{
            document.querySelector('#academic-policies').dataset.unsaved='0';
            window.loadModule('students.php');
            window.loadModule('dashboard_home.php');
        });
        await expect(body).toContainText('dashboard_home.php');
        await page.evaluate(()=>window.delayed());
        await expect(body).toContainText('dashboard_home.php');
    });
}
