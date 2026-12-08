<?php
/**
 * Slushie - My Budget
 * Card #211: budget entry and per-category budget display (blocks user story #3).
 *
 * This page lets a signed-in user see, per budget category, how much they have
 * spent this month against the budget they set, and add / modify / remove those
 * budgets. It reuses the look of overview.php (card #163): the same sidebar, the
 * same CSS tokens, the same top bar. Budgets is the active sidebar item here.
 *
 * It is gated exactly like overview.php, with the team's helpers from dev:
 * auth_require_login() (backend/auth/session.php) redirects a logged-out visitor
 * to the login page and returns the user id, and db() (backend/db.php) returns
 * the shared PDO connection. Every query is a prepared statement scoped to the
 * logged-in user, so one account can never see or change another's budgets.
 *
 * All writes are POST to this same file with an `action` of add/modify/remove,
 * guarded by a per-session CSRF token, and answered with a 303 redirect
 * (Post/Redirect/Get) so a browser refresh never re-submits a change.
 *
 * Currency conversion and warning decisions use shared MySQL DECIMAL helpers.
 * Monetary displays retain converted decimals until shared formatting.
 */

declare(strict_types=1);

require_once __DIR__ . '/partials/appearance.php';

require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/money.php';
require_once __DIR__ . '/backend/auth/session.php';
require_once __DIR__ . '/backend/budgets.php';
require_once __DIR__ . '/partials/icons.php';
require_once __DIR__ . '/partials/statement_download.php';
require_once __DIR__ . '/partials/budget_alerts.php';

// A budget is "low on funds" once spending reaches this percent of it. Kept in
// one place because both the status label and (implicitly) the bar colour read
// it, and the tests pin the exact boundary.
const LOW_FUNDS_THRESHOLD = 80;

// Gate the page. This starts the session, so $_SESSION is available below, and
// redirects + exits for a logged-out visitor before any output is produced.
// Logged-out visitors: send them to this folder's login page. Needed until
// auth_base_path() in backend/auth/session.php recognizes root pages other
// than overview.php. Safe to remove once that is fixed on dev.
if (auth_user_id() === null) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    header('Location: ' . $base . '/frontend/login.php', true, 303);
    exit;
}
$userId = auth_require_login();

// One CSRF token per session, checked on every POST further down.
if (empty($_SESSION['csrf_budgets'])) {
    $_SESSION['csrf_budgets'] = bin2hex(random_bytes(32));
}
$csrf = (string) $_SESSION['csrf_budgets'];

// ---------------------------------------------------------------------------
// Small pure helpers. Kept side-effect free so they are easy to reason about
// and so the display rules live in exactly one spot each.
// ---------------------------------------------------------------------------

