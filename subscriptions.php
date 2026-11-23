<?php
/**
 * Slushie - My Subscriptions
 * Subscriptions list and details view with Total Spend.
 *
 * Reuses the design system of overview.php, budgets.php, and goals.php:
 * identical CSS variables, sidebar navigation, topbar, and typography.
 * Subscriptions is the active item in the navigation bar.
 *
 * Gated with auth_require_login(), so logged-out visitors are redirected to login.
 * Every query is scoped to the authenticated user ID.
 */

declare(strict_types=1);

require_once __DIR__ . '/partials/appearance.php';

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
$loginUsername = '';
$error         = $_SESSION['subscriptions_error'] ?? null;
unset($_SESSION['subscriptions_error']);

try {
    $pdo = db();
    subscriptions_ensure_table($pdo);
    $moneyContext = money_context($pdo, $userId);

    require_once __DIR__ . '/backend/profile.php';
    profile_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT username, display_username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($userRow) {
        $loginUsername = (string) ($userRow['username'] ?? '');
        [$derivedUsername] = profile_derive_username_and_email(
            $loginUsername,
            isset($userRow['display_username']) && is_string($userRow['display_username']) ? $userRow['display_username'] : null
        );
        $username = $derivedUsername;
    }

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
  .head{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;margin-bottom:22px;flex-wrap:wrap}
  .head-info{flex:1;min-width:240px}
  .head h1{font-size:25px;font-weight:600;margin-bottom:3px}
  .head p{color:var(--muted)}
  .btns{display:flex;gap:9px;align-items:center;flex-shrink:0}

  .btn{display:inline-block;padding:8px 15px;border-radius:7px;
       border:1px solid var(--border);background:var(--raised);
       color:var(--text);font-size:13px;cursor:pointer;font-family:inherit;line-height:1.2;text-align:center}
  .btn:hover{filter:brightness(1.12)}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#1a0f0a);font-weight:600}
  .btn.danger{color:var(--accent);border-color:var(--border)}
  .btn.danger:hover{background:var(--accent-tint);border-color:var(--accent)}
  .btn.sm{padding:6px 12px;font-size:12px}
  /* Edit and Remove buttons sized like the Wish List ones */
  .sub-actions .btn{min-height:36px;padding:6px 14px}
  .sub-actions .btn.danger{color:var(--accent);background:var(--raised);border-color:var(--border)}
  .sub-actions .btn.danger:hover{background:var(--raised);border-color:var(--accent);filter:brightness(1.12)}
  @media (max-width:600px){.sub-actions .btn{min-height:44px}}
  .btn:focus-visible{outline:2px solid var(--focus-ring);outline-offset:2px}

  .card{background:var(--surface);border:1px solid var(--border);border-radius:11px;
        padding:20px;width:100%;box-sizing:border-box;margin-bottom:20px}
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
  .sub-table tbody tr.sub-row{cursor:pointer;transition:background .15s}
  .sub-table tbody tr.sub-row:hover{background:var(--raised)}
  .sub-table td.sub-name{font-weight:600}
  .sub-table td.sub-name a{display:block;color:inherit}
  .sub-table td.sub-amount{font-variant-numeric:tabular-nums;font-weight:500;white-space:nowrap}
  .sub-table td.sub-period{color:var(--muted);white-space:nowrap}

  .empty{color:var(--muted);padding:24px 8px;text-align:center;font-size:14px}
  .err{background:var(--accent-tint);border:1px solid var(--accent);color:var(--accent);
       padding:14px 17px;border-radius:11px;margin-bottom:18px}


  /* ---------------- modal forms ---------------- */
  .modal{position:fixed;inset:0;background:var(--overlay);display:flex;
         align-items:center;justify-content:center;padding:20px;z-index:1050}
  .modal[hidden]{display:none}
  .modal-box{background:var(--surface);border:1px solid var(--border);border-radius:12px;
             padding:22px 24px;width:100%;max-width:440px;box-sizing:border-box}
  .modal-box h2{font-size:18px;font-weight:600;margin-bottom:4px}
  .modal-box .modal-sub{color:var(--muted);font-size:13px;margin-bottom:18px}
  .modal-error{color:var(--accent);font-size:13px;margin-bottom:14px;background:var(--accent-tint);
               border:1px solid var(--accent);padding:8px 12px;border-radius:6px}
  .modal-error[hidden]{display:none}
  .field-group{display:flex;flex-direction:column;gap:5px;margin-bottom:15px}
  .field-group label{font-size:11px;letter-spacing:.6px;text-transform:uppercase;color:var(--subtle);font-weight:600}
  .field-group input,.field-group select{
    background:var(--raised);border:1px solid var(--border);border-radius:7px;
    color:var(--text);padding:9px 12px;font:inherit;font-size:14px;width:100%;box-sizing:border-box
  }
  .field-group input:focus,.field-group select:focus{outline:none;border-color:var(--accent)}
  .field-group select{cursor:pointer}
  .field-group .help{color:var(--subtle);font-size:11px;margin-top:3px}
  .modal-actions{display:flex;gap:9px;justify-content:flex-end;margin-top:20px}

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
    .sidebar-backdrop.active{display:block;position:fixed;inset:0;background:var(--overlay);z-index:999}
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
    .details-row{flex-direction:column;gap:4px;padding:12px 10px}
    .details-label{width:auto}
  }

  /* ---------------- details list view ---------------- */
  .sub-details-card{margin-top:20px}
  .details-list{display:flex;flex-direction:column;border:1px solid var(--border);border-radius:9px;overflow:hidden}
  .details-row{display:flex;align-items:center;padding:14px 18px;border-bottom:1px solid var(--border);background:var(--surface)}
  .details-row:last-child{border-bottom:none}
  .details-label{width:160px;flex-shrink:0;font-size:12px;letter-spacing:.6px;text-transform:uppercase;color:var(--subtle);font-weight:600}
  .details-content{flex:1;min-width:0;color:var(--text);font-size:14px;word-break:break-word}
  .details-content .spend-val{font-size:17px;font-weight:600;font-variant-numeric:tabular-nums;color:var(--text)}
  .details-content .months-val{color:var(--muted);font-size:12px;margin-top:4px}
  .details-actions{display:flex;gap:10px;margin-top:16px;padding-top:14px;border-top:1px solid var(--border)}
