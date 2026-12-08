-- Slushie dev seed: test accounts and transaction fixtures.
-- Run AFTER schema.sql. Safe to re-run: it deletes these three accounts first.
-- Password for all three accounts: Slushie2026!

DELETE FROM users WHERE username IN ('overviewdev','edgesdev','emptydev');

INSERT INTO users (username, password, currency) VALUES
  ('overviewdev', '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD'),
  ('edgesdev',    '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD'),
  ('emptydev',    '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD');

-- ---- overviewdev: 20 rows ----
INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-01', '2026-10-02', '3246', 'UB CAMPUS HOUSING', 'UB CAMPUS HOUSING', 'Utilities', 'Housing and bills', 190.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-02', '2026-10-03', '3246', 'NYSEG ELECTRIC', 'NYSEG ELECTRIC', 'Utilities', 'Housing and bills', 110.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-03', '2026-10-04', '3246', 'NATIONAL FUEL GAS', 'NATIONAL FUEL GAS', 'Utilities', 'Housing and bills', 95.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-04', '2026-10-05', '3246', 'GEICO AUTO INSURANCE', 'GEICO AUTO INSURANCE', 'Insurance', 'Housing and bills', 150.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-05', '2026-10-06', '3246', 'VERIZON WIRELESS', 'VERIZON WIRELESS', 'Phone/Cable', 'Housing and bills', 85.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-06', '2026-10-07', '3246', 'SPECTRUM BUFFALO', 'SPECTRUM BUFFALO', 'Phone/Cable', 'Housing and bills', 90.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-05', '2026-10-06', '3246', 'WEGMANS #0342', 'WEGMANS #0342', 'Grocery', 'Groceries', 128.45, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-12', '2026-10-13', '3246', 'TOPS MARKETS 0087', 'TOPS MARKETS 0087', 'Grocery', 'Groceries', 96.30, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-17', '2026-10-18', '3246', 'ALDI 72311', 'ALDI 72311', 'Grocery', 'Groceries', 54.15, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-24', '2026-10-25', '3246', 'LEXINGTON CO-OP', 'LEXINGTON CO-OP', 'Grocery', 'Groceries', 33.10, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-02', '2026-10-03', '3246', 'TIM HORTONS #4412', 'TIM HORTONS #4412', 'Dining', 'Eating out', 8.45, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-06', '2026-10-07', '3246', 'ANDERSONS FROZEN CUSTARD', 'ANDERSONS FROZEN CUSTARD', 'Dining', 'Eating out', 12.30, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-09', '2026-10-10', '3246', 'CHIPOTLE 2287', 'CHIPOTLE 2287', 'Dining', 'Eating out', 15.20, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-13', '2026-10-14', '3246', 'ZETTIS PIZZA', 'ZETTIS PIZZA', 'Dining', 'Eating out', 24.75, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-16', '2026-10-17', '3246', 'SATO RAMEN', 'SATO RAMEN', 'Dining', 'Eating out', 38.90, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-20', '2026-10-21', '3246', 'LA TOLTECA BUFFALO', 'LA TOLTECA BUFFALO', 'Dining', 'Eating out', 41.60, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-25', '2026-10-26', '3246', 'DUFFS FAMOUS WINGS', 'DUFFS FAMOUS WINGS', 'Dining', 'Eating out', 44.80, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-08', '2026-10-09', '3246', 'NFTA METRO', 'NFTA METRO', 'Travel', 'Transport', 25.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-14', '2026-10-15', '3246', 'DELTA SONIC GAS', 'DELTA SONIC GAS', 'Gas/Automotive', 'Transport', 31.50, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overviewdev'), '2026-10-21', '2026-10-22', '3246', 'UBER TRIP HELP.UBER.COM', 'UBER TRIP HELP.UBER.COM', 'Travel', 'Transport', 9.50, 'imported', 'USD');

