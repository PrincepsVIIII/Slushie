import * as Money from './money.js';
import {createProjectionChart} from './future-projection-chart.js';

const endpoint = 'api/future_projections.php';
const byId = id => document.getElementById(id);
const form = byId('projection-form');
const contribution = byId('projection-monthly');
const year = byId('projection-year');
const strategy = byId('projection-strategy');
const picker = byId('projection-account-picker');
const content = byId('projection-content');
const update = byId('projection-update');
const announcement = byId('projection-announcement');
const requestError = byId('projection-request-error');
const errorMessage = byId('projection-error-message');
const retry = byId('projection-retry');
const reload = byId('projection-reload');
const renderGrowthChart = createProjectionChart(byId('projection-growth-chart'));

const accountGroups = {
  investmentAccountIds: {
    fieldset: byId('projection-investments'),
    options: byId('projection-investment-options'),
    responseKey: 'investmentAccounts',
  },
  bankAccountIds: {
    fieldset: byId('projection-banks'),
    options: byId('projection-bank-options'),
    responseKey: 'bankAccounts',
  },
};

const fields = {
  monthlyContribution: [contribution, byId('projection-monthly-error')],
  targetYear: [year, byId('projection-year-error')],
  strategy: [strategy, byId('projection-strategy-error')],
  investmentAccountIds: [accountGroups.investmentAccountIds.fieldset, byId('projection-investment-error')],
  bankAccountIds: [accountGroups.bankAccountIds.fieldset, byId('projection-bank-error')],
};

let projection;
let loading = false;

