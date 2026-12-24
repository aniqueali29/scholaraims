const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {execFileSync}=require('node:child_process');
const call=(mode,input={})=>execFileSync('C:/xampp/php/php.exe',['helpers/scheduled_report_fixture.php',mode],{input:JSON.stringify(input)});
const root='../student_management/';
const dialog=fs.readFileSync(root+'views/layout/app_shell_layout.php','utf8').match(/<dialog[^]*?<\/dialog>/)[0];
const css=['vendors/bootstrap/css/bootstrap.min','vendors/tabler-icons/tabler-icons.min','css/app_shell','css/app_page_loaders','css/staff_workspace'];
const shell='<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'+css.map(x=>'<link rel="stylesheet" href="assets/'+x+'.css">').join('')+
    '<base href="/student_management/"></head><body style="padding:16px"><nav hidden class="sidebar-nav"><a data-module="scheduled_reports.php">Scheduled Reports</a></nav>'+
    '<div class="sw-tools" data-workspace="DEV_TEST"><button data-tool="tasks">Background tasks<span hidden></span></button><button data-tool="alerts" hidden>Notifications<span hidden></span></button></div>'+dialog+
    '<script src="assets/vendors/jquery/jquery.min.js"></script><script>window.currentCsrfToken="DEV_TEST";</script>'+
    '<script src="assets/js/app_urls.js"></script><script src="assets/js/app_page_loaders.js"></script><script src="assets/js/app_router.js"></script>'+
    '<script defer src="assets/js/staff_workspace.js"></script><main id="module-content">';
(async()=>{
    const browser=await chromium.launch({channel:'chrome'});
    const server=require('node:http').createServer((req,res)=>{
        const url=new URL(req.url,'http://localhost');
        if(req.method!=='GET'||url.pathname!=='/scheduled-reports')return res.writeHead(404).end();
        res.writeHead(200,{'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store'});
        res.end(shell+'</main></body></html>');
    });
    try {
        call('cleanup');
        await new Promise((resolve,reject)=>server.once('error',reject).listen(0,'127.0.0.1',resolve));
        const origin='http://127.0.0.1:'+server.address().port;
        const page=await browser.newPage();
        page.setDefaultTimeout(4500);
        const errors=[];
        page.on('pageerror',e=>errors.push(e.message));
        await page.route('**/*',async route=>{
            const req=route.request(),url=new URL(req.url());
            if(url.origin!==origin)return route.abort();
            const path=url.pathname.replace(/^\/student_management\//,'/');
            if(path.startsWith('/assets/'))return fs.existsSync(root+path)?route.fulfill({path:root+path}):route.abort();
            if(path==='/staff_activity_ajax.php')return route.fulfill({contentType:'application/json',body:call('tasks')});
            if(path==='/dashboard_home.php')return route.fulfill({contentType:'text/html',body:'<h1>Fixture dashboard</h1>'});
            if(path==='/scheduled_reports.php' && req.method()==='GET')return route.fulfill({contentType:'text/html',body:call('page',Object.fromEntries(url.searchParams))});
            if(req.method()==='POST'){
                assert.equal(req.headers()['x-csrf-token'],'DEV_TEST');
                const payload=Object.fromEntries([...req.postData().matchAll(/name="([^"]+)"\r\n\r\n([^\r]*)/g)].map(m=>[m[1],m[2]]));
                return route.fulfill({contentType:'application/json',body:call('action',payload)});
            }
            return route.continue();
        });
        await page.goto(origin+'/scheduled-reports');
        const click=label=>page.getByRole('button',{name:label,exact:true}).click();
        await click('New schedule');
        await page.selectOption('[name=frequency]','weekly');
        await page.selectOption('[name=day_number]','4');
        await page.selectOption('[name=report_type]','collections');
        await page.check('[name=notify_email]');
        await click('Create schedule');
        await click('Pause');
        await click('Resume');
        await page.getByText('Pause',{exact:true}).waitFor();
        await click('Edit');
        assert.equal(await page.locator('[name=day_number]').inputValue(),'4');
        await page.fill('[name=local_time]','10:30');
        await click('Save changes');
        await page.getByText(/Thursday.*10:30/).waitFor();
        await click('Run now');
        await page.getByText('Generated',{exact:true}).waitFor();
        assert.equal(page.url(),origin+'/scheduled-reports?tab=history');
        await page.reload();
        await page.locator('[data-tab=history][aria-pressed=true]').waitFor();
        const id=new URL(await page.getByText('View / PDF').getAttribute('href'),page.url()).searchParams.get('id');
        assert.match(call('preview',{id}).toString(),/250\.00/);
        const xlsx=call('xlsx',{id});
        assert.equal(xlsx.slice(0,2).toString(),'PK');
        execFileSync('python',['-c','import io,zipfile,sys; z=zipfile.ZipFile(io.BytesIO(sys.stdin.buffer.read())); assert not z.testzip() and b"250" in z.read("xl/worksheets/sheet1.xml")'],{input:xlsx});
        await click('Background tasks');
        await page.getByRole('button',{name:/^exports$/i}).click();
        await page.locator('.sw-task-info').filter({hasText:'DEV_TEST_2026'}).waitFor();
        await page.locator('.sw-task-info').filter({hasText:'Fee collections'}).click();
        await page.locator('article[aria-current=true]').waitFor();
        assert.equal(page.url(),origin+'/scheduled-reports?run_id='+id);
        await page.locator('[data-tab=schedules]').click();
        assert.equal(page.url(),origin+'/scheduled-reports');
        await page.evaluate(()=>window.loadModule('dashboard_home.php'));
        await page.getByText('Fixture dashboard').waitFor();
        await page.goBack();
        await page.getByText('Run now',{exact:true}).waitFor();
        for(const theme of ['light','dark']){
            await page.evaluate(t=>{document.documentElement.dataset.workspaceTheme=t;document.documentElement.dataset.bsTheme=t},theme);
            for(const width of [1366,375,320]){
                await page.setViewportSize({width,height:820});
                await page.locator('[data-tab=history]').click();
                assert(await page.locator('#sr-page').evaluate(el=>el.scrollWidth<=el.clientWidth+1));
                await page.locator('[data-tab=schedules]').click();
                await click('New schedule');
                await page.selectOption('[name=frequency]','monthly');
                if(theme==='dark') assert(await page.locator('#sr-page label').first().evaluate(el=>Number(getComputedStyle(el).color.match(/\d+/)[0])>170));
                assert.equal(await page.locator('[name=day_number] option').count(),28);
                assert(await page.locator('dialog[open]').evaluate(el=>el.scrollWidth<=el.clientWidth+1));
                if(process.env.SW_SCREENSHOTS)await page.screenshot({path:'screenshots/sr-'+theme+width+'.png'});
                await page.keyboard.press('Escape');
            }
        }
        await click('Delete Fee collections schedule');
        await click('Delete schedule');
        await page.getByText('No schedules yet').waitFor();
        await page.goto(origin+'/scheduled-reports?run_id=99999999');
        await page.getByText(/This report has expired/).waitFor();
        assert(await page.evaluate(()=>SAPageLoaders.show('scheduled_reports.php',document.getElementById('module-content'))));
        await page.getByLabel('Loading scheduled reports').waitFor();
        assert.deepEqual(errors,[]);
        console.log('Scheduled reports UI, SPA navigation, refresh, Task Center, Excel, print view, themes, narrow screens and skeleton passed');
    } finally {server.close();await browser.close();call('cleanup');}
})();
