<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="dark light">
  <title>Create your Slushie account</title>
  <style>
    /* Slushie theme colors (navy, slushie blue, money green, grape), same as the landing and login pages */
    :root{
      --canvas:#000000; --panel:#000000; --surface:#11161D; --border:#2A3441;
      --text:#ffffff; --muted:#8E9AAA; --accent:#48BBF5; --navy:#16284F; --error:#ff8a80;
    }
    *{box-sizing:border-box;margin:0;padding:0}
    body{background:var(--canvas);color:var(--text);font-family:system-ui,sans-serif;min-height:100vh}

    /* Two panels side by side on desktop, like the Figma */
    .page{display:flex;min-height:100vh}
    .brand{flex:0 0 42%;background:var(--navy);color:#fff;display:flex;flex-direction:column;justify-content:center;padding:48px 72px}
    .brand .logo{display:flex;align-items:center;gap:8px;margin-bottom:32px}
    .brand .logo img{display:block;width:auto;height:40px}
    .brand h2{font-size:34px;line-height:1.25;font-weight:500;margin-bottom:20px}
    .brand p{color:#C9D3E3;font-size:14px;line-height:1.6;margin-bottom:28px;max-width:440px}
    .brand li{list-style:none;font-size:14px;margin-bottom:14px}
    .brand li::before{content:"";display:inline-block;width:6px;height:6px;border-radius:50%;background:var(--accent);margin-right:12px;vertical-align:middle}

    .form-panel{flex:1;background:var(--panel);display:flex;align-items:center;justify-content:center;padding:48px 24px}
    .form-box{width:100%;max-width:400px}
    h1{font-size:28px;font-weight:500;margin-bottom:8px}
    .subtitle{color:var(--muted);font-size:13px;margin-bottom:28px}
    label{display:block;font-size:13px;font-weight:600;margin-bottom:8px}
    input{width:100%;background:var(--surface);border:1px solid var(--border);border-radius:8px;
          color:var(--text);font-size:15px;padding:14px;margin-bottom:20px}
    input:focus{outline:2px solid var(--accent);border-color:transparent}
    button{width:100%;background:var(--accent);color:#0B2440;border:none;border-radius:8px;
           font-size:15px;font-weight:600;padding:14px;cursor:pointer;margin-top:4px}
    .switch{text-align:center;color:var(--muted);font-size:13px;margin-top:24px}
    .switch a{color:var(--accent);text-decoration:none;font-weight:600}

    /* Phones and small tablets: stack the panels and shrink the brand side */
    @media (max-width: 860px){
      .page{flex-direction:column}
      .brand{flex:none;padding:32px 24px}
      .brand h2{font-size:26px}
      .brand p,.brand ul{display:none}
    }
    .error{color:var(--error);font-size:14px;margin-bottom:16px}
    .error:empty{display:none}

    /* Light mode: follows the device setting. The navy brand panel stays the same. */
    @media (prefers-color-scheme: light){
      :root{--canvas:#ffffff; --panel:#ffffff; --surface:#F3F7FB; --border:#DCE5EE; --text:#16284F; --muted:#5B6B82; --error:#c2410c}
      .switch a{color:#1479b8}
    }
  </style>
</head>
<body>
  <div class="page">
    <!-- Left side: brand message from the Figma -->
    <section class="brand">
      <div class="logo">
        <img src="assets/logo/wordmark-dark.png" alt="Slushie" width="110" height="40">
      </div>
      <h2>Start where your money already is.</h2>
      <p>Slushie looks at what you actually spend, then tells you what to do next so your goals still land on time.</p>
      <ul>
        <li>Import a file or add spending by hand</li>
        <li>See where every dollar is going</li>
        <li>Get a plan for the money that is left</li>
      </ul>
    </section>

    <!-- Right side: the sign up form your tests check -->
    <main class="form-panel">
      <div class="form-box">
        <h1>Create your Slushie account</h1>
        <p class="subtitle">It takes about two minutes to get set up.</p>
        <p id="form-error" class="error" role="alert"></p>
        <form method="POST" action="../api/signup.php">
          <label for="username">Username</label>
          <input type="text" id="username" name="username">

          <label for="password">Password</label>
          <input type="password" id="password" name="password">

          <label for="confirm_password">Confirm password</label>
          <input type="password" id="confirm_password" name="confirm_password">

          <button type="submit">Create account</button>
        </form>

        <p class="switch">Already have an account? <a href="login.php">Log in</a></p>
      </div>
    </main>
  </div>

  <script>
    const form = document.querySelector('form');
    const errorBox = document.getElementById('form-error');

    form.addEventListener('submit', function (event) {
      const username = form.username.value.trim();
      const password = form.password.value;
      const confirm = form.confirm_password.value;
      let message = '';

      if (username === '' || password === '' || confirm === '') {
        message = 'Please fill in a username and a password.';
      } else if (password.length < 8) {
        message = 'Your password must be at least 8 characters.';
      } else if (password !== confirm) {
        message = 'The two passwords do not match.';
      }

      if (message !== '') {
        event.preventDefault();          //stops sending, so you stay on this page
        errorBox.textContent = message;  //textContent shows plain text, never HTML
      }
    });
  </script>
</body>
</html>
