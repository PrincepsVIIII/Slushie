-- Card #144: additive migration for an existing Slushie database.
-- Select the intended database in phpMyAdmin and import this file, or run:
--   mysql -u YOUR_USER -p YOUR_DATABASE < db/migrate-spending-perspective.sql
-- Requires the existing users table. Safe to run repeatedly; only creates the
-- new preference table and does not change existing data or category mappings.
-- Do not rerun schema.sql on an existing database for this migration: its
-- transaction-category backfill can change previously assigned categories.
--
-- No row means the feature's default essential categories. An explicit []
-- remains stored so selecting no essentials survives future requests/logins.

CREATE TABLE IF NOT EXISTS spending_perspective_preferences (
    user_id              INT  NOT NULL PRIMARY KEY,
    essential_categories JSON NOT NULL,
    CONSTRAINT fk_spending_perspective_preferences_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
