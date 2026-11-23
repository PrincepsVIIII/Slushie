# Slushie PHP API

This repository contains PHP endpoints for authentication and bills. It stores users and bills in MySQL and uses a `PHPSESSID` cookie to keep a user signed in.

## How requests flow

1. Each API URL names a PHP file in [`api/`](api/). The file checks the HTTP method and calls its auth handler. Signup runs the script in [`backend/auth/signup.php`](backend/auth/signup.php). A wrong method returns `405`; the web server handles unknown files with `404`.
2. **Signup** reads `username`, `password`, and `confirm_password` in [`backend/auth/signup.php`](backend/auth/signup.php). It validates the input, creates the `users` table if needed, stores a bcrypt password hash through [`backend/db.php`](backend/db.php), and starts a session for the new user. The database itself must already exist.
3. **Login** in [`backend/auth/login.php`](backend/auth/login.php) reads form fields `username` and `password`. It finds the user, checks the submitted password with `password_verify()`, regenerates the session ID, and stores `user_id` in the session. A wrong password or unknown username follows the same failure path.
4. **Session check** in [`backend/auth/session.php`](backend/auth/session.php) reads the `PHPSESSID` cookie and returns whether the session has a valid `user_id`. It does not query MySQL.
5. **Logout** in [`backend/auth/logout.php`](backend/auth/logout.php) clears and destroys the session and expires its cookie.
6. **Bills** in [`backend/bills.php`](backend/bills.php) uses the session's numeric `user_id` for every read and write. Clients do not supply a username or user ID.

Passwords are never stored as plaintext. Username input is trimmed and lowercased; password input is kept as entered. Signup requires a password of at least 8 characters and at most 72 bytes.

| Method | Path | Request | Response |
| --- | --- | --- | --- |
| `POST` | `/api/signup.php` | `username`, `password`, `confirm_password` as form fields or JSON | With `Accept: application/json`, returns JSON (`200` on success, `400` for validation errors). A form client without that header gets a `303` redirect on success. |
| `POST` | `/api/login.php` | `username`, `password` as `x-www-form-urlencoded` form fields | `303` to the app's `overview.php` on success or `frontend/login.php` on invalid credentials; `503` if the database is unavailable. |
| `GET` | `/api/session.php` | Send the session cookie | `200 {"authenticated":true}` or `401 {"authenticated":false}`. |
| `GET` | `/api/csrf.php` | Send the session cookie | `200 {"csrfToken":"…"}` with the shared session token for import and Settings writes; `401` without authentication. Send the token in `X-CSRF-Token` on those writes. |
| `POST` | `/api/logout.php` | Send the session cookie | `303` to the app's `frontend/login.php`; the old session is no longer valid. |
| `GET` | `/api/bills.php` | Send the session cookie | `200` JSON array of all owned bills, including past bills. |
| `GET` | `/api/bills.php?view=upcoming&limit=3` | Send the session cookie; `limit` is optional | `200` JSON array with the next due date for each bill, ordered by that date then ID. Without `limit`, returns all upcoming bills. |
| `POST` | `/api/bills.php` | JSON `name`, `amount`, `dueDate`, optional `recurrence` and `customIntervalDays` | `201` with the created bill. |
| `PATCH` | `/api/bills.php?id=123` | JSON with at least one editable bill field | `200` with the updated bill. |
| `DELETE` | `/api/bills.php?id=123` | Send the session cookie | `204` with no body. |
| `GET` | `/api/goals.php` | Send the session cookie | `200` JSON array of the user's goals. Each has `id`, `name`, `term` (`short` or `long`), decimal-string `savedAmount` and `targetAmount`, and `completedOn` (a date or `null`). `savedAmount` is the sum of the goal's contributions. |
| `POST` | `/api/goals.php` | JSON `{"name":"Travel fund","targetAmount":"2000.00"}`, plus optional `startingAmount` and `targetDate` (`YYYY-MM-DD`, future) | `201` with the new goal. A target date more than a year away makes it `long`, otherwise `short`. A starting amount is saved as the goal's first contribution. `401` without a session, `400` for invalid fields, `415` if the body is not JSON. |
| `PATCH` | `/api/goals.php?id=123` | JSON with at least one of `name`, `targetAmount`, `savedAmount`, `targetDate`, `monthlyContribution`, or `term`; dates and monthly contributions can be cleared with `null` | `200` with the updated goal. `401` without a session, `404` for a missing or another user's goal, `400` for invalid fields, `415` if the body is not JSON. Monetary input uses the selected currency; optional `inputCurrency` returns `409` if the preference changed. |
| `DELETE` | `/api/goals.php?id=123` | Send the session cookie; the body is ignored | `200` with `deleted` and `id`. Deletes only an owned goal and its contributions; `401` without a session, `404` for a missing or another user's goal. |
| `GET` | `/api/future_projections.php` | Session cookie and optional query parameters `monthlyContribution`, `targetYear`, `strategy`, `bankAccountIds[]`, `investmentAccountIds[]`, and `inputCurrency` | `200` with the projected balance, breakdown, yearly balances, and form options. |

