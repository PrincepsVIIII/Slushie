-- Slushie dev seed: Rent budget recommendation test accounts (card #318, user story #74).
-- Run AFTER schema.sql. Safe to re-run: it deletes these test accounts first
-- (their transactions, accounts, goals and contributions go with them).
-- Passwords:
--   rent74 / Rent74Pass!        ess74 / Ess74Pass!        goal74 / Goal74Pass!
--   debt74 / Debt74Pass!        lowdebt74 / LowDebt74Pass!
--   over74 / Over74Pass!        noinc74 / NoInc74Pass!
--
-- Every month's rows are on day 10 of each of the last 3 full months, so the
-- rent budget (last 3 full months, this month left out) always sees all three.
-- Expected GET api/rent_budget.php results:
--   rent74    thirty_percent 900.00 (Housing and bills is not an "other essential")
--   ess74     fifty_percent  200.00
--   goal74    goals          300.00 (the completed goal does not count)
--   debt74    rent74's result plus the high-interest debt note
--   lowdebt74 exactly rent74's result (4.50% is not high interest)
--   over74    over_budget    0.00
--   noinc74   need_income

DELETE FROM users WHERE username IN ('rent74', 'ess74', 'goal74', 'debt74', 'lowdebt74', 'over74', 'noinc74');

INSERT INTO users (username, password, currency) VALUES
  ('rent74',    '$2y$12$/WwQkwsjVLBI8Ko8G1..FuNfAQ2xC7O67UgTII07bijrH1mYCWk3q', 'USD'),
  ('ess74',     '$2y$12$80t7i4PdD.UPe2WzB0aE8e4cW4ive0chnv5OORjGBsqv0bnElToJK', 'USD'),
  ('goal74',    '$2y$12$ZUief4dMlw0jJwRSFdZgDe8BAaHcfIvmSPDMwZHGOkEodcmz6EErq', 'USD'),
  ('debt74',    '$2y$12$.AvYaK2vLXLSZgu2cLlfVON.oNt3F85Thpej9x98usjALPLwVXW5K', 'USD'),
  ('lowdebt74', '$2y$12$FCBdMXIKZ4C6ZuEIjTbPy.cvXLec4XuD/QL5WytXoykD5kUjlKkNy', 'USD'),
  ('over74',    '$2y$12$5A.3Sd0XnQinwcV8mVeuTe2D2nnMF/tDcFxivi5Exm0KuMmXwvKR.', 'USD'),
  ('noinc74',   '$2y$12$WH6/EhvOCJ3kLBHpr1qZneRvtjMgiBVk/Emm.KGlHM0Z2K0GmSfQK', 'USD');

-- The same rows in each of the last 3 full months (m.n = months ago).
INSERT INTO transactions (user_id, transaction_date, merchant, category, amount, currency, source)
SELECT u.id, DATE_FORMAT(CURDATE() - INTERVAL m.n MONTH, '%Y-%m-10'), t.merchant, t.category, t.amount, 'USD', 'manual'
FROM users u
JOIN (
  SELECT 'rent74' AS username, 'Paycheck' AS merchant, 'Income' AS category, 3000.00 AS amount
  UNION ALL SELECT 'rent74',    'Wegmans',  'Groceries',         400.00
  UNION ALL SELECT 'rent74',    'Rent',     'Housing and bills', 1200.00
  UNION ALL SELECT 'debt74',    'Paycheck', 'Income',            3000.00
  UNION ALL SELECT 'debt74',    'Wegmans',  'Groceries',         400.00
  UNION ALL SELECT 'debt74',    'Rent',     'Housing and bills', 1200.00
  UNION ALL SELECT 'lowdebt74', 'Paycheck', 'Income',            3000.00
  UNION ALL SELECT 'lowdebt74', 'Wegmans',  'Groceries',         400.00
  UNION ALL SELECT 'lowdebt74', 'Rent',     'Housing and bills', 1200.00
  UNION ALL SELECT 'ess74',     'Paycheck', 'Income',            2000.00
  UNION ALL SELECT 'ess74',     'Wegmans',  'Groceries',         800.00
  UNION ALL SELECT 'goal74',    'Paycheck', 'Income',            2000.00
  UNION ALL SELECT 'goal74',    'Wegmans',  'Groceries',         300.00
  UNION ALL SELECT 'over74',    'Paycheck', 'Income',            1000.00
  UNION ALL SELECT 'over74',    'Wegmans',  'Groceries',         1200.00
  UNION ALL SELECT 'noinc74',   'Wegmans',  'Groceries',         300.00
) t ON t.username = u.username
CROSS JOIN (
  SELECT 1 AS n UNION ALL SELECT 2 UNION ALL SELECT 3
) m;

-- Only debt74 (24.99%, high interest) and lowdebt74 (4.50%, not high interest) have debt accounts.
INSERT INTO accounts (user_id, name, type, balance, interest_rate, credit_limit)
SELECT u.id, a.name, a.type, a.balance, a.interest_rate, a.credit_limit
FROM users u
JOIN (
  SELECT 'debt74' AS username, 'Visa Card' AS name, 'creditCard' AS type, 1500.00 AS balance, 24.99 AS interest_rate, 5000.00 AS credit_limit
  UNION ALL SELECT 'lowdebt74', 'Student Loan', 'loan', 8000.00, 4.50, NULL
) a ON a.username = u.username;

-- One active goal each for rent74, debt74 and lowdebt74 (100.00 a month); goal74 has an
-- active goal (1400.00 a month) and a completed one (500.00 a month, fully saved).
INSERT INTO goals (user_id, name, term, target_amount, currency, completed_on, monthly_contribution, monthly_currency)
SELECT u.id, g.name, 'short', g.target_amount, 'USD', g.completed_on, g.monthly_contribution, 'USD'
FROM users u
JOIN (
  SELECT 'rent74' AS username, 'Laptop' AS name, 1000.00 AS target_amount, NULL AS completed_on, 100.00 AS monthly_contribution
  UNION ALL SELECT 'debt74',    'Laptop',     1000.00,  NULL, 100.00
  UNION ALL SELECT 'lowdebt74', 'Laptop',     1000.00,  NULL, 100.00
  UNION ALL SELECT 'goal74',    'House fund', 20000.00, NULL, 1400.00
  UNION ALL SELECT 'goal74',    'Old trip',   500.00,   DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-10'), 500.00
) g ON g.username = u.username;

-- Old trip is saved in full, so it is completed.
INSERT INTO goal_contributions (goal_id, amount, contributed_on, currency)
SELECT g.id, 500.00, DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-10'), 'USD'
FROM goals g
JOIN users u ON u.id = g.user_id
WHERE u.username = 'goal74' AND g.name = 'Old trip';
