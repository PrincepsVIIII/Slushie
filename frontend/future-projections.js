import * as Money from './money.js';
import {createProjectionChart} from './future-projection-chart.js';

const endpoint = 'api/future_projections.php';
const byId = id => document.getElementById(id);
const dialog = byId('future-projections-dialog');
const form = byId('projection-form');
const closeButton = byId('projection-close');
const contribution = byId('projection-monthly');
const year = byId('projection-year');
const strategy = byId('projection-strategy');
const banks = byId('projection-banks');
const bankOptions = byId('projection-bank-options');
const content = byId('projection-content');
const update = byId('projection-update');
const announcement = byId('projection-announcement');
const requestError = byId('projection-request-error');
const errorMessage = byId('projection-error-message');
const retry = byId('projection-retry');
const reload = byId('projection-reload');
const yearlyValues = byId('projection-years');
const renderGrowthChart = createProjectionChart(byId('projection-growth-chart'));

const fields = {
  monthlyContribution: [contribution, byId('projection-monthly-error')],
  targetYear: [year, byId('projection-year-error')],
  strategy: [strategy, byId('projection-strategy-error')],
  bankAccountIds: [banks, byId('projection-bank-error')],
};

let projection;
let request;

function showFieldError(name, message = '') {
  const [field, error] = fields[name];
  error.textContent = message;
  error.hidden = !message;
  if (message) {
    field.setAttribute('aria-invalid', 'true');
    (field === banks ? bankOptions.querySelector('input') : field)?.focus();
  } else {
    field.removeAttribute('aria-invalid');
  }
}

function showRequestError(message = '', action) {
  requestError.hidden = !message;
  errorMessage.textContent = message;
  retry.hidden = action !== 'retry';
  reload.hidden = action !== 'reload';
}

function formatAmount(amount, currency) {
  const formatted = Money.format(amount, currency);
  if (currency !== 'USD') return formatted;
  const symbol = Money.context.currencies.find(item => item.code === currency).symbol;
  const dollars = formatted.replace(/(?:\.00)? USD$/, '');
  return dollars.startsWith('-') ? '-' + symbol + dollars.slice(1) : symbol + dollars;
}

function strategyLabel(key, strategies) {
  return key === 'growth' ? 'Aggressive' : strategies[key].label;
}

function selectedBanks() {
  return [...bankOptions.querySelectorAll('input:checked')].map(input => Number(input.value));
}

function updateDraftNote() {
  const {inputs} = projection;
  const selected = selectedBanks();
  const isApplied = Money.parse(contribution.value, true) === inputs.monthlyContribution
    && year.value.trim() === String(inputs.targetYear)
    && strategy.value === inputs.strategy
    && selected.length === inputs.bankAccountIds.length
    && selected.every(id => inputs.bankAccountIds.includes(id));
  byId('projection-draft-note').hidden = isApplied;
}

function populateForm(data) {
  const {currency, inputs, strategies} = data;
  contribution.value = inputs.monthlyContribution;
  contribution.inputMode = Money.precision(currency) === 0 ? 'numeric' : 'decimal';
  byId('projection-monthly-help').textContent = `${Money.label(currency)} added at the end of each month.`;
  year.value = inputs.targetYear;
  strategy.replaceChildren(...Object.entries(strategies).map(([key, item]) =>
    new Option(`${strategyLabel(key, strategies)} · ${item.annualReturnPercent}%`, key)
  ));
  strategy.value = inputs.strategy;

  bankOptions.replaceChildren(...data.bankAccounts.map(account => {
    const label = document.createElement('label');
    const input = document.createElement('input');
    const name = document.createElement('span');
    input.type = 'checkbox';
    input.name = 'bankAccountIds';
    input.value = account.id;
    input.checked = inputs.bankAccountIds.includes(account.id);
    name.textContent = account.name;
    label.append(input, name);
    return label;
  }));
  banks.hidden = data.bankAccounts.length === 0;
}

function renderYearlyValues(rows, money) {
  const tableRows = rows.map(({year, balance, contributedPrincipal}) => {
    const row = document.createElement('tr');
    const heading = document.createElement('th');
    heading.scope = 'row';
    heading.textContent = year;
    row.append(heading);
    row.insertCell().textContent = money(balance);
    row.insertCell().textContent = money(contributedPrincipal);
    return row;
  });
  byId('projection-year-rows').replaceChildren(...tableRows);
}

function renderProjection(data) {
  if (!projection) populateForm(data);
  const {currency, inputs, strategies} = data;
  const money = amount => formatAmount(amount, currency);
  const sources = [];
  if (data.investmentAccountCount > 0) sources.push('your Investments accounts');
  const bankCount = inputs.bankAccountIds.length;
  if (bankCount > 0) sources.push(`${bankCount} selected bank ${bankCount === 1 ? 'account' : 'accounts'}`);

  byId('projection-year-help').textContent = `Choose a year from ${data.minTargetYear} to ${data.maxTargetYear}.`;
  byId('projection-starting-balance').textContent = money(data.startingBalance);
  byId('projection-source').textContent = sources.length
    ? 'From ' + sources.join(' and ')
    : 'No balances included. You can project from zero.';
  byId('projection-estimate-heading').textContent = `Estimated balance in ${inputs.targetYear}`;
  byId('projection-estimate').textContent = money(data.projectedBalance);
  const label = strategyLabel(inputs.strategy, strategies);
  const rate = strategies[inputs.strategy].annualReturnPercent;
  byId('projection-assumptions').textContent = `${money(inputs.monthlyContribution)} / month · ${label} · ${rate}% illustrative annual return`;
  byId('projection-start-label').textContent = bankCount ? 'Starting balance' : 'Starting investments';
  byId('projection-breakdown-start').textContent = money(data.startingBalance);
  byId('projection-breakdown-additions').textContent = money(data.totalContributions);
  byId('projection-breakdown-growth').textContent = money(data.estimatedGrowth);
  projection = data;
  content.hidden = false;
  renderGrowthChart(data.yearlyBalances, currency, money);
  renderYearlyValues(data.yearlyBalances, money);
  updateDraftNote();
  announcement.textContent = `Estimated balance in ${inputs.targetYear}: ${money(data.projectedBalance)}.`;
}

