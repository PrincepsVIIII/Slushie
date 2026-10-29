<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/wishlist.php';
wishlist_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
