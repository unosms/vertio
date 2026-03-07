import {
    CONTINUE_MODE_NEW_SPECS,
    CONTINUE_MODE_SAME_SPECS,
    DEST_FIBER_STATUS_AVAILABLE,
} from "../services/fiberConnections.js";

export const SPLITTER_ROUTE_CHOICE_REUSE_AUTO = "REUSE_AUTO";
export const SPLITTER_ROUTE_CHOICE_REUSE_MANUAL = "REUSE_MANUAL";
export const SPLITTER_ROUTE_CHOICE_NEW_BRANCH = "NEW_BRANCH";

function escapeWith(escapeHtml, value) {
    if (typeof escapeHtml === "function") {
        return escapeHtml(value);
    }
    return String(value ?? "");
}

function formatStatusClass(status) {
    const normalized = String(status || "").trim().toUpperCase();
    if (normalized === "AVAILABLE") {
        return "is-available";
    }
    if (normalized === "OCCUPIED") {
        return "is-occupied";
    }
    return "is-reserved";
}

function renderContinueModeMarkup(options = {}) {
    const escapeHtml = options.escapeHtml;
    const defaultMode =
        String(options.defaultMode || CONTINUE_MODE_SAME_SPECS)
            .trim()
            .toUpperCase() === CONTINUE_MODE_NEW_SPECS
            ? CONTINUE_MODE_NEW_SPECS
            : CONTINUE_MODE_SAME_SPECS;

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Continue To Destination</div>
              <div class="form-subtitle">Choose how destination core mapping should be resolved.</div>
            </div>
            <span class="form-chip">Mapping Mode</span>
          </div>
          <div class="form-body">
            <div class="form-field">
              <label class="form-toggle">
                <input type="radio" name="continue-cable-mode" value="${CONTINUE_MODE_SAME_SPECS}"${
                    defaultMode === CONTINUE_MODE_SAME_SPECS ? " checked" : ""
                } />
                Continue with same specs (auto)
              </label>
              <div class="form-hint">Auto-map to the same tube/core identity when possible.</div>
            </div>
            <div class="form-field">
              <label class="form-toggle">
                <input type="radio" name="continue-cable-mode" value="${CONTINUE_MODE_NEW_SPECS}"${
                    defaultMode === CONTINUE_MODE_NEW_SPECS ? " checked" : ""
                } />
                Continue with new specs (manual select)
              </label>
              <div class="form-hint">Select destination cores manually in the next step.</div>
            </div>
            <div class="form-actions">
              <button class="btn" id="continue-mode-choose" type="button">Continue</button>
              <button class="btn btn-ghost" id="continue-mode-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderDestinationFiberRows(rows = [], options = {}) {
    const escapeHtml = options.escapeHtml;
    const usedFiberIds =
        options.usedFiberIds instanceof Set ? options.usedFiberIds : new Set();

    const groupedByCable = new Map();
    (Array.isArray(rows) ? rows : []).forEach((row) => {
        const cableId = Number(row?.cableId);
        if (!Number.isFinite(cableId) || cableId <= 0) {
            return;
        }
        if (!groupedByCable.has(cableId)) {
            groupedByCable.set(cableId, {
                cableId,
                cableName: row?.cableName || `Cable ${cableId}`,
                tubeMap: new Map(),
            });
        }
        const cable = groupedByCable.get(cableId);
        const tubeNo = Number(row?.tubeNo);
        const tubeKey = Number.isFinite(tubeNo) && tubeNo > 0 ? tubeNo : -1;
        if (!cable.tubeMap.has(tubeKey)) {
            cable.tubeMap.set(tubeKey, []);
        }
        cable.tubeMap.get(tubeKey).push(row);
    });

    const cableBlocks = Array.from(groupedByCable.values())
        .sort((left, right) => left.cableName.localeCompare(right.cableName))
        .map((cable, cableIndex) => {
            const tubeBlocks = Array.from(cable.tubeMap.entries())
                .sort((left, right) => Number(left[0]) - Number(right[0]))
                .map(([tubeNo, tubeRows], tubeIndex) => {
                    const tubeLabel = tubeNo > 0 ? `Tube ${tubeNo}` : "Tube -";
                    const rowHtml = tubeRows
                        .map((row) => {
                            const fiberId = Number(row?.fiberId);
                            const status = String(row?.status || "").trim().toUpperCase();
                            const isAlreadyUsed = usedFiberIds.has(fiberId);
                            const selectable =
                                status === DEST_FIBER_STATUS_AVAILABLE && !isAlreadyUsed;
                            const disabled = selectable ? "" : " disabled";
                            const statusText = isAlreadyUsed ? "RESERVED" : status;
                            const statusClass = formatStatusClass(statusText);
                            const coreLabel = Number.isFinite(Number(row?.coreNo))
                                ? `Core ${row.coreNo}`
                                : "Core -";
                            const coreColor = row?.coreColor
                                ? ` [${row.coreColor}]`
                                : "";
                            const searchText = `${cable.cableName} ${tubeLabel} ${coreLabel} ${row?.tubeColor || ""} ${row?.coreColor || ""} ${statusText}`
                                .toLowerCase()
                                .trim();
                            return `
                              <label class="continue-core-picker__item" data-destination-fiber-item data-search="${escapeWith(
                                  escapeHtml,
                                  searchText,
                              )}">
                                <input type="radio" name="destination-fiber-id" data-destination-fiber-input value="${fiberId}"${disabled} />
                                <span class="continue-core-picker__item-token">
                                  ${escapeWith(escapeHtml, `${coreLabel}${coreColor}`)}
                                  <span class="chip ${statusClass}">${escapeWith(
                                      escapeHtml,
                                      statusText,
                                  )}</span>
                                </span>
                              </label>
                            `;
                        })
                        .join("");

                    return `
                      <details class="continue-core-picker__tube"${
                          cableIndex === 0 && tubeIndex === 0 ? " open" : ""
                      }>
                        <summary class="continue-core-picker__tube-summary">
                          <span class="continue-core-picker__tube-title">${escapeWith(
                              escapeHtml,
                              tubeLabel,
                          )}</span>
                          <span class="continue-core-picker__tube-meta">${tubeRows.length} cores</span>
                        </summary>
                        <div class="continue-core-picker__tube-list">${rowHtml}</div>
                      </details>
                    `;
                })
                .join("");

            return `
              <section class="continue-destination-cable">
                <div class="form-label">${escapeWith(
                    escapeHtml,
                    cable.cableName,
                )}</div>
                <div class="continue-core-picker__list">${tubeBlocks}</div>
              </section>
            `;
        })
        .join("");

    return cableBlocks || '<div class="small">No destination fibers found.</div>';
}

