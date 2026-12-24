const { chromium } = require('playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');

(async () => {
    const root = '../student_management/assets/';
    const sheets = fs.readdirSync(root+'css').filter(f=>f.endsWith('.css') && !/^(print_|id_card_print|public_|student_portal|staff_workspace|style\.)/.test(f));
    const browser = await chromium.launch({channel:'chrome'});
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror',err=>errors.push(err.message));
        await page.route('**/*',route=>{
            const path = new URL(route.request().url()).pathname;
            if (path==='/') return route.fulfill({contentType:'text/html',body:`<!DOCTYPE html>
                <meta charset="utf-8"><link rel="stylesheet" href="/assets/css/staff_workspace.css">
                <script src="/assets/vendors/chart.js/chart.umd.js"></script>
                <script defer src="/assets/js/staff_theme.js"></script>
                <body><main id="module-content" class="sa-module-page">
                <div class="learn-page"><div class="learn-head"><p>Test subtitle</p></div></div>
                <div class="db-card"><input type="text"><table><tbody><tr><td>Record</td></tr></tbody></table></div>
                <div class="modal-content">Modal</div><div class="select2-dropdown">Choices</div></main></body>`});
            if (path !== '/assets/vendors/chart.js/chart.umd.js' && !/^\/assets\/(css|js)\/[\w.-]+$/.test(path)) return route.abort();
            return route.fulfill({path:'../student_management'+path});
        });
        await page.goto('http://localhost/');
        await page.evaluate(()=>{
            const canvas=document.createElement('canvas');
            document.querySelector('main').append(canvas);
            window.sample=new Chart(canvas,{type:'bar',data:{labels:['A'],datasets:[{data:[5]}]},
                options:{animation:false,responsive:false,scales:{x:{ticks:{color:'#335577'}}}}});
            document.documentElement.dataset.workspaceTheme='dark';
        });
        const add = async files => {
            await page.evaluate(async files=>{
                await Promise.all(files.map(f=>new Promise((resolve,reject)=>{
                    const link=document.createElement('link');
                    link.rel='stylesheet'; link.href='/assets/css/'+f;
                    link.onload=resolve; link.onerror=reject; document.head.append(link);
                })));
                window.dispatchEvent(new CustomEvent('scholaraims:module-loaded'));
            },files);
            await page.waitForFunction(count=>document.querySelectorAll('style[data-sw-palette]').length>=count,files.length,{timeout:8000});
        };
        await add(['learning_workspace.css']);
        const color=()=>page.locator('.learn-head p').evaluate(el=>getComputedStyle(el).color);
        assert.notEqual(await color(),'rgb(96, 115, 144)');
        await add(sheets.filter(f=>f!=='learning_workspace.css'));
        await page.waitForFunction(count=>document.querySelectorAll('style[data-sw-palette]').length===count,sheets.length,{timeout:8000});
        const colors = await page.evaluate(()=>['body','main','.db-card','input','td','.modal-content','.select2-dropdown'].map(s=>getComputedStyle(document.querySelector(s)).backgroundColor));
        assert(colors.every(c=>Number(c.match(/\d+/)[0])<100),JSON.stringify(colors));
        assert.equal(await page.evaluate(()=>sample.options.scales.x.ticks.color),'#bdcce5');
        await page.evaluate(()=>{
            const canvas=document.createElement('canvas');
            document.querySelector('main').append(canvas);
            window.lateChart=new Chart(canvas,{type:'line',data:{labels:['Mon'],datasets:[{data:[0]}]},
                options:{animation:false,responsive:false,scales:{x:{grid:{display:false}},y:{beginAtZero:true}}}});
        });
        await page.waitForFunction(()=>lateChart.options.scales.x.ticks.color==='#bdcce5',null,{timeout:3500});
        // Simulate a module adding, replacing and removing CSS after navigation.
        await page.evaluate(()=>{
            const style=document.createElement('style');
            style.id='late-sheet';
            style.textContent='#late { --page-surface:white; --page-ink:#152438; color:var(--page-ink); background:var(--page-surface); }';
            const probe=document.createElement('div');
            probe.id='late';
            document.querySelector('main').append(probe);
            document.head.append(style);
        });
        const late=()=>page.locator('#late').evaluate(el=>{
            const style=getComputedStyle(el);
            return [style.backgroundColor,style.color].map(v=>Number(v.match(/\d+/)[0]));
        });
        const [bg,ink]=await late();
        assert(bg<80 && ink>180);
        await page.evaluate(()=>document.querySelector('#late-sheet').textContent='#late { background:white; color:black; }');
        assert.deepEqual(await late(),[22,224]);
        await page.evaluate(()=>document.querySelector('#late-sheet').remove());
        assert.equal(await page.locator('#late').evaluate(el=>getComputedStyle(el).backgroundColor),'rgba(0, 0, 0, 0)');
        await page.evaluate(()=>document.documentElement.dataset.workspaceTheme='light');
        await page.waitForFunction(()=>!document.querySelector('style[data-sw-palette]'));
        assert.equal(await color(),'rgb(96, 115, 144)');
        assert.equal(await page.evaluate(()=>sample.options.scales.x.ticks.color),'#335577');
        assert.notEqual(await page.evaluate(()=>lateChart.options.scales.x.ticks.color),'#bdcce5');
        assert.deepEqual(errors,[]);
        console.log('Theme switching, modal, table, form and dynamic CSS checks passed for',sheets.length,'stylesheets');
    } finally { await browser.close(); }
})();
