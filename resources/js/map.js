import maplibregl from "maplibre-gl";

const formEl = document.getElementById("form");

let tool = null; // 'site'|'manhole'|'building'|'cable'
let cableRoute = [];
let cableStart = null;
let cableEnd = null;

let isSatellite = false;

function streetsStyle() {
    return {
        version: 8,
        sources: {
            osm: {
                type: "raster",
                tiles: [
                    "https://a.tile.openstreetmap.org/{z}/{x}/{y}.png",
                    "https://b.tile.openstreetmap.org/{z}/{x}/{y}.png",
                    "https://c.tile.openstreetmap.org/{z}/{x}/{y}.png",
                ],
                tileSize: 256,
                attribution: "© OpenStreetMap contributors",
            },
        },
        layers: [{ id: "osm", type: "raster", source: "osm" }],
    };
}

function satelliteStyle() {
    return {
        version: 8,
        sources: {
            esri: {
                type: "raster",
                tiles: [
                    "https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}",
                ],
                tileSize: 256,
                attribution: "Tiles © Esri",
            },
        },
        layers: [{ id: "esri", type: "raster", source: "esri" }],
    };
}

const map = new maplibregl.Map({
    container: "map",
    style: streetsStyle(),
    center: [35.84, 34.43],
    zoom: 14,
});

map.addControl(new maplibregl.NavigationControl(), "top-right");

// Basemap toggle button
const btn = document.createElement("button");
btn.textContent = "Satellite";
btn.style.position = "absolute";
btn.style.top = "10px";
btn.style.left = "10px";
btn.style.zIndex = "999";
btn.style.padding = "8px 10px";
btn.style.cursor = "pointer";
document.body.appendChild(btn);

btn.onclick = () => {
    isSatellite = !isSatellite;
    btn.textContent = isSatellite ? "Streets" : "Satellite";
    map.setStyle(isSatellite ? satelliteStyle() : streetsStyle());
    map.once("styledata", async () => {
        await loadFeatures();
        ensureLayers();
    });
};

// ---- API helper ----
async function api(url, method = "GET", body = null) {
    const res = await fetch(url, {
        method,
        headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
        },
        body: body ? JSON.stringify(body) : null,
    });

    if (!res.ok) {
        const txt = await res.text();
        console.error("API error:", url, txt);
        alert("API error:\n" + url + "\n" + txt.slice(0, 300));
        throw new Error(txt);
    }
    return res.json();
}

// ---- Sources/Layers ----
async function loadFeatures() {
    const data = await api("/api/map/features");

    for (const key of ["sites", "manholes", "buildings", "cables"]) {
        const srcId = `src-${key}`;
        if (map.getSource(srcId)) {
            map.getSource(srcId).setData(data[key]);
        } else {
            map.addSource(srcId, { type: "geojson", data: data[key] });
        }
    }
}

function ensureLayers() {
    // temp route
    if (!map.getSource("tmp-route")) {
        map.addSource("tmp-route", {
            type: "geojson",
            data: { type: "FeatureCollection", features: [] },
        });
    }
    if (!map.getLayer("tmp-route")) {
        map.addLayer({
            id: "tmp-route",
            type: "line",
            source: "tmp-route",
            paint: { "line-width": 2, "line-dasharray": [2, 2] },
        });
    }

    // cables
    if (map.getSource("src-cables") && !map.getLayer("cables")) {
        map.addLayer({
            id: "cables",
            type: "line",
            source: "src-cables",
            paint: { "line-width": 3 },
        });
    }

    const addCircle = (id, src, radius) => {
        if (map.getSource(src) && !map.getLayer(id)) {
            map.addLayer({
                id,
                type: "circle",
                source: src,
                paint: {
                    "circle-radius": radius,
                    "circle-stroke-width": 2,
                    "circle-stroke-color": "#ffffff",
                },
            });
        }
    };

    addCircle("sites", "src-sites", 7);
    addCircle("manholes", "src-manholes", 6);
    addCircle("buildings", "src-buildings", 7);
}

