<?php
define('DB_HOST', getenv('DB_HOST') ?: (getenv('SLUSHIE_DB_HOST') ?: 'localhost'));
define('DB_NAME', getenv('DB_NAME') ?: (getenv('DB_DATABASE') ?: (getenv('SLUSHIE_DB_NAME') ?: '')));
define('DB_USER', getenv('DB_USER') ?: (getenv('DB_USERNAME') ?: (getenv('SLUSHIE_DB_USER') ?: '')));
$dbPassword = getenv('DB_PASSWORD');
if ($dbPassword === false) {
    $dbPassword = getenv('DB_PASS');
}
if ($dbPassword === false) {
    $dbPassword = getenv('SLUSHIE_DB_PASSWORD');
}
define('DB_PASS', $dbPassword === false ? '' : $dbPassword);
