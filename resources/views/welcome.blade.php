<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Fiber Studio') }}</title>

    <script>
      (function () {
        try {
          var storedTheme = localStorage.getItem("fiber-theme");
          var prefersDark =
            window.matchMedia &&
            window.matchMedia("(prefers-color-scheme: dark)").matches;
          var theme = storedTheme || (prefersDark ? "dark" : "light");
          if (theme === "dark") {
            document.documentElement.classList.add("theme-dark");
          }
        } catch (e) {}
      })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@500&family=IBM+Plex+Sans:wght@400;500;600&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">

    <style>
      :root {
        --bg: #e7ebf0;
        --bg-2: #f6f8fb;
        --bg-glow-1: rgba(15, 118, 110, 0.1);
        --bg-glow-2: rgba(245, 158, 11, 0.12);
        --panel-bg: #fdfefe;
        --card-bg: #ffffff;
        --text: #0b1220;
        --muted: #516173;
        --border: #c7d2de;
        --accent: #f59e0b;
        --accent-2: #0f766e;
        --accent-3: #1e40af;
        --shadow: 0 26px 52px rgba(15, 23, 42, 0.14);
        --shadow-soft: 0 12px 24px rgba(15, 23, 42, 0.08);
        --radius: 16px;
        --grid-line: rgba(15, 23, 42, 0.04);
        --btn-ghost-bg: rgba(255, 255, 255, 0.75);
        --btn-ghost-border: rgba(148, 163, 184, 0.55);
        --btn-ghost-text: #0b1220;
        --font-body: "IBM Plex Sans", sans-serif;
        --font-heading: "Sora", sans-serif;
        --font-mono: "IBM Plex Mono", monospace;
      }

      :root.theme-dark {
        --bg: #0b1220;
        --bg-2: #0f172a;
        --bg-glow-1: rgba(15, 118, 110, 0.18);
        --bg-glow-2: rgba(245, 158, 11, 0.18);
        --panel-bg: #0f172a;
        --card-bg: #111827;
        --text: #f8fafc;
        --muted: #94a3b8;
        --border: rgba(148, 163, 184, 0.2);
        --shadow: 0 26px 52px rgba(0, 0, 0, 0.45);
        --shadow-soft: 0 12px 24px rgba(0, 0, 0, 0.35);
        --grid-line: rgba(148, 163, 184, 0.08);
        --btn-ghost-bg: rgba(15, 23, 42, 0.65);
        --btn-ghost-border: rgba(148, 163, 184, 0.35);
        --btn-ghost-text: #e2e8f0;
      }

      * { box-sizing: border-box; }
      body {
        margin: 0;
        font-family: var(--font-body);
        color: var(--text);
        background:
          radial-gradient(circle at 12% 18%, var(--bg-glow-1), transparent 44%),
          radial-gradient(circle at 88% 12%, var(--bg-glow-2), transparent 46%),
          linear-gradient(180deg, var(--bg-2) 0%, var(--bg) 100%);
        min-height: 100vh;
        -webkit-font-smoothing: antialiased;
        text-rendering: optimizeLegibility;
      }
      body::before {
        content: "";
        position: fixed;
        inset: 0;
        background-image:
          linear-gradient(var(--grid-line) 1px, transparent 1px),
          linear-gradient(90deg, var(--grid-line) 1px, transparent 1px);
        background-size: 30px 30px;
        opacity: 0.22;
        pointer-events: none;
        z-index: 0;
      }
      a { color: inherit; text-decoration: none; }

      .page {
        position: relative;
        z-index: 1;
        max-width: 1200px;
        margin: 0 auto;
        padding: 32px 28px 70px;
        display: flex;
        flex-direction: column;
        gap: 56px;
      }

      .topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
      }
      .brand {
        display: flex;
        align-items: center;
        gap: 12px;
      }
      .brand__mark {
        width: 48px;
        height: 48px;
        border-radius: 14px;
        display: grid;
        place-items: center;
        font-weight: 700;
        color: #fff;
        background: linear-gradient(135deg, #f59e0b, #d97706);
        box-shadow: 0 14px 24px rgba(217, 119, 6, 0.3);
      }
      .brand__title {
        font-family: var(--font-heading);
        font-size: 18px;
        font-weight: 600;
        letter-spacing: 0.4px;
      }
      .brand__tag {
        font-size: 12px;
        color: var(--muted);
      }
      .topbar__actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
      }

      .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 10px 16px;
        border-radius: 12px;
        border: 1px solid #d97706;
        background: linear-gradient(135deg, #f59e0b, #d97706);
        color: #fff;
        font-weight: 600;
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        cursor: pointer;
        transition: transform 160ms ease, box-shadow 160ms ease, border-color 160ms ease;
      }
      .btn:hover { transform: translateY(-1px); box-shadow: 0 12px 20px rgba(217, 119, 6, 0.26); }
      .btn.btn-ghost {
        border-color: var(--btn-ghost-border);
        background: var(--btn-ghost-bg);
        color: var(--btn-ghost-text);
        box-shadow: none;
      }
      .btn.btn-ghost:hover { color: var(--accent-2); border-color: rgba(15, 118, 110, 0.6); }

      .eyebrow {
        font-size: 11px;
        letter-spacing: 0.6px;
        text-transform: uppercase;
        color: var(--muted);
      }

      .hero {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 36px;
        align-items: center;
      }
      .hero h1 {
        margin: 10px 0 14px;
        font-family: var(--font-heading);
        font-size: 42px;
        line-height: 1.1;
        letter-spacing: 0.2px;
      }
      .hero p {
        margin: 0;
        font-size: 16px;
        color: var(--muted);
        line-height: 1.6;
      }
      .hero__actions {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 22px;
      }
      .hero__meta {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
        margin-top: 24px;
      }
      .meta-card {
        background: var(--card-bg);
        border: 1px solid var(--border);
        border-radius: 14px;
        padding: 12px;
        box-shadow: var(--shadow-soft);
      }
      .meta-card strong {
        display: block;
        font-size: 14px;
        font-weight: 600;
      }
      .meta-card span {
        font-size: 11px;
        color: var(--muted);
      }

      .visual-card {
        background: linear-gradient(160deg, #0b1220, #111827);
        border-radius: 20px;
        padding: 18px;
        color: #f8fafc;
        border: 1px solid rgba(148, 163, 184, 0.25);
        box-shadow: var(--shadow);
      }
      .visual-card__header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #94a3b8;
      }
      .badge {
        display: inline-flex;
        align-items: center;
        padding: 4px 8px;
        border-radius: 999px;
        background: rgba(245, 158, 11, 0.2);
        border: 1px solid rgba(245, 158, 11, 0.4);
        color: #fbbf24;
        font-size: 10px;
        letter-spacing: 0.4px;
      }
      .visual-card__body {
        margin-top: 14px;
        border-radius: 16px;
        background: linear-gradient(135deg, rgba(15, 23, 42, 0.9), rgba(30, 41, 59, 0.9));
        border: 1px solid rgba(148, 163, 184, 0.2);
        padding: 12px;
        height: 240px;
      }
      .visual-card__body svg { width: 100%; height: 100%; }
      .visual-card__footer {
        margin-top: 14px;
        display: flex;
        justify-content: space-between;
        font-size: 11px;
        color: #94a3b8;
      }

      .section-head h2 {
        margin: 10px 0 0;
        font-family: var(--font-heading);
        font-size: 26px;
      }
      .section-head p {
        margin: 6px 0 0;
        color: var(--muted);
        max-width: 640px;
      }

      .feature-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
        margin-top: 22px;
      }
      .feature-card {
        background: linear-gradient(180deg, #ffffff, #f4f7fb);
        border: 1px solid rgba(148, 163, 184, 0.45);
        border-radius: 16px;
        padding: 16px;
        display: grid;
        gap: 10px;
        box-shadow: var(--shadow-soft);
      }
      .feature-card h3 {
        margin: 0;
        font-size: 14px;
        text-transform: uppercase;
        letter-spacing: 0.4px;
      }
      .feature-card p {
        margin: 0;
        font-size: 12px;
        color: var(--muted);
        line-height: 1.6;
      }

      .screen-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-top: 22px;
      }
      .screen-card {
        margin: 0;
        background: #ffffff;
        border: 1px solid rgba(148, 163, 184, 0.45);
        border-radius: 18px;
        padding: 14px;
        box-shadow: var(--shadow-soft);
        display: grid;
        gap: 12px;
      }
      .screen-window {
        border-radius: 14px;
        border: 1px solid rgba(148, 163, 184, 0.4);
        background: linear-gradient(180deg, #f8fafc, #eef2f7);
        padding: 10px;
        min-height: 180px;
      }
      .screen-window__bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 10px;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: #64748b;
        margin-bottom: 10px;
      }
      .screen-card figcaption {
        font-size: 12px;
        color: var(--muted);
        line-height: 1.5;
      }
      .screen-window svg { width: 100%; height: 140px; }

      .workflow {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
      }
      .workflow-step {
        background: linear-gradient(180deg, #ffffff, #f4f7fb);
        border: 1px solid rgba(148, 163, 184, 0.45);
        border-radius: 16px;
        padding: 16px;
        display: grid;
        gap: 8px;
        box-shadow: var(--shadow-soft);
      }
      .workflow-step span {
        font-size: 11px;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        color: var(--accent-2);
        font-weight: 600;
      }
      .workflow-step h4 {
        margin: 0;
        font-size: 14px;
      }
      .workflow-step p {
        margin: 0;
        font-size: 12px;
        color: var(--muted);
        line-height: 1.6;
      }

      .cta {
        background: linear-gradient(135deg, #0b1220, #111827);
        border-radius: 20px;
        padding: 28px;
        color: #f8fafc;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        box-shadow: var(--shadow);
      }
      .cta h3 {
        margin: 0 0 6px;
        font-family: var(--font-heading);
        font-size: 22px;
      }
      .cta p {
        margin: 0;
        color: #cbd5f5;
        max-width: 520px;
      }
      .cta .btn {
        border-color: rgba(245, 158, 11, 0.8);
      }

      .footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        font-size: 12px;
        color: var(--muted);
      }
      .footer span { letter-spacing: 0.3px; }

      .reveal {
        opacity: 0;
        transform: translateY(12px);
        animation: rise 700ms ease forwards;
        animation-delay: var(--delay, 0s);
      }
      @keyframes rise {
        to { opacity: 1; transform: translateY(0); }
      }

      @media (max-width: 980px) {
        .hero { grid-template-columns: 1fr; }
        .feature-grid, .screen-grid, .workflow { grid-template-columns: 1fr; }
        .hero h1 { font-size: 34px; }
        .hero__meta { grid-template-columns: 1fr; }
        .topbar { flex-direction: column; align-items: flex-start; }
      }
      @media (max-width: 640px) {
        .page { padding: 24px 18px 50px; }
        .visual-card__body { height: 200px; }
        .cta { padding: 22px; }
      }
      @media (prefers-reduced-motion: reduce) {
        .reveal { animation: none; opacity: 1; transform: none; }
      }
    </style>
  </head>
  <body>
    <div class="page">
      <header class="topbar">
        <div class="brand">
          <div class="brand__mark">FS</div>
          <div>
            <div class="brand__title">Fiber Studio</div>
            <div class="brand__tag">Clean industrial network workspace</div>
          </div>
        </div>
        <div class="topbar__actions">
          @if (Route::has('login'))
            @auth
              <a class="btn btn-ghost" href="/map">Open Map</a>
            @else
              <a class="btn btn-ghost" href="{{ route('login') }}">Log in</a>
              @if (Route::has('register'))
                <a class="btn" href="{{ route('register') }}">Create Account</a>
              @endif
            @endauth
          @endif
        </div>
      </header>

      <main>
        <section class="hero">
          <div class="hero__content reveal" style="--delay: 0.05s">
            <div class="eyebrow">Fiber Network Workspace</div>
            <h1>Trace, connect, and plan every fiber with clarity.</h1>
            <p>
              Build your network visually with cabinet views, cable routing, splitter planning,
              and fiber traceability across towers, manholes, and sites.
            </p>
            <div class="hero__actions">
              <a class="btn" href="/map">Open Map Workspace</a>
              <a class="btn btn-ghost" href="#screens">See Screenshots</a>
            </div>
            <div class="hero__meta">
              <div class="meta-card">
                <strong>Cabinet-first</strong>
                <span>Drag, connect, and trace ports.</span>
              </div>
              <div class="meta-card">
                <strong>Route aware</strong>
                <span>Draw cable paths with control.</span>
              </div>
              <div class="meta-card">
                <strong>Operational clarity</strong>
                <span>Track every tube and core.</span>
              </div>
            </div>
          </div>
          <div class="hero__visual reveal" style="--delay: 0.15s">
            <div class="visual-card">
              <div class="visual-card__header">
                <span>Live Map</span>
                <span class="badge">Realtime</span>
              </div>
              <div class="visual-card__body">
                <svg viewBox="0 0 420 240" role="img" aria-label="Map preview">
                  <rect x="10" y="10" width="400" height="220" rx="18" fill="#0f172a" stroke="#1f2937"></rect>
                  <path d="M40 60 C120 20, 200 120, 280 80 S380 140, 380 180" stroke="#f59e0b" stroke-width="4" fill="none"></path>
                  <path d="M70 190 C120 140, 220 160, 320 120" stroke="#0f766e" stroke-width="3" fill="none" stroke-dasharray="6 6"></path>
                  <circle cx="60" cy="70" r="8" fill="#f97316"></circle>
                  <circle cx="200" cy="110" r="8" fill="#22c55e"></circle>
                  <circle cx="340" cy="150" r="8" fill="#60a5fa"></circle>
                  <rect x="28" y="28" width="96" height="28" rx="8" fill="#111827" stroke="#1f2937"></rect>
                  <rect x="32" y="34" width="46" height="6" rx="3" fill="#94a3b8"></rect>
                  <rect x="32" y="46" width="68" height="6" rx="3" fill="#475569"></rect>
                </svg>
              </div>
              <div class="visual-card__footer">
                <span>Planning mode active</span>
                <span>24 assets tracked</span>
              </div>
            </div>
          </div>
        </section>

        <section class="features">
          <div class="section-head">
            <div class="eyebrow">Capabilities</div>
            <h2>Everything you need to model the network.</h2>
            <p>
              Manage the full fiber journey with a clean interface that keeps operations,
              cabinet work, and routing in one place.
            </p>
          </div>
          <div class="feature-grid">
            <div class="feature-card reveal" style="--delay: 0.1s">
              <h3>Cabinet Views</h3>
              <p>ODF, OLT, and cable cabinets with board and panel ordering.</p>
            </div>
            <div class="feature-card reveal" style="--delay: 0.2s">
              <h3>Tube + Core Tracking</h3>
              <p>Record tubes, cores, splitter outputs, and splices with clarity.</p>
            </div>
            <div class="feature-card reveal" style="--delay: 0.3s">
              <h3>Map Routing</h3>
              <p>Draw accurate cable paths and snap to assets with ease.</p>
            </div>
          </div>
        </section>

        <section id="screens" class="screens">
          <div class="section-head">
            <div class="eyebrow">Screenshots</div>
            <h2>Preview the workflow before you enter.</h2>
            <p>Three snapshots of the core workflows: map, cabinet, and distribution planning.</p>
          </div>
          <div class="screen-grid">
            <figure class="screen-card reveal" style="--delay: 0.1s">
              <div class="screen-window">
                <div class="screen-window__bar">
                  <span>Map Workspace</span>
                  <span>Route Mode</span>
                </div>
                <svg viewBox="0 0 320 140" role="img" aria-label="Map screenshot">
                  <rect x="8" y="12" width="304" height="116" rx="12" fill="#e2e8f0"></rect>
                  <path d="M30 90 C90 30, 180 130, 290 60" stroke="#f59e0b" stroke-width="4" fill="none"></path>
                  <circle cx="40" cy="80" r="8" fill="#f97316"></circle>
                  <circle cx="180" cy="110" r="8" fill="#22c55e"></circle>
                  <circle cx="270" cy="70" r="8" fill="#60a5fa"></circle>
                </svg>
              </div>
              <figcaption>Map-driven planning with asset pins and cable paths.</figcaption>
            </figure>
            <figure class="screen-card reveal" style="--delay: 0.2s">
              <div class="screen-window">
                <div class="screen-window__bar">
                  <span>Cabinet View</span>
                  <span>ODF + OLT</span>
                </div>
                <svg viewBox="0 0 320 140" role="img" aria-label="Cabinet screenshot">
                  <rect x="12" y="16" width="130" height="108" rx="12" fill="#0f172a"></rect>
                  <rect x="178" y="16" width="130" height="108" rx="12" fill="#0f172a"></rect>
                  <circle cx="52" cy="56" r="10" fill="#22c55e"></circle>
                  <circle cx="92" cy="56" r="10" fill="#22c55e"></circle>
                  <circle cx="52" cy="96" r="10" fill="#22c55e"></circle>
                  <circle cx="92" cy="96" r="10" fill="#22c55e"></circle>
                  <circle cx="218" cy="56" r="10" fill="#22c55e"></circle>
                  <circle cx="258" cy="56" r="10" fill="#22c55e"></circle>
                  <circle cx="218" cy="96" r="10" fill="#22c55e"></circle>
                  <circle cx="258" cy="96" r="10" fill="#22c55e"></circle>
                  <path d="M92 56 C140 30, 170 30, 218 56" stroke="#60a5fa" stroke-width="4" fill="none"></path>
                  <path d="M52 96 C120 120, 150 120, 258 96" stroke="#60a5fa" stroke-width="4" fill="none"></path>
                </svg>
              </div>
              <figcaption>Port-level connections with visible cables and labels.</figcaption>
            </figure>
            <figure class="screen-card reveal" style="--delay: 0.3s">
              <div class="screen-window">
                <div class="screen-window__bar">
                  <span>Distribution Planner</span>
                  <span>Tube Routing</span>
                </div>
                <svg viewBox="0 0 320 140" role="img" aria-label="Planner screenshot">
                  <rect x="20" y="20" width="280" height="100" rx="12" fill="#f1f5f9" stroke="#cbd5f5"></rect>
                  <rect x="36" y="32" width="80" height="16" rx="6" fill="#e2e8f0"></rect>
                  <rect x="130" y="32" width="80" height="16" rx="6" fill="#e2e8f0"></rect>
                  <rect x="224" y="32" width="60" height="16" rx="6" fill="#e2e8f0"></rect>
                  <rect x="36" y="58" width="248" height="10" rx="5" fill="#0f766e"></rect>
                  <rect x="36" y="78" width="248" height="10" rx="5" fill="#f59e0b"></rect>
                  <rect x="36" y="98" width="248" height="10" rx="5" fill="#94a3b8"></rect>
                </svg>
              </div>
              <figcaption>Plan tube continuation and splitters with precision.</figcaption>
            </figure>
          </div>
        </section>

        <section class="section-head">
          <div class="eyebrow">Workflow</div>
          <h2>From map to cabinet in three steps.</h2>
          <p>Build assets, draw the route, then finalize connections in cabinet view.</p>
        </section>
        <section class="workflow">
          <div class="workflow-step reveal" style="--delay: 0.1s">
            <span>Step 1</span>
            <h4>Place assets</h4>
            <p>Drop sites, towers, manholes, and buildings directly onto the map.</p>
          </div>
          <div class="workflow-step reveal" style="--delay: 0.2s">
            <span>Step 2</span>
            <h4>Draw cables</h4>
            <p>Shape cable paths with precision and snap to each endpoint.</p>
          </div>
          <div class="workflow-step reveal" style="--delay: 0.3s">
            <span>Step 3</span>
            <h4>Connect fibers</h4>
            <p>Use cabinet view to connect ports, splices, and splitters.</p>
          </div>
        </section>
      </main>

      <section class="cta">
        <div>
          <h3>Ready to model the full network?</h3>
          <p>Launch the map workspace and start tracing every fiber from site to subscriber.</p>
        </div>
        <a class="btn" href="/map">Open Map Workspace</a>
      </section>

      <footer class="footer">
        <span>Fiber Studio</span>
        <span>Industrial-grade fiber management</span>
      </footer>
    </div>
  </body>
</html>