function renderDestinationFiberMarkup(options = {}) {
    const escapeHtml = options.escapeHtml;
    const sourcePreview = options.sourcePreview || "";
    const title = options.title || "Select Destination Core";
    const subtitle =
        options.subtitle || "Pick one destination core for this branch.";
    const eyebrow = options.eyebrow || "Core Mapping";

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">${escapeWith(escapeHtml, title)}</div>
              <div class="form-subtitle">${escapeWith(escapeHtml, subtitle)}</div>
            </div>
            <span class="form-chip">${escapeWith(escapeHtml, eyebrow)}</span>
          </div>
          <div class="form-body">
            <div class="form-field">
              <div class="form-hint">${escapeWith(escapeHtml, sourcePreview)}</div>
            </div>
            <div class="continue-core-picker">
              <div class="continue-core-picker__toolbar">
                <input id="continue-destination-filter" type="search" placeholder="Filter cable/tube/core/color/status..." />
                <span class="chip" id="continue-destination-selected">No core selected</span>
              </div>
              <div id="continue-destination-list">
                ${renderDestinationFiberRows(options.rows, options)}
              </div>
            </div>
            <div class="form-actions">
              <button class="btn" id="continue-destination-connect" type="button">Connect</button>
              <button class="btn btn-ghost" id="continue-destination-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderSplitterRouteStrategyMarkup(options = {}) {
    const escapeHtml = options.escapeHtml;
    const outputLabel = options.outputLabel || "Output";
    const destinationLabel = options.destinationLabel || "Destination";
    const cableNames = Array.isArray(options.cableNames)
        ? options.cableNames.filter(Boolean)
        : [];
    const availableCount = Number.isFinite(Number(options.availableCount))
        ? Math.max(0, Number(options.availableCount))
        : 0;
    const defaultChoice = (() => {
        const normalized = String(options.defaultChoice || "")
            .trim()
            .toUpperCase();
        if (normalized === SPLITTER_ROUTE_CHOICE_REUSE_MANUAL) {
            return SPLITTER_ROUTE_CHOICE_REUSE_MANUAL;
        }
        if (normalized === SPLITTER_ROUTE_CHOICE_NEW_BRANCH) {
            return SPLITTER_ROUTE_CHOICE_NEW_BRANCH;
        }
        return SPLITTER_ROUTE_CHOICE_REUSE_AUTO;
    })();
    const cableSummary = cableNames.length
        ? cableNames.length === 1
            ? cableNames[0]
            : `${cableNames.length} matching cables`
        : "Existing continuation";
    const cableChips = cableNames.length
        ? cableNames
              .slice(0, 4)
              .map(
                  (name) =>
                      `<span class="chip chip--muted">${escapeWith(
                          escapeHtml,
                          name,
                      )}</span>`,
              )
              .join("")
        : '<span class="chip chip--muted">No cable names</span>';

    const renderOption = ({ value, title, badge = "", hint = "" }) => `
      <label class="continue-route-choice__option">
        <input type="radio" name="splitter-route-choice" value="${value}"${
            defaultChoice === value ? " checked" : ""
        } />
        <span class="continue-route-choice__content">
          <span class="continue-route-choice__head">
            <span class="continue-route-choice__title">${escapeWith(
                escapeHtml,
                title,
            )}</span>
            ${badge}
          </span>
          <span class="continue-route-choice__hint">${escapeWith(
              escapeHtml,
              hint,
          )}</span>
        </span>
      </label>
    `;

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Route Splitter Branch</div>
              <div class="form-subtitle">Choose how ${escapeWith(
                  escapeHtml,
                  outputLabel,
              )} should leave this asset toward ${escapeWith(
                  escapeHtml,
                  destinationLabel,
              )}.</div>
            </div>
            <span class="form-chip">Routing</span>
          </div>
          <div class="form-body">
            <div class="continue-route-choice__summary">
              <div class="odf-meta">
                <div>Branch: ${escapeWith(escapeHtml, outputLabel)}</div>
                <div>Destination: ${escapeWith(escapeHtml, destinationLabel)}</div>
                <div>Existing continuation: ${escapeWith(
                    escapeHtml,
                    cableSummary,
                )}</div>
              </div>
              <div class="continue-route-choice__meta">
                <span class="chip chip--accent">${availableCount} free core(s)</span>
                ${cableChips}
              </div>
            </div>
            <div class="continue-route-choice">
              ${renderOption({
                  value: SPLITTER_ROUTE_CHOICE_REUSE_AUTO,
                  title: "Use existing continuation",
                  badge: '<span class="chip chip--accent">Recommended</span>',
                  hint: "Auto-match the same tube/core first, then let you choose manually if no exact core is available.",
              })}
              ${renderOption({
                  value: SPLITTER_ROUTE_CHOICE_REUSE_MANUAL,
                  title: "Choose existing core manually",
                  hint: "Pick the exact continued core in this asset and splice the branch onto it yourself.",
              })}
              ${renderOption({
                  value: SPLITTER_ROUTE_CHOICE_NEW_BRANCH,
                  title: "Create new branch cable",
                  hint: "Draw a new 1-core cable to the destination instead of using the continued cable.",
              })}
            </div>
            <div class="form-actions">
              <button class="btn" id="splitter-route-choice-save" type="button">Continue</button>
              <button class="btn btn-ghost" id="splitter-route-choice-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

export async function promptContinueCableMode(options = {}) {
    const openFormModal = options.openFormModal;
    const closeFormModal = options.closeFormModal;
    if (
        typeof openFormModal !== "function" ||
        typeof closeFormModal !== "function"
    ) {
        return CONTINUE_MODE_SAME_SPECS;
    }

    return new Promise((resolve) => {
        let settled = false;
        const finish = (mode) => {
            if (settled) {
                return;
            }
            settled = true;
            resolve(mode || null);
        };

        openFormModal({
            eyebrow: "Cable",
            title: "Continue Cable",
            content: renderContinueModeMarkup(options),
            onClose: () => finish(null),
        });

        const cancelBtn = document.getElementById("continue-mode-cancel");
        const chooseBtn = document.getElementById("continue-mode-choose");

        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }

        if (chooseBtn) {
            chooseBtn.onclick = () => {
                const selected =
                    document.querySelector(
                        'input[name="continue-cable-mode"]:checked',
                    ) || null;
                const mode = String(selected?.value || CONTINUE_MODE_SAME_SPECS)
                    .trim()
                    .toUpperCase();
                closeFormModal({ skipOnClose: true });
                finish(
                    mode === CONTINUE_MODE_NEW_SPECS
                        ? CONTINUE_MODE_NEW_SPECS
                        : CONTINUE_MODE_SAME_SPECS,
                );
            };
        }
    });
}

