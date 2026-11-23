import * as Money from './money.js';
import {billsDueOn} from './spending-calendar-bills.js';
import {budgetOverages, categoryKey} from './spending-calendar-budgets.js';

const monthFormat = new Intl.DateTimeFormat('en-US', {month: 'long', year: 'numeric', timeZone: 'UTC'});
const dayFormat = new Intl.DateTimeFormat('en-US', {weekday: 'long', month: 'long', day: 'numeric', year: 'numeric', timeZone: 'UTC'});
const todayFormat = new Intl.DateTimeFormat('en-US', {year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'America/New_York'});

// Calendar dates have no time zone. Only "today" depends on the user's clock.
export function todayISO(now = new Date()) {
  const parts = Object.fromEntries(todayFormat.formatToParts(now).map(part => [part.type, part.value]));
  return `${parts.year}-${parts.month}-${parts.day}`;
}

export function parseCalendarDate(value) {
  if (typeof value !== 'string' || !/^[1-9]\d{3}-\d{2}-\d{2}$/.test(value)) return null;
  const [year, month, day] = value.split('-').map(Number);
  const date = new Date(Date.UTC(year, month - 1, day));
  return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day ? date : null;
}

function dateISO(date) {
  return date.toISOString().slice(0, 10);
}

export function formatCalendarAmount(amount, currency = Money.currency, signed = false) {
  const rounded = Money.round(amount, currency);
  const positive = signed && Money.units(rounded) > 0n;
  if (currency !== 'USD') return (positive ? '+' : '') + Money.format(rounded, currency);
  const negative = rounded.startsWith('-');
  const digits = (negative ? rounded.slice(1) : rounded).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  return (negative ? '-' : positive ? '+' : '') + '$' + digits;
}

export function groupTransactions(rows) {
  if (!Array.isArray(rows)) throw new Error('Invalid transaction response.');
  const days = new Map();
  for (const row of rows) {
    if (!row || !parseCalendarDate(row.date) || typeof row.merchant !== 'string'
        || typeof row.category !== 'string' || typeof row.amount !== 'string'
        || row.currency !== Money.currency) {
      throw new Error('Invalid transaction response.');
    }
    const units = Money.units(row.amount);
    const income = row.category.trim().toLowerCase() === 'income';
    if (!days.has(row.date)) days.set(row.date, {transactions: [], purchases: 0n});
    const day = days.get(row.date);
    day.transactions.push({...row, units, income});
    // The API cannot distinguish refunds from card payments. Neither reduces purchases.
    if (units > 0n && !income) day.purchases += units;
  }
  return days;
}

export function validateBills(rows) {
  if (!Array.isArray(rows)) throw new Error('Invalid bill response.');
  for (const row of rows) {
    if (!row || typeof row.name !== 'string' || !row.name.trim() || !parseCalendarDate(row.startDate)
        || typeof row.displayAmount !== 'string' || row.displayCurrency !== Money.currency
        || !['none', 'biweekly', 'monthly', 'annual', 'custom'].includes(row.recurrence)
        || (row.recurrence === 'custom' && (!Number.isInteger(row.customIntervalDays)
          || row.customIntervalDays < 1 || row.customIntervalDays > 3650))
        || Money.units(row.displayAmount) < 0n) {
      throw new Error('Invalid bill response.');
    }
  }
  return rows;
}

export function validateBudgets(rows) {
  if (!Array.isArray(rows)) throw new Error('Invalid budget response.');
  const limits = new Map();
  for (const row of rows) {
    if (!row || typeof row.category !== 'string' || !row.category.trim()
        || row.currency !== Money.currency || typeof row.displayAmount !== 'number'
        || !Number.isFinite(row.displayAmount) || row.displayAmount < 0) {
      throw new Error('Invalid budget response.');
    }
    const key = categoryKey(row.category);
    if (limits.has(key)) throw new Error('Duplicate budget category.');
    limits.set(key, {category: row.category, limit: Money.units(row.displayAmount), currency: row.currency});
  }
  return limits;
}

