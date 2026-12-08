<?php
/**
 * Slushie - Goals
 * Card #194: Goals page (Goals Overview, Goals List, Edit Goal pop-up, Create Goal pop-up).
 *
 * Same sidebar, CSS tokens and top bar as overview.php and budgets.php, with
 * Goals as the active item. Gated with the team's helper auth_require_login()
 * (backend/auth/session.php), so a logged-out visitor goes to the login page.
 *
 * DATA: goals come from the database through backend/goals.php, scoped to the
 * logged-in user. The Edit Goal pop-up is prefilled from the goal and saves
 * with PATCH api/goals.php?id=<goal id>, sending only the fields that changed
 * (name, targetAmount, savedAmount, targetDate, monthlyContribution, term),
 * then reloads the page once that succeeds.
 *
 * The Create Goal pop-up saves a new goal with POST api/goals.php, then reloads
 * the page so the overview totals and list stay correct.
 *
 * Each goal has Edit and Remove buttons. Remove opens a confirmation prompt;
 * Confirm sends DELETE api/goals.php?id=<goal id> and, once that succeeds,
 * removes the goal from the list without a page reload.
 *
 * Converted amounts use the shared currency helpers; unchanged edit values retain their original currency.
 *
 * Card #311: goals with isCompleted true are listed in a "Completed Goals"
 * section below Your Goals (final total and completion date, no edit button),
 * both in the PHP render and in renderGoals(). The Edit Goal pop-up has a
 * "Mark as completed" button that swaps the same pop-up's footer for an
 * in-place confirm; "Yes, mark completed" sends PATCH api/goals.php?id=<goal id>
 * with {"completed":true}, and on success plays a short confetti burst and
 * reloads the lists with loadGoals().
 */

declare(strict_types=1);

require_once __DIR__ . '/partials/appearance.php';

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

$goals          = [];
$savedThisMonth = '0';
$username       = 'there';
$error          = null;