/** Escape a value for safe output inside HTML. */
function e(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/**
 * Header "% used": floored to one decimal place, with a trailing ".0" dropped.
 * 550 of 1100 -> "50", 550 of 900 -> "61.1".
 */
function header_pct(int $spentCents, int $budgetCents): string
{
    if ($budgetCents <= 0) {
        return '';
    }
    if ($spentCents < 0) {
        $spentCents = 0;
    }
    $tenths = intdiv($spentCents * 1000, $budgetCents); // floored tenths of a percent
    $whole  = intdiv($tenths, 10);
    $frac   = $tenths % 10;
    return $frac === 0 ? (string) $whole : $whole . '.' . $frac;
}

/** Render integer cents as a plain decimal string for a DECIMAL(10,2) column. */
function cents_to_amount(int $cents): string
{
    return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
}

/** Formats a monetary amount with currency symbol or code. */
function budgets_format_amount($amount, string $currency): string
{
    if ($amount === null || $amount === '') {
        return '';
    }
    $val = (float) $amount;
    if ($currency === 'USD') {
        return '$' . number_format($val, 2);
    }
    return money_format(sprintf('%.2f', $val), $currency);
}

/** Preserve the budget form's optional plus sign and leading decimal point. */
function budgets_amount_input(string $raw): string
{
    $raw = preg_replace('/^\+/', '', trim($raw));
    return preg_replace('/^([+-]?)\./', '${1}0.', $raw);
}

/** Validate input through the shared currency parser; return [cents, error]. */
function parse_amount_to_cents(string $raw, string $currency): array
{
    $raw = budgets_amount_input($raw);
    $amount = money_parse_amount($raw, $currency);
    return $amount === null
        ? [null, 'Enter a positive amount up to ' . money_format(money_currency($currency)['precision'] ? '99999999.99' : '99999999', $currency) . ' with at most ' . money_currency($currency)['precision'] . ' decimal places.']
        : [(int) str_replace('.', '', $amount), null];
}

/** Send a 303 redirect for Post/Redirect/Get and stop. */
function redirect_to(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

// ---------------------------------------------------------------------------
// POST: add / modify / remove. Each path ends in a redirect, so the browser
// lands on a plain GET and a refresh cannot replay the change. Errors are
// carried across the redirect in a one-shot session flash.
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
            // Stale form or forged request: change nothing, say so generically.
            $_SESSION['budgets_flash'] = ['error' => 'Your session has expired. Please try again.'];
            redirect_to('budgets.php');
        }

        $action = (string) ($_POST['action'] ?? '');
        $pdo    = db();
        $currency = money_user_currency($pdo, $userId);
        if (in_array($action, ['add', 'modify'], true)) {
            money_check_input_currency($_POST, $currency);
        }

        if ($action === 'add') {
            $category        = trim((string) ($_POST['category'] ?? ''));
            [$cents, $amtErr] = parse_amount_to_cents((string) ($_POST['amount'] ?? ''), $currency);

            if ($category === '' || mb_strlen($category, 'UTF-8') > 50) {
                $err = 'Enter a category from 1 to 50 characters.';
            } elseif ($amtErr !== null) {
                $err = $amtErr;
            } else {
                $err = null;
            }

            if ($err === null) {
                // Case-insensitive duplicate guard, then insert. The unique key
                // on (user_id, category) is the real backstop: catch a racing
                // duplicate and report it the same way instead of 500ing.
                $chk = $pdo->prepare('SELECT 1 FROM budgets WHERE user_id = ? AND LOWER(category) = LOWER(?)');
                $chk->execute([$userId, $category]);
                if ($chk->fetchColumn()) {
                    $err = 'You already have a budget for that category.';
                } else {
                    try {
                        $ins = $pdo->prepare('INSERT INTO budgets (user_id, category, amount, currency) VALUES (?, ?, ?, ?)');
                        $ins->execute([$userId, $category, cents_to_amount((int) $cents), $currency]);
                        redirect_to('budgets.php');
                    } catch (PDOException $dup) {
                        if ($dup->getCode() === '23000') {
                            $err = 'You already have a budget for that category.';
                        } else {
                            throw $dup;
                        }
                    }
                }
            }

            $_SESSION['budgets_flash'] = [
                'error'    => $err,
                'form'     => 'add',
                'category' => $category,
                'amount'   => (string) ($_POST['amount'] ?? ''),
            ];
            redirect_to('budgets.php?add=1');
        }

        if ($action === 'modify') {
            $id              = (int) ($_POST['id'] ?? 0);
            $find = $pdo->prepare('SELECT amount, currency FROM budgets WHERE id = ? AND user_id = ?');
            $find->execute([$id, $userId]);
            $existing = $find->fetch();
            if ($existing) {
                $input = $_POST;
                if (isset($input['amount']) && is_string($input['amount'])) {
                    $input['amount'] = budgets_amount_input($input['amount']);
                }
                $fields = money_amount_fields($pdo, $input, $currency, $existing);
                if ($fields) {
                    $upd = $pdo->prepare('UPDATE budgets SET amount = ?, currency = ? WHERE id = ? AND user_id = ?');
                    $upd->execute([$fields['amount'], $fields['currency'], $id, $userId]);
                }
            }
            redirect_to('budgets.php');
        }

        if ($action === 'remove') {
            $id  = (int) ($_POST['id'] ?? 0);
            $del = $pdo->prepare('DELETE FROM budgets WHERE id = ? AND user_id = ?');
            $del->execute([$id, $userId]);
            redirect_to('budgets.php');
        }

        // Unknown action: change nothing.
        redirect_to('budgets.php');
    } catch (InvalidArgumentException $ex) {
        $_SESSION['budgets_flash'] = ['error' => $ex->getMessage()];
        if (($_POST['action'] ?? '') === 'modify') {
            $id = (int) ($_POST['id'] ?? 0);
            $_SESSION['budgets_flash'] += [
                'form' => 'modify', 'rowId' => $id,
                'amount' => is_string($_POST['amount'] ?? null) ? $_POST['amount'] : '',
            ];
            redirect_to('budgets.php?modify=' . $id);
        }
        redirect_to('budgets.php');
    } catch (Throwable $ex) {
        // Never surface the driver message; it carries the database name/user.
        error_log('Slushie budgets error: ' . $ex->getMessage());
        $_SESSION['budgets_flash'] = ['error' => 'Something went wrong. Please try again.'];
        redirect_to('budgets.php');
    }
}

