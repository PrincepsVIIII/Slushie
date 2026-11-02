<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/auth/session.php';
auth_require_login();
// The session is started by auth_require_login(), so the headers below are sent after it.
http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
// Text between tags has no quotes to break out of, so keep the apostrophe readable in the body.
function text(string $value): string { return htmlspecialchars($value, ENT_NOQUOTES, 'UTF-8'); }
$overviewPath = auth_overview_path();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= text('Feature Not Found · Slushie') ?></title>
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{background:#101214;color:#f4f5f5;
       font-family:system-ui,-apple-system,"Segoe UI",sans-serif;font-size:14px}
  .nf-page{min-height:100vh;display:flex;flex-direction:column;align-items:center;
           justify-content:center;gap:16px;padding:24px 16px;text-align:center}
  .nf-title{font-size:28px;font-weight:600}
  .nf-message{color:#a1aaaf;font-size:15px}
  .nf-back{display:inline-block;padding:10px 18px;border-radius:7px;
           background:#ff8968;color:#101214;font-weight:600;text-decoration:none}
  .nf-back:hover{opacity:.9}
</style>
</head>
<body>
<main id="nf-page" class="nf-page">
  <h1 id="nf-title" class="nf-title"><?= text('Feature Not Found') ?></h1>
  <p id="nf-message" class="nf-message"><?= text("We haven't built this one yet. Go kick some rocks.") ?></p>
  <a id="nf-back" class="nf-back" href="<?= e($overviewPath) ?>"><?= text('Back to Slushie') ?></a>
</main>
</body>
</html>
