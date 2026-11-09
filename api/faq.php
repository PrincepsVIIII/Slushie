<?php
declare(strict_types=1);

// Serves GET api/faq.php (card #331).
require_once __DIR__ . '/../backend/faq.php';
faq_handle_request($_SERVER['REQUEST_METHOD'] ?? '');
