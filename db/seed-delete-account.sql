-- Slushie dev seed: Account deletion test accounts and fixtures.
-- Provisions accounts for:
--   User 1: test348@slushie.com  | Password: secretpassword (at least 1 account, 1 goal, 1 transaction)
--   User 2: other348@slushie.com | Password: secretpassword (accounts and goals that must remain untouched)
--   User 3: new348@slushie.com   | Password: secretpassword (clean account: 0 accounts, 0 goals)
--
-- Safe to re-run: deletes these accounts first, cascading to owned financial records.

DELETE FROM users WHERE username IN (
  'test348@slushie.com',
  'other348@slushie.com',
  'new348@slushie.com'
);

INSERT INTO users (username, password, currency, theme, income_range, display_username) VALUES
  ('test348@slushie.com',  '$2y$10$/c5cAtwsj9DEzCI3DMRbMOW8ZpyfOMy8.Moe1/Y/uFXm6t3VHWNBu', 'USD', 'slushie', NULL, NULL),
  ('other348@slushie.com', '$2y$10$/c5cAtwsj9DEzCI3DMRbMOW8ZpyfOMy8.Moe1/Y/uFXm6t3VHWNBu', 'USD', 'slushie', NULL, NULL),
  ('new348@slushie.com',   '$2y$10$/c5cAtwsj9DEzCI3DMRbMOW8ZpyfOMy8.Moe1/Y/uFXm6t3VHWNBu', 'USD', 'slushie', NULL, NULL);

-- Accounts for User 1 (test348@slushie.com): 2 accounts
INSERT INTO accounts (user_id, name, type, balance)
SELECT u.id, a.name, a.type, a.balance
FROM users u
JOIN (
  SELECT 'Everyday Checking' AS name, 'bank' AS type, 2500.00 AS balance
  UNION ALL SELECT 'High-Yield Savings', 'bank', 4000.00
) a
WHERE u.username = 'test348@slushie.com';

-- Goals for User 1 (test348@slushie.com): 1 goal
INSERT INTO goals (user_id, name, term, target_amount, currency)
SELECT u.id, 'Emergency Fund', 'long', 5000.00, 'USD'
FROM users u
WHERE u.username = 'test348@slushie.com';

-- Goal contributions for User 1 (test348@slushie.com)
INSERT INTO goal_contributions (goal_id, amount, currency, contributed_on)
SELECT g.id, 500.00, 'USD', CURDATE()
FROM goals g
JOIN users u ON u.id = g.user_id
WHERE u.username = 'test348@slushie.com' AND g.name = 'Emergency Fund';

-- Transactions for User 1 (test348@slushie.com): 1 transaction
INSERT INTO transactions (user_id, transaction_date, merchant, category, amount, currency, source)
SELECT u.id, CURDATE(), 'Corner Market', 'Groceries', 42.50, 'USD', 'manual'
FROM users u
WHERE u.username = 'test348@slushie.com';

-- Accounts for User 2 (other348@slushie.com): 1 account
INSERT INTO accounts (user_id, name, type, balance)
SELECT u.id, 'Everyday Checking', 'bank', 1800.00
FROM users u
WHERE u.username = 'other348@slushie.com';

-- Goals for User 2 (other348@slushie.com): 1 goal
INSERT INTO goals (user_id, name, term, target_amount, currency)
SELECT u.id, 'Starter Savings', 'short', 1000.00, 'USD'
FROM users u
WHERE u.username = 'other348@slushie.com';
