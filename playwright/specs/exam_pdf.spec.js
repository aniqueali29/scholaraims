const {test,expect}=require('@playwright/test');
const {execFileSync}=require('node:child_process');
const php=process.env.PHP_BINARY || (process.platform==='win32'?'C:/xampp/php/php.exe':'php');

// Run with --output=test-results/exam-pdf-run, to preserve the local PDF reader.
test('A03 published transcript prints all components without unrelated dashboard data',async({page},testInfo)=>{
    test.skip(process.env.E2E_EXAM_PDF!=='1','Requires isolated three-component publication and local pypdf');
    test.setTimeout(240000);
    expect(process.env.DB_NAME).toMatch(/^DEV_TEST_exam_[a-z0-9]+$/i);
    const cli=execFileSync(php,['tests/test_academic_policy_versions.php','--print-fixture'],
        {cwd:'..',encoding:'utf8',timeout:180000});
    const line=cli.split(/\r?\n/).find(s=>s.startsWith('DEV_TEST_A03_JSON='));
    expect(line).toBeTruthy();
    const [sample]=JSON.parse(line.slice('DEV_TEST_A03_JSON='.length));
    expect(sample.cycle).toBe('DEV_TEST_A03');
    expect(sample.name).toBe('DEV_TEST_Pupil');
    expect(sample.score.final_percentage).toBe('82.20');
    // Repeat the same released result with numbered labels to exercise page breaks.
    const results=Array.from({length:8},(_,i)=>({...sample,subject:'Composite paper '+(i+1)}));
    const render=records=>execFileSync(php,['-r','require "../includes/version.php"; $class_name="UNRELATED AVERAGE";$exam_avg=$quiz_avg=$hw_avg=$weighted_index=0;$exams=[];$released=json_decode(stream_get_contents(STDIN),true);require "../student_management/views/performance/student_performance_layout.php";'],
        {input:JSON.stringify(records),encoding:'utf8'});
    const view=render([sample]);
    await page.setContent('<div class="container-scroller"><nav>PRIVATE NAVIGATION</nav><div class="container-fluid page-body-wrapper">'+
        '<div class="main-panel"><div class="content-wrapper" id="content-area">'+view.replace(/<script.*?<\/script>/g,'')+'</div></div></div></div>');
    for(const file of ['vendors/css/vendor.bundle.base.css','css/style.css','css/app_shell.css','css/student_portal_shell.css','css/student_performance.css']){
        await page.addStyleTag({path:'../student_management/assets/'+file});
    }
    await page.addScriptTag({path:'../student_management/assets/js/student_performance.js'});
    const {checkTranscript}=require('../helpers/exam_release_check');
    for (const width of [1280,375]) {
        await page.setViewportSize({width,height:800});
        await checkTranscript(page,'DEV_TEST_TRIPLE');
    }
    await page.locator('#content-area').evaluate((node,html)=>node.innerHTML=html,
        render(results).replace(/<script.*?<\/script>/g,''));
    await page.setViewportSize({width:1280,height:800});
    // Capture the synchronous print state before the click handler restores the screen.
    await page.evaluate(()=>{
        const area=document.querySelector('#content-area');
        const markup=area.innerHTML;
        area.replaceChildren();
        area.innerHTML=markup;
        window.print=()=>{window.printMarkup=document.documentElement.outerHTML;};
    });
    await page.getByRole('button',{name:'Print results'}).click();
    await expect(page.locator('.exam-print-path')).toHaveCount(0);
    await page.setContent(await page.evaluate(()=>window.printMarkup));
    await page.emulateMedia({media:'print'});
    await expect(page.getByText('Exam History',{exact:true})).toBeHidden();
    const pdf=await page.pdf({path:testInfo.outputPath('transcript.pdf'),format:'A4',margin:{top:'12mm',bottom:'12mm',left:'12mm',right:'12mm'}});
    const pages=JSON.parse(execFileSync(process.env.PYTHON||'python',['-c',[
        'import io,json,sys',
        'sys.path.insert(0,"test-results/exam-pdf-tools")',
        'from pypdf import PdfReader',
        'print(json.dumps([page.extract_text() for page in PdfReader(io.BytesIO(sys.stdin.buffer.read())).pages]))',
    ].join('\n')],{input:pdf,encoding:'utf8'})).map(s=>s.replace(/\s+/g,''));
    expect(pages.length).toBeGreaterThan(1);
    expect(pages.join('')).not.toMatch(/PRIVATE|UNRELATED|Printresults|ExamHistory/);
    expect(pages.join('').match(/Compositepaper/g)).toHaveLength(8);
    for (let i=1;i<=8;i++) {
        const matches=pages.filter(s=>s.includes('Compositepaper'+i));
        expect(matches).toHaveLength(1);
        const block=matches[0].split('Compositepaper'+i)[1].split('Compositepaper')[0];
        for(const value of ['82.20%','GradeA+','written80/100','practical42/50','oral17/20','DEV_TEST_TRIPLEv1','Release1']) expect(block).toContain(value);
    }
    expect(pages.join('').match(/DEV_TEST_Pupil/g)).toHaveLength(8);
});
