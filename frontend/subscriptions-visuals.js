/**
 * Slushie - Subscriptions visuals (UI only).
 *
 * Reads what the page already drew and adds pictures: an icon in each section
 * title, a letter badge on each subscription and on its details, and a calendar
 * drawing when the list is empty. It never sends requests and never changes any
 * text or data.
 */
const $ = id => document.getElementById(id);
// Badge colors are shades of the theme color, each with a letter color that stays readable on it
const COLORS = [['var(--chart-1)', '#0B2440'], ['var(--chart-3)', '#fff'], ['var(--chart-5)', '#fff'], ['var(--chart-7)', '#fff'], ['var(--chart-2)', '#0B2440']];

// The same name always gets the same badge color
function colorFor(name) {
  let hash = 0;
  for (const ch of name) hash = (hash * 31 + ch.codePointAt(0)) >>> 0;
  return COLORS[hash % COLORS.length];
}
function badge(name) {
  const b = document.createElement('span');
  b.className = 'sub-badge';
  b.setAttribute('aria-hidden', 'true');
  b.textContent = [...name.trim()][0] || '?';
  const [bg, fg] = colorFor(name.trim().toLowerCase());
  b.style.setProperty('--b', bg);
  b.style.setProperty('--bt', fg);
  return b;
}

// Section title icons
const listTitle = document.querySelector('#subscriptions-list-section .ch h2');
if (listTitle) {
  const ic = document.createElement('span');
  ic.className = 'sub-ic';
  ic.setAttribute('aria-hidden', 'true');
  ic.innerHTML = '<svg viewBox="0 0 24 24"><path d="M17 2l4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14"/><path d="M7 22l-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/></svg>';
  listTitle.prepend(ic);
}

// Letter badge on each subscription tile
const tbody = $('subscriptions-tbody');
function paintRows() {
  for (const row of tbody.querySelectorAll('tr.sub-row')) {
    const name = row.querySelector('.sub-name')?.textContent || '';
    const old = row.querySelector('td.sub-badge-cell');
    if (old && old.dataset.name === name) continue;
    old?.remove();
    const cell = document.createElement('td');
    cell.className = 'sub-badge-cell sub-badge';
    cell.dataset.name = name;
    const b = badge(name);
    cell.textContent = b.textContent;
    cell.style.setProperty('--b', b.style.getPropertyValue('--b'));
    cell.style.setProperty('--bt', b.style.getPropertyValue('--bt'));
    cell.setAttribute('aria-hidden', 'true');
    row.prepend(cell);
  }
}

// Letter badge beside the details title
const detailsName = $('details-name-value');
const detailsTitle = $('details-sub-title');
function paintDetails() {
  const name = detailsName.textContent;
  let b = detailsTitle.parentElement.querySelector('.sub-badge');
  if (!name || name === '-') { b?.remove(); return; }
  if (b && b.dataset.name === name) return;
  b?.remove();
  b = badge(name);
  b.dataset.name = name;
  detailsTitle.before(b);
}

// Calendar drawing above "You have no subscriptions yet."
function paintEmpty() {
  const empty = $('empty-state');
  if (!empty || empty.classList.contains('sub-empty')) return;
  empty.classList.add('sub-empty');
  empty.insertAdjacentHTML('afterbegin',
    '<svg class="sub-empty-art" viewBox="0 0 150 130" aria-hidden="true" focusable="false">' +
      '<rect class="page" x="10" y="18" width="104" height="96" rx="12"/>' +
      '<path class="top" d="M10 30a12 12 0 0 1 12-12h80a12 12 0 0 1 12 12v12H10z"/>' +
      '<rect class="ring" x="32" y="8" width="8" height="20" rx="4"/><rect class="ring" x="84" y="8" width="8" height="20" rx="4"/>' +
      '<g class="day"><rect x="24" y="54" width="16" height="14" rx="3"/><rect x="48" y="54" width="16" height="14" rx="3"/><rect x="72" y="54" width="16" height="14" rx="3"/>' +
      '<rect x="24" y="78" width="16" height="14" rx="3"/><rect x="48" y="78" width="16" height="14" rx="3"/></g>' +
      '<g class="loop"><path d="M130 96a18 18 0 1 1-6-13.4"/><path d="M126 72v11h-11"/></g>' +
    '</svg>');
}

if (tbody) {
  new MutationObserver(paintRows).observe(tbody, { childList: true, subtree: true, characterData: true });
  paintRows();
}
if (detailsName && detailsTitle) {
  new MutationObserver(paintDetails).observe(detailsName, { childList: true, characterData: true, subtree: true });
  paintDetails();
}
const list = $('subscriptions-list-section');
if (list) {
  new MutationObserver(paintEmpty).observe(list, { childList: true });
  paintEmpty();
}
