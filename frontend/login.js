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

  passwordToggle.addEventListener('click', function () {
    var showPassword = pass.type === 'password';
    pass.type = showPassword ? 'text' : 'password';
    passwordToggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
    showIcon.toggleAttribute('hidden', showPassword);
    hideIcon.toggleAttribute('hidden', !showPassword);
  });
  passwordToggle.hidden = false;

  // textContent only, so text like <b>x</b> is never parsed as HTML.
  function showMessage(text) {
    msg.textContent = text;
    msg.hidden = false;
  }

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
