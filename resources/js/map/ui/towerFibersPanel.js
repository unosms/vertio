import { fetchTowerCableFibers } from "../services/fibersApi.js";
import {
    clearTowerCableFibersCache,
    getLatestIncomingCable,
    getSelectedIncomingCable,
    getTowerCableFibersCache,
    getTowerCableFibersError,
    isTowerCableFibersLoading,
    setLatestIncomingCable,
    setSelectedIncomingCable,
    setSelectedTowerView,
    setTowerCableFibersCache,
    setTowerCableFibersError,
    setTowerCableFibersLoading,
} from "../state/towerViewStore.js";
import { escapeHtml } from "../utils.js";

function toPositiveInt(value) {
    const parsed = Number.parseInt(String(value ?? "").trim(), 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

function normalizeAssetType(value) {
    const normalized = String(value || "").trim().toUpperCase();
    return normalized || null;
}

function formatCableName(cable) {
    const name = String(cable?.name || "").trim();
    if (name) {
        return name;
    }
    const cableId = toPositiveInt(cable?.id);
    return cableId ? `CBL-${cableId}` : "Cable";
}

function formatEndpointLabel(cable, resolveAssetLabel) {
    const fromType = normalizeAssetType(cable?.a_type);
    const fromId = toPositiveInt(cable?.a_id);
    const fallback = fromType && fromId ? `${fromType} #${fromId}` : "Unknown";
    if (typeof resolveAssetLabel !== "function") {
        return fallback;
    }
    const resolved = String(resolveAssetLabel(fromType, fromId) || "").trim();
    return resolved || fallback;
}

function formatAssetLabelByType(type, id, resolveAssetLabel) {
    const fromType = normalizeAssetType(type);
    const fromId = toPositiveInt(id);
    const fallback =
        fromType && fromId ? `${fromType} #${fromId}` : "Unknown";
    if (typeof resolveAssetLabel !== "function") {
        return fallback;
    }
    const resolved = String(resolveAssetLabel(fromType, fromId) || "").trim();
    return resolved || fallback;
}

function formatCoreSpec(cable) {
    const tubeCount = toPositiveInt(cable?.tube_count);
    const fiberCount = toPositiveInt(cable?.fiber_count);
    if (!tubeCount || !fiberCount) {
        return "-";
    }
    if (fiberCount % tubeCount !== 0) {
        return `${tubeCount} tubes / ${fiberCount} cores`;
    }
    return `${tubeCount} x ${fiberCount / tubeCount}`;
}

function statusBadgeClass(status) {
    const normalized = String(status || "").trim().toUpperCase();
    if (normalized === "AVAILABLE") {
        return "tower-fibers-status--available";
    }
    if (normalized === "SPLICED") {
        return "tower-fibers-status--spliced";
    }
    if (normalized === "DROPPED") {
        return "tower-fibers-status--dropped";
    }
    if (normalized === "RESERVED") {
        return "tower-fibers-status--reserved";
    }
    return "tower-fibers-status--occupied";
}

function formatStatus(status) {
    const normalized = String(status || "").trim().toUpperCase();
    if (normalized === "AVAILABLE") return "Available";
    if (normalized === "OCCUPIED") return "Occupied";
    if (normalized === "DROPPED") return "Dropped";
    if (normalized === "SPLICED") return "Spliced";
    if (normalized === "RESERVED") return "Reserved";
    return "Available";
}

function formatLifecycleEventType(type) {
    const normalized = String(type || "").trim().toUpperCase();
    if (!normalized) {
        return "Event";
    }
    return normalized
        .replace(/_/g, " ")
        .toLowerCase()
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

function formatLifecycleAsset(asset) {
    const type = normalizeAssetType(asset?.type);
    const id = toPositiveInt(asset?.id);
    const name = String(asset?.name || "").trim();
    if (name) {
        return name;
    }
    if (type && id) {
        return `${type} #${id}`;
    }
    return "Unknown";
}

function formatLifecycleCable(cable) {
    const name = String(cable?.name || "").trim();
    if (name) {
        return name;
    }
    const id = toPositiveInt(cable?.id);
    return id ? `CBL-${id}` : "Unknown";
}

function formatLifecycleClosure(closure) {
    const name = String(closure?.name || "").trim();
    if (name) {
        return name;
    }
    const id = toPositiveInt(closure?.id);
    return id ? `Closure #${id}` : "";
}

function formatLifecycleMove(meta) {
    if (!meta || typeof meta !== "object") {
        return "";
    }
    const fromType = normalizeAssetType(meta?.from_type);
    const fromId = toPositiveInt(meta?.from_id);
    const toType = normalizeAssetType(meta?.to_type);
    const toId = toPositiveInt(meta?.to_id);
    if (!fromType || !fromId || !toType || !toId) {
        return "";
    }
    return `${fromType} #${fromId} -> ${toType} #${toId}`;
}

function renderCableListItem(cable, selectedCableId) {
    const cableId = toPositiveInt(cable?.id);
    const isSelected = cableId === selectedCableId;
    const fromLabel = String(cable?.fromLabel || "").trim() || "Unknown";
    const specLabel = formatCoreSpec(cable);
    return `
      <article class="tower-fibers-cable${isSelected ? " is-selected" : ""}">
        <div class="tower-fibers-cable__meta">
          <div class="tower-fibers-cable__name">${escapeHtml(
              cable?.displayName || formatCableName(cable),
          )}</div>
          <div class="small">From: ${escapeHtml(fromLabel)}</div>
          <div class="small">Specs: ${escapeHtml(specLabel)}</div>
        </div>
        <button
          class="btn btn-ghost tower-fibers-cable__view"
          type="button"
          data-tower-incoming-view="${cableId}"
        >
          ${isSelected ? "Viewing" : "View Fibers"}
        </button>
      </article>
    `;
}

function renderFiberGrid(payload, options = {}) {
    const tubes = Array.isArray(payload?.tubes) ? payload.tubes : [];
    const selectedFiberId = toPositiveInt(options.selectedFiberId);
    const selectedCableId = toPositiveInt(
        options.selectedCableId ?? payload?.cable?.id,
    );
    if (!tubes.length) {
        return '<div class="small">No fibers found for this cable.</div>';
    }

    return tubes
        .map((tube, index) => {
            const tubeIndex = toPositiveInt(tube?.tubeIndex ?? tube?.tube_no);
            const tubeColor = String(tube?.tubeColor ?? tube?.color ?? "").trim();
            const tubeLabel = tubeIndex ? `Tube ${tubeIndex}` : "Tube -";
            const tubeTitle = tubeColor ? `${tubeLabel} [${tubeColor}]` : tubeLabel;
            const cores = Array.isArray(tube?.cores) ? tube.cores : [];
            const coreRows = cores
                .map((core) => {
                    const fiberId = toPositiveInt(
                        core?.fiberId ?? core?.fiber_id ?? core?.id,
                    );
                    const coreIndex = toPositiveInt(core?.coreIndex ?? core?.core_no);
                    const coreColor = String(
                        core?.color ?? core?.coreColor ?? "",
                    ).trim();
                    const coreLabel = coreIndex ? `Core ${coreIndex}` : "Core -";
                    const coreText = coreColor
                        ? `${coreLabel} [${coreColor}]`
                        : coreLabel;
                    const status = formatStatus(core?.status);
                    const isSelected =
                        fiberId && selectedFiberId && fiberId === selectedFiberId;
                    const lifecycleAction = fiberId
                        ? `
                          <div class="tower-fibers-core__actions">
                            <button
                              class="btn btn-ghost tower-fibers-core__lifecycle"
                              type="button"
                              data-tower-core-lifecycle="${fiberId}"
                              data-tower-core-cable="${selectedCableId || ""}"
                            >
                              ${isSelected ? "Selected" : "Lifecycle"}
                            </button>
                          </div>
                        `
                        : "";
                    return `
                      <div class="tower-fibers-core${isSelected ? " is-selected" : ""}">
                        <div class="tower-fibers-core__line">
                          <span>${escapeHtml(coreText)}</span>
                          <span class="chip tower-fibers-status ${statusBadgeClass(
                              core?.status,
                          )}">${escapeHtml(status)}</span>
                        </div>
                        ${lifecycleAction}
                      </div>
                    `;
                })
                .join("");

            return `
              <details class="tower-fibers-tube"${index === 0 ? " open" : ""}>
                <summary class="tower-fibers-tube__summary">
                  <span>${escapeHtml(tubeTitle)}</span>
                  <span class="chip chip--muted">${cores.length} cores</span>
                </summary>
                <div class="tower-fibers-tube__grid">
                  ${coreRows || '<div class="small">No cores.</div>'}
                </div>
              </details>
            `;
        })
        .join("");
}

function findFiberRow(payload, fiberId) {
    const id = toPositiveInt(fiberId);
    if (!id) {
        return null;
    }
    const fibers = Array.isArray(payload?.fibers) ? payload.fibers : [];
    return (
        fibers.find(
            (fiber) =>
                toPositiveInt(fiber?.fiberId ?? fiber?.fiber_id ?? fiber?.id) === id,
        ) || null
    );
}

function renderLifecyclePanel(options = {}) {
    const selectedFiberId = toPositiveInt(options.selectedFiberId);
    const payload = options.payload || null;
    const lifecyclePayload = options.lifecyclePayload || null;
    const loading = options.loading === true;
    const errorText = String(options.error || "").trim();
    const selectedRow = findFiberRow(payload, selectedFiberId);

    if (!selectedFiberId) {
        return `
          <div class="tower-fibers-lifecycle">
            <div class="small">Select a core to view lifecycle.</div>
          </div>
        `;
    }

    const coreLabel = selectedRow
        ? `Tube ${toPositiveInt(selectedRow?.tubeIndex) || "-"} / Core ${
              toPositiveInt(selectedRow?.coreIndex) || "-"
          }`
        : `Core #${selectedFiberId}`;
    const header = `
      <div class="tower-fibers-lifecycle__head">
        <div class="tower-fibers-lifecycle__title">${escapeHtml(coreLabel)}</div>
        <span class="chip chip--muted">Fiber #${selectedFiberId}</span>
      </div>
    `;

    if (loading) {
        return `
          <div class="tower-fibers-lifecycle">
            ${header}
            <div class="small">Loading lifecycle...</div>
          </div>
        `;
    }
    if (errorText) {
        return `
          <div class="tower-fibers-lifecycle">
            ${header}
            <div class="small">${escapeHtml(errorText)}</div>
          </div>
        `;
    }

    const events = Array.isArray(lifecyclePayload?.events)
        ? lifecyclePayload.events
        : [];
    if (!events.length) {
        return `
          <div class="tower-fibers-lifecycle">
            ${header}
            <div class="small">No lifecycle events recorded for this core.</div>
          </div>
        `;
    }

    const rows = events
        .map((event) => {
            const eventLabel = formatLifecycleEventType(event?.event_type);
            const occurredAt = String(
                event?.occurred_at || event?.created_at || "",
            ).trim();
            const assetLabel = formatLifecycleAsset(event?.asset);
            const cableLabel = formatLifecycleCable(event?.cable);
            const closureLabel = formatLifecycleClosure(event?.closure);
            const moveLabel = formatLifecycleMove(event?.meta);
            return `
              <article class="tower-fibers-lifecycle__event">
                <div class="tower-fibers-lifecycle__event-head">
                  <span class="chip chip--muted">${escapeHtml(eventLabel)}</span>
                  <span class="small">${escapeHtml(occurredAt || "-")}</span>
                </div>
                <div class="small">Asset: ${escapeHtml(assetLabel)}</div>
                <div class="small">Cable: ${escapeHtml(cableLabel)}</div>
                ${
                    closureLabel
                        ? `<div class="small">Closure: ${escapeHtml(closureLabel)}</div>`
                        : ""
                }
                ${
                    moveLabel
                        ? `<div class="small">Path: ${escapeHtml(moveLabel)}</div>`
                        : ""
                }
              </article>
            `;
        })
        .join("");

    return `
      <div class="tower-fibers-lifecycle">
        ${header}
        <div class="tower-fibers-lifecycle__list">
          ${rows}
        </div>
      </div>
    `;
}

function renderPanelMarkup(options = {}) {
    const incomingCables = Array.isArray(options.incomingCables)
        ? options.incomingCables
        : [];
    const selectedCableId = toPositiveInt(options.selectedCableId);
    const selectedCable = incomingCables.find(
        (cable) => toPositiveInt(cable?.id) === selectedCableId,
    );
    const loading = options.loading === true;
    const errorText = String(options.error || "").trim();
    const payload = options.payload || null;
    const selectedFiberId = toPositiveInt(options.selectedFiberId);
    const lifecyclePayload = options.lifecyclePayload || null;
    const lifecycleLoading = options.lifecycleLoading === true;
    const lifecycleError = String(options.lifecycleError || "").trim();
    const emptyMessage = options.emptyMessage || "No incoming cables connected.";

    if (!incomingCables.length) {
        return `
          <section class="tower-fibers-panel">
            <div class="small">${escapeHtml(emptyMessage)}</div>
          </section>
        `;
    }

    let bodyMarkup = '<div class="small">Select an incoming cable to view fibers.</div>';
    if (selectedCable) {
        const preview = payload?.cable
            ? `From: ${payload.cable.from?.name || selectedCable.fromLabel || "Unknown"} -> To: ${
                  options.towerName || "Tower"
              }`
            : `From: ${selectedCable.fromLabel || "Unknown"} -> To: ${
                  options.towerName || "Tower"
              }`;
        bodyMarkup = `
          <div class="tower-fibers-preview">${escapeHtml(preview)}</div>
          ${
              loading
                  ? '<div class="small">Loading fibers...</div>'
                  : errorText
                    ? `<div class="small">${escapeHtml(errorText)}</div>`
                    : renderFiberGrid(payload, {
                          selectedFiberId,
                          selectedCableId,
                      })
          }
          ${
              !loading && !errorText
                  ? renderLifecyclePanel({
                        payload,
                        selectedFiberId,
                        lifecyclePayload,
                        loading: lifecycleLoading,
                        error: lifecycleError,
                    })
                  : ""
          }
        `;
    }

    return `
      <section class="tower-fibers-panel">
        <div class="tower-fibers-panel__head">
          <span class="chip chip--muted">${incomingCables.length} total</span>
        </div>
        <div class="tower-fibers-panel__list">
          ${incomingCables
              .map((cable) => renderCableListItem(cable, selectedCableId))
              .join("")}
        </div>
        <div class="tower-fibers-panel__body">
          ${bodyMarkup}
        </div>
      </section>
    `;
}

export function extractIncomingCables(tower, options = {}) {
    const towerId = toPositiveInt(tower?.id);
    if (!towerId) {
        return [];
    }

    const resolveAssetLabel =
        typeof options.resolveAssetLabel === "function"
            ? options.resolveAssetLabel
            : null;
    const cables = Array.isArray(tower?.cables) ? tower.cables : [];
    return cables
        .filter((cable) => {
            if (cable?.incoming_to_tower === true) {
                return true;
            }
            const toType = normalizeAssetType(cable?.b_type);
            const toId = toPositiveInt(cable?.b_id);
            return toType === "TOWER" && toId === towerId;
        })
        .map((cable) => {
            const incomingFromType = normalizeAssetType(
                cable?.incoming_from_type,
            );
            const incomingFromId = toPositiveInt(cable?.incoming_from_id);
            const isIncomingEndpoint =
                normalizeAssetType(cable?.b_type) === "TOWER" &&
                toPositiveInt(cable?.b_id) === towerId;
            const fromType =
                incomingFromType ||
                (isIncomingEndpoint ? normalizeAssetType(cable?.a_type) : null);
            const fromId =
                incomingFromId ||
                (isIncomingEndpoint ? toPositiveInt(cable?.a_id) : null);

            return {
                ...cable,
                displayName: formatCableName(cable),
                fromLabel:
                    fromType && fromId
                        ? formatAssetLabelByType(fromType, fromId, resolveAssetLabel)
                        : formatEndpointLabel(cable, resolveAssetLabel),
            };
        })
        .sort((left, right) => {
            const leftName = String(left?.displayName || "").trim();
            const rightName = String(right?.displayName || "").trim();
            if (leftName && rightName) {
                return leftName.localeCompare(rightName);
            }
            return Number(left?.id || 0) - Number(right?.id || 0);
        });
}

export function createTowerFibersPanel(ctx = {}) {
    const getContainer =
        typeof ctx.getContainer === "function"
            ? ctx.getContainer
            : () => document.getElementById("tower-incoming-cables-panel");
    const api = ctx.api;
    const resolveAssetLabel =
        typeof ctx.resolveAssetLabel === "function"
            ? ctx.resolveAssetLabel
            : null;
    const reloadTowerDetails =
        typeof ctx.reloadTowerDetails === "function"
            ? ctx.reloadTowerDetails
            : null;

    let activeTower = null;
    let toastTimer = null;
    const selectedFiberByTowerCable = new Map();
    const fiberLifecycleStateByFiberId = new Map();

    const towerCableKey = (towerId, cableId) => {
        const t = toPositiveInt(towerId);
        const c = toPositiveInt(cableId);
        if (!t || !c) {
            return null;
        }
        return `${t}:${c}`;
    };

    const getSelectedFiber = (towerId, cableId) => {
        const key = towerCableKey(towerId, cableId);
        if (!key) {
            return null;
        }
        return toPositiveInt(selectedFiberByTowerCable.get(key));
    };

    const setSelectedFiber = (towerId, cableId, fiberId) => {
        const key = towerCableKey(towerId, cableId);
        if (!key) {
            return;
        }
        const parsedFiberId = toPositiveInt(fiberId);
        if (!parsedFiberId) {
            selectedFiberByTowerCable.delete(key);
            return;
        }
        selectedFiberByTowerCable.set(key, parsedFiberId);
    };

    const readFiberLifecycleState = (fiberId) => {
        const id = toPositiveInt(fiberId);
        if (!id) {
            return { loading: false, error: null, payload: null };
        }
        return (
            fiberLifecycleStateByFiberId.get(id) || {
                loading: false,
                error: null,
                payload: null,
            }
        );
    };

    const showInlineToast = (message) => {
        const container = getContainer();
        if (!(container instanceof HTMLElement)) {
            return;
        }
        const text = String(message || "").trim();
        if (!text) {
            return;
        }
        let toast = container.querySelector("[data-tower-fibers-toast]");
        if (!(toast instanceof HTMLElement)) {
            toast = document.createElement("div");
            toast.className = "tower-fibers-toast";
            toast.setAttribute("data-tower-fibers-toast", "1");
            container.prepend(toast);
        }
        toast.textContent = text;
        toast.hidden = false;
        if (toastTimer) {
            window.clearTimeout(toastTimer);
        }
        toastTimer = window.setTimeout(() => {
            toast.hidden = true;
        }, 3200);
    };

    const ensureFiberLifecycle = async (fiberId, forceFetch = false) => {
        const id = toPositiveInt(fiberId);
        if (!id) {
            return null;
        }
        const state = readFiberLifecycleState(id);
        if (!forceFetch && state?.payload) {
            return state.payload;
        }
        if (state?.loading) {
            return state.payload || null;
        }

        fiberLifecycleStateByFiberId.set(id, {
            loading: true,
            error: null,
            payload: state?.payload || null,
        });

        try {
            const payload = await api(
                `/api/fibers/${id}/lifecycle`,
                "GET",
                null,
                { silent: true },
            );
            const normalized = {
                fiber_id: toPositiveInt(payload?.fiber_id) || id,
                events: Array.isArray(payload?.events) ? payload.events : [],
            };
            fiberLifecycleStateByFiberId.set(id, {
                loading: false,
                error: null,
                payload: normalized,
            });
            return normalized;
        } catch (error) {
            const message = "Failed to load core lifecycle.";
            fiberLifecycleStateByFiberId.set(id, {
                loading: false,
                error: message,
                payload: state?.payload || null,
            });
            showInlineToast(message);
            return null;
        }
    };

    const getSelectedCableId = (towerId, incomingCables) => {
        const selected = getSelectedIncomingCable(towerId);
        if (
            selected &&
            incomingCables.some((cable) => toPositiveInt(cable?.id) === selected)
        ) {
            return selected;
        }

        const latest = getLatestIncomingCable(towerId);
        if (
            latest &&
            incomingCables.some((cable) => toPositiveInt(cable?.id) === latest)
        ) {
            return latest;
        }

        const firstCableId = toPositiveInt(incomingCables[0]?.id);
        return firstCableId || null;
    };

    const bindEvents = (tower, incomingCables) => {
        const container = getContainer();
        if (!(container instanceof HTMLElement)) {
            return;
        }
        const towerId = toPositiveInt(tower?.id);
        if (!towerId) {
            return;
        }
        const buttons = Array.from(
            container.querySelectorAll("[data-tower-incoming-view]"),
        );
        buttons.forEach((button) => {
            button.addEventListener("click", () => {
                const cableId = toPositiveInt(
                    button.getAttribute("data-tower-incoming-view"),
                );
                if (!cableId) {
                    return;
                }
                setSelectedIncomingCable(towerId, cableId);
                void render(tower, { forceFetch: true, focusCableId: cableId });
            });
        });

        const lifecycleButtons = Array.from(
            container.querySelectorAll("[data-tower-core-lifecycle]"),
        );
        lifecycleButtons.forEach((button) => {
            button.addEventListener("click", async () => {
                const fiberId = toPositiveInt(
                    button.getAttribute("data-tower-core-lifecycle"),
                );
                const cableId =
                    toPositiveInt(button.getAttribute("data-tower-core-cable")) ||
                    getSelectedIncomingCable(towerId);
                if (!fiberId || !cableId) {
                    return;
                }

                setSelectedIncomingCable(towerId, cableId);
                setSelectedFiber(towerId, cableId, fiberId);

                const loadPromise = ensureFiberLifecycle(fiberId);
                await render(tower, { forceFetch: false, focusCableId: cableId });
                await loadPromise;

                if (
                    activeTower &&
                    toPositiveInt(activeTower?.id) === towerId &&
                    getSelectedFiber(towerId, cableId) === fiberId
                ) {
                    await render(activeTower, {
                        forceFetch: false,
                        focusCableId: cableId,
                    });
                }
            });
        });
    };

    const ensurePayload = async (towerId, cableId, forceFetch) => {
        const cached = getTowerCableFibersCache(towerId, cableId);
        if (!forceFetch && cached?.payload) {
            return cached.payload;
        }
        if (isTowerCableFibersLoading(towerId, cableId)) {
            return cached?.payload || null;
        }

        setTowerCableFibersLoading(towerId, cableId, true);
        setTowerCableFibersError(towerId, cableId, null);

        try {
            const payload = await fetchTowerCableFibers(api, towerId, cableId);
            setTowerCableFibersCache(towerId, cableId, payload);
            return payload;
        } catch (error) {
            const message = "Failed to load incoming fibers for this cable.";
            setTowerCableFibersError(towerId, cableId, message);
            showInlineToast(message);
            return null;
        } finally {
            setTowerCableFibersLoading(towerId, cableId, false);
        }
    };

    const render = async (tower, options = {}) => {
        const container = getContainer();
        if (!(container instanceof HTMLElement)) {
            return;
        }
        const towerId = toPositiveInt(tower?.id);
        if (!towerId) {
            container.innerHTML =
                '<div class="small">No incoming cables connected.</div>';
            return;
        }

        activeTower = tower;
        setSelectedTowerView(towerId);
        if (toPositiveInt(options.focusCableId)) {
            setLatestIncomingCable(towerId, toPositiveInt(options.focusCableId));
            setSelectedIncomingCable(towerId, toPositiveInt(options.focusCableId));
        }

        const incomingCables = extractIncomingCables(tower, {
            resolveAssetLabel,
        });
        const selectedCableId = getSelectedCableId(towerId, incomingCables);
        if (selectedCableId) {
            setSelectedIncomingCable(towerId, selectedCableId);
        }

        const loading = selectedCableId
            ? isTowerCableFibersLoading(towerId, selectedCableId)
            : false;
        const payload = selectedCableId
            ? getTowerCableFibersCache(towerId, selectedCableId)?.payload || null
            : null;
        const error = selectedCableId
            ? getTowerCableFibersError(towerId, selectedCableId)
            : null;
        let selectedFiberId = selectedCableId
            ? getSelectedFiber(towerId, selectedCableId)
            : null;
        if (selectedFiberId && payload) {
            const hasSelectedFiber = (payload.fibers || []).some(
                (row) =>
                    toPositiveInt(
                        row?.fiberId ?? row?.fiber_id ?? row?.id,
                    ) === selectedFiberId,
            );
            if (!hasSelectedFiber) {
                setSelectedFiber(towerId, selectedCableId, null);
                selectedFiberId = null;
            }
        }
        const lifecycleState = selectedFiberId
            ? readFiberLifecycleState(selectedFiberId)
            : { loading: false, error: null, payload: null };

        container.innerHTML = renderPanelMarkup({
            incomingCables,
            selectedCableId,
            loading,
            payload,
            error,
            selectedFiberId,
            lifecyclePayload: lifecycleState.payload,
            lifecycleLoading: lifecycleState.loading,
            lifecycleError: lifecycleState.error,
            towerName: tower?.name || `Tower ${towerId}`,
            emptyMessage: "No incoming cables connected to this tower.",
        });
        bindEvents(tower, incomingCables);

        if (
            selectedCableId &&
            (options.forceFetch === true || (!payload && !error))
        ) {
            await ensurePayload(towerId, selectedCableId, options.forceFetch === true);
            if (activeTower && toPositiveInt(activeTower?.id) === towerId) {
                await render(activeTower, { forceFetch: false });
            }
            return;
        }

        if (
            selectedFiberId &&
            !lifecycleState.loading &&
            !lifecycleState.payload
        ) {
            await ensureFiberLifecycle(selectedFiberId);
            if (
                activeTower &&
                toPositiveInt(activeTower?.id) === towerId &&
                getSelectedFiber(towerId, selectedCableId) === selectedFiberId
            ) {
                await render(activeTower, {
                    forceFetch: false,
                    focusCableId: selectedCableId,
                });
            }
        }
    };

    const onCableConnected = async (payload = {}) => {
        const toType = normalizeAssetType(
            payload?.toType ?? payload?.to?.type ?? payload?.kind,
        );
        const towerId = toPositiveInt(
            payload?.towerId ?? payload?.toId ?? payload?.to?.id ?? payload?.id,
        );
        const cableId = toPositiveInt(payload?.cableId ?? payload?.id);

        if (toType !== "TOWER" || !towerId) {
            return;
        }

        if (cableId) {
            setLatestIncomingCable(towerId, cableId);
            setSelectedIncomingCable(towerId, cableId);
        }
        clearTowerCableFibersCache(towerId, cableId || null);

        const container = getContainer();
        const activeTowerId = toPositiveInt(container?.dataset?.towerId);
        if (activeTowerId !== towerId) {
            return;
        }
        if (reloadTowerDetails) {
            await reloadTowerDetails(towerId);
        } else if (activeTower && toPositiveInt(activeTower?.id) === towerId) {
            await render(activeTower, { forceFetch: true, focusCableId: cableId });
        }
    };

    return {
        renderForTower: (tower, options = {}) => render(tower, options),
        onCableConnected,
    };
}
