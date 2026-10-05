<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/auth/session.php';
$demo = $_GET['demo'] ?? '';
$isDemo = in_array($demo, ['1', 'empty'], true);
$username = $isDemo ? 'Jamie' : 'Account';
if (!$isDemo) {
    $userId = auth_require_login();
    require_once __DIR__ . '/../backend/db.php';
    try {
        $query = db()->prepare('SELECT username FROM users WHERE id = ?');
        $query->execute([$userId]);
        $username = (string) ($query->fetchColumn() ?: 'Account');
    } catch (Throwable $error) { /* Keep navigation usable if the database is unavailable. */ }
}
$overview = '../overview.php' . ($isDemo ? '?demo=' . rawurlencode($demo) : '');
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
$sample = $demo === 'empty' ? [] : [
    ['id'=>1, 'name'=>'Rent', 'amount'=>'1200.00', 'dueDate'=>'2026-10-01'],
    ['id'=>2, 'name'=>'Electric', 'amount'=>'85.50', 'dueDate'=>'2026-10-05'],
    ['id'=>3, 'name'=>'Internet', 'amount'=>'60.00', 'dueDate'=>'2026-10-10'],
    ['id'=>4, 'name'=>'Phone', 'amount'=>'45.00', 'dueDate'=>'2026-10-15'],
];
foreach ($sample as &$bill) {
    $bill += ['startDate'=>$bill['dueDate'], 'recurrence'=>'monthly', 'customIntervalDays'=>null];
}
unset($bill);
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
  button:disabled{opacity:.5;cursor:default}.primary{background:var(--accent);border-color:var(--accent);color:#1a0f0a;font-weight:600}
  :focus-visible{outline:2px solid var(--accent);outline-offset:3px}[hidden]{display:none!important}
  .shell{display:flex;min-height:100vh}.main{flex:1;min-width:0;display:flex;flex-direction:column}
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);border-right:1px solid var(--border);display:flex;flex-direction:column;padding:18px 0}
  .brand{display:flex;align-items:center;gap:9px;padding:0 18px 20px;font-size:17px;font-weight:600}.brand .cup{width:22px;height:22px;border-radius:5px;background:var(--accent)}
  .side h6{font-size:10px;letter-spacing:.8px;color:var(--subtle);text-transform:uppercase;padding:0 18px;margin:0 0 8px}
  .ws{margin:0 14px 22px;padding:9px 11px;background:var(--raised);border:1px solid var(--border);border-radius:7px;color:var(--muted);display:flex;justify-content:space-between}
  .nav{display:flex;flex-direction:column;gap:1px;padding:0 10px}.nav a{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:7px;color:var(--muted);text-decoration:none}
  .nav a:hover{background:var(--raised);color:var(--text)}.nav a.on{background:var(--accent-tint);color:var(--accent);font-weight:600}.nav a.sub{padding-left:38px;font-size:13px}
  .nav button{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:7px;color:var(--muted);width:100%;min-height:0;background:none;border:0;text-align:left}.nav button:hover{background:var(--raised);color:var(--text)}
  .ic{width:15px;height:15px;border-radius:4px;border:1.5px solid currentColor;opacity:.7;flex:0 0 15px}.side .foot{margin-top:auto;padding:0 10px}
  .who{display:flex;align-items:center;gap:9px;margin:14px 8px 0;padding-top:14px;border-top:1px solid var(--border)}.who .av{width:27px;height:27px;border-radius:50%;background:var(--raised);display:flex;align-items:center;justify-content:center;font-size:10px;color:var(--muted);flex:0 0 27px}.who small{margin:0;color:var(--subtle);font-size:11px}
  .topbar{display:flex;align-items:center;gap:12px;padding:0 26px;min-height:44px;border-bottom:1px solid var(--border);color:var(--muted)}.topbar a{display:flex;align-items:center;min-height:44px;color:var(--muted);text-decoration:none}.topbar a:hover{color:var(--text)}.topbar [aria-current]{color:var(--text)}
  main{max-width:1240px;width:100%;padding:26px}header{display:flex;justify-content:space-between;align-items:center;gap:16px}h1{font-size:34px;margin:0 0 8px}h2{font-size:19px;margin:0}
  p{line-height:1.6}.muted{color:var(--muted)}.card{background:var(--surface);border:1px solid var(--border);border-radius:12px;margin-top:24px}
  .summary{max-width:560px;padding:24px}.summary h2{text-transform:uppercase;letter-spacing:1px;font-size:12px;color:var(--muted)}#monthly-total{font-size:38px;margin:12px 0;font-variant-numeric:tabular-nums}
  .panel-head{padding:20px;flex-wrap:wrap}.views{display:flex;gap:6px}.views [aria-pressed=true]{border-color:var(--accent);color:var(--accent)}
  .columns,.bill{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr) minmax(0,1.2fr) minmax(0,.8fr) 94px;gap:16px;padding:18px 20px;align-items:center}
  .columns{font-size:12px;color:var(--muted);border-top:1px solid var(--border)}#bill-list{list-style:none;padding:0;margin:0}.bill{border-top:1px solid var(--border)}.bill>div{min-width:0;overflow-wrap:anywhere}
  .field-label{display:none}.amount{font-variant-numeric:tabular-nums}.frequency{color:var(--muted)}.actions{display:flex;gap:6px}
  .icon-button{display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;background:transparent;color:var(--muted);flex-shrink:0}.icon-button svg{width:20px;height:20px}.icon-button:hover:not(:disabled){color:var(--text)}.delete:hover:not(:disabled),.delete:focus-visible{color:#ef4444}
  .date-note{display:block;color:var(--accent);font-size:12px;margin-top:6px}.state{padding:20px;margin:0}.error{color:var(--accent)}.notice{color:#97cfb3}
  dialog{width:min(600px,calc(100% - 24px));max-height:calc(100dvh - 24px);padding:24px;border:1px solid var(--border);border-radius:12px;background:var(--canvas);color:var(--text);overflow:auto}
  dialog::backdrop{background:#000b}body:has(dialog[open]){overflow:hidden}.fields{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin:24px 0}.wide{grid-column:1/-1}
  label{display:block;font-weight:600;margin-bottom:8px}input,select{width:100%;min-width:0;min-height:48px;padding:12px;border:1px solid var(--border);border-radius:8px;background:var(--canvas);color:var(--text);font-size:16px}
  select{appearance:none;-webkit-appearance:none;padding-right:44px;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='none' stroke='%23a1aaaf' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m4 6 4 4 4-4'/%3E%3C/svg%3E");background-repeat:no-repeat;background-size:16px 16px;background-position:right 14px center}
  small{display:block;color:var(--muted);line-height:1.6;margin-top:8px}footer{display:flex;justify-content:flex-end;gap:10px;padding-top:16px}
  @media(max-width:760px){main{padding:24px 16px}.columns{display:none}.bill{grid-template-columns:1fr 1fr}.field-label{display:block;color:var(--muted);font-size:12px;margin-bottom:5px}.actions{grid-column:1/-1}.fields{grid-template-columns:1fr}header{flex-wrap:wrap}.summary{padding:20px}dialog{padding:20px}footer{position:sticky;bottom:-20px;background:var(--canvas);padding:16px 0 20px}}
  .breadcrumb{display:flex;align-items:center;gap:12px}
  .menu-toggle,.menu-close{display:none;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;background:transparent;color:var(--text);cursor:pointer;flex-shrink:0}
  .menu-toggle svg,.menu-close svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round}.menu-close{margin-left:auto}
  .mobile-menu{position:fixed;inset:0;width:100%;max-width:none;height:100dvh;max-height:none;margin:0;padding:0;border:0;border-radius:0;background:var(--sidebar);color:var(--text);overflow-y:auto;overscroll-behavior:contain}
  .mobile-menu::backdrop{background:var(--sidebar)}
  .mobile-menu .side{display:flex;width:100%;min-height:100%;padding:calc(20px + env(safe-area-inset-top)) 0 calc(24px + env(safe-area-inset-bottom));border:0}
  .mobile-menu .brand{padding:0 24px 28px;font-size:28px;gap:12px}.mobile-menu .cup{width:44px;height:44px;flex:0 0 44px;background:none}.mobile-menu .cup::before{content:"🥤";font-size:36px}
  .mobile-menu h6{padding:0 24px;margin-bottom:12px;font-size:12px}.mobile-menu .ws{margin:0 24px 28px;padding:14px 16px;font-size:17px}
  .mobile-menu .nav{gap:4px}.mobile-menu .nav a,.mobile-menu .nav button{min-height:56px;padding:12px 14px;font-size:17px;gap:16px}.mobile-menu .nav a.sub{padding-left:52px}
  .side .ic svg{display:none}.mobile-menu .ic{width:22px;height:22px;flex:0 0 22px;border:0;opacity:1}.mobile-menu .ic svg{display:block;width:100%;height:100%}.mobile-menu .foot{padding-top:24px}
  @media(max-width:980px){.side{display:none}.menu-toggle,.mobile-menu .menu-close{display:inline-flex}}
</style>
</head>
<body>
<div class="shell">
<aside class="side">
  <div class="brand"><span class="cup" aria-hidden="true"></span>slushie<button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>
  <h6>Workspace</h6><div class="ws"><span>Personal</span><span>&#9662;</span></div>
  <h6>Your money</h6>
  <nav class="nav" aria-label="Main navigation">
    <a class="on" href="<?= e($overview) ?>"><span class="ic"></span>Overview</a>
    <a href="../accounts.php"><span class="ic"></span>Accounts</a>
    <a href="../transactions.php"><span class="ic"></span>Transactions</a>
    <a href="../budgets.php"><span class="ic"></span>Budgets</a>
    <a href="../spending-calendar.php"><span class="ic"></span>Spending Calendar</a>
    <a href="../spending-analytics.php"><span class="ic"></span>Spending Analytics</a>
    <a href="../financial-health.php"><span class="ic"></span>Financial Health</a>
    <a href="../goals.php"><span class="ic"></span>Goals</a>
    <a class="sub" href="../financial-planning.php">Financial Planning</a>
    <a href="../subscriptions.php"><span class="ic"></span>Subscriptions</a>
  </nav>
  <div class="foot">
    <nav class="nav" aria-label="Account navigation">
      <a href="../settings.php"><span class="ic"></span>Settings</a>
      <a href="../help.php"><span class="ic"></span>Help &amp; support</a>
    </nav>
    <div class="who"><span class="av"><?= e(strtoupper(substr($username, 0, 2))) ?></span><div><?= e($username) ?><small>Personal account</small></div></div>
    <?php if (!$isDemo): ?><form class="nav" style="margin-top:6px" method="post" action="../api/logout.php"><button type="submit"><span class="ic"></span>Log out</button></form><?php endif; ?>
  </div>
</aside>
<div class="main">
<div class="topbar"><button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><nav class="breadcrumb" aria-label="Breadcrumb"><a href="<?= e($overview) ?>">Overview</a><span aria-hidden="true">/</span><span aria-current="page">Bills</span></nav></div>
<main>
  <header><div><h1>Bills</h1><p class="muted">Every bill, and when it's next due.</p></div><button class="primary" id="add-bill" <?= $isDemo ? 'disabled' : '' ?>>＋ Add Bill</button></header>
  <?php if ($isDemo): ?><p class="muted">Demo view. Sample data; adding, editing, and deleting are disabled. <a href="bills.php">Leave demo</a></p><?php endif; ?>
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
      <div class="wide"><label for="name">Bill name</label><input id="name" name="name" required autofocus></div>
      <div><label for="amount">Amount (USD)</label><input id="amount" name="amount" inputmode="decimal" required pattern="(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?" aria-describedby="amount-hint"><small id="amount-hint">Greater than zero, with up to two decimal places.</small></div>
      <div><label for="dueDate" id="date-label">First due date</label><input id="dueDate" name="dueDate" type="date" min="1000-01-01" max="9999-12-31" required></div>
      <div><label for="recurrence">Frequency</label><select id="recurrence" name="recurrence"><option value="none">One-time</option><option value="biweekly">Every two weeks</option><option value="monthly" selected>Monthly</option><option value="annual">Annual</option><option value="custom">Custom interval</option></select></div>
      <div id="interval-field" hidden><label for="customIntervalDays">Repeat every (days)</label><input id="customIntervalDays" name="customIntervalDays" type="number" min="1" max="3650" step="1" required disabled></div>
    </div>
    <small id="schedule-hint">Future due dates are calculated from this original date.</small>
    <footer><button type="button" data-close>Cancel</button><button class="primary" id="save-bill">Add bill</button></footer>
  </form>
</dialog>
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
const demo = <?= json_encode($isDemo) ?>;
const sample = <?= $isDemo ? json_encode($sample) : '[]' ?>;
const money = new Intl.NumberFormat('en-US', {style:'currency',currency:'USD'});
const date = new Intl.DateTimeFormat('en-US', {month:'short',day:'numeric',year:'numeric',timeZone:'UTC'});
const $ = id => document.getElementById(id);
const form = $('bill-form'), editor = $('editor');
let upcoming = null, all = null, view = 'upcoming', editing = null, baseline = '', busy = false, generation = 0;
let upcomingError = '', allError = '';
const formatDate = value => date.format(new Date(value + 'T00:00:00Z'));
const sort = bills => bills.slice().sort((a,b) => a.dueDate.localeCompare(b.dueDate) || (a.id || 0) - (b.id || 0));

async function request(query = '', method = 'GET', data) {
  const response = await fetch('../api/bills.php' + query, {method,credentials:'same-origin',
    headers:{Accept:'application/json',...(data ? {'Content-Type':'application/json'} : {})},body:data ? JSON.stringify(data) : undefined});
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
  const rows = view === 'all' ? all : upcoming;
  $('bill-list').replaceChildren();
  $('list-state').hidden = rows !== null && rows.length > 0;
  $('list-state').textContent = rows === null ? 'Could not load bills.' : rows.length ? '' : view === 'all' ? 'No bills yet.' : 'No upcoming bills.';
  const nextDates = new Map((upcoming || []).map(bill => [bill.id, bill.dueDate]));
  const displayed = (rows || []).map(bill => ({...bill,dueDate:view === 'all' ? nextDates.get(bill.id) || bill.startDate || bill.dueDate : bill.dueDate}));
  const today = Object.fromEntries(new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()).map(part => [part.type,part.value]));
  const todayTime = Date.UTC(Number(today.year),Number(today.month)-1,Number(today.day));
  for (const bill of sort(displayed)) {
    const row = document.createElement('li');
    row.className = 'bill';
    row.innerHTML = '<div><span class="field-label">Bill</span><strong data-name></strong></div><div><span class="field-label">Amount</span><span class="amount"></span></div><div><span class="field-label">Due date</span><time></time><span class="date-note"></span></div><div><span class="field-label">Frequency</span><span class="frequency"></span></div><div class="actions"><button class="icon-button" data-edit title="Edit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m16 3 5 5M3 21l5-1L21 7a2.8 2.8 0 0 0-4-4L4 16z"/></svg></button><button class="icon-button delete" data-delete title="Delete"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg></button></div>';
    row.querySelector('[data-name]').textContent = bill.name;
    row.querySelector('.amount').textContent = money.format(Number(bill.amount));
    row.querySelector('time').textContent = formatDate(bill.dueDate);
    row.querySelector('time').dateTime = bill.dueDate;
    row.querySelector('.frequency').textContent = bill.recurrence === 'custom' ? 'Every ' + bill.customIntervalDays + ' days' : ({none:'One-time',biweekly:'Biweekly',monthly:'Monthly',annual:'Annual'}[bill.recurrence] || '—');
    const knownDueDate = view !== 'all' || nextDates.has(bill.id) || bill.recurrence === 'none';
    const days = Math.round((new Date(bill.dueDate + 'T00:00:00Z') - todayTime) / 86400000);
    row.querySelector('.date-note').textContent = !knownDueDate ? 'Schedule start' : days < 0 ? 'Past date' : days === 0 ? 'Due today' : days <= 3 ? 'Due in ' + days + (days === 1 ? ' day' : ' days') : '';
    const edit = row.querySelector('[data-edit]'), remove = row.querySelector('[data-delete]');
    edit.disabled = remove.disabled = demo || !Number.isInteger(bill.id) || bill.id < 1;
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
  let cents = 0, count = 0;
  for (const bill of all || []) {
    const interval = bill.recurrence === 'biweekly' ? 14 : bill.customIntervalDays;
    const multiplier = bill.recurrence === 'monthly' ? 1 : bill.recurrence === 'annual' ? 1/12 : ['biweekly','custom'].includes(bill.recurrence) ? 365/(interval*12) : 0;
    if (multiplier) { cents += Math.round(Number(bill.amount)*100*multiplier); count++; }
  }
  $('monthly-total').textContent = all === null ? '—' : money.format(cents/100);
  $('recurring-count').textContent = all === null ? 'Monthly estimate unavailable' : 'Across ' + count + ' recurring ' + (count === 1 ? 'bill' : 'bills');
}

async function load() {
  const current = ++generation;
  $('bill-list').setAttribute('aria-busy','true');
  const results = await Promise.allSettled([demo ? sample : request('?view=upcoming'), demo ? sample : request()]);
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
  if (demo || busy) return;
  editing = bill || null; form.reset(); $('form-error').hidden = true;
  for (const input of form.querySelectorAll('input')) input.setCustomValidity('');
  if (bill) for (const key of ['name','amount','recurrence','customIntervalDays']) $(key).value = bill[key] ?? '';
  $('dueDate').value = bill ? bill.startDate || bill.dueDate : '';
  $('editor-title').textContent = bill ? 'Edit Bill' : 'Add Bill'; $('save-bill').textContent = bill ? 'Save changes' : 'Add bill';
  scheduleFields(); baseline = draft(); editor.showModal(); $('name').focus();
}
function closeEditor() {
  if (!busy && (draft() === baseline || confirm('Discard your unsaved changes?'))) editor.close();
}
form.onsubmit = async event => {
  event.preventDefault(); if (busy || demo) return;
  $('name').setCustomValidity(!$('name').value.trim() || [...$('name').value.trim()].length > 255 ? 'Enter a name from 1 to 255 characters.' : '');
  $('amount').setCustomValidity(Number($('amount').value) > 0 ? '' : 'Amount must be greater than zero.');
  if (!form.reportValidity()) return;
  const fields = Object.fromEntries(new FormData(form));
  fields.name = fields.name.trim(); fields.amount = Number(fields.amount).toFixed(2);
  if (fields.customIntervalDays) fields.customIntervalDays = Number(fields.customIntervalDays);
  if (editing) for (const key of Object.keys(fields)) {
    const original = key === 'dueDate' ? editing.startDate || editing.dueDate : key === 'amount' ? Number(editing.amount).toFixed(2) : editing[key];
    if (fields[key] === original) delete fields[key];
  }
  if (!Object.keys(fields).length) { editor.close(); return; }
  busy = true; editor.querySelectorAll('button,input,select').forEach(control => control.disabled = true);
  try {
    await request(editing ? '?id=' + editing.id : '',editing ? 'PATCH' : 'POST',fields);
    editor.close(); $('notice').textContent = editing ? 'Bill updated.' : 'Bill added.'; $('notice').hidden = false; await load(); $('add-bill').focus();
  } catch (error) { $('form-error').textContent = error.message; $('form-error').hidden = false; }
  finally { busy = false; editor.querySelectorAll('button,input,select').forEach(control => control.disabled = false); scheduleFields(); }
};
for (const id of ['name','amount']) $(id).oninput = () => $(id).setCustomValidity('');
$('recurrence').onchange = scheduleFields;
$('add-bill').onclick = () => openEditor(); $('retry').onclick = load;
document.querySelectorAll('[data-view]').forEach(button => button.onclick = () => { view = button.dataset.view; document.querySelectorAll('[data-view]').forEach(item => item.setAttribute('aria-pressed',item === button)); render(); });
document.querySelectorAll('[data-close]').forEach(button => button.onclick = closeEditor);
editor.oncancel = event => { event.preventDefault(); closeEditor(); };
editor.onclick = event => { const bounds = editor.getBoundingClientRect(); if (event.target === editor && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) closeEditor(); };
window.addEventListener('pageshow',load);
</script>
</body>
</html>
