// Spending in Perspective reads its own proposed endpoint, independently of
// category trends. Monetary values and estimated unit prices arrive converted
// by PHP; all division and quarter rounding below use scaled BigInts.
import * as Money from './money.js';

const content = document.getElementById('spending-perspective-content');
const month = document.getElementById('spending-perspective-month');
const fractionNames = ['', 'quarter', 'half', 'three-quarter'];
const fractionLabels = ['', '¼', '½', '¾'];
const spriteLimit = 48;
let selectedIndex = 0;
let loading = false;

function decimal(value) {
  if (typeof value !== 'string' || !/^\d+(?:\.\d{1,12})?$/.test(value)) {
    throw new Error('Invalid comparison amount.');
  }
  return Money.units(value);
}

function readConfiguration() {
  const config = JSON.parse(document.getElementById('spending-perspective-config')?.textContent || 'null');
  const ids = ['slushie', 'rubber-duck', 'tiny-dinosaur'];
  if (!config || !Money.currency || config.currency !== Money.currency
    || !Array.isArray(config.objects) || config.objects.length !== ids.length) {
    throw new Error('Comparison prices are unavailable.');
  }
  Money.precision(config.currency);
  config.objects.forEach((object, index) => {
    if (!object || object.id !== ids[index]
      || typeof object.singular !== 'string' || !object.singular
      || typeof object.plural !== 'string' || !object.plural
      || decimal(object.unitPrice) <= 0n
      || !object.sprites || ['full', 'quarter', 'half', 'three-quarter'].some(key =>
        typeof object.sprites[key] !== 'string'
        || !/^frontend\/assets\/spending-perspective\/[a-z-]+\.png$/.test(object.sprites[key]))) {
      throw new Error('Invalid comparison prices or sprites.');
    }
  });
  return config;
}

function validateResponse(data, currency) {
  const categoryList = value => Array.isArray(value) && value.every(item => typeof item === 'string');
  if (!data || !/^[1-9]\d{3}-(0[1-9]|1[0-2])$/.test(data.month)
    || data.currency !== currency || !categoryList(data.essentialCategories)
    || !categoryList(data.availableCategories)) {
    throw new Error('Invalid spending comparison response.');
  }
  decimal(data.nonessentialTotal);
  return data;
}

function quarterText(quarters) {
  const whole = quarters / 4n;
  return (whole > 0n ? whole.toLocaleString('en-US') : '') + fractionLabels[Number(quarters % 4n)];
}

function objectLabel(object, quarters) {
  return quarters <= 4n ? object.singular : object.plural;
}

function element(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

function sprite(object, fraction) {
  const image = document.createElement('img');
  image.src = object.sprites[fraction];
  image.alt = '';
  image.width = 40;
  image.height = 40;
  image.decoding = 'async';
  // The readable quantity remains available even if an image cannot load.
  image.addEventListener('error', () => { image.style.visibility = 'hidden'; }, {once: true});
  return image;
}

function render(data, config) {
  const [year, monthNumber] = data.month.split('-').map(Number);
  month.textContent = new Intl.DateTimeFormat('en-US', {
    month: 'long', year: 'numeric', timeZone: 'UTC',
  }).format(new Date(Date.UTC(year, monthNumber - 1, 1)));

  const total = decimal(data.nonessentialTotal);
  const layout = element('div', 'perspective-layout');
  const summary = element('div', 'perspective-summary');
  summary.append(
    element('p', 'perspective-label', 'Nonessential spending'),
    element('p', 'perspective-total', Money.format(data.nonessentialTotal, data.currency))
  );
  const comparison = element('div', 'perspective-comparison');
  const heading = element('div', 'perspective-comparison-head');
  const quantity = element('p', 'perspective-equivalent');
  quantity.setAttribute('aria-live', 'polite');
  quantity.setAttribute('aria-atomic', 'true');
  const swap = element('button', 'btn perspective-swap', '⇄');
  swap.type = 'button';
  swap.disabled = total === 0n;
  const price = element('p', 'perspective-price');
  const sprites = element('div', 'perspective-sprites');
  sprites.setAttribute('aria-hidden', 'true');
  const remainder = element('p', 'perspective-remainder');
  heading.append(quantity, swap);
  comparison.append(heading, price, sprites, remainder);
  layout.append(summary, comparison);
  content.replaceChildren(layout);

  function updateComparison() {
    const object = config.objects[selectedIndex];
    const unitPrice = decimal(object.unitPrice);
    price.textContent = 'Estimated price: ' + Money.format(object.unitPrice, data.currency) + ' each';
    swap.setAttribute('aria-label', 'Show next comparison: ' + config.objects[(selectedIndex + 1) % config.objects.length].plural);
    sprites.replaceChildren();
    remainder.hidden = true;
    sprites.hidden = total === 0n;
    if (total === 0n) {
      quantity.textContent = 'No nonessential spending this month.';
      return;
    }

    // floor(total / price * 4 + 1/2), with exact integer tie-breaking.
    const quarters = (total * 8n + unitPrice) / (unitPrice * 2n);
    const tiny = quarters === 0n;
    const shownQuarters = tiny ? 1n : quarters;
    const rounded = total * 4n !== quarters * unitPrice;
    quantity.textContent = tiny
      ? 'Less than ¼ ' + object.singular
      : (rounded ? 'About ' : '') + quarterText(quarters) + ' ' + objectLabel(object, quarters);

    const whole = shownQuarters / 4n;
    const wholeToShow = Number(whole > BigInt(spriteLimit) ? BigInt(spriteLimit) : whole);
    for (let index = 0; index < wholeToShow; index++) sprites.append(sprite(object, 'full'));
    const fraction = Number(shownQuarters % 4n);
    if (fraction && wholeToShow < spriteLimit) sprites.append(sprite(object, fractionNames[fraction]));

    if (shownQuarters > BigInt(spriteLimit) * 4n) {
      const remaining = shownQuarters - BigInt(spriteLimit) * 4n;
      remainder.textContent = '+ ' + quarterText(remaining) + ' more ' + objectLabel(object, remaining);
      remainder.hidden = false;
    }
  }

  swap.addEventListener('click', () => {
    selectedIndex = (selectedIndex + 1) % config.objects.length;
    updateComparison();
  });
  updateComparison();
}

function showFailure() {
  month.textContent = '';
  const note = element('div', 'note');
  const message = element('p', '', 'Your spending comparison is unavailable right now.');
  message.setAttribute('role', 'status');
  const retry = element('button', 'btn sm', 'Retry');
  retry.type = 'button';
  retry.addEventListener('click', load);
  note.append(message, retry);
  content.replaceChildren(note);
}

async function load() {
  if (loading) return;
  loading = true;
  const restoreFocus = content.contains(document.activeElement);
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 15000);
  content.setAttribute('aria-busy', 'true');
  const status = element('p', 'note', 'Loading your spending comparison…');
  status.setAttribute('role', 'status');
  content.replaceChildren(status);
  try {
    const config = readConfiguration();
    const response = await fetch('api/spending_perspective.php', {
      method: 'GET', credentials: 'same-origin', cache: 'no-store',
      headers: {Accept: 'application/json'}, signal: controller.signal,
    });
    if (!response.ok) throw new Error('Comparison request failed.');
    render(validateResponse(await response.json(), config.currency), config);
  } catch {
    showFailure();
  } finally {
    clearTimeout(timer);
    loading = false;
    content.setAttribute('aria-busy', 'false');
    if (restoreFocus) content.querySelector('button')?.focus({preventScroll: true});
  }
}

if (content && month) load();
