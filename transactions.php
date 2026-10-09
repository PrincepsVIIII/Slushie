<?php
/**
 * Slushie - Transactions (search).
 * Card #199: transaction search frontend (story #18).
 *
 * A signed-in user searches their own transactions by seller (merchant),
 * category, or amount, and sees the matches listed. The search itself runs
 * against the merged backend card #203: GET api/transaction_search.php?search=
 * returns a JSON array of {id, merchant, amount, date, category} for the
 * logged-in user, [] when nothing matches, and 401 when not logged in.
 *
 * This page only renders the shell and drives that endpoint from the browser;
 * it runs no queries of its own beyond the username for the sidebar. It reuses
 * the look of budgets.php (card #211): the same sidebar (partials/icons.php),
 * the same CSS tokens, the same top bar. Transactions is the active item here.
 *
 * It is gated exactly like budgets.php, including that page's logged-out
 * redirect workaround: auth_base_path() in backend/auth/session.php does not
 * yet recognize root pages other than overview.php, so a logged-out visitor is
 * sent to this folder's frontend/login.php by hand before any output.
 */

declare(strict_types=1);

require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/auth/session.php';
require_once __DIR__ . '/partials/icons.php';

// Gate the page. This starts the session and redirects + exits for a
// logged-out visitor before any output is produced.
// Logged-out visitors: send them to this folder's login page. Needed until
// auth_base_path() in backend/auth/session.php recognizes root pages other
// than overview.php. Safe to remove once that is fixed on dev. Mirrors the
// same workaround in budgets.php.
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