export async function promptSplitterRouteStrategy(options = {}) {
    const openFormModal = options.openFormModal;
    const closeFormModal = options.closeFormModal;
    if (
        typeof openFormModal !== "function" ||
        typeof closeFormModal !== "function"
    ) {
        return SPLITTER_ROUTE_CHOICE_REUSE_AUTO;
    }

    return new Promise((resolve) => {
        let settled = false;
        const finish = (choice) => {
            if (settled) {
                return;
            }
            settled = true;
            resolve(choice || null);
        };

        openFormModal({
            eyebrow: "Routing",
            title: "Route Splitter Branch",
            content: renderSplitterRouteStrategyMarkup(options),
            onClose: () => finish(null),
        });

        const cancelBtn = document.getElementById("splitter-route-choice-cancel");
        const saveBtn = document.getElementById("splitter-route-choice-save");

        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }

        if (saveBtn) {
            saveBtn.onclick = () => {
                const selected =
                    document.querySelector(
                        'input[name="splitter-route-choice"]:checked',
                    ) || null;
                const choice = String(
                    selected?.value || SPLITTER_ROUTE_CHOICE_REUSE_AUTO,
                )
                    .trim()
                    .toUpperCase();
                closeFormModal({ skipOnClose: true });
                finish(
                    choice === SPLITTER_ROUTE_CHOICE_REUSE_MANUAL
                        ? SPLITTER_ROUTE_CHOICE_REUSE_MANUAL
                        : choice === SPLITTER_ROUTE_CHOICE_NEW_BRANCH
                          ? SPLITTER_ROUTE_CHOICE_NEW_BRANCH
                          : SPLITTER_ROUTE_CHOICE_REUSE_AUTO,
                );
            };
        }
    });
}

