const {test,expect}=require('@playwright/test');
const {execFileSync}=require('node:child_process');
const http=require('node:http');

function paperPage(php){
    return execFileSync(php,['-r',`
        function getAssetVersion(){return 'test';}
        function renderPageHeader($args){echo '<h1 class="sa-page-title"><span>Exam Calendar</span></h1><p class="sa-page-subtitle"></p>'.$args['actions'];}
        $institution=['id'=>1,'active_session_id'=>3];$actor=1;$workspace='calendar';
        $canAssign=$canRegisterPaper=$canScore=true;$canEdit=$canReview=$canProgress=$teacherOnly=false;$templates=[];$csrf='DEV_TEST';
        require '../includes/toast_notifications.php';
        require '../student_management/views/academic_policies/layout.php';
    `],{encoding:'utf8'}).replace(/<link[^>]+>|<script src=.*?<\/script>/g,'').replace(/data-today="[^"]+"/,'data-today="2026-12-20"');
}

test('Register paper uses the central toast once per failed preview',async({page})=>{
    const php=process.env.PHP_BINARY || (process.platform==='win32'?'C:/xampp/php/php.exe':'php');
    const sessions=JSON.parse(execFileSync(php,['-r',`
        $db=new PDO('sqlite::memory:');
        $db->exec("CREATE TABLE DEV_TEST_sessions(institution_id INTEGER,id INTEGER,name TEXT,start_date TEXT,end_date TEXT)");
        $db->prepare("INSERT INTO DEV_TEST_sessions VALUES(?,?,?,?,?)")->execute([1,3,'DEV_TEST','2026-01-01','2027-01-01']);
        $query=$db->prepare("SELECT id,name,start_date,end_date FROM DEV_TEST_sessions WHERE institution_id=?");
        $query->execute([1]);
        echo json_encode($query->fetchAll(PDO::FETCH_ASSOC));
    `],{encoding:'utf8'}));
    const html=paperPage(php);
    const server=http.createServer((req,res)=>res.end(html));
    await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
    try {
        let previews=0,submitted;
        await page.route('**/academic_policies_ajax.php',route=>{
            const {action}=route.request().postDataJSON();
            if(action==='preview_paper'){
                previews++;
                submitted=route.request().postDataJSON().scope;
                return route.fulfill({json:{success:false,message:'No approved assignment covers this paper.'}});
            }
            return route.fulfill({json:{success:true,data:action==='papers'?[]:{
                sessions,programs:[],subjects:[]
            }}});
        });
        await page.goto('http://127.0.0.1:'+server.address().port);
        for(const file of ['vendors/bootstrap/js/bootstrap.bundle.min.js','js/academic_policies.js']){
            await page.addScriptTag({path:'../student_management/assets/'+file});
        }
        await page.click('[data-do=newpaper]');
        const toast=page.locator('.toast-container-high .bg-danger [data-toast-message]');
        const preview=page.locator('[data-do=previewpaper]');
        await expect(page.locator('#ap-registration_from')).toHaveValue('2026-12-20');
        await page.fill('#ap-registration_until','2026-12-25');
        await expect(page.locator('#ap-evidence_cutoff')).toHaveValue('2026-12-25');
        await expect(page.locator('#ap-reference_day')).toHaveValue('2026-12-25');
        const toggle=page.locator('#ap-advanced-dates summary');
        await expect(page.locator('#ap-evidence_cutoff')).toBeHidden();
        await expect(page.locator('#ap-reference_day')).toBeHidden();
        await toggle.click();
        await page.fill('#ap-evidence_cutoff','2026-12-27');
        await expect(page.locator('#ap-reference_day')).toHaveValue('2026-12-27');
        await page.fill('#ap-registration_until','2026-12-26');
        await expect(page.locator('#ap-evidence_cutoff')).toHaveValue('2026-12-27');
        await page.click('#ap-use-close');
        await expect(page.locator('#ap-reference_day')).toHaveValue('2026-12-26');
        for(const [field,day] of Object.entries({registration_from:20,registration_until:31,evidence_cutoff:30,reference_day:30})){
            await page.fill('#ap-'+field,'2026-12-'+day);
        }
        await toggle.click();
        await expect(toast).toHaveCount(0);
        await preview.click();
        await expect(toast).toHaveCount(1);
        await expect(toast).toContainText('Evidence cutoff');
        await expect(toast).toContainText('31 Dec 2026');
        await expect(page.locator('#ap-evidence_cutoff')).toBeFocused();
        await expect(page.locator('.ap-error')).toBeHidden();
        expect(previews).toBe(0);
        await page.fill('#ap-evidence_cutoff','2026-12-31');
        await page.fill('#ap-reference_day','2026-12-31');
        await preview.click();
        await expect(toast.last()).toHaveText('No approved assignment covers this paper.');
        await expect(page.locator('.ap-error')).toBeHidden();
        expect(previews).toBe(1);
        expect(submitted).toMatchObject({evidence_cutoff:'2026-12-31',reference_day:'2026-12-31'});
        await page.fill('#ap-registration_until','2026-12-26');
        await page.fill('#ap-evidence_cutoff','2026-12-28');
        await page.fill('#ap-reference_day','2026-12-29');
        await toggle.click();
        await preview.click();
        await expect.poll(()=>previews).toBe(2);
        expect(submitted).toMatchObject({evidence_cutoff:'2026-12-28',reference_day:'2026-12-29'});
        await toggle.click();
        await page.click('#ap-use-close');
        await toggle.click();
        await preview.click();
        await expect.poll(()=>previews).toBe(3);
        expect(submitted).toMatchObject({evidence_cutoff:'2026-12-26',reference_day:'2026-12-26'});
    } finally {server.close();}
});

