<?php
/**
 * View Partial: Communication Logs Search Landing Page
 * 
 * Variables expected:
 * - $searchQuery: string
 */
?>
<div class="container-fluid px-4" style="padding-top: 48px; padding-bottom: 200px;">
    <div class="row justify-content-center">
        <div class="col-lg-6 col-xl-5">
            <!-- Header -->
            <div class="text-center mb-5">
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width:72px;height:72px;background:linear-gradient(135deg,#6366f1,#4f46e5);">
                    <i class="ti ti-brand-hipchat text-white" style="font-size:2rem;"></i>
                </div>
                <h2 class="fw-800 mb-1" style="color:#0f172a;letter-spacing:-0.03em;">Communication History</h2>
                <p class="text-muted fw-500 small mb-0">Search for a student or staff member to view their full messaging timeline.</p>
            </div>

            <!-- Search Card -->
            <div class="glass-card-premium p-4" style="overflow:visible;">
                <label class="fw-700 small text-slate-600 mb-2 d-block" style="color:#475569;letter-spacing:0.02em;">FIND RECIPIENT</label>
                <div class="position-relative d-flex align-items-center">
                    <span class="position-absolute" style="left:14px;top:50%;transform:translateY(-50%);color:#94a3b8;pointer-events:none;">
                        <i class="ti ti-search fs-5"></i>
                    </span>
                    <input type="text" id="reportRecipientSearch" class="form-control-saas search-input-clearable" placeholder="Search by name, roll no or email..." autocomplete="off" style="padding-left:42px;" value="<?php echo htmlspecialchars($searchQuery); ?>">
                    <button type="button" class="btn-search-clear" style="<?php echo empty($searchQuery) ? 'display:none;' : 'display:inline-flex;'; ?>" aria-label="Clear search"><i class="ti ti-x fas fa-times"></i></button>
                    <div id="reportSearchSuggestions" class="text-start shadow-xl" style="display:none;position:absolute;width:100%;top:calc(100% + 6px);left:0;background:#fff;border-radius:14px;z-index:9999;border:1px solid #e2e8f0;max-height:220px;overflow-y:auto;"></div>
                </div>

                <div class="mt-4 d-flex align-items-center gap-2 text-muted fw-600" style="font-size:0.75rem;opacity:0.55;">
                    <i class="ti ti-shield-check text-success"></i>
                    <span>Authorized Access Only — All activity is logged</span>
                </div>
            </div>
        </div>
    </div>
</div>
