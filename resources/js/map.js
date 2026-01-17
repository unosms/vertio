import maplibregl from "maplibre-gl";

const formEl = document.getElementById("form");

let tool = null; // 'site'|'manhole'|'building'|'cable'
let cableRoute = [];
let cableStart = null;
let cableEnd = null;

const map = new maplibregl.Map({
  container: "map",
  style: "https://demotiles.maplibre.org/style.json",
  center: [35.84, 34.43],
  zoom: 13,
});

map.addControl(new maplibregl.NavigationControl(), "top-right");

function setTool(t) {
  tool = t;
  cableRoute = [];
  cableStart = null;
  cableEnd = null;
  formEl.innerHTML = `<div class="small">Selected tool: <b>${tool ?? "none"}</b></div>`;
}

document.getElementById("tool-site").onclick = () => setTool("site");
document.getElementById("tool-manhole").onclick = () => setTool("manhole");
document.getElementById("tool-building").onclick = () => setTool("building");
document.getElementById("tool-cable").onclick = () => setTool("cable");
document.getElementById("tool-cancel").onclick = () => setTool(null);

async function api(url, method = "GET", body = null) {
  const res = await fetch(url, {
    method,
    headers: { "Content-Type": "application/json", "Accept": "application/json" },
    body: body ? JSON.stringify(body) : null,
  });
  if (!res.ok) {
    const txt = await res.text();
    throw new Error(txt);
  }
  return res.json();
}

async function loadFeatures() {
  const data = await api("/api/map/features");
  // add/update sources
  for (const key of ["sites", "manholes", "buildings", "cables"]) {
    const srcId = `src-${key}`;
    if (map.getSource(srcId)) {
      map.getSource(srcId).setData(data[key]);
    } else {
      map.addSource(srcId, { type: "geojson", data: data[key] });
    }
  }

  // layers (add once)
  if (!map.getLayer("cables")) {
    map.addLayer({
      id: "cables",
      type: "line",
      source: "src-cables",
      paint: { "line-width": 3 },
    });
  }
  if (!map.getLayer("sites")) {
    map.addLayer({
      id: "sites",
      type: "circle",
      source: "src-sites",
      paint: { "circle-radius": 7 },
    });
  }
  if (!map.getLayer("manholes")) {
    map.addLayer({
      id: "manholes",
      type: "circle",
      source: "src-manholes",
      paint: { "circle-radius": 5 },
    });
  }
  if (!map.getLayer("buildings")) {
    map.addLayer({
      id: "buildings",
      type: "circle",
      source: "src-buildings",
      paint: { "circle-radius": 6 },
    });
  }
}

map.on("load", async () => {
  await loadFeatures();
  setTool(null);

  // temp route layer
  map.addSource("tmp-route", {
    type: "geojson",
    data: { type: "FeatureCollection", features: [] },
  });
  map.addLayer({
    id: "tmp-route",
    type: "line",
    source: "tmp-route",
    paint: { "line-width": 2, "line-dasharray": [2, 2] },
  });
});

function updateTempRoute() {
  const fc = {
    type: "FeatureCollection",
    features: cableRoute.length >= 2 ? [{
      type: "Feature",
      geometry: { type: "LineString", coordinates: cableRoute },
      properties: {},
    }] : [],
  };
  map.getSource("tmp-route").setData(fc);
}

function renderForm(html) {
  formEl.innerHTML = html;
}

