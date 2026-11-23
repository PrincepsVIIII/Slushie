<?php
/**
 * Slushie - Categorization (card #263, frontend).
 *
 * Under Transactions in the sidebar. Built from the Figma "Transaction
 * Categorization" page: Income Sources, Spending by category bars, and
 * Categorized transactions cards with a Recategorize link per transaction.
 * It reads the existing api/transactions.php and api/income_by_source.php and
 * changes a category with the shared dialog in frontend/category_icons.js.
 * Original header of the page this one was copied from follows.
 *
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
<title>Categorized · Slushie</title>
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
  .err{background:var(--accent-tint);border:1px solid var(--accent);color:var(--accent);
       padding:14px 17px;border-radius:11px;margin-bottom:18px}
  .err[hidden],.tx-empty[hidden],[hidden]{display:none !important}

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

  /* Mobile menu (three lines, top left), same as subscriptions.php */
  .topbar-left{display:flex;align-items:center;gap:12px}
  .menu-btn{display:none;align-items:center;gap:6px;background:var(--raised);
            border:1px solid var(--border);border-radius:7px;color:var(--text);
            padding:6px 10px;font-size:13px;cursor:pointer}
  .menu-btn svg{width:18px;height:18px}
  .sidebar-backdrop{display:none}
  @media (max-width:980px){
    .menu-btn{display:inline-flex}
    .side{position:fixed;top:0;left:0;bottom:0;width:250px;z-index:1000;box-shadow:4px 0 24px rgba(0,0,0,.6)}
    .side.open{display:flex !important}
    .sidebar-backdrop.active{display:block;position:fixed;inset:0;background:var(--overlay);z-index:999}
  }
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

  /* ---------------- #263: Categorization page ---------------- */
  .crumbs{color:var(--subtle);font-size:12px;margin-bottom:14px;display:flex;gap:8px}
  .crumbs a:hover{color:var(--text)}
  .crumbs span:last-child{color:var(--muted)}
  .sec-head{display:flex;align-items:baseline;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:6px}
  .sec-head h2{font-size:18px;font-weight:600}
  .sec-sub{color:var(--muted);font-size:13px;margin-bottom:16px}
  .inc-total{color:var(--success);font-weight:600;font-size:18px;font-variant-numeric:tabular-nums}
  .inc-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px}
  .inc-tile{display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--raised);
            border-radius:10px;padding:14px 16px}
  .inc-tile .name{font-weight:600;overflow-wrap:anywhere}
  .inc-tile .meta{color:var(--muted);font-size:12px;margin-top:3px}
  .inc-tile .amt{color:var(--success);font-weight:600;white-space:nowrap;font-variant-numeric:tabular-nums}
  .bars{display:flex;flex-direction:column;gap:16px}
  .bar .label{display:flex;align-items:center;gap:8px;margin-bottom:6px}
  .bar .dot,.cat-head .dot{width:10px;height:10px;border-radius:50%;flex:0 0 10px;background:var(--c,var(--muted))}
  .bar .label .nm{flex:1;min-width:0;overflow-wrap:anywhere}
  .bar .label .val{color:var(--muted);font-variant-numeric:tabular-nums;white-space:nowrap}
  .bar .track{height:10px;border-radius:5px;background:var(--raised);overflow:hidden}
  .bar .fill{height:100%;border-radius:5px;background:var(--c,var(--muted))}
  .cat-cards{display:flex;flex-direction:column;gap:12px}
  .cat-card{border:1px solid var(--border);border-radius:11px;background:var(--surface)}
  .cat-head{display:flex;align-items:center;gap:12px;width:100%;background:none;border:0;color:inherit;
            font:inherit;text-align:left;padding:16px 20px;cursor:pointer;border-radius:11px;flex-wrap:wrap}
  .cat-head:hover{background:var(--raised)}
  .cat-head:focus-visible{outline:2px solid var(--accent);outline-offset:-2px}
  .cat-head .nm{flex:1;min-width:120px;font-weight:600;font-size:15px}
  .badge{display:inline-flex;align-items:center;gap:6px;background:var(--raised);border:1px solid var(--border);
         color:var(--muted);border-radius:999px;padding:3px 10px;font-size:12px;white-space:nowrap}
  .cat-head .tot{font-weight:600;font-variant-numeric:tabular-nums;white-space:nowrap}
  .cat-link{color:var(--accent);font-size:13px;white-space:nowrap}
  .chev{width:16px;height:16px;flex:0 0 16px;color:var(--muted);transition:transform .15s}
  .cat-card.open .chev{transform:rotate(180deg)}
  .cat-body{border-top:1px solid var(--border);padding:8px 20px 12px}
  .txn{display:grid;grid-template-columns:90px 1fr auto auto;gap:6px 16px;align-items:center;padding:9px 0}
  .txn .d{color:var(--muted);font-variant-numeric:tabular-nums}
  .txn .m{min-width:0;overflow-wrap:anywhere}
  .txn .m small{color:var(--subtle);font-size:12px;margin-left:6px}
  .txn .a{font-weight:600;font-variant-numeric:tabular-nums;white-space:nowrap;text-align:right}
  .txn .re{background:none;border:0;color:var(--accent);font:inherit;font-size:13px;cursor:pointer;padding:0}
  .txn .re:hover{text-decoration:underline}
  .cat-msg{color:var(--muted);padding:14px 2px;line-height:1.5}
  .asof{color:var(--subtle);font-size:12px;text-align:right;margin-top:18px}
  @media (max-width:640px){
    .txn{grid-template-columns:1fr auto}
    .txn .d{grid-column:1 / -1}
    .cat-head{padding:14px}
    .cat-body{padding:8px 14px 12px}
  }
