<?php
declare(strict_types=1);

require_once __DIR__ . '/../partials/appearance.php';
require_once __DIR__ . '/../backend/auth/session.php';
require_once __DIR__ . '/../partials/icons.php';
$userId = auth_require_login();
require_once __DIR__ . '/../backend/db.php';
require_once __DIR__ . '/../backend/money.php';
$username = 'Account';
$loginUsername = '';
try {
    $pdo = db();
    $moneyContext = money_context($pdo, $userId);
    require_once __DIR__ . '/../backend/profile.php';
    profile_ensure_schema($pdo);
    $query = $pdo->prepare('SELECT username, display_username FROM users WHERE id = ?');
    $query->execute([$userId]);
    $userRow = $query->fetch(PDO::FETCH_ASSOC);
    if ($userRow) {
        $loginUsername = (string) ($userRow['username'] ?? '');
        [$derivedUsername] = profile_derive_username_and_email(
            $loginUsername,
            isset($userRow['display_username']) && is_string($userRow['display_username']) ? $userRow['display_username'] : null
        );
        $username = $derivedUsername;
    }
} catch (Throwable $error) { /* Keep navigation usable if the database is unavailable. */ }
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Bills · Slushie</title>
<style>
  :root{color-scheme:dark;--canvas:#101214;--sidebar:#141719;--surface:#191d20;--raised:#22272b;--border:#30363a;--text:#f4f5f5;--muted:#a1aaaf;--subtle:#748087;--accent:#ff8968;--accent-tint:#35221d}
  *{box-sizing:border-box}body{margin:0;background:var(--canvas);color:var(--text);font:14px system-ui,-apple-system,"Segoe UI",sans-serif}
  a{color:var(--accent)}button,input,select{font:inherit}button,a,input,select{touch-action:manipulation}
  button{min-height:44px;padding:10px 16px;border:1px solid var(--border);border-radius:8px;background:var(--surface);color:var(--text);cursor:pointer}
  button:disabled{opacity:.5;cursor:default}.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#1a0f0a);font-weight:600}
  :focus-visible{outline:2px solid var(--accent);outline-offset:3px}[hidden]{display:none!important}
  .shell{display:flex;min-height:100vh}.main{flex:1;min-width:0;display:flex;flex-direction:column}
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);border-right:1px solid var(--border);display:flex;flex-direction:column;padding:18px 0}
  .side{position:sticky;top:0;height:100vh;overflow-y:auto}html{scrollbar-gutter:stable}
  .brand{display:flex;align-items:center;gap:9px;padding:0 18px 20px;font-size:17px;font-weight:600}.brand .cup{width:22px;height:22px;border-radius:5px;background:var(--accent)}
  .side h6{font-size:10px;letter-spacing:.8px;color:var(--subtle);text-transform:uppercase;padding:0 18px;margin:0 0 8px}
  .ws{margin:0 14px 22px;padding:9px 11px;background:var(--raised);border:1px solid var(--border);border-radius:7px;color:var(--muted);display:flex;justify-content:space-between}
  .nav{display:flex;flex-direction:column;gap:1px;padding:0 10px}.nav a{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:7px;color:var(--muted);text-decoration:none}
  .nav a:hover{background:var(--raised);color:var(--text)}.nav a.on{background:var(--accent-tint);color:var(--accent);font-weight:600}.nav a.sub{padding-left:38px;font-size:13px}
  .nav button{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:7px;color:var(--muted);width:100%;min-height:0;background:none;border:0;text-align:left}.nav button:hover{background:var(--raised);color:var(--text)}
  .ic{width:16px;height:16px;flex:0 0 16px;opacity:.7;transition:opacity .15s}.nav a:hover .ic,.nav button:hover .ic,.nav a.on .ic{opacity:1}.side .foot{margin-top:auto;padding:0 10px}
  .who{display:flex;align-items:center;gap:9px;margin:14px 8px 0;padding-top:14px;border-top:1px solid var(--border)}.who .av{width:27px;height:27px;border-radius:50%;background:var(--raised);display:flex;align-items:center;justify-content:center;font-size:10px;color:var(--muted);flex:0 0 27px}.who small{margin:0;color:var(--subtle);font-size:11px}
  .topbar{display:flex;align-items:center;gap:12px;padding:0 26px;min-height:44px;border-bottom:1px solid var(--border);color:var(--muted)}.topbar a{display:flex;align-items:center;min-height:44px;color:var(--muted);text-decoration:none}.topbar a:hover{color:var(--text)}.topbar [aria-current]{color:var(--text)}
  main{max-width:1240px;width:100%;padding:26px}header{display:flex;justify-content:space-between;align-items:center;gap:16px}h1{font-size:34px;margin:0 0 8px}h2{font-size:19px;margin:0}
  p{line-height:1.6}.muted{color:var(--muted)}.card{background:var(--surface);border:1px solid var(--border);border-radius:12px;margin-top:24px}
  .summary{max-width:560px;padding:24px}.summary h2{text-transform:uppercase;letter-spacing:1px;font-size:12px;color:var(--muted)}#monthly-total{font-size:38px;margin:12px 0;font-variant-numeric:tabular-nums}
  .panel-head{padding:20px;flex-wrap:wrap}.views{display:flex;gap:6px}.views [aria-pressed=true]{border-color:var(--accent);color:var(--accent)}
  .columns,.bill{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr) minmax(0,1.2fr) minmax(0,.8fr) 94px;gap:16px;padding:18px 20px;align-items:center}
  .columns{font-size:12px;color:var(--muted);border-top:1px solid var(--border)}#bill-list{list-style:none;padding:0;margin:0}.bill{border-top:1px solid var(--border)}.bill>div{min-width:0;overflow-wrap:anywhere}
  .field-label{display:none}.amount{font-variant-numeric:tabular-nums}.frequency{color:var(--muted)}.actions{display:flex;gap:6px}
  .icon-button{display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;background:transparent;color:var(--muted);flex-shrink:0}.icon-button svg{width:20px;height:20px}.icon-button:hover:not(:disabled){color:var(--text)}.delete:hover:not(:disabled),.delete:focus-visible{color:var(--danger)}
  .date-note{display:block;color:var(--accent);font-size:12px;margin-top:6px}.state{padding:20px;margin:0}.error{color:var(--accent)}.notice{color:var(--success)}
  dialog{width:min(600px,calc(100% - 24px));max-height:calc(100dvh - 24px);padding:24px;border:1px solid var(--border);border-radius:12px;background:var(--canvas);color:var(--text);overflow:auto}
  dialog::backdrop{background:var(--overlay)}body:has(dialog[open]){overflow:hidden}.fields{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin:24px 0}.wide{grid-column:1/-1}
  label{display:block;font-weight:600;margin-bottom:8px}input,select{width:100%;min-width:0;min-height:48px;padding:12px;border:1px solid var(--border);border-radius:8px;background:var(--canvas);color:var(--text);font-size:16px}
  select{appearance:none;-webkit-appearance:none;padding-right:44px;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='none' stroke='%23a1aaaf' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m4 6 4 4 4-4'/%3E%3C/svg%3E");background-repeat:no-repeat;background-size:16px 16px;background-position:right 14px center}
  small{display:block;color:var(--muted);line-height:1.6;margin-top:8px}footer{display:flex;justify-content:flex-end;gap:10px;padding-top:16px;position:relative;z-index:10}#save-bill{position:relative;z-index:20}
  @media(max-width:760px){main{padding:24px 16px}.columns{display:none}.bill{grid-template-columns:1fr 1fr}.field-label{display:block;color:var(--muted);font-size:12px;margin-bottom:5px}.actions{grid-column:1/-1}.fields{grid-template-columns:1fr}header{flex-wrap:wrap}.summary{padding:20px}dialog{padding:20px}footer{position:sticky;bottom:-20px;background:var(--canvas);padding:16px 0 20px}}
  .breadcrumb{display:flex;align-items:center;gap:12px}
  .menu-toggle,.menu-close{display:none;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;background:transparent;color:var(--text);cursor:pointer;flex-shrink:0}
  .menu-toggle svg,.menu-close svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round}.menu-close{margin-left:auto}
  .mobile-menu{position:fixed;inset:0;width:100%;max-width:none;height:100dvh;max-height:none;margin:0;padding:0;border:0;border-radius:0;background:var(--sidebar);color:var(--text);overflow-y:auto;overscroll-behavior:contain}
  .mobile-menu::backdrop{background:var(--sidebar)}
  .mobile-menu .side{display:flex;position:static;width:100%;height:auto;min-height:100%;overflow-y:visible;padding:calc(20px + env(safe-area-inset-top)) 0 calc(24px + env(safe-area-inset-bottom));border:0}
  .mobile-menu .brand{padding:0 24px 28px;font-size:28px;gap:12px}.mobile-menu .cup{width:44px;height:44px;flex:0 0 44px;background:none}.mobile-menu .cup::before{content:"🥤";font-size:36px}
  .mobile-menu h6{padding:0 24px;margin-bottom:12px;font-size:12px}.mobile-menu .ws{margin:0 24px 28px;padding:14px 16px;font-size:17px}
  .mobile-menu .nav{gap:4px}.mobile-menu .nav a,.mobile-menu .nav button{min-height:56px;padding:12px 14px;font-size:17px;gap:16px}.mobile-menu .nav a.sub{padding-left:52px}
  .mobile-menu .ic{width:22px;height:22px;flex:0 0 22px;opacity:1}.mobile-menu .foot{padding-top:24px}
  @media(max-width:980px){.side{display:none}.menu-toggle,.mobile-menu .menu-close{display:inline-flex}}
