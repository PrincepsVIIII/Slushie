/**
 * Slushie - Income range setting (user story #52, task #324 frontend).
 *
 * Fills the Income range dropdown on Settings from GET ../api/settings.php
 * (incomeRanges + incomeRange) and saves the choice with
 * PATCH ../api/settings.php {"incomeRange": "..."} using the CSRF token.
 * Kept in its own file so the currency settings code (settings.js) is untouched.
 */

const form = document.getElementById('income-range-form');
const select = document.getElementById('income-range-select');
const save = document.getElementById('save-income-range');
const status = document.getElementById('income-range-status');
const error = document.getElementById('income-range-error');
let csrfToken = '';

function show(message, isError) {
  status.textContent = isError ? '' : message;
  error.textContent = isError ? message : '';
  error.hidden = !isError;
}

async function load() {
  if (!form || !select || !save) return;
  try {
    const response = await fetch('../api/settings.php', {credentials: 'same-origin', cache: 'no-store'});
    if (!response.ok) throw new Error('HTTP ' + response.status);
    const data = await response.json();
    if (!Array.isArray(data.incomeRanges) || typeof data.csrfToken !== 'string') throw new Error('Unexpected response');
    csrfToken = data.csrfToken;
    const placeholder = new Option('Choose your income range', '');
    placeholder.disabled = true;
    select.replaceChildren(placeholder);
    data.incomeRanges.forEach(range => {
      if (range && typeof range.value === 'string' && typeof range.label === 'string') {
        select.append(new Option(range.label, range.value));
      }
    });
    select.value = typeof data.incomeRange === 'string' ? data.incomeRange : '';
    if (select.value === '') placeholder.selected = true;
    select.disabled = false;
    save.disabled = false;
  } catch {
    show('Could not load income ranges. Refresh the page to try again.', true);
  }
}

form?.addEventListener('submit', async event => {
  event.preventDefault();
  if (!select.value) {
    show('Please choose a valid income range.', true);
    return;
  }
  save.disabled = true;
  show('', false);
  try {
    const response = await fetch('../api/settings.php', {
      method: 'PATCH',
      credentials: 'same-origin',
      headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken},
      body: JSON.stringify({incomeRange: select.value}),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(typeof data.error === 'string' ? data.error : 'Could not save your income range.');
    show('Income range saved.', false);
  } catch (err) {
    show(err.message || 'Could not save your income range.', true);
  } finally {
    save.disabled = false;
  }
});

load();
