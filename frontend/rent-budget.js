/**
 * Slushie - Rent Budget card on Financial Health (card #317, user story #74).
 *
 * Sends its own GET api/rent_budget.php (backend card #318) and only touches the #rent-budget
 * card, so its failure never changes another card and theirs never change it.
 *   {status: "ok", amount: "900.00", explanation, debtNote}  -> "$900.00 / month", the explanation,
 *     and the debt note on its own line when it is a non-empty string.
 *   {status: "need_income", explanation}                     -> the explanation, no amount.
 *   Anything else (non-200, network failure, bad JSON, unknown status, bad amount) -> the error line.
 * All API text is written with textContent. The Chase disclaimer is in the markup and always shows.
 */
const card = document.getElementById('rent-budget');
const $ = (id) => document.getElementById(id);
const NEED_INCOME = 'Add your income to see your rent budget.';

function show(which) {
  ['loading', 'body', 'empty', 'error'].forEach((name) => { $('rb-' + name).hidden = name !== which; });
  card.setAttribute('aria-busy', which === 'loading' ? 'true' : 'false');
}

// "1234.5" -> "$1,234.50". Only plain non-negative decimal strings are accepted.
function money(amount) {
  if (typeof amount !== 'string' || !/^\d+(\.\d+)?$/.test(amount.trim())) throw new Error('Bad amount');
  const [whole, cents] = Number(amount.trim()).toFixed(2).split('.');
  return '$' + whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + cents;
}

const text = (v) => (typeof v === 'string' ? v.trim() : '');

function render(j) {
  if (!j || typeof j !== 'object') throw new Error('Bad response');
  if (j.status === 'need_income') {
    $('rb-empty').textContent = text(j.explanation) || NEED_INCOME;
    return 'empty';
  }
  if (j.status !== 'ok') throw new Error('Unknown status');
  const explanation = text(j.explanation);
  if (explanation === '') throw new Error('Missing explanation');
  $('rb-amount').textContent = money(j.amount) + ' / month';
  $('rb-explanation').textContent = explanation;
  const note = text(j.debtNote);
  $('rb-debt').textContent = note;
  $('rb-debt').hidden = note === '';
  return 'body';
}

if (card) {
  show('loading');
  fetch('api/rent_budget.php', {credentials: 'same-origin', headers: {Accept: 'application/json'}})
    .then((r) => {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    })
    .then((j) => show(render(j)))
    .catch(() => show('error'));
}
