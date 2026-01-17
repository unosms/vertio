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
    }
    .btn { display:block; width:100%; margin:6px 0; padding:10px; cursor:pointer; }
    .small { font-size:12px; color:#6b7280; }
    input { width:100%; padding:8px; margin:6px 0; }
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
      <div class="small">
        Tip: Choose a tool, then click on map. Cable: click start point, click route points, double-click to finish, then click end point.
      </div>
    </div>
  </div>
</body>
</html>
