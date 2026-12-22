<?php
/**
 * Staff Library - Tabs Partial
 */
?>
<!-- Navigation Tabs -->
<div class="lib-personal-tabs">
    <button class="btn library-nav-tab active" id="tabBooksBtn" aria-pressed="true" aria-controls="libraryBooksSection">
        <i class="fa-solid fa-book-open me-2"></i> Catalog
    </button>
    <button class="btn library-nav-tab" id="tabHistoryBtn" aria-pressed="false" aria-controls="libraryHistorySection">
        <i class="fa-solid fa-clock-rotate-left me-2"></i> My loans (<?php echo $total_borrowed; ?>)
    </button>
</div>