-- ---- edgesdev: 34 rows ----
INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-01', '2026-10-02', '3246', 'UB CAMPUS HOUSING', 'UB CAMPUS HOUSING', 'Utilities', 'Housing and bills', 190.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-02', '2026-10-03', '3246', 'NYSEG ELECTRIC', 'NYSEG ELECTRIC', 'Utilities', 'Housing and bills', 110.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-03', '2026-10-04', '3246', 'NATIONAL FUEL GAS', 'NATIONAL FUEL GAS', 'Utilities', 'Housing and bills', 95.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-04', '2026-10-05', '3246', 'GEICO AUTO INSURANCE', 'GEICO AUTO INSURANCE', 'Insurance', 'Housing and bills', 150.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-05', '2026-10-06', '3246', 'VERIZON WIRELESS', 'VERIZON WIRELESS', 'Phone/Cable', 'Housing and bills', 85.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-06', '2026-10-07', '3246', 'SPECTRUM BUFFALO', 'SPECTRUM BUFFALO', 'Phone/Cable', 'Housing and bills', 90.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-05', '2026-10-06', '3246', 'WEGMANS #0342', 'WEGMANS #0342', 'Grocery', 'Groceries', 128.45, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-12', '2026-10-13', '3246', 'TOPS MARKETS 0087', 'TOPS MARKETS 0087', 'Grocery', 'Groceries', 96.30, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-17', '2026-10-18', '3246', 'ALDI 72311', 'ALDI 72311', 'Grocery', 'Groceries', 54.15, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-24', '2026-10-25', '3246', 'LEXINGTON CO-OP', 'LEXINGTON CO-OP', 'Grocery', 'Groceries', 33.10, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-02', '2026-10-03', '3246', 'TIM HORTONS #4412', 'TIM HORTONS #4412', 'Dining', 'Eating out', 8.45, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-06', '2026-10-07', '3246', 'ANDERSONS FROZEN CUSTARD', 'ANDERSONS FROZEN CUSTARD', 'Dining', 'Eating out', 12.30, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-09', '2026-10-10', '3246', 'CHIPOTLE 2287', 'CHIPOTLE 2287', 'Dining', 'Eating out', 15.20, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-13', '2026-10-14', '3246', 'ZETTIS PIZZA', 'ZETTIS PIZZA', 'Dining', 'Eating out', 24.75, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-16', '2026-10-17', '3246', 'SATO RAMEN', 'SATO RAMEN', 'Dining', 'Eating out', 38.90, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-20', '2026-10-21', '3246', 'LA TOLTECA BUFFALO', 'LA TOLTECA BUFFALO', 'Dining', 'Eating out', 41.60, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-25', '2026-10-26', '3246', 'DUFFS FAMOUS WINGS', 'DUFFS FAMOUS WINGS', 'Dining', 'Eating out', 44.80, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-08', '2026-10-09', '3246', 'NFTA METRO', 'NFTA METRO', 'Travel', 'Transport', 25.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-14', '2026-10-15', '3246', 'DELTA SONIC GAS', 'DELTA SONIC GAS', 'Gas/Automotive', 'Transport', 31.50, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-21', '2026-10-22', '3246', 'UBER TRIP HELP.UBER.COM', 'UBER TRIP HELP.UBER.COM', 'Travel', 'Transport', 9.50, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-23', '2026-10-24', '3246', 'REDDYBIKESHA*REBUFFALO', 'REDDYBIKESHA*REBUFFALO', 'Other Services', 'Other', 5.46, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-26', '2026-10-27', '3246', 'SQ *UNLABELED VENDOR', 'SQ *UNLABELED VENDOR', NULL, 'Other', 17.25, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-19', '2026-10-20', '3246', 'WEGMANS #0342', 'WEGMANS #0342', 'Grocery', 'Groceries', -22.45, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-15', '2026-10-16', '3246', 'CAPITAL ONE MOBILE PYMT', 'CAPITAL ONE MOBILE PYMT', 'Payment/Credit', 'Other', -500.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-08-28', '2026-08-29', '3246', 'WEGMANS #0342', 'WEGMANS #0342', 'Grocery', 'Groceries', 500.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-10', '2026-10-11', '3246', '<b>BOLD CAFE</b>', '<b>BOLD CAFE</b>', 'Dining', 'Eating out', 5.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-11', '2026-10-12', '3246', 'SMITH, JONES & CO', 'SMITH, JONES & CO', 'Other Services', 'Other', 12.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-22', '2026-10-23', '3246', 'O''BRIENS PUB', 'O''BRIENS PUB', 'Dining', 'Eating out', 19.99, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-07', '2026-10-08', '3246', 'TIM HORTONS #4412', 'TIM HORTONS #4412', 'Dining', 'Eating out', 8.45, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-07', '2026-10-08', '3246', 'TIM HORTONS #4412', 'TIM HORTONS #4412', 'Dining', 'Eating out', 8.45, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-18', '2026-10-19', '3246', 'BEST BUY 00412', 'BEST BUY 00412', 'Merchandise', 'Other', 1234.56, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-27', '2026-10-28', '3246', 'ZERO DOLLAR AUTH', 'ZERO DOLLAR AUTH', 'Other Services', 'Other', 0.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-12-31', '2027-01-01', '3246', 'FUTURE DATED CHARGE', 'FUTURE DATED CHARGE', 'Merchandise', 'Other', 42.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'edgesdev'), '2026-10-29', '2026-10-30', '9911', 'SECOND CARD PURCHASE', 'SECOND CARD PURCHASE', 'Grocery', 'Groceries', 60.00, 'imported', 'USD');

-- emptydev deliberately has no transactions.

-- ===========================================================================
-- Card #211 (budget entry and per-category budget display) test accounts.
-- Kept separate from the three accounts above, which are left exactly as they
-- were. Same password as the rest: Slushie2026! (same bcrypt hash).
-- Safe to re-run: these two accounts are deleted and recreated.
--
-- Transactions are dated inside the CURRENT month (days 05-20) via
-- DATE_FORMAT(CURDATE(), ...), so the figures below hold in any month the
-- tests run. 'budgetdev2' is deliberately empty (no transactions, no budgets).
-- ===========================================================================

DELETE FROM users WHERE username IN ('budgetdev','budgetdev2');

INSERT INTO users (username, password, currency) VALUES
  ('budgetdev',  '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD'),
  ('budgetdev2', '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD');

-- ---- budgetdev: 7 transactions this month ----
--   Groceries  148.75 + 111.25            = 260.00  (of 400 -> 65%)
--   Eating out  62.40 +   9.10 +  78.50    = 150.00  (of 300 -> 50%)
--   Transport   25.00 + 115.00             = 140.00  (of 400 -> 35%)
--   Header: spent 550.00 of budget 1,100.00 -> 50% used
INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'budgetdev'), DATE_FORMAT(CURDATE(), '%Y-%m-05'), NULL, '3246', 'WEGMANS #0342',      'WEGMANS #0342',      'Grocery',        'Groceries',  148.75, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetdev'), DATE_FORMAT(CURDATE(), '%Y-%m-07'), NULL, '3246', 'TOPS MARKETS 0087',  'TOPS MARKETS 0087',  'Grocery',        'Groceries',  111.25, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetdev'), DATE_FORMAT(CURDATE(), '%Y-%m-09'), NULL, '3246', 'ZETTIS PIZZA',       'ZETTIS PIZZA',       'Dining',         'Eating out',  62.40, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetdev'), DATE_FORMAT(CURDATE(), '%Y-%m-11'), NULL, '3246', 'TIM HORTONS #4412',  'TIM HORTONS #4412',  'Dining',         'Eating out',   9.10, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetdev'), DATE_FORMAT(CURDATE(), '%Y-%m-13'), NULL, '3246', 'DUFFS FAMOUS WINGS', 'DUFFS FAMOUS WINGS', 'Dining',         'Eating out',  78.50, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetdev'), DATE_FORMAT(CURDATE(), '%Y-%m-15'), NULL, '3246', 'NFTA METRO',         'NFTA METRO',         'Travel',         'Transport',   25.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetdev'), DATE_FORMAT(CURDATE(), '%Y-%m-17'), NULL, '3246', 'DELTA SONIC GAS',    'DELTA SONIC GAS',    'Gas/Automotive', 'Transport',  115.00, 'imported', 'USD');

