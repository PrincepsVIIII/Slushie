/**
 * Slushie - Wish List visuals (UI only).
 *
 * Adds a small gift box drawing to the wish list summary. It never sends
 * requests and never changes any text or data.
 */
const summary = document.getElementById('wl-summary');
if (summary) {
  summary.insertAdjacentHTML('beforeend',
    '<svg class="wl-gift" viewBox="0 0 120 110" aria-hidden="true" focusable="false">' +
      '<g class="wl-gift-lid-group">' +
        '<path class="wl-bow" d="M60 34c-10-18-30-20-30-8s18 10 30 8zM60 34c10-18 30-20 30-8s-18 10-30 8z"/>' +
        '<rect class="wl-lid" x="14" y="34" width="92" height="20" rx="4"/>' +
        '<rect class="wl-ribbon" x="54" y="34" width="12" height="20"/>' +
      '</g>' +
      '<rect class="wl-box" x="20" y="54" width="80" height="50" rx="4"/>' +
      '<rect class="wl-ribbon" x="54" y="54" width="12" height="50"/>' +
    '</svg>');
}

// When the wish list is empty, show a big open gift box above the page's own
// "Your wish list is empty." message.
const rows = document.getElementById('wl-rows');
function paintEmpty() {
  const note = rows.querySelector('.wl-note');
  // The empty message is the only note with a bold first line.
  if (!note || !note.querySelector('strong') || note.classList.contains('wl-empty')) return;
  note.classList.add('wl-empty');
  note.insertAdjacentHTML('afterbegin',
    '<svg class="wl-empty-art" viewBox="0 0 160 140" aria-hidden="true" focusable="false">' +
      '<g class="wl-empty-sparkles"><path d="M28 30l3 7 7 3-7 3-3 7-3-7-7-3 7-3z"/><path d="M134 20l2 5 5 2-5 2-2 5-2-5-5-2 5-2z"/><path d="M128 70l2 4 4 2-4 2-2 4-2-4-4-2 4-2z"/></g>' +
      '<g class="wl-empty-lid"><rect x="34" y="44" width="92" height="20" rx="4"/><rect class="wl-empty-ribbon" x="74" y="44" width="12" height="20"/></g>' +
      '<rect class="wl-empty-inside" x="40" y="72" width="80" height="12"/>' +
      '<rect class="wl-empty-box" x="40" y="78" width="80" height="54" rx="4"/>' +
      '<rect class="wl-empty-ribbon" x="74" y="78" width="12" height="54"/>' +
    '</svg>');
}
if (rows) {
  new MutationObserver(paintEmpty).observe(rows, {childList: true});
  paintEmpty();
}
