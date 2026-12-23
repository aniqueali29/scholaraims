// Scope all controls to one editor. Add Staff and Manage Access share a document.
window.initPermissionEditor = function (host, onSelection) {
    const form = host.querySelector('[data-permission-editor]');
    if (!form) return;
    const search = form.querySelector('.access-search-input');
    const sections = [...form.querySelectorAll('.access-list section')];
    const buttons = [...form.querySelectorAll('[data-area]')];
    const selector = form.querySelector('[data-permission-section]');
    const boxes = [...form.querySelectorAll('.access-perm')];
    const initial = boxes.map(box => box.checked);
    const identity = boxes.find(box => box.value === 'student_identity_edit');
    const identitySettings = form.querySelector('[data-identity-settings]');
    let active = 0;
    function updateCounts() {
        if (identitySettings && identity) {
            form.querySelector('[data-identity-status]').textContent = identity.checked
                ? 'Student identity editing enabled.'
                : 'To save student details, enable';
        }
        const count = el => el.querySelectorAll('.access-perm:checked').length + '/' + el.querySelectorAll('.access-perm').length;
        sections.forEach((section, i) => {
            buttons[i].querySelector('small').textContent = count(section);
            section.querySelector('.access-section-toggle').textContent =
                section.querySelector('.access-perm:not(:checked)') ? 'Select section' : 'Clear section';
        });
        const dirty = boxes.some((box, i) => box.checked !== initial[i]);
        const summary = count(form).replace('/', ' of ') + ' permissions selected';
        const counter = host.querySelector('[data-permission-count]');
        if (counter) counter.textContent = summary;
        onSelection?.(summary, dirty, boxes.some(box => box.checked));
    }
    function display() {
        const query = search.value.trim().toLowerCase();
        let found = false;
        sections.forEach((section, i) => {
            const area = section.querySelector('h6').textContent.toLowerCase();
            section.querySelector('.access-section-toggle').hidden = !!query;
            let visible = false;
            section.querySelectorAll('.access-page').forEach(page => {
                page.hidden = !!query && !area.includes(query) && !page.textContent.toLowerCase().includes(query)
                    && ![...page.querySelectorAll('label')].some(label => label.title.toLowerCase().includes(query));
                visible ||= !page.hidden;
            });
            section.hidden = !visible || (!query && i !== active);
            found ||= !section.hidden;
            buttons[i].setAttribute('aria-pressed', String(!query && i === active));
        });
        form.querySelector('[data-permission-empty]').hidden = found;
        form.querySelector('.access-list').scrollTop = 0;
        selector.value = query ? '' : String(active);
        form.querySelectorAll('[data-permission-bulk]').forEach(btn => btn.disabled = !!query);
    }
    function choose(i) {
        active = i;
        search.value = '';
        display();
    }
    buttons.forEach((button, i) => button.onclick = () => choose(i));
    if (identitySettings && identity) {
        identitySettings.onclick = () => {
            choose(sections.indexOf(identity.closest('section')));
            identity.focus();
        };
    }
    sections.forEach(section => {
        section.querySelector('.access-section-toggle').onclick = () => {
            const checked = !!section.querySelector('.access-perm:not(:checked)');
            section.querySelectorAll('.access-perm').forEach(box => box.checked = checked);
            updateCounts();
        };
    });
    selector.onchange = () => choose(Number(selector.value));
    search.oninput = display;
    search.onkeydown = e => { if (e.key === 'Enter') e.preventDefault(); };
    form.onchange = updateCounts;
    form.querySelectorAll('[data-permission-bulk]').forEach(button => {
        button.onclick = () => {
            boxes.forEach(box => box.checked = button.dataset.checked === '1');
            updateCounts();
        };
    });
    form.querySelector('nav').scrollTop = 0;
    choose(0);
    updateCounts();
};
