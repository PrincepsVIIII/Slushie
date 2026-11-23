-- Card #144: Spending in perspective acceptance/backend test fixtures.
-- Import after the fresh-install schema or migrate-spending-perspective.sql.
-- Re-run before each independent test to restore the baseline. This recreates
-- ONLY these three dedicated users; ON DELETE CASCADE clears their related
-- data, including saved essential-category preferences. Log out and back in
-- after resetting because their user IDs change.
--
-- All passwords: Slushie2026!; all currencies: USD.
--   perspective144       Main spending, category selection, and swap tests.
--   perspectiveother144  Separate-user spending and preference isolation.
--   perspectiveempty144  Empty state: no transactions or saved preferences.
--
-- No preference rows are inserted: fresh users should receive the defaults
-- Housing and bills, Groceries, Transport, and Fuel from the feature backend.
-- Comparison catalog estimates belong to the frontend, not currency settings:
--   Slushies: 4.00 USD (default), rubber ducks: 3.00 USD,
--   tiny plastic dinosaurs: 2.00 USD.
--
-- Expected current-month nonessential totals:
--   Default categories: perspective144 84.00, other user 300.00, empty user 0.00.
--   Eating out also essential: perspective144 48.00.
--   Explicit empty essential selection: perspective144 1304.00.
--   All expense categories essential: perspective144 0.00.
-- At 84.00 USD the frontend equivalents are 21 slushies / 28 ducks / 42 dinosaurs;
-- at 48.00 USD they are 12 slushies / 16 ducks / 24 dinosaurs.
--
-- Dates follow the database session's current month. All current-month rows
-- use its first day so no fixture is in the future early in a month. Use the
-- app's America/New_York calendar when choosing the database session timezone.

START TRANSACTION;

SET @perspective144_month = DATE_FORMAT(CURRENT_DATE(), '%Y-%m-01');

DELETE FROM users
WHERE username IN ('perspective144', 'perspectiveother144', 'perspectiveempty144');

INSERT INTO users (username, password, currency) VALUES
  ('perspective144',      '$2y$12$WvRUMC842KUFu5YbD6KeI.NrBHlax1g.EXNRhqrebNyot1iZXNtfK', 'USD'),
  ('perspectiveother144', '$2y$12$WvRUMC842KUFu5YbD6KeI.NrBHlax1g.EXNRhqrebNyot1iZXNtfK', 'USD'),
  ('perspectiveempty144', '$2y$12$WvRUMC842KUFu5YbD6KeI.NrBHlax1g.EXNRhqrebNyot1iZXNtfK', 'USD');

SET @perspective144_user_id = (SELECT id FROM users WHERE username = 'perspective144');
SET @perspective144_other_id = (SELECT id FROM users WHERE username = 'perspectiveother144');

-- Current-month essentials total 1,220.00 USD.
-- Nonessential spending nets to 36 + 12 + 24 + 18 - 6 = 84.00 USD.
-- Income and Payment/Credit must be excluded from spending regardless of the
-- essential selection. The positive card-payment fixture matches the tests.
INSERT INTO transactions
  (user_id, transaction_date, merchant, description, bank_category, category, amount, currency, source)
VALUES
  (@perspective144_user_id, @perspective144_month, 'Rent',          'Monthly rent',        'Utilities',      'Housing and bills', 1000.00, 'USD', 'imported'),
  (@perspective144_user_id, @perspective144_month, 'Wegmans',       'Groceries',           'Grocery',        'Groceries',          150.00, 'USD', 'imported'),
  (@perspective144_user_id, @perspective144_month, 'Metro',         'Transit pass',        'Travel',         'Transport',           40.00, 'USD', 'imported'),
  (@perspective144_user_id, @perspective144_month, 'Shell',         'Gas',                 'Gas/Automotive', 'Fuel',                30.00, 'USD', 'imported'),
  (@perspective144_user_id, @perspective144_month, 'Chipotle',      'Lunch',               'Dining',         'Eating out',          36.00, 'USD', 'imported'),
  (@perspective144_user_id, @perspective144_month, 'Campus Cafe',   'Coffee',              'Dining',         'Coffee',              12.00, 'USD', 'imported'),
  (@perspective144_user_id, @perspective144_month, 'Cinema',        'Movie tickets',       NULL,             'Entertainment',       24.00, 'USD', 'imported'),
  (@perspective144_user_id, @perspective144_month, 'Target',        'Shopping',            'Merchandise',    'Shopping',            18.00, 'USD', 'imported'),
  (@perspective144_user_id, @perspective144_month, 'Target refund', 'Partial refund',      'Merchandise',    'Shopping',            -6.00, 'USD', 'imported'),
  (@perspective144_user_id, @perspective144_month, 'Paycheck',      'Paycheck',            'Income',         'Income',            2000.00, 'USD', 'imported'),
  (@perspective144_user_id, @perspective144_month, 'Card payment',  'Credit card payment', 'Payment/Credit', 'Other',              400.00, 'USD', 'imported');

-- Historical rows must not enter the new card's current-month total.
-- They retain the Financial Health regression baseline: essential_monthly
-- 300.00 USD, savings 1,800.00 USD, and months_covered 6.0.
INSERT INTO transactions
  (user_id, transaction_date, merchant, description, bank_category, category, amount, currency, source)
VALUES
  (@perspective144_user_id, DATE_SUB(@perspective144_month, INTERVAL 1 MONTH), 'Rent',     'Previous-month essentials', 'Utilities', 'Housing and bills', 300.00, 'USD', 'imported'),
  (@perspective144_user_id, DATE_SUB(@perspective144_month, INTERVAL 2 MONTH), 'Rent',     'Previous-month essentials', 'Utilities', 'Housing and bills', 300.00, 'USD', 'imported'),
  (@perspective144_user_id, DATE_SUB(@perspective144_month, INTERVAL 3 MONTH), 'Rent',     'Previous-month essentials', 'Utilities', 'Housing and bills', 300.00, 'USD', 'imported'),
  (@perspective144_user_id, DATE_SUB(@perspective144_month, INTERVAL 1 MONTH), 'Chipotle', 'Last-month dining',         'Dining',    'Eating out',        210.00, 'USD', 'imported');

INSERT INTO accounts (user_id, name, type, balance) VALUES
  (@perspective144_user_id, 'Acceptance test savings', 'bank', 1800.00);

-- This purchase must appear only for the separate user.
INSERT INTO transactions
  (user_id, transaction_date, merchant, description, bank_category, category, amount, currency, source)
VALUES
  (@perspective144_other_id, @perspective144_month, 'Target', 'Other user shopping', 'Merchandise', 'Shopping', 300.00, 'USD', 'imported');

-- perspectiveempty144 deliberately has no transactions or accounts.

COMMIT;
