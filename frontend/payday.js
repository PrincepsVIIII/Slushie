/**
 * Slushie - Paycheck Countdown Frontend (Card #79)
 *
 * Implements the Paycheck Countdown widget and interactive editor:
 * - On load: dispatches GET /api/payday.php with no query arguments.
 * - Configured State: displays nonnegative whole number of days remaining.
 * - Unconfigured State: displays exact text "No configured payday."
 * - Selecting/clicking the countdown opens the editor dialog.
 * - Saving or exiting after inputting a date dispatches POST /api/payday.php with the selected date.
 * - Immediately updates the countdown display upon save/exit (e.g. 0 when today's date is saved).
 */

let currentPaydayDate = null;
let isSaved = false;

export function getTodayString() {
  const now = new Date();
  const year = now.getFullYear();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

export function updatePaycheckDisplay(data) {
  const daysEl = document.getElementById('paycheck-countdown');
  const subEl = document.getElementById('paycheck-countdown-sub');
  if (!daysEl) return;

  const daysRemaining = (data && data.days_remaining !== undefined)
    ? data.days_remaining
    : (data && data.daysRemaining !== undefined ? data.daysRemaining : null);

  if (daysRemaining === null || data?.payday === null) {
    currentPaydayDate = null;
    daysEl.textContent = 'No configured payday.';
    daysEl.className = 'big unconfigured';
    if (subEl) subEl.textContent = 'Click to configure';
    daysEl.setAttribute('data-payday-days', '');
  } else {
    currentPaydayDate = data.payday || null;
    daysEl.textContent = String(daysRemaining);
    daysEl.className = 'big configured';
    if (subEl) {
      subEl.textContent = daysRemaining === 1 ? 'day until next paycheck' : 'days until next paycheck';
    }
    daysEl.setAttribute('data-payday-days', String(daysRemaining));
  }
}

export async function fetchPaydayCountdown() {
  const daysEl = document.getElementById('paycheck-countdown');
  const subEl = document.getElementById('paycheck-countdown-sub');

  try {
    const response = await fetch('api/payday.php', {
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
      },
    });

    if (!response.ok) {
      throw new Error(`HTTP ${response.status}`);
    }

    const data = await response.json();
    updatePaycheckDisplay(data);
  } catch (err) {
    if (daysEl && !daysEl.textContent.trim()) {
      daysEl.textContent = '—';
    }
    if (subEl) {
      subEl.textContent = 'Payday unavailable';
    }
  }
}

export async function savePaydayDate(dateStr) {
  const response = await fetch('api/payday.php', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify({ payday: dateStr }),
  });

  if (!response.ok) {
    let errMessage = 'Could not save payday date.';
    try {
      const errData = await response.json();
      if (errData && errData.error) errMessage = errData.error;
    } catch (_) {}
    throw new Error(errMessage);
  }

  const data = await response.json();
  updatePaycheckDisplay(data);
  return data;
}

export function initPaydayWidget() {
  const widget = document.getElementById('paycheck-countdown-widget');
  const countdownEl = document.getElementById('paycheck-countdown');
  const dialog = document.getElementById('payday-dialog');
  const form = document.getElementById('payday-form');
  const dateInput = document.getElementById('payday-input');
  const todayBtn = document.getElementById('payday-today-btn');
  const saveBtn = document.getElementById('payday-save-btn');
  const exitBtn = document.getElementById('payday-exit-btn');
  const closeBtn = document.getElementById('payday-close-btn');
  const statusEl = document.getElementById('payday-status');
  const errorEl = document.getElementById('payday-error');

  if (!widget || !dialog) return;

  function openEditor() {
    isSaved = false;
    if (statusEl) {
      statusEl.textContent = '';
      statusEl.hidden = true;
    }
    if (errorEl) {
      errorEl.textContent = '';
      errorEl.hidden = true;
    }

    if (dateInput) {
      dateInput.value = currentPaydayDate || '';
    }

    if (typeof dialog.showModal === 'function') {
      dialog.showModal();
    } else {
      dialog.setAttribute('open', '');
    }

    if (dateInput) {
      dateInput.focus();
    }
  }

  async function handleSave(event) {
    if (event) event.preventDefault();
    if (!dateInput) return;

    const val = dateInput.value.trim();
    if (!val) {
      if (errorEl) {
        errorEl.textContent = 'Please choose a payday date.';
        errorEl.hidden = false;
      }
      return;
    }

    if (errorEl) errorEl.hidden = true;
    if (saveBtn) saveBtn.disabled = true;

    try {
      const result = await savePaydayDate(val);
      isSaved = true;
      if (statusEl) {
        statusEl.textContent = 'Payday saved successfully!';
        statusEl.hidden = false;
      }
    } catch (err) {
      if (errorEl) {
        errorEl.textContent = err.message || 'Error saving payday date.';
        errorEl.hidden = false;
      }
    } finally {
      if (saveBtn) saveBtn.disabled = false;
    }
  }

  async function handleExit() {
    if (dateInput && !isSaved && dateInput.value.trim() !== '' && dateInput.value.trim() !== (currentPaydayDate || '')) {
      try {
        await savePaydayDate(dateInput.value.trim());
        isSaved = true;
      } catch (_) {
        // Continue closing if save on exit fails
      }
    }

    if (typeof dialog.close === 'function') {
      dialog.close();
    } else {
      dialog.removeAttribute('open');
    }
  }

  // Event Listeners for Opening Editor
  widget.addEventListener('click', (e) => {
    // Prevent double trigger if clicking inner elements
    openEditor();
  });

  widget.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      openEditor();
    }
  });

  // Editor Actions
  if (todayBtn && dateInput) {
    todayBtn.addEventListener('click', () => {
      dateInput.value = getTodayString();
      dateInput.focus();
    });
  }

  if (form) {
    form.addEventListener('submit', handleSave);
  }

  if (saveBtn) {
    saveBtn.addEventListener('click', (e) => {
      e.preventDefault();
      handleSave(e);
    });
  }

  if (exitBtn) {
    exitBtn.addEventListener('click', (e) => {
      e.preventDefault();
      handleExit();
    });
  }

  if (closeBtn) {
    closeBtn.addEventListener('click', (e) => {
      e.preventDefault();
      handleExit();
    });
  }

  dialog.addEventListener('click', (e) => {
    if (e.target === dialog) {
      handleExit();
    }
  });

  dialog.addEventListener('close', () => {
    isSaved = false;
    widget.focus();
  });

  // Load initial data
  fetchPaydayCountdown();
}

// Initial setup
if (document.readyState === 'loading') {
  window.addEventListener('DOMContentLoaded', initPaydayWidget);
} else {
  initPaydayWidget();
}

window.addEventListener('pageshow', () => {
  fetchPaydayCountdown();
});

