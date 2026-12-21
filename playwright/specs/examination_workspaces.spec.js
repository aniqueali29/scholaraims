const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

function render(workspace) {
    const source = [
        'require "../includes/app_context.php"; require "../includes/ExaminationNavigation.php";',
        'require "../student_management/views/layout/page_header.php"; session_start();',
        '$_SESSION=["role"=>"admin","permissions"=>["all"]];',
        '$institution=["id"=>12,"active_session_id"=>7,"active_session"=>"DEV_TEST_Session"];',
        'require "../student_management/views/layout/sidebar.php";',
        '$workspace=$argv[1];$workflows=ExaminationNavigation::pages();$workflow=$workflows[$workspace];',
        '$canImpact=true;$canProgress=false;$actor=1;$csrf="DEV_TEST";$templates=[];$canEdit=$canReview=$canScore=$canMark=$canVerify=$canTeach=$canGazette=$canPublish=$canRegisterPaper=true;',
        'require "../includes/toast_notifications.php";',
        'require "../student_management/views/academic_policies/layout.php";session_abort();'
    ].join(' ');
    return execFileSync(process.env.PHP_BINARY || 'php', ['-r', source, workspace], {encoding:'utf8'});
}

const paper = {id:1, session_id:7, cycle_id:10, code:'FINAL', term:'Term 1', exam_type:'final',
    state:'frozen', timezone:'Asia/Karachi', program:'Engineering', subject_name:'English', sitting:'MAIN',
    registration_from:'2026-01-01',registration_until:'2026-01-16',evidence_cutoff:'2026-01-18'};
