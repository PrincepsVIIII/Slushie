// Import transactions from a bank CSV (KeyBank, Capital One) on the Transactions page.
// Backend (card #247): GET api/csrf.php returns a CSRF token, then POST
// api/transaction_import.php sends it in X-CSRF-Token with a multipart body: file (the CSV) and bank.
const CSRF_URL = 'api/csrf.php';
const IMPORT_URL = 'api/transaction_import.php';
const MAX_BYTES = 5 * 1024 * 1024; // same 5 MiB limit the backend enforces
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
  // Quick checks only; the backend still validates everything
  if (!bankSelect.value || !file || file.size === 0 || file.size > MAX_BYTES || !/\.csv$/i.test(file.name)) {
    showInvalid();
    return;
  }

  const button = $('import-finish');
  button.disabled = true;
  try {
    // The backend needs a fresh CSRF token for this session before it accepts an upload
    const tokenResponse = await fetch(CSRF_URL, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) { showInvalid(); return; }
    const { csrfToken } = await tokenResponse.json();
    if (typeof csrfToken !== 'string' || !/^[0-9a-f]{64}$/.test(csrfToken)) { showInvalid(); return; }

    const body = new FormData();
    body.append('bank', bankSelect.value);
    body.append('file', file);
    // No Content-Type here: the browser adds the multipart boundary itself
    const response = await fetch(IMPORT_URL, {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json', 'X-CSRF-Token': csrfToken },
      body,
    });
    // Success is an OK status and a numeric "imported" count; anything else is a failed import
    const data = await response.json().catch(() => ({}));
    if (!response.ok || typeof data.imported !== 'number') {
      showInvalid(typeof data.error === 'string' && data.error.length <= 200 ? data.error : '');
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
