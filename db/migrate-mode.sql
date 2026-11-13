-- Add independent light/dark preferences to an existing Slushie database.
-- Select the intended database in phpMyAdmin and import this file, or run:
--   mysql -u YOUR_USER -p YOUR_DATABASE < db/migrate-mode.sql
-- Requires the existing users table. Safe to run repeatedly; existing modes
-- and accent colors are preserved. No preference row means dark mode.
-- Apply before deploying api/mode.php. Do not rerun schema.sql on an existing
-- database: its transaction-category backfill can change unrelated data.

CREATE TABLE IF NOT EXISTS user_mode_preferences (
    user_id INT NOT NULL PRIMARY KEY,
    mode    ENUM('light', 'dark') NOT NULL,
    CONSTRAINT fk_mode_preferences_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