</style>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<!-- Same look as the redesigned Overview (sidebar, sections, type) -->
<link rel="stylesheet" href="frontend/slushie-theme.css">
<link rel="stylesheet" href="frontend/remove-confirm.css">
<link rel="stylesheet" href="frontend/subscriptions-visuals.css">
<?php appearance_head(); ?>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side" id="sidebar">
    <div class="brand"><img class="wordmark" src="frontend/assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="frontend/assets/logo/cup-dark.png" alt="" width="24" height="40"></div>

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
      <a class="sub" href="wish-list.php">Wish List</a>
      <a class="on" href="subscriptions.php"><?= slushie_icon('subscriptions') ?>Subscriptions</a>
    </nav>

    <div class="foot">
      <nav class="nav">
        <a href="frontend/settings.php"><?= slushie_icon('settings') ?>Settings</a>
        <a href="help.php"><?= slushie_icon('help') ?>Help &amp; support</a>
      </nav>
      <a class="who" href="frontend/profile.php">
        <span class="av"><?= e(strtoupper(substr($username, 0, 2))) ?></span>
        <div>
          <span id="sidebar-username"><?= e($username) ?></span>
          <small>Personal account</small>
        </div>
      </a>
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
      <?php appearance_controls(); ?>
    </div>
    <?php appearance_feedback(); ?>

    <div class="wrap">
      <div class="head">
        <div class="head-info">
          <h1 id="page-title">My Subscriptions</h1>
          <p>Manage and track your recurring subscriptions.</p>
        </div>
        <div class="btns">
          <button type="button" class="btn primary" id="btn-add-subscription">Add Subscription</button>
        </div>
      </div>

      <?php if ($error): ?>
        <div class="err" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <!-- ---------------- Subscriptions Table Card ---------------- -->
      <section class="card" id="subscriptions-list-section" aria-label="Subscriptions Table Section">
        <div class="ch">
          <h2>All Subscriptions</h2>
        </div>
          <div class="empty" id="empty-state" <?= count($subscriptions) ? 'hidden' : '' ?>>You have no subscriptions yet.</div>
          <div class="table-wrap" <?= count($subscriptions) ? '' : 'hidden' ?>>
            <table class="sub-table" id="subscriptions-table" aria-label="My Subscriptions">
              <thead>
                <tr>
                  <th scope="col">Subscription Name</th>
                  <th scope="col">Amount</th>
                  <th scope="col">Billing Period</th>
                  <th scope="col"><span hidden>Actions</span></th>
                </tr>
              </thead>
              <tbody id="subscriptions-tbody">
                <?php foreach ($subscriptions as $s): ?>
                  <tr class="sub-row" data-sub-id="<?= e((string) $s['id']) ?>" tabindex="0" role="button" aria-label="View <?= e($s['name']) ?> details">
                    <td class="sub-name"><a href="#sub-details" class="sub-link"><?= e($s['name']) ?></a></td>
                    <td class="sub-amount"><?= e($s['amount_formatted']) ?></td>
                    <td class="sub-period"><?= e($s['billing_period']) ?></td>
                    <td class="sub-actions">
                      <button type="button" class="btn sm" data-action="edit" aria-label="Edit <?= e($s['name']) ?>">Edit</button>
                      <button type="button" class="btn sm danger" data-action="remove" aria-label="Remove <?= e($s['name']) ?>">Remove</button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
      </section>

      <!-- ---------------- Subscription Details View Card ---------------- -->
      <section class="card sub-details-card" id="subscription-details-card" aria-label="Subscription Details" hidden>
        <div class="ch">
          <h2 id="details-sub-title">Subscription Details</h2>
          <button type="button" class="btn sm" id="btn-close-details" aria-label="Back to Subscriptions List">Back to List</button>
        </div>
        <div class="details-list" id="details-list" role="region" aria-label="Subscription Details Content">
          <!-- Row 1: Subscription Name -->
          <div class="details-row" id="details-row-name">
            <div class="details-label">Name</div>
            <div class="details-content" id="details-name-value">-</div>
          </div>
          <!-- Row 2: Cost / Billing Frequency -->
          <div class="details-row" id="details-row-cost">
            <div class="details-label">Cost</div>
            <div class="details-content" id="details-cost-value">-</div>
          </div>
          <!-- Row 3: Total Spent -->
          <div class="details-row" id="details-row-total-spent">
            <div class="details-label">Total Spent</div>
            <div class="details-content">
              <div class="spend-val" id="details-total-spent-value"><?= isset($moneyContext) ? e(money_format('0', $moneyContext['currency'])) : '—' ?></div>
              <div class="months-val" id="details-months-active-value">Active for 0 months</div>
            </div>
          </div>
          <!-- Next payment / Start Date -->
          <div class="details-row" id="details-row-next-date">
            <div class="details-label">Next Payment</div>
            <div class="details-content" id="details-date-value">-</div>
          </div>
        </div>
      </section>
    </div>
  </div>

