export const formEl = document.getElementById("form");
export const detailsEl = document.getElementById("details");
export const toolStatusEl = document.getElementById("tool-status");
export const toolButtons = document.querySelectorAll(".panel-tool-btn");
export const panelTitleEl = document.getElementById("panel-title");
export const panelViews = document.querySelectorAll("[data-panel]");
export const panelCreateView = document.getElementById("panel-create");
export const sidebarButtons = document.querySelectorAll("[data-sidebar-tool]");
export const sidebarActionButtons = document.querySelectorAll("[data-action]");
export const basemapToggleBtn = document.getElementById("basemap-toggle");
export const assetSearchInput = document.getElementById("asset-search-input");
export const assetSearchBtn = document.getElementById("asset-search-btn");
export const assetSearchResultsEl = document.getElementById(
    "asset-search-results",
);
export const assetSearchWrap = document.getElementById("asset-search");
export const locationSearchInput = document.getElementById(
    "location-search-input",
);
export const locationSearchBtn = document.getElementById("location-search-btn");
export const locationSearchResultsEl = document.getElementById(
    "location-search-results",
);
export const locationSearchWrap = document.getElementById("location-search");
export const actionModal = document.getElementById("action-modal");
export const actionModalTitle = document.getElementById("action-modal-title");
export const actionModalMessage = document.getElementById("action-modal-message");
export const actionModalEyebrow = document.getElementById("action-modal-eyebrow");
export const actionModalCancel = document.getElementById("action-modal-cancel");
export const actionModalConfirm = document.getElementById("action-modal-confirm");
export const actionModalField = document.getElementById("action-modal-field");
export const actionModalInput = document.getElementById("action-modal-input");
export const actionModalLabel = document.getElementById("action-modal-label");
export const actionModalHint = document.getElementById("action-modal-hint");
export const actionModalError = document.getElementById("action-modal-error");
export const actionModalOptions = document.getElementById("action-modal-options");
export const formModal = document.getElementById("form-modal");
export const formModalTitle = document.getElementById("form-modal-title");
export const formModalEyebrow = document.getElementById("form-modal-eyebrow");
export const formModalBody = document.getElementById("form-modal-body");
export const traceModal = document.getElementById("trace-modal");
export const traceModalTitle = document.getElementById("trace-modal-title");
export const traceModalBody = document.getElementById("trace-modal-body");
export const layerToggles = {
    sites: document.getElementById("layer-sites"),
    manholes: document.getElementById("layer-manholes"),
    towers: document.getElementById("layer-towers"),
    buildings: document.getElementById("layer-buildings"),
    cables: document.getElementById("layer-cables"),
};
export const cabinetAssetTypeRaw = document.body?.dataset?.cabinetAssetType || "";
export const cabinetAssetType = cabinetAssetTypeRaw.trim().toLowerCase();
export const cabinetAssetId = Number(
    document.body?.dataset?.cabinetAssetId ||
        document.body?.dataset?.cabinetSiteId ||
        "",
);
export const cabinetViewRaw = document.body?.dataset?.cabinetView || "";
export const cabinetView = cabinetViewRaw.trim().toLowerCase();
export const isCabinetStandalone =
    document.body?.dataset?.cabinetStandalone === "true";
