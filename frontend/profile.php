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
<link rel="stylesheet" href="slushie-theme.css">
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

  /* ---------------- sidebar ---------------- */
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);
        border-right:1px solid var(--border);display:flex;flex-direction:column;padding:18px 0;
        position:sticky;top:0;height:100vh;overflow-y:auto}
  html{scrollbar-gutter:stable;overflow-x:hidden}
  .brand{display:flex;align-items:center;gap:9px;padding:0 18px 20px;font-size:17px;font-weight:600}
  .brand .cup{width:22px;height:22px;border-radius:5px;background:var(--accent);flex:0 0 22px}
  .side h6{font-size:10px;letter-spacing:.8px;color:var(--subtle);
           text-transform:uppercase;padding:0 18px;margin-bottom:8px}
  .ws{margin:0 14px 22px;padding:9px 11px;background:var(--raised);
      border:1px solid var(--border);border-radius:7px;color:var(--muted);
      display:flex;justify-content:space-between;align-items:center}
  .nav{display:flex;flex-direction:column;gap:1px;padding:0 10px}
  .nav a{display:flex;align-items:center;gap:10px;padding:8px 10px;
         border-radius:7px;color:var(--muted)}
  .nav a:hover{background:var(--raised);color:var(--text)}
  .nav a.on{background:var(--accent-tint);color:var(--accent);font-weight:600}
  .nav a.sub{padding-left:38px;font-size:13px}
  .nav button{display:flex;align-items:center;gap:10px;padding:8px 10px;
              border-radius:7px;color:var(--muted);width:100%;background:none;
              border:0;font:inherit;font-size:14px;text-align:left;cursor:pointer}
  .nav button:hover{background:var(--raised);color:var(--text)}
  .ic{width:16px;height:16px;flex:0 0 16px;opacity:.7;transition:opacity .15s}
  .nav a:hover .ic,.nav button:hover .ic,.nav a.on .ic{opacity:1}
  .side .foot{margin-top:auto;padding:0 10px}
  .who{display:flex;align-items:center;gap:9px;margin:14px 8px 0;padding-top:14px;
       border-top:1px solid var(--border);overflow-wrap:anywhere}
  .who .av{width:27px;height:27px;border-radius:50%;background:var(--raised);
           display:flex;align-items:center;justify-content:center;
           font-size:10px;color:var(--muted);flex:0 0 27px}
  .who small{display:block;color:var(--subtle);font-size:11px}

  [hidden]{display:none!important}
  button,input{font:inherit}
  button{cursor:pointer}
  :focus-visible{outline:2px solid var(--accent);outline-offset:3px}
  .main{flex:1;min-width:0}
  .topbar{display:flex;align-items:center;gap:12px;padding:12px 26px;border-bottom:1px solid var(--border);color:var(--muted)}
  main{padding:26px;max-width:760px;width:100%;margin:0 auto}
  h1{font-size:25px;margin-bottom:8px;font-weight:700}
  h2{font-size:16px;font-weight:600;margin-bottom:14px;color:var(--text)}
  p{line-height:1.6;margin:12px 0;color:var(--muted)}
  .card{margin-top:20px;padding:24px;background:var(--surface);border:1px solid var(--border);border-radius:12px;width:100%;max-width:100%;box-sizing:border-box}
  button{padding:10px 14px;color:var(--text);background:var(--raised);border:1px solid var(--border);border-radius:7px;min-height:44px}
  button:disabled{opacity:.5;cursor:default}
  .primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#0B2440);font-weight:600}
  .error{color:var(--accent)}
  .success{color:var(--success)}

  /* Mobile menu button and dialog */
  .menu-toggle,.menu-close{display:none;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;border-radius:0;background:transparent;color:var(--text);cursor:pointer;flex-shrink:0}
  .menu-toggle svg,.menu-close svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round}
  .menu-close{margin-left:auto}
  .menu-toggle:focus-visible,.menu-close:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
  #mobile-menu{position:fixed;inset:0;width:100%;height:100dvh;max-width:none;max-height:none;margin:0;padding:0;border:0;background:var(--sidebar);color:var(--text)}
  #mobile-menu .side{display:flex;position:static;width:100%;height:100%;border:0}
  #mobile-menu::backdrop{background:var(--sidebar)}

  /* Profile picture section */
  .pfp-row{display:flex;align-items:flex-start;gap:10px}
  .pfp-box{width:180px;height:180px;flex:0 0 180px;background:var(--raised);border:1px solid var(--border);border-radius:11px;overflow:hidden}
  .pfp-box img{display:block;width:100%;height:100%;object-fit:cover}
  .pfp-blank{display:block;width:100%;height:100%;fill:var(--subtle)}
  .pfp-edit{position:relative}
  #pfp-pencil{width:44px;padding:0;display:flex;align-items:center;justify-content:center}
  #pfp-pencil svg{width:18px;height:18px}
  #pfp-menu{position:absolute;z-index:2;top:calc(100% + 6px);right:0;min-width:150px;background:var(--raised);border:1px solid var(--border);border-radius:8px;padding:6px;box-shadow:0 8px 24px #0006}
  #pfp-option{width:100%;text-align:left;border:0;background:none;white-space:nowrap}
  #pfp-option:hover{background:var(--surface)}
  .pfp-name{width:180px;margin-top:12px;font-size:16px;font-weight:600;overflow-wrap:anywhere;word-break:break-word}
  #pfp-status{margin:12px 0 0}
  #pfp-status:empty{margin:0}

  /* Account information card */
  .info-list{display:flex;flex-direction:column}
  .info-row{display:flex;justify-content:space-between;align-items:baseline;gap:16px;padding:12px 0;border-bottom:1px solid var(--border)}
  .info-row:last-child{border-bottom:none}
  .info-label{font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);flex-shrink:0}
  .info-value{font-size:14px;font-weight:500;color:var(--text);text-align:right;overflow-wrap:anywhere;word-break:break-word;min-width:0}
  .profile-error-box{display:flex;flex-direction:column;align-items:flex-start;gap:12px;padding:12px 0}
  .profile-error-box p{margin:0}

  /* Edit username & Change password fields */
  .field{max-width:440px;margin-top:16px}
  .field:first-child{margin-top:0}
  .field label{display:block;font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);margin-bottom:8px}
  .field input{width:100%;padding:10px 12px;color:var(--text);background:var(--raised);border:1px solid var(--border);border-radius:7px;min-height:44px}
  .field input:focus{outline:none;border-color:var(--accent)}
  .field .error{margin:6px 0 0;font-size:13px}
  #username-status,#password-status{margin:12px 0 0}
  #username-status:empty,#password-status:empty{margin:0}

  @media(max-width:980px){
    .shell>.side{display:none}
    .menu-toggle,#mobile-menu .menu-close{display:inline-flex}
    main{padding:24px 16px}
    .card{padding:20px}
  }

  @media(max-width:700px){
    .topbar #menu-toggle,#menu-toggle{display:none!important}
    main{padding:16px 12px 110px;max-width:100%}
    .card{padding:16px;border-radius:10px}
    .info-row{flex-direction:column;align-items:flex-start;gap:4px;padding:10px 0}
    .info-value{text-align:left;width:100%}
    .field{max-width:100%}
    .field input{width:100%}
  }