</style>
<link rel="stylesheet" href="frontend/category_icons.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<!-- Same look as the redesigned Overview (sidebar, sections, type) -->
<link rel="stylesheet" href="frontend/slushie-theme.css">
<link rel="stylesheet" href="frontend/categorization-visuals.css">
<?php appearance_head(); ?>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side" id="sidebar">
    <div class="brand"><img class="wordmark" src="frontend/assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="frontend/assets/logo/cup-dark.png" alt="" width="24" height="40"></div>

    <h6>Your money</h6>
    <nav class="nav">
      <a href="overview.php"><?= slushie_icon('overview') ?>Overview</a>
      <a href="accounts.php"><?= slushie_icon('accounts') ?>Accounts</a>
      <a href="transactions.php"><?= slushie_icon('transactions') ?>Transactions</a>
      <a class="sub on" href="categorization.php" aria-current="page">Categorized</a>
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

  <div class="sidebar-backdrop" id="sidebar-backdrop"></div>

  <!-- ==================== MAIN ==================== -->
  <div class="main">
    <div class="topbar">
      <div class="topbar-left">
        <button type="button" class="menu-btn" id="menu-toggle" aria-label="Open navigation menu" aria-expanded="false" aria-controls="sidebar">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
          <span>Menu</span>
        </button>
        <span>Categorized</span>
      </div>
      <?php appearance_controls(); ?>
    </div>
    <?php appearance_feedback(); ?>

    <div class="wrap">
      <nav class="crumbs" aria-label="Breadcrumb"><a href="transactions.php">Transactions</a><span aria-hidden="true">/</span><span>Categorized</span></nav>

      <div class="head">
        <div>
          <h1>Categorization</h1>
          <p>Slushie automatically groups your transactions by category.</p>
        </div>
        <div class="btns">
          <a class="btn" href="transactions.php">Import Transactions</a>
        </div>
      </div>

      <div class="err" id="cat-error" role="alert" hidden></div>

      <section class="card" aria-labelledby="inc-title">
        <div class="sec-head">
          <h2 id="inc-title">Income Sources</h2>
          <span class="inc-total" id="inc-total" hidden></span>
        </div>
        <p class="sec-sub">Your income, grouped by employer or source</p>
        <div id="inc-list" aria-live="polite"><p class="cat-msg">Loading income…</p></div>
      </section>

      <section class="card" aria-labelledby="bars-title">
        <div class="sec-head">
          <h2 id="bars-title">Spending by category</h2>
        </div>
        <p class="sec-sub" id="bars-sub">Loading spending…</p>
        <div class="bars" id="bars"></div>
      </section>

      <section class="card" aria-labelledby="cards-title">
        <div class="sec-head">
          <h2 id="cards-title">Categorized transactions</h2>
        </div>
        <p class="sec-sub">Click a category to view its transactions. Something look wrong? Fix the category from there.</p>
        <div class="cat-cards" id="cat-cards"></div>
      </section>

    </div>
  </div>