try {
    $pdo = db();

    require_once __DIR__ . '/backend/profile.php';
    profile_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT username, display_username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($userRow) {
        [$derivedUsername] = profile_derive_username_and_email(
            (string) ($userRow['username'] ?? ''),
            isset($userRow['display_username']) && is_string($userRow['display_username']) ? $userRow['display_username'] : null
        );
        $username = $derivedUsername;
    } else {
        $username = 'there';
    }

    $moneyContext = money_context($pdo, $userId);
    $currency = $moneyContext['currency'];
    foreach (goals_fetch_all($pdo, $userId) as $g) {
        $goals[] = [
            'id'           => $g['id'],
            'name'         => $g['name'],
            'term'         => $g['term'],
            'progressPercent' => $g['progressPercent'],
            'saved'        => goals_cents(money_convert($pdo, $g['displaySavedAmount'], $currency, 'USD')),
            'target'       => goals_cents(money_convert($pdo, $g['targetAmount'], $g['currency'], 'USD')),
            'completed_on' => $g['completedOn'],
            'displaySavedAmount' => $g['displaySavedAmount'],
            'displayTargetAmount' => $g['displayTargetAmount'],
            'target_date' => $g['targetDate'],
            'monthly' => $g['displayMonthlyContribution'],
            'isEssential' => !empty($g['isEssential']),
            'isCompleted' => !empty($g['isCompleted']),
        ];
    }
    $month = new DateTimeImmutable('first day of this month', new DateTimeZone('America/New_York'));
    $sum = money_sql_sum('c.amount', 'c.currency', $currency);
    $stmt = $pdo->prepare("SELECT {$sum} FROM goal_contributions c JOIN goals g ON g.id = c.goal_id
        WHERE g.user_id = ? AND c.contributed_on >= ? AND c.contributed_on < ?");
    $stmt->execute([$userId, $month->format('Y-m-d'), $month->modify('+1 month')->format('Y-m-d')]);
    $savedThisMonth = (string) $stmt->fetchColumn();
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

// Card #311: completed goals are listed in their own section, never in Your Goals.
$activeGoals    = array_values(array_filter($goals, fn($g) => !$g['isCompleted']));
$completedGoals = array_values(array_filter($goals, fn($g) => $g['isCompleted']));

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
  .goal-meta{display:flex;align-items:center;flex-wrap:wrap;gap:10px;margin-top:8px;font-size:12px;color:var(--subtle)}
  .term-tag{display:inline-block;font-size:11px;padding:2px 9px;border-radius:999px;
            border:1px solid var(--border);color:var(--muted);background:var(--raised)}
  .term-tag.short{color:var(--accent);border-color:var(--accent);background:var(--accent-tint)}
  .term-tag.long{color:var(--success);border-color:var(--success);background:var(--success-tint)}
  .term-tag.essential{color:var(--warn);border-color:var(--warn);background:var(--warn-tint)}
  .checkbox-field{margin-top:4px;margin-bottom:4px}
  .checkbox-label{display:inline-flex;align-items:center;gap:8px;font-size:13px;font-weight:600;color:var(--text);cursor:pointer;user-select:none}
  .checkbox-label input[type="checkbox"]{width:16px;height:16px;accent-color:var(--accent);cursor:pointer;margin:0}
  .goal-item{flex-wrap:wrap}
  .goal-actions{display:flex;gap:8px;flex:1 0 100%;margin-top:6px}
  .goal-actions .btn{min-height:36px;padding:6px 14px;background-color:var(--surface)}
  .goal-actions .btn.danger{color:var(--accent);background:var(--surface);border-color:var(--border)}
  .goal-actions .btn.danger:hover{background:var(--surface);border-color:var(--accent);filter:brightness(1.12)}
  .btn.sm{padding:6px 14px;font-size:12px}
  @media (max-width:600px){.goal-actions .btn{min-height:44px}}

  .err{background:var(--accent-tint);border:1px solid var(--accent);color:var(--accent);
       padding:14px 17px;border-radius:11px;margin-bottom:18px}
  .empty{color:var(--muted);font-size:13px}
  .empty[hidden]{display:none}

  /* Edit Goal pop-up */
  .modal{position:fixed;inset:0;background:var(--overlay);display:flex;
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
  .modal-actions .spacer{margin-right:auto}
  .btn.danger{color:var(--danger);border-color:var(--danger-border);background:var(--danger-tint)}
  .btn.danger.solid{background:var(--danger-solid);border-color:var(--danger-solid);color:var(--on-danger);font-weight:600}
  .btn:disabled{opacity:.6;cursor:default}
  .confirm-text{color:var(--muted);line-height:1.5;margin-bottom:20px}
  .btn{display:inline-block;padding:8px 15px;border-radius:7px;
       border:1px solid var(--border);background:var(--raised);
       color:var(--text);font-size:13px;cursor:pointer;font-family:inherit}
  .btn:hover{filter:brightness(1.12)}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#1a0f0a);font-weight:600}
  .btn:focus-visible{outline:2px solid var(--focus-ring);outline-offset:2px}

  .modal-box.wide .term-row{margin-bottom:0}
  .head-row{display:flex;align-items:flex-start;justify-content:space-between;gap:16px}

  /* Create Goal pop-up */
  .modal-box.wide{max-width:820px;max-height:calc(100vh - 40px);overflow-y:auto}
  .modal-box .sub-line{color:var(--muted);margin-bottom:18px}
  .create-grid{display:grid;grid-template-columns:1.5fr 1fr;gap:20px}
  .fields{display:grid;grid-template-columns:1fr 1fr;gap:14px}
  .fields .full{grid-column:1 / -1}
  .field label{display:block;font-size:13px;font-weight:600;margin-bottom:6px}
  .field label small{color:var(--subtle);font-weight:400;margin-left:5px}
  .field input{width:100%;padding:9px 11px;background:var(--raised);color:var(--text);
               border:1px solid var(--border);border-radius:7px;font:inherit}
  .field input:focus-visible{outline:2px solid var(--accent);outline-offset:1px}
  .field input[aria-invalid="true"]{border-color:var(--accent)}
  .field .hint{color:var(--subtle);font-size:12px;margin-top:5px}
  .plan{background:var(--raised);border:1px solid var(--border);border-radius:10px;padding:16px 18px;align-self:start}
  .plan h3{font-size:14px;font-weight:600;margin-bottom:14px}
  .plan .plan-big{font-size:19px;font-weight:600;margin-bottom:10px}
  .plan p{color:var(--muted);font-size:13px;line-height:1.5}

  .topbar{gap:12px}.topbar .page-name{margin-right:auto}
  .menu-toggle,.menu-close{display:none;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;background:transparent;color:var(--text);cursor:pointer;flex-shrink:0}
  .menu-toggle svg,.menu-close svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round}.menu-close{margin-left:auto}
  .menu-toggle:focus-visible,.menu-close:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
  .mobile-menu{position:fixed;inset:0;width:100%;max-width:none;height:100dvh;max-height:none;margin:0;padding:0;border:0;border-radius:0;background:var(--sidebar);color:var(--text);overflow-y:auto;overscroll-behavior:contain}
  .mobile-menu::backdrop{background:var(--sidebar)}body:has(.mobile-menu[open]){overflow:hidden}
  .mobile-menu .side{display:flex;position:static;width:100%;height:auto;min-height:100%;overflow-y:visible;padding:calc(20px + env(safe-area-inset-top)) 0 calc(24px + env(safe-area-inset-bottom));border:0}
  .mobile-menu .brand{padding:0 24px 28px;font-size:28px;gap:12px}.mobile-menu .cup{width:44px;height:44px;flex:0 0 44px;background:none}.mobile-menu .cup::before{content:"🥤";font-size:36px}
  .mobile-menu h6{padding:0 24px;margin-bottom:12px;font-size:12px}.mobile-menu .ws{margin:0 24px 28px;padding:14px 16px;font-size:17px}
  .mobile-menu .nav{gap:4px}.mobile-menu .nav a,.mobile-menu .nav button{min-height:56px;padding:12px 14px;font-size:17px;gap:16px}.mobile-menu .nav a.sub{padding-left:52px}
  .mobile-menu .ic{width:22px;height:22px;flex:0 0 22px;border:0;opacity:1}.mobile-menu .foot{padding-top:24px}
  @media (max-width:980px){.side{display:none}.menu-toggle,.mobile-menu .menu-close{display:inline-flex}}
  @media (max-width:720px){.create-grid{grid-template-columns:1fr}.fields{grid-template-columns:1fr}}

  /* Card #311: Completed Goals and Mark as completed (tiles, bars and cups come from goals-visuals) */
  .goal-final{font-size:13px;color:var(--text);margin-top:12px;overflow-wrap:anywhere}
  .goal-final strong{font-weight:700;font-variant-numeric:tabular-nums}
  .term-tag.completed-tag{color:var(--success);border-color:var(--success);background:var(--success-tint)}
  :root[data-mode="light"] .term-tag.completed-tag{color:#15803D}
  .goal-item-completed .goal-cup .cup-wave{fill:var(--success)}
  .goal-item-completed .goal-cup .cup-straw{stroke:var(--success)}
  #edit-goal-form .modal-actions{flex-wrap:wrap}
  #edit-goal-form .modal-actions[hidden],.goal-complete-confirm[hidden]{display:none}
  .goal-complete-confirm{margin-top:20px}
  .goal-complete-msg{color:var(--text);font-size:14px;line-height:1.5;margin-bottom:12px;overflow-wrap:anywhere}
  #edit-goal-error.complete-error{color:var(--danger)}
  @media (max-width:700px){#edit-goal-form .modal-actions .btn{min-height:44px}}
  .goal-confetti{position:fixed;inset:0;pointer-events:none;overflow:hidden;z-index:1000;contain:strict}
  .goal-confetti i{position:absolute;top:0;display:block;border-radius:1px;will-change:transform}
</style>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<!-- Same look as the redesigned Overview (sidebar, sections, type) -->
<link rel="stylesheet" href="frontend/slushie-theme.css">
<link rel="stylesheet" href="frontend/remove-confirm.css">
<link rel="stylesheet" href="frontend/goals-visuals.css">
<?php appearance_head(); ?>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side">
    <div class="brand"><img class="wordmark" src="frontend/assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="frontend/assets/logo/cup-dark.png" alt="" width="24" height="40"><button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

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
      <a class="sub" href="wish-list.php">Wish List</a>
      <a href="subscriptions.php"><?= slushie_icon('subscriptions') ?>Subscriptions</a>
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

  <!-- ==================== MAIN ==================== -->
  <div class="main">
    <div class="topbar"><button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name">Goals</span><?php appearance_controls(); ?></div>
    <?php appearance_feedback(); ?>

    <div class="wrap">

      <div class="head head-row">
        <div>
          <h1>Goals</h1>
          <p>Track what you are saving toward.</p>
        </div>
        <button type="button" class="btn primary" id="new-goal-button">+ New goal</button>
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
              <span id="total-saved-amount" data-money-sum="<?= e(json_encode(array_column($goals, 'displaySavedAmount'))) ?>">—</span>
              <span class="of">of <span id="total-target-amount" data-money-sum="<?= e(json_encode(array_column($goals, 'displayTargetAmount'))) ?>">—</span></span>
            </div>
            <div class="sub"><span id="total-saved-pct"><?= pct($totalSaved, $totalTarget) ?></span>% of all goal targets</div>
          </div>

          <div class="tile" id="saved-this-month">
            <div class="lbl">Saved This Month</div>
            <div class="big"><?= isset($currency) ? e(money_format($savedThisMonth, $currency)) : '—' ?></div>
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
        <p class="empty" id="goals-empty"<?= (!$error && count($activeGoals) === 0) ? '' : ' hidden' ?>>No goals yet.</p>
        <ul class="goal-list">
          <?php foreach ($activeGoals as $g):
                $p           = $g['progressPercent'];
                $term        = $g['term'] === 'long' ? 'long' : 'short';
                $isEssential = !empty($g['isEssential']);
          ?>
            <li class="goal-item" data-goal-id="<?= (int) $g['id'] ?>" data-term="<?= $term ?>"
                data-essential="<?= $isEssential ? 'true' : 'false' ?>"
                data-saved="<?= (int) $g['saved'] ?>" data-target="<?= (int) $g['target'] ?>"
                data-display-saved="<?= e($g['displaySavedAmount']) ?>" data-display-target="<?= e($g['displayTargetAmount']) ?>"
                data-date="<?= e($g['target_date']) ?>" data-monthly="<?= e($g['monthly']) ?>">
              <div class="goal-main">
                <div class="goal-line">
                  <span class="goal-name"><?= e($g['name']) ?></span>
                  <span class="goal-amt"><?= e(money_format($g['displaySavedAmount'], $currency)) ?> <span class="of">of <?= e(money_format($g['displayTargetAmount'], $currency)) ?></span></span>
                </div>
                <div class="bar" role="progressbar" aria-label="<?= e($g['name']) ?> progress"
                     aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $p ?>">
                  <i class="<?= $p >= 100 ? 'done' : '' ?>" style="width:<?= $p ?>%"></i>
                </div>
                <div class="goal-meta">
                  <span class="term-tag <?= $term ?>"><?= $term === 'long' ? 'Long Term' : 'Short Term' ?></span>
                  <?php if ($isEssential): ?>
                    <span class="term-tag essential">Essential</span>
                  <?php endif; ?>
                  <span><?= $p ?>% complete</span>
                </div>
              </div>
              <div class="goal-actions">
                <button type="button" class="btn sm" data-goal-action="edit" aria-label="Edit <?= e($g['name']) ?>">Edit</button>
                <button type="button" class="btn sm danger" data-goal-action="remove" aria-label="Remove <?= e($g['name']) ?>">Remove</button>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>

      <!-- ---------------- COMPLETED GOALS (card #311) ---------------- -->
      <section class="card" id="goals-completed" aria-labelledby="goals-completed-title">
        <div class="ch"><h2 id="goals-completed-title">Completed Goals</h2></div>
        <p class="empty" id="goals-completed-empty"<?= (!$error && count($completedGoals) === 0) ? '' : ' hidden' ?>>No completed goals yet.</p>
        <ul class="goal-list goal-list-completed">
          <?php foreach ($completedGoals as $g):
                $p = $g['progressPercent'];
          ?>
            <li class="goal-item goal-item-completed" data-goal-id="<?= (int) $g['id'] ?>"
                data-display-saved="<?= e($g['displaySavedAmount']) ?>" data-display-target="<?= e($g['displayTargetAmount']) ?>">
              <div class="goal-main">
                <div class="goal-line">
                  <span class="goal-name"><?= e($g['name']) ?></span>
                </div>
                <div class="bar" role="progressbar" aria-label="<?= e($g['name']) ?> progress"
                     aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $p ?>">
                  <i class="done" style="width:<?= (int) $p ?>%"></i>
                </div>
                <p class="goal-final">Final total: <strong><?= e(money_format($g['displaySavedAmount'], $currency)) ?></strong> of <strong><?= e(money_format($g['displayTargetAmount'], $currency)) ?></strong></p>
                <div class="goal-meta">
                  <span class="term-tag completed-tag"><?= $g['completed_on'] !== null
                      ? 'Completed ' . e(date('M j, Y', strtotime($g['completed_on'])))
                      : 'Completed' ?></span>
                </div>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>

    </div>
  </div>
</div>

<!-- ==================== CREATE GOAL POP-UP ==================== -->
<div class="modal" id="create-goal-popup" role="dialog" aria-modal="true" aria-labelledby="create-goal-heading" hidden>
  <form class="modal-box wide" id="create-goal-form" novalidate>
    <h2 id="create-goal-heading">Create goal</h2>
    <p class="sub-line">Make room for what matters. Set a target and a plan to get there.</p>
    <div class="create-grid">
      <div class="fields">
        <div class="field full">
          <label for="goal-name">Goal name</label>
          <input type="text" id="goal-name" maxlength="100" placeholder="e.g. Travel fund" autocomplete="off">
          <p class="hint">Letters, numbers and spaces only.</p>
        </div>
        <div class="field">
          <label for="goal-amount">Goal amount (<span data-currency-label></span>)</label>
          <input type="text" id="goal-amount" data-money-input required autocomplete="off">
        </div>
        <div class="field">
          <label for="goal-start">Starting amount (<span data-currency-label></span>) <small>Optional</small></label>
          <input type="text" id="goal-start" data-money-input data-money-zero="true" autocomplete="off">
          <p class="hint">Already saved toward this goal.</p>
        </div>
        <div class="field">
          <label for="goal-date">Desired completion date <small>Optional</small></label>
          <input type="date" id="goal-date">
          <p class="hint">A date over a year away makes it a long term goal.</p>
        </div>
        <div class="field">
          <label for="goal-monthly">Monthly contribution (<span data-currency-label></span>) <small>Optional</small></label>
          <input type="text" id="goal-monthly" data-money-input autocomplete="off">
          <p class="hint">Only used for the plan preview.</p>
        </div>
        <div class="field full checkbox-field">
          <label class="checkbox-label" for="goal-essential">
            <input type="checkbox" id="goal-essential" name="isEssential">
            <span>Essential goal</span>
          </label>
        </div>
      </div>
      <div class="plan" aria-live="polite">
        <h3>Your savings plan</h3>
        <div class="plan-big" id="plan-title">Let's make a plan</div>
        <p id="plan-text">Add a goal amount and a target date. We'll recommend a monthly contribution to help you get there.</p>
      </div>
    </div>
    <p class="modal-error" id="create-goal-error" role="alert" hidden style="margin-top:16px"></p>
    <div class="modal-actions" style="margin-top:20px">
      <button type="button" class="btn" id="create-goal-cancel">Cancel</button>
      <button type="submit" class="btn primary" id="create-goal-submit">Create goal</button>
    </div>
  </form>
</div>

<!-- ==================== EDIT GOAL POP-UP ==================== -->
<div class="modal" id="edit-goal-popup" role="dialog" aria-modal="true" aria-labelledby="edit-goal-heading" hidden>
  <form class="modal-box wide" id="edit-goal-form" novalidate>
    <h2 id="edit-goal-heading">Edit Goal</h2>
    <p class="sub-line">Update this goal. Your changes are saved when you click Okay.</p>
    <div class="create-grid">
      <div class="fields">
        <div class="field full">
          <label for="edit-name">Goal name</label>
          <input type="text" id="edit-name" maxlength="100" placeholder="e.g. Travel fund" autocomplete="off">
          <p class="hint">Letters, numbers and spaces only.</p>
        </div>
        <div class="field">
          <label for="edit-amount">Goal amount (<span data-currency-label></span>)</label>
          <input type="text" id="edit-amount" data-money-input required autocomplete="off">
        </div>
        <div class="field">
          <label for="edit-saved">Total so far (<span data-currency-label></span>)</label>
          <input type="text" id="edit-saved" data-money-input data-money-zero="true" autocomplete="off">
          <p class="hint">Saved toward this goal so far.</p>
        </div>
        <div class="field">
          <label for="edit-date">Desired completion date <small>Optional</small></label>
          <input type="date" id="edit-date">
          <p class="hint">Clear the date to remove it.</p>
        </div>
        <div class="field">
          <label for="edit-monthly">Monthly contribution (<span data-currency-label></span>) <small>Optional</small></label>
          <input type="text" id="edit-monthly" data-money-input autocomplete="off">
          <p class="hint">Used for the plan preview.</p>
        </div>
        <div class="field full">
          <div class="term-row">
            <div><span>Current term</span><br><strong id="edit-goal-term"></strong></div>
            <button type="button" class="btn" id="edit-goal-change">Change Term</button>
          </div>
        </div>
        <div class="field full checkbox-field">
          <label class="checkbox-label" for="edit-essential">
            <input type="checkbox" id="edit-essential" name="isEssential">
            <span>Essential goal</span>
          </label>
        </div>
      </div>
      <div class="plan" aria-live="polite">
        <h3>Your savings plan</h3>
        <div class="plan-big" id="edit-plan-title">Let's make a plan</div>
        <p id="edit-plan-text">Add a goal amount and a target date. We'll recommend a monthly contribution to help you get there.</p>
      </div>
    </div>
    <p class="modal-error" id="edit-goal-error" role="alert" hidden style="margin-top:16px"></p>
    <div class="modal-actions" style="margin-top:20px">
      <button type="button" class="btn" id="edit-goal-complete">Mark as completed</button>
      <button type="button" class="btn" id="edit-goal-cancel">Cancel</button>
      <button type="submit" class="btn primary" id="edit-goal-okay">Okay</button>
    </div>
    <div class="goal-complete-confirm" id="edit-goal-complete-confirm" hidden>
      <p class="goal-complete-msg" id="edit-goal-complete-msg"></p>
      <div class="modal-actions">
        <button type="button" class="btn" id="edit-goal-complete-back">Go back</button>
        <button type="button" class="btn primary" id="edit-goal-complete-yes">Yes, mark completed</button>
      </div>
    </div>
  </form>
</div>

<!-- ==================== DELETE GOAL CONFIRMATION ==================== -->
<div class="modal" id="delete-goal-popup" role="alertdialog" aria-modal="true"
     aria-labelledby="delete-goal-heading" aria-describedby="delete-goal-text" hidden>
  <div class="modal-box remove-dialog">
    <h2 id="delete-goal-heading">Remove goal?</h2>
    <p class="remove-text" id="delete-goal-text"></p>
    <p class="remove-error" id="delete-goal-error" role="alert" hidden></p>
    <div class="remove-actions">
      <button type="button" class="btn" id="delete-goal-cancel">Cancel</button>
      <button type="button" class="btn danger solid" id="delete-goal-confirm">Remove</button>
    </div>
  </div>
</div>

<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a href="transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a href="budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a class="on" href="goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="mobile-menu" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>
<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>
<script>
const menu = document.getElementById('mobile-menu'), menuToggle = document.getElementById('menu-toggle');
const sidebar = document.querySelector('.side'), mobile = window.matchMedia('(max-width:980px)');
menuToggle.onclick = () => { menu.append(sidebar); menu.showModal(); menuToggle.setAttribute('aria-expanded','true'); document.getElementById('menu-close').focus(); };
document.getElementById('menu-close').onclick = () => menu.close();
// The phone bar's "more" button opens the same menu as the top-left menu button.
document.getElementById('bottom-more').onclick = () => menuToggle.onclick();
menu.onclose = () => { document.querySelector('.shell').prepend(sidebar); menuToggle.setAttribute('aria-expanded','false'); (mobile.matches ? menuToggle : sidebar.querySelector('a')).focus(); };
menu.onclick = event => { if (event.target.closest('a')) menu.close(); };
mobile.addEventListener('change', () => { if (!mobile.matches && menu.open) menu.close(); });
window.addEventListener('pageshow', () => { if (menu.open) menu.close(); else if (sidebar.parentElement === menu) menu.onclose(); });
</script>
<?php require __DIR__ . '/partials/money.php'; ?>
<script type="module">
import * as Money from './frontend/money.js';

function escapeHtml(str) {
  var div = document.createElement('div');
  div.textContent = str || '';
  return div.innerHTML;
}

function updateOverviewTotals() {
  var list = document.querySelector('#goals-list .goal-list');
  if (!list) return;
  var saved = [], target = [], savedUnits = 0n, targetUnits = 0n;
  // Card #311: completed goals still count toward the totals, as before the split.
  Array.prototype.forEach.call(document.querySelectorAll('#goals-list .goal-item, #goals-completed .goal-item'), function (li) {
    var s = li.getAttribute('data-display-saved') || '0';
    var t = li.getAttribute('data-display-target') || '0';
    saved.push(s);
    target.push(t);
    try {
      savedUnits += Money.units(s);
      targetUnits += Money.units(t);
    } catch (e) {}
  });

  var totalSavedEl = document.getElementById('total-saved-amount');
  var totalTargetEl = document.getElementById('total-target-amount');
  var totalPctEl = document.getElementById('total-saved-pct');

  if (totalSavedEl) totalSavedEl.textContent = Money.format(Money.add(saved));
  if (totalTargetEl) totalTargetEl.textContent = Money.format(Money.add(target));
  if (totalPctEl) {
    totalPctEl.textContent = targetUnits <= 0n ? 0 : Math.min(100, Number(savedUnits * 100n / targetUnits));
  }
}

function renderGoalItem(g) {
  var li = document.createElement('li');
  li.className = 'goal-item';
  li.setAttribute('data-goal-id', g.id);
  var term = g.term === 'long' ? 'long' : 'short';
  li.setAttribute('data-term', term);
  var isEssential = Boolean(g.isEssential);
  li.setAttribute('data-essential', isEssential ? 'true' : 'false');

  var savedDisplay = g.displaySavedAmount || g.savedAmount || '0.00';
  var targetDisplay = g.displayTargetAmount || g.targetAmount || '0.00';
  li.setAttribute('data-display-saved', savedDisplay);
  li.setAttribute('data-display-target', targetDisplay);
  if (g.targetDate) li.setAttribute('data-date', g.targetDate);
  var monthly = g.displayMonthlyContribution || g.monthlyContribution || '';
  if (monthly) li.setAttribute('data-monthly', monthly);

  var p = g.progressPercent;
  if (p === undefined || p === null) {
    try {
      var sUnits = Money.units(savedDisplay);
      var tUnits = Money.units(targetDisplay);
      p = tUnits <= 0n ? 0 : Math.min(100, Number(sUnits * 100n / tUnits));
    } catch (e) {
      p = 0;
    }
  }

  var savedFmt = Money.format(savedDisplay);
  var targetFmt = Money.format(targetDisplay);
  var essentialBadge = isEssential ? '<span class="term-tag essential">Essential</span>' : '';

  li.innerHTML =
    '<div class="goal-main">' +
      '<div class="goal-line">' +
        '<span class="goal-name">' + escapeHtml(g.name) + '</span>' +
        '<span class="goal-amt">' + savedFmt + ' <span class="of">of ' + targetFmt + '</span></span>' +
      '</div>' +
      '<div class="bar" role="progressbar" aria-label="' + escapeHtml(g.name) + ' progress"' +
           ' aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + p + '">' +
        '<i class="' + (p >= 100 ? 'done' : '') + '" style="width:' + p + '%"></i>' +
      '</div>' +
      '<div class="goal-meta">' +
        '<span class="term-tag ' + term + '">' + (term === 'long' ? 'Long Term' : 'Short Term') + '</span>' +
        essentialBadge +
        '<span>' + p + '% complete</span>' +
      '</div>' +
    '</div>' +
    '<div class="goal-actions">' +
      '<button type="button" class="btn sm" data-goal-action="edit" aria-label="Edit ' + escapeHtml(g.name) + '">Edit</button>' +
      '<button type="button" class="btn sm danger" data-goal-action="remove" aria-label="Remove ' + escapeHtml(g.name) + '">Remove</button>' +
    '</div>';

  return li;
}

// Card #311: "Oct 20, 2026" from "2026-10-20", same as PHP date('M j, Y').
var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
function formatDay(ymd) {
  var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(ymd || ''));
  return m ? MONTHS[Number(m[2]) - 1] + ' ' + Number(m[3]) + ', ' + m[1] : '';
}

function renderCompletedItem(g) {
  var savedDisplay = g.displaySavedAmount || g.savedAmount || '0.00';
  var targetDisplay = g.displayTargetAmount || g.targetAmount || '0.00';
  var p = Number(g.progressPercent);
  if (!isFinite(p)) {
    try {
      var tUnits = Money.units(targetDisplay);
      p = tUnits <= 0n ? 0 : Math.min(100, Number(Money.units(savedDisplay) * 100n / tUnits));
    } catch (e) { p = 0; }
  }
  p = Math.max(0, Math.min(100, Math.floor(p)));

  var li = document.createElement('li');
  li.className = 'goal-item goal-item-completed';
  li.setAttribute('data-goal-id', g.id);
  li.setAttribute('data-display-saved', savedDisplay);
  li.setAttribute('data-display-target', targetDisplay);

  var main = document.createElement('div');
  main.className = 'goal-main';
  var line = document.createElement('div');
  line.className = 'goal-line';
  var name = document.createElement('span');
  name.className = 'goal-name';
  name.textContent = g.name || '';
  line.appendChild(name);

  var bar = document.createElement('div');
  bar.className = 'bar';
  bar.setAttribute('role', 'progressbar');
  bar.setAttribute('aria-label', (g.name || '') + ' progress');
  bar.setAttribute('aria-valuemin', '0');
  bar.setAttribute('aria-valuemax', '100');
  bar.setAttribute('aria-valuenow', String(p));
  var fillEl = document.createElement('i');
  fillEl.className = 'done';
  fillEl.style.width = p + '%';
  bar.appendChild(fillEl);

  var final = document.createElement('p');
  final.className = 'goal-final';
  var savedStrong = document.createElement('strong');
  savedStrong.textContent = Money.format(savedDisplay);
  var targetStrong = document.createElement('strong');
  targetStrong.textContent = Money.format(targetDisplay);
  final.append('Final total: ', savedStrong, ' of ', targetStrong);

  var meta = document.createElement('div');
  meta.className = 'goal-meta';
  var pill = document.createElement('span');
  pill.className = 'term-tag completed-tag';
  var day = formatDay(g.completedOn);
  pill.textContent = day ? 'Completed ' + day : 'Completed';
  meta.appendChild(pill);

  main.append(line, bar, final, meta);
  li.appendChild(main);
  return li;
}

// Card #311: the Last Completed Goal tile, same rule as the PHP render.
function updateLastCompleted(goals) {
  var tile = document.getElementById('last-completed-goal');
  if (!tile) return;
  var last = null;
  goals.forEach(function (g) {
    if (g.completedOn && (last === null || String(g.completedOn) > String(last.completedOn))) { last = g; }
  });
  var big = tile.querySelector('.big');
  var sub = tile.querySelector('.sub');
  if (big) big.textContent = last ? (last.name || '') : 'None yet';
  if (sub) sub.textContent = last ? 'Completed ' + formatDay(last.completedOn) : 'Reach a goal to see it here';
}

function renderGoals(goals) {
  var list = document.querySelector('#goals-list .goal-list');
  var emptyEl = document.getElementById('goals-empty');
  var doneList = document.querySelector('#goals-completed .goal-list');
  var doneEmptyEl = document.getElementById('goals-completed-empty');
  if (!list) return;
  goals = goals || [];
  var active = goals.filter(function (g) { return g.isCompleted !== true; });
  var completed = goals.filter(function (g) { return g.isCompleted === true; });
  if (doneList) {
    doneList.innerHTML = '';
    completed.forEach(function (g) { doneList.appendChild(renderCompletedItem(g)); });
  }
  if (doneEmptyEl) doneEmptyEl.hidden = completed.length > 0;
  list.innerHTML = '';
  if (active.length === 0) {
    if (emptyEl) emptyEl.hidden = false;
  } else {
    if (emptyEl) emptyEl.hidden = true;
    active.forEach(function (g) {
      list.appendChild(renderGoalItem(g));
    });
  }
  // goals-visuals.js repaints every tile's cup when Your Goals changes; this empty
  // text node makes sure that happens even when Your Goals was and stays empty.
  list.appendChild(document.createTextNode(''));
  updateOverviewTotals();
  updateLastCompleted(goals);
}

function loadGoals() {
  return fetch('api/goals.php', {
    credentials: 'same-origin',
    headers: { 'Accept': 'application/json' }
  })
    .then(function (res) {
      if (!res.ok) throw res.status;
      return res.json();
    })
    .then(function (goals) {
      if (Array.isArray(goals)) {
        renderGoals(goals);
      }
      return goals;
    })
    .catch(function () {
      // Best effort load
    });
}

// Edit Goal pop-up logic
var editPopup = document.getElementById('edit-goal-popup');
var editForm  = document.getElementById('edit-goal-form');
var nameIn    = document.getElementById('edit-name');
var amtIn     = document.getElementById('edit-amount');
var savedIn   = document.getElementById('edit-saved');
var dateIn    = document.getElementById('edit-date');
var monthIn   = document.getElementById('edit-monthly');
var termEl    = document.getElementById('edit-goal-term');
var change    = document.getElementById('edit-goal-change');
var okay      = document.getElementById('edit-goal-okay');
var cancel    = document.getElementById('edit-goal-cancel');
var errEl     = document.getElementById('edit-goal-error');
var planTitle = document.getElementById('edit-plan-title');
var planText  = document.getElementById('edit-plan-text');
var editEssentialIn = document.getElementById('edit-essential');
var inputs    = [nameIn, amtIn, savedIn, dateIn, monthIn];
var item      = null;
var original  = null;
var pending   = null;

function label(t) { return t === 'long' ? 'Long Term' : 'Short Term'; }

function todayStr() {
  var d = new Date();
  return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

function renderPlan() {
  var target = Money.parse(amtIn.value);
  var saved = savedIn.value.trim() === '' ? '0' : Money.parse(savedIn.value, true);
  if (target === null || saved === null || Money.units(target) <= 0n) {
    planTitle.textContent = "Let's make a plan";
    planText.textContent = "Add a goal amount and a target date. We'll recommend a monthly contribution to help you get there.";
    return;
  }
  var remaining = Money.units(target) - Money.units(saved);
  if (remaining <= 0n) {
    planTitle.textContent = 'Already there';
    planText.textContent = 'Your total so far covers this goal.';
    return;
  }
  var monthly = Money.parse(monthIn.value);
  if (monthly !== null) {
    var contribution = Money.units(monthly);
    var months = Number((remaining + contribution - 1n) / contribution);
    planTitle.textContent = months + (months === 1 ? ' month' : ' months') + ' to go';
    planText.textContent = 'Saving ' + Money.format(monthly) + ' a month, you would reach ' + Money.format(target) + '.';
    return;
  }
  if (dateIn.value && dateIn.value > todayStr()) {
    var days = (new Date(dateIn.value + 'T00:00:00') - new Date(todayStr() + 'T00:00:00')) / 86400000;
    var m = Math.max(1, Math.ceil(days / 30.44));
    planTitle.textContent = Money.format(Money.ratio(Money.decimal(remaining), 1, m, true)) + ' a month';
    planText.textContent = 'Recommended to save ' + Money.format(Money.decimal(remaining)) + ' over ' + m + (m === 1 ? ' month.' : ' months.');
    return;
  }
  planTitle.textContent = Money.format(Money.decimal(remaining)) + ' left to save';
  planText.textContent = 'Add a target date to see a recommended monthly contribution.';
}

function openEdit(li) {
  item = li;
  editPopup._goalItem = li;
  original = {
    name:        li.querySelector('.goal-name').textContent,
    target:      li.getAttribute('data-display-target'),
    saved:       li.getAttribute('data-display-saved'),
    date:        li.getAttribute('data-date') || '',
    monthly:     li.getAttribute('data-monthly') || '',
    term:        li.getAttribute('data-term'),
    isEssential: li.getAttribute('data-essential') === 'true'
  };
  nameIn.value  = original.name;
  Money.prefill(amtIn, original.target);
  Money.prefill(savedIn, original.saved);
  dateIn.value  = original.date;
  delete monthIn.dataset.moneyOriginal;
  monthIn.value = '';
  if (original.monthly !== '') Money.prefill(monthIn, original.monthly);
  pending = original.term;
  termEl.textContent = label(pending);
  if (editEssentialIn) editEssentialIn.checked = original.isEssential;
  inputs.forEach(function (i) { i.removeAttribute('aria-invalid'); i.setCustomValidity(''); });
  errEl.hidden = true;
  okay.disabled = false;
  resetCompleteFooter();
  renderPlan();
  editPopup.hidden = false;
  nameIn.focus();
}

function closeEdit() {
  editPopup.hidden = true;
  item = null;
}

function fail(input, message) {
  input.setAttribute('aria-invalid', 'true');
  errEl.textContent = message;
  errEl.hidden = false;
  input.focus();
}

// Event delegation for the Edit and Remove buttons on any goal card
var goalsListCard = document.getElementById('goals-list');
if (goalsListCard) {
  goalsListCard.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-goal-action]');
    if (!btn) { return; }
    var li = btn.closest('.goal-item');
    if (!li) { return; }
    if (btn.getAttribute('data-goal-action') === 'edit') { openEdit(li); }
    else { openDeleteConfirm(li); }
  });
}

change.addEventListener('click', function () {
  pending = pending === 'long' ? 'short' : 'long';
  termEl.textContent = label(pending);
});

inputs.forEach(function (i) {
  i.addEventListener('input', function () {
    i.removeAttribute('aria-invalid');
    errEl.hidden = true;
    renderPlan();
  });
});

cancel.addEventListener('click', closeEdit);
editPopup.addEventListener('click', function (e) { if (e.target === editPopup) { closeEdit(); } });
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape' && !editPopup.hidden) { closeEdit(); }
});

