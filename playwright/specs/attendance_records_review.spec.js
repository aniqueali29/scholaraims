const {test, expect} = require('@playwright/test');
const {execFileSync} = require('node:child_process');
const php = process.env.PHP_BINARY || (process.platform === 'win32' ? 'C:/xampp/php/php.exe' : 'php');

for (const daily of [false, true]) {
    test((daily ? 'Daily' : 'Subject') + ' register search, sort and historical detail', async ({page}) => {
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        const dir = daily ? 'global_records' : 'records';
        const files = ['summary_kpis', daily ? 'logs_table' : 'records_table', daily ? 'details_modal' : 'session_modal'];
        const html = execFileSync(php, ['-r', [
            "$_SESSION=[]; $institution=$classes=$sections=$subjects=$technologies=$all_students=$all_technologies=[];",
            "$attendanceService=new class {function hasRestrictedTechnologyScope(){return false;}};",
            ...files.map(file=>"require '../student_management/views/attendance/"+dir+"/"+file+".php';")
        ].join(' ')], {encoding:'utf8'});
        await page.route('http://localhost/**', route => route.fulfill({contentType:'text/html',body:html}));
        await page.goto('http://localhost/');
        await page.addScriptTag({path:'../student_management/assets/vendors/jquery/jquery.min.js'});
        await page.evaluate(() => {
            window.calls = [];
            window.bootstrap = {Offcanvas:{getInstance:()=>null},Modal:{getOrCreateInstance:()=>({show(){}})}};
            window.fetch = async (_, {body}) => {
                const request = Object.fromEntries(body);
                window.calls.push(request);
                const row = {date:'2026-01-01',class_name:'First',section:'A',technology_id:8,tech_name:'DEV_TEST_Program',
                    subject_id:1,subject_name:'Math',lecture_start:'09:00',eligible_count:2,late:1,rate:50,marked_count:1,unmarked_count:1};
                return Response.json({success:true,history:[row],stats:{total_sessions:1},pagination:{page:1,total:1},
                    students:[{...row,name:'DEV_TEST_Name',student_name:'DEV_TEST_Name',roll_no:'1',student_id:1,status:'late'}],
                    summary:{eligible_total:2,unknown_students:1,unmarked:1,late:1,attendance_rate:50}});
            };
        });
        await page.addScriptTag({path:'../student_management/assets/js/'+(daily?'global_':'')+'attendance_records.js'});
        await page.fill(daily?'#g-table-search':'#record-search','First');
        await expect.poll(()=>page.evaluate(()=>window.calls.at(-1)?.search)).toBe('First');
        await page.locator('th[data-column="3"]').click();
        await expect.poll(()=>page.evaluate(()=>window.calls.at(-1)?.sort)).toBe('rate');
        await page.locator(daily?'[data-global-records-action="view-details"]':'.js-view-details').first().click();
        const prefix = daily?'#global-detail-':'#detail-';
        await expect(page.locator(prefix+'late')).toHaveText('1');
        await expect(page.locator(prefix+'rate')).toHaveText('50%');
        await expect(page.locator('[data-roster-note]')).toContainText('1 unmarked');
        expect(await page.evaluate(()=>window.calls.at(-1).technology_id)).toBe('8');
        await page.evaluate(() => {
            window.open = () => ({document:{write(html){window.sheet=html;},close(){}}});
        });
        const print = page.locator(daily?'.js-print-global-modal-session':'.js-print-modal-session');
        await print.evaluate(button=>button.click());
        expect(await page.evaluate(()=>window.sheet)).toContain('50.0%');
        await page.locator('[data-report-scope]').selectOption('shown');
        await print.evaluate(button=>button.click());
        expect(await page.evaluate(()=>window.sheet)).toContain('100.0%');
        expect(errors).toEqual([]);
    });
}
