const fs=require('node:fs');
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const dir=process.argv[2];
assert(/^test-results\/DEV_TEST_theme_[a-f0-9]+$/.test(dir));
const root='../student_management/assets/';
(async()=>{
 const browser=await chromium.launch({channel:'chrome'});
 try{
 const width=Number(process.argv[3]||1440);
 const page=await browser.newPage({viewport:{width,height:900}});
 const styles=['staff_workspace','app_shell','academic_workspace','workspace_fields','app_page_loaders','ui_typography','ui_components','announcement_popup'];
 const base=styles.map(s=>'<link rel="stylesheet" href="/assets/css/'+s+'.css">');
 base.splice(1,0,'<link rel="stylesheet" href="/assets/vendors/bootstrap/css/bootstrap.min.css">');
 await page.route('**/*',route=>{
    const path=new URL(route.request().url()).pathname;
    if(path==='/')return route.fulfill({contentType:'text/html',body:'<!doctype html><html data-bs-theme="dark" data-workspace-theme="dark"><head>'+base.join('')+'<script defer src="/assets/js/staff_theme.js"></script></head><body><div id="main-wrapper"><div class="body-wrapper"><div id="module-content"></div></div></div></body></html>'});
    if(/^\/assets\/[\w./-]+\.(css|js)$/.test(path)&&fs.existsSync(root+path.slice(8)))return route.fulfill({path:root+path.slice(8)});
    return route.abort();
 });
 await page.goto('http://localhost/');
 const results=[];
 for(const file of fs.readdirSync(dir).filter(f=>/^\d+\.json$/.test(f))){
    const [name,body]=JSON.parse(fs.readFileSync(dir+'/'+file,'utf8'));
    const css=[...body.matchAll(/assets\/css\/([\w.-]+\.css)/g)].map(m=>m[1]).filter(f=>fs.existsSync(root+'css/'+f));
    const result=await page.evaluate(async ({body,css})=>{
      const host=document.querySelector('#module-content');
      host.replaceChildren();
      const template=document.createElement('template');
      template.innerHTML=body;
      template.content.querySelectorAll('link,script,iframe,embed,object,meta,base,video,audio,source,img').forEach(el=>el.remove());
      for(const el of template.content.querySelectorAll('*'))for(const attr of el.getAttributeNames())if(attr.startsWith('on'))el.removeAttribute(attr);
      const sheets=css.map(f=>new Promise(done=>{
        const link=document.createElement('link');
        link.rel='stylesheet';link.href='/assets/css/'+f;link.onload=link.onerror=done;host.append(link);
      }));
      host.append(template.content);
      const modals=host.querySelectorAll('.modal');
      modals.forEach(el=>{el.classList.add('show');el.style.setProperty('display','block','important');el.style.position='relative';});
      host.querySelectorAll('details').forEach(el=>el.open=true);
      host.querySelectorAll('.tab-pane').forEach(el=>el.classList.add('active','show'));
      await Promise.all(sheets);
      dispatchEvent(new CustomEvent('scholaraims:module-loaded'));
      await new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done)));
      for(const a of document.getAnimations())if(a instanceof CSSTransition)a.finish();
      const hits=new Set();
      const rgb=c=>c.match(/[\d.]+/g)?.map(Number)||[0,0,0,0];
      const light=parts=>parts.slice(0,3).reduce((s,v,i)=>{
          const c=v/255;
          return s+[.2126,.7152,.0722][i]*(c<=.04045?c/12.92:((c+.055)/1.055)**2.4);
      },0);
      const selector=el=>el.tagName+'.'+String(el.className).split(' ').slice(0,3).join('.');
      let searches=0;
      for(const el of host.querySelectorAll('*')){
        if(!el.offsetWidth||!el.offsetHeight||el.closest('.print-sheet,.document-canvas,.id-card-canvas,.qr-code,.print-page,.preset-swatch,[class*="preview-stage"]'))continue;
        const st=getComputedStyle(el);
        const bg=rgb(st.backgroundColor);
        if((bg[3]??1)>.85&&light(bg)>.65&&el.offsetWidth>=30&&el.offsetHeight>=12)hits.add('white '+selector(el));
        if(el.matches('input[type=search],input[placeholder*="search" i]')){
            searches++;
            const p=getComputedStyle(el.parentElement);
            if(parseFloat(p.borderTopWidth)>0&&el.parentElement.children.length>1&&el.parentElement.offsetHeight<70&& (bg[3]??1)>.6)hits.add('double '+selector(el.parentElement));
        }
        if(![...el.childNodes].some(n=>n.nodeType===3&&n.textContent.trim())||el.closest('button:disabled,option'))continue;
        let left=1,surf=[0,0,0];
        for(let p=el;p&&left>.01;p=p.parentElement){
            const color=rgb(getComputedStyle(p).backgroundColor),alpha=color[3]??1;
            for(let i=0;i<3;i++)surf[i]+=left*alpha*color[i];
            left*=1-alpha;
        }
        const a=light(rgb(st.color)),b=light(surf);
        if((Math.max(a,b)+.05)/(Math.min(a,b)+.05)<4.5)hits.add('dim '+selector(el.parentElement)+' > '+selector(el)+' '+st.color+' on '+surf.map(Math.round));
      }
      return {modals:modals.length,searches,hits:[...hits],css};
    },{body,css});
    results.push({name,...result});
 }
 fs.writeFileSync(dir+'/checks-'+width+'.json',JSON.stringify(results,null,2));
 console.log('pages',results.length,'modals',results.reduce((s,r)=>s+r.modals,0),'searches',results.reduce((s,r)=>s+r.searches,0),'flagged',results.filter(r=>r.hits.length).length);
 console.log([...new Set(results.flatMap(r=>r.hits))].join('\n'));
 assert(results.length>0 && results.every(r=>!r.hits.length),'Review flagged surfaces');
 }finally{await browser.close()}
})();
