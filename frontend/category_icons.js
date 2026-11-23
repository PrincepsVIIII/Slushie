// #263: category icons and the "Choose an icon" dialog, shared by transactions.php
// and categorization.php. Each icon is a category. Picking one changes the
// transaction's category through PATCH api/transactions.php, the same call the
// Modify dialog uses. The dialog builds its own markup the first time it opens.
export const ICONS = [
  { key: 'cart',   category: 'Groceries',         color: '#5b8def', svg: '<circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.6 12.2h11l2-8.2H6"/>' },
  { key: 'coffee', category: 'Coffee',            color: '#c9a07a', svg: '<path d="M4 9h12v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5z"/><path d="M16 11h2a2.5 2.5 0 0 1 0 5h-2"/><path d="M8 3v2M12 3v2"/>' },
  { key: 'car',    category: 'Transport',         color: '#8b8ff0', svg: '<path d="M5 13l1.6-6h10.8L19 13"/><rect x="3" y="13" width="18" height="5" rx="2"/><path d="M7 18v2M17 18v2"/>' },
  { key: 'home',   category: 'Housing and bills', color: '#4fd18b', svg: '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>' },
  { key: 'bag',    category: 'Shopping',          color: '#ef6fb0', svg: '<path d="M6 8h12l1 12H5z"/><path d="M9 8a3 3 0 0 1 6 0"/>' },
  { key: 'music',  category: 'Entertainment',     color: '#a77bf0', svg: '<path d="M9 18V5l11-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="17" cy="16" r="3"/>' },
  { key: 'food',   category: 'Eating out',        color: '#e9b949', svg: '<path d="M4 3v5a3 3 0 0 0 6 0V3"/><path d="M7 3v18"/><path d="M17 3c-2 2-3 5-3 8h3v10"/>' },
  { key: 'fuel',   category: 'Fuel',              color: '#f08a3c', svg: '<path d="M4 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M3 21h12"/><path d="M14 10h2a2 2 0 0 1 2 2v4a1.5 1.5 0 0 0 3 0V9l-3-3"/><path d="M7 8h5"/>' },
  { key: 'health', category: 'Health',            color: '#ef5b5b', svg: '<path d="M12 20s-8-5-8-11a4.5 4.5 0 0 1 8-2.5A4.5 4.5 0 0 1 20 9c0 6-8 11-8 11z"/>' },
  { key: 'gift',   category: 'Gifts',             color: '#2fd0b9', svg: '<rect x="3" y="9" width="18" height="4"/><path d="M5 13v8h14v-8"/><path d="M12 9v12"/><path d="M12 9C9 9 7 5 9.5 4S12 7 12 9zM12 9c3 0 5-4 2.5-5S12 7 12 9z"/>' },
  { key: 'book',   category: 'Books',             color: '#a6d64a', svg: '<path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3z"/><path d="M5 17a3 3 0 0 1 3-3h11"/>' },
  { key: 'school', category: 'Education',         color: '#38bdf8', svg: '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11.5V16c0 1.5 3 3 6 3s6-1.5 6-3v-4.5"/>' },
];
export const NO_ICON = { key: 'receipt', category: 'Other', color: '#7f898f', none: true, svg: '<path d="M6 3h12v18l-2-1.5-2 1.5-2-1.5-2 1.5-2-1.5L6 21z"/><path d="M9 8h6M9 12h6"/>' };

// Keep each icon's original dark color and resolve its light variant in CSS.
export function iconColor(icon) {
  return `var(--category-${icon.key}, ${icon.color})`;
}
// Older category names that share an icon
const ICON_ALIASES = { 'bills': 'home', 'streaming': 'music', 'subscriptions': 'music' };

export function iconFor(category) {
  const name = String(category ?? '').trim().toLowerCase();
  return ICONS.find(icon => icon.category.toLowerCase() === name)
    || ICONS.find(icon => icon.key === ICON_ALIASES[name])
    || NO_ICON;
}

export function iconTile(icon, size) {
  const tile = document.createElement('span');
  tile.className = 'ic-tile' + (icon.none ? ' none' : '');
  tile.style.setProperty('--c', iconColor(icon));
  tile.style.width = tile.style.height = size + 'px';
  // The svg markup is a fixed string from ICONS above, never user input
  tile.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true">' + icon.svg + '</svg>';
  return tile;
}

// ---------------- Choose an icon dialog ----------------
let modal = null;
let state = null; // { row, rows, api, onSaved, picked }

