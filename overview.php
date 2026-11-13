<?php
/**
 * Slushie - Overview
 * Card #163: categorizing and quantifying dashboard.
 *
 * Structure follows the Figma Overview frame. Sections owned by other stories
 * are laid out in full with their real labels, and their figures are left as
 * placeholders until those cards land. Every placeholder carries
 * data-owner="<story>" so the handoff points are greppable.
 *
 * Signed-in accounts load their figures from the database. Accounts without
 * transactions display the empty state and an Import call to action.
 * auth_require_login() gates the page, and db() supplies the shared connection.
 */

declare(strict_types=1);

require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/money.php';
require_once __DIR__ . '/backend/auth/session.php';
require_once __DIR__ . '/partials/icons.php';
require_once __DIR__ . '/partials/statement_download.php';

$categories = [];
$recent     = [];
$spentTotal = null;   // null means "no figure to show yet"
$username   = 'there';
$error      = null;
$hasRows    = false;

$userId = auth_require_login();

try {
    $pdo = db();

    $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $username = (string) ($stmt->fetchColumn() ?: 'there');

    // Does this account have anything at all? Drives the empty state.
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM transactions WHERE user_id = ?');
    $stmt->execute([$userId]);
    $hasRows = ((int) $stmt->fetchColumn()) > 0;

    $moneyContext = money_context($pdo, $userId);
    $currency = $moneyContext['currency'];
    $spentUsd = money_sql_sum('t.amount', 't.currency', 'USD');
    $spentDisplay = money_sql_sum('t.amount', 't.currency', $currency);
    $budgetUsd = money_sql_convert('b.amount', 'b.currency', 'USD');
    $budgetDisplay = money_sql_convert('b.amount', 'b.currency', $currency);
    // Spending this month by category, with the budget alongside.
    //   amount is signed, so a refund subtracts on its own
    //   Payment/Credit is excluded: paying the card is not a purchase
    //   LEFT JOIN so a category with no budget still renders
    $sql = "
        SELECT  t.category,
                {$spentUsd} AS spent,
                COALESCE({$budgetUsd}, 0.00) AS budget,
                b.amount AS amount, b.currency, '{$currency}' AS displayCurrency,
                {$spentDisplay} AS displaySpent,
                COALESCE({$budgetDisplay}, 0.00) AS displayAmount
        FROM    transactions t
        LEFT JOIN budgets b
               ON b.user_id  = t.user_id
              AND b.category = t.category
        WHERE   t.user_id = :uid
          AND   (t.bank_category IS NULL OR t.bank_category <> 'Payment/Credit')
          AND   LOWER(TRIM(t.category)) <> 'income'
          AND   MONTH(t.transaction_date) = MONTH(CURDATE())
          AND   YEAR(t.transaction_date)  = YEAR(CURDATE())
        GROUP BY t.category, b.amount, b.currency
        ORDER BY spent DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':uid' => $userId]);
    $categories = $stmt->fetchAll();

    if ($hasRows) {
        $totalUsd = money_sql_sum('amount', 'currency', 'USD');
        $totalDisplay = money_sql_sum('amount', 'currency', $currency);
        $stmt = $pdo->prepare("SELECT {$totalUsd} AS spent, {$totalDisplay} AS displaySpent
            FROM transactions WHERE user_id = ?
            AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')
            AND LOWER(TRIM(category)) <> 'income'
            AND MONTH(transaction_date) = MONTH(CURDATE()) AND YEAR(transaction_date) = YEAR(CURDATE())");
        $stmt->execute([$userId]);
        $totals = $stmt->fetch();
        $spentTotal = $totals['spent'];
        $displaySpentTotal = $totals['displaySpent'];
    }

    $display = money_sql_convert('amount', 'currency', $currency);
    $stmt = $pdo->prepare(
        "SELECT merchant, category, amount, currency, '{$currency}' AS displayCurrency, {$display} AS displayAmount, transaction_date
           FROM transactions
          WHERE user_id = ?
       ORDER BY transaction_date DESC, id DESC
          LIMIT 3"
    );
    $stmt->execute([$userId]);
    $recent = $stmt->fetchAll();
} catch (Throwable $e) {
    // Never echo the driver message: it carries the database name and user.
    // Throwable covers both a failed connection and any query error.
    $error = 'Could not load your spending right now.';
    error_log('Slushie overview error: ' . $e->getMessage());
}

