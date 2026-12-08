<?php
declare(strict_types=1);

require_once __DIR__ . '/../partials/appearance.php';
require_once __DIR__ . '/../backend/auth/session.php';
$userId = auth_require_login();
require_once __DIR__ . '/../backend/db.php';
require_once __DIR__ . '/../backend/profile.php';
require_once __DIR__ . '/../partials/icons.php';
$username = 'Account';
try {
    $pdo = db();
    profile_ensure_schema($pdo);
    $query = $pdo->prepare('SELECT username, display_username FROM users WHERE id = ?');
    $query->execute([$userId]);
    $userRow = $query->fetch(PDO::FETCH_ASSOC);
    if ($userRow) {
        [$derivedUsername] = profile_derive_username_and_email(
            (string) ($userRow['username'] ?? ''),
            isset($userRow['display_username']) && is_string($userRow['display_username']) ? $userRow['display_username'] : null
        );
        $username = $derivedUsername;
    }
} catch (Throwable $error) { /* The card reports API errors inline. */ }
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Profile · Slushie</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  :root{
    --canvas:#101214; --sidebar:#141719; --surface:#191d20; --raised:#22272b;
    --border:#30363a; --text:#f4f5f5; --muted:#a1aaaf; --subtle:#748087;
    --accent:#ff8968; --accent-tint:#35221d; --success:#97cfb3;
    --success-tint:#1e2b26; --warn:#e8b17a;
  }
  *{box-sizing:border-box;margin:0;padding:0}
  body{background:var(--canvas);color:var(--text);
       font-family:"Inter",system-ui,-apple-system,"Segoe UI",sans-serif;font-size:14px;
       overflow-x:hidden}
  a{color:inherit;text-decoration:none}
  .shell{display:flex;min-height:100vh}

  /* ---------------- sidebar (matching Overview desktop view) ---------------- */
  body{--sidebar:#000;--side-text:#C9D3E3;--side-muted:#8E9AAA;--side-strong:#fff;--side-hover:rgba(255,255,255,.08);--side-line:#2A3441}
  :root[data-mode="light"] body{--sidebar:#fff;--side-text:#44546A;--side-muted:#5B6B82;--side-strong:#16284F;--side-hover:rgba(22,40,79,.06);--side-line:#DCE5EE}

  @media (min-width:981px){.shell{background:linear-gradient(90deg,var(--sidebar) 0 212px,transparent 212px)}}
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);color:var(--side-text);
        border-right:1px solid var(--side-line);display:flex;flex-direction:column;padding:18px 0;
        position:sticky;top:0;height:100vh;overflow-y:auto}
  html{scrollbar-gutter:stable;overflow-x:hidden}
  .brand{display:flex;align-items:center;gap:9px;padding:0 18px 22px;font-size:17px;font-weight:600}
  .brand .wordmark{display:block;height:40px;width:auto}
  .brand .cup-mark{display:none;height:36px;width:auto}
  .side h6{font-size:10px;letter-spacing:.8px;color:var(--side-muted);
           text-transform:uppercase;padding:0 18px;margin-bottom:8px}
  .nav{display:flex;flex-direction:column;gap:1px;padding:0 10px}
  .nav a{display:flex;align-items:center;gap:10px;padding:8px 10px;
         border-radius:7px;color:var(--side-text)}
  .nav a:hover{background:var(--side-hover);color:var(--side-strong)}
  .nav a.on{background:color-mix(in srgb,var(--accent) 22%,transparent);color:var(--side-strong);font-weight:600}
  .nav a.sub{padding-left:38px;font-size:13px}
  /* Financial Planning and Wish List are part of Goals: in the desktop sidebar their links only show while you're in Goals.
     The ☰ menu (980px and below) always lists every page and sub-page. */
  @media (min-width:981px){
    .nav:not(:has(a.on:is([href$="goals.php"],[href$="financial-planning.php"],[href$="wish-list.php"])))
      a.sub:is([href$="financial-planning.php"],[href$="wish-list.php"]){display:none}
  }
  .side .nav button{display:flex;align-items:center;justify-content:flex-start;gap:10px;padding:8px 10px;
              border-radius:7px;color:var(--side-text);width:100%;background:none;
              border:0;font:inherit;font-size:14px;text-align:left;cursor:pointer;
              min-height:auto;height:auto}
  .nav button:hover{background:var(--side-hover);color:var(--side-strong)}
  .ic{width:16px;height:16px;flex:0 0 16px;opacity:.7;transition:opacity .15s}
  .nav a:hover .ic,.nav button:hover .ic,.nav a.on .ic{opacity:1}
  .side .foot{margin-top:auto;padding:0 10px}
  .who{display:flex;align-items:center;gap:9px;margin:14px 8px 0;padding-top:14px;
       border-top:1px solid var(--side-line);overflow-wrap:anywhere;color:var(--side-strong)}
  .who .av{width:27px;height:27px;border-radius:50%;background:var(--side-hover);
           display:flex;align-items:center;justify-content:center;
           font-size:10px;color:var(--side-strong);flex:0 0 27px}
  .who small{display:block;color:var(--side-muted);font-size:11px}

  [hidden]{display:none!important}
  button,input{font:inherit}
  button{cursor:pointer}
  :focus-visible{outline:2px solid var(--accent);outline-offset:3px}
  .main{flex:1;min-width:0;display:flex;flex-direction:column}
  .topbar{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:0 26px;min-height:44px;border-bottom:1px solid var(--border);color:var(--muted)}
  .topbar .page-name{margin-right:auto}

  /* Wrap and Head matching Overview */
  .wrap{padding:26px;max-width:1680px;width:100%;box-sizing:border-box}
  .head{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;margin-bottom:22px}
  .head h1{font-size:26px;font-weight:700;letter-spacing:-.4px;margin-bottom:3px}
  .head p{color:var(--muted);font-size:14px}

  /* Sections and cards matching Overview */
  .secs{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px;align-items:stretch;margin-bottom:16px}
  .sec{background:var(--surface);border:0;border-radius:16px;padding:16px;display:flex;flex-direction:column;gap:12px;min-width:0}
  .sec-h{display:flex;align-items:center;gap:9px}
  .sec-h h2{font-size:15px;font-weight:600;color:var(--text);margin:0}
  .sec-h .ic{width:28px;height:28px;flex:0 0 28px;padding:6px;border-radius:8px;opacity:1;background:var(--accent-tint);color:var(--blue-text,var(--accent))}
  .sec .card{background:var(--raised);border:0;border-radius:11px;margin:0;padding:16px;min-width:0;flex:1 1 auto;display:flex;flex-direction:column}

  /* Buttons */
  button,.btn{padding:10px 16px;color:var(--text);background:var(--raised);border:1px solid var(--border);border-radius:9px;min-height:44px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;justify-content:center}
  button:disabled,.btn:disabled{opacity:.5;cursor:default}
  .primary,.btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#0B2440);font-weight:600}
  .error{color:var(--accent)}
  .success{color:var(--success)}

  /* Mobile menu dialog (matching Overview) */
  .menu-toggle,.menu-close{display:none;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;border-radius:0;background:transparent;color:var(--text);cursor:pointer;flex-shrink:0}
  .menu-toggle svg,.menu-close svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round}
  .menu-close{margin-left:auto}
  .menu-toggle:focus-visible,.menu-close:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
  .mobile-menu{position:fixed;inset:0;width:100%;max-width:none;height:100dvh;max-height:none;margin:0;padding:0;border:0;border-radius:0;background:var(--sidebar);color:var(--text);overflow-y:auto;overscroll-behavior:contain}
  .mobile-menu::backdrop{background:var(--sidebar)}body:has(.mobile-menu[open]){overflow:hidden}
  .mobile-menu .side{display:flex!important;position:static;width:100%;height:auto;min-height:100%;overflow-y:visible;padding:calc(20px + env(safe-area-inset-top)) 0 calc(24px + env(safe-area-inset-bottom));border:0}
  .mobile-menu .brand{padding:0 24px 28px;font-size:28px;gap:12px}
  .mobile-menu .brand .wordmark{display:block;height:40px;width:auto}
  .mobile-menu .brand .cup-mark{display:none}
  .mobile-menu h6{padding:0 24px;margin-bottom:12px;font-size:12px;display:block}
  .mobile-menu .ws{margin:0 24px 28px;padding:14px 16px;font-size:17px;display:flex;justify-content:space-between;align-items:center}
  .mobile-menu .nav{gap:4px;display:flex;flex-direction:column;padding:0 10px}
  .mobile-menu .nav a,.mobile-menu .nav button{min-height:56px;padding:12px 14px;font-size:17px;gap:16px;display:flex;align-items:center;justify-content:flex-start}
  .mobile-menu .nav a.sub{padding-left:52px}
  .mobile-menu .ic{width:22px;height:22px;flex:0 0 22px;border:0;opacity:1}
  .mobile-menu .foot{padding-top:24px;margin-top:auto}
  .mobile-menu .who{display:flex;align-items:center;gap:9px;margin:14px 8px 0;padding-top:14px}
  .mobile-menu .who div{display:block}
  .mobile-menu .who small{display:block;font-size:11px}
  .mobile-menu .menu-close{display:inline-flex;margin-left:auto}

  /* Profile picture section */
  .pfp-row{display:flex;align-items:flex-start;gap:14px}
  .pfp-box{width:160px;height:160px;flex:0 0 160px;background:var(--surface);border:1px solid var(--border);border-radius:11px;overflow:hidden}
  .pfp-box img{display:block;width:100%;height:100%;object-fit:cover}
  .pfp-blank{display:block;width:100%;height:100%;fill:var(--subtle)}
  .pfp-edit{position:relative}
  #pfp-pencil{width:44px;height:44px;padding:0;display:flex;align-items:center;justify-content:center;border-radius:9px}
  #pfp-pencil svg{width:18px;height:18px}
  #pfp-menu{position:absolute;z-index:2;top:calc(100% + 6px);right:0;min-width:150px;background:var(--surface);border:1px solid var(--border);border-radius:8px;padding:6px;box-shadow:0 8px 24px #0006}
  #pfp-option{width:100%;text-align:left;border:0;background:none;white-space:nowrap;padding:8px 12px;border-radius:6px;color:var(--text);min-height:36px}
  #pfp-option:hover{background:var(--raised)}
  .pfp-name{margin-top:14px;font-size:16px;font-weight:600;overflow-wrap:anywhere;word-break:break-word}
  #pfp-status{margin:10px 0 0;font-size:13px}
  #pfp-status:empty{margin:0}

  /* Account information card */
  .info-list{display:flex;flex-direction:column}
  .info-row{display:flex;justify-content:space-between;align-items:baseline;gap:16px;padding:12px 0;border-bottom:1px solid var(--border)}
  .info-row:first-child{padding-top:0}
  .info-row:last-child{border-bottom:none;padding-bottom:0}
  .info-label{font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);flex-shrink:0}
  .info-value{font-size:14px;font-weight:500;color:var(--text);text-align:right;overflow-wrap:anywhere;word-break:break-word;min-width:0}
  .profile-error-box{display:flex;flex-direction:column;align-items:flex-start;gap:12px;padding:12px 0}
  .profile-error-box p{margin:0}

  /* Edit username & Change password fields */
  .field{max-width:440px;margin-top:14px}
  .field:first-child{margin-top:0}
  .field label{display:block;font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);margin-bottom:8px}
  .field input{width:100%;padding:10px 12px;color:var(--text);background:var(--surface);border:1px solid var(--border);border-radius:9px;min-height:44px;box-sizing:border-box}
  .field input:focus{outline:none;border-color:var(--accent)}
  .field .error{margin:6px 0 0;font-size:13px}
  #save-username,#change-password{margin-top:16px}
  #username-status,#password-status,#delete-account-status{margin:12px 0 0;font-size:13px}
  #username-status:empty,#password-status:empty,#delete-account-status:empty{margin:0}
  .delete-warning{color:var(--muted);font-size:13px;line-height:1.5;margin:0 0 14px;max-width:560px}
  #delete-account-btn{margin-top:16px;background:#dc2626;border-color:#dc2626;color:#fff;font-weight:600}
  #delete-account-btn:hover:not(:disabled){filter:brightness(1.08)}

  @media(max-width:1240px){
    .secs{grid-template-columns:minmax(0,1fr)}
  }

  /* phones and tablets (980px and below): slushie-theme.css hides the sidebar and shows
     the ☰ menu button, which opens the full menu. There is no bottom bar. */
  @media (max-width:980px){
    .shell>.side,.side{display:none}
    .menu-toggle{display:inline-flex}
  }

  @media (max-width:700px){
    .wrap{padding:16px 12px;max-width:100%}
    body .shell .main .wrap{padding-bottom:calc(92px + env(safe-area-inset-bottom))!important}
    .sec{padding:14px;border-radius:14px}
    .sec .card{padding:14px;border-radius:10px}
    .info-row{flex-direction:column;align-items:flex-start;gap:4px;padding:10px 0}
    .info-value{text-align:left;width:100%}
    .field{max-width:100%}
    .field input{width:100%}
    #pfp-pencil{min-height:44px;min-width:44px}
  }