// Shared month renderer; padding cells do not represent dates in another month.
export function renderMonth(container, month, selectedDate, today, spending = null, bills = null, overages = null, compact = false) {
  const year = month.getUTCFullYear();
  const monthIndex = month.getUTCMonth();
  const firstWeekday = new Date(Date.UTC(year, monthIndex, 1)).getUTCDay();
  const daysInMonth = new Date(Date.UTC(year, monthIndex + 1, 0)).getUTCDate();
  const cellCount = Math.ceil((firstWeekday + daysInMonth) / 7) * 7;
  const fragment = document.createDocumentFragment();
  const focusedDate = container.contains(document.activeElement) ? document.activeElement.dataset.date : null;

  for (let cell = 0; cell < cellCount; cell++) {
    const day = cell - firstWeekday + 1;
    if (day < 1 || day > daysInMonth) {
      const blank = document.createElement('div');
      blank.className = 'calendar-blank';
      blank.setAttribute('aria-hidden', 'true');
      fragment.append(blank);
      continue;
    }

    const date = new Date(Date.UTC(year, monthIndex, day));
    const iso = dateISO(date);
    const button = document.createElement(compact ? 'a' : 'button');
    if (compact) button.href = 'spending-calendar.php?date=' + iso;
    else button.type = 'button';
    button.className = 'calendar-day';
    button.dataset.date = iso;
    button.setAttribute('aria-label', dayFormat.format(date));
    if (!compact) button.setAttribute('aria-pressed', String(iso === selectedDate));
    if (iso === today) button.setAttribute('aria-current', 'date');
    const number = document.createElement('span');
    number.className = 'calendar-day-number';
    number.textContent = String(day);
    button.append(number);
    const amount = document.createElement('span');
    amount.className = 'calendar-day-amount';
    amount.textContent = spending === null ? '—' : formatCalendarAmount(Money.decimal(spending.get(iso)?.purchases ?? 0n));
    amount.title = amount.textContent;
    button.append(amount);
    if (spending !== null) button.setAttribute('aria-label', dayFormat.format(date) + ', purchases ' + amount.textContent);
    const due = billsDueOn(bills, iso) ?? [];
    if (compact && due.length) {
      const dot = document.createElement('span');
      dot.className = 'calendar-bill-dot';
      dot.setAttribute('aria-hidden', 'true');
      button.append(dot);
      button.setAttribute('aria-label', button.getAttribute('aria-label') + ', ' + due.length + (due.length === 1 ? ' bill due' : ' bills due'));
    }
    for (const bill of compact ? [] : due) {
      const tag = document.createElement('span');
      tag.className = 'calendar-bill-tag';
      tag.textContent = bill.name;
      button.append(tag);
    }
    if (!compact && due.length) button.setAttribute('aria-label', button.getAttribute('aria-label') + ', bills due: ' + due.map(bill => bill.name).join(', '));
    if (overages !== null) {
      const exceeded = overages.get(iso) ?? [];
      button.classList.add(exceeded.length ? 'is-budget-over' : 'is-budget-clear');
      button.setAttribute('aria-label', button.getAttribute('aria-label') + (exceeded.length
        ? ', purchases in over-budget categories: ' + exceeded.map(budget => budget.category).join(', ')
        : ', no purchases in an over-budget category'));
    }
    fragment.append(button);
  }

  container.replaceChildren(fragment);
  if (focusedDate) container.querySelector(`[data-date="${focusedDate}"]`)?.focus({preventScroll: true});
}

function renderTransactions(container, transactions) {
  const heading = document.createElement('h3');
  heading.textContent = 'Transactions';
  container.replaceChildren(heading);
  if (transactions === null || transactions.length === 0) {
    const message = document.createElement('p');
    message.className = 'calendar-transactions-state';
    message.textContent = transactions === null ? 'Transactions are unavailable.' : 'No transactions for this day.';
    container.append(message);
    return;
  }

  const list = document.createElement('ul');
  list.className = 'calendar-transactions calendar-detail-list';
  for (const transaction of transactions) {
    const row = document.createElement('li');
    const description = document.createElement('div');
    const merchant = document.createElement('strong');
    merchant.textContent = transaction.merchant;
    const category = document.createElement('small');
    category.textContent = transaction.income ? 'Income'
      : transaction.units < 0n ? 'Credit · ' + transaction.category : transaction.category;
    description.append(merchant, category);
    const amount = document.createElement('span');
    const displayUnits = transaction.income ? transaction.units : -transaction.units;
    amount.className = 'calendar-transaction-amount calendar-detail-amount' + (displayUnits > 0n ? ' is-credit' : '');
    amount.textContent = formatCalendarAmount(Money.decimal(displayUnits), transaction.currency, true);
    row.append(description, amount);
    list.append(row);
  }
  container.append(list);
}