for (const width of [375, 1280]) {
    test('Examination workflow navigation and session scope '+width, async ({page})=>{
        await page.setViewportSize({width,height:800});
        const errors=[];
        page.on('pageerror', e=>errors.push(e.message));
        let booking=null;
        await page.route('**/*',async route=>{
            const request=route.request();
            if (request.method()==='POST') {
                const payload=request.postDataJSON();
                const ok=data=>route.fulfill({json:{success:true,data}});
                if (payload.action==='dashboard') return ok([{code:'DEV_TEST_DRAFT',state:'draft',version_no:1}]);
                if (payload.action==='gazette') {
                    const release={id:9,current_release:true,revision:2,decided_at:'2030-01-20'};
                    const metrics={scored:2,passed:1,grace:1,rate:50,mean:60,median:60,low:40,high:80,absent:0,held:0};
                    return ok({history:[release],release,papers:{1:'English'},pages:1,total:2,rows:[
                        {Cycle:'FINAL',Student:'DEV_TEST A',Roll:'R-1',Status:'grace',Percentage:'80'},
                        {Cycle:'FINAL',Student:'DEV_TEST B',Roll:'R-2',Status:'fail',Percentage:'40'}
                    ],performance:{groups:[metrics,{...metrics,type:'Program',label:'Engineering'},{...metrics,type:'Paper',label:'English'}],
                        grades:{A:1,F:1},minima:{theory:1}}});
                }
                if (payload.action==='schedule_options') return ok({
                    staff:[3,4,5].map(id=>({id,name:'DEV_TEST Staff '+id})),count:20,slot:booking?{id:3}:null,
                    rooms:booking?booking.rooms.map(r=>({...r,names:r.staff.map(id=>'Staff '+id)})):[],
                    roster:Array.from({length:20},(_,i)=>{
                        const [,position,seat]=booking?.seats.find(([id])=>id===i+1)||[];
                        return {id:i+1,name:'DEV_TEST '+i,roll:'R-'+(i+1),position,seat};
                    })});
                if (payload.action==='save_schedule') {
                    booking=payload.slot;
                    return ok({slot_id:3});
                }
                expect(payload.action).toBe('papers');
                const current=booking?{...paper,slot_id:3,exam_day:booking.date,exam_start:booking.start,exam_end:booking.end,
                    invigilator:'DEV_TEST Staff',room:booking.rooms[0].room,capacity:20,room_count:booking.rooms.length,duty_count:3}:paper;
                return route.fulfill({json:{success:true,data:[{...current,published:1},
                    {...paper,id:2,state:'pending',subject_name:'Chemistry'},
                    {...paper,id:3,session_id:8,subject_name:'Other session'}]}});
            }
            if (request.resourceType()==='document') return route.fulfill({contentType:'text/html',
                body:render(new URL(request.url()).searchParams.get('workspace')).replace(/<script[^>]*><\/script>/g,'')});
            return route.abort();
        });
        for (const workspace of ['overview','calendar','marks','results','analytics','eligibility']) {
            await page.goto('http://localhost/academic-policies?workspace='+workspace);
            await page.addStyleTag({path:'../student_management/assets/css/page_header.css'});
            await page.addStyleTag({path:'../student_management/assets/css/academic_policies.css'});
            for (const file of ['vendors/jquery/jquery.min.js','js/app_navigation.js','js/academic_policies.js']) {
                await page.addScriptTag({path:'../student_management/assets/'+file});
            }
            const route='academic_policies.php?workspace='+workspace;
            await page.evaluate(url=>window.setActiveSidebarItem(url),route);
            await expect(page.locator('#submenu-identity a.active')).toHaveAttribute('data-module',route);
            const body=page.locator('.ap-body');
            await expect(body).toContainText('DEV_TEST_Session',{timeout:2500});
            await expect(body).not.toContainText('Other session');
            await expect(body.locator('.ap-steps-workspace, .ap-route-guide')).toHaveCount(0);
            const number=page.locator('#submenu-policy-steps a.active .policy-step-number');
            await expect(number).toHaveCount(workspace==='overview'?0:1);
            await expect(page.locator('#submenu-policy-steps a').nth(1)).toHaveAttribute('data-module','academic_policies.php');
            if (workspace==='overview') {
                await expect(body.locator('.ap-stats')).toContainText('Drafts');
                await expect(body).toContainText('DEV_TEST_DRAFT');
                await expect(body.locator('.ap-row').filter({hasText:'Papers registered'}).locator('strong')).toHaveText('2');
                await expect(body.locator('#ap-list')).toHaveCount(0);
                await expect(body.getByText('Open policies')).toHaveAttribute('data-module','academic_policies.php?policy_status=all');
            } else if (workspace==='calendar') {
                await expect(body).toContainText('Chemistry');
                await expect(body).toContainText('Awaiting roster review');
                await expect(body).toContainText('Roster frozen');
                await expect(body.getByRole('button',{name:'Schedule exam'})).toHaveCount(1);
                await expect(body).toContainText('Evidence cutoff 2026-01-18');
                await body.getByRole('button',{name:'Schedule exam'}).click();
                const form=body.locator('#ap-schedule');
                const back=page.locator('#academic-policies .sa-page-header .ap-return');
                await expect(back).toHaveAccessibleName('Back to calendar');
                const heading=await page.locator('#academic-policies .sa-page-title').boundingBox();
                const button=await back.boundingBox();
                expect(button.x).toBeGreaterThanOrEqual(heading.x+heading.width-1);
                expect(Math.abs(button.y-heading.y)).toBeLessThan(6);
                await expect(form).toContainText('Asia/Karachi');
                await form.locator('.ap-jump [data-id="1"]').click();
                await expect(form.locator('[name=room]')).toBeFocused();
                await expect(form.locator('.ap-jump')).toContainText('Rooms & staff');
                expect(booking).toBeNull();
                for(const [name,value] of Object.entries({date:'2030-01-19',start:'09:00',end:'11:00',room:'DEV_TEST Hall',capacity:'19'})){
                    await form.locator('[name='+name+']').fill(value);
                }
                await form.locator('select').selectOption('3');
                await form.getByText('Save schedule').click();
                await expect(page.locator('[data-toast-message]').last()).toContainText('Room capacity');
                await expect(page.locator('.ap-room [name=capacity]').first()).toHaveAttribute('aria-invalid','true');
                expect(booking).toBeNull();
                await form.getByText('Add invigilator').click();
                await form.locator('.ap-duty select').last().selectOption('4');
                await form.getByText('Add room').click();
                const second=form.locator('.ap-room').last();
                await second.locator('[name=room]').fill('DEV_TEST Annex');
                await second.locator('[name=capacity]').fill('1');
                await second.locator('select').selectOption('5');
                await form.getByText('Save schedule').click();
                expect(booking).toBeNull();
                await expect(form.locator('.ap-seat')).toHaveCount(20);
                await expect(form.locator('.ap-seat').last().locator('select')).toHaveValue('2');
                await form.locator('#ap-seat-search').fill('R-20');
                await expect(form.locator('.ap-seat:visible')).toHaveCount(1);
                await expect(form.locator('#ap-occupancy')).toContainText('DEV_TEST Annex · 1 / 1');
                await form.locator('#ap-seat-search').clear();
                await form.locator('.ap-seat input').first().fill('2');
                await form.getByText('Save schedule').click();
                await expect(page.locator('[data-toast-message]').last()).toContainText('assigned twice');
                await form.locator('.ap-seat input').nth(1).fill('1');
                expect(await form.evaluate(el=>el.scrollWidth<=el.clientWidth+1)).toBe(true);
                await form.getByText('Save schedule').click();
                await expect(body).toContainText('2 rooms (20 seats)');
                expect(booking.rooms[0].staff).toEqual([3,4]);
                expect(booking.seats[0]).toEqual([1,1,2]);
                await expect(body).toContainText('Edit schedule');
                await body.getByText('Seating plan').click();
                await expect(body.locator('#ap-room-lists article')).toHaveCount(2);
                await expect(body.locator('#ap-room-lists article').last()).toContainText('R-20');
                await page.emulateMedia({media:'print'});
                await page.evaluate(()=>window.print=()=>{
                    const sheets=document.querySelectorAll('#ap-seat-print article');
                    window.printCheck=[sheets.length,getComputedStyle(sheets[1]).breakBefore];
                });
                await body.getByText('Print seating plan').click();
                expect(await page.evaluate(()=>window.printCheck)).toEqual([2,'page']);
                await page.emulateMedia({media:'screen'});
            } else if (workspace==='analytics') {
                await expect(body).toContainText('2 papers · 1 frozen');
                await body.getByText('View performance').click();
                await expect(body).toContainText('50.00%');
                await body.getByText('Program comparison').click();
                await expect(body.locator('.ap-performance')).toContainText('Engineering');
                await body.getByText('Paper comparison').click();
                await expect(body.locator('.ap-performance')).toContainText('English');
                await expect(body.locator('.ap-performance progress')).toHaveCount(3);
            } else if (workspace==='results') {
                await expect(body.locator('[data-do=gazette]')).toHaveCount(1);
                await expect(body).toContainText('1 of 2 rosters frozen');
            } else {
                await expect(body).not.toContainText('Chemistry');
                await expect(body).toContainText(workspace==='marks'?'Review marks':'Eligibility summary');
            }
            expect(await body.evaluate(el=>el.scrollWidth<=el.clientWidth+1)).toBe(true);
        }
        expect(errors).toEqual([]);
    });
}

