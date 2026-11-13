// Apply the cached accent before first paint. This never reads or saves mode.
// Also imported by theme.js for pages without an early stylesheet/script pair.
(() => {
  if (document.documentElement.hasAttribute('data-theme')) return;
  try {
    const theme = localStorage.getItem('slushie_theme');
    if (['slushie', 'berry', 'mint', 'ocean'].includes(theme)) {
      document.documentElement.setAttribute('data-theme', theme);
    }
  } catch { /* Accent selection also works when browser storage is unavailable. */ }
})();