</style>
<link rel="stylesheet" href="slushie-theme.css">
<?php appearance_head(''); ?>
</head>
<body>
<div class="shell">
  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side" id="sidebar">
    <div class="brand"><img class="wordmark" src="assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="assets/logo/cup-dark.png" alt="" width="24" height="40"><button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

    <h6>Your money</h6>
    <nav class="nav" aria-label="Main navigation">
      <a href="../overview.php"><?= slushie_icon('overview') ?>Overview</a>
      <a href="../accounts.php"><?= slushie_icon('accounts') ?>Accounts</a>
      <a href="../transactions.php"><?= slushie_icon('transactions') ?>Transactions</a>
      <a href="../budgets.php"><?= slushie_icon('budgets') ?>Budgets</a>
      <a href="../spending-calendar.php"><?= slushie_icon('calendar') ?>Spending Calendar</a>
      <a href="../spending-analytics.php"><?= slushie_icon('analytics') ?>Spending Analytics</a>
      <a href="../financial-health.php"><?= slushie_icon('health') ?>Financial Health</a>
      <a href="../goals.php"><?= slushie_icon('goals') ?>Goals</a>
      <a class="sub" href="../financial-planning.php">Financial Planning</a>
      <a class="sub" href="../wish-list.php">Wish List</a>
      <a href="../subscriptions.php"><?= slushie_icon('subscriptions') ?>Subscriptions</a>
    </nav>

    <div class="foot">
      <nav class="nav">
        <a href="settings.php"><?= slushie_icon('settings') ?>Settings</a>
        <a href="../help.php"><?= slushie_icon('help') ?>Help &amp; support</a>
      </nav>
      <a class="who" href="profile.php" aria-current="page">
        <span class="av"><?= e(strtoupper(substr($username, 0, 2))) ?></span>
        <div>
          <span id="sidebar-username"><?= e($username) ?></span>
          <small>Personal account</small>
        </div>
      </a>
      <form class="nav" style="margin-top:6px" method="post" action="../api/logout.php">
        <button type="submit"><?= slushie_icon('logout') ?>Log out</button>
      </form>
    </div>
  </aside>

  <!-- ==================== MAIN ==================== -->
  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
      </button>
      <span class="page-name">Profile</span>
      <?php appearance_controls(); ?>
    </div>
    <?php appearance_feedback(); ?>

    <main class="wrap">
      <div class="head">
        <div>
          <h1>Profile</h1>
          <p>Manage your account settings and personal information.</p>
        </div>
      </div>

      <div class="secs">
        <!-- Profile Picture Section -->
        <section class="sec" aria-labelledby="pfp-heading">
          <div class="sec-h">
            <svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <h2 id="pfp-heading">Profile Picture</h2>
          </div>
          <div class="card">
            <div class="pfp-row">
              <div class="pfp-box" id="pfp-box"><svg class="pfp-blank" viewBox="0 0 100 100" role="img" aria-label="No profile picture"><circle cx="50" cy="38" r="18"/><path d="M14 100c0-22 16-36 36-36s36 14 36 36z"/></svg></div>
              <div class="pfp-edit">
                <button type="button" id="pfp-pencil" aria-label="Edit profile picture" aria-haspopup="menu" aria-expanded="false" aria-controls="pfp-menu" disabled>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/></svg>
                </button>
                <div id="pfp-menu" role="menu" hidden>
                  <button type="button" id="pfp-option" role="menuitem">Upload photo</button>
                </div>
                <input type="file" id="pfp-file" hidden>
              </div>
            </div>
            <div class="pfp-name"><?= e($username) ?></div>
            <p id="pfp-status" class="error" role="status" aria-live="polite"></p>
          </div>
        </section>

        <!-- Account Information Section -->
        <section class="sec" aria-labelledby="account-info-heading" id="account-info-section">
          <div class="sec-h">
            <?= slushie_icon('accounts') ?>
            <h2 id="account-info-heading">Account Information</h2>
          </div>
          <div class="card">
            <div class="profile-error-box" id="profile-error" hidden>
              <p class="error" id="profile-error-msg">Could not load your profile information right now.</p>
              <button type="button" id="profile-retry-btn" class="primary">Try again</button>
            </div>
            <div class="info-list" id="profile-info-content">
              <div class="info-row" id="row-username">
                <span class="info-label">Username</span>
                <span class="info-value" id="info-username"><?= e($username) ?></span>
              </div>
              <div class="info-row" id="row-email">
                <span class="info-label">Email</span>
                <span class="info-value" id="info-email"></span>
              </div>
              <div class="info-row" id="row-member-since">
                <span class="info-label">Member Since</span>
                <span class="info-value" id="info-member-since"></span>
              </div>
              <div class="info-row" id="row-currency">
                <span class="info-label">Preferred Currency</span>
                <span class="info-value" id="info-currency"></span>
              </div>
              <div class="info-row" id="row-income-range">
                <span class="info-label">Income Range</span>
                <span class="info-value" id="info-income-range"></span>
              </div>
              <div class="info-row" id="row-appearance">
                <span class="info-label">Appearance</span>
                <span class="info-value" id="info-appearance"></span>
              </div>
              <div class="info-row" id="row-account-summary">
                <span class="info-label">Account Summary</span>
                <span class="info-value" id="info-summary"><span id="info-accounts">0</span> accounts, <span id="info-goals">0</span> goals</span>
              </div>
            </div>
          </div>
        </section>
      </div>

      <div class="secs">
        <!-- Edit Username Section -->
        <section class="sec" aria-labelledby="edit-username-heading">
          <div class="sec-h">
            <svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/></svg>
            <h2 id="edit-username-heading">Edit Username</h2>
          </div>
          <div class="card">
            <form id="username-form" novalidate>
              <div class="field">
                <label for="edit-username-input">New username</label>
                <input id="edit-username-input" type="text" autocomplete="username" placeholder="Enter new username" aria-describedby="edit-username-error">
                <p class="error" id="edit-username-error" hidden></p>
              </div>
              <button type="submit" class="primary" id="save-username">Save Username</button>
              <p id="username-status" role="status" aria-live="polite"></p>
            </form>
          </div>
        </section>

        <!-- Change Password Section -->
        <section class="sec" aria-labelledby="change-password-heading">
          <div class="sec-h">
            <svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <h2 id="change-password-heading">Change password</h2>
          </div>
          <div class="card">
            <form id="password-form" novalidate>
              <div class="field">
                <label for="current-password">Current password</label>
                <input id="current-password" type="password" autocomplete="current-password" aria-describedby="current-password-error">
                <p class="error" id="current-password-error" hidden></p>
              </div>
              <div class="field">
                <label for="new-password">New password</label>
                <input id="new-password" type="password" autocomplete="new-password" aria-describedby="new-password-error">
                <p class="error" id="new-password-error" hidden></p>
              </div>
              <div class="field">
                <label for="confirm-password">Confirm new password</label>
                <input id="confirm-password" type="password" autocomplete="new-password" aria-describedby="confirm-password-error">
                <p class="error" id="confirm-password-error" hidden></p>
              </div>
              <button type="submit" class="primary" id="change-password">Change password</button>
              <p id="password-status" role="status" aria-live="polite"></p>
            </form>
          </div>
        </section>
      </div>

      <div class="secs one">
        <!-- Delete Account Section -->
        <section class="sec" aria-labelledby="delete-account-heading">
          <div class="sec-h">
            <svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
            <h2 id="delete-account-heading">Delete Account</h2>
          </div>
          <div class="card">
            <p class="delete-warning">Deleting your account permanently removes your profile and all associated financial data. This action cannot be undone.</p>
            <form id="delete-account-form" novalidate>
              <div class="field">
                <label for="delete-password">Current password</label>
                <input id="delete-password" type="password" autocomplete="current-password" aria-describedby="delete-password-error">
                <p class="error" id="delete-password-error" hidden></p>
              </div>
              <button type="submit" id="delete-account-btn">Delete Account</button>
              <p id="delete-account-status" class="error" role="status" aria-live="polite"></p>
            </form>
          </div>
        </section>
      </div>
    </main>
  </div>
</div>

<!-- Mobile bottom navigation bar -->
<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="../overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a href="../transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a href="../budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a href="../goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="mobile-menu" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>
<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>

<script type="module" src="profile.js"></script>
<script type="module" src="change_password.js"></script>
<script type="module" src="avatar.js"></script>
</body>
</html>
