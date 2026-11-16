/**
 * Slushie - Transactions page visuals (UI only, same look as the Overview).
 *
 * Reads what the page's own scripts already put on the screen and adds color:
 *   - each transaction row gets its category as a small chip, and amounts show
 *     green with "+" for income (both drawn with CSS, so the row text is unchanged)
 *   - the Transactions tile shows how many rows the list already has
 *   - Earnings by Source gets a bar per source sized against the biggest source
 * It never sends requests or changes any data; it only watches the page.
 */
import {iconFor, iconColor} from './category_icons.js';

const $ = id => document.getElementById(id);
const body = $('tx-body');
const sources = $('income-sources');

/** First number in a cell: "1,234.56 USD" -> 1234.56 */
function amountOf(cell) {
  const match = (cell?.firstChild?.textContent ?? '').match(/-?[\d,]+(?:\.\d+)?/);
  const value = match ? Number(match[0].replace(/,/g, '')) : 0;
  return Number.isFinite(value) ? value : 0;
}

function setText(id, text) {
  const node = $(id);
  if (node && node.textContent !== text) node.textContent = text;
}

function paintRows() {
  if (!body) return;
  let count = 0;
  for (const tr of body.querySelectorAll('tr')) {
    count += 1;
    const category = tr.querySelector('.tx-icon-btn')?.title ?? '';
    const amountCell = tr.querySelector('.tx-amount');
    const merchant = tr.querySelector('.tx-merchant');
    const income = category.trim().toLowerCase() === 'income';
    if (tr.classList.contains('tx-in') !== income) tr.classList.toggle('tx-in', income);
    if (merchant && merchant.dataset.category !== category) {
      merchant.dataset.category = category;
      merchant.style.setProperty('--cat', iconColor(iconFor(category)));
    }
  }
  setText('tx-stat-count', count ? String(count) : '—');
}

function paintSources() {
  if (!sources) return;
  const groups = [...sources.querySelectorAll('.ibs-group')];
  const totals = groups.map(group => amountOf(group.querySelector('.ibs-total')));
  const biggest = Math.max(0, ...totals);
  groups.forEach((group, index) => {
    let bar = group.querySelector('.txv-src-bar');
    if (!bar) {
      bar = document.createElement('div');
      bar.className = 'txv-src-bar';
      bar.setAttribute('aria-hidden', 'true');
      bar.append(document.createElement('i'));
      group.querySelector('.ibs-head')?.after(bar);
    }
    bar.firstChild.style.width = (biggest ? Math.max(totals[index] / biggest * 100, 3) : 0) + '%';
  });
}


if (body) new MutationObserver(paintRows).observe(body, {childList: true});
if (sources) new MutationObserver(paintSources).observe(sources, {childList: true});
paintRows();
paintSources();
