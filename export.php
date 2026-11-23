<?php
/**
 * Slushie - Export Data
 * Card #305: data export screen (frontend; user story #44).
 *
 * Same sidebar, CSS tokens, top bar and mobile menu as overview.php, with the
 * theme includes from overview.php. Logged-out visitors get a 303 to the
 * login page.
 *
 * Three cards (Transaction History, Goals & Progress, Milestones Met) and a
 * Complete Archive section. Each download button is a plain link to
 * api/export.php?type=transactions|goals|milestones|all (card #306), so the
 * browser downloads the file. frontend/export.js reads
 * api/export.php?view=summary to fill in the counts and lists, and shows an
 * error banner with Try again when that request fails.
 */

declare(strict_types=1);

require_once __DIR__ . '/partials/appearance.php';

require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/auth/session.php';
require_once __DIR__ . '/partials/icons.php';

// Logged-out visitors: send them to this folder's login page (same guard as goals.php).
if (auth_user_id() === null) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    header('Location: ' . $base . '/frontend/login.php', true, 303);
    exit;
}
$userId = auth_require_login();

function e(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

$username = 'there';
try {
    $pdo = db();
    require_once __DIR__ . '/backend/profile.php';
    profile_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT username, display_username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($userRow) {
        [$derivedUsername] = profile_derive_username_and_email(
            (string) ($userRow['username'] ?? ''),
            isset($userRow['display_username']) && is_string($userRow['display_username']) ? $userRow['display_username'] : null
        );
        $username = $derivedUsername;
    } else {
        $username = 'there';
    }
} catch (Throwable $err) {
    // Only the sidebar name depends on this; the export cards load on their own.
    error_log('Slushie export page error: ' . $err->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Export Data · Slushie</title>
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
       font-family:system-ui,-apple-system,"Segoe UI",sans-serif;font-size:14px}
  a{color:inherit;text-decoration:none}
  .shell{display:flex;min-height:100vh}

  /* ---------------- sidebar (same as overview.php) ---------------- */
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);
        border-right:1px solid var(--border);display:flex;flex-direction:column;padding:18px 0}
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
  .side .nav button{min-height:auto;height:auto}
  .ic{width:16px;height:16px;flex:0 0 16px;opacity:.7;transition:opacity .15s}
  .nav a:hover .ic,.nav button:hover .ic,.nav a.on .ic{opacity:1}
  .side .foot{margin-top:auto;padding:0 10px}
  .who{display:flex;align-items:center;gap:9px;margin:14px 8px 0;padding-top:14px;
       border-top:1px solid var(--border)}
  .who .av{width:27px;height:27px;border-radius:50%;background:var(--raised);
           display:flex;align-items:center;justify-content:center;
           font-size:10px;color:var(--muted);flex:0 0 27px}
  .who small{display:block;color:var(--subtle);font-size:11px}

  /* ---------------- main ---------------- */
  .main{flex:1;min-width:0;display:flex;flex-direction:column}
  .topbar{display:flex;align-items:center;justify-content:space-between;
          padding:0 26px;min-height:44px;border-bottom:1px solid var(--border);color:var(--muted)}
  .wrap{padding:26px;max-width:1680px;width:100%}

  /* header and buttons (same as overview.php) */
  .head{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;margin-bottom:22px}
  .head h1{font-size:26px;font-weight:700;letter-spacing:-.4px;margin-bottom:3px}
  .head p{color:var(--muted)}
  .btn{display:inline-block;padding:8px 15px;border-radius:7px;
       border:1px solid var(--border);background:var(--raised);
       color:var(--text);font-size:13px;cursor:pointer;font-family:inherit}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#1a0f0a);font-weight:600}

  .card{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:17px 19px}
  .card .ch{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:16px}
  .card .ch h2{font-size:15px;font-weight:600}

  .topbar{gap:12px}.topbar .page-name{margin-right:auto}
  .menu-toggle,.menu-close{display:none;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;background:transparent;color:var(--text);cursor:pointer;flex-shrink:0}
  .menu-toggle svg,.menu-close svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round}.menu-close{margin-left:auto}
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

  @media (max-width:980px){.side{display:none}.head{flex-wrap:wrap}.menu-toggle,.mobile-menu .menu-close{display:inline-flex}}

  /* ================= Slushie theme for Overview consistency ================= */
  body{--canvas:#000;--surface:#11161D;--raised:#1A212B;--border:#2A3441;--text:#fff;--muted:#8E9AAA;--subtle:#8E9AAA;
       --success:#22C55E;--grape:#9B8AFB;--sidebar:#16284F}
  :root[data-mode="light"] body{--canvas:#fff;--surface:#F3F7FB;--raised:#E8EEF5;--border:#DCE5EE;--text:#16284F;--muted:#5B6B82;--subtle:#5B6B82;
       --success:#22C55E;--sidebar:#16284F}
  :root[data-mode="light"] body{--grape-tint:rgba(155,138,251,.26);--grape-text:#7a66f0;--blue-text:var(--accent)}

  @media (min-width:981px){.shell{background:linear-gradient(90deg,var(--sidebar) 0 212px,transparent 212px)}}
  .side{background:var(--sidebar);border-right:0;color:#C9D3E3}
  .brand{padding-bottom:22px}.brand .wordmark{display:block;height:40px;width:auto}
  .side h6{color:#8FA3C7}
  .ws{background:rgba(255,255,255,.08);border-color:transparent;color:#C9D3E3}
  .nav a,.nav button{color:#C9D3E3}
  .nav a:hover,.nav button:hover{background:rgba(255,255,255,.08);color:#fff}
  .nav a.on{background:color-mix(in srgb,var(--accent) 28%,transparent);color:#fff}
  .who{border-top-color:rgba(255,255,255,.14);color:#fff}.who small{color:#8FA3C7}.who .av{background:rgba(255,255,255,.12);color:#fff}
  .mobile-menu,.mobile-menu::backdrop{background:var(--sidebar)}

  .brand .cup-mark{display:none;height:36px;width:auto}

  /* ---------- sidebar matches the mode: black in dark mode, white in light mode ---------- */
  body{--sidebar:#000;--side-text:#C9D3E3;--side-muted:#8E9AAA;--side-strong:#fff;--side-hover:rgba(255,255,255,.08);--side-line:#2A3441}
  :root[data-mode="light"] body{--sidebar:#fff;--side-text:#44546A;--side-muted:#5B6B82;--side-strong:#16284F;--side-hover:rgba(22,40,79,.06);--side-line:#DCE5EE}
  .side{background:var(--sidebar);color:var(--side-text);border-right:1px solid var(--side-line)}
  .side h6,.who small{color:var(--side-muted)}
  .nav a,.nav button,.bottom-nav a,.bottom-nav button{color:var(--side-text)}
  .nav a:hover,.nav button:hover{background:var(--side-hover);color:var(--side-strong)}
  .nav a.on,.bottom-nav a.on{background:color-mix(in srgb,var(--accent) 22%,transparent);color:var(--side-strong)}
  .who{border-top-color:var(--side-line);color:var(--side-strong)}
  .who .av{background:var(--side-hover);color:var(--side-strong)}
  .bottom-nav{border-top:1px solid var(--side-line)}
  :root[data-mode="light"] .brand .wordmark{content:url(frontend/assets/logo/wordmark-light.png)}
  :root[data-mode="light"] .brand .cup-mark{content:url(frontend/assets/logo/cup-light.png)}

  /* Financial Planning and Wish List are part of Goals: their sidebar links only show while you're in Goals */
  .nav:not(:has(a.on:is([href$="goals.php"],[href$="financial-planning.php"],[href$="wish-list.php"])))
    a.sub:is([href$="financial-planning.php"],[href$="wish-list.php"]){display:none}

  /* phone bottom bar (hidden above 700px) */
  .bottom-nav{display:none}

  @media (min-width:701px) and (max-width:980px){
    /* tablet: icon-only sidebar */
    .shell>.side,.side{display:flex!important;width:68px;flex:0 0 68px;padding:16px 0;align-items:center}
    .side .brand{padding:0 0 18px;justify-content:center}
    .side .brand .wordmark{display:none}
    .side .brand .cup-mark{display:block}
    .side h6,.side .ws,.side .nav a.sub,.side .who div{display:none}
    .side .nav{padding:0 10px;align-items:center}
    .side .nav a,.side .nav button{font-size:0;justify-content:center;width:44px;height:40px;padding:0;gap:0}
    .side .nav .ic{width:20px;height:20px;flex:0 0 20px;opacity:1}
    .side .who{justify-content:center;margin:12px 0 0}
    .menu-toggle{display:none!important}
    .shell{background:linear-gradient(90deg,var(--sidebar) 0 68px,transparent 68px)}
  }

  @media (max-width:700px){
    .shell>.side,.side{display:none}
    .topbar #menu-toggle,#menu-toggle{display:none!important}
    .bottom-nav{display:flex;justify-content:space-around;align-items:center;position:fixed;left:0;right:0;bottom:0;z-index:20;
      background:var(--sidebar);padding:8px 0 calc(8px + env(safe-area-inset-bottom))}
    .bottom-nav a,.bottom-nav button{display:flex;align-items:center;justify-content:center;width:48px;height:44px;border-radius:10px;
      color:#C9D3E3;background:none;border:0;cursor:pointer}
    .bottom-nav a.on{color:#fff;background:color-mix(in srgb,var(--accent) 28%,transparent)}
    .bottom-nav .ic{width:22px;height:22px;flex:0 0 22px;opacity:1}
    .bottom-nav svg{width:22px;height:22px;fill:currentColor}
    .bottom-nav .ic{fill:none}
    .wrap{padding-bottom:96px}
  }

  /* One font and one type scale */
  body,button,input{font-family:"Inter",system-ui,-apple-system,"Segoe UI",sans-serif}
</style>
<link rel="stylesheet" href="frontend/export.css">
<?php appearance_head(); ?>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side" id="sidebar">
    <div class="brand"><img class="wordmark" src="frontend/assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="frontend/assets/logo/cup-dark.png" alt="" width="24" height="40"><button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

    <h6>Your money</h6>
    <nav class="nav" aria-label="Main navigation">
      <a href="overview.php"><?= slushie_icon('overview') ?>Overview</a>
      <a href="accounts.php"><?= slushie_icon('accounts') ?>Accounts</a>
      <a href="transactions.php"><?= slushie_icon('transactions') ?>Transactions</a>
      <a href="budgets.php"><?= slushie_icon('budgets') ?>Budgets</a>
      <a href="spending-calendar.php"><?= slushie_icon('calendar') ?>Spending Calendar</a>
      <a href="spending-analytics.php"><?= slushie_icon('analytics') ?>Spending Analytics</a>
      <a href="financial-health.php"><?= slushie_icon('health') ?>Financial Health</a>
      <a href="goals.php"><?= slushie_icon('goals') ?>Goals</a>
      <a class="sub" href="financial-planning.php">Financial Planning</a>
      <a class="sub" href="wish-list.php">Wish List</a>
      <a href="subscriptions.php"><?= slushie_icon('subscriptions') ?>Subscriptions</a>
    </nav>

    <div class="foot">
      <nav class="nav">
        <a href="frontend/settings.php"><?= slushie_icon('settings') ?>Settings</a>
        <a href="help.php"><?= slushie_icon('help') ?>Help &amp; support</a>
      </nav>
      <a class="who" href="frontend/profile.php">
        <span class="av"><?= e(strtoupper(substr($username, 0, 2))) ?></span>
        <div>
          <span id="sidebar-username"><?= e($username) ?></span>
          <small>Personal account</small>
        </div>
      </a>
      <form class="nav" style="margin-top:6px" method="post" action="api/logout.php">
        <button type="submit"><?= slushie_icon('logout') ?>Log out</button>
      </form>
    </div>
  </aside>

  <!-- ==================== MAIN ==================== -->
  <div class="main">
    <div class="topbar"><button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name">Export Data</span><?php appearance_controls(); ?></div>
    <?php appearance_feedback(); ?>

    <div class="wrap">

      <div class="head">
        <div>
          <h1>Export Data</h1>
          <p>Download a copy of your transactions, goals and milestones.</p>
        </div>
      </div>

      <div class="export-error" id="export-error" role="alert" hidden>
        <p id="export-error-text">Could not load export options right now.</p>
        <button type="button" class="btn" id="export-retry">Try again</button>
      </div>

      <div class="export-cards" id="export-cards" aria-busy="true">

        <section class="card export-card" id="export-transactions" aria-labelledby="export-transactions-title">
          <div class="ch"><h2 id="export-transactions-title">Transaction History</h2></div>
          <p class="export-summary" id="export-transactions-summary">Loading...</p>
          <a class="btn primary export-btn" id="btn-export-transactions" href="api/export.php?type=transactions">Download Transactions</a>
        </section>

        <section class="card export-card" id="export-goals" aria-labelledby="export-goals-title">
          <div class="ch"><h2 id="export-goals-title">Goals &amp; Progress</h2></div>
          <p class="export-summary" id="export-goals-summary">Loading...</p>
          <ul class="export-list" id="export-goals-list" aria-label="Active goals" hidden></ul>
          <a class="btn primary export-btn" id="btn-export-goals" href="api/export.php?type=goals">Download Goals</a>
        </section>

        <section class="card export-card" id="export-milestones" aria-labelledby="export-milestones-title">
          <div class="ch"><h2 id="export-milestones-title">Milestones Met</h2></div>
          <p class="export-summary" id="export-milestones-summary">Loading...</p>
          <ul class="export-list" id="export-milestones-list" aria-label="Milestones met" hidden></ul>
          <a class="btn primary export-btn" id="btn-export-milestones" href="api/export.php?type=milestones">Download Milestones</a>
        </section>

      </div>

      <section class="card export-archive" id="export-archive" aria-labelledby="export-archive-title">
        <div>
          <h2 id="export-archive-title">Complete Archive</h2>
          <p>Everything above in one JSON file: transactions, goals and milestones.</p>
        </div>
        <a class="btn primary export-btn" id="btn-export-all" href="api/export.php?type=all">Download All Data</a>
      </section>

    </div>
  </div>
</div>

<!-- Mobile bottom navigation bar -->
<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a href="transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a href="budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a href="goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="mobile-menu" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>

<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>
<script>
const menu = document.getElementById('mobile-menu'), menuToggle = document.getElementById('menu-toggle');
const sidebar = document.querySelector('.side'), mobile = window.matchMedia('(max-width:980px)');
menuToggle.onclick = () => { menu.append(sidebar); menu.showModal(); menuToggle.setAttribute('aria-expanded','true'); document.getElementById('menu-close').focus(); };
document.getElementById('menu-close').onclick = () => menu.close();
const bottomMore = document.getElementById('bottom-more');
if (bottomMore) {
  bottomMore.onclick = () => menuToggle.click();
}
menu.onclose = () => { document.querySelector('.shell').prepend(sidebar); menuToggle.setAttribute('aria-expanded','false'); (mobile.matches ? (bottomMore || menuToggle) : sidebar.querySelector('a')).focus(); };
menu.onclick = event => { if (event.target.closest('a')) menu.close(); };
mobile.addEventListener('change', () => { if (!mobile.matches && menu.open) menu.close(); });
window.addEventListener('pageshow', () => { if (menu.open) menu.close(); else if (sidebar.parentElement === menu) menu.onclose(); });
</script>
<script type="module" src="frontend/export.js"></script>
<script type="module" src="frontend/avatar.js"></script>
</body>
</html>
