<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/auth/session.php';
$demo = $_GET['demo'] ?? '';
$isDemo = in_array($demo, ['1', 'empty'], true);
if (!$isDemo) auth_require_login();
$overview = '../overview.php' . ($isDemo ? '?demo=' . rawurlencode($demo) : '');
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
  :root{color-scheme:dark;--canvas:#101214;--surface:#191d20;--border:#30363a;--text:#f4f5f5;--muted:#a1aaaf;--accent:#ff8968}
  *{box-sizing:border-box}body{margin:0;background:var(--canvas);color:var(--text);font:14px system-ui,-apple-system,"Segoe UI",sans-serif}
  a{color:var(--accent)}button,input,select{font:inherit}button,a,input,select{touch-action:manipulation}
  button{min-height:44px;padding:10px 16px;border:1px solid var(--border);border-radius:8px;background:var(--surface);color:var(--text);cursor:pointer}
  button:disabled{opacity:.5;cursor:default}.primary{background:var(--accent);border-color:var(--accent);color:#1a0f0a;font-weight:600}
  :focus-visible{outline:2px solid var(--accent);outline-offset:3px}[hidden]{display:none!important}
  nav{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:12px 24px;border-bottom:1px solid var(--border)}nav a{display:inline-block;padding:12px 0;min-height:44px}nav form{margin:0}
  main{max-width:1280px;margin:auto;padding:32px 24px}header{display:flex;justify-content:space-between;align-items:center;gap:16px}h1{font-size:34px;margin:0 0 8px}h2{font-size:19px;margin:0}
  p{line-height:1.6}.muted{color:var(--muted)}.card{background:var(--surface);border:1px solid var(--border);border-radius:12px;margin-top:24px}
  .summary{max-width:560px;padding:24px}.summary h2{text-transform:uppercase;letter-spacing:1px;font-size:12px;color:var(--muted)}#monthly-total{font-size:38px;margin:12px 0;font-variant-numeric:tabular-nums}
  .panel-head{padding:20px;flex-wrap:wrap}.views{display:flex;gap:6px}.views [aria-pressed=true]{border-color:var(--accent);color:var(--accent)}
  .columns,.bill{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr) minmax(0,1.2fr) minmax(0,.8fr) 140px;gap:16px;padding:18px 20px;align-items:center}
  .columns{font-size:12px;color:var(--muted);border-top:1px solid var(--border)}#bill-list{list-style:none;padding:0;margin:0}.bill{border-top:1px solid var(--border)}.bill>div{min-width:0;overflow-wrap:anywhere}
  .field-label{display:none}.amount{font-variant-numeric:tabular-nums}.frequency{color:var(--muted)}.actions{display:flex;gap:6px}.actions button{padding:8px 12px}.delete{color:var(--accent)}
  .date-note{display:block;color:var(--accent);font-size:12px;margin-top:6px}.state{padding:20px;margin:0}.error{color:var(--accent)}.notice{color:#97cfb3}
  dialog{width:min(600px,calc(100% - 24px));max-height:calc(100dvh - 24px);padding:24px;border:1px solid var(--border);border-radius:12px;background:var(--canvas);color:var(--text);overflow:auto}
  dialog::backdrop{background:#000b}body:has(dialog[open]){overflow:hidden}.fields{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin:24px 0}.wide{grid-column:1/-1}
  label{display:block;font-weight:600;margin-bottom:8px}input,select{width:100%;min-width:0;min-height:48px;padding:12px;border:1px solid var(--border);border-radius:8px;background:var(--canvas);color:var(--text);font-size:16px}
  small{display:block;color:var(--muted);line-height:1.6;margin-top:8px}footer{display:flex;justify-content:flex-end;gap:10px;padding-top:16px}
  @media(max-width:760px){main{padding:24px 16px}.columns{display:none}.bill{grid-template-columns:1fr 1fr}.field-label{display:block;color:var(--muted);font-size:12px;margin-bottom:5px}.actions{grid-column:1/-1}.fields{grid-template-columns:1fr}header{flex-wrap:wrap}.summary{padding:20px}dialog{padding:20px}footer{position:sticky;bottom:-20px;background:var(--canvas);padding:16px 0 20px}}
</style>
</head>
<body>
<nav aria-label="Main navigation">
  <a href="<?= htmlspecialchars($overview, ENT_QUOTES, 'UTF-8') ?>">&larr; Overview</a>
  <strong>slushie</strong>
  <?php if (!$isDemo): ?><form method="post" action="../api/logout.php"><button>Log out</button></form><?php else: ?><a href="bills.php">Leave demo</a><?php endif; ?>
</nav>
<main>
  <header><div><h1>Bills</h1><p class="muted">Every bill, and when it's next due.</p></div><button class="primary" id="add-bill" <?= $isDemo ? 'disabled' : '' ?>>＋ Add Bill</button></header>
  <?php if ($isDemo): ?><p class="muted">Demo view. Sample data; adding, editing, and deleting are disabled.</p><?php endif; ?>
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
<dialog id="editor" aria-labelledby="editor-title">
  <header><h2 id="editor-title">Add Bill</h2><button type="button" data-close aria-label="Close bill editor">×</button></header>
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
    row.innerHTML = '<div><span class="field-label">Bill</span><strong data-name></strong></div><div><span class="field-label">Amount</span><span class="amount"></span></div><div><span class="field-label">Due date</span><time></time><span class="date-note"></span></div><div><span class="field-label">Frequency</span><span class="frequency"></span></div><div class="actions"><button data-edit>Edit</button><button class="delete" data-delete>Delete</button></div>';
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
