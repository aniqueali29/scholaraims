const {expect}=require('@playwright/test');

module.exports=async function correctAfterPromotion({call,member,ref,panel,transcripts,audit,advice,
    previousSession,workspace,click,perform,staff,cycle,
    preview,history,readHistory,nextSession,roll,repeat,id,final}){
    const before=(await audit()).length;
    const gazette=(publication=0)=>call('publisher','gazette',{id:repeat,publication});
    const original=await gazette();
    const enrollment=await preview(nextSession);
    const reason='DEV_TEST recount after promotion';
    const change={...ref(await member()),kind:'marks',hold:'',marks:{sessional:25,board:25},reason};
    const amendment={id,decision:'amend',entries:[change]};
    const stillPassing=async()=>{
        expect(await transcripts()).toEqual(final);
        expect((await gazette()).rows).toEqual(original.rows);
        expect(await advice()).toMatchObject({recommendation:'Review enrollment',
            academic_recommendation:'Recommend promotion',failed:0});
    };
    await stillPassing();
    await call('marker','write_marks',amendment,true);
    const editor=staff.amender;
    await previousSession(editor);
    await workspace(editor,'calendar');
    await editor.click('[data-do=paper][data-id="'+id+'"]');
    await click(editor,'amendmarks');
    const row=editor.locator('.ap-mark[data-candidate="'+change.candidate_id+'"]');
    for(const key of ['sessional','board'])await row.locator('[name='+key+']').fill('25');
    await row.locator('[name=selected]').check();
    await editor.fill('#ap-review-note',reason);
    await perform(editor,'amend','write_marks',true);
    const verify={id,decision:'verified',entries:[{...ref(await member()),reason:'DEV_TEST independently verified recount'}]};
    expect(await call('amender','write_marks',verify,true)).toMatch(/different reviewer/i);
    await stillPassing();
    await call('verifier','write_marks',verify);
    const view=await panel();
    expect(view.issues).toEqual([]);
    expect(view.changes).toHaveLength(1);
    expect(view.changes[0]).toMatchObject({roll_number:roll,before:{status:'pass'},after:{status:'fail'}});
    const request={id:repeat,digest:view.manifest,reason,holds:0};
    await call('publisher','publish',{...request,state:'pending',revision:view.last.revision});
    const approve={...request,state:'published',revision:view.last.revision+1};
    await call('publisher','publish',approve,true);
    await call('approver','publish',{...approve,digest:original.release.manifest_digest},true);
    await stillPassing();
    await call('approver','publish',approve);
    const now=await transcripts();
    expect(now.slice(0,2)).toEqual(final.slice(0,2));
    expect(now[2].map(s=>s.status).sort()).toEqual(['absent','fail']);
    expect(Number(now[2].find(s=>s.status==='fail').final_percentage)).toBe(25);
    const current=await gazette();
    expect(current.rows[0]).toMatchObject({Roll:roll,Status:'fail',Release:'Current'});
    expect(Number(current.rows[0].Percentage)).toBe(25);
    expect((await gazette(original.release.id)).rows).toEqual(original.rows.map(r=>({...r,Release:'Superseded'})));
    expect(await advice()).toMatchObject({recommendation:'Review enrollment',
        academic_recommendation:'Do not promote',failed:1});
    expect(await readHistory()).toEqual(history);
    expect(await preview(nextSession)).toEqual(enrollment);
    const {reviews}=await panel();
    expect(reviews.map(r=>r.roll_number)).toEqual([roll]);
    const resolution={id:repeat,review_id:reviews[0].id,reason:'DEV_TEST transcript checked, Year 2 enrollment referred to registrar'};
    await call('marker','resolve_release',resolution,true);
    await call('publisher','resolve_release',resolution,true);
    const queue=async()=> (await call('registrar','enrollment_reviews')).rows;
    const review=async id=>call('registrar','enrollment_reviews',{id});
    const decide=async(role,r,decision,deny=false)=>call(role,'enrollment_decide',
        {id:r.id,version:r.version,evidence:r.digest,decision,reason:'DEV_TEST independent placement '+decision},deny);
    const first=await review((await queue())[0].id);
    expect(first).toMatchObject({state:'open',can_reverse:true,outcome:'Do not promote'});
    await decide('registrar',first,'reverse');
    await decide('registrar',first,'reverse',true);
    const pending=await review(first.id);
    await decide('registrar',pending,'approve',true);
    await decide('publisher',pending,'approve',true);
    await decide('approver',{...pending,digest:'stale'},'approve',true);
    await decide('approver',pending,'reject');
    expect((await panel()).reviews).toHaveLength(1);
    await workspace(staff.registrar,'results');
    await click(staff.registrar,'enrollmentreviews');
    await click(staff.registrar,'enrollmentcase');
    await staff.registrar.fill('#ap-enrollment-note','DEV_TEST retain after reconsideration');
    await perform(staff.registrar,'placement','enrollment_decide',true);
    await expect(staff.registrar.locator('#ap-enrollment')).toContainText('Proposed: retain');
    await decide('approver',await review(first.id),'approve');
    expect((await panel()).reviews).toEqual([]);
    expect((await review(first.id)).history.map(h=>h.action)).toEqual(['reverse','reject','retain','approve']);
    expect(await readHistory()).toEqual(history);
    expect(await preview(nextSession)).toEqual(enrollment);
    expect((await audit()).slice(before)).toEqual([
        ['EXAM_MARKS_CHANGED','exam_paper',id,'amender','amend'],
        ['EXAM_MARKS_CHANGED','exam_paper',id,'verifier','verified'],
        ['EXAM_RELEASE_CHANGED','exam_cycle',repeat,'publisher','pending'],
        ['EXAM_RELEASE_CHANGED','exam_cycle',repeat,'approver','published'],
        ...['pending','rejected','pending','approved'].map((action,i)=>
            ['EXAM_ENROLLMENT_REVIEW','exam_enrollment_review',first.id,i%2?'approver':'registrar',action])
    ]);
    // Another independent recount restores the pass, then a second correction requires a fresh decision.
    for(const score of [75,25]){
        await call('amender','write_marks',{...amendment,entries:[{...change,...ref(await member()),marks:{sessional:score,board:score}}]});
        await call('verifier','write_marks',{...verify,entries:[{...ref(await member()),reason}]});
        const v=await panel();
        const req={...request,digest:v.manifest};
        await call('publisher','publish',{...req,state:'pending',revision:v.last.revision});
        await call('approver','publish',{...req,state:'published',revision:v.last.revision+1});
        if(score===75)await call('publisher','resolve_release',{...resolution,review_id:(await panel()).reviews[0].id});
    }
    const second=await review((await queue())[0].id);
    expect(second.id).not.toBe(first.id);
    await decide('registrar',second,'reverse');
    expect(await preview(nextSession)).toEqual(enrollment);
    const requested=await review(second.id);
    await workspace(staff.approver,'results');
    await click(staff.approver,'enrollmentreviews');
    await click(staff.approver,'enrollmentcase');
    await staff.approver.fill('#ap-enrollment-note','DEV_TEST reverse after reviewing evidence');
    const response=staff.approver.waitForResponse(r=>r.url().includes('academic_policies_ajax.php') &&
        r.request().method()==='POST' && r.request().postDataJSON()?.action==='enrollment_decide');
    await staff.approver.getByRole('button',{name:'Approve reversal',exact:true}).click();
    await staff.approver.locator('#smartConfirmBtn').click();
    expect((await (await response).json()).success).toBe(true);
    await expect(staff.approver.locator('#ap-enrollment')).toContainText('approved');
    await decide('approver',requested,'approve',true);
    expect((await preview(nextSession)).students[0]).toMatchObject({class_name:'DEV_TEST_Year1',section:'A'});
    expect((await review(second.id)).state).toBe('approved');
    expect((await panel()).reviews).toEqual([]);
    expect(await readHistory()).toEqual(history);
    expect((await transcripts())[2].map(s=>s.status).sort()).toEqual(['absent','fail']);
    expect((await audit()).slice(-2)).toEqual([
        ['EXAM_ENROLLMENT_REVIEW','exam_enrollment_review',second.id,'registrar','pending'],
        ['EXAM_ENROLLMENT_REVIEW','exam_enrollment_review',second.id,'approver','approved']
    ]);
    await previousSession(staff.registrar);
    await workspace(staff.registrar,'results');
    await staff.registrar.click('[data-do=progression][data-id="'+cycle+'"]');
    await expect(staff.registrar.locator('[data-advice]').filter({hasText:roll}))
        .toContainText('Review enrollment · Academic outcome: Do not promote');
    await click(staff.registrar,'enrollmentreviews');
    await click(staff.registrar,'enrollmentcase');
    await expect(staff.registrar.locator('#ap-enrollment')).toContainText('approved');
    console.log('Post-promotion retention and reversal verified with independent approvals, transcripts, gazette and audit.');
};