function build() {
  modal = document.createElement('div');
  modal.className = 'modal';
  modal.id = 'icon-modal';
  modal.hidden = true;
  modal.setAttribute('role', 'dialog');
  modal.setAttribute('aria-modal', 'true');
  modal.setAttribute('aria-labelledby', 'icon-title');
  modal.innerHTML = `
    <form class="modal-box icon-box" id="icon-form" novalidate>
      <div class="icon-head">
        <div>
          <h2 id="icon-title">Choose an icon</h2>
          <p class="modal-sub" id="icon-sub"></p>
        </div>
        <span id="icon-preview" aria-hidden="true"></span>
      </div>
      <div class="modal-error" id="icon-error" role="alert" hidden></div>
      <div class="icon-grid" id="icon-grid" role="radiogroup" aria-label="Category icons"></div>
      <p class="icon-label" id="icon-label" aria-live="polite"></p>
      <fieldset class="apply-to">
        <legend>Apply to</legend>
        <label><input type="radio" name="icon-scope" value="one" checked> This transaction only</label>
        <label><input type="radio" name="icon-scope" value="merchant"> All transactions from this merchant</label>
      </fieldset>
      <div class="modal-actions">
        <button type="button" class="btn" id="icon-cancel">Cancel</button>
        <button type="submit" class="btn primary">Save</button>
      </div>
    </form>`;
  document.body.appendChild(modal);
  const $ = id => modal.querySelector('#' + id);
  $('icon-cancel').addEventListener('click', close);
  $('icon-form').addEventListener('submit', save);
  // Escape closes the dialog without saving
  document.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
}

function showError(message) {
  const box = modal.querySelector('#icon-error');
  box.textContent = message;
  box.hidden = !message;
}

function pick(icon) {
  state.picked = icon;
  modal.querySelector('#icon-preview').replaceChildren(iconTile(icon, 40));
  modal.querySelector('#icon-label').textContent = 'Selected: ' + icon.category;
  modal.querySelectorAll('.icon-opt').forEach(option => {
    const on = option.dataset.key === icon.key;
    option.classList.toggle('on', on);
    option.setAttribute('aria-checked', String(on));
  });
}

function close() {
  if (modal) modal.hidden = true;
  state = null;
}

async function save(event) {
  event.preventDefault();
  const { row, rows, api, onSaved, picked } = state;
  const category = picked.category;
  const wholeMerchant = modal.querySelector('input[name="icon-scope"]:checked').value === 'merchant';
  const sameMerchant = name => String(name).trim().toLowerCase() === row.merchant.trim().toLowerCase();
  const targets = rows.filter(item => (wholeMerchant ? sameMerchant(item.merchant) : item.id === row.id) && item.category !== category);
  if (targets.length === 0) { close(); return; }
  showError('');
  try {
    // One request covers a whole merchant; otherwise it is just the one row.
    const calls = wholeMerchant ? [targets[0]] : targets;
    for (const item of calls) {
      const response = await fetch(api + '?id=' + encodeURIComponent(item.id), {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(wholeMerchant ? { category, applyTo: 'merchant' } : { category }),
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok) {
        showError(data.error || 'Could not change the category.');
        await onSaved();
        return;
      }
    }
    close();
    await onSaved();
  } catch {
    showError('Could not change the category.');
  }
}

// row: the transaction to change. rows: every loaded transaction (for "all from this merchant").
// api: the transactions endpoint. onSaved: called after the change so the page can reload.
export function openCategoryDialog({ row, rows, api, onSaved, niceDate = value => value }) {
  if (!modal) build();
  state = { row, rows, api, onSaved, picked: null };
  const grid = modal.querySelector('#icon-grid');
  grid.replaceChildren();
  for (const icon of ICONS) {
    const option = document.createElement('button');
    option.type = 'button';
    option.className = 'icon-opt';
    option.dataset.key = icon.key;
    option.title = icon.category;
    option.setAttribute('role', 'radio');
    option.setAttribute('aria-label', icon.category);
    option.appendChild(iconTile(icon, 44));
    const check = document.createElement('span');
    check.className = 'check';
    check.textContent = '✓';
    option.appendChild(check);
    option.addEventListener('click', () => pick(icon));
    grid.appendChild(option);
  }
  modal.querySelector('input[name="icon-scope"][value="one"]').checked = true;
  modal.querySelector('#icon-sub').textContent = row.merchant + ' on ' + niceDate(row.date) + '. Pick an icon to set its category.';
  showError('');
  pick(iconFor(row.category));
  modal.hidden = false;
  grid.querySelector('.icon-opt.on, .icon-opt').focus();
}
