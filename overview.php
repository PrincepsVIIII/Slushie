<?php
/**
 * Slushie - Overview
 * Card #163: categorizing and quantifying dashboard.
 *
 * Widgets are grouped into sections that match the sidebar pages (Budgets,
 * Spending Calendar, Transactions, Bills), with Slushie Roast as a banner on top.
 * Each widget keeps data-owner="<story>" so the owning card is greppable.
 * Placeholders for widgets that were never built (safe to spend, saved this
 * month, spending trend, Slushie says, goal progress, financial health) were
 * removed; those features live on their own pages.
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
require_once __DIR__ . '/partials/appearance.php';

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
  .wrap{padding:26px;max-width:1680px;width:100%}
  .head{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;margin-bottom:22px}
  .head h1{font-size:25px;font-weight:600;margin-bottom:3px}
  .head p{color:var(--muted)}
  .btns{display:flex;gap:9px;flex-shrink:0}
  .btn{display:inline-block;padding:8px 15px;border-radius:7px;
       border:1px solid var(--border);background:var(--raised);
       color:var(--text);font-size:13px;cursor:pointer;font-family:inherit}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#1a0f0a);font-weight:600}

  .err{background:var(--accent-tint);border:1px solid var(--accent);color:var(--accent);
       padding:14px 17px;border-radius:11px;margin-bottom:18px}

  .tile{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:15px 17px}
  .tile .lbl{font-size:10px;letter-spacing:.7px;color:var(--subtle);
             text-transform:uppercase;margin-bottom:9px}
  .tile .big{font-size:29px;font-weight:600;letter-spacing:-.5px;font-variant-numeric:tabular-nums}
  .tile .sub{color:var(--muted);font-size:12px;margin-top:5px}


  /* Sections: one per sidebar page. The section is the card; widgets inside sit on a raised tile. */
  /* Budgets (wide) + Spending calendar on top, Transactions + Bills below.
     Sections in a row stretch to the same height so there are no gaps. */
  /* Two rows: Budgets + Spending calendar, then Transactions + Bills.
     Both boxes in a row are always the same height; inside each box the last widget
     stretches to the bottom so there is never a gap between a widget and its box. */
  .secs{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:16px;align-items:stretch;margin-bottom:16px}
  .secs>.sec{display:flex;flex-direction:column}
  /* Rows: Budgets + Bills, then Transactions + Spending calendar (pairs with similar heights).
     When one box in a row is taller, the other absorbs the difference in a place that
     still looks intentional: Budgets' top tiles grow, Bills' reminders panel grows,
     Transactions' list grows, and the calendar's day cells grow. */
  .sec-budgets>.sec-row{flex:1 1 auto}
  .sec-budgets>.card{flex:none}
  /* labels stay at the top of each tile; any extra height goes around the donut / streak body instead */
  .sec-budgets .tile-spent,.sec-budgets .streak{display:flex;flex-direction:column;justify-content:flex-start}
  .sec-budgets .tile-spent .donut-row{margin-top:auto;margin-bottom:auto;padding-top:12px}
  .sec-budgets .streak .streak-body{margin-top:auto}
  .sec-budgets .streak .streak-foot{margin-bottom:auto}
  .sec-bills>.bill-reminders{flex:1 1 auto;display:flex;flex-direction:column}
  .sec-bills .bill-reminders-list{flex:1 1 auto;display:flex;flex-direction:column;justify-content:flex-start}
  .sec-transactions>.card{flex:1 1 auto;display:flex;flex-direction:column}
  /* empty states sit in the middle of their panel so leftover space reads as intentional */
  .sec-transactions>.card .stub{margin:auto;text-align:center;max-width:300px;padding:18px 0;font-size:13px}
  .sec-transactions>.card .stub::before,.sec-bills .bill-reminders-empty::before{content:"";display:block;width:34px;height:34px;margin:0 auto 10px;border-radius:50%;
    background:var(--surface) center/18px no-repeat}
  .sec-transactions>.card .stub::before{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2322C55E' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M7 7h13l-3-3M17 17H4l3 3'/%3E%3C/svg%3E")}
  .sec-bills .bill-reminders-empty{text-align:center;padding:18px 0;margin:auto}
  .sec-bills .bill-reminders-empty::before{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%239B8AFB' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21a2 2 0 0 0 4 0'/%3E%3C/svg%3E")}
  .sec-transactions>.paycheck-tile{flex:none}
  .sec-calendar{display:flex;flex-direction:column}
  .sec-calendar .calendar-days{flex:1 1 auto;grid-auto-rows:minmax(34px,1fr)}
  @media (max-width:1240px){.secs{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}}
  .sec{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:16px;
       display:flex;flex-direction:column;gap:12px;min-width:0}
  .sec-h{display:flex;align-items:center;gap:9px}
  .sec-h h2{font-size:15px;font-weight:600}
  .sec-h .ic{opacity:1;color:var(--accent)}
  .sec-h a{margin-left:auto;font-size:12px;color:var(--accent);white-space:nowrap}
  .sec-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;align-items:stretch}
  .sec .card,.sec .tile{background:var(--raised);border:0;border-radius:11px;margin:0;padding:14px 16px}
  .sec .card .ch{margin-bottom:10px}
  .sec .card .ch h2{font-size:10px;letter-spacing:.7px;text-transform:uppercase;color:var(--subtle);font-weight:500}
  .sec .bills-widget{padding:0}
  .sec .bill-reminders{background:var(--raised);border:0;border-radius:11px;padding:14px 16px}
  .sec .bill-reminders-header{margin-bottom:10px}
  .sec .bill-reminders-header h2{font-size:10px;letter-spacing:.7px;text-transform:uppercase;color:var(--subtle);font-weight:500}
  .sec .bills-widget>a{padding:14px 16px}
  .sec .bar{background:var(--border)}
  .sec.spending-calendar-widget{padding:16px}
  .sec.spending-calendar-widget .calendar-day,.sec.spending-calendar-widget .calendar-blank{min-height:46px}
  .sec.spending-calendar-widget .calendar-day{gap:2px;padding:4px 2px}
  .sec .calendar-widget-note{margin-top:6px}
  .sec .calendar-widget-legend{margin-top:10px}
  /* Budgets: category bars fill the space under the tiles */
  .sec .card[data-owner="163"]{flex:1}
  .sec .paycheck-tile{flex:1}
  .sec.spending-calendar-widget>.ch{justify-content:flex-start;margin-bottom:12px}
  .sec.spending-calendar-widget>.ch h2{font-size:15px;letter-spacing:0;text-transform:none;color:var(--text);font-weight:600}
  .sec.spending-calendar-widget>.ch a{margin-left:auto}
  /* Slushie Roast banner */
  #roast-card{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:16px;
              background:var(--accent-tint);border-color:var(--accent);border-radius:14px}
  #roast-card .ch{margin:0}
  #roast-card .ch h2{font-size:11px;letter-spacing:.7px;text-transform:uppercase;color:var(--accent)}
  #roast-card #roast-text{flex:1;min-width:200px}
  .card{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:17px 19px}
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
  .bill-reminders{margin-bottom:0;background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:18px 20px;box-sizing:border-box;width:100%;max-width:100%}
  .bill-reminders-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px}
  .bill-reminders-header h2{font-size:16px;font-weight:600;margin:0;color:var(--text)}
  .bill-reminders-list{display:flex;flex-direction:column;gap:10px;box-sizing:border-box;width:100%}
  .bill-reminder-alert{display:flex;align-items:center;padding:12px 16px;border-radius:8px;background:var(--accent-tint);border:1px solid var(--accent);color:var(--text);font-size:14px;line-height:1.5;box-sizing:border-box;width:100%;max-width:100%;overflow-wrap:anywhere;word-break:break-word}
  .bill-reminders-empty{color:var(--muted);font-size:14px;margin:0;padding:4px 0}
  @media(max-width:760px){
    .bill-reminders{padding:14px 16px}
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
  @media (max-width:980px){.secs{grid-template-columns:1fr}.side{display:none}.head{flex-wrap:wrap}.menu-toggle,.mobile-menu .menu-close{display:inline-flex}}

  /* ================= Slushie theme for the Overview =================
     Navy, slushie blue, money green, grape. Values sit on body so they win over the
     shared mode.css tokens, while light/dark mode and the accent picker keep working. */
  body{--canvas:#000;--surface:#11161D;--raised:#1A212B;--border:#2A3441;--text:#fff;--muted:#8E9AAA;--subtle:#8E9AAA;
       --success:#22C55E;--grape:#9B8AFB;--sidebar:#16284F}
  :root[data-mode="light"] body{--canvas:#fff;--surface:#F3F7FB;--raised:#E8EEF5;--border:#DCE5EE;--text:#16284F;--muted:#5B6B82;--subtle:#5B6B82;
       --success:#22C55E;--sidebar:#16284F}
  :root:not([data-theme]) body,:root[data-theme="slushie"] body{--accent:#48BBF5;--accent-tint:rgba(72,187,245,.16);--on-accent:#0B2440}
  :root[data-mode="light"]:not([data-theme]) body,:root[data-mode="light"][data-theme="slushie"] body{--accent:#48BBF5;--accent-tint:rgba(72,187,245,.2);--on-accent:#0B2440}
  /* light mode: same blue and grape, just stronger tints and slightly deeper text so they stay readable on white */
  :root[data-mode="light"] body{--grape-tint:rgba(155,138,251,.26);--grape-text:#7a66f0;--blue-text:#2a9fe0}
  /* navy sidebar in both modes; the column stays navy all the way down on long pages */
  @media (min-width:981px){.shell{background:linear-gradient(90deg,var(--sidebar) 0 212px,transparent 212px)}}
  .side{background:var(--sidebar);border-right:0;color:#C9D3E3}
  .brand{padding-bottom:22px}.brand .wordmark{display:block;height:40px;width:auto}
  .side h6{color:#8FA3C7}
  .ws{background:rgba(255,255,255,.08);border-color:transparent;color:#C9D3E3}
  .nav a,.nav button{color:#C9D3E3}
  .nav a:hover,.nav button:hover{background:rgba(255,255,255,.08);color:#fff}
  .nav a.on{background:rgba(72,187,245,.22);color:#fff}
  .who{border-top-color:rgba(255,255,255,.14);color:#fff}.who small{color:#8FA3C7}.who .av{background:rgba(255,255,255,.12);color:#fff}
  .mobile-menu,.mobile-menu::backdrop{background:var(--sidebar)}
  /* section headers: icon on a tinted tile, like the preview */
  .sec{border:0;border-radius:16px}
  .sec-h .ic{width:28px;height:28px;flex:0 0 28px;padding:6px;border-radius:8px;background:var(--accent-tint)}
  .bar i.ok{background:var(--accent)}
  .bar i.near{background:var(--accent)}
  .bar i:not(.ok):not(.near){background:var(--grape)}
  /* Slushie Roast banner: navy in both modes */
  #roast-card{background:#16284F;border:0;color:#fff}
  #roast-card .ch h2{color:#C9D3E3}
  #roast-card p{color:#fff}
  .brand .cup-mark{display:none;height:36px;width:auto}
  #roast-card .roast-ic{width:22px;height:22px;flex:0 0 22px;fill:none;stroke:#48BBF5;stroke-width:1.8;stroke-linejoin:round}
  #roast-card .btn{background:#48BBF5;border-color:#48BBF5;color:#0B2440;font-weight:600}
  /* phone bottom bar (hidden above 700px) */
  .bottom-nav{display:none}
  @media (min-width:701px) and (max-width:980px){
    /* tablet: icon-only sidebar */
    .side{display:flex;width:68px;flex:0 0 68px;padding:16px 0;align-items:center}
    .side .brand{padding:0 0 18px;justify-content:center}
    .side .brand .wordmark{display:none}
    .side .brand .cup-mark{display:block}
    .side h6,.side .ws,.side .nav a.sub,.side .who div{display:none}
    .side .nav{padding:0 10px;align-items:center}
    .side .nav a,.side .nav button{font-size:0;justify-content:center;width:44px;height:40px;padding:0;gap:0}
    .side .nav .ic{width:20px;height:20px;flex:0 0 20px;opacity:1}
    .side .who{justify-content:center;margin:12px 0 0}
    .menu-toggle{display:none}
    .shell{background:linear-gradient(90deg,var(--sidebar) 0 68px,transparent 68px)}
  }
  @media (max-width:700px){
    .bottom-nav{display:flex;justify-content:space-around;align-items:center;position:fixed;left:0;right:0;bottom:0;z-index:20;
      background:var(--sidebar);padding:8px 0 calc(8px + env(safe-area-inset-bottom))}
    .bottom-nav a,.bottom-nav button{display:flex;align-items:center;justify-content:center;width:48px;height:44px;border-radius:10px;
      color:#C9D3E3;background:none;border:0;cursor:pointer}
    .bottom-nav a.on{color:#fff;background:rgba(72,187,245,.22)}
    .bottom-nav .ic{width:22px;height:22px;flex:0 0 22px;opacity:1}
    .bottom-nav svg{width:22px;height:22px;fill:currentColor}
    .bottom-nav .ic{fill:none}
    .wrap{padding-bottom:96px}
  }

  /* ================= Type and widget polish =================
     One font and one type scale for every widget: labels, big numbers, body, secondary. */
  body,button,input{font-family:"Inter",system-ui,-apple-system,"Segoe UI",sans-serif}
  .head h1{font-size:26px;font-weight:700;letter-spacing:-.4px}
  .sec .tile .lbl,.sec .card .ch h2,.sec .streak-label,.sec .bill-reminders-header h2{
    font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);margin-bottom:8px}
  .sec .tile .big,#paycheck-countdown,#bills-total{font-size:30px;font-weight:700;letter-spacing:-.6px;color:var(--text);line-height:1.15}
  .sec .tile .sub{font-size:12px;color:var(--muted);margin-top:4px}
  .sec .streak-num{font-size:46px;font-weight:700;letter-spacing:-1px}
  .sec .streak-unit{font-size:14px;font-weight:600;letter-spacing:.08em}
  .sec .streak-sass{font-size:14px;font-weight:600;line-height:1.35}
  .sec .streak-day b{font-size:10px}
  .catline,.txrow,.bill-row{font-size:14px;font-weight:500;color:var(--text)}
  .txrow small,.bill-row small,.catline .of{font-size:11px;color:var(--muted);font-weight:400}
  /* icon chips in the corner of a tile */
  .sec .tile{position:relative}
  .tile-ic{position:absolute;top:12px;right:12px;width:30px;height:30px;border-radius:9px;display:flex;align-items:center;justify-content:center;
           background:var(--accent-tint);color:var(--accent)}
  .tile-ic svg{width:17px;height:17px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
  .tile-ic.green{background:rgba(34,197,94,.14);color:var(--success)}
  .tile-ic.grape{background:rgba(155,138,251,.16);color:var(--grape)}
  #paycheck-countdown{color:var(--success)}
  .sec .paycheck-tile{display:flex;flex-direction:column;justify-content:center}
  .sec .paycheck-tile #paycheck-countdown{font-size:44px}
  /* spent: category share bar */
  .share{display:flex;gap:3px;height:8px;margin-top:14px;border-radius:4px;overflow:hidden}
  .share i{display:block;height:100%;border-radius:2px;min-width:4px}
  .share .s0{background:var(--accent)}.share .s1{background:var(--grape)}.share .s2{background:var(--success)}
  .share .s3{background:#8fd4f8}.share .s4{background:#c9c0fd}
  /* category rows: dot + status pill */
  .catname{display:inline-flex;align-items:center;gap:8px;min-width:0}
  /* narrow screens: the amount drops to its own line instead of spilling out of the card */
  .catline{flex-wrap:wrap;row-gap:2px}
  .catline .amt{margin-left:auto}
  .dot{width:8px;height:8px;border-radius:50%;background:var(--accent);flex:none}
  .dot.over{background:var(--grape)}
  .pill{font-style:normal;font-size:10px;font-weight:600;padding:2px 7px;border-radius:999px;background:var(--accent-tint);color:var(--accent)}
  .pill.over{background:rgba(155,138,251,.18);color:var(--grape)}
  .catrow{margin-bottom:13px}
  .bar{height:6px;border-radius:3px}
  /* recent transactions: initial badge, money in shows green */
  .txrow{align-items:center;gap:12px;padding:10px 0}
  .txname{flex:1;min-width:0}
  .txav{width:32px;height:32px;border-radius:10px;flex:none;display:flex;align-items:center;justify-content:center;
        font-size:13px;font-weight:700;background:var(--accent-tint);color:var(--accent)}
  .txav.in{background:rgba(34,197,94,.14);color:var(--success)}
  .txrow .amt{font-weight:600}
  .txrow .amt.in{color:var(--success)}
  /* bills list: due date as a chip */
  .sec .bill-row{padding:11px 0}
  .sec .bill-row small{display:block;width:fit-content;margin-top:5px;padding:2px 8px;border-radius:999px;background:rgba(155,138,251,.16);color:var(--grape);font-weight:600;font-size:10px}
  .sec .bill-row .amt{font-weight:600}
  /* reminders: bell + grape tint */
  .sec .bill-reminder-alert{background:rgba(155,138,251,.12);border:0;border-left:3px solid var(--grape);border-radius:8px;gap:10px;font-size:13px}
  .sec .bill-reminder-alert::before{content:"";width:16px;height:16px;flex:none;background:var(--grape);
    -webkit-mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2' stroke-linecap='round'%3E%3Cpath d='M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21a2 2 0 0 0 4 0'/%3E%3C/svg%3E") center/contain no-repeat;
            mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2' stroke-linecap='round'%3E%3Cpath d='M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21a2 2 0 0 0 4 0'/%3E%3C/svg%3E") center/contain no-repeat}
  /* section icon colors */
  .sec-green .sec-h .ic{background:rgba(34,197,94,.14);color:var(--success)}
  .sec-grape .sec-h .ic{background:rgba(155,138,251,.16);color:var(--grape)}
  .sec-h h2{font-size:15px;font-weight:600;color:var(--text)}
  /* roast: quote style */
  #roast-card #roast-text{font-size:15px;font-weight:500;font-style:italic}
  #roast-card .roast-ic{stroke:#9B8AFB}
  /* calendar: today and amounts */
  .sec.spending-calendar-widget .calendar-day-number{font-weight:600}

  /* tints and colored text use these, so light mode can strengthen them */
  body{--grape-tint:rgba(155,138,251,.16);--grape-text:#9B8AFB;--blue-text:#48BBF5}
  .tile-ic.grape,.sec-grape .sec-h .ic,.pill.over{background:var(--grape-tint)}
  .tile-ic.grape,.sec-grape .sec-h .ic,.pill.over{color:var(--grape-text)}
  .sec .bill-row small{background:var(--grape-tint);color:var(--grape-text)}
  .sec .bill-reminder-alert{background:var(--grape-tint)}
  .sec-h a,.card .ch a,.bills-widget .manage,.pill:not(.over),.tile-ic:not(.green):not(.grape),.sec-h .ic{color:var(--blue-text)}

  /* Slushie Roast banner: icon | title over roast | button, all centered on one line */
  #roast-card{display:grid;grid-template-columns:auto minmax(0,1fr) auto;column-gap:16px;row-gap:2px;align-items:center;padding:18px 20px}
  #roast-card .ch{grid-column:2;grid-row:1;margin:0}
  #roast-card .ch h2{font-size:18px;font-weight:700;letter-spacing:0;text-transform:none;color:#fff}
  #roast-card #roast-text{grid-column:2;grid-row:2;margin:0;min-width:0}
  #roast-card #roast-again{grid-column:3;grid-row:1 / 3}
  @media (max-width:700px){
    #roast-card{grid-template-columns:auto minmax(0,1fr)}
    #roast-card #roast-again{grid-column:1 / -1;grid-row:3;margin-top:12px;justify-self:start}
  }
  /* paycheck countdown: compact, only as tall as its content */
  .sec .paycheck-tile{flex:none;display:block}
  .sec .paycheck-tile #paycheck-countdown{font-size:30px}

  /* Roast flame: a soft flicker all the time, and a burst with rising embers every time a new roast lands */
  #roast-card .roast-flame{grid-row:1 / 3;position:relative;width:44px;height:44px;border-radius:12px;background:rgba(155,138,251,.18);
    display:flex;align-items:center;justify-content:center}
  #roast-card .roast-flame .roast-ic{grid-row:auto;width:24px;height:24px;padding:0;background:none;border-radius:0;
    fill:rgba(155,138,251,.35);transform-origin:50% 90%;animation:flame-flicker 1.6s ease-in-out infinite}
  #roast-card .roast-flame i{position:absolute;bottom:10px;left:50%;width:7px;height:7px;border-radius:50%;background:#9B8AFB;opacity:0;box-shadow:0 0 6px rgba(155,138,251,.8)}
  #roast-card .roast-flame.burst .roast-ic{animation:flame-burst .9s ease-out}
  #roast-card .roast-flame.burst{animation:flame-glow .9s ease-out}
  #roast-card .roast-flame.burst i{animation:ember-rise 1.1s ease-out forwards}
  #roast-card .roast-flame.burst i:nth-child(2){--dx:-12px;background:#48BBF5;animation-delay:.08s}
  #roast-card .roast-flame.burst i:nth-child(3){--dx:10px;animation-delay:.16s}
  #roast-card .roast-flame.burst i:nth-child(4){--dx:2px;background:#c9c0fd;animation-delay:.24s}
  @keyframes flame-flicker{0%,100%{transform:scale(1) rotate(0)}25%{transform:scale(1.05,1.1) rotate(-3deg)}50%{transform:scale(.97,1.02) rotate(2deg)}75%{transform:scale(1.04,1.08) rotate(-1deg)}}
  @keyframes flame-burst{0%{transform:scale(1)}30%{transform:scale(1.6) translateY(-4px);fill:rgba(155,138,251,.9)}100%{transform:scale(1)}}
  @keyframes flame-glow{0%{box-shadow:0 0 0 0 rgba(155,138,251,.0)}35%{box-shadow:0 0 22px 6px rgba(155,138,251,.45)}100%{box-shadow:0 0 0 0 rgba(155,138,251,0)}}
  @keyframes ember-rise{0%{opacity:0;transform:translate(-50%,0) scale(1)}20%{opacity:1}100%{opacity:0;transform:translate(calc(-50% + var(--dx,0px)),-50px) scale(.3)}}
  @media (prefers-reduced-motion:reduce){
    #roast-card .roast-flame .roast-ic,#roast-card .roast-flame.burst,#roast-card .roast-flame.burst .roast-ic,#roast-card .roast-flame.burst i{animation:none}
  }

  /* ===== spacing + readability pass ===== */
  /* secondary text: lighter gray in dark mode, darker slate in light mode so it reads easily */
  body{--muted:#B4C0CF;--subtle:#B4C0CF}
  :root[data-mode="light"] body{--muted:#44546A;--subtle:#44546A}
  /* no stretching: each section and widget is only as tall as its content */
  .sec .tile-spent .share{margin-top:16px}
  .sec .sec-row{align-items:stretch}
  /* paycheck countdown: one compact row (label + caption on the left, number on the right) */
  .sec .paycheck-tile{display:grid;grid-template-columns:1fr auto;grid-template-rows:auto auto;column-gap:16px;align-items:center;padding:12px 16px}
  .sec .paycheck-tile .tile-ic{display:none}
  .sec .paycheck-tile .lbl{grid-column:1;grid-row:1;margin-bottom:2px}
  .sec .paycheck-tile #paycheck-countdown-sub{grid-column:1;grid-row:2;margin-top:0}
  .sec .paycheck-tile #paycheck-countdown{grid-column:2;grid-row:1 / 3;font-size:30px}

  /* spent tile: legend under the share bar */
  .share-key{list-style:none;display:flex;flex-direction:column;gap:6px;margin-top:12px;font-size:12px;color:var(--muted)}
  .share-key li{display:flex;align-items:center;gap:8px}
  .share-key i{width:8px;height:8px;border-radius:50%;flex:none}
  .share-key span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .share-key b{color:var(--text);font-weight:600}
  .share-key .s0{background:var(--accent)}.share-key .s1{background:var(--grape)}.share-key .s2{background:var(--success)}

  /* Bills: the total is one compact row (label + caption left, amount right), like the paycheck row */
  .sec .tile[data-owner="bills-story"]{display:grid;grid-template-columns:1fr auto;grid-template-rows:auto auto;column-gap:16px;align-items:center;padding:12px 16px}
  .sec .tile[data-owner="bills-story"] .tile-ic{display:none}
  .sec .tile[data-owner="bills-story"] .lbl{grid-column:1;grid-row:1;margin-bottom:2px}
  .sec .tile[data-owner="bills-story"] #bills-caption{grid-column:1;grid-row:2;margin-top:0}
  .sec .tile[data-owner="bills-story"] #bills-total{grid-column:2;grid-row:1 / 3;font-size:26px}
  .sec .bill-row{padding:9px 0}
  /* calendar a touch tighter */
  .sec.spending-calendar-widget .calendar-day,.sec.spending-calendar-widget .calendar-blank{min-height:34px}
  /* desktop: tighter calendar so it does not force the Transactions box taller than its content */
  @media (min-width:981px){
    .sec.spending-calendar-widget .calendar-day{padding:3px 2px;gap:1px}
    .sec.spending-calendar-widget .calendar-day-number{width:20px;height:20px}
    .sec.spending-calendar-widget .calendar-widget-navigation button{width:32px;height:32px;min-height:32px}
    .sec.spending-calendar-widget .calendar-widget-heading{margin-bottom:6px}
    .sec.spending-calendar-widget .calendar-widget-legend{margin-top:8px}
    .sec-transactions .txrow{padding:15px 0}
    .sec-transactions .txrow:first-of-type{padding-top:8px}
  }
  .sec.spending-calendar-widget .calendar-widget-heading{margin-bottom:8px}
  .sec.spending-calendar-widget>.ch{margin-bottom:8px}

  /* Budgets, visual pass: donut for spending share, icon + colored bar per category.
     Category colors avoid grape so grape always means "over budget". */
  body{--s0:#6EC4F5;--s1:#9B8AFB;--s2:#4CC77A;--s3:#A9DDFA;--s4:#C9C0FD;--so:#2E3744}
  :root[data-mode="light"] body{--s0:#2a9fe0;--s1:#7a66f0;--s2:#16A34A;--s3:#7cc7ee;--s4:#b3a7fb;--so:#C3CDD8}
  .share-key .s0{background:var(--s0)}.share-key .s1{background:var(--s1)}.share-key .s2{background:var(--s2)}
  .share-key .s3{background:var(--s3)}.share-key .s4{background:var(--s4)}.share-key .so{background:var(--so)}
  .donut-row{display:flex;align-items:center;gap:22px;margin-top:12px;flex-wrap:wrap}
  .sec .tile-spent .big{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
  .donut{width:124px;height:124px;border-radius:50%;flex:none;display:flex;align-items:center;justify-content:center;background:var(--border)}
  .donut-hole{width:94px;height:94px;border-radius:50%;background:var(--raised);display:flex;flex-direction:column;align-items:center;justify-content:center;line-height:1.1}
  .donut-hole b{font-size:20px;font-weight:700;color:var(--text);letter-spacing:-.3px;margin:1px 0}
  .donut-hole span{font-size:11px;color:var(--muted)}
  .donut-row .share-key{margin-top:0;flex:0 1 auto;min-width:0;gap:10px;font-size:14px;color:var(--text)}
  .donut-row .share-key i{width:11px;height:11px}
  .share-key li span{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .share-key li b{color:var(--text);font-weight:500}
  .catrow{display:flex;align-items:center;gap:12px}
  .catbody{flex:1;min-width:0}
  .cat-ic{width:34px;height:34px;border-radius:10px;flex:none;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;
    color:var(--c);background:color-mix(in srgb,var(--c) 16%,transparent)}
  .cat-ic svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
  .catrow.s0{--c:var(--s0)}.catrow.s1{--c:var(--s1)}.catrow.s2{--c:var(--s2)}.catrow.s3{--c:var(--s3)}.catrow.s4{--c:var(--s4)}.catrow.so{--c:var(--so)}
  .catrow .dot{display:none}
  .sec .catrow .bar{height:8px;border-radius:99px}
  .sec .catrow .bar i{border-radius:99px;background:var(--c)}
  .sec .catrow.is-over .bar i{background:var(--grape)}

  /* Paycheck countdown, visual pass: green tint, cash icon badge, big number. Still one slim row. */
  .sec .paycheck-tile{grid-template-columns:auto 1fr auto;column-gap:14px;padding:12px 16px;
    background:color-mix(in srgb,var(--success) 10%,var(--raised));border:1px solid color-mix(in srgb,var(--success) 35%,transparent)}
  .sec .paycheck-tile .tile-ic{display:flex;position:static;grid-column:1;grid-row:1 / 3;width:42px;height:42px;border-radius:50%;
    background:var(--success);color:#06210f}
  .sec .paycheck-tile .tile-ic svg{width:22px;height:22px}
  .sec .paycheck-tile .lbl{grid-column:2;color:var(--success)}
  .sec .paycheck-tile #paycheck-countdown-sub{grid-column:2}
  .sec .paycheck-tile #paycheck-countdown{grid-column:3;font-size:34px}
  .sec .paycheck-tile #paycheck-countdown.unconfigured{font-size:14px;font-weight:600;color:var(--text)}
  .sec .paycheck-tile:hover{border-color:var(--success)}
  :root[data-mode="light"] .sec .paycheck-tile .lbl,:root[data-mode="light"] .sec .paycheck-tile #paycheck-countdown.configured{color:#15803D}
</style>
<link rel="stylesheet" href="frontend/statement_download.css">
<link rel="stylesheet" href="frontend/spending-calendar-widget.css">
<link rel="stylesheet" href="frontend/payday.css">
<link rel="stylesheet" href="frontend/roast.css">
<link rel="stylesheet" href="frontend/no-spend-streak.css">
<?php appearance_head(); ?>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side" id="sidebar">
    <div class="brand"><img class="wordmark" src="frontend/assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="frontend/assets/logo/cup-dark.png" alt="" width="24" height="40"><button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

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
    <div class="topbar"><button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name">Overview</span><?php appearance_controls(); ?></div>
    <?php appearance_feedback(); ?>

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

      <!-- Slushie Roast: banner across the top -->
      <!-- Slushie Roast (card #316, user story #95) -->
      <section class="card" id="roast-card" data-owner="95" aria-labelledby="roast-title">
        <span class="roast-flame" aria-hidden="true"><svg class="roast-ic" viewBox="0 0 24 24" focusable="false"><path d="M12 3c1 3.5 5 5.5 5 10.5a5 5 0 0 1-10 0c0-2.5 1.2-4 2.3-5.5.4 1.7 1.2 2.6 2.2 3 .2-2.8-.3-5.2.5-8z"/></svg><i></i><i></i><i></i></span>
        <div class="ch"><h2 id="roast-title">Slushie Roast</h2></div>
        <p id="roast-text" aria-live="polite">Loading...</p>
        <button class="btn" id="roast-again" type="button" disabled>Roast me again</button>
      </section>

      <!-- ---------------- SECTIONS ----------------
           Each section matches a sidebar page and links to it. Widgets keep their
           ids and data-owner tags, so every widget script still finds its targets. -->
      <div class="secs">

        <section class="sec sec-budgets" aria-labelledby="sec-budgets">
          <div class="sec-h"><?= slushie_icon('budgets') ?><h2 id="sec-budgets">Budgets</h2><a href="budgets.php">View budgets</a></div>
          <div class="sec-row">
            <div class="tile tile-spent" data-owner="163">
              <span class="tile-ic"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M16 15h2"/></svg></span>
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
                  So far in <?= e($monthLbl) ?>
                <?php else: ?>
                  Nothing recorded for <?= e($monthLbl) ?> yet
                <?php endif; ?>
              </div>
              <?php
                // Share of this month's spending by category, drawn as a donut (top 5, the rest grouped as Other).
                $shareTotal = 0.0;
                foreach ($categories as $row) { $shareTotal += max(0.0, (float) $row['spent']); }
                $slices = [];
                if ($shareTotal > 0) {
                  foreach (array_slice($categories, 0, 5) as $k => $row) {
                    $slices[] = ['name' => (string) $row['category'], 'pct' => max(0.0, (float) $row['spent']) / $shareTotal * 100, 'cls' => 's' . $k];
                  }
                  $rest = 100 - array_sum(array_column($slices, 'pct'));
                  if (count($categories) > 5 && $rest > 0.05) { $slices[] = ['name' => 'Other', 'pct' => $rest, 'cls' => 'so']; }
                }
                $stops = []; $at = 0.0;
                foreach ($slices as $sl) { $to = $at + $sl['pct']; $stops[] = 'var(--' . $sl['cls'] . ') ' . round($at, 2) . '% ' . round($to, 2) . '%'; $at = $to; }
              ?>
              <div class="donut-row">
                <div class="donut" aria-hidden="true"<?php if ($stops): ?> style="background:conic-gradient(<?= implode(',', $stops) ?>)"<?php endif; ?>>
                  <?php
                    // Center label: whole amount (exact total stays in .big for screen readers).
                    $centerAmt = isset($currency) ? money_format(isset($displaySpentTotal) && $spentTotal !== null ? (string) $displaySpentTotal : '0', $currency) : '';
                    [$centerNum, $centerCur] = array_pad(explode(' ', $centerAmt, 2), 2, '');
                    $centerNum = explode('.', $centerNum)[0];
                  ?>
                  <div class="donut-hole"><span>Spent</span><b><?= e($centerNum !== '' ? $centerNum : '0') ?></b><span><?= e($centerCur) ?></span></div>
                </div>
                <?php if ($slices): ?>
                  <ul class="share-key">
                    <?php foreach (array_slice($slices, 0, 4) as $sl): ?>
                      <li><i class="<?= $sl['cls'] ?>"></i><span><?= e($sl['name']) ?> <b><?= (int) round($sl['pct']) ?>%</b></span></li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            </div>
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
          </div>
          <!-- This month's spending (card #163) -->
          <div class="card" data-owner="163">
            <div class="ch">
              <h2>This month's spending</h2>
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
              <?php foreach ($categories as $k => $row):
                    $p   = pct((string) $row['spent'], (string) $row['budget']);
                    $cls = $p >= 100 ? '' : ($p >= 85 ? 'near' : 'ok');
              ?>
                <div class="catrow <?= $k < 5 ? 's' . $k : 'so' ?><?= $cls === '' ? ' is-over' : '' ?>">
                  <span class="cat-ic" data-category="<?= e($row['category']) ?>" aria-hidden="true"><?= e(strtoupper(substr((string) $row['category'], 0, 1))) ?></span>
                  <div class="catbody">
                  <div class="catline">
                    <span class="catname"><i class="dot <?= $cls === '' ? 'over' : $cls ?>"></i><?= e($row['category']) ?>
                      <?php if ((float) $row['budget'] > 0): ?><em class="pill <?= $cls === '' ? 'over' : $cls ?>"><?= $p >= 100 ? 'Over' : $p . '%' ?></em><?php endif; ?></span>
                    <span class="amt"><?= e(money_format($row['displaySpent'], $currency)) ?><span class="of">of <?= e(money_format($row['displayAmount'], $currency)) ?></span></span>
                  </div>
                  <div class="bar"><i class="<?= $cls ?>" style="width:<?= min(100, max(0, $p)) ?>%"></i></div>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </section>

        <section class="sec sec-bills" aria-labelledby="sec-bills">
          <div class="sec-h"><?= slushie_icon('subscriptions') ?><h2 id="sec-bills">Bills</h2></div>
          <div class="tile" data-owner="bills-story">
            <span class="tile-ic grape"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/></svg></span>
            <div class="lbl">Bills due soon</div>
            <div class="big" id="bills-total">&mdash;</div>
            <div class="sub" id="bills-caption">Loading upcoming bills&hellip;</div>
          </div>
          <!-- Bills due soon -->
          <div class="card bills-widget" data-owner="bills-story">
            <a href="frontend/bills.php">
              <div class="ch"><h2>Bills due soon</h2><span class="manage">Manage &rarr;</span></div>
              <div id="upcoming-bills" aria-live="polite">Loading upcoming bills&hellip;</div>
            </a>
            <button class="btn" id="bills-retry" type="button" hidden>Retry</button>
          </div>
          <!-- Bill reminders -->
          <section class="card bill-reminders" id="bill-reminders" aria-label="Bill Reminders" data-owner="bill-reminders">
            <div class="bill-reminders-header">
              <h2>Bill Reminders</h2>
            </div>
            <div class="bill-reminders-list" id="bill-reminders-list" role="region" aria-label="Active Reminders" aria-live="polite">
              <p class="bill-reminders-empty" id="bill-reminders-empty">No upcoming bill reminders.</p>
            </div>
          </section>
        </section>

        <section class="sec sec-green sec-transactions" aria-labelledby="sec-transactions">
          <div class="sec-h"><?= slushie_icon('transactions') ?><h2 id="sec-transactions">Transactions</h2><a href="transactions.php">See all</a></div>
          <!-- Recent transactions -->
          <div class="card" data-owner="163">
            <div class="ch">
              <h2>Recent transactions</h2>
            </div>
            <?php if (count($recent) === 0): ?>
              <div class="stub">Your three most recent transactions will appear here once you have some.</div>
            <?php else: ?>
              <?php foreach ($recent as $t): ?>
                <?php $in = strtolower(trim((string) $t['category'])) === 'income'; ?>
                <div class="txrow">
                  <span class="txav<?= $in ? ' in' : '' ?>" aria-hidden="true"><?= e(strtoupper(substr((string) $t['merchant'], 0, 1))) ?></span>
                  <div class="txname">
                    <?= e($t['merchant']) ?>
                    <small><?= e($t['category']) ?></small>
                  </div>
                  <div class="amt<?= $in ? ' in' : '' ?>">
                    <?= e(money_format($t['displayAmount'], $currency)) ?>
                    <small><?= e(date('n/j/Y', strtotime((string) $t['transaction_date']))) ?></small>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
          <div class="tile paycheck-tile paycheck-countdown" id="paycheck-countdown-widget" data-owner="79" data-testid="paycheck-countdown-widget" role="button" tabindex="0" aria-label="Paycheck countdown" aria-haspopup="dialog" aria-controls="payday-dialog">
            <span class="tile-ic green"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 10v4M18 10v4"/></svg></span>
            <div class="lbl">Paycheck countdown</div>
            <div class="big" id="paycheck-countdown" data-testid="paycheck-countdown">&mdash;</div>
            <div class="sub" id="paycheck-countdown-sub">Loading countdown&hellip;</div>
          </div>
        </section>

        <section class="card sec sec-grape sec-calendar spending-calendar-widget" data-spending-calendar-widget aria-labelledby="calendar-widget-title">
          <div class="ch sec-h">
            <?= slushie_icon('calendar') ?><h2 id="calendar-widget-title">Spending calendar</h2>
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
<nav class="bottom-nav" aria-label="Quick navigation">
  <a class="on" href="overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a href="transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a href="budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a href="goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="mobile-menu" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>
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
<script type="module">
  import {iconFor} from './frontend/category_icons.js';
  document.querySelectorAll('.cat-ic[data-category]').forEach(el => {
    const icon = iconFor(el.dataset.category);
    // icon.svg is a fixed string from category_icons.js, never user input
    el.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true">' + icon.svg + '</svg>';
  });
</script>
<script type="module" src="frontend/statement_download.js"></script>
<script type="module" src="frontend/payday.js"></script>
<script type="module" src="frontend/roast.js"></script>
<script type="module" src="frontend/no-spend-streak.js"></script>
<script type="module">
import * as Money from './frontend/money.js';
const menu = document.getElementById('mobile-menu'), menuToggle = document.getElementById('menu-toggle');
const sidebar = document.querySelector('.side'), mobile = window.matchMedia('(max-width:980px)');
menuToggle.onclick = () => { menu.append(sidebar); menu.showModal(); menuToggle.setAttribute('aria-expanded','true'); document.getElementById('menu-close').focus(); };
document.getElementById('menu-close').onclick = () => menu.close();
document.getElementById('bottom-more').onclick = () => menuToggle.click();
// Roast flame burst: plays each time a new roast appears (roast.js only changes the text).
{
  const roastText = document.getElementById('roast-text'), flame = document.querySelector('.roast-flame');
  if (roastText && flame) {
    new MutationObserver(() => {
      if (roastText.textContent.trim() === '' || roastText.textContent.trim() === 'Loading...') return;
      flame.classList.remove('burst'); void flame.offsetWidth; flame.classList.add('burst');
    }).observe(roastText, {childList: true, characterData: true, subtree: true});
    flame.addEventListener('animationend', e => { if (e.animationName === 'flame-glow') flame.classList.remove('burst'); });
  }
}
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