function e(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function pct(string $spent, string $budget): int
{
    $b = (float) $budget;
    return $b <= 0.0 ? 0 : (int) floor(((float) $spent / $b) * 100);
}

$hour     = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$monthLbl = strtoupper(date('F Y'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Overview · Slushie</title>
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
  /* "Log out" is a POST form, but it should read as just another nav row. */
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
          padding:0 26px;min-height:44px;border-bottom:1px solid var(--border);color:var(--muted)}
  .wrap{padding:26px;max-width:1240px;width:100%}
  .head{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;margin-bottom:22px}
  .head h1{font-size:25px;font-weight:600;margin-bottom:3px}
  .head p{color:var(--muted)}
  .btns{display:flex;gap:9px;flex-shrink:0}
  .btn{display:inline-block;padding:8px 15px;border-radius:7px;
       border:1px solid var(--border);background:var(--raised);
       color:var(--text);font-size:13px;cursor:pointer;font-family:inherit}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:#1a0f0a;font-weight:600}

  .err{background:var(--accent-tint);border:1px solid var(--accent);color:var(--accent);
       padding:14px 17px;border-radius:11px;margin-bottom:18px}

  .tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(196px,1fr));gap:15px;margin-bottom:20px}
  .tile{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:15px 17px}
  .tile .lbl{font-size:10px;letter-spacing:.7px;color:var(--subtle);
             text-transform:uppercase;margin-bottom:9px}
  .tile .big{font-size:29px;font-weight:600;letter-spacing:-.5px;font-variant-numeric:tabular-nums}
  .tile .sub{color:var(--muted);font-size:12px;margin-top:5px}

  /* placeholder where a figure will go */
  .ph{display:inline-block;background:var(--raised);border-radius:5px;
      height:1em;vertical-align:-.12em}
  .ph.w-big{width:118px;height:29px;border-radius:7px}
  .ph.w-mid{width:74px}
  .ph.w-sm{width:46px}
  .ph.w-txt{width:150px;height:.8em}

  .grid{display:grid;grid-template-columns:1.55fr 1fr;gap:15px;align-items:start}
  .col{display:flex;flex-direction:column;gap:15px}
  .card{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:17px 19px}
  .card.hl{background:var(--accent-tint);border-color:var(--accent)}
  .card .ch{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:16px}
  .card .ch h2{font-size:15px;font-weight:600}
  .card .ch .sub2{font-size:11px;color:var(--subtle);font-weight:400}
  .card .ch a{font-size:12px;color:var(--accent);white-space:nowrap}

  .catrow{margin-bottom:15px}
  .catrow:last-child{margin-bottom:0}
  .catline{display:flex;justify-content:space-between;align-items:baseline;gap:12px;margin-bottom:7px}
  .catline .amt{font-variant-numeric:tabular-nums;font-weight:600;white-space:nowrap}
  .catline .of{color:var(--subtle);font-weight:400;font-size:12px;margin-left:5px}
  .bar{height:4px;border-radius:2px;background:var(--raised);overflow:hidden}
  .bar i{display:block;height:100%;border-radius:2px;background:var(--accent)}
  .bar i.ok{background:var(--success)}
  .bar i.near{background:var(--warn)}

  .txrow{display:flex;justify-content:space-between;align-items:baseline;gap:12px;
         padding:9px 0;border-bottom:1px solid var(--border)}
  .txrow:last-child{border-bottom:0;padding-bottom:0}
  .txrow small{display:block;color:var(--subtle);font-size:11px;margin-top:2px}
  .txrow .amt{font-variant-numeric:tabular-nums;white-space:nowrap;text-align:right}

  /* first run call to action */
  .cta{text-align:center;padding:26px 16px}
  .cta h3{font-size:15px;font-weight:600;margin-bottom:6px}
  .cta p{color:var(--muted);margin-bottom:16px;font-size:13px;line-height:1.5}

  .stub{color:var(--subtle);font-size:12px;line-height:1.6}
  .soon{display:inline-block;font-size:10px;letter-spacing:.5px;text-transform:uppercase;
        color:var(--subtle);border:1px solid var(--border);border-radius:4px;padding:1px 6px}
  .bills-widget{padding:0}
  .bills-widget>a{display:block;padding:17px 19px;border-radius:11px}
  .bills-widget:has(a:hover){border-color:var(--accent)}
  .bills-widget .manage{color:var(--accent);font-size:13px}
  .bills-widget ul{list-style:none}
  .bill-row{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:14px 0;border-bottom:1px solid var(--border)}
  .bill-row:last-child{border:0;padding-bottom:0}
  .bill-row>div{min-width:0;overflow-wrap:anywhere}
  .bill-row small{display:block;color:var(--muted);margin-top:5px}
  .bill-row .amt{flex-shrink:0;font-variant-numeric:tabular-nums}
  #bills-retry{margin:0 19px 17px;min-height:44px}
  #bills-retry[hidden]{display:none}
  .bills-widget a:focus-visible{outline:2px solid var(--accent);outline-offset:3px}
  .bill-reminders{margin-bottom:24px;background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:18px 20px;box-sizing:border-box;width:100%;max-width:100%}
  .bill-reminders-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px}
  .bill-reminders-header h2{font-size:16px;font-weight:600;margin:0;color:var(--text)}
  .bill-reminders-list{display:flex;flex-direction:column;gap:10px;box-sizing:border-box;width:100%}
  .bill-reminder-alert{display:flex;align-items:center;padding:12px 16px;border-radius:8px;background:rgba(255,137,104,0.12);border:1px solid rgba(255,137,104,0.35);color:var(--text);font-size:14px;line-height:1.5;box-sizing:border-box;width:100%;max-width:100%;overflow-wrap:anywhere;word-break:break-word}
  .bill-reminders-empty{color:var(--muted);font-size:14px;margin:0;padding:4px 0}
  @media(max-width:760px){
    .bill-reminders{padding:14px 16px;margin-bottom:20px}
    .bill-reminder-alert{padding:10px 12px;font-size:13px}
  }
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
  @media (max-width:980px){.grid{grid-template-columns:1fr}.side{display:none}.head{flex-wrap:wrap}.menu-toggle,.mobile-menu .menu-close{display:inline-flex}}