function assetCreateForm(kind, lngLat) {
  if (kind === "site") {
    renderForm(`
      <h4>Add Site</h4>
      <input id="name" placeholder="Site name" />
      <input id="type" placeholder="Type (SITE/POP)" value="SITE" />
      <button class="btn" id="save">Save</button>
    `);
    document.getElementById("save").onclick = async () => {
      await api("/api/sites", "POST", {
        name: document.getElementById("name").value || "New Site",
        type: document.getElementById("type").value || "SITE",
        lng: lngLat.lng,
        lat: lngLat.lat,
      });
      await loadFeatures();
      setTool(null);
    };
  }

  if (kind === "manhole") {
    renderForm(`
      <h4>Add Manhole</h4>
      <input id="name" placeholder="Manhole name (optional)" />
      <button class="btn" id="save">Save</button>
    `);
    document.getElementById("save").onclick = async () => {
      await api("/api/manholes", "POST", {
        name: document.getElementById("name").value || null,
        lng: lngLat.lng,
        lat: lngLat.lat,
      });
      await loadFeatures();
      setTool(null);
    };
  }

  if (kind === "building") {
    renderForm(`
      <h4>Add Building</h4>
      <input id="name" placeholder="Building name (optional)" />
      <input id="cust" type="number" min="1" value="1" placeholder="Customers count" />
      <button class="btn" id="save">Save</button>
    `);
    document.getElementById("save").onclick = async () => {
      await api("/api/buildings", "POST", {
        name: document.getElementById("name").value || null,
        customers_count: parseInt(document.getElementById("cust").value || "1", 10),
        lng: lngLat.lng,
        lat: lngLat.lat,
      });
      await loadFeatures();
      setTool(null);
    };
  }
}

function cableForm() {
  renderForm(`
    <h4>Create Cable</h4>
    <div class="small">Start: ${cableStart ? `${cableStart.kind}#${cableStart.id}` : "-"}</div>
    <div class="small">End: ${cableEnd ? `${cableEnd.kind}#${cableEnd.id}` : "-"}</div>
    <input id="name" placeholder="Cable name" value="Cable-${Date.now()}" />
    <input id="fib" type="number" min="1" value="48" placeholder="Fiber count" />
    <input id="tubes" type="number" min="1" value="4" placeholder="Tube count" />
    <button class="btn" id="save" ${(!cableStart || !cableEnd || cableRoute.length < 2) ? "disabled" : ""}>Save Cable</button>
  `);

  const saveBtn = document.getElementById("save");
  if (saveBtn) {
    saveBtn.onclick = async () => {
      await api("/api/cables", "POST", {
        name: document.getElementById("name").value,
        fiber_count: parseInt(document.getElementById("fib").value, 10),
        tube_count: parseInt(document.getElementById("tubes").value, 10),
        a: { type: cableStart.kind.toUpperCase(), id: cableStart.id },
        b: { type: cableEnd.kind.toUpperCase(), id: cableEnd.id },
        route: cableRoute,
      });
      // clear temp
      map.getSource("tmp-route").setData({ type: "FeatureCollection", features: [] });
      await loadFeatures();
      setTool(null);
    };
  }
}

function pickAssetFromClick(e) {
  const layers = ["sites", "manholes", "buildings"];
  const features = map.queryRenderedFeatures(e.point, { layers });
  if (!features.length) return null;
  const f = features[0];
  return {
    kind: f.properties.kind.toLowerCase(),
    id: Number(f.properties.id),
  };
}

map.on("click", async (e) => {
  if (!tool) return;

  if (tool === "site" || tool === "manhole" || tool === "building") {
    assetCreateForm(tool, e.lngLat);
    return;
  }

  if (tool === "cable") {
    const picked = pickAssetFromClick(e);

    // if clicked on an asset: set start/end
    if (picked) {
      if (!cableStart) {
        cableStart = picked;
        cableRoute = [[e.lngLat.lng, e.lngLat.lat]];
        updateTempRoute();
        cableForm();
        return;
      }
      if (cableStart && !cableEnd) {
        cableEnd = picked;
        // ensure last route point at end click
        cableRoute.push([e.lngLat.lng, e.lngLat.lat]);
        updateTempRoute();
        cableForm();
        return;
      }
    }

    // if start chosen and end not yet, add route points
    if (cableStart && !cableEnd) {
      cableRoute.push([e.lngLat.lng, e.lngLat.lat]);
      updateTempRoute();
      cableForm();
    }
  }
});

// double click ends route drawing (end still needs selecting)
map.on("dblclick", (e) => {
  if (tool !== "cable") return;
  e.preventDefault();
  if (cableStart && !cableEnd) {
    cableForm();
  }
});
