const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const root = path.resolve(__dirname, '../../student_management');
const php = process.env.PHP_BINARY || (process.platform === 'win32' ? 'C:/xampp/php/php.exe' : 'php');

test.beforeEach(async ({ page }) => {
    const html = execFileSync(php, ['-r', `
        $_SESSION = ['csrf_token'=>'DEV_TEST_'];
        $classes = ['First','Second']; $selected_class = 'First';
        $sections = ['A','B']; $selected_section = 'A';
        $days = ['Monday','Tuesday']; $staff = $subjects = [];
        $active_session_id = $selected_technology = 1;
        $technologies = [['id'=>1,'tech_name'=>'AI'],['id'=>2,'tech_name'=>'Software']];
        $academic_sessions = [['id'=>1,'session_name'=>'Current']];
        include 'views/timetables/modals.php';
    `], { cwd: root, encoding: 'utf8' });
    await page.setContent('<div class="tt-card"></div>' + html);
    await page.evaluate(() => {
        window.TIMETABLE_CONFIG = { selectedTechnology: 1, selectedClass: 'First', selectedSection: 'A' };
        window.bootstrap = { Modal: class { show() {} hide() {} } };
        window.fetch = async (_, options) => {
            if (!options) return Response.json({status:'success', sections:['A','B']});
            window.sent = Object.fromEntries(options.body);
            return Response.json({status:'error',message:'End test'});
        };
    });
    await page.addScriptTag({ path: path.join(root, 'assets/js/timetables.js') });
});

test('confirmation submits the chosen destination without reloading sections', async ({page}) => {
    await page.evaluate(() => window.openCopyModal());
    await expect(page.locator('#replaceCheck')).not.toBeChecked();
    await page.selectOption('[name=to_class]', 'Second');
    await page.selectOption('[name=to_technology_id]', '2');
    await page.selectOption('#toSectionInp', 'B');
    await page.click('.js-submit-copy');
    expect(await page.evaluate(() => window.sent)).toMatchObject({
        from_class:'First', from_section:'A', from_technology_id:'1',
        to_class:'Second', to_section:'B', to_technology_id:'2'
    });
});

test('older conflict responses cannot clear a newer warning', async ({page}) => {
    const result = await page.evaluate(async () => {
        window.openSlotModal();
        const form = document.querySelector('#slotForm');
        Object.entries({day:'Monday',class_name:'First',section:'A',start_time:'09:00',end_time:'09:30'})
            .forEach(([key,value]) => form.elements.namedItem(key).value = value);
        const pending = [];
        window.fetch = () => new Promise(resolve => pending.push(resolve));
        const input = document.querySelector('.repeat-checkbox');
        input.click();
        input.click();
        pending[1](Response.json({status:'success',conflicts:['Busy']}));
        await new Promise(resolve => setTimeout(resolve, 0));
        pending[0](Response.json({status:'success',conflicts:[]}));
        await new Promise(resolve => setTimeout(resolve, 0));
        return document.querySelector('#conflictMsg').textContent;
    });
    expect(result).toBe('Busy');
});

test('the grid shows consecutive short lectures and hours outside the default range', async ({page}) => {
    const grid = execFileSync(php, ['-r', `
        $availability_day='Monday';
        $staff=[['id'=>1,'name'=>'DEV_TEST_Teacher']];
        foreach ([['07:30','08:00','Early'],['09:00','09:30','First'],['09:30','10:00','Second'],['20:00','21:00','Evening']] as [$start,$end,$name]) {
            $avail_entries[1][]=['start_time'=>$start.':00','end_time'=>$end.':00','class_name'=>$name,'subject_name'=>$name,'is_break'=>0];
        }
        include 'views/timetables/availability_view.php';
    `], { cwd: root, encoding: 'utf8' });
    await page.setContent(grid);
    await page.addStyleTag({path: path.join(root, 'assets/css/timetables.css')});
    await expect(page.locator('.avail-slot-busy span')).toHaveText(['Early','First','Second','Evening']);
    await page.setViewportSize({width:390,height:844});
    await expect(page.locator('.avail-header').last()).toContainText('08 PM');
    expect(await page.locator('.availability-grid').evaluate(grid => grid.scrollWidth <= grid.clientWidth + 1)).toBeTruthy();
});
