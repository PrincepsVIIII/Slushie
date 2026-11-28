<?php
/**
 * Slushie - Financial Health
 * Card #273: Emergency fund card (how many months savings will last).
 * Card #336: Savings rate and Debt load cards; the score note names all three factors.
 *
 * Same sidebar, tokens and top bar as accounts.php, with Financial Health active.
 * Gated with auth_require_login().
 *
 * DATA: five requests go out together on load (the fourth is the streak and the fifth the rent budget, below), and each card handles its own
 * response, so one failed or slow request never changes or hides another card.
 *   GET api/months_covered.php?username=<username> returns {savings, essential_monthly,
 *     months_covered, score} (backend cards #272/#337). months_covered is a number (shown to
 *     one decimal) or null when there is no essential spending. score (0-100 or null) drives
 *     the gauge and comes from the emergency fund, savings rate and debt load (card #337).
 *   GET api/savings_rate.php returns {month, income, expenses, savings_rate, currency}.
 *     savings_rate is a whole percent (can be negative) or null when there is no income.
 *   GET api/credit_utilization.php returns {utilization, totalBalance, totalLimit, cards}.
 *     utilization is a one-decimal string such as "30.0", or null (with a message) when
 *     there is no credit card with a limit.
 *
 * Card #336 follow-up (reads fields added by backend card #337, no extra request):
 *   Spending stability uses months_covered.php's spending_stability (0-100, shown as
 *     "85 out of 100", or null with fewer than 3 months of spending).
 *   What will move your score most lists months_covered.php's improvements
 *     ([{factor, points, tip}]) in the order sent, as "<tip> (+N points)". A null score asks
 *     for essential expenses; an empty list with a score of 100 reads "maxed out"; a missing
 *     list, or an empty one below 100, shows the card's error. Both cards read the response on their own promise chain, so
 *     they never change the gauge, Emergency fund or Score over time.
 *   No-Spend Streak is Jayda's shared partial (partials/no_spend_streak.php, user story #77),
 *     filled in by frontend/no-spend-streak.js from api/no_spend_streak.php (a fourth
 *     request, independent of the others) and styled by frontend/no-spend-streak.css.
 *
 * Card #317: Rent Budget (user story #74) is filled in by frontend/rent-budget.js from its own
 *   GET api/rent_budget.php (backend card #318), independent of every other request. It shows the
 *   recommended monthly rent with its explanation and any high-interest debt note, the income
 *   prompt when there is no income, or "unavailable" on any failure, always above the Chase disclaimer.
 */

declare(strict_types=1);

