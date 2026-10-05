<?php
/**
 * Slushie - Goals
 * Card #194: Goals page (Goals Overview, Goals List, Edit Goal pop-up).
 *
 * Same sidebar, CSS tokens and top bar as overview.php and budgets.php, with
 * Goals as the active item. Gated with the team's helper auth_require_login()
 * (backend/auth/session.php), so a logged-out visitor goes to the login page.
 *
 * DATA: goals come from the database through backend/goals.php, scoped to the
 * logged-in user. The Edit Goal pop-up saves a goal's term with
 * PATCH api/goals.php?id=<goal id> and only updates the tag once that succeeds.
 *
 * All money is handled in integer cents so no float rounding creeps in.
 */

declare(strict_types=1);

require_once __DIR__ . '/backend/goals.php'; // also loads backend/db.php and backend/auth/session.php
require_once __DIR__ . '/partials/icons.php';

// Logged-out visitors: send them to this folder's login page. Needed until
// auth_base_path() in backend/auth/session.php recognizes root pages other
// than overview.php. Safe to remove once that is fixed on dev.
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

/** Integer cents to "$1,234.56". */
function money(int $cents): string
{
    return ($cents < 0 ? '-$' : '$') . number_format(abs($cents) / 100, 2);
}

$goals          = [];
$savedThisMonth = 0;
$username       = 'there';
$error          = null;

try {
    $pdo = db();

    $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $username = (string) ($stmt->fetchColumn() ?: 'there');

    foreach (goals_fetch_all($pdo, $userId) as $g) {
        $goals[] = [
            'id'           => $g['id'],
            'name'         => $g['name'],
            'term'         => $g['term'],
            'saved'        => goals_cents($g['savedAmount']),
            'target'       => goals_cents($g['targetAmount']),
            'completed_on' => $g['completedOn'],
        ];
    }
    $savedThisMonth = goals_saved_this_month($pdo, $userId);
} catch (Throwable $err) {
    // Never echo the driver message: it carries the database name and user.
    $error = 'Could not load your goals right now.';
    error_log('Slushie goals error: ' . $err->getMessage());
}

$totalSaved  = 0;
$totalTarget = 0;
$lastDone    = null;
foreach ($goals as $g) {
    $totalSaved  += $g['saved'];
    $totalTarget += $g['target'];
    if ($g['completed_on'] !== null && ($lastDone === null || $g['completed_on'] > $lastDone['completed_on'])) {
        $lastDone = $g;
    }
}

