import * as Money from './money.js';

const namespace = 'http://www.w3.org/2000/svg';

function element(name, attributes = {}, text) {
  const node = document.createElementNS(namespace, name);
  for (const [key, value] of Object.entries(attributes)) node.setAttribute(key, String(value));
  if (text !== undefined) node.textContent = text;
  return node;
}

function axisLabel(value, currency) {
  const options = {
    notation: 'compact', maximumFractionDigits: Math.abs(value) >= 1000 ? 2 : Money.precision(currency),
  };
  if (currency !== 'SLUSHIE') Object.assign(options, {style: 'currency', currency});
  return new Intl.NumberFormat('en-US', options).format(value);
}

function chartScale(rows) {
  const precision = Money.precision(rows[0].currency);
  const minimum = Math.min(0, ...rows.map(row => row.income));
  const maximum = Math.max(0, ...rows.map(row => row.income));
  const roughStep = (maximum - minimum || 4) / 4;
  const magnitude = 10 ** Math.floor(Math.log10(roughStep));
  const factor = [1, 2, 2.5, 5, 10].find(value => value * magnitude >= roughStep);
  const unit = 10 ** -precision;
  const step = Math.max(unit, Math.ceil(factor * magnitude / unit) * unit);
  const low = Math.floor(minimum / step) * step;
  const high = maximum === minimum ? low + step * 4 : Math.ceil(maximum / step) * step;
  const ticks = Array.from({length: Math.round((high - low) / step) + 1}, (_, i) => low + i * step);
  return {low, high, ticks};
}

