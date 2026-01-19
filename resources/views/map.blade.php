<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Fiber Map</title>

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600&family=Work+Sans:wght@400;500;600&display=swap" rel="stylesheet" />
  <link href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" rel="stylesheet" />
  @vite(['resources/js/map.js'])
  <style>
    :root {
      --bg: #f6f1e8;
      --panel-bg: #fffaf2;
      --card-bg: #ffffff;
      --text: #1f2937;
      --muted: #6b7280;
      --border: #e6dccb;
      --accent: #f97316;
      --accent-2: #0ea5a4;
      --shadow: 0 18px 40px rgba(15, 23, 42, 0.12);
    }

    * { box-sizing: border-box; }
    html, body { height:100%; margin:0; }
    body {
      font-family: "Work Sans", sans-serif;
      background: var(--bg);
      color: var(--text);
    }

    #app {
      height: 100dvh;
      display: flex;
      background: radial-gradient(circle at top left, #fff2d7 0%, rgba(255, 242, 215, 0.4) 35%, transparent 60%);
    }
    #map { flex:1; min-width: 0; }
    .panel {
      width: 360px;
      border-left: 1px solid var(--border);
      padding: 16px 18px 20px;
      background: linear-gradient(180deg, var(--panel-bg), #fff);
      overflow-y: auto;
      box-shadow: var(--shadow);
    }
    .panel-inner {
      display: flex;
      flex-direction: column;
      gap: 18px;
      min-height: 100%;
      animation: panelFade 320ms ease-out;
    }
    .panel-header {
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .brand-title {
      font-family: "Space Grotesk", sans-serif;
      font-size: 20px;
      font-weight: 600;
      letter-spacing: 0.2px;
    }
    .brand-sub { font-size: 12px; color: var(--muted); }
    .chip-row { display: flex; gap: 8px; flex-wrap: wrap; }
    .chip {
      font-size: 11px;
      padding: 6px 10px;
      border-radius: 999px;
      background: rgba(249, 115, 22, 0.12);
      color: #9a3412;
      border: 1px solid rgba(249, 115, 22, 0.2);
    }

    .panel-section { display: flex; flex-direction: column; gap: 10px; }
    .section-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
    }
    h3 {
      margin: 0;
      font-family: "Space Grotesk", sans-serif;
      font-size: 14px;
      letter-spacing: 0.4px;
      text-transform: uppercase;
    }

    .tool-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px;
    }
    .tool-btn {
      border: 1px solid var(--border);
      background: #fff;
      padding: 10px 12px;
      border-radius: 12px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      transition: transform 120ms ease, border-color 120ms ease, box-shadow 120ms ease;
    }
    .tool-btn:hover { transform: translateY(-1px); border-color: var(--accent); box-shadow: 0 10px 18px rgba(249, 115, 22, 0.2); }
    .tool-btn.is-active {
      border-color: var(--accent);
      background: rgba(249, 115, 22, 0.1);
      color: #9a3412;
    }

    .card {
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 12px;
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.06);
    }

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      width: 100%;
      margin: 6px 0;
      padding: 10px 12px;
      border: 1px solid var(--accent);
      background: var(--accent);
      color: #fff;
      border-radius: 10px;
      font-weight: 600;
      cursor: pointer;
      transition: transform 120ms ease, box-shadow 120ms ease;
    }
    .btn:hover { transform: translateY(-1px); box-shadow: 0 12px 16px rgba(249, 115, 22, 0.28); }
    .btn.btn-ghost {
      width: auto;
      margin: 0;
      background: transparent;
      color: var(--text);
      border-color: var(--border);
      box-shadow: none;
    }
    .btn.btn-ghost:hover { border-color: var(--accent); color: #9a3412; }
    .btn-inline {
      width: auto;
      padding: 6px 10px;
      margin: 0;
      background: #fff;
      color: var(--text);
      border-color: var(--border);
      box-shadow: none;
    }
    .btn-inline:hover {
      border-color: var(--accent);
      color: #9a3412;
      box-shadow: none;
    }

    .small { font-size:12px; color:var(--muted); }
    .map-toggle {
      position: absolute;
      top: 16px;
      left: 16px;
      z-index: 10;
      padding: 8px 12px;
      border-radius: 999px;
      border: 1px solid var(--border);
      background: #fff;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.1);
    }
    .map-toggle:hover { border-color: var(--accent); color: #9a3412; }
    .maplibregl-ctrl-group {
      border-radius: 12px;
      overflow: hidden;
      border: 1px solid var(--border);
      box-shadow: 0 12px 18px rgba(15, 23, 42, 0.14);
    }
    .maplibregl-ctrl-group button {
      width: 32px;
      height: 32px;
    }
    input {
      width:100%;
      padding:8px 10px;
      margin:6px 0;
      border-radius: 8px;
      border: 1px solid var(--border);
      background: #fff;
      font-family: inherit;
    }
    input:focus {
      outline: none;
      border-color: var(--accent-2);
      box-shadow: 0 0 0 3px rgba(14, 165, 164, 0.2);
    }
    .section-title { margin: 10px 0 6px; font-size: 14px; }
    .odf-item { display:flex; align-items:center; justify-content:space-between; padding:6px; border:1px solid var(--border); border-radius:8px; margin:6px 0; background: #fff; }
    .odf-grid { display:grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap:4px; }
    .odf-tray { margin: 8px 0 12px; }
    .odf-tray-title { font-size:12px; color:#374151; margin-bottom:6px; }
    .odf-port { font-size:11px; text-align:center; padding:6px 0; border-radius:6px; border:1px solid var(--border); background:#f9fafb; }
    .odf-port.traceable { cursor:pointer; }
    .odf-port.traceable:hover { border-color:#f97316; }
    .odf-port.free { background:#ecfeff; border-color:#bae6fd; }
    .odf-port.used { background:#fee2e2; border-color:#fecaca; }
    .odf-port.reserved { background:#fef9c3; border-color:#fde047; }
    .odf-meta { display:flex; gap:8px; flex-wrap:wrap; font-size:12px; color:var(--muted); }
    .row { display:flex; gap:8px; }
    .row input { margin:6px 0; flex:1; }
    .closure-item { border:1px solid var(--border); border-radius:8px; padding:8px; margin:8px 0; background: #fff; }
    .closure-actions { display:flex; gap:6px; flex-wrap:wrap; margin:6px 0; }
    .splitter-item { border:1px dashed var(--border); border-radius:8px; padding:8px; margin:8px 0; background: #fff; }
    .splitter-title { font-size:12px; color:#374151; margin-bottom:6px; }
    .trace-list { margin:6px 0 10px 18px; padding:0; }
    .trace-item { margin:4px 0; font-size:12px; color:#111827; }
    .trace-link {
      background: none;
      border: 0;
      padding: 0;
      font-size: 12px;
      color: #111827;
      text-align: left;
      cursor: pointer;
    }
    .trace-link:hover { color: #f97316; }
    #trace { margin-top: 10px; }

    .help-list {
      margin: 0;
      padding-left: 16px;
      color: var(--muted);
      font-size: 12px;
      display: grid;
      gap: 6px;
    }

    @media (max-width: 960px) {
      #app { flex-direction: column; }
      #map { height: 55vh; }
      .panel {
        width: 100%;
        height: 45vh;
        border-left: 0;
        border-top: 1px solid var(--border);
        box-shadow: 0 -14px 30px rgba(15, 23, 42, 0.12);
      }
    }

    @media (max-width: 640px) {
      .tool-grid { grid-template-columns: 1fr; }
      .odf-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    }

    @keyframes panelFade {
      from { opacity: 0; transform: translateY(6px); }
      to { opacity: 1; transform: translateY(0); }
    }

    @media (prefers-reduced-motion: reduce) {
      .panel-inner { animation: none; }
      .tool-btn, .btn { transition: none; }
    }
  </style>
</head>
<body>
  <div id="app" class="layout">
    <div id="map"></div>

    <aside class="panel">
      <div class="panel-inner">
        <header class="panel-header">
          <div>
            <div class="brand-title">Fiber Studio</div>
            <div class="brand-sub">Plan, connect, and trace the network</div>
          </div>
          <div class="chip-row">
            <div id="tool-status" class="chip">Tool: None</div>
          </div>
        </header>

        <section class="panel-section">
          <div class="section-head">
            <h3>Tools</h3>
            <button class="btn btn-ghost" id="tool-cancel">Clear</button>
          </div>
          <div class="tool-grid">
            <button class="tool-btn" id="tool-site" data-tool="site">Add Site</button>
            <button class="tool-btn" id="tool-manhole" data-tool="manhole">Add Manhole</button>
            <button class="tool-btn" id="tool-building" data-tool="building">Add Building</button>
            <button class="tool-btn" id="tool-cable" data-tool="cable">Draw Cable</button>
          </div>
          <div class="small">Pick a tool, then click the map.</div>
        </section>

        <section class="panel-section">
          <div class="section-head">
            <h3>Create</h3>
          </div>
          <div id="form" class="card">
            <div class="small">Select a tool to start adding assets.</div>
          </div>
        </section>

        <section class="panel-section">
          <div class="section-head">
            <h3>Details</h3>
          </div>
          <div id="details" class="card">
            <div class="small">Click a site, manhole, building, or cable to view details.</div>
          </div>
        </section>

        <section class="panel-section">
          <h3>Tips</h3>
          <ul class="help-list">
            <li>Draw cable: click start, click route points, then click end.</li>
            <li>Click ODF or splitter ports to trace a path.</li>
            <li>Use Clear to exit the current tool.</li>
          </ul>
        </section>
      </div>
    </aside>
  </div>
</body>
</html>
