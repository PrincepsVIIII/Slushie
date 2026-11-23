<?php
declare(strict_types=1);

require_once __DIR__ . '/../partials/appearance.php';
require_once __DIR__ . '/../backend/auth/session.php';
$userId = auth_require_login();
require_once __DIR__ . '/../backend/db.php';
require_once __DIR__ . '/../partials/icons.php';
$username = 'Account';
try {
    $pdo = db();
    require_once __DIR__ . '/../backend/profile.php';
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
} catch (Throwable $error) { /* The picker reports API errors inline. */ }
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Settings · Slushie</title>
<style>
  :root{
    --canvas:#101214; --sidebar:#141719; --surface:#191d20; --raised:#22272b;
    --border:#30363a; --text:#f4f5f5; --muted:#a1aaaf; --subtle:#748087;
    --accent:#ff8968; --accent-tint:#35221d; --success:#97cfb3;
    --success-tint:#1e2b26; --warn:#e8b17a;
  }
  *{box-sizing:border-box;margin:0;padding:0}
  body{background:var(--canvas);color:var(--text);
       font-family:system-ui,-apple-system,"Segoe UI",sans-serif;font-size:14px}
  a{color:inherit;text-decoration:none}
  .shell{display:flex;min-height:100vh}

  /* ---------------- sidebar ---------------- */
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);
        border-right:1px solid var(--border);display:flex;flex-direction:column;padding:18px 0}
  /* Keep the sidebar pinned to the window so it looks and sits the same on every page,
     however long the page is, and reserve the scrollbar space so nothing shifts sideways. */
  .side{position:sticky;top:0;height:100vh;overflow-y:auto}
  html{scrollbar-gutter:stable}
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
       border-top:1px solid var(--border)}
  .who .av{width:27px;height:27px;border-radius:50%;background:var(--raised);
           display:flex;align-items:center;justify-content:center;
           font-size:10px;color:var(--muted);flex:0 0 27px}
  .who small{display:block;color:var(--subtle);font-size:11px}


  [hidden]{display:none!important}button,input{font:inherit}button{cursor:pointer}
  :focus-visible{outline:2px solid var(--accent);outline-offset:3px}
  .main{flex:1;min-width:0}.topbar{display:flex;align-items:center;gap:12px;padding:12px 26px;border-bottom:1px solid var(--border);color:var(--muted)}
  main{padding:26px;max-width:760px}h1{font-size:25px;margin-bottom:8px}h2{font-size:17px;margin-bottom:16px}
  p{line-height:1.6;margin:12px 0;color:var(--muted)}.card{margin-top:24px;padding:24px;background:var(--surface);border:1px solid var(--border);border-radius:11px}
  label{display:block;margin-bottom:8px}.picker{position:relative;max-width:440px}
  button,input{padding:10px 12px;color:var(--text);background:var(--raised);border:1px solid var(--border);border-radius:7px;min-height:44px}
  button:disabled{opacity:.5;cursor:default}.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#1a0f0a);font-weight:600;margin-top:16px}
  #currency-picker{width:100%;text-align:left;overflow-wrap:anywhere}#currency-dropdown{position:absolute;z-index:2;top:calc(100% + 6px);width:100%;background:var(--raised);border:1px solid var(--border);border-radius:8px;padding:8px;box-shadow:0 8px 24px #0006}
  #currency-search{width:100%}#currency-list{max-height:260px;overflow-y:auto;margin-top:8px;list-style:none}
  [role=option]{padding:10px;border-radius:5px;cursor:pointer;overflow-wrap:anywhere}[role=option].active{outline:2px solid var(--focus-ring);outline-offset:-2px;background:var(--surface)}[role=option][aria-selected=true]{color:var(--accent);background:var(--accent-tint);font-weight:600}
  .error{color:var(--accent)}.success{color:var(--success)}#menu-toggle,#menu-close{display:none}.who{overflow-wrap:anywhere}
  #mobile-menu{position:fixed;inset:0;width:100%;height:100dvh;max-width:none;max-height:none;margin:0;padding:0;border:0;background:var(--sidebar);color:var(--text)}
  #mobile-menu .side{display:flex;position:static;width:100%;height:auto;min-height:100%;border:0}#mobile-menu::backdrop{background:var(--sidebar)}
  @media(max-width:980px){.shell>.side{display:none}#menu-toggle,#menu-close{display:block}#menu-close{margin-left:auto}main{padding:24px 16px}.card{padding:20px}}
  /* Income range (card #324) */ #income-range-select{display:block;width:100%;max-width:440px;padding:10px 12px;color:var(--text);background:var(--raised);border:1px solid var(--border);border-radius:7px;min-height:44px;font:inherit}#income-range-status:empty{display:none}
  /* Change password (card #259) */ .field{max-width:440px;margin-top:16px}.field:first-child{margin-top:0}.field input{width:100%}.field .error{margin:6px 0 0;font-size:13px}#password-status,#username-status{margin:12px 0 0}#password-status:empty,#username-status:empty{margin:0}
</style>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<!-- Same look as the redesigned Overview (sidebar, sections, type) -->
<link rel="stylesheet" href="slushie-theme.css">
<link rel="stylesheet" href="settings-visuals.css">
<?php appearance_head(''); ?>
</head>
<body>
<div class="shell">
  <aside class="side">
    <div class="brand"><img class="wordmark" src="assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="assets/logo/cup-dark.png" alt="" width="24" height="40"><button type="button" id="menu-close" aria-label="Close navigation menu">×</button></div>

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
        <a class="on" href="settings.php" aria-current="page"><?= slushie_icon('settings') ?>Settings</a>
        <a href="../help.php"><?= slushie_icon('help') ?>Help &amp; support</a>
      </nav>
      <a class="who" href="profile.php">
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
    <div class="topbar"><button type="button" id="menu-toggle" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-expanded="false">☰</button><span>Settings</span><?php appearance_controls(); ?></div>
    <?php appearance_feedback(); ?>
    <main>
      <h1>Settings</h1>
      <p>Choose the currency for your money.</p>
      <section class="card" aria-labelledby="currency-title">
        <h2 id="currency-title">Display and input currency</h2>
        <form id="settings-form">
          <label id="currency-label" for="currency-picker">Currency</label>
          <div class="picker" id="picker">
            <button type="button" id="currency-picker" aria-haspopup="listbox" aria-expanded="false" aria-controls="currency-dropdown" disabled>Loading currencies…</button>
            <div id="currency-dropdown" hidden>
              <label for="currency-search">Search currencies</label>
              <input id="currency-search" type="search" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="currency-list" autocomplete="off" maxlength="100" placeholder="Search by code, name or symbol">
              <ul id="currency-list" role="listbox" aria-labelledby="currency-label"></ul>
              <p id="no-currencies" role="status" hidden>No currencies found.</p>
            </div>
          </div>
          <button type="submit" class="primary" id="save-currency" disabled>Save</button>
          <p class="error" id="settings-error" role="alert" hidden></p>
          <button type="button" id="retry-settings" hidden>Retry</button>
          <?php if (isset($_GET['saved'])): ?><p class="success" role="status">Currency saved.</p><?php endif; ?>
        </form>
        <p>Fixed exchange rates are dated October 8, 2026. Your original amounts and currencies are preserved. New amounts and imports use your selected currency.</p>
        <p>1 Slushie = US$2.25.</p>
      </section>
      <!-- Income range for the Peer Benchmark on Spending Analytics (user story #52, card #324) -->
      <section class="card" aria-labelledby="income-range-title">
        <h2 id="income-range-title">Income range</h2>
        <form id="income-range-form">
          <label for="income-range-select">Yearly household income before taxes</label>
          <select id="income-range-select" disabled><option value="">Loading income ranges…</option></select>
          <button type="submit" class="primary" id="save-income-range" disabled>Save income range</button>
          <p class="success" id="income-range-status" role="status" aria-live="polite"></p>
          <p class="error" id="income-range-error" role="alert" hidden></p>
        </form>
        <p>Spending Analytics compares your spending with people in this range.</p>
      </section>
      <section class="card" aria-labelledby="username-title">
        <h2 id="username-title">Change username</h2>
        <form id="username-form" novalidate>
          <div class="field">
            <label for="new-username">New username</label>
            <input id="new-username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" aria-describedby="new-username-error">
            <p class="error" id="new-username-error" hidden></p>
          </div>
          <div class="field">
            <label for="username-current-password">Current password</label>
            <input id="username-current-password" type="password" autocomplete="current-password" aria-describedby="username-current-password-error">
            <p class="error" id="username-current-password-error" hidden></p>
          </div>
          <button type="submit" class="primary" id="change-username">Change username</button>
          <p id="username-status" role="status" aria-live="polite"></p>
        </form>
      </section>
      <section class="card" aria-labelledby="password-title">
        <h2 id="password-title">Change password</h2>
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
<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="../overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a href="../transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a href="../budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a href="../goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="mobile-menu" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>
<dialog id="mobile-menu" aria-label="Navigation menu"></dialog>
<?php require __DIR__ . '/../partials/money.php'; ?>
<script type="module" src="settings.js"></script>
<script type="module" src="change_username.js"></script>
<script type="module" src="change_password.js"></script>
<script type="module" src="income-range.js"></script>
<script type="module" src="avatar.js"></script>
<script type="module">
// Phone bottom bar: "More pages" opens the same menu as the Menu button
document.getElementById('bottom-more').addEventListener('click', () => document.getElementById('menu-toggle').click());
</script>
<script type="module" src="settings-visuals.js"></script>
</body>
</html>
