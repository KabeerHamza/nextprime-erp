<?php

declare(strict_types=1);

/*
 * Session expired (2026-10-17 revamp, NextPrime look: light paper, dotted map, gold N, dark-green button).
 * Clears the session completely, then offers "Sign in again" with a short countdown back to the sign-in page.
 * Keep the words "session has expired" / "sign in again": assets/js/app.js recognises this page by them.
 * Previous version: sessionExpired.php.pre-revamp.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}

session_destroy();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <meta name="theme-color" content="#f6f8f7">
  <title>Session expired | NextPrime ERP Suite</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <style>
    :root{--ink:#0b0f0d;--muted:#5f6b66;--paper:#f6f8f7;--line:#e3e8e5;--green:#22c55e;--green-deep:#15803d;--gold:#f59e0b;
      --display:"Plus Jakarta Sans","Segoe UI",Arial,sans-serif;--body:"Inter","Segoe UI",Arial,sans-serif}
    *{box-sizing:border-box}
    html,body{height:100%}
    body{margin:0;display:grid;grid-template-columns:minmax(0,1fr);justify-items:center;align-items:center;min-height:100vh;padding:24px 16px;overflow-x:hidden;color:var(--ink);font-family:var(--body);-webkit-font-smoothing:antialiased;
      background:radial-gradient(45% 40% at 85% 0,rgba(34,197,94,.10),transparent 70%),radial-gradient(40% 35% at 0 100%,rgba(245,158,11,.08),transparent 70%),var(--paper)}
    /* dotted world-map texture, as on the sign-in page */
    body:before{content:"";position:fixed;right:-80px;top:-40px;width:520px;height:420px;opacity:.32;pointer-events:none;
      background-image:radial-gradient(circle,rgba(34,197,94,.6) 1.4px,transparent 1.6px);background-size:11px 11px;
      -webkit-mask-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 430 360'%3E%3Cpath d='M40 70c40-30 110-40 150-20s40 50 90 40 90-30 120-10-10 70-60 80-80 40-60 80 40 70 0 90-90-10-110-50-60-30-100-20S0 230 10 190s-10-70 0-90 0-20 30-30z'/%3E%3C/svg%3E");
      mask-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 430 360'%3E%3Cpath d='M40 70c40-30 110-40 150-20s40 50 90 40 90-30 120-10-10 70-60 80-80 40-60 80 40 70 0 90-90-10-110-50-60-30-100-20S0 230 10 190s-10-70 0-90 0-20 30-30z'/%3E%3C/svg%3E");
      -webkit-mask-size:100% 100%;mask-size:100% 100%}
    .card{position:relative;width:100%;max-width:520px;min-width:0;padding:40px 38px 30px;border:1px solid var(--line);border-radius:26px;background:#fff;text-align:center;
      box-shadow:0 1px 2px rgba(11,15,13,.04),0 30px 70px rgba(11,15,13,.10);animation:rise .6s cubic-bezier(.2,.7,.2,1) both}
    .card:before{content:"";position:absolute;left:18%;right:18%;top:-1px;height:2px;border-radius:2px;background:linear-gradient(90deg,transparent,var(--green),transparent)}
    .brand{display:inline-flex;align-items:center;gap:10px;margin-bottom:26px;color:var(--ink);text-decoration:none}
    .brand svg{width:40px;height:40px;filter:drop-shadow(0 8px 16px rgba(245,158,11,.28))}
    .brand b{font-family:var(--display);font-size:22px;font-weight:800;letter-spacing:-.03em}.brand b span{color:var(--gold)}
    .badge{position:relative;display:grid;place-items:center;width:92px;height:92px;margin:0 auto 22px;border-radius:50%;background:#e8f7ee;color:var(--green-deep);font-size:34px}
    .badge:before{content:"";position:absolute;inset:-8px;border-radius:50%;border:2px dashed rgba(34,197,94,.35);animation:spin 16s linear infinite}
    .badge i{animation:tick 2.4s ease-in-out infinite}
    h1{margin:0 0 10px;font-family:var(--display);font-size:clamp(26px,5vw,32px);font-weight:800;letter-spacing:-.035em;line-height:1.15}
    p.lead{margin:0 auto 24px;max-width:400px;color:var(--muted);font-size:15px;line-height:1.65}
    .why{display:grid;gap:8px;margin:0 0 26px;padding:14px 16px;border-radius:14px;background:#f6f8f7;text-align:left;font-size:13.5px;color:#334155}
    .why div{display:flex;gap:10px}.why i{margin-top:3px;color:var(--green-deep)}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:12px;width:100%;height:60px;border:0;border-radius:16px;color:#fff;text-decoration:none;cursor:pointer;
      background:linear-gradient(180deg,#14221b 0%,#060a08 100%);font-family:var(--display);font-size:17px;font-weight:700;
      box-shadow:0 0 0 1px rgba(34,197,94,.35),0 14px 30px rgba(6,10,8,.28),0 0 26px rgba(34,197,94,.16);transition:transform .2s,box-shadow .2s}
    .btn:hover{transform:translateY(-2px);box-shadow:0 0 0 1px rgba(34,197,94,.6),0 18px 36px rgba(6,10,8,.32),0 0 32px rgba(34,197,94,.26)}
    .btn .go{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#4ade80,#16a34a);font-size:14px}
    .count{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:4px 10px;margin-top:16px;color:var(--muted);font-size:13px}
    .count b{color:var(--ink);font-variant-numeric:tabular-nums}
    .count button{border:0;background:none;color:var(--green-deep);font:600 13px var(--body);cursor:pointer;padding:4px 8px;border-radius:8px}
    .count button:hover{background:#e8f7ee}
    .bar{height:3px;margin:14px auto 0;max-width:220px;border-radius:3px;background:#e7ece9;overflow:hidden}.bar i{display:block;height:100%;width:100%;border-radius:3px;background:linear-gradient(90deg,#16a34a,#4ade80);transform-origin:left;transition:transform 1s linear}
    .foot{display:flex;align-items:center;justify-content:center;gap:8px;margin-top:22px;padding-top:18px;border-top:1px solid var(--line);color:#8a948f;font-size:12.5px}
    .foot i{color:var(--green)}
    @keyframes rise{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:none}}
    @keyframes spin{to{transform:rotate(360deg)}}
    @keyframes tick{0%,100%{transform:rotate(0)}50%{transform:rotate(-12deg)}}
    @media(max-width:480px){.card{padding:30px 20px 24px;border-radius:22px}.badge{width:78px;height:78px;font-size:28px}}
    @media(prefers-reduced-motion:reduce){*,*:before{animation:none!important;transition:none!important}}
  </style>
</head>
<body>
  <main class="card" aria-labelledby="t">
    <a class="brand" href="index.html" aria-label="NextPrime ERP Suite">
      <svg viewBox="0 0 72 72" aria-hidden="true"><defs><linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffd23f"/><stop offset="1" stop-color="#f59e0b"/></linearGradient><linearGradient id="c" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff1bf"/><stop offset="1" stop-color="#f6c453"/></linearGradient></defs>
        <path d="M6 64V14a8 8 0 0 1 8-8h0a8 8 0 0 1 8 8v50z" fill="url(#g)"/><path d="M14 8l34 52a8 8 0 0 1-13 9L6 26z" fill="url(#c)" stroke="#e8a417" stroke-width=".8"/><path d="M50 58V8a8 8 0 0 1 8-8h0a8 8 0 0 1 8 8v52a8 8 0 0 1-8 8h0a8 8 0 0 1-8-8z" fill="url(#g)" transform="translate(0 4)"/></svg>
      <b>Next<span>Prime</span></b>
    </a>
    <div class="badge" aria-hidden="true"><i class="fa-solid fa-clock-rotate-left"></i></div>
    <h1 id="t">Your session has expired</h1>
    <p class="lead">For your security you were signed out after 30 minutes without activity. Please sign in again to continue where you left off.</p>
    <div class="why">
      <div><i class="fa-solid fa-shield-halved"></i><span>Signing out idle sessions keeps your company's books safe on shared or unattended computers.</span></div>
      <div><i class="fa-solid fa-floppy-disk"></i><span>Anything you had not saved before the time-out was not kept, so please check it after signing in.</span></div>
    </div>
    <a class="btn" href="index.html" id="again"><span>Sign in again</span><span class="go"><i class="fa-solid fa-arrow-right"></i></span></a>
    <div class="count" id="count" aria-live="polite"><span>Taking you to the sign-in page in <b id="secs">15</b>s</span><button type="button" id="stay">Stay here</button></div>
    <div class="bar" id="bar"><i id="barFill"></i></div>
    <div class="foot"><i class="fa-solid fa-lock"></i>NextPrime ERP Suite · secure staff portal</div>
  </main>
<script>
(function () {
  // Short countdown back to the sign-in page; "Stay here" stops it.
  var total = 15, left = total, secs = document.getElementById('secs'), fill = document.getElementById('barFill');
  var timer = setInterval(function () {
    left--;
    secs.textContent = left;
    fill.style.transform = 'scaleX(' + Math.max(left, 0) / total + ')';
    if (left <= 0) { clearInterval(timer); window.location.replace('index.html'); }
  }, 1000);
  document.getElementById('stay').addEventListener('click', function () {
    clearInterval(timer);
    document.getElementById('count').textContent = 'Press "Sign in again" when you are ready.';
    document.getElementById('bar').style.display = 'none';
  });
}());
</script>
</body>
</html>