// ---------------------------------------------------------------------------
// GET: read the one-shot flash, then load this user's budgets with spending.
// ---------------------------------------------------------------------------
$flash = $_SESSION['budgets_flash'] ?? null;
unset($_SESSION['budgets_flash']);

$error    = null;
$budgets  = [];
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

    // One row per budget, with this month's spending in that category alongside.
    //   amount is signed, so a refund subtracts on its own
    //   Payment/Credit is excluded (paying the card is not a purchase); NULL kept
    //   matched to the budget by category name
    //   "this month" is the current calendar month
    $moneyContext = money_context($pdo, $userId);
    $currency = $moneyContext['currency'];
    budgets_ensure_table($pdo);

    $rawBudgets = budgets_fetch_all($pdo, $userId);
    $budgets = [];
    foreach ($rawBudgets as $rb) {
        $displayAmount = (float) $rb['displayAmount'];
        $spent = (float) $rb['spent'];
        $isLow = ($spent * 100 >= $displayAmount * LOW_FUNDS_THRESHOLD);
        $usedPercent = $displayAmount > 0 ? (int) floor($spent / $displayAmount * 100) : 0;

        $budgets[] = [
            'id'              => (int) $rb['id'],
            'category'        => (string) $rb['category'],
            'amount'          => sprintf('%.2f', (float) $rb['amount']),
            'baseAmount'      => sprintf('%.2f', (float) $rb['baseAmount']),
            'carryover'       => sprintf('%.2f', (float) $rb['carryover']),
            'displayAmount'   => sprintf('%.2f', $displayAmount),
            'note'            => $rb['note'] ?? null,
            'spent'           => sprintf('%.2f', $spent),
            'displaySpent'    => sprintf('%.2f', $spent),
            'budget'          => sprintf('%.2f', $displayAmount),
            'isLow'           => $isLow,
            'usedPercent'     => $usedPercent,
            'currency'        => (string) ($rb['currency'] ?? $currency),
            'displayCurrency' => $currency,
        ];
    }
} catch (Throwable $ex) {
    $error = 'Could not load your budgets right now.';
    error_log('Slushie budgets error: ' . $ex->getMessage());
}

// Convert to integer cents once, and total in cents so the header can never
// disagree with the rows beneath it.
$totalBudgetCents = 0;
$totalSpentCents  = 0;
foreach ($budgets as $i => $b) {
    $bc = (int) round(((float) $b['budget']) * 100);
    $sc = (int) round(((float) $b['spent']) * 100);
    $budgets[$i]['budgetCents'] = $bc;
    $budgets[$i]['spentCents']  = $sc;
    $totalBudgetCents += $bc;
    $totalSpentCents  += $sc;
}

// View vs edit mode, and which inline form (if any) is open. The flash can
// force a form back open after a validation error.
// Every row always has Edit and Remove; $edit is true only while the Add or an
// Edit form is open.
$showAdd  = (($_GET['add'] ?? '') === '1');
$modifyId = (int) ($_GET['modify'] ?? 0);
$edit     = $showAdd || $modifyId > 0;

$flashError    = $flash['error'] ?? null;
$flashForm     = $flash['form'] ?? null;
$flashCategory = (string) ($flash['category'] ?? '');
$flashAmount   = (string) ($flash['amount'] ?? '');
if ($flashForm === 'add') {
    $edit    = true;
    $showAdd = true;
}
if ($flashForm === 'modify') {
    $edit     = true;
    $modifyId = (int) ($flash['rowId'] ?? 0);
}

