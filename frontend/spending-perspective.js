// Spending in Perspective reads its own proposed endpoint, independently of
// category trends. Monetary values and estimated unit prices arrive converted
// by PHP; all division and quarter rounding below use scaled BigInts.
import * as Money from './money.js';

const content = document.getElementById('spending-perspective-content');
const month = document.getElementById('spending-perspective-month');
const categoryOpener = document.getElementById('spending-essential-open');
const categoryDialog = document.getElementById('spending-essential-dialog');
const categoryForm = document.getElementById('spending-essential-form');
const categoryList = document.getElementById('spending-essential-categories');
const categoryCancel = document.getElementById('spending-essential-cancel');
const categorySave = document.getElementById('spending-essential-save');
const categoryError = document.getElementById('spending-essential-error');
const categoryStatus = document.getElementById('spending-essential-status');
const fractionNames = ['', 'quarter', 'half', 'three-quarter'];
const fractionLabels = ['', '¼', '½', '¾'];
const spriteLimit = 48;
let selectedIndex = 0;
let loading = false;
let saving = false;
let savedData = null;
let savedConfig = null;

async function requestJson(url, options = {}) {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 15000);
  try {
    const response = await fetch(url, {
      method: 'GET', credentials: 'same-origin', cache: 'no-store', ...options,
      headers: {Accept: 'application/json', ...options.headers}, signal: controller.signal,
    });
    if (response.status !== 200) throw new Error('Comparison request failed.');
    return await response.json();
  } finally {
    clearTimeout(timer);
  }
}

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

function expenseCategories(data) {
  return [...new Set(data.availableCategories)].filter(category => category !== 'Income');
}

function openCategories() {
  if (!savedData || loading || saving || categoryDialog.open) return;
  const selected = new Set(savedData.essentialCategories);
  const categories = expenseCategories(savedData);
  categoryError.hidden = true;
  categoryStatus.textContent = '';
  categoryList.replaceChildren();
  for (const category of categories) {
    const label = element('label', 'perspective-category');
    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.name = 'essentialCategories';
    checkbox.value = category;
    checkbox.checked = selected.has(category);
    label.append(checkbox, element('span', '', category));
    categoryList.append(label);
  }
  if (categories.length === 0) {
    categoryList.append(element('p', 'perspective-category-empty', 'No expense categories are available yet.'));
  }
  categoryDialog.showModal();
  (categoryList.querySelector('input') || categoryCancel).focus();
}

function setSaving(value) {
  saving = value;
  categoryForm.setAttribute('aria-busy', String(value));
  categoryForm.querySelectorAll('input, button').forEach(control => { control.disabled = value; });
  categorySave.textContent = value ? 'Saving…' : 'Save';
  categoryStatus.textContent = value ? 'Saving essential categories…' : '';
}

async function saveCategories(event) {
  event.preventDefault();
  if (saving || !categoryDialog.open || !savedData) return;
  const available = new Set(expenseCategories(savedData));
  const selected = [...new Set([...categoryList.querySelectorAll('input:checked')]
    .map(input => input.value).filter(category => available.has(category)))];
  categoryError.hidden = true;
  setSaving(true);
  try {
    // Bootstrap a fresh session token for every save/retry, including sessions
    // that have changed since the comparison was initially loaded.
    const token = await requestJson('api/csrf.php');
    if (!token || typeof token.csrfToken !== 'string' || !/^[0-9a-f]{64}$/.test(token.csrfToken)) {
      throw new Error('Invalid CSRF token.');
    }
    const data = validateResponse(await requestJson('api/spending_perspective.php', {
      method: 'PATCH',
      headers: {'Content-Type': 'application/json', 'X-CSRF-Token': token.csrfToken},
      body: JSON.stringify({essentialCategories: selected}),
    }), savedConfig.currency);
    render(data, savedConfig);
    savedData = data;
    categoryDialog.close();
  } catch {
    // Keep both the draft checkboxes and the previously rendered card intact.
    categoryError.hidden = false;
  } finally {
    setSaving(false);
    if (categoryDialog.open) categorySave.focus({preventScroll: true});
  }
}

if (categoryOpener && categoryDialog && categoryForm) {
  categoryOpener.addEventListener('click', openCategories);
  categoryForm.addEventListener('submit', saveCategories);
  categoryCancel.addEventListener('click', () => { if (!saving) categoryDialog.close(); });
  categoryDialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
  categoryDialog.addEventListener('keydown', event => {
    if (event.key !== 'Tab') return;
    const controls = [...categoryForm.querySelectorAll('input:not(:disabled), button:not(:disabled)')];
    const first = controls[0];
    const last = controls.at(-1);
    if (!first) {
      event.preventDefault();
    } else if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });
  categoryDialog.addEventListener('click', event => {
    const bounds = categoryDialog.getBoundingClientRect();
    if (!saving && event.target === categoryDialog
      && (event.clientX < bounds.left || event.clientX > bounds.right
        || event.clientY < bounds.top || event.clientY > bounds.bottom)) categoryDialog.close();
  });
  categoryDialog.addEventListener('close', () => {
    // Ignore an older close event if the dialog has already reopened.
    if (categoryDialog.open) return;
    categoryList.replaceChildren();
    categoryError.hidden = true;
    categoryOpener.focus({preventScroll: true});
  });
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
  if (categoryOpener) categoryOpener.disabled = true;
  content.setAttribute('aria-busy', 'true');
  const status = element('p', 'note', 'Loading your spending comparison…');
  status.setAttribute('role', 'status');
  content.replaceChildren(status);
  try {
    const config = readConfiguration();
    const data = validateResponse(await requestJson('api/spending_perspective.php'), config.currency);
    render(data, config);
    savedData = data;
    savedConfig = config;
    if (categoryOpener) categoryOpener.disabled = false;
  } catch {
    savedData = null;
    savedConfig = null;
    showFailure();
  } finally {
    loading = false;
    content.setAttribute('aria-busy', 'false');
    if (restoreFocus) content.querySelector('button')?.focus({preventScroll: true});
  }
}

if (content && month) load();
