-- Test data for the My Transactions page (stories #96 and #97, cards #218, #219).
-- Uses its own account, txdev / secretpassword, so bob's search data (#203) is untouched.
-- Safe to re-run: it resets txdev's transactions to these four rows.
-- Run on aptitude in phpMyAdmin (SQL tab) or locally: mysql -u root slushiedev < db/seed-transactions-edit.sql

INSERT IGNORE INTO users (username, password) VALUES
  ('txdev', '$2y$12$YvYIEbJcepwggQnGRcmJQ.CZC29bz1prW3QutuqVmDqSDNE2Ek2U2');

DELETE FROM transactions WHERE user_id = (SELECT id FROM users WHERE username = 'txdev');

INSERT INTO transactions (user_id, transaction_date, merchant, description, category, amount, currency, source) VALUES
  ((SELECT id FROM users WHERE username = 'txdev'), '2026-09-12', 'Amazon', 'School Supplies', 'Shopping', 150.00,  'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'txdev'), '2026-09-11', 'Amazon', NULL,              'Shopping', 12.00,   'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'txdev'), '2026-09-10', 'UB',     'Fall eBill',      'Bills',    4000.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'txdev'), '2026-09-08', 'Amazon', 'Prime Student',   'Shopping', 8.00,    'USD', 'imported');
