export function createSplitterRouting(ctx) {
    let splitterRouteDrag = null;
    let splitterRouteDropHandlers = null;

    const getState = () =>
        typeof ctx.getSplitterRouteState === "function"
            ? ctx.getSplitterRouteState()
            : null;
    const setState = (state) => {
        if (typeof ctx.setSplitterRouteState === "function") {
            ctx.setSplitterRouteState(state);
        }
    };

    function renderSplitterRouteMarkup(options = {}) {
        const closureName = options.closureName || "Box";
        const splitter = options.splitter || {};
        const rows = (options.outputs || [])
            .map((output) => {
                const disabled = output.connected ? " is-disabled" : "";
                const draggable = output.connected ? "false" : "true";
                const status = output.connected ? "Connected" : "Drag to map";
                return `
          <div class="splitter-route-row" data-output-port-id="${output.portId}">
            <button class="splitter-route-chip${disabled}" type="button" draggable="${draggable}" data-route-output="${output.portId}" data-output-no="${output.portNo}"${output.connected ? " aria-disabled=\"true\"" : ""}>
              Out ${output.portNo}
            </button>
            <div class="splitter-route-dest" data-route-dest>${status}</div>
            <button class="btn btn-ghost splitter-route-clear" type="button" data-route-clear${output.connected ? " disabled" : ""}>Clear</button>
          </div>
        `;
            })
            .join("");

        return `
      <div class="form-card asset-form asset-form--modal">
        <div class="form-head">
          <div>
            <div class="form-title">Route splitter outputs</div>
            <div class="form-subtitle">Drag output chips onto map assets to route.</div>
          </div>
          <span class="form-chip">Splitter ${ctx.escapeHtml(splitter.ratio || "")}</span>
        </div>
        <div class="form-hint">Box: ${ctx.escapeHtml(closureName)}</div>
        <div class="form-hint" id="splitter-route-hint">Drag outputs onto map pins.</div>
        <div class="splitter-output-list">
          ${rows}
        </div>
        <div class="form-hint">Outputs that are already connected cannot be routed.</div>
        <div class="panel-actions">
          <button class="btn" id="splitter-route-save" type="button">Start routing</button>
          <button class="btn btn-ghost" id="splitter-route-cancel" type="button">Cancel</button>
        </div>
      </div>
    `;
    }

    function updateSplitterRouteHint(text, tone = "default") {
        const hint = document.getElementById("splitter-route-hint");
        if (!hint) {
            return;
        }
        hint.textContent = text || "Drag outputs onto map pins.";
        hint.dataset.tone = tone;
    }

    function setSplitterRouteDestination(portId, asset) {
        if (!asset || !Number.isFinite(portId)) {
            return;
        }
        const row = document.querySelector(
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

    function bindSplitterRouteDragHandlers() {
        updateSplitterRouteHint();
        const chips = document.querySelectorAll("[data-route-output]");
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

        const clears = document.querySelectorAll("[data-route-clear]");
        clears.forEach((btn) => {
            btn.onclick = () => {
                const row = btn.closest(".splitter-route-row");
                if (!row) {
                    return;
                }
                clearSplitterRouteDestination(row);
            };
        });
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

    async function openSplitterOutputRouting(closureId, splitterId) {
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
            return;
        }
        const splitter = (closure.splitters || []).find(
            (item) => item.id === splitterId,
        );
        if (!splitter) {
            return;
        }
        const outputs = ctx.getSplitterOutputPorts(splitter).map((port) => ({
            portId: port.id,
            portNo: port.port_no,
            connected: ctx.isPortConnected("SPLITTER_PORT", port.id),
        }));
        if (!outputs.length) {
            await ctx.showAlert("This splitter has no output ports.", {
                title: "No outputs",
                tone: "info",
                confirmText: "OK",
            });
            return;
        }

        ctx.openFormModal({
            eyebrow: "Routing",
            title: "Route outputs",
            content: renderSplitterRouteMarkup({
                closureName: ctx.formatClosureLabel(closure),
                splitter,
                outputs,
            }),
            onClose: () => {
                deactivateSplitterRouteDropZone();
                splitterRouteDrag = null;
            },
        });

        activateSplitterRouteDropZone();

        const saveBtn = document.getElementById("splitter-route-save");
        const cancelBtn = document.getElementById("splitter-route-cancel");
        bindSplitterRouteDragHandlers();
        if (cancelBtn) {
            cancelBtn.onclick = () => ctx.closeFormModal();
        }
        if (!saveBtn) {
            return;
        }
        saveBtn.onclick = async () => {
            const rows = Array.from(
                document.querySelectorAll(
                    ".splitter-route-row[data-output-port-id]",
                ),
            );
            const selected = [];
            for (const row of rows) {
                const portId = Number(row.getAttribute("data-output-port-id"));
                const destValue = row.dataset.dest || "";
                const dest = ctx.parseAssetValue(destValue);
                if (!dest) {
                    continue;
                }
                selected.push({ portId, dest });
            }
            if (!selected.length) {
                await ctx.showAlert("Select at least one destination to continue.", {
                    title: "No destinations",
                    tone: "info",
                    confirmText: "OK",
                });
                return;
            }

            setState({
                closureId,
                splitterId,
                outputs: selected,
                destCableMap: new Map(),
            });

            const usedNames = new Set(ctx.getExistingCableNames());
            const makeJobName = () => {
                const name = ctx.nextIncrementalName(
                    "Cable",
                    Array.from(usedNames),
                    {
                        maxDigits: 5,
                    },
                );
                usedNames.add(name);
                return name;
            };
            const start = ctx.getCurrentAssetEndpoint();
            const jobs = selected.map((output) => {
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

            deactivateSplitterRouteDropZone();
            ctx.closeFormModal({ skipOnClose: true });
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
        const { closureId, outputs, destCableMap } = state;
        for (const output of outputs) {
            const cableId = destCableMap.get(output.portId);
            if (!cableId) {
                continue;
            }
            const data = await ctx.api(`/api/cables/${cableId}`);
            const fibers = (data.fibers || [])
                .slice()
                .sort((a, b) => Number(a.fiber_no) - Number(b.fiber_no));
            const destFiber = fibers[0];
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
                    null,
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
    }

    return {
        openSplitterOutputRouting,
        applySplitterRouteConnections,
        deactivateSplitterRouteDropZone,
    };
}
