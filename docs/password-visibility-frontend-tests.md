# Card #347 — Frontend developer tests

Scope: the Log in password field. Proposed accessible button labels: “Show password” when masked and “Hide password” when revealed. No new API endpoint is needed.

These tests define the intended implementation and are written before the feature. Visibility checks are expected to fail until the eyeball toggle is implemented. No test account is required: Test 3 blocks login submissions before they reach the backend.

For local verification, use [the local login page](http://127.0.0.1:8000/frontend/login.php) with the repository's documented PHP development server. Replace the blocking pattern in Test 3 with `*/api/login.php*` when using that local URL. Otherwise, use the Aptitude URL and blocking pattern below.

**Test 1 (Bug: the password starts visible or the eyeball does not show and hide it)**

1. In Chrome, open the [Aptitude login page](https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442q/frontend/login.php). With Password empty, verify the eyeball is hidden.
2. Enter `Slushie347!` in Password. Verify the characters are masked and an eyeball button appears beside the field.
3. Open DevTools with Cmd+Option+I on Mac or Ctrl+Shift+I on Windows. In Elements, inspect Password and verify its input type is `password`.
4. Click the eyeball. Verify the field displays exactly `Slushie347!` and its input type changes to `text`.
5. Click the eyeball again. Verify the characters become masked and the input type returns to `password`.
6. Refresh, enter the password again, and verify it starts masked.
7. Reveal the password, then select and delete all of it. Verify the eyeball disappears and the input type returns to `password`. Enter `Slushie347!` again and verify the eyeball reappears with the password masked.

**Test 2 (Bug: correcting a revealed password loses or changes the entered value)**

1. Open the login page from Test 1.
2. Enter `Sluhsie347!` in Password and click the eyeball.
3. Verify the field displays exactly `Sluhsie347!`.
4. Correct the visible text to `Slushie347!`.
5. Hide and reveal the password. Verify it still displays exactly `Slushie347!`.
6. Click back into the field and append `A`. Hide and reveal it again, then verify the value is exactly `Slushie347!A`.

**Test 3 (Bug: the eyeball submits the form or changes the submitted password)**

1. Open the login page from Test 1. Open DevTools → Network, select **All**, enable **Preserve log**, and clear the log.
2. Enter `eye347dev` in Email / Username and `Slushie347!` in Password. Leave Keep me signed in checked.
3. Click the eyeball to reveal and then hide Password. Verify the page stays on the form, both values remain unchanged, and no API request appears.
4. In the DevTools three-dot menu, choose More tools → Network request blocking. Enable blocking and add:

   ```text
   */CSE442/2026-Fall/cse-442q/api/login.php*
   ```

5. With Password masked, click Log in. Select the blocked `api/login.php` request and verify the method is `POST` and Payload → Form Data contains:

   ```text
   username: eye347dev
   password: Slushie347!
   remember: 1
   ```

6. Verify the password is absent from the request URL. The request should be blocked; no HTTP response is expected.
7. Navigate directly back to the login page. Enter the same values, reveal Password, and click Log in. Verify the blocked request contains the same method and form values.
8. Remove the blocking pattern and disable request blocking afterward.

**Test 4 (Bug: the eyeball is inaccessible by keyboard or unusable on smaller screens)**

1. Open the login page from Test 1 and enter `Slushie347!` in Password.
2. Focus Password, then press Tab. Verify the eyeball receives focus and has a visible focus indicator.
3. In DevTools Elements → Accessibility, inspect the eyeball. Verify its role is `button` and its accessible name is “Show password”.
4. Return focus to the eyeball and press Enter. Verify the password becomes visible and its accessible name becomes “Hide password”.
5. Press Space. Verify the password becomes masked. Neither activation should submit the form.
6. Enable the DevTools device toolbar with Cmd+Shift+M on Mac or Ctrl+Shift+M on Windows. Check widths of **768px** and **375px**.
7. At each width, reveal and hide the password. Verify the field and eyeball remain visible and usable, with no overlapping text, clipping, or horizontal page scrolling.
8. Hover over the eyeball. Verify only the eye icon changes opacity, with no square background. Use Tab to focus it and verify the keyboard focus indicator still appears.
9. Close the device toolbar afterward.
