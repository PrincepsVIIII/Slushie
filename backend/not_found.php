<?php
declare(strict_types=1);
require_once __DIR__ . '/auth/session.php';

// Gets the response ready for the Not Found page: starts the session (no login needed, so
// logged-out pages like Forgot password can use it), sends a 404 status, and tells the browser
// not to cache it. Returns the path of the Overview page for the "Back to Slushie" button.
function not_found_prepare(): string
{
    auth_start_session();
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    return auth_overview_path();
}
