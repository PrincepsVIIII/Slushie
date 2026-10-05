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
 * Three states:
 *   1. demo      overview.php?demo=1   sample figures, no database, no session
 *   2. empty     signed in, no rows    full layout plus an Import call to action
 *   3. live      signed in, has rows   figures read from the database
 *
 * The non-demo path uses the team's helpers from dev: auth_require_login()
 * (backend/auth/session.php) gates the page and returns the user id, and db()
 * (backend/db.php) returns the shared PDO connection. Demo mode stays
 * self-contained and calls neither.
 */

declare(strict_types=1);

require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/auth/session.php';

// ?demo=1     sample figures, so the populated layout can be shown
// ?demo=empty the first run state, so the import call to action can be shown
$demoMode = $_GET['demo'] ?? '';
$isDemo   = ($demoMode === '1' || $demoMode === 'empty');

$categories = [];
$recent     = [];
$spentTotal = null;   // null means "no figure to show yet"
$username   = 'there';
$error      = null;
$hasRows    = false;

if ($isDemo) {
    // ---------------------------------------------------------------------
    // Demo view. Nothing here touches the database. It exists so the page can
    // be shown before import and login are finished. The banner below makes
    // it obvious the numbers are invented. It must never call auth_require_login()
    // or db(), so it stays usable with no session and no database configured.
    // ---------------------------------------------------------------------
    $username = 'Jamie';

    // ?demo=empty leaves every value at its default, which puts the page into
    // the first run state and shows the import call to action.
    if ($demoMode === '1') {
        $categories = [
            ['category' => 'Housing and bills', 'spent' => '720.00', 'budget' => '780.00'],
            ['category' => 'Groceries',         'spent' => '312.00', 'budget' => '400.00'],
            ['category' => 'Eating out',        'spent' => '186.00', 'budget' => '150.00'],
            ['category' => 'Transport',         'spent' => '66.00',  'budget' => '150.00'],
        ];
        $recent = [
            ['merchant' => 'Wegmans',  'category' => 'Groceries',     'amount' => '-48.20',  'transaction_date' => '2026-09-15'],
            ['merchant' => 'Spotify',  'category' => 'Subscriptions', 'amount' => '-11.99',  'transaction_date' => '2026-09-14'],
            ['merchant' => 'Paycheck', 'category' => 'Income',        'amount' => '1420.00', 'transaction_date' => '2026-09-12'],
        ];
        $spentTotal = '1284.00';
        $hasRows    = true;
    }
} else {
    // The team's helper redirects logged-out visitors to the login page and
    // exits, so nothing below runs for them. Demo mode is handled above and
    // never reaches this branch, so it cannot be used to read anyone's real data.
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

        // Spending this month by category, with the budget alongside.
        //   amount is signed, so a refund subtracts on its own
        //   Payment/Credit is excluded: paying the card is not a purchase
        //   LEFT JOIN so a category with no budget still renders
        $sql = "
            SELECT  t.category,
                    SUM(t.amount)            AS spent,
                    COALESCE(b.amount, 0.00) AS budget
            FROM    transactions t
            LEFT JOIN budgets b
                   ON b.user_id  = t.user_id
                  AND b.category = t.category
            WHERE   t.user_id = :uid
              AND   (t.bank_category IS NULL OR t.bank_category <> 'Payment/Credit')
              AND   MONTH(t.transaction_date) = MONTH(CURDATE())
              AND   YEAR(t.transaction_date)  = YEAR(CURDATE())
            GROUP BY t.category, b.amount
            ORDER BY spent DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':uid' => $userId]);
        $categories = $stmt->fetchAll();

        // Summed in whole cents so the headline can never disagree with the
        // rows printed beneath it, and no float rounding creeps in.
        if ($hasRows) {
            $cents = 0;
            foreach ($categories as $row) {
                $cents += (int) round(((float) $row['spent']) * 100);
            }
            $spentTotal = number_format($cents / 100, 2, '.', '');
        }

        $stmt = $pdo->prepare(
            'SELECT merchant, category, amount, transaction_date
               FROM transactions
              WHERE user_id = ?
           ORDER BY transaction_date DESC, id DESC
              LIMIT 3'
        );
        $stmt->execute([$userId]);
        $recent = $stmt->fetchAll();
    } catch (Throwable $e) {
        // Never echo the driver message: it carries the database name and user.
        // Throwable covers both a failed connection and any query error.
        $error = 'Could not load your spending right now.';
        error_log('Slushie overview error: ' . $e->getMessage());
    }
}