-- ---- budgetdev: budgets ----
INSERT INTO budgets (user_id, category, amount, currency) VALUES
  ((SELECT id FROM users WHERE username = 'budgetdev'), 'Groceries',  400.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetdev'), 'Eating out', 300.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetdev'), 'Transport',  400.00, 'USD');

-- budgetdev2 deliberately has no transactions and no budgets (empty state).

-- ===========================================================================
-- Card #226 (budget alerts, backend) test accounts.
-- Five accounts that each exercise one branch of budget_alert(): a mix of
-- Heads up / Warning / none, the 50% and 90% exact boundaries, the floored
-- 89% rounding case, a zero budget, and an all-calm account with no alerts.
-- Every account above is left exactly as it was.
--
-- Each password is unique (shown next to its account) and its bcrypt hash was
-- generated with PHP password_hash($pw, PASSWORD_BCRYPT). Transactions are
-- dated inside the CURRENT month (days 05-20) via DATE_FORMAT(CURDATE(), ...),
-- so the figures hold in any month the tests run. Safe to re-run: these five
-- accounts are deleted and recreated.
-- ===========================================================================

DELETE FROM users WHERE username IN ('mixed60','edge60','round60','zero60','calm60');

INSERT INTO users (username, password) VALUES
  ('mixed60', '$2y$12$c7huDCnuIXqZaeB/GCv2WO.roB89ihXJDEHyVpRXYdjBoI2lEcZNa'),  -- Mixed60Budget!
  ('edge60',  '$2y$12$bY0mWJSIcJbsnDemHrYFkewlDq0M6a.RiE.XP1U2LIl5t8rHugUnq'),  -- Edge60Budget!
  ('round60', '$2y$12$NJtwIZTK89lWnLSTWhJ6.ebsWCPXRHdPoA9rsCp0J93/0eswO3Qau'),  -- Round60Budget!
  ('zero60',  '$2y$12$hPXWK9AktvlXRRv0VaIxVuXV6q26yKtPSsMjvT46hLCPzvg6dnPpG'),  -- Zero60Budget!
  ('calm60',  '$2y$12$EsceC20jYzko4M3W18Ggu.I2uymITiATv.ji1TXdgx60SEfR1Ot1W');  -- Calm60Budget!

-- ---- mixed60: Heads up (Groceries 60%), Warning (Dining 92%), none (49%) ----
--   Groceries     70.00 +  50.00 = 120.00  (of 200 -> 60%  Heads up)
--   Dining        60.00 +  32.00 =  92.00  (of 100 -> 92%  Warning)
--   Transportation             49.00       (of 100 -> 49%  no alert)
INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source) VALUES
  ((SELECT id FROM users WHERE username = 'mixed60'), DATE_FORMAT(CURDATE(), '%Y-%m-05'), NULL, '3246', 'WEGMANS #0342',      'WEGMANS #0342',      'Grocery', 'Groceries',       70.00, 'imported'),
  ((SELECT id FROM users WHERE username = 'mixed60'), DATE_FORMAT(CURDATE(), '%Y-%m-07'), NULL, '3246', 'TOPS MARKETS 0087',  'TOPS MARKETS 0087',  'Grocery', 'Groceries',       50.00, 'imported'),
  ((SELECT id FROM users WHERE username = 'mixed60'), DATE_FORMAT(CURDATE(), '%Y-%m-09'), NULL, '3246', 'ZETTIS PIZZA',       'ZETTIS PIZZA',       'Dining',  'Dining',          60.00, 'imported'),
  ((SELECT id FROM users WHERE username = 'mixed60'), DATE_FORMAT(CURDATE(), '%Y-%m-11'), NULL, '3246', 'DUFFS FAMOUS WINGS', 'DUFFS FAMOUS WINGS', 'Dining',  'Dining',          32.00, 'imported'),
  ((SELECT id FROM users WHERE username = 'mixed60'), DATE_FORMAT(CURDATE(), '%Y-%m-13'), NULL, '3246', 'NFTA METRO',         'NFTA METRO',         'Travel',  'Transportation',  49.00, 'imported');

INSERT INTO budgets (user_id, category, amount) VALUES
  ((SELECT id FROM users WHERE username = 'mixed60'), 'Groceries',      200.00),
  ((SELECT id FROM users WHERE username = 'mixed60'), 'Dining',         100.00),
  ((SELECT id FROM users WHERE username = 'mixed60'), 'Transportation', 100.00);

-- ---- edge60: the exact boundaries -- 50% Heads up and 90% Warning ----
--   Entertainment          50.00        (of 100 -> 50%  Heads up, lower bound)
--   Shopping     100.00 +  80.00 = 180.00  (of 200 -> 90%  Warning, lower bound)
INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source) VALUES
  ((SELECT id FROM users WHERE username = 'edge60'), DATE_FORMAT(CURDATE(), '%Y-%m-06'), NULL, '3246', 'AMC THEATRES',    'AMC THEATRES',    'Entertainment', 'Entertainment',  50.00, 'imported'),
  ((SELECT id FROM users WHERE username = 'edge60'), DATE_FORMAT(CURDATE(), '%Y-%m-10'), NULL, '3246', 'TARGET 1234',     'TARGET 1234',     'Merchandise',   'Shopping',      100.00, 'imported'),
  ((SELECT id FROM users WHERE username = 'edge60'), DATE_FORMAT(CURDATE(), '%Y-%m-14'), NULL, '3246', 'BEST BUY 00412',  'BEST BUY 00412',  'Merchandise',   'Shopping',       80.00, 'imported');