editForm.addEventListener('submit', function (e) {
  e.preventDefault();
  if (!item || okay.disabled) { return; }
  inputs.forEach(function (i) { i.removeAttribute('aria-invalid'); });
  errEl.hidden = true;

  var name = nameIn.value.replace(/\s+/g, ' ').trim();
  if (!/^[A-Za-z0-9 ]{1,100}$/.test(name)) {
    return fail(nameIn, 'Goal name must be letters, numbers and spaces only.');
  }
  var target = Money.unchanged(amtIn) ? amtIn.value : Money.parse(amtIn.value, true);
  if (target === null || (!Money.unchanged(amtIn) && Money.units(target) <= 0n)) {
    return fail(amtIn, Money.inputError(amtIn) || 'Enter a goal amount above zero.');
  }
  var saved = Money.unchanged(savedIn) ? savedIn.value
    : savedIn.value.trim() === '' ? '0' : Money.parse(savedIn.value, true);
  if (saved === null || ((!Money.unchanged(amtIn) || !Money.unchanged(savedIn)) && Money.units(saved) > Money.units(target))) {
    return fail(savedIn, saved === null ? Money.inputError(savedIn) : 'Total so far cannot be more than the goal amount.');
  }
  if (dateIn.value && dateIn.value !== original.date && dateIn.value <= todayStr()) {
    return fail(dateIn, 'Pick a date in the future.');
  }
  var monthly = null;
  if (monthIn.value.trim() !== '') {
    monthly = Money.unchanged(monthIn) ? monthIn.value : Money.parse(monthIn.value);
    if (monthly === null) return fail(monthIn, Money.inputError(monthIn));
  }
  if (!editForm.reportValidity()) return;

  var body = {};
  if (name !== original.name) { body.name = name; }
  if (!Money.unchanged(amtIn)) { body.targetAmount = target; }
  if (!Money.unchanged(savedIn)) { body.savedAmount = saved; }
  if (dateIn.value !== original.date) { body.targetDate = dateIn.value === '' ? null : dateIn.value; }
  if (monthly === null && original.monthly !== '') { body.monthlyContribution = null; }
  else if (monthly !== null && !Money.unchanged(monthIn)) { body.monthlyContribution = monthly; }
  if (pending !== original.term) { body.term = pending; }
  if (editEssentialIn && editEssentialIn.checked !== original.isEssential) {
    body.isEssential = editEssentialIn.checked;
  }
  if (Object.keys(body).length === 0) { closeEdit(); return; }
  body.inputCurrency = Money.currency;

  okay.disabled = true;
  fetch('api/goals.php?id=' + encodeURIComponent(item.getAttribute('data-goal-id')), {
    method: 'PATCH',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body)
  })
    .then(function (res) {
      if (!res.ok) { throw res.status; }
      closeEdit();
      loadGoals();
    })
    .catch(function (status) {
      errEl.textContent = status === 401
        ? 'Your session expired. Please log in again.'
        : status === 409
          ? 'Currency changed. Reload the form and try again.'
        : status === 400
          ? 'Some of those details are not valid. Please check them and try again.'
          : 'Could not save the changes. Please try again.';
      errEl.hidden = false;
      okay.disabled = false;
    });
});

