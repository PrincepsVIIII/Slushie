<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/credit_utilization.php';
credit_utilization_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
