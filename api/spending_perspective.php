<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/spending_perspective.php';
spending_perspective_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
