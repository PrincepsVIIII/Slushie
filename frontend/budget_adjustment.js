// Budget adjustment card on the My Budget page (card #282, user story #67).
// Reads api/budget_adjustment.php (card #281) and says which categories are
// overspent and how much to cut from the others. Every value from the API is
// written with textContent, and amounts use the shared money format.
import { format } from './money.js';

const card = document.getElementById('budget-adjustment');

// The card never shows a minus sign. The only amount the API can send
// negative is a category's spent (refunds); show that as nothing spent.
const money = value => format(String(value).startsWith('-') ? '0' : value);

function line(parent, text, className) {
  const p = document.createElement('p');
  if (className) p.className = className;
  p.textContent = text;
  parent.append(p);
  return p;
}

function showMessage(text) {
  const body = card.querySelector('.adj-body');
  body.replaceChildren();
  line(body, text, 'adj-note');
  card.hidden = false;
}

function totals(parent, data) {
  const list = document.createElement('div');
  list.className = 'adj-totals';
  for (const [label, value] of [
    ['Monthly budget', data.monthly_budget],
    ['Total spent', data.total_spent],
    ['Over budget', data.amount_over],
  ]) {
    const p = document.createElement('p');
    const name = document.createElement('span');
    const amount = document.createElement('span');
    name.className = 'adj-label';
    amount.className = 'adj-amt';
    name.textContent = label;
    amount.textContent = money(value);
    p.append(name, ' ', amount);
    list.append(p);
  }
  parent.append(list);
}

function table(parent, recommendations) {
  const columns = [
    ['Category', r => r.category],
    ['Spent', r => money(r.spent)],
    ['Budget', r => money(r.budget)],
    ['Reduce by', r => money(r.reduce_by)],
    ['New limit', r => money(r.revised_limit)],
  ];
  const t = document.createElement('table');
  t.className = 'adj-table';
  const headRow = t.createTHead().insertRow();
  for (const [label] of columns) {
    const th = document.createElement('th');
    th.scope = 'col';
    th.textContent = label;
    headRow.append(th);
  }
  const tbody = t.createTBody();
  for (const r of recommendations) {
    const row = tbody.insertRow();
    for (const [label, value] of columns) {
      const cell = row.insertCell();
      cell.dataset.label = label;
      cell.textContent = value(r);
    }
  }
  parent.append(t);
}

function render(data) {
  const overspent = Array.isArray(data.overspent) ? data.overspent : [];
  const recommendations = Array.isArray(data.recommendations) ? data.recommendations : [];
  const body = card.querySelector('.adj-body');
  body.replaceChildren();

  for (const o of overspent) {
    line(body, o.category + ' is over budget by ' + money(o.over_by), 'adj-over');
  }
  if (data.status === 'cannot_offset' && data.message) {
    line(body, data.message, 'adj-note');
  }
  if (recommendations.length > 0) {
    const list = document.createElement('ul');
    list.className = 'adj-recs';
    for (const r of recommendations) {
      const li = document.createElement('li');
      li.textContent = r.category + ': reduce by ' + money(r.reduce_by) + ', new limit ' + money(r.revised_limit);
      list.append(li);
    }
    body.append(list);
  }

  const toggle = document.createElement('button');
  toggle.type = 'button';
  toggle.className = 'btn sm';
  toggle.textContent = 'See details';
  toggle.setAttribute('aria-expanded', 'false');
  toggle.setAttribute('aria-controls', 'budget-adjustment-details');

  const details = document.createElement('div');
  details.id = 'budget-adjustment-details';
  details.className = 'adj-details';
  details.hidden = true;
  totals(details, data);
  if (recommendations.length > 0) table(details, recommendations);

  toggle.addEventListener('click', () => {
    const open = toggle.getAttribute('aria-expanded') !== 'true';
    toggle.setAttribute('aria-expanded', String(open));
    toggle.textContent = open ? 'Hide details' : 'See details';
    details.hidden = !open;
  });

  body.append(toggle, details);
  card.hidden = false;
}

async function loadBudgetAdjustment() {
  try {
    const res = await fetch('api/budget_adjustment.php', { method: 'GET', credentials: 'same-origin' });
    if (res.status === 401) {
      showMessage('Please log in again.');
      return;
    }
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const data = await res.json();
    if (data.status === 'on_track') {
      card.hidden = true;
      return;
    }
    if (data.status !== 'adjust' && data.status !== 'cannot_offset') throw new Error('Unknown status');
    render(data);
  } catch (err) {
    showMessage('Something went wrong. Please try again.');
  }
}

// The card is only on the page in view mode.
if (card) loadBudgetAdjustment();
