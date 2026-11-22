-- Slushie schema additions for card #163 (Overview / categorizing and quantifying dashboard)
-- Run once per server, on aptitude and again on cattle.
--
-- This file creates the users table itself so it can run standalone against main
-- before #224 merges. The definition is identical to backend/auth/schema.php on
-- #224 (auth_ensure_users_table), and both use CREATE TABLE IF NOT EXISTS, so
-- whichever runs first creates the table and the other is a harmless no-op -- the
-- table comes out the same either way. transactions and budgets below carry
-- foreign keys to users(id).

-- ---------------------------------------------------------------------------
-- 1. Accounts (users)
--    Matches backend/auth/schema.php on #224 exactly.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    currency VARCHAR(8) NOT NULL DEFAULT 'USD',
    payday DATE NULL DEFAULT NULL,
    theme VARCHAR(20) NOT NULL DEFAULT 'slushie',
    income_range VARCHAR(20) NULL DEFAULT NULL,
    display_username VARCHAR(255) NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Light/dark mode is independent of users.theme (accent color).
-- No row means dark mode. Existing databases should use migrate-mode.sql.
CREATE TABLE IF NOT EXISTS user_mode_preferences (
    user_id INT NOT NULL PRIMARY KEY,
    mode    ENUM('light', 'dark') NOT NULL,
    CONSTRAINT fk_mode_preferences_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bills are owned by a user. Dates can be in the past so history remains editable.
CREATE TABLE IF NOT EXISTS bills (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    user_id              INT            NOT NULL,
    name                 VARCHAR(255)   NOT NULL,
    amount               DECIMAL(10, 2) NOT NULL,
    currency             VARCHAR(8) NOT NULL DEFAULT 'USD',
    due_date             DATE           NOT NULL,
    recurrence           VARCHAR(16)    NOT NULL DEFAULT 'none',
    custom_interval_days INT            NULL,
    reminder_days        INT            NOT NULL DEFAULT 0,
    KEY idx_bills_user_due (user_id, due_date, id),
    CONSTRAINT fk_bills_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 2. Transactions
--    amount is SIGNED: purchases positive, refunds negative.
--    bank_category is whatever the statement said.
--    category is the Slushie-facing name shown on the Overview page.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS transactions (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    user_id          INT            NOT NULL,
    transaction_date DATE           NOT NULL,
    posted_date      DATE           NULL,
    card_no          VARCHAR(10)    NULL,
    merchant         VARCHAR(255)   NOT NULL,
    description      VARCHAR(255)   NULL,
    bank_category    VARCHAR(50)    NULL,
    category         VARCHAR(50)    NOT NULL DEFAULT 'Other',
    amount           DECIMAL(10, 2) NOT NULL,
    currency         VARCHAR(8) NOT NULL DEFAULT 'USD',
    source           ENUM('imported', 'manual') NOT NULL DEFAULT 'imported',
    created_at       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_tx_user_date (user_id, transaction_date),
    KEY idx_tx_user_cat  (user_id, category),
    CONSTRAINT fk_tx_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 3. Budgets (owned by story #3; Overview only reads it)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS budgets (
    id       INT AUTO_INCREMENT PRIMARY KEY,
    user_id  INT            NOT NULL,
    category VARCHAR(50)    NOT NULL,
    amount   DECIMAL(10, 2) NOT NULL,
    currency VARCHAR(8) NOT NULL DEFAULT 'USD',
    UNIQUE KEY uq_budget_user_category (user_id, category),
    CONSTRAINT fk_budget_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 4. Bank category -> Slushie category mapping
--    Anything absent from this table falls through to 'Other'.
--    'Payment/Credit' is deliberately absent AND excluded from spending,
--    because a payment toward the card balance is not a purchase.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS category_map (
    bank_category VARCHAR(50) NOT NULL PRIMARY KEY,
    category      VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO category_map (bank_category, category) VALUES
    ('Utilities',      'Housing and bills'),
    ('Insurance',      'Housing and bills'),
    ('Phone/Cable',    'Housing and bills'),
    ('Grocery',        'Groceries'),
    ('Dining',         'Eating out'),
    ('Travel',         'Transport'),
    ('Gas/Automotive', 'Transport'),
    ('Other Services', 'Other'),
    ('Merchandise',    'Other')
ON DUPLICATE KEY UPDATE category = VALUES(category);

-- ---------------------------------------------------------------------------
-- 5. Backfill: apply the map to any rows already imported.
--    The CSV import should do this at insert time; this is for existing rows.
-- ---------------------------------------------------------------------------
UPDATE transactions t
LEFT JOIN category_map m ON m.bank_category = t.bank_category
SET t.category = COALESCE(m.category, 'Other');

-- ---------------------------------------------------------------------------
-- 6. Goals (card #194)
--    A goal's saved amount is the SUM of its goal_contributions rows, so
--    "Saved This Month" is the same rows filtered to the current month.
--    term is 'short' or 'long'. completed_on is set once the goal is reached.
--    target_date and monthly_contribution are optional (editable goals).
--    completed_manually is 1 once the user marks the goal completed (card #312).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS goals (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT            NOT NULL,
    name          VARCHAR(255)   NOT NULL,
    term          ENUM('short', 'long') NOT NULL DEFAULT 'short',
    target_amount DECIMAL(10, 2) NOT NULL,
    currency      VARCHAR(8) NOT NULL DEFAULT 'USD',
    completed_on  DATE           NULL,
    target_date   DATE           NULL,
    monthly_contribution DECIMAL(10, 2) NULL,
    monthly_currency VARCHAR(8) NOT NULL DEFAULT 'USD',
    is_essential     TINYINT(1) NOT NULL DEFAULT 0,
    completed_manually TINYINT(1) NOT NULL DEFAULT 0,
    KEY idx_goals_user (user_id, id),
    CONSTRAINT fk_goals_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS goal_contributions (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    goal_id        INT            NOT NULL,
    amount         DECIMAL(10, 2) NOT NULL,
    currency       VARCHAR(8) NOT NULL DEFAULT 'USD',
    contributed_on DATE           NOT NULL,
    KEY idx_contrib_goal_date (goal_id, contributed_on),
    CONSTRAINT fk_contrib_goal FOREIGN KEY (goal_id) REFERENCES goals(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 7. Subscriptions
-- ---------------------------------------------------------------------------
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

CREATE TABLE IF NOT EXISTS accounts (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT            NOT NULL,
    name          VARCHAR(255)   NOT NULL,
    type          VARCHAR(32)    NOT NULL,
    balance       DECIMAL(14, 2) NOT NULL DEFAULT 0,
    interest_rate DECIMAL(6, 2)  NULL,
    due_date      DATE           NULL,
    credit_limit  DECIMAL(14, 2) NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_accounts_user (user_id),
    CONSTRAINT fk_accounts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 8. Profile pictures (card #279)
--    At most one picture per user: user_id is the primary key, so a new upload
--    replaces the old one. mime is 'image/jpeg' or 'image/png'.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS profile_pictures (
    user_id    INT         NOT NULL PRIMARY KEY,
    mime       VARCHAR(20) NOT NULL,
    data       MEDIUMBLOB  NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_profile_pictures_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 9. Wish list items (card #262)
--    Things a user is saving up for. price is stored in the currency it was
--    entered in, so a later currency change converts it. added_at is the day
--    the item was added (America/New_York).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS wishlist_items (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT            NOT NULL,
    name       VARCHAR(100)   NOT NULL,
    price      DECIMAL(10, 2) NOT NULL,
    currency   VARCHAR(8)     NOT NULL DEFAULT 'USD',
    added_at   DATE           NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_wishlist_user (user_id, added_at),
    CONSTRAINT fk_wishlist_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 10. Spending perspective preferences (card #144)
--     No row uses the feature's default essential categories. A stored [] is
--     an explicit selection of no essential categories, not a request to reset.
--     Existing databases should use migrate-spending-perspective.sql so the
--     transaction-category backfill above is not run again.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS spending_perspective_preferences (
    user_id              INT  NOT NULL PRIMARY KEY,
    essential_categories JSON NOT NULL,
    CONSTRAINT fk_spending_perspective_preferences_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 10. Help / FAQ entries (card #331)
--     Shared by every user. Shown in sort_order, then id, so the order is stable.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS faq_items (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    question   VARCHAR(255) NOT NULL,
    answer     TEXT         NOT NULL,
    sort_order INT          NOT NULL DEFAULT 0,
    KEY idx_faq_order (sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
