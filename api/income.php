<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/income.php';
income_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
