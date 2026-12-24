(() => {
    const tools = document.querySelector('.sw-tools[data-workspace]');
    const panel = document.querySelector('#staff-workspace');
    if (!tools || !panel) return;
    const content = panel.querySelector('.sw-content');
    const footer = panel.querySelector('footer');
    const prefix = tools.dataset.workspace + '.';
    const scheme = matchMedia('(prefers-color-scheme: dark)');
    const titles = { pages: 'My pages', tasks: 'Background tasks', alerts: 'Notifications', preferences: 'Workspace settings' };
    let section, storageError = false, syncing = false, syncError = '';
    const values = new Map(), versions = new Map(), pendingChanges = new Map();
    const keys = ['theme','pins','recent','read','views','alertTopics', ...['super_admin','finance','faculty','admissions','library','examinations','general'].map(v=>'cards.'+v)];
    const workspaceUrl = () => window.getAjaxTargetUrl('staff_activity_ajax.php');
    const headers = () => ({'X-Requested-With':'XMLHttpRequest','X-CSRF-Token':window.currentCsrfToken});
    let initialized = window.staffPreferences != null;
    function cache(key, value) {
        values.set(key, value);
        try { localStorage.setItem(prefix + key, key === 'theme' ? value : JSON.stringify(value)); }
        catch { storageError = true; }
    }
    function receive(data) {
        for (const [key, entry] of Object.entries(data || {})) {
            if (!keys.includes(key) || pendingChanges.has(key) || entry.version <= (versions.get(key) || 0)) continue;
            cache(key, entry.value);
            versions.set(key, entry.version);
        }
    }
    receive(window.staffPreferences);
    for (const key of keys) {
        if (values.has(key)) continue;
        try {
            const raw = localStorage.getItem(prefix + key);
            if (!raw) continue;
            const value = key === 'theme' ? raw : JSON.parse(raw);
            if (key !== 'theme' && !Array.isArray(value)) continue;
            values.set(key, value);
            pendingChanges.set(key, value);
        } catch { storageError = true; }
    }
    function list(key) { return Array.isArray(values.get(key)) ? values.get(key) : []; }
    function status() {
        if (syncError) return syncError;
        if (!initialized) return 'Waiting for account preferences…';
        if (pendingChanges.size) return 'Saving changes…';
        return storageError ? 'Synced to your account. Local storage is unavailable.' : 'Synced to your account.';
    }
    function save(key, value) {
        cache(key, value);
        if (['pins','read'].includes(key)) layout();
        pendingChanges.set(key, value);
        void flush();
    }
    async function flush() {
        if (!initialized || syncing || !pendingChanges.size) return;
        syncing = true;
        syncError = '';
        try {
            while (pendingChanges.size) {
                const [key, value] = pendingChanges.entries().next().value;
                const version = versions.get(key) || 0;
                const body = JSON.stringify({key,value,version});
                const response = await fetch(workspaceUrl(), {
                    method:'POST', headers:{...headers(),'Content-Type':'application/json'}, body,
                    keepalive:body.length < 32000, signal:AbortSignal.timeout(12000)
                });
                if (response.status === 409) {
                    const latest = await response.json();
                    const remote = latest[key];
                    if (!remote) throw new Error();
                    const local = pendingChanges.get(key);
                    pendingChanges.delete(key);
                    receive(latest);
                    if (key === 'recent' || key === 'read') {
                        const merged = [...new Set([...local,...remote.value])].slice(0,key === 'recent' ? 8 : 600);
                        if (JSON.stringify(merged) !== JSON.stringify(remote.value)) {
                            cache(key, merged);
                            pendingChanges.set(key, merged);
                        }
                    } else if (JSON.stringify(remote.value) !== JSON.stringify(local)) {
                        syncError = 'A newer setting was loaded from another device. Review before editing again.';
                    }
                    applyAccount();
                    continue;
                }
                if (response.status === 422) {
                    pendingChanges.delete(key);
                    syncError = 'A preference could not be saved. Check the size of your saved lists.';
                    continue;
                }
                if (!response.ok || !(await response.json()).success) throw new Error();
                versions.set(key,version + 1);
                if (pendingChanges.get(key) === value) pendingChanges.delete(key);
                if (key === 'alertTopics') void refresh();
            }
        } catch {
            syncError = 'Could not sync. Changes will retry when connected.';
        } finally {
            syncing = false;
            if (panel.open && ['pages','preferences'].includes(section)) footer.textContent = status();
        }
    }
    function applyAccount() {
        theme = values.get('theme') || 'light';
        applyTheme();
        layout();
        badges();
        if (panel.open && section === 'preferences') render();
    }
    function node(tag, text, cls = '') {
        const el = document.createElement(tag);
        el.className = cls;
        el.textContent = text;
        return el;
    }
    function action(label, run, cls = '') {
        const el = node('button', label, cls);
        el.type = 'button';
        el.addEventListener('click', run);
        return el;
    }
    function icon(name) {
        const el = node('i', '', 'ti ti-' + name);
        el.setAttribute('aria-hidden', 'true');
        return el;
    }
    function heading(text, symbol, button) {
        const title = node('h3', text);
        if (symbol) title.prepend(icon(symbol));
        if (button) title.append(button);
        content.append(title);
    }
    function hint(text) { content.append(node('p', text)); }
    function row(...items) {
        const line = node('div', '', 'sw-row');
        line.append(...items);
        content.append(line);
        return line;
    }
    function openModule(route) {
        panel.close();
        window.loadModule(route);
    }

    // Only save sidebar destinations. Never persist record links, free-text searches or tokens.
    function navigation() {
        const pages = new Map();
        document.querySelectorAll('.sidebar-nav a[data-module]').forEach(link => {
            const route = link.dataset.module;
            if (!/^[\w/-]+\.php(?:\?[\w=&-]+)?$/.test(route)) return;
            let label = (link.querySelector('.hide-menu') || link).textContent.trim();
            if (route === 'examination_dashboard.php') label = 'Examinations dashboard';
            if (route === 'academic_policies.php?workspace=overview') label = 'Academic policies dashboard';
            if (route === 'students.php?context=admission') label = 'Admission students';
            if (route === 'students.php?context=examination') label = 'Student registration';
            if (label) pages.set(route, label);
        });
        return pages;
    }
    function destination(module, pages) {
        const [file, query] = String(module).split('?');
        const params = new URLSearchParams(query);
        return [...pages.keys()].filter(route => {
            const [path, required] = route.split('?');
            return path === file && [...new URLSearchParams(required)].every(([k,v]) =>
                (params.get(k) ?? (k === 'context' ? 'academic' : '')) === v);
        }).sort((a,b) => b.length - a.length)[0];
    }
    function remember(module) {
        const route = destination(module, navigation());
        if (route) save('recent', [route, ...list('recent').filter(r => r !== route)].slice(0, 8));
        layout();
    }
    const filterKeys = new Set(('class section shift status session session_id technology technology_id program category rack ' +
        'book_source stock_status sort_by per_page sort order limit concession academic_record photo_status sbte_status ' +
        'admission_queue date start_date end_date from to date_from date_to subject department role type tab').split(' '));
    function filtered(route, query) {
        const [path, base] = route.split('?');
        const params = new URLSearchParams(base);
        for (const [key, value] of new URLSearchParams(query)) {
            if (filterKeys.has(key) && !params.has(key) && value && value.length <= 100) params.set(key, value);
        }
        return path + (params.size ? '?' + params : '');
    }
    function pagesView() {
        const pages = navigation();
        const current = destination(window.currentModule, pages);
        const pins = list('pins').filter(r => pages.has(r));
        let pin;
        if (current && !pins.includes(current)) {
            pin = action('Pin ' + pages.get(current), () => { save('pins', [current, ...pins]); render(); }, 'sw-primary');
            pin.prepend(icon('plus'));
        }
        heading('Favorites', 'star', pin);
        if (!pins.length) hint('Pin pages you use often for quick access.');
        pins.forEach(r => row(action(pages.get(r), () => openModule(r)), action('Unpin', () => {
            save('pins', pins.filter(x => x !== r)); render();
        })));
        heading('Saved views', 'bookmark');
        const views = list('views').filter(v => v && pages.has(v.route) && typeof v.query === 'string');
        if (current) {
            const target = filtered(current, window.currentModule.split('?')[1]);
            if (target !== current) {
                const name = node('input', '');
                name.placeholder = 'Name this view';
                name.setAttribute('aria-label', name.placeholder);
                name.maxLength = 50;
                const storeView = () => {
                    const title = name.value.trim();
                    if (!title) return name.focus();
                    const view = {title, route: current, query: target.split('?')[1]};
                    save('views', [view, ...views.filter(v => v.route !== current || v.title !== title)]);
                    render();
                };
                row(name, action('Save view', storeView, 'sw-primary'));
                name.onkeydown = e => { if (e.key === 'Enter') storeView(); };
            } else if (!views.length) hint('Apply supported filters on a page to save a view.');
        } else if (!views.length) hint('Your saved filters will appear here.');
        views.forEach(v => {
            const link = action(v.title, () => openModule(filtered(v.route, v.query)));
            link.append(node('small', pages.get(v.route)));
            row(link, action('Remove', () => { save('views', views.filter(x => x !== v)); render(); }));
        });
        const recent = [...new Set(list('recent'))].filter(r => pages.has(r));
        const clear = action('Clear', () => { save('recent', []); render(); });
        clear.setAttribute('aria-label', 'Clear recent pages');
        heading('Recent pages', 'history', recent.length ? clear : null);
        recent.forEach(r => {
            const link = action(pages.get(r), () => openModule(r), 'sw-recent');
            link.append(icon('chevron-right'));
            content.append(link);
        });
        if (!recent.length) hint('Pages you visit will appear here.');
    }

    let theme = values.get('theme') || 'light';
    function applyTheme() {
        const dark = theme === 'system' ? scheme.matches : theme === 'dark';
        document.documentElement.dataset.workspaceTheme = dark ? 'dark' : 'light';
        document.documentElement.dataset.bsTheme = dark ? 'dark' : 'light';
    }
    scheme.addEventListener('change', applyTheme);
    applyTheme();

    const widgets = [
        ['Favorites','star','pages','pins'], ['Recent pages','history','pages','recent'],
        ['Background tasks','activity','tasks'], ['Notifications','bell','alerts']
    ];
    function widgetCard([name, symbol, tool, source]) {
        const card = node('article','','sw-widget');
        const open = () => tools.querySelector('[data-tool="' + tool + '"]').click();
        const title = action(name,open);
        title.prepend(icon(symbol));
        title.append(icon('arrow-up-right'));
        card.append(title);
        if (source) {
            const pages = navigation();
            for (const route of list(source).filter(r => pages.has(r)).slice(0,4)) {
                card.append(action(pages.get(route), () => window.loadModule(route)));
            }
            if (card.children.length === 1) card.append(node('p',source === 'pins' ? 'Pin pages from My pages.' : 'No recent pages.'));
        } else {
            const read = new Set(list('read'));
            const items = feed?.[tool] || [];
            const priority = tool === 'tasks' ? active : item => !read.has(item.key);
            const sorted = [...items.filter(priority), ...items.filter(item => !priority(item))];
            for (const item of sorted.slice(0,3)) {
                const line = action(item.title,open);
                line.append(node('small', tool === 'tasks' ? item.status : priority(item) ? 'Unread' : 'Read'));
                card.append(line);
            }
            if (!items.length) card.append(node('p',failed ? 'Activity unavailable.' : !feed ? 'Loading…' : 'No recent ' + name.toLowerCase() + '.'));
        }
        return card;
    }
    function layout(edit = false) {
        const dashboard = document.querySelector('#module-content [data-dashboard-view]');
        if (!dashboard) {
            if (edit) hint('Open a dashboard to personalize its widgets.');
            return;
        }
        const key = 'cards.' + dashboard.dataset.dashboardView;
        const grid = dashboard.querySelector('.exec-home .metrics, .grid-4, .admission-kpi-grid, .library-dashboard-kpis, .fd-hero-grid');
        const charts = dashboard.querySelector('.exec-home > .grid');
        let shelf = dashboard.querySelector(':scope > .sw-widgets');
        if (!shelf) {
            shelf = node('section','','sw-widgets');
            shelf.setAttribute('aria-label','My widgets');
            const banner = dashboard.querySelector(':scope > .dashboard-banner');
            if (banner) banner.after(shelf);
            else dashboard.prepend(shelf);
        }
        const enabled = widgets.filter(([name]) => list(key).some(item => item.label === 'Widget: ' + name && !item.hidden));
        const next = enabled.map(widgetCard);
        if (next.length !== shelf.children.length || next.some((el,i) => el.textContent !== shelf.children[i].textContent)) {
            shelf.replaceChildren(...next);
        }
        if (grid) configureGroup(grid,key,'Dashboard cards','',edit);
        if (charts) configureGroup(charts,key,'Dashboard charts','Chart: ',edit);
        // Keep disabled widgets available in settings without mounting hidden content.
        configureGroup(shelf,key,'Workspace widgets','Widget: ',edit);
        if (edit) content.append(action('Reset dashboard', () => { save(key, []); render(); }));
    }
    function configureGroup(grid,key,title,prefix,edit) {
        const cards = [...grid.children].filter(el => el.matches('div, a, article, section'));
        const optional = prefix === 'Widget: ';
        const labels = optional ? widgets.map(([name])=>name) : cards.map(el => {
            if (prefix) return el.querySelector('h2')?.textContent.trim() || '';
            const label = el.querySelector('.kpi-label, .stat-label, .fd-hero-title, .exam-stage-name, .library-dashboard-kpi span');
            return (label?.textContent || [...el.childNodes].find(n => n.nodeType === 3 && n.textContent.trim())?.textContent || '').trim();
        });
        const belongs = item => item && labels.some(label => prefix + label === item.label);
        const stored = list(key).filter(belongs).map(item => ({...item,label:item.label.slice(prefix.length)}));
        const state = stored.concat(labels.filter(label => !stored.some(s => s.label === label)).map(label => ({label,hidden:optional})));
        if (!labels.length || labels.includes('') || new Set(labels).size !== labels.length || state.length !== labels.length) return;
        if (!prefix && state.every(s => s.hidden)) state[0].hidden = false;
        if (!optional) grid.classList.toggle('sw-hidden',state.every(s=>s.hidden));
        if (edit) heading(title);
        function update() {
            save(key, [...list(key).filter(s=>!belongs(s)), ...state.map(s=>({...s,label:prefix+s.label}))]);
            const top = content.scrollTop;
            render();
            content.scrollTop = top;
        }
        function move(from, to) {
            state.splice(to, 0, state.splice(from, 1)[0]);
            update();
        }
        let dragged;
        state.forEach((item, index) => {
            const card = optional ? cards.find(el=>el.firstChild.textContent === item.label) : cards[labels.indexOf(item.label)];
            if (card) {
                card.style.order = index;
                card.classList.toggle('sw-hidden', !!item.hidden);
                card.classList.toggle('sw-wide', !!item.wide);
            }
            if (!edit) return;
            const toggle = action(item.hidden ? (optional ? 'Add' : 'Show') : 'Hide', () => { item.hidden = !item.hidden; update(); });
            toggle.setAttribute('aria-label',toggle.textContent + ' ' + item.label);
            toggle.disabled = !prefix && !item.hidden && state.filter(s => !s.hidden).length === 1;
            const up = action('\u2191', () => move(index, index - 1));
            const down = action('\u2193', () => move(index, index + 1));
            up.disabled = index === 0;
            down.disabled = index === state.length - 1;
            up.setAttribute('aria-label', 'Move ' + item.label + ' up');
            down.setAttribute('aria-label', 'Move ' + item.label + ' down');
            const size = action(item.wide ? 'Normal' : 'Widen', () => { item.wide = !item.wide; update(); });
            size.setAttribute('aria-label',size.textContent + ' ' + item.label);
            const line = row(node('span', item.label), ...(!item.hidden ? [up, down, size] : []), toggle);
            line.draggable = true;
            line.ondragstart = () => { dragged = index; };
            line.ondragover = e => e.preventDefault();
            line.ondrop = e => { e.preventDefault(); if (Number.isInteger(dragged)) move(dragged, index); };
        });
    }
    function preferences() {
        heading('Appearance');
        const choices = node('div', '', 'sw-choices');
        for (const mode of ['light','dark','system']) {
            const choice = action(mode, () => { theme = mode; save('theme', theme); applyTheme(); render(); });
            choice.setAttribute('aria-pressed', String(mode === theme));
            choices.append(choice);
        }
        content.append(choices);
        heading('In-app notifications','bell');
        const topics = new Set(values.get('alertTopics') ?? ['notice','approvals']);
        const routes = navigation();
        for (const [key,label,route] of [
            ['notice','Announcements','announcements.php'],['approvals','Approval requests','my_approvals.php'],
            ['library','My library loans due soon or overdue','staff_library.php'],
            ['generated','Reports ready','scheduled_reports.php'],['failed','Report failures','scheduled_reports.php']
        ]) {
            if (!routes.has(route) && !topics.has(key)) continue;
            const toggle = action(topics.has(key)?'On':'Off', () => {
                if (topics.has(key)) topics.delete(key); else topics.add(key);
                toggle.textContent = topics.has(key)?'On':'Off';
                toggle.setAttribute('aria-checked',String(topics.has(key)));
                save('alertTopics',[...topics]);
            },'sw-topic');
            toggle.setAttribute('role','switch');
            toggle.setAttribute('aria-label',label);
            toggle.setAttribute('aria-checked',String(topics.has(key)));
            row(node('span',label),toggle);
        }
        hint('These settings only affect the notification bell and widget. Email notices are managed per schedule.');
        layout(true);
    }

    let feed, pending = false, failed = false, taskFilter = 'all';
    const active = task => ['queued','pending','processing','running','checking'].includes(task.status);
    function badges() {
        const read = new Set(list('read'));
        for (const [tool, count] of Object.entries({
            alerts: feed?.alerts.filter(a => !read.has(a.key)).length,
            tasks: feed?.tasks.filter(active).length
        })) {
            const badge = tools.querySelector('[data-tool="' + tool + '"] span');
            badge.hidden = !count;
            badge.textContent = count > 99 ? '99+' : count || '';
            badge.parentElement.setAttribute('aria-label', titles[tool] + (count ? ' (' + count + ')' : ''));
        }
    }
    async function refresh() {
        if (pending || document.hidden) return;
        pending = true;
        try {
            const response = await fetch(workspaceUrl(), {
                headers: headers(),
                cache:'no-store', signal: AbortSignal.timeout(15000)
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (!Array.isArray(data.alerts) || !Array.isArray(data.tasks)) throw new Error();
            if (data.preferences) {
                if (!initialized) {
                    for (const key of Object.keys(data.preferences)) pendingChanges.delete(key);
                    initialized = true;
                }
                receive(data.preferences);
                applyAccount();
                void flush();
            }
            feed = data;
            failed = false;
        } catch {
            failed = true;
            feed = null;
        } finally {
            pending = false;
            badges();
            layout();
            if (panel.open && ['alerts','tasks'].includes(section)) {
                const scroll = content.scrollTop;
                render();
                content.scrollTop = scroll;
            }
        }
    }
    function taskRow(item) {
        const type = item.direction || 'job';
        const title = item.title.replace(/^(Import|Export) · /i, '');
        const info = item.module ? action(title, () => openModule(item.module)) : node('div', title);
        info.className = 'sw-task-info';
        if (item.summary) info.append(node('small', item.summary));
        const date = new Date(String(item.detail).replace(' UTC','Z').replace(' ','T'));
        if (item.direction && Number.isFinite(date.getTime())) {
            const time = node('time', date.toLocaleString(undefined, {
                year:'numeric',month:'short',day:'numeric',hour:'numeric',minute:'2-digit'
            }));
            time.dateTime = date.toISOString();
            time.title = date.toLocaleString(undefined, {dateStyle:'medium', timeStyle:'long'});
            info.append(time);
        } else if (item.detail) info.append(node('small', item.detail));
        const badge = node('small', item.status, 'sw-state');
        badge.dataset.state = item.status;
        const symbol = icon(type === 'export' ? 'download' : type === 'import' ? 'upload' : 'activity');
        symbol.title = type;
        info.prepend(node('span', type, 'sw-kind'));
        row(symbol, info, badge).classList.add('sw-task');
    }
    function activity() {
        if (!feed) {
            hint(failed ? 'Unable to load activity. Check your connection or sign in again.' : 'Loading activity…');
            if (failed) content.append(action('Retry', refresh));
            return;
        }
        const alerts = section === 'alerts';
        const read = new Set(list('read'));
        let items = feed[section];
        if (!alerts) {
            const filters = node('div', '', 'sw-choices');
            filters.setAttribute('role', 'group');
            filters.setAttribute('aria-label', 'Task type');
            for (const type of ['all','import','export','jobs']) {
                const choice = action(type === 'import' || type === 'export' ? type + 's' : type,
                    () => { taskFilter = type; render(); content.scrollTop = 0; });
                choice.setAttribute('aria-pressed', String(taskFilter === type));
                filters.append(choice);
            }
            content.append(filters);
            if (navigation().has('scheduled_reports.php')) {
                const manage = action('Scheduled reports', () => openModule('scheduled_reports.php'));
                manage.prepend(icon('calendar'));
                content.append(manage);
            }
            if (taskFilter !== 'all') items = items.filter(item => (item.direction || 'jobs') === taskFilter);
            if (taskFilter === 'all') items = [...items.filter(active), ...items.filter(item => !active(item))];
        }
        if (!items.length) {
            if (!alerts) content.append(icon('inbox'));
            hint(alerts ? 'No notifications yet.' : 'No recent tasks in this view.');
        }
        if (alerts && items.some(a => !read.has(a.key))) {
            content.append(action('Mark all as read', () => {
                save('read', [...new Set([...read,...items.map(a => a.key)])].slice(-600)); badges(); render();
            }));
        }
        for (const item of items) {
            if (!alerts) { taskRow(item); continue; }
            if (!item.module) { row(node('span',item.title), node('small',item.detail)); continue; }
            const link = action(item.title, () => {
                read.add(item.key); save('read', [...read].slice(-600)); badges();
                openModule(item.module);
            });
            link.append(node('small', item.detail));
            if (!read.has(item.key)) link.classList.add('sw-unread');
            row(link);
        }
        footer.textContent = alerts ? 'Updates every minute while this tab is visible.' :
            items.some(item => item.status === 'requested') ? 'Print requested · PDF save unconfirmed' :
            'Latest 100 transfers and background jobs';
    }
    function render() {
        const restoreFilter = section === 'tasks' && document.activeElement?.closest('#staff-workspace .sw-choices');
        panel.dataset.section = section;
        content.replaceChildren();
        footer.textContent = ['tasks','alerts'].includes(section) ? '' : status();
        const title = panel.querySelector('h2');
        title.textContent = titles[section];
        if (section === 'pages' || section === 'tasks') title.prepend(icon(section === 'pages' ? 'star' : 'activity'));
        if (section === 'pages') pagesView();
        else if (section === 'preferences') preferences();
        else activity();
        if (restoreFilter) content.querySelector('[aria-pressed=true]')?.focus({preventScroll:true});

    }
    tools.addEventListener('click', e => {
        const button = e.target.closest('[data-tool]');
        if (!button) return;
        section = button.dataset.tool;
        render();
        panel.showModal();
        if (section === 'tasks') refresh();
        content.scrollTop = 0;
    });
    panel.querySelector('.sw-close').onclick = () => panel.close();
    panel.addEventListener('click', e => {
        const rect = panel.getBoundingClientRect();
        if (e.target === panel && (e.x < rect.left || e.x > rect.right || e.y < rect.top || e.y > rect.bottom)) panel.close();
    });
    window.addEventListener('scholaraims:module-loaded', e => remember(e.detail.module));
    if (window.currentModule && document.querySelector('#module-content > :not([role=status])')) remember(window.currentModule);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refresh();
    });
    refresh();
    window.addEventListener('online', refresh);
    window.addEventListener('staff-transfer-recorded', refresh);
    setInterval(refresh, 60000);
})();
