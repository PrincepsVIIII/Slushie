const monthFormat = new Intl.DateTimeFormat('en-US', {month: 'long', year: 'numeric', timeZone: 'UTC'});
const dayFormat = new Intl.DateTimeFormat('en-US', {weekday: 'long', month: 'long', day: 'numeric', year: 'numeric', timeZone: 'UTC'});
const todayFormat = new Intl.DateTimeFormat('en-US', {year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'America/New_York'});

// Calendar dates have no time zone. Only "today" depends on the user's clock.
export function todayISO(now = new Date()) {
  const parts = Object.fromEntries(todayFormat.formatToParts(now).map(part => [part.type, part.value]));
  return `${parts.year}-${parts.month}-${parts.day}`;
}

export function parseCalendarDate(value) {
  if (typeof value !== 'string' || !/^[1-9]\d{3}-\d{2}-\d{2}$/.test(value)) return null;
  const [year, month, day] = value.split('-').map(Number);
  const date = new Date(Date.UTC(year, month - 1, day));
  return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day ? date : null;
}

function dateISO(date) {
  return date.toISOString().slice(0, 10);
}

// Shared month renderer; padding cells do not represent dates in another month.
export function renderMonth(container, month, selectedDate, today) {
  const year = month.getUTCFullYear();
  const monthIndex = month.getUTCMonth();
  const firstWeekday = new Date(Date.UTC(year, monthIndex, 1)).getUTCDay();
  const daysInMonth = new Date(Date.UTC(year, monthIndex + 1, 0)).getUTCDate();
  const cellCount = Math.ceil((firstWeekday + daysInMonth) / 7) * 7;
  const fragment = document.createDocumentFragment();

  for (let cell = 0; cell < cellCount; cell++) {
    const day = cell - firstWeekday + 1;
    if (day < 1 || day > daysInMonth) {
      const blank = document.createElement('div');
      blank.className = 'calendar-blank';
      blank.setAttribute('aria-hidden', 'true');
      fragment.append(blank);
      continue;
    }

    const date = new Date(Date.UTC(year, monthIndex, day));
    const iso = dateISO(date);
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'calendar-day';
    button.dataset.date = iso;
    button.setAttribute('aria-label', dayFormat.format(date));
    button.setAttribute('aria-pressed', String(iso === selectedDate));
    if (iso === today) button.setAttribute('aria-current', 'date');
    const number = document.createElement('span');
    number.className = 'calendar-day-number';
    number.textContent = String(day);
    button.append(number);
    fragment.append(button);
  }

  container.replaceChildren(fragment);
}

function initializeCalendar() {
  const grid = document.getElementById('calendar-days');
  const monthHeading = document.getElementById('calendar-month');
  const selectedHeading = document.getElementById('calendar-selected-date');
  const previous = document.getElementById('calendar-previous');
  const next = document.getElementById('calendar-next');
  const linkedDate = parseCalendarDate(new URLSearchParams(window.location.search).get('date'));
  let selectedDate = linkedDate ? dateISO(linkedDate) : todayISO();
  const month = parseCalendarDate(selectedDate);
  month.setUTCDate(1);

  function render() {
    const today = todayISO();
    monthHeading.textContent = monthFormat.format(month);
    grid.setAttribute('aria-label', monthFormat.format(month) + ' dates');
    renderMonth(grid, month, selectedDate, today);
    selectedHeading.dateTime = selectedDate;
    selectedHeading.textContent = dayFormat.format(parseCalendarDate(selectedDate));
    previous.disabled = month.getUTCFullYear() === 1000 && month.getUTCMonth() === 0;
    next.disabled = month.getUTCFullYear() === 9999 && month.getUTCMonth() === 11;
  }

  function changeMonth(offset) {
    month.setUTCMonth(month.getUTCMonth() + offset);
    const today = todayISO();
    selectedDate = today.slice(0, 7) === dateISO(month).slice(0, 7) ? today : dateISO(month);
    render();
  }

  previous.addEventListener('click', () => changeMonth(-1));
  next.addEventListener('click', () => changeMonth(1));
  grid.addEventListener('click', event => {
    const button = event.target.closest('button[data-date]');
    if (!button) return;
    selectedDate = button.dataset.date;
    render();
    grid.querySelector(`[data-date="${selectedDate}"]`).focus();
  });
  window.addEventListener('pageshow', event => {
    if (event.persisted) render();
  });
  render();
}

function initializeNavigation() {
  const menu = document.getElementById('mobile-menu');
  const toggle = document.getElementById('menu-toggle');
  const close = document.getElementById('menu-close');
  const sidebar = document.getElementById('sidebar');
  const shell = document.querySelector('.shell');
  const mobile = window.matchMedia('(max-width:980px)');

  toggle.addEventListener('click', () => {
    menu.append(sidebar);
    menu.showModal();
    toggle.setAttribute('aria-expanded', 'true');
    close.focus();
  });
  close.addEventListener('click', () => menu.close());
  menu.addEventListener('close', () => {
    shell.prepend(sidebar);
    toggle.setAttribute('aria-expanded', 'false');
    (mobile.matches ? toggle : sidebar.querySelector('[aria-current="page"]')).focus();
  });
  menu.addEventListener('click', event => {
    if (event.target.closest('a')) menu.close();
  });
  mobile.addEventListener('change', () => {
    if (!mobile.matches && menu.open) menu.close();
  });
  window.addEventListener('pageshow', () => {
    if (menu.open) menu.close();
  });
}

if (typeof document !== 'undefined' && document.querySelector('[data-spending-calendar-page]')) {
  initializeCalendar();
  initializeNavigation();
}
