<?php
// Load YOURLS
require_once __DIR__ . '/includes/load-yourls.php';

// Handle root domain request (redirect to configured URL if enabled, otherwise 403 Forbidden)
yourls_handle_root_request();
exit;
