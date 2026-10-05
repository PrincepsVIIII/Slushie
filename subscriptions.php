<?php
/**
 * Slushie - My Subscriptions
 * Subscriptions list table section.
 *
 * Reuses the design system of overview.php, budgets.php, and goals.php:
 * identical CSS variables, sidebar navigation, topbar, and typography.
 * Subscriptions is the active item in the navigation bar.
 *
 * Gated with auth_require_login(), so logged-out visitors are redirected to login.
 * Every query is scoped to the authenticated user ID.
 */

declare(strict_types=1);

require_once __DIR__ . '/backend/subscriptions.php';
require_once __DIR__ . '/partials/icons.php';

// Logged-out visitors: redirect to login
if (auth_user_id() === null) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    header('Location: ' . $base . '/frontend/login.php', true, 303);
    exit;
}
$userId = auth_require_login();

function e(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

$subscriptions = [];
$username      = 'there';
$error         = null;

try {
    $pdo = db();
    subscriptions_ensure_table($pdo);

    $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $username = (string) ($stmt->fetchColumn() ?: 'there');

    $subscriptions = subscriptions_fetch_all($pdo, $userId);
} catch (Throwable $err) {
    $error = 'Could not load your subscriptions right now.';
    error_log('Slushie subscriptions error: ' . $err->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Subscriptions</title>
<style>
  :root{
    --canvas:#101214; --sidebar:#141719; --surface:#191d20; --raised:#22272b;
    --border:#30363a; --text:#f4f5f5; --muted:#a1aaaf; --subtle:#748087;
    --accent:#ff8968; --accent-tint:#35221d; --success:#97cfb3;
    --success-tint:#1e2b26; --warn:#e8b17a;
  }
  *{box-sizing:border-box;margin:0;padding:0}
  html,body{background:var(--canvas);color:var(--text);
            font-family:system-ui,-apple-system,"Segoe UI",sans-serif;font-size:14px;
            width:100%;max-width:100%;overflow-x:hidden}
  a{color:inherit;text-decoration:none}
  .shell{display:flex;min-height:100vh;width:100%;max-width:100%;overflow-x:hidden}

  /* ---------------- sidebar (matches overview.php) ---------------- */
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);
        border-right:1px solid var(--border);display:flex;flex-direction:column;padding:18px 0;
        position:sticky;top:0;height:100vh;overflow-y:auto}
  html{scrollbar-gutter:stable}
  .brand{display:flex;align-items:center;gap:9px;padding:0 18px 20px;font-size:17px;font-weight:600}
  .brand .cup{width:22px;height:22px;border-radius:5px;background:var(--accent);flex:0 0 22px}
  .side h6{font-size:10px;letter-spacing:.8px;color:var(--subtle);
           text-transform:uppercase;padding:0 18px;margin-bottom:8px}
  .ws{margin:0 14px 22px;padding:9px 11px;background:var(--raised);
      border:1px solid var(--border);border-radius:7px;color:var(--muted);
      display:flex;justify-content:space-between;align-items:center}
  .nav{display:flex;flex-direction:column;gap:1px;padding:0 10px}
  .nav a{display:flex;align-items:center;gap:10px;padding:8px 10px;
         border-radius:7px;color:var(--muted)}
  .nav a:hover{background:var(--raised);color:var(--text)}
  .nav a.on{background:var(--accent-tint);color:var(--accent);font-weight:600}
  .nav a.sub{padding-left:38px;font-size:13px}
  .nav button{display:flex;align-items:center;gap:10px;padding:8px 10px;
              border-radius:7px;color:var(--muted);width:100%;background:none;
              border:0;font:inherit;font-size:14px;text-align:left;cursor:pointer}
  .nav button:hover{background:var(--raised);color:var(--text)}
  .ic{width:16px;height:16px;flex:0 0 16px;opacity:.7;transition:opacity .15s}
  .nav a:hover .ic,.nav button:hover .ic,.nav a.on .ic{opacity:1}
  .side .foot{margin-top:auto;padding:0 10px}
  .who{display:flex;align-items:center;gap:9px;margin:14px 8px 0;padding-top:14px;
       border-top:1px solid var(--border)}
  .who .av{width:27px;height:27px;border-radius:50%;background:var(--raised);
           display:flex;align-items:center;justify-content:center;
           font-size:10px;color:var(--muted);flex:0 0 27px}
  .who small{display:block;color:var(--subtle);font-size:11px}

  /* ---------------- main ---------------- */
  .main{flex:1;min-width:0;display:flex;flex-direction:column;width:100%;max-width:100%;overflow-x:hidden}
  .topbar{display:flex;align-items:center;justify-content:space-between;
          padding:12px 26px;border-bottom:1px solid var(--border);color:var(--muted)}
  .topbar-left{display:flex;align-items:center;gap:12px}
  .wrap{padding:26px;max-width:1240px;width:100%;box-sizing:border-box}
  .head{margin-bottom:22px}
  .head h1{font-size:25px;font-weight:600;margin-bottom:3px}
  .head p{color:var(--muted)}

  .card{background:var(--surface);border:1px solid var(--border);border-radius:11px;
        padding:20px;width:100%;box-sizing:border-box}
  .card .ch{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:16px}
  .card .ch h2{font-size:15px;font-weight:600}

  /* ---------------- table ---------------- */
  .table-wrap{width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch}
  .sub-table{width:100%;border-collapse:collapse;text-align:left}
  .sub-table th{padding:12px 16px;font-size:11px;letter-spacing:.7px;text-transform:uppercase;
                color:var(--subtle);border-bottom:1px solid var(--border);font-weight:600;white-space:nowrap}
  .sub-table td{padding:14px 16px;border-bottom:1px solid var(--border);color:var(--text);
                font-size:14px;vertical-align:middle}
  .sub-table tbody tr:last-child td{border-bottom:none}
  .sub-table td.sub-name{font-weight:600}
  .sub-table td.sub-amount{font-variant-numeric:tabular-nums;font-weight:500;white-space:nowrap}
  .sub-table td.sub-period{color:var(--muted);white-space:nowrap}

  .empty{color:var(--muted);padding:24px 8px;text-align:center;font-size:14px}
  .err{background:var(--accent-tint);border:1px solid var(--accent);color:var(--accent);
       padding:14px 17px;border-radius:11px;margin-bottom:18px}

  /* ---------------- mobile navigation button & drawer ---------------- */
  .menu-btn{display:none;align-items:center;gap:6px;background:var(--raised);
            border:1px solid var(--border);border-radius:7px;color:var(--text);
            padding:6px 10px;font-size:13px;cursor:pointer}
  .menu-btn:hover{background:var(--surface);border-color:var(--accent)}
  .menu-btn svg{width:18px;height:18px}
  .sidebar-backdrop{display:none}

  @media (max-width:980px){
    .menu-btn{display:inline-flex}
    .side{display:none;position:fixed;top:0;left:0;bottom:0;width:250px;
          z-index:1000;background:var(--sidebar);box-shadow:4px 0 24px rgba(0,0,0,0.6)}
    .side.open{display:flex !important}
    .sidebar-backdrop.active{display:block;position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:999}
  }

  @media (max-width:768px){
    .topbar{padding:12px 18px}
    .wrap{padding:18px 16px}
  }

  @media (max-width:480px){
    .topbar{padding:10px 14px}
    .wrap{padding:14px 10px}
    .card{padding:14px 10px}
    .head h1{font-size:22px}
    .sub-table th{padding:10px 8px;font-size:10px}
    .sub-table td{padding:12px 8px;font-size:13px}
  }
</style>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side" id="sidebar">
    <div class="brand"><span class="cup"></span>slushie</div>

    <h6>Workspace</h6>
    <div class="ws"><span>Personal</span><span>&#9662;</span></div>

    <h6>Your money</h6>
    <nav class="nav" aria-label="Main Navigation">
      <a href="overview.php"><?= slushie_icon('overview') ?>Overview</a>
      <a href="accounts.php"><?= slushie_icon('accounts') ?>Accounts</a>
      <a href="transactions.php"><?= slushie_icon('transactions') ?>Transactions</a>
      <a href="budgets.php"><?= slushie_icon('budgets') ?>Budgets</a>
      <a href="spending-calendar.php"><?= slushie_icon('calendar') ?>Spending Calendar</a>
      <a href="spending-analytics.php"><?= slushie_icon('analytics') ?>Spending Analytics</a>
      <a href="financial-health.php"><?= slushie_icon('health') ?>Financial Health</a>
      <a href="goals.php"><?= slushie_icon('goals') ?>Goals</a>
      <a class="sub" href="financial-planning.php">Financial Planning</a>
      <a class="on" href="subscriptions.php"><?= slushie_icon('subscriptions') ?>Subscriptions</a>
    </nav>

    <div class="foot">
      <nav class="nav">
        <a href="settings.php"><?= slushie_icon('settings') ?>Settings</a>
        <a href="help.php"><?= slushie_icon('help') ?>Help &amp; support</a>
      </nav>
      <div class="who">
        <span class="av"><?= e(strtoupper(substr($username, 0, 2))) ?></span>
        <div>
          <?= e($username) ?>
          <small>Personal account</small>
        </div>
      </div>
      <form class="nav" style="margin-top:6px" method="post" action="api/logout.php">
        <button type="submit"><?= slushie_icon('logout') ?>Log out</button>
      </form>
    </div>
  </aside>

  <div class="sidebar-backdrop" id="sidebar-backdrop"></div>

  <!-- ==================== MAIN ==================== -->
  <div class="main">
    <div class="topbar">
      <div class="topbar-left">
        <button type="button" class="menu-btn" id="menu-toggle" aria-label="Open navigation menu" aria-expanded="false" aria-controls="sidebar">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
          <span>Menu</span>
        </button>
        <span>Subscriptions</span>
      </div>
      <span>&#9788;</span>
    </div>

    <div class="wrap">
      <div class="head">
        <h1 id="page-title">My Subscriptions</h1>
        <p>Manage and track your recurring subscriptions.</p>
      </div>

      <?php if ($error): ?>
        <div class="err" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <section class="card" aria-label="Subscriptions Table Section">
        <?php if (count($subscriptions) === 0): ?>
          <div class="empty" id="empty-state">You have no subscriptions yet.</div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="sub-table" id="subscriptions-table" aria-label="My Subscriptions">
              <thead>
                <tr>
                  <th scope="col">Subscription Name</th>
                  <th scope="col">Amount</th>
                  <th scope="col">Billing Period</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($subscriptions as $s): ?>
                  <tr>
                    <td class="sub-name"><?= e($s['name']) ?></td>
                    <td class="sub-amount"><?= e($s['amount_formatted']) ?></td>
                    <td class="sub-period"><?= e($s['billing_period']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </div>

</div>

<script>
  (function () {
    var menuToggle = document.getElementById('menu-toggle');
    var sidebar = document.getElementById('sidebar');
    var backdrop = document.getElementById('sidebar-backdrop');

    if (!menuToggle || !sidebar || !backdrop) return;

    function openNav() {
      sidebar.classList.add('open');
      backdrop.classList.add('active');
      menuToggle.setAttribute('aria-expanded', 'true');
    }

    function closeNav() {
      sidebar.classList.remove('open');
      backdrop.classList.remove('active');
      menuToggle.setAttribute('aria-expanded', 'false');
    }

    menuToggle.addEventListener('click', function () {
      if (sidebar.classList.contains('open')) {
        closeNav();
      } else {
        openNav();
      }
    });

    backdrop.addEventListener('click', closeNav);
  })();
</script>
</body>
</html>
