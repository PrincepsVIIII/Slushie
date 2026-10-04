-- Run once on databases that already have the bills table.
-- Existing bills remain one-time bills.
ALTER TABLE bills
    ADD COLUMN recurrence VARCHAR(16) NOT NULL DEFAULT 'none' AFTER due_date,
    ADD COLUMN custom_interval_days INT NULL AFTER recurrence;