// Delete Goal confirmation
var deletePopup = document.getElementById('delete-goal-popup');
var deleteTextEl = document.getElementById('delete-goal-text');
var deleteErrEl = document.getElementById('delete-goal-error');
var deleteCancel = document.getElementById('delete-goal-cancel');
var deleteConfirmBtn = document.getElementById('delete-goal-confirm');
var deleteItem = null;

function openDeleteConfirm(current) {
  if (!current) { return; }
  deleteItem = current;
  deleteTextEl.textContent = 'Remove "' +
    deleteItem.querySelector('.goal-name').textContent + '"? This cannot be undone.';
  deleteErrEl.hidden = true;
  deleteConfirmBtn.disabled = false;
  deleteCancel.disabled = false;
  editPopup.hidden = true;
  deletePopup.hidden = false;
  deleteCancel.focus();
}

function closeDelete() {
  deletePopup.hidden = true;
  deleteItem = null;
}

deleteCancel.addEventListener('click', closeDelete);
deletePopup.addEventListener('click', function (e) { if (e.target === deletePopup && !deleteConfirmBtn.disabled) { closeDelete(); } });
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape' && !deletePopup.hidden && !deleteConfirmBtn.disabled) { closeDelete(); }
});

deleteConfirmBtn.addEventListener('click', function () {
  var target = deleteItem;
  if (!target) { return; }
  deleteConfirmBtn.disabled = true;
  deleteCancel.disabled = true;
  deleteErrEl.hidden = true;

  fetch('api/goals.php?id=' + encodeURIComponent(target.getAttribute('data-goal-id')), {
    method: 'DELETE',
    credentials: 'same-origin'
  })
    .then(function (res) {
      if (!res.ok) { throw res.status; }
      target.parentNode.removeChild(target);
      updateOverviewTotals();
      var list = document.querySelector('#goals-list .goal-list');
      if (list && list.querySelectorAll('.goal-item').length === 0) {
        var emptyEl = document.getElementById('goals-empty');
        if (emptyEl) emptyEl.hidden = false;
      }
      closeDelete();
    })
    .catch(function (status) {
      deleteErrEl.textContent = status === 401
        ? 'Your session expired. Please log in again.'
        : 'Could not remove the goal. Please try again.';
      deleteErrEl.hidden = false;
      deleteConfirmBtn.disabled = false;
      deleteCancel.disabled = false;
    });
});

