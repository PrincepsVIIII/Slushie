<?php
/**
 * Slushie - Wish List
 * Card #261: lists the items a user is saving up for and adds new ones
 * (blocks user story #81). Gets and saves items through api/wishlist.php (#262).
 * Card #291: each item has a Remove button that opens a Remove Wish List Item
 * window; Remove Item sends DELETE api/wishlist.php (#292) and reloads the list.
 * Card #289: each item has an Edit button that opens an Edit Wish List Item
 * window filled in with the item's name and price; Save Changes sends PATCH
 * api/wishlist.php (#290) and reloads the list (blocks user story #287).
 *
 * Follows the Figma "Wish List - Desktop" and "Add Wish List Item - Desktop"
 * frames: a total value card, an Item / Price / Date added table, and an
 * Add Item dialog. Reuses the sidebar and styles from the other pages, with
 * Wish List as the active item under Goals. Item names come from user data,
 * so they are only ever written with textContent (never innerHTML).
 */

declare(strict_types=1);

require_once __DIR__ . '/partials/appearance.php';

require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/auth/session.php';
require_once __DIR__ . '/partials/icons.php';

// Logged-out visitors go to this folder's login page, same as the other pages.
if (auth_user_id() === null) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    header('Location: ' . $base . '/frontend/login.php', true, 303);
    exit;
}
$userId = auth_require_login();

