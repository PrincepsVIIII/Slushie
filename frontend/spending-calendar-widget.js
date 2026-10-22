import * as Money from './money.js';
import {todayISO, parseCalendarDate, groupTransactions, validateBills, validateBudgets, renderMonth} from './spending-calendar.js';
import {budgetOverages} from './spending-calendar-budgets.js';

const monthFormat = new Intl.DateTimeFormat('en-US', {month: 'long', year: 'numeric', timeZone: 'UTC'});

function resource(path, validate, currencyField, failureMessage, currencyMessage = '') {
  return {path, validate, currencyField, failureMessage, currencyMessage,
    data: null, loading: false, error: '', sessionExpired: false, reloadOnRetry: false};
}

function initializeWidget() {
  const grid = document.getElementById('calendar-widget-days');
  const heading = document.getElementById('calendar-widget-month');
  const previous = document.getElementById('calendar-widget-previous');
  const next = document.getElementById('calendar-widget-next');
  const open = document.getElementById('calendar-widget-open');
  const status = document.getElementById('calendar-widget-state');
  const message = document.getElementById('calendar-widget-message');
  const retry = document.getElementById('calendar-widget-retry');
  const login = document.getElementById('calendar-widget-login');
  const spending = resource('api/transactions.php', groupTransactions, 'currency', 'Could not load calendar spending.');
  const bills = resource('api/bills.php', validateBills, 'displayCurrency', 'Could not load calendar bills.');
  // Responses belong to their requested month, even when navigation happens
  // before a request finishes. A late response cannot color a different month.
  const budgetMonths = new Map();
  const month = parseCalendarDate(todayISO());
  month.setUTCDate(1);
  const monthKey = () => month.toISOString().slice(0, 7);
  const currentResources = () => [spending, bills, budgetMonths.get(monthKey())].filter(Boolean);

  function render() {
    const budget = budgetMonths.get(monthKey());
    const overages = budgetOverages(spending.data, budget?.data ?? null, monthKey());
    heading.textContent = monthFormat.format(month);
    grid.setAttribute('aria-label', monthFormat.format(month) + ' spending dates');
    renderMonth(grid, month, null, todayISO(), spending.data, bills.data, overages, true);
    open.href = 'spending-calendar.php?date=' + monthKey() + '-01';
    previous.disabled = month.getUTCFullYear() === 1000 && month.getUTCMonth() === 0;
    next.disabled = month.getUTCFullYear() === 9999 && month.getUTCMonth() === 11;

    const resources = currentResources();
    const loading = resources.some(item => item.loading);
    const errors = resources.filter(item => item.error);
    const expired = errors.some(item => item.sessionExpired);
    const noBudgets = budget?.data?.size === 0;
    grid.setAttribute('aria-busy', String(loading));
    status.hidden = !loading && !errors.length && !noBudgets;
    status.classList.toggle('is-error', errors.length > 0);
    message.textContent = errors.length ? [...new Set(errors.map(item => item.error))].join(' ')
      : loading ? 'Loading calendar data…' : noBudgets ? 'Set a budget to see budget colors.' : '';
    retry.hidden = loading || !errors.length || expired;
    retry.textContent = errors.some(item => item.reloadOnRetry) ? 'Reload' : 'Retry';
    login.hidden = !expired;
  }

  async function load(item) {
    if (item.loading) return;
    Object.assign(item, {data: null, loading: true, error: '', sessionExpired: false, reloadOnRetry: false});
    render();
    let failureMessage = item.failureMessage;
    try {
      if (!Money.currency) {
        item.reloadOnRetry = true;
        failureMessage = 'Currency settings are unavailable. Reload to try again.';
        throw new Error();
      }
      const response = await fetch(item.path, {
        credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'},
      });
      if (response.status === 401) {
        item.sessionExpired = true;
        failureMessage = 'Your session expired. Please log in again.';
      }
      if (!response.ok) throw new Error();
      const rows = await response.json();
      if (Array.isArray(rows) && rows.some(row => row && typeof row[item.currencyField] === 'string' && row[item.currencyField] !== Money.currency)) {
        item.reloadOnRetry = !item.currencyMessage;
        failureMessage = item.currencyMessage || 'Your currency settings changed. Reload to try again.';
        throw new Error();
      }
      item.data = item.validate(rows);
    } catch {
      item.error = failureMessage;
    } finally {
      item.loading = false;
      render();
    }
  }

  function loadBudgets() {
    const key = monthKey();
    if (budgetMonths.get(key)?.loading) return;
    const query = new URLSearchParams({current_date: key + '-01'});
    const budget = resource('api/budgets.php?' + query, validateBudgets, 'currency', 'Could not load calendar budget colors.',
      'Budget colors are unavailable for budgets in another currency.');
    budgetMonths.set(key, budget);
    load(budget);
  }

  function refresh() {
    load(spending);
    load(bills);
    loadBudgets();
  }

  function changeMonth(offset) {
    month.setUTCMonth(month.getUTCMonth() + offset);
    loadBudgets();
    render();
  }

  previous.addEventListener('click', () => changeMonth(-1));
  next.addEventListener('click', () => changeMonth(1));
  retry.addEventListener('click', () => {
    const failed = currentResources().filter(item => item.error);
    if (failed.some(item => item.reloadOnRetry)) window.location.reload();
    else failed.forEach(load);
  });
  window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
  window.addEventListener('focus', () => { if (document.visibilityState === 'visible') refresh(); });
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') refresh(); });
  refresh();
}

if (document.querySelector('[data-spending-calendar-widget]')) initializeWidget();
