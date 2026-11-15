// Slushie - Change username form on the Settings page (story: change username).
// Checks the boxes in the same order as api/change_username.php, then POSTs
// JSON to it. Messages go in with textContent only, and the password is never
// logged, stored, or put in a URL.

const $ = id => document.getElementById(id);
const form = $('username-form'), button = $('change-username');
const fields = {
  name: [$('new-username'), $('new-username-error')],
  password: [$('username-current-password'), $('username-current-password-error')],
};
const status = $('username-status');
const GENERIC = 'Your username could not be changed right now.';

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
// First problem only. A blank or spaces-only name is stopped here, so no request is sent.
function check(name) {
  const trimmed = name.trim();
  let message = '';
  if (trimmed === '') message = 'Username is required.';
  else if (new TextEncoder().encode(trimmed).length > 255) message = 'Username must be 255 characters or fewer.';
  if (!message) return true;
  showStatus(message);
  fields.name[0].focus();
  return false;
}
// Show the new name by the profile circle, as plain text. A profile picture stays as it is.
function showNewName(username) {
  const label = $('sidebar-username');
  if (label) label.textContent = username;
  document.querySelectorAll('.who .av').forEach(circle => {
    if (!circle.querySelector('img')) circle.textContent = username.slice(0, 2).toUpperCase();
  });
}

form.addEventListener('submit', async event => {
  event.preventDefault();
  if (button.disabled) return;
  clearMessages();
  const name = fields.name[0].value, password = fields.password[0].value;
  if (!check(name)) return;

  button.disabled = true;
  try {
    const response = await fetch('../api/change_username.php', {
      method: 'POST', credentials: 'same-origin',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({new_username: name, current_password: password}),
    });
    const data = await response.json().catch(() => null);
    if (response.status === 401 && data && data.error === 'Not logged in.') showStatus('Please log in again.');
    else if (!data) showStatus(GENERIC);
    else if (response.status === 200 && typeof data.username === 'string') {
      Object.values(fields).forEach(([input]) => { input.value = ''; });
      showNewName(data.username);
      showStatus(typeof data.message === 'string' && data.message ? data.message : 'Your username was changed.', true);
    } else showStatus(typeof data.error === 'string' && data.error ? data.error : GENERIC);
  } catch {
    showStatus(GENERIC);
  } finally {
    button.disabled = false;
  }
});
