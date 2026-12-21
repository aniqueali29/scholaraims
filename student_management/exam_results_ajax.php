<?php
// Retired endpoint. Old bookmarks and open tabs must never reach the former result editor.
http_response_code(410);
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
exit(json_encode(['success'=>false,'message'=>'This editor has been retired. Open Academic Policies to manage exam results.']));
