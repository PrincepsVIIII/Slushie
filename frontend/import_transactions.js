// Import transactions from a bank CSV (KeyBank, Chase) on the Transactions page.
// TODO: set this to the real import endpoint once the backend is pushed.
const IMPORT_URL = 'api/import_transactions.php';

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

function showInvalid() {
  closeImport();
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

  const body = new FormData();
  body.append('bank', bankSelect.value);
  body.append('file', file);

  const button = $('import-finish');
  button.disabled = true;
  try {
    const response = await fetch(IMPORT_URL, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      body,
    });
    if (!response.ok) { showInvalid(); return; }
    closeImport();
    // transactions.php listens for this and reloads the list and totals
    document.dispatchEvent(new Event('transaction-added'));
  } catch {
    showInvalid();
  } finally {
    button.disabled = false;
  }
});
