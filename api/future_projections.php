<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/future_projections.php';
future_projections_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
