<?php
/**
 * Slushie - Spending Analytics
 * Card #227: shows each spending category's month-over-month change
 * (blocks user story #61). Gets its numbers from api/category_trends.php (#267).
 *
 * Reuses the sidebar, top bar, and styles from budgets.php so it matches
 * every other page. Spending Analytics is the active sidebar item here.
 * Browser rendering lives in frontend/spending-analytics.js.
 * Category names come from user data, so they are only ever written with
 * textContent (never innerHTML) to block XSS.
 */

declare(strict_types=1);

require_once __DIR__ . '/partials/appearance.php';

require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/auth/session.php';
require_once __DIR__ . '/backend/money.php';
require_once __DIR__ . '/partials/icons.php';
require_once __DIR__ . '/partials/statement_download.php';

// Logged-out visitors go to this folder's login page, same as budgets.php.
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
    error_log('Slushie spending analytics error: ' . $ex->getMessage());
}

// Comparison prices are estimates anchored in USD, separate from the app's
// custom Slushies currency. Keep all conversion on the server and retain the
// unrounded decimal prices for the browser's quantity calculation.
$moneyContext = null;
$perspectiveConfig = null;
try {
    $connection = db();
    $moneyContext = money_context($connection, $userId);
    $catalog = json_decode(
        file_get_contents(__DIR__ . '/frontend/assets/spending-perspective/manifest.json'),
        true, 512, JSON_THROW_ON_ERROR
    );
    $comparisons = [];
    foreach ($catalog['objects'] as $object) {
        $sprites = [];
        foreach ($object['sprites'] as $fraction => $filename) {
            $sprites[$fraction] = 'frontend/assets/spending-perspective/' . $filename;
        }
        $comparisons[] = [
            'id' => $object['id'],
            'singular' => $object['singular'],
            'plural' => $object['plural'],
            'unitPrice' => money_convert($connection, $object['estimatedUnitPriceUSD'], 'USD', $moneyContext['currency']),
            'sprites' => $sprites,
        ];
    }
    $perspectiveConfig = ['currency' => $moneyContext['currency'], 'objects' => $comparisons];
} catch (Throwable $ex) {
    // A missing currency context or price must not become zero spending, and
    // must not prevent the existing analytics from loading independently.
    error_log('Slushie spending comparison configuration error: ' . $ex->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Spending Analytics · Slushie</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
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

  /* ---------------- month-over-month box (card #227) ---------------- */
  .trend-head,.trend{display:grid;grid-template-columns:1.1fr .8fr 1.7fr 1.3fr;gap:14px;align-items:center}
  .trend-head{padding:0 0 10px;border-bottom:1px solid var(--border);
              font-size:10px;letter-spacing:.7px;text-transform:uppercase;color:var(--subtle)}
  .trend{padding:14px 0;border-bottom:1px solid var(--border);overflow-wrap:anywhere}
  .trend:last-child{border-bottom:0}
  .trend .cat{font-weight:600}
  .trend .amt{font-variant-numeric:tabular-nums;font-weight:600}
  .trend .chg{font-size:13px;color:var(--muted)}
  .trend .chg.up{color:var(--accent)}
  .trend .chg.down{color:var(--success)}
  .note{color:var(--muted);padding:22px 2px;text-align:center}
  .note .btn{margin-top:12px}
  /* Last month vs this month bars: the bigger month fills the track. */
  .bars{display:flex;flex-direction:column;gap:6px;min-width:0}
  .bar-row{display:grid;grid-template-columns:72px 1fr;gap:8px;align-items:center;font-size:11px;color:var(--subtle)}
  .track{height:8px;border-radius:4px;background:var(--raised);overflow:hidden}
  .fill{display:block;height:100%;border-radius:4px;background:var(--muted)}
  .fill.this.up{background:var(--accent)}
  .fill.this.down{background:var(--success)}
  .fill.this.new{background:var(--accent)}
  /* Slushie colors (same meaning as the Peer Benchmark and the Overview):
     grape = spending went up, green = spending went down, blue = new or no change.
     Last month's bar is a lighter shade of the same color instead of gray. */
  .trend{--c:var(--accent);--c-text:var(--blue-text,var(--accent))}
  .trend:has(.chg.up){--c:var(--grape,#9B8AFB);--c-text:var(--grape-text,#9B8AFB)}
  .trend:has(.chg.down){--c:var(--success);--c-text:var(--success)}
  :root[data-mode="light"] .trend:has(.chg.down){--c-text:#15803D}
  .trend .fill.this{background:var(--c)}
  .trend .fill.last{background:color-mix(in srgb,var(--c) 40%,transparent)}
  .trend .track{background:color-mix(in srgb,var(--border) 60%,transparent)}
  .trend .chg.up,.trend .chg.down,.trend .chg.new{color:var(--c-text)}

  @media (max-width:980px){
    .side{display:none}
    .menu-toggle,.mobile-menu .menu-close{display:inline-flex}
    .trend-head{display:none}
    .trend{grid-template-columns:1fr 1fr;row-gap:10px}
    .trend .bars{grid-column:1 / -1}
  }
  /* Phones: each category's name, amount, and change stack in one column. */
  @media (max-width:560px){
    .trend{grid-template-columns:1fr;row-gap:6px}
  }
</style>
<link rel="stylesheet" href="frontend/statement_download.css">
<link rel="stylesheet" href="frontend/spending-analytics.css">
<link rel="stylesheet" href="frontend/spending-perspective.css">
<link rel="stylesheet" href="frontend/peer-benchmark.css">
<!-- Same look as the redesigned Overview (navy sidebar, sections, type) -->
<link rel="stylesheet" href="frontend/slushie-theme.css">
<?php appearance_head(); ?>
</head>
<body>
<div class="shell">

  <!-- ==================== SIDEBAR ==================== -->
  <aside class="side" id="sidebar">
    <div class="brand"><img class="wordmark" src="frontend/assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40"><img class="cup-mark" src="frontend/assets/logo/cup-dark.png" alt="" width="24" height="40"><button class="menu-close" id="menu-close" type="button" aria-label="Close navigation menu"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M6 18 18 6"/></svg></button></div>

    <h6>Your money</h6>
    <nav class="nav" aria-label="Main navigation">
      <a href="overview.php"><?= slushie_icon('overview') ?>Overview</a>
      <a href="accounts.php"><?= slushie_icon('accounts') ?>Accounts</a>
      <a href="transactions.php"><?= slushie_icon('transactions') ?>Transactions</a>
      <a href="budgets.php"><?= slushie_icon('budgets') ?>Budgets</a>
      <a href="spending-calendar.php"><?= slushie_icon('calendar') ?>Spending Calendar</a>
      <a class="on" href="spending-analytics.php"><?= slushie_icon('analytics') ?>Spending Analytics</a>
      <a href="financial-health.php"><?= slushie_icon('health') ?>Financial Health</a>
      <a href="goals.php"><?= slushie_icon('goals') ?>Goals</a>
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
    <div class="topbar"><button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name">Spending Analytics</span><?php appearance_controls(); ?></div>
    <?php appearance_feedback(); ?>

    <div class="wrap">
      <div class="head">
        <div>
          <h1>Spending Analytics</h1>
          <p>See where your money goes and how it compares.</p>
        </div>
        <div class="btns">
          <?php statement_download_controls(); ?>
        </div>
      </div>

      <!-- ---------------- SECTIONS (same layout as the Overview, card #163) ----------------
           Widgets keep their ids, so every widget script still finds its targets. -->
      <div class="secs">
        <section class="sec" aria-labelledby="spending-category-title">
          <div class="sec-h"><?= slushie_icon('analytics') ?><h2 id="spending-category-title">Spending by Category</h2></div>
          <section class="card spending-category-card" aria-labelledby="spending-category-title">
            <div class="ch">
              <p id="spending-category-month"></p>
            </div>
            <div id="spending-category-content" aria-busy="true"><div class="note" role="status">Loading your spending…</div></div>
          </section>
        </section>

        <!-- ---------------- PEER BENCHMARK (user story #52, card #324) ---------------- -->
        <section class="sec" aria-labelledby="peer-benchmark-title">
          <div class="sec-h"><?= slushie_icon('accounts') ?><h2 id="peer-benchmark-title">Peer Benchmark</h2></div>
          <section class="card peer-benchmark" id="peer-benchmark" aria-labelledby="peer-benchmark-title">
            <p class="bench-range" id="peer-benchmark-range"></p>
            <div id="peer-benchmark-body" aria-busy="true"><p class="bench-note" role="status">Loading your benchmark…</p></div>
            <p class="bench-source">"Typical" is what households in your income range spend in a month (U.S. Bureau of Labor Statistics, Consumer Expenditure Survey 2023). Change your income range in <a href="frontend/settings.php">Settings</a>.</p>
          </section>
        </section>
      </div>

      <div class="secs one">
        <section class="sec sec-grape" aria-labelledby="spending-perspective-title">
          <div class="sec-h"><?= slushie_icon('goals') ?><h2 id="spending-perspective-title">Spending in Perspective</h2></div>
          <section class="card spending-perspective-card" id="spending-perspective" aria-labelledby="spending-perspective-title">
            <div class="ch">
              <div class="perspective-card-tools">
                <p id="spending-perspective-month"></p>
                <button class="btn" id="spending-perspective-expand" type="button" aria-expanded="false" aria-controls="spending-perspective-content" hidden>Expand comparison</button>
              </div>
            </div>
            <div id="spending-perspective-content" aria-busy="true">
              <p class="note" role="status">Loading your spending comparison…</p>
            </div>
            <div class="perspective-actions">
              <button class="btn" id="spending-essential-open" type="button" aria-haspopup="dialog" aria-controls="spending-essential-dialog" disabled>Choose essential categories</button>
            </div>
          </section>
        </section>
      </div>

      <div class="secs one">
        <section class="sec sec-green" aria-labelledby="trends-title">
          <div class="sec-h"><?= slushie_icon('calendar') ?><h2 id="trends-title">Month-over-Month Spending</h2></div>
          <!-- ---------------- MONTH-OVER-MONTH SPENDING (card #227) ---------------- -->
          <div class="card" id="trends-card">
            <div class="trend-head"><div>Category</div><div>This month</div><div>Last month vs this month</div><div>Change</div></div>
            <div id="trend-rows" aria-busy="true"><div class="note" role="status">Loading your spending…</div></div>
          </div>
        </section>
      </div>
    </div>
  </div>
</div>
<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a href="transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a href="budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a href="goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="mobile-menu" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>
<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>
<dialog class="perspective-dialog" id="spending-essential-dialog" aria-labelledby="spending-essential-title" aria-describedby="spending-essential-description">
  <form id="spending-essential-form" aria-busy="false">
    <header class="perspective-dialog-header">
      <h2 id="spending-essential-title">Choose essential categories</h2>
      <p id="spending-essential-description">Selected categories won’t count toward your nonessential spending.</p>
    </header>
    <div class="perspective-category-scroll">
      <fieldset>
        <legend>Expense categories</legend>
        <div id="spending-essential-categories"></div>
      </fieldset>
    </div>
    <p class="perspective-save-error" id="spending-essential-error" role="alert" hidden>Couldn’t save your essential categories. Please try again.</p>
    <footer class="perspective-dialog-actions">
      <button class="btn" id="spending-essential-cancel" type="button">Cancel</button>
      <button class="btn primary" id="spending-essential-save" type="submit">Save</button>
    </footer>
  </form>
  <p class="perspective-sr-only" id="spending-essential-status" role="status"></p>
</dialog>
<?php require __DIR__ . '/partials/money.php'; ?>
<script id="spending-perspective-config" type="application/json"><?= json_encode($perspectiveConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?></script>
<script type="module" src="frontend/statement_download.js"></script>
<script type="module">
const menu = document.getElementById('mobile-menu'), menuToggle = document.getElementById('menu-toggle');
const sidebar = document.querySelector('.side'), mobile = window.matchMedia('(max-width:980px)');
if (menuToggle && menu && sidebar) {
  menuToggle.onclick = () => { menu.append(sidebar); menu.showModal(); menuToggle.setAttribute('aria-expanded','true'); const c = document.getElementById('menu-close'); if (c) c.focus(); };
  const menuClose = document.getElementById('menu-close');
  if (menuClose) menuClose.onclick = () => menu.close();
  menu.onclose = () => { document.querySelector('.shell').prepend(sidebar); menuToggle.setAttribute('aria-expanded','false'); (mobile.matches ? menuToggle : sidebar.querySelector('a')).focus(); };
  menu.onclick = event => { if (event.target.closest('a')) menu.close(); };
  mobile.addEventListener('change', () => { if (!mobile.matches && menu.open) menu.close(); });
  window.addEventListener('pageshow', () => { if (menu.open) menu.close(); else if (sidebar.parentElement === menu) menu.onclose(); });
  const bottomMore = document.getElementById('bottom-more');
  if (bottomMore) bottomMore.onclick = menuToggle.onclick;
}
</script>
<script type="module" src="frontend/spending-analytics.js"></script>
<script type="module" src="frontend/spending-perspective.js"></script>
<script type="module" src="frontend/peer-benchmark.js"></script>
<script type="module" src="frontend/avatar.js"></script>
</body>
</html>