require_once __DIR__ . '/partials/appearance.php';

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
$loginUsername = '';
try {
    $pdo = db();
    require_once __DIR__ . '/backend/profile.php';
    profile_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT username, display_username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($userRow) {
        $loginUsername = (string) ($userRow['username'] ?? '');
        [$derivedUsername] = profile_derive_username_and_email(
            $loginUsername,
            isset($userRow['display_username']) && is_string($userRow['display_username']) ? $userRow['display_username'] : null
        );
        $username = $derivedUsername;
    }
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
        border:1px solid var(--border);border-radius:7px;font:inherit}
  .btn{display:inline-block;padding:8px 15px;border-radius:7px;border:1px solid var(--border);
       background:var(--raised);color:var(--text);font-size:13px;cursor:pointer;font-family:inherit}
  .btn:hover{filter:brightness(1.12)}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#1a0f0a);font-weight:600}
  .btn:focus-visible{outline:2px solid var(--focus-ring);outline-offset:2px}
  .btn.danger{color:var(--danger);border-color:var(--danger-border);background:var(--danger-tint)}
  .btn.danger.solid{background:var(--danger-solid);border-color:var(--danger-solid);color:var(--on-danger);font-weight:600}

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
  .head h1{font-size:30px;line-height:40px;margin-bottom:4px}
  .health-page{display:flex;flex-direction:column;gap:20px}
  .score-row{display:grid;grid-template-columns:minmax(0,440px) minmax(0,1fr);gap:20px}
  .health-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:20px}
  .next-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,480px);gap:20px}
  .side-stack{display:flex;flex-direction:column;gap:20px;min-width:0}
  .panel{display:flex;flex-direction:column;gap:12px;min-width:0;padding:24px;border-radius:16px;margin-bottom:0}
  .panel h2{font-size:18px;font-weight:600;line-height:26px}
  .panel.tall{min-height:360px}
  .panel.list{min-height:300px}
  .panel.small{min-height:150px}
  .pillar.todo{min-height:172px}
  .todo-note{color:var(--subtle);font-size:12px;line-height:1.6}
  .soon{display:inline-block;width:max-content;font-size:10px;letter-spacing:.5px;text-transform:uppercase;padding:3px 8px;border-radius:999px;background:var(--accent-tint);color:var(--accent)}
  .card.pillar.todo,.panel.list,.panel.small{border-color:var(--accent)}
  .pillar{display:flex;flex-direction:column;gap:10px;min-width:0;padding:24px;border-radius:16px;margin-bottom:0}
  .pillar-top{display:flex;align-items:center;justify-content:space-between;gap:12px}
  .pillar-top h2{font-size:14px;font-weight:600;line-height:22px}
  .chip{display:inline-flex;align-items:center;padding:4px 10px;border-radius:999px;font-size:10px;font-weight:700;line-height:14px;white-space:nowrap}
  .chip[hidden]{display:none}
  .chip.good{background:var(--accent-tint);color:var(--accent)}
  .chip.building{background:var(--accent-tint);color:var(--accent)}
  .chip.low{background:var(--accent-tint);color:var(--accent)}
  .ef-value{font-size:28px;font-weight:800;line-height:34px;font-variant-numeric:tabular-nums}
  .ef-value{overflow-wrap:anywhere;min-width:0}
  .ef-caption{color:var(--subtle);font-size:11px;font-weight:500;line-height:16px}
  .ef-track{height:8px;border-radius:999px;background:var(--canvas);overflow:hidden}
  .ef-fill{height:100%;width:0;border-radius:999px;background:var(--accent-fill, var(--accent))}
  .ef-fill.good{background:var(--accent-fill, var(--accent))}
  .ef-fill.low{background:var(--accent-fill, var(--accent))}
  .ef-message{color:var(--muted);font-size:14px;line-height:1.5;overflow-wrap:anywhere}
  .ef-error{color:var(--danger);font-size:14px}
  .ef-state[hidden],.ef-error[hidden],#ef-retry[hidden]{display:none}
  #ef-retry{align-self:flex-start}
  .state[hidden]{display:none}
  .gauge{display:block;width:100%;max-width:320px;height:auto;margin:8px auto 0}
  .gauge-track,.gauge-fill{fill:none;stroke-width:14;stroke-linecap:round}
  .gauge-track{stroke:var(--raised)}
  .gauge-fill{stroke:var(--success);transition:stroke-dasharray .4s ease}
  .gauge.fair .gauge-fill{stroke:var(--warn)}
  .gauge.weak .gauge-fill{stroke:var(--accent)}
  .gauge-number{font-size:46px;font-weight:700;fill:var(--text);font-variant-numeric:tabular-nums}
  .gauge-sub{font-size:12px;fill:var(--muted)}
  .score-note{color:var(--muted);font-size:12px;line-height:1.6;text-align:center}
  .score-legend{color:var(--subtle);font-size:10px;text-align:center}
  .trend{display:block;width:100%;height:auto}
  .trend-months{display:flex}
  .trend-months span{flex:1;text-align:center;color:var(--muted);font-size:11px;font-weight:500;line-height:16px}
  .moves-list{list-style:none;display:flex;flex-direction:column;gap:10px}
  .moves-list[hidden]{display:none}
  .moves-list li{padding:12px 14px;border-radius:10px;background:var(--raised);font-size:14px;line-height:1.5;overflow-wrap:anywhere}
  .move-points{color:var(--success);font-weight:700;white-space:nowrap}
  /* No-Spend Streak partial (#77): match the side column's panels and drop .card's bottom margin (the stack uses gap) */
  #no-spend-streak{padding:24px;border-radius:16px;margin-bottom:0;min-width:0}
  /* Rent Budget (#317): the disclaimer sits at the card's bottom; the page's a{} reset hides links, so underline the source */
  #rent-budget .rb-source{margin-top:auto;padding-top:4px;overflow-wrap:anywhere}
  #rb-explanation{margin-top:4px;overflow-wrap:anywhere}
  #rb-debt{margin-top:8px;overflow-wrap:anywhere}
  #rent-budget .rb-source a{text-decoration:underline;text-underline-offset:2px}
  #rent-budget .rb-source a:focus-visible{outline:2px solid var(--accent);outline-offset:2px;border-radius:2px}
  @media (max-width:1100px){.health-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.score-row,.next-row{grid-template-columns:minmax(0,1fr)}}
  @media (max-width:600px){.trend-months span{font-size:10px}.wrap{padding:20px 16px}.topbar{padding:8px 16px}.health-grid{grid-template-columns:minmax(0,1fr)}.pillar,.panel{padding:20px}.panel.tall{min-height:240px}}
