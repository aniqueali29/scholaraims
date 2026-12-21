const {expect}=require('@playwright/test');

module.exports=async function testProgression({staff,login,call,workspace,click,perform,audit,transcripts,ref,cycle,data,reason}){
    const {prefix,students,nextSession,session,tech,subject,today}=data;
    const {author,reviewer}=staff;
    const registrar=await login('registrar');
    const roll=prefix+'103';
    const advice=async()=> (await call('registrar','progression',{id:cycle})).rows.find(r=>r.roll_number===roll);
    await call('marker','progression',{id:cycle},true);
    await workspace(registrar,'results');
    const initial=await perform(registrar,'progression','progression');
    expect(initial.rows.filter(r=>r.recommendation==='Recommend promotion')).toHaveLength(2);
    expect((await advice()).recommendation).toBe('Review required');
    await expect(registrar.locator('[data-advice]').filter({hasText:roll})).toContainText('Review required');
    const original=await transcripts();
    console.log('Promotion review after corrected final: two recommended, one absent under review.');

    await workspace(author,'calendar');
    await click(author,'newpaper');
    await author.selectOption('#ap-program',String(tech));
    await author.selectOption('#ap-subject',String(subject));
    await author.fill('[name=code]','DEV_TEST_SUPP');
    await author.fill('[name=term]','First');
    await author.selectOption('[name=exam_type]','supplementary');
    for(const key of ['registration_from','registration_until']){
        await author.fill('[name='+key+']',today);
    }
    await click(author,'previewpaper');
    await author.locator('.ap-person').filter({hasText:roll}).locator('input').check();
    const paper=await perform(author,'submitpaper','submit_paper',true);
    const id=paper.id;
    await workspace(reviewer,'calendar');
    await reviewer.click('[data-do=paper][data-id="'+id+'"]');
    await reviewer.fill('#ap-reason',reason);
    await perform(reviewer,'freezepaper','review_paper',true);
    const frozen=await call('author','paper',{id});
    expect(frozen.binding.roster.map(r=>r.roll_number)).toEqual([roll]);
    const repeat=frozen.cycle_id;
    const entry=await call('author','preview_entry',{id});
    expect((await call('author','record_entry',{id,digest:entry.digest})).written).toBe(1);
    const member=async()=> (await call('verifier','mark_sheet',{id,verify:true})).members[0];
    async function mark(role,decision,points){
        const marks=points?{kind:'marks',marks:{sessional:points,board:points},hold:''}:{};
        const entry={...ref(await member()),...marks};
        if(decision!=='submitted')entry.reason=reason;
        await call(role,'write_marks',{id,decision,entries:[entry]});
    }
    await mark('marker','submitted',25);
    await mark('verifier','verified');
    const panel=()=>call('publisher','publication',{id:repeat});
    const control={id:repeat,digest:(await panel()).digest,reason};
    await call('publisher','activate_cycle',{...control,revision:0,state:'pending',date:today});
    await call('approver','activate_cycle',{...control,revision:1,state:'managed',date:''});
    async function publish(revision){
        const preview=await panel();
        expect(preview.issues).toEqual([]);
        const request={id:repeat,digest:preview.manifest,reason,holds:0};
        const prior=await transcripts();
        await call('publisher','publish',{...request,state:'pending',revision});
        expect(await transcripts()).toEqual(prior);
        await call('approver','publish',{...request,state:'published',revision:revision+1});
        const gazette=await call('publisher','gazette',{id:repeat});
        expect(gazette.total).toBe(1);
        expect(gazette.rows[0].Roll).toBe(roll);
        return Number(gazette.rows[0].Percentage);
    }
    expect(await publish(0)).toBe(25);
    expect((await advice()).recommendation).toBe('Do not promote');
    await mark('amender','amend',75);
    await mark('verifier','verified');
    expect((await advice()).recommendation).toBe('Do not promote');
    expect(await publish(1)).toBe(75);
    const eligible=await advice();
    expect(eligible.recommendation).toBe('Recommend promotion');
    expect(eligible.details[0].official).toBe('DEV_TEST_SUPP');
    const final=await transcripts();
    expect(final.slice(0,2)).toEqual(original.slice(0,2));
    expect(final[2].map(s=>s.status).sort()).toEqual(['absent','pass']);
    const reviews=(await panel()).reviews;
    expect(reviews.map(r=>r.roll_number)).toEqual([roll]);
    await call('publisher','resolve_release',{id:repeat,review_id:reviews[0].id,reason:'DEV_TEST checked transcript and promotion'});
    console.log('Supplementary publication and correction verified. Promotion recommendation updated only after approval.');

    const promotion=async(page,action,params={})=>page.evaluate(async ({action,params})=>{
        const body=new URLSearchParams({action,csrf_token:document.querySelector('#academic-policies').dataset.csrf,...params});
        const endpoint=['activate_session','switch_session'].includes(action)?'session_manager_ajax.php':'promotion_ajax.php';
        const response=await fetch(window.getAjaxTargetUrl(endpoint),{method:'POST',body,
            headers:{'X-Requested-With':'XMLHttpRequest'}});
        return response.json();
    },{action,params});
    const move={'student_ids[]':students[2],action_type:'promote',target_class:'DEV_TEST_Year2',target_section:'A',target_session:nextSession};
    expect((await promotion(staff.marker,'apply_promotion',move)).message).toMatch(/access denied/i);
    const preview=async session_id=>promotion(registrar,'preview_students',{session_id,technology_id:tech});
    expect((await preview(session)).count).toBe(3);
    expect((await preview(nextSession)).count).toBe(0);
    expect((await promotion(registrar,'apply_promotion',move)).message).toMatch(/inactive/i);
    expect(await promotion(registrar,'activate_session',{session_id:nextSession})).toMatchObject({success:false});
    expect(await promotion(await login('sessionAdmin'),'activate_session',{session_id:nextSession})).toMatchObject({success:true});
    const applied=await promotion(registrar,'apply_promotion',move);
    expect(applied,applied.message).toMatchObject({status:'success',count:1});
    expect(await promotion(registrar,'apply_promotion',move)).toMatchObject({count:0,no_op_count:1});
    expect((await preview(session)).count).toBe(2);
    const prior=await promotion(registrar,'preview_students',{session_id:session,status:'all',technology_id:tech});
    expect(prior.students.find(s=>s.id===students[2]).status).toBe('transferred');
    expect((await preview(nextSession)).count).toBe(1);
    const history=await promotion(registrar,'get_history');
    expect(history.history).toHaveLength(1);
    expect(history.history[0]).toMatchObject({student_id:students[2],from_class:'DEV_TEST_Year1',to_class:'DEV_TEST_Year2',action_type:'promote'});
    expect((await advice()).recommendation).toBe('Review enrollment');
    expect(await transcripts()).toEqual(final);
    console.log('Registrar promoted one student, duplicate skipped. History and retained transcripts verified.');
    const previousSession=async page=>{
        expect(await promotion(page,'switch_session',{session_id:session})).toMatchObject({success:true});
    };
    await require('./exam-after-promotion')({call,member,ref,panel,transcripts,audit,advice,preview,
        previousSession,workspace,click,perform,staff,cycle,
        history,readHistory:()=>promotion(registrar,'get_history'),nextSession,roll,repeat,id,final});
    await registrar.goto('promotion-management');
    await registrar.click('#btnOpenHistoryModal');
    const log=registrar.locator('#historyTableBody tr').filter({hasText:roll});
    await expect(log).toHaveCount(1);
    await expect(log).toContainText('DEV_TEST_Year1');
    await expect(log).toContainText('DEV_TEST_Year2');
    console.log('Signed-in registrar confirmed the promotion in the history dialog.');
};
