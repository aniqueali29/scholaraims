const {test,expect}=require('@playwright/test');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const crypto=require('node:crypto');

// Render the local package read-only. No installation, license binding or database POST.
test.use({trace:'off',video:'off',screenshot:'off'});
for(const width of [375,1280]) test('Packaged examination installer preflight '+width,async({page})=>{
    const file=process.env.E2E_EXAM_PACKAGE;
    test.skip(!file,'Requires a locally built ScholarAIMS development package');
    expect(file).toMatch(/^scholaraims-v[0-9a-z.-]+-dev-\d{8}-\d{6}\.zip$/i);
    const archive=path.resolve('../dist',file);
    const php=process.env.PHP_BINARY || (process.platform==='win32'?'C:/xampp/php/php.exe':'php');
    const read=(code,...args)=>execFileSync(php,['-r',code,archive,...args],{maxBuffer:3000000});
    const html=read('$_SERVER["REQUEST_METHOD"]="GET";$_SERVER["HTTP_HOST"]="localhost";require "phar://".realpath($argv[1])."/install/index.php";');
    const origin='http://localhost';
    const blocked=[];
    const failures=[];
    page.on('pageerror',e=>failures.push(e.message));
    await page.route('**/*',async route=>{
        const url=new URL(route.request().url());
        if(url.origin===origin && route.request().method()==='GET') {
            if(url.pathname==='/install/index.php') return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
            if(/^\/student_management\/assets\/vendors\/[\w./-]+\.(css|woff2?)$/.test(url.pathname)) {
                const bytes=read('$z=new ZipArchive();if($z->open($argv[1],ZipArchive::RDONLY)!==true) exit(1);echo $z->getFromName($argv[2]);',url.pathname.slice(1));
                expect(bytes.length).toBeGreaterThan(0);
                return route.fulfill({body:bytes,contentType:url.pathname.endsWith('.css')?'text/css':'font/woff2'});
            }
        }
        if (route.request().method()!=='GET'||url.origin!==origin) blocked.push(url.pathname);
        return route.abort();
    });
    await page.setViewportSize({width,height:820});
    await page.goto(origin+'/install/index.php');
    const next=page.locator('#btnNextStep');
    const fits=async()=>expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
    await expect(page.locator('#db_name')).toBeVisible();
    await fits();
    await page.fill('#db_name','DEV_TEST_exam_preview');
    await page.fill('#db_user','DEV_TEST_user');
    await next.click();
    await page.fill('#inst_name','DEV_TEST Examination College');
    await page.fill('#app_url',origin+'/');
    await page.fill('#admin_email','DEV_TEST_exam@example.invalid');
    await page.fill('#admin_pass',crypto.randomBytes(18).toString('hex'));
    await fits();
    await next.click();
    await expect(page.locator('#license_key')).toBeVisible();
    await expect(page.locator('#license_email')).toBeVisible();
    await fits();
    expect(blocked).toEqual([]);
    expect(failures).toEqual([]);
});
