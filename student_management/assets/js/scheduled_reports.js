(() => {
    const page = document.getElementById('sr-page');
    if (!page || page.dataset.ready) return;
    page.dataset.ready = '1';
    const form = page.querySelector('form');
    const dialog = form.closest('dialog');
    const confirm = page.querySelector('.sr-confirm');
    const fields = form.elements;
    let busy = false;
    let removing;
    const choices = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
    const groups = page.querySelector('.sr-groups');
    const groupForm = groups?.querySelector('form');
    const preview = form.querySelector('.sr-preview');
    let revision = 0;
    function invalidate() {
        revision++;
        preview.hidden = true;
    }
    form.oninput = invalidate;
    function visible(input, show) {
        input.closest('label').hidden = !show;
        input.disabled = !show;
    }
    const options=()=>JSON.parse(fields.report_type.selectedOptions[0].dataset.options);
    const columns=form.querySelector('[data-columns]');
    const rules=form.querySelector('[data-rules]');
    const addRule=form.querySelector('[data-add-rule]');
    let selected=[];
    function syncColumns(series=fields.series.value) {
        invalidate();
        const labels=options().columns;
        columns.replaceChildren();
        for (const key of [...selected,...Object.keys(labels).filter(k=>!selected.includes(k))]) {
            const button=document.createElement('button');
            button.type='button';
            const index=selected.indexOf(key);
            button.setAttribute('aria-pressed',String(index>=0));
            button.textContent=(index>=0?(index+1)+' · ':'+ ')+labels[key];
            button.onclick=()=>{
                if (index<0) selected.push(key);
                else selected.splice(index,1);
                syncColumns();
                [...columns.children].find(b=>b.dataset.key===key)?.focus();
            };
            button.dataset.key=key;
            columns.append(button);
        }
        fields.series.replaceChildren(...selected.filter(k=>!['first','last'].includes(k)).map(k=>new Option(labels[k],k)));
        if (selected.includes(series)) fields.series.value=series;
        visible(fields.series,fields.chart.value!=='none');
    }
    function syncRules() {
        invalidate();
        visible(fields.match,rules.children.length>1);
        addRule.disabled=rules.children.length>=6;
    }
    function appendRule(rule={}) {
        const {fields:labels,operators}=options();
        const row=document.createElement('div');
        row.className='sr-rule';
        const field=document.createElement('select'),op=document.createElement('select'),value=document.createElement('input');
        field.setAttribute('aria-label','Filter field');
        op.setAttribute('aria-label','Comparison');
        value.setAttribute('aria-label','Filter value');
        value.placeholder='Value';
        value.required=true;
        value.maxLength=60;
        for (const [key,label] of Object.entries(labels)) field.add(new Option(label,key));
        if (rule.field) field.value=rule.field;
        function operatorsForField() {
            const numeric=field.value==='amount';
            op.replaceChildren(...(numeric?['gte','lte','eq']:['contains','eq','ne']).map(k=>new Option(operators[k],k)));
            value.type=numeric?'number':'text';
            value.step='0.01';
            value.min='0';
        }
        field.onchange=operatorsForField;
        operatorsForField();
        if (rule.op) op.value=rule.op;
        value.value=rule.value || '';
        const remove=document.createElement('button');
        remove.type='button';
        remove.setAttribute('aria-label','Remove filter');
        remove.textContent='×';
        remove.onclick=()=>{row.remove();syncRules();};
        row.append(field,op,value,remove);
        rules.append(row);
        syncRules();
    }
    function configure(config={}) {
        selected=config.columns?.slice() || (options().columns.amount && config.metric!=='count'?['count','amount']:['count']);
        syncColumns(config.series);
        rules.replaceChildren();
        (config.rules || []).forEach(appendRule);
        syncRules();
    }
    addRule.onclick=()=>appendRule();
    fields.chart.onchange=()=>syncColumns();
    function delivery() {
        if (!fields.group_email) return;
        visible(fields.group_email,Number(fields.group_id.value)>0);
        if (fields.group_email.disabled) fields.group_email.checked=false;
    }
    if (fields.group_id) fields.group_id.onchange=()=>{delivery(); if (fields.group_email) fields.group_email.checked=false;};
    function describe() {
        invalidate();
        const source = fields.report_type.selectedOptions[0]?.dataset;
        if (!source) return;
        const type = fields.report_type.value;
        const period = fields.period.value;
        const manual = fields.frequency.value === 'manual';
        visible(fields.start,period==='fixed');
        visible(fields.end,period==='fixed');
        visible(fields.days,period==='rolling');

        visible(fields.local_time,!manual);
        fields.namedItem('title').required = manual;
        fields.namedItem('title').placeholder = manual ? 'Name your template' : 'Use source name';
        form.querySelector('[type=submit]').textContent = form.dataset.id ? 'Save changes' : manual ? 'Save template' : 'Create schedule';
        const options = {category:source.category,day:'Day',month:'Month'};
        if (type==='enrollment') Object.assign(options,{section:'Section',shift:'Shift'});
        const previous = fields.grouping.value;
        fields.grouping.replaceChildren(...Object.entries(options).map(([key,label])=>new Option(label,key)));
        if (previous in options) fields.grouping.value=previous;
        form.querySelector('[data-filter]').textContent = source.category+' contains';
        const snapshot = ['loans','dues','enrollment'].includes(type);
        const span = {daily:'Today',manual:'Today',weekly:'Last 7 days including today',monthly:'Last 30 days including today'};
        form.querySelector('[data-scope]').textContent = period==='auto'
            ? snapshot ? 'Current records at run time.' : span[fields.frequency.value]+'. Based on '+source.date.toLowerCase()+'.'
            : (snapshot ? 'Current records only. ' : '')+'Filtered by '+source.date.toLowerCase()+', including both dates.';
    }
    function displayReport(report) {
        const heading=document.createElement('strong');
        heading.textContent=report.title;
        const caption=document.createElement('p');
        caption.textContent=report.range+' · '+(report.groups>10?'First 10 of ':'')+report.groups+(report.groups===1?' group':' groups')+' · Totals include all records';
        const table=document.createElement('table');
        for (const row of [report.headers,...report.rows,report.total]) {
            const tr=table.insertRow();
            for (const value of row) {
                const cell=document.createElement(row===report.headers?'th':'td');
                cell.textContent=typeof value==='number' && report.moneyColumns.includes(tr.cells.length) ? value.toFixed(2) : value;
                tr.append(cell);
            }
        }
        const chart=document.createElement('div');
        window.renderReportChart(chart,report);
        const scroll=document.createElement('div');
        scroll.className='sr-table';
        scroll.append(table);
        preview.replaceChildren(heading,caption,chart,scroll);
        preview.hidden=false;
        preview.scrollIntoView({block:'nearest'});
    }
    function editGroup() {
        const option=groupForm.elements.namedItem('id').selectedOptions[0];
        const selected=JSON.parse(option.dataset.members || '[]');
        groupForm.elements.namedItem('name').value=option.value==='0'?'':option.text;
        const drop=groupForm.querySelector('[data-drop]');
        drop.hidden=option.value==='0';
        groupForm.querySelector('[data-revoke]').hidden=drop.hidden;
        drop.textContent='Delete group';
        groupForm.querySelector('[role=alert]').textContent='';
        groupForm.querySelector('[type=search]').value='';
        groupForm.querySelectorAll('[type=checkbox]').forEach(box=>box.checked=selected.includes(Number(box.value)));
        groupForm.querySelector('.sr-members').scrollTop=0;
        filterStaff();
    }
    function filterStaff() {
        const search=groupForm.querySelector('[type=search]').value.trim().toLowerCase();
        groupForm.querySelectorAll('.sr-members label').forEach(label=>label.hidden=!label.textContent.toLowerCase().includes(search));
        groupForm.querySelector('[data-none]').hidden=!!groupForm.querySelector('.sr-members label:not([hidden])');
        const count=groupForm.querySelectorAll('input:checked').length;
        groupForm.querySelector('[data-count]').textContent=count+' / 50 selected';
        groupForm.querySelectorAll('.sr-members input:not(:checked)').forEach(box=>box.disabled=count>=50);
        if (document.activeElement===groupForm.querySelector('[type=search]')) groupForm.querySelector('.sr-members').scrollTop=0;
        groupForm.querySelector('[data-drop]').textContent='Delete group';
    }
    if (groups) {
        groupForm.elements.namedItem('id').onchange=editGroup;
        groupForm.oninput=filterStaff;
        groupForm.onsubmit=e=>{ e.preventDefault(); send('save_group'); };
    }
    function days() {
        const frequency = fields.frequency.value;
        visible(fields.day_number,['weekly','monthly'].includes(frequency));
        const names = frequency === 'weekly' ? choices : Array.from({length:28},(_,i)=>'Day '+(i+1));
        fields.day_number.replaceChildren(...names.map((name,i)=>new Option(name,String(i+1))));
        describe();
    }
    days();
    fields.frequency.onchange = days;
    fields.report_type.onchange = ()=>{ fields.filter.value=''; describe(); configure(); };
    fields.period.onchange = describe;
    function selectRoute(tab) {
        const route = 'scheduled_reports.php' + (tab === 'history' ? '?tab=history' : '');
        if (window.SAUrls && window.currentModule?.split('?')[0] === 'scheduled_reports.php') {
            history.replaceState({...history.state, module:route}, '', window.SAUrls.cleanModuleUrl(route));
            window.currentModule = route;
            try { localStorage.setItem('sa_active_module', route); } catch {}
        }
        return route;
    }
    async function send(action,id) {
        if (busy) return;
        busy = true;
        const version=revision;
        const grouping=action.endsWith('_group');
        const body = grouping ? new FormData(groupForm) : ['create','edit','preview'].includes(action) ? new FormData(form) : new FormData();
        if (['create','edit','preview'].includes(action)) {
            body.set('columns',JSON.stringify(selected));
            body.set('rules',JSON.stringify([...rules.children].map(row=>{
                const [field,op,value]=row.children;
                return {field:field.value,op:op.value,value:value.value};
            })));
        }
        body.set('action',action);
        if (id) body.set('id',id);
        const alert = (grouping ? groupForm : form).querySelector('[role=alert]');
        alert.textContent = '';
        page.setAttribute('aria-busy','true');
        try {
            const response = await fetch(window.getAjaxTargetUrl('scheduled_reports.php'), {
                method:'POST',body,headers:{'X-Requested-With':'XMLHttpRequest','X-CSRF-Token':window.currentCsrfToken}
            });
            const result = await response.json().catch(()=>null);
            if (result?.run_failed) {
                window.dispatchEvent(new Event('staff-transfer-recorded'));
                if (page.isConnected) {
                    window.showToast?.(result.message,'error');
                    window.loadModule(selectRoute('history'),null,false);
                }
                return;
            }
            if (!response.ok || !result?.success) throw new Error(result?.message || 'Could not complete the request. Refresh and try again.');
            if (action==='preview') {
                if (version===revision && dialog.open) displayReport(result.report);
                return;
            }
            groups?.close();
            window.dispatchEvent(new Event('staff-transfer-recorded'));
            if (!page.isConnected) return;
            dialog.close();
            confirm.close();
            window.showToast?.(action==='run'?'Report generated.':grouping?'Recipient groups updated.':'Report settings updated.','success');
            window.loadModule(selectRoute(action==='run'?'history':'schedules'),null,false);
        } catch (e) {
            if (dialog.open || groups?.open) alert.textContent = e.message;
            else { confirm.close(); window.showToast?.(e.message,'error'); }
        } finally {
            busy = false;
            page.removeAttribute('aria-busy');
        }
    }
    function editor(schedule,builder=false) {
        form.reset();
        form.dataset.id = schedule?.id || '';
        form.querySelector('[role=alert]').textContent = '';
        form.querySelector('h2').textContent = schedule ? 'Edit schedule' : builder ? 'Custom Report Builder' : 'New schedule';
        form.querySelector('[type=submit]').textContent = schedule ? 'Save changes' : 'Create schedule';
        const session = form.querySelector('[data-session-name]');
        session.textContent = (schedule?.session || session.dataset.sessionName) + ' · ' + session.dataset.zone;
        if (builder) fields.frequency.value='manual';
        const config=JSON.parse(schedule?.config || '{}');
        if (schedule) {
            for (const [key,value] of Object.entries(config)) {
                if (key!=='group_email' && value!=null && fields.namedItem(key)) fields.namedItem(key).value=value;
            }
            if (fields.group_id) fields.group_id.value=schedule.group;
            fields.report_type.value = schedule.type;
            fields.frequency.value = schedule.frequency;
            fields.local_time.value = schedule.time;
            fields.notify_email.checked = schedule.email==='1' && !fields.notify_email.disabled;
        }
        days();
        if (schedule) fields.day_number.value = schedule.day;
        if (Number(schedule?.group) && !fields.group_id) {
            form.querySelector('[role=alert]').textContent='Group access changed. Saving will remove group delivery.';
        }
        fields.grouping.value=config.grouping || 'category';
        configure(config);
        if (fields.group_email) fields.group_email.checked=!!config.group_email;
        delivery();
        dialog.showModal();
        dialog.scrollTop=0;
    }
    form.onsubmit = event => { event.preventDefault(); send(form.dataset.id?'edit':'create',form.dataset.id); };
    page.addEventListener('click',event=>{
        const button = event.target.closest('button');
        if (!button || busy) return;
        const data = button.dataset;
        if (data.tab) {
            if (button.getAttribute('aria-pressed')==='true') return;
            selectRoute(data.tab);
            page.querySelector('article[aria-current]')?.removeAttribute('aria-current');
            page.querySelectorAll('[data-tab]').forEach(b=>b.setAttribute('aria-pressed',String(b===button)));
            page.querySelectorAll('[data-pane]').forEach(p=>p.hidden=p.dataset.pane!==data.tab);
        } else if ('create' in data) editor();
        else if ('build' in data) editor(null,true);
        else if ('preview' in data) send('preview',form.dataset.id);
        else if ('groups' in data) { groupForm.reset(); editGroup(); groups.showModal(); groupForm.querySelector('.sr-group-body').scrollTop=0; }
        else if ('drop' in data) {
            if (button.textContent==='Confirm deletion') send('delete_group');
            else button.textContent='Confirm deletion';
        }
        else if (data.action==='edit') editor(button.closest('article').dataset);
        else if ('close' in data) button.closest('dialog').close();
        else if ('remove' in data) send('delete',removing);
        else if (data.action) {
            const id = button.closest('article').dataset.id;
            if (data.action==='delete') { removing=id; confirm.showModal(); }
            else send(data.action,id);
        }
    });
    page.querySelector('article[aria-current]')?.scrollIntoView({block:'center'});
})();
