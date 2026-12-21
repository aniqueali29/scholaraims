const {test,expect}=require('@playwright/test');
const {execFileSync}=require('node:child_process');
const php=process.env.PHP_BINARY || (process.platform==='win32'?'C:/xampp/php/php.exe':'php');
const execute=(source,input='')=>execFileSync(php,['-r',source],{input,encoding:'utf8'});

if (process.env.E2E_EXAM_GAZETTE==='1') {
    test('A03 released gazette with isolated PHP output',async({page})=>{
        test.setTimeout(240000);
        expect(process.env.DB_NAME).toMatch(/^DEV_TEST_exam_[a-z0-9]+$/i);
        const cli=execFileSync(php,['tests/test_academic_policy_versions.php','--print-fixture'],
            {cwd:'..',encoding:'utf8',timeout:180000});
        const prefix='DEV_TEST_A03_GAZETTE=';
        const line=cli.split(/\r?\n/).find(s=>s.startsWith(prefix));
        expect(line).toBeTruthy();
        const {checkGazette}=require('../helpers/exam_release_check');
        await mount(page,3,[]);
        await page.evaluate(report=>{window.a03=report;},JSON.parse(line.slice(prefix.length)));
        for(const width of [1280,375]) {
            await page.setViewportSize({width,height:800});
            await policyAction(page,'papers');
            await checkGazette(page,'DEV_TEST_TRIPLE');
            expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        }
    });
}

async function policyAction(page,action) {
    const selector='[data-do="'+action+'"]';
    if (['new','setup','papers','assignments','reviewQueue'].includes(action) && !await page.locator(selector).count()) {
        await page.evaluate(()=>window.loadModule('academic_policies.php?workspace=overview'));
    }
    await page.locator('#academic-policies:not([aria-busy]) '+selector).first().waitFor({state:'attached'});
    if (await page.locator('#ap-tool-list '+selector).count()) {
        await page.getByRole('button',{name:'Policy actions',exact:true}).click();
    }
    await page.locator(selector).first().click();
}