// Create Goal pop-up logic
var createPopup = document.getElementById('create-goal-popup');
var createForm  = document.getElementById('create-goal-form');
var createNameIn = document.getElementById('goal-name');
var createAmtIn  = document.getElementById('goal-amount');
var createStartIn = document.getElementById('goal-start');
var createDateIn = document.getElementById('goal-date');
var createMonthIn = document.getElementById('goal-monthly');
var createEssentialIn = document.getElementById('goal-essential');
var createErrEl  = document.getElementById('create-goal-error');
var createSubmit = document.getElementById('create-goal-submit');
var createPlanTitle = document.getElementById('plan-title');
var createPlanText  = document.getElementById('plan-text');
var createInputs = [createNameIn, createAmtIn, createStartIn, createDateIn, createMonthIn];

function renderCreatePlan() {
  var target = Money.parse(createAmtIn.value);
  var start = createStartIn.value.trim() === '' ? '0' : Money.parse(createStartIn.value, true);
  if (target === null || start === null || Money.units(target) <= 0n) {
    createPlanTitle.textContent = "Let's make a plan";
    createPlanText.textContent = "Add a goal amount and a target date. We'll recommend a monthly contribution to help you get there.";
    return;
  }
  var remaining = Money.units(target) - Money.units(start);
  if (remaining <= 0n) {
    createPlanTitle.textContent = 'Already there';
    createPlanText.textContent = 'Your starting amount covers this goal, so it will be marked completed.';
    return;
  }
  var monthly = Money.parse(createMonthIn.value);
  if (monthly !== null) {
    var contribution = Money.units(monthly);
    var months = Number((remaining + contribution - 1n) / contribution);
    createPlanTitle.textContent = months + (months === 1 ? ' month' : ' months') + ' to go';
    createPlanText.textContent = 'Saving ' + Money.format(monthly) + ' a month, you would reach ' + Money.format(target) + '.';
    return;
  }
  if (createDateIn.value && createDateIn.value > todayStr()) {
    var days = (new Date(createDateIn.value + 'T00:00:00') - new Date(todayStr() + 'T00:00:00')) / 86400000;
    var m = Math.max(1, Math.ceil(days / 30.44));
    createPlanTitle.textContent = Money.format(Money.ratio(Money.decimal(remaining), 1, m, true)) + ' a month';
    createPlanText.textContent = 'Recommended to save ' + Money.format(Money.decimal(remaining)) + ' over ' + m + (m === 1 ? ' month.' : ' months.');
    return;
  }
  createPlanTitle.textContent = Money.format(Money.decimal(remaining)) + ' left to save';
  createPlanText.textContent = 'Add a target date to see a recommended monthly contribution.';
}

