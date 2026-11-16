-- Change username test accounts.
-- Both accounts use password Rename111Pass!
-- Safe to re-run and deletes nothing: if the tests renamed rename111 to one of
-- the names below, it is renamed back; then both accounts are added or have
-- their password put back.

UPDATE users SET username = 'rename111'
WHERE username IN ('newname111', 'setup111', 'x''); drop table users;--')
  AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM users WHERE username = 'rename111') AS existing)
ORDER BY id LIMIT 1;

INSERT INTO users (username, password, currency) VALUES
  ('rename111', '$2y$12$FNiPCuzCh723CCGFZ4RnNefZ/0lrZL960vCBiYpvOspQLiSw0VGOm', 'USD'),
  ('taken111',  '$2y$12$FNiPCuzCh723CCGFZ4RnNefZ/0lrZL960vCBiYpvOspQLiSw0VGOm', 'USD')
ON DUPLICATE KEY UPDATE password = VALUES(password), currency = 'USD';
