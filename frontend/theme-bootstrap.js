// Apply the cached accent before first paint. This never reads or saves mode.
// Also imported by theme.js for pages without an early stylesheet/script pair.
(() => {
  if (document.documentElement.hasAttribute('data-theme')) return;
  try {
    const saved = localStorage.getItem('slushie_theme');
    const theme = ({ mint: 'hawaiian', ocean: 'slushie' })[saved] || saved;
    if (['slushie', 'cherry', 'orange', 'pineapple', 'hawaiian', 'berry', 'pink'].includes(theme)) {
      document.documentElement.setAttribute('data-theme', theme);
    }
  } catch { /* Accent selection also works when browser storage is unavailable. */ }
})();