function openCreate() {
  createForm.reset();
  if (createEssentialIn) createEssentialIn.checked = false;
  createInputs.forEach(function (i) { i.removeAttribute('aria-invalid'); i.setCustomValidity(''); });
  createErrEl.hidden = true;
  createDateIn.min = todayStr();
  renderCreatePlan();
  createPopup.hidden = false;
  createNameIn.focus();
}

function closeCreate() {
  createPopup.hidden = true;
}

document.getElementById('new-goal-button').addEventListener('click', openCreate);
document.getElementById('create-goal-cancel').addEventListener('click', closeCreate);
createPopup.addEventListener('click', function (e) { if (e.target === createPopup) { closeCreate(); } });
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape' && !createPopup.hidden) { closeCreate(); }
});
createInputs.forEach(function (i) {
  i.addEventListener('input', function () {
    i.removeAttribute('aria-invalid');
    createErrEl.hidden = true;
    renderCreatePlan();
  });
});

function failCreate(input, message) {
  input.setAttribute('aria-invalid', 'true');
  createErrEl.textContent = message;
  createErrEl.hidden = false;
  input.focus();
}

createForm.addEventListener('submit', function (e) {
  e.preventDefault();
  if (createSubmit.disabled) return;
  createInputs.forEach(function (i) { i.removeAttribute('aria-invalid'); });
  createErrEl.hidden = true;

  var name = createNameIn.value.replace(/\s+/g, ' ').trim();
  if (!/^[A-Za-z0-9 ]{1,100}$/.test(name)) {
    return failCreate(createNameIn, 'Goal name must be letters, numbers and spaces only.');
  }
  var target = Money.parse(createAmtIn.value);
  if (target === null || Money.units(target) <= 0n) {
    return failCreate(createAmtIn, Money.inputError(createAmtIn));
  }
  var start = createStartIn.value.trim() === '' ? '0' : Money.parse(createStartIn.value, true);
  if (start === null || Money.units(start) > Money.units(target)) {
    return failCreate(createStartIn, start === null ? Money.inputError(createStartIn) : 'Starting amount cannot be more than the goal amount.');
  }
  if (createDateIn.value && createDateIn.value <= todayStr()) {
    return failCreate(createDateIn, 'Pick a date in the future.');
  }

  if (createMonthIn.value.trim() && Money.parse(createMonthIn.value) === null) {
    return failCreate(createMonthIn, Money.inputError(createMonthIn));
  }
  if (!createForm.reportValidity()) return;

  var body = {
    name: name,
    targetAmount: target,
    startingAmount: start,
    inputCurrency: Money.currency,
    isEssential: createEssentialIn ? Boolean(createEssentialIn.checked) : false
  };
  if (createDateIn.value) { body.targetDate = createDateIn.value; }

  createSubmit.disabled = true;
  fetch('api/goals.php', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body)
  })
    .then(function (res) {
      if (!res.ok) { throw res.status; }
      closeCreate();
      loadGoals();
    })
    .catch(function (status) {
      createErrEl.textContent = status === 401
        ? 'Your session expired. Please log in again.'
        : status === 409
          ? 'Currency changed. Reload the form and try again.'
          : status === 400
          ? 'Some of those details are not valid. Please check them and try again.'
          : 'Could not create the goal. Please try again.';
      createErrEl.hidden = false;
      createSubmit.disabled = false;
    });
});

