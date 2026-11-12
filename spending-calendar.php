<?php
declare(strict_types=1);

require_once __DIR__ . '/backend/auth/session.php';
require_once __DIR__ . '/partials/icons.php';

// Match the other root pages: auth_base_path() does not recognize this page.
if (auth_user_id() === null) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    header('Location: ' . (getenv('SLUSHIE_LOGIN_PATH') ?: $base . '/frontend/login.php'), true, 303);
    exit;
}
$userId = auth_require_login();

require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/money.php';
$moneyContext = null;
$username = 'there';
try {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $username = (string) ($stmt->fetchColumn() ?: 'there');
    $moneyContext = money_context($pdo, $userId);
} catch (Throwable $error) {
    error_log('Slushie calendar account error: ' . $error->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Spending Calendar · Slushie</title>
  <link rel="stylesheet" href="frontend/spending-calendar.css">
  <link rel="stylesheet" href="frontend/theme.css">
  <script>
  (function(){try{var t=localStorage.getItem('slushie_theme');if(t&&t!=='slushie'){document.documentElement.setAttribute('data-theme',t);var p={berry:['#b784f7','#2c1a3f'],mint:['#34d399','#142e23'],ocean:['#38bdf8','#142838']}[t];if(p){document.documentElement.style.setProperty('--accent',p[0]);document.documentElement.style.setProperty('--accent-tint',p[1]);}}}catch(e){}})();
  </script>
</head>
<body class="spending-calendar-page" data-spending-calendar-page>
<div class="shell">
  <aside class="side" id="sidebar">
    <div class="brand">
      <span class="cup" aria-hidden="true"></span>slushie
      <button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg>
      </button>
    </div>
    <h6>Workspace</h6>
    <div class="ws"><span>Personal</span><span aria-hidden="true">&#9662;</span></div>
    <h6>Your money</h6>
    <nav class="nav" aria-label="Main navigation">
      <a href="overview.php"><?= slushie_icon('overview') ?>Overview</a>
      <a href="accounts.php"><?= slushie_icon('accounts') ?>Accounts</a>
      <a href="transactions.php"><?= slushie_icon('transactions') ?>Transactions</a>
      <a href="budgets.php"><?= slushie_icon('budgets') ?>Budgets</a>
      <a class="on" href="spending-calendar.php" aria-current="page"><?= slushie_icon('calendar') ?>Spending Calendar</a>
      <a href="spending-analytics.php"><?= slushie_icon('analytics') ?>Spending Analytics</a>
      <a href="financial-health.php"><?= slushie_icon('health') ?>Financial Health</a>
      <a href="goals.php"><?= slushie_icon('goals') ?>Goals</a>
      <a class="sub" href="financial-planning.php">Financial Planning</a>
      <a class="sub" href="wish-list.php">Wish List</a>
      <a href="subscriptions.php"><?= slushie_icon('subscriptions') ?>Subscriptions</a>
    </nav>
    <div class="foot">
      <nav class="nav" aria-label="Account navigation">
        <a href="frontend/settings.php"><?= slushie_icon('settings') ?>Settings</a>
        <a href="help.php"><?= slushie_icon('help') ?>Help &amp; support</a>
      </nav>
      <a class="who" href="frontend/profile.php">
        <span class="av"><?= htmlspecialchars(strtoupper(substr($username, 0, 2)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        <div>
          <?= htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
          <small>Personal account</small>
        </div>
      </a>
      <form class="nav logout-form" method="post" action="api/logout.php">
        <button type="submit"><?= slushie_icon('logout') ?>Log out</button>
      </form>
    </div>
  </aside>

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
      </button>
      <span>Spending Calendar</span><a href="frontend/not_found.php" id="theme-toggle" class="theme-toggle" aria-label="Theme" title="Theme" aria-haspopup="dialog" aria-expanded="false" style="color:inherit;text-decoration:none;display:inline-flex;align-items:center;min-height:44px;padding:0 8px;margin-left:auto">&#9788;</a>
    </div>
    <main class="wrap">
      <header class="page-head">
        <h1>Spending Calendar</h1>
        <p>See your spending by day.</p>
      </header>
      <noscript><p>Enable JavaScript to view the calendar and select a date.</p></noscript>
      <div class="calendar-data-state" id="calendar-data-state">
        <p id="calendar-data-message" role="status">Loading your spending&hellip;</p>
        <button id="calendar-retry" type="button" hidden>Retry</button>
        <a id="calendar-login" href="frontend/login.php" hidden>Log in</a>
      </div>
      <div class="calendar-data-state" id="calendar-budget-state">
        <p id="calendar-budget-message" role="status">Loading budget colors&hellip;</p>
        <button id="calendar-budget-retry" type="button" hidden>Retry</button>
        <a id="calendar-budget-login" href="frontend/login.php" hidden>Log in</a>
      </div>
      <div class="calendar-layout">
        <section class="calendar-card" aria-labelledby="calendar-month">
          <div class="calendar-heading">
            <h2 id="calendar-month" aria-live="polite" aria-atomic="true">Calendar</h2>
            <div class="calendar-navigation" role="group" aria-label="Calendar month">
              <button id="calendar-previous" type="button" aria-label="Previous month" disabled><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m15 6-6 6 6 6"/></svg></button>
              <button id="calendar-next" type="button" aria-label="Next month" disabled><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg></button>
            </div>
          </div>
          <div class="calendar-weekdays" aria-hidden="true">
            <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
          </div>
          <div class="calendar-days" id="calendar-days" role="group" aria-label="Calendar dates"></div>
          <div class="calendar-legend">
            <span class="calendar-legend-item"><span class="calendar-today-key" aria-hidden="true"></span>Today</span>
            <span class="calendar-legend-item"><span class="calendar-bills-key" aria-hidden="true"></span>Bills due</span>
            <span class="calendar-legend-item"><span class="calendar-budget-over-key" aria-hidden="true"></span>Over-budget spending</span>
            <span class="calendar-totals-note">Daily totals include purchases only.</span>
          </div>
        </section>
        <section class="day-details" aria-labelledby="day-details-heading">
          <h2 id="day-details-heading">Day Details</h2>
          <p class="day-details-date" aria-live="polite" aria-atomic="true"><time id="calendar-selected-date"></time></p>
          <div id="day-details-content">
            <div id="calendar-transactions"></div>
            <section aria-labelledby="calendar-budget-heading">
              <h3 id="calendar-budget-heading">Budgets exceeded</h3>
              <div id="calendar-budget-content"></div>
            </section>
            <section class="calendar-bills-section" aria-labelledby="calendar-bills-heading">
              <h3 id="calendar-bills-heading">Bills due</h3>
              <div class="calendar-data-state" id="calendar-bills-state">
                <p id="calendar-bills-message" role="status">Loading bills&hellip;</p>
                <button id="calendar-bills-retry" type="button" hidden>Retry</button>
                <a id="calendar-bills-login" href="frontend/login.php" hidden>Log in</a>
              </div>
              <div id="calendar-bills-content"></div>
            </section>
          </div>
        </section>
      </div>
    </main>
  </div>
</div>
<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>
<?php require __DIR__ . '/partials/money.php'; ?>
<script type="module" src="frontend/spending-calendar.js"></script>
<script type="module" src="frontend/theme.js"></script>
<script type="module" src="frontend/avatar.js"></script>
</body>
</html>