Bill JSON includes `id`, `name`, decimal-string `amount`, `dueDate`, `startDate`, `recurrence`, and `customIntervalDays`. `startDate` is the stored schedule anchor. In the full bill list, `dueDate` is also that anchor; in the upcoming view, it is the next occurrence on or after today's date in `America/New_York`. The upcoming view returns one next occurrence per bill. Editing or deleting a bill changes or removes its whole schedule.

`recurrence` accepts `none` (the default for existing and newly created bills), `biweekly` (every 14 days), `monthly`, `annual`, or `custom`. Custom recurrence requires `customIntervalDays` from 1 to 3650. Monthly and annual dates are calculated from the original anchor, with a date such as January 31 or February 29 clamped to the last day of shorter months. Amounts are returned as decimal strings to preserve cents; writes accept a JSON number or decimal string. Names must be nonblank and at most 255 characters, amounts must be greater than zero with at most two decimal places, and dates must be real `YYYY-MM-DD` dates. `id` and `limit` must be positive integers. Bill requests return `401` without a session, `404` for a missing or another user's bill ID, `400` for invalid values, and `415` if a write body is not JSON.

Future projections default to all owned Investments accounts, zero monthly contributions, a 20-year horizon, and the `balanced` strategy. Use `bankAccountIds[]=12&bankAccountIds[]=34` to include owned bank accounts. Omit `investmentAccountIds` to include all investments, submit `investmentAccountIds[]=56` for a subset, or send an empty `investmentAccountIds=` to exclude investments. The strategies are `conservative` (3%), `balanced` (5%), and `growth` (7%). Target years range from `baseYear + 1` to `baseYear + 50` in New York time.

The response includes `currency`, `baseYear`, `minTargetYear`, `maxTargetYear`, `strategies` keyed by ID with a `label` and `annualReturnPercent`, `investmentAccounts` and `bankAccounts` with `id`, `name`, and `displayBalance`, `investmentAccountCount`, and an `inputs` object with the applied contribution, year, strategy, and selected investment and bank account IDs. The summary fields are `startingBalance`, `projectedBalance`, `totalContributions`, and `estimatedGrowth`. Each point in `yearlyBalances` has `year`, `balance`, and `contributedPrincipal` (starting balance plus contributions to that point). Monetary fields are decimal strings in the selected currency. The calculation applies monthly growth before adding each month's contribution.

The endpoint returns `401` without a session, `400` with `error` and `field` for invalid inputs (including unavailable bank accounts), `409` if the supplied `inputCurrency` differs from the user's setting, and `405` with `Allow: GET` for unsupported methods.

Redirects keep the app's URL prefix. Their destinations can be changed with `SLUSHIE_LOGIN_PATH` and `SLUSHIE_OVERVIEW_PATH`. In Postman, turn off **Automatically follow redirects** for login and logout so you can inspect the `303`.

## Set up MySQL locally

These commands are for macOS with Homebrew. If PHP and MySQL are already installed, start at step 2. PHP needs the `pdo_mysql` extension.

1. Install PHP and MySQL, then start MySQL:

   ~~~bash
   brew install php mysql
   brew services start mysql
   ~~~

2. Open MySQL as an administrator. A fresh Homebrew install normally accepts `mysql -u root`; use `mysql -u root -p` if you set a root password.

   ~~~bash
   mysql -u root
   ~~~

