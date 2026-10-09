import {announceChange} from './money.js';

const $ = id => document.getElementById(id);
const picker = $('picker'), trigger = $('currency-picker'), dropdown = $('currency-dropdown');
const search = $('currency-search'), list = $('currency-list'), save = $('save-currency');
let settings, choices = [], filtered = [], pending, active = -1, busy = false;

const choiceLabel = choice => choice.code === 'SLUSHIE' ? 'Slushies' : `${choice.name} (${choice.code}) ${choice.symbol}`;
function showError(message) {
  $('settings-error').textContent = message;
  $('settings-error').hidden = !message;
}
function render() {
  const query = search.value.trim().toLocaleLowerCase('en');
  filtered = choices.filter(choice => `${choice.code} ${choice.name} ${choice.symbol}`.toLocaleLowerCase('en').includes(query));
  active = filtered.findIndex(choice => choice.code === pending);
  if (active < 0 && filtered.length) active = 0;
  list.replaceChildren();
  filtered.forEach((choice, index) => {
    const option = document.createElement('li');
    option.id = 'currency-' + choice.code;
    option.role = 'option';
    option.setAttribute('aria-selected', String(choice.code === pending));
    option.textContent = choiceLabel(choice);
    option.addEventListener('mousedown', event => event.preventDefault());
    option.addEventListener('click', () => select(index));
    list.append(option);
  });
  $('no-currencies').hidden = filtered.length !== 0;
  highlight();
}
function highlight() {
  [...list.children].forEach((option, index) => option.classList.toggle('active', index === active));
  const option = list.children[active];
  if (option) {
    search.setAttribute('aria-activedescendant', option.id);
    option.scrollIntoView({block:'nearest'});
  } else search.removeAttribute('aria-activedescendant');
}
function close(returnFocus = false) {
  dropdown.hidden = true;
  trigger.setAttribute('aria-expanded', 'false');
  search.setAttribute('aria-expanded', 'false');
  search.removeAttribute('aria-activedescendant');
  if (returnFocus) trigger.focus();
}
function open() {
  if (busy || !settings) return;
  dropdown.hidden = false;
  trigger.setAttribute('aria-expanded', 'true');
  search.setAttribute('aria-expanded', 'true');
  search.value = '';
  render();
  search.focus();
}
function select(index) {
  if (busy || !filtered[index]) return;
  pending = filtered[index].code;
  trigger.textContent = choiceLabel(filtered[index]);
  save.disabled = pending === settings.currency;
  showError('');
  close(true);
}
trigger.addEventListener('click', () => dropdown.hidden ? open() : close(true));
trigger.addEventListener('keydown', event => {
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); open(); }
});
search.addEventListener('input', render);
search.addEventListener('keydown', event => {
  if (event.key === 'Escape') { event.preventDefault(); close(true); }
  else if (event.key === 'Enter') { event.preventDefault(); select(active); }
  else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    event.preventDefault();
    if (filtered.length) active = (active + (event.key === 'ArrowDown' ? 1 : -1) + filtered.length) % filtered.length;
    highlight();
  }
});
document.addEventListener('pointerdown', event => { if (!picker.contains(event.target)) close(); });
picker.addEventListener('focusout', event => { if (!picker.contains(event.relatedTarget)) close(); });

async function responseData(response) {
  const data = await response.json().catch(() => null);
  if (!response.ok) throw new Error(response.status === 401 ? 'Your session expired. Please log in again.' : data?.error || 'Could not save settings. Please try again.');
  if (!data) throw new Error('Settings are temporarily unavailable. Please try again.');
  return data;
}
async function load() {
  showError('');
  $('retry-settings').hidden = true;
  try {
    settings = await responseData(await fetch('../api/settings.php', {credentials:'same-origin', cache:'no-store'}));
    choices = settings.currencies.slice().sort((a,b) => (a.code === 'SLUSHIE') - (b.code === 'SLUSHIE') || a.name.localeCompare(b.name, 'en'));
    pending = settings.currency;
    trigger.textContent = choiceLabel(choices.find(choice => choice.code === pending));
    trigger.disabled = false;
  } catch (error) {
    trigger.textContent = 'Currencies unavailable';
    showError(error.message);
    $('retry-settings').hidden = false;
  }
}
$('retry-settings').addEventListener('click', load);
$('settings-form').addEventListener('submit', async event => {
  event.preventDefault();
  if (busy || !settings || pending === settings.currency) return;
  busy = true;
  close();
  save.disabled = trigger.disabled = true;
  showError('');
  try {
    await responseData(await fetch('../api/settings.php', {
      method:'PATCH', credentials:'same-origin',
      headers:{'Content-Type':'application/json', 'X-CSRF-Token':settings.csrfToken},
      body:JSON.stringify({currency:pending})
    }));
    announceChange();
    location.replace('settings.php?saved=1');
  } catch (error) {
    showError(error.message);
    busy = false;
    save.disabled = trigger.disabled = false;
  }
});

const menu = $('mobile-menu'), sidebar = document.querySelector('.side'), mobile = matchMedia('(max-width:980px)');
$('menu-toggle').onclick = () => { menu.append(sidebar); menu.showModal(); $('menu-toggle').setAttribute('aria-expanded','true'); $('menu-close').focus(); };
$('menu-close').onclick = () => menu.close();
menu.onclose = () => { document.querySelector('.shell').prepend(sidebar); $('menu-toggle').setAttribute('aria-expanded','false'); $('menu-toggle').focus(); };
mobile.addEventListener('change', () => { if (!mobile.matches && menu.open) menu.close(); });
window.addEventListener('pageshow', () => { if (menu.open) menu.close(); });
load();
