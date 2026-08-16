<?php
/**
 * Executive Dashboard - Initial Session Setup Wizard Modal Partial
 */
?>
<div class="modal fade" id="setupWizardModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-hidden="true" style="z-index: 9999;">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow-lg overflow-hidden" style="border-radius: 20px;">
      <div class="row g-0">
        <!-- Sidebar with Gradient -->
        <div class="col-md-5 d-none d-md-flex flex-column justify-content-center align-items-center text-white p-5 position-relative" style="background: linear-gradient(135deg, #4e54c8 0%, #8f94fb 100%); overflow: hidden;">
           <!-- Decorative Circles -->
           <div class="position-absolute" style="top: -50px; left: -50px; width: 200px; height: 200px; background: rgba(255,255,255,0.1); border-radius: 50%;"></div>
           <div class="position-absolute" style="bottom: -50px; right: -50px; width: 180px; height: 180px; background: rgba(255,255,255,0.1); border-radius: 50%;"></div>
           
           <div class="text-center z-1 position-relative">
               <div class="mb-4 bg-white bg-opacity-25 rounded-circle d-inline-flex align-items-center justify-content-center shadow-sm" style="width: 80px; height: 80px;">
                   <i class="fas fa-rocket fa-2x text-white"></i>
               </div>
               <h3 class="fw-bold mb-2 text-white">Welcome!</h3>
               <p class="small opacity-75 px-3">Let's get your digital campus ready in just a few seconds.</p>
           </div>
           
           <div class="mt-auto w-100 ps-3">
               <div class="d-flex align-items-center mb-3 text-white-50">
                   <i class="fas fa-check-circle text-white me-2"></i> Account Created
               </div>
                <div class="d-flex align-items-center mb-3 fw-bold text-white">
                   <div class="spinner-border spinner-border-sm me-2" role="status" style="width: 1rem; height: 1rem; border-width: 2px;"></div>
                   Setting up Session
               </div>
               <div class="d-flex align-items-center text-white-50">
                   <i class="far fa-circle me-2"></i> Ready to Launch
               </div>
           </div>
        </div>

        <!-- Main Form Area -->
        <div class="col-md-7 bg-white p-5">
            <div class="text-end mb-4">
                <span class="badge bg-light text-secondary rounded-pill px-3 py-2 fw-normal">Step 1 of 1</span>
            </div>
            
            <h2 class="fw-bold text-dark mb-1">Session</h2>
            <p class="text-muted small mb-4">Define your current session to start managing classes.</p>
            
            <form id="setupWizardForm" class="needs-validation" novalidate>
                 <input type="hidden" name="action" value="create_initial_session">
                 <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
                 
                 <div class="mb-4">
                     <label class="form-label text-uppercase fw-bold text-secondary" style="font-size: 0.75rem; letter-spacing: 0.5px;">Name of Session</label>
                     <div class="d-flex align-items-center bg-light border rounded px-3 py-2" id="sessionInputContainer" style="transition: all 0.2s;">
                         <i class="fas fa-tag text-muted me-3"></i>
                         <input type="text" class="form-control border-0 bg-transparent p-0 shadow-none" name="session_name" placeholder="e.g. 2025-2026" required data-session-focus="sessionInputContainer">
                     </div>
                     <div class="form-text mt-1 ms-1">Recommended: Year-Range (2025-26) or Semester Name.</div>
                 </div>

                 <!-- Dates are auto-set for convenience -->
                 <input type="hidden" name="auto_dates" value="true">

                 <div class="d-grid pt-2">
                     <button type="submit" class="btn btn-primary btn-lg rounded-pill py-3 fw-bold shadow-sm hover-elevate">
                         Launch Dashboard <i class="fas fa-arrow-right ms-2"></i>
                     </button>
                 </div>
            </form>
        </div>
      </div>
    </div>
  </div>
</div>
