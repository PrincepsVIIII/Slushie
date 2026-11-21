<?php
/**
 * Slushie - Transactions (search).
 * Card #199: transaction search frontend (story #18).
 *
 * A signed-in user searches their own transactions by seller (merchant),
 * category, or amount, and sees the matches listed. The search itself runs
 * against the merged backend card #203: GET api/transaction_search.php?search=
 * returns a JSON array of {id, merchant, amount, date, category} for the
 * logged-in user, [] when nothing matches, and 401 when not logged in.
 *
 * This page only renders the shell and drives that endpoint from the browser;
 * it runs no queries of its own beyond the username for the sidebar. It reuses
 * the look of budgets.php (card #211): the same sidebar (partials/icons.php),
 * the same CSS tokens, the same top bar. Transactions is the active item here.
 *
 * It is gated exactly like budgets.php, including that page's logged-out
 * redirect workaround: auth_base_path() in backend/auth/session.php does not
 * yet recognize root pages other than overview.php, so a logged-out visitor is
 * sent to this folder's frontend/login.php by hand before any output.
 *
 * Card #218 (story #96) adds, below the search: a Total spent card, the
 * My Transactions list, and a Modify mode (Edit Transactions) where each row
 * has Modify and Remove. The list and edits use api/transactions.php
 * (GET and PATCH, card #219). The search code above is unchanged.
 */

declare(strict_types=1);

require_once __DIR__ . '/partials/appearance.php';

require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/auth/session.php';
require_once __DIR__ . '/partials/icons.php';
require_once __DIR__ . '/backend/money.php';

// Gate the page. This starts the session and redirects + exits for a
// logged-out visitor before any output is produced.
// Logged-out visitors: send them to this folder's login page. Needed until
// auth_base_path() in backend/auth/session.php recognizes root pages other
// than overview.php. Safe to remove once that is fixed on dev. Mirrors the
// same workaround in budgets.php.
if (auth_user_id() === null) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    header('Location: ' . $base . '/frontend/login.php', true, 303);
    exit;
}
$userId = auth_require_login();

