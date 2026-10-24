/**
 * ScholarAIMS Command Palette & Global Search Controller
 * Handles Ctrl+K modal, quick navigation, and submitted async searches.
 */
(function () {
  // Teardown previous listeners for Command Palette
  $(document).off('.appCommandPalette');

  let selectedIdx = -1;
  let lastSearchQuery = '';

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

  function renderDefaultQuickNav() {
    const quickNav = `
      <div class="px-3 py-2 text-muted small fw-bold text-uppercase border-bottom">Quick Navigation</div>
      <div class="search-item js-search-result" data-url="dashboard_home.php"><div class="search-item-icon"><i class="ti ti-layout-dashboard"></i></div><div class="search-item-content"><span class="search-item-title">Dashboard</span><span class="search-item-meta">Main Overview</span></div></div>
      <div class="search-item js-search-result" data-url="students.php"><div class="search-item-icon"><i class="ti ti-users"></i></div><div class="search-item-content"><span class="search-item-title">Students</span><span class="search-item-meta">Manage Records</span></div></div>
      <div class="search-item js-search-result" data-url="fees.php"><div class="search-item-icon"><i class="ti ti-cash"></i></div><div class="search-item-content"><span class="search-item-title">Finance & Fees</span><span class="search-item-meta">Challans & Billing</span></div></div>
      <div class="search-item js-search-result" data-url="settings/module_management.php"><div class="search-item-icon"><i class="ti ti-settings-automation"></i></div><div class="search-item-content"><span class="search-item-title">Settings</span><span class="search-item-meta">Customize Portal</span></div></div>
    `;
    $('#searchResults').html(quickNav);
    selectedIdx = -1;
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

  function handleSearchResult(url) {
    toggleSearchModal();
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
    const resultsElement = document.getElementById('searchResults');
    if (resultsElement && window.SAOperationalLoaders) window.SAOperationalLoaders.showCommandPaletteSearch(resultsElement);
    else if (resultsElement && window.SASkeleton) window.SASkeleton.replace(resultsElement, 'lookup', 'Searching ScholarAIMS');

    fetch(`../api/global_search.php?q=${encodeURIComponent(q)}`)
      .then(r => r.json())
      .then(data => {
        if (resultsElement && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(resultsElement);
        else if (resultsElement && window.SASkeleton) window.SASkeleton.hide(resultsElement);
        if (!data || data.length === 0) {
          $('#searchResults').html('<div class="p-4 text-center text-muted"><p class="mb-0">No results found.</p></div>');
          return;
        }

        let html = '';
        const qRegex = new RegExp(`(${escapeRegExp(q)})`, 'gi');
        data.forEach((item, index) => {
          const hTitle = escapeHtml(item.title).replace(qRegex, '<span class="text-primary fw-bold">$1</span>');
          const hMeta = escapeHtml(item.meta).replace(qRegex, '<span class="text-primary">$1</span>');
          html += `
            <div class="search-item js-search-result" data-index="${index}" data-url="${escapeHtml(item.url)}">
                <div class="search-item-icon"><i class="${safeIconClass(item.icon)}"></i></div>
                <div class="search-item-content"><span class="search-item-title">${hTitle}</span><span class="search-item-meta">${hMeta}</span></div>
                <span class="search-item-type">${escapeHtml(item.type)}</span>
            </div>`;
        });
        $('#searchResults').html(html);
        selectedIdx = -1;
      })
      .catch(err => {
        console.error('Global search error:', err);
        if (resultsElement && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(resultsElement);
        else if (resultsElement && window.SASkeleton) window.SASkeleton.hide(resultsElement);
        $('#searchResults').html('<div class="p-4 text-center text-danger"><p class="mb-0">Error fetching search results.</p></div>');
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
        const item = $(items[selectedIdx]);
        const url = item.data('url') || '';
        if (url) {
          handleSearchResult(url);
        }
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
      handleSearchResult(item.dataset.url || $(item).data('url'));
    }
  });
})();
