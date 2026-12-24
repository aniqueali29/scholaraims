(() => {
    // Older modules load their own palettes after the shell. Derive screen-only
    // overrides from local styles, keeping print rules and original CSS intact.
    const root = document.documentElement;
    const nonce = document.currentScript.nonce;
    const adapted = new Map();
    const rgb = /rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/g;
    const isDark = () => root.dataset.workspaceTheme === 'dark';
    const literal = /#[\da-f]{3,8}\b|(?<![\w-])(?:white|black)\b/gi;
    function normalize(token) {
        let hex = token.toLowerCase();
        if (hex === 'white') hex = '#ffffff';
        if (hex === 'black') hex = '#000000';
        hex = hex.slice(1);
        if (hex.length < 5) hex = [...hex].map(c => c+c).join('');
        if (![6,8].includes(hex.length)) return token;
        const [r,g,b,a=255] = hex.match(/../g).map(c => parseInt(c,16));
        return 'rgba(' + [r,g,b,a/255].join(',') + ')';
    }

    function tint(property, value) {
        const foreground = property === 'color' || property === '-webkit-text-fill-color';
        const border = property.startsWith('border') || property === 'outline-color';
        if (!foreground && !border && !['background-color','background-image','box-shadow'].includes(property)) return value;
        if (value.includes('url(')) return value;
        let changed = false;
        const result = value.replace(literal,normalize).replace(rgb, (original, red, green, blue, alpha) => {
            const channels = [+red,+green,+blue];
            const low = Math.min(...channels), high = Math.max(...channels);
            const light = .213*red + .715*green + .072*blue;
            if (+alpha === 0) return original;
            let target;
            if (foreground && light < 155) {
                target = high-low > 65 ? [159,174,191] : light < 82 ? [224,233,248] : [170,188,214];
            } else if (border && light > 175) target = [52,69,95];
            else if (!foreground && light > 179 && low > 125) {
                target = light > 250 ? [22,34,55] : [31,48,73];
            } else return original;
            changed = true;
            const scale = high-low > 65 ? .55 : .3;
            const result = target.map((base,i)=>Math.min(255,Math.max(0,Math.round(base + (channels[i]-low)*scale))));
            return 'rgba(' + result.join(',') + ',' + (alpha ?? 1) + ')';
        });
        return changed ? result : value;
    }

    function declarations(style) {
        const changes = [];
        for (const name of style) {
            const raw = style.getPropertyValue(name);
            if (!raw || !/rgb|#|white|black/i.test(raw)) continue;
            let role = name;
            if (name.startsWith('--')) {
                if (/(?:^|-)(border|line|edge|divider)(-|$)/.test(name)) role = 'border-color';
                else if (/(?:^|-)(bg|background|surface|paper|panel|canvas|subtle|soft|tint|inset|light)(-|$)/.test(name)) role = 'background-color';
                else if (/(?:^|-)(text|ink|fg|muted|heading|label|caption|title|secondary-text|subtext)(-|$)/.test(name)) role = 'color';
                else continue;
            }
            const next = tint(role, raw);
            if (next !== raw) changes.push(name + ':' + next + (style.getPropertyPriority(name) ? '!important' : ''));
        }
        return changes.join(';');
    }

    function collect(rules) {
        const css = [];
        for (const rule of rules) {
            if (rule instanceof CSSStyleRule) {
                if (/print-sheet|print-page|document-canvas|id-card-canvas|qr-code|\.sw-|#staff-workspace/.test(rule.selectorText)) continue;
                const props = declarations(rule.style);
                const children = rule.cssRules?.length ? collect(rule.cssRules) : '';
                if (props || children) css.push(rule.selectorText + '{' + props + ';' + children + '}');
            } else if (rule instanceof CSSMediaRule || rule instanceof CSSSupportsRule ||
                (window.CSSContainerRule && rule instanceof CSSContainerRule)) {
                const inner = collect(rule.cssRules);
                if (inner) css.push(rule.cssText.split('{')[0] + '{' + inner + '}');
            }
        }
        return css.join('\n');
    }

    function adapt(owner) {
        if (!owner.sheet || adapted.has(owner) || owner.hasAttribute('data-sw-palette') ||
            owner.media === 'print' || owner.disabled) return;
        if (owner.href) {
            const url = new URL(owner.href);
            if (url.origin !== location.origin || !url.pathname.includes('/assets/css/') ||
                /\/(staff_workspace|print_\w+|id_card_print)\.css$/.test(url.pathname)) return;
        }
        let css;
        try { css = collect(owner.sheet.cssRules); } catch { return; }
        const extra = document.createElement('style');
        extra.dataset.swPalette = '';
        extra.nonce = nonce;
        extra.media = 'screen';
        extra.textContent = css;
        adapted.set(owner,extra);
        owner.after(extra);
    }

    // Keep print media and design surfaces in their original palette.
    let registeredChart;
    function registerCharts() {
        // Asynchronous dashboards can create their graphs after module-loaded.
        if (!window.Chart?.register || registeredChart === window.Chart) return;
        registeredChart = window.Chart;
        registeredChart.register({id:'staffPalette',afterInit(chart) {
            if (isDark() && chart.canvas?.closest?.('#module-content')) update();
        }});
    }
    function charts() {
        registerCharts();
        for (const chart of Object.values(window.Chart?.instances || {})) {
            if (!chart.canvas?.closest?.('#module-content') || !chart.config?.options) continue;
            const dark = isDark() && !matchMedia('print').matches;
            if (!!chart.$staffColors === dark) continue;
            // Chart.js rebuilds option resolvers on update. Restore the current config by path.
            const originals = chart.$staffColors || new Map();
            const tint = (path, color) => {
                const obj = path.reduce((node,key)=>node?.[key], chart.config.options);
                if (!obj || typeof obj !== 'object') return;
                const key = JSON.stringify(path);
                if (dark) {
                    originals.set(key,obj.color);
                    obj.color = color;
                } else if (originals.has(key)) {
                    if (originals.get(key) === undefined) delete obj.color;
                    else obj.color = originals.get(key);
                }
            };
            for (const id of Object.keys(chart.config.options.scales || {})) {
                tint(['scales',id,'ticks'],'#bdcce5');
                tint(['scales',id,'grid'],'rgba(170,192,224,0.14)');
            }
            tint(['plugins','legend','labels'],'#bdcce5');
            chart.$staffColors = dark ? originals : null;
            chart.update('none');
        }
    }
    let frame;
    function update() {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
            for (const [owner,extra] of adapted) {
                if (!owner.isConnected || !isDark()) {
                    extra.remove();
                    adapted.delete(owner);
                }
            }
            if (!isDark()) { charts(); return; }
            document.querySelectorAll('link[rel="stylesheet"],style:not([data-sw-palette])').forEach(adapt);
            charts();
        });
    }
    new MutationObserver(update).observe(root,{attributes:true,attributeFilter:['data-workspace-theme']});
    // A module can inject its stylesheet after the navigation event.
    new MutationObserver(records => {
        if (!isDark()) return;
        for (const record of records) {
            for (const node of record.removedNodes) {
                if (!adapted.has(node)) continue;
                adapted.get(node).remove();
                adapted.delete(node);
            }
            if (record.target.matches?.('style:not([data-sw-palette])')) {
                adapted.get(record.target)?.remove();
                adapted.delete(record.target);
                adapt(record.target);
            }
            for (const node of record.addedNodes) {
                if (node.matches?.('style:not([data-sw-palette])')) adapt(node);
            }
        }
    }).observe(document.head,{childList:true,subtree:true});
    document.addEventListener('load', e => {
        if (e.target.tagName === 'SCRIPT') registerCharts();
        if (isDark() && e.target.matches?.('link[rel="stylesheet"]')) {
            adapt(e.target);
            update();
        }
    },true);
    window.addEventListener('scholaraims:module-loaded',update);
    document.addEventListener('shown.bs.modal',update);
    document.addEventListener('shown.bs.tab',update);
    matchMedia('print').addEventListener('change',update);
    registerCharts();
    if (isDark()) document.querySelectorAll('link[rel="stylesheet"],style:not([data-sw-palette])').forEach(adapt);
    update();
})();
