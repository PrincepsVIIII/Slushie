/**
 * Slushie - Goals visuals (UI only).
 *
 * Draws a slushie cup next to each goal (and next to the overall total) that is
 * filled to the percent the page already shows, and adds a progress bar under
 * "Total Saved Towards Goals". It only reads what the page drew; it never sends
 * requests and never changes any text or data.
 */
const NS = 'http://www.w3.org/2000/svg';
let cupCount = 0;

// Cup body (inside the lid) in a 60 x 84 box: top at y=28, bottom at y=80.
const BODY = 'M10 28 H50 L45 80 H15 Z';
const TOP = 28, BOTTOM = 80;

function el(name, attrs) {
  const node = document.createElementNS(NS, name);
  for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value);
  return node;
}

function makeCup(className) {
  const id = 'goal-cup-' + (++cupCount);
  const svg = el('svg', {class: 'goal-cup ' + className, viewBox: '0 0 60 84', 'aria-hidden': 'true', focusable: 'false'});
  const clip = el('clipPath', {id});
  clip.append(el('path', {d: BODY}));
  const defs = el('defs', {});
  defs.append(clip);
  const inside = el('g', {'clip-path': `url(#${id})`});
  inside.append(el('path', {class: 'cup-back', d: BODY}));
  const slush = el('g', {class: 'cup-slush'});
  // a wavy slush surface that drifts sideways
  let wave = 'M-60 4';
  for (let x = -60; x < 120; x += 20) wave += ` Q ${x + 10} ${x % 40 === 0 ? 0 : 8} ${x + 20} 4`;
  slush.append(el('path', {class: 'cup-wave', d: wave + ' V 120 H -60 Z'}));
  inside.append(slush);
  svg.append(defs,
    el('path', {class: 'cup-straw', d: 'M33 30 L41 3'}),
    inside,
    el('path', {class: 'cup-lid', d: 'M7 24 Q30 6 53 24 Z'}),
    el('rect', {class: 'cup-rim', x: 5, y: 23, width: 50, height: 6, rx: 3}),
    el('path', {class: 'cup-glass', d: BODY}));
  return svg;
}

function fill(svg, percent) {
  const level = Math.max(0, Math.min(100, percent)) / 100;
  const y = level === 0 ? BOTTOM + 6 : BOTTOM - (BOTTOM - TOP + 4) * level;
  svg.querySelector('.cup-slush').style.transform = `translateY(${y}px)`;
  svg.classList.toggle('done', level >= 1);
}

// One cup per goal, filled to that goal's progress bar.
function paintGoals() {
  for (const li of document.querySelectorAll('.goal-item')) {
    const bar = li.querySelector('[role="progressbar"]');
    if (!bar) continue;
    let cup = li.querySelector(':scope > .goal-cup');
    if (!cup) { cup = makeCup('small'); li.prepend(cup); }
    fill(cup, Number(bar.getAttribute('aria-valuenow')) || 0);
  }
}

// A big cup and a bar for the overall total.
const pct = document.getElementById('total-saved-pct');
const tile = document.getElementById('total-saved');
if (pct && tile) {
  const cup = makeCup('big');
  tile.prepend(cup);
  const bar = document.createElement('div');
  bar.className = 'goals-total-bar';
  bar.setAttribute('aria-hidden', 'true');
  bar.append(document.createElement('i'));
  tile.append(bar);
  const paintTotal = () => {
    const value = Math.max(0, Math.min(100, Number(pct.textContent) || 0));
    bar.firstChild.style.width = value + '%';
    fill(cup, value);
  };
  new MutationObserver(paintTotal).observe(pct, {childList: true, characterData: true, subtree: true});
  paintTotal();
}

const list = document.querySelector('.goal-list');
if (list) {
  new MutationObserver(paintGoals).observe(list, {childList: true, subtree: true, attributes: true, attributeFilter: ['aria-valuenow']});
  paintGoals();
}