// Card #311: Mark as completed, with an in-place confirm in the Edit Goal footer
var editFooter      = editForm.querySelector('.modal-actions');
var completeBtn     = document.getElementById('edit-goal-complete');
var completeConfirm = document.getElementById('edit-goal-complete-confirm');
var completeMsg     = document.getElementById('edit-goal-complete-msg');
var completeBack    = document.getElementById('edit-goal-complete-back');
var completeYes     = document.getElementById('edit-goal-complete-yes');
var completeBusy    = false;
var COMPLETE_ERROR  = 'Could not mark this goal as completed. Please try again.';

function clearCompleteError() {
  errEl.classList.remove('complete-error');
}

function resetCompleteFooter() {
  completeConfirm.hidden = true;
  editFooter.hidden = false;
  completeBack.disabled = false;
  completeYes.disabled = false;
  clearCompleteError();
}

completeBtn.addEventListener('click', function () {
  var current = editPopup._goalItem;
  if (!current || completeBusy) return;
  errEl.hidden = true;
  clearCompleteError();
  completeMsg.textContent = "You've saved " + Money.format(current.getAttribute('data-display-saved') || '0') +
    ' of ' + Money.format(current.getAttribute('data-display-target') || '0') +
    '. Are you sure you want to mark it as completed?';
  editFooter.hidden = true;
  completeConfirm.hidden = false;
  completeBack.focus();
});