export function createIncomeChart({svg, tooltip, monthLabel, formatIncome}) {
  let rows = [];
  let points = [];
  let geometry = null;
  let selected = null;
  let crosshair = null;
  let groups = [];

  function hideTooltip() {
    tooltip.hidden = true;
    crosshair?.setAttribute('visibility', 'hidden');
    if (selected !== null) groups[selected]?.removeAttribute('data-selected');
    selected = null;
  }

  function showTooltip(index) {
    if (!geometry || !points[index]) return;
    if (selected !== null) groups[selected]?.removeAttribute('data-selected');
    selected = index;
    groups[index].setAttribute('data-selected', 'true');
    tooltip.querySelector('span').textContent = monthLabel(rows[index].month);
    tooltip.querySelector('strong').textContent = formatIncome(rows[index]);
    tooltip.hidden = false;
    const point = points[index];
    const left = Math.max(4, Math.min(geometry.width - tooltip.offsetWidth - 4, point.x - tooltip.offsetWidth / 2));
    tooltip.style.left = `${left}px`;
    const above = point.y - tooltip.offsetHeight - 12;
    tooltip.style.top = `${above >= 4 ? above : Math.min(geometry.height - tooltip.offsetHeight - 4, point.y + 12)}px`;
    crosshair.setAttribute('x1', String(point.x));
    crosshair.setAttribute('x2', String(point.x));
    crosshair.setAttribute('visibility', 'visible');
  }

  function nearestPoint(event) {
    if (!geometry) return;
    const bounds = svg.getBoundingClientRect();
    const x = event.clientX - bounds.left;
    const y = event.clientY - bounds.top;
    if (x < geometry.left || x > geometry.right || y < geometry.top || y > geometry.bottom) {
      if (!svg.contains(document.activeElement)) hideTooltip();
      return;
    }
    const index = rows.length === 1 ? 0
      : Math.round((x - geometry.left) / (geometry.right - geometry.left) * (rows.length - 1));
    showTooltip(index);
  }

  function draw() {
    const width = Math.round(svg.getBoundingClientRect().width);
    const height = Math.round(svg.getBoundingClientRect().height);
    if (!rows.length || !width || !height) return;
    const focusedMonth = svg.contains(document.activeElement) ? document.activeElement.dataset.month : null;
    const scale = chartScale(rows);
    const tickLabels = scale.ticks.map(value => axisLabel(value, rows[0].currency));
    const left = Math.max(46, ...tickLabels.map(label => label.length * 7 + 16));
    const right = width - 18, top = 22, bottom = height - 42;
    geometry = {width, height, left, right, top, bottom};
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    const y = value => bottom - (value - scale.low) / (scale.high - scale.low) * (bottom - top);
    const x = index => rows.length === 1 ? (left + right) / 2 : left + index / (rows.length - 1) * (right - left);
    points = rows.map((row, i) => ({x: x(i), y: y(row.income)}));

    const title = element('title', {id: 'income-history-chart-title'}, 'Monthly income');
    const description = element('desc', {id: 'income-history-chart-description'},
      `Monthly income in ${Money.label(rows[0].currency)}. Focus a point to read its exact value. Use the left and right arrow keys to move between months, or view the monthly values table below.`);
    const definitions = element('defs');
    const gradient = element('linearGradient', {id: 'income-history-fill', x1: '0', y1: '0', x2: '0', y2: '1'});
    gradient.append(
      element('stop', {offset: '0%', 'stop-color': 'currentColor', 'stop-opacity': '.2'}),
      element('stop', {offset: '100%', 'stop-color': 'currentColor', 'stop-opacity': '.015'}),
    );
    definitions.append(gradient);

    const grid = element('g');
    scale.ticks.forEach((value, index) => {
      grid.append(
        element('line', {x1: left, x2: right, y1: y(value), y2: y(value), class: value === 0 ? 'income-chart-zero' : 'income-chart-grid'}),
        element('text', {x: left - 12, y: y(value) + 4, 'text-anchor': 'end', class: 'income-chart-axis'}, tickLabels[index]),
      );
    });
    const maxLabels = Math.max(2, Math.floor((right - left) / 76) + 1);
    const stride = Math.max(1, Math.ceil((rows.length - 1) / (maxLabels - 1)));
    const labelIndices = new Set([0, ...rows.map((_, i) => i).filter(i => i % stride === 0), rows.length - 1]);
    // Drop the penultimate tick when it would crowd the final month label.
    const indices = [...labelIndices].sort((a, b) => a - b);
    if (indices.length > 2 && x(indices.at(-1)) - x(indices.at(-2)) < 65) indices.splice(-2, 1);
    for (const index of indices) {
      grid.append(element('text', {
        x: x(index), y: height - 14, class: 'income-chart-axis',
        'text-anchor': rows.length === 1 ? 'middle' : index === 0 ? 'start' : index === rows.length - 1 ? 'end' : 'middle',
      }, monthLabel(rows[index].month)));
    }

    const coordinates = points.map(point => `${point.x},${point.y}`).join(' ');
    const area = element('path', {
      d: `M ${points[0].x},${y(0)} L ${coordinates} L ${points.at(-1).x},${y(0)} Z`,
      fill: 'url(#income-history-fill)',
    });
    const line = element('polyline', {points: coordinates, class: 'income-line'});
    crosshair = element('line', {y1: top, y2: bottom, class: 'income-chart-crosshair', visibility: 'hidden'});
    groups = rows.map((row, index) => {
      const group = element('g', {
        class: 'income-chart-point', tabindex: '0', role: 'button', 'data-index': index, 'data-month': row.month,
        'aria-label': `${monthLabel(row.month)}, ${formatIncome(row)}`, 'aria-describedby': tooltip.id,
      });
      group.append(
        element('circle', {cx: points[index].x, cy: points[index].y, r: 22, fill: 'transparent'}),
        element('circle', {cx: points[index].x, cy: points[index].y, r: 4, class: 'income-detail-marker'}),
      );
      return group;
    });
    svg.replaceChildren(title, description, definitions, grid, area, line, crosshair, ...groups);
    if (selected !== null) showTooltip(selected);
    if (focusedMonth) groups.find(group => group.dataset.month === focusedMonth)?.focus({preventScroll: true});
  }

  svg.addEventListener('pointermove', event => {
    if (event.pointerType !== 'touch') nearestPoint(event);
  });
  svg.addEventListener('pointerdown', event => {
    if (event.pointerType === 'touch') nearestPoint(event);
  });
  svg.addEventListener('pointerleave', event => {
    if (event.pointerType !== 'touch' && !svg.contains(document.activeElement)) hideTooltip();
  });
  svg.addEventListener('focusin', event => {
    const group = event.target.closest('[data-index]');
    if (group) showTooltip(Number(group.dataset.index));
  });
  svg.addEventListener('focusout', event => {
    if (!svg.contains(event.relatedTarget)) hideTooltip();
  });
  svg.addEventListener('keydown', event => {
    const group = event.target.closest('[data-index]');
    if (!group) return;
    const index = Number(group.dataset.index);
    const next = {ArrowLeft: Math.max(0, index - 1), ArrowRight: Math.min(rows.length - 1, index + 1), Home: 0, End: rows.length - 1}[event.key];
    if (next !== undefined) {
      event.preventDefault();
      groups[next].focus();
    } else if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      showTooltip(index);
    }
  });
  new ResizeObserver(() => {
    const bounds = svg.getBoundingClientRect();
    if (geometry && (Math.round(bounds.width) !== geometry.width || Math.round(bounds.height) !== geometry.height)) draw();
  }).observe(svg);

  return {
    render(nextRows) {
      hideTooltip();
      rows = nextRows;
      draw();
    },
    clear() {
      hideTooltip();
      rows = [];
      points = [];
      geometry = null;
      groups = [];
      svg.replaceChildren();
    },
  };
}
