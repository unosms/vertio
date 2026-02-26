import { renderTraceSteps } from "./traceView.js";

function toPositiveInt(value) {
    const parsed = Number.parseInt(String(value ?? "").trim(), 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

function normalizeLegacyType(value) {
    const normalized = String(value || "").trim().toUpperCase();
    if (normalized === "TOWER" || normalized === "MANHOLE" || normalized === "BUILDING") {
        return normalized;
    }
    return null;
}

function escapeWith(escapeHtml, value) {
    if (typeof escapeHtml === "function") {
        return escapeHtml(value);
    }
    return String(value ?? "");
}

function endpointValue(type, id) {
    const endpointType = String(type || "").trim().toUpperCase();
    const endpointId = toPositiveInt(id);
    if (!endpointType || !endpointId) {
        return "";
    }
    return `${endpointType}:${endpointId}`;
}

function parseEndpointValue(value) {
    const text = String(value || "").trim();
    if (!text.includes(":")) {
        return null;
    }
    const [typeRaw, idRaw] = text.split(":");
    const type = String(typeRaw || "").trim().toUpperCase();
    const id = toPositiveInt(idRaw);
    if (!id || (type !== "FIBER" && type !== "PORT")) {
        return null;
    }
    if (type === "PORT") {
        return {
            endpoint_type: "PORT",
            endpoint_id: id,
            endpoint_ref_type: "PORT",
        };
    }
    return {
        endpoint_type: "FIBER",
        endpoint_id: id,
        endpoint_ref_type: null,
    };
}

function formatFiberLabel(fiber) {
    const cable = String(fiber?.cable_name || "").trim() || `CBL-${fiber?.cable_id || "?"}`;
    const tube = Number(fiber?.tube_index);
    const core = Number(fiber?.core_index);
    const color = String(fiber?.color_code || "").trim();
    const status = String(fiber?.status || "").trim().toUpperCase();
    const tubeText = Number.isFinite(tube) && tube > 0 ? `T${tube}` : "T-";
    const coreText = Number.isFinite(core) && core > 0 ? `C${core}` : "C-";
    const colorText = color ? ` [${color}]` : "";
    return `${cable} / ${tubeText} / ${coreText}${colorText} (${status || "AVAILABLE"})`;
}

function formatPortLabel(port, box) {
    const boxName = String(box?.name || "").trim() || `Box #${box?.id || "?"}`;
    const device = String(port?.device_type || "PORT").trim().toUpperCase();
    const role = String(port?.role || "BIDIR").trim().toUpperCase();
    const index = Number(port?.index);
    const indexText = Number.isFinite(index) ? `#${index}` : "#-";
    return `${boxName} / ${device} ${indexText} (${role})`;
}

function buildEndpointOptions(fibersPayload, boxesPayload) {
    const options = [];
    const fibers = Array.isArray(fibersPayload?.fibers) ? fibersPayload.fibers : [];
    fibers.forEach((fiber) => {
        const id = toPositiveInt(fiber?.fiber_id);
        if (!id) return;
        options.push({
            value: endpointValue("FIBER", id),
            label: formatFiberLabel(fiber),
            endpoint_type: "FIBER",
            endpoint_id: id,
            endpoint_ref_type: null,
        });
    });

    const boxes = Array.isArray(boxesPayload?.boxes) ? boxesPayload.boxes : [];
    boxes.forEach((box) => {
        const ports = Array.isArray(box?.ports) ? box.ports : [];
        ports.forEach((port) => {
            const id = toPositiveInt(port?.id);
            if (!id) return;
            options.push({
                value: endpointValue("PORT", id),
                label: formatPortLabel(port, box),
                endpoint_type: "PORT",
                endpoint_id: id,
                endpoint_ref_type: "PORT",
            });
        });
    });

    return options;
}

function formatConnectionEndpoint(connection, side) {
    const type = String(connection?.[`${side}_endpoint_type`] || "")
        .trim()
        .toUpperCase();
    const id = Number(connection?.[`${side}_endpoint_id`]);
    if (!type || !Number.isFinite(id) || id <= 0) {
        return "Unknown";
    }
    return `${type} #${id}`;
}

function renderConnectionsList(connections = [], escapeHtml) {
    if (!connections.length) {
        return '<div class="small">No connections found in this node.</div>';
    }
    return connections
        .map((connection) => {
            const from = formatConnectionEndpoint(connection, "from");
            const to = formatConnectionEndpoint(connection, "to");
            const type = String(connection?.connection_type || "")
                .trim()
                .toUpperCase();
            const notes = String(connection?.notes || "").trim();
            const notesHtml = notes
                ? `<div class="small">${escapeWith(escapeHtml, notes)}</div>`
                : "";
            return `
              <div class="connectivity-conn-row">
                <div class="connectivity-conn-row__line">
                  <span>${escapeWith(escapeHtml, from)}</span>
                  <span class="chip chip--muted">${escapeWith(escapeHtml, type || "PATCH")}</span>
                  <span>${escapeWith(escapeHtml, to)}</span>
                </div>
                ${notesHtml}
              </div>
            `;
        })
        .join("");
}

function renderAvailableFibers(fibers = [], escapeHtml) {
    const rows = fibers.filter((fiber) =>
        ["AVAILABLE", "AT_BOX"].includes(String(fiber?.status || "").trim().toUpperCase()),
    );
    if (!rows.length) {
        return '<div class="small">No available fibers at this node.</div>';
    }
    return rows
        .map((fiber) => {
            const label = formatFiberLabel(fiber);
            return `<div class="connectivity-fiber-row">${escapeWith(
                escapeHtml,
                label,
            )}</div>`;
        })
        .join("");
}

function renderSplitters(boxes = [], escapeHtml) {
    const rows = [];
    boxes.forEach((box) => {
        const splitters = Array.isArray(box?.splitters) ? box.splitters : [];
        splitters.forEach((splitter) => {
            const outputs = Array.isArray(splitter?.ports)
                ? splitter.ports.filter((p) => Number(p?.port_no) > 0).length
                : 0;
            rows.push(`
              <div class="connectivity-splitter-row">
                <div><strong>${escapeWith(escapeHtml, box?.name || `Box #${box?.id}`)}</strong></div>
                <div class="small">Splitter #${escapeWith(escapeHtml, splitter?.id)} | Ratio ${escapeWith(
                    escapeHtml,
                    splitter?.ratio || "1:8",
                )} | Outputs ${outputs}</div>
              </div>
            `);
        });
    });
    if (!rows.length) {
        return '<div class="small">No splitters found at this node.</div>';
    }
    return rows.join("");
}

function renderOptions(options, selectedValue, escapeHtml) {
    return options
        .map((option) => {
            const value = String(option?.value || "");
            const selected = value === selectedValue ? " selected" : "";
            return `<option value="${escapeWith(escapeHtml, value)}"${selected}>${escapeWith(
                escapeHtml,
                option?.label || value,
            )}</option>`;
        })
        .join("");
}

function renderPanelMarkup(ctx) {
    const escapeHtml = ctx.escapeHtml;
    const node = ctx.node || null;
    const fibersPayload = ctx.fibersPayload || { fibers: [] };
    const boxesPayload = ctx.boxesPayload || { boxes: [] };
    const connectivityPayload = ctx.connectivityPayload || { connections: [] };
    const tracePayload = ctx.tracePayload || null;
    const loading = ctx.loading === true;
    const error = String(ctx.error || "").trim();
    const endpointOptions = ctx.endpointOptions || [];
    const boxes = Array.isArray(boxesPayload?.boxes) ? boxesPayload.boxes : [];

    const boxOptions = boxes.map((box) => ({
        value: String(box?.id || ""),
        label: box?.name || `Box #${box?.id || "?"}`,
    }));

    const firstEndpointValue = endpointOptions[0]?.value || "";
    const secondEndpointValue = endpointOptions[1]?.value || firstEndpointValue;
    const traceEndpointValue = endpointOptions[0]?.value || "";
    const firstBoxValue = boxOptions[0]?.value || "";

    const title = node
        ? `${node.type || node.legacy_type || "Node"} Connectivity`
        : "Connectivity";
    const loadingHtml = loading ? '<div class="small">Loading connectivity data...</div>' : "";
    const errorHtml = error ? `<div class="small">${escapeWith(escapeHtml, error)}</div>` : "";
    const traceHtml = tracePayload
        ? renderTraceSteps(tracePayload, { escapeHtml })
        : '<div class="small">Pick an endpoint and run trace.</div>';

    return `
      <section class="connectivity-panel" data-connectivity-panel>
        <div class="connectivity-panel__head">
          <div class="section-title">${escapeWith(escapeHtml, title)}</div>
          <div class="small">Explicit endpoint-level splicing, split, and trace for this node.</div>
        </div>
        ${loadingHtml}
        ${errorHtml}
        <div class="connectivity-tabs">
          <button type="button" class="btn btn-ghost is-active" data-connectivity-tab="available">Available</button>
          <button type="button" class="btn btn-ghost" data-connectivity-tab="spliced">Spliced</button>
          <button type="button" class="btn btn-ghost" data-connectivity-tab="splitters">Splitters</button>
          <button type="button" class="btn btn-ghost" data-connectivity-tab="trace">Trace</button>
        </div>
        <div class="connectivity-tab-body is-active" data-connectivity-tab-body="available">
          <div class="connectivity-grid">
            <div>
              <h5 class="section-title">Available Fibers</h5>
              <div class="connectivity-fiber-list">${renderAvailableFibers(
                  fibersPayload?.fibers || [],
                  escapeHtml,
              )}</div>
            </div>
            <div>
              <h5 class="section-title">Connect Endpoints</h5>
              <form data-connectivity-connect-form>
                <label class="form-label">Box</label>
                <select name="box_id" required>${renderOptions(
                    boxOptions,
                    firstBoxValue,
                    escapeHtml,
                )}</select>
                <label class="form-label">Left endpoint</label>
                <select name="from_endpoint" required>${renderOptions(
                    endpointOptions,
                    firstEndpointValue,
                    escapeHtml,
                )}</select>
                <label class="form-label">Right endpoint</label>
                <select name="to_endpoint" required>${renderOptions(
                    endpointOptions,
                    secondEndpointValue,
                    escapeHtml,
                )}</select>
                <label class="form-label">Connection type</label>
                <select name="connection_type" required>
                  <option value="SPLICE">SPLICE</option>
                  <option value="PATCH">PATCH</option>
                  <option value="SPLIT">SPLIT</option>
                </select>
                <label class="form-label">Notes</label>
                <input type="text" name="notes" maxlength="2000" />
                <div class="form-actions">
                  <button class="btn" type="submit">Splice / Connect</button>
                </div>
              </form>
            </div>
          </div>
        </div>
        <div class="connectivity-tab-body" data-connectivity-tab-body="spliced">
          <h5 class="section-title">Connections</h5>
          <div class="connectivity-conn-list">${renderConnectionsList(
              connectivityPayload?.connections || [],
              escapeHtml,
          )}</div>
        </div>
        <div class="connectivity-tab-body" data-connectivity-tab-body="splitters">
          <div class="connectivity-grid">
            <div>
              <h5 class="section-title">Installed Splitters</h5>
              <div class="connectivity-splitter-list">${renderSplitters(
                  boxes,
                  escapeHtml,
              )}</div>
            </div>
            <div>
              <h5 class="section-title">Add Splitter</h5>
              <form data-connectivity-splitter-form>
                <label class="form-label">Box</label>
                <select name="box_id" required>${renderOptions(
                    boxOptions,
                    firstBoxValue,
                    escapeHtml,
                )}</select>
                <label class="form-label">Ratio (1:N)</label>
                <input type="text" name="ratio" value="1:8" required />
                <label class="form-label">Input label</label>
                <input type="text" name="in_port_label" value="IN" />
                <div class="form-actions">
                  <button class="btn" type="submit">Create Splitter</button>
                </div>
              </form>
            </div>
          </div>
        </div>
        <div class="connectivity-tab-body" data-connectivity-tab-body="trace">
          <form data-connectivity-trace-form>
            <label class="form-label">Start endpoint</label>
            <select name="endpoint" required>${renderOptions(
                endpointOptions,
                traceEndpointValue,
                escapeHtml,
            )}</select>
            <label class="form-label">Direction</label>
            <select name="direction">
              <option value="DOWNSTREAM">DOWNSTREAM</option>
              <option value="UPSTREAM">UPSTREAM</option>
              <option value="BOTH">BOTH</option>
            </select>
            <div class="form-actions">
              <button class="btn" type="submit">Run Trace</button>
            </div>
          </form>
          <div data-connectivity-trace-results>${traceHtml}</div>
        </div>
      </section>
    `;
}

export function createConnectivityPanel(options = {}) {
    const connectivityApi = options.connectivityApi;
    const connectivityStore = options.connectivityStore;
    const escapeHtml = options.escapeHtml;
    const showAlert = options.showAlert;
    if (!connectivityApi || !connectivityStore) {
        throw new Error("createConnectivityPanel requires connectivityApi and connectivityStore.");
    }

    async function loadNodeBundle(node, force = false) {
        const nodeId = toPositiveInt(node?.id);
        if (!nodeId) {
            return {
                fibersPayload: { fibers: [] },
                boxesPayload: { boxes: [] },
                connectivityPayload: { connections: [] },
            };
        }

        const hasCache =
            connectivityStore.getNodeFibers(nodeId) &&
            connectivityStore.getNodeBoxes(nodeId) &&
            connectivityStore.getNodeConnectivity(nodeId);
        if (!force && hasCache) {
            return {
                fibersPayload: connectivityStore.getNodeFibers(nodeId),
                boxesPayload: connectivityStore.getNodeBoxes(nodeId),
                connectivityPayload: connectivityStore.getNodeConnectivity(nodeId),
            };
        }

        const requestSeq = connectivityStore.nextRequestSeq(nodeId);
        connectivityStore.setLoading(nodeId, true);
        connectivityStore.setError(nodeId, null);
        try {
            const [fibersPayload, boxesPayload, connectivityPayload] = await Promise.all([
                connectivityApi.getNodeFibers(nodeId),
                connectivityApi.getNodeBoxes(nodeId),
                connectivityApi.getNodeConnectivity(nodeId),
            ]);
            if (!connectivityStore.isLatestRequest(nodeId, requestSeq)) {
                return {
                    fibersPayload: connectivityStore.getNodeFibers(nodeId) || { fibers: [] },
                    boxesPayload: connectivityStore.getNodeBoxes(nodeId) || { boxes: [] },
                    connectivityPayload:
                        connectivityStore.getNodeConnectivity(nodeId) || { connections: [] },
                };
            }
            connectivityStore.setNodeFibers(nodeId, fibersPayload || { fibers: [] });
            connectivityStore.setNodeBoxes(nodeId, boxesPayload || { boxes: [] });
            connectivityStore.setNodeConnectivity(nodeId, connectivityPayload || { connections: [] });
            return { fibersPayload, boxesPayload, connectivityPayload };
        } catch (error) {
            connectivityStore.setError(nodeId, "Failed to load node connectivity.");
            return {
                fibersPayload: connectivityStore.getNodeFibers(nodeId) || { fibers: [] },
                boxesPayload: connectivityStore.getNodeBoxes(nodeId) || { boxes: [] },
                connectivityPayload: connectivityStore.getNodeConnectivity(nodeId) || {
                    connections: [],
                },
            };
        } finally {
            connectivityStore.setLoading(nodeId, false);
        }
    }

    async function resolveNode(legacyType, legacyId) {
        const type = normalizeLegacyType(legacyType);
        const id = toPositiveInt(legacyId);
        if (!type || !id) {
            return null;
        }
        const cached = connectivityStore.getNodeByLegacy(type, id);
        if (cached) {
            return cached;
        }
        const node = await connectivityApi.lookupNode(type, id);
        if (node) {
            connectivityStore.cacheNode(node);
        }
        return node || null;
    }

    function setActiveTab(container, tab) {
        const tabs = Array.from(container.querySelectorAll("[data-connectivity-tab]"));
        const bodies = Array.from(container.querySelectorAll("[data-connectivity-tab-body]"));
        tabs.forEach((btn) => {
            btn.classList.toggle("is-active", btn.getAttribute("data-connectivity-tab") === tab);
        });
        bodies.forEach((body) => {
            body.classList.toggle(
                "is-active",
                body.getAttribute("data-connectivity-tab-body") === tab,
            );
        });
    }

    async function renderInto(container, legacyType, legacyId, force = false) {
        if (!(container instanceof HTMLElement)) {
            return;
        }
        const node = await resolveNode(legacyType, legacyId);
        if (!node) {
            container.innerHTML = '<div class="small">Node lookup failed for connectivity panel.</div>';
            return;
        }

        connectivityStore.cacheNode(node);
        connectivityStore.setActiveNode(node);
        const nodeId = toPositiveInt(node?.id);
        if (!nodeId) {
            container.innerHTML = '<div class="small">Node mapping is invalid.</div>';
            return;
        }

        const bundle = await loadNodeBundle(node, force);
        const endpointOptions = buildEndpointOptions(bundle.fibersPayload, bundle.boxesPayload);
        const tracePayload = connectivityStore.getNodeTrace(nodeId);
        container.innerHTML = renderPanelMarkup({
            escapeHtml,
            node,
            fibersPayload: bundle.fibersPayload,
            boxesPayload: bundle.boxesPayload,
            connectivityPayload: bundle.connectivityPayload,
            tracePayload,
            endpointOptions,
            loading: connectivityStore.isLoading(nodeId),
            error: connectivityStore.getError(nodeId),
        });

        const tabButtons = Array.from(container.querySelectorAll("[data-connectivity-tab]"));
        tabButtons.forEach((button) => {
            button.addEventListener("click", () => {
                const tab = button.getAttribute("data-connectivity-tab");
                if (!tab) return;
                setActiveTab(container, tab);
            });
        });

        const connectForm = container.querySelector("[data-connectivity-connect-form]");
        if (connectForm instanceof HTMLFormElement) {
            connectForm.addEventListener("submit", async (event) => {
                event.preventDefault();
                const form = new FormData(connectForm);
                const boxId = toPositiveInt(form.get("box_id"));
                const fromEndpoint = parseEndpointValue(form.get("from_endpoint"));
                const toEndpoint = parseEndpointValue(form.get("to_endpoint"));
                const connectionType = String(form.get("connection_type") || "")
                    .trim()
                    .toUpperCase();
                const notes = String(form.get("notes") || "").trim();
                if (!boxId || !fromEndpoint || !toEndpoint || !connectionType) {
                    return;
                }
                try {
                    await connectivityApi.connect({
                        box_id: boxId,
                        from_endpoint_type: fromEndpoint.endpoint_type,
                        from_endpoint_id: fromEndpoint.endpoint_id,
                        from_endpoint_ref_type: fromEndpoint.endpoint_ref_type,
                        to_endpoint_type: toEndpoint.endpoint_type,
                        to_endpoint_id: toEndpoint.endpoint_id,
                        to_endpoint_ref_type: toEndpoint.endpoint_ref_type,
                        connection_type: connectionType,
                        notes: notes || null,
                    });
                    await renderInto(container, legacyType, legacyId, true);
                } catch (error) {
                    if (typeof showAlert === "function") {
                        await showAlert("Connection failed. Check endpoint availability and splitter rules.", {
                            title: "Connect failed",
                            tone: "danger",
                            confirmText: "OK",
                        });
                    }
                }
            });
        }

        const splitterForm = container.querySelector("[data-connectivity-splitter-form]");
        if (splitterForm instanceof HTMLFormElement) {
            splitterForm.addEventListener("submit", async (event) => {
                event.preventDefault();
                const form = new FormData(splitterForm);
                const boxId = toPositiveInt(form.get("box_id"));
                const ratio = String(form.get("ratio") || "").trim();
                const inPortLabel = String(form.get("in_port_label") || "").trim();
                if (!boxId || !ratio) {
                    return;
                }
                try {
                    await connectivityApi.createSplitter({
                        box_id: boxId,
                        ratio,
                        in_port_label: inPortLabel || "IN",
                    });
                    await renderInto(container, legacyType, legacyId, true);
                    setActiveTab(container, "splitters");
                } catch (error) {
                    if (typeof showAlert === "function") {
                        await showAlert("Splitter creation failed for this box.", {
                            title: "Splitter failed",
                            tone: "danger",
                            confirmText: "OK",
                        });
                    }
                }
            });
        }

        const traceForm = container.querySelector("[data-connectivity-trace-form]");
        if (traceForm instanceof HTMLFormElement) {
            traceForm.addEventListener("submit", async (event) => {
                event.preventDefault();
                const form = new FormData(traceForm);
                const endpoint = parseEndpointValue(form.get("endpoint"));
                const direction = String(form.get("direction") || "DOWNSTREAM")
                    .trim()
                    .toUpperCase();
                if (!endpoint) {
                    return;
                }
                try {
                    const traceResult = await connectivityApi.trace({
                        endpoint_type: endpoint.endpoint_type,
                        endpoint_id: endpoint.endpoint_id,
                        endpoint_ref_type: endpoint.endpoint_ref_type,
                        direction,
                    });
                    connectivityStore.setNodeTrace(nodeId, traceResult || null);
                    const resultEl = container.querySelector("[data-connectivity-trace-results]");
                    if (resultEl instanceof HTMLElement) {
                        resultEl.innerHTML = renderTraceSteps(traceResult || {}, { escapeHtml });
                    }
                } catch (error) {
                    if (typeof showAlert === "function") {
                        await showAlert("Trace failed for this endpoint.", {
                            title: "Trace failed",
                            tone: "danger",
                            confirmText: "OK",
                        });
                    }
                }
            });
        }
    }

    return {
        async renderForLegacyNode(params = {}) {
            const container = params.container;
            const type = normalizeLegacyType(params.type);
            const legacyId = toPositiveInt(params.legacyId);
            if (!(container instanceof HTMLElement) || !type || !legacyId) {
                return;
            }
            await renderInto(container, type, legacyId, params.force === true);
        },
    };
}