</style>
<link rel="stylesheet" href="frontend/no-spend-streak.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<!-- Same look as the redesigned Overview (sidebar, sections, type) -->
<link rel="stylesheet" href="frontend/slushie-theme.css">
<link rel="stylesheet" href="frontend/financial-health-visuals.css">
<?php appearance_head(); ?>
</head>
<body>
<div class="shell">

  <aside class="side" id="sidebar">
    <div class="brand"><img class="wordmark" src="frontend/assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="frontend/assets/logo/cup-dark.png" alt="" width="24" height="40"><button type="button" class="menu-close" id="menu-close" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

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

  <div class="main">
    <div class="topbar"><button type="button" class="menu-toggle" id="menu-toggle" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name">Financial Health</span><?php appearance_controls(); ?></div>
    <?php appearance_feedback(); ?>

    <div class="wrap">
      <div class="head">
        <h1>Financial Health</h1>
        <p>One score for how your saving, spending and debt are tracking</p>
      </div>

      <div class="health-page">
        <div class="score-row">
          <section class="card panel tall" id="score-card" aria-labelledby="score-title">
            <h2 id="score-title">Financial Health Score</h2>
            <p class="ef-message state" id="score-loading">Loading…</p>
            <div class="state" id="score-body" hidden>
              <svg class="gauge" id="gauge" viewBox="0 0 200 124" role="img" aria-label="">
                <path class="gauge-track" d="M 20 100 A 80 80 0 0 1 180 100" pathLength="100"/>
                <path class="gauge-fill" id="gauge-fill" d="M 20 100 A 80 80 0 0 1 180 100" pathLength="100" stroke-dasharray="0 100"/>
                <text class="gauge-number" id="gauge-number" x="100" y="92" text-anchor="middle"></text>
                <text class="gauge-sub" id="gauge-sub" x="100" y="114" text-anchor="middle"></text>
              </svg>
              <p class="score-note">Based on your emergency fund, savings rate and debt load.</p>
              <p class="score-legend">Weak 0-39 · Fair 40-69 · Good 70-100</p>
            </div>
            <p class="ef-message state" id="score-empty" hidden>Add your essential expenses to see your score.</p>
            <p class="ef-error state" id="score-error" hidden>Could not load your score.</p>
          </section>
          <section class="card panel tall" id="trend-card" aria-labelledby="trend-title">
            <h2 id="trend-title">Score Over Time</h2>
            <p class="ef-message state" id="trend-loading">Loading…</p>
            <div class="state" id="trend-body" hidden>
              <svg class="trend" id="trend" viewBox="0 0 600 210" role="img" aria-label="Financial health score over the last 9 months"></svg>
              <div class="trend-months" id="trend-months"></div>
              <p class="score-legend" id="trend-caption" style="text-align:left;margin-top:12px"></p>
            </div>
            <p class="ef-message state" id="trend-empty" hidden>Add your essential expenses to see your score history.</p>
            <p class="ef-error state" id="trend-error" hidden>Could not load your score history.</p>
          </section>
        </div>

        <div class="health-grid">
        <section class="card pillar" id="savings-rate" aria-labelledby="sr-title" aria-busy="true">
          <div class="pillar-top"><h2 id="sr-title">Savings Rate</h2></div>
          <p class="ef-message ef-state" id="sr-loading">Loading…</p>
          <div class="ef-state" id="sr-body" hidden>
            <p class="ef-value" id="sr-value"></p>
            <p class="ef-caption">of this month's income saved</p>
          </div>
          <p class="ef-message ef-state" id="sr-empty" hidden>Add your income to see your savings rate.</p>
          <p class="ef-error ef-state" id="sr-error" role="alert" hidden>Could not load your savings rate.</p>
        </section>
        <section class="card pillar" id="emergency-fund" aria-labelledby="ef-title" aria-busy="true">
          <div class="pillar-top">
            <h2 id="ef-title">Emergency Fund</h2>
            <span class="chip" id="ef-chip" hidden></span>
          </div>
          <p class="ef-message ef-state" id="ef-loading">Loading…</p>
          <div class="ef-error" id="ef-error" role="alert" hidden></div>
          <button type="button" class="btn" id="ef-retry" hidden>Try again</button>
          <div class="ef-state" id="ef-months" hidden>
            <p class="ef-value" id="ef-value"></p>
            <p class="ef-caption">of expenses covered</p>
            <div class="ef-track" id="ef-track" role="progressbar" aria-label="Progress toward a 6 month emergency fund" aria-valuemin="0" aria-valuemax="6" style="margin-top:10px">
              <div class="ef-fill" id="ef-fill"></div>
            </div>
          </div>
          <p class="ef-message ef-state" id="ef-empty" hidden>Add your essential expenses to see how long your savings will last.</p>
        </section>
        <section class="card pillar" id="debt-load" aria-labelledby="dl-title" aria-busy="true">
          <div class="pillar-top"><h2 id="dl-title">Debt Load</h2></div>
          <p class="ef-message ef-state" id="dl-loading">Loading…</p>
          <div class="ef-state" id="dl-body" hidden>
            <p class="ef-value" id="dl-value"></p>
            <p class="ef-caption">of your credit limit used</p>
          </div>
          <p class="ef-message ef-state" id="dl-empty" hidden>Add a credit card with a credit limit to see your utilization.</p>
          <p class="ef-error ef-state" id="dl-error" role="alert" hidden>Could not load your debt load.</p>
        </section>
        <section class="card pillar todo" aria-label="Bills on Time">
          <div class="pillar-top"><h2>Bills on Time</h2></div>
          <span class="soon">Not implemented yet</span>
        </section>
        <section class="card pillar" id="spending-stability" aria-labelledby="ss-title" aria-busy="true">
          <div class="pillar-top"><h2 id="ss-title">Spending Stability</h2></div>
          <p class="ef-message ef-state" id="ss-loading">Loading…</p>
          <div class="ef-state" id="ss-body" hidden>
            <p class="ef-value" id="ss-value"></p>
            <p class="ef-caption">out of 100</p>
          </div>
          <p class="ef-message ef-state" id="ss-empty" hidden>Add at least 3 months of spending to see your stability.</p>
          <p class="ef-error ef-state" id="ss-error" role="alert" hidden>Could not load your spending stability.</p>
        </section>
        <section class="card pillar todo" aria-label="Credit Score">
          <div class="pillar-top"><h2>Credit Score</h2></div>
          <span class="soon">Not implemented yet</span>
        </section>
        <section class="card pillar" id="rent-budget" aria-labelledby="rb-title" aria-busy="true">
          <div class="pillar-top"><h2 id="rb-title">Rent Budget</h2></div>
          <p class="ef-message ef-state" id="rb-loading">Loading…</p>
          <div class="ef-state" id="rb-body" hidden>
            <p class="ef-value" id="rb-amount"></p>
            <p class="ef-message" id="rb-explanation"></p>
            <p class="ef-message" id="rb-debt" hidden></p>
          </div>
          <p class="ef-message ef-state" id="rb-empty" hidden></p>
          <p class="ef-error ef-state" id="rb-error" role="alert" hidden>Your rent budget is unavailable right now.</p>
          <p class="ef-caption rb-source">This is general guidance, not personal financial advice. Based on guidance from <a href="https://www.chase.com/personal/banking/education/budgeting-saving/how-much-income-should-go-to-rent" target="_blank" rel="noopener noreferrer">Chase</a>.</p>
        </section>
        </div>

        <div class="next-row">
          <section class="card panel" id="score-moves" aria-labelledby="sm-title" aria-busy="true">
            <h2 id="sm-title">What Will Move Your Score Most</h2>
            <p class="ef-message state" id="sm-loading">Loading…</p>
            <ol class="moves-list state" id="sm-body" hidden></ol>
            <p class="ef-message state" id="sm-empty" hidden></p>
            <p class="ef-error state" id="sm-error" role="alert" hidden>Could not load your score tips.</p>
          </section>
          <div class="side-stack">
            <section class="card panel small" aria-label="Risk Watch">
          <h2>Risk Watch</h2>
          <span class="soon">Not implemented yet</span>
        </section>
