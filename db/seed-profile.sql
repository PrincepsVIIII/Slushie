-- Slushie dev seed: Profile account information test accounts and fixtures.
-- Provisions accounts for:
--   User 1: test341@slushie.com        | Password: secretpassword (accountCount >= 1, goalCount >= 1)
--   User 2: other341                   | Password: secretpassword (non-email username, distinct counts)
--   User 3: first.last+341@slushie.com | Password: secretpassword
--   User 4: @edge341.com               | Password: secretpassword (edge case derivation)
--   User 5: new341@slushie.com         | Password: secretpassword (0 accounts, 0 goals, incomeRange null, no pfp, defaults)
--
-- Safe to re-run: deletes these accounts first, cascading to accounts, goals, and profile_pictures.

DELETE FROM users WHERE username IN (
  'test341@slushie.com',
  'other341',
  'first.last+341@slushie.com',
  '@edge341.com',
  'new341@slushie.com'
);

INSERT INTO users (username, password, currency, theme, income_range, display_username) VALUES
  ('test341@slushie.com',        '$2y$12$KQfzg0EIzyVaWslfdXJIHeYG33YhStkP15k.RwrFPq4lWQND7q4UC', 'USD', 'slushie', NULL, NULL),
  ('other341',                   '$2y$12$KQfzg0EIzyVaWslfdXJIHeYG33YhStkP15k.RwrFPq4lWQND7q4UC', 'USD', 'slushie', NULL, NULL),
  ('first.last+341@slushie.com', '$2y$12$KQfzg0EIzyVaWslfdXJIHeYG33YhStkP15k.RwrFPq4lWQND7q4UC', 'USD', 'slushie', NULL, NULL),
  ('@edge341.com',               '$2y$12$KQfzg0EIzyVaWslfdXJIHeYG33YhStkP15k.RwrFPq4lWQND7q4UC', 'USD', 'slushie', NULL, NULL),
  ('new341@slushie.com',         '$2y$12$KQfzg0EIzyVaWslfdXJIHeYG33YhStkP15k.RwrFPq4lWQND7q4UC', 'USD', 'slushie', NULL, NULL);

-- Accounts for User 1 (test341@slushie.com): 2 accounts
INSERT INTO accounts (user_id, name, type, balance)
SELECT u.id, a.name, a.type, a.balance
FROM users u
JOIN (
  SELECT 'Everyday Checking' AS name, 'bank' AS type, 3500.00 AS balance
  UNION ALL SELECT 'High-Yield Savings', 'bank', 5000.00
) a
WHERE u.username = 'test341@slushie.com';

-- Goals for User 1 (test341@slushie.com): 2 goals
INSERT INTO goals (user_id, name, term, target_amount, currency)
SELECT u.id, g.name, g.term, g.target_amount, 'USD'
FROM users u
JOIN (
  SELECT 'Vacation Trip' AS name, 'short' AS term, 2000.00 AS target_amount
  UNION ALL SELECT 'Emergency Fund', 'long', 10000.00
) g
WHERE u.username = 'test341@slushie.com';

-- Accounts for User 2 (other341): 1 account (distinct from User 1 and User 5)
INSERT INTO accounts (user_id, name, type, balance)
SELECT u.id, a.name, a.type, a.balance
FROM users u
JOIN (
  SELECT 'Everyday Checking' AS name, 'bank' AS type, 1200.00 AS balance
) a
WHERE u.username = 'other341';

-- Goals for User 2 (other341): 1 goal (distinct from User 1 and User 5)
INSERT INTO goals (user_id, name, term, target_amount, currency)
SELECT u.id, g.name, g.term, g.target_amount, 'USD'
FROM users u
JOIN (
  SELECT 'Starter Savings' AS name, 'short' AS term, 1000.00 AS target_amount
) g
WHERE u.username = 'other341';
