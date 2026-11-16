/**
 * Slushie - Financial Planning visuals (UI only).
 *
 * - Each savings goal gets a progress ring filled to the "$X saved of $Y" the page
 *   already shows (green when the goal is completed).
 * - The Available Funds Pool gets a small drawing of coin stacks growing.
 * - Each investment suggestion gets a small picture for its category tag
 *   (an arrow going up for Growth, an hourglass for Retirement, a shield for
 *   Capital Preservation).
 * It only reads the page; it never sends requests and never changes any text or data.
 */
const NS = 'http://www.w3.org/2000/svg';

function el(name, attrs = {}) {
  const node = document.createElementNS(NS, name);
  for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value);
  return node;
}

function money(text) {
  const value = Number(String(text).replace(/[^0-9.]/g, ''));
  return Number.isFinite(value) ? value : 0;
}

// ---- progress ring per savings goal ----
function makeRing() {
  const svg = el('svg', {class: 'fp-ring', viewBox: '0 0 44 44', 'aria-hidden': 'true', focusable: 'false'});
  svg.append(el('circle', {class: 'ring-track', cx: 22, cy: 22, r: 18, pathLength: 100}),
             el('circle', {class: 'ring-fill', cx: 22, cy: 22, r: 18, pathLength: 100, 'stroke-dasharray': '0 100'}));
  return svg;
}

const list = document.getElementById('goals-list');
function paintGoals() {
  for (const item of list.querySelectorAll('.goal-mini-item')) {
    const text = item.querySelector('.goal-saved-text')?.textContent ?? '';
    const [saved, target] = text.split(' of ');
    const done = !!item.querySelector('.goal-status-badge.completed');
    const percent = done ? 100 : (target !== undefined && money(target) > 0 ? Math.min(100, money(saved) / money(target) * 100) : 0);
    let ring = item.querySelector(':scope > .fp-ring');
    if (!ring) { ring = makeRing(); item.prepend(ring); }
    // let the ring sweep in after it is drawn
    requestAnimationFrame(() => ring.querySelector('.ring-fill').setAttribute('stroke-dasharray', `${percent.toFixed(1)} 100`));
    ring.classList.toggle('done', percent >= 100);
  }
}
if (list) {
  new MutationObserver(paintGoals).observe(list, {childList: true});
  paintGoals();
}

// ---- coin stacks beside the funds pool ----
const pool = document.querySelector('.funds-pool-card');
if (pool) {
  const svg = el('svg', {class: 'fp-coins', viewBox: '0 0 160 90', 'aria-hidden': 'true', focusable: 'false'});
  [[20, 3], [62, 5], [104, 7]].forEach(([x, count], stack) => {
    for (let i = 0; i < count; i++) {
      const coin = el('g', {class: 'coin', style: `--d:${(stack * 7 + i) * 70}ms`});
      const y = 78 - i * 9;
      coin.append(el('ellipse', {class: 'coin-side', cx: x + 18, cy: y + 4, rx: 18, ry: 6}),
                  el('ellipse', {class: 'coin-top', cx: x + 18, cy: y, rx: 18, ry: 6}));
      svg.append(coin);
    }
  });
  pool.append(svg);
}

// ---- a small picture for each suggestion's category ----
const ICONS = {
  growth: 'M5 17l5-5 4 4 7-8M15 8h6v6',
  retirement: 'M7 3h10M7 21h10M8 3c0 5 8 5 8 9s-8 4-8 9M16 3c0 5-8 5-8 9s8 4 8 9',
  'capital-preservation': 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z',
};
const suggestions = document.getElementById('suggestions-list');
function paintSuggestions() {
  for (const card of suggestions.querySelectorAll('.suggestion-card')) {
    if (card.querySelector('.fp-cat-ic')) continue;
    const tag = card.querySelector('.category-tag');
    const key = [...(tag?.classList ?? [])].find(c => c.startsWith('category-') && ICONS[c.slice(9)])?.slice(9);
    if (!key) continue;
    const svg = el('svg', {class: 'fp-cat-ic fp-cat-' + key, viewBox: '0 0 24 24', 'aria-hidden': 'true', focusable: 'false'});
    svg.append(el('path', {d: ICONS[key]}));
    card.querySelector('.suggestion-card-top')?.prepend(svg);
  }
}
if (suggestions) {
  new MutationObserver(paintSuggestions).observe(suggestions, {childList: true});
  paintSuggestions();
}
