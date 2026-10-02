# Slushie login backend

This repository contains a small PHP login, signup, and session backend.

## Routes

[`api/routes.php`](api/routes.php) is the entry point for these endpoints:

| Method | Path | Behavior |
| --- | --- | --- |
| `POST` | `/api/login` | Accepts form fields `username` and `password`. On success, regenerates the session ID and redirects to Overview with `303`. Unknown users and wrong passwords both set the same generic session error and redirect to Login with `303`. |
| `POST` | `/api/signup` | Accepts `username`, `password`, and `confirm_password`. Creates the account, starts a session, and redirects to Overview with `303`; JSON clients receive a JSON result. |
| `GET` | `/api/session` | Returns `{"authenticated":true}` with `200`, or `{"authenticated":false}` with `401`. |
| `POST` | `/api/logout` | Clears session data, expires the cookie, destroys the session, and redirects to Login with `303`. |

Unknown paths return `404`; a wrong method on a known path returns `405` with an `Allow` header. Configure the web server to send `/api/*` requests to `api/routes.php`. For local development with PHP installed, run `php -S localhost:8000 api/routes.php` from the repository root. The exact production rewrite rule depends on the web server.

The redirect targets default to `/login.php` and `/overview.php`. Set `SLUSHIE_LOGIN_PATH` and `SLUSHIE_OVERVIEW_PATH` in the PHP server environment if the frontend uses other paths.

## Database

Set `DB_HOST`, `DB_PORT`, `DB_NAME`, and `DB_USER` in the PHP server environment, and enable PDO MySQL. Set `DB_PASSWORD` when the account has a password; if the variable is absent, the backend uses an empty password for local development. `DB_DATABASE`, `DB_USERNAME`, `DB_PASS`, and the older `SLUSHIE_DB_*` names are accepted as aliases. Do not commit credentials. Signup creates the `users` table if it does not exist, so its database account needs permission to create tables.

The code expects `users(id, username, password)`, with a positive integer ID, unique username, and a bcrypt hash in `password`. The password column needs at least 60 characters; `VARCHAR(255)` is suitable. Plaintext passwords are never accepted. Password input is not trimmed, and inputs over bcrypt's 72-byte limit are rejected.

## Running the auth integration test

The integration test sends HTTP requests to a running backend and creates then removes a test account. Use a dedicated disposable MySQL database whose name contains `test` (for example, `slushie_test`). The PHP server and the test CLI process each need the database settings in their own environment. The test CLI process also needs its three `SLUSHIE_TEST_*` variables.

In one PowerShell terminal, set the database environment and start the server from the repository root:

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_NAME = 'slushie_test'
$env:DB_USER = 'your_test_user'
$env:DB_PASSWORD = 'your_test_password'
php -S 127.0.0.1:8000 api\routes.php
```

In a second PowerShell terminal, set the same database environment and the test settings, then run the test:

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_NAME = 'slushie_test'
$env:DB_USER = 'your_test_user'
$env:DB_PASSWORD = 'your_test_password'
$env:SLUSHIE_TEST_ALLOW_DB_WRITES = '1'
$env:SLUSHIE_TEST_BASE_URL = 'http://127.0.0.1:8000'
$env:SLUSHIE_TEST_DB_NAME = 'slushie_test'
php backend\tests\auth_integration_test.php
```

PowerShell `$env:` assignments apply to commands started from that terminal only. If using `setx`, open new terminals (and restart VS Code if needed) before running the test. Do not point the test at a production database or commit database credentials.

## Sessions and later page integration

Session cookies use `HttpOnly`, `SameSite=Lax`, and `Secure` when PHP receives an HTTPS request. Serve the site over HTTPS. The login form can display and clear `$_SESSION['login_error']` after a failed attempt.

At the start of each protected page, require `backend/auth/session.php` and call `$userId = auth_require_login();` before output or any other `session_start()` call. Scope its data queries and updates to that ID with prepared statements; never use a URL or form account ID to select whose data to show or edit.

The deployed schema, frontend paths, and browser/database checks need confirmation once those parts of the project exist.