function e(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function money(?string $v): string
{
    if ($v === null) {
        return '';
    }
    $n = (float) $v;
    return ($n < 0 ? '-$' : '$') . number_format(abs($n), 2);
}

function pct(string $spent, string $budget): int
{
    $b = (float) $budget;
    return $b <= 0.0 ? 0 : (int) floor(((float) $spent / $b) * 100);
}

$hour     = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$monthLbl = strtoupper(date('F Y'));
$billsPage = 'frontend/bills.php' . ($isDemo ? '?demo=' . rawurlencode($demoMode) : '');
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
  .ic{width:15px;height:15px;border-radius:4px;border:1.5px solid currentColor;
      opacity:.7;flex:0 0 15px}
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

  .banner{background:var(--accent-tint);border:1px solid var(--accent);color:var(--accent);
          padding:10px 16px;border-radius:9px;margin-bottom:18px;font-size:13px}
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
  .topbar{gap:12px}.topbar .page-name{margin-right:auto}
  .menu-toggle,.menu-close{display:none;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;background:transparent;color:var(--text);cursor:pointer;flex-shrink:0}
  .menu-toggle svg,.menu-close svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round}.menu-close{margin-left:auto}
  .menu-toggle:focus-visible,.menu-close:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
  .mobile-menu{position:fixed;inset:0;width:100%;max-width:none;height:100dvh;max-height:none;margin:0;padding:0;border:0;border-radius:0;background:var(--sidebar);color:var(--text);overflow-y:auto;overscroll-behavior:contain}
  .mobile-menu::backdrop{background:var(--sidebar)}body:has(.mobile-menu[open]){overflow:hidden}
  .mobile-menu .side{display:flex;width:100%;min-height:100%;padding:calc(20px + env(safe-area-inset-top)) 0 calc(24px + env(safe-area-inset-bottom));border:0}
  .mobile-menu .brand{padding:0 24px 28px;font-size:28px;gap:12px}.mobile-menu .cup{width:44px;height:44px;flex:0 0 44px;background:none}.mobile-menu .cup::before{content:"🥤";font-size:36px}
  .mobile-menu h6{padding:0 24px;margin-bottom:12px;font-size:12px}.mobile-menu .ws{margin:0 24px 28px;padding:14px 16px;font-size:17px}
  .mobile-menu .nav{gap:4px}.mobile-menu .nav a,.mobile-menu .nav button{min-height:56px;padding:12px 14px;font-size:17px;gap:16px}.mobile-menu .nav a.sub{padding-left:52px}
  .side .ic svg{display:none}.mobile-menu .ic{width:22px;height:22px;flex:0 0 22px;border:0;opacity:1}.mobile-menu .ic svg{display:block;width:100%;height:100%}.mobile-menu .foot{padding-top:24px}
  @media (max-width:980px){.grid{grid-template-columns:1fr}.side{display:none}.head{flex-wrap:wrap}.menu-toggle,.mobile-menu .menu-close{display:inline-flex}}
