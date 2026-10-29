// One authenticated response supplies the Spending Analytics views.
const rows = document.getElementById('trend-rows');
let loading = false;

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
  if (!Array.isArray(data.categories) || data.categories.some(entry =>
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

function renderAnalytics(data) {
  renderTrends(data);
}

function showFailure(error) {
  if (error instanceof SpendingRequestError && error.status === 401) {
    const note = showNote(rows, 'Log in to view your spending.');
    const login = document.createElement('a');
    login.className = 'btn sm';
    login.href = 'frontend/login.php';
    login.textContent = 'Log in';
    note.append(login);
    return;
  }
  const note = showNote(rows, 'Spending trends are unavailable right now.');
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
  rows.setAttribute('aria-busy', 'true');
  showNote(rows, 'Loading your spending…');
  try {
    const data = await fetchCategoryTrends();
    renderAnalytics(data);
  } catch (error) {
    showFailure(error);
  } finally {
    loading = false;
    rows.setAttribute('aria-busy', 'false');
  }
}

loadAnalytics();
