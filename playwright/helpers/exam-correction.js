const {expect}=require('@playwright/test');

module.exports=async function correctPublishedResult({staff,login,call,workspace,click,perform,releaseAction,
    transcripts,audit,sheet,ref,panel,id,cycle,prefix,frozen,scores,gazette,reason}){
    const roll=prefix+'101';
    const cid=frozen.binding.roster.find(r=>r.roll_number===roll).candidate_id;
    const member=async()=> (await sheet(true)).find(m=>m.candidate_id===cid);
    const before=(await audit()).length;
    const original=async()=>{
        expect(await transcripts()).toEqual(scores);
        expect((await call('publisher','gazette',{id:cycle})).rows).toEqual(gazette.rows);
    };
    const amend={id,decision:'amend',entries:[{...ref(await member()),reason,kind:'marks',hold:'',
        marks:{sessional:90,board:95}}]};
    await call('marker','write_marks',amend,true);
    const editor=await login('amender');
    const invalid={...amend.entries[0],reason:''};
    expect(await call('amender','write_marks',{...amend,entries:[invalid]},true)).toMatch(/correction reason/i);
    const row='.ap-mark[data-candidate="'+cid+'"]';
    async function submit(board){
        await workspace(editor,'calendar');
        await click(editor,'paper');
        await click(editor,'amendmarks');
        await editor.fill(row+' [name=board]',String(board));
        await editor.check(row+' [name=selected]');
        await editor.fill('#ap-review-note','DEV_TEST script recount to '+board);
        await perform(editor,'amend','write_marks',true);
    }
    async function review(decision){
        const p=staff.verifier;
        await workspace(p,'marks');
        await click(p,'startreview');
        await p.check(row+' [name=selected]');
        await p.fill('#ap-review-note','DEV_TEST recount '+decision);
        await perform(p,decision,'write_marks',true);
    }
    await submit(94);
    expect((await panel()).stats.pending).toBe(1);
    await call('amender','write_marks',{id,decision:'verified',entries:[{...ref(await member()),reason}]},true);
    await original();
    await review('returned');
    await original();
    await submit(95);
    await review('verified');
    const history=await call('verifier','mark_history',{id,candidate_id:cid,verify:true});
    expect(history.slice(0,4).map(r=>[r.state,Number(r.marks.board),r.reason])).toEqual([
        ['verified',95,'DEV_TEST recount verified'],
        ['submitted',95,'DEV_TEST script recount to 95'],
        ['returned',94,'DEV_TEST recount returned'],
        ['submitted',94,'DEV_TEST script recount to 94']
    ]);
    expect(Number(history[4].marks.board)).toBe(80);
    await original();
    const view=await panel();
    expect(view.changes.map(c=>c.candidate_id)).toEqual([cid]);
    console.log('Returned, resubmitted and verified correction. Original results still public.');
    await releaseAction(staff.publisher,'submitrelease','publish');
    const decision={id:cycle,state:'published',revision:view.last.revision+1,digest:view.manifest,holds:0,reason};
    await call('publisher','publish',decision,true);
    await call('approver','publish',{...decision,digest:gazette.release.manifest_digest},true);
    await original();
    await releaseAction(staff.approver,'publishrelease','publish');
    const corrected=await transcripts();
    expect(corrected.slice(1)).toEqual(scores.slice(1));
    expect(corrected[0]).toHaveLength(1);
    expect(Number(corrected[0][0].final_percentage)).toBe(94);
    await workspace(staff.publisher,'results');
    const latest=await perform(staff.publisher,'gazette','gazette');
    expect(latest.total).toBe(3);
    expect(Number(latest.rows.find(r=>r.Roll===roll).Percentage)).toBe(94);
    const prior=await call('publisher','gazette',{id:cycle,publication:gazette.release.id});
    expect(prior.rows).toEqual(gazette.rows.map(r=>({...r,Release:'Superseded'})));
    await staff.publisher.selectOption('#ap-revision',String(gazette.release.id));
    const historical=await perform(staff.publisher,'showgazette','gazette');
    expect(historical.rows).toEqual(prior.rows);
    const [download]=await Promise.all([
        staff.publisher.waitForEvent('download'),
        perform(staff.publisher,'downloadgazette','export_gazette')
    ]);
    expect(download.suggestedFilename()).toBe('gazette-'+cycle+'-release-'+gazette.release.id+'-paper-all.csv');
    const csv=await require('node:fs/promises').readFile(await download.path(),'utf8');
    for(const row of prior.rows){
        const line=csv.split(/\r?\n/).find(line=>line.includes(row.Roll));
        expect(line).toContain('Superseded');
        expect(line).toContain(','+row.Percentage+',');
    }
    await call('approver','export_gazette',{id:cycle,publication:gazette.release.id},true);
    expect((await panel()).reviews.map(r=>r.roll_number)).toEqual([roll]);
    await releaseAction(staff.publisher,'reconcile','resolve_release');
    expect((await panel()).reviews).toEqual([]);
    const mark=(actor,change)=>['EXAM_MARKS_CHANGED','exam_paper',id,actor,change];
    const release=(actor,change)=>['EXAM_RELEASE_CHANGED','exam_cycle',cycle,actor,change];
    expect((await audit()).slice(before)).toEqual([
        mark('amender','amend'),mark('verifier','returned'),mark('amender','amend'),mark('verifier','verified'),
        release('publisher','pending'),release('approver','published'),release('publisher','reconciled')
    ]);
    console.log('Corrected publication, historic gazette, transcripts, downstream review and seven audit events verified.');
};
