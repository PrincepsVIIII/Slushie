// Values supplied by PHP/API queries are already converted. Never apply rates here.
export const context = JSON.parse(document.getElementById('money-context')?.textContent || 'null');
export const currency = context?.currency;
export const label = (code = currency) => code === 'SLUSHIE' ? 'Slushies' : code;
export const precision = (code = currency) => {
  const choice = context?.currencies.find(item => item.code === code);
  if (!choice) throw new Error('Currency settings are unavailable. Reload and try again.');
  return choice.precision;
};
const scale = 10n ** 12n;

export function units(value) {
  const match = /^([+-]?)(\d+)(?:\.(\d{1,12}))?$/.exec(String(value));
  if (!match || String(value).length > 100) throw new Error('Invalid monetary value.');
  const number = BigInt(match[2]) * scale + BigInt((match[3] || '').padEnd(12, '0'));
  return match[1] === '-' ? -number : number;
}

export function decimal(value) {
  const absolute = value < 0n ? -value : value;
  return (value < 0n ? '-' : '') + absolute / scale + '.' + String(absolute % scale).padStart(12, '0');
}

export function add(values) {
  return decimal(values.reduce((sum, value) => sum + units(value), 0n));
}

export function round(value, code = currency) {
  const places = precision(code), divisor = 10n ** BigInt(12 - places);
  const number = units(value), absolute = number < 0n ? -number : number;
  const rounded = (absolute + divisor / 2n) / divisor;
  const digits = String(rounded).padStart(places + 1, '0');
  return (number < 0n && rounded !== 0n ? '-' : '') + (places ? digits.slice(0, -places) + '.' + digits.slice(-places) : digits);
}

export function format(value, code = currency) {
  const [whole, fraction] = round(value, code).split('.');
  return whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (fraction === undefined ? '' : '.' + fraction) + ' ' + label(code);
}

// Ratios are useful for monthly bill estimates and goal recommendations.
export function ratio(value, numerator, denominator, ceilToInput = false) {
  const product = units(value) * BigInt(numerator), divisor = BigInt(denominator);
  if (divisor <= 0n) throw new Error('Invalid monetary divisor.');
  if (ceilToInput) {
    const step = 10n ** BigInt(12 - precision());
    return decimal(((product + divisor * step - 1n) / (divisor * step)) * step);
  }
  const absolute = product < 0n ? -product : product;
  const result = (absolute + divisor / 2n) / divisor;
  return decimal(product < 0n ? -result : result);
}

export function parse(value, allowZero = false) {
  value = String(value).trim();
  if (!/^\d{1,8}(?:\.\d{1,2})?$/.test(value)) return null;
  if (precision() === 0 && /\.[0-9]*[1-9]/.test(value)) return null;
  if (!allowZero && units(value) === 0n) return null;
  return round(value);
}

export function unchanged(input) {
  try { return input.dataset.moneyOriginal !== undefined && units(input.value.trim()) === units(input.dataset.moneyOriginal); }
  catch { return false; }
}

export function prefill(input, value) {
  input.value = round(value);
  input.dataset.moneyOriginal = input.value;
  input.maxLength = Math.max(11, input.value.length);
  input.setCustomValidity('');
}

export function inputError(input) {
  if (!currency) return 'Currency settings are unavailable. Reload and try again.';
  if (!input.required && input.value.trim() === '') return '';
  if (unchanged(input)) return '';
  return parse(input.value, input.dataset.moneyZero === 'true') === null
    ? 'Enter ' + (input.dataset.moneyZero === 'true' ? 'a nonnegative' : 'a positive') + ' amount up to ' + format(precision() ? '99999999.99' : '99999999') + ', ' + (precision() ? 'with at most two decimal places.' : 'using whole units only.')
    : '';
}

export function configureInputs() {
  document.querySelectorAll('[data-currency-label]').forEach(node => { node.textContent = label() || 'unavailable'; });
  document.querySelectorAll('[data-money-input]').forEach(input => {
    input.type = 'text';
    input.inputMode = currency && precision() === 0 ? 'numeric' : 'decimal';
    input.maxLength = Math.max(11, input.dataset.moneyOriginal?.length || 0);
    input.placeholder = currency ? format('0') : 'Unavailable';
    input.disabled = !currency;
    const validate = () => {
      const error = inputError(input);
      input.setCustomValidity(error);
      input.setAttribute('aria-invalid', String(Boolean(error)));
    };
    input.addEventListener('input', validate);
    input.form?.addEventListener('reset', () => {
      input.setCustomValidity('');
      input.removeAttribute('aria-invalid');
    });
    input.form?.addEventListener('submit', event => {
      validate();
      if (input.validationMessage) { event.preventDefault(); input.reportValidity(); }
      else if (input.form.method === 'post' && unchanged(input)) input.disabled = true;
    });
  });
}

const storageKey = 'slushie-currency-change';
let changed = false;
export function announceChange() {
  try { localStorage.setItem(storageKey, Date.now() + ':' + Math.random()); } catch { /* Saving also works with storage disabled. */ }
}
window.addEventListener('storage', event => { if (event.key === storageKey) changed = true; });
const reloadIfChanged = () => { if (changed && document.visibilityState === 'visible') location.reload(); };
window.addEventListener('focus', reloadIfChanged);
window.addEventListener('pageshow', reloadIfChanged);
document.addEventListener('visibilitychange', reloadIfChanged);

configureInputs();
if (currency) document.querySelectorAll('[data-money-sum]').forEach(node => {
  node.textContent = format(add(JSON.parse(node.dataset.moneySum)));
});