function renderBills(container, bills) {
  container.replaceChildren();
  if (bills === null) return;
  if (!bills.length) {
    const message = document.createElement('p');
    message.className = 'calendar-bills-empty';
    message.textContent = 'No bills due.';
    container.append(message);
    return;
  }
  const list = document.createElement('ul');
  list.className = 'calendar-bills-list calendar-detail-list';
  for (const bill of bills) {
    const row = document.createElement('li');
    const description = document.createElement('div');
    const name = document.createElement('strong');
    name.textContent = bill.name;
    description.append(name);
    const amount = document.createElement('span');
    amount.className = 'calendar-detail-amount';
    amount.textContent = formatCalendarAmount(bill.displayAmount, bill.displayCurrency);
    row.append(description, amount);
    list.append(row);
  }
  container.append(list);
}

function renderBudgetDetails(container, overages, selectedDate) {
  container.replaceChildren();
  const exceeded = overages?.get(selectedDate) ?? [];
  if (!exceeded.length) {
    const message = document.createElement('p');
    message.className = 'calendar-budget-empty';
    message.textContent = overages === null ? 'Budget information is unavailable for this day.'
      : 'No budgets exceeded.';
    container.append(message);
    return;
  }
  const list = document.createElement('ul');
  list.className = 'calendar-budget-list calendar-detail-list';
  for (const budget of exceeded) {
    const row = document.createElement('li');
    const description = document.createElement('div');
    const name = document.createElement('strong');
    name.textContent = budget.category;
    const explanation = document.createElement('small');
    explanation.textContent = 'Monthly purchases reached '
      + formatCalendarAmount(Money.decimal(budget.spent), budget.currency)
      + ', exceeding the ' + formatCalendarAmount(Money.decimal(budget.limit), budget.currency)
      + ' limit including carryover.';
    description.append(name, explanation);
    row.append(description);
    list.append(row);
  }
  container.append(list);
}

