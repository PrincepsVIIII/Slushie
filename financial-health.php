<?php
/**
 * Slushie - Financial Health
 * Card #273: Emergency fund card (how many months savings will last).
 *
 * Same sidebar, tokens and top bar as accounts.php, with Financial Health active.
 * Gated with auth_require_login().
 *
 * DATA: the card loads GET api/months_covered.php?username=<username>, which returns
 * {savings, essential_monthly, months_covered} (backend card #272). months_covered
 * is a number (shown to one decimal) or null when there is no essential spending.
 */

declare(strict_types=1);

require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/auth/session.php';
require_once __DIR__ . '/partials/icons.php';

if (auth_user_id() === null) {
    $base = auth_base_path();
    header('Location: ' . $base . '/frontend/login.php', true, 303);
    exit;
}
$userId = auth_require_login();

function e(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$username = 'there';
try {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $username = (string) ($stmt->fetchColumn() ?: 'there');
} catch (Throwable $ex) {
    // Keep the page available; the card reports loading failures inline.
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Financial Health</title>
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
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);
        border-right:1px solid var(--border);display:flex;flex-direction:column;padding:18px 0;
        position:sticky;top:0;height:100vh;overflow-y:auto}
  html{scrollbar-gutter:stable}
  .brand{display:flex;align-items:center;gap:9px;padding:0 18px 20px;font-size:17px;font-weight:600}
  .brand .cup{width:22px;height:22px;border-radius:5px;background:var(--accent);flex:0 0 22px}
  .side h6{font-size:10px;letter-spacing:.8px;color:var(--subtle);text-transform:uppercase;padding:0 18px;margin-bottom:8px}
  .ws{margin:0 14px 22px;padding:9px 11px;background:var(--raised);border:1px solid var(--border);
      border-radius:7px;color:var(--muted);display:flex;justify-content:space-between;align-items:center}
  .nav{display:flex;flex-direction:column;gap:1px;padding:0 10px}
  .nav a{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:7px;color:var(--muted)}
  .nav a:hover{background:var(--raised);color:var(--text)}
  .nav a.on{background:var(--accent-tint);color:var(--accent);font-weight:600}
  .nav a.sub{padding-left:38px;font-size:13px}
  .nav button{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:7px;color:var(--muted);
              width:100%;background:none;border:0;font:inherit;font-size:14px;text-align:left;cursor:pointer}
  .nav button:hover{background:var(--raised);color:var(--text)}
  .ic{width:16px;height:16px;flex:0 0 16px;opacity:.7;transition:opacity .15s}
  .nav a:hover .ic,.nav button:hover .ic,.nav a.on .ic{opacity:1}
  .side .foot{margin-top:auto;padding:0 10px}
  .who{display:flex;align-items:center;gap:9px;margin:14px 8px 0;padding-top:14px;border-top:1px solid var(--border)}
  .who .av{width:27px;height:27px;border-radius:50%;background:var(--raised);display:flex;align-items:center;
           justify-content:center;font-size:10px;color:var(--muted);flex:0 0 27px}
  .who small{display:block;color:var(--subtle);font-size:11px}

  .main{flex:1;min-width:0;display:flex;flex-direction:column}
  .topbar{display:flex;align-items:center;justify-content:space-between;padding:12px 26px;
          border-bottom:1px solid var(--border);color:var(--muted)}
  .wrap{padding:26px;max-width:1240px;width:100%}
  .head{margin-bottom:22px}
  .head h1{font-size:25px;font-weight:600;margin-bottom:3px}
  .head p{color:var(--muted)}
  .head-row{display:flex;align-items:flex-start;justify-content:space-between;gap:16px}

  .card{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:17px 19px;margin-bottom:20px}
  .card .ch{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:16px}
  .card .ch h2{font-size:15px;font-weight:600}
  .card .ch .total{font-variant-numeric:tabular-nums;font-weight:600}




         justify-content:center;padding:20px;z-index:50}
             padding:22px 24px;width:100%;max-width:400px;max-height:90vh;overflow-y:auto}
        border:1px solid var(--border);border-radius:7px;font:inherit;color-scheme:dark}
  .btn{display:inline-block;padding:8px 15px;border-radius:7px;border:1px solid var(--border);
       background:var(--raised);color:var(--text);font-size:13px;cursor:pointer;font-family:inherit}
  .btn:hover{filter:brightness(1.12)}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:#1a0f0a;font-weight:600}
  .btn:focus-visible{outline:2px solid #fff;outline-offset:2px}
  .btn.danger{color:#ff9d9d;border-color:#7a3a3a;background:#2a1717}
  .btn.danger.solid{background:#d9534f;border-color:#d9534f;color:#fff;font-weight:600}

  .menu-toggle,.menu-close{display:none;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;background:transparent;color:var(--text);cursor:pointer;flex-shrink:0}
  .menu-toggle svg,.menu-close svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round}
  .menu-close{margin-left:auto}
  .menu-toggle:focus-visible,.menu-close:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
  .topbar .page-name{margin-right:auto}
  .mobile-menu{position:fixed;inset:0;width:100%;max-width:none;height:100dvh;max-height:none;margin:0;padding:0;border:0;border-radius:0;background:var(--sidebar);color:var(--text);overflow-y:auto;overscroll-behavior:contain}
  .mobile-menu::backdrop{background:var(--sidebar)}
  html:has(.mobile-menu[open]){overflow:hidden}
  .mobile-menu .side{display:flex;position:static;width:100%;height:auto;min-height:100%;border:0;overflow-y:visible;padding:calc(20px + env(safe-area-inset-top)) env(safe-area-inset-right) calc(24px + env(safe-area-inset-bottom)) env(safe-area-inset-left)}
  .mobile-menu .brand{padding:0 24px 28px;font-size:28px;gap:12px}.mobile-menu .cup{width:44px;height:44px;flex:0 0 44px;background:none}.mobile-menu .cup::before{content:"🥤";font-size:36px}
  .mobile-menu h6{padding:0 24px;margin-bottom:12px;font-size:12px}.mobile-menu .ws{margin:0 24px 28px;padding:14px 16px;font-size:17px}
  .mobile-menu .nav{gap:4px}.mobile-menu .nav a,.mobile-menu .nav button{min-height:56px;padding:12px 14px;font-size:17px;gap:16px}.mobile-menu .nav a.sub{padding-left:52px}
  .mobile-menu .ic{width:22px;height:22px;flex:0 0 22px;border:0;opacity:1}.mobile-menu .foot{padding-top:24px}
  .nav a:focus-visible,.nav button:focus-visible{outline:2px solid var(--accent);outline-offset:-2px}
  @media (max-width:980px){.shell>.side{display:none}.menu-toggle,.mobile-menu .menu-close{display:inline-flex}}
  .tile .lbl{font-size:10px;letter-spacing:.7px;color:var(--subtle);text-transform:uppercase;margin-bottom:9px}
  .health-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:20px}
  .health-grid .card{margin-bottom:0;min-width:0}
  .ef-value{display:flex;align-items:baseline;flex-wrap:wrap;gap:6px 8px}
  .ef-number{font-size:34px;font-weight:600;letter-spacing:-.5px;font-variant-numeric:tabular-nums;line-height:1.1}
  .ef-unit{font-size:16px;font-weight:600;color:var(--muted)}
  .ef-caption{color:var(--muted);font-size:13px;margin-top:6px}
  .ef-message{color:var(--muted);font-size:14px;line-height:1.5;overflow-wrap:anywhere}
  .ef-error{color:#ff9d9d;font-size:14px;margin-bottom:12px}
  .ef-state[hidden],.ef-error[hidden],#ef-retry[hidden]{display:none}
  @media (max-width:600px){.wrap{padding:20px 16px}.topbar{padding:8px 16px}.health-grid{grid-template-columns:minmax(0,1fr)}.ef-number{font-size:30px}}
</style>
</head>
<body>
<div class="shell">

  <aside class="side" id="sidebar">
    <div class="brand"><span class="cup" aria-hidden="true"></span>slushie<button type="button" class="menu-close" id="menu-close" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

    <h6>Workspace</h6>
    <div class="ws"><span>Personal</span><span>&#9662;</span></div>

    <h6>Your money</h6>
    <nav class="nav" aria-label="Main navigation">
      <a href="overview.php"><?= slushie_icon('overview') ?>Overview</a>
      <a href="accounts.php"><?= slushie_icon('accounts') ?>Accounts</a>
      <a href="transactions.php"><?= slushie_icon('transactions') ?>Transactions</a>
      <a href="budgets.php"><?= slushie_icon('budgets') ?>Budgets</a>
      <a href="spending-calendar.php"><?= slushie_icon('calendar') ?>Spending Calendar</a>
      <a href="spending-analytics.php"><?= slushie_icon('analytics') ?>Spending Analytics</a>
      <a class="on" href="financial-health.php" aria-current="page"><?= slushie_icon('health') ?>Financial Health</a>
      <a href="goals.php"><?= slushie_icon('goals') ?>Goals</a>
      <a class="sub" href="financial-planning.php">Financial Planning</a>
      <a href="subscriptions.php"><?= slushie_icon('subscriptions') ?>Subscriptions</a>
    </nav>

    <div class="foot">
      <nav class="nav">
        <a href="frontend/settings.php"><?= slushie_icon('settings') ?>Settings</a>
        <a href="help.php"><?= slushie_icon('help') ?>Help &amp; support</a>
      </nav>
      <div class="who">
        <span class="av"><?= e(strtoupper(substr($username, 0, 2))) ?></span>
        <div>
          <?= e($username) ?>
          <small>Personal account</small>
        </div>
      </div>
      <form class="nav" style="margin-top:6px" method="post" action="api/logout.php">
        <button type="submit"><?= slushie_icon('logout') ?>Log out</button>
      </form>
    </div>
  </aside>

  <div class="main">
    <div class="topbar"><button type="button" class="menu-toggle" id="menu-toggle" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name">Financial Health</span><span>&#9788;</span></div>

    <div class="wrap">
      <div class="head">
        <h1>Financial Health</h1>
        <p>See how your savings hold up.</p>
      </div>

      <div class="health-grid">
        <section class="card" id="emergency-fund" aria-labelledby="ef-title" aria-busy="true">
          <div class="ch"><h2 id="ef-title">Emergency fund</h2></div>
          <p class="ef-message ef-state" id="ef-loading">Loading…</p>
          <div class="ef-error" id="ef-error" role="alert" hidden></div>
          <button type="button" class="btn" id="ef-retry" hidden>Try again</button>
          <div class="ef-state" id="ef-months" hidden>
            <div class="ef-value"><span class="ef-number" id="ef-number"></span><span class="ef-unit">mo</span></div>
            <div class="ef-caption">of expenses covered</div>
          </div>
          <p class="ef-message ef-state" id="ef-empty" hidden>Add your essential expenses to see how long your savings will last.</p>
        </section>
      </div>
    </div>
  </div>
</div>

<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>

<script>
(function () {
  'use strict';
  var menu = document.getElementById('mobile-menu');
  var menuToggle = document.getElementById('menu-toggle');
  var sidebar = document.querySelector('.side');
  var mobile = window.matchMedia('(max-width:980px)');
  menuToggle.addEventListener('click', function () {
    if (menu.open) return;
    menu.append(sidebar);
    menu.showModal();
    menuToggle.setAttribute('aria-expanded', 'true');
    document.getElementById('menu-close').focus();
  });
  document.getElementById('menu-close').addEventListener('click', function () { menu.close(); });
  menu.addEventListener('keydown', function (event) {
    if (event.key !== 'Tab') return;
    var controls = Array.from(menu.querySelectorAll('a[href], button:not(:disabled)'))
      .filter(function (node) { return node.getClientRects().length > 0; });
    var first = controls[0], last = controls[controls.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault(); last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault(); first.focus();
    }
  });
  menu.addEventListener('close', function () {
    if (menu.open) return;
    document.querySelector('.shell').prepend(sidebar);
    menuToggle.setAttribute('aria-expanded', 'false');
    (mobile.matches ? menuToggle : sidebar.querySelector('[aria-current="page"]')).focus();
  });
  menu.addEventListener('click', function (event) { if (event.target.closest('a')) menu.close(); });
  mobile.addEventListener('change', function () { if (!mobile.matches && menu.open) menu.close(); });
  window.addEventListener('pageshow', function () {
    if (menu.open) menu.close();
    else if (sidebar.parentElement === menu) {
      document.querySelector('.shell').prepend(sidebar);
      menuToggle.setAttribute('aria-expanded', 'false');
    }
  });


  var USERNAME = <?= json_encode($username) ?>;
  var API = 'api/months_covered.php?username=' + encodeURIComponent(USERNAME);
  function $(id) { return document.getElementById(id); }

  // Months covered shown to one decimal, e.g. 3.2 (never 3.19 or 3.2000).
  function formatMonths(n) { return (Math.round(n * 10) / 10).toFixed(1); }

  function show(which, errorText) {
    ['ef-loading', 'ef-months', 'ef-empty'].forEach(function (id) { $(id).hidden = id !== which; });
    $('ef-error').hidden = !errorText;
    $('ef-error').textContent = errorText || '';
    $('ef-retry').hidden = !errorText;
    $('emergency-fund').setAttribute('aria-busy', which === 'ef-loading' ? 'true' : 'false');
  }

  function load() {
    show('ef-loading');
    fetch(API, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
      .then(function (r) {
        if (!r.ok) throw new Error(r.status === 401 ? 'Please log in again.' : 'Could not load your emergency fund.');
        return r.json();
      })
      .then(function (j) {
        var m = j && j.months_covered;
        if (m === null || m === undefined) { show('ef-empty'); return; }
        m = Number(m);
        if (!isFinite(m) || m < 0) throw new Error('Could not load your emergency fund.');
        $('ef-number').textContent = formatMonths(m);
        show('ef-months');
      })
      .catch(function (err) {
        show(null, err.message || 'Could not load your emergency fund.');
      });
  }

  $('ef-retry').addEventListener('click', load);
  load();
})();
</script>
</body>
</html>