$monthLbl = strtoupper(date('F Y'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Budgets · Slushie</title>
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
  /* Edit and Remove buttons look like the Wish List ones */
  .act .btn{display:inline-flex;align-items:center;min-height:36px;padding:6px 14px}
  .act .btn.danger{color:var(--accent);background:var(--raised);border-color:var(--border)}
  .act .btn.danger:hover{background:var(--raised);border-color:var(--accent);filter:brightness(1.12)}
  @media (max-width:600px){.act .btn{min-height:44px}}
  .btn.danger{color:var(--accent)}

  .err{background:var(--accent-tint);border:1px solid var(--accent);color:var(--accent);
       padding:14px 17px;border-radius:11px;margin-bottom:18px}

  .card{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:17px 19px}
  .card .ch{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:16px}
  .card .ch h2{font-size:15px;font-weight:600}

  /* ---------------- summary box ---------------- */
  .summary{background:var(--surface);border:1px solid var(--border);border-radius:11px;
           padding:19px 21px;margin-bottom:18px}
  .summary .month{font-size:11px;letter-spacing:.8px;color:var(--subtle);
                  text-transform:uppercase;margin-bottom:10px}
  .summary .total{font-size:36px;font-weight:600;letter-spacing:-.5px;
                  font-variant-numeric:tabular-nums}
  .summary .meta{color:var(--muted);font-size:13px;margin-top:6px}
  .summary-row{display:grid;grid-template-columns:repeat(2,minmax(0,330px));gap:18px;margin-bottom:18px}
  .summary-row .summary{margin-bottom:0}
  .summary .total .rate-note{font-size:15px;font-weight:400;letter-spacing:0}
  @media (max-width:560px){.summary-row{grid-template-columns:1fr}}
  /* ---------------- expenses table ---------------- */
  .exp-head,.exp{display:grid;grid-template-columns:1.1fr minmax(320px, 1.8fr) 1.2fr 0.9fr;
                 gap:14px;align-items:center}
  .exp-head{padding:0 0 10px;border-bottom:1px solid var(--border);
            font-size:10px;letter-spacing:.7px;text-transform:uppercase;color:var(--subtle)}
  .exp-head.editing,.exp.editing{grid-template-columns:1.1fr minmax(320px, 1.8fr) 1.2fr 0.9fr auto}
  .exp{padding:14px 0;border-bottom:1px solid var(--border)}
  .exp:last-child{border-bottom:0}
  .exp .cat{font-weight:600}
  .exp .amt{font-variant-numeric:tabular-nums;font-weight:600;min-width:0}
  .exp .amt .of{display:block;color:var(--subtle);font-weight:400;font-size:12px;margin-top:2px;line-height:1.4}
  .exp .amt .budget-amt{color:var(--subtle);font-weight:400}
  .exp .amt .carryover-note{display:inline;color:var(--muted);font-weight:400;font-size:12px;margin-left:6px;white-space:normal}
  .exp .prog .pct{font-variant-numeric:tabular-nums;font-size:12px;color:var(--muted);margin-bottom:6px}
  .bar{height:5px;border-radius:3px;background:var(--raised);overflow:hidden}
  .bar i{display:block;height:100%;border-radius:3px;background:var(--accent)}
  .bar i.ok{background:var(--success)}
  .bar i.near{background:var(--warn)}
  .status{display:inline-block;font-size:12px;padding:3px 10px;border-radius:999px;
          border:1px solid var(--border)}
  .status.ok{color:var(--success);background:var(--success-tint);border-color:transparent}
  .status.low{color:var(--warn);background:var(--accent-tint);border-color:transparent}
  .exp .act{display:flex;gap:7px;justify-content:flex-end}

  /* Budget alert (card #200, frontend). Sits with its own row, spans the row's
     full width, and wraps rather than clipping. Reuses the :root tokens, so it
     matches the dark theme. Heads up is soft (neutral tint, amber edge); Warning
     is stronger (accent tint, thicker brighter edge, bold). */
  .budget-alert{grid-column:1 / -1;margin-top:10px;padding:10px 13px;
                border-radius:8px;border-left:3px solid var(--border);
                background:var(--raised);color:var(--text);
                font-size:13px;line-height:1.45;overflow-wrap:anywhere}
  .budget-alert--heads-up{background:var(--raised);border-left-color:var(--warn)}
  .budget-alert--warning{background:var(--accent-tint);border-left-color:var(--accent);
                         border-left-width:4px;font-weight:600}

  .empty{color:var(--muted);padding:22px 2px;text-align:center}

  /* Budget adjustment (card #282). Between the header box and Expenses; long
     names and amounts wrap, and the table stacks on phones, so nothing scrolls
     sideways. */
  .card.adjust{margin-bottom:18px}
  .adj-body{display:flex;flex-direction:column;gap:10px;align-items:flex-start;
            line-height:1.45;overflow-wrap:anywhere;min-width:0}
  .adj-body > *{max-width:100%}
  .adj-over{font-weight:600;color:var(--accent)}
  .adj-note{color:var(--muted)}
  .adj-recs{list-style:none;display:flex;flex-direction:column;gap:6px}
  .adj-recs li{padding-left:12px;border-left:3px solid var(--warn)}
  .adj-details{width:100%;display:flex;flex-direction:column;gap:14px;
               border-top:1px solid var(--border);padding-top:14px}
  .adj-details[hidden]{display:none}
  .adj-totals{display:flex;flex-wrap:wrap;gap:8px 24px}
  .adj-label{color:var(--subtle)}
  .adj-amt{font-weight:600;font-variant-numeric:tabular-nums}
  .adj-table{width:100%;border-collapse:collapse;table-layout:fixed}
  .adj-table th{font-size:10px;letter-spacing:.7px;text-transform:uppercase;color:var(--subtle);
                font-weight:400;text-align:left;padding:0 8px 10px 0;border-bottom:1px solid var(--border)}
  .adj-table td{padding:10px 8px 10px 0;border-bottom:1px solid var(--border);
                font-variant-numeric:tabular-nums;overflow-wrap:anywhere}
  .adj-table tr:last-child td{border-bottom:0}
  .adj-table td:first-child{font-weight:600}
  @media (max-width:560px){
    .adj-table thead{display:none}
    .adj-table,.adj-table tbody,.adj-table tr,.adj-table td{display:block;width:100%}
    .adj-table tr{padding:10px 0;border-bottom:1px solid var(--border)}
    .adj-table tr:last-child{border-bottom:0}
    .adj-table td{display:flex;justify-content:space-between;gap:12px;padding:3px 0;border-bottom:0}
    .adj-table td::before{content:attr(data-label);color:var(--subtle);font-weight:400;flex-shrink:0}
    .adj-table td:first-child::before{content:none}
  }

  /* ---------------- forms ---------------- */
  .addform{border:1px solid var(--border);background:var(--raised);
           border-radius:9px;padding:15px 16px;margin-bottom:16px}
  .fields{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end}
  .field{display:flex;flex-direction:column;gap:5px}
  .field label{font-size:11px;letter-spacing:.5px;text-transform:uppercase;color:var(--subtle)}
  .field input{background:var(--surface);border:1px solid var(--border);border-radius:7px;
               color:var(--text);padding:8px 10px;font:inherit;font-size:14px;min-width:170px}
  .field input:focus{outline:none;border-color:var(--accent)}
  .inline{display:flex;gap:8px;align-items:center}
  .inline input{background:var(--surface);border:1px solid var(--border);border-radius:7px;
                color:var(--text);padding:6px 9px;font:inherit;font-size:13px;width:120px}
  .formerr{color:var(--accent);font-size:12px;margin-bottom:10px}
  .formerr.inline-err{margin:6px 0 0}

  @media (max-width:980px){
    .side{display:none}
    .exp-head{display:none}
    .exp,.exp.editing{grid-template-columns:1fr 1fr;row-gap:10px}
    .exp .act{justify-content:flex-start}
    .menu-toggle,.mobile-menu .menu-close{display:inline-flex}
  }
  /* Phones: one column, so category, amounts, progress, status and the alert
     stack one under another with nothing cut off or overlapping. */
  @media (max-width:560px){
    .exp,.exp.editing{grid-template-columns:1fr}
  }
</style>
<link rel="stylesheet" href="frontend/statement_download.css">
<link rel="stylesheet" href="frontend/category_icons.css">
<!-- Same look as the redesigned Overview (navy sidebar, sections, type) -->
<link rel="stylesheet" href="frontend/slushie-theme.css">
<link rel="stylesheet" href="frontend/remove-confirm.css">
<link rel="stylesheet" href="frontend/budgets-visuals.css">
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
      <a class="on" href="budgets.php"><?= slushie_icon('budgets') ?>Budgets</a>
      <a href="spending-calendar.php"><?= slushie_icon('calendar') ?>Spending Calendar</a>
      <a href="spending-analytics.php"><?= slushie_icon('analytics') ?>Spending Analytics</a>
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
    <div class="topbar"><button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-haspopup="dialog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><span class="page-name">Budgets</span><?php appearance_controls(); ?></div>
    <?php appearance_feedback(); ?>

    <div class="wrap">

      <div class="head">
        <div>
          <h1>My Budget</h1>
          <p>Set monthly limits and see what you have spent against them.</p>
        </div>
        <div class="btns">
          <?php statement_download_controls(); ?>
        </div>
      </div>

      <?php if ($error): ?>
        <div class="err"><?= e($error) ?></div>
      <?php endif; ?>

      <?php if ($flashError && $flashForm === null): ?>
        <div class="err"><?= e($flashError) ?></div>
      <?php endif; ?>

      <!-- ---------------- SUMMARY + SAVINGS RATE (card #228) ---------------- -->
      <div class="summary-row">
        <div class="summary bud-stat">
          <span class="bud-stat-ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M21 12a9 9 0 1 1-9-9v9z M15 3.5A9 9 0 0 1 20.5 9H15z"/></svg></span>
          <div class="month"><?= e($monthLbl) ?></div>
          <div class="total"><span data-money-sum="<?= e(json_encode(array_column($budgets, 'displaySpent'))) ?>">—</span></div>
          <div class="meta">
            of <span data-money-sum="<?= e(json_encode(array_column($budgets, 'displayAmount'))) ?>">—</span> monthly budget<?php
              if ($totalBudgetCents > 0): ?> · <?= e(header_pct($totalSpentCents, $totalBudgetCents)) ?>% used<?php
              endif; ?>
          </div>
          <?php if ($totalBudgetCents > 0): $usedAll = (int) header_pct($totalSpentCents, $totalBudgetCents); ?>
            <div class="bar bud-overall" aria-hidden="true"><i class="<?= $usedAll >= 100 ? '' : 'ok' ?>" style="width:<?= min(100, max(0, $usedAll)) ?>%"></i></div>
          <?php endif; ?>
        </div>

        <div class="summary bud-stat bud-stat-save" id="savings-summary">
          <span class="bud-stat-ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 2v20M17 6.5c0-1.9-2.2-3-5-3s-5 1.2-5 3.3S9.3 9.9 12 10.5s5 1.6 5 3.8-2.2 3.4-5 3.4-5-1.2-5-3"/></svg></span>
          <div class="month">Savings rate</div>
          <div class="total"><span id="savings-rate">—</span></div>
          <div class="meta">Income this month: <span id="income-val">—</span></div>
          <div class="meta">Expenses this month: <span id="expenses-val">—</span></div>
        </div>
      </div>

      <!-- ---------------- BUDGET ADJUSTMENT (card #282) ---------------- -->
      <?php if (!$edit): ?>
        <div class="secs one bud-adjust-wrap">
          <section class="sec sec-grape" aria-labelledby="budget-adjustment-title">
            <div class="sec-h"><?= slushie_icon('budgets') ?><h2 id="budget-adjustment-title">Budget Adjustment</h2></div>
            <section class="card adjust" id="budget-adjustment" aria-labelledby="budget-adjustment-title" hidden>
              <div class="adj-body" aria-live="polite"></div>
            </section>
          </section>
        </div>
      <?php endif; ?>

      <!-- ---------------- EXPENSES ---------------- -->
      <div class="secs one">
        <section class="sec" aria-labelledby="sec-expenses">
          <div class="sec-h"><?= slushie_icon('budgets') ?><h2 id="sec-expenses">Expenses</h2></div>
          <div class="card">
            <div class="ch">
              <?php if (!$showAdd): ?>
                <a class="btn sm primary" href="budgets.php?add=1">Add Expense</a>
              <?php endif; ?>
            </div>

            <?php if ($showAdd): ?>
              <form class="addform" method="post" action="budgets.php">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="inputCurrency" value="<?= e($currency ?? '') ?>">
                <?php if ($flashError && $flashForm === 'add'): ?>
                  <div class="formerr"><?= e($flashError) ?></div>
                <?php endif; ?>
                <div class="fields">
                  <div class="field">
                    <label for="add-cat">Category</label>
                    <input id="add-cat" name="category" list="catopts" autocomplete="off" maxlength="50" required
                           value="<?= e($flashForm === 'add' ? $flashCategory : '') ?>">
                    <datalist id="catopts">
                      <option value="Housing and bills"></option>
                      <option value="Groceries"></option>
                      <option value="Eating out"></option>
                      <option value="Transport"></option>
                      <option value="Other"></option>
                    </datalist>
                  </div>
                  <div class="field">
                    <label for="add-amt">Amount (<span data-currency-label></span>)</label>
                    <input id="add-amt" name="amount" data-money-input required
                           value="<?= e($flashForm === 'add' ? $flashAmount : '') ?>">
                  </div>
                  <div class="field">
                    <button class="btn primary" type="submit">Save</button>
                  </div>
                  <div class="field">
                    <a class="btn" href="budgets.php">Cancel</a>
                  </div>
                </div>
              </form>
            <?php endif; ?>

            <?php if (!$error && count($budgets) === 0): ?>
              <div class="empty">You have not set any budgets yet.</div>
            <?php elseif (!$error): ?>
              <div class="exp-head editing">
                <div>Category</div>
                <div>Spent</div>
                <div>Progress</div>
                <div>Status</div>
                <div></div>
              </div>

              <?php foreach ($budgets as $b):
                    $sc   = (int) $b['spentCents'];
                    $bc   = (int) $b['budgetCents'];
                    $p    = (int) $b['usedPercent'];
                    $low  = (bool) $b['isLow'];
                    $cls  = $p >= 100 ? '' : ($low ? 'near' : 'ok');
              ?>
                <div class="exp editing" data-category="<?= e($b['category']) ?>">
                  <div class="cat"><?= e($b['category']) ?></div>
                  <div class="amt">
                    <span class="spent-val"><?= e(budgets_format_amount($b['displaySpent'], $currency)) ?></span>
                    <span class="of">of <span class="budget-amt"><?= e(budgets_format_amount($b['displayAmount'], $currency)) ?></span><?php if (!empty($b['note'])): ?> <span class="carryover-note"><?= e($b['note']) ?></span><?php endif; ?></span>
                  </div>
                  <div class="prog">
                    <?php if ($modifyId === (int) $b['id']): ?>
                      <form class="inline" method="post" action="budgets.php">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="modify">
                        <input type="hidden" name="inputCurrency" value="<?= e($currency ?? '') ?>">
                        <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                        <input name="amount" data-money-input required aria-label="Budget amount in <?= e($currency) ?>"
                               data-money-original="<?= e(money_round($b['amount'], money_currency($currency)['precision'])) ?>"
                               value="<?= e($flashForm === 'modify' ? $flashAmount : money_round($b['amount'], money_currency($currency)['precision'])) ?>">
                        <button class="btn sm primary" type="submit">Save</button>
                        <a class="btn sm" href="budgets.php">Cancel</a>
                      </form>
                    <?php else: ?>
                      <div class="pct"><?= $p ?>%</div>
                      <div class="bar"><i class="<?= $cls ?>" style="width:<?= min(100, max(0, $p)) ?>%"></i></div>
                    <?php endif; ?>
                    <?php if ($modifyId === (int) $b['id'] && $flashForm === 'modify' && $flashError): ?>
                      <div class="formerr inline-err"><?= e($flashError) ?></div>
                    <?php endif; ?>
                  </div>
                  <div>
                    <span class="status <?= $low ? 'low' : 'ok' ?>"><?= $low ? 'Low On Funds' : 'Funds Available' ?></span>
                  </div>
                  <div class="act">
                    <?php if ($modifyId !== (int) $b['id']): ?>
                      <a class="btn sm" href="budgets.php?modify=<?= (int) $b['id'] ?>">Edit</a>
                    <?php endif; ?>
                    <form method="post" action="budgets.php" style="display:inline">
                      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                      <input type="hidden" name="action" value="remove">
                      <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                      <button class="btn sm danger" type="submit">Remove</button>
                    </form>
                  </div>
                  <?php if (!$edit):
                        $alert = $b['budget'] > 0 && $b['spent'] >= 0
                          ? budget_alert_for_percent((string) $b['category'], $p,
                              budgets_format_amount($b['displaySpent'], $currency), budgets_format_amount($b['displayAmount'], $currency))
                          : null;
                        if ($alert !== null):
                          $alertMod = $alert['level'] === 'warning' ? 'warning' : 'heads-up';
                  ?>
                    <div class="budget-alert budget-alert--<?= $alertMod ?>" role="status" data-level="<?= e($alert['level']) ?>"><?= e($alert['message']) ?></div>
                  <?php endif; endif; ?>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </section>
      </div>

    </div>
  </div>
</div>
<nav class="bottom-nav" aria-label="Quick navigation">
  <a href="overview.php" aria-label="Overview"><?= slushie_icon('overview') ?></a>
  <a href="transactions.php" aria-label="Transactions"><?= slushie_icon('transactions') ?></a>
  <a class="on" href="budgets.php" aria-label="Budgets"><?= slushie_icon('budgets') ?></a>
  <a href="goals.php" aria-label="Goals"><?= slushie_icon('goals') ?></a>
  <button type="button" id="bottom-more" aria-label="More pages" aria-controls="mobile-menu" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></button>
</nav>
<dialog class="mobile-menu" id="mobile-menu" aria-label="Navigation menu"></dialog>
<?php require __DIR__ . '/partials/money.php'; ?>
<!-- Remove Budget confirmation: same window as every other Remove -->
<div class="remove-modal" id="remove-budget-modal" role="alertdialog" aria-modal="true" aria-labelledby="remove-budget-title" aria-describedby="remove-budget-text" hidden>
  <div class="remove-dialog">
    <h2 id="remove-budget-title">Remove budget?</h2>
    <p class="remove-text" id="remove-budget-text"></p>
    <div class="remove-actions">
      <button type="button" class="btn" id="remove-budget-cancel">Cancel</button>
      <button type="button" class="btn danger solid" id="remove-budget-confirm">Remove</button>
    </div>
  </div>
</div>
<script type="module" src="frontend/statement_download.js"></script>
<script type="module" src="frontend/budget_adjustment.js"></script>
<script type="module">
const menu = document.getElementById('mobile-menu'), menuToggle = document.getElementById('menu-toggle');
const sidebar = document.querySelector('.side'), mobile = window.matchMedia('(max-width:980px)');
if (menuToggle && menu && sidebar) {
  menuToggle.onclick = () => { menu.append(sidebar); menu.showModal(); menuToggle.setAttribute('aria-expanded','true'); const c = document.getElementById('menu-close'); if (c) c.focus(); };
  const menuClose = document.getElementById('menu-close');
  if (menuClose) menuClose.onclick = () => menu.close();
  const bottomMore = document.getElementById('bottom-more');
  if (bottomMore) bottomMore.onclick = menuToggle.onclick;
  menu.onclose = () => { document.querySelector('.shell').prepend(sidebar); menuToggle.setAttribute('aria-expanded','false'); (mobile.matches ? menuToggle : sidebar.querySelector('a')).focus(); };
  menu.onclick = event => { if (event.target.closest('a')) menu.close(); };
  mobile.addEventListener('change', () => { if (!mobile.matches && menu.open) menu.close(); });
  window.addEventListener('pageshow', () => { if (menu.open) menu.close(); else if (sidebar.parentElement === menu) menu.onclose(); });
}
// Remove asks first. Each Remove button is a form that posts to this page, so
// the window shows the category name and, on Remove, sends that same form.
const removeModal = document.getElementById('remove-budget-modal');
const removeText = document.getElementById('remove-budget-text');
const removeCancel = document.getElementById('remove-budget-cancel');
const removeConfirm = document.getElementById('remove-budget-confirm');
let removeForm = null;
function closeRemove() { removeModal.hidden = true; removeForm = null; }
document.querySelectorAll('form input[name="action"][value="remove"]').forEach(input => {
  input.form.addEventListener('submit', event => {
    event.preventDefault();
    const row = input.form.closest('.exp');
    removeForm = input.form;
    removeText.textContent = 'Remove "' + (row ? row.dataset.category : 'this budget') + '"? This cannot be undone.';
    removeModal.hidden = false;
    removeCancel.focus();
  });
});
removeCancel.addEventListener('click', closeRemove);
removeModal.addEventListener('click', event => { if (event.target === removeModal) closeRemove(); });
document.addEventListener('keydown', event => { if (event.key === 'Escape' && !removeModal.hidden) closeRemove(); });
removeConfirm.addEventListener('click', () => {
  if (!removeForm) return;
  removeConfirm.disabled = true;
  removeForm.submit(); // submit() skips the listener above, so it posts normally
});

async function loadSavingsRate() {
  const income = document.getElementById('income-val');
  const expenses = document.getElementById('expenses-val');
  const rate = document.getElementById('savings-rate');

  try {
    const res = await fetch('api/savings_rate.php', { credentials: 'same-origin' });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const data = await res.json();
    const money = n => n.toLocaleString('en-US', { style: 'currency', currency: 'USD' });

    income.textContent = money(data.income);
    expenses.textContent = money(data.expenses);
    if (data.savings_rate === null) {
      rate.textContent = 'Add your income to see your savings rate.';
      rate.classList.add('rate-note');
    } else {
      rate.textContent = data.savings_rate + '%';
    }
  } catch (err) {
    rate.textContent = 'Savings rate is unavailable right now.';
    rate.classList.add('rate-note');
  }
}
loadSavingsRate();
</script>
<script type="module" src="frontend/budgets-visuals.js"></script>
<script type="module" src="frontend/avatar.js"></script>
</body>
</html>
