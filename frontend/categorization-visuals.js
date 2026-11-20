/**
 * Slushie - Categorized page visuals (UI only).
 *
 * Reads what the page already drew and adds pictures: an icon in each section
 * title, a ring chart beside the spending bars, and each category's icon on its
 * card. It never sends requests and never changes any text or data.
 */
import { iconFor, iconTile } from './category_icons.js';

const $ = id => document.getElementById(id);
const ICONS = {
  'inc-title': ['green', '<path d="M12 19V5M5 12l7-7 7 7"/>'],
  'bars-title': ['', '<path d="M12 3v9l7 4"/><circle cx="12" cy="12" r="9"/>'],
  'cards-title': ['', '<path d="M3 7h18M3 12h18M3 17h12"/>'],
};
for (const [id, [tone, path]] of Object.entries(ICONS)) {
  const title = $(id);
  if (!title) continue;
  const ic = document.createElement('span');
  ic.className = 'sec-ic' + (tone ? ' ' + tone : '');
  ic.setAttribute('aria-hidden', 'true');
  ic.innerHTML = '<svg viewBox="0 0 24 24">' + path + '</svg>';
  title.prepend(ic);
}

// ---------- ring chart beside the spending bars ----------
const bars = $('bars');
const sub = $('bars-sub');
const R = 80, C = 2 * Math.PI * R;
let ring = null;
function paintRing() {
  const rows = [...bars.querySelectorAll('.bar')];
  if (!rows.length) { if (ring) ring.hidden = true; return; }
  if (!ring) {
    const wrap = document.createElement('div');
    wrap.className = 'cat-spend';
    bars.before(wrap);
    ring = document.createElement('div');
    ring.className = 'cat-ring';
    ring.setAttribute('aria-hidden', 'true');
    wrap.append(ring, bars);
  }
  ring.hidden = false;
  let offset = 0, segs = '';
  for (const row of rows) {
    const share = parseFloat(row.querySelector('.fill')?.style.width) || 0;
    const len = C * share / 100;
    const color = row.style.getPropertyValue('--c');
    segs += `<circle class="seg" r="${R}" cx="100" cy="100" stroke="${color}" stroke-dasharray="${Math.max(len - 2, 0)} ${C}" stroke-dashoffset="${-offset}"/>`;
    offset += len;
  }
  const text = sub.textContent;
  const amount = text.includes(':') ? text.slice(text.lastIndexOf(':') + 1).trim() : '';
  ring.innerHTML = `<svg viewBox="0 0 200 200"><circle class="base" r="${R}" cx="100" cy="100"/>${segs}</svg>` +
    `<div class="mid"><small>Spent</small><strong></strong></div>`;
  ring.querySelector('strong').textContent = amount;
}

// ---------- category icon on each card ----------
const cards = $('cat-cards');
function paintIcons() {
  for (const head of cards.querySelectorAll('.cat-head')) {
    if (head.querySelector('.ic-tile')) continue;
    const name = head.querySelector('.nm')?.textContent || '';
    const tile = iconTile(iconFor(name), 36);
    tile.setAttribute('aria-hidden', 'true');
    head.querySelector('.dot')?.after(tile);
  }
}

if (bars && sub) {
  new MutationObserver(paintRing).observe(bars, { childList: true });
  paintRing();
}
if (cards) {
  new MutationObserver(paintIcons).observe(cards, { childList: true });
  paintIcons();
}
