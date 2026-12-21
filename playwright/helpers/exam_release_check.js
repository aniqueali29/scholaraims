const {expect}=require('@playwright/test');

// A03 uses a dedicated synthetic cycle with a single published candidate.
async function checkGazette(page, policy) {
    const paper=page.locator('#academic-policies .ap-row').filter({hasText:/DEV_TEST_A03 ·/});
    await paper.locator('[data-do=gazette]').click();
    await expect(page.getByRole('heading',{name:/Published gazette/})).toBeVisible();
    await expect(page.getByText('DEV_TEST_A03',{exact:true})).toBeVisible();
    await expect(page.getByText('Revision 1 · Current',{exact:true})).toBeVisible();
    const row=page.locator('#ap-published article');
    await expect(row).toHaveCount(1);
    for(const text of ['DEV_TEST_Pupil','DEV_TEST Composite',policy+' v1','pass · 82.20% · A+',
        'written 80/100 (50% weight)','practical 42/50 (30% weight)','oral 17/20 (20% weight)']) {
        await expect(row).toContainText(text);
    }
}

async function checkTranscript(page, policy) {
    const result=page.locator('[aria-labelledby=published-exams] article')
        .filter({hasText:policy+' v1 · Release 1 ·'}).filter({hasText:'DEV_TEST Composite'});
    await expect(result).toHaveCount(1);
    await expect(result.locator('.text-primary')).toHaveText('Pass · 82.20% · Grade A+');
    await result.locator('summary').click();
    const marks=['80 / 100 · 50% weight','42 / 50 · 30% weight','17 / 20 · 20% weight'];
    for (const print of [false,true]) {
        await page.emulateMedia({media:print?'print':'screen'});
        const list=result.locator(print?'div.d-print-block dl':'details dl');
        await expect(list).toBeVisible();
        await expect(list.locator('dt')).toHaveText(['written','practical','oral']);
        await expect(list.locator('dd')).toHaveText(marks);
    }
    await page.emulateMedia({media:'screen'});
    await result.locator('summary').click();
}

module.exports={checkGazette,checkTranscript};