INSERT INTO budgets (user_id, category, amount) VALUES
  ((SELECT id FROM users WHERE username = 'edge60'), 'Entertainment', 100.00),
  ((SELECT id FROM users WHERE username = 'edge60'), 'Shopping',      200.00);

-- ---- round60: floored percent -- 179.99 of 200 is 89%, a Heads up, NOT a Warning ----
INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source) VALUES
  ((SELECT id FROM users WHERE username = 'round60'), DATE_FORMAT(CURDATE(), '%Y-%m-08'), NULL, '3246', 'WEGMANS #0342',     'WEGMANS #0342',     'Grocery', 'Groceries', 100.00, 'imported'),
  ((SELECT id FROM users WHERE username = 'round60'), DATE_FORMAT(CURDATE(), '%Y-%m-16'), NULL, '3246', 'TOPS MARKETS 0087', 'TOPS MARKETS 0087', 'Grocery', 'Groceries',  79.99, 'imported');

INSERT INTO budgets (user_id, category, amount) VALUES
  ((SELECT id FROM users WHERE username = 'round60'), 'Groceries', 200.00);

-- ---- zero60: a zero budget -- no alert (budget <= 0), no spending ----
INSERT INTO budgets (user_id, category, amount) VALUES
  ((SELECT id FROM users WHERE username = 'zero60'), 'Bills', 0.00);

-- ---- calm60: everything under 50% -- no alerts at all ----
--   Groceries  98.00  (of 200 -> 49%)
--   Dining     40.00  (of 100 -> 40%)
INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source) VALUES
  ((SELECT id FROM users WHERE username = 'calm60'), DATE_FORMAT(CURDATE(), '%Y-%m-12'), NULL, '3246', 'WEGMANS #0342', 'WEGMANS #0342', 'Grocery', 'Groceries', 98.00, 'imported'),
  ((SELECT id FROM users WHERE username = 'calm60'), DATE_FORMAT(CURDATE(), '%Y-%m-20'), NULL, '3246', 'ZETTIS PIZZA',  'ZETTIS PIZZA',  'Dining',  'Dining',    40.00, 'imported');

INSERT INTO budgets (user_id, category, amount) VALUES
  ((SELECT id FROM users WHERE username = 'calm60'), 'Groceries', 200.00),
  ((SELECT id FROM users WHERE username = 'calm60'), 'Dining',    100.00);

-- ===========================================================================
-- Card #203 (transaction search, backend) test data for user 'bob'.
-- bob is owned by the team seeder (db/seed-data.php), which gives him the
-- password 'secretpassword' and his subscriptions. seed.sql runs BEFORE that
-- seeder, so we only make sure the row exists (INSERT IGNORE; the seeder sets
-- the real password right after) and seed three transactions to search over.
-- We touch bob's TRANSACTIONS only -- never his user row's password or his
-- subscriptions. The bcrypt hash below (of 'secretpassword', made with PHP
-- password_hash) is just a stand-in used if bob does not exist yet.
-- Amounts are positive because purchases are positive in Slushie.
-- ===========================================================================

INSERT IGNORE INTO users (username, password) VALUES
  ('bob', '$2y$12$YvYIEbJcepwggQnGRcmJQ.CZC29bz1prW3QutuqVmDqSDNE2Ek2U2');

DELETE FROM transactions WHERE user_id = (SELECT id FROM users WHERE username = 'bob');

INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source) VALUES
  ((SELECT id FROM users WHERE username = 'bob'), '2026-09-20', NULL, NULL, 'amazon', 'amazon', NULL, 'Shopping',  42.13, 'imported'),
  ((SELECT id FROM users WHERE username = 'bob'), '2026-09-20', NULL, NULL, 'nike',   'nike',   NULL, 'Clothing',  50.00, 'imported'),
  ((SELECT id FROM users WHERE username = 'bob'), '2026-09-20', NULL, NULL, 'apple',  'apple',  NULL, 'Shopping',  50.00, 'imported');

-- ===========================================================================
-- Card #274 (income by source, backend) story account.
-- The user story's acceptance tests log in on cattle as worker99@slushie.com
-- with password 'secretpassword' (bcrypt hash made with PHP password_hash).
-- Every account above is left exactly as it was. Safe to re-run: this account
-- is deleted (its transactions go with it, ON DELETE CASCADE) and recreated.
-- Income uses the 'Income' category and positive amounts, the same as the
-- rest of Slushie (Add Transaction always saves positive amounts).
--   Acme Corp         1600.00 + 1600.00 = 3200.00
--   DoorDash           300.00 +  350.00 =  650.00
--   Freelance Design   450.00           =  450.00
--   Wegmans Groceries   85.20 is Groceries, not income
-- ===========================================================================

DELETE FROM users WHERE username = 'worker99@slushie.com';

INSERT INTO users (username, password, currency) VALUES
  ('worker99@slushie.com', '$2y$12$GHMmCknNVkuuOs/Iepge1eKKvrfih6xUYub8xtUVs84exAd4hiWta', 'USD');

INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'worker99@slushie.com'), '2026-10-01', NULL, NULL, 'Acme Corp',         'Acme Corp',         NULL, 'Income',    1600.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'worker99@slushie.com'), '2026-10-15', NULL, NULL, 'Acme Corp',         'Acme Corp',         NULL, 'Income',    1600.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'worker99@slushie.com'), '2026-10-05', NULL, NULL, 'DoorDash',          'DoorDash',          NULL, 'Income',     300.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'worker99@slushie.com'), '2026-10-12', NULL, NULL, 'DoorDash',          'DoorDash',          NULL, 'Income',     350.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'worker99@slushie.com'), '2026-10-08', NULL, NULL, 'Freelance Design',  'Freelance Design',  NULL, 'Income',     450.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'worker99@slushie.com'), '2026-10-03', NULL, NULL, 'Wegmans Groceries', 'Wegmans Groceries', NULL, 'Groceries',   85.20, 'imported', 'USD');