</style>
<link rel="stylesheet" href="frontend/statement_download.css">
<link rel="stylesheet" href="frontend/spending-calendar-widget.css">
<link rel="stylesheet" href="frontend/payday.css">
<link rel="stylesheet" href="frontend/roast.css">
<link rel="stylesheet" href="frontend/no-spend-streak.css">
<link rel="stylesheet" href="frontend/theme.css">
<script>
(function(){try{var t=localStorage.getItem('slushie_theme');if(t&&t!=='slushie'){document.documentElement.setAttribute('data-theme',t);var p={berry:['#b784f7','#2c1a3f'],mint:['#34d399','#142e23'],ocean:['#38bdf8','#142838']}[t];if(p){document.documentElement.style.setProperty('--accent',p[0]);document.documentElement.style.setProperty('--accent-tint',p[1]);}}}catch(e){}})();
</script>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side" id="sidebar">
    <div class="brand"><span class="cup" aria-hidden="true"></span>slushie<button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

    <h6>Workspace</h6>
    <div class="ws"><span>Personal</span><span>&#9662;</span></div>

    <h6>Your money</h6>
    <nav class="nav" aria-label="Main navigation">
      <a class="on" href="overview.php"><?= slushie_icon('overview') ?>Overview</a>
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
          <?= e($username) ?>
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
    <div class="topbar"><button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name">Overview</span><a href="frontend/not_found.php" id="theme-toggle" class="theme-toggle" aria-label="Theme" title="Theme" aria-haspopup="dialog" aria-expanded="false" style="color:inherit;text-decoration:none;display:inline-flex;align-items:center;min-height:44px;padding:0 8px">&#9788;</a></div>

    <div class="wrap">

      <div class="head">
        <div>
          <h1><?= e($greeting) ?>, <?= e($username) ?></h1>
          <p>Personal workspace · <?= e($username) ?></p>
        </div>
        <div class="btns">
          <a class="btn" href="export.php">Export Data</a>
          <?php statement_download_controls(); ?>
          <a class="btn primary" href="frontend/add_transaction.php">Add transaction</a>
        </div>
      </div>


      <?php if ($error): ?>
        <div class="err"><?= e($error) ?></div>
      <?php endif; ?>

      <!-- ---------------- BILL REMINDERS ---------------- -->
      <section class="card bill-reminders" id="bill-reminders" aria-label="Bill Reminders" data-owner="bill-reminders">
        <div class="bill-reminders-header">
          <h2>Bill Reminders</h2>
        </div>
        <div class="bill-reminders-list" id="bill-reminders-list" role="region" aria-label="Active Reminders" aria-live="polite">
          <p class="bill-reminders-empty" id="bill-reminders-empty">No upcoming bill reminders.</p>
        </div>
      </section>

      <!-- ---------------- STAT TILES ---------------- -->
      <div class="tiles">

        <div class="tile" data-owner="safe-to-spend-story">
          <div class="lbl">Safe to spend</div>
          <div class="big"><span class="ph w-big"></span></div>
          <div class="sub"><span class="soon">Not built yet</span></div>
        </div>

        <div class="tile" data-owner="163">
          <div class="lbl">Spent this month</div>
          <div class="big">
            <?php if ($spentTotal !== null): ?>
              <?= e(money_format($displaySpentTotal, $currency)) ?>
            <?php else: ?>
              <?= isset($currency) ? e(money_format('0', $currency)) : '—' ?>
            <?php endif; ?>
          </div>
          <div class="sub">
            <?php if ($spentTotal !== null): ?>
              <?= count($categories) ?> categor<?= count($categories) === 1 ? 'y' : 'ies' ?> in <?= e($monthLbl) ?>
            <?php else: ?>
              Nothing recorded for <?= e($monthLbl) ?> yet
            <?php endif; ?>
          </div>
        </div>

        <div class="tile" data-owner="savings-story">
          <div class="lbl">Saved this month</div>
          <div class="big"><span class="ph w-big"></span></div>
          <div class="sub"><span class="soon">Not built yet</span></div>
        </div>

        <div class="tile" data-owner="bills-story">
          <div class="lbl">Bills due soon</div>
          <div class="big" id="bills-total">&mdash;</div>
          <div class="sub" id="bills-caption">Loading upcoming bills&hellip;</div>
        </div>

        <div class="tile paycheck-tile paycheck-countdown" id="paycheck-countdown-widget" data-owner="79" data-testid="paycheck-countdown-widget" role="button" tabindex="0" aria-label="Paycheck countdown" aria-haspopup="dialog" aria-controls="payday-dialog">
          <div class="lbl">Paycheck countdown</div>
          <div class="big" id="paycheck-countdown" data-testid="paycheck-countdown">&mdash;</div>
          <div class="sub" id="paycheck-countdown-sub">Loading countdown&hellip;</div>
        </div>

      </div>

      <!-- ---------------- TWO COLUMNS ---------------- -->
      <div class="grid">

        <!-- ============ LEFT ============ -->
        <div class="col">

          <!-- The card this task owns -->
          <div class="card" data-owner="163">
            <div class="ch">
              <h2>This month's spending</h2>
              <a href="budgets.php">View budgets</a>
            </div>

            <?php if (!$error && !$hasRows): ?>
              <div class="cta">
                <p>No spending to show yet. Import your transactions to get started.</p>
                <a class="btn primary" href="transactions.php?import=1">Import transactions</a>
              </div>
            <?php elseif (!$error && count($categories) === 0): ?>
              <div class="cta">
                <h3>Nothing spent in <?= e($monthLbl) ?></h3>
                <p>Your transactions are all from other months.<br>
                   <a href="transactions.php" style="color:var(--accent)">See all transactions</a></p>
              </div>
            <?php else: ?>
              <?php foreach ($categories as $row):
                    $p   = pct((string) $row['spent'], (string) $row['budget']);
                    $cls = $p >= 100 ? '' : ($p >= 85 ? 'near' : 'ok');
              ?>
                <div class="catrow">
                  <div class="catline">
                    <span><?= e($row['category']) ?></span>
                    <span class="amt"><?= e(money_format($row['displaySpent'], $currency)) ?><span class="of">of <?= e(money_format($row['displayAmount'], $currency)) ?></span></span>
                  </div>
                  <div class="bar"><i class="<?= $cls ?>" style="width:<?= min(100, max(0, $p)) ?>%"></i></div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <!-- Recent transactions -->
          <div class="card" data-owner="163">
            <div class="ch">
              <h2>Recent transactions</h2>
              <a href="transactions.php">See all</a>
            </div>
            <?php if (count($recent) === 0): ?>
              <div class="stub">Your three most recent transactions will appear here once you have some.</div>
            <?php else: ?>
              <?php foreach ($recent as $t): ?>
                <div class="txrow">
                  <div>
                    <?= e($t['merchant']) ?>
                    <small><?= e($t['category']) ?></small>
                  </div>
                  <div class="amt">
                    <?= e(money_format($t['displayAmount'], $currency)) ?>
                    <small><?= e(date('n/j/Y', strtotime((string) $t['transaction_date']))) ?></small>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <!-- Spending trend -->
          <div class="card" data-owner="spending-analytics-story">
            <div class="ch">
              <div>
                <h2>Spending trend</h2>
                <div class="sub2">Monthly spend and days under budget</div>
              </div>
              <a href="spending-analytics.php">Analytics</a>
            </div>
            <div class="stub">
              <span class="soon">Not built yet</span><br><br>
              A bar per month with a line for days under budget, and a note
              comparing this month against your six month average.
            </div>
          </div>

        </div>

        <!-- ============ RIGHT ============ -->
        <div class="col">

          <!-- No-Spend Streak (user story #77). Filled in by frontend/no-spend-streak.js. -->
          <section class="card streak" id="no-spend-streak" data-owner="77" tabindex="0" role="button" aria-labelledby="streak-title streak-count" aria-describedby="streak-sass" aria-busy="true">
            <h2 class="streak-label" id="streak-title">No-Spend Streak</h2>
            <div class="streak-body">
              <svg class="streak-cup" viewBox="0 0 80 112" aria-hidden="true" focusable="false">
                <defs>
                  <clipPath id="streak-cup-body"><path d="M13 50h54l-6 52a8 8 0 0 1-8 7H27a8 8 0 0 1-8-7Z"/></clipPath>
                  <clipPath id="streak-cup-dome"><path d="M13 44a27 30 0 0 1 54 0Z"/></clipPath>
                </defs>
                <line class="straw" x1="34" y1="100" x2="48" y2="2"/>
                <g clip-path="url(#streak-cup-body)">
                  <g class="slush-level">
                    <rect class="slush" x="0" y="50" width="80" height="80"/>
                    <path class="slush" d="M0 50q6.5-5 13 0t13 0 13 0 13 0 13 0 13 0v6H0Z"/>
                    <circle class="fleck" cx="24" cy="60" r="2.4"/><circle class="fleck" cx="40" cy="70" r="2"/>
                    <circle class="fleck" cx="54" cy="60" r="2.6"/><circle class="fleck" cx="32" cy="80" r="1.8"/>
                  </g>
                </g>
                <g class="slush-dome" clip-path="url(#streak-cup-dome)">
                  <path class="slush" d="M16 46c0-9 6-14 11-12 2-7 10-9 13-4 4-5 12-3 13 4 5-1 10 4 10 12Z"/>
                  <circle class="fleck" cx="30" cy="40" r="2"/><circle class="fleck" cx="46" cy="36" r="2.3"/>
                </g>
                <path class="cup" d="M13 44a27 30 0 0 1 22-29.4M47 15a27 30 0 0 1 20 29"/>
                <path class="cup" d="M13 50h54l-6 52a8 8 0 0 1-8 7H27a8 8 0 0 1-8-7Z"/>
                <rect class="lid" x="8" y="43" width="64" height="8" rx="4"/>
                <line class="straw" x1="40.5" y1="52" x2="48" y2="2"/>
              </svg>
              <div class="streak-main">
                <p class="streak-count" id="streak-count"><span class="streak-num" id="streak-days">-</span><span class="streak-unit" id="streak-unit">days</span></p>
                <p class="streak-sass" id="streak-sass" aria-live="polite">Loading...</p>
              </div>
            </div>
            <div class="streak-foot">
              <div class="streak-week" id="streak-week" role="img" aria-label="Last 7 days"></div>
            </div>
          </section>

          <!-- Slushie says -->
          <div class="card hl" data-owner="insights-story">
            <div class="ch"><h2 style="font-size:10px;letter-spacing:.7px;text-transform:uppercase">Slushie says</h2></div>
            <div class="stub" style="color:var(--accent)">
              <span class="soon" style="color:var(--accent);border-color:var(--accent)">Not built yet</span><br><br>
              One sentence naming the category that is over plan and by how much,
              then a suggested move, with <strong>Do it</strong> and <strong>Not now</strong> buttons.
            </div>
          </div>

          <!-- Slushie Roast (card #316, user story #95) -->
          <section class="card" id="roast-card" data-owner="95" aria-labelledby="roast-title">
            <div class="ch"><h2 id="roast-title">Slushie Roast</h2></div>
            <p id="roast-text" aria-live="polite">Loading...</p>
            <button class="btn" id="roast-again" type="button" disabled>Roast me again</button>
          </section>

          <!-- Bills due soon -->
          <div class="card bills-widget" data-owner="bills-story">
            <a href="frontend/bills.php">
              <div class="ch"><h2>Bills due soon</h2><span class="manage">Manage &rarr;</span></div>
              <div id="upcoming-bills" aria-live="polite">Loading upcoming bills&hellip;</div>
            </a>
            <button class="btn" id="bills-retry" type="button" hidden>Retry</button>
          </div>

          <!-- Goal progress -->
          <div class="card" data-owner="goals-story">
            <div class="ch"><h2>Goal progress</h2><a href="goals.php">All goals</a></div>
            <div class="stub">
              <span class="soon">Not built yet</span><br><br>
              One row per goal: name, percent complete, saved against target, and a bar.
            </div>
          </div>

          <!-- Financial health -->
          <div class="card" data-owner="financial-health-story">
            <div class="ch"><h2>Financial health</h2><a href="financial-health.php">Open</a></div>
            <div class="stub">
              <span class="soon">Not built yet</span><br><br>
              A score out of 100 on a gauge, the change since last month,
              and the single biggest win available.
            </div>
          </div>

          <!-- Spending calendar -->
          <section class="card spending-calendar-widget" data-spending-calendar-widget aria-labelledby="calendar-widget-title">
            <div class="ch">
              <h2 id="calendar-widget-title">Spending calendar</h2>
              <a id="calendar-widget-open" href="spending-calendar.php">Open</a>
            </div>
            <div class="calendar-widget-heading">
              <h3 id="calendar-widget-month" aria-live="polite" aria-atomic="true">Calendar</h3>
              <div class="calendar-widget-navigation" role="group" aria-label="Spending calendar month">
                <button id="calendar-widget-previous" type="button" aria-label="Previous calendar month" disabled><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m15 6-6 6 6 6"/></svg></button>
                <button id="calendar-widget-next" type="button" aria-label="Next calendar month" disabled><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg></button>
              </div>
            </div>
            <div class="calendar-widget-weekdays" aria-hidden="true">
              <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
            </div>
            <div class="calendar-days" id="calendar-widget-days" role="group" aria-label="Spending calendar dates"></div>
            <div class="calendar-widget-legend">
              <span><i class="calendar-widget-today-key" aria-hidden="true"></i>Today</span>
              <span><i class="calendar-widget-bills-key" aria-hidden="true"></i>Bills due</span>
              <span><i class="calendar-widget-over-key" aria-hidden="true"></i>Over-budget spending</span>
            </div>
            <p class="calendar-widget-note">Daily totals include purchases only.</p>
            <div class="calendar-widget-state" id="calendar-widget-state">
              <p id="calendar-widget-message" role="status">Loading calendar data&hellip;</p>
              <button class="btn" id="calendar-widget-retry" type="button" hidden>Retry</button>
              <a id="calendar-widget-login" href="frontend/login.php" hidden>Log in</a>
            </div>
            <noscript><p class="calendar-widget-note">Enable JavaScript to view the calendar.</p></noscript>
          </section>

        </div>
      </div>
    </div>
  </div>
</div>
<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>
<dialog class="payday-dialog" id="payday-dialog" aria-labelledby="payday-dialog-title">
  <form id="payday-form" method="dialog">
    <div class="payday-dialog-header">
      <h2 id="payday-dialog-title">Configure Payday</h2>
      <button type="button" class="payday-close-btn" id="payday-close-btn" aria-label="Close">&times;</button>
    </div>
    <p class="payday-dialog-desc">Set your next payday to track days remaining.</p>

    <div class="payday-field">
      <label for="payday-input">Payday Date</label>
      <div class="payday-input-row">
        <input type="date" id="payday-input" name="payday" class="payday-input" required>
        <button type="button" class="btn" id="payday-today-btn">Today</button>
      </div>
    </div>

    <div class="payday-status" id="payday-status" role="status" aria-live="polite" hidden></div>
    <div class="payday-error" id="payday-error" role="alert" hidden></div>

    <div class="payday-actions">
      <button type="button" class="btn" id="payday-exit-btn">Exit</button>
      <button type="submit" class="btn primary" id="payday-save-btn">Save</button>
    </div>
  </form>
</dialog>
<?php require __DIR__ . '/partials/money.php'; ?>
<script type="module" src="frontend/spending-calendar-widget.js"></script>
<script type="module" src="frontend/statement_download.js"></script>
<script type="module" src="frontend/payday.js"></script>
<script type="module" src="frontend/roast.js"></script>
<script type="module" src="frontend/no-spend-streak.js"></script>
<script type="module" src="frontend/theme.js"></script>
<script type="module">
import * as Money from './frontend/money.js';
const menu = document.getElementById('mobile-menu'), menuToggle = document.getElementById('menu-toggle');
const sidebar = document.querySelector('.side'), mobile = window.matchMedia('(max-width:980px)');
menuToggle.onclick = () => { menu.append(sidebar); menu.showModal(); menuToggle.setAttribute('aria-expanded','true'); document.getElementById('menu-close').focus(); };
document.getElementById('menu-close').onclick = () => menu.close();
menu.onclose = () => { document.querySelector('.shell').prepend(sidebar); menuToggle.setAttribute('aria-expanded','false'); (mobile.matches ? menuToggle : sidebar.querySelector('a')).focus(); };
menu.onclick = event => { if (event.target.closest('a')) menu.close(); };
mobile.addEventListener('change', () => { if (!mobile.matches && menu.open) menu.close(); });
window.addEventListener('pageshow', () => { if (menu.open) menu.close(); else if (sidebar.parentElement === menu) menu.onclose(); });
const billsDate = new Intl.DateTimeFormat('en-US', {month:'short', day:'numeric', year:'numeric', timeZone:'UTC'});
const USERNAME = <?= json_encode($username) ?>;

function formatBillAmount(val) {
  const n = parseFloat(val);
  if (isNaN(n)) return '—';
  const parts = Math.abs(n).toFixed(2).split('.');
  const whole = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  return (n < 0 ? '-' : '') + '$' + whole + '.' + parts[1];
}

async function loadUpcomingBills() {
  const container = document.getElementById('upcoming-bills');
  const retry = document.getElementById('bills-retry');
  retry.hidden = true;
  container.setAttribute('aria-busy', 'true');
  try {
    const response = await fetch('api/bills.php?view=upcoming', {credentials:'same-origin'});
    if (!response.ok) throw new Error(response.status === 401 ? 'Please log in again.' : 'Could not load upcoming bills.');
    const bills = await response.json();
    if (!Array.isArray(bills)) throw new Error('Could not load upcoming bills.');
    bills.sort((a, b) => (a.dueDate || '').localeCompare(b.dueDate || '') || String(a.id || '').localeCompare(String(b.id || '')));
    const list = document.createElement('ul');
    const amounts = [];
    for (const bill of bills.slice(0, 3)) {
      const row = document.createElement('li');
      row.className = 'bill-row';
      row.innerHTML = '<div><strong></strong><small></small></div><span class="amt"></span>';
      row.querySelector('strong').textContent = bill.name;
      const d = bill.dueDate ? new Date(bill.dueDate.includes('T') ? bill.dueDate : bill.dueDate + 'T00:00:00Z') : null;
      row.querySelector('small').textContent = d ? 'Due ' + billsDate.format(d) : '';
      const amtVal = bill.displayAmount !== undefined ? bill.displayAmount : bill.amount;
      row.querySelector('.amt').textContent = formatBillAmount(amtVal);
      amounts.push(parseFloat(amtVal) || 0);
      list.append(row);
    }
    container.replaceChildren(list);
    if (!list.children.length) container.textContent = 'No upcoming bills.';
    const totalSum = amounts.reduce((sum, v) => sum + v, 0);
    document.getElementById('bills-total').textContent = formatBillAmount(totalSum);
    document.getElementById('bills-caption').textContent = 'Total of ' + list.children.length + ' displayed ' + (list.children.length === 1 ? 'bill' : 'bills');
  } catch (error) {
    container.textContent = error.message;
    retry.hidden = false;
    document.getElementById('bills-total').textContent = '—';
    document.getElementById('bills-caption').textContent = 'Upcoming bills unavailable';
  } finally { container.setAttribute('aria-busy', 'false'); }
}
document.getElementById('bills-retry').addEventListener('click', loadUpcomingBills);
window.addEventListener('pageshow', loadUpcomingBills);

const reminderDateFormatter = new Intl.DateTimeFormat('en-US', {
  month: 'long',
  day: 'numeric',
  year: 'numeric',
  timeZone: 'UTC'
});

function formatReminderDate(dateStr) {
  if (!dateStr) return '';
  const d = new Date(dateStr.includes('T') ? dateStr : dateStr + 'T00:00:00Z');
  return reminderDateFormatter.format(d);
}

function formatReminderAmount(amt) {
  const n = parseFloat(amt);
  if (isNaN(n)) return '0.00';
  return n.toLocaleString('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });
}

async function loadBillReminders() {
  const container = document.getElementById('bill-reminders-list');
  if (!container) return;
  try {
    let response;
    try {
      response = await fetch('api/' + USERNAME + '/bills/reminders', {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' }
      });
      if (!response.ok) {
        response = await fetch('api/bills.php?view=reminders', {
          credentials: 'same-origin',
          headers: { Accept: 'application/json' }
        });
      }
    } catch {
      response = await fetch('api/bills.php?view=reminders', {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' }
      });
    }
    if (!response.ok) {
      container.innerHTML = '<p class="bill-reminders-empty" id="bill-reminders-empty">No upcoming bill reminders.</p>';
      return;
    }
    const reminders = await response.json();
    if (!Array.isArray(reminders) || reminders.length === 0) {
      container.innerHTML = '<p class="bill-reminders-empty" id="bill-reminders-empty">No upcoming bill reminders.</p>';
      return;
    }
    container.replaceChildren();
    for (const reminder of reminders) {
      const alertItem = document.createElement('div');
      alertItem.className = 'bill-reminder-alert';
      alertItem.setAttribute('role', 'alert');
      alertItem.textContent = `Reminder: ${reminder.name} payment of $${formatReminderAmount(reminder.amount)} is due on ${formatReminderDate(reminder.dueDate)}`;
      container.append(alertItem);
    }
  } catch (err) {
    container.innerHTML = '<p class="bill-reminders-empty" id="bill-reminders-empty">No upcoming bill reminders.</p>';
  }
}
loadBillReminders();
window.addEventListener('pageshow', loadBillReminders);
</script>
<script type="module" src="frontend/avatar.js"></script>
</body>
</html>