3. Create a local database and an app user at the `mysql>` prompt. Replace the example password with one you choose:

   ~~~sql
   CREATE DATABASE IF NOT EXISTS slushiedev CHARACTER SET utf8mb4;
   CREATE USER 'slushieapp'@'127.0.0.1' IDENTIFIED BY 'replace-this-password';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, REFERENCES ON slushiedev.* TO 'slushieapp'@'127.0.0.1';
   EXIT;
   ~~~

   `CREATE` is needed because the first valid signup creates the `users` table. `UPDATE` and `DELETE` are needed for bill edits, and `REFERENCES` is needed to create the bill foreign key. If you already have a local MySQL account, make sure it has these privileges.

4. Check that the app user can connect (the client will prompt for the password):

   ~~~bash
   mysql --protocol=TCP -h 127.0.0.1 -u slushieapp -p slushiedev
   ~~~

   Run `EXIT;` to leave MySQL. For an account with no password, omit `-p`.

## Run the API

Fill in `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` in [`config.php`](config.php) with the MySQL connection details for your server. This file is gitignored, so provision it separately on Aptitude; do not commit a real password. Then run PHP from the repository root:

~~~bash
cd /path/to/f26-Slushie
php -S 127.0.0.1:8000 -t "$PWD"
~~~

If your local account is `admin` with no password, set `DB_USER` to `admin` and leave `DB_PASS` as `''`. Use the database name you actually created. The API base URL is **`http://127.0.0.1:8000`**. The document root is this repository; PHP serves each endpoint file directly.

As an endpoint check, `GET http://127.0.0.1:8000/api/session.php` should return `401 {"authenticated":false}` before login. This check does not confirm the database connection; signup or login does.

On this development machine, `/Applications/XAMPP/xamppfiles/htdocs/CSE442/2026-Fall/cse-442q` links to this repository. Start XAMPP's Apache and MySQL. The local base URL is **`http://localhost/CSE442/2026-Fall/cse-442q`**. The older `/f26-Slushie` link also works. The `.php` endpoints do not depend on Apache rewrite rules.

The database must exist before signup. The first successful signup creates `users`; login against an empty database returns `503` until that table exists. Import `db/schema.sql` before using bills to create `bills` with recurrence support (and the Overview tables). The table definitions use `CREATE TABLE IF NOT EXISTS`. The root `index.php` still reads a separate `Slush` table that is not defined in that schema, so its database error does not indicate an auth API failure.

On Aptitude (development) and Cattle (production), serve the repository at `/CSE442/2026-Fall/cse-442q` and provide a server-specific, uncommitted `config.php`. The base URLs are `https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442q` and `https://cattle.cse.buffalo.edu/CSE442/2026-Fall/cse-442q`. The `base_url` value ends at `cse-442q`; requests append `/api/login.php`, `/api/session.php`, and so on. The web server serves these PHP files directly. Check `GET {{base_url}}/api/session.php` first: an unauthenticated request should return `401`. An HTML `404` means the file is not reachable at that URL.

When deploying by `scp`, copy all `api/*.php` endpoint files, `backend/`, `frontend/`, and the root PHP pages required by the app. Delete the old `api/.htaccess` and `api/routes.php` from the server. Keep each server's own `config.php` and database credentials. Apply `db/schema.sql` to create the bills table. A successful local XAMPP check does not update the two servers.

The `api/` endpoint files require PHP support but no URL rewrite configuration. The PHP built-in server can run them with the document-root command above.

## Test with Postman

For native KeyBank CSV uploads, see [the import API guide](docs/keybank-import-api.md)
for session/CSRF setup, multipart requests, error responses, classification rules,
server limits, and isolated integration tests.

[`backend/tests/Task_224.postman_collection.json`](backend/tests/Task_224.postman_collection.json) is an exported snapshot, not the live Postman tests. In your actual Postman collection or environment, set `base_url` to one of these values, without `/api` or a trailing slash:

| Target | `base_url` |
| --- | --- |
| XAMPP | `http://localhost/CSE442/2026-Fall/cse-442q` |
| Aptitude (development) | `https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442q` |
| Cattle (production) | `https://cattle.cse.buffalo.edu/CSE442/2026-Fall/cse-442q` |

For login and logout, turn off **Automatically follow redirects** in each request's Settings tab to inspect the `303` response.

For a clean end-to-end test, send these requests in this order:

