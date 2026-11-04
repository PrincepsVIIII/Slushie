import * as Money from './money.js';
import {createIncomeChart} from './income-chart.js';

const widget = document.getElementById('income-widget');
const state = document.getElementById('income-state');
const status = document.getElementById('income-status');
const retry = document.getElementById('income-retry');
const content = document.getElementById('income-content');
const months = document.getElementById('income-months');
const trend = document.getElementById('income-trend');
const historyButton = document.getElementById('income-history-open');
const dialog = document.getElementById('income-history-dialog');
const historyPanel = document.getElementById('income-history-panel');
const historyContent = document.getElementById('income-history-content');
const historyStatus = document.getElementById('income-history-status');
const historyRetry = document.getElementById('income-history-retry');
const rangeForm = document.getElementById('income-range-form');
const startInput = document.getElementById('income-start');
const endInput = document.getElementById('income-end');
const applyRange = document.getElementById('income-apply-range');
const rangeError = document.getElementById('income-range-error');
const widgetAnnouncement = document.getElementById('income-widget-announcement');
const historyAnnouncement = document.getElementById('income-history-announcement');
const svgNamespace = 'http://www.w3.org/2000/svg';
const incomeUrl = new URL('../api/income.php', import.meta.url);
const monthFormatter = new Intl.DateTimeFormat('en-US', {
  month: 'short', year: 'numeric', timeZone: 'UTC',
});
const dateFormatter = new Intl.DateTimeFormat('en-US', {
  month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC',
});
let loading = false;
let displayedIncome = null;
let historyRequest = null;
let lastRequestedRange = null;

class IncomeRequestError extends Error {
  constructor(message, status) {
    super(message);
    this.status = status;
  }
}

function monthLabel(month) {
  const [year, number] = month.split('-').map(Number);
  return monthFormatter.format(new Date(Date.UTC(year, number - 1, 1)));
}

function dateLabel(value) {
  const [year, month, day] = value.split('-').map(Number);
  return dateFormatter.format(new Date(Date.UTC(year, month - 1, day)));
}

function validDate(value) {
  if (!/^[1-9]\d{3}-(0[1-9]|1[0-2])-([0-2]\d|3[01])$/.test(value)) return false;
  const [year, month, day] = value.split('-').map(Number);
  const date = new Date(Date.UTC(year, month - 1, day));
  return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
}

function clearRangeError() {
  rangeError.hidden = true;
  rangeError.textContent = '';
  startInput.removeAttribute('aria-invalid');
  endInput.removeAttribute('aria-invalid');
}

