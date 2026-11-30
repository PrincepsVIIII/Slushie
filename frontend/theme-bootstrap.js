// Apply the cached accent and light/dark mode before first paint. Nothing is
// saved here: theme.js and mode.js cache what the server confirms.
// Also imported by theme.js for pages without an early stylesheet/script pair.
(() => {
  if (document.documentElement.hasAttribute('data-mode')) return;
  try {
    const mode = localStorage.getItem('slushie_mode');
    if (mode === 'light' || mode === 'dark') {
      document.documentElement.setAttribute('data-mode', mode);
    }
  } catch { /* mode.js still loads the saved mode when browser storage is unavailable. */ }
})();

(() => {
  if (document.documentElement.hasAttribute('data-theme')) return;
  try {
    const saved = localStorage.getItem('slushie_theme');
    const theme = ({ mint: 'hawaiian', ocean: 'slushie' })[saved] || saved;
    if (['slushie', 'cherry', 'orange', 'pineapple', 'hawaiian', 'berry', 'pink', 'christmas'].includes(theme)) {
      document.documentElement.setAttribute('data-theme', theme);
    }
  } catch { /* Accent selection also works when browser storage is unavailable. */ }
})();