// Only read the username, for the sidebar footer and the greeting. Failure
// here must not take the page down: fall back to a neutral label.
$username = 'there';
try {
    $pdo  = db();
    $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $username = (string) ($stmt->fetchColumn() ?: 'there');
} catch (Throwable $ex) {
    error_log('Slushie transactions error: ' . $ex->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Transactions · Slushie</title>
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
  .head{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;margin-bottom:22px}
  .head h1{font-size:25px;font-weight:600;margin-bottom:3px}
  .head p{color:var(--muted)}
  .btn{display:inline-block;padding:8px 15px;border-radius:7px;
       border:1px solid var(--border);background:var(--raised);
       color:var(--text);font-size:13px;cursor:pointer;font-family:inherit}
  .btn.primary{background:var(--accent);border-color:var(--accent);color:#1a0f0a;font-weight:600}

  .card{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:17px 19px}
  .card .ch{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:16px}
  .card .ch h2{font-size:15px;font-weight:600}

  /* ---------------- search ---------------- */
  /* Flex row that wraps instead of clipping: the input grows and may shrink to
     nothing (min-width:0), and the button never shrinks, so on a narrow screen
     the button drops onto its own line rather than overflowing. */
  .search{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:4px}
  .search input[type=search]{flex:1 1 260px;min-width:0;
       background:var(--surface);border:1px solid var(--border);border-radius:8px;
       color:var(--text);padding:10px 12px;font:inherit;font-size:14px}
  .search input[type=search]:focus{outline:none;border-color:var(--accent)}
  .search .btn{flex:0 0 auto}

  /* ---------------- results ---------------- */
  .results{display:flex;flex-direction:column}
  .result{display:grid;grid-template-columns:1.6fr 1fr 1fr 1fr;gap:14px;
          align-items:center;padding:14px 0;border-bottom:1px solid var(--border)}
  .result:first-child{border-top:1px solid var(--border)}
  .result:last-child{border-bottom:0}
  /* overflow-wrap keeps a long, unspaced seller name from pushing the row wide. */
  .result .merchant{font-weight:600;min-width:0;overflow-wrap:anywhere}
  .result .category{color:var(--muted);min-width:0;overflow-wrap:anywhere}
  .result .date{color:var(--muted);font-variant-numeric:tabular-nums}
  .result .amount{font-weight:600;font-variant-numeric:tabular-nums;text-align:right}
  .results-msg{color:var(--muted);padding:20px 2px;line-height:1.5;overflow-wrap:anywhere}
  .results-msg a{color:var(--accent);text-decoration:underline}

  @media (max-width:980px){
    .side{display:none}
  }
  /* Narrow screens: give each result its own single column so the seller,
     category, date and amount stack under one another, nothing cut off or
     overlapping. The amount drops its right alignment once it is on its own. */
  @media (max-width:560px){
    .result{grid-template-columns:1fr;gap:4px}
    .result .amount{text-align:left}
  }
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
      <a class="on" href="transactions.php"><?= slushie_icon('transactions') ?>Transactions</a>
      <a href="budgets.php"><?= slushie_icon('budgets') ?>Budgets</a>
      <a href="spending-calendar.php"><?= slushie_icon('calendar') ?>Spending Calendar</a>
      <a href="spending-analytics.php"><?= slushie_icon('analytics') ?>Spending Analytics</a>
      <a href="financial-health.php"><?= slushie_icon('health') ?>Financial Health</a>
      <a href="goals.php"><?= slushie_icon('goals') ?>Goals</a>
      <a class="sub" href="financial-planning.php">Financial Planning</a>
      <a href="subscriptions.php"><?= slushie_icon('subscriptions') ?>Subscriptions</a>
    </nav>

    <div class="foot">
      <nav class="nav">
        <a href="frontend/settings.php"><?= slushie_icon('settings') ?>Settings</a>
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
    <div class="topbar"><span>Transactions</span><span>&#9788;</span></div>

    <div class="wrap">

      <div class="head">
        <div>
          <h1>Transactions</h1>
          <p>Personal workspace · <?= e($username) ?></p>
        </div>
      </div>

      <div class="card">
        <div class="ch">
          <h2>Search transactions</h2>
        </div>

        <form class="search" id="search-form" role="search" novalidate>
          <input type="search" name="search" id="search-input"
                 aria-label="Search transactions"
                 placeholder="Search by seller, category or amount"
                 autocomplete="off">
          <button class="btn primary" type="submit">Search</button>
        </form>

        <div class="results" id="results" aria-live="polite">
          <!-- Static starting message; JavaScript replaces it from here on. -->
          <div class="results-msg">Search your transactions by seller, category or amount.</div>
        </div>
      </div>

    </div>
  </div>
</div>

<script>
(function () {
  "use strict";

  var form    = document.getElementById("search-form");
  var input   = document.getElementById("search-input");
  var results = document.getElementById("results");

  var PROMPT = "Search your transactions by seller, category or amount.";

  // --- tiny DOM helpers. All text goes in via textContent, never innerHTML,
  //     so a value like "<b>x</b>" shows as those literal characters. ---

  function clearResults() {
    while (results.firstChild) {
      results.removeChild(results.firstChild);
    }
  }

  function showMessage(text) {
    clearResults();
    var div = document.createElement("div");
    div.className = "results-msg";
    div.textContent = text;
    results.appendChild(div);
  }

  function showLoginAgain() {
    clearResults();
    var div = document.createElement("div");
    div.className = "results-msg";
    div.appendChild(document.createTextNode("Please log in again. "));
    var link = document.createElement("a");
    link.href = "frontend/login.php";
    link.textContent = "Log in";
    div.appendChild(link);
    results.appendChild(div);
  }

  // "2026-09-20" (or with a trailing time) -> "9/20/2026". Anything that does
  // not look like a Y-M-D date is shown back unchanged rather than guessed at.
  function formatDate(raw) {
    if (typeof raw !== "string") {
      return "";
    }
    var datePart = raw.split("T")[0].split(" ")[0];
    var parts = datePart.split("-");
    if (parts.length !== 3) {
      return raw;
    }
    var y = parseInt(parts[0], 10);
    var m = parseInt(parts[1], 10);
    var d = parseInt(parts[2], 10);
    if (!y || !m || !d) {
      return raw;
    }
    return m + "/" + d + "/" + y;
  }

  // The amount arrives already formatted ("42.13"); the card pins the "USD"
  // label, so it is appended as plain text here.
  function formatAmount(raw) {
    var value = (raw === null || raw === undefined) ? "" : String(raw);
    return value + " USD";
  }

  function cell(cls, text) {
    var div = document.createElement("div");
    div.className = cls;
    div.textContent = text;
    return div;
  }

  function renderResults(items) {
    // Keep only items that actually carry a seller. An empty array, or one
    // with entries that have no merchant (e.g. [{}]), counts as no results.
    var valid = items.filter(function (it) {
      return it && typeof it.merchant === "string" && it.merchant.trim() !== "";
    });

    if (valid.length === 0) {
      showMessage("No results found.");
      return;
    }

    var list = document.createElement("div");
    list.className = "results";
    valid.forEach(function (it) {
      var row = document.createElement("div");
      row.className = "result";
      row.appendChild(cell("merchant", it.merchant));
      row.appendChild(cell("category", typeof it.category === "string" ? it.category : ""));
      row.appendChild(cell("date", formatDate(it.date)));
      row.appendChild(cell("amount", formatAmount(it.amount)));
      list.appendChild(row);
    });

    clearResults();
    results.appendChild(list);
  }

  function runSearch(text) {
    var url = "api/transaction_search.php?search=" + encodeURIComponent(text);
    fetch(url, { credentials: "same-origin" })
      .then(function (resp) {
        if (resp.status === 401) {
          showLoginAgain();
          return null;
        }
        if (!resp.ok) {
          showMessage("Search failed. Please try again.");
          return null;
        }
        return resp.json();
      })
      .then(function (data) {
        if (data === null) {
          return; // a 401 / non-OK branch already rendered its message
        }
        if (!Array.isArray(data)) {
          showMessage("Search failed. Please try again.");
          return;
        }
        renderResults(data);
      })
      .catch(function () {
        showMessage("Search failed. Please try again.");
      });
  }

  form.addEventListener("submit", function (ev) {
    ev.preventDefault();
    runSearch(input.value);
  });

  // The type="search" clear ("x") fires a "search" event with an empty value.
  // Reset to the starting prompt then, so clearing the box clears the list.
  input.addEventListener("search", function () {
    if (input.value === "") {
      showMessage(PROMPT);
    }
  });

  // Before any search, show the prompt (also covers a reset after JS loads).
  showMessage(PROMPT);
})();
</script>
</body>
</html>