</style>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side">
    <div class="brand"><span class="cup" aria-hidden="true"></span>slushie<button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

    <h6>Workspace</h6>
    <div class="ws"><span>Personal</span><span>&#9662;</span></div>

    <h6>Your money</h6>
    <nav class="nav" aria-label="Main navigation">
      <a class="on" href="<?= e('overview.php' . ($isDemo ? '?demo=' . rawurlencode($demoMode) : '')) ?>"><span class="ic"></span>Overview</a>
      <a href="accounts.php"><span class="ic"></span>Accounts</a>
      <a href="transactions.php"><span class="ic"></span>Transactions</a>
      <a href="budgets.php"><span class="ic"></span>Budgets</a>
      <a href="spending-calendar.php"><span class="ic"></span>Spending Calendar</a>
      <a href="spending-analytics.php"><span class="ic"></span>Spending Analytics</a>
      <a href="financial-health.php"><span class="ic"></span>Financial Health</a>
      <a href="goals.php"><span class="ic"></span>Goals</a>
      <a class="sub" href="financial-planning.php">Financial Planning</a>
      <a href="subscriptions.php"><span class="ic"></span>Subscriptions</a>
    </nav>

    <div class="foot">
      <nav class="nav">
        <a href="settings.php"><span class="ic"></span>Settings</a>
        <a href="help.php"><span class="ic"></span>Help &amp; support</a>
      </nav>
      <div class="who">
        <span class="av"><?= e(strtoupper(substr($username, 0, 2))) ?></span>
        <div>
          <?= e($username) ?>
          <small>Personal account</small>
        </div>
      </div>
      <form class="nav" style="margin-top:6px" method="post" action="api/logout.php">
        <button type="submit"><span class="ic"></span>Log out</button>
      </form>
    </div>
  </aside>

  <!-- ==================== MAIN ==================== -->
  <div class="main">
    <div class="topbar"><button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name">Overview</span><span>&#9788;</span></div>

    <div class="wrap">

      <div class="head">
        <div>
          <h1><?= e($greeting) ?>, <?= e($username) ?></h1>
          <p>Personal workspace · <?= e($username) ?></p>
        </div>
        <div class="btns">
          <a class="btn" href="export.php">Export Data</a>
          <a class="btn primary" href="transactions.php?add=1">Add transaction</a>
        </div>
      </div>

      <?php if ($isDemo): ?>
        <div class="banner">
          Demo view. These figures are sample data for showing the layout, not
          anything from the database. <a href="overview.php" style="text-decoration:underline">Leave demo</a>
        </div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="err"><?= e($error) ?></div>
      <?php endif; ?>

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
              <?= e(money($spentTotal)) ?>
            <?php else: ?>
              $0.00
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
                    <span class="amt"><?= e(money((string) $row['spent'])) ?><span class="of">of <?= e(money((string) $row['budget'])) ?></span></span>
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
                    <?= e(money((string) $t['amount'])) ?>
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

          <!-- Slushie says -->
          <div class="card hl" data-owner="insights-story">
            <div class="ch"><h2 style="font-size:10px;letter-spacing:.7px;text-transform:uppercase">Slushie says</h2></div>
            <div class="stub" style="color:var(--accent)">
              <span class="soon" style="color:var(--accent);border-color:var(--accent)">Not built yet</span><br><br>
              One sentence naming the category that is over plan and by how much,
              then a suggested move, with <strong>Do it</strong> and <strong>Not now</strong> buttons.
            </div>
          </div>

          <!-- Bills due soon -->
          <div class="card bills-widget" data-owner="bills-story">
            <a href="<?= e($billsPage) ?>">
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
          <div class="card" data-owner="spending-calendar-story">
            <div class="ch">
              <div>
                <h2>Spending calendar</h2>
                <div class="sub2"><?= e(date('F Y')) ?></div>
              </div>
              <a href="spending-calendar.php">Open</a>
            </div>
            <div class="stub">
              <span class="soon">Not built yet</span><br><br>
              A month grid with each day marked under budget, over, bill, or payday.
            </div>
          </div>

        </div>
      </div>
    </div>
  </div>
