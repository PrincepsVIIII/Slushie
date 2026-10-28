-- Optional fixture for the multiple-income-transactions test.
-- Run AFTER seed-income.sql. September income for IOT becomes 2800.00 USD.
-- Safe to re-run: replaces only IOT's Freelance income fixture on September 18.
-- Re-run seed-income.sql to restore September income to 2300.00 USD.

START TRANSACTION;

DELETE FROM transactions
WHERE user_id = (SELECT id FROM users WHERE username = 'iot')
  AND transaction_date = '2026-09-18'
  AND merchant = 'Freelance'
  AND category = 'Income';

INSERT INTO transactions (user_id, transaction_date, merchant, category, amount, currency, source) VALUES
  ((SELECT id FROM users WHERE username = 'iot'), '2026-09-18', 'Freelance', 'Income', 500.00, 'USD', 'imported');

COMMIT;
