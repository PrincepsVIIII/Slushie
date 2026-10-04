# Slushie authentication API

This repository contains a PHP API for signup, login, session checks, and logout. It stores users in MySQL and uses a `PHPSESSID` cookie to keep a user signed in.

## How requests flow

1. The web server sends `/api/*` requests to [`api/routes.php`](api/routes.php). It checks the path and HTTP method, then runs the corresponding auth handler. Signup runs the script in [`backend/auth/signup.php`](backend/auth/signup.php). Unknown paths return `404`; a wrong method returns `405`.
2. **Signup** reads `username`, `password`, and `confirm_password` in [`backend/auth/signup.php`](backend/auth/signup.php). It validates the input, creates the `users` table if needed, stores a bcrypt password hash through [`backend/db.php`](backend/db.php), and starts a session for the new user. The database itself must already exist.
3. **Login** in [`backend/auth/login.php`](backend/auth/login.php) reads form fields `username` and `password`. It finds the user, checks the submitted password with `password_verify()`, regenerates the session ID, and stores `user_id` in the session. A wrong password or unknown username follows the same failure path.
4. **Session check** in [`backend/auth/session.php`](backend/auth/session.php) reads the `PHPSESSID` cookie and returns whether the session has a valid `user_id`. It does not query MySQL.
5. **Logout** in [`backend/auth/logout.php`](backend/auth/logout.php) clears and destroys the session and expires its cookie.

Passwords are never stored as plaintext. Username input is trimmed and lowercased; password input is kept as entered. Signup requires a password of at least 8 characters and at most 72 bytes.

| Method | Path | Request | Response |
| --- | --- | --- | --- |
| `POST` | `/api/signup` | `username`, `password`, `confirm_password` as form fields or JSON | With `Accept: application/json`, returns JSON (`200` on success, `400` for validation errors). A form client without that header gets a `303` redirect on success. |
| `POST` | `/api/login` | `username`, `password` as `x-www-form-urlencoded` form fields | `303` to the app's `overview.php` on success or `frontend/login.php` on invalid credentials; `503` if the database is unavailable. |
| `GET` | `/api/session` | Send the session cookie | `200 {"authenticated":true}` or `401 {"authenticated":false}`. |
| `POST` | `/api/logout` | Send the session cookie | `303` to the app's `frontend/login.php`; the old session is no longer valid. |

Redirects keep the app's URL prefix. Their destinations can be changed with `SLUSHIE_LOGIN_PATH` and `SLUSHIE_OVERVIEW_PATH`. The local API router does not serve those pages. In Postman, turn off **Automatically follow redirects** for login and logout so you can inspect the `303` instead of seeing a `404` from the redirected page.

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
   GRANT SELECT, INSERT, CREATE ON slushiedev.* TO 'slushieapp'@'127.0.0.1';
   EXIT;
   ~~~

   `CREATE` is needed because the first valid signup creates the `users` table. If you already have a local MySQL account, such as `admin` with an empty password, you can use it if it has `SELECT`, `INSERT`, and `CREATE` privileges on this database.

4. Check that the app user can connect (the client will prompt for the password):

   ~~~bash
   mysql --protocol=TCP -h 127.0.0.1 -u slushieapp -p slushiedev
   ~~~

   Run `EXIT;` to leave MySQL. For an account with no password, omit `-p`.

## Run the API

Fill in `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` in [`config.php`](config.php) with the MySQL connection details for your server. This file is gitignored, so provision it separately on Aptitude; do not commit a real password. Then run PHP from the repository root:

~~~bash
cd /path/to/f26-Slushie
test -f "$PWD/api/routes.php"
php -S 127.0.0.1:8000 -t "$PWD" "$PWD/api/routes.php"
~~~

If your local account is `admin` with no password, set `DB_USER` to `admin` and leave `DB_PASS` as `''`. Use the database name you actually created. The API base URL is **`http://127.0.0.1:8000`**. Restart the PHP server after changing its launch command. The absolute document-root and router paths above avoid `Failed opening required 'api/routes.php'` when PHP is started from another directory.

As a routing check, `GET http://127.0.0.1:8000/api/session` should return `401 {"authenticated":false}` before login. This check does not confirm the database connection; signup or login does.

On this development machine, `/Applications/XAMPP/xamppfiles/htdocs/CSE442/2026-Fall/cse-442q` links to this repository. Start XAMPP's Apache and MySQL. The local base URL is **`http://localhost/CSE442/2026-Fall/cse-442q`**. The older `/f26-Slushie` link also works, but using the server path locally checks the same URL shape as development and production. The rewrite rule in `api/.htaccess` uses the requested `/api/` prefix, so the same file handles both paths. Apache needs `mod_rewrite`, `FollowSymLinks`, and permission to use rewrite rules from `.htaccess`.