-- ===========================================================================
-- Card #196 (KeyBank CSV import, frontend) test accounts.
-- trnscur1 is the aptitude (dev) login and trnscur1U is the cattle login used in
-- the written tests. Both have the password 'Slushie2026!' and the same two starting
-- transactions, so the import tests start from the same list.
-- Safe to re-run: these accounts are deleted (their transactions go with them,
-- ON DELETE CASCADE) and recreated.
-- ===========================================================================

DELETE FROM users WHERE username IN ('trnscur1', 'trnscur1U');

INSERT INTO users (username, password, currency) VALUES
  ('trnscur1',  '$2y$12$Q3VvvaRVBV9p/D4MRseeDu0cOjcAHaaCaOIniysko1Ci6rhv8HR.C', 'USD'),
  ('trnscur1U', '$2y$12$Q3VvvaRVBV9p/D4MRseeDu0cOjcAHaaCaOIniysko1Ci6rhv8HR.C', 'USD');

INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'trnscur1'),  '2026-09-24', NULL, NULL, 'McDonald''s', 'McDonald''s', NULL, 'Eating out', 12.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'trnscur1'),  '2026-09-25', NULL, NULL, 'Target',      'Target',      NULL, 'Shopping',   30.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'trnscur1U'), '2026-09-24', NULL, NULL, 'McDonald''s', 'McDonald''s', NULL, 'Eating out', 12.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'trnscur1U'), '2026-09-25', NULL, NULL, 'Target',      'Target',      NULL, 'Shopping',   30.00, 'imported', 'USD');

-- ===========================================================================
-- Card #281 (budget adjustment, backend; user story #67) test accounts.
-- Every account above is left exactly as it was. Same password as the rest:
-- Slushie2026! (same bcrypt hash). Safe to re-run: these four accounts are
-- deleted (their budgets and transactions go with them, ON DELETE CASCADE)
-- and recreated.
--
-- Each has the budgets Food 400, Entertainment 200, Shopping 300,
-- Transportation 150 (1,050.00 a month). Transactions are dated inside the
-- CURRENT month (days 05-20) via DATE_FORMAT(CURDATE(), ...), so the figures
-- hold in any month the tests run.
--   overspent1: Food 500 (100 over); room 100 + 200 + 100 -> adjust (25 / 50 / 25)
--   overspent2: Food 500 (100 over); every other category is at its limit -> cannot_offset
--   overspent3: Food 500 (100 over); room 50 + 200 + 100 -> adjust (14.29 / 57.14 / 28.57)
--   budgetok1:  nothing over -> on_track
--
-- Each transaction's bank_category is the same as its category, and the four
-- category_map rows below map those names to themselves, so the category
-- re-map in schema.sql (step 5) leaves these rows unchanged.
-- ===========================================================================

INSERT IGNORE INTO category_map (bank_category, category) VALUES
  ('Food',           'Food'),
  ('Entertainment',  'Entertainment'),
  ('Shopping',       'Shopping'),
  ('Transportation', 'Transportation');

DELETE FROM users WHERE username IN ('overspent1','overspent2','overspent3','budgetok1');

INSERT INTO users (username, password, currency) VALUES
  ('overspent1', '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD'),
  ('overspent2', '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD'),
  ('overspent3', '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD'),
  ('budgetok1',  '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD');

INSERT INTO budgets (user_id, category, amount, currency) VALUES
  ((SELECT id FROM users WHERE username = 'overspent1'), 'Food',           400.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent1'), 'Entertainment',  200.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent1'), 'Shopping',       300.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent1'), 'Transportation', 150.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent2'), 'Food',           400.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent2'), 'Entertainment',  200.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent2'), 'Shopping',       300.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent2'), 'Transportation', 150.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent3'), 'Food',           400.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent3'), 'Entertainment',  200.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent3'), 'Shopping',       300.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent3'), 'Transportation', 150.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetok1'),  'Food',           400.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetok1'),  'Entertainment',  200.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetok1'),  'Shopping',       300.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetok1'),  'Transportation', 150.00, 'USD');

-- ---- overspent1: Food 500.00, Entertainment 100.00, Shopping 100.00, Transportation 50.00 ----
INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'overspent1'), DATE_FORMAT(CURDATE(), '%Y-%m-05'), NULL, '3246', 'CHIPOTLE 2287',  'CHIPOTLE 2287',  'Food',          'Food',           300.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent1'), DATE_FORMAT(CURDATE(), '%Y-%m-08'), NULL, '3246', 'ZETTIS PIZZA',   'ZETTIS PIZZA',   'Food',          'Food',           200.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent1'), DATE_FORMAT(CURDATE(), '%Y-%m-10'), NULL, '3246', 'AMC THEATRES',   'AMC THEATRES',   'Entertainment', 'Entertainment',  100.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent1'), DATE_FORMAT(CURDATE(), '%Y-%m-12'), NULL, '3246', 'TARGET 1234',    'TARGET 1234',    'Shopping',      'Shopping',       100.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent1'), DATE_FORMAT(CURDATE(), '%Y-%m-15'), NULL, '3246', 'NFTA METRO',     'NFTA METRO',     'Transportation', 'Transportation',  50.00, 'imported', 'USD');

