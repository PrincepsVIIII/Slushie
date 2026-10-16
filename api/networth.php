<?php
declare(strict_types=1);

// Serves api/networth.php?username={username} (card #217).
require_once __DIR__ . '/../backend/accounts.php';
accounts_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
