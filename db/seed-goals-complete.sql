-- Slushie dev seed: Mark goal as completed test account (cards #311 and #312).
-- Run AFTER schema.sql (it needs the goals tables). Safe to re-run: it deletes
-- this test account first (its goals and their contributions go with it), so
-- re-running also puts every goal back to not manually completed.
-- Password for goals121: Goals121Pass!
--
-- Each goal's saved amount is one goal_contributions row. Concert tickets has
-- already reached its target, so it is completed with a fixed date.

DELETE FROM users WHERE username = 'goals121';

INSERT INTO users (username, password, currency) VALUES
  ('goals121', '$2y$12$7.5NlUMbI7OD4xkLQjnr6O7uNrhXYsWPRdA.vFmsTLKzKxsDjQrsa', 'USD');

INSERT INTO goals (user_id, name, term, target_amount, completed_on, currency)
SELECT u.id, g.name, 'short', g.target_amount, g.completed_on, 'USD'
FROM users u
JOIN (
  SELECT 'Japan trip'      AS name, 2000.00 AS target_amount, NULL AS completed_on
  UNION ALL SELECT 'Emergency fund',  1000.00, NULL
  UNION ALL SELECT 'Concert tickets', 300.00,  '2026-10-20'
) g
WHERE u.username = 'goals121';

-- Saved so far: Japan trip 1,800 / Emergency fund 500 / Concert tickets 300.
INSERT INTO goal_contributions (goal_id, amount, contributed_on, currency)
SELECT g.id, c.amount, c.contributed_on, 'USD'
FROM goals g
JOIN users u ON u.id = g.user_id
JOIN (
  SELECT 'Japan trip' AS name, 1800.00 AS amount, '2026-10-01' AS contributed_on
  UNION ALL SELECT 'Emergency fund',  500.00, '2026-10-05'
  UNION ALL SELECT 'Concert tickets', 300.00, '2026-10-20'
) c ON c.name = g.name
WHERE u.username = 'goals121';
