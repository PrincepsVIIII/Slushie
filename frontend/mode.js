// Light/dark preferences are independent of the accent saved by theme.js.
const MODE_URL = new URL('../api/mode.php', import.meta.url);
const CSRF_URL = new URL('../api/csrf.php', import.meta.url);
const LOAD_ERROR = 'Couldn’t load your theme. Please try again.';
const SAVE_ERROR = 'Couldn’t save your theme. Please try again.';
// theme-bootstrap.js applies this cached mode before first paint so pages don't
// flash; the server's mode still wins whenever it answers.
const MODE_CACHE_KEY = 'slushie_mode';

const toggle = document.querySelector('[data-mode-toggle]');
const feedback = document.getElementById('mode-feedback');
const errorText = document.getElementById('mode-error');
const retry = document.getElementById('mode-retry');

// The mode already showing (set from the cache by theme-bootstrap.js), else dark.
function shownMode() {
  const mode = document.documentElement.getAttribute('data-mode');
  return mode === 'light' || mode === 'dark' ? mode : 'dark';
}

function cacheMode(mode) {
  try {
    localStorage.setItem(MODE_CACHE_KEY, mode);
  } catch { /* Mode still works when browser storage is unavailable. */ }
}

let activeMode = shownMode();
let confirmedMode = null;
let loading = false;
let saving = false;
let generation = 0;
const pendingRequests = new Set();

async function requestJson(url, options = {}) {
  const controller = new AbortController();
  pendingRequests.add(controller);
  const timer = setTimeout(() => controller.abort(), 15000);
  try {
    const response = await fetch(url, {
      ...options, credentials: 'same-origin', cache: 'no-store',
      headers: {Accept: 'application/json', ...options.headers},
      signal: controller.signal,
    });
    if (response.status !== 200) throw new Error('Mode request failed.');
    return await response.json();
  } finally {
    clearTimeout(timer);
    pendingRequests.delete(controller);
  }
}

function readMode(data) {
  if (!data || typeof data !== 'object' || Array.isArray(data)
      || (data.mode !== 'light' && data.mode !== 'dark')) {
    throw new Error('Invalid mode response.');
  }
  return data.mode;
}

function updateControl() {
  const target = activeMode === 'dark' ? 'light' : 'dark';
  const label = `Switch to ${target} mode`;
  toggle.disabled = loading || saving || confirmedMode === null;
  toggle.setAttribute('aria-busy', String(loading || saving));
  toggle.setAttribute('aria-label', label);
  toggle.title = label;
  toggle.dataset.mode = activeMode;
}

function applyMode(mode) {
  activeMode = mode;
  document.documentElement.setAttribute('data-mode', mode);
  updateControl();
}

function showError(message = '', canRetry = false) {
  feedback.hidden = !message;
  errorText.textContent = message;
  retry.hidden = !canRetry;
  if (message) toggle.setAttribute('aria-describedby', 'mode-error');
  else toggle.removeAttribute('aria-describedby');
}

// Disabling the initiating button can drop focus onto body. Restore it only
// when the user hasn't moved focus to another control while waiting.
function restoreFocus(control, shouldRestore) {
  if (shouldRestore && (document.activeElement === document.body || document.activeElement === control)) {
    const visibleControl = control.closest('[hidden]') ? document.getElementById('theme-toggle') : control;
    visibleControl?.focus({preventScroll: true});
  }
}

async function loadSavedMode(fromRetry = false) {
  if (loading || saving) return;
  const operation = ++generation;
  const hadFocus = fromRetry && document.activeElement === retry;
  loading = true;
  confirmedMode = null;
  // Keep the cached mode showing until the server answers (dark if none).
  applyMode(shownMode());
  showError();
  try {
    const mode = readMode(await requestJson(MODE_URL));
    if (operation !== generation) return;
    confirmedMode = mode;
    applyMode(confirmedMode);
    cacheMode(confirmedMode);
  } catch {
    if (operation !== generation) return;
    showError(LOAD_ERROR, true);
  } finally {
    if (operation === generation) {
      loading = false;
      updateControl();
      // Retry disappears after success; return to the toggle or its menu trigger.
      restoreFocus(confirmedMode === null ? retry : toggle, hadFocus);
    }
  }
}

async function saveMode() {
  if (loading || saving || confirmedMode === null) return;
  const operation = generation;
  const previous = confirmedMode;
  const requested = activeMode === 'dark' ? 'light' : 'dark';
  const hadFocus = document.activeElement === toggle;
  saving = true;
  showError();
  applyMode(requested);
  try {
    // Fetch a fresh token for every save and retry, never from browser storage.
    const token = await requestJson(CSRF_URL);
    if (operation !== generation) return;
    if (!token || typeof token.csrfToken !== 'string' || token.csrfToken.trim() === '') {
      throw new Error('Invalid CSRF token.');
    }
    const mode = readMode(await requestJson(MODE_URL, {
      method: 'PATCH',
      headers: {'Content-Type': 'application/json', 'X-CSRF-Token': token.csrfToken},
      body: JSON.stringify({mode: requested}),
    }));
    if (operation !== generation) return;
    confirmedMode = mode;
    applyMode(mode);
    cacheMode(mode);
  } catch {
    if (operation !== generation) return;
    applyMode(previous);
    showError(SAVE_ERROR);
  } finally {
    if (operation === generation) {
      saving = false;
      updateControl();
      restoreFocus(toggle, hadFocus);
    }
  }
}

function resetMode() {
  // A restored document may now belong to another session. Drop both confirmed
  // and optimistic state, and prevent any response from the old visit applying.
  // The shown mode stays (no dark flash on Back) until the server answers again.
  generation++;
  pendingRequests.forEach(controller => controller.abort());
  pendingRequests.clear();
  confirmedMode = null;
  loading = false;
  saving = false;
  applyMode(shownMode());
  showError();
}

if (toggle && feedback && errorText && retry) {
  toggle.addEventListener('click', saveMode);
  retry.addEventListener('click', () => loadSavedMode(true));
  window.addEventListener('pagehide', resetMode);
  window.addEventListener('pageshow', event => {
    if (event.persisted) {
      resetMode();
      loadSavedMode();
    }
  });
  loadSavedMode();
}
