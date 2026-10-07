-- Seed bob user and initial subscriptions for Subscription Total Spend feature

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS subscriptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    billing_period VARCHAR(50) NOT NULL,
    start_date DATE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_subscriptions_user (user_id),
    CONSTRAINT fk_subscriptions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Provision user bob if not exists
INSERT INTO users (username, password)
VALUES ('bob', '$2y$10$Y1HVq249eqx5rWpJNeUXHO8OhzHX19rclUdzRVWaROFeCU4BtLPka')
ON DUPLICATE KEY UPDATE password = VALUES(password);

-- Clean existing subscriptions for bob
DELETE FROM subscriptions WHERE user_id = (SELECT id FROM users WHERE username = 'bob');

-- Insert seed subscriptions with IDs 1 to 4
INSERT INTO subscriptions (id, user_id, name, amount, billing_period, start_date)
VALUES
    (1, (SELECT id FROM users WHERE username = 'bob'), 'Netflix', 15.99, 'monthly', '2026-06-12'),
    (2, (SELECT id FROM users WHERE username = 'bob'), 'Spotify', 9.99, 'monthly', '2026-01-12'),
    (3, (SELECT id FROM users WHERE username = 'bob'), 'Amazon Prime', 139.00, 'yearly', '2025-10-12'),
    (4, (SELECT id FROM users WHERE username = 'bob'), 'Gym', 25.00, 'weekly', '2026-09-01')
ON DUPLICATE KEY UPDATE
    user_id = VALUES(user_id),
    name = VALUES(name),
    amount = VALUES(amount),
    billing_period = VALUES(billing_period),
    start_date = VALUES(start_date);

