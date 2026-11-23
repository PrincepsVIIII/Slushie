// Slushie - Change password form on the Settings page (Card #259, story #112).
// Checks the boxes in the same order as api/change_password.php (card #260),
// then POSTs JSON to it. Messages go in with textContent only, and no password
// is ever logged, stored, or put in a URL.

const $ = id => document.getElementById(id);
const form = $('password-form'), button = $('change-password');
const fields = {
  current: [$('current-password'), $('current-password-error')],
  next: [$('new-password'), $('new-password-error')],
  confirm: [$('confirm-password'), $('confirm-password-error')],
};
const status = $('password-status');
const GENERIC = 'Something went wrong. Please try again.';

function fieldError(name, message) {
  const [input, error] = fields[name];
  error.textContent = message;
  error.hidden = !message;
  if (message) input.setAttribute('aria-invalid', 'true');
  else input.removeAttribute('aria-invalid');
}
function showStatus(message, ok = false) {
  status.textContent = message;
  status.className = ok ? 'success' : 'error';
}
function clearMessages() {
  Object.keys(fields).forEach(name => fieldError(name, ''));
  showStatus('');
}
// First problem only, in the backend's order. Returns true when all pass.
function check(current, next, confirm) {
  let problem = null;
  if (current === '') problem = ['current', 'Please enter your current password.'];
  else if (next.length < 8) problem = ['next', 'Password must be at least 8 characters long.'];
  else if (new TextEncoder().encode(next).length > 72) problem = ['next', 'Password must be 72 bytes or fewer.'];
  else if (next !== confirm) problem = ['confirm', 'Passwords do not match.'];
  if (!problem) return true;
  fieldError(problem[0], problem[1]);
  fields[problem[0]][0].focus();
  return false;
}

form.addEventListener('submit', async event => {
  event.preventDefault();
  if (button.disabled) return;
  clearMessages();
  const current = fields.current[0].value, next = fields.next[0].value, confirm = fields.confirm[0].value;
  if (!check(current, next, confirm)) return;

  button.disabled = true;
  try {
    const response = await fetch('../api/change_password.php', {
      method: 'POST', credentials: 'same-origin',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({current_password: current, new_password: next, confirm_password: confirm}),
    });
    const data = await response.json().catch(() => null);
    if (response.status === 401) showStatus('Please log in again.');
    else if (!data) showStatus(GENERIC);
    else if (response.status === 200) {
      Object.values(fields).forEach(([input]) => { input.value = ''; });
      showStatus('Your password has been changed.', true);
    } else showStatus(typeof data.error === 'string' && data.error ? data.error : GENERIC);
  } catch {
    showStatus(GENERIC);
  } finally {
    button.disabled = false;
  }
});