// ---- Tool handling ----
function setTool(t) {
    tool = t;
    cableRoute = [];
    cableStart = null;
    cableEnd = null;
    formEl.innerHTML = `<div class="small">Selected tool: <b>${tool ?? "none"}</b></div>`;

    if (map.getSource("tmp-route")) {
        map.getSource("tmp-route").setData({
            type: "FeatureCollection",
            features: [],
        });
    }
}

document.getElementById("tool-site").onclick = () => setTool("site");
document.getElementById("tool-manhole").onclick = () => setTool("manhole");
document.getElementById("tool-building").onclick = () => setTool("building");
document.getElementById("tool-cable").onclick = () => setTool("cable");
document.getElementById("tool-cancel").onclick = () => setTool(null);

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
            ensureLayers();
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
            ensureLayers();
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
                customers_count: parseInt(
                    document.getElementById("cust").value || "1",
                    10,
                ),
                lng: lngLat.lng,
                lat: lngLat.lat,
            });

            await loadFeatures();
            ensureLayers();
            setTool(null);
        };
    }
}

// ---- Cable drawing ----
function updateTempRoute() {
    const fc = {
        type: "FeatureCollection",
        features:
            cableRoute.length >= 2
                ? [
                      {
                          type: "Feature",
                          geometry: {
                              type: "LineString",
                              coordinates: cableRoute,
                          },
                          properties: {},
                      },
                  ]
                : [],
    };
    map.getSource("tmp-route").setData(fc);
}

function cableForm() {
    renderForm(`
    <h4>Create Cable</h4>
    <div class="small">Start: ${cableStart ? `${cableStart.kind}#${cableStart.id}` : "-"}</div>
    <div class="small">End: ${cableEnd ? `${cableEnd.kind}#${cableEnd.id}` : "-"}</div>
    <input id="name" placeholder="Cable name" value="Cable-${Date.now()}" />
    <input id="fib" type="number" min="1" value="48" placeholder="Fiber count" />
    <input id="tubes" type="number" min="1" value="4" placeholder="Tube count" />
    <button class="btn" id="save" ${!cableStart || !cableEnd || cableRoute.length < 2 ? "disabled" : ""}>Save Cable</button>
  `);

    const saveBtn = document.getElementById("save");
    if (saveBtn) {
        saveBtn.onclick = async () => {
            await api("/api/cables", "POST", {
                name: document.getElementById("name").value,
                fiber_count: parseInt(document.getElementById("fib").value, 10),
                tube_count: parseInt(
                    document.getElementById("tubes").value,
                    10,
                ),
                a: { type: cableStart.kind.toUpperCase(), id: cableStart.id },
                b: { type: cableEnd.kind.toUpperCase(), id: cableEnd.id },
                route: cableRoute,
            });

            map.getSource("tmp-route").setData({
                type: "FeatureCollection",
                features: [],
            });
            await loadFeatures();
            ensureLayers();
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

map.on("click", (e) => {
    if (!tool) return;

    if (tool === "site" || tool === "manhole" || tool === "building") {
        assetCreateForm(tool, e.lngLat);
        return;
    }

    if (tool === "cable") {
        const picked = pickAssetFromClick(e);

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
                cableRoute.push([e.lngLat.lng, e.lngLat.lat]);
                updateTempRoute();
                cableForm();
                return;
            }
        }

        if (cableStart && !cableEnd) {
            cableRoute.push([e.lngLat.lng, e.lngLat.lat]);
            updateTempRoute();
            cableForm();
        }
    }
});

map.on("dblclick", (e) => {
    if (tool !== "cable") return;
    e.preventDefault();
    if (cableStart && !cableEnd) cableForm();
});

// ---- Initial load ----
map.on("load", async () => {
    await loadFeatures();
    ensureLayers();
    setTool(null);
});
