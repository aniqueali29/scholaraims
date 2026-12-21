const {test,expect}=require('@playwright/test');
const {execFileSync}=require('node:child_process');
const http=require('node:http');

test('SBTE registration reports one toast and marks all invalid controls',async({page})=>{
    const php=process.env.PHP_BINARY || (process.platform==='win32'?'C:/xampp/php/php.exe':'php');
    const html=execFileSync(php,['-r',"require '../includes/toast_notifications.php';"],{encoding:'utf8'});
    await page.route('**/*',route=>route.fulfill({contentType:'text/html',body:html+
        '<form id="sbteRegistrationForm" novalidate><label>Amount<input type="number" min="1" value="0"></label>'+
        '<textarea required></textarea><button>Save</button></form>'}));
    await page.goto('http://localhost/DEV_TEST_registration');
    await page.evaluate(()=>{window.canManageSbteRegistration=true;});
    await page.addScriptTag({path:'../student_management/assets/js/students.js'});
    await page.click('form button');
    const toast=page.locator('.toast-container-high [data-toast-message]');
    await expect(toast).toHaveCount(1);
    await expect(toast).toContainText('Amount');
    await expect(page.locator('form [aria-invalid=true]')).toHaveCount(2);
    await page.fill('form input','10');
    await expect(page.locator('form [aria-invalid=true]')).toHaveCount(1);
});

for (const id of ['sbteReportFilters','sbteSummaryFilters']) {
    test(id+' uses the central alert and highlights a reversed date range', async({page})=>{
        const php=process.env.PHP_BINARY || (process.platform==='win32'?'C:/xampp/php/php.exe':'php');
        const html=execFileSync(php,['-r',`
            $db=new PDO('sqlite::memory:');
            $db->exec("CREATE TABLE DEV_TEST_filters(institution_id INTEGER, date_from TEXT, date_to TEXT)");
            $db->prepare("INSERT INTO DEV_TEST_filters VALUES (?,?,?)")->execute([1,'2026-12-31','2026-12-30']);
            $q=$db->prepare("SELECT date_from,date_to FROM DEV_TEST_filters WHERE institution_id=?");
            $q->execute([1]);
            define('CSP_NONCE','fixture');
            $e=static fn($v)=>htmlspecialchars($v,ENT_QUOTES,'UTF-8');
            $isAjax=true;
            $reportValidationError='Invalid session.';
            require '../includes/toast_notifications.php';
            echo '<form id="'.$e($argv[1]).'">';
            foreach($q->fetch(PDO::FETCH_ASSOC) as $key=>$value){
                echo '<input type="date" name="'.$e($key).'" value="'.$e($value).'">';
            }
            echo '<button>Apply</button></form>';
            require '../student_management/views/layout/sbte_filter_feedback.php';
        `,id],{encoding:'utf8'});
        const server=http.createServer((req,res)=>{res.setHeader('Content-Type','text/html');res.end(html);});
        await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
        try {
            await page.goto('http://127.0.0.1:'+server.address().port);
            await page.addScriptTag({path:'../student_management/assets/vendors/bootstrap/js/bootstrap.bundle.min.js'});
            const toast=page.locator('.toast-container-high .bg-danger [data-toast-message]');
            await expect(toast.last()).toContainText('Invalid session');
            await page.click('form button');
            await expect(toast.last()).toContainText('Date To');
            const end=page.locator('[name=date_to]');
            await expect(end).toBeFocused();
            await expect(end).toHaveAttribute('aria-invalid','true');
            await expect(end).toHaveClass(/is-invalid/);
            await end.fill('2026-12-31');
            await expect(end).toHaveAttribute('aria-invalid','false');
            await expect(end).not.toHaveClass(/is-invalid/);
        } finally {server.close();}
    });
}
