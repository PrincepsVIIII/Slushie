// login.js — front-end behavior only.
// Handles the empty-field check client-side. A valid form submits normally to
// the form's action, so the backend owns authentication and its own responses.
(function () {
  'use strict';

  var MSG_EMPTY = 'Please enter a username and a password.';

  var form = document.getElementById('login-form');
  var msg = document.getElementById('form-message');
  var user = document.getElementById('username');
  var pass = document.getElementById('password');

  // textContent only, so text like <b>x</b> is never parsed as HTML.
  function showMessage(text) {
    msg.textContent = text;
    msg.hidden = false;
  }

  // Hook for the backend/teammates: call this with the failure text
  // (e.g. "That username and password do not match.") to display it.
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
