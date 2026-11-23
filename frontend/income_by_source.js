// Card #275: Earnings by Source on the Transactions page.
// Fetches api/income_by_source.php (card #274) every time the page loads and
// lists each income source with its total and payouts. Every value is set
// with textContent, never innerHTML.
import * as Money from './money.js';

const api = 'api/income_by_source.php';
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June',
                'July', 'August', 'September', 'October', 'November', 'December'];
const box = document.getElementById('income-sources');

// "2026-10-01" -> "October 1, 2026". Split by hand: new Date("2026-10-01")
// reads the string as UTC and can show the day before.
function formatDate(text) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(text));
  if (!match || Number(match[2]) < 1 || Number(match[2]) > 12) return String(text);
  return MONTHS[Number(match[2]) - 1] + ' ' + Number(match[3]) + ', ' + match[1];
}

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

function showMessage(text) {
  box.replaceChildren(el('p', 'ibs-msg', text));
}

function render(groups) {
  if (groups.length === 0) {
    showMessage('No income to show yet.');
    return;
  }
  // Build everything first, so a bad amount shows the error, not half a list.
  const list = el('div', 'ibs-list');
  for (const group of groups) {
    const item = el('div', 'ibs-group');
    const head = el('div', 'ibs-head');
    head.append(el('h3', 'ibs-source', group.source), el('span', 'ibs-total', Money.format(group.total)));

    const payouts = el('ul', 'ibs-payouts');
    for (const payout of group.payouts) {
      const row = el('li');
      row.append(el('span', 'ibs-amount', Money.format(payout.amount)), el('span', 'ibs-date', formatDate(payout.date)));
      payouts.append(row);
    }
    item.append(head, payouts);
    list.append(item);
  }
  box.replaceChildren(list);
}

async function load() {
  box.setAttribute('aria-busy', 'true');
  showMessage('Loading income…');
  try {
    const response = await fetch(api, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (response.status === 401) {
      showMessage('Please log in again.');
      return;
    }
    if (!response.ok) throw new Error('HTTP ' + response.status);
    const groups = await response.json();
    if (!Array.isArray(groups)) throw new Error('Unexpected response.');
    render(groups);
  } catch (error) {
    showMessage('Something went wrong. Please try again.');
  } finally {
    box.removeAttribute('aria-busy');
  }
}

load();
