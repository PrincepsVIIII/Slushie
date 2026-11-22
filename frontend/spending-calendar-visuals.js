/**
 * Slushie - Spending Calendar visuals (UI only).
 *
 * Reads the day tiles the calendar already drew and shades each one by how much
 * of the month's biggest day it spent.
 * Days with nothing spent are dimmed. It only reads the amounts already on
 * screen; it never sends requests and never changes any text or data.
 */
const grid = document.getElementById('calendar-days');

function amountOf(tile) {
  const text = tile.querySelector('.calendar-day-amount')?.textContent ?? '';
  const value = Number(text.replace(/[^0-9.]/g, ''));
  return Number.isFinite(value) ? value : 0;
}

function paint() {
  const tiles = [...grid.querySelectorAll('.calendar-day')];
  const amounts = tiles.map(amountOf);
  const biggest = Math.max(0, ...amounts);
  tiles.forEach((tile, index) => {
    const heat = biggest ? amounts[index] / biggest : 0;
    const value = heat.toFixed(3);
    if (tile.style.getPropertyValue('--heat') !== value) tile.style.setProperty('--heat', value);
    tile.classList.toggle('cal-zero', amounts[index] === 0);
  });
}

if (grid) {
  new MutationObserver(paint).observe(grid, {childList: true, subtree: true, characterData: true});
  paint();
}
