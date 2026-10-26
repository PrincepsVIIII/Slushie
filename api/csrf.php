<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/auth/csrf.php';
auth_handle_csrf($_SERVER['REQUEST_METHOD'] ?? '');
