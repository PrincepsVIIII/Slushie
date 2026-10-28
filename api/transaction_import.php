<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/transaction_import.php';
transaction_import_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
