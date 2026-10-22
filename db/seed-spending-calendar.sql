-- Spending Calendar test data. Run after schema.sql and any currency migration.
-- Login: cal1 / Slushie2026!
-- Safe to re-run on this dedicated test account: preserves its user ID, resets
-- its password/currency, and replaces only its transactions, bills, and budgets.
-- Other users and their data are unchanged. No database name or IDs are fixed.
--
-- November 2026 acceptance fixtures:
--   Nov 25: Wegmans 13.20, Tim Hortons 6.72, NFTA Bus 3.00 (total 22.92).
--   Nov 16: Phone bill 45.00. Nov 27: Water bill 60.00. No bill on Nov 25.
-- Purchases are stored positive; refunds and card payments are stored negative.
-- Extra current-month purchases use the database's current date, unless that
-- month is already November 2026. Navigate to November for the fixed fixtures.

START TRANSACTION;

INSERT INTO users (username, password, currency) VALUES
  ('cal1', '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD')
ON DUPLICATE KEY UPDATE password = VALUES(password), currency = VALUES(currency);

SET @calendar_seed_user_id = (SELECT id FROM users WHERE username = 'cal1');
SET @calendar_seed_month = DATE_FORMAT(CURRENT_DATE(), '%Y-%m-01');

DELETE FROM transactions WHERE user_id = @calendar_seed_user_id;
DELETE FROM bills WHERE user_id = @calendar_seed_user_id;
DELETE FROM budgets WHERE user_id = @calendar_seed_user_id;

-- Calendar thresholds come from these ordinary category budgets. Carryover is
-- calculated by the budgets API for whichever month the calendar displays.
INSERT INTO budgets (user_id, category, amount, currency) VALUES
  (@calendar_seed_user_id, 'Groceries', 20.00, 'USD'),
  (@calendar_seed_user_id, 'Shopping', 30.00, 'USD');

INSERT INTO transactions
  (user_id, transaction_date, merchant, description, bank_category, category, amount, currency, source)
VALUES
  (@calendar_seed_user_id, '2026-11-05', 'Target',       'Household supplies', 'Merchandise',    'Shopping',   24.99, 'USD', 'imported'),
  (@calendar_seed_user_id, '2026-11-10', 'Wegmans',      'Groceries',          'Grocery',        'Groceries',  42.50, 'USD', 'imported'),
  (@calendar_seed_user_id, '2026-11-10', 'Wegmans',      'Grocery refund',     'Grocery',        'Groceries',  -5.00, 'USD', 'imported'),
  (@calendar_seed_user_id, '2026-11-10', 'Card payment', 'Credit card payment','Payment/Credit', 'Other',    -100.00, 'USD', 'imported'),
  (@calendar_seed_user_id, '2026-11-15', 'Employer',     'Paycheck',           'Income',         'Income',   1500.00, 'USD', 'imported'),
  (@calendar_seed_user_id, '2026-11-25', 'Wegmans',      'Groceries',          'Grocery',        'Groceries',  13.20, 'USD', 'imported'),
  (@calendar_seed_user_id, '2026-11-25', 'Tim Hortons',  'Lunch',              'Dining',         'Eating out',  6.72, 'USD', 'imported'),
  (@calendar_seed_user_id, '2026-11-25', 'NFTA Bus',     'Bus fare',           'Travel',         'Transport',   3.00, 'USD', 'imported'),
  (@calendar_seed_user_id, '2026-11-28', 'Amazon',       'School supplies',    'Merchandise',    'Shopping',   18.99, 'USD', 'imported');

-- Give the default calendar month some data without adding extra November rows.
INSERT INTO transactions
  (user_id, transaction_date, merchant, description, bank_category, category, amount, currency, source)
SELECT @calendar_seed_user_id,
       DATE_ADD(@calendar_seed_month, INTERVAL sample.day_offset DAY),
       sample.merchant, 'Current-month calendar sample', sample.bank_category,
       sample.category, sample.amount, 'USD', 'imported'
FROM (
  SELECT 4 AS day_offset, 'Wegmans' AS merchant, 'Grocery' AS bank_category, 'Groceries' AS category, 21.85 AS amount
  UNION ALL SELECT 11, 'Tim Hortons', 'Dining', 'Eating out', 4.50
  UNION ALL SELECT 19, 'NFTA Bus', 'Travel', 'Transport', 3.00
) AS sample
WHERE @calendar_seed_month <> '2026-11-01';

-- Monthly schedules remain visible in later months; neither falls on the 25th.
INSERT INTO bills
  (user_id, name, amount, currency, due_date, recurrence, custom_interval_days)
VALUES
  (@calendar_seed_user_id, 'Phone bill', 45.00, 'USD', '2026-11-16', 'monthly', NULL),
  (@calendar_seed_user_id, 'Water bill', 60.00, 'USD', '2026-11-27', 'monthly', NULL);

COMMIT;
