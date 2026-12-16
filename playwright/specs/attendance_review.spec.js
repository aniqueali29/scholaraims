const {test, expect} = require('@playwright/test');
const {execFileSync} = require('node:child_process');
const php = process.env.PHP_BINARY || (process.platform === 'win32' ? 'C:/xampp/php/php.exe' : 'php');

test.beforeEach(async ({page}) => {
    const html = execFileSync(php, ['-r', [
        "$_SESSION=['csrf_token'=>'DEV_TEST_']; $active_tab='manual-mode';",
        "$attendanceService=new class {function hasRestrictedTechnologyScope(){return false;}};",
        "$all_technologies=[]; $classes=['First']; $sections=['A']; $class_filter='First'; $section_filter='A';",
        "$subjects=[['id'=>5,'subject_name'=>'DEV_TEST_Math']]; $subject_filter=5; $shift='Morning';",
        "$selected_date='2026-01-01'; $lecture='09:00'; $students=[];",
        "foreach([1=>'present',2=>'absent',3=>null] as $id=>$status) $students[]=['id'=>$id,'roll_no'=>'26-SWT-'.[1=>'10',2=>'2',3=>'01'][$id],'name'=>'DEV_TEST_'.$id,'class_name'=>'First','section'=>'A','attendance_status'=>$status,'late_requested_at'=>$id===2?'2026-01-01 09:14:00':null];",
        "require '../includes/AttendanceService.php'; $students=AttendanceService::orderRegister($students);",
        "require '../student_management/views/attendance/subject/manual_mode.php';",
        "require '../student_management/views/attendance/subject/individual_mode.php';"
    ].join(' ')], {encoding:'utf8'});
    await page.route('http://localhost/**', route => route.fulfill({contentType:'text/html',body:
        '<input type="date" id="attendanceDateInput" value="2026-01-01" max="2026-01-02"><div id="totalCount"></div><div id="remainingCount"></div>' + html}));
    await page.goto('http://localhost/');
    await page.addScriptTag({path:'../student_management/assets/vendors/jquery/jquery.min.js'});
    await page.evaluate(() => {
        window.calls = [];
        window.showToast = message => window.message = message;
        window.loadModule = url => window.loaded = url;
        window.fetch = async (_, options) => {
            window.calls.push(Object.fromEntries(options.body));
            return Response.json({success:window.calls.length > 1, message:'DEV_TEST_response'});
        };
    });
    await page.addScriptTag({path:'../student_management/assets/js/attendance.js'});
});

test('Manual save retries only edited students in the selected lecture', async ({page}) => {
    await page.locator('#l_2').check();
    await expect(page.locator('#totalCount')).toHaveText('3');
    await expect(page.locator('#remainingCount')).toHaveText('1');
    await page.evaluate(() => saveManualAttendance());
    expect(await page.evaluate(() => window.loaded)).toBeUndefined();
    await page.evaluate(() => saveManualAttendance());
    const [first, second] = await page.evaluate(() => window.calls);
    expect(first).toEqual(second);
    expect(first).toMatchObject({'attendance[2]':'late',lecture_start:'09:00',schedule_shift:'Morning',subject_id:'5',class_name:'First',csrf_token:'DEV_TEST_'});
    expect(first).not.toHaveProperty('attendance[1]');
    expect(await page.evaluate(() => window.loaded)).toContain('lecture_start=09%3A00');
});

test('Bulk present skips a pending QR review and dates preserve unsaved work', async ({page}) => {
    await page.evaluate(() => { window.smartConfirm = () => {}; markAll('present'); });
    await expect(page.locator('#a_2')).toBeChecked();
    await expect(page.locator('#p_3')).toBeChecked();
    await page.locator('#attendanceDateInput').fill('2026-01-02');
    await expect(page.locator('#attendanceDateInput')).toHaveValue('2026-01-01');
    await expect(page.locator('#p_3')).toBeChecked();
});

test('Individual marks and summary use the same shift and lecture', async ({page}) => {
    await page.evaluate(() => {
        document.querySelector('#manual-mode').classList.remove('active');
        document.querySelector('#individual-mode').classList.add('active');
        document.querySelector('#indvSubject').add(new Option('DEV_TEST_Math', '5', true, true));
        document.querySelector('#indvClass').value = 'First';
        document.querySelector('#indvShift').value = 'Morning';
        document.querySelector('#indvLecture').value = '11:00';
        updateDailyStats();
        selectStudent({id:3, name:'DEV_TEST_3'});
    });
    const calls = await page.evaluate(() => window.calls);
    expect(calls[0].action).toBe('get_daily_stats');
    expect(calls[1].action).toBe('mark_individual');
    for (const call of calls) {
        expect(call).toMatchObject({class_name:'First', schedule_shift:'Morning', lecture_start:'11:00', subject_id:'5'});
    }
});

test('Manual roster sorts numeric rolls and filters without losing marks', async ({page}) => {
    const rows = page.locator('.student-row:visible');
    const search = page.locator('#manualRosterSearch');
    await expect(rows).toHaveText([/26-SWT-01/, /26-SWT-2/, /26-SWT-10/]);
    await page.locator('#p_3').check();
    await search.fill('swt10');
    await expect(rows).toHaveCount(1);
    await expect(page.locator('[data-status="absent"]')).toContainText('Mark 1 Absent');
    await page.locator('[data-status="absent"]').click();
    await search.fill('dev_test_2');
    await expect(rows).toHaveText([/26-SWT-2/]);
    await expect(page.locator('[data-status="present"]')).toBeDisabled();
    await search.fill('missing');
    await expect(page.locator('#manualRosterCount')).toHaveText('No matching students');
    await expect(page.locator('[data-register-heading]')).toBeHidden();
    await search.clear();
    await expect(rows).toHaveCount(3);
    await expect(page.locator('#p_3')).toBeChecked();
    await expect(page.locator('#a_1')).toBeChecked();
});

test('Roster search has one inline clear control separate from the count', async ({page}) => {
    await page.addStyleTag({path:'../student_management/assets/vendors/bootstrap/css/bootstrap.min.css'});
    await page.addScriptTag({path:'../student_management/assets/js/search-box-enhancer.js'});
    const search = page.locator('#manualRosterSearch');
    const clear = search.locator('..').getByRole('button', {name:'Clear search'});
    await expect(search).toHaveAttribute('type', 'text');
    for (const width of [375, 1280]) {
        await page.setViewportSize({width, height:800});
        await search.fill('missing');
        await expect(clear).toHaveCount(1);
        const input = await search.boundingBox();
        const button = await clear.boundingBox();
        const count = await page.locator('#manualRosterCount').boundingBox();
        expect(button.x + button.width).toBeLessThanOrEqual(input.x + input.width);
        expect(button.y).toBeGreaterThanOrEqual(input.y);
        expect(button.y + button.height).toBeLessThanOrEqual(input.y + input.height);
        expect(count.y).toBeGreaterThanOrEqual(input.y + input.height);
        await clear.click();
        await expect(search).toHaveValue('');
        await expect(clear).toBeHidden();
        await expect(page.locator('.student-row:visible')).toHaveCount(3);
    }
});