/** Escape a value for safe output inside HTML. */
function e(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

// Only read the username, for the sidebar footer and the greeting. Failure
// here must not take the page down: fall back to a neutral label.
$username = 'there';
try {
    $pdo  = db();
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
    // #218: the user's currency, for the list and the Modify dialog
    $moneyContext = money_context($pdo, $userId);
} catch (Throwable $ex) {
    error_log('Slushie transactions error: ' . $ex->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Transactions · Slushie</title>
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

  /* ---------------- sidebar ---------------- */
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);
        border-right:1px solid var(--border);display:flex;flex-direction:column;padding:18px 0}
  .side{position:sticky;top:0;height:100vh;overflow-y:hidden}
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

  /* ---------------- main ---------------- */
  .main{flex:1;min-width:0;display:flex;flex-direction:column}
  .topbar{display:flex;align-items:center;justify-content:space-between;
          padding:12px 26px;border-bottom:1px solid var(--border);color:var(--muted)}
  .wrap{padding:26px;max-width:1240px;width:100%}
  .head{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;margin-bottom:22px}
  .head h1{font-size:25px;font-weight:600;margin-bottom:3px}
  .head p{color:var(--muted)}
  .btn{display:inline-block;padding:8px 15px;border-radius:7px;
       border:1px solid var(--border);background:var(--raised);
       color:var(--text);font-size:13px;cursor:pointer;font-family:inherit}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#1a0f0a);font-weight:600}

  .card{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:17px 19px}
  .card .ch{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:16px}
  .card .ch h2{font-size:15px;font-weight:600}

  /* ---------------- search ---------------- */
  /* Flex row that wraps instead of clipping: the input grows and may shrink to
     nothing (min-width:0), and the button never shrinks, so on a narrow screen
     the button drops onto its own line rather than overflowing. */
  .search{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:4px}
  .search input[type=search]{flex:1 1 260px;min-width:0;
       background:var(--surface);border:1px solid var(--border);border-radius:8px;
       color:var(--text);padding:10px 12px;font:inherit;font-size:14px}
  .search input[type=search]:focus{outline:none;border-color:var(--accent)}
  .search .btn{flex:0 0 auto}

  /* ---------------- results ---------------- */
  .results{display:flex;flex-direction:column}
  .result{display:grid;grid-template-columns:1.6fr 1fr 1fr 1fr;gap:14px;
          align-items:center;padding:14px 0;border-bottom:1px solid var(--border)}
  .result:first-child{border-top:1px solid var(--border)}
  .result:last-child{border-bottom:0}
  /* overflow-wrap keeps a long, unspaced seller name from pushing the row wide. */
  .result .merchant{font-weight:600;min-width:0;overflow-wrap:anywhere}
  .result .category{color:var(--muted);min-width:0;overflow-wrap:anywhere}
  .result .date{color:var(--muted);font-variant-numeric:tabular-nums}
  .result .amount{font-weight:600;font-variant-numeric:tabular-nums;text-align:right}
  .results-msg{color:var(--muted);padding:20px 2px;line-height:1.5;overflow-wrap:anywhere}
  .results-msg a{color:var(--accent);text-decoration:underline}

  @media (max-width:980px){
    .side{display:none}
  }
  /* Narrow screens: give each result its own single column so the seller,
     category, date and amount stack under one another, nothing cut off or
     overlapping. The amount drops its right alignment once it is on its own. */
  @media (max-width:560px){
    .result{grid-template-columns:1fr;gap:4px}
    .result .amount{text-align:left}
  }

  /* ---------------- #218: My Transactions list and Modify mode ---------------- */
  section.card{margin-top:20px}
  .list-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px}
  .list-head h2{font-size:18px;font-weight:600;margin-bottom:3px}
  .list-head p{color:var(--muted);font-size:13px}
  .tx-table td.tx-amount small{display:block;color:var(--subtle);font-size:11px;font-weight:400;margin-top:2px}
  .tx-table td.tx-desc.none{color:var(--subtle)}
  .field-group .help{color:var(--subtle);font-size:11px;margin-top:3px}
  .btns{display:flex;gap:9px;align-items:center;flex-wrap:wrap}
  .btn.danger{color:var(--accent)}
  .btn.danger:hover{background:var(--accent-tint);border-color:var(--accent)}
  .btn.sm{padding:6px 12px;font-size:12px}
  .total{display:flex;align-items:baseline;justify-content:space-between;gap:12px;flex-wrap:wrap}
  .total .lbl{font-size:11px;letter-spacing:.7px;text-transform:uppercase;color:var(--subtle);font-weight:600}
  .total .big{font-size:26px;font-weight:600;font-variant-numeric:tabular-nums}
  .total .count{color:var(--muted)}
  .tx-table{width:100%;border-collapse:collapse;text-align:left}
  .tx-table th{padding:12px 14px;font-size:11px;letter-spacing:.7px;text-transform:uppercase;
               color:var(--subtle);border-bottom:1px solid var(--border);font-weight:600;white-space:nowrap}
  .tx-table td{padding:13px 14px;border-bottom:1px solid var(--border);vertical-align:middle;overflow-wrap:anywhere}
  .tx-table tbody tr:last-child td{border-bottom:none}
  .tx-table td.tx-merchant{font-weight:600}
  .tx-table td.tx-amount{font-weight:600;font-variant-numeric:tabular-nums;white-space:nowrap}
  .tx-table td.tx-date{color:var(--muted)}
  .tx-table td.tx-actions{white-space:nowrap;text-align:right}
  .tx-table td.tx-actions .btn + .btn{margin-left:6px}
  .tx-empty{color:var(--muted);padding:20px 2px}
  .tx-table td.tx-iconcell{width:56px;padding-right:0}
  .err{background:var(--danger-tint, #2a1717);border:1px solid var(--danger-border, #7a3a3a);color:var(--danger, #dc2626);
       padding:14px 17px;border-radius:11px;margin-bottom:18px}
  :root[data-mode="light"] .err{background:#fee2e2;border:1px solid #f87171;color:#dc2626}
  :root[data-mode="dark"] .err{background:#2a1717;border:1px solid #7a3a3a;color:#dc2626}
  .err[hidden],.tx-empty[hidden],[hidden]{display:none !important}

  /* #309: Date range filter */
  .tx-date-filter{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap;margin:12px 0 16px;padding-top:4px}
  .tx-date-filter .filter-group{display:flex;flex-direction:column;gap:4px}
  .tx-date-filter label{font-size:11px;letter-spacing:.6px;text-transform:uppercase;color:var(--subtle);font-weight:600}
  .tx-date-filter input[type=date]{background:var(--raised);border:1px solid var(--border);border-radius:7px;
    color:var(--text);padding:8px 12px;font:inherit;font-size:13px;min-height:38px;box-sizing:border-box}
  .tx-date-filter .filter-actions{display:flex;align-items:center;gap:8px}
  .tx-date-filter .btn{min-height:38px;box-sizing:border-box}
  .tx-date-filter .btn.primary{background:#FB923C;border-color:#FB923C;color:#0B1220;font-weight:600}
  .tx-date-filter .btn.primary:hover{background:#ea580c;border-color:#ea580c}

  @media (max-width:600px){
    .tx-date-filter{flex-direction:column;align-items:stretch;gap:10px}
    .tx-date-filter .filter-group{width:100%}
    .tx-date-filter input[type=date]{width:100%}
    .tx-date-filter .filter-actions{flex-direction:column;width:100%;gap:8px}
    .tx-date-filter .filter-actions .btn{width:100%;text-align:center}
  }

  .modal{position:fixed;inset:0;background:var(--overlay);display:flex;
         align-items:center;justify-content:center;padding:20px;z-index:1050}
  .modal-box{background:var(--surface);border:1px solid var(--border);border-radius:12px;
             padding:22px 24px;width:100%;max-width:440px;max-height:100%;overflow-y:auto}
  .modal-box h2{font-size:18px;font-weight:600;margin-bottom:4px}
  .modal-box .modal-sub{color:var(--muted);font-size:13px;margin-bottom:18px}
  .modal-error{color:var(--accent);font-size:13px;margin-bottom:14px;background:var(--accent-tint);
               border:1px solid var(--accent);padding:8px 12px;border-radius:6px}
  .field-group{display:flex;flex-direction:column;gap:5px;margin-bottom:15px}
  .field-group label{font-size:11px;letter-spacing:.6px;text-transform:uppercase;color:var(--subtle);font-weight:600}
  .field-group input,.field-group select{background:var(--raised);border:1px solid var(--border);border-radius:7px;
    color:var(--text);padding:9px 12px;font:inherit;font-size:14px;width:100%}
  .field-group input:focus,.field-group select:focus{outline:none;border-color:var(--accent)}
  .field-error{color:var(--accent);font-size:12px;margin-top:3px}
  .modal-actions{display:flex;gap:9px;justify-content:flex-end;margin-top:20px}
  .remove-box{max-width:400px}

  .topbar{gap:12px}.topbar .page-name{margin-right:auto}
  .menu-toggle,.menu-close{display:none;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;background:transparent;color:var(--text);cursor:pointer;flex-shrink:0}
  .menu-toggle svg,.menu-close svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round}.menu-close{margin-left:auto}
  .menu-toggle:focus-visible,.menu-close:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
  .mobile-menu{position:fixed;inset:0;width:100%;max-width:none;height:100dvh;max-height:none;margin:0;padding:0;border:0;border-radius:0;background:var(--sidebar);color:var(--text);overflow-y:auto;overscroll-behavior:contain}
  .mobile-menu::backdrop{background:var(--sidebar)}body:has(.mobile-menu[open]){overflow:hidden}
  .mobile-menu .side{display:flex;position:static;width:100%;height:auto;min-height:100%;overflow-y:visible;padding:calc(20px + env(safe-area-inset-top)) 0 calc(24px + env(safe-area-inset-bottom));border:0}
  .mobile-menu .brand{padding:0 24px 28px;font-size:28px;gap:12px}.mobile-menu .cup{width:44px;height:44px;flex:0 0 44px;background:none}.mobile-menu .cup::before{content:"🥤";font-size:36px}
  .mobile-menu h6{padding:0 24px;margin-bottom:12px;font-size:12px}.mobile-menu .ws{margin:0 24px 28px;padding:14px 16px;font-size:17px}
  .mobile-menu .nav{gap:4px}.mobile-menu .nav a,.mobile-menu .nav button{min-height:56px;padding:12px 14px;font-size:17px;gap:16px}.mobile-menu .nav a.sub{padding-left:52px}
  .mobile-menu .ic{width:22px;height:22px;flex:0 0 22px;border:0;opacity:1}.mobile-menu .foot{padding-top:24px}
  @media (max-width:980px){.menu-toggle,.mobile-menu .menu-close{display:inline-flex}}
  /* Phones: each transaction becomes a stacked block so nothing is cut off */
  @media (max-width:640px){
    .wrap{padding:16px}
    .tx-table thead{display:none}
    .tx-table,.tx-table tbody,.tx-table tr,.tx-table td{display:block;width:100%}
    .tx-table tr{border-bottom:1px solid var(--border);padding:10px 0}
    .tx-table tbody tr:last-child{border-bottom:none}
    .tx-table td{border:none !important;padding:3px 0}
    .tx-table td.tx-actions{text-align:left;padding-top:8px}
  }
</style>
<link rel="stylesheet" href="frontend/income_by_source.css">
<link rel="stylesheet" href="frontend/category_icons.css">
<!-- Same look as the redesigned Overview (navy sidebar, sections, type) -->
<link rel="stylesheet" href="frontend/slushie-theme.css">
<link rel="stylesheet" href="frontend/transactions-visuals.css">
<?php appearance_head(); ?>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side" id="sidebar">
    <div class="brand"><img class="wordmark" src="frontend/assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="frontend/assets/logo/cup-dark.png" alt="" width="24" height="40"><button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

    <h6>Your money</h6>
    <nav class="nav">
      <a href="overview.php"><?= slushie_icon('overview') ?>Overview</a>
      <a href="accounts.php"><?= slushie_icon('accounts') ?>Accounts</a>
      <a class="on" href="transactions.php"><?= slushie_icon('transactions') ?>Transactions</a>
      <a class="sub" href="categorization.php">Categorized</a>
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
    <div class="topbar"><button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name">Transactions</span><?php appearance_controls(); ?></div>
    <?php appearance_feedback(); ?>

    <div class="wrap">

      <div class="head">
        <div>
          <h1>Transactions</h1>
        </div>
        <div class="btns">
          <button type="button" class="btn" id="btn-import">Import</button>
          <button type="button" class="btn primary" data-add-transaction-open>+ Add Transaction</button>
        </div>
      </div>

      <!-- ---------------- SUMMARY TILES (same tile style as the Overview) ---------------- -->
      <div class="tx-stats">
        <!-- #218: total spent -->
        <section class="card tx-stat" aria-label="Total spent">
          <span class="tx-stat-ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 19V5M5 12l7 7 7-7"/></svg></span>
          <div class="total">
            <div>
              <div class="lbl">Total spent</div>
              <div class="big" id="total-spent">&mdash;</div>
            </div>
          </div>
        </section>
        <div class="card tx-stat tx-stat-count">
          <span class="tx-stat-ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h10"/></svg></span>
          <div class="lbl">Transactions</div>
          <div class="big" id="tx-stat-count">&mdash;</div>
          <div class="count" id="tx-count"></div>
        </div>
      </div>

      <!-- ==================== #218: transaction list (search from #199 sits in its toolbar) ==================== -->
      <div class="err" id="tx-error" role="alert" hidden></div>

      <div class="secs one">
        <section class="sec" aria-labelledby="list-title">
          <div class="sec-h"><?= slushie_icon('transactions') ?><h2 id="list-title">My Transactions</h2><p id="list-sub">See your full transaction history provided to Slushie</p></div>
          <div class="card tx-list-card">
            <div class="tx-toolbar">
              <form class="search" id="search-form" role="search" novalidate>
                <input type="search" name="search" id="search-input"
                       aria-label="Search transactions"
                       placeholder="Search by seller, category or amount"
                       autocomplete="off">
                <button class="btn primary" type="submit">Search</button>
              </form>
              <div class="btns">
                <a class="btn" id="btn-add" href="frontend/add_transaction.php" hidden>Add Transaction</a>
                <button type="button" class="btn" id="btn-mode">Modify</button>
              </div>
            </div>

            <div class="results" id="results" aria-live="polite">
              <!-- Static starting message; JavaScript replaces it from here on. -->
              <div class="results-msg">Search your transactions by seller, category or amount.</div>
            </div>

            <!-- #309: Date range filter -->
            <form class="tx-date-filter" id="tx-date-filter" novalidate>
              <div class="filter-group">
                <label for="filter-start">From</label>
                <input type="date" id="filter-start" name="start" aria-label="From">
              </div>
              <div class="filter-group">
                <label for="filter-end">To</label>
                <input type="date" id="filter-end" name="end" aria-label="To">
              </div>
              <div class="filter-actions">
                <button type="button" class="btn primary" id="btn-filter-apply">Apply</button>
                <button type="button" class="btn" id="btn-filter-clear">Clear</button>
              </div>
            </form>

            <p class="tx-empty" id="tx-empty" hidden>You have no transactions yet.</p>
            <table class="tx-table" id="tx-table" aria-labelledby="list-title" hidden>
              <thead>
                <tr><th><span hidden>Category icon</span></th><th>Date</th><th>Merchant</th><th>Amount</th><th>Description</th><th id="tx-actions-head" hidden><span hidden>Actions</span></th></tr>
              </thead>
              <tbody id="tx-body"></tbody>
            </table>
          </div>
        </section>
      </div>

      <!-- ==================== #275: earnings by source ==================== -->
      <div class="secs one">
        <section class="sec sec-green" aria-labelledby="income-sources-title">
          <div class="sec-h"><?= slushie_icon('accounts') ?><h2 id="income-sources-title">Earnings by Source</h2></div>
          <section class="card" aria-labelledby="income-sources-title">
            <div class="list-head">
              <div>
                <p>Your income, grouped by employer or source</p>
              </div>
            </div>
            <div id="income-sources" aria-live="polite">
              <p class="ibs-msg">Loading income…</p>
            </div>
          </section>
        </section>
      </div>

    </div>
  </div>
</div>

<!-- ==================== #218: Modify Transaction dialog ==================== -->
<div class="modal" id="modify-modal" role="dialog" aria-modal="true" aria-labelledby="modify-title" hidden>
  <form class="modal-box" id="modify-form" novalidate>
    <h2 id="modify-title">Modify Transaction</h2>
    <p class="modal-sub">Update the details of this transaction.</p>
    <div class="modal-error" id="modify-error" role="alert" hidden></div>

    <div class="field-group">
      <label for="modify-merchant">Merchant</label>
      <input type="text" id="modify-merchant" maxlength="255" required>
      <div class="help">Where the money went, or who paid you.</div>
    </div>
    <div class="field-group">
      <label for="modify-category">Category</label>
      <select id="modify-category"></select>
    </div>
    <div class="field-group">
      <label for="modify-amount">Amount (<span data-currency-label></span>)</label>
      <input type="text" id="modify-amount" inputmode="decimal" maxlength="11" required>
      <div class="field-error" id="amount-error" role="alert" hidden>Amount must be a positive number</div>
    </div>
    <div class="field-group">
      <label for="modify-date">Date</label>
      <input type="date" id="modify-date" required>
    </div>
    <div class="field-group">
      <label for="modify-description">Description (optional)</label>
      <input type="text" id="modify-description" maxlength="255">
    </div>

    <div class="modal-actions">
      <button type="button" class="btn" id="modify-cancel">Cancel</button>
      <button type="submit" class="btn primary">Save changes</button>
    </div>
  </form>
</div>

<!-- ==================== #278: Add Transaction dialog ==================== -->
<div class="modal" id="add-modal" role="dialog" aria-modal="true" aria-labelledby="add-title" hidden>
  <form class="modal-box" id="add-form" method="POST" action="api/transactions.php" data-add-transaction-dialog>
    <h2 id="add-title">Add Transaction</h2>
    <p class="modal-sub">Log something you spent or received.</p>
    <div class="modal-error" role="alert" data-add-error hidden></div>
<?php require __DIR__ . '/partials/add_transaction_form.php'; ?>
    <div class="modal-actions">
      <button type="button" class="btn" data-add-transaction-cancel>Cancel</button>
      <button type="submit" class="btn primary">Save</button>
    </div>
  </form>
</div>

<!-- ==================== Import transactions from a bank CSV ==================== -->
<div class="modal" id="import-modal" role="dialog" aria-modal="true" aria-labelledby="import-title" hidden>
  <div class="modal-box">
    <h2 id="import-title">Import Transactions</h2>
    <p class="modal-sub">Choose your bank, then upload your transaction history as a CSV file.</p>
    <div class="field-group">
      <label for="import-bank">Bank</label>
      <select id="import-bank">
        <option value="" disabled selected>Select a bank</option>
        <option value="keybank">KeyBank</option>
        <option value="capital_one">Capital One</option>
      </select>
    </div>
    <div class="field-group">
      <label for="import-file">CSV file</label>
      <input type="file" id="import-file" accept=".csv,text/csv" hidden>
      <div>
        <button type="button" class="btn" id="import-upload">Upload File</button>
        <span class="modal-sub" id="import-file-name" style="margin-left:10px">No file selected</span>
      </div>
    </div>
    <div class="modal-actions">
      <button type="button" class="btn" id="import-cancel">Cancel</button>
      <button type="button" class="btn primary" id="import-finish">Finish Import</button>
    </div>
  </div>
</div>

<div class="modal" id="import-error-modal" role="alertdialog" aria-modal="true" aria-labelledby="import-error-title" hidden>
  <div class="modal-box remove-box">
    <h2 id="import-error-title">CSV File Is Not Valid</h2>
    <p class="modal-sub" id="import-error-message">The file could not be imported. Check that it is a CSV from the bank you selected.</p>
    <div class="modal-actions">
      <button type="button" class="btn primary" id="import-error-okay">Okay</button>
    </div>
  </div>
</div>

<script>
(function () {
  "use strict";

  var form    = document.getElementById("search-form");
  var input   = document.getElementById("search-input");
  var results = document.getElementById("results");

  var PROMPT = "Search your transactions by seller, category or amount.";

  // --- tiny DOM helpers. All text goes in via textContent, never innerHTML,
  //     so a value like "<b>x</b>" shows as those literal characters. ---

  function clearResults() {
    while (results.firstChild) {
      results.removeChild(results.firstChild);
    }
  }

  function showMessage(text) {
    clearResults();
    var div = document.createElement("div");
    div.className = "results-msg";
    div.textContent = text;
    results.appendChild(div);
  }

  function showLoginAgain() {
    clearResults();
    var div = document.createElement("div");
    div.className = "results-msg";
    div.appendChild(document.createTextNode("Please log in again. "));
    var link = document.createElement("a");
    link.href = "frontend/login.php";
    link.textContent = "Log in";
    div.appendChild(link);
    results.appendChild(div);
  }

  // "2026-09-20" (or with a trailing time) -> "9/20/2026". Anything that does
  // not look like a Y-M-D date is shown back unchanged rather than guessed at.
  function formatDate(raw) {
    if (typeof raw !== "string") {
      return "";
    }
    var datePart = raw.split("T")[0].split(" ")[0];
    var parts = datePart.split("-");
    if (parts.length !== 3) {
      return raw;
    }
    var y = parseInt(parts[0], 10);
    var m = parseInt(parts[1], 10);
    var d = parseInt(parts[2], 10);
    if (!y || !m || !d) {
      return raw;
    }
    return m + "/" + d + "/" + y;
  }

  // The amount arrives already formatted ("42.13"); the card pins the "USD"
  // label, so it is appended as plain text here.
  function formatAmount(raw) {
    var value = (raw === null || raw === undefined) ? "" : String(raw);
    return value + " USD";
  }

  function cell(cls, text) {
    var div = document.createElement("div");
    div.className = cls;
    div.textContent = text;
    return div;
  }

  function renderResults(items) {
    // Keep only items that actually carry a seller. An empty array, or one
    // with entries that have no merchant (e.g. [{}]), counts as no results.
    var valid = items.filter(function (it) {
      return it && typeof it.merchant === "string" && it.merchant.trim() !== "";
    });

    if (valid.length === 0) {
      showMessage("No results found.");
      return;
    }

    var list = document.createElement("div");
    list.className = "results";
    valid.forEach(function (it) {
      var row = document.createElement("div");
      row.className = "result";
      row.appendChild(cell("merchant", it.merchant));
      row.appendChild(cell("category", typeof it.category === "string" ? it.category : ""));
      row.appendChild(cell("date", formatDate(it.date)));
      row.appendChild(cell("amount", formatAmount(it.amount)));
      list.appendChild(row);
    });

    clearResults();
    results.appendChild(list);
  }

  function runSearch(text) {
    var url = "api/transaction_search.php?search=" + encodeURIComponent(text);
    fetch(url, { credentials: "same-origin" })
      .then(function (resp) {
        if (resp.status === 401) {
          showLoginAgain();
          return null;
        }
        if (!resp.ok) {
          showMessage("Search failed. Please try again.");
          return null;
        }
        return resp.json();
      })
      .then(function (data) {
        if (data === null) {
          return; // a 401 / non-OK branch already rendered its message
        }
        if (!Array.isArray(data)) {
          showMessage("Search failed. Please try again.");
          return;
        }
        renderResults(data);
      })
      .catch(function () {
        showMessage("Search failed. Please try again.");
      });
  }

  form.addEventListener("submit", function (ev) {
    ev.preventDefault();
    runSearch(input.value);
  });

  // The type="search" clear ("x") fires a "search" event with an empty value.
  // Reset to the starting prompt then, so clearing the box clears the list.
  input.addEventListener("search", function () {
    if (input.value === "") {
      showMessage(PROMPT);
    }
  });

  // Before any search, show the prompt (also covers a reset after JS loads).
  showMessage(PROMPT);
})();
</script>
<!-- ==================== #97: Remove Transaction confirmation ==================== -->
<div class="modal" id="remove-modal" role="alertdialog" aria-modal="true" aria-labelledby="remove-title" aria-describedby="remove-text" hidden>
  <div class="modal-box remove-box">
    <h2 id="remove-title">Remove this transaction?</h2>
    <p class="modal-sub" id="remove-text">Are you sure you want to delete this transaction? This will remove it from your records, and you can't undo this action.</p>
    <div class="modal-error" id="remove-error" role="alert" hidden></div>
    <div class="modal-actions">
      <button type="button" class="btn" id="remove-cancel">Cancel</button>
      <button type="button" class="btn primary" id="remove-confirm">Remove</button>
    </div>
  </div>
</div>
<script type="module">
// #97: Remove asks first, then sends DELETE to api/transactions.php?id=<id>
const $ = id => document.getElementById(id);
let target = null, reload = null;

window.openRemove = (row, afterRemove) => {
  target = row;
  reload = afterRemove;
  $('remove-error').hidden = true;
  $('remove-modal').hidden = false;
  $('remove-cancel').focus();
};
const close = () => { $('remove-modal').hidden = true; target = null; };
$('remove-cancel').addEventListener('click', close);

$('remove-confirm').addEventListener('click', async () => {
  if (!target) return;
  try {
    const response = await fetch('api/transactions.php?id=' + encodeURIComponent(target.id), {
      method: 'DELETE',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    });
    // 200 or 204 means it was removed; anything else keeps the row and shows why (card #204)
    if (!response.ok) {
      $('remove-error').textContent =
        response.status === 404 ? 'Transaction not found.'
        : response.status === 401 || response.status === 403 ? 'You are not authorized to delete this transaction.'
        : 'Unable to delete transaction. Please try again.';
      $('remove-error').hidden = false;
      return;
    }
    close();
    if (reload) await reload();
  } catch {
    $('remove-error').textContent = 'Unable to delete transaction. Please try again.';
    $('remove-error').hidden = false;
  }
});
</script>

<!-- ==================== #218: list, total, and Modify mode ==================== -->
<?php require __DIR__ . '/partials/money.php'; ?>
<script type="module">
import * as Money from './frontend/money.js';
import { iconFor, iconTile, openCategoryDialog } from './frontend/category_icons.js';

const CATEGORIES = ['Shopping', 'Groceries', 'Eating out', 'Transport', 'Housing and bills', 'Bills',
                    'Streaming', 'Subscriptions', 'Entertainment', 'Other'];
const api = 'api/transactions.php';
const $ = id => document.getElementById(id);
let rows = [];
let editing = false;
let current = null;
let isFiltered = false;

// Show a stored date like 2026-09-12 as 9/12/2026, like the Figma and the search results
function shortDate(iso) {
  const [y, m, d] = iso.split('-').map(Number);
  return m + '/' + d + '/' + y;
}

// Longer form for screen-reader button labels
function niceDate(iso) {
  const [y, m, d] = iso.split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

function showError(message) {
  $('tx-error').textContent = message;
  $('tx-error').hidden = !message;
}

// Every value goes in with textContent, so a merchant like <b>x</b> shows as plain text
function cell(tr, text, cls) {
  const td = document.createElement('td');
  td.textContent = text;
  td.className = cls;
  tr.appendChild(td);
  return td;
}

function render() {
  const body = $('tx-body');
  body.replaceChildren();
  for (const row of rows) {
    const tr = document.createElement('tr');
    tr.dataset.id = row.id;
    const income = row.category.trim().toLowerCase() === 'income';
    const refund = row.isSpending === true && Money.units(row.amount) < 0n;
    tr.className = income || refund ? 'tx-in' : '';
    const iconButton = document.createElement('button');
    iconButton.type = 'button';
    iconButton.className = 'tx-icon-btn';
    iconButton.dataset.action = 'icon';
    iconButton.title = row.category;
    iconButton.setAttribute('aria-label', 'Category ' + row.category + '. Choose an icon for ' + row.merchant + ' on ' + niceDate(row.date));
    iconButton.appendChild(iconTile(iconFor(row.category), 36));
    cell(tr, '', 'tx-iconcell').appendChild(iconButton);
    const dateCell = cell(tr, shortDate(row.date), 'tx-date');
    dateCell.dataset.date = row.date;
    dateCell.title = niceDate(row.date);
    cell(tr, row.merchant, 'tx-merchant');
    // CSS supplies the sign; retain original signed amounts for spending calculations.
    const roundedAmount = Money.round(row.amount, row.currency).replace(/^-/, '');
    const amount = cell(tr, roundedAmount.replace(/\B(?=(\d{3})+(?!\d))/g, ','), 'tx-amount');
    const code = document.createElement('small');
    code.textContent = Money.label(row.currency);
    amount.appendChild(code);
    cell(tr, row.description ?? 'No Description', row.description === null ? 'tx-desc none' : 'tx-desc');
    if (editing) {
      const actions = cell(tr, '', 'tx-actions');
      for (const [label, action] of [['Modify', 'modify'], ['Remove', 'remove']]) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn sm' + (action === 'remove' ? ' danger' : '');
        button.textContent = label;
        button.dataset.action = action;
        button.setAttribute('aria-label', label + ' ' + row.merchant + ' on ' + niceDate(row.date));
        actions.appendChild(button);
      }
    }
    body.appendChild(tr);
  }
  const filtered = typeof isFiltered !== 'undefined' && isFiltered;
  if (filtered) {
    $('tx-empty').textContent = 'No transactions in this date range.';
  } else {
    $('tx-empty').textContent = 'You have no transactions yet.';
  }
  $('tx-empty').hidden = rows.length > 0;
  $('tx-table').hidden = rows.length === 0;
  $('tx-actions-head').hidden = !editing;
  // The API excludes income, card payments and transfers; signed refunds adjust spending.
  $('total-spent').textContent = Money.format(Money.add(rows.filter(row => row.isSpending === true).map(row => row.amount)));
  $('tx-count').textContent = 'Showing ' + rows.length + ' of ' + rows.length + ' transactions';
}

async function load() {
  const url = (arguments.length > 0 && typeof arguments[0] === 'string') ? arguments[0] : api;
  try {
    const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!response.ok) throw new Error();
    const data = await response.json();
    if (!Array.isArray(data)) throw new Error();
    rows = data;
    showError('');
    render();
  } catch {
    showError('Could not load your transactions right now.');
  }
}

function normalizeDateInput(raw) {
  if (!raw) return '';
  raw = raw.trim();
  if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) return raw;
  const match = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(raw);
  if (match) {
    return match[3] + '-' + match[1].padStart(2, '0') + '-' + match[2].padStart(2, '0');
  }
  return raw;
}

function applyFilter() {
  const start = normalizeDateInput($('filter-start').value);
  const end = normalizeDateInput($('filter-end').value);

  if (!start || !end) {
    showError('Choose both a start date and an end date.');
    return;
  }
  if (start > end) {
    showError('Your start date must be on or before your end date.');
    return;
  }
  isFiltered = true;
  load(api + '?start=' + encodeURIComponent(start) + '&end=' + encodeURIComponent(end));
}

function clearFilter() {
  $('filter-start').value = '';
  $('filter-end').value = '';
  isFiltered = false;
  showError('');
  load(api);
}

$('btn-filter-apply').addEventListener('click', applyFilter);
$('btn-filter-clear').addEventListener('click', clearFilter);
$('tx-date-filter').addEventListener('submit', event => {
  event.preventDefault();
  applyFilter();
});

// Modify switches the list to Edit Transactions; Finish Modifying switches back
$('btn-mode').addEventListener('click', () => {
  editing = !editing;
  $('list-title').textContent = editing ? 'Edit Transactions' : 'My Transactions';
  $('list-sub').textContent = editing ? 'Modify your transaction history to fix mistakes' : 'See your full transaction history provided to Slushie';
  $('btn-mode').textContent = editing ? 'Finish Modifying' : 'Modify';
  $('btn-add').hidden = !editing;
  render();
});

$('tx-body').addEventListener('click', event => {
  const button = event.target.closest('button[data-action]');
  if (!button) return;
  const row = rows.find(item => item.id === button.closest('tr').dataset.id);
  if (button.dataset.action === 'modify') openModify(row);
  if (button.dataset.action === 'icon') openIcon(row);
  if (button.dataset.action === 'remove' && typeof window.openRemove === 'function') window.openRemove(row, load);
});

// ---------------- Modify Transaction dialog ----------------
function openModify(row) {
  current = row;
  $('modify-merchant').value = row.merchant;
  const select = $('modify-category');
  select.replaceChildren(...[...new Set([...CATEGORIES, row.category])].map(name => new Option(name, name)));
  select.value = row.category;
  Money.prefill($('modify-amount'), row.amount);
  $('modify-date').value = row.date;
  $('modify-description').value = row.description ?? '';
  $('amount-error').hidden = true;
  $('modify-error').hidden = true;
  $('modify-modal').hidden = false;
  $('modify-merchant').focus();
}

function closeModify() {
  $('modify-modal').hidden = true;
  current = null;
}
$('modify-cancel').addEventListener('click', closeModify);

$('modify-form').addEventListener('submit', async event => {
  event.preventDefault();
  // Check the amount first, so a bad amount never sends a request
  const amountInput = $('modify-amount');
  const same = Money.unchanged(amountInput);
  const amount = same ? null : Money.parse(amountInput.value);
  if (!same && amount === null) {
    $('amount-error').hidden = false;
    amountInput.focus();
    return;
  }
  $('amount-error').hidden = true;
  const merchant = $('modify-merchant').value.trim();
  if (merchant === '' || !$('modify-date').value) {
    $('modify-error').textContent = 'Please fill in a merchant and a date.';
    $('modify-error').hidden = false;
    return;
  }

  // Send only the fields that changed
  const changes = {};
  if (merchant !== current.merchant) changes.merchant = merchant;
  if ($('modify-category').value !== current.category) changes.category = $('modify-category').value;
  if (amount !== null) { changes.amount = Number(amount); changes.inputCurrency = Money.currency; }
  if ($('modify-date').value !== current.date) changes.date = $('modify-date').value;
  const description = $('modify-description').value.trim();
  if (description !== (current.description ?? '')) changes.description = description;
  if (Object.keys(changes).length === 0) { closeModify(); return; }

  try {
    const response = await fetch(api + '?id=' + encodeURIComponent(current.id), {
      method: 'PATCH',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(changes),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
      $('modify-error').textContent = data.error || 'Could not save your changes.';
      $('modify-error').hidden = false;
      return;
    }
    closeModify();
    await load();
  } catch {
    $('modify-error').textContent = 'Could not save your changes.';
    $('modify-error').hidden = false;
  }
});

// ---------------- Choose an icon dialog (#263, frontend/category_icons.js) ----------------
function openIcon(row) {
  openCategoryDialog({ row, rows, api, onSaved: load, niceDate: shortDate });
}

// Escape closes an open dialog without saving
document.addEventListener('keydown', event => {
  if (event.key === 'Escape') document.querySelectorAll('.modal').forEach(modal => { modal.hidden = true; });
});

// #278: after Add Transaction saves, reload the total, the list and Earnings by Source.
// income_by_source.js loads on import, so a fresh copy of it reloads that card.
document.addEventListener('transaction-added', () => {
  load();
  import('./frontend/income_by_source.js?reload=' + Date.now());
});

load();
</script>
<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a class="on" href="transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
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
if (bottomMore) bottomMore.onclick = menuToggle.onclick;
menu.onclose = () => { document.querySelector('.shell').prepend(sidebar); menuToggle.setAttribute('aria-expanded','false'); (mobile.matches ? menuToggle : sidebar.querySelector('a')).focus(); };
menu.onclick = event => { if (event.target.closest('a')) menu.close(); };
mobile.addEventListener('change', () => { if (!mobile.matches && menu.open) menu.close(); });
window.addEventListener('pageshow', () => { if (menu.open) menu.close(); else if (sidebar.parentElement === menu) menu.onclose(); });
</script>
<script type="module" src="frontend/income_by_source.js"></script>
<script type="module" src="frontend/import_transactions.js"></script>
<script type="module" src="frontend/transactions-visuals.js"></script>
<script type="module" src="frontend/avatar.js"></script>
</body>
</html>
