// Slushie - Profile Account Information and Profile Picture Logic (frontend/profile.js)
const $ = id => document.getElementById(id);

// ---------------------------------------------------------------------------
// 1. Profile Picture Management (api/profile_picture.php)
// ---------------------------------------------------------------------------
const PFP_API = '../api/profile_picture.php';
const MAX_BYTES = 2 * 1024 * 1024;
const GENERIC_ERROR = 'Something went wrong. Please try again.';
const box = $('pfp-box'), pencil = $('pfp-pencil'), menu = $('pfp-menu'), option = $('pfp-option'), file = $('pfp-file'), status = $('pfp-status');
const placeholder = box ? box.querySelector('.pfp-blank') : null;
let blobUrl = null;

function say(text) {
  if (status) status.textContent = text;
}

async function errorText(res) {
  try {
    const body = await res.json();
    if (body && typeof body.error === 'string') return body.error;
  } catch { /* not JSON */ }
  return GENERIC_ERROR;
}

function showPicture(blob) {
  if (!box) return;
  if (blobUrl) URL.revokeObjectURL(blobUrl);
  box.replaceChildren();
  if (blob) {
    blobUrl = URL.createObjectURL(blob);
    const img = document.createElement('img');
    img.src = blobUrl;
    img.alt = 'Your profile picture';
    box.append(img);
  } else {
    blobUrl = null;
    if (placeholder) {
      box.append(placeholder);
    } else {
      const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      svg.setAttribute('class', 'pfp-blank');
      svg.setAttribute('viewBox', '0 0 100 100');
      svg.setAttribute('role', 'img');
      svg.setAttribute('aria-label', 'No profile picture');
      svg.innerHTML = '<circle cx="50" cy="38" r="18"/><path d="M14 100c0-22 16-36 36-36s36 14 36 36z"/>';
      box.append(svg);
    }
  }
  if (option) option.textContent = blob ? 'Change photo' : 'Upload photo';
}

async function loadPicture(bust) {
  let res;
  try {
    res = await fetch(bust ? PFP_API + '?t=' + Date.now() : PFP_API, { credentials: 'same-origin', cache: 'no-store' });
  } catch {
    say(GENERIC_ERROR);
    return;
  }
  if (res.status === 200) showPicture(await res.blob());
  else if (res.status === 404) showPicture(null);
  else say(res.status === 401 ? 'Please log in again.' : await errorText(res));
}

function closeMenu() {
  if (menu && pencil) {
    menu.hidden = true;
    pencil.setAttribute('aria-expanded', 'false');
  }
}

if (pencil && menu && option && file) {
  pencil.onclick = () => {
    if (menu.hidden) {
      menu.hidden = false;
      pencil.setAttribute('aria-expanded', 'true');
      option.focus();
    } else {
      closeMenu();
    }
  };

  document.addEventListener('click', event => {
    if (!menu.hidden && !event.target.closest('.pfp-edit')) closeMenu();
  });

  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !menu.hidden) {
      closeMenu();
      pencil.focus();
    }
  });

  option.onclick = () => {
    closeMenu();
    file.value = '';
    file.click();
  };

  file.onchange = async () => {
    const chosen = file.files[0];
    if (!chosen) return;
    const ext = (chosen.name.split('.').pop() || '').toLowerCase();
    const typeOk = chosen.type === 'image/jpeg' || chosen.type === 'image/png';
    if (!typeOk || !['jpg', 'jpeg', 'png'].includes(ext)) {
      say('Please choose a JPG or PNG image.');
      return;
    }
    if (chosen.size > MAX_BYTES) {
      say('Picture must be 2 MB or smaller.');
      return;
    }

    say('');
    const form = new FormData();
    form.append('picture', chosen);
    pencil.disabled = true;
    try {
      let res;
      try {
        res = await fetch(PFP_API, { method: 'POST', body: form, credentials: 'same-origin' });
      } catch {
        say(GENERIC_ERROR);
        return;
      }
      if (res.status === 401) { say('Please log in again.'); return; }
      if (!res.ok) { say(await errorText(res)); return; }
      await loadPicture(true);
      document.dispatchEvent(new Event('profile-picture-changed'));
    } finally {
      pencil.disabled = false;
      file.value = '';
    }
  };

  loadPicture(false).finally(() => { pencil.disabled = false; });
}

// ---------------------------------------------------------------------------
// 2. Formatting Helpers for Account Information
// ---------------------------------------------------------------------------
function cleanText(val, fallback = 'Not set') {
  if (val === null || val === undefined || val === '') return fallback;
  const s = String(val).trim();
  if (s === '' || s.toLowerCase() === 'null' || s.toLowerCase() === 'undefined') return fallback;
  return s;
}

function formatMemberSince(dateStr) {
  if (!dateStr || typeof dateStr !== 'string') return 'Not set';
  const clean = dateStr.trim();
  if (clean === '' || clean.toLowerCase() === 'null' || clean.toLowerCase() === 'undefined') return 'Not set';
  const parts = clean.split('-');
  if (parts.length === 3) {
    const year = parseInt(parts[0], 10);
    const month = parseInt(parts[1], 10) - 1;
    const day = parseInt(parts[2], 10);
    if (!isNaN(year) && !isNaN(month) && !isNaN(day)) {
      const d = new Date(year, month, day);
      return d.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
    }
  }
  return clean;
}

