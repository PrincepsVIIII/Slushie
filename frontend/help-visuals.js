/**
 * Slushie - Help & support visuals (UI only).
 *
 * Draws a small slushie cup with a question mark in the page header, and a
 * bigger one above the "No questions available yet" message. It never sends
 * requests and never changes any text or data.
 */
const art = document.getElementById('help-art');
if (art) {
  art.innerHTML =
    '<svg class="help-cup" viewBox="0 0 100 100" aria-hidden="true" focusable="false">' +
      '<path class="cup-straw" d="M44 40V14l14-6"/>' +
      '<path class="cup-slush" d="M22 40h46l-4 12H26z"/>' +
      '<path class="cup-body" d="M20 36h50l-6 52a4 4 0 0 1-4 3H30a4 4 0 0 1-4-3z"/>' +
      '<path class="cup-slush" d="M28 56h34l-3 28a2 2 0 0 1-2 2H33a2 2 0 0 1-2-2z" opacity=".85"/>' +
      '<g class="bubble-group">' +
        '<circle class="bubble" cx="78" cy="22" r="16"/>' +
        '<path class="mark" d="M72 18a6 6 0 1 1 8 5.6c-1.4.6-2 1.6-2 3"/>' +
        '<circle class="mark-dot" cx="78" cy="31" r="2"/>' +
      '</g>' +
    '</svg>';
}

// When there are no questions, show a bigger cup above the page's own message.
const list = document.getElementById('faq-list');
function paintEmpty() {
  const note = list.querySelector('.faq-note');
  // Only the empty message gets the cup, not the loading or error messages.
  if (!note || note.classList.contains('faq-empty')) return;
  if (note.textContent.trim() !== 'No questions available yet') return;
  note.classList.add('faq-empty');
  note.insertAdjacentHTML('afterbegin',
    '<svg class="faq-empty-art" viewBox="0 0 100 100" aria-hidden="true" focusable="false">' +
      '<path class="cup-body" d="M20 36h50l-6 52a4 4 0 0 1-4 3H30a4 4 0 0 1-4-3z" style="fill:none;stroke:var(--muted);stroke-width:3;stroke-linejoin:round"/>' +
      '<path d="M22 40h46l-4 12H26z" style="fill:var(--accent-fill,var(--accent))"/>' +
      '<path d="M44 40V14l14-6" style="fill:none;stroke:var(--accent-fill,var(--accent));stroke-width:4;stroke-linecap:round"/>' +
    '</svg>');
}
if (list) {
  new MutationObserver(paintEmpty).observe(list, {childList: true});
  paintEmpty();
}
