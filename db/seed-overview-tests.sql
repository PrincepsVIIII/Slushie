-- Recreates only the three dedicated Overview test accounts.
-- Uses the existing team schema. Exact password for all three accounts: Slushie2026!
-- Capital S, no spaces, with the final exclamation mark.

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

-- Keep Overview figures valid in the database's current month.
SET @month_start = CAST(DATE_FORMAT(CURDATE(), '%Y-%m-01') AS DATE);

UPDATE transactions t
JOIN users u ON u.id = t.user_id
SET t.transaction_date = @month_start,
    t.posted_date = DATE_ADD(@month_start, INTERVAL 1 DAY)
WHERE u.username IN ('overviewdev', 'edgesdev')
  AND t.transaction_date BETWEEN '2026-10-01' AND '2026-10-31';

UPDATE transactions t
JOIN users u ON u.id = t.user_id
SET t.transaction_date = DATE_SUB(@month_start, INTERVAL 1 DAY),
    t.posted_date = @month_start
WHERE u.username = 'edgesdev'
  AND t.transaction_date = '2026-08-28'
  AND t.description = 'WEGMANS #0342'
  AND t.amount = 500.00;

UPDATE transactions t
JOIN users u ON u.id = t.user_id
SET t.transaction_date = DATE_ADD(LAST_DAY(@month_start), INTERVAL 1 DAY),
    t.posted_date = DATE_ADD(LAST_DAY(@month_start), INTERVAL 2 DAY)
WHERE u.username = 'edgesdev'
  AND t.description = 'FUTURE DATED CHARGE';

-- Expected: edgesdev 34 rows / 2632.71 current-month spending;
-- overviewdev 20 rows / 1284.00; emptydev 0 rows / 0.00.
SELECT u.username,
       COUNT(t.id) AS transaction_count,
       COALESCE(SUM(CASE
         WHEN MONTH(t.transaction_date) = MONTH(CURDATE())
          AND YEAR(t.transaction_date) = YEAR(CURDATE())
          AND (t.bank_category IS NULL OR t.bank_category <> 'Payment/Credit')
          AND LOWER(TRIM(t.category)) <> 'income'
         THEN t.amount ELSE 0 END), 0.00) AS spent_this_month
FROM users u
LEFT JOIN transactions t ON t.user_id = u.id
WHERE u.username IN ('overviewdev', 'edgesdev', 'emptydev')
GROUP BY u.id, u.username
ORDER BY u.username;
