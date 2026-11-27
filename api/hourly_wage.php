<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/hourly_wage.php';
hourly_wage_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
