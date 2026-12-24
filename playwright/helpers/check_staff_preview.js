const {chromium}=require('playwright');
const {execFileSync}=require('node:child_process');
const assert=require('node:assert/strict');
const fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({channel:'chrome'});
 try{
    const page=await browser.newPage();
    const events=[];
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    await page.addInitScript(()=>{
        localStorage.setItem('sa.workspace.1.1.theme','dark');
        window.print=()=>{};
    });
    await page.route('**/*',route=>{
        const path=new URL(route.request().url()).pathname;
        if(['/pdf','/csv'].includes(path)){
            const html=execFileSync(process.env.PHP_BINARY||'C:/xampp/php/php.exe',['-r',
                "function getAssetVersion(){return 'test';} $_SESSION=['role'=>'staff','user_id'=>1,'institution_id'=>1,'csrf_token'=>'DEV_TEST'];"+
                "$previewData=['source'=>'admission_form_vouchers'];$transferPreview='DEV_TEST_ref';$doc_type='"+path.slice(1)+"';"+
                "$doc_title='Admission Intake Register';$doc_subtitle='All dates';$doc_filename='DEV_TEST';$institution_name='DEV_TEST';"+
                "$summary_cards=[];$columns=[['key'=>'voucher','label'=>'Voucher','type'=>'text']];$rows=[['voucher'=>'DEV_TEST_1']];$total_records=1;"+
                "include '../student_management/views/preview/preview_layout.php';"]).toString();
            return route.fulfill({contentType:'text/html',body:html});
        }
        if(path==='/student_management/staff_activity_ajax.php'){
            events.push(route.request().postDataJSON());
            return route.fulfill({json:{success:true}});
        }
        if(path.startsWith('/student_management/assets/')&&fs.existsSync('..'+path))return route.fulfill({path:'..'+path});
        return route.abort();
    });
    const bg=s=>page.locator(s).first().evaluate(el=>getComputedStyle(el).backgroundColor);
    for(const fmt of ['pdf','csv']){
        await page.goto('http://localhost/'+fmt);
        assert.equal(await bg('.preview-toolbar'),'rgb(22, 34, 55)');
        const seen=page.waitForResponse(r=>r.url().endsWith('/staff_activity_ajax.php'),{timeout:4000});
        await page.locator(fmt==='pdf'?'#btnPrintDoc':'#btnDownloadCsv').click();
        await seen;
        assert.deepEqual(events.at(-1),{event:'preview_'+fmt,preview:'DEV_TEST_ref'});
        if(fmt==='pdf'){
            await page.emulateMedia({media:'print'});
            assert.equal(await bg('.doc-paper-sheet'),'rgb(255, 255, 255)');
            assert.equal(await page.locator('.preview-toolbar').isVisible(),false);
            await page.emulateMedia({media:'screen'});
        }else assert.equal(await bg('.csv-preview-table td'),'rgb(22, 34, 55)');
    }
    assert.deepEqual(errors,[]);
    console.log('Preview theme, print media, PDF and CSV reporting passed');
 }finally{await browser.close()}
})();