</style>
<?php appearance_head(''); ?>
</head>
<body>
<div class="shell">
  <aside class="side">
    <div class="brand"><span class="cup"></span>slushie<button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

    <h6>Workspace</h6>
    <div class="ws"><span>Personal</span><span>&#9662;</span></div>

    <h6>Your money</h6>
    <nav class="nav">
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

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
      </button>
      <span>Profile</span>
      <?php appearance_controls(); ?>
    </div>
    <?php appearance_feedback(); ?>
    <main>
      <h1>Profile</h1>

      <!-- Profile Picture Section -->
      <section class="card" aria-label="Profile picture">
        <h2>Profile Picture</h2>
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
      </section>

      <!-- Account Information Section -->
      <section class="card" aria-label="Account information" id="account-info-section">
        <h2>Account Information</h2>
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
      </section>

      <!-- Edit Username Section -->
      <section class="card" aria-label="Edit username">
        <h2>Edit Username</h2>
        <form id="username-form" novalidate>
          <div class="field">
            <label for="edit-username-input">New username</label>
            <input id="edit-username-input" type="text" autocomplete="username" placeholder="Enter new username" aria-describedby="edit-username-error">
            <p class="error" id="edit-username-error" hidden></p>
          </div>
          <button type="submit" class="primary" id="save-username">Save Username</button>
          <p id="username-status" role="status" aria-live="polite"></p>
        </form>
      </section>

      <!-- Change Password Section -->
      <section class="card" aria-label="Change password">
        <h2>Change password</h2>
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
      </section>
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
<dialog id="mobile-menu" aria-label="Navigation menu"></dialog>

<script type="module" src="profile.js"></script>
<script type="module" src="change_password.js"></script>
<script type="module" src="avatar.js"></script>
</body>
</html>
