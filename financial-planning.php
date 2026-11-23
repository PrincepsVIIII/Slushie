<?php
/**
 * Slushie - Financial Planning
 * Feature: Investing suggestions frontend.
 *
 * Displays tailored investment suggestions based on available funds pool and user savings goals.
 * Interfaces with GET api/investment_suggestions.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/partials/appearance.php';
require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/auth/session.php';
require_once __DIR__ . '/partials/icons.php';

// Redirect unauthenticated visitors to login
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
} catch (Throwable $ex) {
    error_log('Slushie financial planning page error: ' . $ex->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Financial Planning · Slushie</title>
<style>
  :root{
    --canvas:#101214; --sidebar:#141719; --surface:#191d20; --raised:#22272b;
    --border:#30363a; --text:#f4f5f5; --muted:#a1aaaf; --subtle:#748087;
    --accent:#ff8968; --accent-tint:#35221d; --success:#97cfb3;
    --success-tint:#1e2b26; --warn:#e8b17a; --warn-tint:#2e261d;
    --danger:#ff6b6b; --danger-tint:#331d1d;
  }
  *{box-sizing:border-box;margin:0;padding:0}
  html,body{width:100%;max-width:100%;overflow-x:hidden}
  body{background:var(--canvas);color:var(--text);
       font-family:system-ui,-apple-system,"Segoe UI",sans-serif;font-size:14px;line-height:1.5}
  a{color:inherit;text-decoration:none}
  .shell{display:flex;min-height:100vh;width:100%;max-width:100%;overflow-x:hidden}

  /* ---------------- sidebar ---------------- */
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);
        border-right:1px solid var(--border);display:flex;flex-direction:column;padding:18px 0;
        position:sticky;top:0;height:100vh;overflow-y:auto}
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
  .main{flex:1;min-width:0;display:flex;flex-direction:column;max-width:100%;overflow-x:hidden}
  .topbar{display:flex;align-items:center;justify-content:space-between;gap:12px;
          padding:12px 26px;border-bottom:1px solid var(--border);color:var(--muted)}
  .topbar .page-name{margin-right:auto}
  .topbar .crumb{color:var(--subtle)}
  .topbar .crumb b{color:var(--text);font-weight:500}
  .menu-toggle,.menu-close{display:none;align-items:center;justify-content:center;width:44px;height:44px;
                           padding:0;border:0;background:transparent;color:var(--text);cursor:pointer;flex-shrink:0}
  .menu-toggle svg,.menu-close svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round}
  .menu-close{margin-left:auto}
  .menu-toggle:focus-visible,.menu-close:focus-visible{outline:2px solid var(--accent);outline-offset:2px}

  /* mobile menu drawer */
  .mobile-menu{position:fixed;inset:0;width:100%;max-width:none;height:100dvh;max-height:none;
               margin:0;padding:0;border:0;border-radius:0;background:var(--sidebar);color:var(--text);
               overflow-y:auto;overscroll-behavior:contain}
  .mobile-menu::backdrop{background:var(--sidebar)}
  body:has(.mobile-menu[open]){overflow:hidden}
  .mobile-menu .side{display:flex;position:static;width:100%;height:auto;min-height:100%;
                     overflow-y:visible;padding:calc(20px + env(safe-area-inset-top)) 0 calc(24px + env(safe-area-inset-bottom));border:0}
  .mobile-menu .brand{padding:0 24px 28px;font-size:28px;gap:12px}
  .mobile-menu .cup{width:44px;height:44px;flex:0 0 44px;background:none}
  .mobile-menu .cup::before{content:"🥤";font-size:36px}
  .mobile-menu h6{padding:0 24px;margin-bottom:12px;font-size:12px}
  .mobile-menu .ws{margin:0 24px 28px;padding:14px 16px;font-size:17px}
  .mobile-menu .nav{gap:4px}
  .mobile-menu .nav a,.mobile-menu .nav button{min-height:56px;padding:12px 14px;font-size:17px;gap:16px}
  .mobile-menu .nav a.sub{padding-left:52px}
  .mobile-menu .ic{width:22px;height:22px;flex:0 0 22px;border:0;opacity:1}
  .mobile-menu .foot{padding-top:24px}

  /* ---------------- content layout ---------------- */
  .wrap{padding:26px;max-width:1240px;width:100%;box-sizing:border-box}
  .head{margin-bottom:22px}
  .head h1{font-size:26px;font-weight:600;margin-bottom:4px;color:var(--text)}
  .head p{color:var(--muted);font-size:14px}

  .card{background:var(--surface);border:1px solid var(--border);border-radius:11px;
        padding:18px 20px;margin-bottom:20px;box-sizing:border-box;max-width:100%}
  .card .ch{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px}
  .card .ch h2{font-size:16px;font-weight:600;color:var(--text)}

  .btn{display:inline-block;padding:8px 16px;border-radius:7px;border:1px solid var(--border);
       background:var(--raised);color:var(--text);font-size:13px;cursor:pointer;font-family:inherit;font-weight:500}
  .btn:hover{filter:brightness(1.12)}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#1a0f0a);font-weight:600}
  .btn:focus-visible{outline:2px solid var(--accent);outline-offset:2px}

  /* ---------------- overview grid ---------------- */
  .planning-overview-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;margin-bottom:20px}
  .funds-pool-amount{font-size:30px;font-weight:700;letter-spacing:-.5px;color:var(--text);
                     font-variant-numeric:tabular-nums;margin:10px 0 6px;overflow-wrap:anywhere}
  .funds-pool-caption{font-size:13px;color:var(--muted);line-height:1.4}

  .goals-mini-list{display:flex;flex-direction:column;gap:10px;margin-top:6px}
  .goal-mini-item{background:var(--raised);border:1px solid var(--border);border-radius:8px;
                  padding:11px 13px;box-sizing:border-box;overflow-wrap:anywhere}
  .goal-mini-header{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:4px}
  .goal-mini-name{font-weight:600;font-size:14px;color:var(--text)}
  .goal-status-badge{font-size:11px;font-weight:600;padding:2px 8px;border-radius:999px;white-space:nowrap}
  .goal-status-badge.completed{background:var(--success-tint);color:var(--success);border:1px solid rgba(151,207,179,.25)}
  .goal-status-badge.in-progress{background:var(--warn-tint);color:var(--warn);border:1px solid rgba(232,177,122,.25)}
  .goal-mini-details{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:6px 12px;font-size:12px;color:var(--muted)}
  .goal-saved-text{font-variant-numeric:tabular-nums}
  .goal-target-date{color:var(--subtle)}
  .empty-subtle{color:var(--muted);font-size:13px;font-style:italic}

  /* ---------------- suggestions section ---------------- */
  .investment-suggestions-card{box-sizing:border-box;width:100%;max-width:100%;overflow:hidden}
  .suggestions-list{display:flex;flex-direction:column;gap:14px}
  .suggestion-card{background:var(--raised);border:1px solid var(--border);border-radius:9px;
                   padding:16px 18px;box-sizing:border-box;width:100%;max-width:100%;
                   overflow-wrap:anywhere;word-break:break-word;transition:border-color .15s ease}
  .suggestion-card:hover{border-color:var(--subtle)}
  .suggestion-card-top{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;
                       gap:8px 12px;margin-bottom:8px}
  .suggestion-title,.suggestion-area{font-size:16px;font-weight:600;color:var(--text);margin:0;
                                     overflow-wrap:anywhere;word-break:break-word}

  /* Category Badges / Tags */
  .category-tag,.category-badge{display:inline-flex;align-items:center;font-size:11px;font-weight:700;
                                letter-spacing:.3px;text-transform:uppercase;padding:3px 9px;
                                border-radius:999px;white-space:nowrap;flex-shrink:0}
  .category-growth{background:var(--success-tint);color:var(--success);border:1px solid rgba(151,207,179,.3)}
  .category-retirement{background:var(--accent-tint);color:var(--accent);border:1px solid rgba(255,137,104,.3)}
  .category-capital-preservation{background:var(--warn-tint);color:var(--warn);border:1px solid rgba(232,177,122,.3)}
  .category-guidance{background:var(--surface);color:var(--muted);border:1px solid var(--border)}

  .suggestion-prompt{font-size:14px;line-height:1.55;color:var(--muted);margin:0;
                     overflow-wrap:anywhere;word-break:break-word}

  /* States */
  .state-loading{padding:24px 0;color:var(--muted);font-size:14px}
  .state-error{padding:18px 20px;border-radius:8px;background:var(--danger-tint);
               border:1px solid var(--danger);margin-top:8px;box-sizing:border-box}
  .error-msg{color:var(--danger);font-size:14px;font-weight:500;margin-bottom:12px;overflow-wrap:anywhere}
  .state-empty{text-align:center;padding:36px 16px;color:var(--muted);box-sizing:border-box}
  .empty-icon{font-size:32px;margin-bottom:10px}
  .empty-msg,.empty-prompt{font-size:14px;line-height:1.5;max-width:500px;margin:0 auto;
                           overflow-wrap:anywhere;word-break:break-word;color:var(--muted)}

  .badge{display:inline-flex;align-items:center;font-size:11px;font-weight:600;padding:2px 8px;border-radius:999px}
  .badge-subtle{background:var(--raised);color:var(--subtle);border:1px solid var(--border)}

  /* ---------------- responsive breakpoints ---------------- */
  @media (max-width:980px){
    .shell>.side{display:none}
    .menu-toggle,.mobile-menu .menu-close{display:inline-flex}
    .planning-overview-grid{grid-template-columns:1fr}
  }

  @media (max-width:600px){
    .wrap{padding:16px 12px}
    .card{padding:14px 14px}
    .topbar{padding:8px 14px}
    .head h1{font-size:22px}
    .funds-pool-amount{font-size:24px}
    .suggestion-card{padding:12px 14px}
    .suggestion-title,.suggestion-area{font-size:15px}
    .suggestion-prompt{font-size:13px}
  }
