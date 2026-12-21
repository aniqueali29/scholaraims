const {test,expect}=require('@playwright/test');
const {AuthHelper}=require('../helpers/auth.helper');

// Run only on a disposable local tenant, then tear down that database. Seed
// DEV_TEST_BANK invoice consumer DEV-TEST-BANK-101 with 1000 outstanding.
// All five DEV_TEST_* staff need view. Give fee upload/approve/post/reverse,
// review approve/post/reverse, post post/reverse, reverse reverse and read view only.
test('statement upload, review, posting and independent bank return',async ({browser,baseURL})=>{
  test.skip(process.env.E2E_BANK_STAFF!=='1','Requires isolated bank fixtures');
  test.setTimeout(180000);
  expect(new URL(baseURL).hostname).toBe('localhost');
  const marker=process.env.E2E_BANK_FIXTURE;
  expect(marker).toBeTruthy();
  const pages={};
  for(const who of ['fee','review','post','reverse','read']){
    const ctx=await browser.newContext({baseURL});
    const p=pages[who]=await ctx.newPage();
    await p.route('**/*',r=>new URL(r.request().url()).origin===new URL(baseURL).origin?r.continue():r.abort());
    expect((await p.goto('login')).headers()['x-exam-fixture']).toBe(marker);
    await new AuthHelper(p).login('DEV_TEST_'+who+'@example.invalid',process.env.E2E_ACCOUNTANT_PASSWORD);
    await p.goto('bank-reconciliation');
    await expect(p.locator('#bankReconciliationPageContent')).toBeVisible();
  }
  const txn='DEV_TEST_TX'+Date.now();
  const call=(who,action,data={})=>pages[who].evaluate(async ({action,data})=>{
    const fd=new FormData();
    fd.append('csrf_token',window.currentCsrfToken);
    fd.append('action',action);
    for(const [k,v] of Object.entries(data)) fd.append(k,v);
    if(action==='upload_bank_scroll')fd.append('scroll_file',new File(['reference_no,amount,date,transaction_id\nDEV-TEST-BANK-101,1000.00,'+data.statement_date+','+data.txn+'\n'],'DEV_TEST.csv',{type:'text/csv'}));
    const res=await (await fetch(window.BANK_RECONCILIATION_ENDPOINT,{method:'POST',body:fd})).json();
    if(res.new_csrf)window.currentCsrfToken=res.new_csrf;
    return res;
  },{action,data});
  const file={bank_name:'DEV_TEST_local',statement_date:new Date().toISOString().slice(0,10),txn};
  const ui=pages.fee;
  const response=p=>p.waitForResponse(r=>r.request().method()==='POST'&&r.url().includes('bank_reconciliation')&&r.request().postData()?.includes('name="action"'));
  await ui.getByText('Add Transactions',{exact:true}).first().click();
  await ui.locator('[data-bs-target="#uploadBankScrollModal"]').click();
  const modal=ui.locator('#uploadBankScrollModal');
  await modal.locator('[name=bank_name]').fill(file.bank_name);
  await modal.locator('[name=statement_date]').fill(file.statement_date);
  await modal.locator('input[type=file]').setInputFiles({name:'DEV_TEST.csv',mimeType:'text/csv',buffer:Buffer.from('reference_no,amount,date,transaction_id\nDEV-TEST-BANK-101,1000.00,'+file.statement_date+','+txn+'\n')});
  const pending=response(ui);
  await ui.locator('#btnSubmitBankScroll').click();
  const upload=await (await pending).json();
  expect(upload.status,upload.message).toBe('success');
  const batch={batch_id:upload.batch_id};
  async function open(p){
    await p.reload();
    await p.locator('.btn-review-batch[data-batch-id="'+batch.batch_id+'"]').click();
    await expect(p.locator('#scrollRowsTbody')).toContainText(txn);
  }
  async function confirm(p,selector){
    await p.locator(selector).click();
    const pending=response(p);
    await p.locator('#smartConfirmBtn').click();
    await ok((await pending).json());
  }
  const get=()=>call('review','get_bank_scroll_batch_rows',batch);
  const [row]=(await get()).rows;
  expect(row.match_status).toBe('matched');
  const approve=who=>call(who,'approve_bank_statement',batch);
  const post=(who,ids=[row.id])=>call(who,'post_bank_scroll_rows',{...batch,row_ids:JSON.stringify(ids)});
  const reverse=(who,reason='DEV_TEST_return_001 bank returned funds')=>call(who,'reverse_bank_statement_row',{...batch,row_id:row.id,reason});
  const ok=async promise=>{const r=await promise;expect(r.status,r.message+JSON.stringify(r.errors||[])).toBe('success');};
  const denied=async promise=>{const r=await promise;expect(r.status,r.message).toBe('error');};
  await denied(call('fee','upload_bank_scroll',file));
  expect((await get()).batch.approved_by).toBeNull();
  await denied(post('post'));
  await denied(approve('fee'));
  await denied(approve('read'));
  await open(pages.review);
  await confirm(pages.review,'#approveStatement');
  await denied(approve('review'));
  await denied(post('fee'));
  await denied(post('review'));
  await denied(post('read'));
  await denied(post('post',[]));
  await denied(post('post',[-1]));
  await open(pages.post);
  await confirm(pages.post,'#btnPostBatchMatched');

  const posted=(await get()).rows[0];
  expect(posted.match_status).toBe('posted');
  await denied(post('post'));
  for(const who of ['fee','review','post','read'])await denied(reverse(who));
  await denied(reverse('reverse',''));
  await open(pages.reverse);
  await pages.reverse.locator('#scrollRowsTbody summary').click();
  await pages.reverse.locator('#scrollRowsTbody textarea').fill('DEV_TEST_bank_return_001 confirmed bank return');
  await confirm(pages.reverse,'.btn-return-statement');

  const returned=(await get()).rows[0];
  expect(returned.match_status).toBe('resolved');
  expect(returned.posted_payment_id).toBe(posted.posted_payment_id);
  await denied(reverse('reverse'));
  await denied(post('post'));
  await Promise.all(Object.values(pages).map(p=>p.context().close()));
});
