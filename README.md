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

Set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` in the PHP server environment, and enable PDO MySQL. `DB_DATABASE`, `DB_USERNAME`, `DB_PASS`, and the older `SLUSHIE_DB_*` names are accepted as aliases. Do not commit credentials. Signup creates the `users` table if it does not exist, so its database account needs permission to create tables.

The code expects `users(id, username, password)`, with a positive integer ID, unique username, and a bcrypt hash in `password`. The password column needs at least 60 characters; `VARCHAR(255)` is suitable. Plaintext passwords are never accepted. Password input is not trimmed, and inputs over bcrypt's 72-byte limit are rejected.

## Sessions and later page integration

Session cookies use `HttpOnly`, `SameSite=Lax`, and `Secure` when PHP receives an HTTPS request. Serve the site over HTTPS. The login form can display and clear `$_SESSION['login_error']` after a failed attempt.

At the start of each protected page, require `backend/auth/session.php` and call `$userId = auth_require_login();` before output or any other `session_start()` call. Scope its data queries and updates to that ID with prepared statements; never use a URL or form account ID to select whose data to show or edit.

The deployed schema, frontend paths, and browser/database checks need confirmation once those parts of the project exist.
