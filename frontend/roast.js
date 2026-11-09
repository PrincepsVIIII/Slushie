// Slushie Roast card on Overview (card #316, user story #95).
// Reads api/roast.php (card #315) and shows a humorous one-liner about the
// user's biggest recent spending category. Text from the API is written with
// textContent only. "Roast me again" asks for a fresh roast; it stays disabled
// while a request is in flight, so repeated presses never stack requests.

const card = document.getElementById('roast-card');
const text = document.getElementById('roast-text');
const again = document.getElementById('roast-again');

const LOADING = 'Loading...';
const LOGGED_OUT = 'Please log in again.';
const FAILED = "Couldn't load your roast. Try again.";
// A request that hangs must not leave the card on Loading forever.
const TIMEOUT_MS = 15000;

let inFlight = false;

/** The sentence to show for one response: the roast, the empty message, or an error. */
async function roastMessage(res) {
  if (res.status === 401) return LOGGED_OUT;
  if (!res.ok) return FAILED;
  const data = await res.json();
  if (data && typeof data.roast === 'string' && data.roast !== '') return data.roast;
  if (data && data.roast === null && typeof data.message === 'string' && data.message !== '') return data.message;
  return FAILED;
}

async function loadRoast() {
  if (inFlight) return;
  inFlight = true;
  again.disabled = true;
  card.setAttribute('aria-busy', 'true');
  text.textContent = LOADING;

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);
  let message = FAILED;
  try {
    const res = await fetch('api/roast.php', {
      method: 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json' },
      signal: controller.signal,
    });
    message = await roastMessage(res);
  } catch (err) {
    // Network failure, blocked request, timeout or bad JSON.
    message = FAILED;
  } finally {
    clearTimeout(timer);
    text.textContent = message;
    card.setAttribute('aria-busy', 'false');
    again.disabled = false;
    inFlight = false;
  }
}

if (card && text && again) {
  again.addEventListener('click', loadRoast);
  loadRoast();
}
