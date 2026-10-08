-- Slushie dev seed: Subscriptions test accounts and subscription fixtures.
-- Creates the subscriptions table if needed, then provisions the test accounts.
-- Safe to re-run: it deletes these three accounts first (their subscriptions cascade delete).
--
-- Account 1: test5@slushie.com  | Password: TeamSlushie!
-- Account 2: other5@slushie.com | Password: OtherTeamSlushie!
-- Account 3: empty5@slushie.com | Password: EmptyTeamSlushie!

CREATE TABLE IF NOT EXISTS users (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    username   VARCHAR(255)   NOT NULL UNIQUE,
    password   VARCHAR(255)   NOT NULL,
    currency   VARCHAR(8) NOT NULL DEFAULT 'USD',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS subscriptions (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    user_id        INT            NOT NULL,
    name           VARCHAR(255)   NOT NULL,
    amount         DECIMAL(10, 2) NOT NULL,
    currency       VARCHAR(8) NOT NULL DEFAULT 'USD',
    billing_period VARCHAR(50)    NOT NULL,
    start_date     DATE           NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_subscriptions_user (user_id),
    CONSTRAINT fk_subscriptions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DELETE FROM users WHERE username IN ('test5@slushie.com', 'other5@slushie.com', 'empty5@slushie.com');

INSERT INTO users (username, password, currency) VALUES
  ('test5@slushie.com',  '$2y$12$Nv9LZQq.TnQR/XJ.QipdO.RZTTHto3RWQwB8TZIfxrlYkYmf7F9HK', 'USD'),
  ('other5@slushie.com', '$2y$12$kFgMhu6QQ9pog6er.5lW7usCei.Xj6e0yLUaqErQ5z/kIanuBdv2K', 'USD'),
  ('empty5@slushie.com', '$2y$12$jxdGus0a2FO6R572jp5iheIKKlHJt8IMq/9EL2fQY.VhiHo2Jb6ca', 'USD');

-- User 1: test5@slushie.com
-- Amazon Prime ($139.00, Yearly), Netflix ($15.49, Monthly), Spotify ($11.99, Monthly)
INSERT INTO subscriptions (user_id, name, amount, billing_period, start_date, currency)
SELECT u.id, s.name, s.amount, s.billing_period, s.start_date, 'USD'
FROM users u
JOIN (
  SELECT 'Amazon Prime' AS name, 139.00 AS amount, 'Yearly'  AS billing_period, '2025-10-12' AS start_date
  UNION ALL SELECT 'Netflix',      15.49,           'Monthly',                  '2026-06-12'
  UNION ALL SELECT 'Spotify',      11.99,           'Monthly',                  '2026-01-12'
) s
WHERE u.username = 'test5@slushie.com';

-- User 2: other5@slushie.com
-- Hulu ($7.99, Monthly)
INSERT INTO subscriptions (user_id, name, amount, billing_period, start_date, currency)
SELECT u.id, s.name, s.amount, s.billing_period, s.start_date, 'USD'
FROM users u
JOIN (
  SELECT 'Hulu' AS name, 7.99 AS amount, 'Monthly' AS billing_period, '2026-05-12' AS start_date
) s
WHERE u.username = 'other5@slushie.com';

-- User 3: empty5@slushie.com
-- [None]