-- ---- overspent2: Food 500.00, Entertainment 200.00, Shopping 300.00, Transportation 150.00 ----
INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'overspent2'), DATE_FORMAT(CURDATE(), '%Y-%m-05'), NULL, '3246', 'CHIPOTLE 2287',  'CHIPOTLE 2287',  'Food',          'Food',           300.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent2'), DATE_FORMAT(CURDATE(), '%Y-%m-08'), NULL, '3246', 'ZETTIS PIZZA',   'ZETTIS PIZZA',   'Food',          'Food',           200.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent2'), DATE_FORMAT(CURDATE(), '%Y-%m-10'), NULL, '3246', 'AMC THEATRES',   'AMC THEATRES',   'Entertainment', 'Entertainment',  200.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent2'), DATE_FORMAT(CURDATE(), '%Y-%m-12'), NULL, '3246', 'TARGET 1234',    'TARGET 1234',    'Shopping',      'Shopping',       300.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent2'), DATE_FORMAT(CURDATE(), '%Y-%m-15'), NULL, '3246', 'NFTA METRO',     'NFTA METRO',     'Transportation', 'Transportation', 150.00, 'imported', 'USD');

-- ---- overspent3: Food 500.00, Entertainment 150.00 (100.00 + 50.00), Shopping 100.00, Transportation 50.00 ----
INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'overspent3'), DATE_FORMAT(CURDATE(), '%Y-%m-05'), NULL, '3246', 'CHIPOTLE 2287',  'CHIPOTLE 2287',  'Food',          'Food',           300.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent3'), DATE_FORMAT(CURDATE(), '%Y-%m-08'), NULL, '3246', 'ZETTIS PIZZA',   'ZETTIS PIZZA',   'Food',          'Food',           200.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent3'), DATE_FORMAT(CURDATE(), '%Y-%m-10'), NULL, '3246', 'AMC THEATRES',   'AMC THEATRES',   'Entertainment', 'Entertainment',  100.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent3'), DATE_FORMAT(CURDATE(), '%Y-%m-11'), NULL, '3246', 'DAVE & BUSTERS', 'DAVE & BUSTERS', 'Entertainment', 'Entertainment',   50.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent3'), DATE_FORMAT(CURDATE(), '%Y-%m-12'), NULL, '3246', 'TARGET 1234',    'TARGET 1234',    'Shopping',      'Shopping',       100.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'overspent3'), DATE_FORMAT(CURDATE(), '%Y-%m-15'), NULL, '3246', 'NFTA METRO',     'NFTA METRO',     'Transportation', 'Transportation',  50.00, 'imported', 'USD');

-- ---- budgetok1: Food 300.00, Entertainment 100.00, Shopping 100.00, Transportation 50.00 ----
INSERT INTO transactions (user_id, transaction_date, posted_date, card_no, merchant, description, bank_category, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'budgetok1'),  DATE_FORMAT(CURDATE(), '%Y-%m-05'), NULL, '3246', 'CHIPOTLE 2287',  'CHIPOTLE 2287',  'Food',          'Food',           300.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetok1'),  DATE_FORMAT(CURDATE(), '%Y-%m-10'), NULL, '3246', 'AMC THEATRES',   'AMC THEATRES',   'Entertainment', 'Entertainment',  100.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetok1'),  DATE_FORMAT(CURDATE(), '%Y-%m-12'), NULL, '3246', 'TARGET 1234',    'TARGET 1234',    'Shopping',      'Shopping',       100.00, 'imported', 'USD'),
  ((SELECT id FROM users WHERE username = 'budgetok1'),  DATE_FORMAT(CURDATE(), '%Y-%m-15'), NULL, '3246', 'NFTA METRO',     'NFTA METRO',     'Transportation', 'Transportation',  50.00, 'imported', 'USD');

-- ===========================================================================
-- User story #62 (savings rate on Budgets; tasks #258, #228) acceptance test accounts.
-- Amounts are dated in the current month so the tests pass whenever they are run.
-- Safe to re-run: these accounts are deleted (their transactions go with them,
-- ON DELETE CASCADE) and recreated.
--   saver62    / Saver62Budget!    income 2,000.00, expenses 1,500.00 -> 25%
--   over62     / Over62Budget!     income 1,000.00, expenses 1,100.00 -> -10%
--   noincome62 / NoIncome62Budget! income 0.00, expenses 300.00 -> no rate
-- ===========================================================================

DELETE FROM users WHERE username IN ('saver62', 'over62', 'noincome62');

INSERT INTO users (username, password, currency) VALUES
  ('saver62',    '$2y$12$o2TJyTgtAFy8yGFE/x.ZxeHlfNJyKDFSxmInVFgDoJq80V58KMyNW', 'USD'),
  ('over62',     '$2y$12$rOpmwZn6HLZPxlGekUaaRegfc12G1OZ82KEl3U6uCLINqlMZef2cq', 'USD'),
  ('noincome62', '$2y$12$Eo7kSBmLh4oMRilezw7q1eJZSKB0S4cAZPnsSXciVRrQFeB/BQdiu', 'USD');

INSERT INTO transactions (user_id, transaction_date, merchant, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'saver62'),    DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Paycheck', 'Income',            2000.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'saver62'),    DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Rent',     'Housing and bills', 1200.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'saver62'),    DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Wegmans',  'Groceries',          300.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'over62'),     DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Paycheck', 'Income',            1000.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'over62'),     DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Rent',     'Housing and bills',  900.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'over62'),     DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Wegmans',  'Groceries',          200.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'noincome62'), DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Wegmans',  'Groceries',          300.00, 'manual', 'USD');

-- ===========================================================================
-- User story #61 (month-over-month spending; tasks #267, #227) acceptance test accounts.
-- "This month" and "last month" are relative to the day the seed runs.
-- Safe to re-run: these accounts are deleted (their transactions go with them,
-- ON DELETE CASCADE) and recreated.
--   trend61   / Trend61Budget!   Groceries 120 -> 150, Dining 100 -> 80, Transportation 50 -> 50
--   new61     / New61Budget!     Entertainment 0 -> 40
--   stopped61 / Stopped61Budget! Shopping 60 -> 0
-- ===========================================================================

