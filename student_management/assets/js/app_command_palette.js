/**
 * ScholarAIMS Command Palette & Global Search Controller
 * Handles Ctrl+K modal, quick navigation, and submitted async searches.
 */
(function () {
  // Teardown previous listeners for Command Palette
  $(document).off('.appCommandPalette');

  let selectedIdx = -1;
  let lastSearchQuery = '';
  let contentTargets = new Map();

  function escapeHtml(text) {
    return String(text ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function escapeRegExp(text) {
    return String(text).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  }

  function safeIconClass(text) {
    const classes = String(text || '').split(/\s+/).filter(c => /^(ti|ti-[a-z0-9-]+|fa[srb]?)$/.test(c));
    return classes.length ? classes.join(' ') : 'ti ti-search';
  }

  function getNavigationResults(query, limit = 12) {
    const needle = String(query || '').toLowerCase();
    const seen = new Set();

    return Array.from(document.querySelectorAll('.left-sidebar a.sidebar-link[data-module], .sidebar-footer a[data-module]'))
      .map(link => {
        const url = String(link.dataset.module || '').trim();
        const title = String(link.querySelector('.hide-menu')?.textContent || link.textContent || '').replace(/\s+/g, ' ').trim();
        const submenu = link.closest('ul.first-level');
        const group = String(submenu?.closest('.sidebar-item')?.querySelector('a.has-arrow .hide-menu')?.textContent || '').replace(/\s+/g, ' ').trim();
        const haystack = `${title} ${group} ${url.replace(/[_.?=&/-]+/g, ' ')}`.toLowerCase();
        return { url, title, group, haystack, icon: link.querySelector('i')?.className || 'ti ti-file' };
      })
      .filter(item => item.url && item.title && !item.url.startsWith('javascript:') && !seen.has(item.url) && (seen.add(item.url), !needle || item.haystack.includes(needle)))
      .sort((a, b) => Number(!a.title.toLowerCase().startsWith(needle)) - Number(!b.title.toLowerCase().startsWith(needle)))
      .slice(0, limit)
      .map(item => ({
        type: 'page',
        title: item.title,
        meta: item.group ? `${item.group} · Page` : 'Page',
        url: item.url,
        icon: item.icon
      }));
  }

  function getCurrentPageResults(query, limit = 8) {
    const root = document.getElementById('module-content');
    const needle = String(query || '').toLowerCase();
    const results = [];
    const seenText = new Set();
    contentTargets = new Map();
    if (!root || !needle) return results;

    const pageSearch = Array.from(root.querySelectorAll('input[type="search"], input[placeholder*="search" i]'))
      .find(input => input.offsetParent !== null && !input.disabled && !input.readOnly);
    if (pageSearch) {
      const key = 'page-filter';
      contentTargets.set(key, { element: pageSearch, query, filter: true });
      results.push({
        type: 'filter',
        title: `Filter this page for “${query}”`,
        meta: pageSearch.placeholder || 'Use this page’s own search',
        target: key,
        icon: 'ti ti-filter-search'
      });
    }

    const selectors = [
      '[data-search]', '[data-search-text]', '[data-search-content]',
      'tbody tr', '.list-group-item', '.card', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'label', '.alert'
    ];
    const candidates = selectors.flatMap(selector => Array.from(root.querySelectorAll(selector)));
    const textWalker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    let textNode;
    while ((textNode = textWalker.nextNode())) {
      const parent = textNode.parentElement;
      const text = String(textNode.nodeValue || '').replace(/\s+/g, ' ').trim();
      if (!parent || !text || ['SCRIPT', 'STYLE', 'NOSCRIPT', 'OPTION'].includes(parent.tagName)) continue;
      const target = parent.closest('tr, [data-search], [data-search-text], [data-search-content], .list-group-item, .card, h1, h2, h3, h4, h5, h6, label, button, a, p, [role="heading"]') || parent;
      if (target.getClientRects().length && !target.closest('[hidden], [aria-hidden="true"], .d-none, .tab-pane:not(.active), .modal:not(.show)')) {
        candidates.push(target);
      }
    }

    for (const element of [...new Set(candidates)]) {
      if (results.length >= limit + (pageSearch ? 1 : 0) || !element.getClientRects().length) continue;
      const text = String(element.dataset.search || element.dataset.searchText || element.dataset.searchContent || element.innerText || element.textContent || '').replace(/\s+/g, ' ').trim();
      const normalized = text.toLowerCase();
      if (!text || text.length > 1500 || !normalized.includes(needle) || seenText.has(normalized)) continue;

      seenText.add(normalized);
      const heading = element.matches('tr')
        ? element.querySelector('th, td')
        : element.querySelector('.card-title, .list-group-item-heading, h1, h2, h3, h4');
      const title = String(heading?.textContent || text).replace(/\s+/g, ' ').trim().slice(0, 100);
      const key = `content-${contentTargets.size}`;
      contentTargets.set(key, { element, query, filter: false });
      results.push({
        type: 'this page',
        title,
        meta: text === title ? 'Matching content on this page' : text.slice(0, 160),
        target: key,
        icon: element.matches('tr') ? 'ti ti-table-row' : 'ti ti-focus-2'
      });
    }

    return results;
  }

  function renderResults(items, query) {
    if (!items.length) {
      $('#searchResults').html('<div class="p-4 text-center text-muted"><p class="mb-0">No results found.</p></div>');
      selectedIdx = -1;
      return;
    }

    const qRegex = query ? new RegExp(`(${escapeRegExp(query)})`, 'gi') : null;
    const html = items.map((item, index) => {
      const title = escapeHtml(item.title || '').replace(qRegex || /$^/, '<span class="text-primary fw-bold">$1</span>');
      const meta = escapeHtml(item.meta || '').replace(qRegex || /$^/, '<span class="text-primary">$1</span>');
      return `
        <div class="search-item js-search-result" data-index="${index}" data-url="${escapeHtml(item.url || '')}" data-target="${escapeHtml(item.target || '')}">
          <div class="search-item-icon"><i class="${safeIconClass(item.icon)}"></i></div>
          <div class="search-item-content"><span class="search-item-title">${title}</span><span class="search-item-meta">${meta}</span></div>
          <span class="search-item-type">${escapeHtml(item.type || 'result')}</span>
        </div>`;
    }).join('');
    $('#searchResults').html(html);
    selectedIdx = -1;
  }

  function renderDefaultQuickNav() {
    const items = getNavigationResults('', 5);
    renderResults(items, '');
    $('#searchResults').prepend('<div class="px-3 py-2 text-muted small fw-bold text-uppercase border-bottom">Quick Navigation</div>');
  }

  function toggleSearchModal() {
    const overlay = $('#searchOverlay');

    if (!overlay.is(':visible')) {
      overlay.addClass('is-open');
      $('#globalSearchInput').val('').focus();
      $('#globalSearchClearBtn').hide();
      lastSearchQuery = '';
      renderDefaultQuickNav();
    } else {
      overlay.removeClass('is-open');
    }
  }

  // Expose globally
  window.toggleSearchModal = toggleSearchModal;

  function updateActiveItem() {
    $('.search-item').removeClass('active');
    const item = $(`.search-item[data-index="${selectedIdx}"]`);
    if (item.length) {
      item.addClass('active');
      if (item[0]) {
        item[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      }
    }
  }

  function handleSearchResult(item) {
    const url = item?.dataset?.url || '';
    const targetKey = item?.dataset?.target || '';
    toggleSearchModal();
    if (targetKey && contentTargets.has(targetKey)) {
      const target = contentTargets.get(targetKey);
      if (target.filter) {
        target.element.value = target.query;
        target.element.dispatchEvent(new Event('input', { bubbles: true }));
        target.element.dispatchEvent(new Event('change', { bubbles: true }));
        target.element.focus();
      } else {
        target.element.scrollIntoView({ block: 'center', behavior: 'smooth' });
        target.element.classList.remove('sa-global-search-hit');
        requestAnimationFrame(() => target.element.classList.add('sa-global-search-hit'));
        window.setTimeout(() => target.element.classList.remove('sa-global-search-hit'), 2800);
      }
      return;
    }
    if (!url) return;
    if (typeof window.loadModule === 'function') {
      window.loadModule(url);
    } else if (typeof loadModule === 'function') {
      loadModule(url);
    }
  }

  // Keyboard shortcut Ctrl+K / Cmd+K & Escape
  $(document).on('keydown.appCommandPalette', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
      e.preventDefault();
      toggleSearchModal();
    }
    if (e.key === 'Escape' && $('#searchOverlay').is(':visible')) {
      toggleSearchModal();
    }
  });

  // Clear button handler
  $(document).on('click.appCommandPalette', '#globalSearchClearBtn', function (e) {
    e.preventDefault();
    e.stopPropagation();
    $('#globalSearchInput').val('').focus();
    $(this).hide();
    lastSearchQuery = '';
    renderDefaultQuickNav();
  });

  function runGlobalSearch() {
    const q = $('#globalSearchInput').val().trim();
    if (q.length < 2) {
      $('#searchResults').html('<div class="p-4 text-center text-muted"><p class="mb-0">Enter at least 2 characters, then press Enter.</p></div>');
      return;
    }

    lastSearchQuery = q;
    const localResults = [
      ...getNavigationResults(q),
      ...getCurrentPageResults(q)
    ];
    const resultsElement = document.getElementById('searchResults');
    if (localResults.length) renderResults(localResults, q);
    else if (resultsElement && window.SAOperationalLoaders) window.SAOperationalLoaders.showCommandPaletteSearch(resultsElement);
    else if (resultsElement && window.SASkeleton) window.SASkeleton.replace(resultsElement, 'lookup', 'Searching ScholarAIMS');

    fetch(`../api/global_search.php?q=${encodeURIComponent(q)}`)
      .then(r => r.json())
      .then(data => {
        if ($('#globalSearchInput').val().trim() !== q) return;
        if (resultsElement && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(resultsElement);
        else if (resultsElement && window.SASkeleton) window.SASkeleton.hide(resultsElement);
        const remoteResults = Array.isArray(data) ? data : [];
        const seen = new Set();
        const combined = [...localResults, ...remoteResults].filter(item => {
          const key = `${item.url || ''}|${item.target || ''}|${item.title || ''}`.toLowerCase();
          if (seen.has(key)) return false;
          seen.add(key);
          return true;
        });
        renderResults(combined, q);
      })
      .catch(err => {
        console.error('Global search error:', err);
        if (resultsElement && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(resultsElement);
        else if (resultsElement && window.SASkeleton) window.SASkeleton.hide(resultsElement);
        if (!localResults.length) $('#searchResults').html('<div class="p-4 text-center text-danger"><p class="mb-0">Error fetching search results.</p></div>');
      });
  }

  // Typing only updates controls; Enter executes the search.
  $(document).on('input.appCommandPalette', '#globalSearchInput', function () {
    const q = $(this).val().trim();
    selectedIdx = -1;

    if (q.length > 0) {
      $('#globalSearchClearBtn').css('display', 'inline-flex');
    } else {
      $('#globalSearchClearBtn').hide();
    }

    if (q.length === 0) {
      renderDefaultQuickNav();
      return;
    }
    $('#searchResults').html('<div class="p-4 text-center text-muted"><p class="mb-0">Press Enter to search.</p></div>');
  });

  // Keyboard navigation within results
  $(document).on('keydown.appCommandPalette', '#globalSearchInput', function (e) {
    const items = $('.search-item');

    if (e.key === 'ArrowDown' && items.length > 0) {
      e.preventDefault();
      selectedIdx = (selectedIdx + 1) % items.length;
      updateActiveItem();
    } else if (e.key === 'ArrowUp' && items.length > 0) {
      e.preventDefault();
      selectedIdx = (selectedIdx - 1 + items.length) % items.length;
      updateActiveItem();
    } else if (e.key === 'Enter') {
      e.preventDefault();
      const currentQuery = $(this).val().trim();
      if (selectedIdx > -1 && currentQuery === lastSearchQuery) {
        handleSearchResult(items[selectedIdx]);
      } else {
        runGlobalSearch();
      }
    }
  });

  // Click on search overlay backdrop or search results
  $(document).on('click.appCommandPalette', '#searchOverlay', function (e) {
    if (e.target === this) {
      toggleSearchModal();
      return;
    }

    const item = e.target.closest('.js-search-result');
    if (item) {
      handleSearchResult(item);
    }
  });
})();
