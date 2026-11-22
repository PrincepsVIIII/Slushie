/**
 * Slushie - Settings visuals (UI only).
 *
 * Adds an icon to each settings section title. It never sends requests and
 * never changes any text or data.
 */
const ICONS = {
  'currency-title': ['green', '<circle cx="12" cy="12" r="9"/><path d="M15 9.5c-.5-1-1.6-1.5-3-1.5-1.7 0-3 .9-3 2s1.3 1.7 3 2 3 .9 3 2-1.3 2-3 2c-1.4 0-2.5-.5-3-1.5M12 6v2M12 16v2"/>'],
  'income-range-title': ['grape', '<path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/>'],
  'username-title': ['', '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>'],
  'password-title': ['', '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>'],
};
for (const [id, [tone, path]] of Object.entries(ICONS)) {
  const title = document.getElementById(id);
  if (!title) continue;
  const ic = document.createElement('span');
  ic.className = 'set-ic' + (tone ? ' ' + tone : '');
  ic.setAttribute('aria-hidden', 'true');
  ic.innerHTML = '<svg viewBox="0 0 24 24">' + path + '</svg>';
  title.prepend(ic);
}
