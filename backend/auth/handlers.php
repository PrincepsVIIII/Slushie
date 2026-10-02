<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/login.php';
require_once __DIR__ . '/logout.php';

function auth_handle_signup(): void
{
    require __DIR__ . '/signup.php';
}