</style>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<!-- Same look as the redesigned Overview (sidebar, sections, type) -->
<link rel="stylesheet" href="frontend/slushie-theme.css">
<link rel="stylesheet" href="frontend/financial-planning-visuals.css">
<?php appearance_head(); ?>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side" id="sidebar">
    <div class="brand">
      <img class="wordmark" src="frontend/assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="frontend/assets/logo/cup-dark.png" alt="" width="24" height="40">
      <button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg>
      </button>
    </div>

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
      <a class="sub on" href="financial-planning.php" aria-current="page">Financial Planning</a>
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
    <div class="topbar">
      <button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
      </button>
      <span class="page-name crumb">Goals / <b>Financial Planning</b></span>
      <?php appearance_controls(); ?>
    </div>
    <?php appearance_feedback(); ?>

    <div class="wrap">
      <div class="head">
        <div>
          <h1>Financial Planning</h1>
          <p>Tailored investment suggestions based on your available funds and savings goals</p>
        </div>
      </div>

      <!-- Overview: Available Funds Pool and Savings Goals -->
      <div class="planning-overview-grid">
        <!-- Available Funds Pool Card -->
        <section class="card funds-pool-card" aria-labelledby="funds-pool-title">
          <div class="ch">
            <h2 id="funds-pool-title">Available Funds Pool</h2>
            <span class="badge badge-subtle">Depository</span>
          </div>
          <div class="funds-pool-amount" id="funds-pool-amount">$0.00</div>
          <p class="funds-pool-caption">Sum of checking and savings accounts available for allocation.</p>
        </section>

        <!-- Savings Goals Overview Card -->
        <section class="card goals-overview-card" aria-labelledby="goals-overview-title">
          <div class="ch">
            <h2 id="goals-overview-title">Savings Goals</h2>
            <span class="badge badge-subtle" id="goals-count">0 goals</span>
          </div>
          <div id="goals-list" class="goals-mini-list">
            <p class="empty-subtle" id="goals-empty">No active savings goals found.</p>
          </div>
        </section>
      </div>

      <!-- Main Investment Suggestions Card -->
      <section class="card investment-suggestions-card" id="investment-suggestions-card" aria-labelledby="suggestions-title">
        <div class="ch">
          <h2 id="suggestions-title">Investment Suggestions</h2>
        </div>

        <!-- Loading State -->
        <div id="suggestions-loading" class="state-loading">
          <p>Loading investment suggestions…</p>
        </div>

        <!-- Error State with Retry Button -->
        <div id="suggestions-error" class="state-error" hidden>
          <p class="error-msg">Could not load investment suggestions right now.</p>
          <button type="button" class="btn" id="suggestions-retry">Try again</button>
        </div>

        <!-- Empty State / Onboarding Guidance -->
        <div id="suggestions-empty" class="state-empty" hidden>
          <div class="empty-icon" aria-hidden="true">💡</div>
          <p class="empty-msg empty-prompt">Set a savings goal and add funds to your accounts to receive tailored investment suggestions.</p>
        </div>

        <!-- Rendered Suggestions List -->
        <div id="suggestions-list" class="suggestions-list" hidden></div>
      </section>
    </div>
  </div>
