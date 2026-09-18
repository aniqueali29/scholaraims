<?php
/**
 * ScholarAIMS - Staff Members by Designation Modal View Partial
 * Designed in harmony with ScholarAIMS Luxury Design System.
 */
?>
<div class="modal fade" id="designationStaffModal" tabindex="-1" aria-labelledby="designationStaffModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable desig-staff-modal-dialog">
        <div class="modal-content border-0 overflow-hidden">
            <!-- Modal Header -->
            <div class="modal-header border-bottom border-slate-100 p-3 p-sm-4 bg-white align-items-center">
                <div class="d-flex align-items-center gap-3">
                    <div class="desig-modal-icon-box">
                        <i class="fas fa-users-cog"></i>
                    </div>
                    <div>
                        <h5 class="desig-modal-title mb-0" id="designationStaffModalTitle">
                            <span>Staff using:</span>
                            <span id="designationStaffModalDesignationName" class="desig-modal-title-highlight">...</span>
                            <span class="desig-modal-header-badge" id="designationStaffModalHeaderBadge">...</span>
                        </h5>
                        <div class="desig-modal-subtitle" id="designationStaffModalSubtitle">
                            Assigned personnel for this official job title &bull; Tenant scoped
                        </div>
                    </div>
                </div>
                <button type="button" class="btn-close desig-modal-close-btn" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- Modal Search Toolbar (shown when data is ready) -->
            <div class="desig-modal-toolbar d-none" id="designationStaffModalToolbar">
                <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
                    <div class="desig-modal-search-box flex-grow-1">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" id="designationStaffModalSearch" class="form-control desig-modal-search-input" placeholder="Search by name, email, username, phone, department, role..." autocomplete="off">
                    </div>
                    <div class="desig-modal-counter-pill" id="designationStaffModalCountBadge">
                        <span id="designationStaffModalCountText">0 members</span>
                    </div>
                </div>
            </div>

            <!-- Modal Body with 3 States: Loading, Empty, Data Table -->
            <div class="modal-body p-0" style="min-height: 260px; max-height: calc(85vh - 180px);">
                <!-- 1. Loading State -->
                <div id="designationStaffModalLoading" class="p-5 text-center">
                    <div class="spinner-border text-primary mb-3" style="width: 2.4rem; height: 2.4rem;" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div class="fw-bold text-slate-800 fs-6">Loading assigned staff members...</div>
                    <div class="text-muted fs-xs mt-1">Retrieving tenant-scoped personnel records</div>
                </div>

                <!-- 2. Empty State -->
                <div id="designationStaffModalEmpty" class="p-5 text-center d-none">
                    <div id="designationStaffModalEmptyIcon" class="rounded-circle bg-slate-100 text-slate-400 d-inline-flex align-items-center justify-content-center mb-3" style="width: 56px; height: 56px;">
                        <i class="fas fa-user-slash fs-4"></i>
                    </div>
                    <h6 class="fw-bold text-slate-800 mb-1" id="designationStaffModalEmptyTitle">No Staff Assigned</h6>
                    <p class="text-muted fs-xs mb-0 mx-auto" style="max-width: 380px;" id="designationStaffModalEmptyDesc">
                        There are currently no staff members actively assigned to this designation.
                    </p>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 mt-3 d-none" id="designationStaffModalResetSearchBtn">
                        Clear Search
                    </button>
                </div>

                <!-- 3. Staff Table Wrap -->
                <div id="designationStaffModalTableWrap" class="table-responsive desig-staff-table-wrap d-none">
                    <table class="table align-middle desig-staff-table">
                        <thead>
                            <tr>
                                <th style="min-width: 230px;" class="ps-3 ps-sm-4">Staff Member</th>
                                <th style="min-width: 210px;">Contact &amp; Credentials</th>
                                <th style="min-width: 140px;">Account Role</th>
                                <th style="min-width: 170px;">Department &amp; Tech</th>
                                <th class="text-center pe-3 pe-sm-4" style="min-width: 130px;">Status</th>
                            </tr>
                        </thead>
                        <tbody id="designationStaffModalTbody">
                            <!-- Populated dynamically via JS -->
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="modal-footer desig-modal-footer justify-content-between">
                <div class="desig-modal-footer-note" id="designationStaffModalFooterNote">
                    <span>Showing assigned personnel matching normalized job title &bull; Tenant scoped</span>
                </div>
                <button type="button" class="btn desig-modal-btn-close px-4 py-2 rounded-pill fw-semibold" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
