-- Upcoming bills acceptance-test fixtures. Run AFTER schema.sql.
-- Import into the database configured for Slushie; no database name is hardcoded.
-- Login: securedev / Slushie2026!
-- Creates or updates this test login without recreating the account.
-- Re-running replaces only its Rent, Electric and Internet bills.
-- Other accounts and unrelated data are preserved. Other upcoming bills on
-- securedev may affect which three bills appear in the overview widget.
-- These are one-time fixtures: October 12, 14 and 15, 2026. After each due date,
-- the existing backend omits that bill from Upcoming (it remains in All bills).



SET @bills_seed_user_id = (SELECT id FROM users WHERE username = 'securedev');

DELETE FROM bills
WHERE user_id = @bills_seed_user_id AND name IN ('Rent', 'Electric', 'Internet');

INSERT INTO bills (user_id, name, amount, due_date, recurrence, custom_interval_days, currency) VALUES
  (@bills_seed_user_id, 'Rent',     1500.00, '2026-10-12', 'none', NULL, 'USD'),
  (@bills_seed_user_id, 'Electric',   86.50, '2026-10-14', 'none', NULL, 'USD'),
  (@bills_seed_user_id, 'Internet',   60.00, '2026-10-15', 'none', NULL, 'USD');

COMMIT;