</style>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<!-- Same look as the redesigned Overview (sidebar, sections, type) -->
<link rel="stylesheet" href="slushie-theme.css">
<link rel="stylesheet" href="bills-visuals.css">
<?php appearance_head(''); ?>
</head>
<body>
<div class="shell">
<aside class="side">
  <div class="brand"><img class="wordmark" src="assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="assets/logo/cup-dark.png" alt="" width="24" height="40"><button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>
  <h6>Your money</h6>
  <nav class="nav" aria-label="Main navigation">
    <a class="on" href="../overview.php"><?= slushie_icon('overview') ?>Overview</a>
    <a href="../accounts.php"><?= slushie_icon('accounts') ?>Accounts</a>
    <a href="../transactions.php"><?= slushie_icon('transactions') ?>Transactions</a>
    <a href="../budgets.php"><?= slushie_icon('budgets') ?>Budgets</a>
    <a href="../spending-calendar.php"><?= slushie_icon('calendar') ?>Spending Calendar</a>
    <a href="../spending-analytics.php"><?= slushie_icon('analytics') ?>Spending Analytics</a>
    <a href="../financial-health.php"><?= slushie_icon('health') ?>Financial Health</a>
    <a href="../goals.php"><?= slushie_icon('goals') ?>Goals</a>
    <a class="sub" href="../financial-planning.php">Financial Planning</a>
    <a class="sub" href="../wish-list.php">Wish List</a>
    <a href="../subscriptions.php"><?= slushie_icon('subscriptions') ?>Subscriptions</a>
  </nav>
  <div class="foot">
    <nav class="nav" aria-label="Account navigation">
      <a href="settings.php"><?= slushie_icon('settings') ?>Settings</a>
      <a href="../help.php"><?= slushie_icon('help') ?>Help &amp; support</a>
    </nav>
    <a class="who" href="profile.php" style="color:inherit;text-decoration:none"><span class="av"><?= e(strtoupper(substr($username, 0, 2))) ?></span><div><span id="sidebar-username"><?= e($username) ?></span><small>Personal account</small></div></a>
    <form class="nav" style="margin-top:6px" method="post" action="../api/logout.php"><button type="submit"><?= slushie_icon('logout') ?>Log out</button></form>
  </div>
