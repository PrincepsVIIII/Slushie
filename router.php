<?php
declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Route /api/{username}/subscriptions and /api/{username}/subscriptions/{id}
if (preg_match('#^/api/([^/]+)/subscriptions(?:/([^/]+))?/?$#', $uri, $matches)) {
    $_GET['username'] = $matches[1];
    if (isset($matches[2]) && $matches[2] !== '') {
        $_GET['id'] = $matches[2];
    }
    require __DIR__ . '/api/subscriptions.php';
    return true;
}

// Route /api/{username}/transactions and /api/{username}/transactions/{id} (cards #219 and #97)
if (preg_match('#^/api/([^/]+)/transactions(?:/([^/]+))?/?$#', $uri)) {
    require __DIR__ . '/api/transactions.php';
    return true;
}

// Route /api/{username}/networth and /api/{username}/accounts[/{id}] (card #217)
if (preg_match('#^/api/([^/]+)/(?:networth|accounts)(?:/([^/]+))?/?$#', $uri)) {
    require __DIR__ . '/api/accounts.php';
    return true;
}

// Route /api/{username}/bills and /api/{username}/bills/{upcoming|reminders|id}
if (preg_match('#^/api/([^/]+)/bills(?:/([^/]+))?/?$#', $uri, $matches)) {
    $_GET['username'] = $matches[1];
    if (isset($matches[2]) && $matches[2] !== '') {
        if ($matches[2] === 'upcoming') {
            $_GET['view'] = 'upcoming';
        } elseif ($matches[2] === 'reminders') {
            $_GET['view'] = 'reminders';
        } else {
            $_GET['id'] = $matches[2];
        }
    }
    require __DIR__ . '/api/bills.php';
    return true;
}

// Route /api/investment_suggestions[.php]
if (preg_match('#^/api/investment_suggestions(?:\.php)?/?$#', $uri)) {
    require __DIR__ . '/api/investment_suggestions.php';
    return true;
}

// If exact file exists (and not a directory), let PHP's built-in server handle it
if ($uri !== '/' && file_exists(__DIR__ . $uri) && !is_dir(__DIR__ . $uri)) {
    return false;
}

// If directory with index.php, let PHP handle it
if (is_dir(__DIR__ . $uri) && file_exists(__DIR__ . $uri . '/index.php')) {
    return false;
}

return false;

