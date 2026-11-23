import * as Money from './money.js';

const svgNamespace = 'http://www.w3.org/2000/svg';

function element(name, attributes, text) {
  const node = document.createElementNS(svgNamespace, name);
  for (const [key, value] of Object.entries(attributes)) node.setAttribute(key, String(value));
  if (text !== undefined) node.textContent = text;
  return node;
}

function balanceScale(points, precision) {
  // Numbers are used for chart coordinates. The table renders the API's exact decimal strings.
  const balances = points.flatMap(point => [point.balance, point.principal]);
  const min = Math.min(0, ...balances);
  const max = Math.max(0, ...balances);
  const idealStep = (max - min || 4) / 4;
  const magnitude = 10 ** Math.floor(Math.log10(idealStep));
  const factor = [1, 2, 2.5, 5, 10].find(value => value * magnitude >= idealStep);
  const units = 10 ** precision;
  const step = Math.max(1, Math.ceil(factor * magnitude * units)) / units;
  const first = Math.floor(min / step);
  const last = max === min ? first + 4 : Math.ceil(max / step);
  return Array.from({length: last - first + 1}, (_, index) => (first + index) * step);
}

export function createProjectionChart(svg) {
  let chart;

  function draw() {
    const bounds = svg.getBoundingClientRect();
    if (!chart || !bounds.width || !bounds.height) return;

    const {points, ticks, tickLabels, description} = chart;
    const width = Math.round(bounds.width);
    const height = Math.round(bounds.height);
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);

    const probe = element('text', {class: 'projection-axis', visibility: 'hidden'});
    svg.append(probe);
    const measure = text => {
      probe.textContent = text;
      return probe.getComputedTextLength();
    };
    const left = Math.min(Math.ceil(Math.max(...tickLabels.map(measure))) + 12, width * .4);
    const right = width - 5;
    const top = 9;
    const bottom = height - 29;
    const yearLabelWidth = measure(String(points.at(-1).year));
    probe.remove();

    const x = index => left + index / (points.length - 1) * (right - left);
    const y = value => bottom - (value - ticks[0]) / (ticks.at(-1) - ticks[0]) * (bottom - top);
    const grid = element('g', {});
    ticks.forEach((tick, index) => {
      const lineY = y(tick);
      grid.append(
        element('line', {x1: left, x2: right, y1: lineY, y2: lineY, class: 'projection-grid'}),
        element('text', {x: left - 8, y: lineY + 4, 'text-anchor': 'end', class: 'projection-axis'}, tickLabels[index]),
      );
    });

    const labelCount = Math.min(points.length, 5, Math.max(2, 1 + Math.floor((right - left) / (yearLabelWidth + 18))));
    for (let i = 0; i < labelCount; i++) {
      const index = Math.round(i / (labelCount - 1) * (points.length - 1));
      const anchor = i === 0 ? 'start' : i === labelCount - 1 ? 'end' : 'middle';
      grid.append(element('text', {
        x: x(index), y: height - 8, 'text-anchor': anchor, class: 'projection-axis',
      }, points[index].year));
    }

    const line = (field, className) => element('polyline', {
      points: points.map((point, index) => `${x(index)},${y(point[field])}`).join(' '),
      class: className,
    });
    svg.replaceChildren(
      element('title', {id: 'projection-chart-title'}, 'Investment growth by year'),
      element('desc', {id: 'projection-chart-description'}, description),
      grid,
      line('principal', 'projection-principal-line'),
      line('balance', 'projection-balance-line'),
      element('circle', {cx: right, cy: y(points.at(-1).balance), r: 3.5, class: 'projection-balance-end'}),
    );
  }

  new ResizeObserver(draw).observe(svg);

  return (rows, currency, formatAmount) => {
    const points = rows.map(({year, balance, contributedPrincipal}) => ({
      year, balance: Number(balance), principal: Number(contributedPrincipal),
    }));
    const precision = Money.precision(currency);
    const ticks = balanceScale(points, precision);
    const formatAxis = new Intl.NumberFormat('en-US', {
      notation: 'compact',
      minimumFractionDigits: 0,
      maximumFractionDigits: precision,
      ...(currency === 'SLUSHIE' ? {} : {style: 'currency', currency, currencyDisplay: 'narrowSymbol'}),
    });
    const target = rows.at(-1);
    chart = {
      points,
      ticks,
      tickLabels: ticks.map(value => formatAxis.format(value)),
      description: `From ${rows[0].year} to ${target.year}. Projected balance ends at ${formatAmount(target.balance)}. Starting balance plus additions ends at ${formatAmount(target.contributedPrincipal)}. The year-by-year table lists the full values.`,
    };
    draw();
  };
}
