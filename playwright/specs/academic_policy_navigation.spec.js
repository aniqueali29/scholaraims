const {test,expect}=require('@playwright/test');
const {AuthHelper,getTestCredentials}=require('../helpers/auth.helper');

test('Local signed-in policy dashboard, scoring preview and SPA revisit',async({page,baseURL})=>{
    const {admin}=getTestCredentials();
    test.skip(!['localhost','127.0.0.1'].includes(new URL(baseURL).hostname) || !admin?.email || !admin?.password,
        'Local test administrator required');
    await new AuthHelper(page).login(admin.email,admin.password);
    await page.goto('academic-policies?workspace=overview',{waitUntil:'domcontentloaded'});
    const panel=page.locator('#academic-policies');
    await expect(panel.locator('.ap-overview')).toBeVisible({timeout:12000});
    await panel.locator('#ap-tool-toggle').click();
    await panel.locator('[data-do=new]').click();
    await panel.locator('.ap-steps [data-id="4"]').click();
    await panel.locator('[name=sample]').first().fill('50');
    await panel.locator('[name=sample]').last().fill('75');
    await panel.locator('[data-do=trial]').click();
    await expect(panel.locator('#ap-trial-result')).toContainText('Final 70.00%');
    await panel.locator('[data-do=cancelDraft]').click();
    await page.locator('#smartConfirmBtn').click();
    await expect(panel.locator('#ap-list')).toBeVisible();
    const reloaded=page.waitForResponse(response=>response.url().includes('academic_policies_ajax.php')
        && response.request().postDataJSON()?.action==='dashboard');
    await page.evaluate(()=>window.loadModule('academic_policies.php'));
    expect((await reloaded).ok()).toBeTruthy();
    await expect(page.locator('#academic-policies #ap-list')).toHaveCount(1);
});
