/**
 * Slushie - Financial Health visuals (UI only).
 *
 * Turns the score gauge into a Minecraft-style pixel heart that fills up from the bottom to
 * match the score the page already shows (64 fills it about 64% of the way up), in the
 * user's theme color. It reads the gauge the page already drew; it never sends
 * requests and never changes the score, its text, or its label.
 */
const NS = 'http://www.w3.org/2000/svg';
const gauge = document.getElementById('gauge');
const number = document.getElementById('gauge-number');
const sub = document.getElementById('gauge-sub');

// A Minecraft-style pixel heart, 13 x 12 pixels, top row first.
// H = shine, F = the part that fills with the score. A thin outline is drawn around it.
const HEART = [
  '..FFF...FFF..',
  '.FHHFF.FFFFF.',
  'FHHFFFFFFFFFF',
  'FHFFFFFFFFFFF',
  'FFFFFFFFFFFFF',
  'FFFFFFFFFFFFF',
  '.FFFFFFFFFFF.',
  '..FFFFFFFFF..',
  '...FFFFFFF...',
  '....FFFFF....',
  '.....FFF.....',
  '......F......',
];
const SIZE = 13, LEFT = (200 - SIZE * 13) / 2, TOP = 10;

let pixelRows = [];   // rows of heart pixels, bottom row first, so filling goes straight up
function build() {
  gauge.setAttribute('viewBox', '0 0 200 200');
  const heart = document.createElementNS(NS, 'g');
  heart.setAttribute('class', 'heart');
  heart.setAttribute('shape-rendering', 'crispEdges');
  const rows = [];
  const fills = (r, c) => 'FH'.includes(HEART[r]?.[c] ?? '.');
  let outline = '';
  HEART.forEach((row, r) => {
    const cells = [];
    [...row].forEach((mark, c) => {
      if (!fills(r, c)) return;
      const x = LEFT + c * SIZE, y = TOP + r * SIZE;
      const px = document.createElementNS(NS, 'rect');
      px.setAttribute('class', mark === 'H' ? 'px shine' : 'px');
      px.setAttribute('x', String(x));
      px.setAttribute('y', String(y));
      px.setAttribute('width', String(SIZE));
      px.setAttribute('height', String(SIZE));
      heart.append(px);
      cells.push(px);
      // A thin outline on every side of a heart pixel that faces the outside.
      if (!fills(r - 1, c)) outline += `M${x} ${y}h${SIZE}`;
      if (!fills(r + 1, c)) outline += `M${x} ${y + SIZE}h${SIZE}`;
      if (!fills(r, c - 1)) outline += `M${x} ${y}v${SIZE}`;
      if (!fills(r, c + 1)) outline += `M${x + SIZE} ${y}v${SIZE}`;
    });
    rows.push(cells);
  });
  const line = document.createElementNS(NS, 'path');
  line.setAttribute('class', 'px-outline');
  line.setAttribute('d', outline);
  heart.append(line);
  pixelRows = rows.reverse();
  pixelRows.forEach((row, i) => row.forEach(px => px.style.setProperty('--i', String(i))));
  gauge.prepend(heart);
  // The score sits inside the heart and its words sit under it.
  number.setAttribute('y', '104');
  sub.setAttribute('y', '192');
}

function paint() {
  const score = Number(number.textContent);
  const level = Number.isFinite(score) ? Math.max(0, Math.min(100, score)) / 100 : 0;
  // Whole rows light up, so the fill line is always level.
  const lit = Math.round(pixelRows.length * level);
  pixelRows.forEach((row, i) => row.forEach(px => px.classList.toggle('on', i < lit)));
}

if (gauge && number && sub) {
  build();
  new MutationObserver(paint).observe(number, {childList: true, characterData: true, subtree: true});
  paint();
}
