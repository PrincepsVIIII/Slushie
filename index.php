<?php
require_once __DIR__ . '/config.php';

$rows  = [];
$error = null;

try {
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    $stmt = $pdo->query('SELECT Greeting, Salutation FROM Slush');
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    // Never print $e->getMessage() on a live page, it can leak the DB name and user.
    // Check the server error log instead if this shows up.
    $error = 'Could not connect to the database.';
    error_log('Slushie DB error: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Slushie</title>
<style>
  :root{
    --canvas:#101214; --surface:#191d20; --border:#30363a;
    --text:#f4f5f5; --muted:#a1aaaf; --accent:#ff8968;
  }
  *{box-sizing:border-box;margin:0;padding:0}
  body{background:var(--canvas);color:var(--text);font-family:system-ui,sans-serif;padding:40px 24px}
  .wrap{max-width:720px;margin:0 auto}
  h1{font-size:28px;margin-bottom:24px}
  .card{background:var(--surface);border:1px solid var(--border);
        border-radius:12px;padding:20px 24px;font-size:16px}
  .err{background:#35221d;border:1px solid var(--accent);color:var(--accent);
       padding:16px 20px;border-radius:12px;font-size:14px}
  .empty{color:var(--muted);font-size:14px}
</style>
</head>
<body>
<div class="wrap">
  <h1>Slushie</h1>

  <?php if ($error): ?>
    <div class="err"><?= htmlspecialchars($error) ?></div>
  <?php elseif (empty($rows)): ?>
    <div class="card"><span class="empty">Connected to the database, but the Slush table is empty.</span></div>
  <?php else: ?>
    <?php foreach ($rows as $r): ?>
      <div class="card">
        <?= htmlspecialchars($r['Greeting']) ?> <?= htmlspecialchars($r['Salutation']) ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
</body>
</html>
