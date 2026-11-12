// Slushie Export Data screen (card #305, user story #44).
// Reads api/export.php?view=summary (card #306) and fills in the three export
// cards. The download buttons are plain links to api/export.php?type=..., so
// they work without this script and are never disabled or hidden while the
// cards show. Text from the API is written with textContent only.
// When the summary cannot load (non-200, network failure or bad JSON) the cards
// are hidden and an error banner with Try again is shown instead.

const SUMMARY_URL = 'api/export.php?view=summary';
// A request that hangs must not leave the cards on Loading forever.
const TIMEOUT_MS = 15000;

const cards = document.getElementById('export-cards');
const archive = document.getElementById('export-archive');
const banner = document.getElementById('export-error');
const retry = document.getElementById('export-retry');
const txSummary = document.getElementById('export-transactions-summary');
const goalsSummary = document.getElementById('export-goals-summary');
const goalsList = document.getElementById('export-goals-list');
const milestonesSummary = document.getElementById('export-milestones-summary');
const milestonesList = document.getElementById('export-milestones-list');

const dateFormat = new Intl.DateTimeFormat('en-US', {
  month: 'long', day: 'numeric', year: 'numeric', timeZone: 'UTC',
});

let inFlight = false;

/** A count from the API: a whole number, zero or more. Anything else is bad data. */
function isCount(value) {
  return typeof value === 'number' && Number.isInteger(value) && value >= 0;
}

function transactionsLine(n) {
  return n + (n === 1 ? ' transaction recorded' : ' transactions recorded');
}

function goalsLine(n) {
  if (n === 0) return 'No active goals';
  return n + (n === 1 ? ' active goal' : ' active goals');
}

function milestonesLine(n) {
  if (n === 0) return 'No milestones achieved yet';
  return n + (n === 1 ? ' milestone met' : ' milestones met');
}

/** "2026-11-12" -> "November 12, 2026". Anything unexpected is shown as given. */
function formatDate(value) {
  if (typeof value !== 'string' || value === '') return '';
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value);
  if (!match) return value;
  const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
  return Number.isNaN(date.getTime()) ? value : dateFormat.format(date);
}

function formatPercent(value) {
  const n = Number(value);
  return value === null || value === undefined || value === '' || !Number.isFinite(n) ? '' : Math.round(n) + '%';
}

/** Fills one list with name/value rows; hides it when there is nothing to show. */
function fillList(list, items, valueOf) {
  const rows = [];
  if (Array.isArray(items)) {
    for (const item of items) {
      if (!item || typeof item !== 'object') continue;
      const li = document.createElement('li');
      const name = document.createElement('span');
      name.className = 'name';
      name.textContent = typeof item.name === 'string' ? item.name : String(item.name ?? '');
      const val = document.createElement('span');
      val.className = 'val';
      val.textContent = valueOf(item);
      li.append(name, val);
      rows.push(li);
    }
  }
  list.replaceChildren(...rows);
  list.hidden = rows.length === 0;
}

function render(data) {
  txSummary.textContent = transactionsLine(data.transactionsCount);
  goalsSummary.textContent = goalsLine(data.goalsCount);
  milestonesSummary.textContent = milestonesLine(data.milestonesCount);
  fillList(goalsList, data.goals, g => formatPercent(g.progressPercent));
  fillList(milestonesList, data.milestones, m => formatDate(m.completedOn));
}

function showCards() {
  banner.hidden = true;
  cards.hidden = false;
  archive.hidden = false;
}

function showError() {
  cards.hidden = true;
  archive.hidden = true;
  banner.hidden = false;
}

/** Resolves to the summary object, or null when the response is not usable. */
async function fetchSummary() {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);
  try {
    const res = await fetch(SUMMARY_URL, {
      method: 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json' },
      signal: controller.signal,
    });
    if (res.status !== 200) return null;
    const data = await res.json();
    if (!data || typeof data !== 'object'
        || !isCount(data.transactionsCount) || !isCount(data.goalsCount) || !isCount(data.milestonesCount)) {
      return null;
    }
    return data;
  } catch (err) {
    // Network failure, blocked request, timeout or bad JSON.
    return null;
  } finally {
    clearTimeout(timer);
  }
}

async function loadSummary() {
  if (inFlight) return;
  inFlight = true;
  retry.disabled = true;
  cards.setAttribute('aria-busy', 'true');
  try {
    const data = await fetchSummary();
    if (data) {
      render(data);
      showCards();
    } else {
      showError();
    }
  } catch (err) {
    // Rendering must never leave an uncaught error; fall back to the banner.
    showError();
  } finally {
    cards.setAttribute('aria-busy', 'false');
    retry.disabled = false;
    inFlight = false;
  }
}

if (cards && archive && banner && retry && txSummary && goalsSummary && goalsList
    && milestonesSummary && milestonesList) {
  retry.addEventListener('click', loadSummary);
  loadSummary();
}