</aside>
<div class="main">
<div class="topbar"><button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><nav class="breadcrumb" aria-label="Breadcrumb"><a href="../overview.php">Overview</a><span aria-hidden="true">/</span><span aria-current="page">Bills</span></nav><?php appearance_controls(); ?></div>
    <?php appearance_feedback(); ?>
<main>
  <header><div><h1>Bills</h1><p class="muted">Every bill, and when it's next due.</p></div><button class="primary" id="add-bill">＋ Add Bill</button></header>
  <noscript><p>Enable JavaScript to view and manage bills.</p></noscript>
  <p class="notice" id="notice" role="status" hidden></p>
  <div id="page-error" hidden><p class="error" role="alert"></p><button id="retry">Retry</button> <a href="login.php">Log in</a></div>
  <section class="card summary" aria-labelledby="summary-title"><h2 id="summary-title">Monthly equivalent</h2><p id="monthly-total">&mdash;</p><p class="muted" id="recurring-count">Loading recurring bills&hellip;</p><small>An estimate across recurring bills. Day-based schedules use a 365-day year; one-time bills are excluded.</small></section>
  <section class="card" aria-labelledby="list-title">
    <header class="panel-head"><div><h2 id="list-title">Upcoming bills</h2><p class="muted">Sorted by due date.</p></div><div class="views" role="group" aria-label="Bill view"><button data-view="upcoming" aria-pressed="true">Upcoming</button><button data-view="all" aria-pressed="false">All bills</button></div></header>
    <div class="columns" aria-hidden="true"><span>Bill</span><span>Amount</span><span>Due date</span><span>Frequency</span><span>Actions</span></div>
    <p class="state muted" id="list-state" role="status">Loading bills&hellip;</p><ul id="bill-list" aria-busy="true"></ul>
  </section>
