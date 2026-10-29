import * as Money from './money.js';

// One authenticated response supplies both Spending Analytics views.
const rows = document.getElementById('trend-rows');
const categoryContent = document.getElementById('spending-category-content');
const categoryMonth = document.getElementById('spending-category-month');
const panels = [categoryContent, rows];
const svgNamespace = 'http://www.w3.org/2000/svg';
const categoryColors = ['#ff8968', '#97cfb3', '#8db9ef', '#d6a0df', '#e8c77a', '#80d3d6', '#e998b5', '#b4c986'];
let loading = false;
let disposeCategoryChart = () => {};

class SpendingRequestError extends Error {
  constructor(status) {
    super('HTTP ' + status);
    this.status = status;
  }
}

async function fetchCategoryTrends() {
  const response = await fetch('api/category_trends.php', { credentials: 'same-origin' });
  if (!response.ok) throw new SpendingRequestError(response.status);
  const data = await response.json();
  if (!data || !/^[1-9]\d{3}-(0[1-9]|1[0-2])$/.test(data.month)
    || typeof data.currency !== 'string' || !/^(?:[A-Z]{3}|SLUSHIE)$/.test(data.currency)
    || !Array.isArray(data.categories) || data.categories.some(entry =>
    !entry || typeof entry.category !== 'string'
    || !Number.isFinite(entry.this_month) || !Number.isFinite(entry.last_month)
    || !['up', 'down', 'same', 'new'].includes(entry.direction)
    || (entry.change_percent !== null && !Number.isFinite(entry.change_percent))
  )) throw new Error('Invalid spending response.');
  return data;
}

// Card #227: fill the month-over-month box from api/category_trends.php (#267)
function changeText(entry) {
  if (entry.direction === 'new') return 'New this month';
  if (entry.direction === 'same') return 'No change from last month';
  const pct = Math.abs(entry.change_percent);
  return (entry.direction === 'up' ? 'Up ' : 'Down ') + pct + '% from last month';
}

function money(amount, currency) {
  try {
    return amount.toLocaleString('en-US', { style: 'currency', currency });
  } catch (err) {
    return amount.toFixed(2) + ' ' + currency;
  }
}

// Two bars on the category's line: last month and this month, scaled so the
// bigger of the two fills the track.
function barsFor(entry, currency) {
  const bars = document.createElement('div');
  bars.className = 'bars';
  const biggest = Math.max(entry.last_month, entry.this_month);
  [['Last month', entry.last_month, 'last'], ['This month', entry.this_month, 'this ' + entry.direction]]
    .forEach(([label, amount, kind]) => {
      const line = document.createElement('div');
      line.className = 'bar-row';
      const name = document.createElement('span');
      name.textContent = label;
      const track = document.createElement('div');
      track.className = 'track';
      track.setAttribute('role', 'img');
      track.setAttribute('aria-label', label + ': ' + money(amount, currency));
      const fill = document.createElement('span');
      fill.className = 'fill ' + kind;
      fill.style.width = (biggest > 0 ? Math.round(amount / biggest * 100) : 0) + '%';
      track.append(fill);
      line.append(name, track);
      bars.append(line);
    });
  return bars;
}

function showNote(rows, text) {
  const note = document.createElement('div');
  note.className = 'note';
  note.setAttribute('role', 'status');
  const message = document.createElement('p');
  message.textContent = text;
  note.append(message);
  rows.replaceChildren(note);
  return note;
}

function renderTrends(data) {
  if (data.categories.length === 0) {
    showNote(rows, 'No spending this month or last month yet.');
    return;
  }
  rows.replaceChildren(...data.categories.map(entry => {
    const row = document.createElement('div');
    row.className = 'trend';
    row.dataset.category = entry.category;
    const cat = document.createElement('div');
    cat.className = 'cat';
    cat.textContent = entry.category;
    const amt = document.createElement('div');
    amt.className = 'amt';
    amt.textContent = money(entry.this_month, data.currency || 'USD');
    const chg = document.createElement('div');
    chg.className = 'chg ' + entry.direction;
    chg.textContent = changeText(entry);
    row.append(cat, amt, barsFor(entry, data.currency || 'USD'), chg);
    return row;
  }));
}

function categoryNumber(amount, currency) {
  // The API has already converted amounts. Only format the selected currency.
  const places = currency === 'SLUSHIE' ? 2 : new Intl.NumberFormat('en-US', {
    style: 'currency', currency,
  }).resolvedOptions().maximumFractionDigits;
  return new Intl.NumberFormat('en-US', {
    minimumFractionDigits: places, maximumFractionDigits: places,
  }).format(amount);
}

function categoryAmount(amount, currency) {
  return categoryNumber(amount, currency) + ' ' + Money.label(currency);
}

function svgElement(name, attributes) {
  const element = document.createElementNS(svgNamespace, name);
  for (const [key, value] of Object.entries(attributes)) element.setAttribute(key, value);
  return element;
}