function setLoading(loading) {
  byId('projection-loading').hidden = !loading;
  update.setAttribute('aria-disabled', String(loading));
  if (loading) announcement.textContent = 'Loading projection.';
}

async function loadProjection(parameters) {
  if (request) return;
  if (document.activeElement === retry) (projection ? update : closeButton).focus();
  showRequestError();
  setLoading(true);
  const controller = new AbortController();
  request = controller;
  try {
    const url = parameters ? `${endpoint}?${parameters}` : endpoint;
    const response = await fetch(url, {
      credentials: 'same-origin',
      headers: {Accept: 'application/json'},
      cache: 'no-store',
      signal: controller.signal,
    });
    const data = await response.json().catch(() => null);
    if (controller.signal.aborted || !dialog.open) return;
    announcement.textContent = '';
    if (response.status === 409 || (response.ok && data?.currency && data.currency !== Money.currency)) {
      showRequestError('Your currency settings changed. Reload Accounts to continue.', 'reload');
    } else if (response.status === 401) {
      showRequestError('Your session expired. Reload Accounts to sign in again.', 'reload');
    } else if (response.status === 400 && Object.hasOwn(fields, data?.field) && data.error) {
      showFieldError(data.field, data.error);
    } else if (response.ok && data?.inputs && Array.isArray(data.yearlyBalances) && data.yearlyBalances.length > 1) {
      renderProjection(data);
    } else {
      showRequestError('Could not load the projection. Try again.', 'retry');
    }
  } catch (error) {
    if (!controller.signal.aborted && dialog.open) {
      announcement.textContent = '';
      showRequestError('Could not load the projection. Try again.', 'retry');
    }
  } finally {
    if (request === controller) {
      request = null;
      setLoading(false);
    }
  }
}

form.addEventListener('submit', event => {
  event.preventDefault();
  if (!projection || request) return;
  showRequestError();
  Object.keys(fields).forEach(name => showFieldError(name));
  const amount = Money.parse(contribution.value, true);
  if (amount === null) {
    showFieldError('monthlyContribution', Money.inputError(contribution));
    return;
  }
  const target = year.value.trim();
  const {minTargetYear, maxTargetYear} = projection;
  if (!/^\d{4}$/.test(target) || Number(target) < minTargetYear || Number(target) > maxTargetYear) {
    showFieldError('targetYear', `Target year must be between ${minTargetYear} and ${maxTargetYear}.`);
    return;
  }
  const parameters = new URLSearchParams({
    monthlyContribution: amount, targetYear: target, strategy: strategy.value, inputCurrency: Money.currency,
  });
  selectedBanks().forEach(id => parameters.append('bankAccountIds[]', id));
  loadProjection(parameters);
});

form.addEventListener('input', event => {
  const name = event.target.name;
  if (Object.hasOwn(fields, name)) showFieldError(name);
  if (projection) updateDraftNote();
});
retry.addEventListener('click', () => projection ? form.requestSubmit() : loadProjection());
reload.addEventListener('click', () => location.reload());
closeButton.addEventListener('click', () => dialog.close());

function toggleMenu(open) {
  const menu = byId('projection-menu');
  if (!menu) return;
  menu.hidden = !open;
  byId('projection-menu-toggle').setAttribute('aria-expanded', String(open));
}

// Account cards are rebuilt after loading or editing accounts.
document.addEventListener('click', event => {
  if (event.target.closest('#projection-menu-toggle')) {
    toggleMenu(byId('projection-menu').hidden);
  } else if (event.target.closest('#projection-open')) {
    toggleMenu(false);
    byId('projection-menu-toggle').focus({preventScroll: true});
    request?.abort();
    request = null;
    projection = null;
    content.hidden = true;
    yearlyValues.open = false;
    Object.keys(fields).forEach(name => showFieldError(name));
    dialog.showModal();
    dialog.scrollTop = 0;
    loadProjection();
  } else if (!event.target.closest('.projection-actions')) {
    toggleMenu(false);
  }
});

document.addEventListener('keydown', event => {
  const menu = byId('projection-menu');
  if (event.key !== 'Escape' || !menu || menu.hidden) return;
  toggleMenu(false);
  byId('projection-menu-toggle').focus({preventScroll: true});
});

dialog.addEventListener('keydown', event => {
  if (event.key !== 'Tab') return;
  const controls = [...dialog.querySelectorAll('button, input, select, summary')]
    .filter(control => !control.disabled && control.getClientRects().length > 0);
  const first = controls[0];
  const last = controls.at(-1);
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault();
    last.focus();
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault();
    first.focus();
  }
});

dialog.addEventListener('close', () => {
  if (dialog.open) return;
  request?.abort();
  request = null;
  setLoading(false);
  announcement.textContent = '';
  byId('projection-menu-toggle')?.focus({preventScroll: true});
});
