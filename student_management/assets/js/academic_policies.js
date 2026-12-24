(() => {
    'use strict';
    const root = document.getElementById('academic-policies');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = '1';
    const q = selector => root.querySelector(selector);
    const all = selector => [...root.querySelectorAll(selector)];
    const body = q('.ap-body'), error = q('.ap-error'), status = q('.ap-status');
    const edit = root.dataset.edit === '1', review = root.dataset.review === '1';
    const presets = JSON.parse(root.dataset.templates);
    const states = {pending:'Awaiting roster review', frozen:'Roster frozen', draft:'Draft', submitted:'Awaiting review', approved:'Approved', rejected:'Rejected', superseded:'Superseded'};
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const icons={assignments:'diagram-project',impact:'chart-column',pilots:'calendar-check',save:'floppy-disk',compare:'play',plan:'check',check:'list-check'};
    const btn = (action,label,id='',style='outline-primary') =>
        '<button type="button" class="btn btn-sm btn-'+style+'" data-do="'+action+'" data-id="'+esc(id)+'">'+
        (icons[action]?'<i class="fas fa-'+icons[action]+'" aria-hidden="true"></i> ':'')+label+'</button>';
    const metric=(n,label,icon)=>'<i aria-hidden="true" class="fas fa-'+icon+'"></i><span><strong>'+n+'</strong>'+label+'</span>';
    const chip = state => '<span class="ap-chip ap-'+esc(state)+'">'+esc(states[state])+'</span>';
    const input = (name,label,value,attrs='inputmode="decimal"') =>
        '<label>'+label+'<input class="form-control" name="'+name+'" value="'+esc(value)+'" '+attrs+'></label>';
    let records = [], current, history, base, expected, busy=false, dirty=false, previewed=false;
    async function api(action,params={}) {
        const url = window.getAjaxTargetUrl?.('academic_policies_ajax.php') || 'academic_policies_ajax.php';
        const response = await fetch(url,{method:'POST',headers:{'Content-Type':'application/json',
            'X-CSRF-Token':root.dataset.csrf,'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify({action,...params})});
        if (!root.isConnected) throw new Error('Page closed.');
        if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Refresh the page and check your session.');
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.message || 'Request failed.');
        return data.data;
    }
    const tools=q('#ap-tools');
    const title=q('.sa-page-title span'), subtitle=q('.sa-page-subtitle');
    const homeTitle=title?.textContent, homeSubtitle=subtitle?.textContent;
    let assignmentOverview;
    function policySteps() {
        const pending=records.filter(r=>r.state==='submitted').length;
        return [
            [root.dataset.activate==='1','setup','Exam setup','Check staff coverage and independent reviewers.'],
            [edit,'new','Create policy',stored('draft-0')?'Continue your unfinished draft in this tab.':'Choose a template, test the scoring rules and save a draft.'],
            [edit||review,'reviewQueue','Review & approval',pending ?
                pending+' awaiting review. A different person must approve each draft.' :
                edit?'Open a saved draft, preview marks and submit for independent approval.':'Review submitted drafts from other authors.'],
            [root.dataset.assign==='1','assignments','Plan assignments',!assignmentOverview ? 'Check approved versions and assignment scope.' : assignmentOverview.versions.length ?
                'Choose an approved version, check scope conflicts and save.' : 'No approved version yet. Get approval before assigning.'],
            [register||freeze,'papers','Exam cycles',assignmentOverview?.rows?.length===0 ?
                'No assignments yet. Assign an approved policy before registering papers.' :
                'Check assignment dates, register papers and review rosters before activation.'],
            [root.dataset.teaching==='1','teaching','My exam papers','Enter marks when your assigned window opens.']
        ].filter(([allowed])=>allowed);
    }
    function policyActions() {
        const steps=policySteps();
        if (!steps.length) return '';
        const item=([,action,label,hint],index)=>{
            const badge='<b aria-hidden="true">'+(index+1)+'</b>';
            return '<button type="button" data-do="'+action+'" data-id="0" aria-label="'+esc(label)+'" aria-describedby="ap-hint-'+action+'">'+
                badge+'<span>'+esc(label)+'<small id="ap-hint-'+action+'">'+esc(hint)+'</small></span></button>';
        };
        return '<button type="button" class="btn btn-sm btn-primary rounded-pill" popovertarget="ap-tool-list" id="ap-tool-toggle" aria-label="Policy actions" title="Policy actions">'+
            '<i class="fas fa-layer-group" aria-hidden="true"></i><span>Policy actions</span><i class="fas fa-chevron-down" aria-hidden="true"></i></button>'+
            '<nav popover="auto" id="ap-tool-list" aria-label="Policy actions">'+
            '<div class="ap-tool-heading">Recommended order for your role<small>Open any step or return to it later.</small></div>'+steps.map(item).join('')+'</nav>';
    }
    const legacyBack=['legacy','Legacy policies'];
    const paperBack=()=>['papers',operational?'Back to list':'Exam cycles'];
    function headerButton(action,label,icon,primary=false,id='') {
        return '<button type="button" class="btn btn-sm btn-'+(primary?'primary':'outline-primary')+'" data-do="'+action+
            '" data-id="'+esc(id)+'" aria-label="'+esc(label)+'" title="'+esc(label)+'">'+
            '<i class="fas fa-'+icon+'" aria-hidden="true"></i><span>'+esc(label)+'</span></button>';
    }
    const refreshButton=action=>headerButton(action,'Refresh','rotate-right');
    const registerButton=()=>headerButton('newpaper',stored('registration')?'Resume registration':'Register paper','plus',true);
    function detailPage(name,back,description,html,actions='') {
        render(html,false,name,back,description,actions);
    }
    function render(html, dashboard=false, page="", back=null, description="", headerActions="") {
        locationState=dashboard?{action:'dashboard'}:null;
        body.innerHTML = html;
        sectionGuide();
        dirty=false;
        previewed=false;
        if (tools) {
            const [action,label,id='']=back || ['back',workspace==='policies'?'Back to policies':'Dashboard'];
            const showReturn=back || (page && workspace==='policies' && root.dataset.teacherOnly!=='1');
            const returnButton=showReturn?
                '<button type="button" class="ap-return btn btn-sm btn-outline-primary rounded-pill" data-do="'+action+'" data-id="'+esc(id)+'" aria-label="'+esc(label)+'" title="'+esc(label)+'">'+
                '<i class="fas fa-arrow-left" aria-hidden="true"></i><span>'+esc(label)+'</span></button>':'';
            const actions=workspace==='overview' && q('.ap-overview') ? refreshButton('refreshOverview')+policyActions() :
                dashboard ? refreshButton('refreshRegister')+(edit?headerButton('new','Create policy','plus',true):'') : headerActions;
            tools.innerHTML=returnButton+actions;
            tools.parentElement.hidden=!tools.childElementCount;
            if (title) title.textContent=page || homeTitle;
            if (subtitle) subtitle.textContent=description || (page && page!==homeTitle ? homeTitle : homeSubtitle);
        }
        root.dataset.unsaved='0';
        root.scrollIntoView({block:'start'});
    }
    function policyPage(name,content) {
        render(content,false,name,workspace==='legacy'?legacyBack:null);
    }
    let entryItems=[], curriculum=[], categories=[];
    async function overview() {
        const pages = JSON.parse(root.dataset.pages);
        const session = Number(root.dataset.session);
        const [versions, available, plan] = await Promise.all([
            api('dashboard'),
            pages.calendar && session ? api('papers',{review:freeze}) : [],
            root.dataset.assign==='1' ? api('assignments').catch(()=>null) : null
        ]);
        records=versions;
        assignmentOverview=plan;
        const count = state => versions.filter(v=>v.state===state).length;
        const registerUrl = state => pages.policies.module + '?policy_status=' + state;
        const link = (key,label) => {
            const url = esc(key==='policies' ? registerUrl('all') : pages[key].module);
            return '<a class="btn btn-outline-primary rounded-pill" href="'+url+'" data-module="'+url+'">'+
                esc(label)+' <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i></a>';
        };
        const stats = [['all','All policies','layer-group'],['draft','Drafts','pen-to-square'],
            ['submitted','Awaiting review','hourglass-half'],['approved','Approved','circle-check']];
        const attention = versions.filter(v=>['submitted','rejected','draft'].includes(v.state));
        const policyPanel = '<section class="ap-card"><h3>Policy follow-up</h3><p>Latest versions across all sessions</p>'+
            (attention.length ? attention.slice(0,5).map(v=>'<div class="ap-row"><div><strong>'+esc(v.code)+
                '</strong><small>Version '+esc(v.version_no)+'</small></div>'+chip(v.state)+'</div>').join('')+
                (attention.length>5?'<p>Showing 5 of '+attention.length+' policies needing attention.</p>':'') :
                '<p class="ap-empty">'+(versions.length?'No policies need follow-up.':edit?
                    'Choose Policy actions → Create policy to get started.':'No policies have been created yet.')+'</p>')+
            '<div class="d-flex gap-2 flex-wrap">'+link('policies','Open policies')+
            (pages.assessments ? link('assessments','Internal assessments') : '')+'</div></section>';
        let exams = '';
        const missing = JSON.parse(root.dataset.calendarRequirements || '[]');
        if (!pages.calendar && missing.length) {
            exams = '<section class="ap-card"><h3>Exam Calendar access</h3>'+
                '<p>These requirements are missing for the calendar and related exam pages.</p>'+
                '<ul>'+missing.map(label=>'<li>'+esc(label)+'</li>').join('')+'</ul>'+
                '<small>For access, ask your administrator to review Registration &amp; Examinations in Staff Management.</small></section>';
        }
        if (pages.calendar) {
            const rows = available.filter(p=>Number(p.session_id)===session);
            const scheduled = rows.filter(p=>p.slot_id).length;
            const frozen = rows.filter(p=>p.state==='frozen').length;
            const indicators = [['Papers registered',rows.length],['Rosters frozen',frozen],
                ['Awaiting roster review',rows.filter(p=>p.state==='pending').length],['Papers scheduled',scheduled]];
            exams = '<section class="ap-card"><h3>Exam readiness</h3><p>'+esc(root.dataset.sessionName || 'Selected session')+'</p>'+
                (!session?'<p class="ap-empty">Select an academic session to see exam readiness.</p>':
                !rows.length?'<p class="ap-empty">No papers registered for this session.</p>':
                indicators.map(([label,n])=>'<div class="ap-row"><span>'+label+'</span><strong>'+n+'</strong></div>').join(''))+
                link('calendar','Open calendar')+'</section>';
        }
        render('<div class="ap-overview"><div class="ap-stats">'+stats.map(([state,label,icon])=>{
            const url=esc(registerUrl(state));
            return '<a class="ap-card" href="'+url+'" data-module="'+url+'">'+
                metric(state==='all'?versions.length:count(state),label,icon)+'</a>';
        }).join('')+'</div><div class="ap-overview-panels">'+
            policyPanel+exams+'</div></div>');
    }

    // Explicit dashboard links take precedence over the last workspace saved in this tab.
    const requestedStatus = new URLSearchParams(window.location.search).get('policy_status');
    const fromCard = root.dataset.workspace==='policies' && ['all','draft','submitted','approved','rejected'].includes(requestedStatus);
    let registerSearch='';
    let registerStatus = fromCard && requestedStatus!=='all' ? requestedStatus : '';
    async function dashboard() {
        if (root.dataset.teacherOnly==='1') return teachingList();
        await loadPolicyData();
        renderRegister();
    }
    async function loadPolicyData() {
        delegation=null;
        [records,entryItems] = await Promise.all([api('dashboard'),api('entry_items')]);
        if (root.dataset.assign==='1') {
            const config=await api('assignments');
            assignmentOverview={versions:config.versions,rows:config.rows,sessions:config.sessions};
            categories=config.categories||[];
            curriculum=config.subjects.filter(s=>Number(s.technology_id)>0).map(s=>({id:Number(s.id),credits:Number(s.credit_hours),
                label:[config.programs.find(p=>Number(p.id)===Number(s.technology_id))?.name,s.class_name,s.section,s.name,s.code,'#'+s.id].filter(Boolean).join(' · ')}));
        }
    }
    function renderRegister() {
        const recovery=(edit?unfinishedIds():[]).map(id=>{
            const draft=stored('draft-'+id);
            const code=draft?.fields?.code?.[0] || (id?'Revision #'+id:'New policy');
            return '<div class="ap-card ap-line"><div><strong>'+esc(code)+'</strong><small>Unfinished in this tab · '+
                esc(draftSteps[draft.step] || 'All fields')+'</small></div><div class="ap-bands">'+
                btn('resume','Resume draft',id,'primary')+btn('discard','Discard',id,'outline-danger')+'</div></div>';
        }).join('');
        render(recovery+'<section class="ap-card ap-register"><div class="ap-line"><div><h3 id="ap-register-heading">Policy register</h3><small>Latest versions · <span id="ap-count" aria-live="polite"></span> shown</small></div>'+
            '</div>'+
            '<div class="ap-line"><div class="ap-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" class="form-control" aria-label="Search policy code" placeholder="Search by policy code" id="ap-search"></div>'+
            '<select class="form-select" aria-label="Filter by latest state" id="ap-state"><option value="">All statuses</option>'+
            Object.entries(states).filter(([k])=>['draft','submitted','approved','rejected'].includes(k)).map(([k,v])=>'<option value="'+k+'">'+v+' ('+records.filter(r=>r.state===k).length+')</option>').join('')+
            '</select></div><div id="ap-list"></div></section>',true);
        q('#ap-search').value=registerSearch;
        q('#ap-state').value=registerStatus;
        filter();
    }
    let coverage;
    async function setupStep(step) {
        if (!step || !coverage) coverage=await api('setup_coverage');
        const checks=coverage.checks;
        const gaps=checks.filter(c=>!c.optional && !c.covered).length;
        const heading=['Check staff coverage','Prepare policies and assignments','Rehearse and activate'][step];
        const steps=['Staff coverage','Policy setup','Rehearsal'];
        const required=checks.filter(c=>!c.optional).length;
        const report=checks.map(c=>'<li><strong>'+esc(c.label)+(c.optional?' · Optional':'')+'</strong>'+
            '<span class="ap-chip '+(c.covered?'ap-approved':'ap-rejected')+'">'+(c.covered?'Covered':'Needs staff')+'</span>'+
            '<div class="ap-roles"><span>'+Number(c.required)+' distinct '+(c.required===1?'person':'people')+' required</span>'+
            Object.entries(c.counts).map(([role,n])=>'<span>'+esc(role)+' <b>'+Number(n)+'</b></span>').join('')+'</div></li>').join('');
        const task=(title,text,actions='')=>'<div class="ap-task"><div><h4>'+title+'</h4><p>'+text+'</p></div><div class="ap-bands">'+actions+'</div></div>';
        const pages=[
            '<div class="ap-coverage-summary '+(gaps?'ap-gap':'')+'"><i aria-hidden="true" class="fas fa-'+(gaps?'triangle-exclamation':'circle-check')+'"></i><span>'+(gaps?gaps+' required '+(gaps===1?'step needs':'steps need')+' more independent staff. '+checks.filter(c=>!c.optional&&!c.covered).map(c=>esc(c.label)).join(', '):'All required steps have staff coverage.')+
            '</span><strong>'+(required-gaps)+' of '+required+' covered</strong></div>'+
            task('Review staff roles',gaps?'Ask an administrator to assign the missing roles, then refresh coverage. You can still prepare a draft.':'Continue to policy setup. The author and reviewer must be different people.',
                btn('coverageDetails','View staff details')+btn('setup','Refresh coverage',0))+
            '<dialog class="ap-coverage" aria-labelledby="ap-report-title">'+
            '<form method="dialog"><i class="fas fa-user-group" aria-hidden="true"></i><div><h3 id="ap-report-title">Staff coverage</h3>'+
            '<small>'+(required-gaps)+' of '+required+' required steps covered</small></div>'+
            '<button autofocus aria-label="Close staff coverage"><i class="fas fa-xmark" aria-hidden="true"></i></button></form>'+
            '<div class="ap-coverage-body" tabindex="0" role="region" aria-label="Staffing by step">'+
            '<p>Counts include active staff with the required access. One person may qualify for several roles. Each approval checks for conflicts.</p>'+
            '<ul>'+report+'</ul></div></dialog>',
            task('1. Create a draft','Choose a template, set the pass mark and distribute 100% across assessments.',edit?btn('new','Create policy','','primary'):'Ask a policy author.')+
            task('2. Test and submit','Open a draft, enter sample marks and calculate a preview. Submit it for another reviewer to approve.',btn('back','View policies'))+
            task('3. Assign the approved version','Select the session, program and subject. Check for conflicts before saving. Unrestricted fields include every option.',root.dataset.assign==='1'?btn('assignments','Plan assignments'):'Ask a policy coordinator.'),
            task('1. Compare outcomes','Check the impact on existing marks and investigate unexpected changes.',root.dataset.impact==='1'?toolLink('impact','Impact analysis')+toolLink('pilots','Policy pilots'):'')+
            task('2. Prepare the exam cycle','Register papers, freeze reviewed rosters and check eligibility and holds. A second officer must confirm activation.',register||freeze?btn('papers','Exam cycles'):'Ask the exam registrar.')+
            '<p>Moving through this guide does not activate a cycle.</p>'
        ];
        policyPage('Examination setup',
            '<section class="ap-card ap-setup">'+stepNav(steps,step,'setup')+
            '<h3 tabindex="-1" id="ap-setup-title">'+stepTitle(steps,step,heading)+'</h3>'+pages[step]+
            '<div class="ap-actions">'+(step?btn('setup','← '+steps[step-1],step-1):'')+
            (step<2?btn('setup',steps[step+1]+' →',step+1,'primary'):btn('back','Return to policies','','primary'))+'</div></section>');
        locationState={action:'setup',id:step};
    }
    function stepTitle(labels,index,title) {
        return '<span class="ap-step-count">Step '+(index+1)+' of '+labels.length+'</span> '+esc(title);
    }
    function stepNav(labels,index,action) {
        const names={setup:'Examination setup',draftStep:'Policy creation'};
        return '<nav class="ap-steps ap-steps-'+action+'" aria-label="'+names[action]+' steps">'+labels.map((label,i)=>
            '<button type="button" data-do="'+action+'" data-id="'+i+'" aria-label="Step '+(i+1)+' · '+esc(label)+'" class="'+
            (i<index?'ap-before':'')+'" '+(index===i?'aria-current="step"':'')+'><span>'+(i+1)+'</span><strong>'+esc(label)+'</strong></button>'
        ).join('')+'</nav>';
    }
    // Move within a form without submitting it or rebuilding unsaved controls.
    function sectionGuide() {
        const guides={
            'ap-planner':[['Policy & scope','#ap-version'],['Dates','#ap-start'],['Conflict check','[data-do=check]']],
            'ap-cycle':[['Cycle','#ap-existing'],['Dates','[name=registration_from]'],['Paper','#ap-program'],['Preview','[data-do=previewpaper]']],
            'ap-schedule':[['Date & time','[name=date]'],['Rooms & staff','#ap-rooms input'],['Seating','[data-do=autoseats]'],['Booking','[data-do=saveslot]']],
            'ap-permits':[['Issuance','.ap-notice'],['Reason','#ap-permit-reason'],['Candidates','#ap-permit-search']],
            'ap-sheet':[['Candidates','#ap-find'],['Marks','.ap-mark-list'],['Decision','#ap-review-note'],['Actions',':scope > .ap-actions']],
            'ap-roster':[['Paper','h3'],['Candidates','#ap-person'],['Submit',':scope > .ap-actions']],
            'ap-version-guide':[['Rules','h3'],['Changes','#ap-reference'],['Examples','#ap-examples,.ap-submitted-examples'],['Preview','[data-do=preview]'],['Decision','textarea']],
            'ap-release-guide':[['Cycle','h3'],['Results','#ap-release-search'],['Decision','#ap-release-note']],
            'ap-entry-guide':[['Evidence','h3'],['Candidates','#ap-entry-search'],['Decisions','.ap-actions']]
        };
        for (const [id,steps] of Object.entries(guides)) {
            const form=q('#'+id);
            if (form) attachSections(form,steps);
        }
    }
    function toolStep(card,index) {
        const tool=card.dataset.tool;
        card.dataset.step=String(index);
        for (const pane of card.querySelectorAll('[data-pane]')) pane.hidden=Number(pane.dataset.pane)!==index;
        if (tool==='impact') {
            if (index!==2) {
                locationState.mode=null;
                locationState.returnComparison=false;
            }
            q('#ap-report').hidden=index!==2;
            locationState.step=index;
            tools.innerHTML=locationState.mode==='job'?refreshButton('myimpact'):
                headerButton('myimpact','My latest summary','chart-column',true);
            card.querySelector('[data-do=returnComparison]').hidden=!(locationState.mode==='job' && locationState.returnComparison);
            const previous=card.querySelector('[data-pane="2"] [data-do=toolStep]');
            previous.textContent=locationState.mode==='job'?'← Selection':'← Scenario';
            previous.dataset.id=locationState.mode==='job'?'0':'1';
            const selected=id=>q(id).selectedOptions[0]?.textContent;
            const summary=[selected('#ap-session'),q('#ap-start').value,selected('#ap-program'),selected('#ap-subject')];
            if (index===2) summary.push(selected('#ap-version'));
            for (const el of all('.ap-scope-summary')) el.textContent=locationState.mode==='job' && index===2
                ? 'Latest summary across all sessions. Its scope is shown below.' : summary.join(' · ');
        }
        if (tool==='legacy' && index) {
            locationState.step=index;
            if (index===1) conversion=null;
        }
    }
    function toolButtons(index,next) {
        return '<div class="ap-actions ap-tool-actions">'+(index?btn('toolStep','← Previous',index-1):'')+
            (next?btn('toolStep',next+' →',index+1,'primary'):'')+'</div>';
    }
    function validateImpact() {
        const session=plan.sessions.find(s=>Number(s.id)===Number(q('#ap-session').value));
        const day=q('#ap-start').value;
        if (!session || !day || day<session.start_date || (session.end_date && day>session.end_date))
            invalidField(q(session?'#ap-start':'#ap-session'),'Choose a session and a reference date within that session.');
        if (['#ap-program','#ap-subject'].some(id=>q(id).value==='')) throw Error('Confirm the program and subject selection.');
    }
    async function moveTool(button,index) {
        const card=button.closest('[data-tool]');
        const tool=card.dataset.tool;
        if (tool==='legacy' && index===0) return legacyInventory();
        if (tool==='legacy' && index>1 && !conversion) throw Error('Preview the mapping first.');
        if (tool==='impact' && index===1) {
            if (card.dataset.step==='2' && locationState.mode==='job' && !Number(q('#ap-session').value)) index=0;
            else validateImpact();
        }
        toolStep(card,index);
        const pane=card.querySelector('[data-pane]:not([hidden])');
        if (pane) pane.tabIndex=-1;
        return pane;
    }
    function attachSections(form,options) {
        if (form.querySelector('.ap-jump')) return;
        const steps=options.filter(([,selector])=>form.querySelector(selector));
        if (steps.length<2) return;
        form.insertAdjacentHTML('afterbegin','<nav class="ap-jump" aria-label="Jump to section"><span>Jump to</span>'+
            steps.map(([label],i)=>'<button type="button" data-id="'+i+'">'+esc(label)+'</button>').join('')+'</nav>');
        const buttons=[...form.querySelectorAll('.ap-jump button')];
        buttons.forEach((button,i)=>button.addEventListener('click',event=>{
            event.stopPropagation();
            let target=form.querySelector(steps[i][1]);
            if (!target) return;
            if (target.disabled) target=target.closest('.ap-grid') || target.parentElement;
            for (let details=target.closest('details'); details; details=details.parentElement.closest('details')) details.open=true;
            if (target && target.tabIndex<0) target.tabIndex=-1;
            target?.focus({preventScroll:true});
            target?.scrollIntoView({block:'center'});
        }));
    }
    function filter() {
        const state=q('#ap-state').value, term=q('#ap-search').value.trim().toUpperCase();
        registerStatus=state;
        q('#ap-register-heading').textContent=state==='submitted'?'Review & approval':'Policy register';
        registerSearch=q('#ap-search').value;
        const rows=records.filter(r=>(!state || r.state===state) && r.code.toUpperCase().includes(term));
        q('#ap-count').textContent=rows.length+' of '+records.length;
        q('#ap-list').innerHTML=rows.map(r=>'<div class="ap-row"><div><strong>'+esc(r.code)+'</strong><small>Version '+r.version_no+
            (r.last_approved?' · Last approved v'+r.last_approved:' · No approval yet')+'</small></div>'+chip(r.state)+
            btn('open',state==='submitted' && review && r.author_id && Number(r.author_id)!==Number(root.dataset.actor)?'Review policy':'View policy',r.id)+'</div>').join('') || '<p class="ap-empty">'+
            (state==='submitted'?'No policies awaiting review.':records.length?'No policies match these filters.':edit?'Choose Create policy beside Refresh to start with a template.':'No scoring templates yet.')+'</p>';
    }
    let conversion, legacyPage;
    async function legacyInventory() {
        const {sources,inventory:s,sessions}=await api('conversion_inventory');
        render(
            '<section class="ap-card" data-tool="legacy"><h3>Conversion review</h3><p>Copy a policy into a draft for independent review. Historical marks remain unchanged.</p>'+
            '<p>'+s.active+' active policies · '+s.active_defaults+' active defaults · '+s.label_only_clearance_rules+' fee labels without item IDs</p>'+
            (sources.map(p=>'<div class="ap-row"><strong>'+esc(p.name)+' #'+p.id+'</strong><span>'+(!p.is_active?'Inactive':p.is_default?'Default':'Active')+
                '</span>'+btn('inspectlegacy','Review policy',p.id)+'</div>').join('')||'<p>No legacy policies found.</p>')+'</section>'+
            '<section class="ap-card"><h3>Historical results</h3><p>'+s.result_count+' recorded · '+s.inconsistent_results+' inconsistent · '+
            s.unresolved_policy+' missing policy · '+s.inactive_policy+' inactive policy</p>'+
            sessions.map(s=>'<div class="ap-row"><strong>'+esc(s.name||'Unknown session')+' #'+s.id+'</strong><span>'+s.total+' records</span>'+
                (root.dataset.legacyRead==='1'?btn('legacyrows','Inspect records',s.id):'')+'</div>').join('')+'</section>',false,'',null,'',refreshButton('legacy'));
        locationState={action:'legacy'};
        toolStep(q('[data-tool=legacy]'),0);
    }
    async function historyRows(id,page=1,digest='') {
        const data=await api('legacy_results',{id,page,digest});
        legacyPage=data;
        detailPage('Historical results',legacyBack,'Session #'+id,
            '<section class="ap-card"><h3>Unverified historical evidence</h3><p>Stored values only. No sitting or version has been inferred. Withheld marks are hidden.</p>'+
            '<small>Session checksum · '+esc(data.digest)+'</small><div class="ap-line">'+
            '<strong>'+data.total+' records · Page '+page+' of '+data.pages+'</strong>'+
            (page>1?btn('legacyPage','Previous',page-1):'')+(page<data.pages?btn('legacyPage','Next',page+1):'')+'</div>'+
            data.rows.map(r=>'<details class="ap-mark"><summary>Result #'+r.id+' · Subject #'+r.subject_id+' · '+esc(r.status)+
                (r.flags.length?' · Review required':'')+'</summary>'+
                (r.flags.length?'<p class="ap-notice">'+esc(r.flags.join(' · '))+'</p>':'')+
                Object.entries(r).filter(([k])=>!['id','subject_id','status','flags'].includes(k)).map(([k,v])=>
                    '<div class="ap-row"><strong>'+esc(k.replaceAll('_',' '))+'</strong><span>'+esc(v??'—')+'</span></div>').join('')+
                '</details>').join('')+'</section>');
    }
    function sourceSummary(m) {
        const p=m.policy;
        return '<h3>'+esc(p.name)+' #'+p.id+'</h3><p>'+esc(p.board_label+' · '+p.result_label)+' · Pass '+esc(p.pass_percentage)+'% · Grace '+esc(p.grace_marks_limit)+' points</p>'+
            p.components.map(c=>'<div class="ap-row"><strong>'+esc(c.label)+' · '+esc(c.component_key)+'</strong><span>'+
                esc(c.weight_percentage)+'% · Maximum '+esc(c.max_marks)+'</span></div>').join('')+
            (m.scope?'<p>Target · '+esc(m.scope.session_name+' · '+m.scope.program)+'</p>':'')+
            p.rules.map(r=>'<p>'+esc([r.rule_group,r.fee_head_label,r.required_status.replaceAll('_',' '),
                !r.is_active?'Inactive':m.links[r.id]?itemTitle(m.links[r.id]):'Mapping needed'].join(' · '))+'</p>').join('');
    }
    async function inspectLegacy(id) {
        const [data,choices]=await Promise.all([api('preview_conversion',{id,input:{}}),api('assignments')]);
        conversion=null;
        const p=data.mapping.policy;
        const fees=p.rules.filter(r=>r.is_active && !data.mapping.links[r.id]);
        detailPage('Review conversion',legacyBack,homeTitle,
            '<section class="ap-card">'+sourceSummary(data.mapping)+'</section>'+
            (data.existing?'<section class="ap-card"><p>This source already has a conversion.</p>'+btn('open','Open converted version',data.existing.version_id)+'</section>':
            '<section class="ap-card" id="ap-convert" data-tool="legacy"><div data-pane="1"><h3>Draft scope</h3><div class="ap-grid">'+
            '<label>Session<select class="form-select" id="ap-target-session">'+options(choices.sessions,'Select session',displayName)+'</select></label>'+
            '<label>Program<select class="form-select" id="ap-target-program">'+options(choices.programs,'Select program',displayName)+'</select></label>'+
            fees.map(r=>'<label>'+esc(r.fee_head_label)+' #'+r.id+'<select class="form-select" id="ap-fee-'+r.id+'" data-source-fee="'+r.id+'">'+options(entryItems,'Select fee item',itemTitle)+'</select></label>').join('')+
            '</div><p>All active fee rules apply together. Check the proposed grade floors against the rulebook before creating a draft.</p>'+
            '<label>Grade floors, one per line (grade = percentage)<textarea rows="6" class="form-control" id="ap-legacy-grades">'+
            esc((data.mapping.definition?.grades||[]).map(b=>b.label+' = '+b.from).join('\n'))+'</textarea></label>'+
            (data.mapping.definition?'':'<p class="ap-notice">The original scale needs review. Start with F = 0 and a passing grade at the pass mark.</p>')+
            '<div class="ap-actions ap-tool-actions">'+btn('toolStep','← Select policy',0)+btn('maplegacy','Preview draft',id,'primary')+'</div></div>'+
            '<div data-pane="2"><h3>Review the proposed mapping</h3><div id="ap-conversion-review" aria-live="polite"></div>'+toolButtons(2,'Create draft')+'</div>'+
            '<div data-pane="3"><h3>Create draft</h3><p>Save a new draft for independent review. Existing marks and assignments stay unchanged.</p>'+
            '<div class="ap-actions">'+btn('toolStep','← Preview',2)+btn('convertlegacy','Create draft',id,'primary')+'</div></div></section>'));
        const card=q('#ap-convert');
        if (!card) return;
        locationState={action:'conversion',id};
        toolStep(card,1);
        const saved=stored('mapping-'+id);
        if (saved) {
            const fields=all('#ap-convert select,#ap-legacy-grades');
            for (const field of fields) if (typeof saved.fields?.[field.id]==='string') field.value=saved.fields[field.id];
            if (fields.some(field=>!field.value || (field.tagName==='SELECT' && field.value==='0'))) {
                status.textContent='Check the restored mapping and select all required items.';
            } else if (saved.step>=2) {
                await previewLegacy(id);
                if (saved.step===3 && saved.manifest===conversion.manifest) toolStep(card,3);
            }
        }
    }
    async function previewLegacy(id) {
        conversion=null;
        if (all('#ap-convert select').some(field=>!Number(field.value))) invalidField(all('#ap-convert select').find(el=>!Number(el.value)),'Choose a session, program and all required fee items.');
        const grades=q('#ap-legacy-grades').value.trim().split(/\r?\n/).map(line=>{
            const pair=line.split('=').map(x=>x.trim());
            if (pair.length!==2) invalidField(q('#ap-legacy-grades'),'Use one grade per line, for example F = 0.');
            return {label:pair[0],from:pair[1]};
        });
        const input={session_id:Number(q('#ap-target-session').value),technology_id:Number(q('#ap-target-program').value),
            fees:Object.fromEntries(all('[data-source-fee]').map(s=>[s.dataset.sourceFee,Number(s.value)])),grades};
        const data=await api('preview_conversion',{id,input});
        if (data.issues.length) throw Error(data.issues.join(' '));
        conversion={id,input,manifest:data.manifest};
        q('#ap-conversion-review').innerHTML=sourceSummary(data.mapping)+'<p>'+
            esc(data.mapping.definition.grades.map(b=>b.label+' ≥ '+b.from+'%').join(' · '))+'</p>'+
            '<p>No live assignment or publication will be created.</p>';
        toolStep(q('#ap-convert'),2);
    }
    let plan;
    const options = (items,label,format) => '<option value="0">'+label+'</option>'+items.map(item=>
        '<option value="'+Number(item.id)+'">'+esc(format(item))+'</option>').join('');
    const displayName = item => [item.name,item.code].filter(Boolean).join(' · ') || 'Unnamed';
    const named = item => displayName(item)+' #'+item.id;
    const subjectLabel = item => [item.name,item.code,item.class_name,item.section].filter(Boolean).join(' · ')+' #'+item.id;
    function scopeLabel(row,format=named) {
        return [['programs','technology_id','All programs'],['sessions','session_id','All sessions'],['subjects','subject_id','All subjects']]
            .map(([list,key,allLabel])=>{
                if (!Number(row[key])) return allLabel;
                const item=plan[list].find(r=>Number(r.id)===Number(row[key]));
                return item ? (list==='subjects'?subjectLabel(item):format(item)) : 'Unavailable #'+row[key];
            }).join(' / ');
    }
    function policyDateLabel(value) {
        return new Date(value+'T00:00:00Z').toLocaleDateString('en-GB',{day:'numeric',month:'short',year:'numeric',timeZone:'UTC'});
    }
    function rangeLabel(row) {
        return 'From '+policyDateLabel(row.starts_on)+(row.ends_before?' until '+policyDateLabel(row.ends_before)+' (exclusive)':' · Open-ended');
    }
    function subjectOptions() {
        const program=Number(q('#ap-program').value);
        const candidates=plan.subjects.filter(s=>!Number(s.technology_id) || Number(s.technology_id)===program);
        q('#ap-subject').innerHTML=options(candidates,q('#ap-cycle')?'Choose subject':'All subjects',subjectLabel);
    }
    function scopeValues() {
        return {technology_id:Number(q('#ap-program').value),session_id:Number(q('#ap-session').value),
            subject_id:Number(q('#ap-subject').value),starts_on:q('#ap-start').value,
            ends_before:q('#ap-end').value,institution_default:q('#ap-default').checked};
    }
    function validatePlanScope() {
        if (all('#ap-planner select').some(el=>el.value==='')) {
            invalidField(all('#ap-planner select').find(el=>el.value===''),'Confirm the assignment scope. Choose a replacement for each unavailable selection.');
        }
        if (!q('#ap-start').value) invalidField(q('#ap-start'),'Select a start or lookup date.');
    }
    function resetCheck() {
        q('#ap-plan-save').hidden=true;
        q('#ap-match').textContent='';
        const scope=scopeValues();
        q('#ap-wide').hidden=!!(scope.technology_id || scope.session_id || scope.subject_id);
        if (q('#ap-wide').hidden) q('#ap-default').checked=false;
    }
    async function assignments(registration=null) {
        plan=await api('assignments');
        detailPage('Assignment planning',registration?['newpaper','Back to registration']:null,homeTitle,
            '<div class="ap-detail ap-planning"><section class="ap-card" id="ap-planner">'+
            '<h3>Policy and scope</h3><p>Choose where the policy applies. More specific assignments take priority.</p>'+
            (!plan.versions.length?'<p class="ap-notice">Approve a template before planning its scope.</p>':'')+
            '<div class="ap-grid"><label>Approved template<select id="ap-version" class="form-select">'+
            options(plan.versions,'Choose a version',v=>v.code+' · v'+v.version_no)+'</select></label>'+
            '<label>Program<select id="ap-program" class="form-select">'+options(plan.programs,'All programs',named)+'</select></label>'+
            '<label>Academic session<select id="ap-session" class="form-select">'+options(plan.sessions,'All sessions',named)+'</select></label>'+
            '<label>Subject mapping<select id="ap-subject" class="form-select"></select></label></div>'+
            '<small>Choose a program to see its subjects. Shared mappings are available across programs.</small>'+
            '<div class="ap-plan-period"><h3>Effective dates</h3>'+
            '<div class="ap-grid"><label>Start or lookup date<input type="date" class="form-control" id="ap-start"></label>'+
            '<label>End date (exclusive)<input type="date" class="form-control" id="ap-end"></label></div>'+
            '<small>Leave the end blank to cover the rest of the session. With all sessions selected, the assignment stays open.</small>'+
            '<div id="ap-wide"><label><span><input type="checkbox" id="ap-default"> Use as the institution-wide default for this period</span></label></div>'+
            '</div><footer class="ap-plan-check"><h3>Conflict check</h3>'+
            '<p>Check for conflicts before saving. If program and session rules overlap, assign a rule for their intersection first.</p>'+
            '<div class="ap-actions">'+btn('lookup','Look up planned policy')+btn('check','Check conflicts','','primary')+'</div>'+
            '<div class="ap-plan-result"><div id="ap-match" role="status"></div><div id="ap-plan-save" hidden>'+btn('plan','Save planned assignment','','primary')+'</div></div></footer></section>'+
            '<aside class="ap-card ap-plan-log"><h3>Planned assignments ('+plan.rows.length+')</h3><p>These plans do not change exam results.</p>'+
            (plan.rows.map(r=>'<article class="ap-history"><strong>'+esc(r.code)+' · v'+r.version_no+
                '</strong><p>'+esc(scopeLabel(r))+'</p><small>'+esc(rangeLabel(r))+'</small>'+
                '<div class="ap-line"><small>Assignment #'+r.id+'</small>'+btn('withdraw','Withdraw',r.id,'outline-danger')+'</div></article>').join('') || '<p class="ap-empty">No assignments planned.</p>')+'</aside></div>');
        subjectOptions();
        if (registration) {
            q('#ap-session').value=registration.session_id;
            q('#ap-program').value=registration.technology_id;
            subjectOptions();
            q('#ap-subject').value=registration.subject_id;
            q('#ap-start').value=registration.starts_on;
            resetCheck();
        }
        locationState={action:'assignments',registration};
    }
    function changeProgram() {
        const subject=q('#ap-subject');
        const previous=subject.value;
        subjectOptions();
        if (previous!=='0') {
            subject.add(new Option('Confirm subject scope','',true,true),0);
            subject.value='';
            subject.options[0].disabled=true;
        }
    }
    function planChange(target) {
        if (target.id==='ap-program') changeProgram();
        if (target.id==='ap-session') {
            const session=plan.sessions.find(s=>Number(s.id)===Number(target.value));
            q('#ap-start').value=session?.start_date || '';
            q('#ap-end').value='';
        }
        resetCheck();
    }
    const register=root.dataset.register==='1', freeze=root.dataset.freeze==='1';
    let papers=[], paperData, selection;
    const workspace = root.dataset.workspace || 'policies';
    const optionalTool=['impact','pilots','legacy'].includes(workspace);
    const toolLink=(name,label)=>{
        const url='academic_policies.php?workspace='+name;
        return '<a class="btn btn-outline-primary rounded-pill" href="'+url+'" data-module="'+url+'">'+esc(label)+'</a>';
    };
    const operational = ['calendar','eligibility','marks','results','analytics'].includes(workspace);
    function workspaceRows() {
        const session = Number(root.dataset.session);
        const rows = papers.filter(p => Number(p.session_id) === session);
        const frozen = rows.filter(p => p.state === 'frozen');
        const cycles = new Map();
        const programs = new Map();
        for (const p of rows) {
            if (!cycles.has(p.cycle_id)) cycles.set(p.cycle_id, []);
            cycles.get(p.cycle_id).push(p);
            if (!programs.has(p.program)) programs.set(p.program, []);
            programs.get(p.program).push(p);
        }
        const frozenCount = list => list.filter(p => p.state === 'frozen').length;
        const row = (title,detail,actions) => '<article class="ap-row"><div><strong>'+esc(title)+
            '</strong><small>'+esc(detail)+'</small></div><div class="ap-actions">'+actions+'</div></article>';
        let actions=refreshButton('papers');
        if (workspace==='calendar' && register && session) actions+=registerButton();
        if (workspace==='results' && root.dataset.progress==='1') actions+=headerButton('enrollmentreviews','Enrollment reviews','clipboard-check',true);
        if (workspace==='marks' && root.dataset.teaching==='1') actions+=headerButton('teaching','My marking windows','pen-to-square',true);
        const header='<section class="ap-card ap-session-list"><div class="ap-line"><h3>'+esc(root.dataset.sessionName || 'Selected session')+'</h3></div>';
        let content = '';
        if (workspace==='analytics') {
            content = '<p>'+cycles.size+' cycles · '+rows.length+' papers · '+frozen.length+' frozen rosters</p>'+
                [...programs].map(([name,list])=>row(name,list.length+' papers · '+frozenCount(list)+' frozen · '+
                    list.filter(p=>p.state==='pending').length+' pending · '+list.filter(p=>p.state==='rejected').length+' rejected',
                    '<progress aria-label="Frozen rosters for '+esc(name)+'" max="'+list.length+'" value="'+frozenCount(list)+'"></progress>')).join('');
            if (root.dataset.gazette==='1') {
                const published=[...cycles.values()].filter(list=>Number(list[0].published));
                content+='<h3>Published outcomes</h3>'+(published.map(([p])=>row(p.code,p.term+' · '+p.exam_type,
                    btn('gazette','View performance',p.cycle_id))).join('')||'<p>No results published for this session.</p>');
            }
        } else if (workspace==='results') {
            for (const list of cycles.values()) {
                const p=list[0], count=frozenCount(list);
                content+=row(p.code+' · '+p.term+' · '+p.exam_type,count+' of '+list.length+' rosters frozen',
                    count===0?(list.some(item=>item.state==='pending')?'Awaiting roster review':'No approved rosters'):
                    (root.dataset.publish==='1'?btn('release','Cycle release',p.cycle_id):'')+
                    (root.dataset.gazette==='1' && Number(p.published)?btn('gazette','Gazette',p.cycle_id):root.dataset.gazette==='1'?'Unpublished':'')+
                    (root.dataset.progress==='1' && Number(p.published) && p.exam_type==='final'?btn('progression','Promotion review',p.cycle_id):''));
            }
        } else if (workspace==='calendar') {
            content=rows.sort((a,b)=>(a.starts_utc||'9999'+a.registration_until).localeCompare(b.starts_utc||'9999'+b.registration_until)).map(p=>{
                const timing=p.slot_id ? [p.exam_day+' '+p.exam_start+'–'+p.exam_end+' '+p.timezone,
                    (p.room_count>1?p.room_count+' rooms':p.room)+' ('+p.capacity+' seats)',p.duty_count>1?p.duty_count+' invigilators':p.invigilator||'Invigilator unavailable'].join(' · ') :
                    'Registration '+p.registration_from+' – '+p.registration_until+' · Evidence cutoff '+p.evidence_cutoff;
                const editable=register && p.state==='frozen' && !p.started && !Number(p.schedule_closed);
                return row([p.code,p.subject_name,p.program,p.sitting].join(' · '),timing,
                    chip(p.state)+btn('paper','View roster',p.id)+
                    (register && p.slot_id?btn('seatlist','Seating plan',p.id):'')+
                    (editable?btn('schedule',p.slot_id?'Edit schedule':'Schedule exam',p.id,'primary'):''));
            }).join('');
        } else {
            content=frozen.map(p=>row([p.subject_name,p.program].join(' · '),[p.code,p.term,p.sitting].join(' · '),
                btn('paper','View roster',p.id)+(workspace==='eligibility'?btn('eligibilitysummary','Eligibility summary',p.id):
                (root.dataset.mark==='1'?btn('startentry','Enter marks',p.id):'')+
                (root.dataset.verify==='1'?btn('startreview','Review marks',p.id):'')))).join('');
            if (rows.length && !frozen.length) content='<p>No frozen rosters yet. Complete the independent roster review in Exam Calendar.</p>';
        }
        render(header+(!session?'<p>Select an academic session first.</p>':!rows.length?
            '<p class="ap-empty">No exam papers registered for this session.</p>':content)+'</section>',false,'',null,'',actions);
    }
    let seating;
    function dutySelect(staffId) {
        return '<div class="ap-duty"><label>Invigilator<select class="form-select" required><option value="">Choose active staff</option>'+
            seating.staff.map(u=>'<option value="'+Number(u.id)+'"'+(Number(staffId)===Number(u.id)?' selected':'')+'>'+esc(named(u))+'</option>').join('')+
            '</select></label>'+btn('removeduty','Remove invigilator','','outline-danger')+'</div>';
    }
    function roomField(r={}) {
        return '<fieldset class="ap-mark ap-room"><legend>Room allocation</legend><div class="ap-grid">'+
            input('room','Room',r.room||'','maxlength="50" required')+
            input('capacity','Room capacity',r.capacity||'','type="number" min="1" max="100000" required')+'</div>'+
            '<div class="ap-duties">'+(r.staff||[0]).map(dutySelect).join('')+'</div><div class="ap-actions">'+
            btn('addduty','Add invigilator')+btn('removeroom','Remove room','','outline-danger')+'</div></fieldset>';
    }
    function readRooms(validate=true) {
        const rooms=all('.ap-room').map(el=>({
            room:el.querySelector('[name=room]').value.trim(),
            capacity:Number(el.querySelector('[name=capacity]').value),
            staff:[...el.querySelectorAll('select')].map(s=>Number(s.value))
        }));
        if (!validate) return rooms;
        const assigned=rooms.flatMap(r=>r.staff);
        if (!rooms.length || rooms.some(r=>!r.room || !r.staff.length || r.staff.includes(0))) invalidField(all('.ap-room [name=room],.ap-room select').find(el=>!el.value.trim()||el.value==='0'),'Add a room and choose active staff for each duty.');
        if (new Set(assigned).size!==assigned.length) invalidField(all('.ap-room select').find((el,i)=>assigned.indexOf(Number(el.value))!==i),'Assign each invigilator once per exam.');
        if (new Set(rooms.map(r=>r.room.toLowerCase().replace(/\s+/g,' '))).size!==rooms.length) invalidField(all('.ap-room [name=room]').find((el,i,fields)=>fields.slice(0,i).some(other=>other.value.trim().toLowerCase().replace(/\s+/g,' ')===el.value.trim().toLowerCase().replace(/\s+/g,' '))),'Each room must be unique.');
        if (rooms.some(r=>!Number.isInteger(r.capacity)||r.capacity<1||r.capacity>100000) ||
            rooms.reduce((n,r)=>n+r.capacity,0)<seating.count) invalidField(all('.ap-room [name=capacity]').find(el=>!el.value||!el.validity.valid)||q('.ap-room [name=capacity]'),'Room capacity must cover all '+seating.count+' students.');
        return rooms;
    }
    function previewSeats(reset=false) {
        const rooms=readRooms(reset);
        let position=1, number=1;
        const choices=rooms.map((r,i)=>'<option value="'+(i+1)+'">'+esc(r.room)+'</option>').join('');
        const rows=seating.roster.map(person=>{
            while (number>rooms[position-1].capacity) {position++; number=1;}
            const index=reset?position:person.position||position;
            const seat=reset?number:person.seat||number;
            number++;
            return '<div class="ap-seat" data-candidate="'+Number(person.id)+'"><div><strong>'+esc(person.roll)+'</strong><small>'+esc(person.name)+'</small></div>'+
                '<label>Room<select class="form-select">'+choices.replace('value="'+index+'"','value="'+index+'" selected')+'</select></label>'+
                '<label>Seat<input class="form-control" type="number" min="1" value="'+Number(seat)+'" required></label></div>';
        });
        q('#ap-seats').innerHTML='<h3>Individual seating</h3><p>Adjust the room or seat for each candidate. Seat numbers start at 1 in each room.</p>'+
            '<div class="ap-bands" id="ap-occupancy"></div><div class="ap-line"><label>Find a candidate<input type="search" class="form-control" id="ap-seat-search" placeholder="Roll number or name"></label>'+
            '<span role="status" id="ap-seat-count"></span></div>'+rows.join('');
        filterSeats();
    }
    function filterSeats() {
        const search=q('#ap-seat-search');
        if (!search) return;
        const term=search.value.toLowerCase().trim();
        const counts=readRooms(false).map(r=>({...r,assigned:0}));
        const rows=all('.ap-seat');
        let shown=0;
        for (const el of rows) {
            const room=Number(el.querySelector('select').value);
            if (counts[room-1]) counts[room-1].assigned++;
            el.hidden=!el.firstElementChild.textContent.toLowerCase().includes(term);
            if (!el.hidden) shown++;
        }
        q('#ap-seat-count').textContent=shown+' of '+rows.length+' candidates';
        q('#ap-occupancy').innerHTML=counts.map(r=>'<span>'+esc(r.room)+' · '+r.assigned+' / '+r.capacity+'</span>').join('');
    }
    function seatValues(rooms) {
        const occupied=new Set();
        return all('.ap-seat').map(el=>{
            const room=Number(el.querySelector('select').value), seat=Number(el.querySelector('input').value);
            if (!Number.isInteger(seat)||seat<1||seat>rooms[room-1].capacity) invalidField(el.querySelector('input'),'Seat outside room capacity for '+el.querySelector('strong').textContent+'.');
            const key=room+'-'+seat;
            if (occupied.has(key)) invalidField(el.querySelector('input'),rooms[room-1].room+' seat '+seat+' is assigned twice.');
            occupied.add(key);
            return [Number(el.dataset.candidate),room,seat];
        });
    }
    async function scheduleEditor(id,viewOnly=false) {
        const paper=papers.find(p=>Number(p.id)===Number(id));
        seating=await api('schedule_options',{id:Number(id)});
        const {count,slot,rooms,roster}=seating;
        if (Number(slot?.id||0)!==Number(paper.slot_id||0)) throw Error('Schedule changed. Refresh the calendar.');
        roster.sort((a,b)=>String(a.roll).localeCompare(String(b.roll),'en',{numeric:true})||a.id-b.id);
        const title=esc([paper.code,paper.subject_name,paper.program,paper.sitting].join(' · '));
        const back=['papers','Back to calendar'];
        if (viewOnly) {
            if (!slot || roster.some(p=>!p.position || !p.seat)) throw Error('Refresh the schedule before printing.');
            detailPage('Seating plan',back,homeTitle,'<div class="ap-actions">'+btn('printseats','Print seating plan','','primary')+'</div><div id="ap-room-lists">'+
                rooms.map((r,i)=>{
                    const assigned=roster.filter(p=>p.position===i+1).sort((a,b)=>a.seat-b.seat);
                    return '<article class="ap-card"><h3>'+esc(r.room)+' · '+assigned.length+' / '+r.capacity+' seats</h3><strong>'+title+'</strong><p>'+
                        esc([root.dataset.sessionName,paper.exam_day,paper.exam_start+'–'+paper.exam_end,paper.timezone].join(' · '))+
                        '</p><p>Invigilators · '+esc(r.names.join(', '))+'</p><table class="table"><thead><tr><th>Seat</th><th>Roll number</th><th>Candidate</th></tr></thead><tbody>'+
                        assigned.map(p=>'<tr><td>'+p.seat+'</td><td>'+esc(p.roll)+'</td><td>'+esc(p.name)+'</td></tr>').join('')+'</tbody></table></article>';
                }).join('')+'</div>');
            return;
        }
        detailPage(slot?'Edit schedule':'Schedule exam',back,homeTitle,'<section class="ap-card" id="ap-schedule"><h3>'+title+'</h3>'+
            '<p>'+count+' students · Times in '+esc(paper.timezone)+' · Evidence cutoff '+esc(paper.evidence_cutoff)+'</p>'+
            '<div class="ap-grid">'+input('date','Exam date',paper.exam_day||'','type="date" min="'+esc(paper.evidence_cutoff)+'" required')+
            input('start','Start',paper.exam_start||'','type="time" required')+input('end','End',paper.exam_end||'','type="time" required')+'</div>'+
            '<div id="ap-rooms">'+(rooms.length?rooms:[{}]).map(roomField).join('')+'</div>'+
            '<div class="ap-actions">'+btn('addroom','Add room')+btn('autoseats','Assign by roll number')+'</div>'+
            '<p id="ap-space" role="status"></p><div id="ap-seats"></div><div class="ap-actions">'+
            (slot?btn('cancelslot','Cancel booking',id,'outline-danger'):'')+btn('saveslot','Save schedule',id,'primary')+'</div></section>');
        seatSummary();
        if (slot) previewSeats();
    }
    function seatSummary() {
        const total=readRooms(false).reduce((n,r)=>n+r.capacity,0);
        q('#ap-space').textContent=total+' seats for '+seating.count+' candidates · '+
            (total<seating.count?(seating.count-total)+' more needed':(total-seating.count)+' spare');
    }
    function adjustRooms(action,button,confirmed) {
        const room=button.closest('.ap-room');
        if (action==='removeroom' && all('.ap-room').length===1) throw Error('Keep at least one room.');
        if (action==='removeduty' && room.querySelectorAll('select').length===1) throw Error('Each room needs an invigilator.');
        if (action==='addroom' && all('.ap-room').length>=100) throw Error('Maximum 100 rooms per booking.');
        if (['removeroom','autoseats'].includes(action) && q('.ap-seat') && !confirmed) {
            window.smartConfirm('Replace individual seating?', 'This clears custom seat choices in the editor.',()=>run(button,true));
            return;
        }
        if (action==='removeroom') {room.remove(); q('#ap-seats').replaceChildren();}
        if (action==='addroom') q('#ap-rooms').insertAdjacentHTML('beforeend',roomField());
        if (action==='addduty') room.querySelector('.ap-duties').insertAdjacentHTML('beforeend',dutySelect());
        if (action==='removeduty') button.closest('.ap-duty').remove();
        if (action==='autoseats') previewSeats(true);
        if (action==='addroom' || action==='removeroom') updateSeatRooms();
        seatSummary();
        filterSeats();
        invalidate();
    }
    function updateSeatRooms() {
        const rooms=readRooms(false);
        for (const select of all('.ap-seat select')) {
            const old=select.value;
            select.replaceChildren(...rooms.map((r,i)=>new Option(r.room||'Room '+(i+1),String(i+1))));
            select.value=old;
        }
    }
    function printSeats() {
        const plan=q('#ap-room-lists').cloneNode(true);
        plan.id='ap-seat-print';
        document.body.append(plan);
        try { window.reportStaffTransfer?.('report_print'); window.print(); } finally { plan.remove(); }
    }
    async function saveSchedule(button,id,cancel,confirmed) {
        const paper=papers.find(p=>Number(p.id)===Number(id));
        if (cancel && !confirmed) {
            window.smartConfirm('Cancel exam booking?', 'Release all rooms and invigilators. The paper and its roster will remain.',()=>run(button,true));
            return;
        }
        const slot={};
        if (!cancel) {
            for (const el of all('#ap-schedule [name]')) {
                if (!el.checkValidity()) invalidField(el,el.closest('label').firstChild.textContent+' · '+el.validationMessage);
                if (!el.closest('.ap-room')) slot[el.name]=el.value.trim();
            }
            slot.rooms=readRooms();
            if (!q('.ap-seat')) {
                previewSeats(true);
                status.textContent='Review the seating plan, then save the schedule.';
                q('#ap-seats').scrollIntoView({block:'start'});
                return;
            }
            q('#ap-seat-search').value='';
            filterSeats();
            slot.seats=seatValues(slot.rooms);
        }
        await api(cancel?'cancel_schedule':'save_schedule',{id:Number(id),expected:Number(paper.slot_id||0),slot});
        render(btn('papers','Refresh calendar'));
        status.textContent=cancel?'Booking cancelled.':'Schedule saved.';
        await paperList();
    }
    async function paperList() {
        delegation=null;
        papers=await api('papers',{review:freeze});
        if (operational) return workspaceRows();
        const sessionNames=new Map((assignmentOverview?.sessions||[]).map(s=>[Number(s.id),s.name]));
        detailPage('Exam cycles',null,homeTitle,
            '<section class="ap-card"><div class="ap-line"><h3>Exam papers</h3></div>'+
            '<p>All academic sessions. Each sitting has its own roster and policy snapshot. A second reviewer checks the selected admissions before the roster is frozen.</p>'+
            (papers.map(p=>'<div class="ap-row"><div><strong>'+esc(p.subject_name)+' · '+esc(p.program)+'</strong><small>'+
                esc([sessionNames.get(Number(p.session_id)),p.code,p.exam_type,p.term,p.sitting,p.reference_day].filter(Boolean).join(' · '))+'</small></div>'+
                '<span class="ap-chip ap-'+({pending:'submitted',frozen:'approved',rejected:'rejected'})[p.state]+'">'+esc(p.state)+'</span>'+
                (root.dataset.publish==='1' && p.state==='frozen'?btn('release','Cycle release',p.cycle_id):'')+
                (root.dataset.gazette==='1' && Number(p.published) && p.state==='frozen'?btn('gazette','Gazette',p.cycle_id):'')+
                (root.dataset.progress==='1' && Number(p.published) && p.state==='frozen' && p.exam_type==='final'?btn('progression','Promotion review',p.cycle_id):'')+
                btn('paper','View roster',p.id)+'</div>').join('') || '<p class="ap-empty">No papers registered yet.</p>')+'</section>',refreshButton('papers')+(register?registerButton():''));
        locationState={action:'papers'};
    }
    async function progression(id) {
        const data=await api('progression',{id});
        detailPage('Promotion review',paperBack(),data.cycle,
            '<section class="ap-card"><h3>Current recommendations</h3><p>'+data.rows.length+' candidates with a published progression policy · Final publication #'+
            data.publication+'</p><p>Based on current official results. No enrollment changes are made. Refresh after a new release.</p>'+
            '<div class="ap-line"><input class="form-control" id="ap-find-advice" type="search" aria-label="Search recommendations" placeholder="Search by name, roll, program or outcome">'+
            '</div><p id="ap-advice-count" aria-live="polite"></p>'+
            data.rows.map(row=>'<details class="ap-mark" data-advice><summary>'+esc(row.roll_number+' · '+row.name+' · '+row.recommendation+
                (row.academic_recommendation?' · Academic outcome: '+row.academic_recommendation:''))+
                '</summary><p>'+esc([row.session,row.program,row.policy].join(' · '))+'</p><p>Failed subjects · '+row.failed+' · Allowed · '+row.max_failures+'</p>'+
                ('gpa' in row?'<p class="ap-notice">'+(row.gpa?esc('Cycle GPA · '+row.gpa.value+' / '+row.gpa.maximum+' · '+row.gpa.credits+' credits'+
                    (row.gpa.minimum!==null?' · Minimum '+row.gpa.minimum+(row.gpa.met?' met':' missed before rounding') : '')):'GPA unavailable pending review')+'</p>':'')+
                row.details.map(d=>'<div class="ap-row"><strong>'+esc(data.labels[d.subject_id]||'Subject #'+d.subject_id)+'</strong><span>'+
                    esc([d.official,d.reason.replaceAll('_',' '),d.revision_id?'Result #'+d.revision_id:''].filter(Boolean).join(' · '))+'</span></div>').join('')+'</details>').join('')+'</section>',
            headerButton('progression','Refresh','rotate-right',false,id)+headerButton('enrollmentreviews','Enrollment reviews','clipboard-check',true));
    }
    let gazette;
    function performanceReport(report) {
        if (!report?.groups?.length) return '';
        const pct=n=>n==null?'—':Number(n).toFixed(2)+'%';
        const summary=report.groups[0];
        const distribution=(heading,items)=>{
            const entries=Object.entries(items);
            if (!entries.length) return '';
            return '<div><h4>'+heading+'</h4>'+entries.map(([label,n])=>
                '<div class="ap-distribution"><span>'+esc(label)+'</span><progress aria-label="'+esc(label)+'" max="'+summary.scored+'" value="'+n+'"></progress><strong>'+n+'</strong></div>').join('')+'</div>';
        };
        const comparison=type=>'<details class="ap-mark"><summary>'+type+' comparison</summary>'+
            report.groups.filter(g=>g.type===type).map(g=>'<article class="ap-row"><div><strong>'+esc(g.label)+'</strong><small>'+
                g.passed+' passed of '+g.scored+' scored · '+g.grace+' with grace · '+g.absent+' absent · '+g.held+' held</small></div>'+
                '<div>Pass rate '+pct(g.rate)+'<small>Mean '+pct(g.mean)+' · Median '+pct(g.median)+'</small></div></article>').join('')+'</details>';
        return '<section class="ap-card ap-performance"><h3>Published performance</h3>'+
            '<p>Each scored paper counts once. Passes include grace. Held, absent and unscored results are excluded from rates and averages.</p>'+
            '<div class="ap-stats">'+[[pct(summary.rate),'Pass rate'],[pct(summary.mean),'Mean'],[pct(summary.median),'Median'],[summary.scored,'Scored results']].map(([n,label])=>
                '<div><span><strong>'+n+'</strong>'+label+'</span></div>').join('')+'</div>'+
            '<p>'+summary.passed+' passed · '+summary.grace+' with grace · Lowest '+pct(summary.low)+' · Highest '+pct(summary.high)+'</p>'+
            '<div class="ap-grid">'+distribution('Grade distribution',report.grades)+distribution('Below component minimum',report.minima)+'</div>'+
            comparison('Program')+comparison('Paper')+'</section>';
    }
    async function viewGazette(id,publication=0,paper=0,page=1) {
        const data=await api('gazette',{id,publication,paper,page});
        const {history,release:r,papers,rows,pages,total}=data;
        gazette={id,publication:r.id,paper};
        const label=paper?papers[paper]:'All papers';
        detailPage('Published gazette',paperBack(),rows[0].Cycle,
            '<section class="ap-card"><h3>Revision '+r.revision+' · '+(r.current_release?'Current':'Superseded')+'</h3>'+
            '<p>'+esc(r.decided_at)+' UTC · '+esc(label)+' · '+total+' results</p>'+
            '<div class="ap-line"><label>Published revision<select class="form-select" id="ap-revision">'+history.map(h=>
                '<option value="'+h.id+'"'+(h.id===r.id?' selected':'')+'>Revision '+h.revision+(h.current_release?' (current)':' (superseded)')+'</option>').join('')+
            '</select></label><label>Paper<select class="form-select" id="ap-paper-scope"><option value="0">All papers</option>'+
            Object.entries(papers).map(([key,name])=>'<option value="'+key+'"'+(Number(key)===paper?' selected':'')+'>'+esc(name)+'</option>').join('')+
            '</select></label>'+btn('showgazette','Apply')+'</div></section>'+
            performanceReport(data.performance)+
            (data.outcomes?'<section class="ap-card"><h3>Outcome totals</h3><p>All pages · One result per candidate and paper</p>'+
                '<div class="ap-bands">'+Object.entries(data.outcomes).map(([key,count])=>'<span>'+esc(key.replaceAll('_',' '))+' · '+esc(count)+'</span>').join('')+'</div></section>':'')+
            '<section class="ap-card" id="ap-published"><div class="ap-line"><strong>Page '+page+' of '+pages+'</strong>'+
            (page>1?btn('pagegazette','Previous',page-1):'')+(page<pages?btn('pagegazette','Next',page+1):'')+'</div>'+
            rows.map(row=>'<article class="ap-row"><div><strong>'+esc(row.Roll+' · '+row.Student)+'</strong><small>'+
                esc([row.Session,row.Program,row.Subject,row.Sitting,row.Policy].filter(Boolean).join(' · '))+'</small>'+
                (row.Components?'<small>'+esc(row.Components)+'</small>':'')+
                (row['Shared grace']?'<small>Shared grace · '+esc(row['Shared grace'])+'</small>':'')+
                (row['Official at release']?'<small>Official at release · '+esc(row['Official at release'])+' · '+esc(row['Selection rule'])+'</small>':'')+
                (Number(row.Grace)>0?'<small>Grace awarded · '+esc(row.Grace)+' points</small>':'')+
                (row.Rounding?'<small>'+esc(row.Rounding)+'</small>':'')+'</div><strong>'+
                esc([row.Status,row.Percentage!==''?row.Percentage+'%':'',row.Grade].filter(Boolean).join(' · '))+'</strong></article>').join('')+'</section>',
            root.dataset.export==='1'?headerButton('downloadgazette','Export '+total+' results (CSV)','download',true):'');
    }
    async function downloadGazette() {
        const {csv}=await api('export_gazette',gazette);
        const url=URL.createObjectURL(new Blob(['\uFEFF',csv],{type:'text/csv;charset=utf-8'}));
        const link=document.createElement('a');
        link.href=url;
        link.download='gazette-'+gazette.id+'-release-'+gazette.publication+'-paper-'+(gazette.paper||'all')+'.csv';
        link.click();
        window.reportStaffTransfer?.('gazette');
        setTimeout(()=>URL.revokeObjectURL(url),30000);
    }
    let release;
    async function releasePanel(id) {
        release=await api('publication',{id:Number(id)});
        const {cycle:c,authority:a,stats:s,last}=release;
        const actor=Number(root.dataset.actor), canActivate=root.dataset.activate==='1';
        const pending=last?.state==='pending', stale=pending && last.manifest_digest!==release.manifest;
        const requestable=['shadow','paused','cancelled'].includes(a.mode);
        const buttons=[];
        if (canActivate) {
            if (requestable) buttons.push(btn('schedulecycle','Request activation',id));
            if (a.mode==='pending' && actor!==a.requested_by) buttons.push(btn('managecycle','Approve activation',id,'primary'));
            if (['pending','scheduled'].includes(a.mode)) buttons.push(btn('cancelcycle','Cancel activation',id,'outline-danger'));
            if (a.mode==='managed') buttons.push(btn('pausecycle','Pause cycle',id,'outline-danger'));
        }
        if (pending) buttons.push(btn('rejectrelease','Reject release',id,'outline-danger'));
        if (!release.issues.length && !stale && (!release.current || release.changes?.length)) {
            if (!pending) buttons.push(btn('submitrelease',release.current?'Submit replacement':'Submit release',id,'primary'));
            else if (last.requested_by!==actor && release.independent) buttons.push(btn('publishrelease','Publish results',id,'primary'));
        }
        const rate=s.evaluated?(100*s.passed/s.evaluated).toFixed(1)+'%':'Unavailable';
        detailPage('Cycle release',paperBack(),c.code,
            '<div class="ap-card" id="ap-release-guide"><section class="ap-card"><h3>'+esc(c.term+' · '+c.exam_type)+'</h3><p>'+esc(a.mode)+' · '+release.papers.length+' papers · '+
            release.legacy_count+' legacy results · '+esc(c.timezone)+'</p>'+
            '<p>Activation locks legacy edits for every included subject in the session. Pausing keeps that lock and preserves published results.</p>'+
            (a.reason?'<p>Activation request · '+esc(a.reason)+' · '+esc(a.effective_at)+' UTC</p>':'')+
            (last?'<p>Release '+last.revision+' · '+esc(last.state)+' · '+esc(last.reason)+'</p>':'')+
            (stale?'<p class="ap-error">The submitted release has changed. Reject it and review the new results.</p>':'')+
            (pending && (actor===last.requested_by||!release.independent)?'<p class="ap-notice">Another controller must approve this release.</p>':'')+
            (release.issues.length?'<p class="ap-notice">'+esc(release.issues.join(' '))+'</p>':'')+'</section>'+
            '<div class="ap-stats">'+[[s.total,'Attempts','users'],[s.evaluated,'Evaluated','list-check'],[s.held,'Held','lock'],[rate,'Pass rate','chart-line']]
                .map(([value,label,icon])=>'<div class="ap-card">'+metric(value,label,icon)+'</div>').join('')+'</div>'+
            '<section class="ap-card"><h3>Staff preview · All papers</h3><p>'+s.passed+' passed · '+s.absent+' absent · '+s.pending+
            ' pending. Held attempts are included in the totals.</p>'+
            '<div class="ap-grid">'+input('find','Name, roll number or subject','','id="ap-release-search" type="search"')+
            '<label>Show<select class="form-select" id="ap-release-filter"><option value="">All attempts</option><option value="held">Held</option>'+
            '<option value="pending">Pending</option><option value="absent">Absent</option></select></label></div>'+
            '<p id="ap-release-count" aria-live="polite"></p><div class="ap-line" id="ap-preview-pages"></div><div class="ap-mark-list" id="ap-gazette"></div></section>'+
            (release.changes?.length?'<section class="ap-card"><h3>Changes since the current release</h3>'+
                '<div id="ap-changes"></div><p>Replacements require a downstream review of each affected candidate.</p></section>':'')+
            (buttons.length || release.reviews?.length?'<section class="ap-card"><h3>Cycle actions</h3>'+
            (canActivate && requestable?input('date','Activation day · '+esc(c.timezone),root.dataset.today,'id="ap-effective" type="date"'):'')+
            '<label>Reason for this action<textarea class="form-control" id="ap-release-note" maxlength="500"></textarea></label>'+
            '<div class="ap-actions">'+buttons.join('')+'</div>'+
            (release.reviews?.length?'<h4>Promotion and transcript checks</h4><p>Check downstream decisions, then enter the outcome in the reason field above.</p>'+
                '<div id="ap-reviews"></div>':'')+'</section>':'')+'</div>');
        releaseRows();
        for (const key of ['changes','reviews']) if (release[key]?.length) amendmentRows(key,0);
    }
    function amendmentRows(key,page) {
        const list=release[key], start=page*25;
        const detail=i=>'<div class="ap-row"><strong>'+esc(i.roll_number+' · '+i.subject)+'</strong><span>'+
            esc([i.was_held?'Held':i.before.status,i.before.final_percentage,'→',i.held?'Held':i.after?.status,i.after?.final_percentage].join(' '))+
            '</span></div>';
        const check=r=>'<div class="ap-row">'+esc(r.roll_number+' · Release '+r.revision)+
            (Number(r.enrollment)?(root.dataset.progress==='1'?btn('enrollmentreviews','Enrollment reviews'):'Refer to the registrar'):
                btn('reconcile','Record checks',r.id))+'</div>';
        q('#ap-'+key).innerHTML='<div class="ap-line">'+(page?btn(key+'page','Previous',page-1):'')+
            '<span aria-live="polite">'+(start+1)+'–'+Math.min(start+25,list.length)+' of '+list.length+'</span>'+
            (start+25<list.length?btn(key+'page','Next',page+1):'')+'</div>'+
            list.slice(start,start+25).map(key==='changes'?detail:check).join('');
    }
    function releaseRows(page=0) {
        const term=q('#ap-release-search').value.trim().toLowerCase(), f=q('#ap-release-filter').value;
        const matches=release.items.filter(i=>(!f || (f==='held'?i.hold:f==='pending'?i.problem:i.score?.status==='absent')) &&
            [i.name,i.roll_number,i.subject].join(' ').toLowerCase().includes(term));
        const offset=page*50, visible=matches.slice(offset,offset+50);
        q('#ap-release-count').textContent=visible.length+' shown · '+matches.length+' matching · '+release.items.length+' total · Actions apply to the full cycle';
        q('#ap-preview-pages').innerHTML=matches.length<=50?'':(page?btn('previewpage','Previous',page-1):'')+
            '<span>Page '+(page+1)+' of '+Math.ceil(matches.length/50)+'</span>'+
            (offset+50<matches.length?btn('previewpage','Next',page+1):'');
        q('#ap-gazette').scrollTop=0;
        q('#ap-gazette').innerHTML=visible.map(i=>{
            const score=i.score;
            const result=score?[score.status.replaceAll('_',' '),score.final_percentage!=null?score.final_percentage+'%':'',score.grade,
                graceLabel(score),score.rounding_note].filter(Boolean).join(' · '):'';
            return '<article class="ap-mark"><div class="ap-line"><strong>'+esc(i.roll_number+' · '+i.name)+'</strong><strong>'+
                esc(i.problem||result)+'</strong></div><small>'+esc([i.subject,i.sitting,i.program,i.policy].join(' · '))+'</small>'+
                (i.hold?'<p class="ap-error">Held · '+esc(i.hold)+'</p>':'')+
                (i.pool?'<small>'+esc(poolLabel(i.pool.rule))+' · '+esc(i.pool.code||'Mapping #'+i.subject_id)+' · '+
                    esc(i.pool.reason)+(i.pool.rank?' · Priority '+i.pool.rank:'')+'</small>':'')+
                (i.selection?'<p>Official result · '+esc(i.selection.official||'Pending review')+' · '+esc(i.selection.method)+'</p>':'')+
                '<details><summary>Candidate preview</summary>'+(i.problem||i.hold?'<p>Hidden from the student.</p>':
                    '<p>'+esc(result)+'</p>'+(release.paper_components?.[i.paper_id]||i.components).map(c=>'<small>'+esc(c.key+' · '+(i.marks[c.key]??'—')+' / '+c.max)+'</small>').join(''))+'</details></article>';
        }).join('')||'<p>No matching attempts.</p>';
    }
    async function changeRelease(button,action,id,confirmed) {
        const reason=q('#ap-release-note').value.trim();
        if (!reason) invalidField(q('#ap-release-note'),'Provide a reason for this action.');
        const {last,authority,stats}=release;
        const cycleState={schedulecycle:'pending',managecycle:'managed',cancelcycle:'cancelled',pausecycle:'paused'}[action];
        const state={submitrelease:'pending',publishrelease:'published',rejectrelease:'rejected'}[action];
        if (!confirmed) {
            const message=cycleState?'This applies to all '+release.papers.length+' papers in the cycle.':
                'All '+stats.total+' attempts are included, with '+stats.held+' held. '+(state==='published'?'All unheld results will become visible to students.':'');
            window.smartConfirm(button.textContent+'?',message,()=>run(button,true));
            return;
        }
        if (cycleState) await api('activate_cycle',{id:Number(id),state:cycleState,revision:authority.revision,
            reason,date:q('#ap-effective')?.value||'',digest:release.digest});
        else await api('publish',{id:Number(id),state,reason,revision:last?.revision||0,holds:stats.held,
            digest:state==='rejected'?last.manifest_digest:release.manifest});
        await releasePanel(id);
        status.textContent='Cycle updated.';
    }
    function checkPaperDates(submit=false) {
        const session=q('#ap-session');
        const selected=plan.sessions.find(s=>Number(s.id)===Number(session.value));
        const today=root.dataset.today;
        const start=selected?.start_date, end=selected?.end_date;
        const existing=q('#ap-existing');
        const hint=q('#ap-date-guide');
        const panel=q('#ap-cycle');
        if (submit) panel.dataset.checked='1';
        const showMissing=panel.dataset.checked==='1';
        const format=policyDateLabel;
        const problem=!selected ? 'Choose an academic session to set registration dates.' :
            !start || !end || start>end ? 'Set valid start and end dates for this academic session first.' :
            today<start || today>end ? 'Registration must include today ('+format(today)+'). This session runs from '+format(start)+' to '+format(end)+'. Choose a current session.' : '';
        hint.textContent=problem || 'Registration must be open today ('+format(today)+').';
        hint.classList.toggle('text-danger',!!problem && (!!selected || showMissing));
        let first=problem ? (session.disabled ? hint : session) : null;
        function date(name,label,min,max,early,late) {
            const input=q('#ap-'+name);
            const optional=name==='attendance_from';
            input.required=!optional;
            input.min=problem?'':min;
            input.max=problem?'':max;
            const value=input.value;
            let message='';
            if (!problem) {
                if (input.validity.badInput) message='Enter a complete date for '+label+'.';
                else if (!value && !optional && showMissing) message='Choose a date for '+label+'.';
                else if (value && value<min) message=early+' ('+format(min)+') or later.';
                else if (value && value>max) message=late+' ('+format(max)+') or earlier.';
            }
            if (message && input.disabled) message+=' Choose another cycle.';
            const note=q('#'+input.id+'-note');
            if (note.textContent!==message) note.textContent=message;
            note.classList.toggle('text-danger',!!message);
            input.setAttribute('aria-invalid',String(!!message));
            input.setCustomValidity(message);
            if (message && !first) first=input.disabled?existing:input;
            return value && value>=min && value<=max ? value : '';
        }
        const limit='Choose the session end';
        const opening=q('#ap-registration_from');
        if (!problem && !opening.disabled && !opening.dataset.edited && !opening.value) opening.value=today;
        const cutoffField=q('#ap-evidence_cutoff'), reference=q('#ap-reference_day');
        const linked=!cutoffField.disabled && !cutoffField.dataset.edited && !reference.dataset.edited;
        q('#ap-use-close').hidden=linked || cutoffField.disabled;
        const advanced=q('#ap-advanced-dates');
        q('#ap-date-summary').textContent=cutoffField.disabled ? 'Dates set by the selected cycle' :
            linked ? 'Evidence and scoring use the closing date' : 'Custom eligibility and scoring dates';
        q('#ap-date-default').textContent=cutoffField.disabled ? 'These dates are set by the selected cycle.' :
            linked ? 'Both dates follow registration closing. Change them only if needed.' :
            'Choose the evidence cutoff first, then the same or a later policy date.';
        date('registration_from','Registration opens',start,today,'Choose the session start','Registration must open today');
        const close=date('registration_until','Registration closes',today,end,'Registration must close today',limit);
        if (!cutoffField.disabled && !cutoffField.dataset.edited) cutoffField.value=close;
        const cutoff=date('evidence_cutoff','Evidence cutoff',close||today,end,
            close?'Choose the registration closing date':'Choose today',limit);
        if (!reference.disabled && !reference.dataset.edited) reference.value=cutoff;
        date('reference_day','Policy reference date',cutoff||close||today,end,
            cutoff?'Choose the evidence cutoff':close?'Choose the registration closing date':'Choose today',limit);
        date('attendance_from','Attendance from',start,cutoff||end,'Choose the session start',cutoff?'Choose the evidence cutoff':limit);
        if (submit && (first===cutoffField || first===reference)) advanced.open=true;
        if (submit && first && typeof window.showToast==='function') {
            const invalid=q('#ap-cycle input[aria-invalid="true"]');
            const label=invalid?.labels[0]?.textContent;
            window.showToast(problem || label+' — '+invalid.validationMessage,'danger');
        }
        return first;
    }
    function cycleFields() {
        const data={};
        for (const el of all('#ap-cycle [name]')) data[el.name]=el.value.trim();
        for (const key of ['code','sitting']) data[key]=data[key].toUpperCase();
        if (!data.attendance_from) delete data.attendance_from;
        for (const key of ['session','program','subject']) data[key==='program'?'technology_id':key+'_id']=Number(q('#ap-'+key).value);
        return data;
    }
    // Save only registration controls, never the admission roster or preview digest.
    let paperDraft=null, paperLookup=0;
    function rememberPaper() {
        const fields={}, edited=[];
        for (const el of all('#ap-cycle input,#ap-cycle select')) {
            fields[el.id]=el.value;
            if (el.dataset.edited) edited.push(el.id);
        }
        paperDraft={fields,edited};
        stored('registration',paperDraft);
        return paperDraft;
    }
    function paperScope() {
        const {session_id,technology_id,subject_id,reference_day}=cycleFields();
        return {session_id,technology_id,subject_id,starts_on:reference_day};
    }
    async function checkPaperPolicy() {
        const box=q('#ap-paper-policy'), token=++paperLookup;
        if (!box) return;
        const scope=paperScope();
        box.hidden=!scope.subject_id;
        box.replaceChildren();
        if (box.hidden) return;
        const display=(text,kind='',action='')=>{
            if (!box.isConnected || token!==paperLookup) return;
            box.dataset.state=kind;
            box.innerHTML='<span>'+esc(text)+'</span>'+action;
        };
        if (!scope.session_id || !scope.technology_id || !scope.starts_on ||
            !q('#ap-reference_day').validity.valid || !q('#ap-evidence_cutoff').validity.valid) {
            display('Select a session, program and valid dates to check the scoring policy.');
            return;
        }
        const day=policyDateLabel(scope.starts_on);
        display('Checking the scoring policy for '+day+'…');
        try {
            const result=await api('resolve_assignment',{scope});
            if (result) display('Approved policy for '+day+' · '+result.code+' v'+result.version_no,'matched');
            else display('No approved policy covers this subject on '+day+'.','missing',
                root.dataset.assign==='1'?btn('paperAssignments','Go to policy assignments'):' Ask a policy coordinator to assign one.');
        } catch (e) {
            display('Could not check the policy. '+e.message,'missing',btn('retryPaperPolicy','Retry'));
        }
    }
    function restorePaper(draft) {
        const {fields,edited}=draft;
        const existing=q('#ap-existing');
        if (Number(fields['ap-existing'])) {
            existing.value=fields['ap-existing'];
            if (!existing.value) {
                existing.value='0';
                notifyError('The saved cycle is unavailable. Select a cycle before continuing.');
                return;
            }
            changeCycle(existing);
        }
        for (const el of all('#ap-cycle input,#ap-cycle select')) {
            if (el.id==='ap-existing' || el.disabled || typeof fields[el.id]!=='string') continue;
            if (el.id==='ap-subject') subjectOptions();
            el.value=fields[el.id];
            if (edited.includes(el.id)) el.dataset.edited='1';
        }
        checkPaperDates();
        invalidate();
        checkPaperPolicy();
    }
    async function newPaper() {
        plan=await api('assignments');
        const calendar = workspace==='calendar';
        const scopedPapers = calendar ? papers.filter(p=>Number(p.session_id)===Number(root.dataset.session)) : papers;
        const cycles=[...new Map(scopedPapers.map(p=>[p.cycle_id,p])).values()];
        const field=(id,title,help,control)=>{
            const tip=id+'-help';
            return '<div class="ap-paper-field"><div class="ap-field-title"><label for="'+id+'">'+esc(title)+'</label>'+
                '<button type="button" class="ap-field-help" aria-label="Help for '+esc(title)+'" aria-describedby="'+tip+'">'+
                '<i class="fas fa-circle-question" aria-hidden="true"></i></button>'+
                '<span role="tooltip" popover="auto" id="'+tip+'">'+esc(help)+'</span></div>'+
                control.replace('>', ' id="'+id+'" aria-describedby="'+tip+'">')+'</div>';
        };
        const day=(name,title,help)=>field('ap-'+name,title,help,'<input class="form-control" type="date" name="'+name+'">');
        const codeFormat=' Use 1–40 letters or digits. Hyphens and underscores are allowed after the first character. Letters are saved in uppercase.';
        detailPage('Register paper',paperBack(),homeTitle,
            '<section class="ap-card" id="ap-cycle"><h3>Cycle and sitting</h3>'+
            '<div class="ap-grid">'+
            field('ap-existing','Cycle','Choose an existing cycle to reuse its session, term, exam type and dates. Choose Create a cycle to set them yourself.',
                '<select class="form-select">'+options(cycles.map(p=>({...p,id:p.cycle_id})),'Create a cycle',p=>p.code+' · '+p.term+' · '+p.reference_day)+'</select>')+
            field('ap-session','Session',calendar?'The calendar uses the active academic session. Switch sessions in the sidebar to register a paper for another year.':
                'Choose the academic session for the admissions and scoring policy. All four cycle dates must fall within this session.',
                '<select class="form-select">'+options(plan.sessions,'Choose session',named)+'</select>')+
            field('ap-code','Cycle code','Use one code for papers in the same exam cycle, such as ANNUAL_2026. Use a new code for a different cycle in this session.'+codeFormat,
                '<input class="form-control" name="code" maxlength="40" placeholder="ANNUAL_2026">')+
            field('ap-term','Term','Enter the term or exam period, such as Semester 1 or Annual 2026. This label is required and can contain up to 60 characters.',
                '<input class="form-control" name="term" maxlength="60">')+
            field('ap-exam-type','Exam type','Choose the exam category for every paper in this cycle. Use Midterm or Final for regular exams, or Resit or Supplementary for an additional exam cycle.',
                '<select name="exam_type" class="form-select"><option value="final">Final</option><option value="midterm">Midterm</option><option value="resit">Resit</option><option value="supplementary">Supplementary</option></select>')+'</div>'+
            '<div class="ap-date-groups"><section><h4>Registration window</h4>'+
            '<p id="ap-date-guide" tabindex="-1" role="status"></p>'+
            '<div class="ap-date-pair">'+
            day('registration_from','Registration opens','First day you can register papers. Choose a date from the start of the session through today.')+
            day('registration_until','Registration closes','Last day you can register papers, including that day. Choose today or a later date, no later than the evidence cutoff.')+
            '</div></section><details id="ap-advanced-dates">'+
            '<summary>Advanced settings <span id="ap-date-summary"></span></summary>'+
            '<div class="ap-date-title"><h4>Eligibility and scoring</h4>'+
            '<button type="button" id="ap-use-close" hidden>Use closing date</button></div>'+
            '<p id="ap-date-default"></p><div class="ap-date-pair">'+
            day('evidence_cutoff','Evidence cutoff','Last day included when checking eligibility evidence such as attendance. Choose a date on or after registration closes and on or before the policy reference date.')+
            day('reference_day','Apply policy as of','The system uses the scoring policy assigned to this paper on this date. Choose a date on or after the evidence cutoff and no later than the session end.')+'</div></details></div>'+
            '<h4>Paper assignment</h4><div class="ap-grid">'+
            field('ap-program','Program','Choose the program whose students will sit this paper. Changing the program resets the subject selection.',
                '<select class="form-select">'+options(plan.programs,'Choose program',named)+'</select>')+
            field('ap-subject','Subject mapping','Select the subject for the correct class and section. Preview admissions to check which active students match the session, program, class and section.',
                '<select class="form-select"></select>')+
            field('ap-sitting','Sitting code','Keep MAIN for the regular sitting. Use a different code for another sitting of this subject and program in the same cycle.'+codeFormat,
                '<input class="form-control" name="sitting" value="MAIN" maxlength="40">')+
            day('attendance_from','Attendance from (optional)','If the policy requires attendance, leave blank to count from the session start or choose a later date up to the evidence cutoff. Counting never starts before a student’s admission.')+'</div>'+
            '<div id="ap-paper-policy" role="status" hidden></div>'+
            '<div class="ap-actions">'+btn('previewpaper','Preview admissions','','primary')+'</div></section><div id="ap-preview"></div>');
        for (const button of all('#ap-cycle .ap-field-help')) {
            const tip=button.nextElementSibling;
            const show=()=>tip.showPopover();
            const hide=()=>tip.hidePopover();
            button.addEventListener('pointerenter',event=>{ if (event.pointerType==='mouse') show(); });
            button.addEventListener('focus',()=>{ if (button.matches(':focus-visible')) show(); });
            button.addEventListener('click',show);
            button.addEventListener('blur',hide);
            button.parentElement.addEventListener('pointerleave',event=>{
                if (event.pointerType==='mouse' && !button.matches(':focus-visible')) hide();
            });
        }
        if (calendar) {
            q('#ap-session').value=root.dataset.session;
            q('#ap-session').disabled=true;
        }
        for (const input of all('#ap-cycle input[type=date]')) {
            const note=document.createElement('small');
            note.id=input.id+'-note';
            note.setAttribute('aria-live','polite');
            input.after(note);
            input.setAttribute('aria-describedby',input.getAttribute('aria-describedby')+' '+note.id);
            input.addEventListener('input',()=>{
                input.dataset.edited='1';
                checkPaperDates();
            });
        }
        q('#ap-use-close').addEventListener('click',()=>{
            delete q('#ap-evidence_cutoff').dataset.edited;
            delete q('#ap-reference_day').dataset.edited;
            invalidate();
            changeCycle(q('#ap-registration_until'));
            rememberPaper();
            q('#ap-advanced-dates summary').focus();
        });
        checkPaperDates();
        subjectOptions();
        const draft=paperDraft || stored('registration');
        if (draft?.fields && Array.isArray(draft.edited)) restorePaper(draft);
    }
    function changeCycle(target) {
        q('#ap-preview').replaceChildren();
        paperData=null;
        if (target.id==='ap-program') subjectOptions();
        if (target.id==='ap-session' || target.type==='date') checkPaperDates();
        if (target.id!=='ap-existing') {
            if (target.matches('#ap-program,#ap-subject,#ap-session,input[type=date]')) checkPaperPolicy();
            return;
        }
        const p=papers.find(p=>Number(p.cycle_id)===Number(target.value));
        for(const el of all('#ap-cycle [name]:not([name=sitting],[name=attendance_from]),#ap-session')) {
            if (workspace==='calendar' && el.id==='ap-session') continue;
            delete el.dataset.edited;
            el.disabled=!!p;
            el.value=p?p[el.name||'session_id']:(el.name==='exam_type'?'final':el.id==='ap-session'?'0':'');
        }
        q('#ap-advanced-dates').open=false;
        delete q('#ap-cycle').dataset.checked;
        checkPaperDates();
    }
    function paperSummary(b) {
        const c=b.cycle;
        return '<h3>'+esc(b.mapping.subject_name)+' · '+esc(b.sitting)+'</h3><p>'+
            esc([c.code,c.exam_type,c.term,b.session_name,b.mapping.program,b.mapping.class_name,b.mapping.section].filter(Boolean).join(' · '))+
            '</p><small>Registration '+esc(c.registration_from)+' – '+esc(c.registration_until)+' · Evidence cutoff '+esc(c.evidence_cutoff)+
            ' · Reference '+esc(c.reference_day)+' · '+esc(c.timezone)+'</small>'+
            (b.schedule?'<details class="ap-rules"><summary>Attendance from '+esc(b.schedule.start)+' · '+b.schedule.slots.length+' weekly slots</summary>'+
                (b.schedule.slots.map(s=>'<small>'+esc([s.section,s.schedule_shift,s.day_of_week,s.lecture_start].filter(Boolean).join(' · '))+'</small>').join('')||'<p>Missing schedule requires review.</p>')+
                '<p>Holidays excluded · '+esc(b.schedule.holidays.join(', ')||'None')+'</p></details>':'')+
            '<details class="ap-rules"><summary>Assigned policy · '+esc(b.label)+'</summary><p>Pass mark '+esc(b.policy.pass_pct)+'% · Grace '+esc(b.policy.grace.limit)+' points</p>'+
            b.policy.components.map(k=>'<small>'+esc(k.key)+' · '+esc(k.max)+' marks · '+k.weight_bps/100+'% weight · Minimum '+esc(k.minimum_pct??0)+'%</small>').join('')+
            '<p>'+b.policy.grades.map(g=>esc(g.label)+' ≥ '+esc(g.from)+'%').join(' · ')+'</p>'+entrySummary(b.policy)+'</details>';
    }
    function rosterPanel(b,choose) {
        return '<section class="ap-card" id="ap-roster">'+paperSummary(b)+
            '<div class="ap-line"><input type="search" class="form-control" id="ap-person" placeholder="Search by roll number or name" aria-label="Search roster">'+
            (choose?btn('chooseall','Select all matches')+btn('clearmatches','Clear matches'):'')+'</div>'+
            '<small id="ap-total" role="status"></small><div id="ap-people"></div>'+
            (choose?'<div class="ap-actions">'+btn('submitpaper','Submit roster for review','','primary')+'</div>':'')+'</section>';
    }
    function matchedPeople() {
        const filter=q('#ap-person').value.trim().toLowerCase();
        return (paperData.people||paperData.binding.roster).filter(a=>(a.roll_number+' '+a.name).toLowerCase().includes(filter))
            .sort((a,b)=>a.roll_number.localeCompare(b.roll_number,'en',{numeric:true}));
    }
    function learningEvidence(a) {
        return (a.missing_learning?'<small class="text-danger">Missing scores · '+esc(a.missing_learning.join(', '))+'</small>':'')+
            Object.entries(a.learning||{}).map(([key,item])=>'<details><summary>'+
                esc(key+' · '+item.mark+' · '+item.events.length+' assessments')+'</summary>'+
                item.events.map(e=>'<small>'+esc(e.date+' · '+e.source+' #'+e.source_id+' · '+e.title+' · '+e.points+' / '+e.maximum)+'</small>').join('')+
                '</details>').join('');
    }
    function rosterRows() {
        const rows=matchedPeople();
        q('#ap-people').innerHTML=rows.map(a=>'<div class="ap-row"><label class="ap-person">'+
            (selection?'<input type="checkbox" class="form-check-input" value="'+a.admission_id+'" '+(a.missing_learning?'disabled ':'')+(selection.has(a.admission_id)?'checked':'')+'>':'')+
            '<span><strong>'+esc(a.roll_number)+' · '+esc(a.name)+'</strong><small>'+esc([a.class_name,a.section,a.shift].filter(Boolean).join(' · '))+'</small></span></label><div>'+learningEvidence(a)+'</div></div>').join('');
        rosterCount(rows.length);
    }
    function rosterCount(n) {
        q('#ap-total').textContent=n+' matches · '+(selection?selection.size+' selected across all matches':paperData.binding.roster.length+' registered');
        if (selection) q('[data-do=submitpaper]').disabled=!selection.size;
    }
    let availableAdmissions=[];
    const admissionName=a=>esc([a.roll_number,a.name,a.class_name,a.section,a.admission_date].filter(Boolean).join(' · '));
    async function rosterChanges() {
        const row=paperData;
        availableAdmissions=register&&!row.addition_barrier?await api('roster_options',{id:row.id}):[];
        const requests=[...(row.additions||[])].reverse();
        detailPage('Roster additions',['paper','Roster',row.id],row.binding.mapping.subject_name+' · '+row.binding.cycle.code,
            '<section class="ap-card"><h3>Roster additions</h3><p>New candidates need a second officer’s approval and a separate eligibility check. Existing marks stay unchanged.</p>'+
            (row.addition_barrier?'<p class="ap-notice">'+esc(row.addition_barrier)+'</p>':'')+
            (register&&!row.addition_barrier?(availableAdmissions.length?'<label>Eligible admission<select class="form-select" id="ap-extra"><option value="">Select an admission</option>'+
            availableAdmissions.map(a=>'<option value="'+a.admission_id+'" '+(a.missing_learning?'disabled':'')+'>'+admissionName(a)+(a.missing_learning?' · Missing scores':'')+'</option>').join('')+
            '</select></label><div id="ap-extra-source"></div>':'<p>No additional admissions match this paper.</p>'):'')+
            '<h4>Request history</h4>'+(requests.length?requests.map(r=>'<article class="ap-mark"><div class="ap-line"><strong>'+admissionName(r.person)+'</strong>'+
                chip(r.state==='pending'?'submitted':r.state)+'</div><p>Requested by #'+r.requested_by+' · '+esc(r.requested_at)+'</p><p>'+esc(r.reason)+'</p>'+learningEvidence(r.person)+
                (r.decided_by?'<p>Reviewed by #'+r.decided_by+' · '+esc(r.decided_at)+' UTC</p><p>'+esc(r.decision_reason)+'</p>':
                    freeze&&r.requested_by!==Number(root.dataset.actor)?'<div class="ap-actions">'+btn('reviewExtra','Review request',r.id)+'</div>':'<small>Awaiting another reviewer</small>')+
                '</article>').join(''):'<p>No requests yet.</p>')+'</section>');
    }
    function additionForm(request) {
        const person=request?.person||availableAdmissions.find(a=>a.admission_id===Number(q('#ap-extra').value));
        const section=q('#ap-extra-source');
        if (!person) { section.replaceChildren(); return; }
        const form='<section class="ap-card"><h3>'+admissionName(person)+'</h3>'+learningEvidence(person)+
            (request?'<p>Request · '+esc(request.reason)+'</p>':'')+
            '<label>Reason<textarea class="form-control" id="ap-extra-note" maxlength="500"></textarea></label><div class="ap-actions">'+
            (request?btn('rejectExtra','Reject',request.id,'outline-danger')+(paperData.addition_barrier?'':btn('approveExtra','Approve addition',request.id,'primary')):
                btn('requestExtra','Send for approval',person.admission_id,'primary'))+'</div></section>';
        if (request) detailPage('Review addition',['additions','Roster additions'],homeTitle,form);
        else section.innerHTML=form;
    }
    async function openPaper(id) {
        const row=paperData=await api('paper',{id:Number(id),review:freeze});
        selection=null;
        const decide=freeze && row.state==='pending' && Number(row.created_by)!==Number(root.dataset.actor);
        detailPage('Paper roster',paperBack(),'Roster #'+row.id+' · '+row.state,
            rosterPanel(row.binding,false)+(decide?'<section class="ap-card"><h3>Independent review</h3><label>Decision reason<textarea id="ap-reason" class="form-control" maxlength="500"></textarea></label>'+
            '<div class="ap-actions">'+btn('rejectpaper','Reject',row.id,'outline-danger')+btn('freezepaper','Freeze roster',row.id,'primary')+'</div></section>':
            '<p class="ap-notice">'+esc(row.reason||'Awaiting an independent reviewer.')+'</p>')+
            (row.state==='frozen'?'<div class="ap-actions">'+
                (register||freeze?btn('additions','Roster additions'+(row.additions?.some(r=>r.state==='pending')?' · Pending':'')):'')+
                (root.dataset.permit==='1'?btn('permits','Exam permits',row.id):'')+
                (register?btn('window','Teacher marking window',row.id):'')+(root.dataset.mark==='1'?btn('marks','Enter marks',row.id):'')+
                (root.dataset.amend==='1'?btn('amendmarks','Correct results',row.id):'')+
                (root.dataset.verify==='1'?btn('checkmarks','Review marks',row.id):'')+'</div>':'')+
            (row.state==='frozen' && root.dataset.assess==='1'?'<div class="ap-actions">'+btn('entryhealth','Eligibility summary',row.id)+btn('assess','Check exam eligibility',row.id,'primary')+'</div><div id="ap-evidence"></div>':''));
        rosterRows();
    }
    let permitData, permitRetry;
    async function permits(id) {
        const data=await api('permit_register',{id:Number(id)});
        if (data.paper_digest!==paperData.digest) throw Error('The frozen paper has changed. Reopen the roster.');
        permitData=data;
        permitRetry=null;
        const c=data.control, b=paperData.binding;
        const approve=root.dataset.activate==='1';
        const names=new Map(b.roster.map(a=>[a.candidate_id,a]));
        const states={unissued:'Unissued',review:'Needs review',revoked:'Revoked',suspended:'Suspended',valid:'Valid'};
        const controls=['off','stopped'].includes(c.state)?btn('requestpermits','Request activation',id):
            (approve && c.state==='pending' && c.actor_id!==Number(root.dataset.actor)?btn('enablepermits','Approve activation',id,'primary'):'')+
            (approve?btn('stoppermits',c.state==='pending'?'Decline request':'Suspend issuance',id,'outline-danger'):'');
        detailPage('Exam permits',['paper','Roster',id],homeTitle,
            '<section class="ap-card" id="ap-permits"><h3>'+esc(b.mapping.subject_name)+'</h3><p>'+
            esc([b.cycle.code,b.session_name,b.mapping.program,b.sitting,b.label].filter(Boolean).join(' · '))+'</p>'+
            '<div class="ap-notice"><strong>Issuance · '+esc(c.state)+'</strong>'+
            (c.reason?'<p>'+esc(c.reason)+' · Staff #'+c.actor_id+'</p>':'')+
            'Activation requires independent approval. Suspension invalidates existing permits. After reactivation, review and replace them.</div>'+
            '<label>Reason for this action<textarea class="form-control" id="ap-permit-reason" maxlength="500"></textarea></label>'+
            '<div class="ap-actions">'+controls+'</div>'+
            '<div class="ap-grid">'+input('lookup','Name, roll number or serial','','id="ap-permit-search" type="search"')+
            '<label>Permit status<select class="form-select" id="ap-permit-status"><option value="">All candidates</option>'+
            Object.entries(states).map(([key,label])=>'<option value="'+key+'">'+label+' ('+data.members.filter(m=>m.state===key).length+')</option>').join('')+
            '</select></label></div><p id="ap-permit-count" aria-live="polite"></p>'+
            '<div class="ap-mark-list">'+data.members.map(m=>{
                const person=names.get(m.candidate_id);
                const available=c.state==='active' && m.entry==='eligible' || ['valid','review','suspended'].includes(m.state);
                return '<article class="ap-mark" data-state="'+m.state+'"><label><input type="checkbox" value="'+m.candidate_id+'" '+(available?'':'disabled')+'> '+
                    '<strong>'+esc(person.roll_number+' · '+person.name+' · '+(m.serial||'No serial'))+'</strong></label>'+
                    '<p>'+states[m.state]+' · '+esc(m.entry==='reassess'?'Refresh eligibility':m.entry)+'</p>'+
                    (m.history.length?'<details><summary>History ('+m.history.length+')</summary>'+m.history.map(h=>
                        '<p>'+esc([h.serial,h.action,h.recorded_at,'Staff #'+h.actor_id,h.reason].join(' · '))+'</p>').join('')+'</details>':'')+'</article>';
            }).join('')+'</div><small>Select up to 100 candidates. Changing a filter clears hidden selections. Printing records a permit action even if you cancel the print dialog.</small>'+
            '<div class="ap-actions" id="ap-issuance">'+(c.state==='active'?btn('issue','Issue and print',id,'primary')+
            btn('reprint','Reprint',id)+btn('replace','Replace and print',id):'')+btn('revoke','Revoke',id,'outline-danger')+'</div></section>',
            headerButton('permits','Refresh register','rotate-right',false,id));
        filterPermits();
    }
    function filterPermits() {
        const term=q('#ap-permit-search').value.trim().toLowerCase(), state=q('#ap-permit-status').value;
        let n=0;
        all('#ap-permits article').forEach(a=>{
            a.hidden=Boolean((state && state!==a.dataset.state) || !a.querySelector('strong').textContent.toLowerCase().includes(term));
            if (a.hidden) a.querySelector('input').checked=false;
            else n++;
        });
        const selected=all('#ap-permits article input:checked');
        q('#ap-permit-count').textContent=n+' shown · '+selected.length+' selected';
        all('#ap-issuance button').forEach(b=>{
            const allowed={issue:['unissued'],reprint:['valid'],replace:['valid','review','revoked'],revoke:['valid','review','suspended']}[b.dataset.do];
            b.disabled=!selected.length || selected.length>100 || selected.some(i=>{
                const m=permitData.members.find(m=>m.candidate_id===Number(i.value));
                return !allowed.includes(m.state) || (b.dataset.do!=='revoke' && m.entry!=='eligible');
            });
        });
    }
    function printPermits(serials) {
        const b=paperData.binding, group=document.createElement('div');
        group.id='ap-print-permits';
        group.innerHTML=b.roster.filter(p=>serials[p.candidate_id]).map(p=>
            '<article><h1>Examination permit</h1><strong>'+esc(serials[p.candidate_id])+'</strong><h2>'+esc(p.name)+'</h2>'+
            '<p>'+esc([p.roll_number,b.mapping.program,p.class_name,p.section].filter(Boolean).join(' · '))+'</p>'+
            '<h2>'+esc(b.mapping.subject_name)+'</h2><p>'+esc([b.session_name,b.cycle.code,b.cycle.term,b.sitting].join(' · '))+'</p>'+
            '<p>Verify this serial in the current exam permit register before admission.</p></article>').join('');
        document.body.append(group);
        try { window.reportStaffTransfer?.('report_print'); window.print(); } finally { group.remove(); }
    }
    async function permitAction(action,id,button,confirmed) {
        const reason=q('#ap-permit-reason').value.trim();
        if (!reason) invalidField(q('#ap-permit-reason'),'Enter a reason for this action.');
        const state={requestpermits:'pending',enablepermits:'active',stoppermits:'stopped'}[action];
        const selected=new Set(all('#ap-permits article input:checked').map(i=>Number(i.value)));
        const rows=permitData.members.filter(m=>selected.has(m.candidate_id)).map(({candidate_id,revision,entry_id})=>({candidate_id,revision,entry_id}));
        if (!confirmed) {
            window.smartConfirm(button.textContent+'?',state?'This changes permit access for the entire paper.':rows.length+' selected. This action will be recorded.',()=>run(button,true));
            return;
        }
        const request={id:Number(id),revision:permitData.control.revision,reason};
        if (state) await api('control_permits',{...request,state,digest:permitData.paper_digest});
        else {
            const payload={...request,operation:action,rows};
            const signature=JSON.stringify(payload);
            if (permitRetry?.signature!==signature) permitRetry={signature,key:Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join('')};
            const saved=await api('change_permits',{...payload,key:permitRetry.key});
            if (action!=='revoke') printPermits(saved.serials);
        }
        await permits(id);
        status.textContent='Permit register updated.';
    }
    let sheet, verifying, amending, markPeople, editedCards;
    let draftTimer, savingDraft=false, editCounter=0;
    function queueDraft() {
        clearTimeout(draftTimer);
        const toggle=q('#ap-auto-draft');
        if (!toggle?.checked || savingDraft) return;
        draftTimer=setTimeout(async()=>{
            if (!toggle.isConnected || !toggle.checked || !root.isConnected) return;
            if (busy) return queueDraft();
            const message=q('#ap-draft-state');
            const pending=new Map([...editedCards].filter(([,c])=>c.dataset.changed).map(([id,c])=>[id,c.dataset.changed]));
            if (!pending.size) return;
            savingDraft=true;
            try {
                const entries=markPayload().filter(e=>pending.has(e.candidate_id));
                message.textContent='Saving private drafts…';
                const {drafts}=await api('write_marks',{id:Number(paperData.id),decision:'draft',entries});
                if (!toggle.isConnected) return;
                const members=new Map(sheet.members.map(m=>[m.candidate_id,m]));
                if (drafts?.length!==entries.length || drafts.some(d=>!pending.has(d.candidate_id)||!d.digest||d.result?.state!=='draft')) {
                    throw Error('Reopen the sheet to check saved revisions.');
                }
                for (const {candidate_id,result,digest} of drafts) {
                    const m=members.get(candidate_id), card=editedCards.get(candidate_id);
                    Object.assign(m,{result,digest,state:'draft',revision:result.revision});
                    if (card.dataset.changed===pending.get(candidate_id)) delete card.dataset.changed;
                    const fresh=document.createElement('template');
                    fresh.innerHTML=markCard(m,markPeople.get(candidate_id));
                    const identity=card.querySelector('.ap-identity');
                    identity.querySelectorAll(':scope > small,:scope > p').forEach(el=>el.remove());
                    identity.append(...fresh.content.querySelectorAll('.ap-identity > small,.ap-identity > p'));
                    if (!card.querySelector('.ap-trace')) card.append(...fresh.content.querySelectorAll('article > button,article > .ap-trace'));
                    else card.querySelector('.ap-trace').hidden=true;
                }
                dirty=[...editedCards.values()].some(c=>c.dataset.changed);
                root.dataset.unsaved=dirty?'1':'0';
                q('#ap-full-progress').innerHTML='Full roster · '+markProgress(sheet.members);
                const term=q('#ap-find').value.trim().toLowerCase();
                if (term) q('#ap-filter-progress').innerHTML='Search results · '+markProgress(matchingMarks(term));
                message.textContent=dirty?'Saved earlier edits. New changes pending.':'Drafts saved. Select Submit for review when ready.';
            } catch (e) {
                toggle.checked=false;
                message.textContent='Autosave stopped. Your edits are unsaved.';
                if (toggle.isConnected) notifyError(e.message);
            } finally {
                savingDraft=false;
                if (toggle.isConnected && dirty) queueDraft();
            }
        },1800);
    }
    function matchingMarks(term) {
        return sheet.members.filter(m=>{
            const person=markPeople.get(m.candidate_id);
            return (person.roll_number+' '+person.name).toLowerCase().includes(term);
        });
    }
    function markProgress(members) {
        const counts=new Map();
        for (const m of members) counts.set(m.state,(counts.get(m.state)||0)+1);
        return members.length+(members.length===1?' candidate':' candidates')+[...counts].map(([s,n])=>' · '+n+' '+esc(s==='empty'?'unmarked':s)).join('');
    }
    function validScore(value,component) {
        return value==='' || (/^(0|[1-9][0-9]{0,5})(?:\.[0-9]{1,4})?$/.test(value) && Number(value)<=Number(component.max));
    }
    root.addEventListener('keydown',event=>{
        if (!event.target.matches('#ap-sheet [data-component]') || event.isComposing || event.altKey || event.ctrlKey || event.metaKey) return;
        if (!['Enter','ArrowUp','ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        const fields=all('#ap-sheet [data-component]:enabled:not([readonly])').filter(f=>f.name===event.target.name);
        const i=fields.indexOf(event.target);
        const next=fields[i+(event.key==='ArrowUp'||event.shiftKey?-1:1)];
        if (i>=0 && next) { next.focus(); next.select(); }
    });
    root.addEventListener('paste',event=>{
        const field=event.target;
        if (!field.matches('#ap-sheet [data-component]:enabled:not([readonly])') || !event.clipboardData) return;
        event.preventDefault();
        const warn=q('#ap-paste-error');
        warn.textContent='';
        const text=event.clipboardData.getData('text/plain').replace(/\r\n?/g,'\n').replace(/\n$/,'');
        const cells=text.split('\n').map(row=>row.split('\t'));
        const cards=all('#ap-sheet .ap-mark'), first=cards.indexOf(field.closest('.ap-mark'));
        const start=sheet.policy.components.findIndex(c=>c.key===field.name);
        const writes=[], selected=new Set([...editedCards.values()].filter(c=>c.querySelector('[type=checkbox]:checked')));
        const fail=(message,target=field)=>{
            if (typeof window.showToast==='function') notifyError('Nothing pasted. '+message);
            else warn.textContent='Nothing pasted. '+message;
            target.setAttribute('aria-invalid','true');
            target.dataset.pasteError='1';
        };
        if (busy || first<0 || start<0) return fail('Wait for the sheet to finish loading.');
        if (first+cells.length>cards.length) return fail('Paste only within the visible page.');
        for (const [i,row] of cells.entries()) {
            const card=cards[first+i], inputs=card.querySelectorAll('[data-component]');
            if (row.length!==cells[0].length) return fail('Each row must have the same number of columns.');
            selected.add(card);
            for (const [j,raw] of row.entries()) {
                const target=inputs[start+j], component=sheet.policy.components[start+j];
                const location='Row '+(i+1)+', column '+(j+1)+' ';
                if (!target || !component || target.readOnly || target.matches(':disabled')) return fail(location+'is unavailable or locked.');
                const value=raw.trim();
                if (!value || !validScore(value,component)) return fail(location+'requires a score from 0 to '+component.max+' with up to four decimal places.',target);
                writes.push([target,value]);
            }
        }
        if (selected.size>100) return fail('Save your current batch before selecting more than 100 candidates.');
        for (const [target,value] of writes) {
            target.value=value;
            target.dispatchEvent(new Event('input',{bubbles:true}));
        }
    });
    let delegation=null, assignmentsForEntry=[], windowData=null;
    const localTime=utc=>new Date(utc.replace(' ','T')+'Z').toLocaleString(undefined,{dateStyle:'medium',timeStyle:'short'});
    async function teachingList() {
        const rows=await api('teaching_papers');
        delegation=null;
        assignmentsForEntry=rows;
        render('<section class="ap-card"><div class="ap-line"><h3>Open marking windows</h3><small>All academic sessions</small></div>'+
            (rows.length?rows.map(w=>'<article class="ap-mark"><div><strong>'+esc(w.subject)+' · '+esc(w.sitting)+'</strong><p>'+
                esc([w.session_name,w.cycle,w.program,w.class_name,w.section].filter(Boolean).join(' · '))+'</p><small>Closes '+esc(localTime(w.ends_utc))+
                ' (your local time)</small></div>'+btn('teach','Enter marks',w.id,'primary')+'</article>').join(''):
                '<p>No assigned papers are open for marking.</p>')+'</section>',false,'My exam papers',
            workspace==='marks'?['papers','Return to papers']:null,workspace==='teaching'?homeSubtitle:homeTitle,refreshButton('teaching'));
        locationState={action:'teaching'};
    }
    async function windowForm(id) {
        const data=await api('marking_window',{id:Number(id)});
        windowData=data;
        const w=data.window;
        const dates='type="datetime-local" required';
        detailPage('Teacher marking window',['paper','Roster',id],homeTitle,'<section class="ap-card">'+
            '<p>'+esc(paperData.binding.mapping.subject_name)+' · '+esc(paperData.binding.sitting)+'</p>'+
            (w?'<p class="ap-notice">'+(w.marker_id===data.teacher?.id?'Assigned to '+esc(data.teacher.name):'Previous teacher assignment')+
                ' · '+esc(localTime(w.starts_utc))+' – '+esc(localTime(w.ends_utc))+' (your local time)</p>':'')+
            (data.teacher?'<p>Subject teacher · '+esc(data.teacher.name)+'</p><p>Enter times in your device time zone ('+
                esc(Intl.DateTimeFormat().resolvedOptions().timeZone)+'). Access ends at the closing time.</p><div class="ap-grid">'+
                input('opens','Opens','',dates)+input('closes','Closes','',dates)+'</div>':
                '<p>Assign an active teacher to this subject before opening a window.</p>')+
            '<div class="ap-actions">'+(w?btn('revokeWindow','Revoke access',id,'outline-danger'):'')+
            (data.teacher?btn('setWindow',w?'Replace window':'Open window',id,'primary'):'')+'</div></section>');
    }
    function utcField(name) {
        const value=q('[name='+name+']').value;
        const d=new Date(value);
        if (!value || isNaN(d.getTime()) || new Date(d.getTime()-d.getTimezoneOffset()*60000).toISOString().slice(0,16)!==value)
            invalidField(q('[name='+name+']'),'Enter valid opening and closing times.');
        return d.toISOString().slice(0,19).replace('T',' ');
    }
    function markCard(m,person) {
        const r=m.result, score=r?.score;
        const canEdit=m.entry==='eligible' && (amending ? m.state==='verified'||(m.state==='returned' && r?.amendment)
            : !r?.amendment && ['empty','draft','returned'].includes(m.state));
        const allowed=verifying ? m.state==='submitted' && !m.contributed : canEdit;
        const absent=r?.kind==='absent';
        const summary=score ? [score.status.replaceAll('_',' '),score.final_percentage!=null?score.final_percentage+'%':'',
            score.grade,graceLabel(score),
            score.missing.length?'Missing '+score.missing.join(', '):'',
            score.failed_minima.length?'Below minimum '+score.failed_minima.join(', '):'',score.rounding_note].filter(Boolean).join(' · ') : '';
        return '<article class="ap-mark" data-candidate="'+m.candidate_id+'"><div class="ap-identity"><div class="ap-line"><strong>'+esc(person.roll_number+' · '+person.name)+'</strong>'+
            (allowed?'<label><input type="checkbox" name="selected"> Select '+esc(person.roll_number)+'</label>':'')+'</div>'+
            '<small>'+esc(m.state)+' · Revision '+m.revision+' · '+esc(m.entry==='reassess'?'Recheck eligibility':m.entry)+
            (verifying && m.contributed?' · Another reviewer is required':'')+'</small>'+
            (score?'<p>Saved result · '+esc(summary)+'</p>':'')+
            (r?.amendment?'<p>Correction · '+esc(r.amendment.reason)+'</p>':'')+
            (r?.reason && r.state!=='submitted'?'<p>Review · '+esc(r.reason)+'</p>':'')+
            '</div>'+(!r && (!allowed||verifying)?'':'<fieldset '+(allowed&&!verifying?'':'disabled')+'><div class="ap-grid">'+
            '<label>Attendance<select class="form-select" name="kind"><option value="marks">Sat exam</option><option value="absent" '+(absent?'selected':'')+'>Absent</option></select></label>'+
            sheet.policy.components.map(c=>input(c.key,esc(c.key)+' / '+esc(c.max)+' · '+c.weight_bps/100+'% weight'+
                (Number(c.minimum_pct)?' · '+esc(c.minimum_pct)+'% minimum':'')+(m.learning?.[c.key]!=null?' · Approved learning score':''),m.learning?.[c.key]??r?.marks?.[c.key]??'',(m.learning?.[c.key]!=null?'readonly ':'')+'data-component inputmode="decimal" maxlength="12" '+(absent?'disabled':''))).join('')+
            '</div>'+(delegation?'':input('hold','Result hold reason (optional)',r?.hold,'maxlength="500" data-hold'+(root.dataset.hold==='1'?'':' readonly')))+'</fieldset>')+
            (r&&!delegation?btn('markhistory','Revision history',m.candidate_id)+'<div class="ap-trace" hidden></div>':'')+'</article>';
    }
    async function openSheet(id,reviewing,correcting=false,position=null) {
        if (delegation) {
            const data=await api('teacher_sheet',{id:Number(id),window:delegation.id});
            sheet={policy:{components:data.components},members:data.members.map(m=>({...m,entry:'eligible',
                result:m.state==='empty'?null:{kind:m.kind,marks:m.marks}}))};
            paperData={id:Number(id),binding:{roster:data.members,mapping:{subject_name:delegation.subject},sitting:delegation.sitting,policy:{}}};
        } else sheet=await api('mark_sheet',{id:Number(id),verify:reviewing});
        verifying=reviewing;
        amending=correcting;
        const b=paperData.binding;
        markPeople=new Map(b.roster.map(a=>[a.candidate_id,a]));
        const order=new Intl.Collator('en',{numeric:true,sensitivity:'base'});
        sheet.members.sort((a,b)=>order.compare(markPeople.get(a.candidate_id).roll_number,markPeople.get(b.candidate_id).roll_number)||a.candidate_id-b.candidate_id);
        editedCards=new Map();
        detailPage(verifying?'Review marks':amending?'Correct results':'Enter marks',delegation?['teaching','My papers']:['paper','Roster',id],b.mapping.subject_name+' · '+b.sitting,
            '<section id="ap-sheet" class="ap-card">'+
            '<p>'+(delegation?'Eligible candidates · Closes '+esc(localTime(delegation.ends_utc))+' (your local time)':esc(b.label)+' · Pass mark '+esc(sheet.policy.pass_pct)+'%')+' · Private until publication</p>'+
            (b.policy.grace_pool?'<p class="ap-notice">'+esc(poolLabel(b.policy.grace_pool))+
                '. These marks show outcomes before shared grace. Review the complete cycle for final grades.</p>':'')+
            '<p class="ap-notice">'+(amending?'Correct verified marks or change a hold. The previous publication stays visible until a replacement is approved.':verifying?'Check each submission. Return marks if eligibility has changed.':'Blank scores stay incomplete. Enter 0 for zero marks. Changes select the candidate automatically.')+
            ' Select up to 100 candidates. Selections remain active across pages and searches.</p>'+
            input('find','Find a candidate','','id="ap-find" placeholder="Name or roll number"')+
            (delegation||verifying||amending?'':'<label><input type="checkbox" id="ap-auto-draft"> Autosave private drafts on this sheet</label><p role="status" id="ap-draft-state"></p>')+
            '<p id="ap-full-progress">'+(delegation?'Eligible candidates · ':'Full roster · ')+markProgress(sheet.members)+'</p><p id="ap-filter-progress" aria-live="polite"></p>'+
            (verifying?'':'<small>Enter or ↑ / ↓ moves between editable scores in a column. Paste a block of scores within the visible page in roll order. Locked cells and blanks stop the paste.</small>')+
            '<p id="ap-paste-error" class="text-danger" role="alert"></p>'+
            '<p id="ap-selected" aria-live="polite"></p><div class="ap-line" id="ap-mark-pages"></div><div class="ap-mark-list"></div>'+
            (verifying||amending?'<label>Reason for selected candidates<textarea class="form-control" maxlength="500" id="ap-review-note"></textarea></label>':'')+
            '<div class="ap-actions">'+(amending?btn('amend','Submit correction',id,'primary'):verifying?btn('returned','Return for correction',id,'outline-danger')+btn('verified','Verify marks',id,'primary'):
                btn('draft','Save draft',id)+btn('submitted','Submit for review',id,'primary'))+'</div></section>');
        if (position) q('#ap-find').value=position.term;
        updateSheet(null,position?.page||0);
        if (position) {
            const list=q('#ap-sheet .ap-mark-list');
            list.scrollTo(position.left,position.top);
            window.scrollTo(position.x,position.y);
        }
    }
    function updateSheet(target,page=0) {
        if (target?.id==='ap-auto-draft') return queueDraft();
        const card=target?.closest('.ap-mark');
        if (card && target.type!=='checkbox') {
            card.querySelector('[type=checkbox]').checked=true;
            card.dataset.changed=String(++editCounter);
            if (q('#ap-draft-state')) q('#ap-draft-state').textContent='Unsaved changes';
            queueDraft();
            const absent=card.querySelector('select').value==='absent';
            card.querySelectorAll('[data-component]').forEach(field=>field.disabled=absent);
        }
        if (card) {
            const id=Number(card.dataset.candidate);
            if (card.dataset.changed || card.querySelector('[type=checkbox]:checked')) editedCards.set(id,card);
            else editedCards.delete(id);
        }
        const list=q('#ap-sheet .ap-mark-list');
        if (!target || target.id==='ap-find') {
            const term=q('#ap-find').value.trim().toLowerCase();
            const matches=matchingMarks(term);
            q('#ap-filter-progress').innerHTML=term?'Search results · '+markProgress(matches):'';
            q('#ap-paste-error').textContent='';
            page=Math.max(0,Math.min(page,Math.ceil(matches.length/50)-1));
            list.dataset.page=page;
            list.scrollTo(0,0);
            const start=page*50;
            list.replaceChildren();
            for (const member of matches.slice(start,start+50)) {
                const saved=editedCards.get(member.candidate_id);
                if (saved) list.append(saved);
                else list.insertAdjacentHTML('beforeend',markCard(member,markPeople.get(member.candidate_id)));
            }
            if (!matches.length) list.textContent='No matching candidates.';
            q('#ap-mark-pages').innerHTML=matches.length<=50?'':(page?btn('markpage','Previous',page-1):'')+
                '<span>Page '+(page+1)+' of '+Math.ceil(matches.length/50)+' · '+matches.length+' matches</span>'+
                (start+50<matches.length?btn('markpage','Next',page+1):'');
        }
        const shown=list.childElementCount;
        const selected=[...editedCards.values()].filter(c=>c.querySelector('[type=checkbox]:checked')).length;
        q('#ap-selected').textContent=shown+' shown · '+selected+' selected';
        all('#ap-sheet .ap-actions button').forEach(b=>b.disabled=!selected || selected>100);
        if (target && target.id!=='ap-find') invalidate();
    }
    function markPayload() {
        const refs=new Map(sheet.members.map(m=>[m.candidate_id,m]));
        const entries=[];
        for (const card of editedCards.values()) {
            if (!card.querySelector('[type=checkbox]:checked')) {
                if (card.dataset.changed) throw Error('Reselect all edited candidates to keep your changes.');
                continue;
            }
            const {candidate_id,revision,digest,entry_id}=refs.get(Number(card.dataset.candidate));
            const entry={candidate_id,revision,digest,entry_id};
            if (verifying) {
                entry.reason=q('#ap-review-note').value.trim();
                if (!entry.reason) invalidField(q('#ap-review-note'),'Enter a review reason.');
            } else {
                entry.kind=card.querySelector('select').value;
                if (!delegation) entry.hold=card.querySelector('[data-hold]').value.trim();
                if (amending) {
                    entry.reason=q('#ap-review-note').value.trim();
                    if (!entry.reason) invalidField(q('#ap-review-note'),'Enter the correction reason.');
                }
                const fields=[...card.querySelectorAll('[data-component]')];
                if (entry.kind==='marks') fields.forEach((f,i)=>{
                    if (!validScore(f.value.trim(),sheet.policy.components[i])) invalidField(f,card.querySelector('strong').textContent+' · '+f.name+' requires 0 to '+sheet.policy.components[i].max+' with up to four decimal places.');
                });
                if (entry.kind==='absent' && fields.some(f=>!f.readOnly && f.value.trim())) invalidField(fields.find(f=>!f.readOnly && f.value.trim()),'Clear scores before marking '+card.querySelector('strong').textContent+' absent.');
                entry.marks=entry.kind==='absent'?[]:Object.fromEntries(fields.map(f=>[f.name,f.value.trim()]));
            }
            entries.push(entry);
        }
        return entries;
    }
    let exceptionData;
    async function openExceptions(candidate) {
        const id=Number(paperData.id), candidate_id=Number(candidate);
        exceptionData=await api('exceptions',{id,candidate_id});
        const person=paperData.binding.roster.find(a=>a.candidate_id===candidate_id);
        detailPage('Eligibility review',['returnentry','Eligibility',id],person.roll_number+' · '+person.name,
            '<section class="ap-card" id="ap-exceptions"><h3>Entry exceptions</h3><p>'+esc(paperData.binding.mapping.subject_name+' · '+paperData.binding.sitting)+'</p>'+
            '<p class="ap-notice">Record blocked decisions before requesting an exception. After approval or revocation, record the updated eligibility decision. Expiry is inclusive in '+esc(paperData.binding.cycle.timezone)+'.</p>'+
            exceptionData.items.map((item,index)=>{
                const r=item.request, reviewer=root.dataset.exception==='1' && ![r?.requested_by,r?.entry_actor].includes(Number(root.dataset.actor));
                const decide=reviewer && item.state==='pending', revoke=root.dataset.exception==='1' && item.state==='approved';
                return '<article class="ap-mark" data-rule="'+index+'"><h4>'+esc(item.key==='attendance'?'Attendance':'Fee item #'+item.key.slice(4))+' · '+esc(item.state)+'</h4>'+
                    '<p>'+esc(item.reason.toLowerCase().replaceAll('_',' '))+'</p>'+
                    (r?'<p>'+esc('Staff #'+r.requested_by+' · '+r.justification+' · Evidence '+r.evidence_reference+' · Until '+r.expires_on)+'</p>'+
                        (r.review_reason?'<p>'+esc('Reviewer #'+r.reviewed_by+' · '+r.review_reason)+'</p>':'')+
                        (r.revoke_reason?'<p>'+esc('Revoked by #'+r.revoked_by+' · '+r.revoke_reason)+'</p>':''):'')+
                    (item.can_request?'<div class="ap-grid">'+input('reference','Supporting document reference','','maxlength="120"')+
                        input('expires_on','Valid through','','type="date" min="'+exceptionData.today+'"')+'</div>':'')+
                    (item.can_request||decide||revoke?'<label>Reason<textarea class="form-control" maxlength="500"></textarea></label><div class="ap-actions">'+
                    (item.can_request?btn('askexception','Request exception',candidate_id,'primary'):decide?
                        btn('denyexception','Reject',candidate_id,'outline-danger')+btn('allowexception','Approve exception',candidate_id,'primary'):
                        btn('revokeexception','Revoke exception',candidate_id,'outline-danger'))+'</div>':'')+'</article>';
            }).join('')+'</section>');
    }
    async function saveException(button,action,candidate,confirmed) {
        const card=button.closest('article'), item=exceptionData.items[Number(card.dataset.rule)];
        const reason=card.querySelector('textarea').value.trim();
        if (!reason) invalidField(card.querySelector('textarea'),'Enter your reason.');
        const input={reason,digest:exceptionData.digest,entry_id:exceptionData.entry_id,expected:item.request?.id||0};
        if (item.can_request) {
            input.reference=card.querySelector('[name=reference]').value.trim();
            input.expires_on=card.querySelector('[name=expires_on]').value;
            if (!input.reference || input.expires_on<exceptionData.today) invalidField(card.querySelector(input.reference?'[name=expires_on]':'[name=reference]'),'Provide a document reference and a valid expiry date.');
        }
        if (!confirmed) {
            window.smartConfirm(button.textContent+'?', 'Only this requirement will be updated. Other unsaved details will be cleared.',()=>run(button,true));
            return;
        }
        const decision={askexception:'request',denyexception:'rejected',allowexception:'approved',revokeexception:'revoke'}[action];
        await api('change_exception',{id:Number(paperData.id),candidate_id:Number(candidate),key:item.key,decision,input});
        await openExceptions(candidate);
        status.textContent='Exception recorded. Review the eligibility decision.';
    }
    let eligibility;
    const decisionLabels={eligible:'Eligible',review:'Review required',blocked:'Blocked'};
    async function entryHealth(id) {
        const box=q('#ap-evidence');
        box.replaceChildren();
        const report=await api('entry_health',{id:Number(id)});
        const {decisions,sources,permits,missing,changed,total}=report;
        const metrics=[[total,'Candidates','users'],[decisions.eligible,'Eligible','circle-check'],
            [decisions.blocked,'Blocked','ban'],[decisions.review,'Need review','clipboard-list']];
        const flagged=(permits?.counts.review||0)+(permits?.counts.suspended||0);
        box.innerHTML='<section class="ap-card" aria-labelledby="entry-health-title">'+
            '<div class="ap-line"><h3 id="entry-health-title" tabindex="-1">Eligibility summary</h3>'+
            btn('entryhealth','Refresh summary',id)+'</div><small>Checked '+esc(report.checked_utc)+' UTC · Current evidence only</small>'+
            '<div class="ap-stats">'+metrics.map(([value,label,icon])=>'<div class="ap-card">'+metric(value,label,icon)+'</div>').join('')+'</div>'+
            '<p class="'+(missing+changed?'alert alert-warning':'ap-notice')+'">'+missing+' without a recorded decision · '+changed+
            ' with an outdated decision. '+(missing+changed?'Review eligibility before marking or issuing permits.':'Recorded decisions are current.')+'</p>'+
            '<h4>Blocked or incomplete checks</h4><p>Attendance · '+sources.attendance+' &nbsp; Fees · '+sources.fee+
            ' &nbsp; Enrollment or cutoff · '+sources.roster+(sources.condition?' · Additional blocks · '+sources.condition:'')+'</p><small>A candidate can appear in more than one category.</small>'+
            (permits?'<h4 class="mt-3">Permits · '+esc(permits.control)+'</h4><p>'+
                ['valid','review','suspended','revoked','unissued'].map(key=>(permits.counts[key]||0)+' '+(key==='review'?'need review':key)).join(' · ')+'</p>'+
                (flagged?'<p class="alert alert-warning" role="alert">Check affected permits in the register before accepting them.</p>':''):'')+
            '<div class="ap-actions">'+(permits?btn('permits','Open permit register',id):'')+btn('assess','Review candidates',id,'primary')+'</div></section>';
        box.scrollIntoView({block:'start'});
    }
    async function assess(id) {
        const box=q('#ap-evidence');
        box.replaceChildren();
        eligibility=await api('preview_entry',{id:Number(id)});
        const r=eligibility, changed=r.rows.filter(x=>x.changed).length;
        box.innerHTML='<section class="ap-card" id="ap-entry-guide"><h3>Exam eligibility</h3>'+
            '<p>Evidence through '+esc(paperData.binding.cycle.evidence_cutoff)+' · Recording saves a decision for every changed candidate. It does not issue permits.</p>'+
            '<div class="ap-bands">'+Object.entries(decisionLabels).map(([key,label])=>'<span>'+label+' · '+r.rows.filter(x=>x.decision.status===key).length+'</span>').join('')+'</div>'+
            '<div class="ap-line"><input type="search" id="ap-entry-search" class="form-control" aria-label="Search candidates" placeholder="Roll number or name">'+
            '<select class="form-select" id="ap-entry-status" aria-label="Entry decision"><option value="">All decisions</option>'+
            Object.entries(decisionLabels).map(([k,v])=>'<option value="'+k+'">'+v+'</option>').join('')+'<option value="changed">Unrecorded changes</option></select></div>'+
            '<div id="ap-entry-rows"></div><div class="ap-actions">'+(!r.ready?'<small>Preview only until the evidence cutoff.</small>':
            changed?btn('recordentry','Record '+changed+' changed decisions',id,'primary'):'<small>All decisions are up to date.</small>')+'</div></section>';
        sectionGuide();
        entryRows();
        box.scrollIntoView({block:'start'});
    }
    function entryReason(check) {
        if (check.gate==='condition') {
            return check.label+' · '+({block:'Entry blocked',pass:'Block does not apply',review:'Evidence needs review'}[check.outcome]);
        }
        return check.reason.toLowerCase().replaceAll('_',' ');
    }
    function entryRows() {
        const who=new Map(paperData.binding.roster.map(a=>[a.candidate_id,a]));
        const query=q('#ap-entry-search').value.trim().toLowerCase(), filter=q('#ap-entry-status').value;
        const rows=eligibility.rows.filter(x=>{
            const a=who.get(x.candidate_id);
            return (!filter || (filter==='changed'?x.changed:x.decision.status===filter)) &&
                (a.roll_number+' '+a.name).toLowerCase().includes(query);
        });
        q('#ap-entry-rows').innerHTML=rows.map(x=>{
            const a=who.get(x.candidate_id),d=x.decision,t=d.attendance;
            const reason=c=>(c.item?'Fee item #'+c.item+' · ':'')+entryReason(c)+(c.outcome==='waived'?' · Exception through '+c.expires_on:'');
            return '<div class="ap-row"><div><strong>'+esc(a.roll_number)+' · '+esc(a.name)+'</strong>'+
                (t?'<small>Attended '+t.attended+' of '+t.denominator+' · '+(t.leave+t.excused)+' excluded · '+t.missing+' missing · '+t.pending_late+' pending late requests</small>':'')+
                '<small>'+esc([...d.checks.map(reason),...(t?.issues||[]).map(v=>v.toLowerCase().replaceAll('_',' '))].join(' · ')||'Admission verified · No additional entry rules')+'</small>'+
                '<small>'+(x.recorded?'Recorded v'+x.recorded.revision+' · '+esc(decisionLabels[x.recorded.status])+(x.changed?' · Updated evidence':''):'Not recorded')+'</small></div>'+
                (paperData.binding.policy.eligibility?.waivable?.length?btn('exceptions','Exceptions',x.candidate_id):'')+
                '<span class="ap-chip ap-'+({eligible:'approved',review:'submitted',blocked:'rejected'})[d.status]+'">'+esc(decisionLabels[d.status])+'</span></div>';
        }).join('') || '<p class="ap-empty">No matching candidates.</p>';
    }
    let pilots=[];
    async function pilotPage() {
        [plan,pilots]=await Promise.all([api('assignments'),api('pilots')]);
        const names={expired:'Expired',pending:'Awaiting review',scheduled:'Scheduled',active:'Active',ended:'Ended',stopped:'Stopped',rejected:'Rejected'};
        render(
            '<section class="ap-card"><h3>Scheduled comparisons</h3><p>Start in Impact analysis. Choose a program, session and subject, then compare saved assignments for today or a future date. A second reviewer approves the frozen version.</p>'+
            '<p>Pilots open and close on the dates shown. Run a comparison on demand during that window. Stopping a pilot keeps its history.</p>'+
            '</section>'+
            (pilots.map(r=>{
                const s=r.snapshot, m=s.summary;
                const canDecide=root.dataset.activate==='1' && (r.phase==='pending'?Number(r.requested_by)!==Number(root.dataset.actor):['active','scheduled'].includes(r.phase));
                return '<section class="ap-card ap-pilot" data-tool="pilot" data-pilot="'+Number(r.id)+'"><div class="ap-line"><h3>'+esc(s.label)+' · #'+r.id+'</h3><span class="ap-chip ap-'+
                    (r.phase==='active'?'approved':r.phase==='pending'?'submitted':'draft')+'">'+esc(names[r.phase])+'</span></div>'+
                    '<div data-pane="0"><strong>'+esc(scopeLabel(r,displayName))+'</strong><p>'+esc(rangeLabel(r))+' · '+esc(s.timezone)+'</p>'+
                    '<div class="ap-bands"><span>'+m.compared+' compared</span><span>'+m.gained+' gained a pass</span><span>'+m.lost+' lost a pass</span><span>'+ (m.total-m.compared)+' excluded</span></div>'+
                    toolButtons(0,'Rules & history')+'</div><div data-pane="1"><h4>Frozen rules and review history</h4><p>Assignment #'+s.assignment+' · Pass mark '+esc(s.policy.pass_pct)+'% · Grace limit '+esc(s.policy.grace.limit)+' points</p>'+
                    s.policy.components.map(c=>'<p>'+esc(c.key)+' · '+esc(c.max)+' marks · '+c.weight_bps/100+'% weight · Minimum '+esc(c.minimum_pct ?? 0)+'%</p>').join('')+
                    '<p>'+s.policy.grades.map(g=>esc(g.label)+' ≥ '+esc(g.from)+'%').join(' · ')+'</p>'+entrySummary(s.policy)+
                    '<p>Passes '+m.before+' → '+m.after+' · '+m.grades+' grade changes · '+m.students+' students affected</p>'+
                    Object.entries(m.excluded).map(([why,n])=>'<p>'+esc(why)+' · '+n+'</p>').join('')+
                    '<small>Requested by '+esc(r.requester_name || 'Former staff member')+' · '+esc(r.requested_at)+'</small>'+
                    (r.reason?'<p>Reviewed by '+esc(r.reviewer_name || 'Former staff member')+' · '+esc(r.reviewed_at)+' UTC · '+esc(r.reason)+'</p>':'')+
                    (r.stop_reason?'<p>Stopped by '+esc(r.stopper_name || 'Former staff member')+' · '+esc(r.stopped_at)+' UTC · '+esc(r.stop_reason)+'</p>':'')+toolButtons(1,canDecide?'Decision':null)+
                    (r.phase==='active'?btn('runpilot','Run frozen comparison',r.id,'primary'):'')+'</div>'+
                    (canDecide?'<div data-pane="2"><strong>'+esc(scopeLabel(r,displayName))+'</strong><label>Decision reason<textarea class="form-control" maxlength="500" rows="2"></textarea></label><div class="ap-actions">'+
                        (r.phase==='pending'?btn('rejectpilot','Reject',r.id,'outline-danger')+btn('approvepilot','Approve pilot',r.id,'primary'):
                        btn('stoppilot','Stop pilot',r.id,'outline-danger'))+btn('toolStep','← Rules & history',1)+'</div></div>':'')+'</section>';
            }).join('') || '<section class="ap-card ap-empty">No pilots yet.</section>'),false,'',null,'',refreshButton('pilots')+
            '<a class="btn btn-sm btn-primary" href="academic_policies.php?workspace=impact" data-module="academic_policies.php?workspace=impact" aria-label="Open impact analysis" title="Open impact analysis">'+
            '<i class="fas fa-chart-column" aria-hidden="true"></i><span>Open impact analysis</span></a>');
        locationState={action:'pilots'};
        for (const card of all('.ap-pilot')) {
            const r=pilots.find(row=>Number(row.id)===Number(card.dataset.pilot));
            const draft=stored('pilot-'+r.id);
            const reason=card.querySelector('textarea');
            const valid=draft && draft.digest===r.digest && draft.phase===r.phase;
            if (valid && reason) reason.value=draft.reason || '';
            toolStep(card,valid && draft.step<= (reason?2:1) ? draft.step : 0);
        }
    }
    let report;
    async function impactPage() {
        plan=await api('assignments');
        report=null;
        render(
            '<section class="ap-card" id="ap-impact" data-tool="impact"><div data-pane="0"><h3>Compare recorded exam results</h3>'+
            '<p>Choose a session and reference date. Select a program to narrow the subject list. You can compare saved rules or try an approved policy without changing recorded scores.</p>'+
            '<div class="ap-grid"><label>Academic session<select id="ap-session" class="form-select">'+
            options(plan.sessions,'Choose a session',displayName)+'</select></label>'+
            '<label>Reference date<input type="date" id="ap-start" class="form-control"></label>'+
            '<label>Program<select id="ap-program" class="form-select">'+options(plan.programs,'All programs',displayName)+'</select></label>'+
            '<label>Subject mapping<select id="ap-subject" class="form-select"></select></label></div>'+
            '<div class="ap-actions ap-tool-actions">'+btn('toolStep','Scenario →',1,'primary')+'</div></div>'+
            '<div data-pane="1"><h3>Choose scoring rules</h3><p class="ap-scope-summary"></p><div class="ap-impact-scenario"><label>Scoring scenario<select id="ap-version" class="form-select">'+
            options(plan.versions,'Follow saved assignments',v=>v.code+' · v'+v.version_no+' (override)')+'</select></label>'+
            '<div class="ap-actions">'+btn('compare','Run comparison','','primary')+btn('queueimpact','Queue summary')+'</div></div>'+
            '<small>Run a comparison for individual results and pilot requests. For large groups, queue a summary and check My latest summary for progress.</small>'+toolButtons(1)+'</div>'+
            '<div data-pane="2"><h3>Comparison</h3><p class="ap-scope-summary"></p><div class="ap-actions">'+
            btn('toolStep','← Scenario',1)+btn('returnComparison','Reopen comparison')+'</div></div></section>'+
            '<div id="ap-report" aria-live="polite"></div>',false,'',null,'',refreshButton('myimpact'));
        subjectOptions();
        const selected=plan.sessions.find(s=>Number(s.id)===Number(root.dataset.session));
        if (selected) {
            q('#ap-session').value=String(selected.id);
            setImpactDate(selected);
        }
        locationState={action:'impact'};
        toolStep(q('#ap-impact'),0);
    }
    async function compareImpact(queue=false) {
        validateImpact();
        if (!q('#ap-version').value) invalidField(q('#ap-version'),'Select a scoring scenario.');
        const scope={technology_id:Number(q('#ap-program').value),subject_id:Number(q('#ap-subject').value),
            session_id:Number(q('#ap-session').value),starts_on:q('#ap-start').value};
        const version=Number(q('#ap-version').value);
        if (queue) {
            await api('queue_impact',{scope,id:version});
            locationState.returnComparison=false;
            return latestImpact();
        }
        const result=await api('impact',{scope,id:version});
        locationState.mode='comparison';
        toolStep(q('#ap-impact'),2);
        showImpact({...result,scope,version});
    }
    function setImpactDate(session) {
        const today=root.dataset.today;
        q('#ap-start').value=session && session.start_date<=today && session.end_date>=today ? today : session?.start_date || '';
    }
    let impactJob;
    async function latestImpact() {
        const job=await api('impact_job');
        if (!job) {
            status.textContent='You have no queued or completed comparisons.';
            status.scrollIntoView({block:'nearest'});
            return;
        }
        if (locationState.mode!=='job') locationState.returnComparison=locationState.step===2 && locationState.mode==='comparison';
        locationState.mode='job';
        toolStep(q('#ap-impact'),2);
        impactJob=job;
        report=null;
        const target=q('#ap-report');

        const scope=job.scope;
        const name=(items,id,all)=>id ? (items.find(item=>Number(item.id)===id)?.name || '#'+id) : all;
        const label=[name(plan.sessions,scope.session_id,''),name(plan.programs,scope.technology_id,'All programs'),
            name(plan.subjects,scope.subject_id,'All subjects'),scope.starts_on,
            job.version?'Version #'+job.version:'Saved assignments'].join(' · ');
        const messages={
            queued:'Queued for scoring',running:'Scoring in progress',checking:'Checking source records',
            stale:'Source records or rules changed. Queue a new comparison.',
            cancelled:'Comparison cancelled',complete:'Verified summary at completion'
        };
        const active=['queued','running','checking'].includes(job.state);
        if (job.summary) showImpact({...job.summary,background:true,details:[]});
        else target.replaceChildren();
        const panel=document.createElement('section');
        panel.className='ap-card';
        panel.innerHTML='<div class="ap-line"><h3>Summary #'+job.id+'</h3></div>'+
            '<p>'+esc(label)+'</p><strong>'+esc(messages[job.state])+'</strong>'+
            '<p>'+job.processed+' results processed · '+esc(job.updated)+' UTC</p>'+
            (active?'<div class="ap-line">'+btn('advanceimpact',job.state==='checking'?'Verify results':'Process next batch',job.id,'primary')+
                btn('cancelimpact','Cancel summary',job.id,'outline-danger')+'</div>':'');
        target.prepend(panel);
        target.scrollIntoView({block:'start'});
    }
    function showImpact(r) {
        report=r;
        const target=q('#ap-report');
        if (!r.total) {
            target.innerHTML='<p class="ap-notice">No recorded results in this selection.</p>';
            return;
        }
        const rate=n=>r.compared ? (100*n/r.compared).toFixed(1)+'%' : '—';
        const metrics=[[r.total,'Recorded results'],[r.compared,'Compared'],[r.changed,'Changed results'],[r.total-r.compared,'Excluded']];
        target.innerHTML='<div class="ap-stats">'+metrics.map(([n,label],i)=>'<div class="ap-card">'+metric(n,label,['file-lines','scale-balanced','arrows-rotate','circle-minus'][i])+'</div>').join('')+'</div>'+
            (r.pilot?'<section class="ap-card"><div class="ap-line"><div><h3>Comparison pilot · '+esc(r.pilot.label)+'</h3><small>Ends before '+esc(r.pilot.ends_before)+' · Independent approval required</small></div>'+btn('requestpilot','Request pilot','','primary')+'</div></section>':'')+
            '<section class="ap-card"><h3>Pass rate · '+rate(r.before)+' → '+rate(r.after)+'</h3>'+
            '<p>Recorded passes '+r.before+' · Projected passes '+r.after+' · Both rates include grace passes and use only comparable results.</p>'+
            '<div class="ap-bands"><span>'+r.gained+' fail → pass</span><span>'+r.lost+' pass → fail</span><span>'+r.grades+' grade changes</span></div>'+
            '<p class="mt-3">Changes affect '+r.students+' students across '+r.subjects+' subject mappings and '+r.programs+' programs.</p>'+
            (r.compared<r.total?'<h4>Excluded from both rates</h4><div class="ap-bands">'+
                Object.entries(r.excluded).map(([why,n])=>'<span>'+esc(why)+' · '+n+'</span>').join('')+'</div>':'')+
            '</section>'+(r.details.length?'<section class="ap-card"><h3>Result details</h3><div class="ap-line">'+
            '<input class="form-control" id="ap-find" maxlength="120" type="search" aria-label="Search results" placeholder="Search roll number, subject or reason">'+
            '<select class="form-select" id="ap-kind" aria-label="Result type"><option value="">Changes and exclusions</option>'+
            '<option value="changed">Changed only</option><option value="lost">Pass to fail</option><option value="gained">Fail to pass</option>'+
            '<option value="excluded">Excluded only</option></select>'+(r.paging?btn('filterimpact','Apply filters',0):'')+'</div><div id="ap-rows" aria-live="polite"></div></section>':'');
        if (!r.pilot && !r.background && q('#ap-impact') && q('#ap-version').value==='0') {
            const note=document.createElement('p');
            note.className='ap-notice';
            note.textContent='To request a pilot, select one program and subject, a session with an end date, and today or a future date. At least one result must be comparable.';
            target.prepend(note);
        }
        if (r.details.length) impactRows();
        target.scrollIntoView({block:'start'});
    }
    async function loadImpactPage(page) {
        const current=report;
        if (!current.paging) return impactRows(page);
        const view={page,kind:q('#ap-kind').value,term:q('#ap-find').value.trim(),snapshot:current.paging.snapshot};
        try {
            const data=current.pilotId ? await api('run_pilot',{id:current.pilotId,view})
                : await api('impact',{id:current.version,scope:current.scope,view});
            if (current!==report) return;
            if (data.paging?.snapshot!==view.snapshot) throw new Error('Comparison changed. Run it again.');
            current.details=data.details;
            current.paging=data.paging;
            impactRows(page);
        } catch (error) {
            if (current===report) {
                report=null;
                q('#ap-report').textContent='Unable to refresh results. Run the comparison again.';
            }
            throw error;
        }
    }
    function impactRows(page=0) {
        const needle=q('#ap-find').value.trim().toLowerCase(), kind=q('#ap-kind').value;
        const rows=report.paging ? report.details : report.details.filter(d=>{
            const was=d.before?.[0]!=='fail', now=['pass','grace'].includes(d.after?.[0]);
            const match=!kind || (d.reason ? kind==='excluded' : kind==='changed' || (kind==='lost'?was&&!now:kind==='gained'&&!was&&now));
            return match && [d.roll,d.program,d.subject,d.reason,d.version].join(' ').toLowerCase().includes(needle);
        });
        const size=report.paging?.size ?? 25, total=report.paging?.matched ?? rows.length;
        const start=page*size, visible=report.paging ? rows : rows.slice(start,start+size);
        const result=values=>esc(values.join(' · ').replace('fail_component','component minimum failed'))+'%';
        q('#ap-rows').innerHTML=visible.map(d=>'<div class="ap-row"><div><strong>'+
            esc(d.roll || 'Unknown roll')+' · '+esc(d.subject || 'Unknown subject')+' #'+d.subject_id+'</strong><small>'+
            esc([d.program,d.version].filter(Boolean).join(' · '))+'</small></div>'+
            (d.reason?'<span class="ap-chip ap-submitted">'+esc(d.reason)+'</span>':'<div>'+result(d.before)+' → '+result(d.after)+
                (d.minima.length?'<small>Below minimum on '+d.minima.map(esc).join(', ')+'</small>':'')+'</div>')+'</div>').join('')+
            '<div class="ap-line">'+(page?btn('results','Previous',page-1):'')+
            (total?(start+1)+'–'+Math.min(start+size,total)+' of '+total:'No matching results')+
            (start+size<total?btn('results','Next',page+1):'')+'</div>';
    }
    function component(c) {
        const source=base.learning?.[c.key];
        const missing=source && !categories.some(item=>item.id===source.id);
        const picker=categories.length||source?'<label>Score source<select class="form-select" name="learning"><option value="">Manual entry</option>'+
            (missing?'<option selected value="'+source.id+'">Unavailable · '+esc(source.name)+'</option>':'')+
            categories.map(item=>'<option value="'+item.id+'" '+(source?.id===item.id?'selected':'')+'>'+
                esc(item.scheme+' · '+item.name+' · '+item.aggregation_method)+'</option>').join('')+'</select></label>':'';
        return '<div class="ap-component">'+input('key','Component key',c.key,'maxlength="40" placeholder="e.g. theory"')+
            input('max','Maximum marks',c.max)+input('weight','Weight (%)',c.weight_bps/100)+
            input('minimum','Minimum (%)',c.minimum_pct ?? '','inputmode="decimal" placeholder="Optional"')+
            picker+btn('remove','Remove','','outline-danger')+'</div>';
    }
    function grade(g,index) {
        return '<div class="ap-grade">'+input('label','Grade',g.label,'maxlength="10"')+input('from','Starts at (%)',g.from)+
            input('grade_points','Points',base.progression?.gpa?.bands[index]?.points??(g.label==='F'?'0':''))+
            btn('remove','Remove','','outline-danger')+'</div>';
    }
    const feeModes={zero_balance:'Zero balance',paid:'Paid in full',not_overdue:'No overdue balance'};
    const itemTitle=i=>i.plan+' · '+i.label+' #'+i.id;
    function attemptHelp(method) {
        if (!method) return 'Each sitting is reported separately. Leave the cycle codes blank.';
        return (method==='best'?'Passing results rank above failures and absences. Exact percentages break ties within each outcome, then the earlier sitting wins.':
            'The last published sitting in this list counts, even for a lower grade or absence.')+
            ' Enter the final first, followed by resit or supplementary cycles in order. Use the same policy version throughout. Midterms stay separate. A hold pauses the official decision.';
    }
    const poolLabel=p=>'Shared grace · '+p.points+' points per candidate per cycle · Up to '+p.max_subjects+' subject'+(p.max_subjects===1?'':'s');
    const poolHelp='The smallest eligible shortfall comes first. Ties use subject code, then mapping ID. Held results count toward the budget. Corrections may shift an award to another subject.';
    function entrySummary(policy) {
        const rules=policy.eligibility;
        const scale=policy.progression?.gpa;
        const gpa=scale?'<h4>Credit-weighted GPA</h4><p>'+esc(scale.bands.map(b=>b.label+' = '+b.points).join(' · '))+
            '</p><p>'+esc(scale.minimum===null?'No minimum GPA':'Minimum GPA · '+scale.minimum)+'</p>':'';
        const recommendation=policy.progression?'<h4>Promotion recommendation</h4><p>Allowed failures · '+policy.progression.max_failures+'</p><ul>'+
            policy.progression.subjects.map((id,i)=>'<li>'+esc(curriculum.find(c=>c.id===id)?.label||'Subject mapping #'+id)+
                (scale?' · '+esc(scale.credits[i])+' credits':'')+'</li>').join('')+'</ul>'+gpa:'';
        const pool=policy.grace_pool?'<h4>Shared grace</h4><p>'+esc(poolLabel(policy.grace_pool))+'</p><p>'+poolHelp+'</p>':'';
        const learning=policy.learning?'<h4>Learning scores</h4><ul>'+Object.entries(policy.learning).map(([key,c])=>
            '<li>'+esc(key+' · '+c.name+' #'+c.id+' · '+c.aggregation_method)+'</li>').join('')+'</ul>':'';
        const attempts=learning+pool+recommendation+(policy.attempts?'<h4>Official result · '+esc(policy.attempts.method)+'</h4><p>'+
            esc(policy.attempts.cycles.join(' → '))+'</p><p>'+attemptHelp(policy.attempts.method)+'</p>':'');
        if (!rules) return attempts+'<p>No exam entry rules configured.</p>';
        return attempts+'<h4>Exam entry requirements</h4>'+
            (rules.attendance_bps?'<p>Subject attendance ≥ '+rules.attendance_bps/100+'% · Approved leave and excused lectures excluded</p>':'')+
            rules.fees.map(f=>{
                const item=entryItems.find(i=>Number(i.id)===f.item);
                return '<p>'+esc(item?itemTitle(item):'Unavailable item #'+f.item)+' · '+esc(feeModes[f.mode])+'</p>';
            }).join('')+(rules.waivable?.length?'<p>Exceptions allowed for '+esc(rules.waivable.join(', '))+'</p>':'')+
            (rules.conditions||[]).map(c=>'<p>Block when '+esc(describeCondition(c.when))+' · '+esc(c.label)+'</p>').join('')+
            '<small>Missing evidence requires review. All configured requirements must pass.</small>';
    }
    const entryFacts={attendance_bps:'Attendance (%)',attended:'Lectures attended',denominator:'Countable lectures',
        absent:'Absences',late:'Late arrivals',...feeModes};
    const operators={lt:'Below',lte:'At most',eq:'Equal to',gte:'At least',gt:'Above'};
    const choices=(name,label,items,selected)=>'<label>'+label+'<select class="form-select" name="'+name+'">'+
        Object.entries(items).map(([key,text])=>'<option value="'+key+'"'+(key===selected?' selected':'')+'>'+esc(text)+'</option>').join('')+'</select></label>';
    function conditionValue(node) {
        if (node.fact in feeModes) return '<label>Required fee item<select class="form-select" name="feeRef">'+
            options(entryItems,'Select a required item',itemTitle).replace('value="'+node.item+'"','value="'+node.item+'" selected')+'</select></label>'+
            choices('flag','Is this true?',{yes:'Yes',no:'No'},node.value===false?'no':'yes');
        return choices('comparison','Comparison',operators,node.op)+input('threshold',node.fact==='attendance_bps'?'Percent':'Lectures',
            node.value==null?'':node.fact==='attendance_bps'?node.value/100:node.value);
    }
    function conditionField(node={fact:'attendance_bps'}) {
        return '<div class="ap-predicate">'+choices('fact','Measure',entryFacts,node.fact)+
            '<div class="ap-value">'+conditionValue(node)+'</div><label><input type="checkbox" name="negate" '+
            (node.not?'checked':'')+'> Invert</label>'+btn('removecheck','Remove check')+'</div>';
    }
    function conditionGroup(node={group:'all',children:[{fact:'attendance_bps'}]},level=1) {
        return '<fieldset class="ap-condition" data-level="'+level+'"><legend>Condition group '+level+'</legend>'+
            '<div class="ap-line">'+choices('logic','Match',{all:'All checks',any:'Any check',notall:'Not all checks',notany:'None of the checks'},
                (node.not?'not':'')+node.group)+(level>1?btn('removegroup','Remove group'):'')+'</div>'+
            '<div class="ap-children">'+node.children.map(n=>n.group?conditionGroup(n,level+1):conditionField(n)).join('')+'</div>'+
            '<div class="ap-line">'+btn('addcheck','Add check')+(level<4?btn('addgroup','Add group'):'')+'</div></fieldset>';
    }
    function conditionBlock(rule={}) {
        return '<div class="ap-block"><div class="ap-line">'+input('reasonLabel','Reason for blocking entry',rule.label||'','maxlength="80"')+
            btn('removeblock','Remove block','','outline-danger')+'</div>'+conditionGroup(rule.when)+'</div>';
    }
    function readCondition(group,fees,min) {
        const logic=group.querySelector('[name=logic]').value;
        const children=[...group.querySelector(':scope > .ap-children').children].map(row=>{
            if (row.matches('fieldset')) return readCondition(row,fees,min);
            const get=name=>row.querySelector('[name='+name+']').value.trim();
            const fact=get('fact'),not=row.querySelector('[name=negate]').checked;
            if (fact in feeModes) {
                const item=Number(get('feeRef'));
                if (!fees.some(f=>f.item===item)) invalidField(row.querySelector('[name=feeRef]'),'Select a fee already listed in Required fees.');
                return {fact,not,item,op:'eq',value:get('flag')==='yes'};
            }
            if (!min) invalidField(q('[name=attendance]'),'Set the minimum subject attendance before adding lecture checks.');
            const raw=get('threshold'),percent=fact==='attendance_bps';
            if (percent?!/^\d{1,3}(\.\d{1,2})?$/.test(raw)||Number(raw)>100:!/^\d{1,5}$/.test(raw)) {
                invalidField(row.querySelector('[name=threshold]'),'Enter a percentage from 0 to 100 with up to two decimals or a whole lecture count.');
            }
            return {fact,not,op:get('comparison'),value:percent?Math.round(Number(raw)*100):Number(raw)};
        });
        if (!children.length) throw Error('Add at least one check to each group.');
        return {group:logic.endsWith('all')?'all':'any',not:logic.startsWith('not'),children};
    }
    function describeCondition(node) {
        const prefix=node.not?'NOT ':'';
        if (node.group) return prefix+'('+node.children.map(describeCondition).join(node.group==='all'?' AND ':' OR ')+')';
        if (node.item) return prefix+'Fee #'+node.item+' · '+entryFacts[node.fact]+' = '+(node.value?'Yes':'No');
        return prefix+entryFacts[node.fact]+' '+operators[node.op].toLowerCase()+' '+(node.fact==='attendance_bps'?node.value/100+'%':node.value);
    }
    function feeField(f={}) {
        const missing=f.item && !entryItems.some(i=>Number(i.id)===f.item);
        return '<div class="ap-fee"><label>Plan item<select class="form-select" name="item"><option value="">Choose an item</option>'+
            (missing?'<option value="" selected>Unavailable #'+Number(f.item)+'</option>':'')+
            entryItems.map(i=>'<option value="'+Number(i.id)+'" '+(Number(i.id)===f.item?'selected':'')+'>'+esc(itemTitle(i))+'</option>').join('')+
            '</select></label><label>Clearance<select class="form-select" name="mode">'+
            Object.entries(feeModes).map(([k,v])=>'<option value="'+k+'" '+(k===f.mode?'selected':'')+'>'+v+'</option>').join('')+
            '</select></label>'+btn('removefee','Remove','','outline-danger')+
            '<label><input type="checkbox" name="optional_fee" '+(base.eligibility?.waivable?.includes('fee-'+f.item)?'checked':'')+'> Allow reviewed exception for this fee</label></div>';
    }
    function promotionField(id=0) {
        return '<div class="ap-line ap-required"><select class="form-select" aria-label="Required subject mapping"><option value="0">Select a subject</option>'+
            (id && !curriculum.some(c=>c.id===id)?'<option selected value="'+id+'">Subject mapping #'+id+'</option>':'')+
            curriculum.map(c=>'<option value="'+c.id+'" '+(c.id===id?'selected':'')+'>'+esc(c.label+' · '+(c.credits?c.credits+' credits':'No credits'))+'</option>').join('')+
            '</select>'+btn('removeSubject','Remove','','outline-danger')+'</div>';
    }
    const draftSteps=['Scoring','Assessments','Grades','Eligibility','Review'];
    const draftHints=[
        'Choose a template first. Give the policy a unique code, then set the pass mark and grace allowance. Leave shared grace blank unless papers share a limit.',
        'Decide how much each assessment counts. For example, 20% sessional and 80% final add up to 100%.',
        'Set the grade thresholds. For a single exam, keep results separate and leave promotion settings unchanged.',
        'Choose who can sit the exam. Leave attendance and fees blank if there are no entry requirements.',
        'Check the summary and try sample marks. Saving creates a draft. Submit it separately for independent review.'
    ];
    function showDraftStep(index) {
        const expanded=index===-1;
        all('[data-draft-page]').forEach(el=>el.hidden=!expanded && Number(el.dataset.draftPage)!==index);
        q('#ap-draft-guide').innerHTML=stepNav(draftSteps,index,'draftStep')+
            '<div class="ap-line"><h3 id="ap-draft-title" tabindex="-1">'+(expanded?'All policy fields':stepTitle(draftSteps,index,draftSteps[index]))+'</h3>'+
            btn('draftStep',expanded?'Guided steps':'All fields',expanded?0:-1)+'</div>'+
            (expanded?'':'<p>'+draftHints[index]+'</p>');
        const last=expanded || index===draftSteps.length-1;
        q('#ap-draft-actions').innerHTML=btn('cancelDraft','Discard draft','','light')+
            (index>0?btn('draftStep','← Previous',index-1):'')+
            (last?btn('save','Save draft','','primary'):btn('draftStep','Next · '+draftSteps[index+1]+' →',index+1,'primary'));
        const value=name=>q('[name='+name+']').value.trim() || '—';
        q('#ap-draft-summary').textContent=index===4?[value('code').toUpperCase(),'Pass mark '+value('pass')+'%','Grace '+value('grace'),
            all('.ap-component').length+' components',q('#ap-weight').textContent,all('.ap-grade').length+' grades',
            'Attendance '+(value('attendance')==='—'?'off':value('attendance')+'%'),all('.ap-fee').length+' fee requirements'].join(' · '):'';
    }
    function builder(row=null, preset=0, expanded=false, recovery=null) {
        current=row;
        expected=Number(row?.version_no || 0);
        base=row ? JSON.parse(row.definition_json) : presets[preset].policy;
        policyPage((row?'Revise policy · ':'Create policy · ')+'Draft version '+(expected+1),
            '<section class="ap-card ap-policy-editor" aria-labelledby="ap-draft-title">'+
            '<header id="ap-draft-guide"></header><section class="ap-card" data-draft-page="0"><h3>Scoring rules</h3><div class="ap-grid">'+
            (!row?'<label>Starting template<select class="form-select" id="ap-preset">'+presets.map((p,i)=>
            '<option value="'+i+'" '+(i===preset?'selected':'')+'>'+esc(p.name)+'</option>').join('')+'</select></label>':'')+
            input('code','Policy code',row?.code || '',row?'readonly':'maxlength="40" placeholder="DAE_ANNUAL"')+
            input('pass','Pass mark (%)',base.pass_pct)+input('grace','Grace per paper (points)',base.grace.limit)+'</div>'+
            '<p id="ap-pass-help" aria-live="polite">The first passing grade follows the pass mark unless you edit its threshold.</p>'+
            '<p>Use an uppercase policy code. Compare exact scores before rounding to two decimals. Grace cannot override a component minimum.</p></section>'+
            '<section class="ap-card" data-draft-page="0"><h3>Shared grace</h3><p>Optional. Leave both fields blank to apply grace independently to each paper.</p>'+
            '<div class="ap-grid">'+input('pool_points','Points per candidate per cycle',base.grace_pool?.points??'')+
            input('pool_subjects','Maximum subjects per candidate',base.grace_pool?.max_subjects??'','type="number" min="1" max="50"')+
            '</div><p>'+poolHelp+' Set the same budget on every paper for each candidate.</p></section>'+
            '<section class="ap-card" data-draft-page="1"><div class="ap-line"><h3>Assessment components</h3><strong id="ap-weight"></strong></div>'+
            '<p>Use unique lowercase keys with underscores. Each minimum applies to that component’s own score.</p><div id="ap-chart"></div>'+
            (categories.length?'<p>Link each category once. Review source scores when freezing the roster. Exam weights replace category weights. Examples use sample scores.</p>':'')+
            '<div id="ap-components">'+base.components.map(component).join('')+'</div>'+btn('component','+ Add component')+'</section>'+
            '<section class="ap-card" data-draft-page="2"><h3>Grade bands</h3><p>Start F at zero. The next band must begin at the pass mark. Enter bands in ascending order.</p>'+
            '<label><input type="checkbox" id="ap-gpa" '+(base.progression?.gpa?'checked':'')+'> Calculate credit-weighted GPA</label>'+
            '<div class="ap-gpa-fields"><p>Choose required subjects below. Each official result counts once. F counts as zero with full credits. Missing, absent or held results pause the calculation.</p>'+
            input('minimum_gpa','Minimum GPA for promotion (optional)',base.progression?.gpa?.minimum??'')+'</div>'+
            '<div id="ap-grades">'+base.grades.map(grade).join('')+'</div>'+btn('grade','+ Add grade')+'</section>'+
            '<section class="ap-card" data-draft-page="2"><h3>Final and resit results</h3><div class="ap-grid">'+
            '<label>Official result<select class="form-select" name="selection_method"><option value="">Report separately</option>'+
            '<option value="best" '+(base.attempts?.method==='best'?'selected':'')+'>Best outcome</option>'+
            '<option value="latest" '+(base.attempts?.method==='latest'?'selected':'')+'>Latest attempt</option></select></label>'+
            input('attempt_cycles','Cycle codes, separated by commas',base.attempts?.cycles.join(', ')||'','placeholder="FINAL, RESIT_1" maxlength="420"')+
            '</div><p id="ap-attempt-help" aria-live="polite">'+attemptHelp(base.attempts?.method)+'</p></section>'+
            (curriculum.length || base.progression?'<section class="ap-card" data-draft-page="2"><h3>Promotion recommendation</h3>'+
            '<p>Optional. Choose the official result rule above and every required subject for one program, class and section. Apply this policy to all of them. Absences, holds and missing results require review.</p>'+
            input('allowed_failures','Maximum failed subjects',base.progression?.max_failures??0,'type="number" min="0" max="49"')+
            '<div id="ap-curriculum">'+(base.progression?.subjects||[]).map(promotionField).join('')+'</div>'+
            (curriculum.length?btn('addSubject','Add required subject'):'')+'</section>':'')+
            '<section class="ap-card ap-entry-rules" data-draft-page="3"><h3>Exam entry requirements</h3>'+
            '<p>These rules apply when managed permit issuance is active. Missing evidence requires review.</p>'+
            '<section><h4><i class="fas fa-calendar-check" aria-hidden="true"></i> Attendance</h4>'+
            '<div class="ap-attendance-fields"><div>'+
            input('attendance','Minimum subject attendance (%)',base.eligibility?.attendance_bps?base.eligibility.attendance_bps/100:'','inputmode="decimal" placeholder="Leave blank to disable" aria-describedby="ap-attendance-help"')+
            '<p id="ap-attendance-help">Present and late lectures count toward attendance. Approved leave and excused lectures are excluded.</p></div>'+
            '<div><label><input type="checkbox" id="ap-waive-attendance" aria-describedby="ap-exception-help" '+(base.eligibility?.waivable?.includes('attendance')?'checked':'')+'> Allow reviewed attendance exceptions</label>'+
            '<p id="ap-exception-help">Set a minimum first. Allow exceptions only for internal rules. Mandatory board requirements cannot be waived.</p></div></div></section>'+
            '<section><div class="ap-rule-head"><div><h4><i class="fas fa-receipt" aria-hidden="true"></i> Required fees</h4>'+
            '<p>'+(entryItems.length?'Choose a fee plan item and the clearance it requires for exam entry.':'No active fee plan items available.')+'</p></div>'+
            (entryItems.length?btn('addfee','<i class="fas fa-plus" aria-hidden="true"></i> Add fee requirement'):'')+'</div>'+
            '<div id="ap-fees">'+(base.eligibility?.fees || []).map(feeField).join('')+'</div></section>'+
            '<section><div class="ap-rule-head"><div><h4><i class="fas fa-ban" aria-hidden="true"></i> Additional entry blocks</h4>'+
            '<p>Combine attendance or fee checks to block entry when conditions match. These blocks cannot be waived.</p></div>'+
            btn('addblock','<i class="fas fa-plus" aria-hidden="true"></i> Add entry block')+'</div><div id="ap-blocks">'+
            (base.eligibility?.conditions||[]).map(conditionBlock).join('')+'</div></section></section>'+
            '<section class="ap-card" data-draft-page="4"><h3>Try your scoring rules</h3><strong id="ap-draft-summary"></strong><p>Use sample marks to check the outcome before saving. This example stays separate from the review submission.</p>'+
            '<div id="ap-trial"></div>'+btn('trial','Test scoring rules')+'<div id="ap-trial-result" aria-live="polite"></div></section>'+
            '<footer class="ap-draft-footer"><small id="ap-recovery"></small>'+
            '<div class="ap-actions" id="ap-draft-actions"></div></footer></section>');
        if (recovery) restoreFields(recovery);
        const firstPass=all('.ap-grade [name=from]')[1];
        const pass=q('[name=pass]');
        const help=q('#ap-pass-help');
        const guide=q('#ap-draft-guide');
        guide.dataset.linked=recovery?.linked??(firstPass && Number(firstPass.value)===Number(pass.value)?'1':'0');
        firstPass?.addEventListener('input',()=>{ guide.dataset.linked='0'; help.textContent='Match the first passing grade to the pass mark in Grades.'; });
        pass.addEventListener('change',()=>{
            const floors=all('.ap-grade [name=from]');
            const value=pass.value.trim();
            if (guide.dataset.linked!=='1' || floors[1]!==firstPass) return;
            if (!validScore(value,{max:100}) || Number(value)<=0) {
                help.textContent='Enter a pass mark above 0 and up to 100%.';
            } else if (floors[2] && Number(value)>=Number(floors[2].value)) {
                help.textContent='This pass mark reaches another grade. Adjust the thresholds in Grades before testing.';
            } else {
                firstPass.value=value;
                help.textContent='The first passing grade now starts at '+value+'%.';
            }
        });
        weight();
        trialFields();
        showDraftStep(recovery?.step??(expanded?-1:0));
    }
    function trialFields() {
        const keys=all('[name=key]');
        const previous=all('#ap-trial input').map(i=>i.value);
        q('#ap-trial').innerHTML=keys.map((key,i)=>input('sample',esc(key.value || 'Component '+(i+1)),previous[i] ?? '')).join('');
    }
    function weight() {
        const fields=all('[name=weight]');
        const total=fields.reduce((t,e)=>t+Math.round(Number(e.value)*100),0);
        const ok=fields.every(e=>/^\d{1,3}(\.\d{1,2})?$/.test(e.value) && Number(e.value)>0) && total===10000;
        q('#ap-weight').textContent=Number.isFinite(total)?(total/100)+'% of 100%':'Invalid weight';
        q('#ap-weight').className=ok?'text-success':'text-danger';
        const chart=q('#ap-chart');
        chart.replaceChildren();
        const keys=all('[name=key]');
        fields.forEach((el,i)=>{
            const bar=document.createElement('progress');
            bar.max=100;
            bar.value=Math.max(0,Math.min(100,Number(el.value)||0));
            bar.title=(keys[i].value || 'Component '+(i+1))+' · '+bar.value+'%';
            bar.setAttribute('aria-label',bar.title);
            const legend=document.createElement('small');
            legend.textContent=bar.title;
            chart.append(legend,bar);
        });
        return ok;
    }
    function notifyError(message) {
        if (typeof window.showToast==='function') {
            window.showToast(message,'danger');
        } else {
            error.hidden=false;
            error.textContent=message;
        }
    }
    function invalidField(field,message) {
        throw Object.assign(new Error(message),{field});
    }
    function checkGradeBands() {
        const pass=q('[name=pass]');
        const value=pass.value.trim();
        if (!validScore(value,{max:100}) || Number(value)<=0)
            invalidField(pass,'Enter a pass mark above 0 and up to 100%, with at most four decimal places.');
        const rows=all('.ap-grade'), labels=new Set();
        let previous=-1;
        rows.forEach((row,i)=>{
            const name=row.querySelector('[name=label]'), floor=row.querySelector('[name=from]');
            const label=name.value.trim(), start=floor.value.trim();
            if (!/^[A-Z0-9][A-Z0-9+-]{0,9}$/.test(label) || labels.has(label))
                invalidField(name,'Grade '+(i+1)+' needs a unique uppercase label such as F, D or A+.');
            if ((i===0)!==(label==='F')) invalidField(name,'Use F only for the first grade.');
            if (start==='' || !validScore(start,{max:100})) invalidField(floor,'Enter a threshold from 0 to 100% for '+label+'.');
            if (i===0 && Number(start)!==0) invalidField(floor,'Grade F must start at 0%.');
            if (i===1 && Number(start)!==Number(value))
                invalidField(floor,'Grade '+label+' starts at '+start+'%. Set it to the pass mark of '+value+'% and keep higher grades above it.');
            if (Number(start)<=previous) invalidField(floor,'Grade '+label+' must start above '+previous+'%.');
            labels.add(label);
            previous=Number(start);
        });
        if (rows.length<2) invalidField(q('[data-do=grade]'),'Add a passing grade starting at '+value+'%.');
    }
    function definition() {
        checkGradeBands();
        if (!weight()) invalidField(all('[name=weight]').find(el=>!(Number(el.value)>0))||q('[name=weight]'),'Enter positive weights totaling 100%, with up to two decimal places.');
        const val=(row,key)=>row.querySelector('[name='+key+']').value.trim();
        const components=all('.ap-component').map(el=>{
            const c={key:val(el,'key'),max:val(el,'max'),weight_bps:Math.round(Number(val(el,'weight'))*100)};
            if (val(el,'minimum')) c.minimum_pct=val(el,'minimum');
            return c;
        });
        const grades=all('.ap-grade').map(el=>({label:val(el,'label'),from:val(el,'from')}));
        const policy={...base,components,grades,pass_pct:val(root,'pass'),grace:{...base.grace,limit:val(root,'grace')}};
        delete policy.learning;
        const used=new Set();
        all('.ap-component').forEach((el,i)=>{
            const id=Number(el.querySelector('[name=learning]')?.value);
            if (!id) return;
            const category=categories.find(c=>c.id===id);
            if (!category) invalidField(el.querySelector('[name=learning]'),'Replace the unavailable learning category.');
            if (used.has(id)) invalidField(el.querySelector('[name=learning]'),'A learning category cannot count twice.');
            used.add(id);
            const {scheme_id,name,aggregation_method}=category;
            policy.learning??={};
            policy.learning[components[i].key]={id,scheme_id,name,aggregation_method};
        });
        delete policy.attempts;
        delete policy.grace_pool;
        const budget=val(root,'pool_points'), cap=val(root,'pool_subjects');
        if (budget || cap) {
            if (!/^(0|[1-9]\d{0,2})(\.\d{1,4})?$/.test(budget) || Number(budget)<=0 || Number(budget)>100 ||
                !/^[1-9]\d?$/.test(cap) || Number(cap)>50 || !(Number(policy.grace.limit)>0)) {
                throw Error('Set positive grace per paper, a cycle budget up to 100 points and a limit of 1–50 subjects.');
            }
            policy.grace_pool={version:'pool-v1',points:budget,max_subjects:Number(cap)};
        }
        delete policy.progression;
        const subjects=all('.ap-required select').map(s=>Number(s.value));
        if (subjects.length) {
            const limit=val(root,'allowed_failures');
            if (!val(root,'selection_method')) invalidField(q('[name=selection_method]'),'Choose an official result rule for promotion.');
            if (subjects.includes(0) || new Set(subjects).size!==subjects.length) invalidField(all('.ap-required select').find((el,i)=>!subjects[i]||subjects.indexOf(subjects[i])!==i),'Choose distinct required subjects.');
            if (!/^\d+$/.test(limit) || Number(limit)>=subjects.length) invalidField(q('[name=allowed_failures]'),'Allow fewer failures than required subjects.');
            policy.progression={version:'progression-v1',subjects,max_failures:Number(limit)};
        }
        if (q('#ap-gpa').checked) {
            if (!subjects.length) throw Error('Add required subjects to calculate GPA.');
            const credits=subjects.map(id=>curriculum.find(c=>c.id===id)?.credits);
            if (credits.some(n=>!n)) throw Error('Every GPA subject needs positive credit hours. Review the subject mappings.');
            const bands=all('.ap-grade').map(el=>({label:val(el,'label'),points:val(el,'grade_points')}));
            if (bands.some(b=>!b.points)) throw Error('Enter points for every grade, starting at zero for F.');
            policy.progression.gpa={version:'gpa-v1',credits,bands,minimum:val(root,'minimum_gpa')||null};
        }
        const method=val(root,'selection_method'), codes=val(root,'attempt_cycles');
        if (!method && codes) invalidField(q('[name=selection_method]'),'Select a result rule or clear the cycle codes.');
        if (method) {
            const cycles=codes.split(',').map(c=>c.trim().toUpperCase());
            if (cycles.length<2 || cycles.length>10 || cycles.some(c=>!/^[A-Z0-9][A-Z0-9_-]{0,39}$/.test(c)) || new Set(cycles).size!==cycles.length) {
                invalidField(q('[name=attempt_cycles]'),'Enter two to ten distinct cycle codes, starting with the final.');
            }
            policy.attempts={version:'attempt-v1',method,cycles};
        }
        const min=val(root,'attendance');
        if (min && (!/^\d{1,3}(\.\d{1,2})?$/.test(min) || Number(min)<=0 || Number(min)>100)) invalidField(q('[name=attendance]'),'Use an attendance minimum above 0 and up to 100%, with at most two decimal places.');
        const fees=all('.ap-fee').map(el=>({item:Number(val(el,'item')),mode:val(el,'mode')}));
        if (fees.some(f=>!f.item) || new Set(fees.map(f=>f.item)).size!==fees.length) invalidField(all('.ap-fee [name=item]').find((el,i)=>!fees[i].item||fees.findIndex(f=>f.item===fees[i].item)!==i),'Select a different active item for each fee requirement.');
        delete policy.eligibility;
        if (min || fees.length) policy.eligibility={version:'entry-v1',attendance_bps:min?Math.round(Number(min)*100):null,fees};
        const waivable=[];
        if (q('#ap-waive-attendance').checked) {
            if (!min) invalidField(q('[name=attendance]'),'Set an attendance minimum before allowing attendance exceptions.');
            waivable.push('attendance');
        }
        all('.ap-fee').forEach((row,i)=>{ if (row.querySelector('[name=optional_fee]').checked) waivable.push('fee-'+fees[i].item); });
        if (waivable.length) policy.eligibility.waivable=waivable;
        const blocks=all('.ap-block');
        if (blocks.length) {
            if (!policy.eligibility) throw Error('Choose an attendance or fee requirement before adding blocks.');
            if (all('.ap-condition,.ap-predicate').length>100) throw Error('Use at most 100 groups and checks.');
            policy.eligibility.version='entry-v2';
            policy.eligibility.conditions=blocks.map(block=>{
                const label=val(block,'reasonLabel');
                if (!/^[\p{L}\p{N}][\p{L}\p{N} .(),%+&\/-]{0,79}$/u.test(label)) {
                    invalidField(block.querySelector('[name=reasonLabel]'),'Start each reason with a letter or number and use up to 80 characters without special symbols.');
                }
                return {label,when:readCondition(block.querySelector('fieldset'),fees,min)};
            });
        }
        return policy;
    }
    function example() {
        return '<div class="ap-example">'+base.components.map(c=>input(c.key,esc(c.key)+' / '+esc(c.max),'')).join('')+
            btn('remove','Remove','','outline-danger')+'</div>';
    }
    function examples() {
        return all('.ap-example').map(el=>Object.fromEntries([...el.querySelectorAll('input')].map(i=>[i.name,i.value.trim()])));
    }
    function graceLabel(score) {
        if (Number(score.grace_awarded)>0) return 'Grace +'+score.grace_awarded;
        return score.status==='grace'?'Grace under 0.005 percentage points':'';
    }
    function scores(cases,policy) {
        const checks=cases[0]?.entry_checks;
        const attempt=cases[0]?.attempt_preview;
        const subjects=cases[0]?.curriculum;
        const mapping=subjects?'<h4>Subject mappings at submission</h4><ul>'+Object.values(subjects).map(name=>'<li>'+esc(name)+'</li>').join('')+'</ul>':'';
        const decision=attempt?'<h4>Sample official result · '+esc(attempt.official)+'</h4><p>'+
            esc(attempt.cycles.map((c,i)=>'Example '+(i+1)+' = '+c).join(' · '))+' · '+esc(attempt.method)+
            (attempt.cycles.length===1?' · Add a second example after saving to compare a resit.':'')+'</p>':'';
        const entry=checks?'<h4>Sample entry decisions</h4>'+Object.entries(checks).map(([label,d])=>
            '<div class="ap-row"><div>'+esc(label)+'<small>'+d.checks.map(c=>esc(entryReason(c))).join(' · ')+'</small></div>'+
            '<span class="ap-chip ap-'+({eligible:'approved',blocked:'rejected',review:'submitted'})[d.status]+'">'+esc(d.status==='review'?'Review required':d.status)+'</span></div>').join(''):'';
        const pool=cases[0]?.pool?'<h4>Shared grace simulation</h4><p>Each example below is one paper for the same candidate in one cycle. '+
            'Add examples to test competing claims.'+(attempt?' The separate attempt preview treats each example as the only paper in its cycle.':'')+'</p>':'';
        return mapping+decision+entry+pool+cases.map(({marks,score,pool:allocation},i)=>'<div class="ap-result"><strong>Example '+(i+1)+' · '+esc(score.status.replaceAll('_',' '))+
            ' · '+esc(score.grade)+'</strong><small>'+Object.entries(marks).map(([k,v])=>esc(k)+' '+esc(v)).join(' · ')+
            '</small>Weighted '+score.weighted_percentage+'% · '+esc(graceLabel(score)||'No grace awarded')+' · Final '+score.final_percentage+'%'+
            (score.status==='fail' && Number(score.final_percentage)>=Number(policy.pass_pct)?
                '<small>The exact score is below the '+esc(policy.pass_pct)+'% pass mark. The displayed percentage is rounded.</small>':'')+
            (allocation?'<small>'+esc(allocation.code)+' · '+esc(allocation.reason)+(allocation.rank?' · Priority '+allocation.rank:'')+'</small>':'')+
            (score.failed_minima.length?'<small>Below minimum on '+score.failed_minima.map(esc).join(', ')+'</small>':'')+'</div>').join('');
    }
    function definitionChanges(previous, next) {
        const rows=[];
        const labels={pass_pct:'Pass threshold',weight_bps:'Weight',minimum_pct:'Minimum',max:'Maximum marks',
            from:'Grade threshold',grace_pool:'Shared grace',eligibility:'Eligibility'};
        const display=(key,v)=>{
            if (v===undefined) return 'Not configured';
            if (v===null) return 'None';
            if (typeof v==='boolean') return v?'Yes':'No';
            if (typeof v==='object') return Array.isArray(v)?'Empty list':'Empty group';
            if (key==='weight_bps') return v/100+'%';
            return String(v)+(key.endsWith('_pct') || key==='from' && !isNaN(v)?'%':'');
        };
        function walk(a,b,path,key) {
            if (a===b) return;
            if ([a,b].some(v=>v && typeof v==='object') && [a,b].every(v=>v===undefined || v && typeof v==='object')) {
                const keys=new Set([...Object.keys(a||{}),...Object.keys(b||{})]);
                if (keys.size) {
                    for (const k of keys) {
                        const title=Array.isArray(a||b)?'#'+(Number(k)+1):labels[k]||k.replaceAll('_',' ');
                        walk(a?.[k],b?.[k],[...path,title],k);
                    }
                    return;
                }
                if (a && b && Array.isArray(a)===Array.isArray(b)) return;
            }
            const before=display(key,a), after=display(key,b);
            if (before===after && typeof a!==typeof b && String(a)===String(b)) return;
            rows.push('<div class="ap-diff"><strong>'+esc(path.join(' / '))+'</strong><span><small>Before</small>'+
                esc(before)+'</span><span><small>After</small>'+esc(after)+'</span></div>');
        }
        walk(previous,next,[],'');
        return rows.length?rows.join(''):'<p>No definition changes.</p>';
    }
    async function compareRevision(id) {
        const target=q('#ap-diff-result');
        target.textContent='Loading comparison…';
        try {
            const {version}=await api('version',{id:Number(id)});
            if (!target.isConnected || Number(q('#ap-reference').value)!==Number(id)) return;
            if (version.code!==current.code || Number(version.id)!==Number(id)) throw new Error('Revision mismatch.');
            target.innerHTML='<h4>Version '+Number(version.version_no)+' ('+esc(states[version.state])+') → version '+
                Number(current.version_no)+'</h4>'+definitionChanges(JSON.parse(version.definition_json),base);
        } catch (e) {
            target.textContent='Comparison unavailable. Retry before reviewing this version.';
            throw e;
        }
    }
    async function open(id) {
        const data=await api('version',{id:Number(id)});
        current=data.version;
        history=data.history;
        base=JSON.parse(current.definition_json);
        const latest=Number(history[0].id)===Number(current.id);
        const own=Number(current.author_id)===Number(root.dataset.actor);
        const draft=latest && current.state==='draft' && edit && own;
        const pending=latest && current.state==='submitted' && review && !own;
        const earlier=history.filter(r=>Number(r.version_no)<Number(current.version_no));
        const reference=earlier.find(r=>r.state==='approved')||earlier[0];
        policyPage(pending?'Policy approval':'Policy details',
            '<div class="ap-detail"><div id="ap-version-guide" class="ap-card">'+
            (pending?'<p class="ap-review-note">Check the rules and submitted examples before recording your decision.</p>':
                current.state==='submitted' && !own?'<p class="ap-notice">Waiting for an independent reviewer to approve or reject this version.</p>':
                latest && current.state==='approved' && root.dataset.assign==='1'?'<div class="ap-line"><strong>Approved · Choose where this version applies</strong>'+btn('assignments','Plan assignments')+'</div>':'')+
            (current.origin?'<section class="ap-card"><h4>Original conversion</h4>'+sourceSummary(current.origin)+'</section>':'')+
            '<section class="ap-card ap-version-rules"><div class="ap-line"><div class="ap-version-name"><h3>'+esc(current.code)+' · v'+current.version_no+'</h3>'+
            chip(current.state)+'</div>'+(latest && edit && current.state!=='submitted'?btn('revise','Create new revision'):'')+
            '</div><div class="ap-policy-facts"><span>Pass mark <strong>'+base.pass_pct+'%</strong></span>'+
            '<span>Grace limit <strong>'+base.grace.limit+' points</strong></span><small>Component minimums take priority.</small></div>'+
            '<table class="ap-score-table"><thead><tr><th>Component</th><th>Max marks</th><th>Weight</th><th>Minimum</th></tr></thead><tbody>'+
            base.components.map(c=>'<tr><th scope="row">'+esc(c.key)+'</th><td>'+esc(c.max)+'</td><td>'+c.weight_bps/100+
                '%</td><td>'+(c.minimum_pct!=null?esc(c.minimum_pct)+'%':'None')+'</td></tr>').join('')+'</tbody></table>'+
            '<h4>Grade thresholds</h4><div class="ap-bands">'+base.grades.map(g=>'<span>'+esc(g.label)+' ≥ '+g.from+'%</span>').join('')+
            '</div>'+entrySummary(base)+'</section>'+
            (reference?'<section class="ap-card"><h3>Definition changes</h3><div class="ap-line"><label>Compare with'+
                '<select id="ap-reference" class="form-select">'+earlier.map(r=>'<option value="'+Number(r.id)+'"'+
                (reference===r?' selected':'')+'>Version '+Number(r.version_no)+' · '+esc(states[r.state])+'</option>').join('')+
                '</select></label>'+btn('revision-diff','Compare versions')+'</div><div id="ap-diff-result" aria-live="polite"></div></section>':'')+
            (draft?'<section class="ap-card"><h3>Test your policy</h3><p>Enter sample marks and calculate a preview to enable submission. Reviewers will see these examples.</p>'+
                '<div id="ap-examples">'+example()+'</div><div class="ap-line">'+btn('example','+ Add example')+btn('preview','Calculate preview','','primary')+
                '</div><div id="ap-results" aria-live="polite"></div><div id="ap-submit" class="ap-actions" hidden>'+btn('submit','Submit for review','','primary')+'</div></section>':'')+
            (current.simulation_json?'<section class="ap-card ap-submitted-examples"><h3>Submitted examples</h3>'+scores(JSON.parse(current.simulation_json),base)+'</section>':'')+
            (pending?'<section class="ap-card ap-decision"><h3>Independent review</h3>'+
                '<p>Your decision applies to '+esc(current.code)+' · v'+current.version_no+'. Existing results stay unchanged.</p>'+
                '<label>Decision reason<textarea class="form-control" required maxlength="500" rows="3" placeholder="Explain why you approve or reject this version."></textarea></label>'+
                '<footer class="ap-actions">'+btn('rejected','Reject','','outline-danger')+btn('approved','Approve template','','primary')+'</footer></section>':'')+
            (current.state==='submitted' && own?'<p class="ap-notice">A different authorized reviewer must decide this submission.</p>':'')+
            '</div><aside class="ap-card ap-version-log"><h3>Version history</h3>'+history.map(r=>'<div class="ap-history"><div class="ap-line">'+
                (Number(r.id)===Number(current.id)?'<strong aria-current="true">Version '+r.version_no+' · Current view</strong>':btn('open','Version '+r.version_no,r.id,'outline-primary'))+chip(r.state)+
                '</div><small>'+esc(r.created_at)+'</small>'+(r.reason?'<p>'+esc(r.reason)+'</p>':'')+'</div>').join('')+'</aside></div>');
        if (reference) await compareRevision(reference.id);
        locationState={action:'version',id:Number(id)};
    }
    function invalidate(keepPreset=false) {
        dirty=true;
        root.dataset.unsaved='1';
        q('#ap-trial-result')?.replaceChildren();
        if (!keepPreset && q('#ap-preset')) q('#ap-preset').disabled=true;
        previewed=false;
        if (q('#ap-submit')) {
            q('#ap-submit').hidden=true;
            q('#ap-results').replaceChildren();
        }
    }
    root.addEventListener('input',event=>{
        if (event.target.id==='ap-seat-search') { filterSeats(); return; }
        if (event.target.closest('#ap-schedule')) {
            if (event.target.name==='capacity') seatSummary();
            if (event.target.name==='room') updateSeatRooms();
            invalidate(); return;
        }
        if (event.target.closest('#ap-convert')) {
            dirty=true; root.dataset.unsaved='1';
            conversion=null;
            q('#ap-conversion-review').replaceChildren();
            return;
        }
        if (event.target.id==='ap-find-advice') {
            const term=event.target.value.trim().toLowerCase();
            all('[data-advice]').forEach(d=>{ d.hidden=!d.textContent.toLowerCase().includes(term); });
            q('#ap-advice-count').textContent=all('[data-advice]:not([hidden])').length+' candidates shown';
            return;
        }
        if (event.target.matches('#ap-release-search,#ap-release-filter')) return releaseRows();
        if (event.target.closest('#ap-permits')) {
            if (event.target.id==='ap-permit-reason') invalidate();
            else filterPermits();
            return;
        }
        if (event.target.id==='ap-extra') return;
        if (event.target.closest('#ap-sheet')) return updateSheet(event.target);
        if (event.target.matches('#ap-entry-search,#ap-entry-status')) return entryRows();
        if (event.target.id==='ap-person') return rosterRows();
        if (event.target.closest('#ap-people')) return;
        if (event.target.closest('#ap-cycle')) { invalidate(); rememberPaper(); q('#ap-preview').replaceChildren(); paperData=null; return; }
        if (event.target.closest('#ap-impact')) { report=null; q('#ap-report').replaceChildren(); return; }
        if (event.target.matches('#ap-find,#ap-kind')) {
            if (report?.paging) {
                q('#ap-rows').textContent='Apply filters to search all results.';
                return;
            }
            return impactRows();
        }
        if (event.target.closest('#ap-planner')) { invalidate(); resetCheck(); return; }
        if (event.target.matches('#ap-search,#ap-state')) return filter();
        if (event.target.matches('#ap-preset')) return;
        invalidate(event.target.name==='code');
        if (event.target.name==='weight' || event.target.name==='key') weight();
        if (event.target.name==='key') trialFields();
    });
    root.addEventListener('change',e=>{
        if (e.target.id==='ap-seat-search') return;
        if (e.target.closest('#ap-schedule')) { filterSeats(); invalidate(); return; }
        if (e.target.id==='ap-reference') {
            q('#ap-diff-result').textContent='Select Compare versions to see this comparison.';
            return;
        }
        if (e.target.id==='ap-extra') {
            const select=e.target, previous=select.dataset.current||'', next=select.value;
            const apply=()=>{
                if (!select.isConnected) return;
                select.value=select.dataset.current=next;
                dirty=false;
                root.dataset.unsaved='0';
                additionForm();
            };
            if (q('#ap-extra-note')?.value.trim()) {
                select.value=previous;
                window.smartConfirm('Change admission?', 'The reason entered for the previous admission will be cleared.',apply);
            } else apply();
            return;
        }
        if (e.target.name==='fact' && e.target.closest('.ap-predicate')) {
            e.target.closest('.ap-predicate').querySelector('.ap-value').innerHTML=conditionValue({fact:e.target.value});
            invalidate(); return;
        }
        if (e.target.name==='selection_method') q('#ap-attempt-help').textContent=attemptHelp(e.target.value);
        if (e.target.matches('#ap-revision,#ap-paper-scope')) {
            if (e.target.id==='ap-revision') q('#ap-paper-scope').value='0';
            q('#ap-published').hidden=true;
            return;
        }
        if (e.target.name==='item' && e.target.closest('.ap-fee')) e.target.closest('.ap-fee').querySelector('[name=optional_fee]').checked=false;
        if (e.target.closest('#ap-cycle')) { invalidate(); changeCycle(e.target); rememberPaper(); if (e.target.id==='ap-existing') checkPaperPolicy(); return; }
        if (e.target.closest('#ap-people') && selection) {
            selection[e.target.checked?'add':'delete'](Number(e.target.value));
            rosterCount(q('#ap-people').childElementCount);
            invalidate(); return;
        }
        if (e.target.closest('#ap-impact')) {
            report=null;
            q('#ap-report').replaceChildren();
            if (e.target.id==='ap-program') changeProgram();
            if (e.target.id==='ap-session') {
                const session=plan.sessions.find(s=>Number(s.id)===Number(e.target.value));
                setImpactDate(session);
            }
            return;
        }
        if (e.target.closest('#ap-planner')) { invalidate(); planChange(e.target); return; }
        if (e.target.id==='ap-preset') {
            const code=q('[name=code]').value;
            builder(null,Number(e.target.value),!q('#ap-draft-guide [aria-current]'));
            q('[name=code]').value=code;
            if (code) invalidate(true);
        }
    });
    // Incomplete policy fields stay in this tab. Never persist rendered HTML, credentials or exam records.
    const recoveryScope=(workspace==='policies' || workspace==='overview' || optionalTool) && Number(root.dataset.institution)>0 && Number(root.dataset.actor)>0
        ? ['sa.policy.v1',root.dataset.institution,root.dataset.actor,root.dataset.session].join(':')+(optionalTool?':'+workspace:'') : '';
    let locationState=null, restoring=false;
    function stored(key,value) {
        const registration=key==='registration' && Number(root.dataset.institution)>0 && Number(root.dataset.actor)>0;
        const scope=registration?['sa.paper.v1',root.dataset.institution,root.dataset.actor,root.dataset.session].join(':'):recoveryScope;
        if (!scope) return null;
        const name=scope+':'+key;
        try {
            if (value===undefined) return JSON.parse(sessionStorage.getItem(name));
            if (value===null) sessionStorage.removeItem(name);
            else sessionStorage.setItem(name,JSON.stringify(value));
            return true;
        } catch {
            return null;
        }
    }
    function unfinishedIds() {
        const ids=stored('resume');
        return Array.isArray(ids)?ids.filter(id=>Number.isSafeInteger(id) && stored('draft-'+id)):[];
    }
    function forgetDraft(id) {
        stored('draft-'+id,null);
        stored('resume',unfinishedIds());
    }
    const fieldKey=el=>el.id || el.name || el.getAttribute('aria-label');
    function draftValues() {
        const values=Object.create(null);
        for (const el of all('[data-draft-page] :is(input,select)')) {
            if (el.readOnly || el.type==='hidden') continue;
            (values[fieldKey(el)]??=[]).push(el.type==='checkbox'?el.checked:el.value);
        }
        return values;
    }
    function conditionShape(group) {
        return {group:'all',children:[...group.querySelector(':scope > .ap-children').children].map(child=>
            child.matches('.ap-condition')?conditionShape(child):{fact:child.querySelector('[name=fact]').value})};
    }
    function keepProgress() {
        if (!root.isConnected || restoring || !recoveryScope || workspace==='overview') return;
        // Once the user moves on, refresh should resume their current work instead of reopening the card.
        if (fromCard && (!q('#ap-list') || registerStatus!==(requestedStatus==='all'?'':requestedStatus) || q('#ap-search')?.value)) {
            const url=new URL(window.location.href);
            if (url.searchParams.has('policy_status')) {
                url.searchParams.delete('policy_status');
                const state=window.history.state;
                window.history.replaceState(state?.module ? {...state,module:'academic_policies.php'} : state,'',url);
            }
        }
        if (q('#ap-draft-guide')) {
            const id=Number(current?.id || 0);
            const draft={id,expected,preset:q('#ap-preset')?.value,locked:q('#ap-preset')?.disabled,
                linked:q('#ap-draft-guide').dataset.linked,step:Number(q('#ap-draft-guide [aria-current]')?.dataset.id??-1),
                fields:draftValues(),blocks:all('.ap-block>.ap-condition').map(conditionShape)};
            const ok=stored('draft-'+id,draft) && (unfinishedIds().includes(id) || stored('resume',[...unfinishedIds(),id])) && stored('page',{action:'builder',id});
            root.dataset.unsaved=ok?'0':'1';
            q('#ap-recovery').textContent=ok?'Progress saved in this tab. Use Save draft to store it on the server.':
                'Progress could not be saved in this tab. Save your draft before leaving.';
            return;
        }
        if (locationState?.action==='conversion') {
            const fields=Object.fromEntries(all('#ap-convert select,#ap-legacy-grades').map(el=>[el.id,el.value]));
            const ok=stored('mapping-'+locationState.id,{fields,step:locationState.step,manifest:conversion?.manifest});
            root.dataset.unsaved=ok?'0':'1';
        }
        if (locationState?.action==='pilots') {
            let ok=true;
            for (const card of all('.ap-pilot')) {
                const r=pilots.find(row=>Number(row.id)===Number(card.dataset.pilot));
                const reason=card.querySelector('textarea')?.value;
                const step=Number(card.dataset.step);
                if ((step || reason || stored('pilot-'+r.id)) && !stored('pilot-'+r.id,{step,reason,digest:r.digest,phase:r.phase})) ok=false;
            }
            root.dataset.unsaved=ok?'0':'1';
        }
        if (locationState) {
            const filters={};
            for (const el of all('#ap-planner :is(input,select),#ap-impact :is(input,select),#ap-search,#ap-state')) {
                if (el.id) filters[el.id]=el.type==='checkbox'?el.checked:el.value;
            }
            const ok=stored('page',{...locationState,filters});
            if (ok && q('#ap-planner')) root.dataset.unsaved='0';
        }
    }
    async function resumeBuilder(id) {
        const draft=stored('draft-'+id);
        if (!edit || !draft || draft.id!==id) return;
        let row=null;
        if (id) {
            const data=await api('version',{id});
            row=data.version;
            if (Number(data.history[0]?.id)!==id || Number(row.version_no)!==draft.expected || row.state==='submitted')
                throw Error('This policy has changed. Review the latest version before revising it.');
        }
        if (!row && !presets[draft.preset]) throw Error('This template is no longer available.');
        builder(row,Number(draft.preset||0),false,draft);
        status.textContent='Restored your unfinished policy. Review your settings before saving.';
    }
    function restoreFields(draft) {
        const f=draft.fields;
        // Rebuild dynamic rows with the normal renderers and the latest permitted options.
        q('#ap-components').innerHTML=f.key.map(key=>component({key,max:100,weight_bps:0})).join('');
        q('#ap-grades').innerHTML=f.label.map((label,i)=>grade({label,from:0},i)).join('');
        if (q('#ap-curriculum')) q('#ap-curriculum').innerHTML=(f['Required subject mapping']||[]).map(()=>promotionField()).join('');
        q('#ap-fees').innerHTML=(f.item||[]).map(()=>feeField()).join('');
        q('#ap-blocks').innerHTML=draft.blocks.map(when=>conditionBlock({when})).join('');
        trialFields();
        const indexes=Object.create(null);
        for (const el of all('[data-draft-page] :is(input,select)')) {
            if (el.readOnly || el.type==='hidden') continue;
            const key=fieldKey(el), i=indexes[key]??0;
            indexes[key]=i+1;
            const value=f[key]?.[i];
            if (value===undefined) continue;
            if (el.type==='checkbox') el.checked=value===true;
            else {
                if (el.tagName==='SELECT' && ![...el.options].some(o=>o.value===value))
                    el.add(new Option('Unavailable — choose another option',value));
                el.value=value;
            }
        }
        if (q('#ap-preset')) q('#ap-preset').disabled=!!draft.locked;
        q('#ap-attempt-help').textContent=attemptHelp(q('[name=selection_method]').value);
        dirty=true;
    }
    async function resumePage() {
        const page=stored('page');
        if (!page || !recoveryScope || root.dataset.teacherOnly==='1') return;
        if (optionalTool && page.action!==workspace && !(workspace==='legacy' && ['conversion','version','builder'].includes(page.action))) return;
        if (!optionalTool && ['impact','pilots','legacy','conversion'].includes(page.action)) return;
        restoring=true;
        try {
            if (page.action==='builder' && edit) await resumeBuilder(Number(page.id));
            else if (page.action==='version') await open(Number(page.id));
            else if (page.action==='setup' && root.dataset.activate==='1') await setupStep(Number(page.id));
            else if (page.action==='assignments' && root.dataset.assign==='1') await assignments();
            else if (page.action==='impact' && root.dataset.impact==='1') await impactPage();
            else if (page.action==='pilots' && root.dataset.impact==='1') await pilotPage();
            else if (page.action==='conversion' && root.dataset.convert==='1' && Number.isSafeInteger(page.id)) await inspectLegacy(page.id);
            else if (page.action==='legacy' && root.dataset.convert==='1') await legacyInventory();
            else if (page.action==='teaching' && root.dataset.teaching==='1') await teachingList();
            else if (page.action==='papers' && (register||freeze)) await paperList();
            if (page.action!==locationState?.action) return;
            let unavailable=false;
            for (const el of all('#ap-planner :is(input,select),#ap-impact :is(input,select),#ap-search,#ap-state')) {
                const value=page.filters?.[el.id];
                if (value===undefined) continue;
                if (el.type==='checkbox') el.checked=value===true;
                else if (el.tagName==='SELECT' && ![...el.options].some(o=>o.value===value)) {
                    if (page.action==='impact' || page.action==='assignments') {
                        unavailable=true;
                        el.add(new Option('Choose again','',true,true),0);
                        el.value='';
                        el.options[0].disabled=true;
                    }
                    status.textContent='A saved selection is unavailable. Check the scope before proceeding.';
                    continue;
                } else el.value=value;
                if (el.id==='ap-program') subjectOptions();
            }
            if (page.action==='impact' && page.step && !unavailable) {
                if (page.step===2 && page.mode==='job') {
                    locationState.mode='job';
                    locationState.returnComparison=page.returnComparison===true;
                    await latestImpact();
                }
                else {
                    validateImpact();
                    toolStep(q('#ap-impact'),1);
                    if (page.step===2 && page.mode==='comparison') {
                        await compareImpact();
                        status.textContent='Comparison refreshed using current records.';
                    }
                }
            }
            if (q('#ap-search')) filter();
            if (q('#ap-planner')) resetCheck();
        } finally { restoring=false; }
    }
    root.addEventListener('input',keepProgress);
    root.addEventListener('change',keepProgress);
    function clearDraftError() {
        const field=q('[aria-errormessage="ap-field-error"]');
        if (!field) return;
        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-errormessage');
        q('#ap-field-error')?.remove();
        error.hidden=true;
    }
    root.addEventListener('input',event=>{
        if (event.target.dataset.pasteError) {
            delete event.target.dataset.pasteError;
            event.target.removeAttribute('aria-invalid');
        }
        if (event.target.matches('[aria-errormessage="ap-field-error"]')) clearDraftError();
    });
    async function enrollmentReviews(id=0) {
        const r=await api('enrollment_reviews',{id});
        if (!id) {
            detailPage('Enrollment reviews',paperBack(),'Pass-to-fail corrections after promotion · All sessions',
                '<section class="ap-card"><h3>Placement decisions</h3>'+
                (r.rows.map(item=>'<article class="ap-row"><div><strong>'+esc(item.name+' · '+item.roll_no)+'</strong><small>'+
                    esc([item.session_name,item.code,item.state,item.decision].filter(Boolean).join(' · '))+'</small></div>'+
                    btn('enrollmentcase','View review',item.id)+'</article>').join('') || '<p>No enrollment reviews.</p>')+'</section>');
            return;
        }
        const pending=r.state==='pending';
        const stale=pending && r.evidence!==r.digest;
        const reviewer=root.dataset.enrollmentApprove==='1' && r.requested_by!==Number(root.dataset.actor);
        const editable=pending?reviewer:r.state!=='approved' && r.aligned;
        const placement=r.target_class+' '+r.target_section;
        const prior=r.prior_class+' '+r.prior_section;
        const label=pending?'Proposed':'Decision';
        detailPage('Enrollment review',['enrollmentreviews','All reviews'],r.name+' · '+r.roll_no,
            '<section class="ap-card" id="ap-enrollment" data-id="'+r.id+'" data-version="'+r.version+'" data-evidence="'+r.digest+'">'+
            '<div class="ap-line"><h3>'+esc(r.code)+'</h3><strong>'+esc(r.state)+'</strong></div>'+
            '<p>Correction: '+esc(r.corrections.join(', '))+'</p>'+
            '<p>Latest results: '+esc(r.scores.join(', '))+' · '+esc(r.outcome)+'</p>'+
            '<p>Current placement: <strong>'+esc(placement)+'</strong></p>'+
            (r.decision?'<p>'+label+': '+esc(r.decision)+'</p>':'')+
            (r.state==='approved'?'':'<p>Retain keeps the current placement. Reverse moves the student to <strong>'+esc(prior)+
                '</strong> in the same session. Neither changes the transcript.</p>')+
            (r.aligned && !r.can_reverse && r.state!=='approved'?'<p>Reversal requires the corrected failure to count toward a current Do not promote recommendation and a different promoted class.</p>':'')+
            (stale?'<p>Evidence changed. Reject this request and reassess the placement.</p>':'')+
            (pending && !reviewer?'<p>Waiting for a different authorized reviewer.</p>':'')+
            (!r.aligned?'<p>Placement no longer matches the active enrollment. Check the admission record.</p>':'')+
            r.history.map(h=>'<article class="ap-row"><div><strong>'+esc(h.action+' · Staff #'+h.actor)+'</strong><small>'+
                esc(h.utc+' UTC · '+h.placement+' · '+h.outcome)+'</small><p>'+esc(h.reason)+'</p></div></article>').join('')+
            (editable?'<label for="ap-enrollment-note">Reason for this decision</label>'+
                '<textarea id="ap-enrollment-note" class="form-control" maxlength="500" required></textarea><div class="ap-actions mt-3">'+
                (pending?btn('placement','Reject','reject')+(stale?'':btn('placement',r.decision==='reverse'?'Approve reversal':'Approve retention','approve','primary')):
                    btn('placement','Request retention','retain')+(r.can_reverse?btn('placement','Request reversal','reverse','primary'):''))+
                '</div>':'')+'</section>');
    }

    async function run(button,confirmed=false) {
        if (busy || !button.isConnected) return;
        if (savingDraft) {
            status.textContent='Draft save in progress. Retry after it finishes.';
            return;
        }
        let pendingFocus, failed=false;
        let {do:action,id}=button.dataset;
        clearDraftError();
        busy=true;
        status.textContent='';
        error.hidden=true;
        body.inert=true;
        root.setAttribute('aria-busy','true');
        try {
            // Only allow dashboard shortcuts the current user can see.
            if (action==='load' && workspace==='policies' && !fromCard) {
                const url=new URL(window.location.href);
                const shortcut=url.searchParams.get('policy_action');
                if (shortcut && policySteps().some(step=>step[1]===shortcut)) {
                    await dashboard();
                    action=shortcut;
                    id='0';
                    url.searchParams.delete('policy_action');
                    const state=window.history.state;
                    window.history.replaceState(state?.module ? {...state,module:'academic_policies.php'} : state,'',url);
                }
            }
            switch(action) {
            case 'refreshOverview': await overview(); break;
            case 'refreshRegister': await dashboard(); break;
            case 'toolStep': pendingFocus=await moveTool(button,Number(id)); break;
            case 'draftStep': showDraftStep(Number(id)); break;
            case 'setup': await setupStep(Number(id)); break;
            case 'legacy': await legacyInventory(); break;
            case 'legacyrows': await historyRows(Number(id)); break;
            case 'legacyPage': await historyRows(legacyPage.session,Number(id),legacyPage.digest); break;
            case 'inspectlegacy': await inspectLegacy(Number(id)); break;
            case 'maplegacy': await previewLegacy(Number(id)); break;
            case 'convertlegacy': {
                if (!conversion || conversion.id!==Number(id)) throw Error('Preview the conversion again.');
                if (!confirmed) {
                    window.smartConfirm('Create a policy draft?', 'The draft will require independent approval. Legacy results stay unchanged.',()=>run(button,true));
                    break;
                }
                const saved=await api('convert_legacy',conversion);
                stored('mapping-'+id,null);
                conversion=null;
                await open(saved.id);
                break;
            }
            case 'assignments': await assignments(); break;
            case 'addroom': case 'removeroom': case 'addduty': case 'removeduty': case 'autoseats':
                adjustRooms(action,button,confirmed); break;
            case 'seatlist': await scheduleEditor(id,true); break;
            case 'printseats': printSeats(); break;
            case 'schedule': await scheduleEditor(id); break;
            case 'saveslot':
            case 'cancelslot': await saveSchedule(button,id,action==='cancelslot',confirmed); break;
            case 'papers':
                if (dirty && !confirmed) {
                    window.smartConfirm('Discard changes?', 'Unsaved registration or review details will be lost.',()=>run(button,true));
                    break;
                }
                if (q('#ap-cycle')) { paperDraft=null; stored('registration',null); }
                await paperList(); break;
            case 'retryPaperPolicy': await checkPaperPolicy(); break;
            case 'paperAssignments':
                rememberPaper();
                await assignments(paperScope());
                break;
            case 'newpaper': await newPaper(); break;
            case 'enrollmentreviews': await enrollmentReviews(); break;
            case 'enrollmentcase': await enrollmentReviews(Number(id)); break;
            case 'placement': {
                const card=q('#ap-enrollment');
                const reason=q('#ap-enrollment-note').value.trim();
                if (!reason) invalidField(q('#ap-enrollment-note'),'Enter a reason for this decision.');
                if (!confirmed) {
                    window.smartConfirm(button.textContent.trim()+'?',id==='approve'?'This applies the proposed placement decision immediately.':
                        'This records your decision and reason. Enrollment stays unchanged.',()=>run(button,true));
                    break;
                }
                const result=await api('enrollment_decide',{id:Number(card.dataset.id),version:Number(card.dataset.version),
                    evidence:card.dataset.evidence,decision:id,reason});
                await enrollmentReviews(result.id);
                status.textContent='Enrollment review updated.';
                break;
            }
            case 'progression': await progression(Number(id)); break;
            case 'addSubject':
                if (all('.ap-required').length>=50) throw Error('Maximum 50 required subjects.');
                q('#ap-curriculum').insertAdjacentHTML('beforeend',promotionField()); invalidate(); break;
            case 'removeSubject': button.closest('.ap-required').remove(); invalidate(); break;
            case 'release': await releasePanel(id); break;
            case 'previewpage': releaseRows(Number(id)); break;
            case 'changespage': amendmentRows('changes',Number(id)); break;
            case 'reviewspage': amendmentRows('reviews',Number(id)); break;
            case 'gazette': await viewGazette(Number(id)); break;
            case 'showgazette': await viewGazette(gazette.id,Number(q('#ap-revision').value),Number(q('#ap-paper-scope').value)); break;
            case 'pagegazette': await viewGazette(gazette.id,gazette.publication,gazette.paper,Number(id)); break;
            case 'downloadgazette': await downloadGazette(); break;
            case 'reconcile': {
                const reason=q('#ap-release-note').value.trim();
                if (!reason) invalidField(q('#ap-release-note'),'Describe the downstream checks completed.');
                if (!confirmed) {
                    window.smartConfirm('Record downstream checks?', 'This closes the review without changing enrollment.',()=>run(button,true));
                    break;
                }
                await api('resolve_release',{id:release.cycle.id,review_id:Number(id),reason});
                await releasePanel(release.cycle.id);
                status.textContent='Review recorded.';
                break;
            }
            case 'schedulecycle': case 'managecycle': case 'pausecycle': case 'cancelcycle':
            case 'submitrelease': case 'rejectrelease': case 'publishrelease':
                await changeRelease(button,action,id,confirmed); break;
            case 'exceptions': await openExceptions(id); break;
            case 'returnentry':
                if (dirty && !confirmed) {
                    window.smartConfirm('Discard changes?', 'Unsaved exception details will be lost.',()=>run(button,true));
                    break;
                }
                await openPaper(id); await assess(id); break;
            case 'askexception': case 'denyexception': case 'allowexception': case 'revokeexception':
                await saveException(button,action,id,confirmed); break;
            case 'entryhealth': await entryHealth(id); break;
            case 'assess': await assess(id); break;
            case 'recordentry': {
                if (!confirmed) {
                    window.smartConfirm('Record exam eligibility?', 'All changed candidates will be recorded, including those hidden by filters. Earlier decisions remain available.',()=>run(button,true));
                    break;
                }
                const saved=await api('record_entry',{id:Number(id),digest:eligibility.digest});
                await assess(id);
                status.textContent=saved.written+' entry decisions recorded.';
                break;
            }
            case 'additions':
            case 'reviewExtra':
                if (dirty&&!confirmed) {
                    window.smartConfirm('Discard changes?', 'Unsaved form details will be lost.',()=>run(button,true));
                    break;
                }
                if (action==='additions') await rosterChanges();
                else additionForm(paperData.additions.find(r=>r.id===Number(id)));
                break;
            case 'requestExtra': case 'rejectExtra': case 'approveExtra': {
                const request=action==='requestExtra'?null:paperData.additions.find(r=>r.id===Number(id));
                const source=request||availableAdmissions.find(a=>a.admission_id===Number(id));
                const reason=q('#ap-extra-note').value.trim();
                if (!reason) invalidField(q('#ap-extra-note'),'Enter a reason for this roster change.');
                const decision=action==='requestExtra'?'pending':action==='approveExtra'?'approved':'rejected';
                if (!confirmed) {
                    window.smartConfirm(button.textContent+'?',(request?.person||source).roll_number+' · This decision will be recorded.',()=>run(button,true));
                    break;
                }
                await api('change_roster',{id:paperData.id,admission:source.admission_id,request:request?.id||0,decision,digest:source.digest,reason});
                await openPaper(paperData.id);
                status.textContent=decision==='approved'?'Candidate added. Check eligibility before marking.':decision==='pending'?'Sent for independent review.':'Request rejected.';
                break;
            }
            case 'paper':
                if (dirty && !confirmed) {
                    window.smartConfirm('Discard changes?', 'Unsaved form details will be lost.',()=>run(button,true));
                    break;
                }
                await openPaper(id); break;
            case 'permits':
                if (dirty && !confirmed) {
                    window.smartConfirm('Refresh register?', 'This clears your reason and selections.',()=>run(button,true));
                    break;
                }
                await permits(id); break;
            case 'requestpermits': case 'enablepermits': case 'stoppermits':
            case 'issue': case 'reprint': case 'replace': case 'revoke':
                await permitAction(action,id,button,confirmed); break;
            case 'markpage':
                updateSheet(null,Number(id));
                q('#ap-find').scrollIntoView({block:'center'});
                break;
            case 'markhistory': {
                const target=button.nextElementSibling;
                if (!target.hidden) { target.hidden=true; break; }
                const rows=await api('mark_history',{id:Number(paperData.id),candidate_id:Number(id),verify:verifying});
                target.innerHTML=rows.map(r=>'<div class="ap-row"><div><strong>Revision '+r.revision+' · '+esc(r.state)+'</strong><small>'+
                    esc(r.recorded_at)+' · Staff #'+r.actor_id+' · Eligibility #'+r.entry_decision_id+'</small>'+
                    '<p>'+esc(Object.entries(r.marks).map(([k,v])=>k+' '+(v===''?'blank':v)).join(' · '))+'</p>'+
                    esc([r.score.status,r.score.final_percentage!=null?r.score.final_percentage+'%':'',r.score.grade,r.hold,r.reason].filter(Boolean).join(' · '))+
                    '</div></div>').join('');
                target.hidden=false;
                break;
            }
            case 'teaching':
                if (dirty&&!confirmed) {window.smartConfirm('Discard changes?','Unsaved marks will be lost.',()=>run(button,true));break;}
                await teachingList(); break;
            case 'teach':
                delegation=assignmentsForEntry.find(w=>w.id===Number(id));
                try { await openSheet(delegation.paper_id,false); } catch(e) { delegation=null;throw e; }
                break;
            case 'window': await windowForm(id); break;
            case 'setWindow':
            case 'revokeWindow': {
                const revoke=action==='revokeWindow';
                const request={id:Number(id),expected:windowData.window?.id||0,teacher:revoke?0:windowData.teacher.id};
                if (!revoke) {
                    request.start=utcField('opens');
                    request.end=utcField('closes');
                    if (request.end<=request.start) invalidField(q('[name=closes]'),'Closing time must follow opening time.');
                }
                if (request.expected && !confirmed) {
                    window.smartConfirm(button.textContent+'?', 'The previous window will stop working immediately.',()=>run(button,true));break;
                }
                await api('change_window',request);
                await windowForm(id);
                status.textContent=revoke?'Access revoked.':'Marking window saved.';
                break;
            }
            case 'amendmarks': await openSheet(id,false,true); break;
            case 'marks':
            case 'checkmarks': await openSheet(id,action==='checkmarks'); break;
            case 'amend':
            case 'draft':
            case 'submitted':
            case 'verified':
            case 'returned': {
                const entries=markPayload();
                if (!confirmed && action!=='draft') {
                    window.smartConfirm(button.textContent+'?',entries.length+' selected across pages and searches. This creates a private revision.',()=>run(button,true));
                    break;
                }
                const saved=await api(delegation?'teacher_marks':'write_marks',{id:Number(id),window:delegation?.id,decision:action,entries});
                const list=q('#ap-sheet .ap-mark-list');
                await openSheet(id,verifying,amending,{term:q('#ap-find').value,page:Number(list.dataset.page),
                    left:list.scrollLeft,top:list.scrollTop,x:window.scrollX,y:window.scrollY});
                status.textContent=saved.count===1?'1 revision saved.':saved.count+' revisions saved.';
                break;
            }
            case 'previewpaper':
                q('#ap-preview').replaceChildren();
                pendingFocus=checkPaperDates(true);
                if (pendingFocus) break;
                paperData=await api('preview_paper',{scope:cycleFields()});
                selection=new Set();
                q('#ap-preview').innerHTML=rosterPanel(paperData.binding,true);
                sectionGuide();
                rosterRows();
                q('#ap-roster').scrollIntoView({block:'start'});
                break;
            case 'chooseall':
            case 'clearmatches':
                for (const a of matchedPeople()) if (!a.missing_learning) selection[action==='chooseall'?'add':'delete'](a.admission_id);
                invalidate(); rosterRows(); break;
            case 'submitpaper': {
                if (!confirmed) {
                    window.smartConfirm('Submit roster?',selection.size+' selected admissions will be sent for independent review.',()=>run(button,true));
                    break;
                }
                const saved=await api('submit_paper',{scope:cycleFields(),digest:paperData.digest,admissions:[...selection]});
                paperDraft=null; stored('registration',null);
                await openPaper(saved.id); break;
            }
            case 'rejectpaper':
            case 'freezepaper': {
                const reason=q('#ap-reason').value.trim();
                if (!reason) invalidField(q('#ap-reason'),'Enter a decision reason.');
                if (!confirmed) {
                    window.smartConfirm(button.textContent+'?',action==='freezepaper'?(paperData.binding.policy.learning?'Approve the displayed learning scores and freeze them with the roster and scoring rules.':'This preserves the roster and scoring rules for this sitting.'):'This submission will be closed.',()=>run(button,true));
                    break;
                }
                await api('review_paper',{id:Number(id),digest:paperData.digest,decision:action==='freezepaper'?'frozen':'rejected',reason});
                await openPaper(id); break;
            }
            case 'pilots': await pilotPage(); break;
            case 'requestpilot': {
                if (!confirmed) {
                    window.smartConfirm('Request comparison pilot?', 'Send these scoring rules and the comparison summary for independent review.',()=>run(button,true));
                    break;
                }
                await api('request_pilot',{scope:report.scope,digest:report.pilot.digest});
                button.outerHTML=toolLink('pilots','Open policy pilots');
                status.textContent='Pilot submitted for independent review.';
                status.scrollIntoView({block:'nearest'});
                break;
            }
            case 'approvepilot':
            case 'rejectpilot':
            case 'stoppilot': {
                const decision={approvepilot:'approved',rejectpilot:'rejected',stoppilot:'stopped'}[action];
                const reason=button.closest('.ap-pilot').querySelector('textarea').value.trim();
                if (!reason) invalidField(button.closest('.ap-pilot').querySelector('textarea'),'Enter a decision reason.');
                if (!confirmed) {
                    window.smartConfirm(button.textContent+' #'+id+'?', 'This decision will be recorded. Official results stay unchanged.',()=>run(button,true));
                    break;
                }
                await api('decide_pilot',{id:Number(id),digest:pilots.find(p=>Number(p.id)===Number(id)).digest,decision,reason});
                stored('pilot-'+id,null);
                await pilotPage(); status.textContent='Pilot '+decision+'.'; break;
            }
            case 'runpilot': {
                const data=await api('run_pilot',{id:Number(id)});
                detailPage('Frozen comparison',['pilots','Policy pilots'],'Pilot #'+Number(id),'<div id="ap-report"></div>');
                showImpact({...data,pilotId:Number(id)}); break;
            }
            case 'returnComparison':
                await compareImpact();
                status.textContent='Comparison refreshed using current records.';
                break;
            case 'myimpact': await latestImpact(); break;
            case 'advanceimpact':
            case 'cancelimpact': {
                if (action==='cancelimpact' && !confirmed) {
                    window.smartConfirm('Cancel this summary?', 'Progress will be discarded. Recorded marks stay unchanged.',()=>run(button,true));
                    break;
                }
                await api(action==='cancelimpact'?'cancel_impact':'advance_impact',{id:Number(id),revision:impactJob.revision});
                await latestImpact();
                break;
            }
            case 'queueimpact':
            case 'compare': {
                await compareImpact(action==='queueimpact');
                break;
            }
            case 'filterimpact':
            case 'results': await loadImpactPage(Number(id)); q('#ap-find').scrollIntoView({block:'center'}); break;
            case 'lookup':
            case 'check': {
                resetCheck();
                validatePlanScope();
                const scope=scopeValues();
                const version=Number(q('#ap-version').value);
                const lookup=action==='lookup';
                if (lookup && !(scope.technology_id && scope.session_id && scope.subject_id)) {
                    throw new Error('Choose one program, session and subject mapping for the lookup.');
                }
                if (!lookup && !version) invalidField(q('#ap-version'),'Choose an approved template first.');
                const result=await api(lookup?'resolve_assignment':'check_assignment',{id:version,scope});
                q('#ap-match').innerHTML=result ? '<strong>'+(lookup?'Planned match #'+esc(result.id)+' · ':'No conflicts · ')+
                    esc(result.code)+' v'+esc(result.version_no)+'</strong><span>'+esc(scopeLabel(result,displayName))+
                    '</span><small>'+esc(rangeLabel(result))+'</small>' :
                    'No planned policy matches this program, session, subject and date.';
                q('#ap-plan-save').hidden=lookup || !result;
                break;
            }
            case 'plan':
                if (q('#ap-plan-save').hidden) break;
                resetCheck();
                validatePlanScope();
                await api('plan_assignment',{id:Number(q('#ap-version').value),scope:scopeValues()});
                if (locationState?.registration) {
                    await newPaper();
                    status.textContent='Assignment saved. Review the policy match before previewing admissions.';
                    break;
                }
                await assignments(); window.showToast('Assignment saved for planning only.','success'); break;
            case 'withdraw':
                if (!confirmed) {
                    window.smartConfirm('Withdraw assignment #'+id+'?', 'The plan will be checked again before removal.'+
                        (dirty?' Unsaved form entries will be discarded.':''),()=>run(button,true));
                    break;
                }
                await api('withdraw_assignment',{id:Number(id)});
                await assignments(locationState?.registration); window.showToast('Planned assignment withdrawn.','success'); break;
            case 'reviewQueue':
                q('#ap-search').value='';
                q('#ap-state').value='submitted';
                filter();
                pendingFocus=q('#ap-state');
                break;
            case 'addblock':
                if (all('.ap-block').length>=20) throw Error('Use at most 20 entry blocks.');
                q('#ap-blocks').insertAdjacentHTML('beforeend',conditionBlock()); invalidate(); break;
            case 'addgroup':
            case 'addcheck': {
                if (all('.ap-condition,.ap-predicate').length+(action==='addgroup'?2:1)>100) throw Error('Use at most 100 groups and checks.');
                const group=button.closest('.ap-condition');
                group.querySelector(':scope > .ap-children').insertAdjacentHTML('beforeend',
                    action==='addgroup'?conditionGroup(undefined,Number(group.dataset.level)+1):conditionField());
                invalidate(); break;
            }
            case 'removeblock': button.closest('.ap-block').remove(); invalidate(); break;
            case 'removegroup': button.closest('.ap-condition').remove(); invalidate(); break;
            case 'removecheck': button.closest('.ap-predicate').remove(); invalidate(); break;
            case 'addfee':
                if (all('.ap-fee').length>=20) throw new Error('Maximum 20 fee items.');
                q('#ap-fees').insertAdjacentHTML('beforeend',feeField()); invalidate(); break;
            case 'removefee': button.closest('.ap-fee').remove(); invalidate(); break;
            case 'resume': await resumeBuilder(Number(id)); break;
            case 'discard':
                if (!confirmed) {
                    window.smartConfirm('Discard unfinished policy?', 'This removes the local copy in this tab.',()=>run(button,true));
                    break;
                }
                forgetDraft(id);
                await dashboard();
                break;
            case 'new': if (stored('draft-0')) await resumeBuilder(0); else builder(); break;
            case 'revision-diff': await compareRevision(q('#ap-reference').value); break;
            case 'revise':
                if (stored('draft-'+current.id)) await resumeBuilder(Number(current.id));
                else builder(current);
                break;
            case 'cancelDraft':
                if (!confirmed) {
                    window.smartConfirm('Discard draft?', 'All unsaved changes to this policy will be lost.',()=>run(button,true));
                    break;
                }
                forgetDraft(Number(current?.id||0));
                await dashboard();
                break;
            case 'back':
            case 'open':
                if (dirty && root.dataset.unsaved==='1' && !confirmed) {
                    window.smartConfirm('Discard changes?', 'Any unsaved changes will be lost.',()=>run(button,true));
                    break;
                }
                if (action==='back' && workspace==='legacy') await legacyInventory();
                else if (action==='back') await dashboard();
                else await open(id);
                break;
            case 'component':
                if (all('.ap-component').length>=20) throw new Error('Maximum 20 components.');
                q('#ap-components').insertAdjacentHTML('beforeend',component({key:'',max:100,weight_bps:0}));
                weight(); trialFields(); invalidate(); break;
            case 'grade':
                if (all('.ap-grade').length>=32) throw new Error('Maximum 32 grade bands.');
                q('#ap-grades').insertAdjacentHTML('beforeend',grade({label:'',from:''})); invalidate(); break;
            case 'example':
                if (all('.ap-example').length>=50) throw new Error('Maximum 50 examples.');
                q('#ap-examples').insertAdjacentHTML('beforeend',example()); invalidate(); break;
            case 'remove': {
                const item=button.closest('.ap-component,.ap-grade,.ap-example');
                if (item.parentElement.childElementCount===1) throw new Error('Keep at least one row.');
                if (item.matches('.ap-component')) all('#ap-trial input')[all('.ap-component').indexOf(item)].closest('label').remove();
                item.remove(); if (q('#ap-weight')) { weight(); trialFields(); } invalidate(); break;
            }
            case 'trial': {
                const policy=definition();
                const inputs=all('#ap-trial input');
                policy.components.forEach((c,i)=>{
                    if (!validScore(inputs[i].value.trim(),c))
                        invalidField(inputs[i],'Enter sample marks for '+c.key+' from 0 to '+c.max+' with up to four decimal places.');
                });
                const marks=Object.fromEntries(policy.components.map((c,i)=>[c.key,inputs[i].value.trim()]));
                q('#ap-trial-result').innerHTML=scores(await api('simulate',{policy,examples:[marks]}),policy);
                break;
            }
            case 'save': {
                const code=q('[name=code]').value.trim().toUpperCase();
                const saved=await api('draft',{code,expected,policy:definition()});
                forgetDraft(Number(current?.id||0));
                stored('page',{action:'version',id:Number(saved.id)});
                await open(saved.id); window.showToast('Draft saved.','success'); break;
            }
            case 'preview': {
                const cases=await api('simulate',{policy:base,examples:examples()});
                q('#ap-results').innerHTML=scores(cases,base);
                q('#ap-submit').hidden=false;
                previewed=true;
                break;
            }
            case 'submit':
                if (!previewed) throw new Error('Calculate the preview first.');
                await api('submit',{id:Number(current.id),digest:current.digest,examples:examples()});
                await open(current.id); window.showToast('Submitted for independent review.','success'); break;
            case 'approved':
            case 'rejected': {
                const reason=q('textarea').value.trim();
                if (!reason) invalidField(q('textarea'),'Enter a reason for this decision.');
                if (!confirmed) {
                    window.smartConfirm(action==='approved'?'Approve this template?':'Reject this template?',
                        'This decision will be recorded for this version. It will not change live results.',()=>run(button,true));
                    break;
                }
                await api('review',{id:Number(current.id),digest:current.review_digest,decision:action,reason});
                await open(current.id); window.showToast('Review recorded.','success'); break;
            }
            case 'eligibilitysummary':
            case 'startentry':
            case 'startreview':
                await openPaper(id);
                if (paperData.state!=='frozen') throw Error('The roster is no longer frozen. Refresh the list.');
                if (action==='eligibilitysummary') await entryHealth(id);
                else await openSheet(id,action==='startreview');
                break;
            case 'load':
                if (window.SAPageLoaders?.policyBody && !q('#ap-list')) {
                    body.innerHTML = window.SAPageLoaders.policyBody(workspace);
                }
                if (workspace==='overview') await overview();
                else if (optionalTool) {
                    if (workspace==='legacy') await loadPolicyData();
                    await resumePage();
                    if (!locationState) {
                        if (workspace==='impact') await impactPage();
                        else if (workspace==='pilots') await pilotPage();
                        else await legacyInventory();
                    }
                }
                else if (operational) await paperList();
                else if (workspace==='teaching') await teachingList();
                else {
                    await dashboard();
                    if (!fromCard) await resumePage();
                }
                break;
            }
        } catch (e) {
            if (!root.isConnected) return;
            failed=true;
            notifyError(e.message);
            if (e.field) {
                const panel=e.field.closest('[data-draft-page]');
                if (panel?.hidden) showDraftStep(Number(panel.dataset.draftPage));
                const hint=document.createElement('small');
                hint.id='ap-field-error';
                hint.className='text-danger';
                hint.textContent=e.message;
                e.field.after(hint);
                e.field.setAttribute('aria-invalid','true');
                e.field.setAttribute('aria-errormessage',hint.id);
                pendingFocus=e.field;
            }
            if (button.dataset.do==='load' && optionalTool && !locationState) {
                stored('page',null);
                body.innerHTML=btn('load','Retry');
            }
            if (button.dataset.do==='load' && !q('#ap-list') && !optionalTool) body.innerHTML=btn('load','Retry')+(workspace==='overview'?'':btn('back',workspace==='policies'?'Back to policies':'Dashboard'));
        } finally {
            body.inert=false;
            if (!failed || q('#ap-draft-guide')) keepProgress();
            if (pendingFocus) {
                pendingFocus.focus({preventScroll:true});
                pendingFocus.scrollIntoView({block:'center'});
            }
            if (button.dataset.do==='draftStep') {
                q('#ap-draft-title')?.focus({preventScroll:true});
                q('#ap-draft-guide')?.scrollIntoView({block:'start'});
            }
            if (['entryhealth','eligibilitysummary'].includes(button.dataset.do) && !failed) q('#entry-health-title')?.focus({preventScroll:true});
            if (action==='setup' && !failed) q('#ap-setup-title')?.focus({preventScroll:true});
            root.removeAttribute('aria-busy');
            busy=false;
        }
    }
    root.addEventListener('click',event=>{
        const button=event.target.closest('[data-do]');
        if (button?.dataset.do==='coverageDetails') {
            q('.ap-coverage').showModal();
            q('.ap-coverage-body').scrollTop=0;
            return;
        }
        if (button?.closest('#ap-tool-list')) {
            q('#ap-tool-list').hidePopover();
            q('#ap-tool-toggle').focus();
            const url=JSON.parse(root.dataset.pages).policies.module+'?policy_action='+button.dataset.do;
            if (window.loadModule) window.loadModule(url);
            else window.location.assign(url);
            return;
        }
        if (button) run(button);
    });
    run({dataset:{do:'load'},isConnected:true});
})();