function showRangeError(message, invalidInputs = [startInput, endInput]) {
  historyAnnouncement.textContent = '';
  rangeError.textContent = message;
  rangeError.hidden = false;
  invalidInputs.forEach(input => input.setAttribute('aria-invalid', 'true'));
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

function incomeRows(payload, expectedMonths) {
  if (!Array.isArray(payload) || !payload.length
      || (expectedMonths !== undefined && payload.length !== expectedMonths)) {
    throw new Error('Invalid income response.');
  }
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

async function requestIncome({signal, expectedMonths, range} = {}) {
  const url = new URL(incomeUrl);
  if (range) {
    url.searchParams.set('start', range.start);
    url.searchParams.set('end', range.end);
  }
  const response = await fetch(url, {
    signal, credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'},
  });
  if (!response.ok) {
    let message = 'Income is temporarily unavailable.';
    if (response.status === 400) {
      const payload = await response.json().catch(() => null);
      if (typeof payload?.error === 'string' && payload.error.trim()) message = payload.error;
    }
    throw new IncomeRequestError(message, response.status);
  }
  return incomeRows(await response.json(), expectedMonths);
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
  widgetAnnouncement.textContent = `Income loaded. ${monthLabel(rows.at(-1).month)}: ${labels.at(-1)} month to date.`;
}

async function loadIncome() {
  if (loading) return;
  loading = true;
  widget.setAttribute('aria-busy', 'true');
  state.hidden = false;
  status.textContent = 'Loading income…';
  widgetAnnouncement.textContent = status.textContent;
  retry.hidden = true;
  try {
    renderIncome(await requestIncome({expectedMonths: 3}));
  } catch {
    status.textContent = 'Income is temporarily unavailable.';
    widgetAnnouncement.textContent = status.textContent;
    retry.hidden = false;
  } finally {
    loading = false;
    widget.setAttribute('aria-busy', 'false');
  }
}

const historyChart = createIncomeChart({
  svg: document.getElementById('income-history-chart'),
  tooltip: document.getElementById('income-history-tooltip'),
  monthLabel, formatIncome,
});

function renderHistory(rows, range = null) {
  const labels = rows.map(formatIncome);
  const tableRows = rows.map((row, index) => {
    const tr = document.createElement('tr');
    const month = document.createElement('th');
    month.scope = 'row';
    month.textContent = monthLabel(row.month);
    const amount = document.createElement('td');
    amount.textContent = labels[index];
    tr.append(month, amount);
    return tr;
  });
  document.getElementById('income-history-rows').replaceChildren(...tableRows);
  document.getElementById('income-history-period').textContent = rows.length === 1
    ? monthLabel(rows[0].month)
    : `${monthLabel(rows[0].month)} – ${monthLabel(rows.at(-1).month)}`;
  document.getElementById('income-history-currency').textContent = Money.label(rows[0].currency);
  document.getElementById('income-history-caption').textContent = range
    ? `Monthly totals for ${dateLabel(range.start)} – ${dateLabel(range.end)} (both dates included).`
    : 'The current month includes income through today in America/New_York.';
  historyContent.hidden = false;
  historyChart.render(rows);
}

async function loadHistory(range = null) {
  historyRequest?.abort();
  const requestedRange = range ? {...range} : null;
  lastRequestedRange = requestedRange;
  const controller = new AbortController();
  historyRequest = controller;
  clearRangeError();
  applyRange.disabled = true;
  historyRetry.disabled = true;
  historyPanel.setAttribute('aria-busy', 'true');
  historyStatus.textContent = 'Loading income…';
  historyAnnouncement.textContent = historyStatus.textContent;
  historyStatus.hidden = false;
  historyRetry.hidden = true;
  try {
    const rows = await requestIncome({signal: controller.signal, range: requestedRange});
    if (controller.signal.aborted || !dialog.open) return;
    renderHistory(rows, requestedRange);
    historyAnnouncement.textContent = `Income updated. ${document.getElementById('income-history-period').textContent}. ${rows.length} monthly ${rows.length === 1 ? 'total' : 'totals'}.`;
    historyStatus.hidden = true;
  } catch (error) {
    if (controller.signal.aborted || !dialog.open) return;
    if (error instanceof IncomeRequestError && error.status === 400) {
      historyStatus.hidden = true;
      showRangeError(error.message);
    } else {
      historyStatus.textContent = 'Income is temporarily unavailable.';
      historyAnnouncement.textContent = historyStatus.textContent;
      historyRetry.hidden = false;
    }
  } finally {
    if (historyRequest === controller) {
      historyRequest = null;
      applyRange.disabled = false;
      historyRetry.disabled = false;
      historyPanel.setAttribute('aria-busy', 'false');
    }
  }
}

historyButton.addEventListener('click', () => {
  if (dialog.open) return;
  rangeForm.reset();
  document.getElementById('income-history-values').open = false;
  historyContent.hidden = true;
  historyChart.clear();
  dialog.showModal();
  dialog.scrollTop = 0;
  // Show the widget's default history while the required fresh request loads.
  if (displayedIncome) renderHistory(displayedIncome.rows);
  loadHistory();
});
document.getElementById('income-history-close').addEventListener('click', () => dialog.close());
dialog.addEventListener('keydown', event => {
  if (event.key !== 'Tab') return;
  const controls = [...dialog.querySelectorAll('button:not(:disabled), input:not(:disabled), summary, [tabindex="0"]')]
    .filter(node => node.getClientRects().length > 0);
  const first = controls[0], last = controls.at(-1);
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault();
    last.focus();
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault();
    first.focus();
  }
});
dialog.addEventListener('click', event => {
  const bounds = dialog.getBoundingClientRect();
  if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right
      || event.clientY < bounds.top || event.clientY > bounds.bottom)) dialog.close();
});
dialog.addEventListener('close', () => {
  // A queued close event must not clear a dialog that has already reopened.
  if (dialog.open) return;
  historyRequest?.abort();
  historyRequest = null;
  applyRange.disabled = false;
  historyPanel.setAttribute('aria-busy', 'false');
  historyAnnouncement.textContent = '';
  historyChart.clear();
  historyButton.focus({preventScroll: true});
});
rangeForm.addEventListener('submit', event => {
  event.preventDefault();
  if (historyRequest) return;
  clearRangeError();
  const start = startInput.value, end = endInput.value;
  const invalidInputs = [startInput, endInput].filter(input => !validDate(input.value));
  if (invalidInputs.length || start > end) {
    historyStatus.hidden = true;
    historyRetry.hidden = true;
    const fields = invalidInputs.length ? invalidInputs : [startInput, endInput];
    showRangeError('Invalid date range.', fields);
    fields[0].focus();
    return;
  }
  loadHistory({start, end});
});
startInput.addEventListener('input', clearRangeError);
endInput.addEventListener('input', clearRangeError);
historyRetry.addEventListener('click', () => {
  if (!historyRequest) loadHistory(lastRequestedRange);
});
historyButton.hidden = false;

retry.addEventListener('click', loadIncome);
new ResizeObserver(() => {
  if (displayedIncome) drawTrend(displayedIncome.rows, displayedIncome.labels);
}).observe(trend);
new ResizeObserver(([entry]) => {
  dialog.style.setProperty('--income-header-height', `${entry.target.getBoundingClientRect().height}px`);
}).observe(dialog.querySelector('.income-dialog-header'));
loadIncome();