function pct(int $saved, int $target): int
{
    return $target <= 0 ? 0 : min(100, (int) floor($saved / $target * 100));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title id="goals_title">Goals</title>
<style>
  :root{
    --canvas:#101214; --sidebar:#141719; --surface:#191d20; --raised:#22272b;
    --border:#30363a; --text:#f4f5f5; --muted:#a1aaaf; --subtle:#748087;
    --accent:#ff8968; --accent-tint:#35221d; --success:#97cfb3;
    --success-tint:#1e2b26; --warn:#e8b17a;
  }
  *{box-sizing:border-box;margin:0;padding:0}
  body{background:var(--canvas);color:var(--text);
       font-family:system-ui,-apple-system,"Segoe UI",sans-serif;font-size:14px}
  a{color:inherit;text-decoration:none}
  .shell{display:flex;min-height:100vh}

  /* ---------------- sidebar (same as overview.php) ---------------- */
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);
        border-right:1px solid var(--border);display:flex;flex-direction:column;padding:18px 0}
  .side{position:sticky;top:0;height:100vh;overflow-y:auto}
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
  .main{flex:1;min-width:0;display:flex;flex-direction:column}
  .topbar{display:flex;align-items:center;justify-content:space-between;
          padding:12px 26px;border-bottom:1px solid var(--border);color:var(--muted)}
  .wrap{padding:26px;max-width:1240px;width:100%}
  .head{margin-bottom:22px}
  .head h1{font-size:25px;font-weight:600;margin-bottom:3px}
  .head p{color:var(--muted)}

  .card{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:17px 19px;margin-bottom:20px}
  .card .ch{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:16px}
  .card .ch h2{font-size:15px;font-weight:600}

  /* Goals Overview */
  .tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:15px}
  .tile{background:var(--raised);border:1px solid var(--border);border-radius:11px;padding:15px 17px}
  .tile .lbl{font-size:10px;letter-spacing:.7px;color:var(--subtle);
             text-transform:uppercase;margin-bottom:9px}
  .tile .big{font-size:26px;font-weight:600;letter-spacing:-.5px;font-variant-numeric:tabular-nums}
  .tile .big .of{font-size:14px;font-weight:400;color:var(--subtle);letter-spacing:0;margin-left:6px}
  .tile .sub{color:var(--muted);font-size:12px;margin-top:5px}

  /* Goals List */
  .goal-list{list-style:none}
  .goal-item{display:flex;align-items:center;gap:16px;padding:14px 0;border-bottom:1px solid var(--border)}
  .goal-item:last-child{border-bottom:0;padding-bottom:0}
  .goal-item:first-child{padding-top:0}
  .goal-main{flex:1;min-width:0}
  .goal-line{display:flex;justify-content:space-between;align-items:baseline;gap:12px;margin-bottom:8px}
  .goal-name{font-weight:600}
  .goal-amt{font-variant-numeric:tabular-nums;font-weight:600;white-space:nowrap}
  .goal-amt .of{color:var(--subtle);font-weight:400;font-size:12px;margin-left:5px}
  .bar{height:6px;border-radius:3px;background:var(--raised);overflow:hidden}
  .bar i{display:block;height:100%;border-radius:3px;background:var(--accent)}
  .bar i.done{background:var(--success)}
  .goal-meta{display:flex;align-items:center;gap:10px;margin-top:8px;font-size:12px;color:var(--subtle)}
  .term-tag{display:inline-block;font-size:11px;padding:2px 9px;border-radius:999px;
            border:1px solid var(--border);color:var(--muted);background:var(--raised)}
  .term-tag.short{color:var(--accent);border-color:var(--accent);background:var(--accent-tint)}
  .term-tag.long{color:var(--success);border-color:var(--success);background:var(--success-tint)}
  .dots{background:none;border:1px solid transparent;border-radius:7px;color:var(--muted);
        width:34px;height:34px;display:flex;align-items:center;justify-content:center;cursor:pointer;flex:0 0 34px}
  .dots:hover{background:var(--raised);border-color:var(--border);color:var(--text)}
  .dots:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
  .dots svg{width:18px;height:18px}

  .err{background:var(--accent-tint);border:1px solid var(--accent);color:var(--accent);
       padding:14px 17px;border-radius:11px;margin-bottom:18px}
  .empty{color:var(--muted);font-size:13px}

  /* Edit Goal pop-up */
  .modal{position:fixed;inset:0;background:rgba(0,0,0,.6);display:flex;
         align-items:center;justify-content:center;padding:20px;z-index:50}
  .modal[hidden]{display:none}
  .modal-box{background:var(--surface);border:1px solid var(--border);border-radius:12px;
             padding:22px 24px;width:100%;max-width:380px}
  .modal-box h2{font-size:17px;font-weight:600;margin-bottom:4px}
  .modal-box .goal-label{color:var(--muted);margin-bottom:16px}
  .modal-box .term-row{display:flex;align-items:center;justify-content:space-between;
                       gap:12px;margin-bottom:20px;padding:12px 14px;
                       background:var(--raised);border:1px solid var(--border);border-radius:9px}
  .modal-box .term-row span{color:var(--subtle);font-size:12px}
  .modal-error{color:var(--accent);font-size:13px;margin-bottom:14px}
  .modal-error[hidden]{display:none}
  .modal-actions{display:flex;gap:9px;justify-content:flex-end}
  .btn{display:inline-block;padding:8px 15px;border-radius:7px;
       border:1px solid var(--border);background:var(--raised);
       color:var(--text);font-size:13px;cursor:pointer;font-family:inherit}
  .btn:hover{filter:brightness(1.12)}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:#1a0f0a;font-weight:600}
  .btn:focus-visible{outline:2px solid #fff;outline-offset:2px}

  @media (max-width:980px){.side{display:none}}
</style>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side">
    <div class="brand"><span class="cup"></span>slushie</div>

    <h6>Workspace</h6>
    <div class="ws"><span>Personal</span><span>&#9662;</span></div>

    <h6>Your money</h6>
    <nav class="nav">
      <a href="overview.php"><?= slushie_icon('overview') ?>Overview</a>
      <a href="accounts.php"><?= slushie_icon('accounts') ?>Accounts</a>
      <a href="transactions.php"><?= slushie_icon('transactions') ?>Transactions</a>
      <a href="budgets.php"><?= slushie_icon('budgets') ?>Budgets</a>
      <a href="spending-calendar.php"><?= slushie_icon('calendar') ?>Spending Calendar</a>
      <a href="spending-analytics.php"><?= slushie_icon('analytics') ?>Spending Analytics</a>
      <a href="financial-health.php"><?= slushie_icon('health') ?>Financial Health</a>
      <a class="on" href="goals.php"><?= slushie_icon('goals') ?>Goals</a>
      <a class="sub" href="financial-planning.php">Financial Planning</a>
      <a href="subscriptions.php"><?= slushie_icon('subscriptions') ?>Subscriptions</a>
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

  <!-- ==================== MAIN ==================== -->
  <div class="main">
    <div class="topbar"><span>Goals</span><span>&#9788;</span></div>

    <div class="wrap">

      <div class="head">
        <h1>Goals</h1>
        <p>Track what you are saving toward.</p>
      </div>

      <?php if ($error): ?>
        <div class="err" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <!-- ---------------- GOALS OVERVIEW ---------------- -->
      <section class="card" id="goals-overview" aria-labelledby="goals-overview-title">
        <div class="ch"><h2 id="goals-overview-title">Goals Overview</h2></div>
        <div class="tiles">

          <div class="tile" id="total-saved">
            <div class="lbl">Total Saved Towards Goals</div>
            <div class="big">
              <span id="total-saved-amount"><?= e(money($totalSaved)) ?></span>
              <span class="of">of <span id="total-target-amount"><?= e(money($totalTarget)) ?></span></span>
            </div>
            <div class="sub"><?= pct($totalSaved, $totalTarget) ?>% of all goal targets</div>
          </div>

          <div class="tile" id="saved-this-month">
            <div class="lbl">Saved This Month</div>
            <div class="big"><?= e(money($savedThisMonth)) ?></div>
            <div class="sub"><?= e(strtoupper(date('F Y'))) ?></div>
          </div>

          <div class="tile" id="last-completed-goal">
            <div class="lbl">Last Completed Goal</div>
            <div class="big" style="font-size:20px">
              <?= $lastDone !== null ? e($lastDone['name']) : 'None yet' ?>
            </div>
            <div class="sub">
              <?= $lastDone !== null
                    ? 'Completed ' . e(date('M j, Y', strtotime($lastDone['completed_on'])))
                    : 'Reach a goal to see it here' ?>
            </div>
          </div>

        </div>
      </section>

      <!-- ---------------- GOALS LIST ---------------- -->
      <section class="card" id="goals-list" aria-labelledby="goals-list-title">
        <div class="ch"><h2 id="goals-list-title">Your Goals</h2></div>
        <?php if (!$error && count($goals) === 0): ?>
          <p class="empty">No goals yet.</p>
        <?php endif; ?>
        <ul class="goal-list">
          <?php foreach ($goals as $g):
                $p    = pct($g['saved'], $g['target']);
                $term = $g['term'] === 'long' ? 'long' : 'short';
          ?>
            <li class="goal-item" data-goal-id="<?= (int) $g['id'] ?>" data-term="<?= $term ?>">
              <div class="goal-main">
                <div class="goal-line">
                  <span class="goal-name"><?= e($g['name']) ?></span>
                  <span class="goal-amt"><?= e(money($g['saved'])) ?> <span class="of">of <?= e(money($g['target'])) ?></span></span>
                </div>
                <div class="bar" role="progressbar" aria-label="<?= e($g['name']) ?> progress"
                     aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $p ?>">
                  <i class="<?= $p >= 100 ? 'done' : '' ?>" style="width:<?= $p ?>%"></i>
                </div>
                <div class="goal-meta">
                  <span class="term-tag <?= $term ?>"><?= $term === 'long' ? 'Long Term' : 'Short Term' ?></span>
                  <span><?= $p ?>% complete</span>
                </div>
              </div>
              <button type="button" class="dots" aria-label="Edit <?= e($g['name']) ?>">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/>
                </svg>
              </button>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>

    </div>
  </div>
</div>

<!-- ==================== EDIT GOAL POP-UP ==================== -->
<div class="modal" id="edit-goal-popup" role="dialog" aria-modal="true" aria-labelledby="edit-goal-heading" hidden>
  <div class="modal-box">
    <h2 id="edit-goal-heading">Edit Goal</h2>
    <p class="goal-label" id="edit-goal-name"></p>
    <div class="term-row">
      <div><span>Current term</span><br><strong id="edit-goal-term"></strong></div>
      <button type="button" class="btn" id="edit-goal-change">Change Term</button>
    </div>
    <p class="modal-error" id="edit-goal-error" role="alert" hidden></p>
    <div class="modal-actions">
      <button type="button" class="btn primary" id="edit-goal-okay">Okay</button>
    </div>
  </div>
</div>

<script>
// Edit Goal pop-up. Each goal's overflow (three dots) button opens the pop-up
// for that goal. "Change Term" flips Short Term / Long Term inside the pop-up.
// "Okay" saves it with PATCH api/goals.php and, once that succeeds, updates the
// goal's tag and closes the pop-up. Escape or a click outside the box closes it
// without saving.
(function () {
  'use strict';

  var popup  = document.getElementById('edit-goal-popup');
  var nameEl = document.getElementById('edit-goal-name');
  var termEl = document.getElementById('edit-goal-term');
  var change = document.getElementById('edit-goal-change');
  var okay   = document.getElementById('edit-goal-okay');
  var errEl  = document.getElementById('edit-goal-error');
  var item = null;     // the goal <li> being edited
  var pending = null;  // 'short' or 'long', not applied until Okay

  function label(t) { return t === 'long' ? 'Long Term' : 'Short Term'; }

  function render() {
    termEl.textContent = label(pending);
  }

  function open(li) {
    item = li;
    pending = li.getAttribute('data-term');
    nameEl.textContent = li.querySelector('.goal-name').textContent;
    render();
    errEl.hidden = true;
    popup.hidden = false;
    change.focus();
  }

  function close() {
    popup.hidden = true;
    item = null;
  }

  Array.prototype.forEach.call(document.querySelectorAll('.goal-item .dots'), function (btn) {
    btn.addEventListener('click', function () { open(btn.closest('.goal-item')); });
  });

  change.addEventListener('click', function () {
    pending = pending === 'long' ? 'short' : 'long';
    render();
  });

  okay.addEventListener('click', function () {
    var target = item;
    if (!target || pending === target.getAttribute('data-term')) { close(); return; }

    okay.disabled = true;
    change.disabled = true;
    errEl.hidden = true;

    fetch('api/goals.php?id=' + encodeURIComponent(target.getAttribute('data-goal-id')), {
      method: 'PATCH',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ term: pending })
    })
      .then(function (res) {
        if (!res.ok) { throw res.status; }
        return res.json();
      })
      .then(function (goal) {
        var tag = target.querySelector('.term-tag');
        target.setAttribute('data-term', goal.term);
        tag.textContent = label(goal.term);
        tag.className = 'term-tag ' + goal.term;
        close();
      })
      .catch(function (status) {
        errEl.textContent = status === 401
          ? 'Your session expired. Please log in again.'
          : 'Could not save the change. Please try again.';
        errEl.hidden = false;
      })
      .then(function () {
        okay.disabled = false;
        change.disabled = false;
      });
  });

  popup.addEventListener('click', function (e) { if (e.target === popup) { close(); } });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !popup.hidden) { close(); }
  });
})();
</script>
</body>
</html>
