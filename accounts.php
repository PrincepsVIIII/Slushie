<?php
/**
 * Slushie - Accounts (Net Worth Tracking)
 * Card #216: Net Worth tile, Asset/Liability allocation charts, account category
 * cards, "+ Add" pop-up and edit pop-up.
 *
 * Same sidebar, tokens and top bar as goals.php, with Accounts active.
 * Gated with auth_require_login().
 *
 * DATA: the page loads accounts from GET api/<username>/accounts. Until the
 * backend (card #217) exists it falls back to the seeded sample accounts below.
 * Add and edit send POST / PATCH api/<username>/accounts[/<id>] (best effort),
 * and the totals and charts always recompute from the account list in the page.
 * All math is integer cents (no floats).
 */

declare(strict_types=1);

require_once __DIR__ . '/partials/appearance.php';

require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/auth/session.php';
require_once __DIR__ . '/backend/money.php';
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
$moneyContext = null;
try {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $username = (string) ($stmt->fetchColumn() ?: 'there');
    $moneyContext = money_context($pdo, $userId);
} catch (Throwable $ex) {
    // Keep the page available; the income widget reports loading failures inline.
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Accounts</title>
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

  .tile{background:var(--raised);border:1px solid var(--border);border-radius:11px;padding:15px 17px;margin-bottom:20px}
  .tile .lbl{font-size:10px;letter-spacing:.7px;color:var(--subtle);text-transform:uppercase;margin-bottom:9px}
  .tile .big{font-size:30px;font-weight:600;letter-spacing:-.5px;font-variant-numeric:tabular-nums}
  .tile .sub{color:var(--muted);font-size:13px;margin-top:5px}

  .account-overview{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,1fr);gap:20px;margin-bottom:20px}
  .allocation-card{min-width:0;margin-bottom:0}
  .allocation-card section+section{margin-top:20px;padding-top:20px;border-top:1px solid var(--border)}
  .chart-body{display:flex;align-items:center;gap:20px;flex-wrap:wrap}
  .donut{width:150px;height:150px;flex:0 0 150px}
  .legend{list-style:none;flex:1;min-width:180px}
  .legend li{display:flex;align-items:center;gap:9px;padding:5px 0;font-size:13px}
  .legend .dot{width:10px;height:10px;border-radius:50%;flex:0 0 10px}
  .legend .amt{margin-left:auto;font-variant-numeric:tabular-nums;font-weight:600}

  .cats{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:20px}
  .cats .card{margin-bottom:0}
  .acct-list{list-style:none}
  .acct-list li{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:9px 0;border-bottom:1px solid var(--border)}
  .acct-list li:last-child{border-bottom:0}
  .acct-list .name{min-width:0;overflow-wrap:anywhere}
  .acct-values{display:flex;align-items:center;gap:8px;flex-shrink:0;text-align:right}
  .acct-list .bal{font-variant-numeric:tabular-nums;font-weight:600;white-space:nowrap}
  .acct-list .rate{color:var(--muted);font-size:13px;font-variant-numeric:tabular-nums;white-space:nowrap}
  .empty{color:var(--muted);font-size:13px}

  .util{margin-bottom:10px;padding-bottom:10px;border-bottom:1px solid var(--border);min-width:0;overflow-wrap:anywhere}
  .util .util-row{display:flex;flex-wrap:wrap;align-items:baseline;justify-content:space-between;gap:2px 12px}
  .util .util-lbl{font-size:13px;color:var(--muted)}
  .util .util-big{font-size:16px;font-weight:600;font-variant-numeric:tabular-nums}
  .util .util-sub{color:var(--subtle);font-size:12px;margin-top:2px;font-variant-numeric:tabular-nums}
  .util .util-msg{color:var(--muted);font-size:12px}
  .util .util-msg.err{color:var(--danger)}

  .modal{position:fixed;inset:0;background:var(--overlay);display:flex;align-items:center;
         justify-content:center;padding:20px;z-index:50}
  .modal[hidden]{display:none}
  .modal-box{background:var(--surface);border:1px solid var(--border);border-radius:12px;
             padding:22px 24px;width:100%;max-width:400px;max-height:90vh;overflow-y:auto}
  .modal-box h2{font-size:17px;font-weight:600;margin-bottom:16px}
  .field{margin-bottom:14px}
  .field[hidden]{display:none}
  .field label{display:block;font-size:13px;font-weight:600;margin-bottom:6px}
  .field input,.field select{width:100%;padding:9px 11px;background:var(--raised);color:var(--text);
        border:1px solid var(--border);border-radius:7px;font:inherit}
  .field input:focus-visible,.field select:focus-visible{outline:2px solid var(--accent);outline-offset:1px}
  .modal-error{color:var(--accent);font-size:13px;margin-bottom:14px}
  .modal-error[hidden]{display:none}
  .accounts-error-banner{background:var(--danger-tint);border:1px solid var(--danger-border);color:var(--danger);border-radius:11px;padding:14px 18px;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
  .accounts-error-banner[hidden]{display:none}
  .accounts-error-banner .btn{background:transparent;border-color:var(--danger-border);color:var(--danger)}
  .accounts-error-banner .btn:hover{background:var(--danger-hover)}
  .modal-actions{display:flex;gap:9px;justify-content:flex-end}
  .btn{display:inline-block;padding:8px 15px;border-radius:7px;border:1px solid var(--border);
       background:var(--raised);color:var(--text);font-size:13px;cursor:pointer;font-family:inherit}
  .btn:hover{filter:brightness(1.12)}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#1a0f0a);font-weight:600}
  .btn:focus-visible{outline:2px solid var(--focus-ring);outline-offset:2px}
  .btn.danger{color:var(--danger);border-color:var(--danger-border);background:var(--danger-tint)}
  .btn.danger.solid{background:var(--danger-solid);border-color:var(--danger-solid);color:var(--on-danger);font-weight:600}
  .modal-actions .spacer{margin-right:auto}
  .confirm-text{color:var(--muted);line-height:1.5;margin-bottom:20px}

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
  @media (max-width:1100px){.account-overview{grid-template-columns:minmax(0,1fr)}}
  @media (max-width:980px){.shell>.side{display:none}.menu-toggle,.mobile-menu .menu-close{display:inline-flex}}
  @media (max-width:600px){.wrap{padding:20px 16px}.topbar{padding:8px 16px}.head-row{flex-wrap:wrap}.head-row .btn{min-height:44px}.cats{grid-template-columns:minmax(0,1fr)}}
  /* Overview-style layout: allocation on the left, Net Worth and Income stacked on the right */
  .sec-stack{display:flex;flex-direction:column;gap:16px;min-width:0}
  .sec-stack>.sec-green{flex:1 1 auto}
  .sec-stack>.sec-green>.income-widget{flex:1 1 auto}
  .account-top .allocation-card{flex:1 1 auto}
  /* Your Accounts: each category card's heading reads as a title, not a small label */
  .sec .cats .card .ch h2{font-size:15px;font-weight:600;letter-spacing:0;text-transform:none;color:var(--text)}
  /* category total: a chip in the theme color so it stands out from the account rows */
  .sec .cats .card .ch{align-items:center;padding-bottom:10px;border-bottom:1px solid var(--border)}
  .sec .cats .card .ch .total{font-size:15px;font-weight:700;padding:3px 10px;border-radius:999px;
    background:var(--accent-tint);color:var(--blue-text,var(--accent))}
</style>
<link rel="stylesheet" href="frontend/income.css">
<link rel="stylesheet" href="frontend/future-projections.css">
<!-- Same look as the redesigned Overview (navy sidebar, sections, type) -->
<link rel="stylesheet" href="frontend/slushie-theme.css">
<?php appearance_head(); ?>
</head>
<body>
<div class="shell">

  <aside class="side" id="sidebar">
    <div class="brand"><img class="wordmark" src="frontend/assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="frontend/assets/logo/cup-dark.png" alt="" width="24" height="40"><button type="button" class="menu-close" id="menu-close" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

    <h6>Your money</h6>
    <nav class="nav" aria-label="Main navigation">
      <a href="overview.php"><?= slushie_icon('overview') ?>Overview</a>
      <a class="on" href="accounts.php" aria-current="page"><?= slushie_icon('accounts') ?>Accounts</a>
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
          <?= e($username) ?>
          <small>Personal account</small>
        </div>
      </a>
      <form class="nav" style="margin-top:6px" method="post" action="api/logout.php">
        <button type="submit"><?= slushie_icon('logout') ?>Log out</button>
      </form>
    </div>
  </aside>

  <div class="main">
    <div class="topbar"><button type="button" class="menu-toggle" id="menu-toggle" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name">Accounts</span><?php appearance_controls(); ?></div>
    <?php appearance_feedback(); ?>

    <div class="wrap">
      <div class="head head-row">
        <div>
          <h1>Accounts</h1>
          <p>Track your net worth across everything you own and owe.</p>
        </div>
        <div style="display:flex;gap:9px">
          <button type="button" class="btn" id="edit-account-button">Edit</button>
          <button type="button" class="btn primary" id="add-account-button">+ Add</button>
        </div>
      </div>

      <p class="income-visually-hidden" id="income-widget-announcement" role="status" aria-atomic="true"></p>
      <!-- ---------------- SECTIONS (same layout as the Overview, card #163) ----------------
           Widgets keep their ids, so every script still finds its targets. -->
      <div class="secs account-top">
        <section class="sec" aria-labelledby="sec-allocation">
          <div class="sec-h"><?= slushie_icon('analytics') ?><h2 id="sec-allocation">Assets and Liabilities</h2></div>
          <div class="card allocation-card" role="group" aria-label="Asset and liability allocation">
            <section id="asset-allocation" aria-labelledby="asset-title">
              <div class="ch"><h2 id="asset-title">Asset allocation</h2><span class="total" id="asset-total"></span></div>
              <div class="chart-body">
                <svg class="donut" id="asset-donut" viewBox="0 0 42 42" role="img" aria-label="Asset allocation chart"></svg>
                <ul class="legend" id="asset-legend"></ul>
              </div>
            </section>
            <section id="liability-allocation" aria-labelledby="liab-title">
              <div class="ch"><h2 id="liab-title">Liability allocation</h2><span class="total" id="liability-total"></span></div>
              <div class="chart-body">
                <svg class="donut" id="liability-donut" viewBox="0 0 42 42" role="img" aria-label="Liability allocation chart"></svg>
                <ul class="legend" id="liability-legend"></ul>
              </div>
            </section>
          </div>

        </section>

        <div class="sec-stack">
          <section class="sec" aria-labelledby="sec-networth">
            <div class="sec-h"><?= slushie_icon('accounts') ?><h2 id="sec-networth">Net Worth</h2></div>
          <div class="tile" id="net-worth">
            <div class="big" id="net-worth-amount">—</div>
            <div class="sub" id="net-worth-sub">—</div>
          </div>

          </section>

          <section class="sec sec-green" aria-labelledby="income-title">
            <div class="sec-h"><?= slushie_icon('transactions') ?><h2 id="income-title">Income</h2></div>
          <section class="tile income-widget" id="income-widget" aria-labelledby="income-title" aria-busy="true">
            <div class="income-heading">
              <span class="income-period">Last 3 months<span id="income-currency"></span></span>
            </div>
            <div class="income-state" id="income-state">
              <p id="income-status">Loading income…</p>
              <button type="button" class="btn income-retry" id="income-retry" hidden>Try again</button>
            </div>
            <div id="income-content" hidden>
              <svg class="income-trend" id="income-trend" viewBox="0 0 420 68" role="img" aria-labelledby="income-trend-title" aria-describedby="income-trend-description">
                <title id="income-trend-title">Monthly income trend</title>
                <desc id="income-trend-description"></desc>
              </svg>
              <dl class="income-months" id="income-months"></dl>
            </div>
            <button type="button" class="income-history-button" id="income-history-open" aria-haspopup="dialog" aria-controls="income-history-dialog" hidden>
              View income history <span aria-hidden="true">↗</span>
            </button>
            <noscript>
              <style>#income-state{display:none}</style>
              <p class="income-noscript">Enable JavaScript to view your income.</p>
            </noscript>
          </section>
          </section>
        </div>
      </div>

      <div class="accounts-error-banner" id="accounts-error" role="alert" hidden>
        <span id="accounts-error-text">Could not load accounts.</span>
        <button type="button" class="btn" id="accounts-retry">Try again</button>
      </div>
      <div class="secs one">
        <section class="sec" aria-labelledby="sec-accounts">
          <div class="sec-h"><?= slushie_icon('budgets') ?><h2 id="sec-accounts">Your Accounts</h2></div>
          <div class="cats" id="categories"></div>
        </section>
      </div>
    </div>
  </div>
</div>

<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a href="transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a href="budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a href="goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="mobile-menu" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>
<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>
<dialog class="income-dialog" id="income-history-dialog" aria-labelledby="income-history-title" aria-describedby="income-history-intro">
  <div class="income-dialog-inner">
    <header class="income-dialog-header">
      <div>
        <p class="income-eyebrow">Income history</p>
        <h2 id="income-history-title">Income over time</h2>
        <p id="income-history-intro">A monthly view of the money coming in.</p>
      </div>
      <button type="button" class="income-dialog-close" id="income-history-close" aria-label="Close income history" autofocus>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg>
      </button>
    </header>

    <p class="income-visually-hidden" id="income-history-announcement" role="status" aria-atomic="true"></p>
    <form class="income-range-form" id="income-range-form" novalidate>
      <div class="field">
        <label for="income-start">Start date</label>
        <input type="date" id="income-start" name="start" min="1000-01-01" max="9999-12-31" required aria-describedby="income-range-error">
      </div>
      <div class="field">
        <label for="income-end">End date</label>
        <input type="date" id="income-end" name="end" min="1000-01-01" max="9999-12-31" required aria-describedby="income-range-error">
      </div>
      <button type="submit" class="btn primary" id="income-apply-range" disabled>Apply date range</button>
      <p class="income-range-error" id="income-range-error" role="alert" hidden></p>
    </form>

    <section id="income-history-panel" aria-label="Monthly income history" aria-busy="false">
      <p class="income-history-status" id="income-history-status" hidden></p>
      <button type="button" class="btn income-retry" id="income-history-retry" hidden>Try again</button>
      <div id="income-history-content" hidden>
        <div class="income-graph-heading">
          <div>
            <p class="income-series-label"><span aria-hidden="true"></span>Monthly income</p>
            <h3 id="income-history-period"></h3>
          </div>
          <span class="income-currency-badge" id="income-history-currency"></span>
        </div>
        <figure class="income-history-figure">
          <div class="income-chart-frame">
            <svg id="income-history-chart" class="income-history-chart" role="group" aria-labelledby="income-history-chart-title" aria-describedby="income-history-chart-description"></svg>
            <div class="income-chart-tooltip" id="income-history-tooltip" role="tooltip" hidden>
              <span></span><strong></strong>
            </div>
          </div>
          <figcaption id="income-history-caption">The current month includes income through today in America/New_York.</figcaption>
        </figure>
        <details class="income-values" id="income-history-values">
          <summary>View monthly values</summary>
          <table>
            <caption class="income-visually-hidden">Monthly income totals</caption>
            <thead><tr><th scope="col">Month</th><th scope="col">Income</th></tr></thead>
            <tbody id="income-history-rows"></tbody>
          </table>
        </details>
      </div>
    </section>
  </div>
</dialog>

<dialog class="projection-dialog" id="future-projections-dialog" aria-labelledby="projection-title" aria-describedby="projection-intro">
  <header class="projection-header">
    <div>
      <h2 id="projection-title">Future Projections</h2>
      <p id="projection-intro">See how your balances and monthly investments could grow.</p>
    </div>
    <button class="btn" type="button" id="projection-close" aria-label="Close projections" autofocus>Close</button>
  </header>

  <p id="projection-announcement" class="projection-announcement" role="status" aria-atomic="true"></p>
  <p id="projection-loading" class="projection-help" hidden>Loading projection…</p>
  <div id="projection-request-error" class="projection-feedback" hidden>
    <p id="projection-error-message" role="alert"></p>
    <button class="btn" id="projection-retry" type="button" hidden>Try again</button>
    <button class="btn" id="projection-reload" type="button" hidden>Reload Accounts</button>
  </div>

  <div id="projection-content" class="projection-content" hidden>
    <form id="projection-form" class="projection-panel" novalidate>
      <h3>Build your projection</h3>
      <div class="projection-start">
        <p>Starting Balance</p>
        <strong id="projection-starting-balance"></strong>
        <p id="projection-source" class="projection-help"></p>
      </div>
      <fieldset class="projection-bank-accounts" id="projection-banks" aria-describedby="projection-bank-error" hidden>
        <legend>Include bank accounts</legend>
        <div id="projection-bank-options"></div>
        <p id="projection-bank-error" class="projection-field-error" hidden></p>
      </fieldset>
      <div class="field">
        <label for="projection-monthly">Monthly investment</label>
        <input id="projection-monthly" name="monthlyContribution" type="text" inputmode="decimal" maxlength="11"
               autocomplete="off" required data-money-zero="true" aria-describedby="projection-monthly-help projection-monthly-error">
        <p id="projection-monthly-help" class="projection-help"></p>
        <p id="projection-monthly-error" class="projection-field-error" hidden></p>
      </div>
      <div class="field">
        <label for="projection-year">Target year</label>
        <input id="projection-year" name="targetYear" type="text" inputmode="numeric" maxlength="4"
               autocomplete="off" required aria-describedby="projection-year-help projection-year-error">
        <p id="projection-year-help" class="projection-help"></p>
        <p id="projection-year-error" class="projection-field-error" hidden></p>
      </div>
      <div class="field">
        <label for="projection-strategy">Investment strategy</label>
        <select id="projection-strategy" name="strategy" aria-describedby="projection-strategy-error"></select>
        <p id="projection-strategy-error" class="projection-field-error" hidden></p>
      </div>
      <button type="submit" class="btn primary" id="projection-update">Update projection</button>
    </form>

    <section class="projection-panel projection-results" aria-labelledby="projection-estimate-heading">
      <h3 id="projection-estimate-heading"></h3>
      <p id="projection-estimate" class="projection-estimate"></p>
      <p id="projection-assumptions" class="projection-help"></p>
      <p id="projection-draft-note" class="projection-draft-note" hidden>Showing the last applied projection. Select Update projection to apply your changes.</p>
      <figure class="projection-growth">
        <figcaption>
          <h4>Investment growth</h4>
          <ul class="projection-legend" aria-label="Chart legend">
            <li><span class="projection-swatch" aria-hidden="true"></span>Projected balance</li>
            <li><span class="projection-swatch projection-swatch-principal" aria-hidden="true"></span>Starting balance + additions</li>
          </ul>
        </figcaption>
        <svg id="projection-growth-chart" role="img" aria-labelledby="projection-chart-title" aria-describedby="projection-chart-description"></svg>
      </figure>
      <dl class="projection-breakdown">
        <div><dt id="projection-start-label">Starting investments</dt><dd id="projection-breakdown-start"></dd></div>
        <div><dt>Monthly additions</dt><dd id="projection-breakdown-additions"></dd></div>
        <div><dt>Estimated growth</dt><dd id="projection-breakdown-growth"></dd></div>
      </dl>
      <details id="projection-years" class="projection-years">
        <summary>View year-by-year values</summary>
        <table aria-label="Yearly projection values">
          <thead>
            <tr><th scope="col">Year</th><th scope="col">Projected balance</th><th scope="col">Starting balance + additions</th></tr>
          </thead>
          <tbody id="projection-year-rows"></tbody>
        </table>
      </details>
      <p class="projection-help projection-method">Illustrative estimate with monthly compounding and contributions at month-end. Taxes, fees, and inflation are excluded.</p>
    </section>
  </div>
</dialog>

<!-- Add pop-up -->
<div class="modal" id="add-popup" role="dialog" aria-modal="true" aria-labelledby="add-title" hidden>
  <form class="modal-box" id="add-form" novalidate>
    <h2 id="add-title">Add account</h2>
    <div class="field"><label for="add-name">Name</label><input id="add-name" name="name" type="text" autocomplete="off"></div>
    <div class="field"><label for="add-type">Type</label><select id="add-type" name="type"></select></div>
    <div class="field"><label for="add-balance">Balance</label><input id="add-balance" name="balance" type="text" inputmode="decimal" autocomplete="off"></div>
    <div class="field" id="add-credit-limit-group" hidden>
      <label for="add-credit-limit">Credit Limit</label>
      <input id="add-credit-limit" name="creditLimit" type="text" inputmode="decimal" autocomplete="off">
    </div>
    <div class="field" id="add-interest-rate-group" hidden>
      <label for="add-interest-rate">Interest Rate</label>
      <input id="add-interest-rate" name="interestRate" type="text" autocomplete="off">
    </div>
    <div class="field" id="add-due-date-group" hidden>
      <label for="add-due-date">Payment Due Date</label>
      <input id="add-due-date" name="dueDate" type="text" placeholder="YYYY-MM-DD or Month DD, YYYY" autocomplete="off">
    </div>
    <div class="modal-error" id="add-error" role="alert" hidden></div>
    <div class="modal-actions">
      <button type="button" class="btn" id="add-cancel">Cancel</button>
      <button type="submit" class="btn primary" id="add-save">Save</button>
    </div>
  </form>
</div>

<!-- Edit pop-up -->
<div class="modal" id="edit-popup" role="dialog" aria-modal="true" aria-labelledby="edit-title" hidden>
  <form class="modal-box" id="edit-form" novalidate>
    <h2 id="edit-title">Edit account</h2>
    <div class="field"><label for="edit-account">Account</label><select id="edit-account" name="account"></select></div>
    <div class="field"><label for="edit-balance">Balance</label><input id="edit-balance" name="balance" type="text" inputmode="decimal" autocomplete="off"></div>
    <div class="field" id="edit-credit-limit-group" hidden>
      <label for="edit-credit-limit">Credit Limit</label>
      <input id="edit-credit-limit" name="creditLimit" type="text" inputmode="decimal" autocomplete="off">
    </div>
    <div class="field" id="edit-interest-rate-group" hidden>
      <label for="edit-interest-rate">Interest Rate</label>
      <input id="edit-interest-rate" name="interestRate" type="text" autocomplete="off">
    </div>
    <div class="field" id="edit-due-date-group" hidden>
      <label for="edit-due-date">Payment Due Date</label>
      <input id="edit-due-date" name="dueDate" type="text" placeholder="YYYY-MM-DD or Month DD, YYYY" autocomplete="off">
    </div>
    <div class="modal-error" id="edit-error" role="alert" hidden></div>
    <div class="modal-actions">
      <button type="button" class="btn danger spacer" id="edit-delete">Delete</button>
      <button type="button" class="btn" id="edit-cancel">Cancel</button>
      <button type="submit" class="btn primary" id="edit-save">Save</button>
    </div>
  </form>
</div>

<!-- Delete confirmation -->
<div class="modal" id="delete-popup" role="dialog" aria-modal="true" aria-labelledby="delete-title" hidden>
  <div class="modal-box">
    <h2 id="delete-title">Delete account</h2>
    <p class="confirm-text" id="delete-text"></p>
    <div class="modal-actions">
      <button type="button" class="btn" id="delete-cancel">Cancel</button>
      <button type="button" class="btn danger solid" id="delete-confirm">Delete</button>
    </div>
  </div>
</div>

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
  var bottomMore = document.getElementById('bottom-more');
  if (bottomMore) bottomMore.addEventListener('click', function () { menuToggle.click(); });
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
  var API = 'api/accounts.php?username=' + encodeURIComponent(USERNAME);
  function accountUrl(id) {
    return API + (id != null ? '&id=' + encodeURIComponent(id) : '');
  }

  function parseDateInput(raw) {
    if (!raw) return null;
    var s = raw.trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
    var d = new Date(s);
    if (isNaN(d.getTime())) return null;
    var y = d.getFullYear();
    var m = String(d.getMonth() + 1).padStart(2, '0');
    var day = String(d.getDate()).padStart(2, '0');
    return y + '-' + m + '-' + day;
  }

  // kind: asset | liability. group = chart / category key.
  var CATS = [
    {key:'bankAccounts',  label:'Bank Accounts',  kind:'asset'},
    {key:'investments',   label:'Investments',    kind:'asset'},
    {key:'assets',        label:'Assets',         kind:'asset'},
    {key:'creditLine',    label:'Credit Line',    kind:'asset'},
    {key:'creditCards',   label:'Credit Cards',   kind:'liability'},
    {key:'loans',         label:'Loans',          kind:'liability'},
    {key:'informalLoans', label:'Informal Loans', kind:'liability'}
  ];
  // API type value -> category key
  var TYPE_TO_CAT = {bank:'bankAccounts', investment:'investments', asset:'assets', creditLine:'creditLine',
                     creditCard:'creditCards', loan:'loans', informalLoan:'informalLoans'};
  var CAT_TO_TYPE = {};
  Object.keys(TYPE_TO_CAT).forEach(function (t) { CAT_TO_TYPE[TYPE_TO_CAT[t]] = t; });
  // Shades of the theme color (frontend/slushie-theme.css), same as the Overview's donut.
  var COLORS = ['var(--chart-1)','var(--chart-2)','var(--chart-3)','var(--chart-4)','var(--chart-5)','var(--chart-6)','var(--chart-7)'];

  // Real accounts loaded dynamically from the backend API
  var accounts = [];
  var nextLocalId = 1000;

  var $ = function (id) { return document.getElementById(id); };

  function setAccountsError(msg) {
    var banner = $('accounts-error');
    if (!banner) return;
    if (msg) {
      $('accounts-error-text').textContent = msg;
      banner.hidden = false;
    } else {
      banner.hidden = true;
    }
  }

  var retryBtn = $('accounts-retry');
  if (retryBtn) retryBtn.addEventListener('click', function () { load(); });

  function catOf(key) { return CATS.filter(function (c) { return c.key === key; })[0]; }

  // ---- money helpers (integer cents) ----
  function fmt(cents) {
    var neg = cents < 0n; if (neg) cents = -cents;
    var whole = (cents / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    var frac = (cents % 100n).toString().padStart(2, '0');
    return (neg ? '-' : '') + '$' + whole + '.' + frac;
  }
  function fmtRate(rate) {
    if (rate == null || rate === '') return '';
    var clean = String(rate).replace(/%$/, '').trim();
    var num = Number(clean);
    if (isNaN(num)) return '';
    var s = String(clean);
    if (s.indexOf('.') === -1) {
      return num.toFixed(1) + '%';
    }
    return s + '%';
  }
  function parse(text) {
    var m = /^\s*\$?\s*(\d[\d,]*)(?:\.(\d{1,2}))?\s*$/.exec(String(text));
    if (!m) return null;
    return BigInt(m[1].replace(/,/g, '')) * 100n + BigInt((m[2] || '').padEnd(2, '0') || '0');
  }
  function plain(cents) { return (cents / 100n).toString() + '.' + (cents % 100n).toString().padStart(2, '0'); }

  function totals() {
    var by = {};
    CATS.forEach(function (c) { by[c.key] = 0n; });
    accounts.forEach(function (a) { by[a.cat] += a.cents; });
    var ta = 0n, tl = 0n;
    CATS.forEach(function (c) { if (c.kind === 'asset') ta += by[c.key]; else tl += by[c.key]; });
    return {by:by, assets:ta, liabilities:tl, net:ta - tl};
  }

  function donut(svgId, legendId, kind, by, total) {
    var svg = $(svgId), legend = $(legendId), cx = 21, cy = 21, r = 15.9155;
    var cats = CATS.filter(function (c) { return c.kind === kind; });
    var html = '<circle cx="21" cy="21" r="' + r + '" fill="none" stroke="var(--raised)" stroke-width="6"></circle>';
    var lhtml = '', offset = 25, idx = 0;
    CATS.forEach(function (c, i) {
      if (c.kind !== kind) return;
      var v = by[c.key];
      var pct = total > 0n ? Number(v * 10000n / total) / 100 : 0;
      if (pct > 0) {
        html += '<circle cx="21" cy="21" r="' + r + '" fill="none" stroke="' + COLORS[i] +
                '" stroke-width="6" stroke-dasharray="' + pct + ' ' + (100 - pct) +
                '" stroke-dashoffset="' + offset + '"></circle>';
        offset -= pct;
      }
      lhtml += '<li data-cat="' + c.key + '"><span class="dot" style="background:' + COLORS[i] +
               '"></span><span>' + c.label + '</span><span class="amt">' + fmt(v) + '</span></li>';
    });
    svg.innerHTML = html;
    legend.innerHTML = lhtml;
  }

  function render() {
    var t = totals();
    $('net-worth-amount').textContent = fmt(t.net);
    $('net-worth-sub').textContent = 'Assets ' + fmt(t.assets) + ' – Liabilities ' + fmt(t.liabilities);
    $('asset-total').textContent = fmt(t.assets);
    $('liability-total').textContent = fmt(t.liabilities);
    donut('asset-donut', 'asset-legend', 'asset', t.by, t.assets);
    donut('liability-donut', 'liability-legend', 'liability', t.by, t.liabilities);

    var out = '';
    CATS.forEach(function (c) {
      var list = accounts.filter(function (a) { return a.cat === c.key; });
      out += '<section class="card category" data-cat="' + c.key + '"><div class="ch"><h2>' + c.label +
             '</h2><span class="total">' + fmt(t.by[c.key]) + '</span>';
      if (c.key === 'investments') {
        out += '<div class="projection-actions">' +
          '<button type="button" class="btn projection-menu-toggle" id="projection-menu-toggle" aria-label="More investment actions" aria-expanded="false" aria-controls="projection-menu">&#8230;</button>' +
          '<div id="projection-menu" class="projection-menu" hidden><button type="button" class="btn" id="projection-open" aria-haspopup="dialog" aria-controls="future-projections-dialog">Future Projections</button></div>' +
          '</div>';
      }
      out += '</div>';
      if (c.key === 'creditCards') out += utilHtml();
      if (!list.length) out += '<p class="empty">No accounts yet.</p>';
      else {
        out += '<ul class="acct-list">';
        list.forEach(function (a) {
          var rateHtml = '';
          if (c.key === 'creditCards') rateHtml = utilPctHtml(a.name);
          if (c.key === 'loans' && a.interestRate != null && a.interestRate !== '') {
            rateHtml = '<span class="rate interest-rate">' + fmtRate(a.interestRate) + '</span>';
          }
          out += '<li data-id="' + a.id + '"><span class="name"></span><div class="acct-values"><span class="bal">' + fmt(a.cents) + '</span>' + rateHtml + '</div></li>';
        });
        out += '</ul>';
      }
      out += '</section>';
    });
    $('categories').innerHTML = out;
    // names set via textContent (no HTML injection)
    CATS.forEach(function (c) {
      var sec = document.querySelector('.category[data-cat="' + c.key + '"]');
      accounts.filter(function (a) { return a.cat === c.key; }).forEach(function (a) {
        var el = sec.querySelector('li[data-id="' + a.id + '"] .name');
        if (el) el.textContent = a.name;
      });
    });
  }

  // ---- credit utilization ----
  var UTIL_ERROR = 'Couldn’t load your credit utilization. Try again.';
  var util = {status: 'loading', data: null};

  // "1500.00" -> "1,500.00"
  function withCommas(text) {
    var parts = String(text).split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return parts.join('.');
  }
  function esc(text) {
    return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  function utilHtml() {
    var html = '<div class="util" id="credit-utilization" aria-live="polite">';
    if (util.status === 'loading') {
      html += '<p class="util-msg">Loading credit utilization…</p>';
    } else if (util.status === 'error') {
      html += '<p class="util-msg err">' + UTIL_ERROR + '</p>';
    } else if (util.status === 'empty') {
      html += '<p class="util-msg">' + esc(util.data.message) + '</p>';
    } else {
      var d = util.data;
      html += '<div class="util-row"><span class="util-lbl">Credit utilization</span>' +
              '<span class="util-big">' + esc(d.utilization) + '%</span></div>' +
              '<div class="util-sub">' + withCommas(esc(d.totalBalance)) + ' USD of ' +
              withCommas(esc(d.totalLimit)) + ' USD used</div>';
    }
    return html + '</div>';
  }

  // small per-card percentage shown next to a card's balance
  function utilPctHtml(name) {
    if (util.status !== 'ok') return '';
    var hit = util.data.cards.filter(function (card) { return card.name === name; })[0];
    return hit ? '<span class="rate util-pct">' + esc(hit.utilization) + '%</span>' : '';
  }

  var utilRequestId = 0;
  function loadUtilization() {
    var requestId = ++utilRequestId;
    fetch('api/credit_utilization.php', {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
      .then(function (r) {
        if (!r.ok) throw new Error('bad status');
        return r.json();
      })
      .then(function (j) {
        if (requestId !== utilRequestId) return;
        if (!j || (j.utilization !== null && !Array.isArray(j.cards))) throw new Error('bad data');
        util = j.utilization === null
          ? {status: 'empty', data: {message: j.message || 'Add a credit card with a credit limit to see your utilization.'}}
          : {status: 'ok', data: j};
        render();
      })
      .catch(function () {
        if (requestId !== utilRequestId) return;
        util = {status: 'error', data: null};
        render();
      });
  }

  // ---- pop-ups ----
  function openModal(m, focusId) { m.hidden = false; $(focusId).focus(); }
  function closeModal(m) { m.hidden = true; }
  function showErr(id, msg) { var el = $(id); el.textContent = msg; el.hidden = false; }
  function hideErr(id) { $(id).hidden = true; }

  var typeSel = $('add-type');
  CATS.forEach(function (c) {
    var o = document.createElement('option'); o.value = c.key; o.textContent = c.label; typeSel.appendChild(o);
  });

  function syncAddLoanFields() {
    var isLoan = $('add-type').value === 'loans';
    $('add-interest-rate-group').hidden = !isLoan;
    $('add-due-date-group').hidden = !isLoan;
    $('add-credit-limit-group').hidden = $('add-type').value !== 'creditCards';
  }
  typeSel.addEventListener('change', syncAddLoanFields);

  $('add-account-button').addEventListener('click', function () {
    $('add-form').reset(); hideErr('add-error'); syncAddLoanFields(); openModal($('add-popup'), 'add-name');
  });
  $('add-cancel').addEventListener('click', function () { closeModal($('add-popup')); });

  $('add-form').addEventListener('submit', function (ev) {
    ev.preventDefault();
    var name = $('add-name').value.trim(), cents = parse($('add-balance').value), cat = $('add-type').value;
    if (!name) return showErr('add-error', 'Enter a name.');
    if (cents === null) return showErr('add-error', 'Enter a valid balance, like 500 or 500.00.');

    var payload = {
      name: name,
      type: CAT_TO_TYPE[cat],
      balance: Number(plain(cents))
    };

    if (cat === 'creditCards') {
      var limitCents = parse($('add-credit-limit').value);
      if (limitCents === null || limitCents <= 0n) {
        return showErr('add-error', 'Please enter a credit limit greater than 0.');
      }
      payload.creditLimit = Number(plain(limitCents));
    }

    if (cat === 'loans') {
      var rateRaw = $('add-interest-rate').value.trim();
      var cleanRate = rateRaw.replace(/%$/, '').trim();
      var numRate = parseFloat(cleanRate);
      if (!cleanRate || isNaN(numRate) || numRate < 0) {
        return showErr('add-error', 'Enter a valid positive interest rate.');
      }
      var dueRaw = $('add-due-date').value.trim();
      if (!dueRaw) {
        return showErr('add-error', 'Enter a payment due date.');
      }
      var parsedDue = parseDateInput(dueRaw);
      if (!parsedDue) {
        return showErr('add-error', 'Enter a valid payment due date (e.g. October 20, 2026 or 2026-10-20).');
      }
      payload.interestRate = numRate;
      payload.dueDate = parsedDue;
    }

    var acct = {
      id: ++nextLocalId,
      name: name,
      cat: cat,
      type: CAT_TO_TYPE[cat],
      cents: cents,
      limitCents: payload.creditLimit !== undefined ? limitCents : null,
      interestRate: payload.interestRate !== undefined ? payload.interestRate : null,
      dueDate: payload.dueDate || null
    };
    accounts.push(acct);
    render(); closeModal($('add-popup'));
    send('POST', accountUrl(), payload, function (j) {
      if (j && j.id != null) acct.id = j.id;
      load();
    });
  });

  function syncEditFields() {
    var a = selectedAccount();
    $('edit-balance').value = a ? plain(a.cents) : '';
    var isCard = a && (a.cat === 'creditCards' || a.type === 'creditCard');
    $('edit-credit-limit-group').hidden = !isCard;
    $('edit-credit-limit').value = isCard && a.limitCents != null ? plain(a.limitCents) : '';
    var isLoan = a && (a.cat === 'loans' || a.type === 'loan');
    $('edit-interest-rate-group').hidden = !isLoan;
    $('edit-due-date-group').hidden = !isLoan;
    if (isLoan) {
      $('edit-interest-rate').value = a.interestRate != null ? String(a.interestRate) : '';
      $('edit-due-date').value = a.dueDate ? String(a.dueDate) : '';
    } else {
      $('edit-interest-rate').value = '';
      $('edit-due-date').value = '';
    }
  }

  function fillEditSelect(selectedId) {
    var sel = $('edit-account'); sel.innerHTML = '';
    accounts.forEach(function (a) {
      var o = document.createElement('option'); o.value = String(a.id); o.textContent = a.name; sel.appendChild(o);
    });
    if (selectedId != null) sel.value = String(selectedId);
    syncEditFields();
  }
  function selectedAccount() {
    var id = $('edit-account').value;
    return accounts.filter(function (a) { return String(a.id) === id; })[0];
  }

  $('edit-account-button').addEventListener('click', function () {
    hideErr('edit-error'); fillEditSelect(); openModal($('edit-popup'), 'edit-account');
  });
  $('edit-account').addEventListener('change', syncEditFields);
  $('edit-cancel').addEventListener('click', function () { closeModal($('edit-popup')); });

  $('edit-form').addEventListener('submit', function (ev) {
    ev.preventDefault();
    var a = selectedAccount(), cents = parse($('edit-balance').value);
    if (!a) return showErr('edit-error', 'Choose an account.');
    if (cents === null) return showErr('edit-error', 'Enter a valid balance, like 500 or 500.00.');

    var isLoan = a.cat === 'loans' || a.type === 'loan';
    var isCard = a.cat === 'creditCards' || a.type === 'creditCard';
    var patchData = {};
    var balanceChanged = (cents !== a.cents);

    // A card that already has a limit keeps one (it must stay above 0); an older card with no limit may leave it blank.
    var limitCents = null;
    if (isCard) {
      var limitRaw = $('edit-credit-limit').value.trim();
      if (limitRaw !== '' || a.limitCents != null) {
        limitCents = parse(limitRaw);
        if (limitCents === null || limitCents <= 0n) {
          return showErr('edit-error', 'Please enter a credit limit greater than 0.');
        }
        if (a.limitCents == null || limitCents !== a.limitCents) {
          patchData.creditLimit = Number(plain(limitCents));
        }
      }
    }

    if (isLoan) {
      var rateRaw = $('edit-interest-rate').value.trim();
      if (rateRaw !== '') {
        var cleanRate = rateRaw.replace(/%$/, '').trim();
        var numRate = parseFloat(cleanRate);
        if (isNaN(numRate) || numRate < 0) {
          return showErr('edit-error', 'Enter a valid positive interest rate.');
        }
        if (a.interestRate == null || numRate !== Number(a.interestRate)) {
          patchData.interestRate = numRate;
        }
      }
      var dueRaw = $('edit-due-date').value.trim();
      if (dueRaw && dueRaw !== (a.dueDate || '')) {
        var parsedDue = parseDateInput(dueRaw);
        if (parsedDue) {
          patchData.dueDate = parsedDue;
        }
      }
      if (balanceChanged) {
        patchData.balance = Number(plain(cents));
      }
    } else {
      if (balanceChanged) {
        patchData.balance = Number(plain(cents));
      }
    }

    a.cents = cents;
    if (patchData.creditLimit !== undefined) a.limitCents = limitCents;
    if (patchData.interestRate !== undefined) a.interestRate = patchData.interestRate;
    if (patchData.dueDate !== undefined) a.dueDate = patchData.dueDate;

    render(); closeModal($('edit-popup'));
    send('PATCH', accountUrl(a.id), patchData, function () {
      load();
    });
  });

  // Delete: the edit pop-up's Delete button opens a confirmation; Confirm removes the account.
  var pendingDelete = null;
  $('edit-delete').addEventListener('click', function () {
    var a = selectedAccount();
    if (!a) return showErr('edit-error', 'Choose an account.');
    pendingDelete = a;
    $('delete-text').textContent = 'Delete "' + a.name + '"? This cannot be undone.';
    closeModal($('edit-popup'));
    openModal($('delete-popup'), 'delete-cancel');
  });
  $('delete-cancel').addEventListener('click', function () { pendingDelete = null; closeModal($('delete-popup')); });
  $('delete-confirm').addEventListener('click', function () {
    var a = pendingDelete; pendingDelete = null;
    if (!a) return closeModal($('delete-popup'));
    accounts = accounts.filter(function (x) { return x !== a; });
    render(); closeModal($('delete-popup'));
    send('DELETE', accountUrl(a.id), undefined, function () { loadUtilization(); });
  });

  [$('add-popup'), $('edit-popup'), $('delete-popup')].forEach(function (m) {
    m.addEventListener('click', function (ev) { if (ev.target === m) closeModal(m); });
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') { closeModal($('add-popup')); closeModal($('edit-popup')); closeModal($('delete-popup')); pendingDelete = null; }
  });

  // ---- backend (best effort until card #217 exists) ----
  function send(method, url, body, done) {
    try {
      fetch(url, {
        method: method,
        credentials: 'same-origin',
        headers: {'Content-Type': 'application/json'},
        body: body === undefined ? undefined : JSON.stringify(body)
      })
      .then(function (r) { return r.ok ? r.json().catch(function () { return null; }) : null; })
      .then(function (j) { if (done) done(j); })
      .catch(function () {});
    } catch (e) {}
  }

  function load() {
    setAccountsError(null);
    loadUtilization();
    try {
      fetch(accountUrl(), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
        .then(function (r) {
          if (!r.ok) {
            throw new Error(r.status === 401 ? 'Please log in again.' : 'Could not load accounts.');
          }
          return r.json();
        })
        .then(function (j) {
          var list = j && (Array.isArray(j) ? j : j.accounts);
          if (!Array.isArray(list)) {
            throw new Error('Could not load accounts.');
          }
          var mapped = [];
          list.forEach(function (a) {
            var cat = TYPE_TO_CAT[a.type] || (catOf(a.type) ? a.type : null);
            var c = parse(String(a.balance));
            if (cat && c !== null) {
              mapped.push({
                id: a.id,
                name: String(a.name),
                type: a.type,
                cat: cat,
                cents: c,
                limitCents: a.creditLimit != null ? parse(String(a.creditLimit)) : null,
                interestRate: a.interestRate !== undefined ? a.interestRate : null,
                dueDate: a.dueDate || null
              });
            }
          });
          accounts = mapped;
          setAccountsError(null);
          render();
        })
        .catch(function (err) {
          accounts = [];
          setAccountsError(err.message || 'Could not load accounts.');
          render();
        });
    } catch (e) {
      accounts = [];
      setAccountsError(e.message || 'Could not load accounts.');
      render();
    }
  }

  render();
  load();
  window.__slushieAccounts = {totals: totals, accounts: function () { return accounts; }};
})();
</script>
<?php require __DIR__ . '/partials/money.php'; ?>
<script type="module" src="frontend/income.js"></script>
<script type="module" src="frontend/future-projections.js"></script>
<script type="module" src="frontend/avatar.js"></script>
</body>
</html>
