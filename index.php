<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Slushie</title>
<link rel="stylesheet" href="frontend/landing.css">
</head>
<body>
  <div class="particles" aria-hidden="true">
    <span class="p drop sa" style="--x:22%;--s:10px;--d:23s;--delay:-13s;--drift:-4px;--spin:240deg"></span>
    <span class="p drop sa" style="--x:66%;--s:8px;--d:20s;--delay:-16s;--drift:-10px;--spin:-240deg"></span>
    <span class="p ice sc" style="--x:75%;--s:10px;--d:13s;--delay:-4s;--drift:-11px;--spin:-180deg"></span>
    <span class="p drop sa" style="--x:56%;--s:14px;--d:24s;--delay:-13s;--drift:38px;--spin:240deg"></span>
    <span class="p ice sa" style="--x:70%;--s:10px;--d:23s;--delay:-3s;--drift:7px;--spin:-240deg"></span>
    <span class="p drop sb" style="--x:16%;--s:7px;--d:19s;--delay:-5s;--drift:30px;--spin:180deg"></span>
    <span class="p ice sa" style="--x:20%;--s:8px;--d:22s;--delay:-1s;--drift:20px;--spin:-180deg"></span>
    <span class="p cherry sa" style="--x:27%;--s:14px;--d:24s;--delay:-21s;--drift:34px;--spin:-240deg"></span>
    <span class="p drop sc" style="--x:61%;--s:12px;--d:18s;--delay:-6s;--drift:3px;--spin:-180deg"></span>
    <span class="p drop sb" style="--x:38%;--s:9px;--d:19s;--delay:-16s;--drift:9px;--spin:180deg"></span>
    <span class="p ice sb" style="--x:35%;--s:7px;--d:13s;--delay:-5s;--drift:23px;--spin:-240deg"></span>
    <span class="p cherry sc" style="--x:71%;--s:12px;--d:23s;--delay:-16s;--drift:-12px;--spin:180deg"></span>
    <span class="p drop sb" style="--x:15%;--s:8px;--d:22s;--delay:-5s;--drift:40px;--spin:180deg"></span>
    <span class="p ice sa" style="--x:98%;--s:12px;--d:16s;--delay:-7s;--drift:-27px;--spin:-180deg"></span>
    <span class="p ice sb" style="--x:55%;--s:9px;--d:14s;--delay:-21s;--drift:-36px;--spin:-180deg"></span>
    <span class="p ice sc" style="--x:95%;--s:12px;--d:12s;--delay:-11s;--drift:22px;--spin:240deg"></span>
    <span class="p drop sc" style="--x:32%;--s:8px;--d:20s;--delay:-2s;--drift:16px;--spin:240deg"></span>
    <span class="p ice sb" style="--x:8%;--s:9px;--d:12s;--delay:-8s;--drift:-3px;--spin:-240deg"></span>
    <span class="p drop sc" style="--x:22%;--s:10px;--d:13s;--delay:-10s;--drift:-22px;--spin:-180deg"></span>
    <span class="p ice sa" style="--x:7%;--s:9px;--d:14s;--delay:-20s;--drift:27px;--spin:240deg"></span>
    <span class="p drop sc" style="--x:47%;--s:8px;--d:17s;--delay:-19s;--drift:14px;--spin:240deg"></span>
    <span class="p ice sc" style="--x:40%;--s:8px;--d:20s;--delay:-18s;--drift:-5px;--spin:-180deg"></span>
    <span class="p drop sc" style="--x:49%;--s:14px;--d:14s;--delay:-22s;--drift:-37px;--spin:180deg"></span>
    <span class="p ice sa" style="--x:83%;--s:8px;--d:21s;--delay:-13s;--drift:-8px;--spin:240deg"></span>
    <span class="p drop sc" style="--x:19%;--s:7px;--d:18s;--delay:-3s;--drift:-17px;--spin:-240deg"></span>
    <span class="p cherry sb" style="--x:19%;--s:7px;--d:13s;--delay:-20s;--drift:-4px;--spin:-180deg"></span>
    <span class="p ice sa" style="--x:42%;--s:10px;--d:19s;--delay:-7s;--drift:39px;--spin:-180deg"></span>
    <span class="p cherry sc" style="--x:49%;--s:8px;--d:23s;--delay:-23s;--drift:30px;--spin:-240deg"></span>
    <span class="p drop sa" style="--x:96%;--s:7px;--d:24s;--delay:0s;--drift:9px;--spin:240deg"></span>
    <span class="p cherry sc" style="--x:98%;--s:12px;--d:14s;--delay:-22s;--drift:-11px;--spin:180deg"></span>
    <span class="p drop sb" style="--x:41%;--s:14px;--d:12s;--delay:-7s;--drift:9px;--spin:-180deg"></span>
    <span class="p cherry sc" style="--x:65%;--s:12px;--d:19s;--delay:-18s;--drift:-28px;--spin:-240deg"></span>
    <span class="p cherry sa" style="--x:95%;--s:9px;--d:20s;--delay:-9s;--drift:-3px;--spin:-180deg"></span>
    <span class="p ice sa" style="--x:42%;--s:8px;--d:17s;--delay:-2s;--drift:0px;--spin:240deg"></span>
    <span class="p coin" style="--x:82%;--s:20px;--d:21s;--delay:-25s;--drift:27px;--spin:-30deg">$</span>
    <span class="p coin" style="--x:34%;--s:16px;--d:18s;--delay:-3s;--drift:7px;--spin:30deg">$</span>
    <span class="p coin" style="--x:51%;--s:16px;--d:25s;--delay:-7s;--drift:-39px;--spin:-20deg">$</span>
    <span class="p bill" style="--x:38%;--s:18px;--d:22s;--delay:-5s;--drift:-31px;--spin:-60deg">$</span>
  </div>

  <header class="top">
    <a class="brand" href="./">
      <svg class="logo" viewBox="0 0 32 38.4" width="32" height="38" role="img" aria-label="Slushie logo">
  <path d="M5.6 16.8 A10.4 11.2 0 0 1 26.4 16.8 Z" fill="#39413f" stroke="#cfe3dd" stroke-width="0.9"/>
  <path d="M6.4 16.8 C7 13 8.6 11 10.6 11.4 C11.8 9.6 14.4 9.2 16 10.4 C17.8 9.2 20.6 9.6 21.6 11.4 C23.6 11.2 25.2 13.2 25.6 16.8 Z" fill="#f66646"/>
  <line x1="23" y1="3" x2="18.6" y2="16.2" stroke="#9aa6bd" stroke-width="2.2" stroke-linecap="round"/>
  <line x1="22.3" y1="5" x2="19.3" y2="14" stroke="#c4cddb" stroke-width="0.7" stroke-linecap="round"/>
  <path d="M7.2 18.6 L24.8 18.6 L23 34.9 Q22.9 35.96 21.8 35.96 L10.2 35.96 Q9.1 35.96 9 34.9 Z" fill="#f66646" stroke="#cfe3dd" stroke-width="0.9" stroke-linejoin="round"/>
  <path d="M8.3 19.4 L13.9 19.4 L13.2 34.5 L9.7 34.5 Z" fill="#ff9a78"/>
  <rect x="4.8" y="14.88" width="22.4" height="5.44" rx="2.4" fill="#d9e8e2"/>
  <rect x="6.64" y="15.6" width="18.72" height="3.2" rx="1.6" fill="#efc2b6"/>
  <rect x="7.52" y="16.56" width="16.96" height="1.36" rx="0.68" fill="#f6a08c"/>
  <rect x="11.2" y="21.6" width="0.88" height="4" rx="0.44" fill="#ffd0bf"/>
  <circle cx="19.44" cy="23.2" r="0.8" fill="#d4492c"/>
  <circle cx="16" cy="29.2" r="0.88" fill="#d4492c"/>
  <circle cx="20" cy="31.2" r="0.6" fill="#d4492c"/>
  <rect x="11.2" y="33.76" width="9.6" height="0.9" rx="0.45" fill="#f4dbc9"/>