</div>
<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>
<script>
const menu = document.getElementById('mobile-menu'), menuToggle = document.getElementById('menu-toggle');
const sidebar = document.querySelector('.side'), mobile = window.matchMedia('(max-width:980px)');
const navigationIcons = {
  'overview.php':'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
  'accounts.php':'M3 5h16v4H3zM3 9h18v12H3zM15 13h6v4h-6z',
  'transactions.php':'M3 7h18m-5-5 5 5-5 5M21 17H3m5-5-5 5 5 5',
  'budgets.php':'M3 3v18h18M7 16l5-7 4 3 5-7',
  'spending-calendar.php':'M3 6h18v15H3zM3 10h18M7 3v5M17 3v5',
  'spending-analytics.php':'M12 3v9h9a9 9 0 1 1-9-9zM15 3a9 9 0 0 1 6 6h-6z',
  'financial-health.php':'M12 3 21 7v6c0 5-9 9-9 9s-9-4-9-9V7zM8 12l3 3 5-5',
  'goals.php':'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0M17 12a5 5 0 1 1-10 0 5 5 0 0 1 10 0M13 12a1 1 0 1 1-2 0 1 1 0 0 1 2 0',
  'subscriptions.php':'M3 5h16v4H3zM3 9h18v12H3zM15 13h6v4h-6z',
  'settings.php':'M9 3h6l1 3 3 1 2 2-1 3 1 3-2 2-3 1-1 3H9l-1-3-3-1-2-2 1-3-1-3 2-2 3-1zM15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0',
  'help.php':'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0M9 9a3 3 0 0 1 6 0c0 2-3 2-3 4M12 17h.01',
  'logout':'M9 3H3v18h6M9 12h12m-5-5 5 5-5 5'
};
sidebar.querySelectorAll('.nav a,.nav button').forEach(link => {
  const icon = link.querySelector('.ic'), path = navigationIcons[(link.getAttribute('href') || 'logout').split('/').pop().split('?')[0]];
  if (icon && path) icon.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' + path + '"/></svg>';
});
menuToggle.onclick = () => { menu.append(sidebar); menu.showModal(); menuToggle.setAttribute('aria-expanded','true'); document.getElementById('menu-close').focus(); };
document.getElementById('menu-close').onclick = () => menu.close();
menu.onclose = () => { document.querySelector('.shell').prepend(sidebar); menuToggle.setAttribute('aria-expanded','false'); (mobile.matches ? menuToggle : sidebar.querySelector('a')).focus(); };
menu.onclick = event => { if (event.target.closest('a')) menu.close(); };
mobile.addEventListener('change', () => { if (!mobile.matches && menu.open) menu.close(); });
window.addEventListener('pageshow', () => { if (menu.open) menu.close(); else if (sidebar.parentElement === menu) menu.onclose(); });
const billsMoney = new Intl.NumberFormat('en-US', {style:'currency', currency:'USD'});
const billsDate = new Intl.DateTimeFormat('en-US', {month:'short', day:'numeric', year:'numeric', timeZone:'UTC'});
async function loadUpcomingBills() {
  const container = document.getElementById('upcoming-bills');
  const retry = document.getElementById('bills-retry');
  retry.hidden = true;
  container.setAttribute('aria-busy', 'true');
  try {
    let bills;
    <?php if ($isDemo): ?>
    bills = <?= json_encode($demoMode === 'empty' ? [] : [
        ['name' => 'Rent', 'amount' => '1200.00', 'dueDate' => '2026-10-01'],
        ['name' => 'Electric', 'amount' => '85.50', 'dueDate' => '2026-10-05'],
        ['name' => 'Internet', 'amount' => '60.00', 'dueDate' => '2026-10-10'],
    ]) ?>;
    <?php else: ?>
    const response = await fetch('api/bills.php?view=upcoming&limit=3', {credentials:'same-origin'});
    if (!response.ok) throw new Error(response.status === 401 ? 'Please log in again.' : 'Could not load upcoming bills.');
    bills = await response.json();
    <?php endif; ?>
    if (!Array.isArray(bills)) throw new Error('Could not load upcoming bills.');
    bills.sort((a, b) => a.dueDate.localeCompare(b.dueDate) || (a.id || 0) - (b.id || 0));
    const list = document.createElement('ul');
    let cents = 0;
    for (const bill of bills.slice(0, 3)) {
      const row = document.createElement('li');
      row.className = 'bill-row';
      row.innerHTML = '<div><strong></strong><small></small></div><span class="amt"></span>';
      row.querySelector('strong').textContent = bill.name;
      row.querySelector('small').textContent = 'Due ' + billsDate.format(new Date(bill.dueDate + 'T00:00:00Z'));
      row.querySelector('.amt').textContent = billsMoney.format(Number(bill.amount));
      cents += Math.round(Number(bill.amount) * 100);
      list.append(row);
    }
    container.replaceChildren(list);
    if (!list.children.length) container.textContent = 'No upcoming bills.';
    document.getElementById('bills-total').textContent = billsMoney.format(cents / 100);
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
</script>
</body>
</html>