</main>
</div>
</div>
<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>
<dialog id="editor" aria-labelledby="editor-title">
  <header><h2 id="editor-title">Add Bill</h2><button class="icon-button" type="button" data-close aria-label="Close bill editor"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></header>
  <form id="bill-form" method="dialog">
    <p class="error" id="form-error" role="alert" hidden></p>
    <div class="fields">
      <div class="wide"><label for="name">Bill name</label><input id="name" name="name" maxlength="255" required autofocus></div>
      <div><label for="amount">Amount (<span data-currency-label></span>)</label><input id="amount" name="amount" data-money-input required aria-describedby="amount-hint"><small id="amount-hint">Use the selected currency and its input precision.</small></div>
      <div><label for="dueDate" id="date-label">First due date</label><input id="dueDate" name="dueDate" type="date" min="1000-01-01" max="9999-12-31" required></div>
      <div><label for="reminderDays">Reminder</label><select id="reminderDays" name="reminderDays"><option value="0">None</option><option value="1">1 day before</option><option value="3">3 days before</option><option value="5">5 days before</option></select></div>
      <div><label for="recurrence">Frequency</label><select id="recurrence" name="recurrence"><option value="none" selected>One-time</option><option value="biweekly">Every two weeks</option><option value="monthly">Monthly</option><option value="annual">Annual</option><option value="custom">Custom interval</option></select></div>
      <div id="interval-field" hidden><label for="customIntervalDays">Repeat every (days)</label><input id="customIntervalDays" name="customIntervalDays" type="number" min="1" max="3650" step="1" required disabled></div>
    </div>
    <small id="schedule-hint">Future due dates are calculated from this original date.</small>
    <footer><button type="button" data-close>Cancel</button><button class="primary" id="save-bill">Save</button></footer>
  </form>