function initializeCalendar() {
  const grid = document.getElementById('calendar-days');
  const monthHeading = document.getElementById('calendar-month');
  const selectedHeading = document.getElementById('calendar-selected-date');
  const previous = document.getElementById('calendar-previous');
  const next = document.getElementById('calendar-next');
  const details = document.getElementById('calendar-transactions');
  const dataState = document.getElementById('calendar-data-state');
  const dataMessage = document.getElementById('calendar-data-message');
  const retry = document.getElementById('calendar-retry');
  const login = document.getElementById('calendar-login');
  const billDetails = document.getElementById('calendar-bills-content');
  const billState = document.getElementById('calendar-bills-state');
  const billMessage = document.getElementById('calendar-bills-message');
  const billRetry = document.getElementById('calendar-bills-retry');
  const billLogin = document.getElementById('calendar-bills-login');
  const budgetDetails = document.getElementById('calendar-budget-content');
  const budgetState = document.getElementById('calendar-budget-state');
  const budgetMessage = document.getElementById('calendar-budget-message');
  const budgetRetry = document.getElementById('calendar-budget-retry');
  const budgetLogin = document.getElementById('calendar-budget-login');
  // Keep the selected month's limits when browsing a different month.
  const budgetMonths = new Map();
  let bills = null;
  let billsLoading = false;
  let billsError = '';
  let billsSessionExpired = false;
  let billsReloadOnRetry = false;
  let spending = null;
  let loading = false;
  let error = '';
  let sessionExpired = false;
  let reloadOnRetry = false;
  const linkedDate = parseCalendarDate(new URLSearchParams(window.location.search).get('date'));
  let selectedDate = linkedDate ? dateISO(linkedDate) : todayISO();
  const month = parseCalendarDate(selectedDate);
  month.setUTCDate(1);

  function render() {
    const today = todayISO();
    const monthKey = dateISO(month).slice(0, 7);
    const budget = budgetMonths.get(monthKey);
    const overages = budgetOverages(spending, budget?.limits ?? null, monthKey);
    const selectedMonth = selectedDate.slice(0, 7);
    const selectedBudget = budgetMonths.get(selectedMonth);
    const selectedOverages = selectedMonth === monthKey ? overages
      : budgetOverages(spending, selectedBudget?.limits ?? null, selectedMonth);
    monthHeading.textContent = monthFormat.format(month);
    grid.setAttribute('aria-label', monthFormat.format(month) + ' dates');
    renderMonth(grid, month, selectedDate, today, spending, bills, overages);
    selectedHeading.dateTime = selectedDate;
    selectedHeading.textContent = dayFormat.format(parseCalendarDate(selectedDate));
    previous.disabled = month.getUTCFullYear() === 1000 && month.getUTCMonth() === 0;
    next.disabled = month.getUTCFullYear() === 9999 && month.getUTCMonth() === 11;
    grid.setAttribute('aria-busy', String(loading || billsLoading || budget?.loading || false));
    details.setAttribute('aria-busy', String(loading));
    renderTransactions(details, spending === null ? null : spending.get(selectedDate)?.transactions ?? []);
    if (loading) details.querySelector('.calendar-transactions-state').textContent = 'Loading transactions…';
    dataState.hidden = !loading && !error;
    dataState.classList.toggle('is-error', Boolean(error));
    dataMessage.textContent = loading ? 'Loading your spending…' : error;
    retry.hidden = loading || !error || sessionExpired;
    retry.textContent = reloadOnRetry ? 'Reload' : 'Retry';
    login.hidden = !sessionExpired;
    billDetails.setAttribute('aria-busy', String(billsLoading));
    renderBills(billDetails, billsDueOn(bills, selectedDate));
    billState.hidden = !billsLoading && !billsError;
    billState.classList.toggle('is-error', Boolean(billsError));
    billMessage.textContent = billsLoading ? 'Loading bills…' : billsError;
    billRetry.hidden = billsLoading || !billsError || billsSessionExpired;
    billRetry.textContent = billsReloadOnRetry ? 'Reload' : 'Retry';
    billLogin.hidden = !billsSessionExpired;
    const noBudgets = budget?.limits?.size === 0;
    budgetState.hidden = !budget?.loading && !budget?.error && !noBudgets;
    budgetState.classList.toggle('is-error', Boolean(budget?.error));
    budgetMessage.textContent = budget?.loading ? 'Loading budget colors…'
      : budget?.error || (noBudgets ? 'Set a budget to see budget colors on the calendar.' : '');
    budgetRetry.hidden = !budget?.error || budget.loading || budget.sessionExpired;
    budgetRetry.textContent = budget?.reloadOnRetry ? 'Reload' : 'Retry';
    budgetLogin.hidden = !budget?.sessionExpired;
    budgetDetails.setAttribute('aria-busy', String(loading || selectedBudget?.loading || false));
    renderBudgetDetails(budgetDetails, selectedOverages, selectedDate);
    if (loading || selectedBudget?.loading) {
      budgetDetails.querySelector('.calendar-budget-empty').textContent = 'Loading budget information…';
    } else if (selectedBudget?.limits?.size === 0) {
      budgetDetails.querySelector('.calendar-budget-empty').textContent = 'No budgets exceeded.';
    }
  }

  async function loadTransactions() {
    if (loading) return;
    loading = true;
    spending = null;
    error = '';
    sessionExpired = false;
    reloadOnRetry = false;
    render();
    let failureMessage = 'Could not load your spending. Please try again.';
    try {
      if (!Money.currency) {
        reloadOnRetry = true;
        failureMessage = 'Currency settings are unavailable. Reload to try again.';
        throw new Error();
      }
      const response = await fetch('api/transactions.php', {
        credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'},
      });
      if (response.status === 401) {
        sessionExpired = true;
        failureMessage = 'Your session expired. Please log in again.';
      }
      if (!response.ok) throw new Error();
      const rows = await response.json();
      if (Array.isArray(rows) && rows.some(row => row && typeof row.currency === 'string' && row.currency !== Money.currency)) {
        reloadOnRetry = true;
        failureMessage = 'Your currency settings changed. Reload to try again.';
        throw new Error();
      }
      spending = groupTransactions(rows);
    } catch {
      error = failureMessage;
    } finally {
      loading = false;
      render();
    }
  }

  async function loadBills() {
    if (billsLoading) return;
    billsLoading = true;
    bills = null;
    billsError = '';
    billsSessionExpired = false;
    billsReloadOnRetry = false;
    render();
    let failureMessage = 'Could not load your bills. Please try again.';
    try {
      if (!Money.currency) {
        billsReloadOnRetry = true;
        failureMessage = 'Currency settings are unavailable. Reload to try again.';
        throw new Error();
      }
      const response = await fetch('api/bills.php', {
        credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'},
      });
      if (response.status === 401) {
        billsSessionExpired = true;
        failureMessage = 'Your session expired. Please log in again.';
      }
      if (!response.ok) throw new Error();
      const rows = await response.json();
      if (Array.isArray(rows) && rows.some(row => row && typeof row.displayCurrency === 'string' && row.displayCurrency !== Money.currency)) {
        billsReloadOnRetry = true;
        failureMessage = 'Your currency settings changed. Reload to try again.';
        throw new Error();
      }
      bills = validateBills(rows);
    } catch {
      billsError = failureMessage;
    } finally {
      billsLoading = false;
      render();
    }
  }

  async function loadBudgets(monthKey) {
    if (budgetMonths.get(monthKey)?.loading) return;
    const state = {limits: null, loading: true, error: '', sessionExpired: false, reloadOnRetry: false};
    budgetMonths.set(monthKey, state);
    render();
    let failureMessage = 'Could not load budget colors. Please try again.';
    try {
      if (!Money.currency) {
        state.reloadOnRetry = true;
        failureMessage = 'Currency settings are unavailable. Reload to try again.';
        throw new Error();
      }
      const query = new URLSearchParams({current_date: monthKey + '-01'});
      const response = await fetch('api/budgets.php?' + query, {
        credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'},
      });
      if (response.status === 401) {
        state.sessionExpired = true;
        failureMessage = 'Your session expired. Please log in again.';
      }
      if (!response.ok) throw new Error();
      const rows = await response.json();
      // The budgets API returns original-currency limits, while transactions
      // are converted. Never compare amounts in different currencies.
      if (Array.isArray(rows) && rows.some(row => row && typeof row.currency === 'string' && row.currency !== Money.currency)) {
        failureMessage = 'Budget colors are unavailable for budgets in another currency.';
        throw new Error();
      }
      state.limits = validateBudgets(rows);
    } catch {
      state.error = failureMessage;
    } finally {
      state.loading = false;
      render();
    }
  }

  function refreshData() {
    loadTransactions();
    loadBills();
    const monthKey = dateISO(month).slice(0, 7);
    loadBudgets(monthKey);
    if (selectedDate.slice(0, 7) !== monthKey) loadBudgets(selectedDate.slice(0, 7));
  }

  function changeMonth(offset) {
    month.setUTCMonth(month.getUTCMonth() + offset);
    loadBudgets(dateISO(month).slice(0, 7));
    render();
  }

  previous.addEventListener('click', () => changeMonth(-1));
  next.addEventListener('click', () => changeMonth(1));
  grid.addEventListener('click', event => {
    const button = event.target.closest('button[data-date]');
    if (!button) return;
    selectedDate = button.dataset.date;
    render();
    grid.querySelector(`[data-date="${selectedDate}"]`).focus();
  });
  retry.addEventListener('click', () => {
    if (reloadOnRetry) window.location.reload();
    else loadTransactions();
  });
  billRetry.addEventListener('click', () => {
    if (billsReloadOnRetry) window.location.reload();
    else loadBills();
  });
  budgetRetry.addEventListener('click', () => {
    const monthKey = dateISO(month).slice(0, 7);
    if (budgetMonths.get(monthKey)?.reloadOnRetry) window.location.reload();
    else loadBudgets(monthKey);
  });
  window.addEventListener('pageshow', event => {
    if (event.persisted) refreshData();
  });
  window.addEventListener('focus', () => {
    if (document.visibilityState === 'visible') refreshData();
  });
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') refreshData();
  });
  refreshData();
}

function initializeNavigation() {
  const menu = document.getElementById('mobile-menu');
  const toggle = document.getElementById('menu-toggle');
  const close = document.getElementById('menu-close');
  const sidebar = document.getElementById('sidebar');
  const shell = document.querySelector('.shell');
  const mobile = window.matchMedia('(max-width:980px)');

  toggle.addEventListener('click', () => {
    menu.append(sidebar);
    menu.showModal();
    toggle.setAttribute('aria-expanded', 'true');
    close.focus();
  });
  close.addEventListener('click', () => menu.close());
  menu.addEventListener('close', () => {
    shell.prepend(sidebar);
    toggle.setAttribute('aria-expanded', 'false');
    (mobile.matches ? toggle : sidebar.querySelector('[aria-current="page"]')).focus();
  });
  menu.addEventListener('click', event => {
    if (event.target.closest('a')) menu.close();
  });
  mobile.addEventListener('change', () => {
    if (!mobile.matches && menu.open) menu.close();
  });
  window.addEventListener('pageshow', () => {
    if (menu.open) menu.close();
  });
}

if (typeof document !== 'undefined' && document.querySelector('[data-spending-calendar-page]')) {
  initializeCalendar();
  initializeNavigation();
}
