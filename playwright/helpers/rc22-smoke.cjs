const {chromium} = require('playwright');
const base=process.env.RC_URL;
if(!/^http:\/\/127\.0\.0\.1:\d+\/scholaraims$/.test(base)||!process.env.RC_PASSWORD) throw Error('Isolated runner required');
(async()=>{
 const browser=await chromium.launch();
 try{
 const ctx=await browser.newContext({serviceWorkers:'block'});
 await ctx.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
 const page=await ctx.newPage();
 page.setDefaultTimeout(45000);
 let errors=[];
 page.on('pageerror',e=>errors.push(e.message.slice(0,80)));
 page.on('response',r=>{if(r.status()>=500)errors.push(r.status()+' '+new URL(r.url()).pathname)});
 await page.goto(base+'/login');
 console.log('login',new URL(page.url()).pathname,await page.title());
 const captcha=await (await ctx.request.get(base+'/auth/captcha_gen.php',{maxRedirects:0})).text();
 const [,a,op,c]=captcha.match(/(\d) ([+-]) (\d) =/)||[];
 if(!op)throw Error('Captcha unavailable');
 await page.fill('[name=email]','DEV_TEST_full@example.invalid');
 await page.fill('[name=password]',process.env.RC_PASSWORD);
 await page.fill('[name=captcha]',String(Number(a)+(op==='+'?1:-1)*Number(c)));
 await Promise.all([page.waitForNavigation(),page.locator('form:has([name=password]) button[type=submit]').first().click()]);
 console.log('after login',new URL(page.url()).pathname);
 for (const path of ['dashboard','students?context=examination','admit-cards','academic-policies?workspace=overview','academic-policies','academic-policies?workspace=calendar','fees','fee-reports','bank-reconciliation','staff-management']){
    const response=await page.goto(base+'/'+path,{waitUntil:'domcontentloaded'});
    await page.waitForTimeout(600);
    const text=await page.locator('body').innerText();
    console.log(path,response.status(),new URL(page.url()).pathname,text.length);
    if(response.status()!==200||/\/(login|license_failed|install|unauthorized)/.test(page.url())||text.length<140||/Fatal error|Access denied/i.test(text)) throw Error('Invalid page '+path);
 }
 if(errors.length)throw Error(errors.slice(0,4).join(', '));
 console.log('Passed signed-in pages');
 } finally {await browser.close()}
})().catch(e=>{console.error(e.message.slice(0,220));process.exitCode=1});