</div>

<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a class="on" href="transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a href="budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a href="goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="sidebar" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>

<?php require __DIR__ . '/partials/money.php'; ?>
<script type="module">
import * as Money from './frontend/money.js';
import { iconFor, iconTile, iconColor, openCategoryDialog } from './frontend/category_icons.js';

const api = 'api/transactions.php';
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const FALLBACK_COLORS = Array.from({length: 8}, (_, index) => `var(--chart-${index + 1})`);
const $ = id => document.getElementById(id);
let rows = [];
const openCards = new Set();

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

// 2026-09-12 -> 9/12/2026, like the Transactions page
function shortDate(iso) {
  const [y, m, d] = iso.split('-').map(Number);
  return m + '/' + d + '/' + y;
}

function showError(message) {
  $('cat-error').textContent = message;
  $('cat-error').hidden = !message;
}

function colorFor(category, index) {
  const icon = iconFor(category);
  return icon.none ? FALLBACK_COLORS[index % FALLBACK_COLORS.length] : iconColor(icon);
}

// The month shown: this month, or the latest month that has spending
function pickMonth(spending) {
  const now = new Date();
  const current = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0');
  if (spending.some(row => row.date.startsWith(current))) return current;
  const months = spending.map(row => row.date.slice(0, 7)).sort();
  return months.length ? months[months.length - 1] : current;
}

function monthName(key) {
  const [y, m] = key.split('-').map(Number);
  return MONTHS[m - 1] + ' ' + y;
}

function renderIncome(groups) {
  const list = $('inc-list');
  if (!Array.isArray(groups) || groups.length === 0) {
    list.replaceChildren(el('p', 'cat-msg', 'No income to show yet.'));
    $('inc-total').hidden = true;
    return;
  }
  const grid = el('div', 'inc-grid');
  for (const group of groups) {
    const tile = el('div', 'inc-tile');
    const text = el('div');
    text.append(el('div', 'name', group.source));
    const payouts = Array.isArray(group.payouts) ? group.payouts : [];
    const latest = payouts.map(payout => payout.date).sort().pop();
    text.append(el('div', 'meta', latest ? payouts.length + (payouts.length === 1 ? ' payout' : ' payouts') + ' · latest ' + shortDate(latest) : 'Income'));
    tile.append(text, el('span', 'amt', '+' + Money.format(group.total)));
    grid.appendChild(tile);
  }
  list.replaceChildren(grid);
  $('inc-total').textContent = '+' + Money.format(Money.add(groups.map(group => group.total)));
  $('inc-total').hidden = false;
}