</div>

<!-- ==================== ADD SUBSCRIPTION MODAL ==================== -->
<div class="modal" id="add-modal" role="dialog" aria-modal="true" aria-labelledby="add-modal-title" hidden>
  <div class="modal-box">
    <h2 id="add-modal-title">Add Subscription</h2>
    <p class="modal-sub">Enter your subscription details to start tracking spend.</p>
    <div class="modal-error" id="add-error" role="alert" hidden></div>
    <form id="add-form" novalidate>
      <div class="field-group">
        <label for="add-name">Name</label>
        <input type="text" id="add-name" name="name" maxlength="255" required placeholder="e.g. Disney+">
      </div>
      <div class="field-group">
        <label for="add-cost">Cost (<span data-currency-label></span>)</label>
        <input type="text" id="add-cost" name="cost" data-money-input required>
      </div>
      <div class="field-group">
        <label for="add-frequency">Billing Frequency</label>
        <select id="add-frequency" name="billingFrequency">
          <option value="monthly">Monthly</option>
          <option value="yearly">Yearly</option>
          <option value="weekly">Weekly</option>
        </select>
      </div>
      <div class="field-group">
        <label for="add-start-date">Next Payment Date</label>
        <input type="date" id="add-start-date" name="startDate" value="2026-09-28">
        <div class="help">Billing anchor date (YYYY-MM-DD)</div>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn" id="btn-cancel-add">Cancel</button>
        <button type="submit" class="btn primary" id="btn-save-add">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- ==================== MODIFY SUBSCRIPTION MODAL ==================== -->
