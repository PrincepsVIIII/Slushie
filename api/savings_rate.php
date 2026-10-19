<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/savings_rate.php';
savings_rate_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
