/**
 * Slushie - Peer Benchmark on Spending Analytics (user story #52, task #324 frontend).
 *
 * Reads GET api/benchmark.php (task #325). For each category the user spent in
 * this month, it draws two bars, "You" and "Typical" (what households in the
 * same income range spend in a month), says how far apart they are, and adds an
 * Above / Below / In line label. A summary at the top counts how many categories are more, about the same, or less.
 *
 * Everything from the server (category names, labels, amounts) is written
 * with textContent, never innerHTML, so it can never run as HTML. The only
 * innerHTML is the fixed icon markup from category_icons.js.
 */
import {iconFor} from './category_icons.js';

const card = document.getElementById('peer-benchmark');
const range = document.getElementById('peer-benchmark-range');
const body = document.getElementById('peer-benchmark-body');

const STATUS_TEXT = {above: 'Above', below: 'Below', inline: 'In line'};
const FAILED = 'Could not load your benchmark right now.';
const EMPTY = 'No recent spending to compare yet';
const NO_RANGE = 'Choose your income range in Settings to see how you compare.';
const AMOUNT = /^-?\d+(\.\d+)?$/;

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

function places(currency) {
  if (currency === 'SLUSHIE') return 2;
  try {
    return new Intl.NumberFormat('en-US', {style: 'currency', currency}).resolvedOptions().maximumFractionDigits;
  } catch {
    return 2;
  }
}

/** "$5,000.00" for US dollars, otherwise "5,000.00 EUR" (the server already converted the amounts). */
function formatAmount(value, currency) {
  if (currency === 'USD') {
    return new Intl.NumberFormat('en-US', {style: 'currency', currency: 'USD'}).format(value);
  }
  const digits = places(currency);
  const number = new Intl.NumberFormat('en-US', {minimumFractionDigits: digits, maximumFractionDigits: digits}).format(value);
  return number + ' ' + (currency === 'SLUSHIE' ? 'Slushies' : currency);
}

/** A plain sentence for the gap between the two bars, like "$4,760.25 more than typical". */
function gapText(spent, typical, status, currency) {
  if (status === 'inline') return 'About the same as typical';
  const difference = Math.abs(spent - typical);
  const words = status === 'above' ? ' more than typical' : ' less than typical';
  return formatAmount(difference, currency) + words;
}

function validRow(row) {
  return row && typeof row.category === 'string'
    && typeof row.displaySpent === 'string' && AMOUNT.test(row.displaySpent)
    && typeof row.displayBenchmark === 'string' && AMOUNT.test(row.displayBenchmark)
    && Object.hasOwn(STATUS_TEXT, row.status);
}

/** A response is only usable when it has a categories list made of complete rows. */
function validResponse(data) {
  return data && typeof data === 'object' && Array.isArray(data.categories)
    && data.categories.every(validRow);
}

function showMessage(text, isError = false) {
  const note = el('p', isError ? 'bench-note bench-error' : 'bench-note', text);
  note.setAttribute('role', isError ? 'alert' : 'status');
  body.replaceChildren(note);
}

/** One labeled bar: "You  [██████]  $5,000.00". Width is a share of the bigger of the two amounts. */
function bar(label, value, biggest, kind, currency) {
  const line = el('div', 'bench-bar bench-bar-' + kind);
  const name = el('span', 'bench-label', label);
  const track = el('span', 'bench-track');
  const fill = el('i', 'bench-fill');
  const share = biggest > 0 ? Math.max(0, value) / biggest : 0;
  // A tiny amount still shows a sliver so the bar never looks missing.
  fill.style.width = (share > 0 ? Math.max(share * 100, 2) : 0) + '%';
  track.append(fill);
  const amount = el('span', 'bench-value', formatAmount(value, currency));
  line.append(name, track, amount);
  return line;
}

function renderRow(row, currency) {
  const spent = Number(row.displaySpent);
  const typical = Number(row.displayBenchmark);
  const biggest = Math.max(spent, typical);

  const item = el('li', 'bench-row bench-' + row.status);
  const head = el('div', 'bench-row-head');
  const icon = el('span', 'bench-ic');
  icon.setAttribute('aria-hidden', 'true');
  // icon.svg is a fixed string from category_icons.js, never user input.
  icon.innerHTML = '<svg viewBox="0 0 24 24">' + iconFor(row.category).svg + '</svg>';
  const title = el('div', 'bench-title');
  title.append(el('span', 'bench-cat', row.category), el('span', 'bench-gap', gapText(spent, typical, row.status, currency)));
  head.append(icon, title, el('span', 'bench-pill', STATUS_TEXT[row.status]));

  const bars = el('div', 'bench-bars');
  bars.append(bar('You', spent, biggest, 'you', currency), bar('Typical', typical, biggest, 'typical', currency));

  item.append(head, bars);
  return item;
}

function renderSummary(categories) {
  const counts = {above: 0, inline: 0, below: 0};
  categories.forEach(row => { counts[row.status] += 1; });
  const summary = el('div', 'bench-summary');
  [['above', 'Spending More Than Most'], ['inline', 'About the Same'], ['below', 'Spending Less Than Most']].forEach(([key, words]) => {
    const tile = el('div', 'bench-count bench-' + key);
    tile.append(el('b', '', String(counts[key])), el('span', '', words));
    summary.append(tile);
  });
  return summary;
}

function render(data) {
  const currency = typeof data.currency === 'string' && data.currency ? data.currency : 'USD';
  range.textContent = typeof data.incomeRangeLabel === 'string' && data.incomeRangeLabel
    ? 'Compared with people earning ' + data.incomeRangeLabel
    : '';
  if (!data.incomeRange && !data.incomeRangeLabel) {
    showMessage(NO_RANGE);
    return;
  }
  if (data.categories.length === 0) {
    showMessage(EMPTY);
    return;
  }
  const list = el('ul', 'bench-list');
  data.categories.forEach(row => list.append(renderRow(row, currency)));
  body.replaceChildren(renderSummary(data.categories), list);
}

async function load() {
  if (!card || !range || !body) return;
  body.setAttribute('aria-busy', 'true');
  try {
    const response = await fetch('api/benchmark.php', {credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'}});
    if (!response.ok) throw new Error('HTTP ' + response.status);
    const data = await response.json();
    if (!validResponse(data)) throw new Error('Unexpected response');
    render(data);
  } catch {
    range.textContent = '';
    showMessage(FAILED, true);
  } finally {
    body.setAttribute('aria-busy', 'false');
  }
}

load();
// Coming back to this page (including with the Back button) always fetches fresh numbers.
window.addEventListener('pageshow', event => { if (event.persisted) load(); });