function formatTheme(theme) {
  if (!theme || typeof theme !== 'string') return 'Slushie';
  const t = theme.toLowerCase().trim();
  const themeMap = {
    slushie: 'Slushie',
    blue: 'Slushie',
    strawberry: 'Strawberry',
    mango: 'Mango',
    grape: 'Grape',
    pineapple: 'Pineapple',
    lime: 'Lime',
    watermelon: 'Watermelon',
    blackberry: 'Blackberry',
    blueberry: 'Blueberry',
    banana: 'Banana',
  };
  return themeMap[t] || (t.charAt(0).toUpperCase() + t.slice(1));
}

function formatMode(mode) {
  if (!mode || typeof mode !== 'string') return 'Dark';
  const m = mode.toLowerCase().trim();
  return m === 'light' ? 'Light' : 'Dark';
}

function updateUsernameAcrossUI(newUsername) {
  const infoUsername = $('info-username');
  if (infoUsername) infoUsername.textContent = newUsername;

  const pfpName = document.querySelector('.pfp-name');
  if (pfpName) pfpName.textContent = newUsername;

  const sidebarUsername = $('sidebar-username');
  if (sidebarUsername) sidebarUsername.textContent = newUsername;

  document.querySelectorAll('.who .av').forEach(circle => {
    if (!circle.querySelector('img')) {
      circle.textContent = newUsername.slice(0, 2).toUpperCase();
    }
  });
}

// ---------------------------------------------------------------------------
// 3. Account Information Retrieval and Display (api/profile.php)
// ---------------------------------------------------------------------------
const PROFILE_API = '../api/profile.php';

function showProfileError() {
  const errorBox = $('profile-error');
  const contentBox = $('profile-info-content');
  if (errorBox) errorBox.hidden = false;
  if (contentBox) contentBox.hidden = true;
}

function renderProfile(data) {
  const errorBox = $('profile-error');
  const contentBox = $('profile-info-content');
  if (errorBox) errorBox.hidden = true;
  if (contentBox) contentBox.hidden = false;

  const username = cleanText(data.username, '');
  const email = cleanText(data.email, 'Not set');
  const memberSince = formatMemberSince(data.memberSince);
  const currency = cleanText(data.currency, 'USD');
  const incomeRange = cleanText(data.incomeRange, 'Not set');
  const themeFormatted = formatTheme(data.theme);
  const modeFormatted = formatMode(data.mode);
  const appearance = `${themeFormatted} (${modeFormatted})`;
  const accountCount = Number(data.accountCount ?? 0);
  const goalCount = Number(data.goalCount ?? 0);

  if ($('info-username')) $('info-username').textContent = username;
  if ($('info-email')) $('info-email').textContent = email;
  if ($('info-member-since')) $('info-member-since').textContent = memberSince;
  if ($('info-currency')) $('info-currency').textContent = currency;
  if ($('info-income-range')) $('info-income-range').textContent = incomeRange;
  if ($('info-appearance')) $('info-appearance').textContent = appearance;

  const summaryEl = $('info-summary');
  if (summaryEl) {
    summaryEl.replaceChildren();
    const accSpan = document.createElement('span');
    accSpan.id = 'info-accounts';
    accSpan.textContent = String(accountCount);

    const goalSpan = document.createElement('span');
    goalSpan.id = 'info-goals';
    goalSpan.textContent = String(goalCount);

    summaryEl.append(accSpan, ' accounts, ', goalSpan, ' goals');
  }

  if (username) {
    updateUsernameAcrossUI(username);
  }

  if (data.hasProfilePicture === false) {
    showPicture(null);
  }
}

async function loadProfile() {
  try {
    const res = await fetch(PROFILE_API, {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' },
      cache: 'no-store',
    });
    if (!res.ok) {
      showProfileError();
      return;
    }
    const data = await res.json().catch(() => null);
    if (!data || typeof data !== 'object') {
      showProfileError();
      return;
    }
    renderProfile(data);
  } catch {
    showProfileError();
  }
}

const retryBtn = $('profile-retry-btn');
if (retryBtn) {
  retryBtn.onclick = () => loadProfile();
}

loadProfile();

// ---------------------------------------------------------------------------
// 4. Edit Username Form Handling (PATCH api/profile.php)
// ---------------------------------------------------------------------------
const usernameForm = $('username-form');
const usernameInput = $('edit-username-input');
const usernameError = $('edit-username-error');
const usernameStatus = $('username-status');
const saveUsernameBtn = $('save-username');

