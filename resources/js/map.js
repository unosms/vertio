import maplibregl from "maplibre-gl";

const formEl = document.getElementById("form");
const detailsEl = document.getElementById("details");
const toolStatusEl = document.getElementById("tool-status");
const toolButtons = document.querySelectorAll(".panel-tool-btn");
const panelTitleEl = document.getElementById("panel-title");
const panelViews = document.querySelectorAll("[data-panel]");
const panelCreateView = document.getElementById("panel-create");
const sidebarButtons = document.querySelectorAll("[data-sidebar-tool]");
const basemapToggleBtn = document.getElementById("basemap-toggle");
const layerToggles = {
    sites: document.getElementById("layer-sites"),
    manholes: document.getElementById("layer-manholes"),
    buildings: document.getElementById("layer-buildings"),
    cables: document.getElementById("layer-cables"),
};

let tool = null; // 'site'|'manhole'|'building'|'cable'
let cableRoute = [];
let cableStart = null;
let cableEnd = null;

let traceCableIds = [];
let traceNodeGeometry = {};
let currentTraceHighlight = null;

let isSatellite = false;
let activeSidebarTool = "info";

const TOOL_LABELS = {
    site: "Add Site",
    manhole: "Add Manhole",
    building: "Add Building",
    cable: "Draw Cable",
};

const SIDEBAR_TOOL_LABELS = {
    layers: "Layers",
    info: "Info",
    edit: "Add / Edit",
    connect: "Connect / Splice",
    reports: "Reports",
    settings: "Settings",
};

const LAYER_GROUPS = {
    sites: ["sites"],
    manholes: ["manholes"],
    buildings: ["buildings"],
    cables: ["cables", "cables-highlight"],
};

const layerVisibility = {
    sites: true,
    manholes: true,
    buildings: true,
    cables: true,
};

const PIN_COLORS = {
    site: "#f97316",
    manhole: "#0ea5a4",
    building: "#2563eb",
};

const PIN_PATH =
    "M32 2C21 2 12 11 12 22C12 36.5 32 62 32 62C32 62 52 36.5 52 22C52 11 43 2 32 2Z";

function drawSiteInner(ctx, color) {
    ctx.fillStyle = color;
    const triangle = new Path2D("M32 14L25 30H39Z");
    ctx.fill(triangle);
    ctx.fillRect(28, 30, 8, 4);
}

function drawManholeInner(ctx, color) {
    ctx.strokeStyle = color;
    ctx.lineWidth = 2.4;
    ctx.beginPath();
    ctx.arc(32, 22, 7, 0, Math.PI * 2);
    ctx.stroke();
    ctx.beginPath();
    ctx.moveTo(25, 22);
    ctx.lineTo(39, 22);
    ctx.moveTo(32, 15);
    ctx.lineTo(32, 29);
    ctx.stroke();
}

function drawBuildingInner(ctx, color) {
    ctx.fillStyle = color;
    ctx.fillRect(24, 14, 16, 18);
    ctx.fillStyle = "#ffffff";
    ctx.fillRect(27, 17, 3, 3);
    ctx.fillRect(34, 17, 3, 3);
    ctx.fillRect(27, 22, 3, 3);
    ctx.fillRect(34, 22, 3, 3);
    ctx.fillRect(30, 27, 4, 5);
}

function createPinImageData(color, drawInner) {
    const size = 64;
    const canvas = document.createElement("canvas");
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext("2d");
    if (!ctx) return null;

    const pinPath = new Path2D(PIN_PATH);
    ctx.fillStyle = color;
    ctx.strokeStyle = "#ffffff";
    ctx.lineWidth = 3;
    ctx.fill(pinPath);
    ctx.stroke(pinPath);

    ctx.beginPath();
    ctx.arc(32, 22, 11, 0, Math.PI * 2);
    ctx.fillStyle = "#ffffff";
    ctx.fill();

    drawInner(ctx, color);
    return ctx.getImageData(0, 0, size, size);
}

const PIN_ICONS = [
    {
        id: "pin-site",
        color: PIN_COLORS.site,
        drawInner: drawSiteInner,
    },
    {
        id: "pin-manhole",
        color: PIN_COLORS.manhole,
        drawInner: drawManholeInner,
    },
    {
        id: "pin-building",
        color: PIN_COLORS.building,
        drawInner: drawBuildingInner,
    },
];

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

