-- Slushie dev seed: Goals page test accounts and goals (card #194).
-- Run AFTER schema.sql (it needs the goals tables). Safe to re-run: it deletes
-- these two accounts first (their goals go with them), so re-running also
-- resets every goal back to its starting term.
-- Password for both accounts: tester
--
-- Usernames are stored lowercase because login lowercases whatever is typed,
-- so typing "goalterm1U" on the login page signs in as goalterm1u.
-- Signup requires 8+ characters, so these accounts must be seeded here.
--
-- Dates are relative to today, so "Saved This Month" always has data.

SET @m0 = DATE_FORMAT(CURDATE(), '%Y-%m-01');

DELETE FROM users WHERE username IN ('goalterm1', 'goalterm1u');

INSERT INTO users (username, password, currency) VALUES
  ('goalterm1',  '$2y$12$GgZf8fCdcAww4rkW1HpwjO8rJGFqNnQo/zVPHi5CKbts7H5iVaRGi', 'USD'),
  ('goalterm1u', '$2y$12$GgZf8fCdcAww4rkW1HpwjO8rJGFqNnQo/zVPHi5CKbts7H5iVaRGi', 'USD');

-- Both accounts get the same five goals.
INSERT INTO goals (user_id, name, term, target_amount, completed_on, currency)
SELECT u.id, g.name, g.term, g.target_amount, g.completed_on, 'USD'
FROM users u
JOIN (
  SELECT 'Japan Trip'       AS name, 'short' AS term, 2000.00 AS target_amount, NULL AS completed_on
  UNION ALL SELECT 'Emergency Fund',   'long',  5000.00, NULL
  UNION ALL SELECT 'New Laptop',       'short', 1200.00, NULL
  UNION ALL SELECT 'Car Down Payment', 'long',  8000.00, NULL
  UNION ALL SELECT 'Concert Tickets',  'short', 180.00,  DATE_ADD(DATE_SUB(@m0, INTERVAL 1 MONTH), INTERVAL 19 DAY)
) g
WHERE u.username IN ('goalterm1', 'goalterm1u');

-- Saved so far: Japan Trip 1,200 / Emergency Fund 3,400 / New Laptop 450 /
-- Car Down Payment 2,500 / Concert Tickets 180. Saved this month: 350.
INSERT INTO goal_contributions (goal_id, amount, contributed_on, currency)
SELECT g.id, c.amount, c.contributed_on, 'USD'
FROM goals g
JOIN users u ON u.id = g.user_id
JOIN (
  SELECT 'Japan Trip' AS name, 400.00 AS amount, DATE_SUB(@m0, INTERVAL 2 MONTH) AS contributed_on
  UNION ALL SELECT 'Japan Trip',       600.00,  DATE_SUB(@m0, INTERVAL 1 MONTH)
  UNION ALL SELECT 'Japan Trip',       200.00,  @m0
  UNION ALL SELECT 'Emergency Fund',   1500.00, DATE_SUB(@m0, INTERVAL 3 MONTH)
  UNION ALL SELECT 'Emergency Fund',   1000.00, DATE_SUB(@m0, INTERVAL 2 MONTH)
  UNION ALL SELECT 'Emergency Fund',   900.00,  DATE_SUB(@m0, INTERVAL 1 MONTH)
  UNION ALL SELECT 'New Laptop',       300.00,  DATE_SUB(@m0, INTERVAL 1 MONTH)
  UNION ALL SELECT 'New Laptop',       150.00,  @m0
  UNION ALL SELECT 'Car Down Payment', 1000.00, DATE_SUB(@m0, INTERVAL 3 MONTH)
  UNION ALL SELECT 'Car Down Payment', 1000.00, DATE_SUB(@m0, INTERVAL 2 MONTH)
  UNION ALL SELECT 'Car Down Payment', 500.00,  DATE_SUB(@m0, INTERVAL 1 MONTH)
  UNION ALL SELECT 'Concert Tickets',  100.00,  DATE_SUB(@m0, INTERVAL 2 MONTH)
  UNION ALL SELECT 'Concert Tickets',  80.00,   DATE_SUB(@m0, INTERVAL 1 MONTH)
) c ON c.name = g.name
WHERE u.username IN ('goalterm1', 'goalterm1u');