completeBack.addEventListener('click', function () {
  if (completeBusy) return;
  resetCompleteFooter();
  completeBtn.focus();
});

// Other messages in #edit-goal-error keep the page's usual color.
editForm.addEventListener('submit', clearCompleteError);
editForm.addEventListener('input', clearCompleteError);

completeYes.addEventListener('click', function () {
  var current = editPopup._goalItem;
  if (!current || completeBusy) return;
  completeBusy = true;
  completeBack.disabled = true;
  completeYes.disabled = true;
  errEl.hidden = true;

  fetch('api/goals.php?id=' + encodeURIComponent(current.getAttribute('data-goal-id')), {
    method: 'PATCH',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ completed: true })
  })
    .then(function (res) {
      if (!res.ok) { throw res.status; }
      return res.json();
    })
    .then(function (data) {
      if (!data || typeof data !== 'object' || data.error || data.isCompleted !== true) { throw 'not completed'; }
      completeBusy = false;
      playConfetti();
      if (editPopup._goalItem === current) {
        resetCompleteFooter();
        if (!editPopup.hidden) closeEdit();
      }
      loadGoals();
    })
    .catch(function () {
      completeBusy = false;
      // Only report it while the pop-up is still showing this goal.
      if (editPopup.hidden || editPopup._goalItem !== current) { resetCompleteFooter(); return; }
      resetCompleteFooter();
      errEl.textContent = COMPLETE_ERROR;
      errEl.classList.add('complete-error');
      errEl.hidden = false;
      completeBtn.focus();
    });
});

// A short confetti burst over the whole screen, removed after about 2 seconds.
function playConfetti() {
  var layer = document.createElement('div');
  layer.className = 'goal-confetti';
  layer.setAttribute('aria-hidden', 'true');
  var colors = ['var(--accent-fill, var(--accent))', '#22C55E', '#9B8AFB', '#48BBF5', '#FACC15', '#FFFFFF'];
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var width = window.innerWidth, height = window.innerHeight;
  var count = reduce ? 40 : 120;
  for (var n = 0; n < count; n++) {
    var piece = document.createElement('i');
    var w = 6 + Math.floor(Math.random() * 5);
    var h = Math.random() < 0.5 ? w : 6 + Math.floor(Math.random() * 5);
    piece.style.width = w + 'px';
    piece.style.height = h + 'px';
    piece.style.background = colors[n % colors.length];
    piece.style.left = (Math.random() * 100) + '%';
    if (reduce) {
      piece.style.transform = 'translateY(' + Math.round(Math.random() * (height - 12)) + 'px) rotate(' + Math.round(Math.random() * 90) + 'deg)';
    } else if (piece.animate) {
      var drift = (Math.random() - 0.5) * width * 0.25;
      var spin = (Math.random() < 0.5 ? -1 : 1) * (360 + Math.random() * 540);
      piece.animate([
        { transform: 'translate(0, -20px) rotate(0deg)', opacity: 1 },
        { transform: 'translate(' + drift + 'px, ' + (height + 20) + 'px) rotate(' + spin + 'deg)', opacity: 0.9 }
      ], { duration: 1400 + Math.random() * 600, delay: Math.random() * 250, easing: 'cubic-bezier(.25,.6,.45,1)', fill: 'both' });
    }
    layer.appendChild(piece);
  }
  document.body.appendChild(layer);
  if (reduce && layer.animate) {
    layer.animate([{ opacity: 0 }, { opacity: 1, offset: 0.3 }, { opacity: 1, offset: 0.7 }, { opacity: 0 }],
      { duration: 1600, easing: 'ease-in-out', fill: 'both' });
  }
  setTimeout(function () { layer.remove(); }, 2100);
}

// Load goals dynamically on page load to support network interception
loadGoals();
</script>
<script type="module" src="frontend/goals-visuals.js"></script>
<script type="module" src="frontend/avatar.js"></script>
</body>
</html>
