import {
    CONTINUE_MODE_SAME_SPECS,
    buildDestinationFiberInventory,
    countAvailableFibers,
    selectAutoSameSpecsFiber,
} from "./services/fiberConnections.js";
import {
    clearBranchConnectionMappings,
    getContinueConnectionMode,
    setBranchConnectionMapping,
    setContinueConnectionMode,
} from "./state/connectionsStore.js";
import {
    promptDestinationFiberSelection,
    promptSplitterRouteStrategy,
    SPLITTER_ROUTE_CHOICE_NEW_BRANCH,
    SPLITTER_ROUTE_CHOICE_REUSE_AUTO,
    SPLITTER_ROUTE_CHOICE_REUSE_MANUAL,
} from "./ui/continueCablePanel.js";
import {
    buildFiberIdentity,
    buildFiberIdentityKey,
} from "./utils/fiberIdentity.js";

function normalizeRoutingAssetType(value) {
    return String(value || "")
        .trim()
        .toUpperCase();
}

function parseRoutingPositiveInt(value) {
    const parsed = Number.parseInt(String(value ?? "").trim(), 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

export function cableMatchesRouteDestination(cable, start, destType, destId) {
    const startType = normalizeRoutingAssetType(start?.type);
    const startId = parseRoutingPositiveInt(start?.id);
    const normalizedDestType = normalizeRoutingAssetType(destType);
    const normalizedDestId = parseRoutingPositiveInt(destId);
    if (
        !startType ||
        !startId ||
        !normalizedDestType ||
        !normalizedDestId
    ) {
        return false;
    }

    const outgoingType = normalizeRoutingAssetType(
        cable?.outgoing_to_type ?? cable?.outgoingToType,
    );
    const outgoingId = parseRoutingPositiveInt(
        cable?.outgoing_to_id ?? cable?.outgoingToId,
    );
    if (outgoingType === normalizedDestType && outgoingId === normalizedDestId) {
        return true;
    }

    const aType = normalizeRoutingAssetType(cable?.a_type);
    const bType = normalizeRoutingAssetType(cable?.b_type);
    const aId = parseRoutingPositiveInt(cable?.a_id);
    const bId = parseRoutingPositiveInt(cable?.b_id);
    const forwardMatch =
        aType === startType &&
        aId === startId &&
        bType === normalizedDestType &&
        bId === normalizedDestId;
    const backwardMatch =
        bType === startType &&
        bId === startId &&
        aType === normalizedDestType &&
        aId === normalizedDestId;
    return forwardMatch || backwardMatch;
}

export function createSplitterRouting(ctx) {
    let splitterRouteDrag = null;
    let splitterRouteDropHandlers = null;
    let splitterRoutePanel = null;
    let splitterRouteStandaloneActive = false;

    const getState = () =>
        typeof ctx.getSplitterRouteState === "function"
            ? ctx.getSplitterRouteState()
            : null;
    const setState = (state) => {
        if (typeof ctx.setSplitterRouteState === "function") {
            ctx.setSplitterRouteState(state);
        }
    };

    const normalizeAssetType = (value) => normalizeRoutingAssetType(value);

    const parsePositiveInt = (value) => parseRoutingPositiveInt(value);

    const getFiberTubeNo = (fiber) =>
        parsePositiveInt(fiber?.tube_no ?? fiber?.tubeNo ?? fiber?.tube);

    function getFiberLocalNo(fiber, cableFibers = []) {
        const localNo = parsePositiveInt(fiber?.local_no ?? fiber?.localNo);
        if (localNo) {
            return localNo;
        }
        const tubeNo = getFiberTubeNo(fiber);
        if (!tubeNo) {
            return parsePositiveInt(fiber?.fiber_no ?? fiber?.fiberNo);
        }
        const orderedInTube = (Array.isArray(cableFibers) ? cableFibers : [])
            .filter((candidate) => getFiberTubeNo(candidate) === tubeNo)
            .slice()
            .sort((a, b) => {
                const aNo = Number(a?.fiber_no ?? a?.fiberNo ?? a?.id ?? 0);
                const bNo = Number(b?.fiber_no ?? b?.fiberNo ?? b?.id ?? 0);
                return aNo - bNo;
            });
        const fiberId = Number(fiber?.id);
        const index = orderedInTube.findIndex(
            (candidate) => Number(candidate?.id) === fiberId,
        );
        if (index >= 0) {
            return index + 1;
        }
        return parsePositiveInt(fiber?.fiber_no ?? fiber?.fiberNo);
    }

    function findFiberRecordById(fiberId) {
        const targetId = Number(fiberId);
        if (
            !Number.isFinite(targetId) ||
            targetId <= 0 ||
            typeof ctx.getCabinetCables !== "function"
        ) {
            return null;
        }
        const cables = Array.isArray(ctx.getCabinetCables())
            ? ctx.getCabinetCables()
            : [];
        for (const cable of cables) {
            const fibers = Array.isArray(cable?.fibers) ? cable.fibers : [];
            const fiber = fibers.find((item) => Number(item?.id) === targetId);
            if (fiber) {
                return { cable, fiber };
            }
        }
        return null;
    }

    function buildSplitterPortIndex() {
        const byPortId = new Map();
        const inputPortBySplitterId = new Map();
        const closures =
            typeof ctx.getCabinetClosures === "function"
                ? ctx.getCabinetClosures()
                : [];
        (closures || []).forEach((closure) => {
            (closure?.splitters || []).forEach((splitter) => {
                const splitterId = Number(splitter?.id);
                if (!Number.isFinite(splitterId) || splitterId <= 0) {
                    return;
                }
                (splitter?.ports || []).forEach((port) => {
                    const portId = Number(port?.id);
                    const portNo = Number(port?.port_no);
                    if (!Number.isFinite(portId) || portId <= 0) {
                        return;
                    }
                    byPortId.set(portId, {
                        splitterId,
                        portNo: Number.isFinite(portNo) ? portNo : null,
                    });
                    if (portNo === 0) {
                        inputPortBySplitterId.set(splitterId, portId);
                    }
                });
            });
        });
        return { byPortId, inputPortBySplitterId };
    }

    function getPortPeers(type, id) {
        const normalizedType = normalizeAssetType(type);
        const portId = Number(id);
        if (!normalizedType || !Number.isFinite(portId) || portId <= 0) {
            return [];
        }

        const peers = [];
        if (typeof ctx.getConnectionsForPort === "function") {
            const refs = ctx.getConnectionsForPort(normalizedType, portId) || [];
            refs.forEach((ref) => {
                const peerType = normalizeAssetType(ref?.otherType);
                const peerId = Number(ref?.otherId);
                if (peerType && Number.isFinite(peerId) && peerId > 0) {
                    peers.push({ type: peerType, id: peerId });
                }
            });
            if (peers.length) {
                return peers;
            }
        }

        if (typeof ctx.findConnectionForPort !== "function") {
            return peers;
        }
        const connection = ctx.findConnectionForPort(normalizedType, portId);
        if (!connection) {
            return peers;
        }
        const aType = normalizeAssetType(connection?.a_type);
        const bType = normalizeAssetType(connection?.b_type);
        const aId = Number(connection?.a_id);
        const bId = Number(connection?.b_id);
        if (aType === normalizedType && aId === portId && bType && bId > 0) {
            peers.push({ type: bType, id: bId });
        } else if (
            bType === normalizedType &&
            bId === portId &&
            aType &&
            aId > 0
        ) {
            peers.push({ type: aType, id: aId });
        }
        return peers;
    }

    function resolveRootSourceFiberIdFromSplitterInput(inputPortId, portIndex) {
        let currentInputPortId = Number(inputPortId);
        if (!Number.isFinite(currentInputPortId) || currentInputPortId <= 0) {
            return null;
        }
        const visitedInputPorts = new Set();
        const visitedFibers = new Set();

        while (
            Number.isFinite(currentInputPortId) &&
            currentInputPortId > 0 &&
            !visitedInputPorts.has(currentInputPortId)
        ) {
            visitedInputPorts.add(currentInputPortId);
            const inputPeers = getPortPeers("SPLITTER_PORT", currentInputPortId);
            const inputFiber = inputPeers.find(
                (peer) => normalizeAssetType(peer?.type) === "FIBER",
            );
            const fiberId = Number(inputFiber?.id);
            if (!Number.isFinite(fiberId) || fiberId <= 0) {
                return null;
            }
            if (visitedFibers.has(fiberId)) {
                return fiberId;
            }
            visitedFibers.add(fiberId);

            const fiberPeers = getPortPeers("FIBER", fiberId);
            const upstreamOutputPort = fiberPeers.find((peer) => {
                if (normalizeAssetType(peer?.type) !== "SPLITTER_PORT") {
                    return false;
                }
                const splitterPortId = Number(peer?.id);
                if (
                    !Number.isFinite(splitterPortId) ||
                    splitterPortId <= 0 ||
                    splitterPortId === currentInputPortId
                ) {
                    return false;
                }
                const portMeta = portIndex?.byPortId?.get(splitterPortId);
                return (
                    !!portMeta &&
                    Number.isFinite(Number(portMeta?.portNo)) &&
                    Number(portMeta.portNo) > 0
                );
            });

            if (!upstreamOutputPort) {
                return fiberId;
            }

            const upstreamMeta = portIndex?.byPortId?.get(
                Number(upstreamOutputPort.id),
            );
            const upstreamSplitterId = Number(upstreamMeta?.splitterId);
            const upstreamInputPortId = Number(
                portIndex?.inputPortBySplitterId?.get(upstreamSplitterId),
            );
            if (!Number.isFinite(upstreamInputPortId) || upstreamInputPortId <= 0) {
                return fiberId;
            }
            currentInputPortId = upstreamInputPortId;
        }

        return null;
    }

    function getSplitterInputFiberContext(splitter) {
        const inputPort = (splitter?.ports || []).find(
            (port) => Number(port?.port_no) === 0,
        );
        const inputPortId = Number(inputPort?.id);
        if (
            !Number.isFinite(inputPortId) ||
            inputPortId <= 0 ||
            (typeof ctx.getConnectionsForPort !== "function" &&
                typeof ctx.findConnectionForPort !== "function")
        ) {
            return null;
        }
        const portIndex = buildSplitterPortIndex();
        const sourceFiberId =
            resolveRootSourceFiberIdFromSplitterInput(inputPortId, portIndex) ||
            null;
        if (!Number.isFinite(sourceFiberId) || sourceFiberId <= 0) {
            return null;
        }
        const record = findFiberRecordById(sourceFiberId);
        const cable = record?.cable || null;
        const fiber = record?.fiber || null;
        const cableId = Number(cable?.id ?? fiber?.cable_id);
        if (!Number.isFinite(cableId) || cableId <= 0 || !fiber) {
            return null;
        }
        const tubeNo = getFiberTubeNo(fiber);
        const localNo = getFiberLocalNo(fiber, cable?.fibers || []);
        return {
            cableId,
            tubeNo: tubeNo || null,
            localNo: localNo || null,
            fiberId: sourceFiberId,
        };
    }

    function cableConnectsEndpoints(cable, start, destType, destId) {
        return cableMatchesRouteDestination(cable, start, destType, destId);
    }

    function formatCableName(cable) {
        const name = String(cable?.name || "").trim();
        if (name) {
            return name;
        }
        const cableId = Number(cable?.id);
        return Number.isFinite(cableId) && cableId > 0
            ? `CBL-${cableId}`
            : "Cable";
    }

    function getColorLabel(value) {
        const text = String(value || "").trim();
        return text || null;
    }

    function formatFiberChoiceLabel(entry) {
        const tubeLabel = Number.isFinite(entry?.tubeNo)
            ? `Tube ${entry.tubeNo}`
            : "Tube -";
        const localLabel = Number.isFinite(entry?.localNo)
            ? `Core ${entry.localNo}`
            : "Core -";
        const tubeColor = getColorLabel(entry?.tubeColor);
        const coreColor = getColorLabel(entry?.coreColor);
        return `${entry.cableName} / ${tubeLabel}${tubeColor ? ` [${tubeColor}]` : ""} / ${localLabel}${coreColor ? ` [${coreColor}]` : ""}`;
    }

    function collectAvailableExistingFiberPools(outputs = [], options = {}) {
        const selected = Array.isArray(outputs) ? outputs : [];
        const start = options?.start || null;
        if (
            !selected.length ||
            !start ||
            typeof ctx.getCabinetCables !== "function"
        ) {
            return {
                poolByOutput: new Map(),
                inventoryByOutput: new Map(),
                destinationCache: new Map(),
                blockedByNoFree: [],
                blockedByCapacity: [],
            };
        }

        const cables = Array.isArray(ctx.getCabinetCables())
            ? ctx.getCabinetCables()
            : [];
        if (!cables.length) {
            return {
                poolByOutput: new Map(),
                inventoryByOutput: new Map(),
                destinationCache: new Map(),
                blockedByNoFree: [],
                blockedByCapacity: [],
            };
        }

        const assignedFiberIds = new Set();
        const closures =
            typeof ctx.getCabinetClosures === "function"
                ? ctx.getCabinetClosures()
                : [];
        (closures || []).forEach((closure) => {
            (closure?.fibers || []).forEach((fiber) => {
                const fiberId = Number(fiber?.id);
                if (Number.isFinite(fiberId) && fiberId > 0) {
                    assignedFiberIds.add(fiberId);
                }
            });
        });

        const poolByOutput = new Map();
        const inventoryByOutput = new Map();
        const blockedByNoFree = [];
        const blockedByCapacity = [];
        const destinationCache = new Map();
        const outputCountByDestination = new Map();

        selected.forEach((output) => {
            const outputPortId = Number(output?.portId);
            const destType = normalizeAssetType(output?.dest?.type);
            const destId = Number(output?.dest?.id);
            if (
                !Number.isFinite(outputPortId) ||
                outputPortId <= 0 ||
                !destType ||
                !Number.isFinite(destId) ||
                destId <= 0
            ) {
                return;
            }
            const destKey = `${destType}:${destId}`;
            outputCountByDestination.set(
                destKey,
                (outputCountByDestination.get(destKey) || 0) + 1,
            );

            if (!destinationCache.has(destKey)) {
                const matchingCables = cables.filter((cable) =>
                    cableConnectsEndpoints(cable, start, destType, destId),
                );
                if (!matchingCables.length) {
                    destinationCache.set(destKey, {
                        hasCable: false,
                        dest: output?.dest || null,
                        rows: [],
                    });
                } else {
                    const rows = buildDestinationFiberInventory({
                        cables: matchingCables,
                        assignedFiberIds,
                        canAcceptConnection: ctx.canAcceptConnection,
                        isFiberSpliced: (fiberId) => {
                            if (typeof ctx.getConnectionsForPort !== "function") {
                                return false;
                            }
                            const refs = ctx.getConnectionsForPort("FIBER", fiberId) || [];
                            return refs.some(
                                (ref) =>
                                    String(ref?.otherType || "").trim().toUpperCase() ===
                                    "FIBER",
                            );
                        },
                        endpointType: "SPLITTER_PORT",
                        formatCableName,
                    });
                    destinationCache.set(destKey, {
                        hasCable: true,
                        dest: output?.dest || null,
                        rows,
                    });
                }
            }

            const destinationState = destinationCache.get(destKey);
            if (!destinationState?.hasCable) {
                return;
            }

            const rows = Array.isArray(destinationState.rows)
                ? destinationState.rows
                : [];
            const availableRows = rows.filter(
                (row) => String(row?.status || "").trim().toUpperCase() === "AVAILABLE",
            );

            if (!availableRows.length) {
                blockedByNoFree.push({
                    outputPortId,
                    outputNo: Number(output?.portNo) || outputPortId,
                    dest: output?.dest || null,
                });
                return;
            }

            poolByOutput.set(outputPortId, availableRows);
            inventoryByOutput.set(outputPortId, {
                ...destinationState,
                availableRows,
            });
        });

        outputCountByDestination.forEach((requiredCount, destKey) => {
            const destinationState = destinationCache.get(destKey);
            if (!destinationState?.hasCable) {
                return;
            }
            const availableCount = countAvailableFibers(destinationState.rows || []);
            if (availableCount < requiredCount) {
                blockedByCapacity.push({
                    dest: destinationState.dest || null,
                    requiredCount,
                    availableCount,
                });
            }
        });

        return {
            poolByOutput,
            inventoryByOutput,
            destinationCache,
            blockedByNoFree,
            blockedByCapacity,
        };
    }

    function renderManualFiberSelectionMarkup(selectionRows = []) {
        const rows = (Array.isArray(selectionRows) ? selectionRows : [])
            .map((row, index) => {
                const selectId = `splitter-route-fiber-select-${index}`;
                const options = row.options
                    .map(
                        (item) =>
                            `<option value="${item.id}">${ctx.escapeHtml(item.label)}</option>`,
                    )
                    .join("");
                return `
          <div class="form-field">
            <label class="form-label" for="${selectId}">${ctx.escapeHtml(
                row.label,
            )}</label>
            <select id="${selectId}" data-route-manual-fiber="${row.outputPortId}">
              <option value="">Choose unused core</option>
              ${options}
            </select>
          </div>
        `;
            })
            .join("");

        return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Manual Core Selection</div>
              <div class="form-subtitle">Select unused cores on existing cables before routing.</div>
            </div>
          </div>
          <div class="form-body">
            ${rows}
            <div class="form-hint">Each output must use a unique core.</div>
            <div class="form-actions">
              <button class="btn" id="splitter-route-manual-save" type="button">Use selected cores</button>
              <button class="btn btn-ghost" id="splitter-route-manual-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
    }

    async function promptManualFiberSelection(outputs = [], poolByOutput) {
        if (
            typeof ctx.openFormModal !== "function" ||
            typeof ctx.closeFormModal !== "function"
        ) {
            return new Map();
        }
        const rows = (Array.isArray(outputs) ? outputs : [])
            .map((output) => {
                const outputPortId = Number(output?.portId);
                const options = (poolByOutput?.get(outputPortId) || []).map(
                    (item) => ({
                        id: item.id,
                        label: formatFiberChoiceLabel(item),
                    }),
                );
                if (!options.length) {
                    return null;
                }
                const outputNo = Number(output?.portNo) || outputPortId;
                const destLabel = output?.dest
                    ? ctx.formatAssetLabel(
                          String(output.dest.type || "").toLowerCase(),
                          output.dest.id,
                      )
                    : "Destination";
                return {
                    outputPortId,
                    label: `Output ${outputNo} -> ${destLabel}`,
                    options,
                };
            })
            .filter(Boolean);

        if (!rows.length) {
            return new Map();
        }

        return new Promise((resolve) => {
            let settled = false;
            const finish = (value) => {
                if (settled) {
                    return;
                }
                settled = true;
                resolve(value);
            };

            ctx.openFormModal({
                eyebrow: "Routing",
                title: "Select Existing Cores",
                content: renderManualFiberSelectionMarkup(rows),
                onClose: () => {
                    finish(null);
                },
            });

            const cancelBtn = document.getElementById(
                "splitter-route-manual-cancel",
            );
            const saveBtn = document.getElementById(
                "splitter-route-manual-save",
            );

            if (cancelBtn) {
                cancelBtn.onclick = () => {
                    ctx.closeFormModal();
                };
            }

            if (saveBtn) {
                saveBtn.onclick = async () => {
                    const selects = Array.from(
                        document.querySelectorAll("[data-route-manual-fiber]"),
                    );
                    if (!selects.length) {
                        ctx.closeFormModal({ skipOnClose: true });
                        finish(new Map());
                        return;
                    }

                    const selectedFiberIds = new Set();
                    const selectedByOutput = new Map();
                    for (const select of selects) {
                        const outputPortId = Number(
                            select.getAttribute("data-route-manual-fiber"),
                        );
                        const fiberId = Number(select?.value || "");
                        if (
                            !Number.isFinite(outputPortId) ||
                            outputPortId <= 0 ||
                            !Number.isFinite(fiberId) ||
                            fiberId <= 0
                        ) {
                            await ctx.showAlert(
                                "Choose an unused core for every output.",
                                {
                                    title: "Selection required",
                                    tone: "danger",
                                    confirmText: "OK",
                                },
                            );
                            return;
                        }
                        if (selectedFiberIds.has(fiberId)) {
                            await ctx.showAlert(
                                "Each output must use a different core.",
                                {
                                    title: "Duplicate core",
                                    tone: "danger",
                                    confirmText: "OK",
                                },
                            );
                            return;
                        }
                        selectedFiberIds.add(fiberId);

                        const candidate = (poolByOutput?.get(outputPortId) || []).find(
                            (item) => Number(item.id) === fiberId,
                        );
                        if (!candidate) {
                            await ctx.showAlert(
                                "One selected core is no longer available. Please select again.",
                                {
                                    title: "Core unavailable",
                                    tone: "danger",
                                    confirmText: "OK",
                                },
                            );
                            return;
                        }
                        selectedByOutput.set(outputPortId, {
                            fiberId: candidate.id,
                            cableId: candidate.cableId,
                        });
                    }

                    ctx.closeFormModal({ skipOnClose: true });
                    finish(selectedByOutput);
                };
            }
        });
    }

    function renderSplitterRoutePanelMarkup(options = {}) {
        const closureName = options.closureName || "Box";
        const splitter = options.splitter || {};
        const outputs = options.outputs || [];
        const showBack = !!options.showBack;
        const rows = outputs
            .map((output) => {
                const disabled = output.connected ? " is-disabled" : "";
                const draggable = output.connected ? "false" : "true";
                const status = output.connected ? "Connected" : "Drag to map";
                const percentValue = Number.isFinite(output.percent)
                    ? output.percent
                    : "";
                const percentDisabled = output.connected ? " disabled" : "";
                return `
          <div class="splitter-route-row" data-output-port-id="${output.portId}">
            <button class="splitter-route-chip${disabled}" type="button" draggable="${draggable}" data-route-output="${output.portId}" data-output-no="${output.portNo}"${output.connected ? " aria-disabled=\"true\"" : ""}>
              Out ${output.portNo}
            </button>
            <div class="splitter-route-dest" data-route-dest>${status}</div>
            <input class="splitter-route-percent" data-route-percent type="number" min="0" max="100" step="1" placeholder="%" value="${percentValue}"${percentDisabled} />
            <button class="btn btn-ghost splitter-route-clear" type="button" data-route-clear${output.connected ? " disabled" : ""}>Clear</button>
          </div>
        `;
            })
            .join("");

        return `
      <div class="map-planner__panel map-planner__panel--inline">
        <div class="map-planner__head">
          <div>
            <div class="map-planner__eyebrow">Routing</div>
            <div class="map-planner__title">Route splitter outputs</div>
          </div>
          <div class="map-planner__actions">
            ${showBack ? '<button class="btn btn-ghost" id="splitter-route-back" type="button">Back to Cabinet</button>' : ""}
            <button class="btn btn-ghost" id="splitter-route-close" type="button">Close</button>
          </div>
        </div>
        <div class="odf-meta">
          <div>Box: ${ctx.escapeHtml(closureName)}</div>
          <div>Splitter ${ctx.escapeHtml(splitter.ratio || "")}</div>
        </div>
        <div class="map-planner__hint" id="splitter-route-hint">Drag outputs onto map pins.</div>
        <div class="map-planner__dock">
          <div class="map-planner__detail">
            <div class="map-planner__section-title">Outputs</div>
            <div class="splitter-output-list">
              ${rows}
            </div>
            <div class="form-hint" id="splitter-route-total">Total: 0%</div>
            <div class="form-error" id="splitter-route-error"></div>
            <div class="form-hint">Outputs that are already connected cannot be routed.</div>
          </div>
        </div>
        <div class="form-actions">
          <button class="btn" id="splitter-route-save" type="button">Start routing</button>
          <button class="btn btn-ghost" id="splitter-route-cancel" type="button">Cancel</button>
        </div>
      </div>
    `;
    }

    function updateSplitterRouteHint(text, tone = "default") {
        const hint = splitterRoutePanel?.querySelector("#splitter-route-hint");
        if (!hint) {
            return;
        }
        hint.textContent = text || "Drag outputs onto map pins.";
        hint.dataset.tone = tone;
    }

    function updateSplitterRouteTotals() {
        const totalEl = splitterRoutePanel?.querySelector("#splitter-route-total");
        const errorEl = splitterRoutePanel?.querySelector("#splitter-route-error");
        if (!splitterRoutePanel || !totalEl) {
            return true;
        }
        let total = 0;
        let invalid = false;
        splitterRoutePanel
            .querySelectorAll(".splitter-route-row[data-output-port-id]")
            .forEach((row) => {
                const input = row.querySelector("[data-route-percent]");
                const value = Number(input?.value ?? "");
                if (!Number.isFinite(value)) {
                    invalid = true;
                    return;
                }
                total += value;
            });
        totalEl.textContent = `Total: ${Math.round(total)}%`;
        if (!invalid && Math.abs(total - 100) < 0.01) {
            if (errorEl) {
                errorEl.textContent = "";
            }
            return true;
        }
        if (errorEl) {
            errorEl.textContent = invalid
                ? "Enter a percent (0-100) for every output."
                : `Total percent must equal 100%. Current total: ${Math.round(total)}%.`;
        }
        return false;
    }

    function setSplitterRouteDestination(portId, asset) {
        if (!asset || !Number.isFinite(portId)) {
            return;
        }
        const row = splitterRoutePanel?.querySelector(
            `.splitter-route-row[data-output-port-id="${portId}"]`,
        );
        if (!row) {
            return;
        }
        row.dataset.dest = `${asset.kind.toUpperCase()}:${asset.id}`;
        const destEl = row.querySelector("[data-route-dest]");
        if (destEl) {
            destEl.textContent = ctx.formatAssetLabel(asset.kind, asset.id);
            destEl.classList.add("is-set");
        }
    }

    function clearSplitterRouteDestination(row) {
        if (!row) {
            return;
        }
        row.dataset.dest = "";
        const destEl = row.querySelector("[data-route-dest]");
        if (destEl) {
            destEl.textContent = "Drag to map";
            destEl.classList.remove("is-set");
        }
    }

    function bindSplitterRouteDragHandlers(container) {
        updateSplitterRouteHint();
        const chips = container.querySelectorAll("[data-route-output]");
        chips.forEach((chip) => {
            chip.addEventListener("dragstart", (event) => {
                if (chip.getAttribute("aria-disabled") === "true") {
                    return;
                }
                const portId = Number(chip.getAttribute("data-route-output"));
                const outputNo = Number(chip.getAttribute("data-output-no"));
                if (!Number.isFinite(portId) || !Number.isFinite(outputNo)) {
                    return;
                }
                splitterRouteDrag = {
                    portId,
                    outputNo,
                    hoverAsset: null,
                };
                if (event.dataTransfer) {
                    event.dataTransfer.effectAllowed = "copy";
                    event.dataTransfer.setData("text/output", String(outputNo));
                    event.dataTransfer.setData("text/plain", String(outputNo));
                }
                ctx.map?.dragPan?.disable();
                updateSplitterRouteHint(
                    `Drag output ${outputNo} to a destination asset.`,
                    "active",
                );
            });
            chip.addEventListener("dragend", () => {
                splitterRouteDrag = null;
                ctx.updateDistributionHover(null);
                ctx.map?.dragPan?.enable();
                updateSplitterRouteHint();
            });
        });

        const clears = container.querySelectorAll("[data-route-clear]");
        clears.forEach((btn) => {
            btn.onclick = () => {
                const row = btn.closest(".splitter-route-row");
                if (!row) {
                    return;
                }
                clearSplitterRouteDestination(row);
            };
        });

        const percentInputs = container.querySelectorAll("[data-route-percent]");
        percentInputs.forEach((input) => {
            input.addEventListener("input", () => {
                updateSplitterRouteTotals();
            });
        });

        updateSplitterRouteTotals();
    }

    function activateSplitterRouteDropZone() {
        if (
            !ctx.map ||
            splitterRouteDropHandlers ||
            (typeof ctx.isDistributionDropActive === "function" &&
                ctx.isDistributionDropActive())
        ) {
            return;
        }
        const canvas = ctx.map.getCanvasContainer();
        const onDragOver = (event) => {
            if (!splitterRouteDrag) {
                return;
            }
            event.preventDefault();
            const point = ctx.getMapPointFromEvent(event);
            if (!point) {
                splitterRouteDrag.hoverAsset = null;
                ctx.updateDistributionHover(null);
                updateSplitterRouteHint("Drag over a visible asset to assign.");
                return;
            }
            const asset = ctx.getAssetFromPoint(point);
            if (!asset) {
                splitterRouteDrag.hoverAsset = null;
                ctx.updateDistributionHover(null);
                updateSplitterRouteHint("Drop on an asset pin to assign.");
                return;
            }
            splitterRouteDrag.hoverAsset = asset;
            ctx.updateDistributionHover(asset);
            updateSplitterRouteHint(
                `Drop to assign output ${splitterRouteDrag.outputNo} to ${ctx.formatAssetLabel(
                    asset.kind,
                    asset.id,
                )}.`,
                "active",
            );
        };
        const onDrop = (event) => {
            if (!splitterRouteDrag) {
                return;
            }
            event.preventDefault();
            const point = ctx.getMapPointFromEvent(event);
            if (!point && !splitterRouteDrag.hoverAsset) {
                updateSplitterRouteHint(
                    "Drop on an asset pin to assign.",
                    "warn",
                );
                return;
            }
            const asset =
                (point &&
                    ctx.getAssetFromPoint(point, { allowDataFallback: true })) ||
                splitterRouteDrag.hoverAsset;
            if (!asset) {
                ctx.updateDistributionHover(null);
                updateSplitterRouteHint(
                    "Drop on an asset pin to assign.",
                    "warn",
                );
                return;
            }
            const current = ctx.getCurrentAssetEndpoint();
            if (
                current &&
                String(current.type).toUpperCase() ===
                    String(asset.kind).toUpperCase() &&
                Number(current.id) === Number(asset.id)
            ) {
                ctx.updateDistributionHover(null);
                updateSplitterRouteHint(
                    "Destination cannot be the same as the current asset.",
                    "warn",
                );
                return;
            }
            setSplitterRouteDestination(splitterRouteDrag.portId, asset);
            ctx.updateDistributionHover(null);
            updateSplitterRouteHint(
                `Assigned output ${splitterRouteDrag.outputNo} to ${ctx.formatAssetLabel(
                    asset.kind,
                    asset.id,
                )}.`,
                "success",
            );
        };
        const onDragLeave = () => {
            ctx.updateDistributionHover(null);
            updateSplitterRouteHint();
        };
        canvas.addEventListener("dragover", onDragOver);
        canvas.addEventListener("drop", onDrop);
        canvas.addEventListener("dragleave", onDragLeave);
        splitterRouteDropHandlers = { canvas, onDragOver, onDrop, onDragLeave };
    }

    function deactivateSplitterRouteDropZone() {
        if (!splitterRouteDropHandlers) {
            return;
        }
        const { canvas, onDragOver, onDrop, onDragLeave } =
            splitterRouteDropHandlers;
        canvas.removeEventListener("dragover", onDragOver);
        canvas.removeEventListener("drop", onDrop);
        canvas.removeEventListener("dragleave", onDragLeave);
        splitterRouteDropHandlers = null;
        splitterRouteDrag = null;
        ctx.updateDistributionHover(null);
        ctx.map?.dragPan?.enable();
    }

    function closeSplitterRoutePanel(options = {}) {
        const reopenCabinet = !!options.reopenCabinet;
        const keepMap = !!options.keepMap;
        deactivateSplitterRouteDropZone();
        if (splitterRoutePanel) {
            splitterRoutePanel.remove();
            splitterRoutePanel = null;
        }
        if (splitterRouteStandaloneActive && !keepMap) {
            document.body.classList.remove("map-distribute-active");
            splitterRouteStandaloneActive = false;
        }
        if (reopenCabinet && ctx.openCabinetModal) {
            const data = ctx.getCabinetReopenData?.();
            if (data?.data) {
                ctx.openCabinetModal(data.data, data.mode || "site");
            }
        }
    }

    async function openSplitterOutputRouting(closureId, splitterId) {
        ctx.logUiEvent?.("splitter_route_open", {
            closureId,
            splitterId,
        });
        clearBranchConnectionMappings();
        if (!ctx.map) {
            await ctx.showAlert("Open the map view to route splitter outputs.", {
                title: "Map required",
                tone: "info",
                confirmText: "OK",
            });
            return;
        }
        if (typeof ctx.isRoutingBusy === "function" && ctx.isRoutingBusy()) {
            await ctx.showAlert("Finish the current routing first.", {
                title: "Routing in progress",
                tone: "info",
                confirmText: "OK",
            });
            return;
        }
        const closures = ctx.getCabinetClosures();
        const closure = closures.find((item) => item.id === closureId);
        if (!closure) {
            await ctx.showAlert("Box not found in the current cabinet.", {
                title: "Routing unavailable",
                tone: "info",
                confirmText: "OK",
            });
            return;
        }
        const splitter = (closure.splitters || []).find(
            (item) => item.id === splitterId,
        );
        if (!splitter) {
            await ctx.showAlert("Splitter not found in this box.", {
                title: "Routing unavailable",
                tone: "info",
                confirmText: "OK",
            });
            return;
        }
        const outputs = ctx.getSplitterOutputPorts(splitter).map((port) => {
            const customer = port.customer || {};
            const hasAssignedCustomer = Boolean(
                customer.name || customer.username || customer.external_id,
            );
            return {
                portId: port.id,
                portNo: port.port_no,
                connected:
                    ctx.isPortConnected("SPLITTER_PORT", port.id) ||
                    hasAssignedCustomer,
                percent: (() => {
                    const conn = ctx.findConnectionForPort?.("SPLITTER_PORT", port.id);
                    const pct = conn?.note
                        ? ctx.parsePercentFromNote?.(conn.note)
                        : null;
                    if (Number.isFinite(pct)) {
                        return pct;
                    }
                    const mapped = Number(port?.strength_percent);
                    return Number.isFinite(mapped) ? mapped : 0;
                })(),
            };
        });
        if (!outputs.length) {
            await ctx.showAlert("This splitter has no output ports.", {
                title: "No outputs",
                tone: "info",
                confirmText: "OK",
            });
            return;
        }
        const preferredInputContext = getSplitterInputFiberContext(splitter);

        const reopenData = ctx.getCabinetReopenData?.();
        const cabinetModal = document.getElementById("cabinet-modal");
        const wasCabinetOpen = !!cabinetModal?.classList.contains("is-open");
        if (wasCabinetOpen && ctx.closeCabinetModal) {
            ctx.closeCabinetModal();
        }

        const mapEl = document.getElementById("map");
        if (!mapEl) {
            await ctx.showAlert("Map view is not available here.", {
                title: "Map not visible",
                tone: "info",
                confirmText: "OK",
            });
            return;
        }
        if (document.body?.classList.contains("cabinet-standalone")) {
            document.body.classList.add("map-distribute-active");
            splitterRouteStandaloneActive = true;
        }
        if (splitterRoutePanel) {
            splitterRoutePanel.remove();
        }
        splitterRoutePanel = document.createElement("div");
        splitterRoutePanel.id = "map-splitter-route-panel";
        splitterRoutePanel.className = "map-planner is-open";
        splitterRoutePanel.innerHTML = renderSplitterRoutePanelMarkup({
            closureName: ctx.formatClosureLabel(closure),
            splitter,
            outputs,
            showBack: wasCabinetOpen && !!reopenData,
        });
        mapEl.appendChild(splitterRoutePanel);
        const mapRect = mapEl.getBoundingClientRect();
        if (!mapRect.width || !mapRect.height) {
            await ctx.showAlert("Map is hidden. Close the cabinet to route outputs.", {
                title: "Map not visible",
                tone: "info",
                confirmText: "OK",
            });
        }
        window.requestAnimationFrame(() => {
            ctx.map.resize();
        });

        activateSplitterRouteDropZone();
        bindSplitterRouteDragHandlers(splitterRoutePanel);

        const backBtn = splitterRoutePanel.querySelector("#splitter-route-back");
        const closeBtn = splitterRoutePanel.querySelector("#splitter-route-close");
        const cancelBtn = splitterRoutePanel.querySelector("#splitter-route-cancel");
        const saveBtn = splitterRoutePanel.querySelector("#splitter-route-save");

        if (backBtn) {
            backBtn.onclick = () => closeSplitterRoutePanel({ reopenCabinet: true });
        }
        if (closeBtn) {
            closeBtn.onclick = () => closeSplitterRoutePanel();
        }
        if (cancelBtn) {
            cancelBtn.onclick = () => closeSplitterRoutePanel();
        }
        if (!saveBtn) {
            return;
        }
        saveBtn.onclick = async () => {
            const rows = Array.from(
                splitterRoutePanel.querySelectorAll(
                    ".splitter-route-row[data-output-port-id]",
                ),
            );
            const totalsOk = updateSplitterRouteTotals();
            if (!totalsOk) {
                await ctx.showAlert("Splitter output percents must total 100%.", {
                    title: "Invalid percent",
                    tone: "danger",
                    confirmText: "OK",
                });
                return;
            }
            const selected = [];
            for (const row of rows) {
                const portId = Number(row.getAttribute("data-output-port-id"));
                const outputNo = Number(
                    row
                        .querySelector("[data-output-no]")
                        ?.getAttribute("data-output-no") || "",
                );
                const destValue = row.dataset.dest || "";
                const dest = ctx.parseAssetValue(destValue);
                const percent = Number(
                    row.querySelector("[data-route-percent]")?.value || "",
                );
                if (!Number.isFinite(percent) || percent < 0 || percent > 100) {
                    await ctx.showAlert("Enter a percent between 0 and 100 for every output.", {
                        title: "Invalid percent",
                        tone: "danger",
                        confirmText: "OK",
                    });
                    return;
                }
                if (!dest) {
                    continue;
                }
                selected.push({
                    portId,
                    portNo:
                        Number.isFinite(outputNo) && outputNo > 0
                            ? outputNo
                            : portId,
                    dest,
                    percent,
                });
            }
            if (!selected.length) {
                await ctx.showAlert("Select at least one destination to continue.", {
                    title: "No destinations",
                    tone: "info",
                    confirmText: "OK",
                });
                return;
            }
            ctx.logUiEvent?.("splitter_route_start", {
                closureId,
                splitterId,
                outputs: selected.map((item) => item.portId),
            });

            const start = ctx.getCurrentAssetEndpoint();
            const reusablePools = collectAvailableExistingFiberPools(selected, {
                start,
            });
            const reuseFiberMap = new Map();
            const branchFallbackLabels = [];
            if (reusablePools.inventoryByOutput.size > 0) {
                clearBranchConnectionMappings();

                const usedFiberIds = new Set();
                const preferredIdentity = buildFiberIdentity({
                    tube_no: preferredInputContext?.tubeNo,
                    local_no: preferredInputContext?.localNo,
                });
                const preferredIdentityKey =
                    buildFiberIdentityKey(preferredIdentity);

                for (const output of selected) {
                    const outputPortId = Number(output?.portId);
                    if (!Number.isFinite(outputPortId) || outputPortId <= 0) {
                        continue;
                    }
                    const inventoryState =
                        reusablePools.inventoryByOutput.get(outputPortId) || null;
                    if (!inventoryState?.hasCable) {
                        continue;
                    }
                    const rows = Array.isArray(inventoryState.rows)
                        ? inventoryState.rows
                        : [];
                    const availableRows = rows.filter(
                        (row) =>
                            String(row?.status || "").trim().toUpperCase() ===
                                "AVAILABLE" &&
                            !usedFiberIds.has(Number(row?.fiberId)),
                    );
                    if (!availableRows.length) {
                        const destinationLabel = output?.dest
                            ? ctx.formatAssetLabel(
                                  String(output.dest.type || "").toLowerCase(),
                                  output.dest.id,
                              )
                            : "destination";
                        branchFallbackLabels.push(
                            `Out ${Number(output?.portNo) || outputPortId} -> ${destinationLabel}`,
                        );
                        continue;
                    }

                    const outputNo = Number(output?.portNo) || outputPortId;
                    const destinationLabel = output?.dest
                        ? ctx.formatAssetLabel(
                              String(output.dest.type || "").toLowerCase(),
                              output.dest.id,
                          )
                        : "Destination";
                    const cableNames = Array.from(
                        new Set(
                            availableRows
                                .map((row) => String(row?.cableName || "").trim())
                                .filter(Boolean),
                        ),
                    );
                    const defaultChoice =
                        getContinueConnectionMode() === CONTINUE_MODE_NEW_SPECS
                            ? SPLITTER_ROUTE_CHOICE_REUSE_MANUAL
                            : SPLITTER_ROUTE_CHOICE_REUSE_AUTO;
                    const routeChoice = await promptSplitterRouteStrategy({
                        openFormModal: ctx.openFormModal,
                        closeFormModal: ctx.closeFormModal,
                        escapeHtml: ctx.escapeHtml,
                        outputLabel: `Output ${outputNo}`,
                        destinationLabel,
                        cableNames,
                        availableCount: availableRows.length,
                        defaultChoice,
                    });
                    if (!routeChoice) {
                        return;
                    }
                    if (routeChoice === SPLITTER_ROUTE_CHOICE_NEW_BRANCH) {
                        continue;
                    }

                    const continueMode =
                        routeChoice === SPLITTER_ROUTE_CHOICE_REUSE_MANUAL
                            ? CONTINUE_MODE_NEW_SPECS
                            : CONTINUE_MODE_SAME_SPECS;
                    setContinueConnectionMode(continueMode);

                    let picked = null;
                    if (
                        continueMode === CONTINUE_MODE_SAME_SPECS &&
                        preferredIdentityKey
                    ) {
                        picked = selectAutoSameSpecsFiber(availableRows, preferredIdentity, {
                            usedFiberIds,
                            preferredCableId: preferredInputContext?.cableId || null,
                        });
                    }

                    if (!picked) {
                        const cableLabel = (() => {
                            if (!cableNames.length) {
                                return "cable";
                            }
                            if (cableNames.length === 1) {
                                return `Cable ${cableNames[0]}`;
                            }
                            return "matching cables";
                        })();
                        const sourcePreview = preferredIdentityKey
                            ? `From: Splitter ${splitterId} Branch Out ${outputNo} (Tube ${preferredIdentity.tubeNo} / Core ${preferredIdentity.coreNo}) -> To: ${destinationLabel} ${cableLabel} Tube/Core`
                            : `From: Splitter ${splitterId} Branch Out ${outputNo} -> To: ${destinationLabel} ${cableLabel} Tube/Core`;

                        picked = await promptDestinationFiberSelection({
                            openFormModal: ctx.openFormModal,
                            closeFormModal: ctx.closeFormModal,
                            showAlert: ctx.showAlert,
                            escapeHtml: ctx.escapeHtml,
                            rows: availableRows,
                            usedFiberIds,
                            title: "Select Continued Core",
                            subtitle:
                                routeChoice ===
                                SPLITTER_ROUTE_CHOICE_REUSE_MANUAL
                                    ? "Choose the exact continued core to splice this branch onto."
                                    : "Choose the continued core to use for this branch.",
                            destinationLabel,
                            sourcePreview,
                        });
                        if (!picked) {
                            return;
                        }
                    }

                    usedFiberIds.add(Number(picked.fiberId));
                    reuseFiberMap.set(outputPortId, {
                        fiberId: picked.fiberId,
                        cableId: picked.cableId,
                    });
                    setBranchConnectionMapping(outputPortId, {
                        mode: continueMode,
                        from: {
                            towerId: Number(start?.id) || null,
                            boxId: Number(closureId) || null,
                            splitterId: Number(splitterId) || null,
                            branchId: outputPortId,
                            originalFiberRef: preferredIdentityKey
                                ? {
                                      tubeNo: preferredIdentity.tubeNo,
                                      coreNo: preferredIdentity.coreNo,
                                  }
                                : null,
                        },
                        to: {
                            towerId: Number(output?.dest?.id) || null,
                            cableId: Number(picked.cableId) || null,
                            tubeNo: Number(picked.tubeNo) || null,
                            coreNo: Number(picked.coreNo) || null,
                            fiberId: Number(picked.fiberId) || null,
                        },
                    });
                }
            }

            const forcedBranchLabels = Array.from(
                new Set([
                    ...branchFallbackLabels,
                    ...reusablePools.blockedByNoFree.map((item) => {
                        const dest = item?.dest || null;
                        if (!dest) {
                            return `Out ${item.outputNo}`;
                        }
                        return `Out ${item.outputNo} -> ${ctx.formatAssetLabel(
                            String(dest.type || "").toLowerCase(),
                            dest.id,
                        )}`;
                    }),
                ]),
            ).filter(Boolean);
            if (forcedBranchLabels.length) {
                await ctx.showAlert(
                    `No suitable continued core was available for: ${forcedBranchLabels.join(
                        ", ",
                    )}. A new branch cable will be created for those outputs.`,
                    {
                        title: "New branch required",
                        tone: "info",
                        confirmText: "OK",
                    },
                );
            }

            const outputsNeedingRoute = selected.filter(
                (item) => !reuseFiberMap.has(Number(item?.portId)),
            );

            setState({
                closureId,
                splitterId,
                outputs: selected,
                destCableMap: new Map(),
                reuseFiberMap,
            });

            const usedNames = new Set(ctx.getExistingCableNames());
            const makeJobName = () => {
                const name =
                    typeof ctx.nextCableName === "function"
                        ? ctx.nextCableName(Array.from(usedNames))
                        : ctx.nextIncrementalName(
                              "CBL",
                              Array.from(usedNames),
                              { maxDigits: 5 },
                          );
                usedNames.add(name);
                return name;
            };
            const jobs = outputsNeedingRoute.map((output) => {
                const destLabel = ctx.formatAssetLabel(
                    output.dest.type.toLowerCase(),
                    output.dest.id,
                );
                return {
                    name: makeJobName(),
                    start,
                    end: output.dest,
                    endLabel: destLabel,
                    customTubes: [{ tube_no: 1, cores: 1 }],
                    onCreated: (cableId) => {
                        const state = getState();
                        state?.destCableMap.set(output.portId, cableId);
                    },
                };
            });

            const keepMap =
                document.body?.classList.contains("cabinet-standalone") || false;
            closeSplitterRoutePanel({ keepMap });
            if (!jobs.length) {
                await applySplitterRouteConnections(getState());
                return;
            }
            await ctx.showAlert(
                "Start drawing each cable route. When you finish one, the next output will start automatically.",
                {
                    title: "Output routing",
                    tone: "info",
                    confirmText: "Start",
                },
            );
            ctx.queueCableJobs(jobs);
        };
    }

    async function applySplitterRouteConnections(state) {
        if (!state) {
            return;
        }
        const { closureId, outputs, destCableMap, reuseFiberMap } = state;
        for (const output of outputs) {
            const outputPortId = Number(output?.portId);
            const reusable = reuseFiberMap?.get?.(outputPortId) || null;
            let destFiber = null;

            if (Number.isFinite(Number(reusable?.fiberId))) {
                const fiberId = Number(reusable.fiberId);
                if (
                    typeof ctx.canAcceptConnection === "function" &&
                    !ctx.canAcceptConnection("FIBER", fiberId, "SPLITTER_PORT")
                ) {
                    await ctx.showAlert(
                        "A reused destination fiber is no longer available. Reopen routing and try again.",
                        {
                            title: "Destination unavailable",
                            tone: "danger",
                            confirmText: "OK",
                        },
                    );
                    continue;
                }
                destFiber = { id: fiberId };
            } else {
                const cableId = destCableMap.get(outputPortId);
                if (!cableId) {
                    continue;
                }
                const data = await ctx.api(`/api/cables/${cableId}`);
                const fibers = (data.fibers || [])
                    .slice()
                    .sort((a, b) => Number(a.fiber_no) - Number(b.fiber_no));
                destFiber = fibers[0] || null;
            }
            if (!destFiber) {
                await ctx.showAlert("No fibers found in the routed cable.", {
                    title: "Routing failed",
                    tone: "danger",
                    confirmText: "OK",
                });
                continue;
            }
            try {
                await ctx.assignFiberToClosure(closureId, destFiber);
            } catch (err) {
                console.error(err);
                await ctx.showAlert("Failed to assign routed fiber to the box.", {
                    title: "Assignment failed",
                    tone: "danger",
                    confirmText: "OK",
                });
                continue;
            }
            try {
                await ctx.connectEndpoints(
                    { type: "SPLITTER_PORT", id: output.portId },
                    { type: "FIBER", id: destFiber.id },
                    Number.isFinite(output.percent)
                        ? `Power: ${output.percent}%`
                        : null,
                    ctx.DEFAULT_CONN_COLOR,
                );
            } catch (err) {
                console.error(err);
                await ctx.showAlert("Failed to connect splitter output.", {
                    title: "Connection failed",
                    tone: "danger",
                    confirmText: "OK",
                });
            }
        }
        await ctx.reloadCabinetAfterAssignment();
        setState(null);
        clearBranchConnectionMappings();
        ctx.logUiEvent?.("splitter_route_complete", {
            closureId,
            outputs: outputs?.length || 0,
        });
        if (
            document.body?.classList.contains("cabinet-standalone") &&
            splitterRouteStandaloneActive
        ) {
            document.body.classList.remove("map-distribute-active");
            splitterRouteStandaloneActive = false;
            ctx.openCurrentCabinetModal?.();
            window.requestAnimationFrame(() => {
                ctx.map?.resize?.();
            });
        }
    }

    return {
        openSplitterOutputRouting,
        applySplitterRouteConnections,
        deactivateSplitterRouteDropZone,
    };
}