for (const width of [375,1280]) {
    test('Policy dashboard cards and impact selection '+width, async ({page})=>{
        await page.setViewportSize({width,height:850});
        const dashboards={overview:render('overview'),policies:render('policies'),impact:render('impact')};
        const records=['draft','submitted','approved'].map((state,id)=>({id:id+1,state,code:'DEV_TEST_'+state,version_no:1}));
        await page.route('**/*',async route=>{
            const req=route.request();
            if(req.method()==='POST'){
                const action=req.postDataJSON().action;
                const data=action==='dashboard'?records:action==='assignments'?
                    {sessions:[{id:7,name:'DEV_TEST_Session',start_date:'2020-01-01',end_date:'2020-12-31'}],subjects:[],programs:[],versions:[]}:[];
                return route.fulfill({json:{success:true,data}});
            }
            if(req.resourceType()!=='document') return route.abort();
            const workspace=new URL(req.url()).searchParams.get('workspace')||'policies';
            const markup=dashboards[workspace].replace(/<script[^>]*><\/script>/g,'');
            return route.fulfill({contentType:'text/html',body:'<meta name="viewport" content="width=device-width">'+markup.slice(markup.indexOf('<section class="sa-module-page ap"'))});
        });
        async function start(){
            for(const file of ['vendors/bootstrap/css/bootstrap.min.css','css/academic_policies.css'])
                await page.addStyleTag({path:'../student_management/assets/'+file});
            await page.addScriptTag({path:'../student_management/assets/js/academic_policies.js'});
        }
        for(const state of ['all','draft','submitted','approved']){
            await page.goto('http://localhost/academic_policies.php?workspace=overview');
            await start();
            await page.evaluate(()=>sessionStorage.setItem('sa.policy.v1:12:1:7:page',JSON.stringify({action:'impact'})));
            await expect(page.locator('#ap-tool-toggle')).toBeVisible();
            const card=page.locator('.ap-stats a[href$="policy_status='+state+'"]');
            expect(await card.getAttribute('href')).toBe(await card.getAttribute('data-module'));
            await card.click();
            await start();
            await expect(page.locator('#ap-tool-toggle')).toHaveCount(0);
            await expect(page.locator('#ap-state')).toHaveValue(state==='all'?'':state);
            await expect(page.locator('#ap-list .ap-row')).toHaveCount(state==='all'?3:1);
            if(state!=='all') await expect(page.locator('#ap-list')).toContainText('DEV_TEST_'+state);
            if(state==='draft'){
                await page.locator('#ap-state').selectOption('approved');
                await expect(page).not.toHaveURL(/policy_status/);
                await page.reload();
                await start();
                await expect(page.locator('#ap-state')).toHaveValue('approved');
                await expect(page.locator('#ap-list')).toContainText('DEV_TEST_approved');
            }
        }
        await page.goto('http://localhost/academic_policies.php?workspace=overview');
        await start();
        await page.click('#ap-tool-toggle');
        await page.click('#ap-tool-list [data-do=reviewQueue]');
        await page.waitForURL(/policy_action=reviewQueue/);
        await start();
        await expect(page.locator('#ap-state')).toHaveValue('submitted');
        await expect(page.locator('#ap-tool-toggle')).toHaveCount(0);
        await expect(page).not.toHaveURL(/policy_action/);
        await page.goto('http://localhost/academic_policies.php?workspace=impact');
        await start();
        await expect(page.locator('.ap-steps')).toHaveCount(0);
        await expect(page.locator('#ap-session')).toHaveValue('7');
        await expect(page.locator('#ap-start')).toHaveValue('2020-01-01');
        await expect(page).not.toHaveURL(/policy_status/);
        await page.getByText('Scenario →',{exact:true}).click();
        const field=await page.locator('#ap-version').boundingBox();
        const button=await page.locator('[data-do=compare]').boundingBox();
        if(width>1000) expect(Math.abs(field.y+field.height-button.y-button.height)).toBeLessThan(2);
        else expect(button.y).toBeGreaterThan(field.y+field.height);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
    });
}
