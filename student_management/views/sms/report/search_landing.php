<div class="sa-module-page comm-page sms-report-container">
    <section class="comm-lookup" aria-labelledby="recipientTitle">
        <header>
            <?php include __DIR__ . '/messages_icon.php'; ?>
            <h2 id="recipientTitle">Communication logs</h2>
            <p>Find a student or staff member to review their SMS and WhatsApp history.</p>
        </header>
        <label class="visually-hidden" for="reportRecipientSearch">Find a recipient by name, roll number or phone</label>
        <div class="comm-search-row">
            <div class="position-relative d-flex align-items-center">
                <i class="ti ti-search comm-search-icon"></i>
                <input type="search" id="reportRecipientSearch" class="form-control-saas search-input-clearable" placeholder="Name, roll number or phone" autocomplete="off" aria-describedby="recipientHint" value="<?= htmlspecialchars($searchQuery, ENT_QUOTES) ?>">
                <button type="button" class="btn-search-clear" style="display:none" aria-label="Clear search"><i class="ti ti-x"></i></button>
            </div>
            <button type="button" class="comm-primary" id="reportSearchButton">Search</button>
        </div>
        <p class="comm-hint" id="recipientHint">Enter at least two characters to search.</p>
        <div id="reportSearchSuggestions" aria-live="polite"></div>
    </section>
</div>