1. `GET /api/session.php` before login: expect `401` and `{"authenticated":false}`.
2. `POST /api/signup.php` with `x-www-form-urlencoded` fields `username`, `password`, and `confirm_password`, plus `Accept: application/json`: expect `200` JSON with `success: true`. Log out first if Postman already has a session, and use a new username if an earlier signup created the account. Use that username and password for the later login request.
3. `GET /api/session.php` using Postman's cookie jar: expect `200` and `{"authenticated":true}`.
4. `POST /api/logout.php`: expect `303` to the app's `frontend/login.php`. Then `GET /api/session.php`: expect `401`.
5. `POST /api/login.php` with `x-www-form-urlencoded` `username` and `password`: expect `303` to the app's `overview.php`. Then `GET /api/session.php`: expect `200` and `{"authenticated":true}`.
6. To test a wrong password, log out first, send login with the wrong password, and check that the session stays unauthenticated.

Postman must keep the `PHPSESSID` cookie between related requests; check **Cookies** for the target host if the session result is unexpected. Run the anonymous session request after logout. Log out before each negative login case so an earlier successful session does not remain authenticated. To test replay after logout, save your own `PHPSESSID` value before logout, clear Postman's cookies for that host after logout, and send a session request with the saved cookie. A fixed cookie from an exported collection does not test replay of *your* session.

### Future projections collection

Run the shared development seed with `php db/db-seed.php`, or load the projection seed after `db/schema.sql`. The `projections10` fixture contains Retirement ($73,000), Brokerage ($7,800), and Savings ($2,000). [Projection seed](db/seed-future-projections.sql)

Import the collection and set `base_url` to the app root without a trailing slash. Set `projection_password` to `Slushie2026!` for a freshly seeded account. If the account already exists, use its current password. Run the collection in order with the cookie jar enabled and automatic redirects disabled for login. The collection discovers the base year and account IDs from the API. [Future projections Postman collection](backend/tests/Task_215.postman_collection.json)

### Overview collection

[Task 351 - Overview backend](backend/tests/Task_351.postman_collection.json) automates the six Overview backend cases with 39 requests. It assumes [the Overview SQL seed](db/seed-overview-tests.sql) has already been run against the target database. The three accounts are `overviewdev`, `edgesdev`, and `emptydev`, with password `Slushie2026!`. The collection does not create accounts or load/reset fixtures.

Set `base_url` to the application root without `/api` or a trailing slash. Set `edges_user_id` to the ID returned by:

~~~sql
SELECT id FROM users WHERE username = 'edgesdev';
~~~

Run the entire collection in order with the cookie jar enabled. Redirect following is disabled in the requests so login/logout `303` responses can be checked. The final request disables cookies to check anonymous access. The assertions inspect the real `overview.php` HTML and the existing transactions API; there is no Overview JSON endpoint. SQL-only properties such as the missing bank category are supplied by the seed, while Postman checks their visible effect on category totals.

Test 1 changes the seeded housing amount from `190.00` to `390.00` through the transactions API, checks persistence after a new login, and restores `190.00`. Let the collection finish after assertion failures so restoration runs; do not use `--bail`. If interrupted before restoration, rerun the seed or restore that fixture before another run:

~~~sql
UPDATE transactions
SET amount = 190.00
WHERE description = 'UB CAMPUS HOUSING'
  AND user_id = (SELECT id FROM users WHERE username = 'overviewdev');
~~~

With Newman installed, the same collection can be run from the repository root:

~~~sh
newman run backend/tests/Task_351.postman_collection.json \
  --env-var 'base_url=http://localhost/CSE442/2026-Fall/cse-442q' \
  --env-var 'edges_user_id=REPLACE_WITH_SEEDED_ID' \
  --ignore-redirects
~~~

### Upcoming bills collection

[`backend/tests/Task_209.postman_collection.json`](backend/tests/Task_209.postman_collection.json) creates and checks the bill fixtures through the API. Use an empty, dedicated `bob` test account in a database whose bills table has the recurrence columns. Create `bob` once through `/api/signup.php` if needed, then set `base_url` and `bob_password` in a private Postman environment. Run the collection in order with Postman's cookie jar enabled and without automatically following the login redirect. The collection calculates due dates from the current New York date, runs the six original bill cases and two recurrence cases, checks validation and cross-user ownership, and deletes its fixtures at the end. For the cross-user checks, also create an empty, dedicated second test account and set `other_username` and `other_password` in the environment.

