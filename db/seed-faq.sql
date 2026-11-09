-- Help / FAQ test data (card #331).
-- Creates the test account helpCred (password Slushie2026!) and the FAQ list.
-- Safe to re-run: the FAQ list is cleared and re-created with the same ids.
-- Run on aptitude in phpMyAdmin (SQL tab) or via db/db-seed.php (seed-data.php runs it).

INSERT INTO users (username, password, currency) VALUES
  ('helpCred', '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD')
ON DUPLICATE KEY UPDATE password = VALUES(password), currency = 'USD';

DELETE FROM faq_items;

INSERT INTO faq_items (id, question, answer, sort_order) VALUES
  (1, 'How do I add a transaction?', 'Open Overview, select Add transaction, enter the merchant, amount, category and date, then select Add transaction.', 1),
  (2, 'How do I change my currency?', 'Open Settings and choose a currency. Your amounts are converted and shown in the currency you pick.', 2),
  (3, 'How do I import my bank statement?', 'Open Transactions, select Import, upload your KeyBank statement CSV, and check the preview before you finish.', 3),
  (4, 'How do I remove a transaction?', 'Open Transactions, find the transaction, select Remove, then select Remove again to confirm.', 4),
  (5, 'How do I set a budget?', 'Open Budgets and enter an amount for a category. Slushie shows what you have spent and what is left.', 5),
  (6, 'How do I download my monthly statement?', 'On Overview, Budgets or Spending Analytics, select Download PDF, choose a month, and select Download PDF again.', 6),
  (7, 'How do I save something to my wish list?', 'Open Goals, select Wish List, select Add Item, type the item name and price, then select Add Item.', 7);
