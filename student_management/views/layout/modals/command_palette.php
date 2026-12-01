<!-- Global Command Palette Modal -->
<div class="search-modal-overlay" id="searchOverlay">
  <div class="search-modal">
    <div class="search-header">
      <i class="ti ti-search search-input-icon"></i>
      <div class="position-relative flex-grow-1 d-flex align-items-center me-2">
        <input type="text" id="globalSearchInput" class="search-input"
          placeholder="Search pages, page content, students, staff, or invoices..." autocomplete="off" style="padding-right: 28px !important;">
        <button type="button" id="globalSearchClearBtn" class="btn-search-clear" style="display: none; position: absolute; right: 4px; top: 50%; transform: translateY(-50%); width: 22px; height: 22px; border-radius: 50%; background: #e2e8f0; color: #64748b; border: none; align-items: center; justify-content: center; cursor: pointer; padding: 0; transition: all 0.2s; z-index: 10;" aria-label="Clear search">
          <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
        </button>
      </div>
      <div class="d-flex gap-1 align-items-center">
        <span class="kbd-hint js-toggle-search-modal" style="cursor: pointer;">ESC</span>
      </div>
    </div>
    <div class="search-results" id="searchResults">
      <div class="p-4 text-center text-muted">
        <i class="ti ti-keyboard mb-2 sa-empty-search-icon"></i>
        <p class="mb-0">Type something to search...</p>
      </div>
    </div>
    <div class="search-footer">
      <span><span class="kbd-hint">↑↓</span> Navigate</span>
      <span><span class="kbd-hint">ENTER</span> Select</span>
      <span><span class="kbd-hint js-toggle-search-modal">ESC</span> Close</span>
    </div>
  </div>
</div>
