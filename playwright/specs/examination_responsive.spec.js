const {test,expect}=require('@playwright/test');
const {AuthHelper,getTestCredentials}=require('../helpers/auth.helper');

test('Signed-in examination layouts at phone, tablet and desktop widths',async({page,baseURL})=>{
    test.setTimeout(150000);
    const {admin}=getTestCredentials();
    test.skip(!['localhost','127.0.0.1'].includes(new URL(baseURL).hostname)||!admin?.email||!admin?.password,'Local test administrator required');
    await new AuthHelper(page).login(admin.email,admin.password);
    const screens={
        'examination_dashboard.php':'Examination Dashboard',
        'students.php?context=examination':'Students',
        'sbte_registration_reports.php':'SBTE Registration Reports',
        'sbte_registration_summary.php':'Technology & Class Summary',
        'admit_card_builder.php':'Admit Card Designer',
        'academic_policies.php':'Scoring Policies',
        'academic_policies.php?workspace=calendar':'Exam Calendar',
        'academic_policies.php?workspace=eligibility':'Exam Eligibility',
        'academic_policies.php?workspace=marks':'Marks & Verification',
        'academic_policies.php?workspace=results':'Results & Gazette',
        'academic_policies.php?workspace=analytics':'Exam Analytics'
    };
    for(const [module,heading] of Object.entries(screens)) {
        await page.evaluate(file=>window.loadModule(file),module);
        const panel=page.locator('#module-content');
        await expect(panel.locator('h1:visible,h2:visible,h4:visible').first()).toContainText(heading);
        if(module.startsWith('academic_policies')) await expect(panel.locator('#academic-policies:not([aria-busy]) .ap-body .ap-card').first()).toBeVisible();
        for (const width of [1440,1280,1024,768,375,320]) {
            await page.setViewportSize({width,height:820});
            await page.evaluate(async()=>{
                await document.fonts.ready;
                await new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done)));
                await Promise.allSettled(document.getAnimations().filter(a=>a instanceof CSSTransition).map(a=>a.finished));
            });
            const metrics=await panel.evaluate(el=>({
                overflow:el.scrollWidth-el.clientWidth,
                clipped:[...el.querySelectorAll('.sa-page-header-actions,.page-actions,.admit-header-actions,.ap-steps,.funnel-filter-grid')]
                    .filter(n=>n.clientWidth && n.scrollWidth>n.clientWidth+2).map(n=>n.className)
            }));
            if(metrics.overflow>2) console.log(module,width,await panel.evaluate(el=>[...el.querySelectorAll('*')].filter(n=>
                n.clientWidth && n.scrollWidth>n.clientWidth+2 && getComputedStyle(n).overflowX==='visible'
            ).slice(0,10).map(n=>[n.className,n.scrollWidth-n.clientWidth])));
            expect.soft(metrics.overflow,module+' '+width).toBeLessThanOrEqual(2);
            expect.soft(metrics.clipped,module+' '+width).toEqual([]);
        }
    }
});
