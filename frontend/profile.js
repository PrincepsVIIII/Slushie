// Profile picture (card #280): show, upload and replace the user's picture via api/profile_picture.php.
const $ = id => document.getElementById(id);
const API = '../api/profile_picture.php';
const MAX_BYTES = 2 * 1024 * 1024;
const GENERIC = 'Something went wrong. Please try again.';
const box = $('pfp-box'), pencil = $('pfp-pencil'), menu = $('pfp-menu'), option = $('pfp-option'), file = $('pfp-file'), status = $('pfp-status');
let blobUrl = null;

function say(text) { status.textContent = text; }

async function errorText(res) {
  try { const body = await res.json(); if (body && typeof body.error === 'string') return body.error; } catch { /* not JSON */ }
  return GENERIC;
}

function showPicture(blob) {
  if (blobUrl) URL.revokeObjectURL(blobUrl);
  box.replaceChildren();
  if (blob) {
    blobUrl = URL.createObjectURL(blob);
    const img = document.createElement('img');
    img.src = blobUrl; img.alt = 'Your profile picture';
    box.append(img); box.removeAttribute('role'); box.removeAttribute('aria-label');
  } else {
    blobUrl = null;
    box.setAttribute('role', 'img'); box.setAttribute('aria-label', 'No profile picture');
  }
  option.textContent = blob ? 'Change photo' : 'Upload photo';
}

async function loadPicture(bust) {
  let res;
  try { res = await fetch(bust ? API + '?t=' + Date.now() : API, { credentials: 'same-origin', cache: 'no-store' }); }
  catch { say(GENERIC); return; }
  if (res.status === 200) showPicture(await res.blob());
  else if (res.status === 404) showPicture(null);
  else say(res.status === 401 ? 'Please log in again.' : await errorText(res));
}

function closeMenu() { menu.hidden = true; pencil.setAttribute('aria-expanded', 'false'); }

pencil.onclick = () => {
  if (menu.hidden) { menu.hidden = false; pencil.setAttribute('aria-expanded', 'true'); option.focus(); }
  else closeMenu();
};
document.addEventListener('click', event => { if (!menu.hidden && !event.target.closest('.pfp-edit')) closeMenu(); });
document.addEventListener('keydown', event => { if (event.key === 'Escape' && !menu.hidden) { closeMenu(); pencil.focus(); } });
option.onclick = () => { closeMenu(); file.value = ''; file.click(); };

file.onchange = async () => {
  const chosen = file.files[0];
  if (!chosen) return;
  const ext = (chosen.name.split('.').pop() || '').toLowerCase();
  const typeOk = chosen.type === 'image/jpeg' || chosen.type === 'image/png';
  if (!typeOk || !['jpg', 'jpeg', 'png'].includes(ext)) { say('Please choose a JPG or PNG image.'); return; }
  if (chosen.size > MAX_BYTES) { say('Picture must be 2 MB or smaller.'); return; }

  say('');
  const form = new FormData();
  form.append('picture', chosen);
  pencil.disabled = true;
  try {
    let res;
    try { res = await fetch(API, { method: 'POST', body: form, credentials: 'same-origin' }); }
    catch { say(GENERIC); return; }
    if (res.status === 401) { say('Please log in again.'); return; }
    if (!res.ok) { say(await errorText(res)); return; }
    await loadPicture(true);
  } finally {
    pencil.disabled = false;
    file.value = '';
  }
};

loadPicture(false).finally(() => { pencil.disabled = false; });

// Mobile navigation menu, same as Settings.
const navMenu = $('mobile-menu'), sidebar = document.querySelector('.side'), mobile = matchMedia('(max-width:980px)');
$('menu-toggle').onclick = () => { navMenu.append(sidebar); navMenu.showModal(); $('menu-toggle').setAttribute('aria-expanded','true'); $('menu-close').focus(); };
$('menu-close').onclick = () => navMenu.close();
navMenu.onclose = () => { document.querySelector('.shell').prepend(sidebar); $('menu-toggle').setAttribute('aria-expanded','false'); $('menu-toggle').focus(); };
mobile.addEventListener('change', () => { if (!mobile.matches && navMenu.open) navMenu.close(); });
window.addEventListener('pageshow', () => { if (navMenu.open) navMenu.close(); });