<?php require __DIR__ . '/partials/no_spend_streak.php'; ?>
            <section class="card panel small" aria-label="Slushie Says">
          <h2>Slushie Says</h2>
          <span class="soon">Not implemented yet</span>
        </section>
          </div>
        </div>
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
  // The phone bar's "more" button opens the same menu as the top-left menu button.
  document.getElementById('bottom-more').addEventListener('click', function () { menuToggle.click(); });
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


  var USERNAME = <?= json_encode($loginUsername !== '' ? $loginUsername : $username) ?>;
  var API = 'api/months_covered.php?username=' + encodeURIComponent(USERNAME);
  function $(id) { return document.getElementById(id); }

  // Months covered shown to one decimal, e.g. 3.2 (never 3.19 or 3.2000).
  function formatMonths(n) { return (Math.round(n * 10) / 10).toFixed(1); }

  var GOAL_MONTHS = 6;   // a full emergency fund
  var LOW_MONTHS = 3;    // below this the chip reads "Low"

  function setProgress(months) {
    var level = months >= GOAL_MONTHS ? 'good' : (months < LOW_MONTHS ? 'low' : 'building');
    var chip = $('ef-chip');
    chip.textContent = level === 'good' ? 'Strong' : (level === 'low' ? 'Low' : 'Building');
    chip.className = 'chip ' + level;
    chip.hidden = false;
    $('ef-fill').className = 'ef-fill ' + (level === 'building' ? '' : level);
    $('ef-fill').style.width = Math.min(months / GOAL_MONTHS, 1) * 100 + '%';
    $('ef-track').setAttribute('aria-valuenow', String(Math.min(months, GOAL_MONTHS)));
  }

  // ---- Score ----
  // The backend will send the overall score (and score_history) once it exists. Until then the page
  // falls back to the emergency fund alone (6 months = 100).
  function scoreFrom(months) { return Math.round(Math.min(months / GOAL_MONTHS, 1) * 100); }
  function pickScore(j, months) {
    var v = j && j.score !== null && j.score !== undefined ? Number(j.score) : NaN;
    if (isFinite(v) && v >= 0 && v <= 100) return Math.round(v);
    return months === null ? null : scoreFrom(months);
  }
  function scoreLevel(score) { return score >= 70 ? 'good' : (score >= 40 ? 'fair' : 'weak'); }
  var LEVEL_LABEL = {good: 'Good', fair: 'Fair', weak: 'Weak'};

  function showPanel(prefix, which) {
    ['loading', 'body', 'empty', 'error'].forEach(function (name) { $(prefix + '-' + name).hidden = name !== which; });
  }
  function showScore(which) { showPanel('score', which); showPanel('trend', which); }

  function renderGauge(score) {
    var level = scoreLevel(score);
    $('gauge').setAttribute('class', 'gauge ' + level);
    $('gauge').setAttribute('aria-label', 'Financial health score ' + score + ' out of 100, ' + LEVEL_LABEL[level]);
    $('gauge-fill').setAttribute('stroke-dasharray', score + ' 100');
    $('gauge-fill').style.strokeOpacity = score === 0 ? '0' : '1';
    $('gauge-number').textContent = String(score);
    $('gauge-sub').textContent = 'out of 100 · ' + LEVEL_LABEL[level];
  }

  // Last 9 months ending this month. history (optional, from the backend later) is a list of {month: 'YYYY-MM', score}.
  function renderTrend(score, history) {
    var now = new Date(), W = 600, N = 9, keys = [], labels = [];
    for (var i = 0; i < N; i++) {
      var d = new Date(now.getFullYear(), now.getMonth() - (N - 1 - i), 1);
      keys.push(d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2));
      labels.push(d.toLocaleString('en-US', {month: 'short'}));
    }
    var byMonth = {};
    (Array.isArray(history) ? history : []).forEach(function (h) {
      var v = h && Number(h.score);
      if (h && keys.indexOf(h.month) !== -1 && isFinite(v) && v >= 0 && v <= 100) byMonth[h.month] = v;
    });
    byMonth[keys[N - 1]] = score;   // this month always uses the live score

    var x = function (i) { return (i + 0.5) * W / N; };
    var y = function (v) { return 200 - v * 1.9; };
    var pts = [];
    keys.forEach(function (k, i) { if (byMonth[k] !== undefined) pts.push({i: i, v: byMonth[k]}); });

    var svg = '<line x1="0" x2="' + W + '" y1="' + y(70) + '" y2="' + y(70) + '" stroke="var(--subtle)" stroke-dasharray="4 5" stroke-width="1"/>';
    if (pts.length > 1) {
      var line = pts.map(function (p) { return x(p.i).toFixed(1) + ',' + y(p.v).toFixed(1); }).join(' ');
      svg += '<polygon points="' + x(pts[0].i).toFixed(1) + ',200 ' + line + ' ' + x(pts[pts.length - 1].i).toFixed(1) + ',200" fill="var(--success)" fill-opacity=".12"/>';
      svg += '<polyline points="' + line + '" fill="none" stroke="var(--success)" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';
    }
    pts.forEach(function (p, n) {
      var last = n === pts.length - 1;
      svg += '<circle cx="' + x(p.i).toFixed(1) + '" cy="' + y(p.v).toFixed(1) + '" r="' + (last ? 6 : 4) + '" fill="' + (last ? 'var(--accent)' : 'var(--success)') + '"/>';
    });
    $('trend').innerHTML = svg;
    $('trend-months').innerHTML = labels.map(function (l) { return '<span>' + l + '</span>'; }).join('');
    $('trend-caption').textContent = 'Dashed line is the 70 point threshold for Good.' +
      (pts.length === 1 ? ' Your score history builds up month by month.' : '');
  }

  function show(which, errorText) {
    ['ef-loading', 'ef-months', 'ef-empty'].forEach(function (id) { $(id).hidden = id !== which; });
    if (which !== 'ef-months') $('ef-chip').hidden = true;
    $('ef-error').hidden = !errorText;
    $('ef-error').textContent = errorText || '';
    $('ef-retry').hidden = !errorText;
    $('emergency-fund').setAttribute('aria-busy', which === 'ef-loading' ? 'true' : 'false');
  }

  function load() {
    show('ef-loading');
    showScore('loading');
    showExtras('loading');
    var request = fetch(API, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
      .then(function (r) {
        if (!r.ok) throw new Error(r.status === 401 ? 'Please log in again.' : 'Could not load your emergency fund.');
        return r.json();
      });
    // Spending stability and score tips read the same response on their own chain, so a value
    // they cannot show never changes the gauge, the emergency fund or the score history.
    request.then(renderExtras, function () { showExtras('error'); });
    request
      .then(function (j) {
        var m = j && j.months_covered;
        m = (m === null || m === undefined) ? null : Number(m);
        if (m !== null && (!isFinite(m) || m < 0)) throw new Error('Could not load your emergency fund.');

        if (m === null) {
          show('ef-empty');
        } else {
          $('ef-value').textContent = formatMonths(m) + ' mo';
          setProgress(m);
          show('ef-months');
        }

        var score = pickScore(j, m);
        if (score === null) { showScore('empty'); return; }
        renderGauge(score);
        renderTrend(score, j.score_history);
        showScore('body');
      })
      .catch(function (err) {
        show(null, err.message || 'Could not load your emergency fund.');
        showScore('error');
      });
  }

  // ---- Savings rate and Debt load (card #336) ----
  // Each card fetches on its own and only touches its own elements, so a failure or a slow
  // response here never changes the score, the emergency fund or the other card.
  function showPillar(prefix, which) {
    ['loading', 'body', 'empty', 'error'].forEach(function (name) { $(prefix + '-' + name).hidden = name !== which; });
  }

  // GET url, then hand the parsed JSON to render(j), which returns 'body' or 'empty' and
  // throws on a value it cannot show. Any non-200 status, network failure or bad JSON shows the error.
  function loadPillar(prefix, cardId, url, render) {
    showPillar(prefix, 'loading');
    $(cardId).setAttribute('aria-busy', 'true');
    fetch(url, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
      .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(function (j) { showPillar(prefix, render(j)); })
      .catch(function () { showPillar(prefix, 'error'); })
      .then(function () { $(cardId).setAttribute('aria-busy', 'false'); });
  }

  // A number, or a numeric string such as "30.0"; null/undefined mean "no data". Anything else throws.
  function numberOrNull(v) {
    if (v === null || v === undefined) return null;
    if (typeof v !== 'number' && (typeof v !== 'string' || v.trim() === '')) throw new Error('Bad value');
    var n = Number(v);
    if (!isFinite(n)) throw new Error('Bad value');
    return n;
  }

  function loadSavingsRate() {
    loadPillar('sr', 'savings-rate', 'api/savings_rate.php', function (j) {
      if (!j || typeof j !== 'object') throw new Error('Bad response');
      var rate = numberOrNull(j.savings_rate);
      if (rate === null) return 'empty';
      $('sr-value').textContent = Math.round(rate) + '%';
      return 'body';
    });
  }

  function loadDebtLoad() {
    loadPillar('dl', 'debt-load', 'api/credit_utilization.php', function (j) {
      if (!j || typeof j !== 'object') throw new Error('Bad response');
      var used = numberOrNull(j.utilization);
      if (used === null) return 'empty';
      if (used < 0) throw new Error('Bad value');
      $('dl-value').textContent = used.toFixed(1) + '%';
      return 'body';
    });
  }

  // ---- Spending stability and What will move your score most (card #336) ----
  // Both come from the months_covered.php response load() already fetches (card #337 fields).
  // A missing spending_stability shows its empty message (renderMoves has its own rules); a value
  // that cannot be shown shows that card's own error, and never the other card's.
  function showExtras(which) {
    ['ss', 'sm'].forEach(function (prefix) { showPillar(prefix, which); });
    $('spending-stability').setAttribute('aria-busy', which === 'loading' ? 'true' : 'false');
    $('score-moves').setAttribute('aria-busy', which === 'loading' ? 'true' : 'false');
  }

  function renderExtra(prefix, cardId, render, j) {
    var which;
    try { which = render(j); } catch (e) { which = 'error'; }
    showPillar(prefix, which);
    $(cardId).setAttribute('aria-busy', 'false');
  }

  function renderExtras(j) {
    renderExtra('ss', 'spending-stability', renderStability, j);
    renderExtra('sm', 'score-moves', renderMoves, j);
  }

  // spending_stability: a whole number 0-100, or null with fewer than 3 months of spending.
  function renderStability(j) {
    if (!j || typeof j !== 'object') throw new Error('Bad response');
    var v = numberOrNull(j.spending_stability);
    if (v === null) return 'empty';
    if (v < 0 || v > 100) throw new Error('Bad value');
    $('ss-value').textContent = String(Math.round(v));
    return 'body';
  }

  // improvements: [{factor, points, tip}] in the order the API sends (most points first).
  // Checked in order: no score asks for essential expenses; a non-empty list is shown; an empty
  // list with a score of 100 is "maxed out"; anything else (list missing, or empty below 100)
  // throws so the card shows its error. A failed request is handled by load().
  function renderMoves(j) {
    if (!j || typeof j !== 'object') throw new Error('Bad response');
    var score = numberOrNull(j.score);
    if (score === null) {
      $('sm-empty').textContent = 'Add your essential expenses to see what will move your score.';
      return 'empty';
    }
    var list = j.improvements;
    if (!Array.isArray(list)) throw new Error('Missing improvements');
    if (list.length === 0) {
      if (score !== 100) throw new Error('No tips below 100');
      $('sm-empty').textContent = 'Your score is maxed out. Nice work.';
      return 'empty';
    }
    var items = list.map(function (item) {
      var points = item ? numberOrNull(item.points) : null;
      if (!item || typeof item.tip !== 'string' || item.tip.trim() === '' || points === null || points < 0) {
        throw new Error('Bad item');
      }
      points = Math.round(points);
      var li = document.createElement('li');
      var b = document.createElement('b');
      b.className = 'move-points';
      b.textContent = '(+' + points + (points === 1 ? ' point)' : ' points)');
      li.append(item.tip.trim() + ' ', b);
      return li;
    });
    $('sm-body').replaceChildren.apply($('sm-body'), items);
    return 'body';
  }

  $('ef-retry').addEventListener('click', load);
  // All three requests go out together; each card fills in as its own response arrives.
  load();
  loadSavingsRate();
  loadDebtLoad();
})();
</script>
<script type="module" src="frontend/financial-health-visuals.js"></script>
<script type="module" src="frontend/no-spend-streak.js"></script>
<script type="module" src="frontend/rent-budget.js"></script>
<script type="module" src="frontend/avatar.js"></script>
</body>
</html>