DELETE FROM users WHERE username IN ('trend61', 'new61', 'stopped61');

INSERT INTO users (username, password, currency) VALUES
  ('trend61',   '$2y$12$KC0dyEAqEh4FAjh3vRVz6Ou9j0Cglo8A/1CkO4Yrvd537KaJ4jA0S', 'USD'),
  ('new61',     '$2y$12$djJ4.1vwQgSefeFcLitCOeZw8iKWgfsLsuY6Qmf5J9hOhyj0rWVmS', 'USD'),
  ('stopped61', '$2y$12$xhWI6aSy3FvO9D7yDdbAdeUrEfeRgbv1ZYmatq2V2M5o.reuH4PC2', 'USD');

INSERT INTO transactions (user_id, transaction_date, merchant, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'trend61'),   DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Wegmans',   'Groceries',      150.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'trend61'),   DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01'), 'Wegmans',   'Groceries',      120.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'trend61'),   DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Chipotle',  'Dining',          80.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'trend61'),   DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01'), 'Chipotle',  'Dining',         100.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'trend61'),   DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'NFTA',      'Transportation',  50.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'trend61'),   DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01'), 'NFTA',      'Transportation',  50.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'new61'),     DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'AMC',       'Entertainment',   40.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'stopped61'), DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01'), 'Target',    'Shopping',        60.00, 'manual', 'USD');

-- ===========================================================================
-- User story #116 (monthly statement PDF; tasks #249, #248) acceptance test accounts.
-- Password for both: Slushie2026! (same bcrypt hash as the accounts above).
-- Safe to re-run: these accounts are deleted (their transactions and budgets go
-- with them, ON DELETE CASCADE) and recreated.
--   statement116  this month: Wegmans 150.00 (Groceries), Chipotle 40.00 (Eating out),
--                 Paycheck 2,000.00 (Income, left out of the statement);
--                 last month: Tops 90.00 (Groceries); budgets Groceries 200, Eating out 100
--   empty116      no transactions and no budgets
-- ===========================================================================

DELETE FROM users WHERE username IN ('statement116', 'empty116');

INSERT INTO users (username, password, currency) VALUES
  ('statement116', '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD'),
  ('empty116',     '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD');

INSERT INTO transactions (user_id, transaction_date, merchant, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'statement116'), DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Wegmans',  'Groceries',  150.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'statement116'), DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Chipotle', 'Eating out',  40.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'statement116'), DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Paycheck', 'Income',    2000.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'statement116'), DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-12'), 'Tops', 'Groceries', 90.00, 'manual', 'USD');

INSERT INTO budgets (user_id, category, amount, currency) VALUES
  ((SELECT id FROM users WHERE username = 'statement116'), 'Groceries',  200.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'statement116'), 'Eating out', 100.00, 'USD');

-- ===========================================================================
-- User story #81 (wish list; tasks #262, #261) acceptance test accounts.
-- Password for both: Slushie2026! (same bcrypt hash as the accounts above).
-- Safe to re-run: these accounts are deleted (their wish list items go with them,
-- ON DELETE CASCADE) and recreated.
--   wish81       one item: Nike shoes, 120.00, added 2026-10-01
--   wishempty81  empty wish list
-- ===========================================================================

DELETE FROM users WHERE username IN ('wish81', 'wishempty81');

INSERT INTO users (username, password, currency) VALUES
  ('wish81',      '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD'),
  ('wishempty81', '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD');

INSERT INTO wishlist_items (user_id, name, price, currency, added_at) VALUES
  ((SELECT id FROM users WHERE username = 'wish81'), 'Nike shoes', 120.00, 'USD', '2026-10-01');

-- ===========================================================================
-- Task #290 (edit a wish list item; user story #287) test account.
-- Password: Slushie2026! (same bcrypt hash as the accounts above).
-- Safe to re-run: the account is deleted (its items go with it) and recreated,
-- which also puts back any item a test edited.
--   wishedit289  AirPods 249.00 (added 2026-11-01), Winter coat 129.50 (added 2026-10-15)
-- ===========================================================================

DELETE FROM users WHERE username = 'wishedit289';

INSERT INTO users (username, password, currency) VALUES
  ('wishedit289', '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD');

INSERT INTO wishlist_items (user_id, name, price, currency, added_at) VALUES
  ((SELECT id FROM users WHERE username = 'wishedit289'), 'AirPods',     249.00, 'USD', '2026-11-01'),
  ((SELECT id FROM users WHERE username = 'wishedit289'), 'Winter coat', 129.50, 'USD', '2026-10-15');

-- ===========================================================================
-- User story #284 (landing page; tasks #285, #286) acceptance test account.
-- Password: TeamSlushie!
-- Safe to re-run: the account is deleted and recreated, so it is never duplicated.
--   landing284  logs in to check the landing page still shows when logged in
-- ===========================================================================

DELETE FROM users WHERE username = 'landing284';

INSERT INTO users (username, password, currency) VALUES
  ('landing284', '$2y$12$/87FGW60NkYdrYa1aIiJbehmJZeq3aOcQ9tZIi6ZMkhnFue9LQ4UK', 'USD');

-- ===========================================================================
-- User story #77 (no-spend streak) backend task test accounts.
-- Password for all: TeamSlushie!
-- Dates are relative to CURDATE(), so the streaks hold on any day the seed runs.
-- Safe to re-run: the accounts are deleted (their transactions and
-- preferences go with them through ON DELETE CASCADE) and recreated.
--   streak77     Eating out 3 days ago, Groceries today           -> 3 days
--   melt77       Eating out 3 days ago, Shopping today            -> 0 days, broken today
--   fresh77      no transactions                                  -> 0 days, none yet
--   essential77  only Groceries, Housing and bills and Income     -> 0 days, none yet
--   edge77       future Shopping, a refund, a card payment, and
--                Eating out 5 days ago                            -> 5 days
--   custom77     Eating out saved as essential; Eating out
--                yesterday, Shopping 6 days ago                   -> 6 days
-- ===========================================================================

