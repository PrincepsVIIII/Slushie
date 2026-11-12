/**
 * Slushie Color Themes Frontend Controller (frontend/theme.js)
 *
 * Implements client-side theme switching, accessible popover menu,
 * dynamic CSS variable application, and synchronization with /api/theme.php.
 */

const THEMES = {
  slushie: {
    name: 'Slushie',
    accent: '#ff8968',
    accentTint: '#35221d',
  },
  berry: {
    name: 'Berry',
    accent: '#b784f7',
    accentTint: '#2c1a3f',
  },
  mint: {
    name: 'Mint',
    accent: '#34d399',
    accentTint: '#142e23',
  },
  ocean: {
    name: 'Ocean',
    accent: '#38bdf8',
    accentTint: '#142838',
  },
};

const DEFAULT_THEME = 'slushie';
let activeTheme = DEFAULT_THEME;
let menuElement = null;
let toggleButton = null;

export function getThemeApiUrl() {
  return window.location.pathname.includes('/frontend/') ? '../api/theme.php' : 'api/theme.php';
}

export function ensureThemeStyles() {
  if (!document.querySelector('link[href*="theme.css"]')) {
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = new URL('theme.css', import.meta.url).href;
    document.head.appendChild(link);
  }
}

export function applyTheme(themeName) {
  const normalized = (themeName || '').toLowerCase().trim();
  const theme = THEMES[normalized] ? normalized : DEFAULT_THEME;
  activeTheme = theme;
  const config = THEMES[theme];

  document.documentElement.setAttribute('data-theme', theme);
  document.documentElement.style.setProperty('--accent', config.accent);
  document.documentElement.style.setProperty('--accent-tint', config.accentTint);

  if (document.body) {
    document.body.setAttribute('data-theme', theme);
    document.body.style.setProperty('--accent', config.accent);
    document.body.style.setProperty('--accent-tint', config.accentTint);
  }

  try {
    localStorage.setItem('slushie_theme', theme);
  } catch {}
}

export function updateActiveMarker(themeName) {
  const normalized = (themeName || '').toLowerCase().trim();
  const theme = THEMES[normalized] ? normalized : DEFAULT_THEME;
  activeTheme = theme;

  if (!menuElement) return;
  const options = menuElement.querySelectorAll('.theme-option');
  options.forEach((btn) => {
    const optTheme = btn.getAttribute('data-theme');
    const isCurrent = optTheme === theme;
    btn.setAttribute('aria-checked', isCurrent ? 'true' : 'false');
    btn.setAttribute('aria-current', isCurrent ? 'true' : 'false');
    btn.classList.toggle('active', isCurrent);
    const check = btn.querySelector('.theme-check');
    if (check) {
      check.style.display = isCurrent ? 'inline-block' : 'none';
    }
  });
}

export async function selectTheme(themeName) {
  const normalized = (themeName || '').toLowerCase().trim();
  const theme = THEMES[normalized] ? normalized : DEFAULT_THEME;

  // Immediate UI update without waiting for network
  applyTheme(theme);
  updateActiveMarker(theme);

  // Close menu after a brief delay for clean tactile feedback
  setTimeout(() => {
    closeMenu();
  }, 100);

  // Send POST request to backend theme endpoint
  try {
    const apiUrl = getThemeApiUrl();
    const response = await fetch(apiUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'Accept': 'application/json',
      },
      body: `theme=${encodeURIComponent(theme)}`,
    });

    if (response.ok) {
      const data = await response.json();
      if (data && typeof data.theme === 'string') {
        const confirmed = THEMES[data.theme.toLowerCase().trim()] ? data.theme.toLowerCase().trim() : DEFAULT_THEME;
        applyTheme(confirmed);
        updateActiveMarker(confirmed);
      }
    }
  } catch (err) {
    console.error('Failed to persist theme:', err);
  }
}

export async function loadSavedTheme() {
  const apiUrl = getThemeApiUrl();
  try {
    const response = await fetch(apiUrl, {
      method: 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        'Accept': 'application/json',
      },
    });

    if (response.ok) {
      const data = await response.json();
      const raw = data && typeof data.theme === 'string' ? data.theme.toLowerCase().trim() : '';
      const theme = THEMES[raw] ? raw : DEFAULT_THEME;
      applyTheme(theme);
      updateActiveMarker(theme);
    } else {
      applyTheme(DEFAULT_THEME);
      updateActiveMarker(DEFAULT_THEME);
    }
  } catch {
    applyTheme(DEFAULT_THEME);
    updateActiveMarker(DEFAULT_THEME);
  }
}