<div class="modal" id="modify-modal" role="dialog" aria-modal="true" aria-labelledby="modify-modal-title" hidden>
  <div class="modal-box">
    <h2 id="modify-modal-title">Edit Subscription</h2>
    <p class="modal-sub">Update cost, billing frequency, or next payment date.</p>
    <div class="modal-error" id="modify-error" role="alert" hidden></div>
    <form id="modify-form" novalidate>
      <input type="hidden" id="modify-id" name="id">
      <div class="field-group">
        <label for="modify-name">Name</label>
        <input type="text" id="modify-name" name="name" maxlength="255" required>
      </div>
      <div class="field-group">
        <label for="modify-cost">Cost (<span data-currency-label></span>)</label>
        <input type="text" id="modify-cost" name="cost" data-money-input required>
      </div>
      <div class="field-group">
        <label for="modify-frequency">Billing Frequency</label>
        <select id="modify-frequency" name="billingFrequency">
          <option value="monthly">Monthly</option>
          <option value="yearly">Yearly</option>
          <option value="weekly">Weekly</option>
        </select>
      </div>
      <div class="field-group">
        <label for="modify-start-date">Next Payment Date</label>
        <input type="date" id="modify-start-date" name="startDate">
      </div>
      <div class="modal-actions">
        <button type="button" class="btn" id="btn-cancel-modify">Cancel</button>
        <button type="submit" class="btn primary" id="btn-save-modify">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- ==================== REMOVE SUBSCRIPTION CONFIRMATION MODAL ==================== -->
<div class="modal" id="delete-modal" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title" hidden>
  <div class="modal-box remove-dialog">
    <h2 id="delete-modal-title">Remove subscription?</h2>
    <p class="remove-text" id="delete-modal-message">Remove this subscription? This cannot be undone.</p>
    <div class="remove-error" id="delete-error" role="alert" hidden></div>
    <div class="remove-actions">
      <button type="button" class="btn" id="btn-cancel-delete">Cancel</button>
      <button type="button" class="btn danger solid" id="btn-confirm-delete">Remove</button>
    </div>
  </div>
</div>

<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a href="transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a href="budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a href="goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="sidebar" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>

