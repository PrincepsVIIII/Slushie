# Slushie authentication API

This repository contains a PHP API for signup, login, session checks, and logout. It stores users in MySQL and uses a `PHPSESSID` cookie to keep a user signed in.

## How requests flow

1. The web server sends `/api/*` requests to [`api/routes.php`](api/routes.php). It checks the path and HTTP method, then calls the corresponding function loaded by [`backend/auth/handlers.php`](backend/auth/handlers.php). Unknown paths return `404`; a wrong method returns `405`.
2. **Signup** reads `username`, `password`, and `confirm_password` in [`backend/auth/signup.php`](backend/auth/signup.php). It validates the input, creates the `users` table if needed, stores a bcrypt password hash through [`backend/db.php`](backend/db.php), and starts a session for the new user. The database itself must already exist.
3. **Login** in [`backend/auth/login.php`](backend/auth/login.php) reads form fields `username` and `password`. It finds the user, checks the submitted password with `password_verify()`, regenerates the session ID, and stores `user_id` in the session. A wrong password or unknown username follows the same failure path.
4. **Session check** in [`backend/auth/session.php`](backend/auth/session.php) reads the `PHPSESSID` cookie and returns whether the session has a valid `user_id`. It does not query MySQL.
5. **Logout** in [`backend/auth/logout.php`](backend/auth/logout.php) clears and destroys the session and expires its cookie.

Passwords are never stored as plaintext. Username input is trimmed and lowercased; password input is kept as entered. Signup requires a password of at least 8 characters and at most 72 bytes.

| Method | Path | Request | Response |
| --- | --- | --- | --- |
| `POST` | `/api/signup` | `username`, `password`, `confirm_password` as form fields or JSON | With `Accept: application/json`, returns JSON (`200` on success, `400` for validation errors). A form client without that header gets a `303` redirect on success. |
| `POST` | `/api/login` | `username`, `password` as `x-www-form-urlencoded` form fields | `303` to `/overview.php` on success or `/login.php` on invalid credentials; `503` if the database is unavailable. |
| `GET` | `/api/session` | Send the session cookie | `200 {"authenticated":true}` or `401 {"authenticated":false}`. |
| `POST` | `/api/logout` | Send the session cookie | `303` to `/login.php`; the old session is no longer valid. |

The redirect paths can be changed with `SLUSHIE_LOGIN_PATH` and `SLUSHIE_OVERVIEW_PATH`. The local API router does not serve those pages. In Postman, turn off **Automatically follow redirects** for login and logout so you can inspect the `303` instead of seeing a `404` from the redirected page.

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

From the repository root, set the credentials in the **same terminal** that starts PHP:

~~~bash
cd /path/to/f26-Slushie
export DB_HOST=127.0.0.1
export DB_PORT=3306
export DB_NAME=slushiedev
export DB_USER=slushieapp
export DB_PASSWORD='replace-this-password'
php -S 127.0.0.1:8000 api/routes.php
~~~

If your local account is `admin` with no password, use `export DB_USER=admin` and `export DB_PASSWORD=''` instead. Use the database name you actually created. The API base URL is **`http://127.0.0.1:8000`**. Run PHP from the repository root: from another directory, the relative `api/routes.php` path cannot be found.

As a routing check, `GET http://127.0.0.1:8000/api/session` should return `401 {"authenticated":false}` before login. This check does not confirm the database connection; signup or login does.

## Test with Postman

Import [`backend/tests/Task_224.postman_collection.json`](backend/tests/Task_224.postman_collection.json) into Postman. Set its **collection variable** `base_url` to `http://127.0.0.1:8000` with no trailing slash. The collection contains manual requests, not automated assertions; use a disposable local account and check each status, response body, and `Location` header yourself.

For a clean end-to-end test, send these requests in this order:

1. `GET /api/session` before login: expect `401` and `{"authenticated":false}`.
2. `POST /api/signup` with `x-www-form-urlencoded` fields `username`, `password`, and `confirm_password`. Add `Accept: application/json` to see a `200` JSON success result. Log out first if Postman already has a session, and use a new username if an earlier signup created the account.
3. `GET /api/session` using Postman's cookie jar: expect `200` and `{"authenticated":true}`.
4. `POST /api/logout`: expect `303` to `/login.php`. Then `GET /api/session`: expect `401`.
5. `POST /api/login` with `x-www-form-urlencoded` `username` and `password`: expect `303` to `/overview.php`. Then `GET /api/session`: expect `200` and `{"authenticated":true}`.
6. To test a wrong password, log out first, send login with the wrong password, and check that the session stays unauthenticated.

Postman must keep the `PHPSESSID` cookie between related requests. The numbered collection requests cover additional login cases, but their numbering does not set up the required session state automatically. Run the anonymous session request after logout. For the replay-after-logout request, replace its sample `PHPSESSID` value with an ID captured from your own session before logout; a fixed ID from someone else's run does not test replay of *your* session.

To inspect the stored hash after signup, connect to your local database and run:

~~~sql
SELECT username, password FROM users WHERE username = 'securedev';
~~~

The `password` column contains a bcrypt hash, normally beginning with `$2y$`. Use `/api/login` to check a candidate password; the original password cannot be read from the hash.

## Project map

~~~text
api/routes.php                  HTTP router for the four API endpoints
backend/auth/handlers.php      Loads the route handlers and dispatches signup
backend/auth/signup.php        Signup implementation
backend/auth/login.php         Login handler
backend/auth/logout.php        Logout handler
backend/auth/session.php       Session handler and shared session helpers
backend/auth/schema.php        Creates the users table when signup needs it
backend/db.php                 PDO MySQL connection
backend/tests/                  Postman collection for manual API checks
~~~
