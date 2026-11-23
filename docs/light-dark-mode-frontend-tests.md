**Test 1 (Bug: the page ignores the account's mode or saves a preference while loading)**

1. Deploy this frontend with the backend from `#335-Light_dark_mode_backend`. Open [phpMyAdmin on Aptitude](https://aptitude.cse.buffalo.edu/phpmyadmin/), select the team's test database, open SQL, and run the SQL below. Both accounts use password `secretpassword`. The first has no mode preference; the second has Light Mode saved. The first account's current-month data includes a 150.00 USD grocery purchase against a 100.00 USD grocery budget, a 25.00 USD lunch against a 50.00 USD Eating out budget, a 10.00 USD refund, a 60.00 USD Internet bill, savings and investment accounts, and two wish-list items. Only these named accounts' listed fixtures are reset.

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
SET @first_user = (SELECT id FROM users WHERE username = 'theme1@slushie.com');
SET @second_user = (SELECT id FROM users WHERE username = 'theme2@slushie.com');
SET @month_start = STR_TO_DATE(DATE_FORMAT(CURRENT_DATE(), '%Y-%m-01'), '%Y-%m-%d');
DELETE FROM user_mode_preferences WHERE user_id IN (@first_user, @second_user);
INSERT INTO user_mode_preferences (user_id, mode) VALUES (@second_user, 'light');
DELETE FROM transactions WHERE user_id IN (@first_user, @second_user);
DELETE FROM budgets WHERE user_id IN (@first_user, @second_user);
DELETE FROM bills WHERE user_id IN (@first_user, @second_user);
DELETE FROM accounts WHERE user_id IN (@first_user, @second_user);
DELETE FROM wishlist_items WHERE user_id IN (@first_user, @second_user);
INSERT INTO transactions
    (user_id, transaction_date, merchant, description, category, amount, currency, source) VALUES
    (@first_user, DATE_ADD(@month_start, INTERVAL 4 DAY), 'Market', 'Food', 'Groceries', 150.00, 'USD', 'manual'),
    (@first_user, DATE_ADD(@month_start, INTERVAL 5 DAY), 'Cafe', 'Lunch', 'Eating out', 25.00, 'USD', 'manual'),
    (@first_user, DATE_ADD(@month_start, INTERVAL 4 DAY), 'Refund', 'Returned item', 'Shopping', -10.00, 'USD', 'manual');
INSERT INTO budgets (user_id, category, amount, currency) VALUES
    (@first_user, 'Groceries', 100.00, 'USD'),
    (@first_user, 'Eating out', 50.00, 'USD');
INSERT INTO bills (user_id, name, amount, currency, due_date, recurrence, reminder_days) VALUES
    (@first_user, 'Internet', 60.00, 'USD', DATE_ADD(@month_start, INTERVAL 4 DAY), 'monthly', 0);
INSERT INTO accounts (user_id, name, type, balance, credit_limit) VALUES
    (@first_user, 'Test Savings', 'bank', 5000.00, NULL),
    (@first_user, 'Test Fund', 'investment', 1000.00, NULL),
    (@first_user, 'Test Card', 'creditCard', 200.00, 1000.00);
INSERT INTO wishlist_items (user_id, name, price, currency, added_at) VALUES
    (@first_user, 'Headphones', 89.99, 'USD', CURRENT_DATE()),
    (@first_user, 'Nike shoes', 120.00, 'USD', DATE_SUB(CURRENT_DATE(), INTERVAL 1 DAY));
```

2. In Chrome, log out of any existing session, open the [Aptitude login page](https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442q/frontend/login.php), and log in as `theme1@slushie.com` with password `secretpassword`. Open DevTools with Cmd+Option+I on Mac or Ctrl+Shift+I on Windows. Open Network, select Fetch/XHR, enable Disable cache, and refresh.
3. Find GET `/api/mode.php`. Verify status `200` and exactly `{"mode":"dark"}`. Verify Overview uses dark backgrounds and readable light text. Click the original ☼ button named Theme. Verify the Theme menu contains a sun/moon toggle at the top, above Slushie, Berry, Mint, and Ocean. Verify the toggle's accessible name in Elements → Accessibility is “Switch to light mode”. The original header icon must remain ☼ in both modes.
4. Right-click the mode GET and select Override content. If prompted, choose a local Overrides folder and grant access. Replace the response with the following, save with Cmd+S or Ctrl+S, and refresh. This is a controlled frontend response, not a persistence check.

```json
{"mode":"light"}
```

5. Verify light backgrounds, dark readable text, and a mode toggle named “Switch to dark mode”. Open and close Theme twice. Verify there is one mode toggle, one mode GET per document load, and no mode PATCH or accent POST caused by loading or opening the menu.
6. Change the override to `{"mode":"dark"}`, save, and refresh. Verify Dark Mode and “Switch to light mode”. In DevTools → More tools → Rendering, emulate `prefers-color-scheme: light` and refresh. Verify the account's dark response still wins. Restore the color-scheme emulation afterward.
7. In Sources → Overrides, delete the mode override. In phpMyAdmin, run the query below. Verify the first account still has NULL mode and zero rows; the second has light and one row. Reading and displaying either fixture must not save it.

```sql
SELECT u.username, MAX(p.mode) AS saved_mode, COUNT(p.user_id) AS preference_rows
FROM users u LEFT JOIN user_mode_preferences p ON p.user_id = u.id
WHERE u.username IN ('theme1@slushie.com', 'theme2@slushie.com')
GROUP BY u.id, u.username ORDER BY u.username;
```

**Test 2 (Bug: switching mode sends the wrong request, submits twice, or leaves the wrong appearance)**

1. Repeat Test 1 steps 1–3, ensuring the response override has been removed and Dark Mode has loaded. In Network, enable Preserve log and clear the log. Open Theme.
2. In Network → Throttling → Add, create a profile with 1000 kbit/s download, 1000 kbit/s upload, and 5000 ms latency. Select it, activate “Switch to light mode”, then try a second activation while the first is pending. Verify the page changes to Light Mode immediately, the Theme menu stays open, and the mode toggle is unavailable while the save is pending.
3. Verify GET `/api/csrf.php` obtains a fresh nonempty `csrfToken` for this save. Verify exactly one PATCH `/api/mode.php` follows it. In the request's Headers and Payload tabs, verify the current session cookie is included, the token matches that GET, and the headers and body are exactly as follows apart from the token's value.

```http
Accept: application/json
Content-Type: application/json
X-CSRF-Token: <csrfToken returned for this save>
```

```json
{"mode":"light"}
```

4. Verify `200 {"mode":"light"}`, Light Mode remains selected, the toggle becomes available, and its accessible name is “Switch to dark mode”. Restore No throttling. Verify there was no POST `/api/theme.php`.
5. Refresh with no overrides. Verify the real mode GET returns `{"mode":"light"}` and the page is light. This is a real persistence check and requires the deployed mode backend and table from Test 1.
6. Open Theme and switch to Dark Mode. Verify a fresh csrf GET, one PATCH with exactly `{"mode":"dark"}`, `200 {"mode":"dark"}`, and a dark page. Refresh again and verify the saved dark response and appearance.
7. In Theme, select Berry, Mint, Ocean, and Slushie one at a time, reopening the menu between selections. Verify each selection sends only the existing POST `/api/theme.php` with form field `theme=berry`, `theme=mint`, `theme=ocean`, or `theme=slushie`, respectively. It must not send a mode PATCH. Switch modes once with each palette and verify the selected palette remains active and both appearances remain readable.

**Test 3 (Bug: navigation, refresh, account switching, or browser history restores another account's mode)**

1. Repeat Test 1 step 1 to reset the accounts. Remove all response overrides and request blocks. Log out, then log in as `theme2@slushie.com` with password `secretpassword`. In Network, enable Preserve log and refresh. Verify `200 {"mode":"light"}` and Light Mode.
2. Visit Overview, Accounts, Transactions, Budgets, Spending Calendar, Spending Analytics, Financial Health, Goals, Wish List, Subscriptions, Categorization, Export, Settings, Profile, and Help & support. Open the standalone [Add Transaction form](https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442q/frontend/add_transaction.php) as well. Verify each signed-in document has the original Theme button and one mode toggle, loads one mode GET and one independent accent GET, displays Light Mode, and offers “Switch to dark mode”.
3. Follow Financial Planning to its existing illustrated Feature Not Found page. Use Back to return to the signed-in application. Verify it revalidates the account's mode and returns to Light Mode.
4. Refresh a signed-in page, navigate to another signed-in page, then use Back and Forward. Verify a fresh mode GET on every restored document, including a restoration from the browser's back/forward cache. During a slow revalidation, verify the dark fallback and unavailable toggle; once the light response arrives, verify Light Mode. Use the throttling profile from Test 2 step 2 to make the loading state visible, then restore No throttling.
5. Log out and log in as `theme1@slushie.com` with password `secretpassword`. Verify its real GET returns `{"mode":"dark"}`, the page becomes dark, and the previous account's light appearance does not remain active. Log out and back in as the second account; verify light again.
6. Log in as the first account in a second tab, then use Back or Forward in a tab that previously displayed the second account's light page. Verify the restored page fetches the current session's dark preference. No response from a superseded visit may restore the old light preference.
7. In Application → Local Storage and Session Storage, verify no light/dark mode preference is stored. The separate `slushie_theme` accent cache may exist. Verify all navigation, refresh, history restoration, and account changes in this test send no mode PATCH.
8. Run the signed-in pages under both their root and `frontend/` URLs beneath the deployment prefix `/CSE442/2026-Fall/cse-442q`. Verify mode and csrf requests target that prefix's `/api/mode.php` and `/api/csrf.php`, without an extra `/frontend/api/` or duplicated prefix.

**Test 4 (Bug: a failed, malformed, or timed-out mode load enables switching or hides the retry)**

1. Repeat Test 1 step 1, log in as `theme2@slushie.com`, and verify Light Mode. In Network, right-click GET `/api/mode.php` and select Block request URL. Refresh. Verify the page uses the dark fallback and shows exactly “Couldn’t load your theme. Please try again.” with Retry. Open Theme and verify its mode toggle is unavailable; accent options remain usable.
2. Verify the blocked GET sends no PATCH. Uncheck the URL in DevTools' Network request blocking panel. Click Retry. Verify another GET succeeds with `{"mode":"light"}`, the light appearance returns, the error and Retry disappear, and the mode toggle becomes available. Retry must never save a mode.
3. Override the mode GET response as in Test 1 step 4. Test each body below separately, saving and refreshing after each. Verify the same dark fallback, exact load-error message, Retry, disabled mode toggle, and no mode PATCH. These body overrides retain the original HTTP status; they check frontend response validation.

```text
{"mode":"Light"}
{"mode":"system"}
{"mode":null}
{}
[]
null
{"mode":
```

4. Delete the override, block the mode URL again, and refresh to show the load error. Unblock it without refreshing. Open Console and paste the code below. It installs a temporary fetch fixture for the current document only. Matched responses are simulated in the browser and do not appear as server responses in Network; real persistence is checked in Tests 2 and 3. `modeFixtureRequests` records mode/csrf calls made while the fixture is installed.

```javascript
window.modeFixtureRequests = [];
window.modeFixture = {
  path: '/api/mode.php', method: 'GET', status: 503,
  body: '{"error":"Mode is temporarily unavailable."}', timeout: false
};
const originalModeFetch = window.fetch.bind(window);
window.restoreModeFixture = () => { window.fetch = originalModeFetch; };
window.fetch = (input, options = {}) => {
  const url = new URL(input instanceof Request ? input.url : String(input), location.href);
  const method = (options.method || (input instanceof Request ? input.method : 'GET')).toUpperCase();
  if (/\/api\/(mode|csrf)\.php$/.test(url.pathname)) {
    modeFixtureRequests.push({path: url.pathname, method, body: options.body || null});
  }
  const fixture = window.modeFixture;
  if (!fixture || !url.pathname.endsWith(fixture.path) || method !== fixture.method) {
    return originalModeFetch(input, options);
  }
  if (fixture.timeout) {
    return new Promise((resolve, reject) => {
      const abort = () => reject(new DOMException('Timed out', 'AbortError'));
      if (options.signal?.aborted) abort();
      else options.signal?.addEventListener('abort', abort, {once: true});
    });
  }
  return Promise.resolve(new Response(fixture.body, {
    status: fixture.status, headers: {'Content-Type': 'application/json'}
  }));
};
```

5. Click Retry. Verify the simulated HTTP `503` produces the same load failure and never enables the mode toggle. Set `modeFixture.status = 401`, click Retry, and verify the same safe load-error behavior. No mode PATCH may be recorded in `modeFixtureRequests`.
6. Set `modeFixture.timeout = true`, click Retry, and wait 15 seconds. Verify the request is aborted, the dark fallback remains, the exact load error and Retry return, and switching remains unavailable. Click Retry again, wait another 15 seconds for the load error to return, and verify only another GET attempt was recorded.
7. Run `restoreModeFixture()` in Console, then click Retry. Verify the real `200 {"mode":"light"}` response recovers the page, enables switching, and clears the error. Refresh to remove the temporary fixture variables and confirm the real saved mode again.

**Test 5 (Bug: a failed mode save does not roll back or a failed CSRF request still submits a PATCH)**

1. Repeat Test 1 steps 1–3 and wait for Dark Mode to load. In Network, block `/api/mode.php` without refreshing. Open Theme and activate “Switch to light mode”. Verify an immediate light appearance while saving, one attempted blocked PATCH, rollback to Dark Mode, and exactly “Couldn’t save your theme. Please try again.” The toggle must become available again and offer “Switch to light mode”.
2. Unblock the URL and activate the toggle again. Verify a fresh csrf GET and one PATCH with `{"mode":"light"}`, a successful light response, a light page, and a cleared save error. Switch back to dark successfully before continuing.
3. Install the fixture code from Test 4 step 4 in Console, then set the fixture below. Activate “Switch to light mode”. Verify the simulated `503` save rolls back to the last confirmed dark appearance, shows the exact save-error text, and restores the control. Repeat with status `403` and body `{"error":"Invalid CSRF token."}`. The menu must remain open and the header icon must remain unchanged.

```javascript
modeFixture = {
  path: '/api/mode.php', method: 'PATCH', status: 503,
  body: '{"error":"Mode is temporarily unavailable."}', timeout: false
};
```

4. Set the fixture status to `200` and test each response body below separately. After each activation, verify the same rollback, exact save error, and restored toggle. An HTTP success with an invalid mode or invalid JSON must fail safely.

```text
{"mode":"system"}
{"mode":null}
{}
[]
{"mode":
```

5. Set `modeFixture.timeout = true` and activate the toggle. Verify the optimistic light appearance and disabled control while waiting. Try repeated mouse clicks, Enter, and Space; none may create a second PATCH. Close the menu with Esc, reopen it while the request is pending, and verify the toggle is still unavailable. At 15 seconds, verify rollback to dark, the exact save error, and an available control showing the last confirmed mode.
6. Replace the fixture with the following and clear `modeFixtureRequests` before each attempt. First test the `403` response, then `status: 200, body: '{"csrfToken":""}'`, then `status: 200, body: 'not-json'`, and finally `timeout: true`. Each failure must roll back, show the exact save error, and restore the toggle. Verify the log contains a csrf GET and no mode PATCH. The timeout case fails after 15 seconds.

```javascript
modeFixture = {
  path: '/api/csrf.php', method: 'GET', status: 403,
  body: '{"error":"Invalid CSRF token."}', timeout: false
};
modeFixtureRequests = [];
```

7. Run `restoreModeFixture()`, clear the recorded calls, and activate the toggle again. Verify a fresh real csrf GET and one successful PATCH, followed by the confirmed light appearance and cleared error. Refresh and verify real persistence. Remove request blocks and overrides before the next test.

**Test 6 (Bug: Light Mode leaves unreadable charts, amounts, statuses, or dialogs)**

1. Repeat Test 1 steps 1–3 and switch to Light Mode. Visit Overview, Accounts, Transactions, Budgets, Spending Calendar, Spending Analytics, Financial Health, Goals, Wish List, Subscriptions, Categorization, Export, Settings, Help & support, and Profile. Verify headings, secondary text, icons, amounts, borders, cards, fields, tables, dropdowns, and selected navigation links remain readable.
2. On Spending Calendar, select the current month. Verify day 5 shows the 150.00 USD grocery purchase as over budget, day 6 shows the 25.00 USD lunch without a budget overage, and the Internet bill and its legend marker remain visible. Select day 5 and verify the refund amount and bill details are readable. Verify the compact calendar on Overview uses matching readable indicators.
3. On Accounts, verify both allocation charts, their neutral tracks, legend markers, labels, and values remain visible against the light cards. On Categorization, verify the grocery and Eating out bars, category icons, transaction text, badges, and amounts are readable.
4. On Spending Analytics, find GET `/api/category_trends.php` in Network. Override its content with the JSON below, save, and refresh. Verify the chart and legend show Groceries 150.00 USD at 86% and Eating out 25.00 USD at 14%, with a total of 175.00 USD and the month November 2026. Hover a slice, then focus a slice with Tab, and verify the tooltip's category and amount are readable. Esc dismisses the tooltip.

```json
{"month":"2026-11","currency":"USD","categories":[{"category":"Groceries","this_month":150,"last_month":100,"direction":"up","change_percent":50},{"category":"Eating out","this_month":25,"last_month":50,"direction":"down","change_percent":-50}]}
```

5. Keep Network open and toggle to Dark Mode and back. Verify the existing chart, legend, amounts, bars, and tooltip update their appearance immediately without reloading the data or sending another category-trends GET. Delete the override afterward.
6. On Financial Health, override GET `/api/months_covered.php?username=theme1%40slushie.com` with the fixture below, save, and refresh. The optional score history is a frontend rendering fixture. Verify “6.0 mo”, the Strong status, a full emergency-fund bar, and score 100 / Good. Verify the gauge, trend line, latest point, threshold, captions, and status are readable.

```json
{"savings":6000,"essential_monthly":1000,"months_covered":6,"score_history":[{"month":"2026-09","score":55},{"month":"2026-10","score":75}]}
```

7. Change only `months_covered` to `4`, save, and refresh. Verify “4.0 mo”, Building, and score 67 / Fair. Then change it to `1`, save, and refresh. Verify “1.0 mo”, Low, and score 17 / Weak. Toggle modes for each fixture and verify statuses, bars, gauges, and trend colors update immediately while the values remain unchanged. Delete the override afterward.
8. Open Settings and expand Currency. Verify the search field, options, selected tint, and keyboard highlight are readable. Search for dollar, press Arrow Down and Arrow Up, and verify one highlight movement per keypress. Search for zzzz and verify “No currencies found.” Press Esc and verify focus returns to Currency.
9. Reopen Currency, search for Euro, and press Enter. Verify “Euro (EUR) €” and an available Save button. Do not click Save. Verify no settings PATCH or mode PATCH was sent. Refresh to discard the pending selection.
10. Open Wish List. Verify 209.99 USD across 2 saved items, with Headphones as the most recent item. Click Add Item and verify the dialog, labels, USD prefix, fields, Close, Cancel, and Add Item are readable. Enter 50 in Price while leaving Item name blank, submit, and verify exactly “Please enter an item name.” with focus on Item name and no item POST or mode PATCH.
11. Click Cancel and verify focus returns to Add Item. Reopen and verify empty fields and no old error. Close with Close, reopen, then close with Esc. Each action must restore focus and send no item POST or mode PATCH.
12. Repeat the visual checks in Dark Mode and with Slushie, Berry, Mint, and Ocean accents. Selecting an accent saves only that accent; toggling mode saves only mode. Opening, searching, validating, closing, or cancelling other UI sends no mode PATCH. Remove every override afterward.

**Test 7 (Bug: keyboard activation loses focus, saves twice, or scrolls the page)**

1. Repeat Test 1 steps 1–3. Use Tab to focus the original ☼ Theme button and press Enter. Verify the menu opens and focus moves to its sun/moon toggle. Verify a visible focus outline and the exact accessible name “Switch to light mode” in Elements → Accessibility.
2. Use Tab and Shift+Tab to move between menu controls, then return to the mode toggle. Clear Network. Press Enter once. Verify one csrf GET and exactly one mode PATCH with `{"mode":"light"}`. After success, verify Light Mode, keyboard focus on the toggle, and the accessible name “Switch to dark mode”.
3. Press Space once. Verify exactly one additional PATCH with `{"mode":"dark"}`, Dark Mode, focus retained on the toggle, and no page scrolling. Verify visible focus in both modes.
4. Open and close Theme with Enter and Esc. Verify Esc restores focus to the original Theme button and opening or closing the menu sends no preference save.
5. Repeat the Enter and Space checks with a pending save using Test 2's throttling profile. Repeated activation while pending must still produce one PATCH. Move focus to another menu option while waiting and verify completion does not steal focus back. Restore No throttling.

**Test 8 (Bug: mode controls or page surfaces overlap or overflow on tablet and phone screens)**

1. Repeat Test 1 steps 1–3, switch to Light Mode, and open Wish List. In DevTools, open the device toolbar with Cmd+Shift+M on Mac or Ctrl+Shift+M on Windows. Select Responsive and set the viewport to `768 × 1024`.
2. Verify the heading, original ☼ Theme button, navigation button, summary, table, and Add Item fit without overlapping text or sideways page scrolling. Open Theme and verify its sun/moon toggle and all four color options fit. Close it with Esc.
3. Open navigation. Verify readable links, selected Wish List, and Close. Scroll vertically if needed to reach the final links, then close navigation and verify focus returns to its opener.
4. Open Add Item, verify the dialog, currency prefix, fields, Close, Cancel, and Add Item fit, and submit the blank form to verify the validation message also fits. Click Cancel.
5. Set `375 × 812` and repeat steps 2–4. Verify the summary stacks, prices and dates remain readable, all dialog controls remain usable, and no horizontal page scrolling appears.
6. At both sizes, visit Settings, Accounts, Transactions, Budgets, Spending Calendar, Spending Analytics, Financial Health, Goals, Subscriptions, Categorization, Export, Profile, Help & support, and the standalone Add Transaction form. Verify the shared header and Theme menu fit without overlap. Check populated charts, legends, tooltips, tables, calendar indicators, and amounts; a table may scroll inside its own container but must not widen the page.
7. At phone size, switch to Dark Mode and back. Verify each activation sends one corresponding mode PATCH and updates the page immediately. Repeat using each accent palette. Opening and closing navigation, dialogs, and Theme must not create extra saves.
8. With Theme open, reduce the viewport height to `320`. Verify the menu stays inside the viewport and all color options remain reachable by scrolling within it. Resizing and scrolling must not save either preference.
9. Turn off the device toolbar, restore No throttling and the normal OS color emulation, delete all response overrides, remove request blocks, and refresh. Verify the account's real saved mode and accent are displayed.
