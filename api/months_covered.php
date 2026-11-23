<?php
declare(strict_types=1);

// Serves GET api/months_covered.php?username=... (card #272).
require_once __DIR__ . '/../backend/months_covered.php';
monthscovered_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
