// login.js — front-end behavior only.
// Handles password visibility and the empty-field check client-side. A valid
// form submits normally, so the backend owns authentication and its responses.
(function () {
  'use strict';

  var MSG_EMPTY = 'Please enter a username and a password.';

  var form = document.getElementById('login-form');
  var msg = document.getElementById('form-message');
  var user = document.getElementById('username');
  var pass = document.getElementById('password');
  var passwordToggle = document.getElementById('password-toggle');
  var showIcon = passwordToggle.querySelector('.password-icon-show');
  var hideIcon = passwordToggle.querySelector('.password-icon-hide');

  function setPasswordVisible(showPassword) {
    pass.type = showPassword ? 'text' : 'password';
    passwordToggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
    showIcon.toggleAttribute('hidden', showPassword);
    hideIcon.toggleAttribute('hidden', !showPassword);
  }

  function updatePasswordToggle() {
    passwordToggle.hidden = pass.value === '';
    if (passwordToggle.hidden) setPasswordVisible(false);
  }

  passwordToggle.addEventListener('click', function () {
    setPasswordVisible(pass.type === 'password');
  });
  pass.addEventListener('input', updatePasswordToggle);
  pass.addEventListener('change', updatePasswordToggle);
  window.addEventListener('pageshow', updatePasswordToggle);
  updatePasswordToggle();

  var ACCOUNT_DELETED_STORAGE_KEY = 'slushie_account_deleted_message';

  // textContent only, so text like <b>x</b> is never parsed as HTML.
  function showMessage(text) {
    msg.classList.remove('form-message--success');
    msg.textContent = text;
    msg.hidden = false;
  }

  // Consume any one-time account deletion banner so reloading never re-shows it.
  try {
    var deletedMsg = sessionStorage.getItem(ACCOUNT_DELETED_STORAGE_KEY);
    if (deletedMsg) {
      sessionStorage.removeItem(ACCOUNT_DELETED_STORAGE_KEY);
      msg.classList.add('form-message--success');
      msg.textContent = deletedMsg;
      msg.hidden = false;
    }
  } catch (e) { /* ignore storage errors */ }

  // Hook for the backend/teammates: call this with the failure text
  // (e.g. "Invalid username or password.") to display it.
  window.SlushieLogin = { showMessage: showMessage };

  form.addEventListener('submit', function (e) {
    var noUser = user.value.trim() === '';
    var noPass = pass.value === '';

    user.toggleAttribute('aria-invalid', noUser);
    pass.toggleAttribute('aria-invalid', noPass);

    if (noUser || noPass) {
      e.preventDefault(); // stay on the page
      showMessage(MSG_EMPTY);
      (noUser ? user : pass).focus();
    }
  });
})();