if (usernameForm && usernameInput && usernameError && usernameStatus && saveUsernameBtn) {
  usernameForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (saveUsernameBtn.disabled) return;

    const rawValue = usernameInput.value;
    const trimmed = rawValue.trim();

    usernameError.hidden = true;
    usernameError.textContent = '';
    usernameStatus.textContent = '';
    usernameStatus.className = '';

    // Client-side validation: trimmed cannot be empty
    if (trimmed === '') {
      const msg = 'Username is required.';
      usernameError.textContent = msg;
      usernameError.hidden = false;
      usernameStatus.textContent = msg;
      usernameStatus.className = 'error';
      usernameInput.setAttribute('aria-invalid', 'true');
      usernameInput.focus();
      return;
    }
    usernameInput.removeAttribute('aria-invalid');

    saveUsernameBtn.disabled = true;
    try {
      const res = await fetch(PROFILE_API, {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
        body: JSON.stringify({ username: trimmed }),
      });
      const data = await res.json().catch(() => null);
      if (!res.ok || !data) {
        const err = data && typeof data.error === 'string' && data.error ? data.error : 'Could not update username right now.';
        usernameStatus.textContent = err;
        usernameStatus.className = 'error';
        return;
      }

      const newUsername = (data && typeof data.username === 'string' && data.username) ? data.username : trimmed;
      usernameInput.value = '';
      const msg = (data && typeof data.message === 'string' && data.message) ? data.message : 'Your username was updated.';
      usernameStatus.textContent = msg;
      usernameStatus.className = 'success';

      updateUsernameAcrossUI(newUsername);
    } catch {
      usernameStatus.textContent = 'Could not update username right now.';
      usernameStatus.className = 'error';
    } finally {
      saveUsernameBtn.disabled = false;
    }
  });
}

// ---------------------------------------------------------------------------
// 5. Mobile Navigation & Dialog Handling
// ---------------------------------------------------------------------------
const navMenu = $('mobile-menu');
const sidebar = document.querySelector('.side');
const menuToggle = $('menu-toggle');
const menuClose = $('menu-close');
const bottomMore = $('bottom-more');
const mobile = matchMedia('(max-width:980px)');

if (menuToggle && navMenu && sidebar) {
  menuToggle.onclick = () => {
    navMenu.append(sidebar);
    navMenu.showModal();
    menuToggle.setAttribute('aria-expanded', 'true');
    if (menuClose) menuClose.focus();
  };
}

if (menuClose && navMenu) {
  menuClose.onclick = () => navMenu.close();
}

if (navMenu) {
  navMenu.onclose = () => {
    document.querySelector('.shell').prepend(sidebar);
    if (menuToggle) {
      menuToggle.setAttribute('aria-expanded', 'false');
      menuToggle.focus();
    }
  };
  navMenu.onclick = event => {
    if (event.target.closest('a')) navMenu.close();
  };
}

if (bottomMore && menuToggle) {
  bottomMore.onclick = () => menuToggle.click();
}

mobile.addEventListener('change', () => {
  if (!mobile.matches && navMenu && navMenu.open) navMenu.close();
});

window.addEventListener('pageshow', () => {
  if (navMenu && navMenu.open) navMenu.close();
});

// ---------------------------------------------------------------------------
// 6. Delete Account Form Handling (POST api/delete_account.php)
// ---------------------------------------------------------------------------
const DELETE_ACCOUNT_API = '../api/delete_account.php';
const ACCOUNT_DELETED_STORAGE_KEY = 'slushie_account_deleted_message';
const deleteForm = $('delete-account-form');
const deletePasswordInput = $('delete-password');
const deletePasswordError = $('delete-password-error');
const deleteAccountBtn = $('delete-account-btn');
const deleteAccountStatus = $('delete-account-status');

if (deleteForm && deletePasswordInput && deletePasswordError && deleteAccountBtn && deleteAccountStatus) {
  deleteForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (deleteAccountBtn.disabled) return;

    deletePasswordError.hidden = true;
    deletePasswordError.textContent = '';
    deleteAccountStatus.textContent = '';
    deletePasswordInput.removeAttribute('aria-invalid');

    const currentPassword = deletePasswordInput.value;
    if (currentPassword === '') {
      deletePasswordError.textContent = 'Please enter your current password.';
      deletePasswordError.hidden = false;
      deletePasswordInput.setAttribute('aria-invalid', 'true');
      deletePasswordInput.focus();
      return;
    }

    deleteAccountBtn.disabled = true;
    try {
      const res = await fetch(DELETE_ACCOUNT_API, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
        body: JSON.stringify({ current_password: currentPassword }),
      });
      const data = await res.json().catch(() => null);

      if (res.status === 200) {
        const msg = (data && typeof data.message === 'string' && data.message)
          ? data.message
          : 'Your account has been deleted.';
        try {
          sessionStorage.setItem(ACCOUNT_DELETED_STORAGE_KEY, msg);
        } catch { /* ignore storage errors */ }
        window.location.replace('login.php');
        return;
      }

      if (res.status === 403) {
        deleteAccountStatus.textContent = (data && typeof data.error === 'string' && data.error)
          ? data.error
          : 'Your current password is incorrect.';
      } else {
        deleteAccountStatus.textContent = (data && typeof data.error === 'string' && data.error)
          ? data.error
          : GENERIC_ERROR;
      }
      deleteAccountBtn.disabled = false;
    } catch {
      deleteAccountStatus.textContent = GENERIC_ERROR;
      deleteAccountBtn.disabled = false;
    }
  });
}
