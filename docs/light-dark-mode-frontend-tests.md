# Light and dark mode frontend checks

These are the supplied frontend checks adapted to the existing backend contract
on `#335-Light_dark_mode_backend`: `/api/mode.php`, the `mode` JSON field, and
`user_mode_preferences`. Accent colors still use `/api/theme.php` separately.
The mode endpoint and its backend-owned migration must already be available in
the target environment. This document does not apply migrations or seed data.

Pieces 2–4 cover the mode controls, errors, and account-aware navigation
across the signed-in application, including Bills, Categorization, Export, and
the standalone Add Transaction form, plus shared controls, the Settings currency
picker, the Wish List dialog, and responsive layouts. Page-specific charts,
calendar indicators, and financial-health visuals belong to piece 5.
Financial Planning currently redirects to its
illustrated placeholder; leave that page unchanged and verify that returning
retains the saved mode.

The original ☼ icon in the header opens the Theme menu. The sun/moon mode
toggle sits at the top, above the accent-color options. Open the Theme menu
before inspecting or using the mode toggle in these steps. The menu stays open
when switching mode; opening and closing it must not save either preference.

**Test 1 (Bug: the page ignores the theme returned by the API)**

1. Open [phpMyAdmin on Aptitude](https://aptitude.cse.buffalo.edu/phpmyadmin/), log in with the team’s credentials, select the team database, open SQL, and run the following. Both accounts use password secretpassword. The first account has no saved preference; the second has Light Mode saved.

```sql
SET @theme_test_hash =
    '$2y$12$BL38Vock6ml.lpyMHVdWPeg4EqyhzjQV9mClTuJeLaVvsZbqZufm2';

INSERT INTO users (username, password, currency) VALUES
    ('theme1@slushie.com', @theme_test_hash, 'USD'),
    ('theme2@slushie.com', @theme_test_hash, 'USD')
ON DUPLICATE KEY UPDATE password = VALUES(password);

DELETE FROM user_mode_preferences WHERE user_id IN (
    SELECT id FROM users
    WHERE username IN ('theme1@slushie.com', 'theme2@slushie.com')
);

INSERT INTO user_mode_preferences (user_id, mode)
SELECT id, 'light' FROM users WHERE username = 'theme2@slushie.com';
```

2. In Chrome, log out of any existing Slushie session and open the [Aptitude login page](https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442q/frontend/login.php). Open DevTools with Cmd+Option+I on Mac or Ctrl+Shift+I on Windows.
3. Log in as theme1@slushie.com with password secretpassword.
4. In DevTools, click Network and refresh. Find the GET request ending in /api/mode.php. Verify its response is status 200 with:

```json
{"mode":"dark"}
```

5. Verify Overview displays Dark Mode and the mode toggle has the accessible name “Switch to light mode”.
6. Right-click the GET request and choose Override content. If prompted, select a local Overrides folder and allow access. Replace the response with:

```json
{"mode":"light"}
```

7. Press Cmd+S or Ctrl+S and refresh. Verify Network shows the overridden response.
8. Verify the page background, sidebar, top bar, and cards display Light Mode with readable dark text. Verify the button’s accessible name is “Switch to dark mode”.
9. Verify loading either response does not send a PATCH request to /api/mode.php.
10. Open Sources → Overrides, right-click the saved override, and choose Delete overrides.

**Test 2 (Bug: clicking the mode toggle sends the wrong request or does not update the page)**

1. Repeat steps 1–3 of Test 1. Verify Overview starts in Dark Mode.
2. Open DevTools → Network and enable Preserve log. Keep DevTools open during the remaining steps.
3. Click “Switch to light mode”.
4. Verify the page immediately changes to Light Mode without navigating or reloading. While saving, verify the button cannot submit another change.
5. Find the PATCH request to /api/mode.php. Verify Request Headers include:

```http
Accept: application/json
Content-Type: application/json
X-CSRF-Token: <token from the current session>
```

6. Verify Request Payload contains exactly:

```json
{"mode":"light"}
```

7. Locate the GET request to /api/csrf.php made during the current login or save flow. Verify the PATCH header matches the nonempty csrfToken returned by that request.
8. Verify the PATCH returns status 200 with:

```json
{"mode":"light"}
```

9. Verify Light Mode remains active, the button becomes available again, and its accessible name is “Switch to dark mode”.
10. Refresh. Verify the new GET /api/mode.php response contains {"mode":"light"} and the page displays Light Mode.
11. Click “Switch to dark mode”. Verify the PATCH payload is exactly {"mode":"dark"}, its response is 200 with {"mode":"dark"}, and the page returns to Dark Mode.

**Test 3 (Bug: navigation or switching accounts displays a stale theme)**

1. Repeat steps 1–2 of Test 1, then log in as theme2@slushie.com with password secretpassword.
2. Open DevTools → Network and refresh. Verify GET /api/mode.php returns {"mode":"light"} and the page displays Light Mode.
3. Visit Transactions, Budgets, Spending Calendar, Spending Analytics, Goals, Wish List, Settings, and Profile.
4. Verify each page displays Light Mode and the mode toggle offers “Switch to dark mode”.
5. Refresh, then use the browser’s Back and Forward buttons. Verify the selected theme remains light.
6. Click Log out and log in as theme1@slushie.com with password secretpassword.
7. Verify this account’s GET /api/mode.php response is {"mode":"dark"} and its signed-in page displays Dark Mode rather than the previous account’s Light Mode.
8. Log out and log back in as theme2@slushie.com. Verify the page displays Light Mode again.
9. Verify navigation and account changes did not send PATCH requests to /api/mode.php.
10. On a normal page load, verify there is one GET to /api/mode.php and one GET to /api/theme.php. Open and close the Theme menu twice and verify there is still only one mode toggle, with no additional GET or save request caused by opening the menu.
11. Use Back and Forward to revisit a signed-in page. Verify a fresh GET to /api/mode.php is made even when the browser restores the page from memory. While it is loading, verify the mode toggle is unavailable and the page uses the dark fallback until the current account’s response is confirmed.

**Test 4 (Bug: a failed theme load shows no error or overwrites the saved preference)**

1. Repeat steps 1–2 of Test 1, then log in as theme2@slushie.com with password secretpassword. Verify Light Mode loads.
2. Open DevTools → Network. Right-click the GET /api/mode.php request and choose Block request URL.
3. Refresh. Verify the page remains usable with a Dark Mode fallback and shows “Couldn’t load your theme. Please try again.” with a Retry button.
4. Verify the mode toggle is unavailable until the preference loads successfully.
5. Verify Network shows the blocked GET request and no PATCH request to /api/mode.php.
6. Open DevTools’ Network request blocking panel and uncheck the blocked URL.
7. Click Retry beside the theme error.
8. Verify another GET /api/mode.php is sent and returns 200 with:

```json
{"mode":"light"}
```

9. Verify Light Mode appears, the error and Retry button disappear, and the mode toggle becomes available.

**Test 5 (Bug: a failed save leaves the wrong theme selected or prevents another attempt)**

1. Repeat steps 1–3 of Test 1 and wait for Dark Mode to finish loading.
2. In DevTools → Network, right-click the GET /api/mode.php request and choose Block request URL. Do not refresh.
3. Clear the Network log and click “Switch to light mode”.
4. Verify a PATCH request to /api/mode.php is attempted and blocked.
5. Verify the page returns to the last confirmed theme, Dark Mode, and displays “Couldn’t save your theme. Please try again.”
6. Verify the mode toggle becomes available again and offers “Switch to light mode”.
7. Open Network request blocking and uncheck the blocked URL.
8. Click “Switch to light mode” again.
9. Verify a new PATCH sends exactly {"mode":"light"} and returns status 200 with {"mode":"light"}.
10. Verify Light Mode remains selected, the error disappears, and the button offers “Switch to dark mode”.

**Test 6 (Bug: Light Mode leaves unreadable page elements or dialogs)**

1. Repeat steps 1–3 of Test 1, then switch to Light Mode.
2. Visit Overview, Accounts, Transactions, Budgets, Spending Calendar, Spending Analytics, Financial Health, Goals, Wish List, Subscriptions, Settings, Help & support, and Profile.
3. On each page, verify headings, secondary text, icons, borders, links, and any displayed amounts are readable against their backgrounds.
4. Verify cards, tables, fields, dropdowns, and navigation surfaces use the light theme. Verify the selected navigation link remains distinguishable.
5. Open Settings and expand the Currency dropdown. Verify the search field, options, selected option, and keyboard focus highlight are readable. Verify the selected option has an accent-tinted background and remains distinguishable when the keyboard highlight moves to a different option.
6. Search for dollar and press Arrow Down and Arrow Up. Verify the highlight moves once per keypress and the highlighted option stays visible. Search for zzzz and verify “No currencies found.” appears. Press Esc and verify the dropdown closes and focus returns to Currency.
7. Reopen Currency, search for Euro, and press Enter. Verify the picker shows Euro (EUR) €, Save becomes available, and no currency save or mode PATCH has been sent. Refresh without clicking Save to discard the selection.
8. Open Wish List and click Add Item. Verify the dialog background, labels, fields, USD label, buttons, and Close button are readable in Light Mode. Verify the USD prefix does not overlap the amount entered in Price.
9. Submit the blank dialog to display “Please enter an item name.” Verify the error text is readable against the light background and focus returns to Item name.
10. Clear the Network log and click Cancel. Verify closing the dialog sends no PATCH request to /api/mode.php and Light Mode remains selected. Verify focus returns to Add Item.
11. Reopen the dialog. Verify its fields are empty and the validation error is gone. Close it with Close, reopen it, then press Esc. Verify each action closes the dialog, returns focus to Add Item, and sends no item POST or mode PATCH.
12. Repeat steps 5–11 in Dark Mode and with each accent palette: Slushie, Berry, Mint, and Ocean. Verify choosing a palette saves only the accent preference; other UI actions send no mode PATCH.

**Test 7 (Bug: the mode toggle cannot be operated with a keyboard)**

1. Repeat steps 1–3 of Test 1 and verify Dark Mode is active.
2. Focus the original ☼ Theme button with Tab and open it with Enter. Verify focus moves to the sun/moon mode toggle at the top of the menu. Use Tab and Shift+Tab to move between the menu controls, then return focus to the mode toggle. Verify its focus outline is visible.
3. In DevTools → Elements → Accessibility, verify the control has role button and accessible name “Switch to light mode”.
4. Press Enter once. Verify one PATCH request sends {"mode":"light"} and the page changes to Light Mode.
5. After the successful response, verify keyboard focus is on the mode toggle and its accessible name is “Switch to dark mode”.
6. Press Space once. Verify one PATCH request sends {"mode":"dark"}, Dark Mode returns, and the page does not scroll.
7. Switch back to Light Mode using the keyboard. Verify the focus outline remains visible against the light background.

**Test 8 (Bug: Light Mode or its controls do not fit on tablet and phone screens)**

1. Repeat steps 1–3 of Test 1, switch to Light Mode, and open Wish List.
2. Open DevTools and click Toggle device toolbar, or press Cmd+Shift+M on Mac or Ctrl+Shift+M on Windows.
3. Select Responsive and set the viewport to 768 × 1024.
4. Verify the heading, original ☼ Theme button, navigation menu button, summary card, and Add Item button fit without sideways page scrolling or overlapping text. Open the Theme menu, verify its sun/moon toggle and color options fit within the screen, then close it.
5. Open the navigation menu. Verify its background, links, selected page, and Close button are readable in Light Mode. Close the menu.
6. Open Add Item. Verify the dialog, fields, and both action buttons fit and remain readable. Click Cancel.
7. Change the viewport to 375 × 812 and repeat steps 4–6.
8. At this width, switch to Dark Mode and back to Light Mode. Verify each action sends the corresponding PATCH payload, succeeds, and updates the page without causing horizontal scrolling.
9. At both widths, open Settings and verify its Currency picker, search, selected option, and keyboard highlight fit without sideways scrolling. Open the navigation menu and verify its links and Close button remain reachable by scrolling vertically.
10. Reduce the viewport height to 320 while the Theme menu is open. Verify the menu stays inside the viewport and its color options remain reachable by scrolling within the menu. Resizing and scrolling must not save either preference.
11. Turn off the device toolbar and remove any remaining overrides or request blocks.
