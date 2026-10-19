import * as Money from './money.js';

const widget = document.getElementById('income-widget');
const state = document.getElementById('income-state');
const status = document.getElementById('income-status');
const retry = document.getElementById('income-retry');
const content = document.getElementById('income-content');
const months = document.getElementById('income-months');
const trend = document.getElementById('income-trend');
const svgNamespace = 'http://www.w3.org/2000/svg';
const incomeUrl = new URL('../api/income.php', import.meta.url);
const monthFormatter = new Intl.DateTimeFormat('en-US', {
  month: 'short', year: 'numeric', timeZone: 'UTC',
});
let loading = false;
let displayedIncome = null;

function monthLabel(month) {
  const [year, number] = month.split('-').map(Number);
  return monthFormatter.format(new Date(Date.UTC(year, number - 1, 1)));
}

function formatIncome(row) {
  // Income is already converted by the API; only apply display precision here.
  if (row.currency === 'SLUSHIE') return Money.format(row.income, row.currency);
  const places = Money.precision(row.currency);
  return new Intl.NumberFormat('en-US', {
    style: 'currency', currency: row.currency,
    minimumFractionDigits: places, maximumFractionDigits: places,
  }).format(Money.round(row.income, row.currency));
}

function incomeRows(payload) {
  if (!Array.isArray(payload) || payload.length !== 3) throw new Error('Invalid income response.');
  const rows = payload.map(row => {
    if (!row || typeof row.month !== 'string' || !/^[1-9]\d{3}-(0[1-9]|1[0-2])$/.test(row.month)
        || typeof row.income !== 'number' || !Number.isFinite(row.income)
        || typeof row.currency !== 'string') {
      throw new Error('Invalid income response.');
    }
    return {month: row.month, income: row.income, currency: row.currency};
  }).sort((a, b) => a.month.localeCompare(b.month));
  if (new Set(rows.map(row => row.month)).size !== rows.length
      || rows.some(row => row.currency !== rows[0].currency)) {
    throw new Error('Invalid income response.');
  }
  return rows;
}

function svgElement(name, attributes = {}) {
  const node = document.createElementNS(svgNamespace, name);
  for (const [key, value] of Object.entries(attributes)) node.setAttribute(key, String(value));
  return node;
}

function drawTrend(rows, labels) {
  const width = Math.max(20, Math.round(trend.getBoundingClientRect().width));
  trend.setAttribute('viewBox', `0 0 ${width} 68`);
  const left = 5, right = width - 5, top = 6, bottom = 62;
  const minimum = Math.min(0, ...rows.map(row => row.income));
  const maximum = Math.max(0, ...rows.map(row => row.income));
  const range = maximum - minimum || 1;
  const y = value => bottom - (value - minimum) / range * (bottom - top);
  const points = rows.map((row, index) => ({
    x: left + index * (right - left) / (rows.length - 1), y: y(row.income),
  }));

  const title = svgElement('title', {id: 'income-trend-title'});
  title.textContent = 'Monthly income trend';
  const description = svgElement('desc', {id: 'income-trend-description'});
  description.textContent = rows.map((row, index) => `${monthLabel(row.month)}: ${labels[index]}`).join('; ')
    + '. The latest month includes income through today in America/New_York.';

  const definitions = svgElement('defs');
  const gradient = svgElement('linearGradient', {id: 'income-trend-fill', x1: '0', y1: '0', x2: '0', y2: '1'});
  gradient.append(
    svgElement('stop', {offset: '0%', 'stop-color': 'currentColor', 'stop-opacity': '.18'}),
    svgElement('stop', {offset: '100%', 'stop-color': 'currentColor', 'stop-opacity': '.01'}),
  );
  definitions.append(gradient);

  const baseline = svgElement('line', {x1: left, x2: right, y1: y(0), y2: y(0), class: 'income-grid'});
  const coordinates = points.map(point => `${point.x},${point.y}`).join(' ');
  const area = svgElement('path', {
    d: `M ${left},${y(0)} L ${coordinates} L ${right},${y(0)} Z`, fill: 'url(#income-trend-fill)',
  });
  const line = svgElement('polyline', {points: coordinates, class: 'income-line'});
  const markers = points.map((point, index) => {
    const marker = svgElement('circle', {cx: point.x, cy: point.y, r: 3.5, class: 'income-point'});
    const label = svgElement('title');
    label.textContent = `${monthLabel(rows[index].month)}: ${labels[index]}`;
    marker.append(label);
    return marker;
  });
  trend.replaceChildren(title, description, definitions, baseline, area, line, ...markers);
}

function renderIncome(rows) {
  // Prepare all display values before changing the UI so invalid data cannot leave a partial render.
  const labels = rows.map(formatIncome);
  const columns = rows.map((row, index) => {
    const column = document.createElement('div');
    column.dataset.month = row.month;
    const month = document.createElement('dt');
    month.textContent = monthLabel(row.month);
    const amount = document.createElement('dd');
    amount.textContent = labels[index];
    if (index === rows.length - 1) {
      const note = document.createElement('span');
      note.className = 'income-month-note';
      note.textContent = 'Month to date';
      amount.append(note);
    }
    column.append(month, amount);
    return column;
  });
  months.replaceChildren(...columns);
  document.getElementById('income-currency').textContent = ` · ${Money.label(rows[0].currency)}`;
  displayedIncome = {rows, labels};
  content.hidden = false;
  drawTrend(rows, labels);
  state.hidden = true;
}

async function loadIncome() {
  if (loading) return;
  loading = true;
  widget.setAttribute('aria-busy', 'true');
  state.hidden = false;
  status.textContent = 'Loading income…';
  retry.hidden = true;
  try {
    const response = await fetch(incomeUrl, {
      credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'},
    });
    if (!response.ok) throw new Error('Income request failed.');
    renderIncome(incomeRows(await response.json()));
  } catch {
    status.textContent = 'Income is temporarily unavailable.';
    retry.hidden = false;
  } finally {
    loading = false;
    widget.setAttribute('aria-busy', 'false');
  }
}

retry.addEventListener('click', loadIncome);
new ResizeObserver(() => {
  if (displayedIncome) drawTrend(displayedIncome.rows, displayedIncome.labels);
}).observe(trend);
loadIncome();