export async function promptDestinationFiberSelection(options = {}) {
    const openFormModal = options.openFormModal;
    const closeFormModal = options.closeFormModal;
    const showAlert = options.showAlert;
    const rows = Array.isArray(options.rows) ? options.rows : [];

    if (
        typeof openFormModal !== "function" ||
        typeof closeFormModal !== "function"
    ) {
        return null;
    }

    if (!rows.length) {
        return null;
    }

    const rowByFiberId = new Map(
        rows.map((row) => [Number(row?.fiberId), row]),
    );

    return new Promise((resolve) => {
        let settled = false;
        const finish = (value) => {
            if (settled) {
                return;
            }
            settled = true;
            resolve(value || null);
        };

        openFormModal({
            eyebrow: "Cable",
            title: "Select Destination Core",
            content: renderDestinationFiberMarkup({
                ...options,
                title:
                    options.title ||
                    `Select Core${options.destinationLabel ? ` for ${options.destinationLabel}` : ""}`,
                subtitle:
                    options.subtitle ||
                    "Pick one destination core for this branch.",
                eyebrow: options.eyebrow || "Core Mapping",
            }),
            onClose: () => finish(null),
        });

        const filterInput = document.getElementById("continue-destination-filter");
        const selectedChip = document.getElementById("continue-destination-selected");
        const cancelBtn = document.getElementById("continue-destination-cancel");
        const connectBtn = document.getElementById("continue-destination-connect");

        const updateSelectedChip = () => {
            if (!selectedChip) {
                return;
            }
            const selected = document.querySelector(
                'input[name="destination-fiber-id"]:checked',
            );
            const selectedId = Number(selected?.value || "");
            const row = rowByFiberId.get(selectedId) || null;
            selectedChip.textContent = row
                ? row.label || `Fiber ${row.fiberId}`
                : "No core selected";
        };

        const applyFilter = () => {
            const query = String(filterInput?.value || "")
                .trim()
                .toLowerCase();
            const items = Array.from(
                document.querySelectorAll("[data-destination-fiber-item]"),
            );
            items.forEach((item) => {
                const text = String(item.getAttribute("data-search") || "");
                item.hidden = query ? !text.includes(query) : false;
            });
        };

        if (filterInput) {
            filterInput.oninput = () => applyFilter();
        }

        document
            .querySelectorAll('input[name="destination-fiber-id"]')
            .forEach((input) => {
                input.addEventListener("change", updateSelectedChip);
            });

        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }

        if (connectBtn) {
            connectBtn.onclick = async () => {
                const selected = document.querySelector(
                    'input[name="destination-fiber-id"]:checked',
                );
                const selectedId = Number(selected?.value || "");
                const row = rowByFiberId.get(selectedId) || null;
                if (!row) {
                    if (typeof showAlert === "function") {
                        await showAlert("Select one available destination core.", {
                            title: "Destination required",
                            tone: "info",
                            confirmText: "OK",
                        });
                    }
                    return;
                }
                if (
                    String(row.status || "").trim().toUpperCase() !==
                    DEST_FIBER_STATUS_AVAILABLE
                ) {
                    if (typeof showAlert === "function") {
                        await showAlert(
                            "This core is not available. Select another core.",
                            {
                                title: "Core unavailable",
                                tone: "danger",
                                confirmText: "OK",
                            },
                        );
                    }
                    return;
                }
                closeFormModal({ skipOnClose: true });
                finish(row);
            };
        }

        updateSelectedChip();
    });
}
