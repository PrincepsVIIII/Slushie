/**
 * Slushie - Budgets page visuals (UI only, same look as the Overview).
 * Puts each category's icon (from category_icons.js) next to its name and
 * gives the row that category's color. The category text is unchanged, and
 * this never sends requests or changes any data.
 */
import {iconFor, iconColor} from './category_icons.js';

document.querySelectorAll('.exp[data-category]').forEach(row => {
  const icon = iconFor(row.dataset.category);
  const cell = row.querySelector('.cat');
  if (!cell || cell.querySelector('.bud-ic')) return;
  const badge = document.createElement('span');
  badge.className = 'bud-ic';
  badge.setAttribute('aria-hidden', 'true');
  // icon.svg is a fixed string from category_icons.js, never user input
  badge.innerHTML = '<svg viewBox="0 0 24 24">' + icon.svg + '</svg>';
  row.style.setProperty('--cat', iconColor(icon));
  cell.prepend(badge);
});