function render() {
  const spending = rows.filter(row => row.isSpending !== false);
  const month = pickMonth(spending);
  const inMonth = spending.filter(row => row.date.startsWith(month));

  // Group by category, biggest first. A category whose refunds cancel its spending is left out.
  const groups = new Map();
  for (const row of inMonth) {
    const key = row.category;
    if (!groups.has(key)) groups.set(key, []);
    groups.get(key).push(row);
  }
  const cats = [...groups.entries()]
    .map(([name, items]) => ({ name, items, total: Money.add(items.map(item => item.amount)) }))
    .filter(cat => Money.units(cat.total) > 0n)
    .sort((a, b) => (Money.units(b.total) > Money.units(a.total) ? 1 : -1));
  const grand = Money.add(cats.map(cat => cat.total).concat('0'));

  const bars = $('bars');
  const cards = $('cat-cards');
  bars.replaceChildren();
  cards.replaceChildren();
  if (cats.length === 0) {
    $('bars-sub').textContent = 'No spending to show yet.';
    cards.appendChild(el('p', 'cat-msg', 'No transactions to categorize yet.'));
    return;
  }
  $('bars-sub').textContent = 'Total spending ' + (month === pickMonth([]) ? 'this month' : 'in ' + monthName(month)) + ': ' + Money.format(grand);

  cats.forEach((cat, index) => {
    const color = colorFor(cat.name, index);
    const share = Number(Money.units(cat.total) * 10000n / Money.units(grand)) / 100;

    const bar = el('div', 'bar');
    bar.style.setProperty('--c', color);
    const label = el('div', 'label');
    label.append(el('span', 'dot'), el('span', 'nm', cat.name), el('span', 'val', Money.format(cat.total) + ' · ' + Math.round(share) + '%'));
    const track = el('div', 'track');
    const fill = el('div', 'fill');
    fill.style.width = share + '%';
    track.appendChild(fill);
    bar.append(label, track);
    bars.appendChild(bar);

    const open = openCards.has(cat.name);
    const card = el('div', 'cat-card' + (open ? ' open' : ''));
    card.style.setProperty('--c', color);
    const head = el('button', 'cat-head');
    head.type = 'button';
    head.setAttribute('aria-expanded', String(open));
    const imported = cat.items.some(item => item.source === 'imported');
    const badge = el('span', 'badge', (imported ? '\u2713 Auto-categorized' : 'Added by you'));
    const chev = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    chev.setAttribute('viewBox', '0 0 24 24');
    chev.setAttribute('class', 'chev');
    chev.setAttribute('fill', 'none');
    chev.setAttribute('stroke', 'currentColor');
    chev.setAttribute('stroke-width', '2');
    chev.setAttribute('stroke-linecap', 'round');
    chev.setAttribute('stroke-linejoin', 'round');
    chev.innerHTML = '<path d="M6 9l6 6 6-6"/>';
    head.append(el('span', 'dot'), el('span', 'nm', cat.name), badge, el('span', 'tot', Money.format(cat.total)), el('span', 'cat-link', 'Fix category'), chev);
    card.appendChild(head);

    const body = el('div', 'cat-body');
    body.hidden = !open;
    for (const item of cat.items.slice().sort((a, b) => (a.date < b.date ? 1 : -1))) {
      const line = el('div', 'txn');
      const merchant = el('span', 'm', item.merchant);
      merchant.appendChild(el('small', '', item.description ?? 'No Description'));
      const redo = el('button', 're', 'Recategorize');
      redo.type = 'button';
      redo.setAttribute('aria-label', 'Recategorize ' + item.merchant + ' on ' + shortDate(item.date));
      redo.addEventListener('click', () => openCategoryDialog({ row: item, rows, api, onSaved: load, niceDate: shortDate }));
      line.append(el('span', 'd', shortDate(item.date)), merchant, el('span', 'a', Money.format(item.amount, item.currency)), redo);
      body.appendChild(line);
    }
    card.appendChild(body);
    head.addEventListener('click', () => {
      const now = body.hidden;
      body.hidden = !now;
      card.classList.toggle('open', now);
      head.setAttribute('aria-expanded', String(now));
      if (now) openCards.add(cat.name); else openCards.delete(cat.name);
    });
    cards.appendChild(card);
  });
}

async function load() {
  try {
    const response = await fetch(api, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!response.ok) throw new Error();
    rows = await response.json();
    showError('');
  } catch {
    showError('Could not load your transactions right now.');
    rows = [];
  }
  render();
}

async function loadIncome() {
  try {
    const response = await fetch('api/income_by_source.php', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!response.ok) throw new Error();
    renderIncome(await response.json());
  } catch {
    $('inc-list').replaceChildren(el('p', 'cat-msg', 'Could not load your income right now.'));
  }
}

// ---------------- mobile navigation menu (same as transactions.php) ----------------
const menuToggle = $('menu-toggle'), sidebar = $('sidebar'), backdrop = $('sidebar-backdrop');
const setMenu = open => {
  sidebar.classList.toggle('open', open);
  backdrop.classList.toggle('active', open);
  menuToggle.setAttribute('aria-expanded', String(open));
};
menuToggle.addEventListener('click', () => setMenu(!sidebar.classList.contains('open')));
backdrop.addEventListener('click', () => setMenu(false));
// Phone bottom bar: "More pages" opens the same menu
const bottomMore = $('bottom-more');
bottomMore.addEventListener('click', () => {
  setMenu(true);
  bottomMore.setAttribute('aria-expanded', 'true');
});
backdrop.addEventListener('click', () => bottomMore.setAttribute('aria-expanded', 'false'));

load();
loadIncome();
</script>
<script type="module" src="frontend/avatar.js"></script>
<script type="module" src="frontend/categorization-visuals.js"></script>
</body>
</html>
