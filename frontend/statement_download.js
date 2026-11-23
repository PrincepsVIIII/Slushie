// Slushie - "Download PDF" statement dialog (card #248).
// "Download PDF" opens a dialog that asks for the month, then downloads that
// month's statement PDF from api/statement.php (card #249).
const openButton = document.getElementById('statement-open');
const dialog = document.getElementById('statement-dialog');
const form = document.getElementById('statement-form');
const monthSelect = document.getElementById('statement-month');
const downloadButton = document.getElementById('statement-download');
const error = document.getElementById('statement-error');

async function downloadStatement(event) {
  event.preventDefault();
  const month = monthSelect.value;
  error.hidden = true;
  downloadButton.disabled = true;
  try {
    const response = await fetch('api/statement.php?month=' + encodeURIComponent(month), {credentials: 'same-origin'});
    if (!response.ok || !(response.headers.get('Content-Type') || '').includes('application/pdf')) {
      throw new Error('Statement download failed.');
    }
    const url = URL.createObjectURL(await response.blob());
    const link = document.createElement('a');
    link.href = url;
    link.download = 'slushie-statement-' + month + '.pdf';
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    dialog.close();
  } catch {
    error.hidden = false;
  } finally {
    downloadButton.disabled = false;
  }
}

if (openButton && dialog && form) {
  openButton.addEventListener('click', () => {
    error.hidden = true;
    monthSelect.selectedIndex = 0;
    dialog.showModal();
    monthSelect.focus();
  });
  document.getElementById('statement-cancel').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
  dialog.addEventListener('close', () => openButton.focus());
  form.addEventListener('submit', downloadStatement);
}