test('Registration checks policy scope and returns from planning without losing inputs',async({page})=>{
    const php=process.env.PHP_BINARY || (process.platform==='win32'?'C:/xampp/php/php.exe':'php');
    const html=paperPage(php);
    const server=http.createServer((req,res)=>res.end(html));
    await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
    const plan={
        sessions:[{id:3,name:'DEV_TEST',start_date:'2026-01-01',end_date:'2027-01-01'}],
        programs:[{id:4,name:'DEV_TEST AI'}],
        subjects:[{id:5,technology_id:4,name:'DEV_TEST Math'},{id:6,technology_id:4,name:'DEV_TEST Physics'}],
        versions:[{id:7,code:'DEV_TEST_FINAL',version_no:1}],rows:[]
    };
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    try {
        await page.route('**/academic_policies_ajax.php',route=>{
            const {action,scope,id}=route.request().postDataJSON();
            let data=action==='papers'?[]:plan;
            if(action==='resolve_assignment'){
                data=JSON.parse(execFileSync(php,['-r',`
                    require '../includes/AcademicPolicyScope.php';
                    [$scope,$rows]=json_decode(stream_get_contents(STDIN),true);
                    $db=new PDO('sqlite::memory:');
                    $db->exec('CREATE TABLE DEV_TEST_assignments(institution_id INTEGER,rule TEXT)');
                    $insert=$db->prepare('INSERT INTO DEV_TEST_assignments VALUES(?,?)');
                    foreach($rows as $row) $insert->execute([1,json_encode($row)]);
                    $query=$db->prepare('SELECT rule FROM DEV_TEST_assignments WHERE institution_id=?');
                    $query->execute([1]);
                    $rules=array_map(fn($r)=>json_decode($r,true),$query->fetchAll(PDO::FETCH_COLUMN));
                    echo json_encode(AcademicPolicyScope::resolve($rules,$scope,$scope['starts_on']));
                `],{input:JSON.stringify([scope,plan.rows]),encoding:'utf8'}));
            }
            if(action==='check_assignment'||action==='plan_assignment'){
                data={...scope,...plan.versions.find(v=>v.id===id),ends_before:null};
                if(action==='plan_assignment') plan.rows.push(data);
            }
            return route.fulfill({json:{success:true,data}});
        });
        const open=async()=>{
            await page.goto('http://127.0.0.1:'+server.address().port);
            await page.addScriptTag({path:'../student_management/assets/js/academic_policies.js'});
            await page.click('[data-do=newpaper]');
        };
        await open();
        await page.fill('#ap-code','Annual');
        await page.fill('#ap-term','Year 1');
        await page.fill('#ap-registration_until','2026-12-23');
        await page.click('#ap-advanced-dates summary');
        await page.fill('#ap-reference_day','2026-12-26');
        await page.selectOption('#ap-program','4');
        await page.selectOption('#ap-subject','5');
        const box=page.locator('#ap-paper-policy');
        await expect(box).toContainText('No approved policy');
        const go=page.getByRole('button',{name:'Go to policy assignments'});
        await go.click();
        await expect(page.locator('#ap-start')).toHaveValue('2026-12-26');
        await expect(page.locator('#ap-subject')).toHaveValue('5');
        await page.click('[data-do=newpaper]');
        await expect(page.locator('#ap-term')).toHaveValue('Year 1');
        await go.click();
        await page.selectOption('#ap-version','7');
        await page.click('[data-do=check]');
        await page.click('[data-do=plan]');
        await expect(box).toContainText('DEV_TEST_FINAL v1');
        expect(plan.rows[0]).toMatchObject({session_id:3,technology_id:4,subject_id:5,starts_on:'2026-12-26'});
        await open();
        await expect(box).toContainText('DEV_TEST_FINAL v1');
        await expect(page.locator('#ap-code')).toHaveValue('Annual');
        await expect(page.locator('#ap-registration_until')).toHaveValue('2026-12-23');
        await page.click('#ap-advanced-dates summary');
        await page.fill('#ap-reference_day','2026-12-25');
        await expect(box).toContainText('No approved policy');
        await page.fill('#ap-reference_day','2026-12-26');
        await expect(box).toContainText('DEV_TEST_FINAL');
        await page.selectOption('#ap-subject','6');
        await expect(box).toContainText('No approved policy');
        await page.selectOption('#ap-program','0');
        await expect(box).toBeHidden();
        expect(errors).toEqual([]);
    } finally {server.close();}
});