function connectCategoryInteractions(plot, svg, tooltip, slices) {
  const controller = new AbortController();
  const options = {signal: controller.signal};
  let selected = null;

  function positionTooltip() {
    if (!selected || tooltip.hidden) return;
    const bounds = svg.getBoundingClientRect();
    const plotBounds = plot.getBoundingClientRect();
    const x = bounds.left - plotBounds.left + selected.point[0] / 320 * bounds.width;
    const y = bounds.top - plotBounds.top + selected.point[1] / 320 * bounds.height;
    const width = tooltip.offsetWidth;
    const height = tooltip.offsetHeight;
    const above = y - height - 12;
    tooltip.style.left = Math.max(8, Math.min(plot.clientWidth - width - 8, x - width / 2)) + 'px';
    tooltip.style.top = Math.max(8, Math.min(plot.clientHeight - height - 8,
      above >= 8 ? above : y + 12)) + 'px';
  }

  function hideTooltip() {
    tooltip.hidden = true;
    if (selected) {
      selected.element.removeAttribute('data-active');
      selected.element.removeAttribute('aria-describedby');
    }
    selected = null;
  }

  function showTooltip(slice) {
    hideTooltip();
    selected = slice;
    tooltip.textContent = slice.label;
    tooltip.hidden = false;
    slice.element.setAttribute('data-active', 'true');
    slice.element.setAttribute('aria-describedby', tooltip.id);
    positionTooltip();
  }

  slices.forEach(slice => {
    const element = slice.element;
    element.addEventListener('pointerenter', event => {
      if (event.pointerType !== 'touch') showTooltip(slice);
    }, options);
    element.addEventListener('pointerleave', event => {
      // Keep the tooltip readable when the pointer moves onto it.
      if (event.pointerType !== 'touch' && !tooltip.contains(event.relatedTarget)) hideTooltip();
    }, options);
    element.addEventListener('focus', () => showTooltip(slice), options);
    element.addEventListener('blur', hideTooltip, options);
    element.addEventListener('click', () => {
      element.focus({preventScroll: true});
      showTooltip(slice);
    }, options);
    element.addEventListener('keydown', event => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        showTooltip(slice);
      }
    }, options);
  });
  plot.addEventListener('pointerleave', event => {
    if (event.pointerType !== 'touch') hideTooltip();
  }, options);
  tooltip.addEventListener('pointerleave', hideTooltip, options);
  document.addEventListener('pointerdown', event => {
    if (!plot.contains(event.target) || event.target === svg) hideTooltip();
  }, options);
  document.addEventListener('keydown', event => {
    // Hover tooltips must also dismiss when keyboard focus is elsewhere.
    if (event.key === 'Escape' && selected) {
      event.preventDefault();
      hideTooltip();
    }
  }, options);
  const resizeObserver = new ResizeObserver(positionTooltip);
  resizeObserver.observe(plot);

  return () => {
    hideTooltip();
    controller.abort();
    resizeObserver.disconnect();
  };
}

