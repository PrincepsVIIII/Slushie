-- Help / FAQ test data (card #331).
-- Creates the test account helpCred (password Slushie2026!) and the FAQ list.
-- Safe to re-run: the FAQ rows with these ids are updated in place; nothing is deleted.
-- Run on aptitude in phpMyAdmin (SQL tab) or via db/db-seed.php (seed-data.php runs it).

INSERT INTO users (username, password, currency) VALUES
  ('helpCred', '$2y$12$C/8qsWUlsqCkY0FZaHZJSOMbwRv9Gv463aj7CMZfUJYP0rnhPCvW.', 'USD')
ON DUPLICATE KEY UPDATE password = VALUES(password), currency = 'USD';

INSERT INTO faq_items (id, question, answer, sort_order) VALUES
  (1, 'How do I add a transaction?', 'Open Overview or Transactions, select Add Transaction, fill in the details, then save it.', 1),
  (2, 'How do I change my currency?', 'Open Settings, choose a currency from the Currency list, and select Save.', 2),
  (3, 'How do I import my bank statement?', 'Open Transactions, select Import, choose your bank, select Upload File to pick your CSV, then select Finish Import.', 3),
  (4, 'How do I remove a transaction?', 'Open Transactions, find the transaction, select Remove, then select Remove again to confirm.', 4),
  (5, 'How do I set a budget?', 'Open Budgets, type an amount for the category, and select Save.', 5),
  (6, 'How do I download my monthly statement?', 'On Overview, Budgets or Spending Analytics, select Download PDF, choose a month, and select Download PDF again.', 6),
  (7, 'How do I save something to my wish list?', 'Open Goals, select Wish List, select Add Item, type the item name and price, then select Add Item.', 7)
ON DUPLICATE KEY UPDATE question = VALUES(question), answer = VALUES(answer), sort_order = VALUES(sort_order);
