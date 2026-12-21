const {test,expect}=require('@playwright/test');
const {spawn}=require('node:child_process');
const {once}=require('node:events');
const {randomBytes}=require('node:crypto');
const {createInterface}=require('node:readline');
const {AuthHelper}=require('../helpers/auth.helper');

test.use({trace:'off',video:'off',screenshot:'off'});
test('Signed-in staff publish, correct, assess supplementary results and promote a student',async({browser,baseURL})=>{
    test.skip(process.env.E2E_EXAM_PUBLICATION!=='1','Requires disposable local exam installation');
    test.setTimeout(900000);
    const server=process.env.E2E_EXAM_LOCAL_PROXY;
    expect(server).toMatch(/^http:\/\/127\.0\.0\.1:\d+$/);
    const origin=new URL(baseURL).origin;
    expect(new URL(baseURL).hostname).toBe('localhost');
    const pages=[];
    async function open(){
        const p=await browser.newPage({baseURL,proxy:{server,bypass:'<-loopback>'}});
        pages.push(p);
        p.setDefaultTimeout(12000);
        p.setDefaultNavigationTimeout(60000);
        await p.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
        const response=await p.goto('login');
        const marker=response.headers()['x-exam-fixture'];
        expect(marker).toMatch(/^[a-z0-9]{6,}$/);
        expect(process.env.DB_NAME.toLowerCase()).toBe('dev_test_exam_'+marker);
        return p;
    }
    const first=await open();
    const password=randomBytes(24).toString('hex');
    const fixture=spawn(process.env.PHP_BINARY||'php',['tests/test_academic_policy_versions.php','--publication-fixture'],
        {cwd:'..',env:{...process.env,E2E_EXAM_FIXTURE_PASSWORD:password},stdio:['pipe','pipe','inherit']});
    const closed=once(fixture,'close');
    const lines=createInterface({input:fixture.stdout})[Symbol.asyncIterator]();
    async function transcripts(){
        fixture.stdin.write('transcripts\n');
        return JSON.parse((await lines.next()).value);
    }
    try {
        let data;
        for (;;) {
            const {value,done}=await lines.next();
            if(done)throw Error('Failed to load examination fixture');
            if(value.startsWith('DEV_TEST_READY ')){data=JSON.parse(value.slice(15));break;}
        }
        const {tenant,session,tech,subject,prefix,today}=data;
        const staff={};
        async function login(role){
            if(!staff[role]){
                const p=role==='author'?first:await open();
                await new AuthHelper(p).login(prefix+role+'@example.invalid',password,'/dashboard','login');
                await p.goto('academic-policies');
                await expect(p.locator('#academic-policies')).toHaveAttribute('data-institution',String(tenant));
                staff[role]=p;
                console.log('Signed in',role);
            }
            return staff[role];
        }
        async function call(role,action,params={},denied=false){
            await login(role);
            const {status,body}=await staff[role].evaluate(async payload=>{
                const res=await fetch(window.getAjaxTargetUrl('academic_policies_ajax.php'),{method:'POST',
                    headers:{'Content-Type':'application/json','X-CSRF-Token':document.querySelector('#academic-policies').dataset.csrf,
                        'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(payload)});
                return {status:res.status,body:await res.json()};
            },{action,...params});
            const label=role+' '+action+' '+(body.message||'');
            if(denied){
                expect([403,409,422],label).toContain(status);
                expect(body.success).toBeFalsy();
                console.log('Rejected',label);
                return body.message;
            }
            expect(status,label).toBe(200);
            expect(body.success,label).toBe(true);
            return body.data;
        }
        const reason='DEV_TEST independent check';
        const examples=[{sessional:90,board:80},{sessional:35,board:35}];
        const click=async(p,action)=>p.locator('#academic-policies:not([aria-busy]) [data-do="'+action+'"]:visible').first().click();
        async function perform(p,button,action,confirm=false){
            const response=p.waitForResponse(r=>r.url().includes('academic_policies_ajax.php') &&
                r.request().method()==='POST' && r.request().postDataJSON()?.action===action);
            await click(p,button);
            if(confirm)await p.locator('#smartConfirmBtn').click();
            const body=await (await response).json();
            expect(body.success,action+' '+(body.message||'')).toBe(true);
            await expect(p.locator('#academic-policies')).not.toHaveAttribute('aria-busy','true');
            return body.data;
        }
        const workspace=async(p,key)=>{
            await p.goto('academic-policies?workspace='+key);
            await expect(p.locator('#academic-policies')).toHaveAttribute('data-workspace',key);
        };
        const tool=async(p,name)=>{
            await workspace(p,'overview');
            await p.click('#ap-tool-toggle');
            await click(p,name);
        };
        const author=await login('author');
        await tool(author,'new');
        await author.fill('[name=code]','DEV_TEST_FLOW');
        await author.fill('[name=grace]','5');
        await author.click('.ap-steps [data-id="2"]');
        await author.selectOption('[name=selection_method]','best');
        await author.fill('[name=attempt_cycles]','DEV_TEST_FINAL, DEV_TEST_SUPP');
        await click(author,'addSubject');
        await author.selectOption('.ap-required select',String(subject));
        await author.click('.ap-steps [data-id="4"]');
        const draft=await perform(author,'save','draft');
        await author.fill('#ap-examples [name=sessional]','35');
        await author.fill('#ap-examples [name=board]','35');
        await click(author,'preview');
        await expect(author.locator('#ap-results')).toContainText('Final 40.00%');
        const submitted=await perform(author,'submit','submit');
        const review={id:draft.id,digest:submitted.review_digest,decision:'approved',reason};
        await call('author','review',review,true);
        const reviewer=await login('reviewer');
        await reviewer.locator('[data-do=open][data-id="'+draft.id+'"]').click();
        await reviewer.fill('#academic-policies textarea',reason);
        await perform(reviewer,'approved','review',true);
        await tool(author,'assignments');
        await author.selectOption('#ap-version',String(draft.id));
        await author.selectOption('#ap-program',String(tech));
        await author.selectOption('#ap-session',String(session));
        await author.selectOption('#ap-subject',String(subject));
        await author.fill('#ap-start',today);
        await click(author,'check');
        await perform(author,'plan','plan_assignment');
        console.log('Policy approved and assigned');
        await workspace(author,'calendar');
        await click(author,'newpaper');
        await author.selectOption('#ap-program',String(tech));
        await author.selectOption('#ap-subject',String(subject));
        await author.fill('[name=code]','DEV_TEST_FINAL');
        await author.fill('[name=term]','First');
        for(const key of ['registration_from','registration_until']){
            await author.fill('[name='+key+']',today);
        }
        await expect(author.locator('#ap-paper-policy')).toHaveAttribute('data-state','matched');
        await perform(author,'previewpaper','preview_paper');
        await expect(author.locator('.ap-person')).toHaveCount(3);
        await click(author,'chooseall');
        const paper=await perform(author,'submitpaper','submit_paper',true);
        const id=paper.id;
        const freeze={id,digest:paper.digest,decision:'frozen',reason};
        await call('author','review_paper',freeze,true);
        await workspace(reviewer,'calendar');
        await click(reviewer,'paper');
        await reviewer.fill('#ap-reason',reason);
        await perform(reviewer,'freezepaper','review_paper',true);
        const frozen=await call('author','paper',{id});
        const cycle=frozen.cycle_id;
        await workspace(author,'eligibility');
        await click(author,'paper');
        await click(author,'assess');
        expect((await perform(author,'recordentry','record_entry',true)).written).toBe(3);
        console.log('Roster frozen and eligibility recorded');
        await workspace(author,'calendar');
        await click(author,'schedule');
        const form=author.locator('#ap-schedule');
        const room=form.locator('.ap-room');
        await form.locator('[name=room]').fill('DEV_TEST Hall');
        await form.locator('[name=capacity]').fill('2');
        await click(author,'addduty');
        await click(author,'addroom');
        await room.last().locator('[name=room]').fill('DEV_TEST Annex');
        await room.last().locator('[name=capacity]').fill('1');
        const duties=form.locator('.ap-duty select');
        for(const [i,role] of ['author','reviewer','verifier'].entries()){
            const option=duties.nth(i).locator('option').filter({hasText:prefix+role});
            await duties.nth(i).selectOption(await option.getAttribute('value'));
        }
        // Let a real one-minute sitting elapse. Never alter the server clock or release records.
        const timeZone=frozen.binding.cycle.timezone;
        const format=new Intl.DateTimeFormat('sv-SE',{timeZone,dateStyle:'short',timeStyle:'short',hourCycle:'h23'});
        let start=Math.ceil((Date.now()+30000)/60000)*60000;
        if(format.format(start).endsWith('23:59'))start+=60000;
        const end=start+60000;
        const [day,from]=format.format(start).split(' ');
        await form.locator('[name=date]').fill(day);
        await form.locator('[name=start]').fill(from);
        await form.locator('[name=end]').fill(format.format(end).split(' ')[1]);
        await click(author,'autoseats');
        await expect(form.locator('.ap-seat')).toHaveCount(3);
        await form.locator('.ap-seat input').nth(0).fill('2');
        await form.locator('.ap-seat input').nth(1).fill('1');
        await perform(author,'saveslot','save_schedule');
        await click(author,'seatlist');
        await expect(author.locator('#ap-room-lists')).toContainText('DEV_TEST Annex');
        for(const suffix of ['101','102','103'])await expect(author.locator('#ap-room-lists')).toContainText(prefix+suffix);
        console.log('Checked two rooms, three invigilators and three individual seats');
        const permitRegister=async p=>{
            await workspace(p,'calendar');
            await click(p,'paper');
            await click(p,'permits');
            await p.fill('#ap-permit-reason',reason);
        };
        await permitRegister(author);
        await perform(author,'requestpermits','control_permits',true);
        await permitRegister(reviewer);
        await perform(reviewer,'enablepermits','control_permits',true);
        await permitRegister(author);
        for(const checkbox of await author.locator('#ap-permits article input').all())await checkbox.check();
        await author.evaluate(()=>{
            const print=window.print;
            window.print=()=>{
                window.printedPermits=Array.from(document.querySelectorAll('#ap-print-permits article'),el=>el.textContent);
                window.print=print;
            };
        });
        const issued=await perform(author,'issue','change_permits',true);
        await expect.poll(()=>author.evaluate(()=>window.printedPermits?.length)).toBe(3);
        const printed=await author.evaluate(()=>window.printedPermits);
        for(const serial of Object.values(issued.serials))expect(printed.filter(text=>text.includes(serial))).toHaveLength(1);
        for(const roll of [101,102,103])expect(printed.join('\n')).toContain(prefix+roll);
        expect(new Set(Object.values(issued.serials)).size).toBe(3);
        await expect(author.locator('#ap-permits article[data-state=valid]')).toHaveCount(3);
        console.log('Independently enabled and issued three permits');
        const ref=({candidate_id,revision,digest,entry_id})=>({candidate_id,revision,digest,entry_id});
        const sheet=async verify=>(await call(verify?'verifier':'marker','mark_sheet',{id,verify})).members;
        const members=await sheet(false);
        const entries=members.map(m=>{
            const roll=frozen.binding.roster.find(r=>r.candidate_id===m.candidate_id).roll_number;
            const marks=examples[Number(roll.slice(-3))-101];
            return {...ref(m),kind:marks?'marks':'absent',marks:marks||[]};
        });
        expect(await call('marker','write_marks',{id,decision:'submitted',entries},true)).toMatch(/scheduled exam ends/);
        await new Promise(resolve=>setTimeout(resolve,Math.max(0,end-Date.now()+1500)));
        expect(await call('marker','write_marks',{id,decision:'submitted',entries:[{...entries[0],marks:{sessional:90,board:101}}]},true)).toMatch(/maximum/);
        const marker=staff.marker;
        await workspace(marker,'marks');
        await click(marker,'startentry');
        for(const entry of entries){
            const row=marker.locator('.ap-mark[data-candidate="'+entry.candidate_id+'"]');
            if(entry.kind==='absent')await row.locator('[name=kind]').selectOption('absent');
            else for(const [key,n] of Object.entries(entry.marks))await row.locator('[name='+key+']').fill(String(n));
            await row.locator('[name=selected]').check();
        }
        await perform(marker,'submitted','write_marks',true);
        const verified={id,decision:'verified',entries:(await sheet(true)).map(m=>({...ref(m),reason}))};
        await call('marker','write_marks',verified,true);
        const verifier=staff.verifier;
        await workspace(verifier,'marks');
        await click(verifier,'startreview');
        await verifier.fill('#ap-review-note',reason);
        for(const row of await verifier.locator('.ap-mark [name=selected]').all())await row.check();
        await perform(verifier,'verified','write_marks',true);
        expect((await sheet(true)).map(m=>m.state)).toEqual(['verified','verified','verified']);
        const panel=()=>call('publisher','publication',{id:cycle});
        const activation={id:cycle,digest:(await panel()).digest,reason,date:today};
        async function releaseAction(p,button,action){
            await workspace(p,'results');
            await click(p,'release');
            await p.fill('#ap-release-note',reason);
            return perform(p,button,action,true);
        }
        await releaseAction(staff.publisher,'schedulecycle','activate_cycle');
        const approve={...activation,state:'managed',revision:1,date:''};
        await call('publisher','activate_cycle',approve,true);
        await releaseAction(await login('approver'),'managecycle','activate_cycle');
        const release=await panel();
        expect(release.issues).toEqual([]);
        const publish={id:cycle,digest:release.manifest,holds:0,reason};
        await releaseAction(staff.publisher,'submitrelease','publish');
        const confirm={...publish,state:'published',revision:1};
        await call('publisher','publish',confirm,true);
        expect(await transcripts()).toEqual([[],[],[]]);
        const receipt=await releaseAction(staff.approver,'publishrelease','publish');
        expect(await call('approver','publish',confirm)).toEqual(receipt);
        const scores=await transcripts();
        expect(scores.map(s=>s.length)).toEqual([1,1,1]);
        expect(scores.map(s=>s[0].status)).toEqual(['pass','grace','absent']);
        expect(Number(scores[0][0].final_percentage)).toBe(82);
        expect(Number(scores[1][0].final_percentage)).toBe(40);
        await workspace(staff.publisher,'results');
        const gazette=await perform(staff.publisher,'gazette','gazette');
        await expect(staff.publisher.locator('#ap-published')).toContainText(prefix+'101');
        expect(gazette.total).toBe(3);
        expect(Number(gazette.rows.find(row=>row.Roll===prefix+'101').Percentage)).toBe(82);
        console.log('Published once. Gazette and student transcripts verified.');
        const audit=async()=>{
            fixture.stdin.write('audit\n');
            return JSON.parse((await lines.next()).value);
        };
        await require('../helpers/exam-correction')({staff,login,call,workspace,click,perform,releaseAction,
            transcripts,audit,sheet,ref,panel,id,cycle,prefix,frozen,scores,gazette,reason});
        await require('../helpers/exam-progression')({staff,login,call,workspace,click,perform,audit,
            transcripts,ref,cycle,data,reason});
    } finally {
        fixture.stdin.end();
        await Promise.all(pages.map(p=>p.close()));
        expect((await closed)[0]).toBe(0);
    }
});
