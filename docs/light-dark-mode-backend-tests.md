**Test 1 (Bug: an account without a saved preference does not receive Dark Mode, or reading creates a preference)**

1. Deploy the backend from `#335-Light_dark_mode_backend` to the test environment. In [phpMyAdmin on Aptitude](https://aptitude.cse.buffalo.edu/phpmyadmin/), select the team's test database, open SQL, and run the SQL below. It includes the backend's mode-table migration and resets only the two named test accounts. Both accounts use password `secretpassword`. The first account has no mode row; the second has Light Mode saved. Both accent colors start as Slushie.

```sql
CREATE TABLE IF NOT EXISTS user_mode_preferences (
    user_id INT NOT NULL PRIMARY KEY,
    mode ENUM('light', 'dark') NOT NULL,
    CONSTRAINT fk_mode_preferences_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @mode_test_hash =
    '$2y$12$BL38Vock6ml.lpyMHVdWPeg4EqyhzjQV9mClTuJeLaVvsZbqZufm2';
INSERT INTO users (username, password, currency, theme) VALUES
    ('theme1@slushie.com', @mode_test_hash, 'USD', 'slushie'),
    ('theme2@slushie.com', @mode_test_hash, 'USD', 'slushie')
ON DUPLICATE KEY UPDATE
    password = VALUES(password), currency = 'USD', theme = 'slushie';
DELETE FROM user_mode_preferences WHERE user_id IN (
    SELECT id FROM users
    WHERE username IN ('theme1@slushie.com', 'theme2@slushie.com')
);
INSERT INTO user_mode_preferences (user_id, mode)
SELECT id, 'light' FROM users WHERE username = 'theme2@slushie.com';
```

2. In Postman, create an environment variable named `baseUrl` with value `https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442q`. In Settings → General, turn off Automatically follow redirects. Keep Postman's cookie jar enabled and remove any existing cookies for `aptitude.cse.buffalo.edu` before logging in.
3. Send `POST {{baseUrl}}/api/login.php`. In Body, choose x-www-form-urlencoded and enter `username=theme1@slushie.com` and `password=secretpassword`. Verify status `303` and a Location header ending in `/overview.php`. Keep the session cookie in Postman's cookie jar for subsequent requests.
4. Send `GET {{baseUrl}}/api/mode.php` with `Accept: application/json` and no body. Verify status `200`, `Content-Type: application/json`, `Cache-Control: no-store`, and exactly:

```json
{"mode":"dark"}
```

5. Send the same GET twice more and verify the same response. In phpMyAdmin, run the following query. Verify `theme1@slushie.com` has `saved_mode` NULL and `preference_rows` 0; `theme2@slushie.com` has `saved_mode` light and `preference_rows` 1. Neither GET may insert a preference row.

```sql
SELECT u.username, MAX(p.mode) AS saved_mode, COUNT(p.user_id) AS preference_rows
FROM users u LEFT JOIN user_mode_preferences p ON p.user_id = u.id
WHERE u.username IN ('theme1@slushie.com', 'theme2@slushie.com')
GROUP BY u.id, u.username ORDER BY u.username;
```

**Test 2 (Bug: saving a mode fails to persist, creates duplicate rows, or changes the accent)**

1. Repeat Test 1 steps 1–4 to reset the accounts and log in as `theme1@slushie.com`.
2. Send `GET {{baseUrl}}/api/csrf.php` with `Accept: application/json` and no body. Verify status `200`, a JSON response containing a nonempty 64-character hexadecimal `csrfToken`, and `Cache-Control: no-store`. Copy that exact value into the Postman environment variable `csrfToken`. Keep the cookie jar enabled.
3. Send `PATCH {{baseUrl}}/api/mode.php`. In Headers, set the following. In Body, choose raw → JSON and use exactly the body shown below.

```http
Accept: application/json
Content-Type: application/json
X-CSRF-Token: {{csrfToken}}
```

```json
{"mode":"light"}
```

4. Verify status `200`, `Content-Type: application/json`, `Cache-Control: no-store`, and exactly `{"mode":"light"}`. Send GET to the same URL with no body and verify `200 {"mode":"light"}`.
5. Repeat step 2 to obtain the current session token. Send the PATCH again with `{"mode":"light"}`. Verify the same success response. Run Test 1 step 5's query and verify exactly one light preference row for each test account.
6. Obtain the token as in step 2 and send PATCH with `{"mode":"dark"}` and `Content-Type: application/json; charset=UTF-8`. Verify `200 {"mode":"dark"}`. GET mode must now return `200 {"mode":"dark"}`. The query from Test 1 step 5 must show exactly one dark row for `theme1@slushie.com` and one light row for `theme2@slushie.com`.
7. Send `GET {{baseUrl}}/api/theme.php` with `Accept: application/json`. Verify `200 {"theme":"slushie"}`; saving mode did not change the accent.
8. Send `POST {{baseUrl}}/api/logout.php` with no body. Verify `303` and Location ending in `/frontend/login.php`. Log back in with the POST from Test 1 step 3, then GET mode again. Verify `200 {"mode":"dark"}`. Obtain a new token with step 2 before any further authenticated write.

**Test 3 (Bug: invalid mode values or malformed request bodies are saved)**

1. Repeat Test 1 steps 1–4, then Test 2 step 2. Use the authenticated session, `Accept: application/json`, `Content-Type: application/json`, and `X-CSRF-Token: {{csrfToken}}` for every PATCH in this test.
2. Send each raw JSON body below separately to `PATCH {{baseUrl}}/api/mode.php`. Verify status `400` and exactly `{"error":"Mode must be \"light\" or \"dark\"."}` after every request.

```json
{"mode":"Light"}
```
```json
{"mode":" light "}
```
```json
{"mode":"system"}
```
```json
{"mode":""}
```
```json
{"mode":null}
```
```json
{"mode":true}
```
```json
{"mode":1}
```
```json
{"mode":[]}
```
```json
{"mode":{}}
```

3. Send each body below separately using the same headers. Verify status `400` and exactly `{"error":"Request body must contain mode only."}`.

```json
{}
```
```json
{"theme":"light"}
```
```json
{"mode":"light","theme":"berry"}
```
```json
{"mode":"light","user_id":1}
```

4. Send the following bodies separately, including the intentionally unfinished object and an empty raw body. Verify each returns `400 {"error":"Request body must be a JSON object."}`.

```text
[]
null
"light"
{"mode":
```

5. After each rejected request in steps 2–4, GET mode with no body and verify `200 {"mode":"dark"}`. Run Test 1 step 5's query and verify `theme1@slushie.com` still has NULL and zero rows; the second account remains light with one row.

**Test 4 (Bug: the endpoint accepts the wrong content type or rejects valid JSON content types)**

1. Repeat Test 1 steps 1–4 and Test 2 step 2. Keep the session cookie, `Accept: application/json`, and the valid `X-CSRF-Token: {{csrfToken}}`.
2. Send `PATCH {{baseUrl}}/api/mode.php` with `Content-Type: text/plain` and raw body `{"mode":"light"}`. Verify `415 {"error":"Content-Type must be application/json."}`.
3. Choose Body → x-www-form-urlencoded, enter `mode=light`, and send the PATCH with `Content-Type: application/x-www-form-urlencoded`. Verify the same `415` response.
4. Select raw body `{"mode":"light"}`, remove the Content-Type header, disable Postman's automatically generated Content-Type header, and send. Verify the same `415` response.
5. After each rejection, GET mode and verify `200 {"mode":"dark"}`. Test 1 step 5's query must still show zero preference rows for the first account.
6. Fetch the token as in Test 2 step 2. Send PATCH with `Content-Type: application/json; charset=UTF-8` and raw body `{"mode":"light"}`. Verify `200 {"mode":"light"}`, then GET and verify the same saved value.

**Test 5 (Bug: mode requests bypass authentication or CSRF protection)**

1. Repeat Test 1 steps 1–4 and Test 2 step 2. Keep a copy of this session's token in a separate Postman variable named `oldCsrfToken`.
2. Send PATCH mode with `Accept: application/json`, `Content-Type: application/json`, and `{"mode":"light"}`, but no `X-CSRF-Token` header. Verify `403 {"error":"Invalid CSRF token."}`.
3. Repeat with `X-CSRF-Token: invalid-token`. Verify the same `403` response.
4. Repeat with the correct `X-CSRF-Token: {{csrfToken}}` and add `Sec-Fetch-Site: cross-site`. Verify the same `403` response. Send GET csrf with that same Fetch Metadata header and verify `403 {"error":"Invalid CSRF token."}` as well. Remove `Sec-Fetch-Site` afterward.
5. After each rejection, GET mode and verify `200 {"mode":"dark"}`. Test 1 step 5's query must show zero rows for the first account.
6. Send POST logout as in Test 2 step 8. Send GET mode, PATCH mode with JSON body `{"mode":"light"}`, and GET csrf while logged out. Verify each returns `401`, no redirect, and exactly `{"error":"Authentication required."}`.
7. Log in again as `theme1@slushie.com`. Send PATCH mode with JSON body `{"mode":"light"}` and `X-CSRF-Token: {{oldCsrfToken}}`. Verify `403 {"error":"Invalid CSRF token."}`. A token from the old session must not work.
8. GET csrf again and replace `csrfToken` with the new response value. Send the same PATCH with the new token and verify `200 {"mode":"light"}`. GET mode must confirm light.

**Test 6 (Bug: one account can read or change another account's mode)**

1. Repeat Test 1 steps 1–4 and Test 2 step 2. In phpMyAdmin, run the following query and copy the second account's returned numeric ID into the Postman variable `otherUserId`.

```sql
SELECT id, username FROM users
WHERE username IN ('theme1@slushie.com', 'theme2@slushie.com')
ORDER BY username;
```

2. While logged in as `theme1@slushie.com`, send `GET {{baseUrl}}/api/mode.php?user_id={{otherUserId}}&username=theme2%40slushie.com`. Verify `200 {"mode":"dark"}`, which is the signed-in first account's value.
3. Send PATCH to that same URL using Test 2 step 3's headers and body `{"mode":"light"}`. Verify `200 {"mode":"light"}`. Run Test 1 step 5's query and verify both accounts now have exactly one light row; the new row belongs to the first account.
4. POST logout, then POST login with `username=theme2@slushie.com` and `password=secretpassword`. Obtain this session's token using GET csrf and replace `csrfToken`.
5. GET mode and verify `200 {"mode":"light"}`. PATCH `{"mode":"dark"}` with the second account's token and verify `200 {"mode":"dark"}`.
6. POST logout and log back in as `theme1@slushie.com`. GET mode and verify `200 {"mode":"light"}`. Run Test 1 step 5's query and verify first account light, second account dark, exactly one row each.

**Test 7 (Bug: changing an accent color changes the saved mode, or mode changes overwrite the accent)**

1. Repeat Test 1 steps 1–4 and Test 2 steps 2–4 so `theme1@slushie.com` has saved Light Mode and the Slushie accent.
2. Send `POST {{baseUrl}}/api/theme.php` with `Accept: application/json`. In Body → x-www-form-urlencoded, enter `theme=berry`; use `Content-Type: application/x-www-form-urlencoded`. Verify `200 {"theme":"berry"}`.
3. GET theme and verify `200 {"theme":"berry"}`. GET mode and verify `200 {"mode":"light"}`.
4. Fetch the current token with GET csrf. PATCH mode with Test 2 step 3's JSON headers and `{"mode":"dark"}`. Verify `200 {"mode":"dark"}`. GET theme must still return `200 {"theme":"berry"}`.
5. Repeat steps 2–4 with `theme=mint`, then `theme=ocean`, then `theme=slushie`, using `{"mode":"light"}`, `{"mode":"dark"}`, then `{"mode":"light"}` respectively for the mode PATCH. After each pair, GET both endpoints and verify each retains its independently chosen value.
6. In phpMyAdmin, run the query below. Verify `theme1@slushie.com` has theme slushie and mode light; `theme2@slushie.com` still has theme slushie and mode light.

```sql
SELECT u.username, u.theme, p.mode FROM users u
LEFT JOIN user_mode_preferences p ON p.user_id = u.id
WHERE u.username IN ('theme1@slushie.com', 'theme2@slushie.com')
ORDER BY u.username;
```

**Test 8 (Bug: unsupported methods are accepted or can change a preference)**

1. Repeat Test 1 steps 1–4 and Test 2 step 2.
2. Send POST, PUT, and DELETE separately to `{{baseUrl}}/api/mode.php`, using `Accept: application/json`, `Content-Type: application/json`, the valid CSRF header, and raw body `{"mode":"light"}`. Verify every response is `405`, has `Allow: GET, PATCH`, and is exactly `{"error":"Method not allowed."}`.
3. After each rejection, GET mode and verify `200 {"mode":"dark"}`. The query in Test 1 step 5 must show zero rows for the first account.
4. Send POST, PATCH, PUT, and DELETE separately to `{{baseUrl}}/api/csrf.php` with the same headers. Verify every response is `405`, has `Allow: GET`, and is exactly `{"error":"Method not allowed."}`. GET csrf must still return a usable token.

**Test 9 (Bug: an invalid stored preference is silently returned as a valid mode)**

1. Repeat Test 1 steps 1–4. In phpMyAdmin, run the SQL below in the test database. It temporarily permits an invalid ENUM value for the second test account only, then restores this connection's SQL mode.

```sql
SET @previous_sql_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = '';
UPDATE user_mode_preferences SET mode = ''
WHERE user_id = (SELECT id FROM users WHERE username = 'theme2@slushie.com');
SET SESSION sql_mode = @previous_sql_mode;
```

2. POST logout, then log in as `theme2@slushie.com` with password `secretpassword`. GET mode with `Accept: application/json`. Verify `503`, `Cache-Control: no-store`, and exactly `{"error":"Mode is temporarily unavailable."}`. Repeat the GET and verify it still fails instead of silently overwriting the stored value.
3. Restore the fixture in phpMyAdmin using the SQL below. GET mode again and verify `200 {"mode":"light"}`. Run Test 1 step 5's query and verify first account NULL with zero rows and second account light with one row.

```sql
UPDATE user_mode_preferences SET mode = 'light'
WHERE user_id = (SELECT id FROM users WHERE username = 'theme2@slushie.com');
```
