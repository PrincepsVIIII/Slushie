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

## Auth test flow

Run [`backend/tests/auth/task-224-tests.php`](backend/tests/auth/task-224-tests.php) for the login and session checks. The test reads the existing `securedev` account, sends HTTP requests to the configured backend, and does not create, update, or delete user accounts.

Set `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` for both the PHP server and the test CLI. The test also requires `SLUSHIE_TEST_DB_NAME` to match the database selected by the CLI connection. Use the test database for local runs; when running on the dev server, configure these values for the dev server database.

Start the server from the repository root:

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_NAME = 'slushie_test'
$env:DB_USER = 'your_test_user'
$env:DB_PASSWORD = 'your_test_password'
php -S 127.0.0.1:8000 api\routes.php
```

In a second PowerShell terminal, set the same database environment and run the test:

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_NAME = 'slushie_test'
$env:DB_USER = 'your_test_user'
$env:DB_PASSWORD = 'your_test_password'
$env:SLUSHIE_TEST_BASE_URL = 'http://127.0.0.1:8000'
$env:SLUSHIE_TEST_DB_NAME = 'slushie_test'
php backend\tests\auth\task-224-tests.php
```

For dev-server runs, use the dev server's `DB_*` values and backend URL, and set `SLUSHIE_TEST_DB_NAME` to that server's database name. The script verifies its own database connection against this value before testing. It makes no database changes.
