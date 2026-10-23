<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/category_trends.php';
category_trends_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
