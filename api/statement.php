<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/statement.php';
statement_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