The database must exist before signup. The first successful signup creates `users`; login against an empty database returns `503` until that table exists. For the Overview page, import `db/schema.sql` to create `transactions`, `budgets`, and `category_map` as well. The root `index.php` still reads a separate `Slush` table that is not defined in that schema, so its database error does not indicate an auth API failure.

On Aptitude (development) and Cattle (production), serve the repository at `/CSE442/2026-Fall/cse-442q` and include the hidden `api/.htaccess` file and a server-specific, uncommitted `config.php`. The base URLs are `https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442q` and `https://cattle.cse.buffalo.edu/CSE442/2026-Fall/cse-442q`. The `base_url` value ends at `cse-442q`; requests append `/api/login`, `/api/session`, and so on. The server or reverse proxy must send those API requests to `api/routes.php`; files in `backend/auth/` are handlers, not directly addressable `/api/*` endpoints. Check `GET {{base_url}}/api/session` first: an unauthenticated request should return `401`. A `404` means the request did not reach the auth route.

When deploying by `scp`, copy `api/` (including its hidden `.htaccess`), `backend/`, `frontend/`, and the root PHP pages required by the app. Keep each server's own `config.php` and database credentials. Apply `db/schema.sql` to a server database if its Overview tables have not been created there. A successful local XAMPP check does not update the two servers.

For Apache, [`api/.htaccess`](api/.htaccess) maps the four API routes to `api/routes.php` using the URL prefix of the incoming request. Enable `mod_rewrite` and allow `FileInfo` overrides (or `AllowOverride All`) for the project directory. A PHP built-in server ignores `.htaccess`; launch it with `api/routes.php` as its router. A reverse proxy must forward the project-prefixed API paths to that router.

## Test with Postman

[`backend/tests/Task_224.postman_collection.json`](backend/tests/Task_224.postman_collection.json) is an exported snapshot, not the live Postman tests. In your actual Postman collection or environment, set `base_url` to one of these values, without `/api` or a trailing slash:

| Target | `base_url` |
| --- | --- |
| XAMPP | `http://localhost/CSE442/2026-Fall/cse-442q` |
| Aptitude (development) | `https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442q` |
| Cattle (production) | `https://cattle.cse.buffalo.edu/CSE442/2026-Fall/cse-442q` |

For login and logout, turn off **Automatically follow redirects** in each request's Settings tab to inspect the `303` response.

For a clean end-to-end test, send these requests in this order:

1. `GET /api/session` before login: expect `401` and `{"authenticated":false}`.
2. `POST /api/signup` with `x-www-form-urlencoded` fields `username`, `password`, and `confirm_password`, plus `Accept: application/json`: expect `200` JSON with `success: true`. Log out first if Postman already has a session, and use a new username if an earlier signup created the account. Use that username and password for the later login request.
3. `GET /api/session` using Postman's cookie jar: expect `200` and `{"authenticated":true}`.
4. `POST /api/logout`: expect `303` to the app's `frontend/login.php`. Then `GET /api/session`: expect `401`.
5. `POST /api/login` with `x-www-form-urlencoded` `username` and `password`: expect `303` to the app's `overview.php`. Then `GET /api/session`: expect `200` and `{"authenticated":true}`.
6. To test a wrong password, log out first, send login with the wrong password, and check that the session stays unauthenticated.

Postman must keep the `PHPSESSID` cookie between related requests; check **Cookies** for the target host if the session result is unexpected. Run the anonymous session request after logout. Log out before each negative login case so an earlier successful session does not remain authenticated. To test replay after logout, save your own `PHPSESSID` value before logout, clear Postman's cookies for that host after logout, and send a session request with the saved cookie. A fixed cookie from an exported collection does not test replay of *your* session.

To inspect the stored hash after signup, connect to your local database and run:

~~~sql
SELECT username, password FROM users WHERE username = 'securedev';
~~~

The `password` column contains a bcrypt hash, normally beginning with `$2y$`. Use `/api/login` to check a candidate password; the original password cannot be read from the hash.

## Project map

~~~text
api/routes.php                  HTTP router for the four API endpoints and handler loading
backend/auth/signup.php        Signup implementation
backend/auth/login.php         Login handler
backend/auth/logout.php        Logout handler
backend/auth/session.php       Session handler and shared session helpers
backend/auth/schema.php        Creates the users table when signup needs it
backend/db.php                 PDO MySQL connection
config.php                     MySQL connection settings
backend/tests/                  Postman collection for manual API checks
~~~
