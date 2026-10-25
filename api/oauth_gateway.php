<?php
/**
 * Retired insecure OAuth code-forwarding gateway.
 *
 * Google Drive now uses installation-owned credentials and the direct,
 * session-bound OAuth state flow in GoogleDriveAdapter.
 */
http_response_code(410);
header('Content-Type: text/plain; charset=utf-8');
exit('The centralized OAuth gateway has been retired. Configure Google Drive credentials in System Backups.');
