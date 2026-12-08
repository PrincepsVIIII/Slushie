-- Test data for transactions date range filter (range117, taken111).
-- Password for range117 is Range117Pass!
-- Password for taken111 is Taken111Pass!

INSERT INTO users (username, password, currency) VALUES
  ('range117', '$2y$10$YOq2oK9e8Fnc7zu5uwIPGeN3jxj31nFhkby2//E8WPpMkEmu51rMa', 'USD'),
  ('taken111', '$2y$10$a9q0QrEgvVoa.m9b.Hu9FuZDjF/ieXEUhIo6nBYjNLNS16yb3gJPi', 'USD')
ON DUPLICATE KEY UPDATE password = VALUES(password), currency = 'USD';

DELETE FROM transactions WHERE user_id = (SELECT id FROM users WHERE username = 'range117');
DELETE FROM transactions WHERE user_id = (SELECT id FROM users WHERE username = 'taken111');

INSERT INTO transactions (user_id, transaction_date, merchant, category, amount, currency, source) VALUES
  ((SELECT id FROM users WHERE username = 'range117'), '2026-09-30', 'Wegmans',     'Groceries', 40.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'range117'), '2026-10-01', 'Target',      'Shopping',  25.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'range117'), '2026-10-15', 'Shell',       'Fuel',      15.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'range117'), '2026-10-31', 'Tim Hortons', 'Coffee',    10.00, 'USD', 'imported'),
  ((SELECT id FROM users WHERE username = 'range117'), '2026-11-01', 'Starbucks',   'Coffee',     5.00, 'USD', 'imported');
