// Run: node backend/tests/test_transaction_amounts_frontend.js
// Exercise the page's actual renderer and money functions without a database.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '../..');
const page = fs.readFileSync(path.join(root, 'transactions.php'), 'utf8');
const money = fs.readFileSync(path.join(root, 'frontend/money.js'), 'utf8')
  .split('const storageKey =')[0].replace(/\bexport /g, '');
const renderer = page.slice(page.indexOf('function shortDate(iso)'), page.indexOf('async function load()'));

class Element {
  constructor() {
    this.children = [];
    this.dataset = {};
    this.className = '';
    this.text = '';
  }
  set textContent(value) { this.text = String(value); this.children = []; }
  get textContent() { return this.text + this.children.map(child => child.textContent).join(''); }
  appendChild(child) { this.children.push(child); return child; }
  replaceChildren() { this.text = ''; this.children = []; }
  setAttribute() {}
}

function render(rows) {
  const nodes = new Map();
  const get = id => {
    if (!nodes.has(id)) nodes.set(id, new Element());
    return nodes.get(id);
  };
  get('money-context').textContent = JSON.stringify({currency: 'USD', currencies: [{code: 'USD', precision: 2}]});
  const original = JSON.stringify(rows);
  const context = {
    rows, editing: false, $: get,
    document: {getElementById: get, createElement: () => new Element()},
    iconFor: () => ({}), iconTile: () => new Element(),
  };
  vm.runInNewContext(money + '\nconst Money = {format, add, round, label, units};\n' + renderer + '\nrender();', context);
  assert.equal(JSON.stringify(rows), original, 'Rendering preserves API amounts and classification');
  return {
    total: get('total-spent').textContent,
    // Read the amount's text separately from its currency child.
    amounts: get('tx-body').children.map(tr => tr.children.find(td => td.className === 'tx-amount').text),
    credits: get('tx-body').children.map(tr => tr.className.split(/\s+/).includes('tx-in')),
  };
}

let nextId = 1;
function transaction(amount, category = 'Other', isSpending = true) {
  return {id: String(nextId++), date: '2026-10-18', merchant: 'Test merchant', description: null,
    amount, currency: 'USD', category, isSpending};
}

let checks = 0;
function test(name, run) {
  run();
  checks++;
  console.log('PASS ' + name);
}

test('Expenditure and payment text is positive for the CSS minus; payments do not reduce Total Spent', () => {
  const result = render([
    transaction('45.20', 'Groceries'), transaction('32.50', 'Transport'),
    transaction('6.75', 'Eating out'), transaction('-100.00', 'Other', false),
  ]);
  assert.equal(result.total, '84.45 USD');
  assert.deepEqual(result.amounts, ['45.20', '32.50', '6.75', '100.00']);
  assert.deepEqual(result.credits, [false, false, false, false]);
});

test('Checking payroll displays as positive income and is excluded from Total Spent', () => {
  const result = render([
    transaction('64.12'), transaction('38.50'), transaction('1200.00', 'Income', false), transaction('60.00'),
  ]);
  assert.equal(result.total, '162.62 USD');
  assert.equal(result.amounts[2], '1,200.00');
  assert.deepEqual(result.credits, [false, false, true, false]);
});

test('Excluded payments of either sign do not affect spending; refunds reduce it', () => {
  const result = render([
    transaction('20.00'), transaction('-5.00', 'Shopping'),
    transaction('250.00', 'Other', false), transaction('-100.00', 'Other', false),
    transaction('1000.00', 'Income', false),
  ]);
  assert.equal(result.total, '15.00 USD');
  assert.deepEqual(result.amounts, ['20.00', '5.00', '250.00', '100.00', '1,000.00']);
  assert.deepEqual(result.credits, [false, true, false, false, true]);
});

test('Income-only and empty accounts both show zero spending', () => {
  assert.equal(render([transaction('1200.00', 'Income', false)]).total, '0.00 USD');
  assert.equal(render([]).total, '0.00 USD');
});

test('Refunds display with a CSS plus while their original negatives reduce net spending', () => {
  const result = render([transaction('10.00'), transaction('-15.00')]);
  assert.equal(result.total, '-5.00 USD');
  assert.deepEqual(result.amounts, ['10.00', '15.00']);
  assert.deepEqual(result.credits, [false, true]);
});

test('Zero values and cent arithmetic stay exact', () => {
  const result = render([transaction('0.00', 'Income', false), transaction('0.10'), transaction('0.20')]);
  assert.equal(result.total, '0.30 USD');
  assert.equal(result.amounts[0], '0.00');
});

test('CSS supplies one minus for expenditure and one plus for income and refunds', () => {
  const css = fs.readFileSync(path.join(root, 'frontend/transactions-visuals.css'), 'utf8');
  const generatedAmountSigns = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].filter(([, selector, declarations]) =>
    /\.tx-amount\s*::?(?:before|after)\b/.test(selector) && /\bcontent\s*:/.test(declarations));
  assert.equal(generatedAmountSigns.length, 2);
  const debit = generatedAmountSigns.find(([, selector]) => selector.includes(':not(.tx-in)'));
  const credit = generatedAmountSigns.find(([, selector]) => selector.includes('tr.tx-in'));
  assert(debit, 'Expenditure has a CSS minus rule');
  assert.match(debit[2], /content\s*:\s*["'](?:\\2212|−|-)["']/);
  assert(credit, 'Income and refunds have a CSS plus rule');
  assert.match(credit[2], /content\s*:\s*["']\+["']/);
});

console.log(checks + ' transaction amount regression tests passed.');