// ---- Details panel ----
function escapeHtml(value) {
    return String(value ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

function updateCableHighlight() {
    if (!map.getSource("src-cables")) return;
    const layerId = "cables-highlight";
    if (!map.getLayer(layerId)) return;

    if (!traceCableIds.length) {
        map.setFilter(layerId, ["==", ["get", "id"], ""]);
        return;
    }

    map.setFilter(layerId, [
        "in",
        ["get", "id"],
        ["literal", traceCableIds],
    ]);
}

function emptyFeatureCollection() {
    return { type: "FeatureCollection", features: [] };
}

function setTraceHighlight(highlight) {
    currentTraceHighlight = highlight;
    traceCableIds = (highlight?.cables || []).map((cableId) =>
        Number(cableId),
    );
    updateCableHighlight();

    const lineSource = map.getSource("trace-line");
    if (lineSource) {
        lineSource.setData(
            highlight?.segments_geojson || emptyFeatureCollection(),
        );
    }

    const pointSource = map.getSource("trace-points");
    if (pointSource) {
        pointSource.setData(
            highlight?.points_geojson || emptyFeatureCollection(),
        );
    }
}

function clearTrace() {
    traceNodeGeometry = {};
    setTraceHighlight(null);
    const traceEl = document.getElementById("trace");
    if (traceEl) {
        traceEl.innerHTML = "";
    }
}

function clearDetails() {
    clearTrace();
    if (detailsEl) {
        detailsEl.innerHTML =
            '<div class="small">Click a site, manhole, building, or cable to view details.</div>';
    }
}

function updateToolUi() {
    if (toolStatusEl) {
        const label = tool ? TOOL_LABELS[tool] || tool : "None";
        toolStatusEl.textContent = `Mode: ${label}`;
    }
    toolButtons.forEach((btn) => {
        const isActive = btn.getAttribute("data-tool") === tool;
        btn.classList.toggle("is-active", isActive);
    });
}

function setActiveSidebarTool(toolKey) {
    activeSidebarTool = toolKey;
    if (panelTitleEl) {
        panelTitleEl.textContent = SIDEBAR_TOOL_LABELS[toolKey] || "Tool";
    }

    sidebarButtons.forEach((btn) => {
        const isActive = btn.getAttribute("data-sidebar-tool") === toolKey;
        btn.classList.toggle("sidebar__btn--active", isActive);
        btn.setAttribute("aria-pressed", isActive ? "true" : "false");
    });

    panelViews.forEach((view) => {
        const isActive = view.getAttribute("data-panel") === toolKey;
        view.classList.toggle("is-active", isActive);
    });

    if (panelCreateView) {
        const showCreate = toolKey === "edit" || toolKey === "connect";
        panelCreateView.classList.toggle("is-active", showCreate);
    }

    if (toolKey === "connect") {
        setTool("cable");
        return;
    }

    if (toolKey === "edit" || toolKey === "info") {
        setTool(null);
        return;
    }

    setTool(null);
}

function setLayerVisibility(groupKey, isVisible) {
    layerVisibility[groupKey] = isVisible;
    const layers = LAYER_GROUPS[groupKey] || [];
    layers.forEach((layerId) => {
        if (map.getLayer(layerId)) {
            map.setLayoutProperty(
                layerId,
                "visibility",
                isVisible ? "visible" : "none",
            );
        }
    });
}

function applyLayerVisibility() {
    Object.keys(layerVisibility).forEach((key) => {
        setLayerVisibility(key, layerVisibility[key]);
    });
}

function updateBasemapToggleLabel() {
    if (!basemapToggleBtn) return;
    basemapToggleBtn.textContent = isSatellite ? "Streets" : "Satellite";
}

function setBasemap(nextSatellite) {
    isSatellite = !!nextSatellite;
    updateBasemapToggleLabel();
    map.setStyle(isSatellite ? satelliteStyle() : streetsStyle());
    map.once("style.load", async () => {
        await loadFeatures();
        await ensureLayers();
        applyLayerVisibility();
        setTraceHighlight(currentTraceHighlight);
    });
}

function initSidebar() {
    sidebarButtons.forEach((btn) => {
        const toolKey = btn.getAttribute("data-sidebar-tool");
        const action = btn.getAttribute("data-action");
        btn.onclick = () => {
            if (action === "zoom-in") {
                map.zoomIn();
                return;
            }
            if (action === "zoom-out") {
                map.zoomOut();
                return;
            }
            if (toolKey) {
                setActiveSidebarTool(toolKey);
            }
        };
    });

    if (basemapToggleBtn) {
        basemapToggleBtn.onclick = () => {
            setBasemap(!isSatellite);
        };
        updateBasemapToggleLabel();
    }

    Object.entries(layerToggles).forEach(([key, input]) => {
        if (!input) return;
        input.checked = layerVisibility[key];
        input.onchange = () => {
            setLayerVisibility(key, input.checked);
        };
    });

    setActiveSidebarTool(activeSidebarTool);
}

function renderTraceResult(trace) {
    const traceEl = document.getElementById("trace");
    if (!traceEl) return;

    const nodes = trace?.nodes || trace?.path || [];
    if (!nodes.length) {
        traceEl.innerHTML = '<div class="small">No trace found.</div>';
        return;
    }

    traceNodeGeometry = {};
    const items = nodes
        .map((node) => {
            const props = node.props || {};
            const label = props.label || node.label || `${node.type} #${node.id}`;
            const key = `${node.type}:${node.id}`;
            if (props.geometry) {
                traceNodeGeometry[key] = props.geometry;
            }
            return `<li class="trace-item"><button class="trace-link" data-trace-node="${key}">${escapeHtml(label)}</button></li>`;
        })
        .join("");

    traceEl.innerHTML = `
      <h4 class="section-title">Trace from selected node</h4>
      <ol class="trace-list">${items}</ol>
    `;

    const nodeButtons = traceEl.querySelectorAll("[data-trace-node]");
    nodeButtons.forEach((btn) => {
        btn.onclick = () => {
            const key = btn.getAttribute("data-trace-node");
            focusTraceNode(key);
        };
    });
}

function focusTraceNode(key) {
    const geometry = traceNodeGeometry[key];
    if (!geometry) return;

    if (geometry.type === "Point" && geometry.coordinates) {
        map.flyTo({ center: geometry.coordinates, zoom: 16 });
        return;
    }

    if (geometry.type === "LineString" && geometry.coordinates) {
        const bounds = geometry.coordinates.reduce(
            (b, coord) => b.extend(coord),
            new maplibregl.LngLatBounds(
                geometry.coordinates[0],
                geometry.coordinates[0],
            ),
        );
        map.fitBounds(bounds, { padding: 40 });
        return;
    }

    if (geometry.type === "MultiLineString" && geometry.coordinates) {
        let bounds = null;
        geometry.coordinates.forEach((line) => {
            line.forEach((coord) => {
                if (!bounds) {
                    bounds = new maplibregl.LngLatBounds(coord, coord);
                } else {
                    bounds.extend(coord);
                }
            });
        });
        if (bounds) {
            map.fitBounds(bounds, { padding: 40 });
        }
    }
}

async function runTrace(type, id) {
    const trace = await api(`/api/trace?type=${type}&id=${id}`);
    setTraceHighlight(trace.highlight);
    renderTraceResult(trace);
}

function bindTraceHandlers(container) {
    const nodes = container.querySelectorAll(
        "[data-trace-type][data-trace-id]",
    );
    nodes.forEach((node) => {
        node.onclick = () => {
            const type = node.getAttribute("data-trace-type");
            const id = Number(node.getAttribute("data-trace-id"));
            runTrace(type, id);
        };
    });
}

function renderOdfView(odf) {
    const viewEl = document.getElementById("odf-view");
    if (!viewEl) return;
    if (!odf) {
        viewEl.innerHTML = "";
        return;
    }

    const trays = odf.trays || [];
    const traysHtml = trays.length
        ? trays
              .map((tray) => {
                  const ports = tray.ports || [];
                  const portsHtml = ports.length
                      ? ports
                            .map((port) => {
                                const status =
                                    port.status === "used" ||
                                    port.status === "reserved"
                                        ? port.status
                                        : "free";
                                return `<div class="odf-port ${status} traceable" title="${escapeHtml(status)}" data-trace-type="ODF_PORT" data-trace-id="${port.id}">${port.port_no}</div>`;
                            })
                            .join("")
                      : '<div class="small">No ports yet.</div>';

                  return `
            <div class="odf-tray">
              <div class="odf-tray-title">Tray ${tray.tray_no}</div>
              ${
                  ports.length
                      ? `<div class="odf-grid">${portsHtml}</div>`
                      : portsHtml
              }
            </div>
          `;
              })
              .join("")
        : '<div class="small">No trays yet.</div>';

    viewEl.innerHTML = `
      <h4 class="section-title">${escapeHtml(odf.name)}</h4>
      ${odf.location_note ? `<div class="small">${escapeHtml(odf.location_note)}</div>` : ""}
      ${traysHtml}
    `;
    bindTraceHandlers(viewEl);
}

function renderSplitterPorts(splitter) {
    const ports = splitter.ports || [];
    const outputPorts = ports.filter((port) => port.port_no > 0);
    if (!outputPorts.length) {
        return '<div class="small">No ports yet.</div>';
    }
    const portsHtml = outputPorts
        .map((port) => {
            const status =
                port.status === "used" || port.status === "reserved"
                    ? port.status
                    : "free";
            return `<div class="odf-port ${status} traceable" title="${escapeHtml(status)}" data-trace-type="SPLITTER_PORT" data-trace-id="${port.id}">${port.port_no}</div>`;
        })
        .join("");

    return `<div class="odf-grid">${portsHtml}</div>`;
}

function renderSiteDetails(site) {
    clearTrace();
    const odfs = site.odfs || [];
    const odfItems = odfs.length
        ? odfs
              .map((odf) => {
                  const trays = odf.trays || [];
                  const trayCount = trays.length;
                  const portCount = trays.reduce(
                      (sum, tray) => sum + (tray.ports || []).length,
                      0,
                  );
                  const note = odf.location_note
                      ? `<div class="small">${escapeHtml(odf.location_note)}</div>`
                      : "";
                  return `
          <div class="odf-item">
            <div>
              <div><b>${escapeHtml(odf.name)}</b></div>
              ${note}
              <div class="small">Trays: ${trayCount} | Ports: ${portCount}</div>
            </div>
            <div class="row">
              <button class="btn btn-inline" data-odf-id="${odf.id}">View</button>
              <button class="btn btn-inline" data-odf-delete="${odf.id}">Delete</button>
            </div>
          </div>
        `;
              })
              .join("")
        : '<div class="small">No ODFs yet.</div>';

    detailsEl.innerHTML = `
      <h3>Site</h3>
      <div><b>${escapeHtml(site.name)}</b></div>
      <div class="odf-meta">
        <div>ID: ${site.id}</div>
        <div>Type: ${escapeHtml(site.type)}</div>
      </div>
      <button class="btn" id="odf-add-btn">Add ODF</button>
      <button class="btn btn-ghost" id="site-delete-btn">Delete Site</button>
      <div id="odf-form" style="display:none;">
        <h4 class="section-title">New ODF</h4>
        <input id="odf-name" placeholder="ODF name" value="ODF-${Date.now()}" />
        <input id="odf-location" placeholder="Location note (optional)" />
        <div class="row">
          <input id="odf-trays" type="number" min="1" value="1" placeholder="Trays" />
          <input id="odf-ports" type="number" min="1" value="12" placeholder="Ports/Tray" />
        </div>
        <button class="btn" id="odf-save">Save ODF</button>
      </div>
      <h4 class="section-title">ODFs</h4>
      <div id="odf-list">${odfItems}</div>
      <div id="odf-view"></div>
      <div id="trace"></div>
    `;

    const addBtn = document.getElementById("odf-add-btn");
    const form = document.getElementById("odf-form");
    if (addBtn && form) {
        addBtn.onclick = () => {
            form.style.display =
                form.style.display === "none" ? "block" : "none";
        };
    }

    const deleteBtn = document.getElementById("site-delete-btn");
    if (deleteBtn) {
        deleteBtn.onclick = async () => {
            if (!confirm("Delete this site and its ODFs?")) {
                return;
            }
            await api(`/api/sites/${site.id}`, "DELETE");
            await loadFeatures();
            await ensureLayers();
            clearDetails();
        };
    }

    const saveBtn = document.getElementById("odf-save");
    if (saveBtn) {
        saveBtn.onclick = async () => {
            const name = document.getElementById("odf-name").value || "ODF";
            const location = document.getElementById("odf-location").value;
            const traysCount = parseInt(
                document.getElementById("odf-trays").value || "1",
                10,
            );
            const portsPerTray = parseInt(
                document.getElementById("odf-ports").value || "12",
                10,
            );

            await api(`/api/sites/${site.id}/odfs`, "POST", {
                name,
                location_note: location || null,
                trays_count: traysCount,
                ports_per_tray: portsPerTray,
            });

            await loadSiteDetails(site.id);
        };
    }

    const odfButtons = detailsEl.querySelectorAll("[data-odf-id]");
    odfButtons.forEach((btn) => {
        btn.onclick = () => {
            const odfId = Number(btn.getAttribute("data-odf-id"));
            const odf = odfs.find((item) => item.id === odfId);
            renderOdfView(odf);
        };
    });

    const odfDeleteButtons = detailsEl.querySelectorAll("[data-odf-delete]");
    odfDeleteButtons.forEach((btn) => {
        btn.onclick = async () => {
            const odfId = Number(btn.getAttribute("data-odf-delete"));
            if (!confirm("Delete this ODF and its trays/ports?")) {
                return;
            }
            await api(`/api/odfs/${odfId}`, "DELETE");
            await loadSiteDetails(site.id);
        };
    });
}

function renderManholeDetails(manhole) {
    clearTrace();
    const closures = manhole.closures || [];
    const closuresHtml = closures.length
        ? closures
              .map((closure) => {
                  const splitters = closure.splitters || [];
                  const splittersHtml = splitters.length
                      ? splitters
                            .map((splitter) => {
                                return `
              <div class="splitter-item">
                <div class="splitter-title">Splitter ${escapeHtml(splitter.ratio)} | In: ${escapeHtml(splitter.in_port_label)}</div>
                <div class="closure-actions">
                  <button class="btn btn-inline" data-splitter-delete="${splitter.id}">Delete Splitter</button>
                </div>
                ${renderSplitterPorts(splitter)}
              </div>
            `;
                            })
                            .join("")
                      : '<div class="small">No splitters yet.</div>';

                  return `
          <div class="closure-item">
            <div><b>${escapeHtml(closure.name)}</b></div>
            <div class="small">ID: ${closure.id} | Splitters: ${splitters.length}</div>
            <div class="closure-actions">
              <button class="btn btn-inline" data-closure-id="${closure.id}" data-ratio="1:8">Add 1:8</button>
              <button class="btn btn-inline" data-closure-id="${closure.id}" data-ratio="1:16">Add 1:16</button>
              <button class="btn btn-inline" data-closure-id="${closure.id}" data-ratio="1:32">Add 1:32</button>
              <button class="btn btn-inline" data-closure-delete="${closure.id}">Delete Closure</button>
            </div>
            ${splittersHtml}
          </div>
        `;
              })
              .join("")
        : '<div class="small">No closures yet.</div>';

    const manholeName = manhole.name || `Manhole-${manhole.id}`;
    detailsEl.innerHTML = `
      <h3>Manhole</h3>
      <div><b>${escapeHtml(manholeName)}</b></div>
      <div class="odf-meta">
        <div>ID: ${manhole.id}</div>
      </div>
      <button class="btn" id="closure-add-btn">Add Closure</button>
      <button class="btn btn-ghost" id="manhole-delete-btn">Delete Manhole</button>
      <div id="closure-form" style="display:none;">
        <h4 class="section-title">New Closure</h4>
        <input id="closure-name" placeholder="Closure name" value="Closure-${Date.now()}" />
        <button class="btn" id="closure-save">Save Closure</button>
      </div>
      <h4 class="section-title">Closures</h4>
      <div id="closure-list">${closuresHtml}</div>
      <div id="trace"></div>
    `;

    const addBtn = document.getElementById("closure-add-btn");
    const form = document.getElementById("closure-form");
    if (addBtn && form) {
        addBtn.onclick = () => {
            form.style.display =
                form.style.display === "none" ? "block" : "none";
        };
    }

    const deleteBtn = document.getElementById("manhole-delete-btn");
    if (deleteBtn) {
        deleteBtn.onclick = async () => {
            if (!confirm("Delete this manhole and its closures?")) {
                return;
            }
            await api(`/api/manholes/${manhole.id}`, "DELETE");
            await loadFeatures();
            await ensureLayers();
            clearDetails();
        };
    }

    const saveBtn = document.getElementById("closure-save");
    if (saveBtn) {
        saveBtn.onclick = async () => {
            const name =
                document.getElementById("closure-name").value || "Closure";
            await api(`/api/manholes/${manhole.id}/closures`, "POST", {
                name,
            });
            await loadManholeDetails(manhole.id);
        };
    }

    const splitterButtons = detailsEl.querySelectorAll(
        "[data-closure-id][data-ratio]",
    );
    splitterButtons.forEach((btn) => {
        btn.onclick = async () => {
            const closureId = Number(btn.getAttribute("data-closure-id"));
            const ratio = btn.getAttribute("data-ratio");
            await api(`/api/closures/${closureId}/splitters`, "POST", {
                ratio,
                in_port_label: "IN",
            });
            await loadManholeDetails(manhole.id);
        };
    });

    const closureDeleteButtons = detailsEl.querySelectorAll(
        "[data-closure-delete]",
    );
    closureDeleteButtons.forEach((btn) => {
        btn.onclick = async () => {
            const closureId = Number(btn.getAttribute("data-closure-delete"));
            if (!confirm("Delete this closure and its splitters?")) {
                return;
            }
            await api(`/api/closures/${closureId}`, "DELETE");
            await loadManholeDetails(manhole.id);
        };
    });

    const splitterDeleteButtons = detailsEl.querySelectorAll(
        "[data-splitter-delete]",
    );
    splitterDeleteButtons.forEach((btn) => {
        btn.onclick = async () => {
            const splitterId = Number(btn.getAttribute("data-splitter-delete"));
            if (!confirm("Delete this splitter and its ports?")) {
                return;
            }
            await api(`/api/splitters/${splitterId}`, "DELETE");
            await loadManholeDetails(manhole.id);
        };
    });

    bindTraceHandlers(detailsEl);
}

function renderBuildingDetails(building) {
    clearTrace();
    const name = building.name || `Building-${building.id}`;
    detailsEl.innerHTML = `
      <h3>Building</h3>
      <div><b>${escapeHtml(name)}</b></div>
      <div class="odf-meta">
        <div>ID: ${building.id}</div>
        <div>Customers: ${building.customers_count ?? "-"}</div>
      </div>
      <button class="btn" id="building-trace">Trace from Building</button>
      <button class="btn btn-ghost" id="building-delete-btn">Delete Building</button>
      <div id="trace"></div>
    `;

    const traceBtn = document.getElementById("building-trace");
    if (traceBtn) {
        traceBtn.onclick = () => {
            runTrace("BUILDING", building.id);
        };
    }

    const deleteBtn = document.getElementById("building-delete-btn");
    if (deleteBtn) {
        deleteBtn.onclick = async () => {
            if (!confirm("Delete this building?")) {
                return;
            }
            await api(`/api/buildings/${building.id}`, "DELETE");
            await loadFeatures();
            await ensureLayers();
            clearDetails();
        };
    }
}

function renderCableDetails(cable) {
    clearTrace();
    if (!cable) {
        detailsEl.innerHTML =
            '<div class="small">Click a site, manhole, building, or cable to view details.</div>';
        return;
    }

    const fibers = cable.fibers || [];
    const fiberOptions = fibers.length
        ? fibers
              .map((fiber) => {
                  const color = fiber.color ? ` (${fiber.color})` : "";
                  return `<option value="${fiber.id}">Fiber ${fiber.fiber_no}${color}</option>`;
              })
              .join("")
        : "";

    detailsEl.innerHTML = `
      <h3>Cable</h3>
      <div><b>${escapeHtml(cable.name || `Cable-${cable.id}`)}</b></div>
      <div class="odf-meta">
        <div>ID: ${cable.id}</div>
        <div>Fibers: ${cable.fiber_count ?? "-"}</div>
        <div>Tubes: ${cable.tube_count ?? "-"}</div>
      </div>
      <button class="btn btn-ghost" id="cable-delete-btn">Delete Cable</button>
      <div class="section-title">Trace fiber</div>
      ${
          fibers.length
              ? `<select id="fiber-select">${fiberOptions}</select>
                 <button class="btn" id="fiber-trace-btn">Trace Selected Fiber</button>`
              : '<div class="small">No fibers found for this cable.</div>'
      }
      <div id="trace"></div>
    `;

    if (fibers.length) {
        const traceBtn = document.getElementById("fiber-trace-btn");
        if (traceBtn) {
            traceBtn.onclick = () => {
                const select = document.getElementById("fiber-select");
                const fiberId = select ? Number(select.value) : null;
                if (fiberId) {
                    runTrace("FIBER", fiberId);
                }
            };
        }
    }

    const deleteBtn = document.getElementById("cable-delete-btn");
    if (deleteBtn) {
        deleteBtn.onclick = async () => {
            if (!confirm("Delete this cable and its fibers?")) {
                return;
            }
            await api(`/api/cables/${cable.id}`, "DELETE");
            await loadFeatures();
            await ensureLayers();
            clearDetails();
        };
    }
}

async function loadCableDetails(cableId) {
    const cable = await api(`/api/cables/${cableId}`);
    renderCableDetails(cable);
    await runTrace("CABLE", cable.id);
}

async function loadSiteDetails(siteId) {
    const site = await api(`/api/sites/${siteId}`);
    renderSiteDetails(site);
    await runTrace("SITE", site.id);
}

async function loadBuildingDetails(buildingId) {
    const building = await api(`/api/buildings/${buildingId}`);
    renderBuildingDetails(building);
    await runTrace("BUILDING", building.id);
}

async function loadManholeDetails(manholeId) {
    const manhole = await api(`/api/manholes/${manholeId}`);
    renderManholeDetails(manhole);
    await runTrace("MANHOLE", manhole.id);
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

    updateCableHighlight();
}

async function ensureIcons() {
    PIN_ICONS.forEach(({ id, color, drawInner }) => {
        if (map.hasImage(id)) return;
        const imageData = createPinImageData(color, drawInner);
        if (!imageData || map.hasImage(id)) return;
        map.addImage(id, imageData, { pixelRatio: 2 });
    });
}

async function ensureLayers() {
    await ensureIcons();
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

    if (map.getSource("src-cables") && !map.getLayer("cables-highlight")) {
        map.addLayer({
            id: "cables-highlight",
            type: "line",
            source: "src-cables",
            paint: {
                "line-width": 6,
                "line-color": "#f97316",
            },
            filter: ["==", ["get", "id"], ""],
        });
    }

    const addSymbol = (id, src, iconId) => {
        if (map.getSource(src) && !map.getLayer(id)) {
            map.addLayer({
                id,
                type: "symbol",
                source: src,
                layout: {
                    "icon-image": iconId,
                    "icon-size": 1,
                    "icon-anchor": "bottom",
                    "icon-allow-overlap": true,
                    "icon-ignore-placement": true,
                },
            });
        }
    };

    addSymbol("sites", "src-sites", "pin-site");
    addSymbol("manholes", "src-manholes", "pin-manhole");
    addSymbol("buildings", "src-buildings", "pin-building");

    if (!map.getSource("trace-line")) {
        map.addSource("trace-line", {
            type: "geojson",
            data: emptyFeatureCollection(),
        });
    }
    if (!map.getLayer("trace-line")) {
        map.addLayer({
            id: "trace-line",
            type: "line",
            source: "trace-line",
            paint: {
                "line-width": 5,
                "line-color": "#f97316",
            },
        });
    }

    if (!map.getSource("trace-points")) {
        map.addSource("trace-points", {
            type: "geojson",
            data: emptyFeatureCollection(),
        });
    }
    if (!map.getLayer("trace-points")) {
        map.addLayer({
            id: "trace-points",
            type: "circle",
            source: "trace-points",
            paint: {
                "circle-radius": 6,
                "circle-color": "#f97316",
                "circle-stroke-width": 2,
                "circle-stroke-color": "#ffffff",
            },
        });
    }

    updateCableHighlight();
}

// ---- Tool handling ----
function setTool(t) {
    tool = t;
    cableRoute = [];
    cableStart = null;
    cableEnd = null;
    if (!tool) {
        formEl.innerHTML =
            '<div class="small">Select a tool to start adding assets.</div>';
    } else {
        const label = TOOL_LABELS[tool] || tool;
        const hint =
            tool === "cable"
                ? "Click start, click route points, then click end."
                : "Click on the map to place it.";
        formEl.innerHTML = `<div class="small">Selected tool: <b>${label}</b></div><div class="small">${hint}</div>`;
    }

    if (tool) {
        clearDetails();
    }

    updateToolUi();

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

initSidebar();

function renderForm(html) {
    formEl.innerHTML = html;
}

function assetCreateForm(kind, lngLat) {
    if (kind === "site") {
        renderForm(`
      <h4>Add Site</h4>
      <input id="name" placeholder="Site name" />
      <button class="btn" id="save">Save</button>
    `);
        document.getElementById("save").onclick = async () => {
            await api("/api/sites", "POST", {
                name: document.getElementById("name").value || "New Site",
                type: "SITE",
                lng: lngLat.lng,
                lat: lngLat.lat,
            });

            await loadFeatures();
            await ensureLayers();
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
            await ensureLayers();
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
            await ensureLayers();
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
            const fiberCount = parseInt(
                document.getElementById("fib").value,
                10,
            );
            const tubeCount = parseInt(
                document.getElementById("tubes").value,
                10,
            );
            if (
                !Number.isFinite(fiberCount) ||
                fiberCount < 1 ||
                !Number.isFinite(tubeCount) ||
                tubeCount < 1
            ) {
                alert("Fiber count and tube count must be greater than 0.");
                return;
            }
            await api("/api/cables", "POST", {
                name: document.getElementById("name").value,
                fiber_count: fiberCount,
                tube_count: tubeCount,
                a: { type: cableStart.kind.toUpperCase(), id: cableStart.id },
                b: { type: cableEnd.kind.toUpperCase(), id: cableEnd.id },
                route: cableRoute,
            });

            map.getSource("tmp-route").setData({
                type: "FeatureCollection",
                features: [],
            });
            await loadFeatures();
            await ensureLayers();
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

function pickSiteFromClick(e) {
    const features = map.queryRenderedFeatures(e.point, { layers: ["sites"] });
    if (!features.length) return null;
    const f = features[0];
    return { id: Number(f.properties.id) };
}

function pickManholeFromClick(e) {
    const features = map.queryRenderedFeatures(e.point, { layers: ["manholes"] });
    if (!features.length) return null;
    const f = features[0];
    return { id: Number(f.properties.id) };
}

function pickBuildingFromClick(e) {
    const features = map.queryRenderedFeatures(e.point, { layers: ["buildings"] });
    if (!features.length) return null;
    const f = features[0];
    return { id: Number(f.properties.id) };
}

function pickCableFromClick(e) {
    const features = map.queryRenderedFeatures(e.point, { layers: ["cables"] });
    if (!features.length) return null;
    const f = features[0];
    return { id: Number(f.properties.id) };
}

map.on("click", (e) => {
    if (!tool) {
        if (activeSidebarTool !== "info") {
            return;
        }
        const site = pickSiteFromClick(e);
        if (site) {
            loadSiteDetails(site.id);
        } else {
            const manhole = pickManholeFromClick(e);
            if (manhole) {
                loadManholeDetails(manhole.id);
            } else {
                const building = pickBuildingFromClick(e);
                if (building) {
                    loadBuildingDetails(building.id);
                } else {
                    const cable = pickCableFromClick(e);
                    if (cable) {
                        loadCableDetails(cable.id);
                    } else {
                        clearDetails();
                    }
                }
            }
        }
        return;
    }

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
    await ensureLayers();
    applyLayerVisibility();
    setTool(null);
    clearDetails();
});