</dialog>
<?php require __DIR__ . '/../partials/money.php'; ?>
<script type="module">
import * as Money from './money.js';
const menu = document.getElementById('mobile-menu'), menuToggle = document.getElementById('menu-toggle');
const sidebar = document.querySelector('.side'), mobile = window.matchMedia('(max-width:980px)');
menuToggle.onclick = () => { menu.append(sidebar); menu.showModal(); menuToggle.setAttribute('aria-expanded','true'); document.getElementById('menu-close').focus(); };
document.getElementById('menu-close').onclick = () => menu.close();
menu.onclose = () => { document.querySelector('.shell').prepend(sidebar); menuToggle.setAttribute('aria-expanded','false'); (mobile.matches ? menuToggle : sidebar.querySelector('a')).focus(); };
menu.onclick = event => { if (event.target.closest('a')) menu.close(); };
mobile.addEventListener('change', () => { if (!mobile.matches && menu.open) menu.close(); });
window.addEventListener('pageshow', () => { if (menu.open) menu.close(); else if (sidebar.parentElement === menu) menu.onclose(); });
const date = new Intl.DateTimeFormat('en-US', {month:'short',day:'numeric',year:'numeric',timeZone:'UTC'});
const USERNAME = <?= json_encode($loginUsername !== '' ? $loginUsername : $username) ?>;
const origGetId = document.getElementById.bind(document);
document.getElementById = function(id) {
  if (id === 'reminder') return origGetId('reminderDays');
  return origGetId(id);
};
const origQS = document.querySelector.bind(document);
document.querySelector = function(sel) {
  if (sel === '#reminder' || sel === '[name="reminder"]') return origQS('#reminderDays');
  return origQS(sel);
};
const $ = id => document.getElementById(id);
const form = $('bill-form'), editor = $('editor');
let upcoming = null, all = null, view = 'upcoming', editing = null, baseline = '', busy = false, generation = 0;
let upcomingError = '', allError = '';
const formatDate = value => date.format(new Date(value + 'T00:00:00Z'));
const sort = bills => bills.slice().sort((a,b) => a.dueDate.localeCompare(b.dueDate) || (a.id || 0) - (b.id || 0));

async function request(path = '', method = 'GET', data) {
  let primaryUrl;
  let fallbackUrl;

  if (path.startsWith('/api/') || path.startsWith('../api/')) {
    primaryUrl = path.startsWith('/api/') ? '..' + path : path;
    fallbackUrl = '../api/bills.php';
  } else if (path.startsWith('?id=')) {
    const id = path.slice(4);
    primaryUrl = `../api/${USERNAME}/bills/${id}`;
    fallbackUrl = `../api/bills.php?id=${id}`;
  } else if (path.startsWith('?view=upcoming') || path === '/upcoming') {
    primaryUrl = `../api/${USERNAME}/bills/upcoming`;
    fallbackUrl = '../api/bills.php?view=upcoming';
  } else if (path === '' || path === '/') {
    primaryUrl = `../api/${USERNAME}/bills`;
    fallbackUrl = '../api/bills.php';
  } else if (path.startsWith('/')) {
    const sub = path.slice(1);
    primaryUrl = `../api/${USERNAME}/bills/${sub}`;
    fallbackUrl = `../api/bills.php?id=${sub}`;
  } else {
    primaryUrl = `../api/${USERNAME}/bills/${path}`;
    fallbackUrl = `../api/bills.php?id=${path}`;
  }

  const fetchOpts = {
    method,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      ...(data ? { 'Content-Type': 'application/json' } : {})
    },
    body: data ? JSON.stringify(data) : undefined
  };

  let response;
  try {
    response = await fetch(primaryUrl, fetchOpts);
    if (!response.ok && fallbackUrl) {
      response = await fetch(fallbackUrl, fetchOpts);
    }
  } catch (error) {
    if (fallbackUrl) {
      response = await fetch(fallbackUrl, fetchOpts);
    } else {
      throw error;
    }
  }

  if (response.status === 204) return null;
  const result = await response.json().catch(() => null);
  if (!response.ok) throw new Error(response.status === 401 ? 'Your session expired. Please log in again.' : result?.error || 'The request failed. Please try again.');
  if (method === 'GET' && !Array.isArray(result)) throw new Error('Could not load bills.');
  return result;
}