async function mount(page,actor,rows,large=false,scope=null) {
    if (page.url()==='about:blank') {
        await page.route('http://localhost/DEV_TEST_policy',route=>route.fulfill({contentType:'text/html',body:'<main></main>'}));
        await page.goto('http://localhost/DEV_TEST_policy');
    }
    const html=execute([
        "require '../includes/app_context.php'; session_start(); require '../includes/ExamPolicyService.php';",
        "require '../includes/ExamPolicyReadinessService.php';require '../student_management/views/layout/page_header.php';",
        "$csrf='DEV_TEST_token'; $actor="+actor+";$teacherOnly=$canTeach=$actor===4;$canReadLegacy=$canConvert=$canEdit=$actor===1;$canReview=$actor===2;$canScore=true;$templates=[];",
        "$canActivate=$canAssign=$canImpact=$actor!==2;foreach(ExamPolicyService::getPresets() as $p)$templates[]=['name'=>$p['name'],'policy'=>ExamPolicyReadinessService::scoringDraft($p)];",
        "$canProgress=$canGazette=$canExportGazette=$canAmend=$canHold=$canPublish=$canException=$canPermit=$canMark=$canVerify=$canAssess=$canRegisterPaper=$canFreezePaper=$actor===3;require '../student_management/views/academic_policies/layout.php';"
    ].join(' ')).replace(/data-today="[^"]+"/,'data-today="2026-01-01"');
    await page.setContent('<meta name="viewport" content="width=device-width,initial-scale=1">'+html.replace(/<link[^>]+>|<script.*?<\/script>/g,''));
    await page.addScriptTag({content:execute("require '../includes/toast_notifications.php';").match(/<script[^>]*>([\s\S]*?)<\/script>/)[1]});
    for (const path of ['vendors/bootstrap/css/bootstrap.min.css','css/page_header.css','css/academic_policies.css']) {
        await page.addStyleTag({path:'../student_management/assets/'+path});
    }
    const read=file=>require('node:fs').readFileSync('../student_management/assets/'+file);
    const font=file=>'url(data:font/woff2;base64,'+read(file).toString('base64')+')';
    await page.addStyleTag({content:read('vendors/font-awesome-6/css/all.min.css').toString().replace(/url\([^)]*fa-solid-900.woff2[^)]*\)/g,font('vendors/font-awesome-6/webfonts/fa-solid-900.woff2'))+
        '@font-face{font-family:Manrope;src:'+font('fonts/Manrope/Manrope-Regular.woff2')+'}'+
        '@font-face{font-family:Manrope;font-weight:600 900;src:'+font('fonts/Manrope/Manrope-Bold.woff2')+'}'+
        'body{font-family:Manrope;background:#f4f7fd;padding:clamp(12px,3vw,38px)}'});
    if (!await page.evaluate(()=>!!window.scoreSample)) await page.exposeFunction('scoreSample',(policy,examples)=>JSON.parse(execute(
        "require '../includes/ExamEvaluator.php';require '../includes/ExamEligibility.php'; [$policy,$cases]=json_decode(stream_get_contents(STDIN),true);"+
        "foreach($cases as $m)$out[]=['marks'=>$m,'score'=>ExamEvaluator::evaluateScore(ExamEligibility::scoring($policy),$m)];"+
        "if(isset($policy['eligibility']))$out[0]['entry_checks']=ExamEligibility::examples($policy['eligibility']);if(isset($policy['attempts']))$out[0]['attempt_preview']=ExamAttemptSelection::simulate($policy['attempts'],$out);if(isset($policy['grace_pool']))$out=ExamGracePool::simulate($policy,$out);echo json_encode($out);",
        JSON.stringify([policy,examples]))));
    await page.evaluate(({rows,large})=>{
        window.smartConfirm=(title,message,yes)=>setTimeout(yes,1);
        window.rows=rows;
        const pilot={id:11,requested_by:1,phase:'pending',technology_id:3,subject_id:5,session_id:4,digest:'fixture',
            starts_on:'2026-01-01',ends_before:'2027-01-01',snapshot:{label:'DEV_TEST_EXAM v1',timezone:'Asia/Karachi',assignment:7,
            policy:JSON.parse(document.querySelector('#academic-policies').dataset.templates)[0].policy,
            summary:{total:2,compared:2,gained:1,lost:0,grades:1,students:1,before:1,after:2,excluded:{}}}};
        const plan={programs:[{id:3,name:'Software'}],sessions:[{id:4,name:'2026',start_date:'2026-01-01',end_date:'2026-12-31'}],
            categories:[{id:8,name:'Weekly quizzes',scheme_id:5,scheme:'DEV_TEST',aggregation_method:'Simple Average'}],
            subjects:[{id:5,name:'Applied Mathematics',credit_hours:3,technology_id:3,class_name:'Year 1',section:'A'}],
            versions:[{id:6,code:'DEV_TEST_EXAM',version_no:1}],rows:[]};
        const people=[10,2].map(n=>({candidate_id:n,admission_id:n,name:'DEV_TEST Candidate '+n,roll_number:'CIT-'+n,class_name:'1st Year',section:'A'}));
        if (large) for (let i=101;i<=155;i++) people.push({...people[0],candidate_id:i,admission_id:i,name:'DEV_TEST Extra '+i,roll_number:'DEV-'+i});
        let recorded=false,issued=false,published=false,verified=false;
        window.print=()=>{window.printed=document.querySelector('#ap-print-permits').innerText;};
        const binding={cycle:{code:'DEV_TEST',term:'Fall',exam_type:'final',reference_day:'2026-12-30',timezone:'Asia/Karachi'},
            mapping:{subject_name:'Applied Mathematics',program:'Software'},sitting:'MAIN',policy:pilot.snapshot.policy,label:'DEV_TEST_EXAM v1',roster:people};
        let requested=false;
        binding.policy={...binding.policy,eligibility:{version:'entry-v1',attendance_bps:null,fees:[{item:13,mode:'paid'}],waivable:['fee-13']}};
        let paper={id:77,cycle_id:8,digest:'snapshot',created_by:1,state:'pending',binding,...binding.cycle,...binding.mapping};
        if (large) paper.state='frozen';
        window.fetch=async (url,opts)=>{
            if (opts.headers['X-CSRF-Token']!=='DEV_TEST_token'||opts.method!=='POST') throw Error('Missing CSRF');
            const p=JSON.parse(opts.body);
            const row=rows.find(v=>v.id===p.id);
            let data;
            switch(p.action){
            case 'entry_items': data=[{id:13,plan:'DEV_TEST_Regular annual fees',label:'First installment'}];break;
            case 'setup_coverage':
                data={checks:[
                    {label:'Policy approval',required:2,counts:{author:1,reviewer:1},covered:true},
                    {label:'Mark verification and independent release',required:3,counts:{marker:1,verifier:1,publisher:1},covered:!!window.staffAdded},
                    {label:'Permit activation',required:2,counts:{issuer:0,'permit approver':0},covered:false,optional:true}
                ]};break;
            case 'assignments': data=plan;break;
            case 'conversion_inventory':
                data={sources:[{id:7,name:'Annual',is_active:1,is_default:1}],sessions:[{id:4,name:'2026',total:1}],
                    inventory:{active:1,active_defaults:1,label_only_clearance_rules:1,result_count:1,inconsistent_results:0,unresolved_policy:0,inactive_policy:0}};
                break;
            case 'legacy_results':
                data={session:4,page:1,pages:1,total:1,digest:'a'.repeat(64),rows:[{id:1,subject_id:5,flags:[],status:'pass',component_marks:'a'.repeat(200)}]};break;
            case 'preview_conversion':
                data={manifest:'checked',issues:[],mapping:{definition:pilot.snapshot.policy,policy:{id:7,name:'Annual',board_label:'Board',
                    result_label:'Final',pass_percentage:40,grace_marks_limit:5,components:[{component_key:'board',label:'Board',weight_percentage:80,max_marks:100}],
                    rules:[{id:12,rule_group:'Annual',fee_head_label:'Admission',required_status:'paid',is_active:1}]},
                    links:p.input.fees?{12:{id:13,plan:'Plan',label:'First installment'}}:{},scope:p.input.fees?{session_name:'2026',program:'Software'}:null}};
                break;
            case 'convert_legacy':
                if (p.manifest!=='checked'||p.input.fees[12]!==13||p.input.session_id!==4||p.input.technology_id!==3) throw Error('Conversion scope changed');
                data={id:91,code:'LEGACY_7',version_no:1,author_id:1,state:'draft',definition_json:JSON.stringify(pilot.snapshot.policy)};
                rows.unshift(data);break;
            case 'entry_health': data={total:2,missing:0,changed:1,decisions:{eligible:1,blocked:0,review:1},
                checked_utc:'2026-12-17 10:00:00',sources:{attendance:0,roster:0,fee:1},
                permits:window.withoutPermits?null:{control:'active',counts:{review:1,valid:1}}};break;
            case 'papers':data=window.a03?.papers ?? [{...paper,published:Number(published)}];break;
            case 'progression':data={cycle:'FINAL',publication:2,labels:{5:'Applied Mathematics'},
                rows:[{name:'DEV_TEST Student',roll_number:'SW-14',recommendation:'Recommend promotion',session:'2026',program:'Software',policy:'DEV v1',
                    failed:0,max_failures:0,gpa:{value:'3.50',maximum:4,credits:3,minimum:'2.00',met:true},details:[{subject_id:5,reason:'pass',official:'RESIT',revision_id:15}]}]};break;
            case 'publication':
                data={cycle:binding.cycle,papers:[paper],authority:{mode:'managed',revision:2},legacy_count:4,
                    last:{requested_by:2,revision:1,state:published?'published':'pending',manifest_digest:'signed',reason:'DEV_TEST checked'},
                    issues:[],current:published?1:null,independent:true,manifest:'signed',
                    stats:{total:people.length,evaluated:people.length,absent:0,pending:0,passed:people.length,held:1},
                    paper_components:{77:[{key:'board',max:100}]},
                    changes:large?people.map(a=>({...a,subject:'Mathematics',before:{status:'pass',final_percentage:'60'},after:{status:'pass',final_percentage:'70'}})):[],
                    reviews:large?people.map(a=>({...a,id:a.candidate_id,revision:1})):[],
                    items:people.map(a=>({...a,paper_id:77,subject:'Mathematics',sitting:'MAIN',program:'Software',policy:'v1',marks:{board:'70'},
                        score:{status:'pass',grade:'B',final_percentage:'70.00'},hold:a.candidate_id===2?'DEV_TEST hold':''}))};
                break;
            case 'gazette': {
                if (window.a03) {
                    if (p.id!==window.a03.papers[0].cycle_id) throw Error('Unexpected gazette cycle');
                    data=window.a03.report;
                    break;
                }
                const release={id:9,revision:1,current_release:1,decided_at:'2026-12-17 12:00'};
                data={release,history:[release],papers:{77:'DEV_TEST Theory and laboratory science · Morning · MAIN (#77)'},
                    rows:[{Cycle:'C1',Session:'2026',Program:'IT',Subject:'Physics',Sitting:'MAIN',Roll:'R1',Student:'DEV_TEST',Status:'held',Percentage:'',Grade:''}],
                    total:1,pages:1};
                break;
            }
            case 'export_gazette':
                if (p.id!==8 || p.publication!==9 || p.paper!==77) throw Error('Incorrect scope');
                data={csv:'Status,Grade\nheld,'};break;
            case 'publish':
                if (p.id!==8 || p.state!=='published'||p.digest!=='signed'||p.holds!==1) throw Error('Invalid request');
                published=true;data={};break;
            case 'roster_options':
                data=[{admission_id:400,roll_number:'DEV-400',name:'DEV_TEST Late',digest:'eligible'}];break;
            case 'change_roster':
                if (p.decision==='pending'&&p.admission===400&&p.digest==='eligible'&&p.reason) {
                    paper.additions.push({id:51,person:{name:'DEV_TEST Late',roll_number:'DEV-400'},requested_by:3,state:'pending',reason:p.reason});
                } else if (p.decision==='approved'&&p.admission===600&&p.request===50&&p.digest==='review'&&p.reason) {
                    paper.additions[0].state='approved';
                    paper.binding.roster.push({...paper.additions[0].person,candidate_id:600});
                } else throw Error('Incorrect roster addition');
                data={id:77};break;
            case 'paper':
                paper.additions??=[{id:50,person:{admission_id:600,roll_number:'DEV-600',name:'DEV_TEST Candidate'},admission_id:600,
                    state:'pending',requested_by:1,reason:'New enrollment',digest:'review'}];
                data=paper;break;
            case 'exceptions':
                data={today:'2026-12-01',digest:'rule',entry_id:8,items:[{key:'fee-13',reason:'FEE_NOT_CLEARED',
                    state:requested?'pending':'none',can_request:!requested,request:requested?{id:1,requested_by:3,entry_actor:3,justification:'DEV_TEST support',expires_on:'2026-12-31'}:null}]};break;
            case 'change_exception':
                if(p.key!=='fee-13'||p.input.reference!=='DEV_TEST reference'||p.decision!=='request') throw Error('Incorrect request');
                requested=true;data={};break;
            case 'permit_register':
                data={paper_digest:'snapshot',control:{revision:2,state:'active'},members:people.map(a=>({
                    candidate_id:a.candidate_id,revision:issued?1:0,entry_id:2,entry:a.candidate_id===2?'blocked':'eligible',
                    state:issued && a.candidate_id===10?'valid':'unissued',serial:issued && a.candidate_id===10?'EP-10':null,history:[]}))};break;
            case 'change_permits':
                if(p.operation!=='issue'||p.rows.length!==1||p.rows[0].candidate_id!==10||p.key.length!==32) throw Error('Invalid issue');
                issued=true; data={serials:{10:'EP-10'}};break;
            case 'marking_window': data={teacher:{id:44,name:'DEV_TEST Teacher'},window:window.grant||null};break;
            case 'change_window': window.grant=p.teacher?{marker_id:p.teacher,id:91,starts_utc:p.start,ends_utc:p.end}:null;data={};break;
            case 'teaching_papers': data=[{id:91,paper_id:77,ends_utc:'2030-09-30 08:00:00',subject:'Mathematics',sitting:'MAIN'}];break;
            case 'teacher_sheet': data={components:binding.policy.components,members:[{...people[0],kind:'marks',
                entry_id:1,revision:0,digest:'',state:'empty',marks:[],learning:[]}]};break;
            case 'teacher_marks': window.teacherRequest=p;data={count:1};break;
            case 'mark_sheet':
                data={policy:binding.policy,members:people.map(a=>({candidate_id:a.candidate_id,entry:a.candidate_id===2?'blocked':'eligible',
                    learning:{board:'75.0000'},state:verified?'verified':p.verify?'submitted':'empty',entry_id:2,revision:0,digest:'',
                    result:p.verify||verified?{marks:{},score:{status:'pass',grade:'B',final_percentage:'70',missing:[],failed_minima:[]}}:null}))};break;
            case 'mark_history':
                data=[{revision:1,state:'submitted',actor_id:1,entry_decision_id:2,marks:{board:'70'},score:{status:'pass'}}];break;
            case 'write_marks':
                if (window.autoReceipts) {
                    window.autoReceipts.push(p.entries);
                    if (window.autoConflict) return Response.json({success:false,message:'The mark sheet changed.'});
                    if (window.delayDraft) await new Promise(resolve=>window.finishDraft=resolve);
                    data={count:p.entries.length,drafts:p.entries.map(e=>({candidate_id:e.candidate_id,digest:'digest-'+(e.revision+1),
                        result:{...e,revision:e.revision+1,state:'draft'}}))};
                    break;
                }
                if (large) {
                    window.savedMarks=p.entries;
                    data={count:p.entries.length}; break;
                }
                if(p.entries.length!==1||p.entries[0].candidate_id!==10||p.id!==77) throw Error('Unexpected mark selection');
                if(p.decision==='draft'&&!Object.values(p.entries[0].marks).includes('0')) throw Error('Missing zero');
                if(p.decision==='verified'&&!p.entries[0].reason) throw Error('Missing reason');
                if(p.decision==='verified') verified=true;
                if(p.decision==='amend' && (p.entries[0].reason!=='DEV_TEST correction'||p.entries[0].hold!=='DEV_TEST hold')) throw Error('Missing correction reason');
                data={count:1};break;
            case 'preview_entry':
                data={ready:true,digest:'entry',rows:people.map(a=>({candidate_id:a.candidate_id,changed:!recorded,
                    recorded:recorded?{revision:1,status:a.candidate_id===2?'blocked':'eligible'}:null,
                    decision:{status:a.candidate_id===2?'blocked':'eligible',checks:[{item:13,reason:a.candidate_id===2?'FEE_NOT_CLEARED':'FEE_CLEARED'}]}}))};break;
            case 'record_entry':
                if(p.digest!=='entry'||p.id!==77) throw Error('Bad evidence');
                recorded=true;data={written:2};break;
            case 'preview_paper':
                if(p.scope.technology_id!==3 || p.scope.session_id!==4 || p.scope.subject_id!==5) throw Error('Wrong scope');
                binding.sitting=p.scope.sitting;
                binding.cycle={...binding.cycle,...p.scope};
                data={binding,people,digest:'preview'};break;
            case 'submit_paper':
                if(p.digest!=='preview'||p.admissions.join(',')!=='2') throw Error('Wrong enrollment');
                paper={...paper,created_by:3,state:'pending',binding:{...binding,roster:[people[1]]}};
                data={id:77};break;
            case 'review_paper':
                if(p.digest!=='snapshot'||p.id!==77||!p.reason) throw Error('Stale roster');
                paper.state=p.decision;paper.reason=p.reason;data={id:77};break;
            case 'pilots': data=[pilot];break;
            case 'request_pilot': data={id:11};break;
            case 'decide_pilot':
                if(p.id!==11 || p.digest!=='fixture' || !p.reason) throw Error('Bad decision');
                pilot.phase=p.decision==='approved'?'active':p.decision;
                data={id:11};break;
            case 'run_pilot':data={...pilot.snapshot.summary,changed:1,subjects:1,programs:1,details:[]};break;
            case 'impact_job': data=window.impactJob || null; break;
            case 'queue_impact':
                if (p.scope.session_id!==4) throw Error('Missing comparison session');
                data=window.impactJob={id:7,state:'queued',scope:p.scope,version:p.id,processed:0,revision:0,updated:'2026-12-01 10:00:00'};
                break;
            case 'cancel_impact':
            case 'advance_impact': {
                const job=window.impactJob;
                if(p.id!==job.id || p.revision!==job.revision) throw Error('Incorrect job identity');
                job.revision++;
                job.state=p.action==='cancel_impact'?'cancelled':job.revision===1?'checking':'complete';
                if(job.state!=='cancelled') job.processed=1500;
                if(job.state==='complete') job.summary={total:1500,compared:1500,changed:0,students:0,subjects:0,
                    programs:0,before:1500,after:1500,gained:0,lost:0,grades:0,excluded:{}};
                data=job;
                break;
            }
            case 'impact':
                if(p.scope.session_id!==4 || p.scope.starts_on!=='2026-01-01') throw Error('Bad session');
                data={total:26,compared:1,before:1,after:0,gained:0,lost:1,grades:1,changed:1,
                    students:1,subjects:1,programs:1,excluded:{Absent:25},details:[
                        {roll:'DEV_TEST_1',subject:'Math',subject_id:5,version:'V1',before:['pass','D','40.00'],after:['fail','F','35.00'],minima:[]},
                        ...Array.from({length:25},(_,i)=>({roll:'DEV_TEST_X'+i,subject:'Math',subject_id:5,reason:'Absent'}))]};
                if(window.largeImpact) {
                    const view=p.view||{page:0};
                    if(p.view && view.snapshot!=='stable') throw Error('Missing snapshot');
                    const matches=Array.from({length:53},(_,i)=>({...data.details[1],roll:'ROW_'+i}))
                        .filter(d=>(!view.term||d.roll.includes(view.term))&&(!view.kind||view.kind==='excluded'));
                    data={...data,total:53,compared:0,changed:0,before:0,lost:0,grades:0,excluded:{Absent:53},
                        details:matches.slice(view.page*50,view.page*50+50),
                        paging:{snapshot:window.staleImpact?'changed':'stable',matched:matches.length,size:50,page:view.page}};
                }
                if(p.scope.subject_id===5) data.pilot={digest:'fixture',label:'DEV_TEST_EXAM v1',ends_before:'2027-01-01'};
                break;
            case 'check_assignment':
            case 'plan_assignment':
                if(plan.rows.length) return Response.json({success:false,message:'Same scope overlaps'});
                data={...p.scope,...plan.versions[0],id:7,ends_before:'2027-01-01'};
                if(p.action==='plan_assignment') plan.rows.push(data);
                break;
            case 'resolve_assignment': data=plan.rows[0] || null;break;
            case 'withdraw_assignment': plan.rows=plan.rows.filter(r=>r.id!==p.id);data=true;break;
            case 'dashboard': data=rows.slice(0,1);break;
            case 'draft':
                data={id:1,code:p.code,version_no:1,author_id:1,state:'draft',definition_json:JSON.stringify(p.policy),digest:'test'};
                rows.unshift(data);break;
            case 'simulate': data=await window.scoreSample(p.policy,p.examples);break;
            case 'version': data={version:row,history:rows};break;
            case 'submit':
                row.state='submitted';
                row.review_digest='review';
                row.simulation_json=JSON.stringify(await window.scoreSample(JSON.parse(row.definition_json),p.examples));
                data=row;break;
            case 'review': row.state=p.decision; row.reason=p.reason;data=row;break;
            default: throw Error('Unexpected action');
            }
            return Response.json({success:true,data});
        };
    },{rows,large});
    if (scope) await page.locator('#academic-policies').evaluate((root,data)=>Object.assign(root.dataset,data),scope);
    // Replace the module as the SPA does while retaining the isolated API fixtures.
    await page.evaluate(source=>{
        const template=document.querySelector('#academic-policies').cloneNode(true);
        window.loadModule=url=>{
            const root=template.cloneNode(true);
            root.dataset.workspace=new URL(url,location.href).searchParams.get('workspace') || 'policies';
            root.dataset.pages=JSON.stringify({policies:{module:'academic_policies.php'}});
            history.pushState({module:url},'',url);
            document.querySelector('#academic-policies').replaceWith(root);
            const script=document.createElement('script');
            script.textContent=source;
            document.body.appendChild(script);
        };
    },read('js/academic_policies.js').toString());
    await page.addStyleTag({path:'../student_management/assets/css/exam_field_help.css'});
    await page.addScriptTag({path:'../student_management/assets/js/exam_field_help.js'});
    await page.addScriptTag({path:'../student_management/assets/js/academic_policies.js'});
    if (scope) await expect(page.locator('#academic-policies:not([aria-busy])')).toBeVisible();
    else await expect(page.locator(actor===4?'[data-do=teach]':'#ap-list')).toBeVisible();
}
async function checkDashboardPosition(page) {
    const back=page.locator('.sa-page-header #ap-tools [data-do=back]');
    await expect(back).toHaveAccessibleName('Back to policies');
    const button=await back.boundingBox();
    const heading=await page.locator('.sa-page-title').boundingBox();
    const header=await page.locator('.sa-page-header').boundingBox();
    expect(Math.abs(button.y-heading.y)).toBeLessThan(6);
    expect(button.x).toBeGreaterThanOrEqual(heading.x+heading.width);
    expect(Math.abs(button.x+button.width-header.x-header.width)).toBeLessThan(2);
}
for(const width of [320,375,768,1280]){
    test('Changed evidence, permit review and scoped summary '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,3,[],true);
        const click=action=>policyAction(page,action);
        await click('papers');await click('paper');await click('entryhealth');
        const panel=page.locator('#ap-evidence');
        await expect(panel.locator('#entry-health-title')).toBeFocused();
        await expect(panel).toContainText('1 with an outdated decision');
        await expect(panel).toContainText('Fees · 1');
        await expect(panel.getByRole('alert')).toContainText('Check affected permits');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
        await page.evaluate(()=>window.withoutPermits=true);
        await panel.getByText('Refresh summary').click();
        await expect(panel.locator('[data-do=permits]')).toHaveCount(0);
        await expect(panel).not.toContainText('Permits · active');
    });
    test('Teacher window and restricted sheet '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,4,[]);
        const click=action=>policyAction(page,action);
        await click('teach');
        await expect(page.locator('#ap-sheet article')).toHaveCount(1);
        await expect(page.locator('input[data-hold],[data-do=markhistory],[data-do=verified],#ap-auto-draft')).toHaveCount(0);
        await page.locator('[name=sessional]').fill('5');
        await click('draft');
        await expect(page.locator('.ap-status')).toContainText('1 revision saved');
        const req=await page.evaluate(()=>window.teacherRequest);
        expect(req.window).toBe(91);
        expect(req.entries[0].marks.sessional).toBe('5');
        expect(req.entries[0]).not.toHaveProperty('hold');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
        await click('teaching');
        await expect(page.locator('[data-do=teach]')).toBeVisible();
    });
    test('Registrar opens and revokes a marking window '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,3,[],true);
        const click=action=>policyAction(page,action);
        await click('papers');await click('paper');await click('window');
        await page.locator('[name=opens]').fill('2030-09-01T08:00');
        await page.locator('[name=closes]').fill('2030-09-02T08:00');
        await click('setWindow');
        await expect(page.locator('.ap-status')).toContainText('window saved');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
        await click('revokeWindow');
        await expect(page.locator('.ap-status')).toContainText('Access revoked');
    });
    test('Policy refresh after save '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await page.route('http://localhost/**',route=>route.fulfill({contentType:'text/html',body:'<main></main>'}));
        await page.goto('http://localhost/DEV_TEST_policy');
        const load=(rows=[])=>mount(page,1,rows,false,{institution:'10',session:'7'});
        await load();
        await policyAction(page,'setup');
        await page.click('.ap-steps [data-id="2"]');
        await load();
        await expect(page.locator('#ap-setup-title')).toContainText('3 of 3');
        await page.click('[data-do=back]');
        await policyAction(page,'new');
        await page.fill('[name=code]','DEV_TEST_REFRESH');
        await page.click('.ap-steps [data-id="4"]');
        await page.locator('[name=sample]').first().fill('52');
        await load();
        await expect(page.locator('[name=sample]').first()).toHaveValue('52');
        await page.click('[data-do=save]');
        await expect(page.locator('#ap-examples')).toBeVisible();
        await load(await page.evaluate(()=>window.rows));
        await expect(page.locator('#ap-examples')).toBeVisible();
        await page.click('[data-do=back]');
        await expect(page.locator('#ap-list')).toBeVisible();
        await expect(page.locator('[data-do=resume]')).toHaveCount(0);
    });
    test('Recover unfinished policy '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await page.route('http://localhost/**',route=>route.fulfill({contentType:'text/html',body:'<main></main>'}));
        await page.goto('http://localhost/DEV_TEST_policy');
        const load=(institution='10',session='7',actor=1)=>mount(page,actor,[],false,{institution,session});
        await load();
        await policyAction(page,'new');
        await page.fill('[name=code]','DEV_TEST_RECOVER');
        await page.fill('[name=pass]','45');
        const step=n=>page.click('.ap-steps [data-id="'+n+'"]');
        await step(1);
        await page.click('[data-do=component]');
        await page.locator('[name=key]').last().fill('lab');
        await step(2);
        await page.click('[data-do=grade]');
        await page.locator('.ap-grade [name=label]').last().fill('A++');
        await page.reload();
        await load();
        await expect(page.locator('#ap-draft-title')).toContainText('Step 3');
        await expect(page.locator('.ap-grade [name=label]').last()).toHaveValue('A++');
        await expect(page.locator('.ap-grade [name=from]').nth(1)).toHaveValue('45');
        await expect(page.locator('[name=key]').last()).toHaveValue('lab');
        await step(3);
        await page.fill('[name=attendance]','75');
        await page.check('#ap-waive-attendance');
        await page.click('[data-do=addfee]');
        await page.selectOption('[name=item]','13');
        await page.click('[data-do=addblock]');
        await page.click('[data-do=addgroup]');
        await page.locator('[name=fact]').last().selectOption('late');
        await page.locator('[name=threshold]').last().fill('3');
        for(const args of [['11'],['10','8'],['10','7',2]]) {
            await load(...args);
            await expect(page.locator('#ap-list')).toBeVisible();
            await expect(page.locator('[data-do=resume]')).toHaveCount(0);
        }
        await load();
        await expect(page.locator('#ap-draft-title')).toContainText('Step 4');
        await expect(page.locator('#ap-waive-attendance')).toBeChecked();
        await expect(page.locator('[name=item]')).toHaveValue('13');
        await expect(page.locator('[name=threshold]').last()).toHaveValue('3');
        await page.click('[data-do=back]');
        await page.click('[data-do=resume]');
        await expect(page.locator('[name=code]')).toHaveValue('DEV_TEST_RECOVER');
        await page.click('[data-do=cancelDraft]');
        await expect(page.locator('#ap-list')).toBeVisible();
        await load();
        await expect(page.locator('[data-do=resume]')).toHaveCount(0);
        await policyAction(page,'assignments');
        await page.selectOption('#ap-program','3');
        await page.selectOption('#ap-subject','5');
        await load();
        await expect(page.locator('#ap-subject')).toHaveValue('5');
    });
    test('Practical policy preview recovery '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,1,[]);
        await policyAction(page,'new');
        await page.selectOption('#ap-preset',{label:'Practical (40%) + Theory (60%)'});
        await page.fill('[name=pass]','45');
        const step=id=>page.click('.ap-steps [data-id="'+id+'"]');
        await step(4);
        const samples=page.locator('[name=sample]');
        await samples.first().fill('150');
        await samples.last().fill('50');
        await page.click('[data-do=trial]');
        await expect(samples.first()).toBeFocused();
        await expect(page.locator('#ap-draft-title')).toContainText('Step 5');
        await expect(page.locator('#ap-field-error')).toContainText('0 to 100');
        await samples.first().fill('40');
        await page.click('[data-do=trial]');
        await expect(page.locator('#ap-trial-result')).toContainText('Final 46.00%');
        await step(2);
        const floor=page.locator('.ap-grade [name=from]').nth(1);
        await expect(floor).toHaveValue('45');
        await floor.fill('40');
        await step(4);
        await page.click('[data-do=save]');
        await expect(floor).toBeFocused();
        await expect(page.locator('#ap-field-error')).toContainText('pass mark of 45%');
        await expect(page.locator('#ap-draft-title')).toContainText('Step 3');
        await floor.fill('45');
        await step(4);
        await expect(samples.first()).toHaveValue('40');
        await page.click('[data-do=trial]');
        await expect(page.locator('#ap-trial-result')).toContainText('Final 46.00%');
    });
    test('Field help follows policy and dynamic eligibility controls '+width,async({page})=>{
        await page.setViewportSize({width,height:710});
        await mount(page,1,[]);
        await page.fill('#ap-search','TEST');
        await page.selectOption('#ap-state','submitted');
        await expect(page.locator('#ap-search')).toHaveValue('TEST');
        await expect(page.locator('#ap-state')).toHaveValue('submitted');
        await expect(page.locator('#academic-policies .exam-guide-icon')).toHaveCount(0);
        await policyAction(page,'new');
        const missing=()=>page.locator('#academic-policies :is(input:not([type=hidden]),select,textarea):not([aria-describedby*="exam-guide-"])');
        await expect(missing()).toHaveCount(0);
        const help=page.getByRole('button',{name:'Help for Pass mark (%)',exact:true});
        await help.hover();
        const tip=page.getByRole('tooltip');
        await expect(tip).toContainText('Component minimums');
        await expect(tip).toBeInViewport({ratio:.99});
        await page.keyboard.press('Escape');
        await expect(tip).toHaveCount(0);
        await page.click('.ap-steps [data-id="3"]');
        await page.fill('[name=attendance]','75');
        await page.click('[data-do=addfee]');
        await page.click('[data-do=addblock]');
        await expect(missing()).toHaveCount(0);
        const toggle=page.locator('#ap-waive-attendance');
        const icon=toggle.locator('..').locator('.exam-guide-icon');
        await icon.click();
        await expect(toggle).not.toBeChecked();
        await expect(tip).toContainText('reviewed exception');
        await expect(page.locator('[name=attendance]')).toHaveValue('75');
        await page.keyboard.press('Escape');
        await icon.focus();
        await page.keyboard.press('Enter');
        await expect(tip).toBeVisible();
        await page.keyboard.press('Tab');
        await expect(tip).toHaveCount(0);
    });
    test('Eligibility section layout '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,1,[]);
        await policyAction(page,'new');
        await page.click('.ap-steps [data-id="3"]');
        const rules=page.locator('.ap-entry-rules');
        await expect(rules.locator('h4')).toHaveText(['Attendance','Required fees','Additional entry blocks']);
        const fits=async()=>expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await fits();
        if(process.env.POLICY_SHOTS) await rules.screenshot({path:'screenshots/eligibility-'+width+'.png'});
        await rules.locator('[name=attendance]').fill('75');
        await rules.locator('#ap-waive-attendance').check();
        await rules.locator('[data-do=addfee]').click();
        await rules.locator('[name=item]').selectOption('13');
        await rules.locator('[data-do=addblock]').click();
        await rules.locator('[name=reasonLabel]').fill('Attendance check');
        await fits();
        await page.click('.ap-steps [data-id="4"]');
        await page.click('.ap-steps [data-id="3"]');
        await expect(rules.locator('[name=item]')).toHaveValue('13');
        await expect(rules.locator('[name=reasonLabel]')).toHaveValue('Attendance check');
        await rules.locator('[data-do=removeblock]').click();
        await rules.locator('[data-do=removefee]').click();
        await expect(rules.locator('.ap-block,.ap-fee')).toHaveCount(0);
        await fits();
    });
    test('Promotion field spacing '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,1,[]);
        await policyAction(page,'new');
        await page.click('.ap-steps [data-id="2"]');
        const field=page.locator('[name=allowed_failures]');
        const add=page.locator('[data-do=addSubject]');
        const gap=async()=>{
            await field.focus();
            expect(await field.evaluate(input=>
                document.querySelector('[data-do=addSubject]').getBoundingClientRect().top -
                input.getBoundingClientRect().bottom
            )).toBeGreaterThanOrEqual(12);
        };
        await gap();
        await add.click();
        await expect(page.locator('.ap-required select')).toBeVisible();
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await page.click('[data-do=removeSubject]');
        await gap();
    });
    test('Scoring Policies create shortcut '+width,async({page})=>{
        await page.setViewportSize({width,height:800});
        const rows=width===1280 ? JSON.parse(execute(`
            $db=new PDO('sqlite::memory:');
            $db->exec('CREATE TABLE DEV_TEST_policies(institution_id INTEGER,id INTEGER,code TEXT,state TEXT,version_no INTEGER)');
            $db->prepare('INSERT INTO DEV_TEST_policies VALUES(?,?,?,?,?)')->execute([1,7,'DEV_TEST_EXISTING','submitted',1]);
            $q=$db->prepare('SELECT id,code,state,version_no FROM DEV_TEST_policies WHERE institution_id=?');
            $q->execute([1]);
            echo json_encode($q->fetchAll(PDO::FETCH_ASSOC));
        `)) : [];
        await mount(page,1,rows);
        await expect(page.locator('#ap-list')).toContainText(rows.length?'DEV_TEST_EXISTING':'Choose Create policy');
        const create=page.locator('#ap-tools [data-do=refreshRegister] + [data-do=new]');
        await expect(create).toHaveAccessibleName('Create policy');
        await expect(create.locator('.fa-plus')).toBeVisible();
        await expect(page.locator('#ap-tool-toggle')).toHaveCount(0);
        await page.click('[data-do=refreshRegister]');
        await expect(create).toBeInViewport();
        await create.click();
        await expect(page.locator('#ap-draft-guide')).toBeVisible();
        await expect(page.locator('[name=code]')).toBeVisible();
    });
    test('Policy actions dropdown '+width,async({page})=>{
        await page.setViewportSize({width,height:560});
        await mount(page,1,[]);
        await page.addStyleTag({content:'body {padding: 80px 12px 12px;}'});
        await expect(page.locator('.ap-body .ap-stats')).toHaveCount(0);
        await expect(page.getByRole('heading',{name:'Policy register'})).toBeVisible();
        await expect(page.locator('#ap-tool-toggle')).toHaveCount(0);
        await page.evaluate(()=>window.loadModule('academic_policies.php?workspace=overview'));
        const toggle=page.locator('#ap-tool-toggle'), menu=page.locator('#ap-tool-list');
        await toggle.click();
        await expect(menu).toBeInViewport({ratio:0.99});
        await expect(menu.locator('button').first()).toHaveAccessibleName('Exam setup');
        await expect(menu.locator('b')).toHaveText(['1','2','3','4']);
        expect(await menu.locator('button').evaluateAll(buttons=>buttons.map(b=>b.dataset.do)))
            .toEqual(['setup','new','reviewQueue','assignments']);
        await expect(menu.getByText('Optional tools')).toHaveCount(0);
        expect(await menu.evaluate(el=>el.scrollWidth<=el.clientWidth)).toBeTruthy();
        await expect(menu.locator('[data-do=papers]')).toHaveCount(0);
        await page.keyboard.press('Escape');
        await expect(menu).toBeHidden();
        await policyAction(page,'new');
        await expect(page.locator('.sa-page-title')).toContainText('Create policy');
        await checkDashboardPosition(page);
        await page.locator('[data-do=back]').first().click();
        await expect(page.locator('.sa-page-title')).toContainText('Academic Policies');
        await expect(toggle).toHaveCount(0);
    });
    test('Policy actions dropdown for reviewers '+width,async({page})=>{
        await page.setViewportSize({width,height:560});
        await mount(page,2,[{id:7,code:'DEV_TEST_REVIEW',version_no:1,state:'submitted'}]);
        await expect(page.locator('#ap-tools [data-do=new]')).toHaveCount(0);
        await page.fill('#ap-search','OTHER');
        await page.evaluate(()=>window.loadModule('academic_policies.php?workspace=overview'));
        await page.click('#ap-tool-toggle');
        const menu=page.locator('#ap-tool-list');
        await expect(menu.locator('[data-do=new],[data-do=assignments],[data-do=setup]')).toHaveCount(0);
        await expect(menu.locator('[data-do=reviewQueue]')).toContainText('1 awaiting review');
        await menu.locator('[data-do=reviewQueue]').click();
        await expect(page.locator('#ap-state')).toBeFocused();
        await expect(page.locator('#ap-state')).toHaveValue('submitted');
        await expect(page.locator('#ap-list')).toContainText('DEV_TEST_REVIEW');
    });
    test('Guided exam setup and staffing checks '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,3,[]);
        const click=label=>page.getByRole('button',{name:label,exact:true}).click();
        const fits=async()=>expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
        await page.evaluate(()=>window.loadModule('academic_policies.php?workspace=overview'));
        await click('Policy actions');
        await expect(page.locator('#ap-tool-list')).toBeInViewport();
        await expect(page.locator('#ap-tool-list [data-do=papers]')).toContainText('No assignments yet');
        await page.keyboard.press('Escape');
        await expect(page.locator('#ap-tool-list')).toBeHidden();
        await click('Policy actions');
        await click('Exam setup');
        await expect(page.locator('#ap-setup-title')).toBeFocused();
        await checkDashboardPosition(page);
        await expect(page.locator('.ap-body')).toContainText('1 required step needs more independent staff.');
        await click('View staff details');
        const dialog=page.getByRole('dialog');
        await expect(dialog).toContainText('Permit activation · Optional');
        await expect(dialog).toContainText('1 of 2 required steps covered');
        const close=dialog.getByRole('button',{name:'Close staff coverage'});
        const list=dialog.getByRole('region');
        await list.evaluate(el=>{
            const rows=el.querySelector('ul');
            for(let i=0;i<5;i++) rows.append(rows.firstElementChild.cloneNode(true));
        });
        const before=await close.boundingBox();
        await list.evaluate(el=>el.scrollTop=el.scrollHeight);
        expect(await list.evaluate(el=>el.scrollTop>0 && el.scrollWidth<=el.clientWidth)).toBe(true);
        await expect(close).toBeInViewport();
        expect((await close.boundingBox()).y).toBe(before.y);
        await close.click();
        await expect(page.locator('[data-do=coverageDetails]')).toBeFocused();
        await click('View staff details');
        expect(await list.evaluate(el=>el.scrollTop)).toBe(0);
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);
        await fits();
        await page.evaluate(()=>window.staffAdded=true);
        await click('Refresh coverage');
        await expect(page.locator('.ap-body')).toContainText('All required steps have staff coverage.');
        await expect(page.locator('.ap-coverage-summary strong')).toHaveText('2 of 2 covered');
        if(process.env.POLICY_SHOTS) await page.locator('.ap-setup').screenshot({path:'screenshots/setup-guide-'+width+'.png'});
        await click('Policy setup →');
        await expect(page.locator('.ap-steps [aria-current=step]')).toHaveAccessibleName('Step 2 · Policy setup');
        await expect(page.locator('#ap-setup-title')).toContainText('2 of 3');
        await fits();
        await click('Rehearsal →');
        await expect(page.locator('#ap-setup-title')).toContainText('3 of 3');
        await fits();
        await expect(page.locator('.ap-setup [data-module$="workspace=impact"]')).toBeVisible();
        await expect(page.locator('.ap-setup [data-module$="workspace=pilots"]')).toBeVisible();
        await click('Return to policies');
        await expect(page.locator('#ap-list')).toBeVisible();
    });
    test('Release paging and held filter '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,3,[],true);
        for(const action of ['papers','release']) await policyAction(page,action);
        const items=page.locator('#ap-gazette article');
        await expect(items).toHaveCount(50);
        await page.fill('#ap-release-note','DEV_TEST review');
        for (const key of ['changes','reviews']) {
            const section=page.locator('#ap-'+key);
            await expect(section.locator('.ap-row')).toHaveCount(25);
            await section.getByText('Next',{exact:true}).click();
            await section.getByText('Next',{exact:true}).click();
            await expect(section.locator('.ap-row')).toHaveCount(7);
            await expect(section).toContainText('DEV-155');
        }
        await page.locator('[data-do=previewpage]').click();
        await expect(items).toHaveCount(7);
        await items.first().locator('summary').click();
        await expect(items.first()).toContainText('board · 70 / 100');
        await page.selectOption('#ap-release-filter','held');
        await expect(items).toHaveCount(1);
        await expect(page.locator('#ap-release-count')).toContainText('1 matching · 57 total');
        await expect(page.locator('#ap-release-note')).toHaveValue('DEV_TEST review');
        await expect(page.locator('[data-do=previewpage]')).toHaveCount(0);
    });
    test('Private draft in flight and revision conflict '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,3,[],true);
        for(const action of ['papers','paper','marks']) await policyAction(page,action);
        await page.evaluate(()=>{window.autoReceipts=[];window.delayDraft=true;});
        const toggle=page.locator('#ap-auto-draft'), field=page.locator('[name=sessional]').first();
        await expect(toggle).not.toBeChecked();
        await toggle.check();
        await field.fill('45');
        await page.waitForFunction(()=>!!window.finishDraft);
        await field.fill('46');
        await page.evaluate(()=>{window.delayDraft=false;window.finishDraft();});
        await expect(page.locator('#ap-draft-state')).toContainText('Drafts saved');
        await expect(field).toHaveValue('46');
        await expect(page.locator('#ap-full-progress')).toContainText('1 draft');
        expect(await page.evaluate(()=>window.autoReceipts.map(([e])=>[e.marks.sessional,e.revision,e.digest]))).toEqual([['45',0,''],['46',1,'digest-1']]);
        await page.evaluate(()=>window.autoConflict=true);
        await field.fill('47');
        await expect(page.locator('#ap-draft-state')).toContainText('Autosave stopped. Your edits are unsaved.');
        await expect(page.locator('[data-toast-message]').last()).toContainText('The mark sheet changed.');
        await expect(toggle).not.toBeChecked();
        await expect(field).toHaveValue('47');
        await expect(page.locator('#academic-policies')).toHaveAttribute('data-unsaved','1');
    });
    test('A05 explains rounded failures before and after submission '+width,async({page})=>{
        await page.setViewportSize({width,height:800});
        const policy=JSON.parse(execute("require '../includes/ExamPolicyService.php';require '../includes/ExamPolicyReadinessService.php';"+
            "echo json_encode(ExamPolicyReadinessService::scoringDraft(ExamPolicyService::getPresets()['sessional_board_20_80']));"));
        policy.components=[{key:'written',max:100,weight_bps:10000}];
        policy.grace.limit=0;
        await mount(page,1,[{id:1,version_no:1,state:'draft',author_id:1,code:'DEV_TEST_ROUND',definition_json:JSON.stringify(policy)}]);
        await page.locator('[data-do=open]').click();
        const field=page.locator('[name=written]');
        const preview=page.locator('#ap-results');
        await field.fill('40');
        await page.locator('[data-do=preview]').click();
        await expect(preview).toContainText('Example 1 · pass');
        await expect(preview).not.toContainText('rounded');
        await field.fill('39.995');
        await page.locator('[data-do=preview]').click();
        await expect(preview).toContainText('Final 40.00%');
        await expect(preview).toContainText('Example 1 · fail');
        await expect(preview).toContainText('The displayed percentage is rounded.');
        await page.locator('[data-do=submit]').click();
        await expect(page.getByText('Submitted examples',{exact:true})).toBeVisible();
        await expect(page.getByText(/The exact score is below/)).toBeVisible();
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
    });
    test('A05 discloses a grace award smaller than display precision '+width,async({page})=>{
        await page.setViewportSize({width,height:800});
        const policy=JSON.parse(execute("require '../includes/ExamPolicyService.php';require '../includes/ExamPolicyReadinessService.php';"+
            "echo json_encode(ExamPolicyReadinessService::scoringDraft(ExamPolicyService::getPresets()['sessional_board_20_80']));"));
        policy.components=[{key:'written',max:100,weight_bps:10000}];
        policy.grace.limit=1;
        await mount(page,1,[{id:1,version_no:1,state:'draft',author_id:1,code:'DEV_TEST_GRACE',definition_json:JSON.stringify(policy)}]);
        await page.locator('[data-do=open]').click();
        await page.locator('[name=written]').fill('39.999');
        await page.locator('[data-do=preview]').click();
        await expect(page.locator('#ap-results')).toContainText('Grace under 0.005 percentage points');
        await expect(page.locator('#ap-results')).not.toContainText('below the');
    });
    test('Compare revisions before approval '+width,async({page})=>{
        await page.setViewportSize({width,height:800});
        const policy={pass_pct:'50',grace:{limit:0},components:[{key:'exam',weight_bps:10000,max:100}],grades:[{label:'Pass',from:'50'}]};
        const revision=(id,state,definition)=>({id,version_no:id,state,author_id:1,code:'DEV_TEST_REVIEW',definition_json:JSON.stringify(definition)});
        const versions=[revision(3,'submitted',policy),revision(2,'rejected',policy),
            revision(1,'approved',{...policy,pass_pct:'40',grades:[{label:'<b>Test</b>',from:'40'}]})];
        const rows=JSON.parse(execute(`
            $db=new PDO('sqlite::memory:');
            $db->exec('CREATE TABLE DEV_TEST_versions(institution_id INTEGER,version_no INTEGER,record TEXT)');
            $insert=$db->prepare('INSERT INTO DEV_TEST_versions VALUES(?,?,?)');
            foreach(json_decode(stream_get_contents(STDIN),true) as $row){
                $insert->execute([1,$row['version_no'],json_encode($row)]);
            }
            $query=$db->prepare('SELECT record FROM DEV_TEST_versions WHERE institution_id=? ORDER BY version_no DESC');
            $query->execute([1]);
            echo json_encode(array_map('json_decode',$query->fetchAll(PDO::FETCH_COLUMN)));
        `,JSON.stringify(versions)));
        await mount(page,2,rows);
        await page.selectOption('#ap-state','submitted');
        await expect(page.locator('#ap-register-heading')).toHaveText('Review & approval');
        await expect(page.locator('#ap-list [data-do=open]')).toHaveText('Review policy');
        await page.locator('[data-do=open]').click();
        const result=page.locator('#ap-diff-result');
        await expect(result).toContainText('Version 1 (Approved)');
        await expect(result).toContainText('40%');
        await expect(result).toContainText('50%');
        await expect(result).toContainText('<b>Test</b>');
        await expect(result.locator('b')).toHaveCount(0);
        await expect(page.locator('[data-do=approved]')).toBeVisible();
        await expect(page.locator('.sa-page-title')).toContainText('Policy approval');
        await expect(page.locator('.ap-decision footer [data-do=rejected]')).toBeVisible();
        await page.locator('#ap-version-guide .ap-jump').getByText('Decision',{exact:true}).click();
        await expect(page.locator('.ap-decision textarea')).toBeFocused();
        if(process.env.POLICY_SHOTS) await page.locator('.ap-detail').screenshot({path:'screenshots/approval-'+width+'.png'});
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth)).toBeTruthy();
        await page.locator('#ap-reference').selectOption('2');
        await expect(result).not.toContainText('40%');
        await page.locator('[data-do=revision-diff]').click();
        await expect(result).toContainText('No definition changes.');
    });
    test('Legacy review and fee mapping '+width,async({page})=>{
        await page.setViewportSize({width,height:800});
        await mount(page,1,[],false,{workspace:'legacy'});
        const click=action=>policyAction(page,action);
        await click('legacyrows');
        await page.locator('.ap-mark summary').click();
        await expect(page.getByText('Unverified historical evidence')).toBeVisible();
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await click('legacy');
        await click('inspectlegacy');
        await page.selectOption('#ap-target-program','3');
        await page.selectOption('#ap-target-session','4');
        await page.selectOption('[data-source-fee]','13');
        await click('maplegacy');
        await expect(page.locator('#ap-conversion-review')).toContainText('First installment');
        await page.getByText('← Previous',{exact:true}).click();
        await page.selectOption('#ap-target-session','0');
        await expect(page.locator('[data-do=convertlegacy]')).toBeHidden();
        await page.selectOption('#ap-target-session','4');
        await click('maplegacy');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await page.getByText('Create draft →',{exact:true}).click();
        await click('convertlegacy');
        await expect(page.locator('.ap-detail')).toContainText('LEGACY_7');
    });
    test('Student transcript layout '+width,async({page})=>{
        const result={name:'DEV_TEST',roll_number:'DEV_TEST_1',program:'Software',session:'2026',cycle:'Term',term:'First',
            type:'final',sitting:'MAIN',policy:'DEV_TEST v1',publication_revision:3,released_utc:'2026-12-17 09:00',
            cycle_gpa:{value:'3.80',maximum:'4',credits:21},marks:{board:'90',practical:'45',oral:'18'},subject:'DEV_TEST <b>Math</b> '+ 'x'.repeat(70),components:[{key:'board',max:100,weight_bps:5000},{key:'practical',max:50,weight_bps:3000},{key:'oral',max:20,weight_bps:2000}],
            score:{status:'pass',final_percentage:'90.00',grade:'A',grace_awarded:0,failed_minima:[]}};
        const view=execute('$released=json_decode(stream_get_contents(STDIN),true); require "../student_management/views/performance/published_exams.php";',JSON.stringify([result]));
        await page.setViewportSize({width,height:800});
        await page.setContent('<main class="container"><div class="row">'+view+'</div></main>');
        await page.addStyleTag({path:'../student_management/assets/vendors/bootstrap/css/bootstrap.min.css'});
        await page.emulateMedia({media:'print'});
        await expect(page.locator('article strong.d-print-block')).toHaveText('DEV_TEST');
        const printed=page.locator('article div.d-print-block');
        await expect(printed).toBeVisible();
        await expect(printed).toContainText('90 / 100');
        await expect(printed).toContainText('45 / 50');
        await expect(printed).toContainText('18 / 20');
        await page.emulateMedia({media:'screen'});
        await expect(printed).toBeHidden();
        await page.locator('summary').click();
        await expect(page.locator('article details')).toContainText('90 / 100');
        await expect(page.locator('article b')).toHaveCount(0);
        await expect(page.locator('article')).toContainText('Release 3');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    });
    test('Request and independently review roster additions '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,3,[],true);
        const click=action=>policyAction(page,action);
        await click('papers');
        await click('paper');
        await click('additions');
        await page.selectOption('#ap-extra','400');
        await page.fill('#ap-extra-note','DEV_TEST late enrollment');
        await click('requestExtra');
        await expect(page.locator('.ap-status')).toContainText('independent review');
        await click('additions');
        await expect(page.locator('[data-do=reviewExtra]')).toHaveCount(1);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await click('reviewExtra');
        await page.fill('#ap-extra-note','DEV_TEST verified');
        await click('approveExtra');
        await expect(page.locator('#ap-people')).toContainText('DEV-600');
        await expect(page.locator('#ap-people')).not.toContainText('DEV-400');
    });
    test('Mark edits across pages and search '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,3,[],true);
        const click=action=>policyAction(page,action);
        await click('papers');
        await click('paper');
        await click('marks');
        await expect(page.locator('#ap-sheet article')).toHaveCount(50);
        await page.click('#ap-sheet .ap-jump [data-id="1"]');
        await expect(page.locator('#ap-sheet .ap-mark-list')).toBeFocused();
        await expect(page.locator('#ap-sheet article').first()).toContainText('CIT-2');
        await expect(page.locator('#ap-sheet article').nth(1)).toContainText('CIT-10');
        const first=page.locator('[name=sessional]').first();
        const paste=text=>first.evaluate((el,value)=>{
            const clipboardData=new DataTransfer();
            clipboardData.setData('text/plain',value);
            el.dispatchEvent(new ClipboardEvent('paste',{clipboardData,bubbles:true,cancelable:true}));
        },text);
        await paste('25\n999999');
        await expect(page.locator('[data-toast-message]').last()).toContainText('Row 2');
        await expect(first).toHaveValue('');
        await paste('25\t20');
        await expect(page.locator('[data-toast-message]').last()).toContainText('locked');
        await expect(first).toHaveValue('');
        await paste('0\r\n');
        await expect(first).toHaveValue('0');
        await first.press('Enter');
        await expect(page.locator('[name=sessional]').nth(1)).toBeFocused();
        await page.keyboard.press('ArrowUp');
        await expect(first).toBeFocused();
        await page.locator('[name=sessional]').first().fill('0');
        await click('markpage');
        await expect(page.locator('#ap-sheet article')).toHaveCount(7);
        await page.locator('[name=sessional]').last().fill('40');
        await page.fill('#ap-find','CIT-10');
        await expect(page.locator('#ap-filter-progress')).toHaveText('Search results · 1 candidate · 1 unmarked');
        await expect(page.locator('#ap-selected')).toHaveText('1 shown · 2 selected');
        await expect(page.locator('[name=sessional]').first()).toHaveValue('0');
        await click('draft');
        await expect(page.locator('.ap-status')).toContainText('2 revisions saved');
        await expect(page.locator('#ap-find')).toHaveValue('CIT-10');
        expect(await page.evaluate(()=>window.savedMarks.map(e=>[e.candidate_id,e.marks.sessional]))).toEqual([[10,'0'],[155,'40']]);
    });
    test('Calendar header actions '+width,async({page})=>{
        await page.setViewportSize({width,height:710});
        await mount(page,3,[],false,{workspace:'calendar',session:'4'});
        const header=page.locator('.sa-page-header');
        const refresh=header.getByRole('button',{name:'Refresh'});
        const register=header.getByRole('button',{name:'Register paper'});
        await expect(page.locator('.ap-body [data-do=newpaper],.ap-body [data-do=papers]')).toHaveCount(0);
        const title=await header.locator('.sa-page-title').boundingBox();
        const area=await header.boundingBox();
        const end=await register.boundingBox();
        expect(Math.abs(end.x+end.width-area.x-area.width)).toBeLessThan(2);
        expect(Math.abs(end.y-title.y)).toBeLessThan(6);
        await refresh.click();
        await register.click();
        await expect(page.locator('#ap-cycle')).toBeVisible();
        await expect(refresh).toHaveCount(0);
        await header.locator('[data-do=papers]').click();
        await expect(register).toBeVisible();
        await mount(page,3,[],false,{workspace:'calendar',session:'4',register:'0'});
        await expect(register).toHaveCount(0);
        await expect(refresh).toBeVisible();
    });
    test('Register paper help by touch '+width,async({browser})=>{
        const page=await browser.newPage({hasTouch:true,viewport:{width,height:640}});
        try {
            await mount(page,3,[],false,{workspace:'calendar',session:'4'});
            await policyAction(page,'newpaper');
            await page.locator('#ap-advanced-dates summary').tap();
            await page.getByRole('button',{name:'Help for Apply policy as of'}).tap();
            await expect(page.getByRole('tooltip')).toContainText('on or after the evidence cutoff');
            await page.locator('#ap-cycle h3').tap();
            await expect(page.getByRole('tooltip')).toHaveCount(0);
        } finally { await page.close(); }
    });
    test('Register paper field guides '+width,async({page})=>{
        await page.setViewportSize({width,height:650});
        await mount(page,3,[],false,{workspace:'calendar',session:'4'});
        await policyAction(page,'newpaper');
        await page.click('#ap-advanced-dates summary');
        const fields=page.locator('#ap-cycle .ap-paper-field');
        await expect(fields).toHaveCount(13);
        await expect(page.locator('#ap-session')).toBeDisabled();
        for(const field of await fields.all()){
            const button=field.getByRole('button');
            const tip=field.locator('[role=tooltip]');
            const control=field.locator('input,select');
            await expect(control).toHaveAccessibleName(await field.locator('label').textContent());
            const notes=await field.locator('small[id$="-note"]').allTextContents();
            await expect(control).toHaveAccessibleDescription([await tip.textContent(),...notes].filter(Boolean).join(' '));
            await button.hover();
            await expect(tip).toBeInViewport({ratio:0.99});
            await expect(page.getByRole('tooltip')).toHaveCount(1);
            await page.keyboard.press('Escape');
            await expect(tip).toBeHidden();
        }
        await page.locator('[name=term]').focus();
        await page.keyboard.press('Tab');
        await expect(page.getByRole('tooltip')).toContainText('exam category');
        await page.keyboard.press('Tab');
        await expect(page.getByRole('tooltip')).toHaveCount(0);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    });
    test('Paper registration and roster freeze '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,3,[]);
        const click=action=>policyAction(page,action);
        await click('papers');
        await click('paper');
        await page.fill('#ap-reason','DEV_TEST checked');
        await click('freezepaper');
        await expect(page.getByText('Roster #77 · frozen')).toBeVisible();
        await click('papers');
        await click('release');
        await page.selectOption('#ap-release-filter','held');
        await expect(page.locator('#ap-gazette article')).toHaveCount(1);
        await page.locator('#ap-gazette summary').click();
        await expect(page.locator('#ap-gazette')).toContainText('Hidden from the student');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await page.fill('#ap-release-note','DEV_TEST check');
        await click('publishrelease');
        await expect(page.getByText(/Release 1 · published/)).toBeVisible();
        await click('papers');
        await click('gazette');
        await page.selectOption('#ap-paper-scope','77');
        await expect(page.locator('#ap-published')).toBeHidden();
        await click('showgazette');
        await expect(page.locator('#ap-published')).toContainText('held');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        const download=page.waitForEvent('download');
        await click('downloadgazette');
        expect((await download).suggestedFilename()).toBe('gazette-8-release-9-paper-77.csv');
        await click('papers');
        await click('progression');
        await page.locator('[data-advice] summary').click();
        await expect(page.locator('[data-advice]')).toContainText('RESIT');
        await expect(page.locator('[data-advice]')).toContainText('Cycle GPA · 3.50');
        await page.fill('#ap-find-advice','missing');
        await expect(page.locator('#ap-advice-count')).toContainText('0 candidates');
        await page.fill('#ap-find-advice','sw-14');
        await expect(page.locator('[data-advice]')).toBeVisible();
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await click('papers');
        await click('paper');
        await click('assess');
        await page.selectOption('#ap-entry-status','blocked');
        await expect(page.locator('#ap-entry-rows .ap-row')).toHaveCount(1);
        await expect(page.locator('#ap-entry-rows')).toContainText('fee not cleared');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await click('recordentry');
        await expect(page.getByText('All decisions are up to date.')).toBeVisible();
        await page.locator('[data-do=exceptions][data-id="2"]').click();
        await page.fill('[name=reference]','DEV_TEST reference');
        await page.fill('[name=expires_on]','2026-12-31');
        await page.fill('#ap-exceptions textarea','DEV_TEST support');
        await click('askexception');
        await expect(page.locator('#ap-exceptions')).toContainText('pending');
        await expect(page.locator('[data-do=allowexception]')).toHaveCount(0);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await click('returnentry');
        await click('permits');
        await expect(page.locator('#ap-permits article input').last()).toBeDisabled();
        await page.locator('#ap-permits article input').first().check();
        await page.fill('#ap-permit-search','CIT-2');
        await expect(page.locator('#ap-permit-count')).toHaveText('1 shown · 0 selected');
        await page.fill('#ap-permit-search','');
        await page.locator('#ap-permits article input').first().check();
        await page.fill('#ap-permit-reason','DEV_TEST first issue');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await click('issue');
        await expect(page.locator('#ap-permits article').first()).toContainText('EP-10');
        expect(await page.evaluate(()=>window.printed)).toContain('EP-10');
        expect(await page.evaluate(()=>window.printed)).not.toContain('CIT-2');
        await click('paper');
        await click('marks');
        const imported=page.locator('[data-component][name=board]').first();
        await expect(imported).toHaveValue('75.0000');
        await expect(imported).toHaveJSProperty('readOnly',true);
        await page.locator('[data-component]').first().fill('0');
        await page.locator('#ap-sheet select').first().selectOption('absent');
        await click('draft');
        await expect(page.locator('[data-toast-message]').last()).toContainText('Clear scores');
        await expect(page.locator('[data-component]').first()).toHaveValue('0');
        await page.locator('#ap-sheet select').first().selectOption('marks');
        await page.fill('#ap-find','CIT-2');
        await expect(page.locator('#ap-selected')).toHaveText('1 shown · 1 selected');
        await page.fill('#ap-find','');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await click('draft');
        await expect(page.locator('.ap-status')).toContainText('1 revision saved');
        await click('paper');
        await click('checkmarks');
        await page.locator('[data-do=markhistory]').first().click();
        await expect(page.locator('.ap-trace').first()).toContainText('board 70');
        await page.getByRole('checkbox',{name:'Select CIT-10'}).check();
        await page.fill('#ap-review-note','DEV_TEST reviewed');
        await click('verified');
        await expect(page.locator('.ap-status')).toContainText('1 revision saved');
        await click('paper');
        await click('amendmarks');
        await page.locator('[data-candidate="10"] input[data-hold]').fill('DEV_TEST hold');
        await page.fill('#ap-review-note','DEV_TEST correction');
        await click('amend');
        await expect(page.locator('.ap-status')).toContainText('1 revision saved');
        await click('paper');
        await click('papers');
        await click('newpaper');
        await page.selectOption('#ap-session','4');
        await page.selectOption('#ap-program','3');
        await page.selectOption('#ap-subject','5');
        await page.fill('[name=code]','DEV_TEST');
        await page.fill('[name=term]','Fall');
        for (const key of ['registration_from','registration_until']) await page.fill('[name='+key+']',await page.locator('#academic-policies').getAttribute('data-today'));
        await click('previewpaper');
        await expect(page.locator('.ap-person').first()).toContainText('CIT-2');
        await page.fill('[name=sitting]','RESIT');
        await expect(page.locator('#ap-roster')).toHaveCount(0);
        await click('previewpaper');
        await expect(page.locator('#ap-roster h3')).toContainText('RESIT');
        await page.fill('#ap-person','CIT-2');
        await click('chooseall');
        await page.fill('#ap-person','');
        await expect(page.locator('#ap-total')).toContainText('2 matches · 1 selected');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        if(process.env.POLICY_SHOTS) await page.screenshot({path:'screenshots/policy-roster-'+width+'.png',fullPage:true});
        await click('submitpaper');
        await expect(page.locator('#ap-total')).toContainText('1 registered');
        await expect(page.locator('[data-do=freezepaper]')).toHaveCount(0);
    });
    test('Policy screens and independent pilot review '+width,async({page})=>{
        await page.setViewportSize({width,height:830});
        await mount(page,3,[{id:6,code:'DEV_TEST_ANNUAL_EXAMINATION_2026_SCIENCE',state:'approved',version_no:1,last_approved:1}]);
        const check=async name=>{
            await page.evaluate(()=>document.fonts.ready);
            expect(await page.evaluate(()=>document.documentElement.scrollWidth),name).toBeLessThanOrEqual(width);
            if(process.env.POLICY_SHOTS) await page.screenshot({path:'screenshots/policy-'+name+'-'+width+'.png',fullPage:true});
        };
        await check('dashboard');
        await mount(page,3,[],false,{workspace:'pilots'});
        await expect(page.locator('.ap-pilot .ap-steps')).toHaveCount(0);
        await page.getByText('Rules & history →',{exact:true}).click();
        await expect(page.getByText('Frozen rules and review history')).toBeVisible();
        await page.getByText('Decision →',{exact:true}).click();
        await check('pilot');
        await page.fill('textarea','DEV_TEST accepted');
        await page.click('[data-do=approvepilot]');
        await page.getByText('Rules & history →',{exact:true}).click();
        await page.click('[data-do=runpilot]');
        await expect(page.locator('#ap-report')).toContainText('50.0% → 100.0%');
        await check('report');
        await policyAction(page,'pilots');
        await page.getByText('Rules & history →',{exact:true}).click();
        await page.getByText('Decision →',{exact:true}).click();
        await page.fill('textarea','DEV_TEST stopped');
        await page.click('[data-do=stoppilot]');
        await expect(page.locator('.ap-pilot .ap-chip')).toHaveText('Stopped');
        await mount(page,3,[]);
        await policyAction(page,'assignments');
        await check('assignment');
        await page.click('[data-do=back]');
        await mount(page,1,[],false,{workspace:'impact'});
        await check('impact');
        await page.selectOption('#ap-session','4');
        await page.selectOption('#ap-program','3');
        await page.selectOption('#ap-subject','5');
        await page.getByText('Scenario →',{exact:true}).click();
        await page.click('[data-do=compare]');
        await page.click('[data-do=requestpilot]');
        await expect(page.getByText('Pilot submitted for independent review.')).toBeVisible();
    });
}
for (const width of [1280,375]) {
    test('Resumable impact summary '+width,async({page})=>{
        await page.setViewportSize({width,height:800});
        await mount(page,1,[]);
        const click=action=>policyAction(page,action);
        await mount(page,1,[],false,{workspace:'impact'});
        await page.selectOption('#ap-session','4');
        await page.getByText('Scenario →',{exact:true}).click();
        await click('queueimpact');
        const report=page.locator('#ap-report');
        await expect(report).toContainText('Queued for scoring');
        await click('advanceimpact');
        await expect(report).toContainText('Checking source records');
        await expect(report.locator('.ap-stats')).toHaveCount(0);
        await mount(page,1,[],false,{workspace:'impact'});
        await page.locator('[data-do=myimpact]:visible').first().click();
        await expect(report).toContainText('1500 results processed');
        await click('advanceimpact');
        await expect(report).toContainText('Verified summary at completion');
        await expect(report).toContainText('Recorded passes 1500');
        await expect(report.locator('[data-do=requestpilot]')).toHaveCount(0);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await page.getByText('← Selection',{exact:true}).click();
        await page.selectOption('#ap-session','4');
        await page.getByText('Scenario →',{exact:true}).click();
        await click('queueimpact');
        await click('cancelimpact');
        await expect(report).toContainText('Comparison cancelled');
    });
    test('Large impact reports '+width,async({page})=>{
        await page.setViewportSize({width,height:800});
        await mount(page,1,[]);
        await page.evaluate(()=>{window.largeImpact=true;});
        await mount(page,1,[],false,{workspace:'impact'});
        await page.selectOption('#ap-session','4');
        await page.getByText('Scenario →',{exact:true}).click();
        await page.click('[data-do=compare]');
        const rows=page.locator('#ap-rows');
        await expect(rows).toContainText('1–50 of 53');
        await rows.getByText('Next').click();
        await expect(rows).toContainText('51–53 of 53');
        await rows.getByText('Previous').click();
        await page.selectOption('#ap-kind','excluded');
        await page.fill('#ap-find','ROW_52');
        await page.click('[data-do=filterimpact]');
        await expect(rows).toContainText('ROW_52');
        await expect(rows).toContainText('1–1 of 1');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await page.evaluate(()=>{window.staleImpact=true;});
        await page.click('[data-do=filterimpact]');
        await expect(page.locator('#ap-report')).toContainText('Run the comparison again');
    });
    test('Impact preview filters and invalidation '+width,async({page})=>{
        await page.setViewportSize({width,height:800});
        await mount(page,1,[]);
        await mount(page,1,[],false,{workspace:'impact'});
        await page.selectOption('#ap-session','4');
        await page.getByText('Scenario →',{exact:true}).click();
        await page.click('[data-do=compare]');
        await expect(page.locator('#ap-report')).toContainText('100.0% → 0.0%');
        await page.getByRole('button',{name:'Next'}).click();
        await expect(page.locator('#ap-rows')).toContainText('26–26 of 26');
        await expect(page.locator('#ap-impact [data-pane="0"] .exam-guide-icon,#ap-report .exam-guide-icon')).toHaveCount(0);
        await expect(page.locator('#ap-version')).toHaveAttribute('aria-describedby',/exam-guide/);
        await page.selectOption('#ap-kind','lost');
        await expect(page.locator('#ap-rows')).toContainText('DEV_TEST_1');
        await expect(page.locator('#ap-rows')).not.toContainText('Absent');
        await page.fill('#ap-find','other');
        await expect(page.locator('#ap-rows')).toContainText('No matching results');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await page.getByText('← Scenario',{exact:true}).click();
        await page.selectOption('#ap-version','6');
        await expect(page.locator('#ap-report')).toBeEmpty();
    });
    test('Plan, resolve and withdraw an assignment '+width,async({page})=>{
        await page.setViewportSize({width,height:800});
        await mount(page,1,[]);
        const click=action=>policyAction(page,action);
        const pick=async()=>{
            await page.selectOption('#ap-version','6');
            await expect(page.locator('#ap-subject option')).toHaveCount(1);
            await page.selectOption('#ap-program','3');
            await page.selectOption('#ap-session','4');
            await page.selectOption('#ap-subject','5');
            await expect(page.locator('#ap-start')).toHaveValue('2026-01-01');
        };
        await click('assignments');
        await pick();
        const guide=page.locator('#ap-planner .ap-jump');
        await guide.locator('[data-id="1"]').click();
        await expect(page.locator('#ap-start')).toBeFocused();
        await guide.locator('[data-id="2"]').click();
        await expect(page.locator('[data-do=check]')).toBeFocused();
        await expect(page.locator('#ap-match')).toBeEmpty();
        await expect(page.locator('#ap-start')).toHaveValue('2026-01-01');
        await click('check');
        await expect(page.locator('#ap-match')).toContainText('No conflicts');
        await expect(page.locator('#ap-match')).toContainText('1 Jan 2026');
        await expect(page.locator('.ap-plan-check [data-do=plan]')).toBeVisible();
        if(process.env.POLICY_SHOTS) await page.locator('.ap-planning').screenshot({path:'screenshots/assignment-check-'+width+'.png'});
        await page.fill('#ap-start','2026-02-01');
        await expect(page.locator('#ap-plan-save')).toBeHidden();
        await click('check');
        await click('plan');
        await expect(page.locator('[data-do=withdraw]')).toBeVisible();
        await pick();
        await page.fill('#ap-start','2026-02-01');
        await click('lookup');
        await expect(page.locator('#ap-match')).toContainText('Planned match #7');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await click('check');
        await expect(page.getByText('Same scope overlaps')).toBeVisible();
        await expect(page.locator('#ap-plan-save')).toBeHidden();
        await click('withdraw');
        await expect(page.getByText('No assignments planned.')).toBeVisible();
    });
    test('Guided policy editor '+width,async({page})=>{
        await page.setViewportSize({width,height:820});
        await mount(page,1,[]);
        await policyAction(page,'setup');
        await page.click('.ap-actions [data-do=setup]');
        await page.getByRole('button',{name:'Create policy'}).click();
        await page.fill('[name=code]','DEV_TEST_GUIDED');
        await expect(page.locator('#ap-components')).toBeHidden();
        for (let step=1;step<=4;step++) {
            await page.click('#ap-draft-actions [data-id="'+step+'"]');
            await expect(page.locator('#ap-draft-title')).toContainText('Step '+(step+1));
            await expect(page.locator('.ap-steps [aria-current=step]')).toHaveAttribute('data-id',String(step));
            const editor=page.locator('.ap-policy-editor');
            await expect(editor.locator('#ap-draft-guide')).toBeVisible();
            await expect(editor.locator('[data-draft-page="'+step+'"]:visible').first()).toBeVisible();
            await expect(editor.locator('.ap-draft-footer #ap-draft-actions')).toBeVisible();
            if(step===1 && process.env.POLICY_SHOTS) await editor.screenshot({path:'screenshots/draft-editor-'+width+'.png'});
            expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        }
        await expect(page.locator('#ap-draft-summary')).toContainText('DEV_TEST_GUIDED');
        await page.click('.ap-steps [data-id="0"]');
        await expect(page.locator('[name=code]')).toHaveValue('DEV_TEST_GUIDED');
        await page.click('.ap-steps [data-id="4"]');
        await page.click('[data-do=save]');
        await expect(page.locator('#ap-examples')).toBeVisible();
        await expect(page.locator('.ap-body')).toContainText('calculate a preview to enable submission');
    });
    test('Build and review three-component policy '+width,async({page,context})=>{
        const errors=[];
        page.on('pageerror',e=>errors.push(e.message));
        await page.setViewportSize({width,height:800});
        await mount(page,1,[]);
        const click=action=>policyAction(page,action);
        await click('new');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        if(process.env.POLICY_SHOTS) await page.screenshot({path:'screenshots/policy-builder-'+width+'.png',fullPage:true});
        await page.locator('[name=code]').fill('dev_test_annual');
        await page.getByRole('button',{name:'All fields',exact:true}).click();
        await click('component');
        await page.locator('[name=key]').last().fill('lab');
        await page.locator('[name=weight]').last().fill('20');
        await click('save');
        await expect(page.locator('[data-toast-message]').last()).toContainText('100%');
        await page.locator('[name=weight]').nth(1).fill('60');
        const sources=page.locator('[name=learning]');
        await sources.first().selectOption('8');
        await sources.nth(1).selectOption('8');
        await click('save');
        await expect(page.locator('[data-toast-message]').last()).toContainText('cannot count twice');
        await sources.nth(1).selectOption('');
        await page.locator('[name=minimum]').last().fill('50');
        await page.fill('[name=pool_points]','3');
        await click('save');
        await expect(page.locator('[data-toast-message]').last()).toContainText('cycle budget');
        await page.fill('[name=pool_subjects]','2');
        await page.selectOption('[name=selection_method]','best');
        await page.fill('[name=attempt_cycles]','FINAL, final');
        await click('save');
        await expect(page.locator('[data-toast-message]').last()).toContainText('distinct cycle codes');
        await page.fill('[name=attempt_cycles]','final, resit');
        await expect(page.locator('#ap-attempt-help')).toContainText('Passing results');
        await click('addSubject');
        await page.selectOption('.ap-required select','5');
        await page.check('#ap-gpa');
        await page.fill('[name=minimum_gpa]','2.00');
        const points=page.locator('[name=grade_points]');
        for (const [i,v] of ['0','1','2','3','3.5','4'].entries()) await points.nth(i).fill(v);
        await page.locator('[name=attendance]').fill('75');
        await click('addfee');
        await page.selectOption('[name=item]','13');
        await page.selectOption('[name=mode]','not_overdue');
        await page.check('[name=optional_fee]');
        await click('addblock');
        await page.fill('[name=reasonLabel]','Repeated lateness');
        await page.fill('[name=threshold]','80');
        await click('addgroup');
        if(width<=540) await expect(page.locator('.ap-condition').last()).toHaveCSS('border-left-width','0px');
        await page.locator('[name=logic]').last().selectOption('any');
        await page.locator('[name=fact]').last().selectOption('late');
        await page.locator('[name=comparison]').last().selectOption('gte');
        await page.locator('[name=threshold]').last().fill('2');
        await page.locator('[data-do=addcheck]').first().click();
        await page.locator('[name=fact]').last().selectOption('paid');
        await page.selectOption('[name=feeRef]','13');
        await page.check('[name=negate] >> nth=2');
        await page.locator('[name=sample]').nth(0).fill('80');
        await page.locator('[name=sample]').nth(1).fill('70');
        await page.locator('[name=sample]').nth(2).fill('40');
        await click('trial');
        await expect(page.locator('#ap-trial-result')).toContainText('Below minimum on lab');
        await expect(page.locator('#ap-trial-result .ap-result').first()).toHaveCSS('border-left-width','0px');
        await expect(page.locator('#ap-trial-result')).toContainText('P01 · Below component minimum');
        await expect(page.locator('#ap-trial-result')).toContainText('Review required');
        await expect(page.locator('#ap-trial-result')).toContainText('fee not cleared');
        await expect(page.locator('#ap-trial-result')).toContainText('Repeated lateness · Entry blocked');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        expect(await page.evaluate(()=>window.rows.length)).toBe(0);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
        await click('save');
        await expect(page.locator('[data-toast-message]').last()).toHaveText('Draft saved.');
        await expect(page.locator('#ap-version-guide .ap-score-table tbody tr')).toHaveCount(3);
        await expect(page.locator('#ap-submit')).toBeHidden();
        await expect(page.locator('.ap-version-log [aria-current]')).toContainText('Version 1');
        if(process.env.POLICY_SHOTS) await page.locator('.ap-detail').screenshot({path:'screenshots/policy-details-'+width+'.png'});
        await page.locator('[name=sessional]').fill('80');
        await expect(page.locator('#academic-policies')).toContainText('Weekly quizzes #8');
        await page.locator('[name=board]').fill('70');
        await page.locator('[name=lab]').fill('40');
        await click('preview');
        await expect(page.locator('#ap-results')).toContainText('Below minimum on lab');
        await expect(page.locator('#ap-results .ap-result').first()).toHaveCSS('border-left-width','0px');
        await page.locator('[name=lab]').fill('50');
        await expect(page.locator('#ap-submit')).toBeHidden();
        await click('preview');
        await expect(page.locator('#ap-results')).toContainText('Final 68.00%');
        await click('submit');
        await expect(page.getByText('A different authorized reviewer',{exact:false})).toBeVisible();
        await expect(page.locator('.ap-submitted-examples .ap-result').first()).toHaveCSS('border-left-width','0px');
        await expect(page.locator('[data-do=approved]')).toHaveCount(0);
        const peer=await context.newPage();
        peer.on('pageerror',e=>errors.push(e.message));
        await peer.setViewportSize({width,height:800});
        await mount(peer,2,await page.evaluate(()=>window.rows));
        await expect(peer.locator('[data-do=setup]')).toHaveCount(0);
        await expect(peer.locator('[data-do=new]')).toHaveCount(0);
        await peer.locator('#ap-search').fill('missing');
        await expect(peer.locator('#ap-count')).toHaveText('0 of 1');
        await peer.locator('#ap-search').fill('annual');
        await peer.locator('[data-do=open]').click();
        await expect(peer.getByText('Subject attendance ≥ 75%',{exact:false})).toBeVisible();
        await expect(peer.getByText('No overdue balance',{exact:false})).toBeVisible();
        await expect(peer.locator('p').filter({hasText:'Block when'})).toContainText('AND (Late arrivals at least 2 OR NOT Fee #13');
        await expect(peer.getByText('FINAL → RESIT',{exact:true})).toBeVisible();
        await expect(peer.getByText('Sample official result · FINAL')).toBeVisible();
        await expect(peer.getByText('Allowed failures · 0')).toBeVisible();
        await expect(peer.getByText('Minimum GPA · 2.00')).toBeVisible();
        await expect(peer.getByText('Shared grace · 3 points per candidate',{exact:false})).toBeVisible();
        await peer.locator('textarea').fill('DEV_TEST reviewed');
        await peer.locator('[data-do=approved]').click();
        await expect(peer.locator('.ap-history')).toContainText('DEV_TEST reviewed');
        expect(await peer.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
        expect(errors).toEqual([]);
    });
}

for(const action of ['impact','pilots','legacy']) test('Optional tools restore '+action,async({page})=>{
    await page.route('http://localhost/**',route=>route.fulfill({contentType:'text/html',body:'<main></main>'}));
    const load=async()=>{
        await page.goto('http://localhost/DEV_TEST_policy');
        await mount(page,action==='pilots'?3:1,[],false,{institution:'10',session:'4',workspace:action});
    };
    await load();
    const click=a=>policyAction(page,a);
    if(action==='impact'){
        await expect(page.locator('.ap-steps')).toHaveCount(0);
        await expect(page.locator('#ap-session option:checked')).toHaveText('2026');
        await page.selectOption('#ap-program','3');
        await page.selectOption('#ap-subject','5');
        await page.getByText('Scenario →',{exact:true}).click();
        await click('compare');
        await page.locator('[data-do=myimpact]:visible').click();
        await expect(page.locator('#ap-report')).toContainText('Recorded results');
        await load();
        await expect(page.locator('#ap-report')).toBeVisible();
        await expect(page.locator('#ap-report')).toContainText('Recorded results');
        await page.evaluate(()=>{
            const key=Object.keys(sessionStorage).find(s=>s.endsWith(':page'));
            const data=JSON.parse(sessionStorage[key]);
            data.filters['ap-subject']='9000';
            sessionStorage[key]=JSON.stringify(data);
        });
        await load();
        await expect(page.locator('#ap-subject')).toHaveValue('');
        await page.getByText('Scenario →',{exact:true}).click();
        await expect(page.locator('#ap-version')).toBeHidden();
    }else if(action==='pilots'){
        await page.getByText('Rules & history →',{exact:true}).click();
        await page.getByText('Decision →',{exact:true}).click();
        await page.fill('textarea','DEV_TEST pending review');
        await load();
        await expect(page.locator('textarea')).toBeVisible();
        await expect(page.locator('textarea')).toHaveValue('DEV_TEST pending review');
    }else{
        await click('inspectlegacy');
        await page.selectOption('#ap-target-program','3');
        await page.selectOption('#ap-target-session','4');
        await page.selectOption('[data-source-fee]','13');
        await click('maplegacy');
        await load();
        await expect(page.locator('#ap-conversion-review')).toBeVisible();
        await expect(page.locator('#ap-conversion-review')).toContainText('First installment');
        await expect(page.locator('#ap-target-program')).toHaveValue('3');
        await expect(page.locator('[data-source-fee]')).toHaveValue('13');
    }
});

test('Policy register excludes roster filters and keeps empty reviews scoped',async({page})=>{
    await mount(page,2,[{id:8,code:'DEV_TEST_Other',state:'draft',version_no:1}]);
    await expect(page.locator('#ap-state option')).toHaveCount(5);
    await policyAction(page,'reviewQueue');
    await expect(page.locator('#ap-state')).toHaveValue('submitted');
    await expect(page.locator('#ap-list')).toContainText('No policies awaiting review.');
});
test('Unavailable assignment cannot silently widen on refresh or program change',async({page})=>{
    await page.route('http://localhost/**',r=>r.fulfill({contentType:'text/html',body:'<main></main>'}));
    await page.goto('http://localhost/DEV_TEST_assignment');
    const filters={'ap-version':'6','ap-program':'3','ap-session':'4','ap-subject':'99','ap-start':'2026-01-02'};
    await page.evaluate(filters=>sessionStorage.setItem('sa.policy.v1:10:1:4:page',JSON.stringify({action:'assignments',filters})),filters);
    await mount(page,1,[],false,{institution:'10',session:'4'});
    await expect(page.locator('#ap-subject')).toHaveValue('');
    await policyAction(page,'check');
    await expect(page.locator('[data-toast-message]').last()).toContainText('Confirm the assignment scope');
    await page.selectOption('#ap-subject','5');
    await page.selectOption('#ap-program','0');
    await expect(page.locator('#ap-subject')).toHaveValue('');
    await expect(page.locator('#ap-plan-save')).toBeHidden();
});
