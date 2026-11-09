<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Slushie</title>
<link rel="stylesheet" href="frontend/landing.css">
</head>
<body>
  <header class="top">
    <a class="brand" href="./">
      <img src="frontend/assets/slushie-cup.svg" alt="Slushie logo" width="32" height="38">
      <span>slushie</span>
    </a>
    <nav class="actions" aria-label="Account">
      <a class="btn" href="frontend/login.php">Log in</a>
      <a class="btn primary" href="frontend/signup.php">Sign up</a>
    </nav>
  </header>

  <main>
    <section class="hero" aria-labelledby="hero-title">
      <h1 id="hero-title">Handle your money properly <span class="accent">without the brain freeze.</span></h1>
      <p>Slushie tracks your spending, builds your budget, and tells you exactly where your money should go next.</p>
    </section>

    <section class="how" aria-labelledby="how-title">
      <h2 id="how-title">How it works</h2>
      <ol class="steps">
        <li class="step">
          <span class="num">01</span>
          <h3>Track spending</h3>
          <p>Add purchases or import a file.</p>
        </li>
        <li class="step">
          <span class="num">02</span>
          <h3>Build your budget</h3>
          <p>Set limits for each category.</p>
        </li>
        <li class="step">
          <span class="num">03</span>
          <h3>Get advice</h3>
          <p>See where your money should go next.</p>
        </li>
      </ol>
    </section>

    <img class="cup-art" src="frontend/assets/slushie-cup.svg" alt="" width="140" height="168">
  </main>
</body>
</html>
