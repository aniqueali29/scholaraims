const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const assert = require('node:assert/strict');

(async () => {
    const assets = '../student_management/assets/';
    const render = code => execFileSync(process.env.PHP_BINARY || 'C:/xampp/php/php.exe',
        ['-r', "chdir('../student_management/views'); define('CSP_NONCE','test');"+code]).toString();
    const dashboard = render("include 'dashboard/quick_actions.php'; include 'dashboard/activity_pulse.php'; include 'dashboard/system_overview.php';"+
        "include 'dashboard/attendance_chart.php'; include 'dashboard/notice_board.php'; include 'dashboard/support_box.php';");
    const modal = render("include 'students/modals/student_export_modal.php';");
    const exams = render("function getAssetVersion(){return 'test';} $isAjax=$canViewStudents=$canUseExamResults=true;"+
        "$activeSessionId=1;$dashboardOptions=[];$registrationSummary=['total'=>10,'overdue'=>0,'not_issued'=>4,'awaiting_return'=>2,'received'=>2,'sent'=>2];"+
        "$examSummary=array_fill_keys(['subjects','records','passed','failed','absent','withheld'],0);$examinationTools=[];"+
        "foreach(['blue','amber','green','cyan','violet'] as $tone)$examinationTools[]=['tone'=>$tone,'module'=>'students.php','icon'=>'ti ti-users','label'=>'DEV_TEST_tool'];"+
        "include 'examination_dashboard/layout.php';").replace(/<link[^>]*>/g,'');
    const searches = ['security_alerts','active_sessions'].map(name=>
        fs.readFileSync('../student_management/views/security_center/'+name+'.php','utf8').split('</label>')[0]+'</label></div>').join('');
    const programs = render("$archived_programs=[];$departments=[['id'=>1,'palette'=>['blue'],'name'=>'DEV_TEST_group','technologies'=>[]]];"+
        "$total_techs=$leader_count=$total_students=0;$dept_attendance_avg=null;"+
        "$program_totals=array_fill_keys(['heads','near','full','coordinators','intake','available','unlimited','reserved'],0);"+
        "include 'departments/analytics_kpi.php';include 'departments/department_cards.php';");
    const source = fs.readFileSync(assets+'js/app_page_loaders.js','utf8');
    const routes = [...source.split('var loaders = {')[1].split('};')[0].matchAll(/^\s*(\w+):/gm)].map(m=>m[1]+'.php');
    routes.push('students.php?context=academic','students.php?context=admission');
    const browser = await chromium.launch({channel:'chrome'});
    try {
        const page = await browser.newPage({viewport:{width:1440,height:900}});
        const errors = [];
        page.on('pageerror',err=>errors.push(err.message));
        const styles = ['staff_workspace','app_shell','academic_workspace','workspace_fields','app_page_loaders','ui_typography','ui_components',
            'email_center','departments','dashboard_home','executive','students','security_center','examination_dashboard'].map(s=>'css/'+s+'.css').filter(f=>fs.existsSync(assets+f));
        styles.splice(1,0,'vendors/bootstrap/css/bootstrap.min.css');
        await page.route('**/*',route=>{
            const path = new URL(route.request().url()).pathname.slice(1);
            if (!path) return route.fulfill({contentType:'text/html',body:'<!doctype html><html data-workspace-theme="dark" data-bs-theme="dark"><head>'+
                styles.map(s=>'<link rel="stylesheet" href="/assets/'+s+'">').join('')+
                '<script src="/assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script><script src="/assets/js/app_page_loaders.js"></script><script defer nonce="test" src="/assets/js/staff_theme.js"></script></head>'+
                '<body><div id="main-wrapper"><nav class="sidebar-nav"><a class="sidebar-link active"><span class="hide-menu">Dashboard</span></a></nav>'+
                '<main id="module-content"><div class="db-wrap" data-dashboard-view="super_admin">'+dashboard+'</div>'+
                exams+'<div class="sa-module-page security-center">'+searches+'</div>'+
                '<div class="sa-module-page academic-workspace">'+programs+'</div><div id="probe"></div></main></div>'+modal+'</body></html>'});
            if(path.startsWith('assets/') && fs.existsSync('../student_management/'+path)) return route.fulfill({path:'../student_management/'+path});
            return route.abort();
        });
        await page.goto('http://localhost/');
        await page.waitForSelector('style[data-sw-palette]',{state:'attached'});
        const failures = await page.evaluate(routes=>{
            const bad=new Set();
            const rgb = color=>color.match(/[\d.]+/g).map(Number);
            const light = color=>(Array.isArray(color)?color:rgb(color)).slice(0,3).reduce((s,v,i)=>{
                const c=v/255;
                return s+[.2126,.7152,.0722][i]*(c<=.04045?c/12.92:((c+.055)/1.055)**2.4);
            },0);
            function scan(parent,label) {
                for(const el of parent.querySelectorAll('*')){
                    const style=getComputedStyle(el);
                    const bg=style.backgroundColor;
                    if((rgb(bg)[3]??1)>.8 && light(bg)>.68 && el.offsetWidth>40 && el.offsetHeight>10)
                        bad.add(label+' bright '+el.tagName+'.'+el.className);
                    if(label!=='page'||!el.offsetWidth||!Array.from(el.childNodes).some(n=>n.nodeType===3&&n.textContent.trim())) continue;
                    const surface=[0,0,0];
                    let remaining=1;
                    for(let item=el;item&&remaining>0;item=item.parentElement){
                        const channels=rgb(getComputedStyle(item).backgroundColor),alpha=channels[3]??1;
                        for(let i=0;i<3;i++)surface[i]+=remaining*alpha*channels[i];
                        remaining*=1-alpha;
                    }
                    const a=light(style.color), b=light(surface);
                    if((Math.max(a,b)+.05)/(Math.min(a,b)+.05)<4.5)bad.add(label+' contrast '+el.className+' '+style.color+' '+el.textContent.trim().slice(0,24));
                }
            }
            scan(document.querySelector('main'),'page');
            const icons=document.querySelectorAll('.exam-tool i,.exam-stage i,.exam-result-icon');
            if(icons.length!==15)bad.add('missing examination icons');
            for(const icon of icons){
                const style=getComputedStyle(icon);
                const bg=light(style.backgroundColor),fg=light(style.color);
                if(bg>.18 || (fg+.05)/(bg+.05)<4.5)bad.add('exam icon '+icon.parentElement.className);
            }
            if(rgb(getComputedStyle(document.querySelector('.hide-menu')).backgroundColor)[3]!==0)bad.add('sidebar');
            const probe=document.querySelector('#probe');
            for(const route of routes){
                if(!SAPageLoaders.show(route,probe))bad.add('missing '+route);
                scan(probe,route);
                SAPageLoaders.clear(probe);
            }
            return Array.from(bad);
        },routes);
        assert.deepEqual(failures,[]);
        await page.evaluate(()=>new Promise(resolve=>{
            const el=document.querySelector('#studentExportModal');
            el.addEventListener('shown.bs.modal',()=>resolve(),{once:true});
            bootstrap.Modal.getOrCreateInstance(el).show();
        }));
        await page.locator('summary').click();
        for(const theme of ['dark','light']){
            await page.evaluate(t=>{
                document.documentElement.dataset.workspaceTheme=t;
                document.documentElement.dataset.bsTheme=t;
            },theme);
            if(theme==='light')await page.waitForFunction(()=>!document.querySelector('style[data-sw-palette]'));
            for(const width of [1440,320]){
                await page.setViewportSize({width,height:720});
                await page.locator('input[value="csv"]').check();
                await page.locator('#studentExportModal .btn-light').evaluate(el =>
                    Promise.allSettled(el.getAnimations().filter(a=>a instanceof CSSTransition).map(a=>a.finished)));
                const ui=await page.evaluate(()=>{
                    const style=s=>getComputedStyle(document.querySelector('#studentExportModal '+s));
                    const bg=s=>style(s).backgroundColor;
                    return {
                        cancel:bg('.btn-light'),scroll:style('.modal-body').scrollbarColor,
                        checked:bg('.student-export-column-option:has(:checked)'),
                        unchecked:bg('.student-export-column-option:has(:not(:checked).form-check-input)'),
                        overflow:['.modal-body','.modal-footer','.modal-content'].filter(s=>{
                            const el=document.querySelector('#studentExportModal '+s);
                            return el.scrollWidth>el.clientWidth+1;
                        })
                    };
                });
                assert.deepEqual(ui.overflow,[]);
                assert.notEqual(ui.checked,ui.unchecked);
                if(theme==='dark'){
                    assert(Number(ui.cancel.match(/\d+/)[0])<100,ui.cancel);
                    assert(ui.scroll.includes('13, 21, 38'),ui.scroll);
                }else assert(Number(ui.cancel.match(/\d+/)[0])>220,ui.cancel);
            }
        }
        await page.locator('#studentExportModal .btn-light').click();
        await page.locator('#studentExportModal').waitFor({state:'hidden'});
        for(const theme of ['light','dark']){
            await page.evaluate(t=>{
                document.documentElement.dataset.workspaceTheme=t;
                document.documentElement.dataset.bsTheme=t;
            },theme);
            if(theme==='dark')await page.waitForSelector('style[data-sw-palette]',{state:'attached'});
            for(const width of [1440,320]){
                await page.setViewportSize({width,height:720});
                for(const selector of ['[data-alert-search]','[data-session-search]']){
                    const field=page.locator(selector);
                    await field.fill('DEV_TEST_search');
                    const ui=await field.evaluate(el=>{
                        const input=getComputedStyle(el),box=getComputedStyle(el.parentElement);
                        return [input.backgroundColor,input.borderWidth,input.borderRadius,parseFloat(box.borderRadius)>12,
                            box.boxShadow!=='none',el.parentElement.getBoundingClientRect().right<=innerWidth];
                    });
                    assert.deepEqual(ui,['rgba(0, 0, 0, 0)','0px','0px',true,true,true]);
                    await field.clear();
                }
            }
        }
        assert.deepEqual(errors,[]);
        console.log('Dashboard and Programs partials, sidebar and '+routes.length+' loader cases passed');
    } finally {await browser.close();}
})();
