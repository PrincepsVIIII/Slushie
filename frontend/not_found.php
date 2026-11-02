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
  :root{
    --canvas:#101214; --sky-text:#ffffff; --pill:#ffd9a0; --pill-hover:#ffe6bf;
    --pill-text:#2b1a10; --shadow:0 2px 14px rgba(40,12,30,.45);
  }
  *{box-sizing:border-box;margin:0;padding:0}
  html,body{min-height:100%}
  body{background:var(--canvas);color:var(--sky-text);
       font-family:system-ui,-apple-system,"Segoe UI",sans-serif;font-size:14px}

  /* The beach picture fills the window; the dark canvas shows while it loads.
     The path is relative to this page, so it works under any server folder. */
  .nf-page{min-height:100vh;min-height:100dvh;overflow:hidden;
           display:flex;flex-direction:column;align-items:center;text-align:center;
           padding:clamp(28px,6.5vh,64px) 16px 24px;
           background:var(--canvas) url("assets/not_found_bg.jpg") center bottom / cover no-repeat}

  .nf-code,.nf-title,.nf-message{text-shadow:var(--shadow)}
  .nf-code{font-size:clamp(88px,11vw,156px);font-weight:800;line-height:1;
           letter-spacing:.06em;margin-right:-.06em}
  .nf-title{font-size:clamp(24px,2.4vw,34px);font-weight:700;line-height:1.2;
            margin-top:clamp(14px,3vh,34px)}
  .nf-message{font-size:clamp(15px,1.35vw,19px);line-height:1.45;max-width:34em;
              margin-top:6px}

  .nf-back{display:inline-flex;align-items:center;justify-content:center;
           min-height:44px;padding:10px 26px;margin-top:clamp(18px,3vh,28px);
           border-radius:999px;background:var(--pill);color:var(--pill-text);
           font-size:15px;font-weight:600;text-decoration:none;
           box-shadow:0 4px 14px rgba(40,12,30,.3);
           transition:background-color .15s,transform .15s}
  .nf-back:hover{background:var(--pill-hover);transform:translateY(-1px)}
  .nf-back:focus-visible{outline:3px solid var(--sky-text);outline-offset:3px}
  .nf-back:active{transform:none}

  /* On phones, slide the picture so the person kicking the rock stays in view. */
  @media (max-width:640px){
    .nf-page{background-position:30% bottom}
  }
  @media (prefers-reduced-motion:reduce){
    .nf-back{transition:none}
    .nf-back:hover{transform:none}
  }
</style>
</head>
<body>
<main id="nf-page" class="nf-page">
  <p class="nf-code" aria-hidden="true">404</p>
  <h1 id="nf-title" class="nf-title"><?= text('Feature Not Found') ?></h1>
  <p id="nf-message" class="nf-message"><?= text("We haven't built this one yet. Go kick some rocks.") ?></p>
  <a id="nf-back" class="nf-back" href="<?= e($overviewPath) ?>"><?= text('Back to Slushie') ?></a>
</main>
</body>
</html>
