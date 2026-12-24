const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {execFileSync} = require('node:child_process');

(async () => {
    const browser = await chromium.launch({channel:'chrome'});
    try {
        const page = await browser.newPage();
        page.setDefaultTimeout(3200);
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        const root = '../student_management/';
        const navbar = execFileSync(process.env.PHP_BINARY || 'C:/xampp/php/php.exe', ['-r',
            `function checkPermission($p){return true;} $workspaceKey='DEV_TEST_1'; $profilePicView='data:,'; $_SESSION=['role'=>'staff'];include '../student_management/views/layout/navbar.php';`]).toString();
        const dialog = fs.readFileSync(root+'views/layout/app_shell_layout.php','utf8').match(/<dialog[^]*?<\/dialog>/)[0];
        const css = ['css/staff_workspace.css','vendors/bootstrap/css/bootstrap.min.css','vendors/tabler-icons/tabler-icons.min.css','css/app_shell.css','css/executive.css'];
        const html = '<!doctype html><head><meta charset="utf-8">'+css.map(f=>'<link rel="stylesheet" href="assets/'+f+'">').join('')+'</head><body>'+
            '<nav hidden class="sidebar-nav"><a data-module="students.php?context=academic">Students</a><a data-module="dashboard_home.php">Dashboard</a>'+
            '<a data-module="examination_dashboard.php">Dashboard</a><a data-module="academic_policies.php?workspace=overview">Dashboard</a></nav>'+
            '<div class="body-wrapper">'+navbar+'<main id="module-content"><div class="db-wrap" data-dashboard-view="super_admin"><section class="exec-home"><div class="metrics">'+
            ['Students','Staff','Fees'].map(label=>'<div class="panel">'+label+'<strong>10</strong></div>').join('')+
            '</div><div class="grid"><article class="panel"><h2>Student enrollment</h2></article><article class="panel"><h2>Requires attention</h2></article></div></section></div></main></div>'+dialog+
            '<script>window.getAjaxTargetUrl=p=>p;window.loadModule=m=>window.last=m;window.currentModule="dashboard_home.php";</script><script src="assets/js/staff_workspace.js"></script></body>';
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/') return route.fulfill({contentType:'text/html',body:html});
            if (url.pathname === '/staff_activity_ajax.php') return route.fulfill({json:{
                success:true, preferences:{},
                alerts:[{key:'1',title:'Test notice',detail:'Notice board',module:'announcements.php'}],
                tasks:[{title:'Exam analysis',status:'running',detail:'12 processed',module:'academic_policies.php?workspace=impact'},
                    {title:'Import · Student registration and academic records',direction:'import',summary:'CSV · 76 records',status:'completed',detail:'2026-12-24 09:17:00 UTC'},
                    {title:'Export · Admission Intake Register',direction:'export',summary:'PDF · 436 records · All dates',status:'requested',detail:'2026-12-24 08:57:50 UTC'}]
            }});
            if (url.pathname.startsWith('/assets/') && fs.existsSync(root+url.pathname)) return route.fulfill({path:root+url.pathname});
            return route.abort();
        });
        await page.goto('http://localhost/');
        const open = tab => page.click('[data-tool="'+tab+'"]');
        const click = label => page.locator('dialog button').filter({hasText:label}).first().click();
        const close = () => page.keyboard.press('Escape');
        await open('alerts');
        await click('Mark all as read');
        assert.equal(await page.isVisible('[data-tool=alerts] span'),false);
        await close();
        await page.evaluate(() => {
            for (const module of ['academic_policies.php?workspace=overview','examination_dashboard.php','dashboard_home.php']) {
                dispatchEvent(new CustomEvent('scholaraims:module-loaded',{detail:{module}}));
            }
        });
        for (const theme of ['light','dark']) {
            await open('preferences');
            await click(theme);
            await close();
            for (const width of [1440,320]) {
                await page.setViewportSize({width,height:800});
                for (const tab of ['pages','tasks']) {
                    await open(tab);
                    const panel = page.locator('#staff-workspace');
                    if (tab === 'pages') {
                        assert.deepEqual(await panel.locator('.sw-recent').allTextContents(),
                            ['Dashboard','Examinations dashboard','Academic policies dashboard']);
                    } else {
                        await panel.getByText('12 processed').waitFor();
                        assert.equal(await panel.locator('.sw-task').count(),3);
                        assert.equal(await panel.locator('time').last().getAttribute('datetime'),'2026-12-24T08:57:50.000Z');
                    }
                    assert(await panel.locator('.sw-content').evaluate(el=>el.scrollWidth<=el.clientWidth));
                    assert.equal(await page.locator('html').getAttribute('data-workspace-theme'),theme);
                    if (process.env.SW_SCREENSHOTS) await panel.screenshot({path:'screenshots/sw-'+tab+'-'+theme+'-'+width+'.png'});
                    await close();
                }
            }
        }
        await page.setViewportSize({width:1280,height:700});
        await open('tasks');
        await page.getByText('12 processed').waitFor();
        await click('exports');
        await page.getByText('PDF · 436 records · All dates').waitFor();
        assert.match(await page.locator('dialog .sw-row').innerText(),/Admission Intake Register/);
        assert.equal(await page.getByText('12 processed').count(),0);
        await close();
        await open('preferences');
        assert.equal(await page.getByLabel('Move Students down').textContent(), '\u2193');
        await click('dark');
        await click('Widen');
        await page.getByLabel('Move Students down').click();
        await click('Hide');
        await close();
        await page.reload();
        assert.equal(await page.locator('html').getAttribute('data-workspace-theme'),'dark');
        assert.equal(await page.locator('.sw-wide').evaluate(el=>el.style.order),'1');
        assert.equal(await page.locator('.sw-hidden').count(),1);
        await open('preferences');
        for (const name of ['Favorites','Recent pages','Background tasks','Notifications']) await page.getByLabel('Add '+name,{exact:true}).click();
        await page.getByLabel('Hide Student enrollment').click();
        await page.getByLabel('Widen Requires attention').click();
        await page.getByLabel('Move Notifications up').click();
        await close();
        await page.reload();
        await page.locator('.sw-widget').first().waitFor();
        assert.equal(await page.locator('.sw-widget').count(),4);
        assert.equal(await page.locator('.sw-widget').last().evaluate(el=>el.style.order),'2');
        assert.equal(await page.locator('.grid .sw-wide').count(),1);
        assert.equal(await page.locator('.grid .sw-hidden').count(),1);
        await page.locator('.sw-widget').getByText('Background tasks',{exact:true}).click();
        await page.locator('dialog[data-section=tasks]').waitFor();
        await close();
        await open('preferences');
        await click('Reset dashboard');
        await close();
        assert.equal(await page.locator('.sw-widget,.sw-hidden,.sw-wide').count(),0);
        await page.evaluate(()=>{
            window.currentModule='students.php?status=active&section=A&search_roll=PRIVATE&csrf_token=PRIVATE';
            dispatchEvent(new CustomEvent('scholaraims:module-loaded',{detail:{module:currentModule}}));
        });
        await open('pages');
        await click('Pin Students');
        await page.fill('dialog input','Active students');
        await click('Save view');
        assert(!await page.evaluate(()=>JSON.stringify(localStorage).includes('PRIVATE')));
        await click('Active students');
        assert.equal(await page.evaluate(()=>window.last),'students.php?context=academic&status=active&section=A');
        for (const width of [1280,768,390,320]) {
            await page.setViewportSize({width,height:700});
            await page.waitForFunction(() => {
                const header = document.querySelector('.app-header .navbar > div');
                return header.scrollWidth <= header.clientWidth + 1;
            });
            const bounds = await page.locator('.app-header .navbar > div').evaluate(el=>[el.scrollWidth,el.clientWidth]);
            console.log(width,bounds);
            await open('preferences');
            assert(await page.locator('dialog').evaluate(el=>el.scrollWidth<=el.clientWidth));
            await close();
            assert(bounds[0]<=bounds[1]+1);
        }
        assert.deepEqual(errors,[]);
        console.log('Staff workspace checks passed');
    } finally { await browser.close(); }
})();