To inspect the stored hash after signup, connect to your local database and run:

~~~sql
SELECT username, password FROM users WHERE username = 'securedev';
~~~

The `password` column contains a bcrypt hash, normally beginning with `$2y$`. Use `/api/login.php` to check a candidate password; the original password cannot be read from the hash.

## Project map

~~~text
api/signup.php                  Signup endpoint
api/login.php                   Login endpoint
api/session.php                 Session endpoint
api/logout.php                  Logout endpoint
api/bills.php                   Bills endpoint (all methods and upcoming view)
api/goals.php                   Goals endpoint (list, create, and change a goal's term)
backend/bills.php               Bill validation and database operations
backend/goals.php               Goal queries (shared with goals.php) and the goals API handler
backend/auth/signup.php        Signup implementation
backend/auth/login.php         Login handler
backend/auth/logout.php        Logout handler
backend/auth/session.php       Session handler and shared session helpers
backend/auth/schema.php        Creates the users table when signup needs it
backend/db.php                 PDO MySQL connection
config.php                     MySQL connection settings
backend/tests/                  Postman collection for manual API checks
db/schema.sql                   Database schema, including bills and goals
db/seed-goals.sql               Test accounts goalterm1 and goalterm1u (password tester) with sample goals
goals.php                       Goals page (overview, goals list, edit goal pop-up)
~~~


Existing databases need `php db/migrate-currency.php` before currency-aware seeds or endpoints are used. Goals also add missing edit columns when accessed, including a separate currency for monthly contributions. Goal responses retain original amounts and include `currency`, `displayCurrency`, `displaySavedAmount`, `displayTargetAmount`, `monthlyContributionCurrency`, and `displayMonthlyContribution`. Unchanged edit prefills preserve the original amounts; saved-total edits add adjustments without rewriting previous contributions.

Settings, shared frontend money helpers, and future Accounts/import integration are documented in [docs/frontend-currency-guide.md](docs/frontend-currency-guide.md).

## Spending Calendar test data

After applying the schema and currency migration, import [db/seed-spending-calendar.sql](db/seed-spending-calendar.sql) using phpMyAdmin's SQL tab or the MySQL client:

~~~bash
mysql -h HOST -u USER -p DATABASE < db/seed-spending-calendar.sql
~~~

Sign in as **cal1** with password **Slushie2026!**. Re-running this standalone seed preserves the account ID, resets its password and currency to the test defaults, and replaces only its transactions, bills, and budgets. Other accounts are unaffected. The shared `db/db-seed.php` command does not automatically run this file.

Navigate to **November 2026** for the acceptance fixtures: November 25 has Wegmans ($13.20), Tim Hortons ($6.72), and NFTA Bus ($3.00), totaling $22.92. Phone bill is $45.00 on November 16; Water bill is $60.00 on November 27. Both bills repeat monthly, and none is due November 25. Additional rows cover refunds, a card payment, and income. Three sample purchases populate the database's current month when it differs from November 2026.

The seed also supplies monthly Groceries ($20.00) and Shopping ($30.00) budgets. A date's dollar amount is red when it includes purchases in a category whose cumulative monthly purchases exceed its limit including carryover as of that day. Later purchases in that category also make the amount red. Dates without purchases in an over-budget category have green amounts, including empty dates and days with purchases only in categories within budget. Calendar backgrounds do not change with budget status. Day Details names each exceeded budget with purchases that day and shows the monthly purchase total and limit. Refunds, card payments, income, and bill schedules do not reduce or increase these purchase totals. Colors depend on the server's transactions and carryover for the displayed month. Amounts stay neutral while budgets or transactions are unavailable, when no budgets exist, or when a budget uses a different currency from the account. The existing budgets API does not convert limits or historical spending across currencies.

Overview includes a miniature Spending Calendar at the bottom of its right column. It opens on the current New York month, supports previous/next month navigation, and shows the same daily purchase totals and budget colors as the full page. One yellow dot marks any date with one or more bills due, including recurring bills; bill names appear on the full calendar. Select a date to open its Day Details, or use Open to view the displayed month. Calendar data loads through authenticated, read-only API requests; loading and failed requests keep unavailable totals or colors neutral and offer Retry or Log in as appropriate.