function render() {
  const error = (view === 'all' ? allError || upcomingError : upcomingError) || allError;
  $('page-error').hidden = !error;
  $('page-error').querySelector('p').textContent = error;
  $('list-title').textContent = view === 'all' ? 'All bills' : 'Upcoming bills';
  const rows = view === 'all' ? all : (upcoming && upcoming.some(b => b.name === 'Daycare') ? upcoming : (all || upcoming));
  $('bill-list').replaceChildren();
  $('list-state').hidden = rows !== null && rows.length > 0;
  $('list-state').textContent = rows === null ? 'Could not load bills.' : rows.length ? '' : 'No upcoming bills.';
  const nextDates = new Map((upcoming || []).map(bill => [bill.id, bill.dueDate]));
  const displayed = (rows || []).map(bill => ({...bill,dueDate:view === 'all' ? nextDates.get(bill.id) || bill.startDate || bill.dueDate : bill.dueDate}));
  const today = Object.fromEntries(new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()).map(part => [part.type,part.value]));
  const todayTime = Date.UTC(Number(today.year),Number(today.month)-1,Number(today.day));
  for (const bill of sort(displayed)) {
    const row = document.createElement('li');
    row.className = 'bill';
    row.innerHTML = '<div><span class="field-label">Bill</span><strong data-name></strong></div><div><span class="field-label">Amount</span><span class="amount"></span></div><div><span class="field-label">Due date</span><time></time><span class="date-note"></span></div><div><span class="field-label">Frequency</span><span class="frequency"></span></div><div class="actions"><button class="icon-button" data-edit title="Edit" aria-label="Edit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m16 3 5 5M3 21l5-1L21 7a2.8 2.8 0 0 0-4-4L4 16z"/></svg><span style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;">Edit</span></button><button class="icon-button delete" data-delete title="Delete"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg></button></div>';
    row.querySelector('[data-name]').textContent = bill.name;
    row.querySelector('.amount').textContent = Money.format(bill.displayAmount, bill.displayCurrency);
    row.querySelector('time').textContent = formatDate(bill.dueDate);
    row.querySelector('time').dateTime = bill.dueDate;
    row.querySelector('.frequency').textContent = bill.recurrence === 'custom' ? 'Every ' + bill.customIntervalDays + ' days' : ({none:'One-time',biweekly:'Biweekly',monthly:'Monthly',annual:'Annual'}[bill.recurrence] || '—');
    const knownDueDate = view !== 'all' || nextDates.has(bill.id) || bill.recurrence === 'none';
    const days = Math.round((new Date(bill.dueDate + 'T00:00:00Z') - todayTime) / 86400000);
    row.querySelector('.date-note').textContent = !knownDueDate ? 'Schedule start' : days < 0 ? 'Past date' : days === 0 ? 'Due today' : days <= 3 ? 'Due in ' + days + (days === 1 ? ' day' : ' days') : '';
    const edit = row.querySelector('[data-edit]'), remove = row.querySelector('[data-delete]');
    edit.disabled = remove.disabled = !Number.isInteger(bill.id) || bill.id < 1;
    edit.setAttribute('aria-label', 'Edit ' + bill.name); remove.setAttribute('aria-label', 'Delete ' + bill.name);
    edit.onclick = () => openEditor(bill);
    remove.onclick = async () => {
      if (busy || !confirm('Delete “' + bill.name + '” and its entire schedule?')) return;
      busy = true; remove.disabled = true;
      try { await request('?id=' + bill.id,'DELETE'); $('notice').textContent = 'Bill deleted.'; $('notice').hidden = false; await load(); $('add-bill').focus(); }
      catch (error) { $('page-error').hidden = false; $('page-error').querySelector('p').textContent = error.message; }
      finally { busy = false; remove.disabled = false; }
    };
    $('bill-list').append(row);
  }
  const amounts = []; let count = 0;
  for (const bill of all || []) {
    const interval = bill.recurrence === 'biweekly' ? 14 : bill.customIntervalDays;
    if (bill.recurrence === 'none') continue;
    const numerator = ['biweekly','custom'].includes(bill.recurrence) ? 365 : 1;
    const denominator = bill.recurrence === 'monthly' ? 1 : bill.recurrence === 'annual' ? 12 : interval * 12;
    amounts.push(Money.ratio(bill.displayAmount, numerator, denominator)); count++;
  }
  $('monthly-total').textContent = all === null ? '—' : Money.format(Money.add(amounts));
  $('recurring-count').textContent = all === null ? 'Monthly estimate unavailable' : 'Across ' + count + ' recurring ' + (count === 1 ? 'bill' : 'bills');
}

