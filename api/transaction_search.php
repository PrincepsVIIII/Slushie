<?php
/**
 * Slushie - Transaction search API (Card #203, story #18).
 *
 * GET only. Thin entry point in the same style as the other api/*.php files:
 * it validates the method, then hands off to the backend handler. Called as a
 * real file (no URL routing, since aptitude cannot route).
 */

declare(strict_types=1);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

require_once __DIR__ . '/../backend/transaction_search.php';
transaction_search_handle_request();
