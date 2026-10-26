// Import transactions from a bank CSV (KeyBank, Chase) on the Transactions page.
// Backend: api/transaction_import.php (card #247). GET returns a CSRF token, then
// POST sends it in X-CSRF-Token with a multipart body: file (the CSV) and bank.
const IMPORT_URL = 'api/transaction_import.php';
const DEFAULT_ERROR = 'The file could not be imported. Check that it is a CSV from the bank you selected.';

const $ = id => document.getElementById(id);
const importModal = $('import-modal');
const errorModal = $('import-error-modal');
const fileInput = $('import-file');
const fileName = $('import-file-name');
const bankSelect = $('import-bank');

function openImport() {
  bankSelect.selectedIndex = 0;
  fileInput.value = '';
  fileName.textContent = 'No file selected';
  importModal.hidden = false;
  bankSelect.focus();
}

function closeImport() {
  importModal.hidden = true;
}

// Every failure shows the same "CSV File Is Not Valid" pop-up; the list stays unchanged
function showInvalid(message) {
  closeImport();
  $('import-error-message').textContent = message || DEFAULT_ERROR;
  errorModal.hidden = false;
  $('import-error-okay').focus();
}

$('btn-import').addEventListener('click', openImport);
$('import-cancel').addEventListener('click', closeImport);
$('import-upload').addEventListener('click', () => fileInput.click());
fileInput.addEventListener('change', () => {
  fileName.textContent = fileInput.files.length ? fileInput.files[0].name : 'No file selected';
});
$('import-error-okay').addEventListener('click', () => { errorModal.hidden = true; });

$('import-finish').addEventListener('click', async () => {
  const file = fileInput.files[0];
  if (!bankSelect.value || !file) { showInvalid(); return; }

  const button = $('import-finish');
  button.disabled = true;
  try {
    // The backend needs a fresh CSRF token for this session before it accepts an upload
    const tokenResponse = await fetch(IMPORT_URL, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) { showInvalid(); return; }
    const { csrfToken } = await tokenResponse.json();

    const body = new FormData();
    body.append('bank', bankSelect.value);
    body.append('file', file);
    // No Content-Type here: the browser adds the multipart boundary itself
    const response = await fetch(IMPORT_URL, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-Token': csrfToken },
      body,
    });
    if (!response.ok) {
      const data = await response.json().catch(() => ({}));
      showInvalid(response.status === 400 ? data.error : '');
      return;
    }
    closeImport();
    // transactions.php listens for this and reloads the list and totals
    document.dispatchEvent(new Event('transaction-added'));
  } catch {
    showInvalid();
  } finally {
    button.disabled = false;
  }
});