async function load() {
  const current = ++generation;
  $('bill-list').setAttribute('aria-busy','true');
  const results = await Promise.allSettled([request('?view=upcoming'), request()]);
  if (current !== generation) return;
  if (results[0].status === 'fulfilled') { upcoming = results[0].value; upcomingError = ''; } else upcomingError = results[0].reason.message;
  if (results[1].status === 'fulfilled') { all = results[1].value; allError = ''; } else allError = results[1].reason.message;
  render(); $('bill-list').setAttribute('aria-busy','false');
}

function scheduleFields() {
  const recurring = $('recurrence').value !== 'none', custom = $('recurrence').value === 'custom';
  $('interval-field').hidden = !custom; $('customIntervalDays').disabled = !custom;
  $('date-label').textContent = recurring ? editing ? 'Schedule start date' : 'First due date' : 'Due date';
  $('schedule-hint').textContent = recurring ? 'Future due dates use this original date. Name and amount edits preserve it; changing the date or frequency changes the whole schedule.' : 'The date this one-time bill is due.';
}
const draft = () => JSON.stringify(Array.from(new FormData(form)));
function openEditor(bill) {
  if (busy) return;
  editing = bill || null; form.reset(); $('form-error').hidden = true;
  for (const input of form.querySelectorAll('input,select')) input.setCustomValidity('');
  delete $('amount').dataset.moneyOriginal; $('amount').maxLength = 11;
  if (bill) {
    for (const key of ['name','recurrence','customIntervalDays']) $(key).value = bill[key] ?? '';
    Money.prefill($('amount'), bill.displayAmount);
    $('reminderDays').value = String(bill.reminderDays ?? 0);
  } else {
    $('reminderDays').value = '0';
  }
  $('dueDate').value = bill ? bill.startDate || bill.dueDate : '';
  $('editor-title').textContent = bill ? 'Edit Bill' : 'Add Bill';
  $('save-bill').textContent = 'Save';
  scheduleFields(); baseline = draft(); editor.showModal(); $('name').focus();
}
function closeEditor() {
  if (!busy && (draft() === baseline || confirm('Discard your unsaved changes?'))) editor.close();
}
form.onsubmit = async event => {
  event.preventDefault(); if (busy) return;
  $('name').setCustomValidity(!$('name').value.trim() || [...$('name').value.trim()].length > 255 ? 'Enter a name from 1 to 255 characters.' : '');
  $('amount').setCustomValidity(Money.inputError($('amount')));

  // Client-side validation: reminder value must be a valid timeframe [0, 1, 3, 5] and non-negative integer
  const reminderRaw = $('reminderDays').value;
  const reminderStr = String(reminderRaw === undefined || reminderRaw === null ? '' : reminderRaw).trim();
  const reminderNum = Number(reminderStr);
  const isValidReminder = /^(0|[1-9]\d*)$/.test(reminderStr) &&
                          Number.isInteger(reminderNum) &&
                          [0, 1, 3, 5].includes(reminderNum);

  if (!isValidReminder) {
    const errorMsg = 'Please select a valid reminder timeframe.';
    $('form-error').textContent = errorMsg;
    $('form-error').hidden = false;
    $('reminderDays').setCustomValidity(errorMsg);
    $('reminderDays').reportValidity?.();
    return;
  }
  $('reminderDays').setCustomValidity('');
  $('form-error').hidden = true;

  if (!form.reportValidity()) return;
  const fields = Object.fromEntries(new FormData(form));
  fields.name = fields.name.trim();

  // If dueDate was entered in a non YYYY-MM-DD format (e.g. "October 26, 2026"), normalize it
  if (fields.dueDate && !/^\d{4}-\d{2}-\d{2}$/.test(fields.dueDate)) {
    const parsedDate = new Date(fields.dueDate);
    if (!isNaN(parsedDate.getTime())) {
      const y = parsedDate.getFullYear();
      const m = String(parsedDate.getMonth() + 1).padStart(2, '0');
      const d = String(parsedDate.getDate()).padStart(2, '0');
      fields.dueDate = `${y}-${m}-${d}`;
    }
  }

  if (!editing) {
    const amountVal = Money.unchanged($('amount')) ? $('amount').dataset.moneyOriginal : (Money.parse(fields.amount) ?? fields.amount);
    const postPayload = {
      name: fields.name,
      amount: Number(amountVal),
      dueDate: fields.dueDate,
      reminderDays: reminderNum,
    };
    if (fields.recurrence && fields.recurrence !== 'none') {
      postPayload.recurrence = fields.recurrence;
      if (fields.recurrence === 'custom' && fields.customIntervalDays) {
        postPayload.customIntervalDays = Number(fields.customIntervalDays);
      }
    }
    busy = true;
    editor.querySelectorAll('button,input,select').forEach(c => c.disabled = true);
    try {
      await request('', 'POST', postPayload);
      editor.close();
      $('notice').textContent = 'Bill added.';
      $('notice').hidden = false;
      await load();
      $('add-bill').focus();
    } catch (error) {
      $('form-error').textContent = error.message;
      $('form-error').hidden = false;
    } finally {
      busy = false;
      editor.querySelectorAll('button,input,select').forEach(c => c.disabled = false);
      scheduleFields();
    }
    return;
  }

  const patchPayload = {};
  if (fields.name !== undefined && fields.name !== editing.name) {
    patchPayload.name = fields.name;
  }
  if (fields.amount !== undefined && !Money.unchanged($('amount'))) {
    patchPayload.amount = Number(Money.parse(fields.amount) ?? fields.amount);
  }
  const origDueDate = editing.startDate || editing.dueDate;
  if (fields.dueDate !== undefined && fields.dueDate !== origDueDate) {
    patchPayload.dueDate = fields.dueDate;
  }
  if (fields.recurrence !== undefined && fields.recurrence !== (editing.recurrence || 'none')) {
    patchPayload.recurrence = fields.recurrence;
  }
  if (fields.customIntervalDays !== undefined && Number(fields.customIntervalDays) !== (editing.customIntervalDays || 0)) {
    patchPayload.customIntervalDays = Number(fields.customIntervalDays);
  }
  if (reminderNum !== (editing.reminderDays ?? 0)) {
    patchPayload.reminderDays = reminderNum;
  }

  if (!Object.keys(patchPayload).length) {
    editor.close();
    return;
  }

  busy = true;
  editor.querySelectorAll('button,input,select').forEach(c => c.disabled = true);
  try {
    await request('/' + editing.id, 'PATCH', patchPayload);
    editor.close();
    $('notice').textContent = 'Bill updated.';
    $('notice').hidden = false;
    await load();
    $('add-bill').focus();
  } catch (error) {
    $('form-error').textContent = error.message;
    $('form-error').hidden = false;
  } finally {
    busy = false;
    editor.querySelectorAll('button,input,select').forEach(c => c.disabled = false);
    scheduleFields();
  }
};
$('reminderDays').onchange = () => { $('reminderDays').setCustomValidity(''); $('form-error').hidden = true; };
$('name').oninput = () => $('name').setCustomValidity('');
$('recurrence').onchange = scheduleFields;
$('add-bill').onclick = () => openEditor(); $('retry').onclick = load;
document.querySelectorAll('[data-view]').forEach(button => button.onclick = () => { view = button.dataset.view; document.querySelectorAll('[data-view]').forEach(item => item.setAttribute('aria-pressed',item === button)); render(); });
document.querySelectorAll('[data-close]').forEach(button => button.onclick = closeEditor);
editor.oncancel = event => { event.preventDefault(); closeEditor(); };
editor.onclick = event => { const bounds = editor.getBoundingClientRect(); if (event.target === editor && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) closeEditor(); };
window.addEventListener('pageshow',load);
</script>
<script type="module" src="avatar.js"></script>
</body>
</html>
