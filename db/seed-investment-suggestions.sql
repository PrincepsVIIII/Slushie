-- Slushie dev seed: Investment suggestions test accounts and fixtures.
-- Provisions accounts for:
--   User 1: test100@slushie.com  | Password: secretpassword (surplus funds > $5,000, emergency fund completed, long-term retirement goal)
--   User 2: other100@slushie.com | Password: secretpassword (funds $1,200, incomplete emergency fund: target $5,000 with $800 saved)
--   User 3: new100@slushie.com   | Password: secretpassword (no accounts, no goals)
--
-- Safe to re-run: deletes these accounts first, cascading to accounts, goals, and contributions.

DELETE FROM users WHERE username IN ('test100@slushie.com', 'other100@slushie.com', 'new100@slushie.com');

INSERT INTO users (username, password, currency) VALUES
  ('test100@slushie.com',  '$2y$12$KQfzg0EIzyVaWslfdXJIHeYG33YhStkP15k.RwrFPq4lWQND7q4UC', 'USD'),
  ('other100@slushie.com', '$2y$12$KQfzg0EIzyVaWslfdXJIHeYG33YhStkP15k.RwrFPq4lWQND7q4UC', 'USD'),
  ('new100@slushie.com',   '$2y$12$KQfzg0EIzyVaWslfdXJIHeYG33YhStkP15k.RwrFPq4lWQND7q4UC', 'USD');

-- Accounts for User 1 (test100@slushie.com): Checking & Savings totaling $8,500.00
INSERT INTO accounts (user_id, name, type, balance)
SELECT u.id, a.name, a.type, a.balance
FROM users u
JOIN (
  SELECT 'Everyday Checking' AS name, 'bank' AS type, 5000.00 AS balance
  UNION ALL SELECT 'High-Yield Savings', 'bank', 3500.00
) a
WHERE u.username = 'test100@slushie.com';

-- Accounts for User 2 (other100@slushie.com): Checking totaling $1,200.00
INSERT INTO accounts (user_id, name, type, balance)
SELECT u.id, a.name, a.type, a.balance
FROM users u
JOIN (
  SELECT 'Everyday Checking' AS name, 'bank' AS type, 1200.00 AS balance
) a
WHERE u.username = 'other100@slushie.com';

-- Goals for User 1 (test100@slushie.com): Completed Emergency Fund + Long-term Retirement
INSERT INTO goals (user_id, name, term, target_amount, currency, completed_on, target_date, is_essential)
SELECT u.id, g.name, g.term, g.target_amount, 'USD', g.completed_on, g.target_date, g.is_essential
FROM users u
JOIN (
  SELECT 'Emergency Fund' AS name, 'short' AS term, 5000.00 AS target_amount, CURDATE() AS completed_on, NULL AS target_date, 1 AS is_essential
  UNION ALL SELECT 'Retirement', 'long', 100000.00, NULL, DATE_ADD(CURDATE(), INTERVAL 10 YEAR), 0
) g
WHERE u.username = 'test100@slushie.com';

-- Goal contributions for User 1
INSERT INTO goal_contributions (goal_id, amount, currency, contributed_on)
SELECT g.id, c.amount, 'USD', CURDATE()
FROM goals g
JOIN users u ON u.id = g.user_id
JOIN (
  SELECT 'Emergency Fund' AS name, 5000.00 AS amount
  UNION ALL SELECT 'Retirement', 15000.00
) c ON c.name = g.name
WHERE u.username = 'test100@slushie.com';

-- Goals for User 2 (other100@slushie.com): Incomplete Emergency Fund ($800 saved of $5,000 target)
INSERT INTO goals (user_id, name, term, target_amount, currency, completed_on, target_date, is_essential)
SELECT u.id, 'Emergency Fund', 'short', 5000.00, 'USD', NULL, NULL, 1
FROM users u
WHERE u.username = 'other100@slushie.com';

-- Goal contributions for User 2
INSERT INTO goal_contributions (goal_id, amount, currency, contributed_on)
SELECT g.id, 800.00, 'USD', CURDATE()
FROM goals g
JOIN users u ON u.id = g.user_id
WHERE u.username = 'other100@slushie.com' AND g.name = 'Emergency Fund';
