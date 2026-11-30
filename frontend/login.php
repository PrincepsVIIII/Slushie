<?php
declare(strict_types=1);

// Classic form login page: the backend (POST /api/login.php) redirects back here
// with the error in $_SESSION['login_error'] on failure. We read it once
// before render, then clear it so refreshing the page doesn't re-show it.
session_start();
$loginError = $_SESSION['login_error'] ?? null;
unset($_SESSION['login_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="dark light">
  <title>Log in to Slushie</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="login.css">
</head>
<body>
  <main class="layout">

    <section class="brand-panel" aria-label="About Slushie">
      <div class="brand-inner">
        <div class="logo">
          <img class="logo-text" src="assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40">
        </div>

        <h2 class="headline">Money advice, not just a balance.</h2>
        <p class="lede">Slushie looks at what you actually spend, then tells you what to do next so your goals still land on time.</p>

        <ul class="features">
          <li>Import a file or add spending by hand</li>
          <li>See where every dollar is going</li>
          <li>Get a plan for the money that is left</li>
        </ul>
      </div>
    </section>

    <section class="form-panel">
      <div class="form-wrap">
        <h1>Welcome back</h1>
        <p class="sub">Log in to pick up where you left off.</p>

        <form id="login-form" method="post" action="../api/login.php" novalidate>
          <div id="form-message" class="form-message" role="alert" aria-live="polite"<?= $loginError === null ? ' hidden' : '' ?>><?= htmlspecialchars($loginError ?? '', ENT_QUOTES, 'UTF-8') ?></div>

          <div class="field">
            <label for="username">Email / Username</label>
            <input id="username" name="username" type="text" autocomplete="username email"
                   autocapitalize="none" spellcheck="false" autofocus>
          </div>

          <div class="field">
            <label for="password">Password</label>
            <div class="password-control">
              <input id="password" name="password" type="password" autocomplete="current-password">
              <button id="password-toggle" class="password-toggle" type="button" aria-controls="password" aria-label="Show password" hidden>
                <svg class="password-icon-show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                  <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                  <circle cx="12" cy="12" r="3"/>
                </svg>
                <svg class="password-icon-hide" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" hidden>
                  <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                  <circle cx="12" cy="12" r="3"/>
                  <path d="m3 3 18 18"/>
                </svg>
              </button>
            </div>
            <a class="forgot" href="forgot.php">Forgot password?</a>
          </div>

          <label class="check">
            <input type="checkbox" name="remember" value="1" checked>
            <span class="box" aria-hidden="true"></span>
            <span>Keep me signed in</span>
          </label>

          <button type="submit" class="btn-primary">Log in</button>
        </form>

        <p class="alt">New to Slushie? <a href="signup.php">Sign up</a></p>
      </div>
    </section>

  </main>
  <script src="login.js"></script>
</body>
</html>
