-- Future Projections fixtures for the dedicated development user projections215.
-- Apply db/schema.sql first. The test account uses Slushie2026! when first created.
-- Re-running restores these three balances and preserves the existing password.

START TRANSACTION;

INSERT INTO users (username, password, currency)
VALUES ('projections215', '$2y$12$duhMVgLIBAfQ9tA48i/7l.jaxbDBn5Mo/1I4jJCiWOMR0Zbo4CWWq', 'USD')
ON DUPLICATE KEY UPDATE currency = 'USD';

UPDATE accounts a
JOIN users u ON u.id = a.user_id
JOIN (
    SELECT 'Retirement' AS name, 'investment' AS type, 73000.00 AS balance
    UNION ALL SELECT 'Brokerage', 'investment', 7800.00
    UNION ALL SELECT 'Savings', 'bank', 2000.00
) fixture ON fixture.name = a.name AND fixture.type = a.type
SET a.balance = fixture.balance
WHERE u.username = 'projections215';

INSERT INTO accounts (user_id, name, type, balance)
SELECT u.id, fixture.name, fixture.type, fixture.balance
FROM users u
CROSS JOIN (
    SELECT 'Retirement' AS name, 'investment' AS type, 73000.00 AS balance
    UNION ALL SELECT 'Brokerage', 'investment', 7800.00
    UNION ALL SELECT 'Savings', 'bank', 2000.00
) fixture
WHERE u.username = 'projections215'
  AND NOT EXISTS (
      SELECT 1 FROM accounts a
      WHERE a.user_id = u.id AND a.name = fixture.name AND a.type = fixture.type
  );

COMMIT;