</svg>
      <span>slushie</span>
    </a>
    <nav class="actions" aria-label="Account">
      <a class="btn" href="frontend/login.php">Log in</a>
      <a class="btn primary" href="frontend/signup.php">Sign up</a>
    </nav>
  </header>

  <main>
    <section class="hero" aria-labelledby="hero-title">
      <h1 id="hero-title">Handle your money properly <span class="frozen"><span class="sr-only">without the brain freeze.</span><span class="ice-word" aria-hidden="true"><span class="w"><span class="ice" style="--drip:0.34em">w</span><span class="ice" style="--drip:0.18em">i</span><span class="ice" style="--drip:0.42em">t</span><span class="ice" style="--drip:0.12em">h</span><span class="ice" style="--drip:0.28em">o</span><span class="ice" style="--drip:0.22em">u</span><span class="ice" style="--drip:0.38em">t</span></span> <span class="w"><span class="ice" style="--drip:0.3em">t</span><span class="ice" style="--drip:0.2em">h</span><span class="ice" style="--drip:0.4em">e</span></span> <span class="w"><span class="ice" style="--drip:0.26em">b</span><span class="ice" style="--drip:0.36em">r</span><span class="ice" style="--drip:0.17em">a</span><span class="ice" style="--drip:0.32em">i</span><span class="ice" style="--drip:0.24em">n</span></span> <span class="w"><span class="ice" style="--drip:0.16em">f</span><span class="ice" style="--drip:0.3em">r</span><span class="ice" style="--drip:0.2em">e</span><span class="ice" style="--drip:0.35em">e</span><span class="ice" style="--drip:0.13em">z</span><span class="ice" style="--drip:0.27em">e</span><span class="ice" style="--drip:0.2em">.</span></span></span></span></h1>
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

  </main>

  <div class="slush" aria-hidden="true">
    <svg class="big-cup" viewBox="0 0 200 240" focusable="false">
      <g transform="rotate(-14 70 60)">
        <rect x="62" y="0" width="14" height="110" rx="7" fill="#fff3ee"/>
        <path d="M62 14 h14 v12 h-14z M62 40 h14 v12 h-14z M62 66 h14 v12 h-14z" fill="#ff8968"/>
      </g>
      <path d="M30 92 Q34 58 60 62 Q66 40 90 46 Q104 30 122 44 Q144 38 150 60 Q172 62 170 92 Z" fill="#ffb39d"/>
      <g fill="#fff3ee" opacity=".9"><circle cx="58" cy="76" r="4"/><circle cx="92" cy="60" r="3"/><circle cx="128" cy="58" r="4"/><circle cx="150" cy="78" r="3"/><circle cx="78" cy="84" r="2.5"/><circle cx="112" cy="78" r="2.5"/></g>
      <path d="M26 92 L174 92 L158 232 Q157 240 148 240 L52 240 Q43 240 42 232 Z" fill="#191d20" stroke="#cfe3dd" stroke-width="4" stroke-linejoin="round"/>
      <path d="M31 104 L169 104 L164 146 L36 146 Z" fill="#ffb39d"/>
      <path d="M36 146 L164 146 L159 190 L41 190 Z" fill="#ff8968"/>
      <path d="M41 190 L159 190 L155 228 Q154 234 147 234 L53 234 Q46 234 45 228 Z" fill="#f66646"/>
      <path d="M44 110 L56 110 L52 222 L48 222 Z" fill="#fff3ee" opacity=".35"/>
      <g fill="#fff3ee" opacity=".8"><ellipse cx="140" cy="120" rx="3" ry="4.5"/><ellipse cx="128" cy="164" rx="2.5" ry="4"/><ellipse cx="146" cy="200" rx="3" ry="4.5"/><ellipse cx="70" cy="176" rx="2" ry="3"/></g>
      <rect x="22" y="86" width="156" height="12" rx="6" fill="#cfe3dd"/>
    </svg>
  </div>
</body>
</html>
