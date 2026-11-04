// #278: the Add Transaction form (partials/add_transaction_form.php).
// On every page it sets the Date field to today in the user's local time.
// A form marked data-add-transaction-dialog (the Transactions page) saves with
// fetch instead of leaving the page, shows the API's error text, closes its
// dialog and fires a "transaction-added" event so the page can reload its cards.
import * as Money from './money.js';

// Local YYYY-MM-DD; toISOString() would give the UTC day, which can be tomorrow
function localToday() {
  const now = new Date();
  return now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
}

function setToday() {
  document.querySelectorAll('[data-add-today]').forEach(input => { input.value = localToday(); });
}
setToday();

document.querySelectorAll('form[data-add-transaction-dialog]').forEach(form => {
  const modal = form.closest('.modal');
  const error = form.querySelector('[data-add-error]');
  const showError = message => {
    error.textContent = message;
    error.hidden = !message;
  };

  const open = () => {
    form.reset();
    setToday();
    showError('');
    modal.hidden = false;
    form.elements.merchant.focus();
  };
  const close = () => { modal.hidden = true; };
  document.querySelectorAll('[data-add-transaction-open]').forEach(button => button.addEventListener('click', open));
  form.querySelectorAll('[data-add-transaction-cancel]').forEach(button => button.addEventListener('click', close));

  form.addEventListener('submit', async event => {
    event.preventDefault();
    // money.js checks the amount first and reports a bad one on the field
    const amount = Money.parse(form.elements.amount.value);
    if (amount === null) return;
    const body = {
      merchant: form.elements.merchant.value.trim(),
      amount,
      category: form.elements.category.value,
      date: form.elements.date.value,
      description: form.elements.description.value.trim(),
      inputCurrency: form.elements.inputCurrency.value,
    };
    const save = form.querySelector('button[type=submit]');
    save.disabled = true;
    try {
      const response = await fetch(form.action, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(body),
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok) {
        showError(data.error || 'Could not save your transaction. Please try again.');
        return;
      }
      close();
      document.dispatchEvent(new CustomEvent('transaction-added', { detail: data }));
    } catch {
      showError('Could not save your transaction. Please try again.');
    } finally {
      save.disabled = false;
    }
  });
});