export function createMenu() {
  if (menuElement) return menuElement;

  menuElement = document.createElement('div');
  menuElement.id = 'theme-menu';
  menuElement.className = 'theme-menu';
  menuElement.setAttribute('role', 'menu');
  menuElement.setAttribute('aria-label', 'Theme selection');
  menuElement.hidden = true;

  const header = document.createElement('div');
  header.className = 'theme-menu-header';
  header.textContent = 'Theme';
  menuElement.appendChild(header);

  const optionsContainer = document.createElement('div');
  optionsContainer.className = 'theme-menu-options';
  optionsContainer.setAttribute('role', 'radiogroup');
  optionsContainer.setAttribute('aria-label', 'Available themes');

  for (const [key, t] of Object.entries(THEMES)) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'theme-option' + (key === activeTheme ? ' active' : '');
    btn.setAttribute('role', 'menuitemradio');
    btn.setAttribute('data-theme', key);
    btn.setAttribute('aria-checked', key === activeTheme ? 'true' : 'false');
    btn.setAttribute('aria-current', key === activeTheme ? 'true' : 'false');

    const preview = document.createElement('span');
    preview.className = 'theme-color-preview';
    preview.style.backgroundColor = t.accent;

    const name = document.createElement('span');
    name.className = 'theme-option-name';
    name.textContent = t.name;

    const check = document.createElement('span');
    check.className = 'theme-check';
    check.setAttribute('aria-hidden', 'true');
    check.textContent = '✓';
    check.style.display = key === activeTheme ? 'inline-block' : 'none';

    btn.appendChild(preview);
    btn.appendChild(name);
    btn.appendChild(check);

    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      selectTheme(key);
    });

    optionsContainer.appendChild(btn);
  }

  menuElement.appendChild(optionsContainer);
  document.body.appendChild(menuElement);

  return menuElement;
}

export function positionMenu() {
  if (!menuElement) return;
  if (!toggleButton) {
    toggleButton = document.querySelector('.topbar a[href*="not_found.php"], .topbar [aria-label*="Theme"], #theme-toggle, .theme-toggle');
  }
  if (!toggleButton) return;

  const rect = toggleButton.getBoundingClientRect();
  const top = rect.bottom + 8;
  const right = Math.max(12, Math.round(window.innerWidth - rect.right));

  menuElement.style.position = 'fixed';
  menuElement.style.top = `${top}px`;
  menuElement.style.right = `${right}px`;
  menuElement.style.left = 'auto';
}

export function openMenu() {
  createMenu();
  updateActiveMarker(activeTheme);
  positionMenu();
  menuElement.hidden = false;
  if (toggleButton) {
    toggleButton.setAttribute('aria-expanded', 'true');
  }
}

export function closeMenu() {
  if (!menuElement) return;
  menuElement.hidden = true;
  if (toggleButton) {
    toggleButton.setAttribute('aria-expanded', 'false');
  }
}

export function toggleMenu() {
  if (!menuElement || menuElement.hidden) {
    openMenu();
  } else {
    closeMenu();
  }
}

function initTheme() {
  ensureThemeStyles();
  toggleButton = document.querySelector('.topbar a[href*="not_found.php"], .topbar [aria-label*="Theme"], #theme-toggle, .theme-toggle');
  if (toggleButton) {
    toggleButton.setAttribute('id', 'theme-toggle');
    toggleButton.setAttribute('aria-label', 'Theme');
    toggleButton.setAttribute('title', 'Theme');
    toggleButton.setAttribute('aria-haspopup', 'menu');
    toggleButton.setAttribute('aria-expanded', 'false');
    toggleButton.setAttribute('role', 'button');
  }
  createMenu();
}

// Global click & key listeners
document.addEventListener('click', (e) => {
  const toggle = e.target.closest('.topbar a[href*="not_found.php"], .topbar [aria-label*="Theme"], #theme-toggle, .theme-toggle');
  if (toggle) {
    e.preventDefault();
    toggleButton = toggle;
    toggleMenu();
    return;
  }

  if (menuElement && !menuElement.hidden && menuElement.contains(e.target)) {
    return;
  }

  if (menuElement && !menuElement.hidden) {
    closeMenu();
  }
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && menuElement && !menuElement.hidden) {
    closeMenu();
    if (toggleButton && typeof toggleButton.focus === 'function') {
      toggleButton.focus();
    }
  }
});

window.addEventListener('resize', () => {
  if (menuElement && !menuElement.hidden) {
    positionMenu();
  }
});

// Immediate synchronization with local cache to eliminate flash of unstyled theme
try {
  const cachedTheme = localStorage.getItem('slushie_theme');
  if (cachedTheme && THEMES[cachedTheme]) {
    applyTheme(cachedTheme);
  }
} catch {}

// Initialization
ensureThemeStyles();
loadSavedTheme();

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initTheme);
} else {
  initTheme();
}