function showFieldError(name, message = '') {
  const [field, error] = fields[name];
  error.textContent = message;
  error.hidden = !message;
  if (message) {
    field.setAttribute('aria-invalid', 'true');
    if (Object.hasOwn(accountGroups, name)) {
      picker.open = true;
      (field.querySelector('button[aria-pressed="true"]') ?? field.querySelector('button'))?.focus();
    } else {
      field.focus();
    }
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

function selectedAccounts(field) {
  return [...accountGroups[field].options.querySelectorAll('button[aria-pressed="true"]')]
    .map(option => Number(option.dataset.accountId));
}

function setAccountIncluded(button, included) {
  button.setAttribute('aria-pressed', String(included));
  button.querySelector('.projection-account-state').textContent = included ? 'Included' : 'Include';
}

function updateSelectionCount() {
  const count = selectedAccounts('investmentAccountIds').length + selectedAccounts('bankAccountIds').length;
  byId('projection-selection-count').textContent = `${count} included`;
}

function updateDraftNote() {
  const {inputs} = projection;
  const sameAccounts = Object.keys(accountGroups).every(field => {
    const selected = selectedAccounts(field);
    return selected.length === inputs[field].length && selected.every(id => inputs[field].includes(id));
  });
  const isApplied = Money.parse(contribution.value, true) === inputs.monthlyContribution
    && year.value.trim() === String(inputs.targetYear)
    && strategy.value === inputs.strategy
    && sameAccounts;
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
}

function renderAccountPicker(data, money) {
  const focused = document.activeElement;
  for (const [field, group] of Object.entries(accountGroups)) {
    const accounts = data[group.responseKey];
    const selected = new Set(projection ? selectedAccounts(field) : data.inputs[field]);
    const focusedId = group.options.contains(focused) ? focused.dataset.accountId : null;
    const buttons = accounts.map(account => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'projection-account-option';
      button.dataset.accountId = account.id;
      const description = document.createElement('span');
      description.className = 'projection-account-description';
      const name = document.createElement('strong');
      name.textContent = account.name;
      const balance = document.createElement('span');
      balance.textContent = money(account.displayBalance);
      description.append(name, balance);
      const state = document.createElement('span');
      state.className = 'projection-account-state';
      state.setAttribute('aria-hidden', 'true');
      button.append(description, state);
      setAccountIncluded(button, selected.has(account.id));
      return button;
    });
    group.options.replaceChildren(...buttons);
    group.fieldset.hidden = !accounts.length;
    if (focusedId) buttons.find(button => button.dataset.accountId === focusedId)?.focus({preventScroll: true});
  }
  picker.hidden = data.investmentAccounts.length === 0 && data.bankAccounts.length === 0;
  updateSelectionCount();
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
  const investmentCount = inputs.investmentAccountIds.length;
  if (investmentCount && investmentCount === data.investmentAccounts.length) {
    sources.push('your Investments accounts');
  } else if (investmentCount) {
    sources.push(`${investmentCount} selected investment ${investmentCount === 1 ? 'account' : 'accounts'}`);
  }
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
  renderAccountPicker(data, money);
  projection = data;
  content.hidden = false;
  renderGrowthChart(data.yearlyBalances, currency, money);
  renderYearlyValues(data.yearlyBalances, money);
  updateDraftNote();
  announcement.textContent = `Estimated balance in ${inputs.targetYear}: ${money(data.projectedBalance)}.`;
}

function setLoading(isLoading) {
  loading = isLoading;
  byId('projection-loading').hidden = !isLoading;
  update.setAttribute('aria-disabled', String(isLoading));
  if (isLoading) announcement.textContent = 'Loading projection.';
}

async function loadProjection(parameters) {
  if (loading) return;
  if (document.activeElement === retry) (projection ? update : byId('projection-title')).focus();
  showRequestError();
  setLoading(true);
  try {
    const url = parameters ? `${endpoint}?${parameters}` : endpoint;
    const response = await fetch(url, {
      credentials: 'same-origin',
      headers: {Accept: 'application/json'},
      cache: 'no-store',
    });
    const data = await response.json().catch(() => null);
    announcement.textContent = '';
    if (response.status === 409 || (response.ok && data?.currency && data.currency !== Money.currency)) {
      showRequestError('Your currency settings changed. Reload this page to continue.', 'reload');
    } else if (response.status === 401) {
      showRequestError('Your session expired. Reload this page to sign in again.', 'reload');
    } else if (response.status === 400 && Object.hasOwn(fields, data?.field) && data.error) {
      showFieldError(data.field, data.error);
    } else if (response.ok && data?.inputs && Array.isArray(data.investmentAccounts)
      && Array.isArray(data.yearlyBalances) && data.yearlyBalances.length > 1) {
      renderProjection(data);
    } else {
      showRequestError('Could not load the projection. Try again.', 'retry');
    }
  } catch {
    announcement.textContent = '';
    showRequestError('Could not load the projection. Try again.', 'retry');
  } finally {
    setLoading(false);
  }
}

form.addEventListener('submit', event => {
  event.preventDefault();
  if (!projection || loading) return;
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
  const investments = selectedAccounts('investmentAccountIds');
  if (investments.length === 0) parameters.set('investmentAccountIds', '');
  investments.forEach(id => parameters.append('investmentAccountIds[]', id));
  selectedAccounts('bankAccountIds').forEach(id => parameters.append('bankAccountIds[]', id));
  loadProjection(parameters);
});

form.addEventListener('input', event => {
  const name = event.target.name;
  if (Object.hasOwn(fields, name)) showFieldError(name);
  if (projection) updateDraftNote();
});
picker.addEventListener('click', event => {
  const button = event.target.closest('button[data-account-id]');
  if (!button) return;
  setAccountIncluded(button, button.getAttribute('aria-pressed') !== 'true');
  const field = button.closest('fieldset') === accountGroups.investmentAccountIds.fieldset
    ? 'investmentAccountIds' : 'bankAccountIds';
  showFieldError(field);
  updateSelectionCount();
  updateDraftNote();
});
retry.addEventListener('click', () => projection ? form.requestSubmit() : loadProjection());
reload.addEventListener('click', () => location.reload());
loadProjection();
