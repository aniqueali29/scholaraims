/**
 * ScholarAIMS Background SMS Queue Worker
 * Processes queued outgoing SMS messages asynchronously.
 */
(function () {
  const config = window.smsWorkerConfig || {};
  window.autoSendSmsEnabled = typeof config.autoSend !== 'undefined' ? Boolean(config.autoSend) : false;
  const batchSize = config.batchSize || 10;
  const batchDelay = config.batchDelay || 1500;

  window.isSMSProcessing = false;

  window.processSMSQueue = function (force = false) {
    if (window.isSMSProcessing && !force) {
      console.log("SMS Worker: Already processing, skipping...");
      return;
    }
    
    console.log("SMS Worker: Initiating queue process... (Force: " + force + ")");
    window.isSMSProcessing = true;

    const fd = new FormData();
    fd.append('action', 'process_sms_queue');
    fd.append('limit', String(batchSize));
    fd.append('csrf_token', window.currentCsrfToken || (document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : ''));

    $.ajax({
      url: 'sms_worker.php',
      type: 'POST',
      data: fd,
      processData: false,
      contentType: false,
      timeout: 25000,
      success: function (resp) {
        console.log("SMS Worker Result:", resp);
        
        // Defensive update for Monitoring Console if it exists in DOM
        if (resp && resp.success && resp.counts && typeof window.updateSmsStatsUI === 'function') {
          window.updateSmsStatsUI(resp.counts);
        }

        if (resp && resp.success && resp.remaining > 0) {
          console.log("SMS Worker: " + resp.remaining + " messages remaining. Scheduling next batch...");
          // Continue processing in background with slight delay to prevent server strain
          setTimeout(() => { window.processSMSQueue(true); }, batchDelay);
        } else {
          window.isSMSProcessing = false;
          if (resp && resp.success) console.log("SMS Worker: Queue empty or batch finished.");
        }
      },
      error: function (xhr, status, err) {
        console.error("SMS Worker Error:", status, err);
        window.isSMSProcessing = false;
      }
    });
  };

  // Automatically start heartbeat if enabled
  setInterval(() => { 
    if (window.autoSendSmsEnabled) {
      window.processSMSQueue(); 
    }
  }, 15000);

  // Run once on load if enabled
  if (window.autoSendSmsEnabled) {
    setTimeout(() => { window.processSMSQueue(); }, 2000);
  }
})();
