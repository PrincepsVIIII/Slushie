-- Slushie dev seed: Subscriptions test accounts and subscription fixtures.
-- Run AFTER schema.sql (it needs the subscriptions table). Safe to re-run:
-- it deletes these three accounts first (their subscriptions cascade delete).
--
-- Account 1: test5@slushie.com  | Password: TeamSlushie!
-- Account 2: other5@slushie.com | Password: OtherTeamSlushie!
-- Account 3: empty5@slushie.com | Password: EmptyTeamSlushie!

DELETE FROM users WHERE username IN ('test5@slushie.com', 'other5@slushie.com', 'empty5@slushie.com');

INSERT INTO users (username, password) VALUES
  ('test5@slushie.com',  '$2y$12$Nv9LZQq.TnQR/XJ.QipdO.RZTTHto3RWQwB8TZIfxrlYkYmf7F9HK'),
  ('other5@slushie.com', '$2y$12$kFgMhu6QQ9pog6er.5lW7usCei.Xj6e0yLUaqErQ5z/kIanuBdv2K'),
  ('empty5@slushie.com', '$2y$12$jxdGus0a2FO6R572jp5iheIKKlHJt8IMq/9EL2fQY.VhiHo2Jb6ca');

-- User 1: test5@slushie.com
-- Amazon Prime ($139.00, Yearly), Netflix ($15.49, Monthly), Spotify ($11.99, Monthly)
INSERT INTO subscriptions (user_id, name, amount, billing_period)
SELECT u.id, s.name, s.amount, s.billing_period
FROM users u
JOIN (
  SELECT 'Amazon Prime' AS name, 139.00 AS amount, 'Yearly'  AS billing_period
  UNION ALL SELECT 'Netflix',      15.49,           'Monthly'
  UNION ALL SELECT 'Spotify',      11.99,           'Monthly'
) s
WHERE u.username = 'test5@slushie.com';

-- User 2: other5@slushie.com
-- Hulu ($7.99, Monthly)
INSERT INTO subscriptions (user_id, name, amount, billing_period)
SELECT u.id, s.name, s.amount, s.billing_period
FROM users u
JOIN (
  SELECT 'Hulu' AS name, 7.99 AS amount, 'Monthly' AS billing_period
) s
WHERE u.username = 'other5@slushie.com';

-- User 3: empty5@slushie.com
-- [None]
