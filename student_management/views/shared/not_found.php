<?php
if (!defined('APP_SHELL_LOADED')) {
    http_response_code(403);
    exit('Access denied.');
}
?>
<section class="container-fluid" aria-labelledby="not-found-title">
  <div class="card border-0 shadow-sm mx-auto" style="max-width: 680px;">
    <div class="card-body p-4 p-md-5 text-center">
      <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-light-primary text-primary mb-4"
        style="width: 72px; height: 72px;" aria-hidden="true">
        <i class="ti ti-file-alert" style="font-size: 42px; line-height: 1;"></i>
      </div>
      <p class="text-primary fw-semibold mb-2">Error 404</p>
      <h1 class="h3 mb-3" id="not-found-title">Page not found</h1>
      <p class="text-muted mb-4">The address may be incorrect, or the page may have been moved.</p>
      <a class="btn btn-primary" href="<?php echo htmlspecialchars(getAppBaseUrl() . 'dashboard', ENT_QUOTES, 'UTF-8'); ?>">
        <i class="ti ti-home me-1"></i> Return to dashboard
      </a>
    </div>
  </div>
</section>