/** Escape a value for safe output inside HTML. */
function e(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

$username = 'there';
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
} catch (Throwable $ex) {
    error_log('Slushie wish list page error: ' . $ex->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Wish List · Slushie</title>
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

  /* ---------------- sidebar ---------------- */
  .side{width:212px;flex:0 0 212px;background:var(--sidebar);
        border-right:1px solid var(--border);display:flex;flex-direction:column;padding:18px 0}
  /* Keep the sidebar pinned to the window so it looks and sits the same on every page,
     however long the page is, and reserve the scrollbar space so nothing shifts sideways. */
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
  .topbar{display:flex;align-items:center;justify-content:space-between;gap:12px;
          padding:12px 26px;border-bottom:1px solid var(--border);color:var(--muted)}
  .topbar .page-name{margin-right:auto}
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
  .wrap{padding:26px;max-width:1240px;width:100%}
  .head{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;margin-bottom:22px}
  .head h1{font-size:25px;font-weight:600;margin-bottom:3px}
  .head p{color:var(--muted)}
  .btns{display:flex;gap:9px;flex-shrink:0}
  .btn{display:inline-block;padding:8px 15px;border-radius:7px;
       border:1px solid var(--border);background:var(--raised);
       color:var(--text);font-size:13px;cursor:pointer;font-family:inherit}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent,#1a0f0a);font-weight:600}
  .btn.sm{padding:5px 11px;font-size:12px}
  .btn.danger{color:var(--accent)}

  .err{background:var(--accent-tint);border:1px solid var(--accent);color:var(--accent);
       padding:14px 17px;border-radius:11px;margin-bottom:18px}

  .card{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:17px 19px}
  .card .ch{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:16px}
  .card .ch h2{font-size:15px;font-weight:600}

  /* ---------------- wish list (card #261) ---------------- */
  .topbar .crumb{color:var(--subtle)}
  .topbar .crumb b{color:var(--text);font-weight:500}
  .btn.add{display:inline-flex;align-items:center;gap:7px;padding:9px 16px}
  .btn.add span{font-size:16px;line-height:1}
  .btn:focus-visible,.wl-dialog input:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
  .wl-summary{display:flex;align-items:center;gap:28px;margin-bottom:18px}
  .wl-summary .lbl{font-size:10px;letter-spacing:.7px;color:var(--subtle);text-transform:uppercase;margin-bottom:8px}
  .wl-summary .big{font-size:29px;font-weight:600;letter-spacing:-.5px;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}
  .wl-summary .sub{color:var(--muted);font-size:12px;margin-top:5px}
  .wl-summary .divider{width:1px;align-self:stretch;background:var(--border)}
  .wl-summary .recent{min-width:0}
  .wl-summary .recent .name{font-weight:600;margin:4px 0;overflow-wrap:anywhere}
  .wl-summary .recent small{color:var(--muted);font-size:12px}
  .wl-table{padding:0}
  .wl-head,.wl-row{display:grid;grid-template-columns:minmax(0,1fr) 160px 170px;gap:16px;align-items:center;padding:0 19px}
  .wl-head{min-height:44px;border-bottom:1px solid var(--border);font-size:10px;letter-spacing:.7px;text-transform:uppercase;color:var(--subtle)}
  .wl-row{min-height:58px;border-bottom:1px solid var(--border)}
  .wl-row:last-child{border-bottom:0}
  .wl-item{display:flex;align-items:center;gap:12px;min-width:0}
  .wl-item .tag{width:30px;height:30px;flex:0 0 30px;border-radius:7px;background:var(--raised);display:flex;align-items:center;justify-content:center;color:var(--accent)}
  .wl-item .tag svg{width:15px;height:15px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
  .wl-item .name{font-weight:500;overflow-wrap:anywhere}
  .wl-price{font-weight:600;font-variant-numeric:tabular-nums}
  .wl-date{color:var(--muted)}
  .wl-note{color:var(--muted);padding:28px 19px;text-align:center}
  .wl-note strong{display:block;color:var(--text);font-weight:600;margin-bottom:4px}
  .wl-dialog{margin:auto;width:min(420px,calc(100% - 32px));max-height:calc(100dvh - 32px);overflow-y:auto;padding:22px;border:1px solid var(--border);border-radius:11px;background:var(--surface);color:var(--text)}
  .wl-dialog::backdrop{background:var(--dialog-overlay)}
  .wl-dialog .dh{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:18px}
  .wl-dialog h2{font-size:17px;font-weight:600;margin-bottom:4px}
  .wl-dialog .dh p{color:var(--muted);font-size:13px}
  .wl-dialog .x{width:44px;height:44px;flex:0 0 44px;border-radius:7px;border:1px solid var(--border);background:var(--raised);color:var(--text);font-size:16px;cursor:pointer}
  .wl-dialog label{display:block;font-size:12px;color:var(--muted);margin:0 0 6px}
  .wl-dialog .field{margin-bottom:14px}
  .wl-dialog input{width:100%;min-height:44px;padding:10px 12px;border:1px solid var(--border);border-radius:7px;background:var(--raised);color:var(--text);font:inherit;font-size:16px}
  .wl-dialog .money{position:relative}
  .wl-dialog .money span{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--muted);font-size:13px;pointer-events:none}
  .wl-dialog .money input{padding-left:var(--prefix-pad,52px)}
  .wl-dialog .hint{color:var(--subtle);font-size:12px}
  .wl-dialog .derr{margin-top:12px;padding:10px 12px;border:1px solid var(--accent);border-radius:7px;background:var(--accent-tint);color:var(--accent);font-size:13px}
  .wl-dialog .actions{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:9px;margin-top:18px}
  .wl-dialog .actions .btn{min-height:44px}
  #wl-save:disabled{opacity:.6;cursor:progress}
  /* Remove item (card #291) */
  .wl-row .wl-remove{margin-top:10px;min-height:36px;padding:6px 14px}
  .wl-dialog .confirm{color:var(--text);font-size:14px;overflow-wrap:anywhere}
  #wl-remove-confirm:disabled,#wl-remove-cancel:disabled{opacity:.6;cursor:progress}
  @media (max-width:600px){.wl-row .wl-remove{min-height:44px}}
  /* Edit item (card #289) */
  .wl-row .wl-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
  .wl-row .wl-actions .wl-remove,.wl-row .wl-actions .wl-edit{margin-top:0;min-height:36px;padding:6px 14px}
  #wl-edit-save:disabled{opacity:.6;cursor:progress}
  @media (max-width:600px){.wl-row .wl-actions .wl-edit,.wl-row .wl-actions .wl-remove{min-height:44px}}


  /* ---------------- cost in hours ---------------- */
  .wlh-result{margin:4px 0 0;font-size:15px;overflow-wrap:anywhere}
  .wlh-result:empty{display:none}
  .wlh-result.bad{color:var(--accent)}
  .wlh-result small{display:block;margin-top:4px;color:var(--muted);font-size:12px}

  @media (max-width:980px){
    .side{display:none}
    .menu-toggle,.mobile-menu .menu-close{display:inline-flex}
    .head{flex-wrap:wrap}
    .wl-head,.wl-row{grid-template-columns:minmax(0,1fr) 120px 140px}
  }
  /* Phones: the summary stacks, and each item shows its price and date under the name. */
  @media (max-width:600px){
    .wl-summary{flex-direction:column;align-items:flex-start;gap:16px}
    .wl-summary .divider{width:100%;height:1px}
    .wl-head{display:none}
    .wl-row{grid-template-columns:minmax(0,1fr) auto;row-gap:2px;padding:12px 16px}
    .wl-item{grid-row:span 2}
    .wl-price{text-align:right}
    .wl-date{grid-column:2;text-align:right;font-size:12px}
  }
</style>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<!-- Same look as the redesigned Overview (sidebar, sections, type) -->
<link rel="stylesheet" href="frontend/slushie-theme.css">
<link rel="stylesheet" href="frontend/wish-list-visuals.css">
<?php appearance_head(); ?>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side" id="sidebar">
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
      <a href="goals.php"><?= slushie_icon('goals') ?>Goals</a>
      <a class="sub" href="financial-planning.php">Financial Planning</a>
      <a class="sub on" href="wish-list.php" aria-current="page">Wish List</a>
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
    <div class="topbar"><button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name crumb">Goals / <b>Wish List</b></span><?php appearance_controls(); ?></div>
    <?php appearance_feedback(); ?>

    <div class="wrap">
      <div class="head">
        <div>
          <h1>Wish List</h1>
          <p>Things you're saving up for, all in one place</p>
        </div>
        <div class="btns">
          <button type="button" class="btn add" id="wlh-open" aria-haspopup="dialog">Cost in hours</button>
          <button type="button" class="btn primary add" id="wl-open" aria-haspopup="dialog"><span aria-hidden="true">+</span>Add Item</button>
        </div>
      </div>

      <!-- ---------------- TOTAL + MOST RECENT ---------------- -->
      <div class="card wl-summary" id="wl-summary" aria-live="polite">
        <div>
          <div class="lbl">Total wish list value</div>
          <div class="big" id="wl-total">&mdash;</div>
          <div class="sub" id="wl-count">&nbsp;</div>
        </div>
        <div class="divider" aria-hidden="true"></div>
        <div class="recent">
          <small>Most recent</small>
          <div class="name" id="wl-recent-name">&mdash;</div>
          <small id="wl-recent-date">&nbsp;</small>
        </div>
      </div>

      <!-- ---------------- ITEMS ---------------- -->
      <div class="card wl-table">
        <div class="wl-head" aria-hidden="true"><div>Item</div><div>Price</div><div>Date added</div></div>
        <div id="wl-rows"><div class="wl-note">Loading your wish list…</div></div>
      </div>
    </div>
  </div>
</div>

<!-- ---------------- COST IN HOURS ---------------- -->
<dialog class="wl-dialog" id="wlh-dialog" aria-labelledby="wlh-title">
  <form id="wlh-form" novalidate>
    <div class="dh">
      <div>
        <h2 id="wlh-title">Cost in hours</h2>
        <p>See how many hours of work an item costs.</p>
      </div>
      <button type="button" class="x" id="wlh-close" aria-label="Close">&times;</button>
    </div>
    <div class="field">
      <label for="wlh-wage">Your hourly wage</label>
      <div class="money"><span aria-hidden="true">$</span><input id="wlh-wage" type="text" inputmode="decimal" autocomplete="off" style="--prefix-pad:28px"></div>
    </div>
    <div class="field">
      <label for="wlh-price">Item price</label>
      <div class="money"><span aria-hidden="true">$</span><input id="wlh-price" type="text" inputmode="decimal" autocomplete="off" style="--prefix-pad:28px"></div>
    </div>
    <div class="wlh-result" id="wlh-result" role="status" aria-live="polite"></div>
    <div class="actions">
      <button type="button" class="btn" id="wlh-cancel">Close</button>
      <button type="submit" class="btn primary" id="wlh-calc">Calculate</button>
    </div>
  </form>
</dialog>

<!-- ---------------- ADD WISH LIST ITEM ---------------- -->
<dialog class="wl-dialog" id="wl-dialog" aria-labelledby="wl-title">
  <form id="wl-form" novalidate>
    <div class="dh">
      <div>
        <h2 id="wl-title">Add Wish List Item</h2>
        <p>Save something you want to buy later.</p>
      </div>
      <button type="button" class="x" id="wl-close" aria-label="Close">&times;</button>
    </div>
    <div class="field">
      <label for="wl-name">Item name</label>
      <input id="wl-name" name="name" type="text" maxlength="100" autocomplete="off">
    </div>
    <div class="field">
      <label for="wl-price">Price</label>
      <div class="money"><span id="wl-currency" aria-hidden="true"></span><input id="wl-price" name="price" type="text" inputmode="decimal" autocomplete="off"></div>
    </div>
    <p class="hint">The date added is set automatically.</p>
    <div class="derr" id="wl-error" role="alert" hidden></div>
    <div class="actions">
      <button type="button" class="btn" id="wl-cancel">Cancel</button>
      <button type="submit" class="btn primary" id="wl-save">Add Item</button>
    </div>
  </form>
</dialog>

<!-- ---------------- EDIT WISH LIST ITEM (card #289) ---------------- -->
<dialog class="wl-dialog" id="wl-edit-dialog" aria-labelledby="wl-edit-title">
  <form id="wl-edit-form" novalidate>
    <div class="dh">
      <div>
        <h2 id="wl-edit-title">Edit Wish List Item</h2>
        <p>Change the item's name or price.</p>
      </div>
      <button type="button" class="x" id="wl-edit-close" aria-label="Close">&times;</button>
    </div>
    <div class="field">
      <label for="wl-edit-name">Item name</label>
      <input id="wl-edit-name" name="name" type="text" maxlength="100" autocomplete="off">
    </div>
    <div class="field">
      <label for="wl-edit-price">Price</label>
      <div class="money"><span id="wl-edit-currency" aria-hidden="true"></span><input id="wl-edit-price" name="price" type="text" inputmode="decimal" autocomplete="off"></div>
    </div>
    <p class="hint">The date added stays the same.</p>
    <div class="derr" id="wl-edit-error" role="alert" hidden></div>
    <div class="actions">
      <button type="button" class="btn" id="wl-edit-cancel">Cancel</button>
      <button type="submit" class="btn primary" id="wl-edit-save">Save Changes</button>
    </div>
  </form>
</dialog>

<!-- ---------------- REMOVE WISH LIST ITEM (card #291) ---------------- -->
<dialog class="wl-dialog" id="wl-remove-dialog" aria-labelledby="wl-remove-title" aria-describedby="wl-remove-text">
  <div class="dh">
    <h2 id="wl-remove-title">Remove Wish List Item</h2>
  </div>
  <p class="confirm" id="wl-remove-text"></p>
  <div class="derr" id="wl-remove-error" role="alert" hidden></div>
  <div class="actions">
    <button type="button" class="btn" id="wl-remove-cancel">Cancel</button>
    <button type="button" class="btn primary" id="wl-remove-confirm">Remove Item</button>
  </div>
</dialog>

<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a href="transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a href="budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a class="on" href="goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="mobile-menu" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>
<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>
<script type="module">
const menu = document.getElementById('mobile-menu'), menuToggle = document.getElementById('menu-toggle');
const sidebar = document.querySelector('.side'), mobile = window.matchMedia('(max-width:980px)');
if (menuToggle && menu && sidebar) {
  menuToggle.onclick = () => { menu.append(sidebar); menu.showModal(); menuToggle.setAttribute('aria-expanded','true'); const c = document.getElementById('menu-close'); if (c) c.focus(); };
  const menuClose = document.getElementById('menu-close');
  if (menuClose) menuClose.onclick = () => menu.close();
  // The phone bar's "more" button opens the same menu as the top-left menu button.
  const bottomMore = document.getElementById('bottom-more');
  if (bottomMore) bottomMore.onclick = () => menuToggle.onclick();
  menu.onclose = () => { document.querySelector('.shell').prepend(sidebar); menuToggle.setAttribute('aria-expanded','false'); (mobile.matches ? menuToggle : sidebar.querySelector('a')).focus(); };
  menu.onclick = event => { if (event.target.closest('a')) menu.close(); };
  mobile.addEventListener('change', () => { if (!mobile.matches && menu.open) menu.close(); });
  window.addEventListener('pageshow', () => { if (menu.open) menu.close(); else if (sidebar.parentElement === menu) menu.onclose(); });
}

// ---------------- Wish list (card #261) ----------------
const $ = id => document.getElementById(id);
const API = 'api/wishlist.php';
const NAME_MAX = 100;
const dateFormat = new Intl.DateTimeFormat('en-US', {month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC'});
const TAG = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>';
let currency = 'USD';

const label = code => code === 'SLUSHIE' ? 'Slushies' : code;
/** "1234.50" -> "1,234.50 USD", the same style as the rest of Slushie. */
function money(value, code = currency) {
  const [whole, fraction] = String(value).split('.');
  return whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (fraction === undefined ? '' : '.' + fraction) + ' ' + label(code);
}
const added = iso => 'Added ' + dateFormat.format(new Date(iso + 'T00:00:00Z'));

function render(data) {
  currency = data.currency || 'USD';
  $('wl-currency').textContent = label(currency);
  $('wl-total').textContent = money(data.total);
  const count = data.items.length;
  $('wl-count').textContent = 'Across ' + count + ' saved ' + (count === 1 ? 'item' : 'items');
  const newest = data.items[0];
  $('wl-recent-name').textContent = newest ? newest.name : 'Nothing saved yet';
  $('wl-recent-date').textContent = newest ? added(newest.added_at) : '';

  const rows = $('wl-rows');
  if (!count) {
    const note = document.createElement('div');
    note.className = 'wl-note';
    note.innerHTML = '<strong>Your wish list is empty.</strong>Click Add Item to save something you want to buy later.';
    rows.replaceChildren(note);
    return;
  }
  rows.replaceChildren(...data.items.map(item => {
    const row = document.createElement('div');
    row.className = 'wl-row';
    row.innerHTML = '<div class="wl-item"><span class="tag">' + TAG + '</span><span class="name"></span></div><div class="wl-price"></div><div class="wl-date"></div>' +
      '<div class="wl-actions"><button type="button" class="btn sm wl-edit" aria-haspopup="dialog">Edit</button>' +
      '<button type="button" class="btn sm danger wl-remove" aria-haspopup="dialog">Remove</button></div>';
    row.querySelector('.name').textContent = item.name;
    row.querySelector('.wl-price').textContent = money(item.price);
    row.querySelector('.wl-date').textContent = added(item.added_at);
    const removeButton = row.querySelector('.wl-remove');
    removeButton.setAttribute('aria-label', 'Remove ' + item.name);
    removeButton.addEventListener('click', () => openRemove(item));
    const editButton = row.querySelector('.wl-edit');
    editButton.setAttribute('aria-label', 'Edit ' + item.name);
    editButton.addEventListener('click', () => openEdit(item));
    return row;
  }));
}

async function load() {
  try {
    const response = await fetch(API, {credentials: 'same-origin', cache: 'no-store'});
    if (!response.ok) throw new Error(String(response.status));
    const data = await response.json();
    if (!data || !Array.isArray(data.items)) throw new Error('Bad response');
    render(data);
  } catch {
    const note = document.createElement('div');
    note.className = 'wl-note';
    note.textContent = 'Your wish list is unavailable right now.';
    $('wl-rows').replaceChildren(note);
    $('wl-total').textContent = '—';
    $('wl-count').textContent = '';
    $('wl-recent-name').textContent = '—';
    $('wl-recent-date').textContent = '';
  }
}

// ---------------- Add Item dialog ----------------
const dialog = $('wl-dialog'), form = $('wl-form'), errorBox = $('wl-error'), save = $('wl-save');
function showError(text) { errorBox.textContent = text; errorBox.hidden = !text; }

$('wl-open').addEventListener('click', () => {
  form.reset();
  showError('');
  dialog.showModal();
  $('wl-price').style.paddingLeft = ($('wl-currency').offsetWidth + 22) + 'px';
  $('wl-name').focus();
});
$('wl-cancel').addEventListener('click', () => dialog.close());
$('wl-close').addEventListener('click', () => dialog.close());
dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
dialog.addEventListener('close', () => $('wl-open').focus());

form.addEventListener('submit', async event => {
  event.preventDefault();
  const name = $('wl-name').value.replace(/\s+/g, ' ').trim();
  const price = $('wl-price').value.trim();
  if (!name) { showError('Please enter an item name.'); $('wl-name').focus(); return; }
  if (name.length > NAME_MAX) { showError('Item name must be 100 characters or fewer.'); $('wl-name').focus(); return; }
  if (!/^\d{1,8}(\.\d{1,2})?$/.test(price) || Number(price) <= 0) {
    showError('Please enter a valid price.'); $('wl-price').focus(); return;
  }
  showError('');
  save.disabled = true;
  try {
    const response = await fetch(API, {
      method: 'POST', credentials: 'same-origin',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({name, price}),
    });
    if (!response.ok) {
      let message = "Couldn't save your item. Please try again.";
      try { const body = await response.json(); if (response.status === 400 && typeof body.error === 'string') message = body.error; } catch { /* not JSON */ }
      showError(message);
      return;
    }
    dialog.close();
    await load();
  } catch {
    showError("Couldn't save your item. Please try again.");
  } finally {
    save.disabled = false;
  }
});

// ---------------- Remove Item dialog (card #291) ----------------
// Opens a confirm window for one item. Remove Item sends DELETE api/wishlist.php
// with {"id": ...} once, then reloads the list. If it fails, the window stays open
// with an error and the item stays on the page.
const removeDialog = $('wl-remove-dialog'), removeError = $('wl-remove-error');
const removeConfirm = $('wl-remove-confirm'), removeCancel = $('wl-remove-cancel');
let removeTarget = null;
let removing = false;

function showRemoveError(text) { removeError.textContent = text; removeError.hidden = !text; }

/** Locks or unlocks the window's buttons while a remove is being sent. */
function setRemoving(busy) {
  removing = busy;
  removeConfirm.disabled = busy;
  removeCancel.disabled = busy;
}

function openRemove(item) {
  removeTarget = item;
  $('wl-remove-text').textContent = 'Remove ' + item.name + ' from your wish list?';
  showRemoveError('');
  setRemoving(false);
  removeDialog.showModal();
  removeCancel.focus();
}

removeCancel.addEventListener('click', () => { if (!removing) removeDialog.close(); });
removeDialog.addEventListener('click', event => { if (event.target === removeDialog && !removing) removeDialog.close(); });
// Esc closes the window, except while a remove is being sent.
removeDialog.addEventListener('cancel', event => { if (removing) event.preventDefault(); });
removeDialog.addEventListener('close', () => { removeTarget = null; $('wl-open').focus(); });

removeConfirm.addEventListener('click', async () => {
  if (removing || !removeTarget) return;
  setRemoving(true);
  showRemoveError('');
  try {
    const response = await fetch(API, {
      method: 'DELETE', credentials: 'same-origin',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({id: removeTarget.id}),
    });
    if (!response.ok) throw new Error(String(response.status));
    setRemoving(false);
    removeDialog.close();
    await load();
  } catch {
    showRemoveError("Couldn't remove this item. Please try again.");
    setRemoving(false);
  }
});

// ---------------- Edit Item dialog (card #289) ----------------
// Opens a window filled in with one item's name and price. Save Changes checks
// the boxes the same way as Add Item, sends PATCH api/wishlist.php with
// {"id", "name", "price"} once, then reloads the list. If it fails, the window
// stays open with an error and keeps what was typed.
const editDialog = $('wl-edit-dialog'), editForm = $('wl-edit-form'), editError = $('wl-edit-error'), editSave = $('wl-edit-save');
let editTarget = null;
let editing = false;

function showEditError(text) { editError.textContent = text; editError.hidden = !text; }

function openEdit(item) {
  editTarget = item;
  $('wl-edit-name').value = item.name;
  $('wl-edit-price').value = item.price;
  $('wl-edit-currency').textContent = label(currency);
  showEditError('');
  editSave.disabled = false;
  editDialog.showModal();
  $('wl-edit-price').style.paddingLeft = ($('wl-edit-currency').offsetWidth + 22) + 'px';
  $('wl-edit-name').focus();
}

$('wl-edit-cancel').addEventListener('click', () => { if (!editing) editDialog.close(); });
$('wl-edit-close').addEventListener('click', () => { if (!editing) editDialog.close(); });
editDialog.addEventListener('click', event => { if (event.target === editDialog && !editing) editDialog.close(); });
// Esc closes the window, except while a change is being saved.
editDialog.addEventListener('cancel', event => { if (editing) event.preventDefault(); });
editDialog.addEventListener('close', () => { editTarget = null; $('wl-open').focus(); });

editForm.addEventListener('submit', async event => {
  event.preventDefault();
  if (editing || !editTarget) return;
  const name = $('wl-edit-name').value.replace(/\s+/g, ' ').trim();
  const price = $('wl-edit-price').value.trim();
  if (!name) { showEditError('Please enter an item name.'); $('wl-edit-name').focus(); return; }
  if (name.length > NAME_MAX) { showEditError('Item name must be 100 characters or fewer.'); $('wl-edit-name').focus(); return; }
  if (!/^\d{1,8}(\.\d{1,2})?$/.test(price) || Number(price) <= 0) {
    showEditError('Please enter a valid price.'); $('wl-edit-price').focus(); return;
  }
  showEditError('');
  editing = true;
  editSave.disabled = true;
  try {
    const response = await fetch(API, {
      method: 'PATCH', credentials: 'same-origin',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({id: editTarget.id, name, price}),
    });
    if (!response.ok) {
      let message = "Couldn't save your changes. Please try again.";
      try { const body = await response.json(); if (response.status === 400 && typeof body.error === 'string') message = body.error; } catch { /* not JSON */ }
      showEditError(message);
      return;
    }
    editing = false;
    editDialog.close();
    await load();
  } catch {
    showEditError("Couldn't save your changes. Please try again.");
  } finally {
    editing = false;
    editSave.disabled = false;
  }
});

// ---------------- Cost in hours ----------------
// Calculate turns an item price into hours of work at the user's hourly wage, then
// saves the wage (POST api/hourly_wage.php). A failed save never hides the result.
const WAGE_API = 'api/hourly_wage.php';
const wageBox = $('wlh-wage'), priceBox = $('wlh-price'), hoursResult = $('wlh-result');
const hoursDialog = $('wlh-dialog');

// The Cost in hours button opens the window with a fresh price and result; the saved wage stays.
$('wlh-open').addEventListener('click', () => {
  priceBox.value = '';
  showHours('');
  hoursDialog.showModal();
  if (!wageBox.value) loadWage();
  wageBox.focus();
});
$('wlh-cancel').addEventListener('click', () => hoursDialog.close());
$('wlh-close').addEventListener('click', () => hoursDialog.close());
hoursDialog.addEventListener('click', event => { if (event.target === hoursDialog) hoursDialog.close(); });
hoursDialog.addEventListener('close', () => $('wlh-open').focus());

/** Shows one message in the result area, red when it is an error. */
function showHours(text, bad = false, note = '') {
  hoursResult.className = 'wlh-result' + (bad ? ' bad' : '');
  hoursResult.textContent = text;
  if (note) {
    const small = document.createElement('small');
    small.textContent = note;
    hoursResult.append(small);
  }
}

/** A typed amount as a number, or null when it is blank or not a plain number. */
function parseAmount(text) {
  const trimmed = text.trim();
  return /^-?(\d+\.?\d*|\.\d+)$/.test(trimmed) ? Number(trimmed) : null;
}

/** "That's about 30 minutes of work." under an hour, otherwise hours to 1 decimal place. */
function hoursMessage(hours) {
  const minutes = Math.round(hours * 60);
  if (minutes < 60) return 'That\u2019s about ' + Math.max(minutes, 1) + (minutes <= 1 ? ' minute' : ' minutes') + ' of work.';
  return 'That\u2019s about ' + hours.toFixed(1) + ' hours of work.';
}

async function loadWage() {
  try {
    const response = await fetch(WAGE_API, {credentials: 'same-origin', cache: 'no-store'});
    if (!response.ok) return;
    const data = await response.json();
    if (data && typeof data.hourlyWage === 'string' && !wageBox.value) wageBox.value = data.hourlyWage;
  } catch { /* a missing or broken wage just leaves the box empty */ }
}

$('wlh-form').addEventListener('submit', async event => {
  event.preventDefault();
  const wage = parseAmount(wageBox.value);
  const price = parseAmount(priceBox.value);
  if (wage === null || wage <= 0) { showHours('Enter your hourly wage.', true); return; }
  if (!/^\d{1,8}(\.\d{1,2})?$/.test(wageBox.value.trim())) {
    showHours('Enter an hourly wage with up to 2 decimal places.', true); return;
  }
  if (price === null || price <= 0) { showHours('Enter a price greater than $0.00.', true); return; }

  const message = hoursMessage(price / wage);
  showHours(message);
  const saved = Number(wageBox.value.trim()).toFixed(2);
  try {
    const response = await fetch(WAGE_API, {
      method: 'POST', credentials: 'same-origin',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({hourlyWage: saved}),
    });
    if (!response.ok) throw new Error(String(response.status));
  } catch {
    showHours(message, false, 'Your wage couldn\u2019t be saved right now.');
  }
});

load();
loadWage();
</script>
<script type="module" src="frontend/wish-list-visuals.js"></script>
<script type="module" src="frontend/avatar.js"></script>
</body>
</html>
