<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Fiber Map</title>

  <link href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" rel="stylesheet" />
  @vite(['resources/js/map.js'])
  <style>
    html, body { height:100%; margin:0; }
    #app { height:100%; display:flex; }
    #map { flex:1; }
    .panel {
      width: 340px;
      border-left: 1px solid #e5e7eb;
      padding: 12px;
      font-family: Arial, sans-serif;
      background: #fff;
      overflow-y: auto;
    }
    .btn { display:block; width:100%; margin:6px 0; padding:10px; cursor:pointer; }
    .small { font-size:12px; color:#6b7280; }
    input { width:100%; padding:8px; margin:6px 0; }
    .section-title { margin: 10px 0 6px; font-size: 14px; }
    .odf-item { display:flex; align-items:center; justify-content:space-between; padding:6px; border:1px solid #e5e7eb; border-radius:6px; margin:6px 0; }
    .odf-grid { display:grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap:4px; }
    .odf-tray { margin: 8px 0 12px; }
    .odf-tray-title { font-size:12px; color:#374151; margin-bottom:6px; }
    .odf-port { font-size:11px; text-align:center; padding:6px 0; border-radius:4px; border:1px solid #e5e7eb; background:#f9fafb; }
    .odf-port.traceable { cursor:pointer; }
    .odf-port.traceable:hover { border-color:#f97316; }
    .odf-port.free { background:#ecfeff; border-color:#bae6fd; }
    .odf-port.used { background:#fee2e2; border-color:#fecaca; }
    .odf-port.reserved { background:#fef9c3; border-color:#fde047; }
    .odf-meta { display:flex; gap:8px; flex-wrap:wrap; font-size:12px; color:#6b7280; }
    .btn-inline { width:auto; padding:6px 10px; }
    .row { display:flex; gap:8px; }
    .row input { margin:6px 0; flex:1; }
    .closure-item { border:1px solid #e5e7eb; border-radius:6px; padding:8px; margin:8px 0; }
    .closure-actions { display:flex; gap:6px; flex-wrap:wrap; margin:6px 0; }
    .splitter-item { border:1px dashed #e5e7eb; border-radius:6px; padding:8px; margin:8px 0; }
    .splitter-title { font-size:12px; color:#374151; margin-bottom:6px; }
    .trace-list { margin:6px 0 10px 18px; padding:0; }
    .trace-item { margin:4px 0; font-size:12px; color:#111827; }
  </style>
</head>
<body>
  <div id="app">
    <div id="map"></div>

    <div class="panel">
      <h3>Tools</h3>

      <button class="btn" id="tool-site">Add Site</button>
      <button class="btn" id="tool-manhole">Add Manhole</button>
      <button class="btn" id="tool-building">Add Building</button>
      <button class="btn" id="tool-cable">Draw Cable</button>
      <button class="btn" id="tool-cancel">Cancel</button>

      <hr/>

      <div id="form"></div>

      <hr/>

      <div id="details">
        <div class="small">Click a site, manhole, or building to view details.</div>
      </div>

      <hr/>
      <div class="small">
        Tip: Choose a tool, then click on map. Cable: click start point, click route points, double-click to finish, then click end point.
      </div>
    </div>
  </div>
</body>
</html>
