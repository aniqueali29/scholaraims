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
    function describe() {
        const period = {daily:'today',weekly:'the last 7 days including today',monthly:'the last 30 days including today'};
        form.querySelector('[data-scope]').textContent = fields.report_type.value === 'dues'
            ? 'All outstanding invoice balances at run time.'
            : 'Includes records for ' + period[fields.frequency.value] + ' through the run time.';
    }
    function days() {
        const frequency = fields.frequency.value;
        form.querySelector('[data-day-label]').hidden = frequency === 'daily';
        const names = frequency === 'weekly' ? choices : Array.from({length:28},(_,i)=>'Day '+(i+1));
        fields.day_number.replaceChildren(...names.map((name,i)=>new Option(name,String(i+1))));
        describe();
    }
    days();
    fields.frequency.onchange = days;
    fields.report_type.onchange = describe;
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
        const body = ['create','edit'].includes(action) ? new FormData(form) : new FormData();
        body.set('action',action);
        if (id) body.set('id',id);
        const alert = form.querySelector('[role=alert]');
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
            window.dispatchEvent(new Event('staff-transfer-recorded'));
            if (!page.isConnected) return;
            dialog.close();
            confirm.close();
            window.showToast?.(action==='run'?'Report generated.':'Schedule updated.','success');
            window.loadModule(selectRoute(action==='run'?'history':'schedules'),null,false);
        } catch (e) {
            if (dialog.open) alert.textContent = e.message;
            else { confirm.close(); window.showToast?.(e.message,'error'); }
        } finally {
            busy = false;
            page.removeAttribute('aria-busy');
        }
    }
    function editor(schedule) {
        form.reset();
        form.dataset.id = schedule?.id || '';
        form.querySelector('[role=alert]').textContent = '';
        form.querySelector('h2').textContent = schedule ? 'Edit schedule' : 'New schedule';
        form.querySelector('[type=submit]').textContent = schedule ? 'Save changes' : 'Create schedule';
        const session = form.querySelector('[data-session-name]');
        session.textContent = (schedule?.session || session.dataset.sessionName) + ' · ' + session.dataset.zone;
        if (schedule) {
            fields.report_type.value = schedule.type;
            fields.frequency.value = schedule.frequency;
            fields.local_time.value = schedule.time;
            fields.notify_email.checked = schedule.email==='1' && !fields.notify_email.disabled;
        }
        days();
        if (schedule) fields.day_number.value = schedule.day;
        dialog.showModal();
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