function renderCategoryChart(data) {
  const [year, month] = data.month.split('-').map(Number);
  categoryMonth.textContent = new Intl.DateTimeFormat('en-US', {
    month: 'long', year: 'numeric', timeZone: 'UTC',
  }).format(new Date(Date.UTC(year, month - 1, 1)));

  const categories = data.categories.filter(entry => entry.this_month > 0)
    .sort((a, b) => b.this_month - a.this_month || a.category.localeCompare(b.category, 'en'));
  if (categories.length === 0) {
    showNote(categoryContent, 'No spending to show yet.');
  } else {
    const total = Money.units(Money.add(categories.map(entry => entry.this_month)));
    const layout = document.createElement('div');
    layout.className = 'spending-category-layout';
    const plot = document.createElement('div');
    plot.className = 'spending-category-plot';
    const svg = svgElement('svg', {
      viewBox: '0 0 320 320', class: 'spending-category-pie', role: 'group',
      'aria-label': 'Spending by category. Focus a slice to read its amount and percentage. Press Escape to dismiss its tooltip.',
    });
    const tooltip = document.createElement('div');
    tooltip.id = 'spending-category-tooltip';
    tooltip.className = 'spending-category-tooltip';
    tooltip.setAttribute('role', 'tooltip');
    tooltip.hidden = true;
    const legend = document.createElement('ul');
    legend.className = 'spending-category-legend';
    const summary = document.createElement('div');
    summary.className = 'spending-category-total';
    const totalLabel = document.createElement('span');
    totalLabel.textContent = data.categories.some(entry => entry.this_month < 0) ? 'Shown spending' : 'Total spent';
    const totalValue = document.createElement('strong');
    totalValue.textContent = categoryNumber(Money.decimal(total), data.currency);
    const totalCurrency = document.createElement('span');
    totalCurrency.textContent = Money.label(data.currency);
    summary.append(totalLabel, totalValue, totalCurrency);
    const slices = [];
    let cumulative = 0n;
    const point = (angle, radius) => [160 + radius * Math.cos(angle), 160 + radius * Math.sin(angle)];
    categories.forEach((entry, index) => {
      const amount = Money.units(entry.this_month);
      const color = categoryColors[index] || `hsl(${(index * 137.508) % 360} 60% 65%)`;
      const middle = Number(cumulative * 2n + amount) / Number(total * 2n) * Math.PI * 2 - Math.PI / 2;
      let slice;
      if (categories.length === 1) {
        // Two closed circles with even-odd fill leave the center unpainted.
        slice = svgElement('path', {
          d: 'M 160 20 A 140 140 0 1 1 160 300 A 140 140 0 1 1 160 20 Z '
            + 'M 160 64 A 96 96 0 1 0 160 256 A 96 96 0 1 0 160 64 Z',
          fill: color, 'fill-rule': 'evenodd',
        });
      } else {
        // Angles use actual shares; independently rounded legend percentages
        // can add up to 99 or 101 without leaving a gap or overlap in the ring.
        const start = Number(cumulative) / Number(total) * Math.PI * 2 - Math.PI / 2;
        cumulative += amount;
        const end = Number(cumulative) / Number(total) * Math.PI * 2 - Math.PI / 2;
        const [startX, startY] = point(start, 140);
        const [endX, endY] = point(end, 140);
        const [innerStartX, innerStartY] = point(start, 96);
        const [innerEndX, innerEndY] = point(end, 96);
        const largeArc = amount * 2n > total ? 1 : 0;
        slice = svgElement('path', {
          d: `M ${startX} ${startY} A 140 140 0 ${largeArc} 1 ${endX} ${endY} `
            + `L ${innerEndX} ${innerEndY} A 96 96 0 ${largeArc} 0 ${innerStartX} ${innerStartY} Z`,
          fill: color,
        });
      }
      slice.dataset.category = entry.category;
      svg.append(slice);

      const percent = Number((amount * 100n + total / 2n) / total);
      const amountLabel = `${entry.category} ${categoryAmount(entry.this_month, data.currency)}`;
      slice.setAttribute('class', 'spending-category-slice');
      slice.setAttribute('tabindex', '0');
      slice.setAttribute('role', 'button');
      slice.setAttribute('aria-label', `${amountLabel} ${percent}%`);
      slice.setAttribute('vector-effect', 'non-scaling-stroke');
      slices.push({
        element: slice, label: amountLabel,
        point: point(middle, 118),
      });
      const item = document.createElement('li');
      const swatch = document.createElement('span');
      swatch.className = 'spending-category-swatch';
      swatch.style.backgroundColor = color;
      swatch.setAttribute('aria-hidden', 'true');
      const label = document.createElement('span');
      label.className = 'spending-category-name';
      label.textContent = entry.category + ' ';
      const value = document.createElement('span');
      value.className = 'spending-category-value';
      const amountText = document.createElement('span');
      amountText.textContent = categoryAmount(entry.this_month, data.currency) + ' ';
      const share = document.createElement('span');
      share.className = 'spending-category-share';
      share.textContent = percent + '%';
      value.append(amountText, share);
      item.append(swatch, label, value);
      legend.append(item);
    });
    plot.append(svg, summary, tooltip);
    layout.append(plot, legend);
    categoryContent.replaceChildren(layout);
    disposeCategoryChart = connectCategoryInteractions(plot, svg, tooltip, slices);
  }
  if (data.categories.some(entry => entry.this_month < 0)) {
    const explanation = document.createElement('p');
    explanation.className = 'spending-category-explanation';
    explanation.textContent = 'Categories with zero or negative net spending are excluded; percentages reflect positive category totals.';
    categoryContent.append(explanation);
  }
}

function renderAnalytics(data) {
  renderTrends(data);
  renderCategoryChart(data);
}

function showFailure(error) {
  for (const panel of panels) showPanelFailure(panel, error);
}

function showPanelFailure(panel, error) {
  if (error instanceof SpendingRequestError && error.status === 401) {
    const note = showNote(panel, 'Log in to view your spending.');
    const login = document.createElement('a');
    login.className = 'btn sm';
    login.href = 'frontend/login.php';
    login.textContent = 'Log in';
    note.append(login);
    return;
  }
  const note = showNote(panel, panel === rows
    ? 'Spending trends are unavailable right now.'
    : 'Spending by category is unavailable right now.');
  const retry = document.createElement('button');
  retry.type = 'button';
  retry.className = 'btn sm';
  retry.textContent = 'Retry';
  retry.addEventListener('click', loadAnalytics);
  note.append(retry);
}

async function loadAnalytics() {
  if (loading) return;
  loading = true;
  disposeCategoryChart();
  disposeCategoryChart = () => {};
  categoryMonth.textContent = '';
  for (const panel of panels) {
    panel.setAttribute('aria-busy', 'true');
    showNote(panel, 'Loading your spending…');
  }
  try {
    const data = await fetchCategoryTrends();
    renderAnalytics(data);
  } catch (error) {
    showFailure(error);
  } finally {
    loading = false;
    for (const panel of panels) panel.setAttribute('aria-busy', 'false');
  }
}

loadAnalytics();
