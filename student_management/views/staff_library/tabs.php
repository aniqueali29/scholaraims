<?php
/**
 * Staff Library - Tabs Partial
 */
?>
<!-- Navigation Tabs -->
<div class="d-flex gap-2 mb-4">
    <button class="btn library-nav-tab active" id="tabBooksBtn">
        <i class="fa-solid fa-book-open me-2"></i> Browse Catalog Inventory
    </button>
    <button class="btn library-nav-tab" id="tabHistoryBtn">
        <i class="fa-solid fa-clock-rotate-left me-2"></i> My Loan Logs (<?php echo $total_borrowed; ?>)
    </button>
</div>
