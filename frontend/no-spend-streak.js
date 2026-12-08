// No-Spend Streak card on Overview (user story #77, frontend).
// Reads api/no_spend_streak.php (the #77 backend) and shows how many days in a
// row the user has gone without nonessential spending: the day count, a
// slushie cup that fills up over a week, one message, and the last 7 days.
// Text is written with textContent only. Clicking the card (or Enter/Space)
// plays the tap animation: the cup wiggles and refills and the number counts up.

const card = document.getElementById('no-spend-streak');
const num = document.getElementById('streak-days');
const unit = document.getElementById('streak-unit');
const sass = document.getElementById('streak-sass');
const week = document.getElementById('streak-week');

const MESSAGES = {
  going: "See how you're not spending money? Very demure, very mindful.",
  broken: 'So you stay spending, then wonder why you stay broke.',
  none: 'No nonessential spending yet',
};
const LOGGED_OUT = 'Please log in again.';
const FAILED = "Couldn't load your streak. Try again.";
const FULL_CUP_DAYS = 7;
const TIMEOUT_MS = 15000;
const DAY_LETTERS = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];

let streakDays = null;

/** "2026-11-13" -> a local Date for that calendar day. */
function parseDay(text) {
  const [y, m, d] = text.split('-').map(Number);
  return new Date(y, m - 1, d);
}

/** A Date -> "2026-11-13". */
function formatDay(date) {
  const pad = (n) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function isValid(data) {
  return data
    && Number.isInteger(data.days) && data.days >= 0
    && typeof data.hasNonessential === 'boolean'
    && typeof data.brokenToday === 'boolean'
    && typeof data.today === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(data.today)
    && Array.isArray(data.recentNonessentialDates);
}

/** Draw the last 7 days, oldest first, ending with today. */
function renderWeek(data) {
  const slips = new Set(data.recentNonessentialDates);
  const today = parseDay(data.today);
  let clean = 0;
  week.replaceChildren();
  for (let back = 6; back >= 0; back -= 1) {
    const day = new Date(today);
    day.setDate(today.getDate() - back);
    const text = formatDay(day);
    const square = document.createElement('span');
    square.className = 'streak-day';
    if (data.hasNonessential) {
      const slipped = slips.has(text);
      square.classList.add(slipped ? 'miss' : 'ok');
      if (!slipped) clean += 1;
    }
    if (back === 0) square.classList.add('today');
    square.append(document.createElement('i'));
    const letter = document.createElement('b');
    letter.textContent = DAY_LETTERS[day.getDay()];
    square.append(letter);
    week.append(square);
  }
  week.setAttribute('aria-label', data.hasNonessential
    ? `Last 7 days: ${clean} with no nonessential spending`
    : 'Last 7 days: no nonessential spending yet');
}

function render(data) {
  streakDays = data.days;
  num.textContent = String(data.days);
  unit.textContent = data.days === 1 ? 'day' : 'days';

  let message = MESSAGES.going;
  if (!data.hasNonessential) message = MESSAGES.none;
  else if (data.brokenToday) message = MESSAGES.broken;
  sass.textContent = message;

  // A streak broken today leaves a little melted slush in the bottom of the cup.
  let level = data.hasNonessential ? Math.min(data.days, FULL_CUP_DAYS) / FULL_CUP_DAYS : 0;
  if (data.brokenToday) level = 0.08;
  card.style.setProperty('--level', String(level));
  card.classList.toggle('is-full', level === 1);
  card.classList.toggle('is-melted', data.brokenToday);
  renderWeek(data);
}

function showError(message) {
  streakDays = null;
  num.textContent = '-';
  sass.textContent = message;
  card.style.setProperty('--level', '0');
  week.replaceChildren();
}

async function loadStreak() {
  card.setAttribute('aria-busy', 'true');
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);
  try {
    const res = await fetch('api/no_spend_streak.php', {
      method: 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json' },
      signal: controller.signal,
    });
    if (res.status === 401) {
      showError(LOGGED_OUT);
      return;
    }
    if (!res.ok) {
      showError(FAILED);
      return;
    }
    const data = await res.json();
    if (isValid(data)) render(data);
    else showError(FAILED);
  } catch (err) {
    // Network failure, blocked request, timeout or bad JSON.
    showError(FAILED);
  } finally {
    clearTimeout(timer);
    card.setAttribute('aria-busy', 'false');
  }
}

/** The tap animation: wiggle, refill the cup, count the number up. */
function tap() {
  if (streakDays === null) return;
  card.classList.remove('tapped');
  void card.offsetWidth; // restart the CSS animation on repeat taps
  card.classList.add('tapped');
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const level = card.style.getPropertyValue('--level');
  card.style.setProperty('--level', '0');
  requestAnimationFrame(() => requestAnimationFrame(() => card.style.setProperty('--level', level)));

  const target = streakDays;
  const start = performance.now();
  const step = (now) => {
    const progress = Math.min(1, (now - start) / 600);
    num.textContent = String(Math.round(target * progress));
    if (progress < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
}

if (card && num && unit && sass && week) {
  card.addEventListener('click', tap);
  card.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      tap();
    }
  });
  loadStreak();
}
