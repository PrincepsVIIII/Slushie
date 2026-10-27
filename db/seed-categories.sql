-- Test data for changing a transaction's category (card #264, backend).
-- Uses its own accounts, catdev and catdev2, both with password secretpassword, so other test data is untouched.
-- Safe to re-run: it resets both accounts' transactions to these rows.
-- Run on aptitude in phpMyAdmin (SQL tab) or locally: mysql -u root slushiedev < db/seed-categories.sql

INSERT IGNORE INTO users (username, password) VALUES
  ('catdev',  '$2y$12$YvYIEbJcepwggQnGRcmJQ.CZC29bz1prW3QutuqVmDqSDNE2Ek2U2'),
  ('catdev2', '$2y$12$YvYIEbJcepwggQnGRcmJQ.CZC29bz1prW3QutuqVmDqSDNE2Ek2U2');

DELETE FROM transactions WHERE user_id IN (SELECT id FROM users WHERE username IN ('catdev', 'catdev2'));
DELETE FROM budgets WHERE user_id IN (SELECT id FROM users WHERE username IN ('catdev', 'catdev2'));

-- Dates are in the current month so the spending trends check has something to count
INSERT INTO transactions (user_id, transaction_date, merchant, description, category, amount, currency, source) VALUES
  ((SELECT id FROM users WHERE username = 'catdev'),  DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Amazon',    'School Supplies', 'Shopping',   150.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'catdev'),  DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Amazon',    NULL,              'Shopping',    12.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'catdev'),  DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Amazon',    'Prime Student',   'Shopping',     8.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'catdev'),  DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Starbucks', NULL,              'Eating out',   6.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'catdev'),  DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'AMAZON',    NULL,              'Shopping',     5.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'catdev'),  DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Shell',     NULL,              'Transport',   40.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'catdev'),  DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-10'), 'Shell', NULL, 'Transport', 300.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'catdev'),  DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Acme Payroll', NULL,         'Income',    2000.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'catdev2'), DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Amazon',    NULL,              'Shopping',    25.00, 'USD', 'imported');

-- Budgets for catdev: Shopping and Gifts, so the budgets check can see spending move between them
INSERT INTO budgets (user_id, category, amount, currency) VALUES
  ((SELECT id FROM users WHERE username = 'catdev'), 'Shopping', 200.00, 'USD'),
  ((SELECT id FROM users WHERE username = 'catdev'), 'Gifts',     50.00, 'USD');