</div>

<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a href="transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a href="budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a class="on" href="goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="mobile-menu" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>
<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>

<script>
(function () {
  'use strict';

  // Format currency helper
  function formatMoney(amount) {
    const num = Number(amount) || 0;
    return '$' + num.toLocaleString('en-US', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
  }

  function escapeHtml(str) {
    if (str == null) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  // Mobile menu drawer
  const menu = document.getElementById('mobile-menu');
  const menuToggle = document.getElementById('menu-toggle');
  const sidebar = document.getElementById('sidebar');
  const menuClose = document.getElementById('menu-close');

  if (menu && menuToggle && sidebar) {
    menuToggle.addEventListener('click', function () {
      if (menu.open) return;
      menu.append(sidebar);
      menu.showModal();
      menuToggle.setAttribute('aria-expanded', 'true');
      if (menuClose) menuClose.focus();
    });

    // The phone bar's "more" button opens the same menu as the top-left menu button.
    const bottomMore = document.getElementById('bottom-more');
    if (bottomMore) bottomMore.addEventListener('click', function () { menuToggle.click(); });

    if (menuClose) {
      menuClose.addEventListener('click', function () {
        menu.close();
      });
    }

    menu.addEventListener('close', function () {
      document.querySelector('.shell').prepend(sidebar);
      menuToggle.setAttribute('aria-expanded', 'false');
      menuToggle.focus();
    });
  }

  function renderGoals(goals) {
    const list = document.getElementById('goals-list');
    const countEl = document.getElementById('goals-count');
    if (!list) return;

    if (!goals || goals.length === 0) {
      if (countEl) countEl.textContent = '0 goals';
      list.innerHTML = '<p class="empty-subtle" id="goals-empty">No active savings goals found.</p>';
      return;
    }

    if (countEl) countEl.textContent = goals.length === 1 ? '1 goal' : `${goals.length} goals`;
    list.innerHTML = '';

    goals.forEach(goal => {
      const item = document.createElement('div');
      item.className = 'goal-mini-item';

      const isCompleted = Boolean(
        goal.isCompleted ||
        goal.completedOn ||
        (Number(goal.targetAmount) > 0 && Number(goal.savedAmount) >= Number(goal.targetAmount))
      );

      let targetDateText = '';
      if (goal.targetDate) {
        const parts = String(goal.targetDate).split('-');
        if (parts.length >= 3) {
          const target = new Date(goal.targetDate + 'T00:00:00');
          const now = new Date();
          const diffYears = Math.round((target.getTime() - now.getTime()) / (1000 * 60 * 60 * 24 * 365.25));
          if (diffYears > 0) {
            targetDateText = `Target date: ${diffYears} years out (${goal.targetDate})`;
          } else {
            targetDateText = `Target date: ${goal.targetDate}`;
          }
        } else {
          targetDateText = `Target date: ${goal.targetDate}`;
        }
      }

      const savedFormatted = formatMoney(goal.savedAmount || 0);
      const targetFormatted = formatMoney(goal.targetAmount || 0);

      item.innerHTML = `
        <div class="goal-mini-header">
          <span class="goal-mini-name">${escapeHtml(goal.name || 'Goal')}</span>
          ${isCompleted ? '<span class="goal-status-badge completed">Completed</span>' : '<span class="goal-status-badge in-progress">In progress</span>'}
        </div>
        <div class="goal-mini-details">
          <span class="goal-saved-text">${savedFormatted} saved${Number(goal.targetAmount) > 0 ? ' of ' + targetFormatted : ''}</span>
          ${targetDateText ? `<span class="goal-target-date">${escapeHtml(targetDateText)}</span>` : ''}
        </div>
      `;
      list.appendChild(item);
    });
  }

  function renderSuggestions(suggestions, container) {
    container.innerHTML = '';
    suggestions.forEach(item => {
      if (item.category === 'Guidance') return;

      const card = document.createElement('article');
      card.className = 'suggestion-card';
      if (item.id) card.setAttribute('data-id', item.id);

      const topDiv = document.createElement('div');
      topDiv.className = 'suggestion-card-top';

      const title = document.createElement('h3');
      title.className = 'suggestion-title suggestion-area';
      title.textContent = item.area || 'Investment Suggestion';

      const tag = document.createElement('span');
      const catClass = (item.category || '').toLowerCase().replace(/[^a-z0-9]+/g, '-');
      tag.className = `category-tag category-badge category-${catClass}`;
      tag.textContent = item.category || 'Investment';

      topDiv.appendChild(title);
      topDiv.appendChild(tag);

      const prompt = document.createElement('p');
      prompt.className = 'suggestion-prompt';
      prompt.textContent = item.prompt || '';

      card.appendChild(topDiv);
      card.appendChild(prompt);
      container.appendChild(card);
    });
  }

  async function loadSuggestions() {
    const loading = document.getElementById('suggestions-loading');
    const error = document.getElementById('suggestions-error');
    const empty = document.getElementById('suggestions-empty');
    const list = document.getElementById('suggestions-list');
    const fundsPoolEl = document.getElementById('funds-pool-amount');

    loading.hidden = false;
    error.hidden = true;
    empty.hidden = true;
    list.hidden = true;

    try {
      const res = await fetch('api/investment_suggestions.php', {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json'
        }
      });

      if (!res.ok) {
        throw new Error('HTTP ' + res.status);
      }

      const data = await res.json();
      loading.hidden = true;

      // Available funds pool
      const fundsPool = Number(data.fundsPool || 0);
      if (fundsPoolEl) {
        fundsPoolEl.textContent = formatMoney(fundsPool);
      }

      // Goals
      const goals = Array.isArray(data.goals) ? data.goals : [];
      renderGoals(goals);

      // Suggestions
      const suggestions = Array.isArray(data.suggestions) ? data.suggestions : [];
      const isGuidanceOnly = suggestions.length === 1 && suggestions[0].category === 'Guidance';
      const isEmpty = suggestions.length === 0 || isGuidanceOnly || (goals.length === 0 && fundsPool <= 0);

      if (isEmpty) {
        empty.hidden = false;
        list.hidden = true;
        list.innerHTML = '';
        const emptyMsg = empty.querySelector('.empty-msg');
        if (emptyMsg) {
          emptyMsg.textContent = 'Set a savings goal and add funds to your accounts to receive tailored investment suggestions.';
        }
      } else {
        empty.hidden = true;
        list.hidden = false;
        renderSuggestions(suggestions, list);
      }
    } catch (err) {
      loading.hidden = true;
      error.hidden = false;
      empty.hidden = true;
      list.hidden = true;
    }
  }

  const retryBtn = document.getElementById('suggestions-retry');
  if (retryBtn) {
    retryBtn.addEventListener('click', function () {
      loadSuggestions();
    });
  }

  loadSuggestions();
})();
</script>
<script type="module" src="frontend/financial-planning-visuals.js"></script>
<script type="module" src="frontend/avatar.js"></script>
</body>
</html>