<!-- Raw Initial Data Embed -->
<script id="initial-subscriptions-data" type="application/json">
<?= json_encode($subscriptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>
</script>

<?php require __DIR__ . '/partials/money.php'; ?>
<script type="module">
import * as Money from './frontend/money.js';
(function () {
  'use strict';

  // State
  var subscriptionsList = [];
  var currentSelectedSub = null;
  var currentUsername = <?= json_encode($loginUsername !== '' ? $loginUsername : $username) ?>;

  try {
    var rawData = document.getElementById('initial-subscriptions-data');
    if (rawData && rawData.textContent) {
      subscriptionsList = JSON.parse(rawData.textContent);
    }
  } catch (err) {
    subscriptionsList = [];
  }

  // DOM Elements
  var listSection = document.getElementById('subscriptions-list-section');
  var tbody = document.getElementById('subscriptions-tbody');
  var detailsCard = document.getElementById('subscription-details-card');
  var detailsTitle = document.getElementById('details-sub-title');
  var detailsName = document.getElementById('details-name-value');
  var detailsCost = document.getElementById('details-cost-value');
  var detailsTotalSpent = document.getElementById('details-total-spent-value');
  var detailsMonthsActive = document.getElementById('details-months-active-value');
  var detailsDate = document.getElementById('details-date-value');
  var btnCloseDetails = document.getElementById('btn-close-details');
  var btnModify = document.getElementById('btn-modify-subscription');
  var btnAddSub = document.getElementById('btn-add-subscription');

  // Add Modal
  var addModal = document.getElementById('add-modal');
  var addForm = document.getElementById('add-form');
  var addError = document.getElementById('add-error');
  var btnCancelAdd = document.getElementById('btn-cancel-add');

  // Modify Modal
  var modifyModal = document.getElementById('modify-modal');
  var modifyForm = document.getElementById('modify-form');
  var modifyId = document.getElementById('modify-id');
  var modifyName = document.getElementById('modify-name');
  var modifyCost = document.getElementById('modify-cost');
  var modifyFreq = document.getElementById('modify-frequency');
  var modifyDate = document.getElementById('modify-start-date');
  var modifyError = document.getElementById('modify-error');
  var btnCancelModify = document.getElementById('btn-cancel-modify');

  // Delete Modal
  var deleteModal = document.getElementById('delete-modal');
  var deleteModalMessage = document.getElementById('delete-modal-message');
  var deleteError = document.getElementById('delete-error');
  var btnDelete = document.getElementById('btn-delete-subscription');
  var btnCancelDelete = document.getElementById('btn-cancel-delete');
  var btnConfirmDelete = document.getElementById('btn-confirm-delete');

  // Navigation menu toggle for mobile
  var menuToggle = document.getElementById('menu-toggle');
  var sidebar = document.getElementById('sidebar');
  var backdrop = document.getElementById('sidebar-backdrop');

  if (menuToggle && sidebar && backdrop) {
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
    // Phone bottom bar: "More pages" opens the same menu
    var bottomMore = document.getElementById('bottom-more');
    if (bottomMore) {
      bottomMore.addEventListener('click', function () {
        openNav();
        bottomMore.setAttribute('aria-expanded', 'true');
      });
      backdrop.addEventListener('click', function () { bottomMore.setAttribute('aria-expanded', 'false'); });
    }
  }

  function renderTable() {
    var emptyState = document.getElementById('empty-state');
    var tableWrap = document.querySelector('.table-wrap');

    if (subscriptionsList.length === 0) {
      if (tableWrap) tableWrap.hidden = true;
      if (emptyState) {
        emptyState.hidden = false;
      } else if (listSection) {
        emptyState = document.createElement('div');
        emptyState.className = 'empty';
        emptyState.id = 'empty-state';
        emptyState.textContent = 'You have ' + 'no subscriptions yet.';
        listSection.appendChild(emptyState);
      }
      if (tbody) tbody.innerHTML = '';
      return;
    }

    if (tableWrap) tableWrap.hidden = false;
    if (emptyState) emptyState.hidden = true;

    if (!tbody) return;
    tbody.innerHTML = '';
    subscriptionsList.forEach(function (s) {
      var tr = document.createElement('tr');
      tr.className = 'sub-row';
      tr.setAttribute('data-sub-id', String(s.id));
      tr.setAttribute('tabindex', '0');
      tr.setAttribute('role', 'button');
      tr.setAttribute('aria-label', 'View ' + (s.name || '') + ' details');

      var tdName = document.createElement('td');
      tdName.className = 'sub-name';
      var a = document.createElement('a');
      a.href = '#sub-details';
      a.className = 'sub-link';
      a.textContent = s.name;
      tdName.appendChild(a);

      var tdAmount = document.createElement('td');
      tdAmount.className = 'sub-amount';
      tdAmount.textContent = Money.format(s.displayAmount, s.displayCurrency);

      var tdPeriod = document.createElement('td');
      tdPeriod.className = 'sub-period';
      tdPeriod.textContent = s.billing_period || s.billingFrequency;

      var tdActions = document.createElement('td');
      tdActions.className = 'sub-actions';
      var editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn sm';
      editBtn.textContent = 'Edit';
      editBtn.setAttribute('data-action', 'edit');
      editBtn.setAttribute('aria-label', 'Edit ' + (s.name || ''));
      tdActions.appendChild(editBtn);

      var removeBtn = document.createElement('button');
      removeBtn.type = 'button';
      removeBtn.className = 'btn sm danger';
      removeBtn.textContent = 'Remove';
      removeBtn.setAttribute('data-action', 'remove');
      removeBtn.setAttribute('aria-label', 'Remove ' + (s.name || ''));
      tdActions.appendChild(removeBtn);

      tr.appendChild(tdName);
      tr.appendChild(tdAmount);
      tr.appendChild(tdPeriod);
      tr.appendChild(tdActions);

      tbody.appendChild(tr);
    });
  }

  function showDetails(sub) {
    currentSelectedSub = sub;
    if (!detailsCard) return;

    detailsTitle.textContent = (sub.name || 'Subscription') + ' Details';
    detailsName.textContent = sub.name || '-';
    var formattedCost = Money.format(sub.displayAmount, sub.displayCurrency);
    var freq = sub.billing_period || sub.billingFrequency || 'monthly';
    detailsCost.textContent = formattedCost + ' / ' + freq;

    detailsTotalSpent.textContent = Money.format(sub.displayTotalSpent, sub.displayCurrency);

    var months = typeof sub.monthsActive !== 'undefined' ? sub.monthsActive : 0;
    detailsMonthsActive.textContent = months === 1 ? 'Active for 1 month' : 'Active for ' + months + ' months';

    var dateVal = sub.startDate || sub.start_date || 'Not specified';
    detailsDate.textContent = dateVal;

    detailsCard.hidden = false;
    detailsCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function hideDetails() {
    if (detailsCard) {
      detailsCard.hidden = true;
    }
  }

  // Row selection handler
  if (tbody) {
    tbody.addEventListener('click', function (e) {
      var row = e.target.closest('.sub-row');
      if (!row) return;
      var subId = row.getAttribute('data-sub-id');
      var sub = subscriptionsList.find(function (item) {
        return String(item.id) === String(subId);
      });
      if (!sub) return;
      // The Edit button on a row acts on that subscription only
      if (e.target.closest('button[data-action="edit"]')) {
        currentSelectedSub = sub;
        openModifyWindow(sub);
        return;
      }
      // The Remove button on a row acts on that subscription only
      if (e.target.closest('button[data-action="remove"]')) {
        currentSelectedSub = sub;
        openRemoveWindow(sub);
        return;
      }
      showDetails(sub);
    });

    tbody.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        if (e.target.closest('button')) return; // let the row's Edit and Remove buttons use their own click
        var row = e.target.closest('.sub-row');
        if (!row) return;
        e.preventDefault();
        var subId = row.getAttribute('data-sub-id');
        var sub = subscriptionsList.find(function (item) {
          return String(item.id) === String(subId);
        });
        if (sub) {
          showDetails(sub);
        }
      }
    });
  }

  if (btnCloseDetails) {
    btnCloseDetails.addEventListener('click', hideDetails);
  }

  // Fetch updated list from backend
  function refreshSubscriptions(selectedIdToOpen) {
    return fetch('api/subscriptions.php', {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    })
      .then(function (res) {
        if (!res.ok) throw new Error('Failed to refresh subscriptions');
        return res.json();
      })
      .then(function (data) {
        if (Array.isArray(data)) {
          subscriptionsList = data;
          renderTable();
          if (selectedIdToOpen) {
            var updatedSub = subscriptionsList.find(function (item) {
              return String(item.id) === String(selectedIdToOpen);
            });
            if (updatedSub) {
              showDetails(updatedSub);
            }
          }
        }
      });
  }

  // Add Subscription Handlers
  if (btnAddSub) {
    btnAddSub.addEventListener('click', function () {
      addError.hidden = true;
      addForm.reset();
      addModal.hidden = false;
      document.getElementById('add-name').focus();
    });
  }

  if (btnCancelAdd) {
    btnCancelAdd.addEventListener('click', function () {
      addModal.hidden = true;
    });
  }

  if (addForm) {
    addForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (document.getElementById('btn-save-add').disabled) return;
      addError.hidden = true;

      var nameVal = document.getElementById('add-name').value.trim();
      var costVal = Money.parse(document.getElementById('add-cost').value);
      var freqVal = document.getElementById('add-frequency').value;
      var dateVal = document.getElementById('add-start-date').value;

      if (!nameVal || [...nameVal].length > 255) {
        addError.textContent = 'Enter a subscription name from 1 to 255 characters.';
        addError.hidden = false;
        return;
      }
      if (costVal === null) {
        addError.textContent = Money.inputError(document.getElementById('add-cost'));
        addError.hidden = false;
        return;
      }

      var payload = {
        name: nameVal,
        cost: costVal,
        inputCurrency: Money.currency,
        billingFrequency: freqVal,
        startDate: dateVal || '2026-09-28'
      };
      if (!addForm.reportValidity()) return;

      var saveBtn = document.getElementById('btn-save-add');
      saveBtn.disabled = true;

      fetch('api/subscriptions.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json'
        },
        body: JSON.stringify(payload)
      })
        .then(function (res) {
          if (!res.ok) {
            return res.json().then(function (err) {
              throw new Error(err.error || 'Failed to add subscription');
            });
          }
          return res.json();
        })
        .then(function (created) {
          addModal.hidden = true;
          return refreshSubscriptions(created.id).then(function () {
            // Close details to ensure we are returned to the subscription list view
            hideDetails();
          });
        })
        .catch(function (err) {
          addError.textContent = err.message || 'Error creating subscription.';
          addError.hidden = false;
        })
        .then(function () {
          saveBtn.disabled = false;
        });
    });
  }

  // Opens the Edit window for one subscription (from a row or the details card)
  function openModifyWindow(sub) {
    modifyError.hidden = true;
    modifyId.value = sub.id;
    modifyName.value = sub.name;
    Money.prefill(modifyCost, sub.displayAmount);
    modifyFreq.value = (sub.billingFrequency || sub.billing_period || 'monthly').toLowerCase();
    modifyDate.value = sub.startDate || sub.start_date || '';
    modifyModal.hidden = false;
    modifyCost.focus();
  }

  // Edit Subscription Handlers
  if (btnModify) {
    btnModify.addEventListener('click', function () {
      if (!currentSelectedSub) return;
      openModifyWindow(currentSelectedSub);
    });
  }

  if (btnCancelModify) {
    btnCancelModify.addEventListener('click', function () {
      modifyModal.hidden = true;
    });
  }

  if (modifyForm) {
    modifyForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (document.getElementById('btn-save-modify').disabled) return;
      modifyError.hidden = true;

      var idVal = modifyId.value;
      var nameVal = modifyName.value.trim();
      var costVal = Money.unchanged(modifyCost) ? modifyCost.dataset.moneyOriginal : Money.parse(modifyCost.value);
      var freqVal = modifyFreq.value;
      var dateVal = modifyDate.value;

      if (!nameVal || [...nameVal].length > 255) {
        modifyError.textContent = 'Enter a subscription name from 1 to 255 characters.';
        modifyError.hidden = false;
        return;
      }
      if (costVal === null) {
        modifyError.textContent = Money.inputError(modifyCost);
        modifyError.hidden = false;
        return;
      }

      var payload = {
        name: nameVal,
        inputCurrency: Money.currency,
        billingFrequency: freqVal
      };
      if (!Money.unchanged(modifyCost)) payload.cost = costVal;
      if (dateVal) {
        payload.startDate = dateVal;
      }
      if (!modifyForm.reportValidity()) return;

      var saveBtn = document.getElementById('btn-save-modify');
      saveBtn.disabled = true;

      fetch('api/subscriptions.php?id=' + encodeURIComponent(idVal), {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json'
        },
        body: JSON.stringify(payload)
      })
        .then(function (res) {
          if (!res.ok) {
            return res.json().then(function (err) {
              throw new Error(err.error || 'Failed to update subscription');
            });
          }
          return res.json();
        })
        .then(function (updated) {
          modifyModal.hidden = true;
          return refreshSubscriptions(updated.id);
        })
        .catch(function (err) {
          modifyError.textContent = err.message || 'Error updating subscription.';
          modifyError.hidden = false;
        })
        .then(function () {
          saveBtn.disabled = false;
        });
    });
  }

  // Remove Subscription Handlers
  // Opens the confirm window for one subscription
  function openRemoveWindow(sub) {
    if (!sub) return;
    if (deleteError) deleteError.hidden = true;
    if (deleteModalMessage) {
      deleteModalMessage.textContent = 'Remove "' + (sub.name || 'this subscription') + '"? This cannot be undone.';
    }
    if (deleteModal) {
      deleteModal.hidden = false;
      if (btnCancelDelete) btnCancelDelete.focus();
    }
  }

  if (btnCancelDelete) {
    btnCancelDelete.addEventListener('click', function () {
      if (deleteModal) deleteModal.hidden = true;
    });
  }

  if (btnConfirmDelete) {
    btnConfirmDelete.addEventListener('click', function () {
      if (!currentSelectedSub) return;
      if (deleteError) deleteError.hidden = true;
      btnConfirmDelete.disabled = true;

      var subId = currentSelectedSub.id;
      var cleanUser = currentUsername ? currentUsername.trim() : '';
      var url = 'api/subscriptions.php?id=' + encodeURIComponent(subId) + (cleanUser ? ('&username=' + encodeURIComponent(cleanUser)) : '');

      fetch(url, {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json'
        }
      })
        .then(function (res) {
          return res.text().then(function (text) {
            var data = null;
            try {
              data = text ? JSON.parse(text) : null;
            } catch (e) {
              data = null;
            }
            if (!res.ok) {
              var errMsg = (data && data.error) ? data.error : ('Failed to remove subscription (' + res.status + ')');
              throw new Error(errMsg);
            }
            return data;
          });
        })
        .then(function () {
          if (deleteModal) deleteModal.hidden = true;
          currentSelectedSub = null;
          hideDetails();
          return refreshSubscriptions();
        })
        .catch(function (err) {
          if (deleteError) {
            deleteError.textContent = err.message || 'Error removing subscription.';
            deleteError.hidden = false;
          }
        })
        .then(function () {
          btnConfirmDelete.disabled = false;
        });
    });
  }

  // Dismiss modals on outside click or Escape
  window.addEventListener('click', function (e) {
    if (e.target === addModal) addModal.hidden = true;
    if (e.target === modifyModal) modifyModal.hidden = true;
    if (deleteModal && e.target === deleteModal) deleteModal.hidden = true;
  });
  window.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      if (!addModal.hidden) addModal.hidden = true;
      if (!modifyModal.hidden) modifyModal.hidden = true;
      if (deleteModal && !deleteModal.hidden) deleteModal.hidden = true;
    }
  });

})();
</script>
<script type="module" src="frontend/avatar.js"></script>
<script type="module" src="frontend/subscriptions-visuals.js"></script>
</body>
</html>