DELETE FROM users WHERE username IN ('streak77', 'melt77', 'fresh77', 'essential77', 'edge77', 'custom77');

INSERT INTO users (username, password, currency) VALUES
  ('streak77',    '$2y$12$/87FGW60NkYdrYa1aIiJbehmJZeq3aOcQ9tZIi6ZMkhnFue9LQ4UK', 'USD'),
  ('melt77',      '$2y$12$/87FGW60NkYdrYa1aIiJbehmJZeq3aOcQ9tZIi6ZMkhnFue9LQ4UK', 'USD'),
  ('fresh77',     '$2y$12$/87FGW60NkYdrYa1aIiJbehmJZeq3aOcQ9tZIi6ZMkhnFue9LQ4UK', 'USD'),
  ('essential77', '$2y$12$/87FGW60NkYdrYa1aIiJbehmJZeq3aOcQ9tZIi6ZMkhnFue9LQ4UK', 'USD'),
  ('edge77',      '$2y$12$/87FGW60NkYdrYa1aIiJbehmJZeq3aOcQ9tZIi6ZMkhnFue9LQ4UK', 'USD'),
  ('custom77',    '$2y$12$/87FGW60NkYdrYa1aIiJbehmJZeq3aOcQ9tZIi6ZMkhnFue9LQ4UK', 'USD');

INSERT INTO transactions (user_id, transaction_date, merchant, bank_category, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'streak77'),    CURDATE() - INTERVAL 3 DAY, 'Chipotle',          NULL,             'Eating out',         12.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'streak77'),    CURDATE(),                  'Wegmans',           NULL,             'Groceries',          40.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'melt77'),      CURDATE() - INTERVAL 3 DAY, 'Chipotle',          NULL,             'Eating out',         12.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'melt77'),      CURDATE(),                  'Target',            NULL,             'Shopping',           20.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'essential77'), CURDATE() - INTERVAL 1 DAY, 'Wegmans',           NULL,             'Groceries',          30.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'essential77'), CURDATE() - INTERVAL 2 DAY, 'Rent',              NULL,             'Housing and bills', 900.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'essential77'), CURDATE() - INTERVAL 1 DAY, 'Paycheck',          NULL,             'Income',           1000.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'edge77'),      CURDATE() + INTERVAL 2 DAY, 'Target',            NULL,             'Shopping',           50.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'edge77'),      CURDATE() - INTERVAL 1 DAY, 'Amazon refund',     NULL,             'Shopping',          -20.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'edge77'),      CURDATE() - INTERVAL 1 DAY, 'Credit card payment', 'Payment/Credit', 'Shopping',         300.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'edge77'),      CURDATE() - INTERVAL 5 DAY, 'Chipotle',          NULL,             'Eating out',          9.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'custom77'),    CURDATE() - INTERVAL 1 DAY, 'Chipotle',          NULL,             'Eating out',          9.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'custom77'),    CURDATE() - INTERVAL 6 DAY, 'Target',            NULL,             'Shopping',            9.00, 'manual', 'USD');

INSERT INTO spending_perspective_preferences (user_id, essential_categories) VALUES
  ((SELECT id FROM users WHERE username = 'custom77'), '["Eating out"]');

-- ===========================================================================
-- #52 Peer Benchmark (task #325). Password for both: Slushie2026!
--   benchCred  income range 50000-70000. This month: Eating out 5000.00,
--              Groceries 1.00, Transport 870.00, plus a paycheck (Income).
--              Last month: Best Buy Shopping 900.00 (must not count).
--   EmptyCred  income range 50000-70000, no transactions.
-- ===========================================================================

DELETE FROM users WHERE username IN ('benchCred', 'EmptyCred');

INSERT INTO users (username, password, currency, income_range) VALUES
  ('benchCred', '$2y$12$a2Xo7Sruz.H8IVulqkytsedJRY..0rHRHa8UIanD1EMtklzoaXSy.', 'USD', '50000-70000'),
  ('EmptyCred', '$2y$12$a2Xo7Sruz.H8IVulqkytsedJRY..0rHRHa8UIanD1EMtklzoaXSy.', 'USD', '50000-70000');

INSERT INTO transactions (user_id, transaction_date, merchant, bank_category, category, amount, source, currency) VALUES
  ((SELECT id FROM users WHERE username = 'benchCred'), DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Nobu',     NULL, 'Eating out', 5000.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'benchCred'), DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Wegmans',  NULL, 'Groceries',     1.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'benchCred'), DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Shell',    NULL, 'Transport',   870.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'benchCred'), DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Paycheck', NULL, 'Income',     4000.00, 'manual', 'USD'),
  ((SELECT id FROM users WHERE username = 'benchCred'), CURDATE() - INTERVAL 1 MONTH,      'Best Buy', NULL, 'Shopping',    900.00, 'manual', 'USD');

-- ===========================================================================
-- User story #350 (Ho Ho Ho Christmas theme; tasks #352, #353) acceptance test account.
-- Password: Slushie2026!
-- Safe to re-run: the account is deleted and recreated, so it is never duplicated.
--   christmasCred  starts on the default slushie theme so the tests can pick Christmas
-- ===========================================================================

DELETE FROM users WHERE username = 'christmasCred';

INSERT INTO users (username, password, currency, theme) VALUES
  ('christmasCred', '$2y$12$33NtPiRLNpfpUp2sctm9C.SVt64lVJPFsaA22OYW9nTZiyYDQpfOy', 'USD', 'slushie');
