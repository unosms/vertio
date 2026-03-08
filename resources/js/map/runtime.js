import maplibregl from "maplibre-gl";
import {
    bindMapLifecycleEvents,
    bindMapPointerEvents,
} from "./core/events.js";
import {
    createHoverPopup,
    createMapInstance,
    getTraceStudioElements,
} from "./core/mapInstance.js";
import { resolveContinuationDropFiberIds } from "./features/fiberRoutes.js";
import { createSplitterRouting } from "./features/splices.js";
import { createApi, resolveApiUrl } from "./services/api.js";
import {
    buildLocalSplitterInputFiberMap,
    classifyContinuationFibers,
} from "./services/continuationRules.js";
import { createConnectivityApi } from "./services/connectivityApi.js";
import { isFiberSplitAtAsset } from "./services/fiberSplitStatus.js";
import {
    getCabinetClosureFiberView,
    setCabinetClosureFiberView,
} from "./state/store.js";
import { selectCabinetClosureFiberView } from "./state/selectors.js";
import { createConnectivityStore } from "./state/connectivityStore.js";
import { clearAllTowerCableFibersCache } from "./state/towerViewStore.js";
import { initAssetSearch, initLocationSearch } from "./tools/search.js";
import { bearingDegrees, haversineDistance, pointAlongSegments } from "./utils/geo.js";
import { postUiEvent } from "./utils/log.js";
import {
    actionModal,
    actionModalCancel,
    actionModalConfirm,
    actionModalError,
    actionModalEyebrow,
    actionModalField,
    actionModalHint,
    actionModalInput,
    actionModalLabel,
    actionModalMessage,
    actionModalOptions,
    actionModalTitle,
    basemapToggleBtn,
    cabinetAssetId,
    cabinetAssetType,
    cabinetView,
    detailsEl,
    formEl,
    formModal,
    formModalBody,
    formModalEyebrow,
    formModalTitle,
    isCabinetStandalone,
    layerToggles,
    panelCreateView,
    panelTitleEl,
    panelViews,
    sidebarActionButtons,
    sidebarButtons,
    spliceClosureId,
    toolButtons,
    toolStatusEl,
} from "./elements.js";
import {
    ASSET_LAYER_KEYS,
    ASSET_OPTION_LABELS,
    ASSET_OPTION_TYPES,
    COLOR_SWATCHES,
    DEFAULT_CONN_COLOR,
    FIBER_COLORS,
    LAYER_GROUPS,
    PIN_COLORS,
    SIDEBAR_TOOL_LABELS,
    TOOL_LABELS,
} from "./constants.js";
import {
    buildSimpleThresholds,
    clampClusterRadius,
    clampZoomValue,
    CLUSTER_DISABLE_ZOOM_STORAGE_KEY,
    CLUSTER_RADIUS_MAX,
    CLUSTER_RADIUS_MIN,
    CLUSTER_RADIUS_STEP,
    CLUSTER_THRESHOLDS_STORAGE_KEY,
    DEFAULT_CLUSTER_DISABLE_ZOOM,
    DEFAULT_CLUSTER_RADIUS,
    DEFAULT_MERGE_THRESHOLDS,
    getClusterRadiusForZoom,
    getSimpleClusterRadius,
    MAX_MAP_ZOOM,
    resolveClusterMaxZoom,
    validateMergeThresholds,
} from "./clusterSettings.js";
import {
    BASEMAP_MODE_STREETS,
    getBasemapLabel,
    getBasemapStyle,
    getNextBasemapMode,
    normalizeBasemapMode,
} from "./basemap.js";
import {
    buildConnectionNote,
    formatPowerValue,
    parsePercentFromNote,
    stripPowerFromNote,
} from "./connectionNotes.js";
import {
    generateBulkNames,
    getExistingAssetNames,
    parseBulkAddLines,
} from "./bulkAdd.js";
import {
    formatCableFallbackName,
    getAssetNamePrefix,
    getNextAssetName,
    getNextCableName,
} from "./naming.js";
import { createPinImageData, PIN_ICONS, withAlpha } from "./pins.js";
import { buildClosureFiberViewBuckets } from "./closureFiberViews.js";
import { buildMetaLine, escapeHtml } from "./utils.js";
import { createConnectivityPanel } from "./ui/connectivityPanel.js";
import { createTowerFibersPanel } from "./ui/towerFibersPanel.js";

let tool = null; // 'site'|'manhole'|'building'|'cable'|'connect-ports'
let cableRoute = [];
let cableStart = null;
let cableEnd = null;

let pendingConnection = null;
let dragSource = null;
let currentDropTarget = null;
let siteConnections = [];
let connectedPortKeys = new Set();
let portConnectionColors = new Map();
let portConnectionsByKey = new Map();
let cabinetFiberLocalMap = null;
let wireRenderHandle = null;
let cabinetWireScope = null;
let cabinetWireScopeReady = false;
let cabinetWireObserver = null;
let cabinetPointer = null;
let cabinetSortDrag = null;
let cabinetLayerDropParent = null;
let lastPointerDown = null;
let tubeSpliceDrag = null;
let tubeSpliceDropTarget = null;
let cabinetAssistantSourceKey = "";
let cabinetAssistantTargetKey = "";
let cabinetAssistantFilter = "";
let cabinetConnectSidebarCollapsed = true;
let cabinetShowActionableOnly = false;
let cabinetNavigatorFilter = "";
let cabinetNavigatorActiveKey = "";
let cabinetNavigatorAutoExpandQuery = "";
let cabinetJumpHighlightTimer = null;
let cabinetInitialCollapseDone = false;
let cabinetInitialCollapseContextKey = "";
let cabinetCollapseContextKey = "";
let moveDrag = null;
let pendingCableJob = null;
let pendingCableContinuation = null;
let pendingCableTransition = null;
let cableJobQueue = [];
let distributionState = null;
let splitterRouteState = null;
let distributionMapPlan = null;
let distributionMapPanel = null;
let distributionMapDrag = null;
let distributionMapDropHandlers = null;
let distributionHoverAsset = null;
let hoverAsset = null;
let hoverScale = 1;
let hoverAnimationId = null;
let hoverAnimationStart = 0;
let hoverAnimationFrom = 1;
let hoverAnimationTo = 1;
let cableArrowAnimationId = null;
let cableArrowPhase = 0;
let cableArrowCache = null;
let cableArrowLastTime = 0;
let currentSite = null;
let currentTower = null;
let currentManhole = null;
let currentBuilding = null;
let mapFeatureData = null;
let closureSearchIndex = null;
let closureSearchPromise = null;
let activeCabinetType = cabinetAssetType || "";
let activeCabinetId = Number.isFinite(cabinetAssetId) ? cabinetAssetId : null;
let splitterPortMeta = new Map();
let splitterIdByPortId = new Map();
let splitterInputPortBySplitterId = new Map();
let splitterOutputCountById = new Map();
let fiberPowerCache = new Map();
let connectionById = new Map();

let traceCableIds = [];
let traceNodeGeometry = {};
let currentTraceHighlight = null;
let currentTraceData = null;
let currentTraceSteps = null;
let actionModalState = null;
let formModalState = null;
let bulkAddType = null;
let lastSplitterRouteTrigger = 0;

const BASEMAP_STORAGE_KEY = "fiber-basemap";
const CABINET_CONNECT_SIDEBAR_STORAGE_KEY =
    "cabinet-connect-sidebar-collapsed";
const CABINET_COLLAPSE_STORAGE_KEY = "cabinet-collapse-state";
const CABINET_PIN_STORAGE_KEY = "cabinet-pin-state";
let basemapMode = BASEMAP_MODE_STREETS;
let activeSidebarTool = "info";
let clusterEventsBound = false;

const DEFAULT_MAP_CENTER = [38.9968, 34.8021];
const DEFAULT_MAP_ZOOM = 6;
let zoomDisableClustering = DEFAULT_CLUSTER_DISABLE_ZOOM;
const PIN_SIZE_DEFAULT = 1;
const PIN_SIZE_MIN = 0.7;
const PIN_SIZE_MAX = 1.4;
const PIN_SIZE_STEP = 0.05;
const HOVER_PIN_SCALE = 1.25;
const HOVER_PIN_SIZE_MAX = 1.8;
const HOVER_ANIMATION_MS = 160;
const HOVER_LAYER_TYPES = ["site", "manhole", "tower", "building"];
const CABLE_ARROW_SIZE_DEFAULT = 12;
const CABLE_ARROW_SIZE_MIN = 8;
const CABLE_ARROW_SIZE_MAX = 20;
const CABLE_ARROW_SIZE_STEP = 1;
const CABLE_ARROW_SPACING = 220;
const CABLE_ARROW_SPEED = 28;
const CABLE_ARROW_FPS = 12;
const BULK_DELETE_TYPES = [
    { kind: "site", key: "sites", label: "Site", endpoint: "/api/sites" },
    { kind: "manhole", key: "manholes", label: "Manhole", endpoint: "/api/manholes" },
    { kind: "tower", key: "towers", label: "Tower", endpoint: "/api/towers" },
    { kind: "building", key: "buildings", label: "Building", endpoint: "/api/buildings" },
];
const CLOSURE_TYPES = [
    {
        value: "FSB",
        label: "FSB",
        name: "Fiber Splitter Box",
        hint: "Split tubes only. Optional upstream to FSSB.",
        allowSplice: false,
        allowSplit: true,
    },
    {
        value: "FSSB",
        label: "FSSB",
        name: "Fiber Split and Splice Box",
        hint: "Split and splice. Can be used standalone or downstream.",
        allowSplice: true,
        allowSplit: true,
    },
    {
        value: "FCB",
        label: "FCB",
        name: "Fiber Customer Box",
        hint: "Splitter to serve customers (building).",
        allowSplice: false,
        allowSplit: true,
    },
    {
        value: "FCSB",
        label: "FCSB",
        name: "Fiber Customer Splice Box",
        hint: "Customer drops with an additional box.",
        allowSplice: true,
        allowSplit: true,
    },
];
const CLUSTER_TYPES = [
    { key: "sites", kind: "site", pin: "pin-site", color: PIN_COLORS.site },
    {
        key: "manholes",
        kind: "manhole",
        pin: "pin-manhole",
        color: PIN_COLORS.manhole,
    },
    { key: "towers", kind: "tower", pin: "pin-tower", color: PIN_COLORS.tower },
    {
        key: "buildings",
        kind: "building",
        pin: "pin-building",
        color: PIN_COLORS.building,
    },
];

const legendCountEls = {
    site: null,
    manhole: null,
    tower: null,
    building: null,
};

let currentClusterRadius = null;
let currentPinSize = PIN_SIZE_DEFAULT;
let currentCableArrowSize = CABLE_ARROW_SIZE_DEFAULT;
const bulkSelection = {
    site: new Set(),
    manhole: new Set(),
    tower: new Set(),
    building: new Set(),
};

let validatedMergeThresholds = validateMergeThresholds(DEFAULT_MERGE_THRESHOLDS);

let currentClusterMaxZoom = resolveClusterMaxZoom(
    validatedMergeThresholds,
    zoomDisableClustering,
);

function resolveClusterRadiusForZoom(zoom) {
    let radius = getClusterRadiusForZoom(zoom, validatedMergeThresholds);
    if (Number.isFinite(zoomDisableClustering) && zoom >= zoomDisableClustering) {
        radius = 0;
    }
    return radius;
}

function isClusteringEnabled(radius = currentClusterRadius) {
    return Number.isFinite(radius) && radius > 0;
}

function setClusterSettingsState(thresholds, disableZoom) {
    validatedMergeThresholds = validateMergeThresholds(thresholds);
    zoomDisableClustering = clampZoomValue(disableZoom, DEFAULT_CLUSTER_DISABLE_ZOOM);
    currentClusterMaxZoom = resolveClusterMaxZoom(
        validatedMergeThresholds,
        zoomDisableClustering,
    );
}

function persistClusterSettings() {
    try {
        window.localStorage.setItem(
            CLUSTER_THRESHOLDS_STORAGE_KEY,
            JSON.stringify(validatedMergeThresholds),
        );
        window.localStorage.setItem(
            CLUSTER_DISABLE_ZOOM_STORAGE_KEY,
            String(zoomDisableClustering),
        );
    } catch (err) {
        console.warn("Unable to persist cluster settings", err);
    }
}

function loadClusterSettingsFromStorage() {
    let thresholds = DEFAULT_MERGE_THRESHOLDS;
    let disableZoom = DEFAULT_CLUSTER_DISABLE_ZOOM;
    try {
        const stored = window.localStorage.getItem(
            CLUSTER_THRESHOLDS_STORAGE_KEY,
        );
        if (stored) {
            thresholds = JSON.parse(stored);
        }
    } catch (err) {
        console.warn("Invalid cluster thresholds in storage, using defaults.", err);
    }
    try {
        const storedDisable = Number(
            window.localStorage.getItem(CLUSTER_DISABLE_ZOOM_STORAGE_KEY),
        );
        if (Number.isFinite(storedDisable)) {
            disableZoom = storedDisable;
        }
    } catch (err) {
        console.warn("Unable to read cluster disable zoom from storage.", err);
    }
    try {
        setClusterSettingsState(thresholds, disableZoom);
    } catch (err) {
        console.warn("Cluster thresholds invalid, resetting to defaults.", err);
        setClusterSettingsState(
            DEFAULT_MERGE_THRESHOLDS,
            DEFAULT_CLUSTER_DISABLE_ZOOM,
        );
    }
}

function applyClusterSettings({ thresholds, disableZoom, persist = true } = {}) {
    const nextThresholds = thresholds || validatedMergeThresholds;
    const nextDisable = Number.isFinite(disableZoom)
        ? disableZoom
        : zoomDisableClustering;
    setClusterSettingsState(nextThresholds, nextDisable);
    if (persist) {
        persistClusterSettings();
    }
    if (map && map.getZoom) {
        syncClusterRadiusForZoom(map.getZoom(), { force: true });
        bindHoverPopups();
    }
}

loadClusterSettingsFromStorage();

function clampPinSize(value) {
    if (!Number.isFinite(value)) {
        return PIN_SIZE_DEFAULT;
    }
    return Math.min(PIN_SIZE_MAX, Math.max(PIN_SIZE_MIN, value));
}

function clampHoverPinSize(value) {
    if (!Number.isFinite(value)) {
        return Math.min(HOVER_PIN_SIZE_MAX, PIN_SIZE_DEFAULT * HOVER_PIN_SCALE);
    }
    return Math.min(HOVER_PIN_SIZE_MAX, Math.max(PIN_SIZE_MIN, value));
}

function clampArrowSize(value) {
    if (!Number.isFinite(value)) {
        return CABLE_ARROW_SIZE_DEFAULT;
    }
    return Math.min(CABLE_ARROW_SIZE_MAX, Math.max(CABLE_ARROW_SIZE_MIN, value));
}

function getPinIconSizeExpression(scale) {
    return clampPinSize(scale);
}

function getHoverIconSizeExpression(scale, multiplier = hoverScale) {
    const base = clampPinSize(scale);
    return clampHoverPinSize(base * multiplier);
}

function getHoverLayerId(kind) {
    const base = ASSET_LAYER_KEYS[kind];
    return base ? `${base}-hover` : null;
}

function getSelectionHaloRadius() {
    return 16 * currentPinSize;
}

function getHoverHaloRadius() {
    return 26 * currentPinSize;
}

function getHoverIconSize() {
    return 1.35 * currentPinSize;
}

function applyPinSize(scale) {
    currentPinSize = clampPinSize(scale);
    if (!map || !map.getLayer) {
        return;
    }
    const iconSize = getPinIconSizeExpression(currentPinSize);
    CLUSTER_TYPES.forEach(({ key }) => {
        const layerId = key;
        if (map.getLayer(layerId)) {
            map.setLayoutProperty(layerId, "icon-size", iconSize);
        }
        const unclusteredLayerId = `${key}-unclustered`;
        if (map.getLayer(unclusteredLayerId)) {
            map.setLayoutProperty(unclusteredLayerId, "icon-size", iconSize);
        }
        const countLayerId = `${key}-cluster-count`;
        if (map.getLayer(countLayerId)) {
            map.setLayoutProperty(countLayerId, "icon-size", 0.55 * currentPinSize);
        }
    });
    BULK_DELETE_TYPES.forEach(({ key }) => {
        const haloId = `${key}-selected-halo`;
        if (map.getLayer(haloId)) {
            map.setPaintProperty(haloId, "circle-radius", getSelectionHaloRadius());
        }
    });
    if (map.getLayer("distribute-hover-halo")) {
        map.setPaintProperty(
            "distribute-hover-halo",
            "circle-radius",
            getHoverHaloRadius(),
        );
    }
    if (map.getLayer("distribute-hover-icon")) {
        map.setLayoutProperty(
            "distribute-hover-icon",
            "icon-size",
            getHoverIconSize(),
        );
    }

    applyHoverPinSize(currentPinSize);
}

function applyHoverPinSize(scale = currentPinSize) {
    if (!map || !map.getLayer) {
        return;
    }
    const iconSize = getHoverIconSizeExpression(scale);
    HOVER_LAYER_TYPES.forEach((kind) => {
        const layerId = getHoverLayerId(kind);
        if (layerId && map.getLayer(layerId)) {
            map.setLayoutProperty(layerId, "icon-size", iconSize);
        }
    });
}

const layerVisibility = {
    sites: true,
    manholes: true,
    towers: true,
    buildings: true,
    cables: true,
};


function loadBasemapModeFromStorage() {
    try {
        const stored = window.localStorage.getItem(BASEMAP_STORAGE_KEY);
        if (stored) {
            basemapMode = stored;
        }
    } catch (err) {
        console.warn("Unable to read basemap preference.", err);
    }
    basemapMode = normalizeBasemapMode(basemapMode);
}


loadBasemapModeFromStorage();

const map = createMapInstance({
    container: "map",
    style: getBasemapStyle(basemapMode),
    center: DEFAULT_MAP_CENTER,
    zoom: DEFAULT_MAP_ZOOM,
});

const hoverPopup = createHoverPopup();
let hoverPopupOpen = false;
const {
    traceStudio,
    traceStudioTitle,
    traceStudioSubtitle,
    traceStudioSummary,
    traceStudioBody,
    traceStudioClose,
    traceStudioClear,
    traceStudioFit,
} = getTraceStudioElements(document);

function logUiEvent(action, meta = {}) {
    postUiEvent(action, meta, {
        resolveApiUrl,
        getTool: () => tool,
    });
}

// ---- API helper ----
const api = createApi(showAlert);
const connectivityApi = createConnectivityApi(api);
const connectivityStore = createConnectivityStore();
function invalidateTowerIncomingFibersCache() {
    clearAllTowerCableFibersCache();
}
const splitterRouting = createSplitterRouting({
    map,
    showAlert,
    openFormModal,
    closeFormModal,
    openCabinetModal,
    closeCabinetModal,
    openCurrentCabinetModal,
    getCabinetReopenData,
    formatClosureLabel,
    getCabinetClosures,
    getCabinetCables,
    getSplitterOutputPorts,
    isPortConnected,
    getConnectionsForPort,
    findConnectionForPort,
    canAcceptConnection,
    parsePercentFromNote,
    formatAssetLabel,
    getCurrentAssetEndpoint,
    getExistingCableNames,
    nextIncrementalName,
    nextCableName: getNextCableName,
    queueCableJobs,
    api,
    assignFiberToClosure,
    connectEndpoints,
    reloadCabinetAfterAssignment,
    DEFAULT_CONN_COLOR,
    parseAssetValue,
    getMapPointFromEvent,
    getAssetFromPoint,
    updateDistributionHover,
    escapeHtml,
    logUiEvent,
    setSplitterRouteState: (state) => {
        splitterRouteState = state;
    },
    getSplitterRouteState: () => splitterRouteState,
    isDistributionDropActive: () => !!distributionMapDropHandlers,
    isRoutingBusy: () =>
        !!pendingCableJob ||
        !!cableJobQueue.length ||
        !!distributionState ||
        !!splitterRouteState ||
        !!pendingCableContinuation ||
        !!pendingCableTransition,
});
const towerFibersPanel = createTowerFibersPanel({
    api,
    resolveAssetLabel: formatCableEndpointHoverLabel,
    getContainer: () => document.getElementById("tower-incoming-cables-panel"),
    reloadTowerDetails: (towerId) => loadTowerDetails(towerId),
});
const connectivityPanel = createConnectivityPanel({
    connectivityApi,
    connectivityStore,
    escapeHtml,
    showAlert,
});

// ---- Details panel ----
function formatHoverValue(value, fallback = "-") {
    if (value === null || value === undefined || value === "") {
        return fallback;
    }
    return escapeHtml(value);
}

function hoverRow(label, value) {
    if (value === null || value === undefined || value === "") {
        return "";
    }
    return `
      <div class="hover-card__row">
        <span>${escapeHtml(label)}</span>
        <span>${formatHoverValue(value)}</span>
      </div>
    `;
}

function applyCableArrowSize(value) {
    const size = clampArrowSize(value);
    currentCableArrowSize = size;
    if (!map || !map.getLayer || !map.getLayer("cables-arrows")) {
        return;
    }
    map.setLayoutProperty("cables-arrows", "text-size", size);
}

function formatNameList(list, limit = 5) {
    if (!Array.isArray(list) || !list.length) {
        return "";
    }
    const names = list.filter(Boolean).map((item) => String(item));
    if (!names.length) {
        return "";
    }
    const shown = names.slice(0, limit);
    const extra = names.length - shown.length;
    if (extra > 0) {
        return `${shown.join(", ")} +${extra} more`;
    }
    return shown.join(", ");
}

function formatCableEndpointHoverLabel(type, id) {
    const normalizedType = String(type || "").toUpperCase();
    const numericId = Number(id);
    if (!normalizedType || !Number.isFinite(numericId)) {
        return "";
    }

    const feature = getAssetFeature(normalizedType.toLowerCase(), numericId);
    const name = feature?.properties?.name;
    if (name) {
        return String(name);
    }

    return `${normalizedType} #${numericId}`;
}

function buildHoverPopup(feature) {
    const props = feature?.properties || {};
    const kind = String(props.kind || "").toUpperCase();
    const id = props.id;
    let title = props.name;
    if (!title) {
        const label =
            kind === "MANHOLE"
                ? "Manhole"
                : kind === "TOWER"
                  ? "Tower"
                  : kind === "BUILDING"
                    ? "Building"
                    : kind === "CABLE"
                      ? "Cable"
                      : "Site";
        title = `${label} ${id ?? ""}`.trim();
    }

    let rows = "";
    if (kind === "SITE") {
        rows += hoverRow("ID", id);
        rows += hoverRow("Type", props.type);
    } else if (kind === "MANHOLE") {
        rows += hoverRow("ID", id);
        rows += hoverRow("Boxes", props.closures_count);
        const list = formatNameList(props.closures_names);
        if (list) {
            rows += hoverRow("Box list", list);
        }
    } else if (kind === "TOWER") {
        rows += hoverRow("ID", id);
        rows += hoverRow("Boxes", props.closures_count);
        const list = formatNameList(props.closures_names);
        if (list) {
            rows += hoverRow("Box list", list);
        }
    } else if (kind === "BUILDING") {
        rows += hoverRow("ID", id);
        rows += hoverRow("Customers", props.customers_count);
        rows += hoverRow("Boxes", props.closures_count);
        const list = formatNameList(props.closures_names);
        if (list) {
            rows += hoverRow("Box list", list);
        }
    } else if (kind === "CABLE") {
        rows += hoverRow("ID", id);
        rows += hoverRow("Fibers", props.fiber_count);
        rows += hoverRow("Tubes", props.tube_count);
        if (props.a_type && props.a_id) {
            rows += hoverRow(
                "From",
                formatCableEndpointHoverLabel(props.a_type, props.a_id),
            );
        }
        if (props.b_type && props.b_id) {
            rows += hoverRow(
                "To",
                formatCableEndpointHoverLabel(props.b_type, props.b_id),
            );
        }
    } else {
        rows += hoverRow("ID", id);
    }
    rows += hoverRow("Description", props.description);

    const kindLabel = kind
        ? kind.replace("_", " ")
        : "Asset";
    const kindClass = kind ? ` hover-card--${kind.toLowerCase()}` : "";
    return `
      <div class="hover-card${kindClass}">
        <div class="hover-card__eyebrow">${escapeHtml(kindLabel)}</div>
        <div class="hover-card__title">${escapeHtml(title)}</div>
        <div class="hover-card__rows">${rows}</div>
      </div>
    `;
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

function updateModalLock() {
    const cabinetOpen = document.querySelector(".cabinet-modal.is-open");
    const actionOpen =
        actionModal && actionModal.classList.contains("is-open");
    const formOpen = formModal && formModal.classList.contains("is-open");
    const lockBody =
        !!actionOpen ||
        !!formOpen ||
        (!!cabinetOpen && !isCabinetStandalone);
    document.body.classList.toggle("modal-open", lockBody);
}

function setFormModalOpen(open) {
    if (!formModal) return;
    formModal.classList.toggle("is-open", open);
    formModal.setAttribute("aria-hidden", open ? "false" : "true");
    updateModalLock();
}

function closeFormModal(options = {}) {
    if (!formModal) return;
    const skipOnClose = !!options.skipOnClose;
    const onClose = formModalState?.onClose;
    formModalState = null;
    if (formModalBody) {
        formModalBody.innerHTML = "";
    }
    setFormModalOpen(false);
    if (!skipOnClose && typeof onClose === "function") {
        onClose();
    }
}

function openFormModal(options = {}) {
    if (!formModal || !formModalBody) return;
    formModalState = {
        type: options.type || null,
        onClose: options.onClose || null,
    };
    if (formModalTitle) {
        formModalTitle.textContent = options.title || "New Asset";
    }
    if (formModalEyebrow) {
        formModalEyebrow.textContent = options.eyebrow || "Create";
    }
    formModalBody.innerHTML = options.content || "";
    formModalBody.scrollTop = 0;
    setFormModalOpen(true);
    if (typeof options.onOpen === "function") {
        options.onOpen();
    }
}

function renderBulkAddQuickMarkup() {
    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Bulk add assets</div>
              <div class="form-subtitle">Pick a type, then click multiple locations on the map.</div>
            </div>
            <span class="form-chip">Quick mode</span>
          </div>
          <div class="form-body">
            <div class="form-field">
              <label class="form-label" for="bulk-add-type-select">Asset type</label>
              <select id="bulk-add-type-select">
                <option value="site">Site</option>
                <option value="tower">Tower</option>
                <option value="manhole">Manhole</option>
                <option value="building">Building</option>
              </select>
              <div class="form-hint">After starting, click the map to place each asset.</div>
            </div>
            <div class="form-actions">
              <button class="btn" id="bulk-add-start" type="button">Start placing</button>
              <button class="btn btn-ghost" id="bulk-add-advanced" type="button">Advanced import</button>
              <button class="btn btn-ghost" id="bulk-add-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function startBulkAddMode(type) {
    const normalized = String(type || "").toLowerCase();
    if (!normalized) {
        return;
    }
    bulkAddType = normalized;
    setTool("bulk-add");
}

function openBulkAddQuickPicker() {
    openFormModal({
        eyebrow: "Bulk add",
        title: "Bulk add assets",
        content: renderBulkAddQuickMarkup(),
    });
    const typeSelect = document.getElementById("bulk-add-type-select");
    const startBtn = document.getElementById("bulk-add-start");
    const advancedBtn = document.getElementById("bulk-add-advanced");
    const cancelBtn = document.getElementById("bulk-add-cancel");
    if (startBtn) {
        startBtn.onclick = () => {
            const value = typeSelect?.value || "site";
            closeFormModal({ skipOnClose: true });
            startBulkAddMode(value);
        };
    }
    if (advancedBtn) {
        advancedBtn.onclick = () => {
            closeFormModal({ skipOnClose: true });
            openBulkAddModal();
        };
    }
    if (cancelBtn) {
        cancelBtn.onclick = () => closeFormModal();
    }
}

function renderBulkAddFormMarkup() {
    return `
      <div class="form-card asset-form asset-form--modal">
        <div class="form-grid">
          <div class="form-field">
            <label class="form-label">Asset type</label>
            <select id="bulk-add-type">
              <option value="site">Site</option>
              <option value="manhole">Manhole</option>
              <option value="tower">Tower</option>
              <option value="building">Building</option>
            </select>
          </div>
          <div class="form-field">
            <label class="form-label">Name prefix (auto)</label>
            <input id="bulk-add-prefix" placeholder="Site" />
          </div>
          <div class="form-field" id="bulk-add-site-type-field">
            <label class="form-label">Site type</label>
            <input id="bulk-add-site-type" placeholder="SITE" />
          </div>
          <div class="form-field" id="bulk-add-customers-field">
            <label class="form-label">Default customers</label>
            <input id="bulk-add-customers" type="number" min="1" value="1" />
          </div>
        </div>
        <div class="form-field">
          <label class="form-label">Entries (one per line)</label>
          <textarea id="bulk-add-lines" rows="8" placeholder="Example: Site A,35.8412,34.4311&#10;35.8420,34.4320"></textarea>
          <div class="form-hint" id="bulk-add-hint"></div>
        </div>
        <div class="panel-actions">
          <button class="btn" id="bulk-add-save" type="button">Add assets</button>
          <button class="btn btn-ghost" id="bulk-add-cancel" type="button">Cancel</button>
        </div>
      </div>
    `;
}

function openBulkAddModal() {
    openFormModal({
        eyebrow: "Bulk add",
        title: "Bulk add assets",
        content: renderBulkAddFormMarkup(),
        onOpen: () => {
            const typeSelect = document.getElementById("bulk-add-type");
            const prefixInput = document.getElementById("bulk-add-prefix");
            const siteTypeField = document.getElementById(
                "bulk-add-site-type-field",
            );
            const siteTypeInput = document.getElementById("bulk-add-site-type");
            const customersField = document.getElementById(
                "bulk-add-customers-field",
            );
            const customersInput = document.getElementById("bulk-add-customers");
            const linesInput = document.getElementById("bulk-add-lines");
            const hintEl = document.getElementById("bulk-add-hint");
            const saveBtn = document.getElementById("bulk-add-save");
            const cancelBtn = document.getElementById("bulk-add-cancel");
            const defaults = {
                site: getAssetNamePrefix("site"),
                manhole: getAssetNamePrefix("manhole"),
                tower: getAssetNamePrefix("tower"),
                building: getAssetNamePrefix("building"),
            };
            let prefixTouched = false;

            const updateHint = (type) => {
                if (!hintEl) return;
                if (type === "building") {
                    hintEl.textContent =
                        "Format: name,lng,lat,customers or lng,lat (uses default customers)";
                } else if (type === "site") {
                    hintEl.textContent =
                        "Format: name,lng,lat or lng,lat (auto name) with optional Site type";
                } else {
                    hintEl.textContent =
                        "Format: name,lng,lat or lng,lat (auto name)";
                }
            };

            const updateTypeUi = () => {
                const type = typeSelect?.value || "site";
                if (siteTypeField) {
                    siteTypeField.style.display = type === "site" ? "block" : "none";
                }
                if (customersField) {
                    customersField.style.display =
                        type === "building" ? "block" : "none";
                }
                if (prefixInput && !prefixTouched) {
                    prefixInput.value = defaults[type] || "Asset";
                }
                updateHint(type);
            };

            if (prefixInput) {
                prefixInput.value = defaults.site;
                prefixInput.oninput = () => {
                    prefixTouched = true;
                };
            }
            if (siteTypeInput) {
                siteTypeInput.value = "SITE";
            }
            updateTypeUi();
            if (typeSelect) {
                typeSelect.onchange = updateTypeUi;
            }
            if (cancelBtn) {
                cancelBtn.onclick = () => closeFormModal();
            }
            if (saveBtn) {
                saveBtn.onclick = async () => {
                    const type = typeSelect?.value || "site";
                    const { entries, errors } = parseBulkAddLines(
                        linesInput?.value || "",
                    );
                    if (!entries.length) {
                        await showAlert("Add at least one row of coordinates.", {
                            title: "Nothing to add",
                            tone: "info",
                            confirmText: "OK",
                        });
                        return;
                    }
                    if (errors.length) {
                        await showAlert(errors.slice(0, 5).join(" "), {
                            title: "Fix the entries",
                            tone: "danger",
                            confirmText: "OK",
                        });
                        return;
                    }
                    const existingNames = getExistingAssetNames(type, mapFeatureData);
                    const missing = entries.filter((entry) => !entry.name).length;
                    const prefix = prefixInput?.value?.trim() || defaults[type] || "Asset";
                    const generatedNames =
                        missing > 0
                            ? generateBulkNames(
                                  prefix,
                                  missing,
                                  existingNames,
                                  nextIncrementalName,
                              )
                            : [];
                    let nameIndex = 0;
                    entries.forEach((entry) => {
                        if (!entry.name) {
                            entry.name = generatedNames[nameIndex] || entry.name;
                            nameIndex += 1;
                        }
                    });

                    const endpointMap = {
                        site: "/api/sites",
                        manhole: "/api/manholes",
                        tower: "/api/towers",
                        building: "/api/buildings",
                    };
                    const endpoint = endpointMap[type];
                    const failures = [];
                    for (const entry of entries) {
                        const payload = {
                            lng: entry.lng,
                            lat: entry.lat,
                        };
                        if (entry.name) {
                            payload.name = entry.name;
                        }
                        if (type === "site") {
                            payload.type =
                                siteTypeInput?.value?.trim() || "SITE";
                            if (!payload.name) {
                                payload.name = generatedNames[nameIndex] || "Site";
                            }
                        }
                        if (type === "building") {
                            const defaultCustomers = Number(
                                customersInput?.value || 1,
                            );
                            const customerCount = Number(entry.customers);
                            payload.customers_count = Number.isFinite(customerCount)
                                ? Math.max(1, customerCount)
                                : Math.max(1, defaultCustomers || 1);
                        }
                        try {
                            await api(endpoint, "POST", payload);
                        } catch (err) {
                            failures.push(
                                `Line ${entry.line}: ${err?.message || "Failed"}`,
                            );
                        }
                    }
                    if (failures.length) {
                        await showAlert(failures.slice(0, 5).join(" "), {
                            title: "Some rows failed",
                            tone: "danger",
                            confirmText: "OK",
                        });
                    } else {
                        await showAlert("Assets added successfully.", {
                            title: "Bulk add complete",
                            tone: "info",
                            confirmText: "OK",
                        });
                        closeFormModal({ skipOnClose: true });
                    }
                    await loadFeatures();
                    await ensureLayers();
                };
            }
        },
    });
}

function getBulkAddLabel(kind) {
    if (kind === "site") return "Site";
    if (kind === "manhole") return "Manhole";
    if (kind === "tower") return "Tower";
    if (kind === "building") return "Building";
    return "Asset";
}

function setActionModalError(message) {
    if (!actionModalError) return;
    if (message) {
        actionModalError.textContent = message;
        actionModalError.classList.add("is-visible");
        return;
    }
    actionModalError.textContent = "";
    actionModalError.classList.remove("is-visible");
}

function setActionModalSelection(value) {
    if (!actionModalState) return;
    actionModalState.selectedValue = value;
    const buttons = actionModalState.choiceButtons || [];
    const valueString = value === null || value === undefined ? "" : String(value);
    buttons.forEach((btn) => {
        btn.classList.toggle("is-selected", btn.dataset.value === valueString);
    });
    if (actionModalConfirm) {
        actionModalConfirm.disabled = !!actionModalState.options?.requireChoice && !valueString;
    }
    setActionModalError(null);
}

function setActionModalOpen(open) {
    if (!actionModal) return;
    actionModal.classList.toggle("is-open", open);
    actionModal.setAttribute("aria-hidden", open ? "false" : "true");
    updateModalLock();
}

function closeActionModal(result) {
    if (!actionModalState) return;
    const resolver = actionModalState.resolve;
    actionModalState = null;
    setActionModalError(null);
    setActionModalOpen(false);
    if (resolver) {
        resolver(result);
    }
}

function applyActionModalTone(tone) {
    if (!actionModal) return;
    actionModal.classList.remove("action-modal--danger", "action-modal--info");
    if (tone === "danger") {
        actionModal.classList.add("action-modal--danger");
        return;
    }
    actionModal.classList.add("action-modal--info");
}

function openActionModal(options = {}) {
    if (!actionModal || !actionModalConfirm || !actionModalCancel) {
        console.warn("Action modal not found, skipping modal prompt.");
        return Promise.resolve({ confirmed: false, value: null });
    }

    if (actionModalState?.resolve) {
        actionModalState.resolve({ confirmed: false, value: null });
    }

    const tone = options.tone || "info";
    applyActionModalTone(tone);
    actionModal.classList.toggle("action-modal--single", !!options.hideCancel);

    if (actionModalTitle) {
        actionModalTitle.textContent = options.title || "Confirm";
    }
    if (actionModalMessage) {
        actionModalMessage.textContent = options.message || "";
    }
    if (actionModalEyebrow) {
        actionModalEyebrow.textContent =
            options.eyebrow || (tone === "danger" ? "Please confirm" : "Action required");
    }

    actionModalConfirm.textContent = options.confirmText || "Confirm";
    actionModalConfirm.classList.toggle("btn-danger", tone === "danger");
    actionModalCancel.textContent = options.cancelText || "Cancel";
    actionModalCancel.style.display = options.hideCancel ? "none" : "";

    const inputConfig = options.input || null;
    const choices = Array.isArray(options.choices) ? options.choices : null;
    let choiceButtons = [];
    const selectedValue = options.value ?? null;
    if (actionModalConfirm) {
        actionModalConfirm.disabled = false;
    }
    if (actionModalOptions) {
        actionModalOptions.innerHTML = "";
        actionModalOptions.classList.remove("is-visible");
    }
    if (choices && actionModalOptions) {
        if (actionModalField) {
            actionModalField.style.display = "none";
        }
        actionModalOptions.classList.add("is-visible");
        choiceButtons = choices.map((choice) => {
            const button = document.createElement("button");
            button.type = "button";
            button.className = "action-option";
            button.dataset.value = String(choice.value ?? "");
            button.style.setProperty(
                "--swatch",
                choice.swatch || choice.value || "#e2e8f0",
            );

            const swatch = document.createElement("span");
            swatch.className = "action-option__swatch";
            const label = document.createElement("span");
            label.className = "action-option__label";
            label.textContent = choice.label || String(choice.value ?? "");
            button.appendChild(swatch);
            button.appendChild(label);

            button.onclick = () => {
                setActionModalSelection(choice.value ?? null);
            };

            actionModalOptions.appendChild(button);
            return button;
        });

        if (actionModalConfirm) {
            actionModalConfirm.disabled = !!options.requireChoice && !selectedValue;
        }
    } else if (actionModalField && actionModalInput) {
        if (inputConfig) {
            actionModalField.style.display = "flex";
            actionModalInput.type = inputConfig.type || "text";
            actionModalInput.value =
                inputConfig.value === null || inputConfig.value === undefined
                    ? ""
                    : String(inputConfig.value);
            actionModalInput.placeholder = inputConfig.placeholder || "";
            if (actionModalInput.type === "number") {
                actionModalInput.step = "1";
            } else {
                actionModalInput.removeAttribute("step");
            }
            if (inputConfig.min !== undefined && inputConfig.min !== null) {
                actionModalInput.min = String(inputConfig.min);
            } else {
                actionModalInput.removeAttribute("min");
            }
            if (inputConfig.max !== undefined && inputConfig.max !== null) {
                actionModalInput.max = String(inputConfig.max);
            } else {
                actionModalInput.removeAttribute("max");
            }
            if (actionModalLabel) {
                actionModalLabel.textContent = inputConfig.label || "Value";
            }
            if (actionModalHint) {
                actionModalHint.textContent = inputConfig.hint || "";
                actionModalHint.style.display = inputConfig.hint ? "block" : "none";
            }
        } else {
            actionModalField.style.display = "none";
            actionModalInput.value = "";
        }
    }

    setActionModalError(null);
    setActionModalOpen(true);

    window.setTimeout(() => {
        if (inputConfig && actionModalInput) {
            actionModalInput.focus();
            actionModalInput.select();
            return;
        }
        actionModalConfirm.focus();
    }, 0);

    return new Promise((resolve) => {
        actionModalState = {
            resolve,
            options,
            selectedValue,
            choiceButtons,
        };
        if (choices && selectedValue !== null && selectedValue !== undefined) {
            setActionModalSelection(selectedValue);
        }
    });
}

function submitActionModal() {
    if (!actionModalState) return;
    const options = actionModalState.options || {};
    const inputConfig = options.input || null;
    const choices = Array.isArray(options.choices) ? options.choices : null;
    let value = null;

    if (choices) {
        const selected = actionModalState.selectedValue ?? null;
        if (options.requireChoice && !selected) {
            setActionModalError("Choose a color.");
            return;
        }
        value = selected;
        closeActionModal({ confirmed: true, value });
        return;
    }

    if (inputConfig && actionModalInput) {
        const raw = actionModalInput.value ?? "";
        const trimmed = String(raw).trim();
        if (inputConfig.required && !trimmed) {
            setActionModalError("This field is required.");
            actionModalInput.focus();
            return;
        }
        if (inputConfig.type === "number") {
            const parsed = Number.parseInt(trimmed, 10);
            if (!Number.isFinite(parsed)) {
                setActionModalError("Enter a valid number.");
                actionModalInput.focus();
                return;
            }
            if (inputConfig.min !== undefined && parsed < inputConfig.min) {
                setActionModalError(`Enter a value >= ${inputConfig.min}.`);
                actionModalInput.focus();
                return;
            }
            if (inputConfig.max !== undefined && parsed > inputConfig.max) {
                setActionModalError(`Enter a value <= ${inputConfig.max}.`);
                actionModalInput.focus();
                return;
            }
            value = parsed;
        } else {
            value = trimmed ? trimmed : null;
        }
    }

    closeActionModal({ confirmed: true, value });
}

function initActionModal() {
    if (!actionModal) return;
    const backdrop = actionModal.querySelector("[data-action-dismiss]");
    if (backdrop) {
        backdrop.onclick = () =>
            closeActionModal({ confirmed: false, value: null });
    }
    if (actionModalCancel) {
        actionModalCancel.onclick = () =>
            closeActionModal({ confirmed: false, value: null });
    }
    if (actionModalConfirm) {
        actionModalConfirm.onclick = () => submitActionModal();
    }
    if (actionModalInput) {
        actionModalInput.addEventListener("input", () => setActionModalError(null));
    }
    document.addEventListener("keydown", (event) => {
        if (!actionModal.classList.contains("is-open")) {
            return;
        }
        if (event.key === "Escape") {
            event.preventDefault();
            closeActionModal({ confirmed: false, value: null });
            return;
        }
        if (event.key === "Enter") {
            event.preventDefault();
            submitActionModal();
        }
    });
}

function initFormModal() {
    if (!formModal) return;
    const closeEls = formModal.querySelectorAll("[data-form-dismiss]");
    closeEls.forEach((el) => {
        el.onclick = () => closeFormModal();
    });
    document.addEventListener("keydown", (event) => {
        if (!formModal.classList.contains("is-open")) {
            return;
        }
        if (actionModal && actionModal.classList.contains("is-open")) {
            return;
        }
        if (event.key === "Escape") {
            event.preventDefault();
            closeFormModal();
        }
    });
}

async function showAlert(message, options = {}) {
    await openActionModal({
        title: options.title || "Notice",
        message,
        confirmText: options.confirmText || "OK",
        cancelText: "",
        hideCancel: true,
        tone: options.tone || "info",
        eyebrow: options.eyebrow || "System message",
    });
}

async function confirmAction(message, options = {}) {
    const result = await openActionModal({
        title: options.title || "Confirm action",
        message,
        confirmText: options.confirmText || "Confirm",
        cancelText: options.cancelText || "Cancel",
        tone: options.tone || "info",
        eyebrow: options.eyebrow || "Please confirm",
    });
    return !!result.confirmed;
}

async function confirmDanger(message, options = {}) {
    return confirmAction(message, {
        title: options.title || "Confirm deletion",
        confirmText: options.confirmText || "Delete",
        cancelText: options.cancelText || "Cancel",
        tone: "danger",
        eyebrow: options.eyebrow || "Destructive action",
    });
}

async function promptText(message, options = {}) {
    const result = await openActionModal({
        title: options.title || "Add note",
        message,
        confirmText: options.confirmText || "Save",
        cancelText: options.cancelText || "Cancel",
        tone: options.tone || "info",
        eyebrow: options.eyebrow || "Input required",
        input: {
            type: "text",
            label: options.label || "Value",
            placeholder: options.placeholder || "",
            value: options.value || "",
            hint: options.hint || "",
            required: !!options.required,
        },
    });
    return result.confirmed ? result.value : null;
}

async function promptInteger(label, defaultValue, options = {}) {
    const result = await openActionModal({
        title: options.title || "Enter value",
        message: label,
        confirmText: options.confirmText || "Save",
        cancelText: options.cancelText || "Cancel",
        tone: options.tone || "info",
        eyebrow: options.eyebrow || "Input required",
        input: {
            type: "number",
            label: options.label || label,
            placeholder: options.placeholder || "",
            value: defaultValue ?? "",
            min: options.min,
            max: options.max,
            hint: options.hint || "",
            required: true,
        },
    });
    return result.confirmed ? result.value : null;
}

function promptNumberPorts(options = {}) {
    return new Promise((resolve) => {
        openFormModal({
            eyebrow: options.eyebrow || "Configure",
            title: options.title || "Update",
            content: renderNumberPortsFormMarkup({
                title: options.formTitle || options.title || "Update",
                subtitle: options.subtitle || "",
                chip: options.chip || "",
                numberLabel: options.numberLabel || "Number",
                portsLabel: options.portsLabel || "Ports",
                numberValue: options.number ?? "",
                portsValue: options.ports ?? "",
                saveText: options.saveText || "Save",
                cancelText: options.cancelText || "Cancel",
            }),
            onClose: () => resolve(null),
        });

        const numberInput = document.getElementById("form-modal-number");
        const portsInput = document.getElementById("form-modal-ports");
        const saveBtn = document.getElementById("form-modal-save");
        const cancelBtn = document.getElementById("form-modal-cancel");

        if (numberInput) {
            numberInput.focus();
            numberInput.select();
        }

        const submit = async () => {
            const number = Number.parseInt(numberInput?.value ?? "", 10);
            const ports = Number.parseInt(portsInput?.value ?? "", 10);
            const minNumber = options.minNumber ?? 1;
            const maxNumber = options.maxNumber ?? 96;
            const minPorts = options.minPorts ?? 0;
            const maxPorts = options.maxPorts ?? 96;
            const numberLabel = options.numberLabel || "Number";
            const portsLabel = options.portsLabel || "Ports";

            if (
                !Number.isFinite(number) ||
                number < minNumber ||
                number > maxNumber
            ) {
                await showAlert(
                    `${numberLabel} must be between ${minNumber} and ${maxNumber}.`,
                    { title: "Invalid number", tone: "danger" },
                );
                return;
            }
            if (!Number.isFinite(ports) || ports < minPorts || ports > maxPorts) {
                await showAlert(
                    `${portsLabel} must be between ${minPorts} and ${maxPorts}.`,
                    { title: "Invalid ports", tone: "danger" },
                );
                return;
            }

            closeFormModal({ skipOnClose: true });
            resolve({ number, ports });
        };

        if (saveBtn) {
            saveBtn.onclick = () => submit();
        }
        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }
    });
}

function easeOutCubic(t) {
    return 1 - Math.pow(1 - t, 3);
}

function animateHoverScale(targetScale, { onComplete } = {}) {
    if (!Number.isFinite(targetScale)) {
        return;
    }
    if (hoverAnimationId) {
        cancelAnimationFrame(hoverAnimationId);
    }
    const startTime =
        typeof performance !== "undefined" && performance.now
            ? performance.now()
            : Date.now();
    hoverAnimationStart = startTime;
    hoverAnimationFrom = hoverScale;
    hoverAnimationTo = targetScale;

    const step = (now) => {
        const safeNow = Number.isFinite(now)
            ? now
            : typeof performance !== "undefined" && performance.now
              ? performance.now()
              : Date.now();
        const elapsed = safeNow - hoverAnimationStart;
        const progress = Math.min(1, elapsed / HOVER_ANIMATION_MS);
        const eased = easeOutCubic(progress);
        hoverScale =
            hoverAnimationFrom +
            (hoverAnimationTo - hoverAnimationFrom) * eased;
        applyHoverPinSize(currentPinSize);
        if (progress < 1) {
            hoverAnimationId = requestAnimationFrame(step);
        } else {
            hoverAnimationId = null;
            if (typeof onComplete === "function") {
                onComplete();
            }
        }
    };

    hoverAnimationId = requestAnimationFrame(step);
}

function updateHoverLayers() {
    if (!map || !map.getLayer) {
        return;
    }
    HOVER_LAYER_TYPES.forEach((kind) => {
        const layerId = getHoverLayerId(kind);
        const key = ASSET_LAYER_KEYS[kind];
        if (!layerId || !key || !map.getLayer(layerId)) {
            return;
        }
        const isVisible = layerVisibility[key];
        map.setLayoutProperty(
            layerId,
            "visibility",
            isVisible ? "visible" : "none",
        );
        if (!isVisible || !hoverAsset || hoverAsset.kind !== kind) {
            map.setFilter(layerId, ["==", ["get", "id"], -1]);
            return;
        }
        map.setFilter(layerId, ["==", ["get", "id"], hoverAsset.id]);
    });
}

function setHoverAsset(asset) {
    if (asset) {
        if (
            hoverAsset &&
            hoverAsset.kind === asset.kind &&
            hoverAsset.id === asset.id
        ) {
            return;
        }
        hoverAsset = asset;
        updateHoverLayers();
        animateHoverScale(HOVER_PIN_SCALE);
        return;
    }

    if (!hoverAsset) {
        return;
    }
    if (hoverAnimationId && hoverAnimationTo === 1) {
        return;
    }
    const lastAsset = hoverAsset;
    animateHoverScale(1, {
        onComplete: () => {
            if (hoverAsset === lastAsset) {
                hoverAsset = null;
                updateHoverLayers();
            }
        },
    });
}

function clearHoverAsset() {
    setHoverAsset(null);
}

function getHoverAssetFromEvent(e) {
    const feature = e?.features?.[0];
    const kind = feature?.properties?.kind;
    const id = Number(feature?.properties?.id);
    if (!kind || !Number.isFinite(id)) {
        return null;
    }
    const normalized = String(kind).toLowerCase();
    if (!ALL_ASSET_TYPES.includes(normalized)) {
        return null;
    }
    return { kind: normalized, id };
}

function updateHoverAssetFromEvent(e) {
    const asset = getHoverAssetFromEvent(e);
    if (asset) {
        setHoverAsset(asset);
        return;
    }
    if (hoverAsset) {
        clearHoverAsset();
    }
}

function showHoverPopup(e) {
    const feature = e.features?.[0];
    if (!feature) return;
    const html = buildHoverPopup(feature);
    if (!html) return;
    hoverPopup.setLngLat(e.lngLat).setHTML(html).addTo(map);
    hoverPopupOpen = true;
}

function moveHoverPopup(e) {
    updateHoverAssetFromEvent(e);
    if (!hoverPopupOpen) return;
    hoverPopup.setLngLat(e.lngLat);
}

function hideHoverPopup() {
    if (!hoverPopupOpen) return;
    hoverPopup.remove();
    hoverPopupOpen = false;
}

function handleHoverEnter(e) {
    map.getCanvas().style.cursor = "pointer";
    updateHoverAssetFromEvent(e);
    showHoverPopup(e);
}

function handleHoverLeave() {
    map.getCanvas().style.cursor = "";
    hideHoverPopup();
    clearHoverAsset();
}

function bindHoverPopups() {
    const layers = [
        ...getAllAssetQueryLayers(),
        "cables",
    ];
    layers.forEach((layerId) => {
        if (!map.getLayer(layerId)) return;
        map.off("mouseenter", layerId, handleHoverEnter);
        map.off("mousemove", layerId, moveHoverPopup);
        map.off("mouseleave", layerId, handleHoverLeave);
        map.on("mouseenter", layerId, handleHoverEnter);
        map.on("mousemove", layerId, moveHoverPopup);
        map.on("mouseleave", layerId, handleHoverLeave);
    });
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


function getTracePointFromGeometry(geometry) {
    if (!geometry || !geometry.type) return null;
    if (geometry.type === "Point") {
        return geometry;
    }
    if (geometry.type === "LineString") {
        const coords = geometry.coordinates || [];
        if (!coords.length) return null;
        return { type: "Point", coordinates: coords[Math.floor(coords.length / 2)] };
    }
    if (geometry.type === "MultiLineString") {
        const line = (geometry.coordinates || [])[0] || [];
        if (!line.length) return null;
        return { type: "Point", coordinates: line[Math.floor(line.length / 2)] };
    }
    if (geometry.type === "Polygon") {
        const ring = (geometry.coordinates || [])[0] || [];
        if (!ring.length) return null;
        let sumX = 0;
        let sumY = 0;
        let count = 0;
        ring.forEach((coord) => {
            if (!Array.isArray(coord) || coord.length < 2) return;
            sumX += Number(coord[0]);
            sumY += Number(coord[1]);
            count += 1;
        });
        if (!count) return null;
        return { type: "Point", coordinates: [sumX / count, sumY / count] };
    }
    if (geometry.type === "MultiPolygon") {
        const polygon = (geometry.coordinates || [])[0] || [];
        const ring = polygon[0] || [];
        if (!ring.length) return null;
        let sumX = 0;
        let sumY = 0;
        let count = 0;
        ring.forEach((coord) => {
            if (!Array.isArray(coord) || coord.length < 2) return;
            sumX += Number(coord[0]);
            sumY += Number(coord[1]);
            count += 1;
        });
        if (!count) return null;
        return { type: "Point", coordinates: [sumX / count, sumY / count] };
    }
    return null;
}

function buildTraceSteps(trace) {
    const nodes = trace?.nodes || trace?.path || [];
    const edges = trace?.edges || [];
    traceNodeGeometry = {};
    const steps = [];
    nodes.forEach((node, index) => {
        const props = node.props || {};
        const label = props.label || node.label || `${node.type} #${node.id}`;
        const key = `${node.type}:${node.id}`;
        if (props.geometry) {
            traceNodeGeometry[key] = props.geometry;
        }
        const edge = index === 0 ? null : edges[index - 1];
        const actionParts = [];
        if (!edge) {
            actionParts.push("Start");
        } else {
            const kindLabel = {
                patch: "Patch",
                splice: "Splice",
                split: "Split",
                cable_end: "Cable",
                terminate: "Terminate",
            }[edge.kind] || "Link";
            actionParts.push(kindLabel);
            let percent = null;
            if (Number.isFinite(edge.percent)) {
                percent = edge.percent;
            } else if (edge.note) {
                const match = String(edge.note).match(/(\d+(?:\.\d+)?)\s*%/);
                if (match) {
                    percent = Number(match[1]);
                }
            }
            if (Number.isFinite(percent)) {
                actionParts.push(`${percent}%`);
            }
            if (edge.note) {
                actionParts.push(edge.note);
            }
        }
        const fromLabel = index > 0 ? steps[index - 1]?.label || null : null;
        steps.push({
            key,
            label,
            type: node.type,
            kind: edge?.kind || "start",
            action: actionParts.join(" - "),
            from: fromLabel,
            geometry: props.geometry || null,
            edge,
        });
    });

    const counts = edges.reduce(
        (acc, edge) => {
            acc.total += 1;
            if (edge.kind === "split") acc.splits += 1;
            if (edge.kind === "splice") acc.splices += 1;
            if (edge.kind === "patch") acc.patches += 1;
            return acc;
        },
        { total: 0, splits: 0, splices: 0, patches: 0 },
    );

    const features = steps
        .map((step, index) => {
            const point = getTracePointFromGeometry(step.geometry);
            if (!point) return null;
            return {
                type: "Feature",
                geometry: point,
                properties: {
                    step: index + 1,
                    kind: step.kind,
                    label: step.label,
                    action: step.action,
                },
            };
        })
        .filter(Boolean);

    return {
        steps,
        edges,
        counts,
        startLabel: steps[0]?.label || null,
        endLabel: steps[steps.length - 1]?.label || null,
        features,
    };
}

function setTraceSteps(trace) {
    if (!trace) {
        currentTraceSteps = null;
        const source = map.getSource("trace-steps");
        if (source) {
            source.setData(emptyFeatureCollection());
        }
        return null;
    }
    currentTraceSteps = buildTraceSteps(trace);
    const source = map.getSource("trace-steps");
    if (!source) {
        return currentTraceSteps;
    }
    source.setData({
        type: "FeatureCollection",
        features: currentTraceSteps.features || [],
    });
    return currentTraceSteps;
}

function formatTraceNodeType(type) {
    const value = String(type || "").toUpperCase();
    if (value === "SITE") return "Site";
    if (value === "TOWER") return "Tower";
    if (value === "MANHOLE") return "Manhole";
    if (value === "BUILDING") return "Building";
    if (value === "CLOSURE") return "Box";
    if (value === "ODF_PORT") return "ODF Port";
    if (value === "OLT_PORT") return "OLT Port";
    if (value === "ONU_PORT") return "ONU Port";
    if (value === "ONU") return "ONU";
    if (value === "ODF") return "ODF";
    if (value === "SPLITTER") return "Splitter";
    if (value === "SPLITTER_PORT") return "Splitter Port";
    if (value === "CABLE") return "Cable";
    if (value === "FIBER") return "Fiber";
    return value || "Node";
}

function traceNodeGlyph(type) {
    const value = String(type || "").toUpperCase();
    if (value === "CLOSURE") return "BX";
    if (value === "ODF_PORT") return "ODF";
    if (value === "OLT_PORT") return "OLT";
    if (value === "ONU_PORT") return "ONU";
    if (value === "ONU") return "ONU";
    if (value === "SPLITTER_PORT") return "SP";
    if (value === "SPLITTER") return "SP";
    if (value === "CABLE") return "CB";
    if (value === "FIBER") return "F";
    if (value === "MANHOLE") return "MH";
    return value ? value.charAt(0) : "?";
}

function formatTraceLinkKind(kind) {
    const value = String(kind || "").toLowerCase();
    if (value === "split") return "Split";
    if (value === "splice") return "Splice";
    if (value === "patch") return "Patch";
    if (value === "terminate") return "Terminate";
    if (value === "cable_end") return "Cable";
    return "Link";
}

function renderTraceLink(edge) {
    if (!edge) return "";
    const kind = String(edge.kind || "").toLowerCase();
    const label = formatTraceLinkKind(kind);
    const noteParts = [];
    if (Number.isFinite(edge.percent)) {
        noteParts.push(`${edge.percent}%`);
    }
    if (edge.note) {
        noteParts.push(edge.note);
    }
    const note = noteParts.join(" • ");
    const swatch = edge.color || "";
    const swatchStyle = swatch ? ` style="--link-color:${escapeHtml(swatch)}"` : "";
    return `
      <div class="trace-journey__link trace-journey__link--${escapeHtml(
          kind || "link",
      )}">
        <span class="trace-journey__link-dot"${swatchStyle}></span>
        <div class="trace-journey__link-body">
          <div class="trace-journey__link-title">${escapeHtml(label)}</div>
          ${note ? `<div class="trace-journey__link-note">${escapeHtml(note)}</div>` : ""}
        </div>
      </div>
    `;
}

function renderTraceStudio(trace) {
    if (!traceStudio || !traceStudioBody) return;
    mountTraceStudio();
    if (!trace || !(trace?.nodes || []).length) {
        traceStudioBody.innerHTML =
            '<div class="empty-state">No trace data available.</div>';
        return;
    }

    const built = currentTraceSteps || buildTraceSteps(trace);
    if (!currentTraceSteps) {
        currentTraceSteps = built;
    }
    const steps = built.steps || [];
    if (traceStudioTitle) {
        traceStudioTitle.textContent = built.startLabel
            ? `Trace: ${built.startLabel}`
            : "Trace view";
    }
    if (traceStudioSubtitle) {
        traceStudioSubtitle.textContent = built.endLabel
            ? `Ends at ${built.endLabel}`
            : "Trace overview";
    }
    if (traceStudioSummary) {
        const chips = [
            `<span class="trace-summary__chip">Stops: ${steps.length}</span>`,
            `<span class="trace-summary__chip">Links: ${built.counts.total}</span>`,
            built.counts.splits
                ? `<span class="trace-summary__chip">Splits: ${built.counts.splits}</span>`
                : "",
            built.counts.splices
                ? `<span class="trace-summary__chip">Splices: ${built.counts.splices}</span>`
                : "",
            built.counts.patches
                ? `<span class="trace-summary__chip">Patches: ${built.counts.patches}</span>`
                : "",
        ]
            .filter(Boolean)
            .join("");
        traceStudioSummary.innerHTML = chips;
    }

    const edges = built.edges || trace.edges || [];
    traceStudioBody.innerHTML = `
      <div class="trace-journey">
        ${steps
            .map((step, index) => {
                const typeLabel = formatTraceNodeType(step.type);
                const glyph = traceNodeGlyph(step.type);
                const link = index < edges.length ? renderTraceLink(edges[index]) : "";
                return `
                  <div class="trace-journey__node trace-journey__node--${escapeHtml(
                      String(step.kind || "start"),
                  )}" data-trace-node="${escapeHtml(step.key)}">
                    <div class="trace-journey__icon">${escapeHtml(glyph)}</div>
                    <div class="trace-journey__content">
                      <div class="trace-journey__title">${escapeHtml(step.label)}</div>
                      <div class="trace-journey__meta">${escapeHtml(typeLabel)}</div>
                      ${
                          step.action
                              ? `<div class="trace-journey__action">${escapeHtml(
                                    step.action,
                                )}</div>`
                              : ""
                      }
                    </div>
                    <div class="trace-journey__chip">${escapeHtml(
                        typeLabel,
                    )}</div>
                  </div>
                  ${link}
                `;
            })
            .join("")}
      </div>
    `;

    const stepButtons = traceStudioBody.querySelectorAll("[data-trace-node]");
    stepButtons.forEach((btn) => {
        btn.onclick = () => {
            const key = btn.getAttribute("data-trace-node");
            focusTraceNode(key);
        };
    });
}

function setTraceStudioOpen(open) {
    if (!traceStudio) return;
    if (open) {
        mountTraceStudio();
    }
    traceStudio.classList.toggle("is-open", open);
    traceStudio.setAttribute("aria-hidden", open ? "false" : "true");
    if (open) {
        traceStudio.scrollIntoView({ behavior: "smooth", block: "start" });
    }
}

function getVisibleTraceHost() {
    const candidates = Array.from(
        document.querySelectorAll("#details #trace, #trace"),
    );
    return (
        candidates.find((el) => el.offsetParent !== null) ||
        candidates[0] ||
        null
    );
}

function mountTraceStudio() {
    if (!traceStudio) return;
    if (detailsEl) {
        if (traceStudio.parentElement !== detailsEl) {
            detailsEl.prepend(traceStudio);
        }
        traceStudio.classList.add("trace-studio--docked");
        return;
    }
    const host = getVisibleTraceHost();
    if (!host) return;
    if (traceStudio.parentElement !== host) {
        host.innerHTML = "";
        host.appendChild(traceStudio);
    }
    traceStudio.classList.add("trace-studio--docked");
}

function fitTraceToMap() {
    if (!map) return;
    let bounds = null;
    const highlight = currentTraceHighlight?.segments_geojson;
    if (highlight?.features?.length) {
        highlight.features.forEach((feature) => {
            const geometry = feature.geometry;
            if (!geometry) return;
            const coords = geometry.coordinates || [];
            if (!coords.length) return;
            const extend = (coord) => {
                if (!bounds) {
                    bounds = new maplibregl.LngLatBounds(coord, coord);
                } else {
                    bounds.extend(coord);
                }
            };
            if (geometry.type === "LineString") {
                coords.forEach((coord) => extend(coord));
            } else if (geometry.type === "MultiLineString") {
                coords.forEach((line) => line.forEach((coord) => extend(coord)));
            }
        });
    }
    if (!bounds && currentTraceSteps?.features?.length) {
        currentTraceSteps.features.forEach((feature) => {
            const coord = feature.geometry?.coordinates;
            if (!Array.isArray(coord)) return;
            if (!bounds) {
                bounds = new maplibregl.LngLatBounds(coord, coord);
            } else {
                bounds.extend(coord);
            }
        });
    }
    if (bounds) {
        map.fitBounds(bounds, { padding: 80 });
    }
}

function initTraceStudio() {
    if (!traceStudio) return;
    if (traceStudioClose) {
        traceStudioClose.onclick = () => setTraceStudioOpen(false);
    }
    if (traceStudioClear) {
        traceStudioClear.onclick = () => clearTrace();
    }
    if (traceStudioFit) {
        traceStudioFit.onclick = () => fitTraceToMap();
    }
    document.addEventListener("keydown", (event) => {
        if (!traceStudio.classList.contains("is-open")) {
            return;
        }
        if (event.key === "Escape") {
            event.preventDefault();
            setTraceStudioOpen(false);
        }
    });
}

function clearTrace() {
    traceNodeGeometry = {};
    currentTraceData = null;
    currentTraceSteps = null;
    setTraceHighlight(null);
    setTraceSteps(null);
    setTraceStudioOpen(false);
    traceStudio?.classList.remove("trace-studio--docked");
    if (traceStudioSummary) {
        traceStudioSummary.innerHTML = "";
    }
    if (traceStudioBody) {
        traceStudioBody.innerHTML = "";
    }
    if (traceStudioTitle) {
        traceStudioTitle.textContent = "Trace";
    }
    if (traceStudioSubtitle) {
        traceStudioSubtitle.textContent = "Select a fiber or port to trace.";
    }
    const traceEl = document.getElementById("trace");
    if (traceEl) {
        traceEl.innerHTML = "";
    }
}

function buildClusterFeatureCollection(data, key, kind) {
    const collection = data?.[key];
    if (!collection || !Array.isArray(collection.features)) {
        return emptyFeatureCollection();
    }
    const features = collection.features
        .filter((feature) => feature && feature.geometry)
        .map((feature) => ({
            type: "Feature",
            geometry: feature.geometry,
            properties: {
                ...(feature.properties || {}),
                kind: feature.properties?.kind || kind,
            },
        }));
    return { type: "FeatureCollection", features };
}

function buildSelectedFeatureCollection(data, key, kind) {
    const selection = bulkSelection[kind];
    const collection = data?.[key];
    if (!selection || !selection.size || !collection?.features) {
        return emptyFeatureCollection();
    }
    const features = collection.features
        .filter((feature) => selection.has(Number(feature?.properties?.id)))
        .map((feature) => ({
            type: "Feature",
            geometry: feature.geometry,
            properties: { ...(feature.properties || {}), kind },
        }));
    return { type: "FeatureCollection", features };
}

function ensureSelectionSources() {
    BULK_DELETE_TYPES.forEach(({ key }) => {
        const sourceId = `src-${key}-selected`;
        if (!map.getSource(sourceId)) {
            map.addSource(sourceId, {
                type: "geojson",
                data: emptyFeatureCollection(),
            });
        }
    });
}

function ensureSelectionLayers() {
    BULK_DELETE_TYPES.forEach(({ key, kind }) => {
        const sourceId = `src-${key}-selected`;
        const haloId = `${key}-selected-halo`;
        const color = PIN_COLORS[kind];
        if (!map.getLayer(haloId)) {
            map.addLayer(
                {
                    id: haloId,
                    type: "circle",
                    source: sourceId,
                    paint: {
                        "circle-color": withAlpha(color, 0.2),
                        "circle-radius": getSelectionHaloRadius(),
                        "circle-stroke-color": color,
                        "circle-stroke-width": 2,
                    },
                },
                key,
            );
        }
    });
}

function ensureHoverLayers() {
    HOVER_LAYER_TYPES.forEach((kind) => {
        const key = ASSET_LAYER_KEYS[kind];
        const layerId = getHoverLayerId(kind);
        const sourceId = key ? `src-${key}` : null;
        if (!key || !layerId || !sourceId) {
            return;
        }
        if (!map.getSource(sourceId) || map.getLayer(layerId)) {
            return;
        }
        map.addLayer({
            id: layerId,
            type: "symbol",
            source: sourceId,
            layout: {
                "icon-image": `pin-${kind}`,
                "icon-size": getHoverIconSizeExpression(currentPinSize),
                "icon-anchor": "bottom",
                "icon-allow-overlap": true,
                "icon-ignore-placement": true,
            },
            paint: {
                "icon-opacity": 1,
            },
            filter: ["==", ["get", "id"], -1],
        });
    });
    updateHoverLayers();
}

function ensureDistributionHoverLayers() {
    const sourceId = "src-distribute-hover";
    if (!map.getSource(sourceId)) {
        map.addSource(sourceId, {
            type: "geojson",
            data: emptyFeatureCollection(),
        });
    }
    if (!map.getLayer("distribute-hover-halo")) {
        map.addLayer(
            {
                id: "distribute-hover-halo",
                type: "circle",
                source: sourceId,
                paint: {
                    "circle-color": ["get", "color"],
                    "circle-opacity": 0.25,
                    "circle-radius": getHoverHaloRadius(),
                    "circle-stroke-color": ["get", "color"],
                    "circle-stroke-width": 2,
                    "circle-blur": 0.2,
                    "circle-radius-transition": { duration: 160, delay: 0 },
                    "circle-opacity-transition": { duration: 160, delay: 0 },
                },
            },
            "sites",
        );
    }
    if (!map.getLayer("distribute-hover-icon")) {
        map.addLayer({
            id: "distribute-hover-icon",
            type: "symbol",
            source: sourceId,
            layout: {
                "icon-image": ["get", "icon"],
                "icon-size": getHoverIconSize(),
                "icon-anchor": "bottom",
                "icon-allow-overlap": true,
                "icon-ignore-placement": true,
            },
            paint: {
                "icon-opacity": 1,
                "icon-opacity-transition": { duration: 160, delay: 0 },
            },
        });
    }
}

function updateSelectionSources() {
    if (!mapFeatureData) {
        return;
    }
    BULK_DELETE_TYPES.forEach(({ key, kind }) => {
        const sourceId = `src-${key}-selected`;
        if (!map.getSource(sourceId)) {
            return;
        }
        const data = buildSelectedFeatureCollection(mapFeatureData, key, kind);
        map.getSource(sourceId).setData(data);
    });
}

function updateDistributionHover(asset) {
    distributionHoverAsset = asset && asset.kind && Number.isFinite(asset.id)
        ? { kind: asset.kind, id: asset.id }
        : null;
    const source = map?.getSource?.("src-distribute-hover");
    if (!source) {
        return;
    }
    if (!distributionHoverAsset) {
        source.setData(emptyFeatureCollection());
        return;
    }
    const feature = getAssetFeature(
        distributionHoverAsset.kind,
        distributionHoverAsset.id,
    );
    const geometry = feature?.geometry;
    if (!geometry) {
        source.setData(emptyFeatureCollection());
        return;
    }
    const kind = distributionHoverAsset.kind;
    const color = PIN_COLORS[kind] || "#2563eb";
    const icon = `pin-${kind}`;
    source.setData({
        type: "FeatureCollection",
        features: [
            {
                type: "Feature",
                geometry,
                properties: {
                    kind,
                    color,
                    icon,
                },
            },
        ],
    });
}

function addClusterLayers(key, pinId, color) {
    const sourceId = `src-${key}-cluster`;
    const circleLayerId = `${key}-clusters`;
    const countLayerId = `${key}-cluster-count`;
    const unclusteredLayerId = `${key}-unclustered`;
    if (map.getSource(sourceId) && !map.getLayer(circleLayerId)) {
        map.addLayer({
            id: circleLayerId,
            type: "circle",
            source: sourceId,
            filter: ["has", "point_count"],
            paint: {
                "circle-color": [
                    "step",
                    ["get", "point_count"],
                    withAlpha(color, 0.35),
                    10,
                    withAlpha(color, 0.45),
                    50,
                    withAlpha(color, 0.6),
                ],
                "circle-radius": [
                    "step",
                    ["get", "point_count"],
                    18,
                    10,
                    22,
                    30,
                    26,
                    60,
                    32,
                    120,
                    38,
                ],
                "circle-stroke-color": "rgba(255,255,255,0.8)",
                "circle-stroke-width": 2,
                "circle-opacity": 0.9,
                "circle-radius-transition": { duration: 180, delay: 0 },
                "circle-opacity-transition": { duration: 180, delay: 0 },
            },
        });
    }
    if (map.getSource(sourceId) && !map.getLayer(countLayerId)) {
        map.addLayer({
            id: countLayerId,
            type: "symbol",
            source: sourceId,
            filter: ["has", "point_count"],
            layout: {
                "icon-image": pinId,
                "icon-size": 0.55 * currentPinSize,
                "icon-allow-overlap": true,
                "text-field": "{point_count_abbreviated}",
                "text-size": 12,
                "text-offset": [0, 0.6],
                "text-font": [
                    "IBM Plex Sans SemiBold",
                    "Open Sans Semibold",
                    "Arial Unicode MS Bold",
                ],
                "text-allow-overlap": true,
            },
            paint: {
                "text-color": "#0f172a",
                "text-halo-color": "#ffffff",
                "text-halo-width": 1.2,
                "text-opacity-transition": { duration: 180, delay: 0 },
                "icon-opacity-transition": { duration: 180, delay: 0 },
            },
        });
    }
    if (map.getSource(sourceId) && !map.getLayer(unclusteredLayerId)) {
        map.addLayer({
            id: unclusteredLayerId,
            type: "symbol",
            source: sourceId,
            filter: ["!", ["has", "point_count"]],
            layout: {
                "icon-image": pinId,
                "icon-size": getPinIconSizeExpression(currentPinSize),
                "icon-anchor": "bottom",
                "icon-allow-overlap": true,
                "icon-ignore-placement": true,
            },
            paint: {
                "icon-opacity": 1,
                "icon-opacity-transition": { duration: 180, delay: 0 },
            },
        });
    }
}

function ensureClusterLayers() {
    if (!isClusteringEnabled()) {
        return;
    }
    CLUSTER_TYPES.forEach(({ key, pin, color }) => {
        addClusterLayers(key, pin, color);
    });
}

function removeClusterLayers(key) {
    const circleLayerId = `${key}-clusters`;
    const countLayerId = `${key}-cluster-count`;
    const unclusteredLayerId = `${key}-unclustered`;
    if (map.getLayer(unclusteredLayerId)) {
        map.removeLayer(unclusteredLayerId);
    }
    if (map.getLayer(countLayerId)) {
        map.removeLayer(countLayerId);
    }
    if (map.getLayer(circleLayerId)) {
        map.removeLayer(circleLayerId);
    }
}

function removeClusterSources() {
    CLUSTER_TYPES.forEach(({ key }) => {
        removeClusterLayers(key);
        const sourceId = `src-${key}-cluster`;
        if (map.getSource(sourceId)) {
            map.removeSource(sourceId);
        }
    });
}

function ensureClusterSources(radius, data = mapFeatureData) {
    if (!isClusteringEnabled(radius) || !data) {
        return;
    }
    CLUSTER_TYPES.forEach(({ key, kind }) => {
        const sourceId = `src-${key}-cluster`;
        const clusterData = buildClusterFeatureCollection(data, key, kind);
        if (map.getSource(sourceId)) {
            map.getSource(sourceId).setData(clusterData);
        } else {
            map.addSource(sourceId, {
                type: "geojson",
                data: clusterData,
                cluster: true,
                clusterRadius: radius,
                clusterMaxZoom: currentClusterMaxZoom,
            });
        }
    });
}

function syncClusterSources(radius, data = mapFeatureData) {
    if (!isClusteringEnabled(radius)) {
        removeClusterSources();
        return;
    }
    ensureClusterSources(radius, data);
}

function applyPinLayerVisibility() {
    const clustering = isClusteringEnabled();
    CLUSTER_TYPES.forEach(({ key }) => {
        const layerId = key;
        const unclusteredLayerId = `${key}-unclustered`;
        const hoverLayerId = `${key}-hover`;
        if (!map.getLayer(layerId)) {
            return;
        }
        const shouldShow = layerVisibility[key];
        const baseVisibility =
            shouldShow && !clustering ? "visible" : "none";
        map.setLayoutProperty(layerId, "visibility", baseVisibility);
        map.setPaintProperty(
            layerId,
            "icon-opacity",
            baseVisibility === "visible" ? 1 : 0,
        );
        if (map.getLayer(unclusteredLayerId)) {
            const clusteredVisibility =
                shouldShow && clustering ? "visible" : "none";
            map.setLayoutProperty(
                unclusteredLayerId,
                "visibility",
                clusteredVisibility,
            );
            map.setPaintProperty(
                unclusteredLayerId,
                "icon-opacity",
                clusteredVisibility === "visible" ? 1 : 0,
            );
        }
        if (map.getLayer(hoverLayerId)) {
            map.setLayoutProperty(
                hoverLayerId,
                "visibility",
                shouldShow ? "visible" : "none",
            );
            if (
                !shouldShow &&
                hoverAsset &&
                ASSET_LAYER_KEYS[hoverAsset.kind] === key
            ) {
                clearHoverAsset();
            }
        }
    });
}

function getAssetLayersForQuery(kind) {
    const base = ASSET_LAYER_KEYS[kind];
    if (!base || !map || !map.getLayer) {
        return [];
    }
    const layers = [];
    const unclustered = `${base}-unclustered`;
    if (map.getLayer(unclustered)) {
        layers.push(unclustered);
    }
    if (map.getLayer(base)) {
        layers.push(base);
    }
    return layers;
}

const ALL_ASSET_TYPES = ["site", "manhole", "tower", "building"];

function getAllAssetQueryLayers(types = ALL_ASSET_TYPES) {
    return types.flatMap((type) => getAssetLayersForQuery(type));
}

function updateClusterVisibility() {
    const showClusters = isClusteringEnabled();
    CLUSTER_TYPES.forEach(({ key }) => {
        const visibility =
            layerVisibility[key] && showClusters ? "visible" : "none";
        const circleLayerId = `${key}-clusters`;
        const countLayerId = `${key}-cluster-count`;
        if (map.getLayer(circleLayerId)) {
            map.setLayoutProperty(circleLayerId, "visibility", visibility);
        }
        if (map.getLayer(countLayerId)) {
            map.setLayoutProperty(countLayerId, "visibility", visibility);
        }
    });
}

function syncClusterRadiusForZoom(zoom, { force = false } = {}) {
    const nextRadius = resolveClusterRadiusForZoom(zoom);
    if (!force && nextRadius === currentClusterRadius) {
        updateClusterVisibility();
        applyPinLayerVisibility();
        return;
    }
    currentClusterRadius = nextRadius;
    removeClusterSources();
    if (isClusteringEnabled(nextRadius)) {
        ensureClusterSources(nextRadius, mapFeatureData);
        ensureClusterLayers();
        bindClusterEvents();
    }
    updateClusterVisibility();
    applyPinLayerVisibility();
}

function bindClusterEvents() {
    if (clusterEventsBound) {
        return;
    }
    const ready = CLUSTER_TYPES.every(({ key }) =>
        map.getLayer(`${key}-clusters`),
    );
    if (!ready) {
        return;
    }
    clusterEventsBound = true;
    CLUSTER_TYPES.forEach(({ key }) => {
        const layerId = `${key}-clusters`;
        const sourceId = `src-${key}-cluster`;
        map.on("click", layerId, (e) => {
            if (!e.features || !e.features.length) {
                return;
            }
            if (tool) {
                return;
            }
            const feature = e.features[0];
            const coordinates = feature.geometry?.coordinates;
            const clusterId = feature.properties?.cluster_id;
            const source = map.getSource(sourceId);
            if (!source || clusterId === undefined || !coordinates) {
                return;
            }
            source.getClusterExpansionZoom(clusterId, (err, zoom) => {
                if (err) {
                    return;
                }
                map.easeTo({
                    center: coordinates,
                    zoom: zoom,
                    duration: 420,
                });
            });
        });
        map.on("mouseenter", layerId, () => {
            map.getCanvas().style.cursor = "pointer";
        });
        map.on("mouseleave", layerId, () => {
            map.getCanvas().style.cursor = "";
        });
    });
}

function updateLegendCounts() {
    if (!mapFeatureData) {
        return;
    }
    const counts = {
        site: mapFeatureData?.sites?.features?.length || 0,
        manhole: mapFeatureData?.manholes?.features?.length || 0,
        tower: mapFeatureData?.towers?.features?.length || 0,
        building: mapFeatureData?.buildings?.features?.length || 0,
    };
    Object.entries(legendCountEls).forEach(([key, el]) => {
        if (!el) {
            const node = document.querySelector(
                `[data-legend-count="${key}"]`,
            );
            legendCountEls[key] = node;
        }
        const target = legendCountEls[key];
        if (target) {
            target.textContent = String(counts[key] || 0);
        }
    });
}

function clearDetails() {
    clearTrace();
    if (detailsEl) {
        detailsEl.innerHTML =
            '<div class="small">Click a site, manhole, tower, building, or cable to view details.</div>';
    }
}

function buildToolIndicatorMessage(activeTool) {
    if (!activeTool) {
        return "";
    }
    const label = TOOL_LABELS[activeTool] || activeTool;
    if (["site", "manhole", "tower", "building"].includes(activeTool)) {
        return `${label} mode — click the map to place. Esc to cancel.`;
    }
    if (activeTool === "cable") {
        return "Draw Cable — click start, route points, then click end. Esc to cancel.";
    }
    if (activeTool === "move") {
        return "Move Asset — drag a pin to move. Esc to cancel.";
    }
    if (activeTool === "connect-ports") {
        return "Connect Ports — click two ports to link. Esc to cancel.";
    }
    if (activeTool === "bulk-delete") {
        return "Bulk Delete — click assets to select. Esc to cancel.";
    }
    if (activeTool === "bulk-add") {
        return "Bulk Add — click the map to add multiple. Esc to cancel.";
    }
    return `Mode: ${label}`;
}

function updateToolUi() {
    if (toolStatusEl) {
        const message = buildToolIndicatorMessage(tool);
        const isActive = !!tool;
        const isAdding =
            !!tool && ["site", "manhole", "tower", "building"].includes(tool);
        toolStatusEl.textContent = message;
        toolStatusEl.dataset.tool = tool || "";
        toolStatusEl.classList.toggle("is-active", isActive);
        toolStatusEl.classList.toggle("is-adding", isAdding);
    }
    toolButtons.forEach((btn) => {
        const isActive = btn.getAttribute("data-tool") === tool;
        btn.classList.toggle("is-active", isActive);
    });
}

function isTypingTarget(target) {
    if (!target) return false;
    const tag = target.tagName;
    if (!tag) return false;
    if (tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT") {
        return true;
    }
    return target.isContentEditable;
}

function initToolShortcuts() {
    document.addEventListener("keydown", (event) => {
        if (isTypingTarget(event.target)) {
            return;
        }
        if (actionModal?.classList.contains("is-open")) {
            return;
        }
        if (formModal?.classList.contains("is-open")) {
            return;
        }

        if (event.key === "Escape") {
            if (distributionMapPanel) {
                event.preventDefault();
                closeDistributionMapPlanner();
                return;
            }
            if (tool) {
                event.preventDefault();
                setTool(null);
            }
            return;
        }

        if (event.key === "Backspace" || event.key === "Delete") {
            if (
                tool === "cable" &&
                cableStart &&
                !cableEnd &&
                cableRoute.length > 1
            ) {
                event.preventDefault();
                cableRoute.pop();
                updateTempRoute();
                cableForm();
            }
            return;
        }

        if (event.ctrlKey || event.metaKey || event.altKey || event.repeat) {
            return;
        }

        const key = event.key.toLowerCase();
        if (key === "s") {
            event.preventDefault();
            toggleTool("site");
            return;
        }
        if (key === "m") {
            event.preventDefault();
            toggleTool("manhole");
            return;
        }
        if (key === "t") {
            event.preventDefault();
            toggleTool("tower");
            return;
        }
        if (key === "b") {
            event.preventDefault();
            toggleTool("building");
            return;
        }
        if (key === "e" || key === "a") {
            event.preventDefault();
            setActiveSidebarTool("edit");
            return;
        }
        if (key === "c") {
            event.preventDefault();
            toggleTool("cable");
            return;
        }
        if (key === "d") {
            event.preventDefault();
            setActiveSidebarTool("edit");
            setTool("bulk-delete");
            return;
        }
        if (key === "i") {
            event.preventDefault();
            setActiveSidebarTool("info");
            return;
        }
    });
}

function isCabinetModalOpen() {
    const modal = document.getElementById("cabinet-modal");
    return !!modal && modal.classList.contains("is-open");
}

function updatePortDragState() {
    const modalOpen = isCabinetModalOpen();
    const portNodes = document.querySelectorAll(
        ".odf-port[data-trace-type][data-trace-id]",
    );
    portNodes.forEach((node) => {
        const data = getPortData(node);
        if (!data || !isConnectableType(data.type)) {
            return;
        }
        if (!node.dataset.portTitle) {
            node.dataset.portTitle = node.getAttribute("title") || "";
        }
        const connected = isPortConnected(data.type, data.id);
        if (connected) {
            const color = getPortConnectionColor(data.type, data.id);
            node.style.setProperty("--port-conn-color", color);
            node.style.setProperty(
                "--port-conn-glow",
                hexToRgba(color, 0.5),
            );
        } else {
            node.style.removeProperty("--port-conn-color");
            node.style.removeProperty("--port-conn-glow");
        }
        node.classList.toggle("port-connected", connected);
        const baseTitle = node.dataset.portTitle || "";
        let nextTitle = baseTitle;
        if (connected) {
            if (!baseTitle || /^free$/i.test(baseTitle) || /^available$/i.test(baseTitle)) {
                nextTitle = "Connected";
            } else {
                nextTitle = `Connected • ${baseTitle}`;
            }
        }
        if (nextTitle) {
            node.setAttribute("title", nextTitle);
        } else {
            node.removeAttribute("title");
        }
        const inModal = node.closest("#cabinet-modal");
        const canDrag = canSelectEndpoint(data.type, data.id);
        if (modalOpen && inModal) {
            node.draggable = canDrag;
        } else {
            node.draggable = tool === "connect-ports" && canDrag;
        }
    });
}

function setActiveSidebarTool(toolKey) {
    activeSidebarTool = toolKey;
    if (document.body.classList.contains("panel-collapsed")) {
        applyPanelCollapsed(false);
    }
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
        setTool(null);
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
    if (["sites", "manholes", "towers", "buildings"].includes(groupKey)) {
        applyPinLayerVisibility();
        updateClusterVisibility();
        return;
    }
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
    updateClusterVisibility();
}

function updateBasemapToggleLabel() {
    if (!basemapToggleBtn) return;
    const current = getBasemapLabel(basemapMode);
    const next = getBasemapLabel(getNextBasemapMode(basemapMode));
    basemapToggleBtn.textContent = `Next: ${next}`;
    basemapToggleBtn.title = `Current: ${current}`;
}

function setBasemap(nextMode, options = {}) {
    basemapMode = normalizeBasemapMode(nextMode);
    if (options.persist !== false) {
        try {
            window.localStorage.setItem(BASEMAP_STORAGE_KEY, basemapMode);
        } catch (err) {
            console.warn("Unable to store basemap preference.", err);
        }
    }
    updateBasemapToggleLabel();
    map.setStyle(getBasemapStyle(basemapMode));
    clusterEventsBound = false;
    map.once("style.load", async () => {
        await loadFeatures();
        await ensureLayers();
        applyLayerVisibility();
        setTraceHighlight(currentTraceHighlight);
        bindHoverPopups();
    });
}

const THEME_STORAGE_KEY = "fiber-theme";
const SIMPLE_MODE_STORAGE_KEY = "fiber-simple-mode";
const SIDEBAR_COLLAPSE_STORAGE_KEY = "fiber-sidebar-collapsed";
const PANEL_COLLAPSE_STORAGE_KEY = "fiber-panel-collapsed";
const SIMPLE_TOOLS_COLLAPSE_STORAGE_KEY = "fiber-simple-tools-collapsed";
const PIN_SIZE_STORAGE_KEY = "fiber-pin-size";
const CABLE_ARROW_SIZE_STORAGE_KEY = "fiber-arrow-size";
let pendingMapResize = null;

function scheduleMapResize() {
    if (!map || typeof map.resize !== "function") {
        return;
    }
    if (pendingMapResize) {
        cancelAnimationFrame(pendingMapResize);
    }
    pendingMapResize = requestAnimationFrame(() => {
        pendingMapResize = null;
        map.resize();
    });
}

function applySimpleMode(enabled) {
    const active = !!enabled;
    document.body.classList.toggle("simple-mode", active);
    const toggle = document.getElementById("simple-mode-toggle");
    if (toggle) {
        toggle.checked = active;
    }
    updateSimpleBulkDeletePanel();
    scheduleMapResize();
}

function applyTheme(theme) {
    const isDark = theme === "dark";
    document.documentElement.classList.toggle("theme-dark", isDark);
    const toggle = document.getElementById("theme-toggle");
    if (toggle) {
        toggle.checked = isDark;
    }
}

function applySidebarCollapsed(collapsed) {
    document.body.classList.toggle("sidebar-collapsed", !!collapsed);
    updateLayoutToggleUi();
    scheduleMapResize();
}

function applyPanelCollapsed(collapsed) {
    document.body.classList.toggle("panel-collapsed", !!collapsed);
    updateLayoutToggleUi();
    scheduleMapResize();
}

function applySimpleToolsCollapsed(collapsed) {
    const tools = document.getElementById("simple-tools");
    if (!tools) {
        return;
    }
    tools.classList.toggle("is-collapsed", !!collapsed);
    const toggle = document.getElementById("simple-tools-toggle");
    if (toggle) {
        toggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
        toggle.setAttribute(
            "aria-label",
            collapsed ? "Expand tools" : "Collapse tools",
        );
        toggle.setAttribute(
            "data-tooltip",
            collapsed ? "Expand tools" : "Collapse tools",
        );
    }
}

function updateLayoutToggleUi() {
    const sidebarBtn = document.querySelector(
        '[data-layout-toggle="sidebar"]',
    );
    const panelBtn = document.querySelector('[data-layout-toggle="panel"]');
    if (sidebarBtn) {
        const collapsed = document.body.classList.contains("sidebar-collapsed");
        sidebarBtn.classList.toggle("is-collapsed", collapsed);
        sidebarBtn.setAttribute("aria-pressed", collapsed ? "true" : "false");
        sidebarBtn.setAttribute(
            "aria-label",
            collapsed ? "Expand sidebar" : "Collapse sidebar",
        );
    }
    if (panelBtn) {
        const collapsed = document.body.classList.contains("panel-collapsed");
        panelBtn.classList.toggle("is-collapsed", collapsed);
        panelBtn.setAttribute("aria-pressed", collapsed ? "true" : "false");
        panelBtn.setAttribute(
            "aria-label",
            collapsed ? "Expand panel" : "Collapse panel",
        );
    }
}

function initSimpleModeToggle() {
    const toggle = document.getElementById("simple-mode-toggle");
    const stored = window.localStorage.getItem(SIMPLE_MODE_STORAGE_KEY);
    const initial = stored === "true";
    applySimpleMode(initial);
    if (!toggle) {
        return;
    }
    toggle.onchange = () => {
        const next = toggle.checked;
        applySimpleMode(next);
        window.localStorage.setItem(SIMPLE_MODE_STORAGE_KEY, String(next));
    };
}

function initThemeToggle() {
    const toggle = document.getElementById("theme-toggle");
    const stored = window.localStorage.getItem(THEME_STORAGE_KEY);
    let theme = stored;
    if (!theme) {
        const prefersDark =
            window.matchMedia &&
            window.matchMedia("(prefers-color-scheme: dark)").matches;
        theme = prefersDark ? "dark" : "light";
    }
    applyTheme(theme);
    if (!toggle) {
        return;
    }
    toggle.onchange = () => {
        const nextTheme = toggle.checked ? "dark" : "light";
        applyTheme(nextTheme);
        window.localStorage.setItem(THEME_STORAGE_KEY, nextTheme);
    };
}

function formatPinSizeLabel(value) {
    const percent = Math.round(clampPinSize(value) * 100);
    return `${percent}%`;
}

function formatCableArrowSizeLabel(value) {
    return `${Math.round(clampArrowSize(value))}px`;
}

function initPinSizeControl() {
    const slider = document.getElementById("pin-size-range");
    const valueEl = document.getElementById("pin-size-value");
    const storedValue = Number(window.localStorage.getItem(PIN_SIZE_STORAGE_KEY));
    const initial = Number.isFinite(storedValue)
        ? clampPinSize(storedValue)
        : PIN_SIZE_DEFAULT;
    currentPinSize = initial;
    if (slider) {
        slider.min = String(PIN_SIZE_MIN);
        slider.max = String(PIN_SIZE_MAX);
        slider.step = String(PIN_SIZE_STEP);
        slider.value = String(initial);
        slider.oninput = () => {
            const next = clampPinSize(Number(slider.value));
            slider.value = String(next);
            currentPinSize = next;
            applyPinSize(next);
            if (valueEl) {
                valueEl.textContent = formatPinSizeLabel(next);
            }
            window.localStorage.setItem(PIN_SIZE_STORAGE_KEY, String(next));
        };
    }
    if (valueEl) {
        valueEl.textContent = formatPinSizeLabel(initial);
    }
    applyPinSize(initial);
}

function initCableArrowSizeControl() {
    const slider = document.getElementById("arrow-size-range");
    const valueEl = document.getElementById("arrow-size-value");
    const storedValue = Number(
        window.localStorage.getItem(CABLE_ARROW_SIZE_STORAGE_KEY),
    );
    const initial = Number.isFinite(storedValue)
        ? clampArrowSize(storedValue)
        : CABLE_ARROW_SIZE_DEFAULT;
    currentCableArrowSize = initial;
    if (slider) {
        slider.min = String(CABLE_ARROW_SIZE_MIN);
        slider.max = String(CABLE_ARROW_SIZE_MAX);
        slider.step = String(CABLE_ARROW_SIZE_STEP);
        slider.value = String(initial);
        slider.oninput = () => {
            const next = clampArrowSize(Number(slider.value));
            slider.value = String(next);
            currentCableArrowSize = next;
            applyCableArrowSize(next);
            if (valueEl) {
                valueEl.textContent = formatCableArrowSizeLabel(next);
            }
            window.localStorage.setItem(
                CABLE_ARROW_SIZE_STORAGE_KEY,
                String(next),
            );
        };
    }
    if (valueEl) {
        valueEl.textContent = formatCableArrowSizeLabel(initial);
    }
    applyCableArrowSize(initial);
}

function setClusterThresholdMessage(el, message) {
    if (!el) return;
    el.textContent = message || "";
    el.classList.toggle("is-visible", !!message);
}

function initClusterThresholdControls() {
    const radiusRange = document.getElementById("cluster-radius-range");
    if (!radiusRange) {
        return;
    }
    const radiusValue = document.getElementById("cluster-radius-value");
    const disableInput = document.getElementById("cluster-disable-zoom");
    const resetBtn = document.getElementById("cluster-thresholds-reset");
    const errorEl = document.getElementById("cluster-thresholds-error");
    const hintEl = document.getElementById("cluster-thresholds-hint");

    const initialRadius = getSimpleClusterRadius(validatedMergeThresholds);
    radiusRange.min = String(CLUSTER_RADIUS_MIN);
    radiusRange.max = String(CLUSTER_RADIUS_MAX);
    radiusRange.step = String(CLUSTER_RADIUS_STEP);
    radiusRange.value = String(initialRadius);
    if (radiusValue) {
        radiusValue.textContent = `${initialRadius}px`;
    }
    if (disableInput) {
        disableInput.value = String(zoomDisableClustering);
    }
    if (hintEl) {
        hintEl.textContent =
            "Clustering updates automatically. Radius 0 turns clustering off.";
    }

    const applySimpleSettings = () => {
        setClusterThresholdMessage(errorEl, "");
        const radius = clampClusterRadius(Number(radiusRange.value));
        radiusRange.value = String(radius);
        if (radiusValue) {
            radiusValue.textContent = `${radius}px`;
        }
        const disableValue = Number(disableInput?.value);
        const nextDisable = Number.isFinite(disableValue)
            ? disableValue
            : DEFAULT_CLUSTER_DISABLE_ZOOM;
        try {
            applyClusterSettings({
                thresholds: buildSimpleThresholds(radius, nextDisable),
                disableZoom: nextDisable,
                persist: true,
            });
            if (disableInput) {
                disableInput.value = String(zoomDisableClustering);
            }
            if (hintEl) {
                hintEl.textContent = "Clustering updated.";
            }
        } catch (err) {
            setClusterThresholdMessage(
                errorEl,
                err?.message || "Invalid clustering settings.",
            );
        }
    };

    radiusRange.oninput = applySimpleSettings;
    if (disableInput) {
        disableInput.onchange = applySimpleSettings;
        disableInput.oninput = () => {
            if (hintEl) {
                hintEl.textContent = "Release to apply.";
            }
        };
    }

    if (resetBtn) {
        resetBtn.onclick = () => {
            setClusterThresholdMessage(errorEl, "");
            const defaultRadius = DEFAULT_CLUSTER_RADIUS;
            radiusRange.value = String(defaultRadius);
            if (radiusValue) {
                radiusValue.textContent = `${defaultRadius}px`;
            }
            if (disableInput) {
                disableInput.value = String(DEFAULT_CLUSTER_DISABLE_ZOOM);
            }
            applyClusterSettings({
                thresholds: buildSimpleThresholds(
                    defaultRadius,
                    DEFAULT_CLUSTER_DISABLE_ZOOM,
                ),
                disableZoom: DEFAULT_CLUSTER_DISABLE_ZOOM,
                persist: true,
            });
            if (hintEl) {
                hintEl.textContent = "Cluster settings reset to defaults.";
            }
        };
    }
}

function initSimpleTools() {
    const addToggle = document.getElementById("simple-add-toggle");
    const addMenu = document.getElementById("simple-add-menu");
    const bulkAddMenuBtn = document.getElementById("bulk-add-assets-menu");
    const cancelBtn = document.getElementById("simple-cancel-btn");
    const toolButtons = document.querySelectorAll(".simple-tool-btn[data-tool]");
    const panelButtons = document.querySelectorAll(
        ".simple-panel-btn[data-panel]",
    );
    const simpleToggle = document.getElementById("simple-tools-toggle");
    const storedCollapsed =
        window.localStorage.getItem(SIMPLE_TOOLS_COLLAPSE_STORAGE_KEY) ===
        "true";
    applySimpleToolsCollapsed(storedCollapsed);

    const closeMenu = () => {
        if (!addMenu || !addToggle) {
            return;
        }
        addMenu.classList.remove("is-open");
        addMenu.setAttribute("aria-hidden", "true");
        addToggle.setAttribute("aria-expanded", "false");
    };

    if (addToggle && addMenu) {
        addToggle.onclick = () => {
            const willOpen = !addMenu.classList.contains("is-open");
            if (willOpen) {
                addMenu.classList.add("is-open");
                addMenu.setAttribute("aria-hidden", "false");
                addToggle.setAttribute("aria-expanded", "true");
            } else {
                closeMenu();
            }
        };
        document.addEventListener("click", (event) => {
            if (!addMenu.classList.contains("is-open")) {
                return;
            }
            if (
                addMenu.contains(event.target) ||
                addToggle.contains(event.target)
            ) {
                return;
            }
            closeMenu();
        });
    }

    if (bulkAddMenuBtn) {
        bulkAddMenuBtn.onclick = () => {
            closeMenu();
            openBulkAddQuickPicker();
        };
    }

    toolButtons.forEach((btn) => {
        btn.onclick = () => {
            const toolName = btn.getAttribute("data-tool");
            if (!toolName) {
                return;
            }
            toggleTool(toolName);
            closeMenu();
        };
    });

    if (cancelBtn) {
        cancelBtn.onclick = () => {
            setTool(null);
            closeMenu();
        };
    }

    if (simpleToggle) {
        simpleToggle.onclick = () => {
            const next =
                !document.getElementById("simple-tools")?.classList.contains(
                    "is-collapsed",
                );
            applySimpleToolsCollapsed(next);
            window.localStorage.setItem(
                SIMPLE_TOOLS_COLLAPSE_STORAGE_KEY,
                String(next),
            );
        };
    }

    panelButtons.forEach((btn) => {
        btn.onclick = () => {
            const panelKey = btn.getAttribute("data-panel");
            if (!panelKey) {
                return;
            }
            setActiveSidebarTool(panelKey);
        };
    });
}

function initLayoutToggles() {
    const sidebarBtn = document.querySelector(
        '[data-layout-toggle="sidebar"]',
    );
    const panelBtn = document.querySelector('[data-layout-toggle="panel"]');
    const sidebarStored =
        window.localStorage.getItem(SIDEBAR_COLLAPSE_STORAGE_KEY) === "true";
    const panelStored =
        window.localStorage.getItem(PANEL_COLLAPSE_STORAGE_KEY) === "true";
    applySidebarCollapsed(sidebarStored);
    applyPanelCollapsed(panelStored);

    if (sidebarBtn) {
        sidebarBtn.onclick = () => {
            const next = !document.body.classList.contains("sidebar-collapsed");
            applySidebarCollapsed(next);
            window.localStorage.setItem(
                SIDEBAR_COLLAPSE_STORAGE_KEY,
                String(next),
            );
        };
    }
    if (panelBtn) {
        panelBtn.onclick = () => {
            const next = !document.body.classList.contains("panel-collapsed");
            applyPanelCollapsed(next);
            window.localStorage.setItem(
                PANEL_COLLAPSE_STORAGE_KEY,
                String(next),
            );
        };
    }
}

function initSidebar() {
    sidebarButtons.forEach((btn) => {
        const toolKey = btn.getAttribute("data-sidebar-tool");
        btn.onclick = () => {
            if (toolKey) {
                setActiveSidebarTool(toolKey);
            }
        };
    });
    sidebarActionButtons.forEach((btn) => {
        const action = btn.getAttribute("data-action");
        btn.onclick = () => {
            if (action === "zoom-in") {
                map.zoomIn();
                return;
            }
            if (action === "zoom-out") {
                map.zoomOut();
            }
        };
    });

    if (basemapToggleBtn) {
        basemapToggleBtn.onclick = () => {
            setBasemap(getNextBasemapMode(basemapMode));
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

    const bulkAddBtn = document.getElementById("bulk-add-assets-btn");
    if (bulkAddBtn) {
        bulkAddBtn.onclick = () => openBulkAddQuickPicker();
    }

    setActiveSidebarTool(activeSidebarTool);
}

function renderTraceResult(trace) {
    renderTraceStudio(trace);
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
    currentTraceData = trace;
    setTraceHighlight(trace.highlight);
    setTraceSteps(trace);
    renderTraceResult(trace);
    setTraceStudioOpen(true);
}

function bindTraceHandlers(container, options = {}) {
    const connectDrag = options.connectDrag === true;
    const nodes = container.querySelectorAll(
        "[data-trace-type][data-trace-id]",
    );
    nodes.forEach((node) => {
        node.onclick = () => {
            const data = getPortData(node);
            if (!data || !data.type || !Number.isFinite(data.id)) {
                return;
            }
            const type = data.type;
            const id = data.id;
            const label = data.label;
            const closureId = data.closureId ?? null;
            if (tool === "connect-ports") {
                handleConnectClick(type, id, label, closureId);
                return;
            }
            runTrace(type, id);
        };
    });

    const portNodes = container.querySelectorAll(
        ".odf-port[data-trace-type][data-trace-id]",
    );
    portNodes.forEach((node) => {
        const data = getPortData(node);
        if (!data || !isConnectableType(data.type)) {
            return;
        }
        const connected = isPortConnected(data.type, data.id);
        const key = portKey(data.type, data.id);
        const applyFocus = (focusKey) => {
            const wireContainer = getWireContainer(node);
            setPortWireFocus(wireContainer, focusKey);
        };
        node.classList.toggle("port-connected", connected);
        node.draggable =
            (tool === "connect-ports" || connectDrag) &&
            canSelectEndpoint(data.type, data.id);
        node.ondragstart = (event) => handlePortDragStart(event, node, connectDrag);
        node.ondragover = (event) => handlePortDragOver(event, node);
        node.ondragleave = () => handlePortDragLeave(node);
        node.ondrop = (event) => handlePortDrop(event, node);
        node.ondragend = () => {
            clearDragState();
            applyFocus(null);
        };
        node.onmouseenter = () => {
            if (!isPortConnected(data.type, data.id)) {
                return;
            }
            applyFocus(key);
        };
        node.onmouseleave = () => applyFocus(null);
        node.onfocus = () => {
            if (!isPortConnected(data.type, data.id)) {
                return;
            }
            applyFocus(key);
        };
        node.onblur = () => applyFocus(null);
        node.oncontextmenu = async (event) => {
            const info = getPortData(node);
            if (!info || !isConnectableType(info.type)) {
                return;
            }
            const isClosureFiber =
                info.type === "FIBER" && Number.isFinite(info.closureId);
            if (isClosureFiber) {
                event.preventDefault();
                await handleClosureFiberContextAction(info, node);
                return;
            }
            if (!isPortConnected(info.type, info.id)) {
                return;
            }
            event.preventDefault();
            await disconnectPortConnection(info, node);
        };
    });
}

function portStatusClass(status) {
    if (status === "used" || status === "reserved") {
        return status;
    }
    if (status === "blocked" || status === "faulty") {
        return "used";
    }
    return "free";
}

function nextIncrementalName(prefix, names = [], options = {}) {
    const base = String(prefix || "Item");
    const upper = base.toUpperCase();
    let max = 0;
    let count = 0;
    const maxDigits =
        options.maxDigits !== undefined && options.maxDigits !== null
            ? Number(options.maxDigits)
            : null;
    const maxValue =
        options.maxValue !== undefined && options.maxValue !== null
            ? Number(options.maxValue)
            : null;
    (names || []).forEach((name) => {
        if (!name) {
            return;
        }
        const trimmed = String(name).trim();
        if (!trimmed) {
            return;
        }
        if (!trimmed.toUpperCase().startsWith(upper)) {
            return;
        }
        const match = trimmed.match(/(\d+)$/);
        if (!match) {
            count += 1;
            return;
        }
        if (Number.isFinite(maxDigits) && match[1].length > maxDigits) {
            return;
        }
        const num = Number.parseInt(match[1], 10);
        if (Number.isFinite(maxValue) && num > maxValue) {
            return;
        }
        count += 1;
        if (Number.isFinite(num)) {
            max = Math.max(max, num);
        }
    });
    if (max > 0) {
        return `${base}-${max + 1}`;
    }
    return `${base}-${Math.max(count, 1)}`;
}

function normalizeClosureType(type) {
    const info = getClosureTypeInfo(type);
    return info?.value || "FSB";
}

function escapeRegex(value) {
    return String(value).replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}

function getNextBoxNameForType(type, closures = []) {
    const normalized = normalizeClosureType(type);
    const prefix = `BX-${normalized}-`;
    const pattern = new RegExp(`^${escapeRegex(prefix)}(\\d+)$`, "i");
    let max = 0;
    (closures || []).forEach((item) => {
        if (!item) {
            return;
        }
        const entryType =
            typeof item === "object" && item?.type
                ? String(item.type).toUpperCase()
                : null;
        if (entryType && entryType !== normalized) {
            return;
        }
        const name =
            typeof item === "string"
                ? item
                : item?.name ?? item?.label ?? null;
        if (!name) {
            return;
        }
        const match = String(name).trim().match(pattern);
        if (!match) {
            return;
        }
        const num = Number.parseInt(match[1], 10);
        if (!Number.isFinite(num)) {
            return;
        }
        max = Math.max(max, num);
    });
    const next = max + 1;
    const width = Math.max(3, String(next).length);
    return `${prefix}${String(next).padStart(width, "0")}`;
}

function getExistingCableNames() {
    const features = mapFeatureData?.cables?.features || [];
    return features
        .map((feature) => feature?.properties?.name)
        .filter((name) => name);
}

function getAttachedCablesForAsset(kind, id) {
    const assetType = String(kind || "").trim().toUpperCase();
    const assetId = Number(id);
    if (!assetType || !Number.isFinite(assetId) || assetId < 1) {
        return [];
    }
    const features = mapFeatureData?.cables?.features || [];
    const seenIds = new Set();
    return features
        .map((feature) => feature?.properties || null)
        .filter((props) => props && Number.isFinite(Number(props.id)))
        .filter((props) => {
            const aType = String(props.a_type || "").toUpperCase();
            const bType = String(props.b_type || "").toUpperCase();
            const aId = Number(props.a_id);
            const bId = Number(props.b_id);
            return (
                (aType === assetType && aId === assetId) ||
                (bType === assetType && bId === assetId)
            );
        })
        .map((props) => {
            const cableId = Number(props.id);
            const cableName = String(props.name || "").trim();
            return {
                id: cableId,
                name: cableName || formatCableFallbackName(cableId),
            };
        })
        .filter((cable) => {
            if (!Number.isFinite(cable.id) || cable.id < 1) {
                return false;
            }
            if (seenIds.has(cable.id)) {
                return false;
            }
            seenIds.add(cable.id);
            return true;
        })
        .sort((a, b) => {
            const aName = String(a?.name || "").trim();
            const bName = String(b?.name || "").trim();
            if (aName && bName) {
                return aName.localeCompare(bName);
            }
            return Number(a?.id || 0) - Number(b?.id || 0);
        });
}

function buildCableArrowCache() {
    const features = mapFeatureData?.cables?.features || [];
    const cache = [];
    features.forEach((feature) => {
        const geometry = feature?.geometry;
        if (!geometry) return;
        const lines =
            geometry.type === "LineString"
                ? [geometry.coordinates]
                : geometry.type === "MultiLineString"
                  ? geometry.coordinates
                  : [];
        lines.forEach((coords) => {
            if (!Array.isArray(coords) || coords.length < 2) {
                return;
            }
            const segments = [];
            let total = 0;
            for (let i = 0; i < coords.length - 1; i += 1) {
                const a = coords[i];
                const b = coords[i + 1];
                const len = haversineDistance(a, b);
                if (!Number.isFinite(len) || len <= 0) {
                    continue;
                }
                segments.push({
                    a,
                    b,
                    len,
                    bearing: bearingDegrees(a, b),
                });
                total += len;
            }
            if (total > 0) {
                cache.push({
                    id: feature?.properties?.id ?? null,
                    segments,
                    total,
                });
            }
        });
    });
    cableArrowCache = cache;
}

function buildCableArrowFeatures(phase) {
    const features = [];
    if (!Array.isArray(cableArrowCache) || !cableArrowCache.length) {
        return { type: "FeatureCollection", features };
    }
    const spacing = CABLE_ARROW_SPACING;
    const offset = Number.isFinite(phase) ? phase : 0;
    cableArrowCache.forEach((entry) => {
        const total = entry.total;
        if (!Number.isFinite(total) || total <= 0) {
            return;
        }
        for (let dist = offset; dist < total; dist += spacing) {
            const point = pointAlongSegments(entry.segments, dist);
            if (!point || !Number.isFinite(point.lng) || !Number.isFinite(point.lat)) {
                continue;
            }
            features.push({
                type: "Feature",
                geometry: {
                    type: "Point",
                    coordinates: [point.lng, point.lat],
                },
                properties: {
                    bearing: point.bearing || 0,
                },
            });
        }
    });
    return { type: "FeatureCollection", features };
}

function refreshCableArrowCache() {
    buildCableArrowCache();
    const source = map?.getSource?.("src-cable-arrows");
    if (source) {
        source.setData(buildCableArrowFeatures(cableArrowPhase));
    }
}

function startCableArrowAnimation() {
    if (cableArrowAnimationId) {
        return;
    }
    cableArrowLastTime = performance.now();
    const tick = (now) => {
        const source = map?.getSource?.("src-cable-arrows");
        if (!source) {
            cableArrowAnimationId = requestAnimationFrame(tick);
            return;
        }
        const delta = now - cableArrowLastTime;
        if (delta >= 1000 / CABLE_ARROW_FPS) {
            cableArrowLastTime = now;
            cableArrowPhase =
                (cableArrowPhase + (CABLE_ARROW_SPEED * delta) / 1000) %
                CABLE_ARROW_SPACING;
            source.setData(buildCableArrowFeatures(cableArrowPhase));
        }
        cableArrowAnimationId = requestAnimationFrame(tick);
    };
    cableArrowAnimationId = requestAnimationFrame(tick);
}

function buildFiberLocalNumberMapFromCables(cables = []) {
    const map = new Map();
    (cables || []).forEach((cable) => {
        const groups = new Map();
        (cable?.fibers || []).forEach((fiber) => {
            const tubeKey =
                fiber?.tube_id ?? fiber?.tubeId ?? fiber?.tube_no ?? fiber?.tubeNo ?? "-";
            if (!groups.has(tubeKey)) {
                groups.set(tubeKey, []);
            }
            groups.get(tubeKey).push(fiber);
        });
        groups.forEach((list) => {
            list.sort((a, b) => {
                const aNo = Number(a?.fiber_no ?? a?.fiberNo ?? 0);
                const bNo = Number(b?.fiber_no ?? b?.fiberNo ?? 0);
                return aNo - bNo;
            });
            list.forEach((fiber, index) => {
                const localNo = index + 1;
                map.set(fiber.id, localNo);
                fiber.local_no = localNo;
            });
        });
    });
    return map;
}

function applyFiberLocalNumberMap(fibers, map) {
    if (!map || !(map instanceof Map) || !Array.isArray(fibers)) {
        return;
    }
    fibers.forEach((fiber) => {
        const localNo = map.get(fiber?.id);
        if (Number.isFinite(localNo) && localNo > 0) {
            fiber.local_no = localNo;
        }
    });
}

function applyCabinetFiberLocalNumbers(data) {
    if (!data) {
        cabinetFiberLocalMap = null;
        return;
    }
    const cables = data.cables || [];
    const map = buildFiberLocalNumberMapFromCables(cables);
    const closures = data.closures || [];
    closures.forEach((closure) => {
        applyFiberLocalNumberMap(closure?.fibers || [], map);
    });
    cabinetFiberLocalMap = map;
}

function ensureLocalFiberNumbers(fibers = []) {
    if (!Array.isArray(fibers)) {
        return fibers;
    }
    const groups = new Map();
    fibers.forEach((fiber) => {
        const cableKey = fiber?.cable_id ?? fiber?.cableId ?? "";
        const tubeKey = fiber?.tube_no ?? fiber?.tubeNo ?? fiber?.tube ?? "-";
        const groupKey = `${cableKey}::${tubeKey}`;
        if (!groups.has(groupKey)) {
            groups.set(groupKey, []);
        }
        groups.get(groupKey).push(fiber);
    });
    groups.forEach((list) => {
        const sorted = [...list].sort((a, b) => {
            const aNo = Number(a?.fiber_no ?? a?.fiberNo ?? 0);
            const bNo = Number(b?.fiber_no ?? b?.fiberNo ?? 0);
            return aNo - bNo;
        });
        sorted.forEach((fiber, index) => {
            const local = Number(fiber?.local_no ?? fiber?.localNo);
            if (!Number.isFinite(local) || local <= 0) {
                fiber.local_no = index + 1;
            }
        });
    });
    return fibers;
}

function getFiberDisplayNumber(fiber) {
    const local = Number(fiber?.local_no ?? fiber?.localNo);
    if (Number.isFinite(local) && local > 0) {
        return local;
    }
    const raw = Number(fiber?.fiber_no ?? fiber?.fiberNo);
    if (Number.isFinite(raw) && raw > 0) {
        return raw;
    }
    return (
        fiber?.fiber_no ??
        fiber?.fiberNo ??
        fiber?.local_no ??
        fiber?.localNo ??
        "-"
    );
}

function getFiberClosureIds(fiber) {
    const rawList = Array.isArray(fiber?.closure_ids)
        ? fiber.closure_ids
        : Array.isArray(fiber?.closureIds)
          ? fiber.closureIds
          : null;
    if (rawList) {
        const ids = rawList
            .map((value) => Number(value))
            .filter((id) => Number.isFinite(id) && id > 0);
        if (ids.length) {
            return Array.from(new Set(ids));
        }
    }
    const raw = fiber?.closure_id ?? fiber?.closureId ?? null;
    const id = Number(raw);
    return Number.isFinite(id) && id > 0 ? [id] : [];
}

function getCabinetClosureIdSet() {
    const ids = new Set();
    (getCabinetClosures() || []).forEach((closure) => {
        const closureId = Number(closure?.id);
        if (Number.isFinite(closureId) && closureId > 0) {
            ids.add(closureId);
        }
    });
    return ids;
}

function getFiberClosureId(fiber, options = {}) {
    const ids = getFiberClosureIds(fiber);
    if (!ids.length) {
        return null;
    }

    if (options.preferLocal !== false) {
        const localClosureIds = getCabinetClosureIdSet();
        if (localClosureIds.size > 0) {
            const localMatch = ids.find((id) => localClosureIds.has(id));
            if (localMatch) {
                return localMatch;
            }
            if (options.allowRemoteWhenLocalMissing === true) {
                return ids[0];
            }
            return null;
        }
    }

    return ids.length ? ids[0] : null;
}

function normalizeColorLabel(value) {
    if (value === undefined || value === null) {
        return "";
    }
    const raw = String(value).trim();
    if (!raw) {
        return "";
    }
    if (/^#(?:[0-9a-f]{3}){1,2}$/i.test(raw)) {
        const hex = raw.toUpperCase();
        const entry = FIBER_COLORS.find(
            (item) => String(item?.value || "").toUpperCase() === hex,
        );
        return entry?.label || hex;
    }
    const lower = raw.toLowerCase();
    const knownEntry = FIBER_COLORS.find(
        (item) => String(item?.label || "").toLowerCase() === lower,
    );
    if (knownEntry?.label) {
        return knownEntry.label;
    }
    return raw
        .replace(/[_-]+/g, " ")
        .replace(/\s+/g, " ")
        .trim()
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

function resolveColorInfo(value) {
    const color = resolveSwatchColor(value);
    const explicitLabel = normalizeColorLabel(value);
    if (explicitLabel) {
        return { value: color, label: explicitLabel };
    }
    const byHex = FIBER_COLORS.find(
        (item) => String(item?.value || "").toLowerCase() === color.toLowerCase(),
    );
    return {
        value: color,
        label: byHex?.label || "Unknown",
    };
}

function getTubeTokenData(tubeNo) {
    const swatch = getStandardTubeSwatch(tubeNo);
    const displayNo =
        tubeNo === undefined || tubeNo === null || tubeNo === ""
            ? "-"
            : String(tubeNo);
    return {
        text: `Tube ${displayNo}`,
        colorLabel: swatch.label || "Unknown",
        colorValue: swatch.value || "#94a3b8",
    };
}

function getCoreTokenData(fiber) {
    const coreNo = getFiberDisplayNumber(fiber);
    const explicitColor =
        fiber?.color ??
        fiber?.core_color ??
        fiber?.coreColor ??
        fiber?.fiber_color ??
        fiber?.fiberColor ??
        null;
    const colorInfo = explicitColor
        ? resolveColorInfo(explicitColor)
        : (() => {
              const numericCore = Number(coreNo);
              if (Number.isFinite(numericCore) && numericCore > 0) {
                  const index = (numericCore - 1) % FIBER_COLORS.length;
                  const entry = FIBER_COLORS[index] || FIBER_COLORS[0];
                  return {
                      value: entry?.value || "#94a3b8",
                      label: entry?.label || "Unknown",
                  };
              }
              return { value: "#94a3b8", label: "Unknown" };
          })();
    return {
        text: `Core ${coreNo}`,
        colorLabel: colorInfo.label,
        colorValue: colorInfo.value,
    };
}

function renderColorToken(text, swatch, options = {}) {
    const classes = ["fiber-token"];
    if (options.compact) {
        classes.push("fiber-token--compact");
    }
    const includeName = options.showColorName !== false;
    const label = `${text} [${swatch.label}]`;
    return `<span class="${classes.join(" ")}" style="--token-color:${escapeHtml(
        swatch.value,
    )}" title="${escapeHtml(label)}"><span class="fiber-token__dot"></span><span class="fiber-token__text">${escapeHtml(
        text,
    )}</span>${
        includeName
            ? `<span class="fiber-token__name">${escapeHtml(
                  swatch.label,
              )}</span>`
            : ""
    }</span>`;
}

function renderTubeToken(tubeNo, options = {}) {
    const tube = getTubeTokenData(tubeNo);
    return renderColorToken(
        tube.text,
        { value: tube.colorValue, label: tube.colorLabel },
        options,
    );
}

function renderCoreToken(fiber, options = {}) {
    const core = getCoreTokenData(fiber);
    return renderColorToken(
        core.text,
        { value: core.colorValue, label: core.colorLabel },
        options,
    );
}

function formatFiberOptionText(fiber, options = {}) {
    const includeCable = options.includeCable !== false;
    const cableName =
        fiber?.cable_name ||
        (fiber?.cable_id ? `Cable ${fiber.cable_id}` : "Cable");
    const tube = getTubeTokenData(fiber?.tube_no ?? fiber?.tubeNo ?? "-");
    const core = getCoreTokenData(fiber);
    const parts = [];
    if (includeCable) {
        parts.push(cableName);
    }
    parts.push(`${tube.text} [${tube.colorLabel}]`);
    parts.push(`${core.text} [${core.colorLabel}]`);
    return parts.join(" / ");
}

function formatFiberLabel(fiber) {
    return formatFiberOptionText(fiber, { includeCable: true });
}

function formatFiberOptionLabel(fiber) {
    const base = formatFiberLabel(fiber);
    const cables = getCabinetCables();
    const cable = cables.find(
        (item) => Number(item.id) === Number(fiber.cable_id),
    );
    if (!cable) {
        return base;
    }
    const aType = cable.a_type ? String(cable.a_type).toLowerCase() : "";
    const bType = cable.b_type ? String(cable.b_type).toLowerCase() : "";
    const aLabel = aType ? formatAssetLabel(aType, cable.a_id) : "";
    const bLabel = bType ? formatAssetLabel(bType, cable.b_id) : "";
    if (!aLabel || !bLabel) {
        return base;
    }
    return `${base} (${aLabel} <-> ${bLabel})`;
}
function groupFibersByCableTube(fibers) {
    const groups = new Map();
    (fibers || []).forEach((fiber) => {
        const cableName =
            fiber.cable_name ||
            (fiber.cable_id ? `Cable ${fiber.cable_id}` : "Cable");
        const tubeNo = fiber.tube_no ?? "-";
        const tubeId = fiber.tube_id ?? null;
        const key = `${cableName}::${tubeNo}`;
        if (!groups.has(key)) {
            groups.set(key, {
                cableName,
                tubeNo,
                tubeId,
                fibers: [],
            });
        }
        if (!groups.get(key).tubeId && tubeId) {
            groups.get(key).tubeId = tubeId;
        }
        groups.get(key).fibers.push(fiber);
    });

    const list = Array.from(groups.values());
    list.forEach((group) => {
        group.fibers.sort((a, b) => {
            const aNo = Number(a?.local_no ?? a?.localNo ?? a?.fiber_no ?? a?.fiberNo ?? 0);
            const bNo = Number(b?.local_no ?? b?.localNo ?? b?.fiber_no ?? b?.fiberNo ?? 0);
            return aNo - bNo;
        });
        group.fibers.forEach((fiber, index) => {
            const local = Number(fiber?.local_no ?? fiber?.localNo);
            if (!Number.isFinite(local) || local <= 0) {
                fiber.local_no = index + 1;
            }
        });
    });
    list.sort((a, b) => {
        const nameSort = a.cableName.localeCompare(b.cableName);
        if (nameSort !== 0) {
            return nameSort;
        }
        const aTube = Number.parseInt(a.tubeNo, 10);
        const bTube = Number.parseInt(b.tubeNo, 10);
        if (Number.isFinite(aTube) && Number.isFinite(bTube)) {
            return aTube - bTube;
        }
        return String(a.tubeNo).localeCompare(String(b.tubeNo));
    });
    return list;
}

function isPortType(type) {
    return typeof type === "string" && type.endsWith("_PORT");
}

function isConnectableType(type) {
    return type === "FIBER" || isPortType(type);
}

function portKey(type, id) {
    return `${type}:${id}`;
}

function hexToRgba(hex, alpha) {
    if (!hex || typeof hex !== "string") {
        return `rgba(37, 99, 235, ${alpha})`;
    }
    const clean = hex.replace("#", "").trim();
    let r;
    let g;
    let b;
    if (clean.length === 3) {
        r = Number.parseInt(clean[0] + clean[0], 16);
        g = Number.parseInt(clean[1] + clean[1], 16);
        b = Number.parseInt(clean[2] + clean[2], 16);
    } else if (clean.length === 6) {
        r = Number.parseInt(clean.slice(0, 2), 16);
        g = Number.parseInt(clean.slice(2, 4), 16);
        b = Number.parseInt(clean.slice(4, 6), 16);
    } else {
        return `rgba(37, 99, 235, ${alpha})`;
    }
    if ([r, g, b].some((value) => Number.isNaN(value))) {
        return `rgba(37, 99, 235, ${alpha})`;
    }
    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

function resolveSwatchColor(value) {
    if (!value) {
        return "#e2e8f0";
    }
    const trimmed = String(value).trim();
    if (!trimmed) {
        return "#e2e8f0";
    }
    const lower = trimmed.toLowerCase();
    if (COLOR_SWATCHES[lower]) {
        return COLOR_SWATCHES[lower];
    }
    if (/^#(?:[0-9a-f]{3}){1,2}$/i.test(trimmed)) {
        return trimmed;
    }
    return "#e2e8f0";
}

function getStandardTubeSwatch(tubeNo) {
    const num = Number(tubeNo);
    if (!Number.isFinite(num) || num < 1) {
        return { label: "Unknown", value: "#94a3b8" };
    }
    const index = (num - 1) % FIBER_COLORS.length;
    const entry = FIBER_COLORS[index] || FIBER_COLORS[0];
    return {
        label: entry?.label || "Unknown",
        value: entry?.value || "#94a3b8",
    };
}

function resolveConnectionColor(connection) {
    if (connection && connection.color) {
        return connection.color;
    }
    return DEFAULT_CONN_COLOR;
}

function getPortConnectionColor(type, id) {
    const key = portKey(type, id);
    return portConnectionColors.get(key) || DEFAULT_CONN_COLOR;
}

function updateConnectionIndex(connections) {
    connectedPortKeys = new Set();
    portConnectionColors = new Map();
    portConnectionsByKey = new Map();
    (connections || []).forEach((conn) => {
        const color = resolveConnectionColor(conn);
        const indexEndpoint = (type, id, otherType, otherId) => {
            if (!isConnectableType(type)) {
                return;
            }
            const key = portKey(type, id);
            connectedPortKeys.add(key);
            portConnectionColors.set(key, color);
            const existing = portConnectionsByKey.get(key) || [];
            existing.push({
                id: conn.id,
                otherType,
                otherId,
            });
            portConnectionsByKey.set(key, existing);
        };

        indexEndpoint(conn.a_type, conn.a_id, conn.b_type, conn.b_id);
        indexEndpoint(conn.b_type, conn.b_id, conn.a_type, conn.a_id);
    });
}

function setSiteConnections(connections) {
    siteConnections = connections || [];
    connectionById = new Map();
    siteConnections.forEach((conn) => {
        if (conn && conn.id !== undefined && conn.id !== null) {
            connectionById.set(conn.id, conn);
        }
    });
    updateConnectionIndex(siteConnections);
    fiberPowerCache = new Map();
    updatePortDragState();
    refreshCabinetWorkspaceTools();
    schedulePortWireRender();
}

function setSplitterPortMeta(ports = []) {
    splitterPortMeta = new Map();
    splitterIdByPortId = new Map();
    splitterInputPortBySplitterId = new Map();
    splitterOutputCountById = new Map();
    (ports || []).forEach((port) => {
        if (!port || port.id === undefined || port.splitter_id === undefined) {
            return;
        }
        const portId = Number(port.id);
        const splitterId = Number(port.splitter_id);
        const portNo = Number(port.port_no);
        if (!Number.isFinite(portId) || !Number.isFinite(splitterId)) {
            return;
        }
        const customer = port.customer || {};
        const customerName =
            customer.username ||
            customer.name ||
            customer.external_id ||
            port.customer_username ||
            port.customer_name ||
            port.customer_external_id ||
            "";
        splitterPortMeta.set(portId, {
            splitterId,
            portNo,
            hasCustomer: Boolean(customerName),
            customerName,
        });
        splitterIdByPortId.set(portId, splitterId);
        if (portNo === 0) {
            splitterInputPortBySplitterId.set(splitterId, portId);
        } else if (portNo > 0) {
            splitterOutputCountById.set(
                splitterId,
                (splitterOutputCountById.get(splitterId) || 0) + 1,
            );
        }
    });
    fiberPowerCache = new Map();
}

function getConnectionById(id) {
    return connectionById.get(id) || null;
}

function computeFiberPowerTrace(fiberId, visited = new Set()) {
    if (!Number.isFinite(fiberId)) {
        return { power: 100, chain: [] };
    }
    const cached = fiberPowerCache.get(fiberId);
    if (cached) {
        return cached;
    }
    if (visited.has(fiberId)) {
        return { power: 100, chain: [] };
    }
    visited.add(fiberId);
    const connections = getFiberConnections(fiberId);
    let outputConn = null;
    let outputPercent = null;
    let fallbackConn = null;
    let fallbackPercent = null;
    for (const connRef of connections) {
        if (connRef.otherType !== "SPLITTER_PORT") {
            continue;
        }
        const conn = getConnectionById(connRef.id);
        const percent = parsePercentFromNote(conn?.note);
        if (Number.isFinite(percent)) {
            outputConn = connRef;
            outputPercent = percent;
            break;
        }
        const portMeta = splitterPortMeta.get(Number(connRef.otherId));
        if (portMeta && portMeta.portNo > 0) {
            const outputCount = splitterOutputCountById.get(portMeta.splitterId);
            if (Number.isFinite(outputCount) && outputCount > 0) {
                fallbackConn = connRef;
                fallbackPercent = 100 / outputCount;
            }
        }
    }

    if (!Number.isFinite(outputPercent) && fallbackConn) {
        outputConn = fallbackConn;
        outputPercent = fallbackPercent;
    }

    if (Number.isFinite(outputPercent) && outputConn) {
        const splitterPortId = Number(outputConn.otherId);
        const splitterId = splitterIdByPortId.get(splitterPortId);
        const inputPortId = splitterInputPortBySplitterId.get(splitterId);
        let upstream = { power: 100, chain: [] };
        if (Number.isFinite(inputPortId)) {
            const inputConnections = getConnectionsForPort(
                "SPLITTER_PORT",
                inputPortId,
            );
            const fiberConn = inputConnections.find(
                (ref) => ref.otherType === "FIBER",
            );
            if (fiberConn && Number.isFinite(fiberConn.otherId)) {
                upstream = computeFiberPowerTrace(
                    Number(fiberConn.otherId),
                    visited,
                );
            }
        }
        const power = upstream.power * (outputPercent / 100);
        const chain = upstream.chain.concat([outputPercent]);
        const result = { power, chain };
        fiberPowerCache.set(fiberId, result);
        return result;
    }

    const spliceConn = connections.find((ref) => ref.otherType === "FIBER");
    if (spliceConn && Number.isFinite(spliceConn.otherId)) {
        const upstream = computeFiberPowerTrace(
            Number(spliceConn.otherId),
            visited,
        );
        fiberPowerCache.set(fiberId, upstream);
        return upstream;
    }

    const base = { power: 100, chain: [] };
    fiberPowerCache.set(fiberId, base);
    return base;
}

function getFiberPowerDisplay(fiberId) {
    const result = computeFiberPowerTrace(Number(fiberId));
    if (!result) {
        return null;
    }
    const powerValue = formatPowerValue(result.power);
    const chainLabel = result.chain.length
        ? ` (${result.chain.map((value) => `${value}%`).join(" → ")})`
        : "";
    if (!result.chain.length) {
        return {
            powerValue,
            title: powerValue ? `Power: ${powerValue}%` : "Power: 100%",
        };
    }
    const lastPercent = result.chain[result.chain.length - 1];
    const parentPower = Number.isFinite(lastPercent)
        ? result.power / (lastPercent / 100)
        : result.power;
    const parentValue = formatPowerValue(parentPower);
    const childValue = powerValue || "100";
    const splitValue = Number.isFinite(lastPercent) ? `${lastPercent}%` : null;
    const detailParts = [
        parentValue ? `Parent: ${parentValue}%` : null,
        `Child: ${childValue}%`,
        splitValue ? `Split: ${splitValue}` : null,
    ].filter(Boolean);
    return {
        powerValue,
        title: `Power: ${childValue}%${chainLabel} | ${detailParts.join(" | ")}`,
    };
}

function isPortConnected(type, id) {
    if (type === "SPLITTER_PORT") {
        const meta = splitterPortMeta.get(Number(id));
        if (meta?.hasCustomer) {
            return true;
        }
    }
    return connectedPortKeys.has(portKey(type, id));
}

function getConnectionsForPort(type, id) {
    return portConnectionsByKey.get(portKey(type, id)) || [];
}

function getFiberConnections(id) {
    return getConnectionsForPort("FIBER", id);
}

function hasFiberSpliceConnection(id) {
    return getFiberConnections(id).some(
        (conn) => String(conn?.otherType || "").trim().toUpperCase() === "FIBER",
    );
}

function isFiberSplitAtCurrentAsset(id) {
    const fiberId = Number(id);
    if (!Number.isFinite(fiberId) || fiberId <= 0) {
        return false;
    }
    return isFiberSplitAtAsset(
        getFiberConnections(fiberId),
        findSplitterPortContextByPortId,
    );
}

function isFiberLinkedToLocalSplitterPort(id) {
    const fiberId = Number(id);
    if (!Number.isFinite(fiberId) || fiberId <= 0) {
        return false;
    }
    return getFiberConnections(fiberId).some((conn) => {
        if (String(conn?.otherType || "").trim().toUpperCase() !== "SPLITTER_PORT") {
            return false;
        }
        return !!findSplitterPortContextByPortId(Number(conn?.otherId));
    });
}

function countOdfConnections(connections) {
    return (connections || []).filter(
        (conn) => conn.otherType === "ODF_PORT",
    ).length;
}

function countNonOdfConnections(connections) {
    return (connections || []).filter(
        (conn) => conn.otherType !== "ODF_PORT",
    ).length;
}

function isFiberBusy(id) {
    const connections = getFiberConnections(id);
    return connections.length >= 2;
}

function canSelectEndpoint(type, id) {
    if (type === "ODF_PORT") {
        return getConnectionsForPort(type, id).length < 2;
    }
    if (type === "FIBER") {
        return true;
    }
    return !isPortConnected(type, id);
}

function canAcceptConnection(type, id, otherType) {
    const connections = getConnectionsForPort(type, id);
    if (!connections.length) {
        return true;
    }
    if (type === "FIBER") {
        if (!otherType) {
            return true;
        }
        if (otherType === "ODF_PORT") {
            return countOdfConnections(connections) === 0;
        }
        return true;
    }
    if (type !== "ODF_PORT") {
        return false;
    }
    if (!otherType) {
        return connections.length < 2;
    }
    const allowedTypes = new Set(["OLT_PORT", "ONU_PORT", "FIBER"]);
    if (!allowedTypes.has(otherType)) {
        return false;
    }
    if (connections.length >= 2) {
        return false;
    }
    return !connections.some((conn) => conn.otherType === otherType);
}

function getSiteCabinetViewMode() {
    const value = String(cabinetView || "").trim().toLowerCase();
    if (value === "odf-cable" || value === "onu-olt") {
        return value;
    }
    return "site";
}

function isOdfCableViewActive() {
    return getSiteCabinetViewMode() === "odf-cable";
}

function isOdfCableEndpointAllowed(type) {
    return type === "FIBER" || type === "ODF_PORT";
}

function isOdfCablePairAllowed(aType, bType) {
    return (
        (aType === "FIBER" && bType === "ODF_PORT") ||
        (aType === "ODF_PORT" && bType === "FIBER")
    );
}

function setActiveCabinetContext(type, id) {
    if (type) {
        activeCabinetType = String(type).trim().toLowerCase();
    }
    const parsedId = Number(id);
    if (Number.isFinite(parsedId)) {
        activeCabinetId = parsedId;
    }
}

function getActiveCabinetType() {
    return activeCabinetType || cabinetAssetType || "";
}

function getActiveCabinetId() {
    if (Number.isFinite(activeCabinetId)) {
        return activeCabinetId;
    }
    return Number.isFinite(cabinetAssetId) ? cabinetAssetId : null;
}

function getCabinetClosures() {
    const type = getActiveCabinetType();
    if (type === "tower") {
        return currentTower?.closures || [];
    }
    if (type === "manhole") {
        return currentManhole?.closures || [];
    }
    if (type === "building") {
        return currentBuilding?.closures || [];
    }
    if (type === "site") {
        return currentSite?.closures || [];
    }
    return (
        currentBuilding?.closures ||
        currentManhole?.closures ||
        currentTower?.closures ||
        currentSite?.closures ||
        []
    );
}

function getCabinetCables() {
    const type = getActiveCabinetType();
    if (type === "tower") {
        return currentTower?.cables || [];
    }
    if (type === "manhole") {
        return currentManhole?.cables || [];
    }
    if (type === "building") {
        return currentBuilding?.cables || [];
    }
    if (type === "site") {
        return currentSite?.cables || [];
    }
    return (
        currentBuilding?.cables ||
        currentManhole?.cables ||
        currentTower?.cables ||
        currentSite?.cables ||
        []
    );
}

function getCabinetSplicePagePath(closureId) {
    const resolvedClosureId = Number(closureId);
    const type = getActiveCabinetType();
    const id = getActiveCabinetId();
    if (!Number.isFinite(resolvedClosureId) || resolvedClosureId <= 0) {
        return "";
    }
    if (!Number.isFinite(id) || id <= 0) {
        return "";
    }
    if (type === "tower") {
        return `/towers/${id}/splice/${resolvedClosureId}`;
    }
    if (type === "manhole") {
        return `/manholes/${id}/splice/${resolvedClosureId}`;
    }
    if (type === "building") {
        return `/buildings/${id}/splice/${resolvedClosureId}`;
    }
    if (type === "site") {
        return `/cabinet/${id}/splice/${resolvedClosureId}`;
    }
    return "";
}

function getCabinetContextClosures(type) {
    if (type === "tower") {
        return currentTower?.closures || [];
    }
    if (type === "building") {
        return currentBuilding?.closures || [];
    }
    if (type === "manhole") {
        return currentManhole?.closures || [];
    }
    if (type === "site") {
        return currentSite?.closures || [];
    }
    return getCabinetClosures();
}

function openCabinetSpliceView(closureId, type = getActiveCabinetType()) {
    const resolvedClosureId = Number(closureId);
    if (!Number.isFinite(resolvedClosureId) || resolvedClosureId <= 0) {
        return false;
    }
    const closures = getCabinetContextClosures(type);
    const closure = closures.find(
        (item) => Number(item?.id) === resolvedClosureId,
    );
    if (!closure) {
        return false;
    }
    const cables = getCabinetCables();
    openFormModal({
        eyebrow: "Splicing",
        title: "Splice View",
        content: renderClosureSpliceStudioMarkup(closure, closures, cables),
    });
    const closeBtn = document.getElementById("splice-studio-close");
    if (closeBtn) {
        closeBtn.onclick = () => closeFormModal();
    }
    return true;
}

function getAssignedFiberIds(closures) {
    const ids = new Set();
    (closures || []).forEach((closure) => {
        (closure.fibers || []).forEach((fiber) => {
            ids.add(fiber.id);
        });
    });
    return ids;
}

function getAssetOptionsByType(type) {
    const key = type === "tower"
        ? "towers"
        : type === "manhole"
          ? "manholes"
          : type === "building"
            ? "buildings"
            : "sites";
    const features = mapFeatureData?.[key]?.features || [];
    return features
        .map((feature) => {
            const props = feature?.properties || {};
            return {
                id: Number(props.id),
                name: props.name || null,
                type: key === "sites" ? "SITE" : type.toUpperCase(),
            };
        })
        .filter((item) => Number.isFinite(item.id));
}

function renderAssetSelectOptions(types, exclude) {
    const groups = (types || []).map((type) => {
        const items = getAssetOptionsByType(type).filter((item) => {
            if (!exclude) {
                return true;
            }
            return !(
                String(exclude.type).toUpperCase() === item.type &&
                Number(exclude.id) === item.id
            );
        });
        if (!items.length) {
            return "";
        }
        const options = items
            .map((item) => {
                const label = item.name
                    ? `${item.name} (#${item.id})`
                    : `${item.type} #${item.id}`;
                return `<option value="${item.type}:${item.id}">${escapeHtml(label)}</option>`;
            })
            .join("");
        const label = ASSET_OPTION_LABELS[type] || type;
        return `<optgroup label="${escapeHtml(label)}">${options}</optgroup>`;
    });
    return `<option value="">Select destination</option>${groups.join("")}`;
}

function parseAssetValue(value) {
    if (!value) {
        return null;
    }
    const [typeRaw, idRaw] = String(value).split(":");
    const id = Number(idRaw);
    if (!typeRaw || !Number.isFinite(id)) {
        return null;
    }
    return { type: typeRaw.toUpperCase(), id };
}

function promptClosureSelection(closures) {
    return new Promise((resolve) => {
        if (!closures || !closures.length) {
            resolve(null);
            return;
        }
        const options = closures.map((closure) => ({
            value: closure.id,
            label: formatClosureLabel(closure),
        }));
        openFormModal({
            eyebrow: "Splice",
            title: "Choose Box",
            content: renderSelectFormMarkup({
                title: "Choose Box",
                subtitle: "Select the box to place this splice.",
                chip: "Box",
                label: "Box",
                options,
                hint: "The fibers will be assigned to this box.",
                saveText: "Select Box",
            }),
            onClose: () => resolve(null),
        });

        const selectEl = document.getElementById("form-modal-select");
        const saveBtn = document.getElementById("form-modal-save");
        const cancelBtn = document.getElementById("form-modal-cancel");
        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }
        if (saveBtn) {
            saveBtn.onclick = () => {
                const selected = Number(selectEl?.value);
                if (!selected) {
                    resolve(null);
                    closeFormModal();
                    return;
                }
                closeFormModal({ skipOnClose: true });
                resolve(selected);
            };
        }
    });
}

async function assignFiberToClosure(closureId, fiber) {
    await api(
        `/api/closures/${closureId}/fibers`,
        "POST",
        { fiber_id: fiber.id },
        { silent: true },
    );
    invalidateTowerIncomingFibersCache();
    fiber.closureId = closureId;
}

function getAutoAssignFiberTarget(a, b) {
    if (!a || !b) {
        return null;
    }
    if (a.type === "FIBER" && !a.closureId && Number.isFinite(b.closureId)) {
        return { fiber: a, closureId: b.closureId };
    }
    if (b.type === "FIBER" && !b.closureId && Number.isFinite(a.closureId)) {
        return { fiber: b, closureId: a.closureId };
    }
    return null;
}

function canAutoAssignFiber(a, b) {
    if (getAutoAssignFiberTarget(a, b)) {
        return true;
    }

    const aType = String(a?.type || "").toUpperCase();
    const bType = String(b?.type || "").toUpperCase();
    const bothUnassignedFibers =
        aType === "FIBER" &&
        bType === "FIBER" &&
        !Number.isFinite(Number(a?.closureId)) &&
        !Number.isFinite(Number(b?.closureId));
    if (!bothUnassignedFibers) {
        return false;
    }

    return (getCabinetClosures() || []).length > 0;
}

async function ensureFiberAssignmentForConnection(a, b) {
    if (a?.type === "FIBER" && b?.type === "FIBER") {
        return { proceed: true, skipConfirm: false, reload: false };
    }

    const target = getAutoAssignFiberTarget(a, b);
    if (!target) {
        if (a?.type === "FIBER" && b?.type === "FIBER" && !a.closureId && !b.closureId) {
            const closures = getCabinetClosures();
            if (!closures.length) {
                await showAlert("Create or open a box to splice these fibers.", {
                    title: "No box available",
                    tone: "danger",
                    confirmText: "OK",
                });
                return { proceed: false, skipConfirm: false, reload: false };
            }
            const closureId = await promptClosureSelection(closures);
            if (!closureId) {
                return { proceed: false, skipConfirm: false, reload: false };
            }
            try {
                await assignFiberToClosure(closureId, a);
                await assignFiberToClosure(closureId, b);
            } catch (err) {
                console.error(err);
                await showAlert("Failed to assign fibers to the box.", {
                    title: "Assign failed",
                    tone: "danger",
                    confirmText: "OK",
                });
                return { proceed: false, skipConfirm: false, reload: false };
            }
            return { proceed: true, skipConfirm: true, reload: true };
        }
        return { proceed: true, skipConfirm: false, reload: false };
    }

    const fiberLabel = formatEndpointLabel(
        "FIBER",
        target.fiber.id,
        target.fiber.label,
    );
    const confirmed = await confirmAction(
        `Assign ${fiberLabel} to this box and connect?`,
        {
            title: "Assign fiber",
            confirmText: "Assign & connect",
            cancelText: "Cancel",
            tone: "info",
            eyebrow: "Connection",
        },
    );
    if (!confirmed) {
        return { proceed: false, skipConfirm: false, reload: false };
    }
    try {
        await assignFiberToClosure(target.closureId, target.fiber);
    } catch (err) {
        console.error(err);
        await showAlert("Failed to assign this fiber to the box.", {
            title: "Assign failed",
            tone: "danger",
            confirmText: "OK",
        });
        return { proceed: false, skipConfirm: false, reload: false };
    }
    return { proceed: true, skipConfirm: true, reload: true };
}

async function reloadCabinetAfterAssignment() {
    const modal = document.getElementById("cabinet-modal");
    if (!modal || !modal.classList.contains("is-open")) {
        return;
    }
    const type = getActiveCabinetType();
    if (type === "tower" && currentTower?.id) {
        await loadTowerCabinet(currentTower.id);
        return;
    }
    if (type === "manhole" && currentManhole?.id) {
        await loadManholeCabinet(currentManhole.id);
        return;
    }
    if (type === "building" && currentBuilding?.id) {
        await loadBuildingCabinet(currentBuilding.id);
    }
}

function getFiberConnectionScopeError(a, b) {
    return null;
}

function schedulePortWireRender() {
    if (wireRenderHandle) {
        return;
    }
    wireRenderHandle = window.requestAnimationFrame(() => {
        wireRenderHandle = null;
        renderPortWires();
    });
}

function shortPortLabel(label) {
    if (!label) {
        return "";
    }
    const parts = label.split("/").map((part) => part.trim()).filter(Boolean);
    if (!parts.length) {
        return label;
    }
    const last = parts[parts.length - 1];
    const prev = parts[parts.length - 2];
    if (
        prev &&
        (prev.startsWith("Panel") ||
            prev.startsWith("Slot") ||
            prev.startsWith("Tube"))
    ) {
        return `${prev} ${last}`;
    }
    return last;
}

function getWireContainer(node) {
    if (!node) {
        return null;
    }
    return node.closest("#cabinet-content") || node.closest("#details");
}

function clearCabinetWireScope() {
    if (cabinetWireScope) {
        cabinetWireScope.classList.remove("is-wire-scope");
    }
    cabinetWireScope = null;
    cabinetWireScopeReady = false;
    cabinetPointer = null;
}

function setCabinetWireScope(scopeEl) {
    if (scopeEl && !cabinetWireScopeReady) {
        return;
    }
    if (cabinetWireScope === scopeEl) {
        return;
    }
    if (cabinetWireScope) {
        cabinetWireScope.classList.remove("is-wire-scope");
    }
    cabinetWireScope = scopeEl;
    if (cabinetWireScope) {
        cabinetWireScope.classList.add("is-wire-scope");
    }
    schedulePortWireRender();
}

function getCabinetWireScope(container) {
    if (!container || container.id !== "cabinet-content") {
        return null;
    }
    if (cabinetWireScope && !container.contains(cabinetWireScope)) {
        cabinetWireScope.classList.remove("is-wire-scope");
        cabinetWireScope = null;
    }
    return cabinetWireScope;
}

function armCabinetWireScope(container) {
    if (!container) {
        return;
    }
    cabinetWireScopeReady = false;
    const enable = (event) => {
        cabinetWireScopeReady = true;
        cabinetPointer = event
            ? { x: event.clientX, y: event.clientY }
            : cabinetPointer;
        const target = event?.target;
        const tray = target?.closest ? target.closest(".odf-tray") : null;
        if (tray) {
            setCabinetWireScope(tray);
        }
    };
    container.addEventListener("mousemove", enable, { once: true });
    container.addEventListener("touchstart", enable, { once: true, passive: true });
}

function updateCabinetScopeFromPointer() {
    if (!cabinetWireScopeReady || !cabinetPointer) {
        return;
    }
    const hit = document.elementFromPoint(
        cabinetPointer.x,
        cabinetPointer.y,
    );
    const tray = hit?.closest ? hit.closest(".odf-tray") : null;
    setCabinetWireScope(tray || null);
}

function observeCabinetWires(container) {
    if (!container || typeof ResizeObserver === "undefined") {
        return;
    }
    if (cabinetWireObserver) {
        cabinetWireObserver.disconnect();
    }
    cabinetWireObserver = new ResizeObserver(() => {
        schedulePortWireRender();
    });
    cabinetWireObserver.observe(container);
}

function clearCabinetWireObserver() {
    if (cabinetWireObserver) {
        cabinetWireObserver.disconnect();
        cabinetWireObserver = null;
    }
}

function bindCabinetWireScopes(container) {
    if (!container) {
        return;
    }
    container.onmousemove = (event) => {
        cabinetPointer = { x: event.clientX, y: event.clientY };
        if (!cabinetWireScopeReady) {
            return;
        }
        const tray = event.target?.closest
            ? event.target.closest(".odf-tray")
            : null;
        setCabinetWireScope(tray || null);
    };
    const trays = container.querySelectorAll(".odf-tray");
    trays.forEach((tray) => {
        tray.onmouseenter = () => setCabinetWireScope(tray);
        tray.onmouseleave = (event) => {
            if (tray.contains(event.relatedTarget)) {
                return;
            }
            if (
                event.relatedTarget &&
                event.relatedTarget.closest(".odf-tray")
            ) {
                return;
            }
            setCabinetWireScope(null);
        };
    });
    container.onmouseleave = () => setCabinetWireScope(null);
}

function setCabinetSortActive(active) {
    document.body.classList.toggle("cabinet-sort-active", !!active);
}

function setCabinetLayerDropParent(parent) {
    if (cabinetLayerDropParent && cabinetLayerDropParent !== parent) {
        cabinetLayerDropParent.classList.remove("is-layer-drop-over");
    }
    cabinetLayerDropParent = parent || null;
    if (cabinetLayerDropParent) {
        cabinetLayerDropParent.classList.add("is-layer-drop-over");
    }
}

function readCabinetConnectSidebarState() {
    try {
        const raw = window.localStorage?.getItem(
            CABINET_CONNECT_SIDEBAR_STORAGE_KEY,
        );
        if (raw === null) {
            return true;
        }
        const normalized = String(raw).trim().toLowerCase();
        if (normalized === "1" || normalized === "true") {
            return true;
        }
        if (normalized === "0" || normalized === "false") {
            return false;
        }
        return true;
    } catch (err) {
        return true;
    }
}

function writeCabinetConnectSidebarState(collapsed) {
    try {
        window.localStorage?.setItem(
            CABINET_CONNECT_SIDEBAR_STORAGE_KEY,
            collapsed ? "1" : "0",
        );
    } catch (err) {
        // Ignore storage failures.
    }
}

cabinetConnectSidebarCollapsed = readCabinetConnectSidebarState();

const CABINET_SORT_STORAGE_KEY = "cabinet-sort-order";

function readCabinetSortStorage() {
    try {
        const raw = window.localStorage?.getItem(CABINET_SORT_STORAGE_KEY);
        if (!raw) {
            return {};
        }
        const parsed = JSON.parse(raw);
        if (!parsed || typeof parsed !== "object") {
            return {};
        }
        return parsed;
    } catch (err) {
        return {};
    }
}

function writeCabinetSortStorage(data) {
    try {
        window.localStorage?.setItem(
            CABINET_SORT_STORAGE_KEY,
            JSON.stringify(data),
        );
    } catch (err) {
        // Ignore storage failures.
    }
}

function readCabinetCollapseStorage() {
    try {
        const raw = window.localStorage?.getItem(CABINET_COLLAPSE_STORAGE_KEY);
        if (!raw) {
            return {};
        }
        const parsed = JSON.parse(raw);
        if (!parsed || typeof parsed !== "object") {
            return {};
        }
        return parsed;
    } catch (err) {
        return {};
    }
}

function writeCabinetCollapseStorage(data) {
    try {
        window.localStorage?.setItem(
            CABINET_COLLAPSE_STORAGE_KEY,
            JSON.stringify(data),
        );
    } catch (err) {
        // Ignore storage failures.
    }
}

function normalizeCabinetCollapseLabel(value) {
    return String(value || "")
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, "-")
        .replace(/^-+|-+$/g, "");
}

function getCabinetCollapseContextKey(contentEl) {
    const fromDataset = String(
        contentEl?.dataset?.cabinetCollapseContextKey || "",
    ).trim();
    if (fromDataset) {
        return fromDataset;
    }
    if (cabinetCollapseContextKey) {
        return cabinetCollapseContextKey;
    }
    if (cabinetInitialCollapseContextKey) {
        return cabinetInitialCollapseContextKey;
    }
    const type = getActiveCabinetType();
    const id = getActiveCabinetId();
    if (!type || !Number.isFinite(Number(id))) {
        return "";
    }
    const viewMode = type === "site" ? getSiteCabinetViewMode() : type;
    return `${viewMode}:${type}:${id}`;
}

function resolveCabinetSectionCollapseKey(section, contentEl) {
    if (!section) {
        return "";
    }
    const sectionTitle = normalizeCabinetCollapseLabel(
        section.querySelector(".cabinet-section__head h3")?.textContent || "",
    );
    const variantClass = Array.from(section.classList).find((name) =>
        name.startsWith("cabinet-section--"),
    );
    const variantKey = normalizeCabinetCollapseLabel(
        (variantClass || "").replace("cabinet-section--", ""),
    );
    const allSections = Array.from(contentEl?.querySelectorAll(".cabinet-section") || []);
    const index = allSections.indexOf(section);
    const indexKey = index >= 0 ? index : 0;
    return `section:${variantKey || sectionTitle || "item"}:${indexKey}`;
}

function resolveCabinetCardCollapseKey(card, contentEl) {
    if (!card) {
        return "";
    }
    const knownIds = [
        ["data-cable-id", "cable"],
        ["data-closure-id", "closure"],
        ["data-cabinet-odf-id", "odf"],
        ["data-cabinet-olt-id", "olt"],
        ["data-cabinet-onu-id", "onu"],
    ];
    for (const [attr, prefix] of knownIds) {
        const value = card.getAttribute(attr);
        if (value) {
            return `card:${prefix}:${value}`;
        }
    }
    const titleKey = normalizeCabinetCollapseLabel(
        card.querySelector(".cabinet-card__title")?.textContent || "",
    );
    const allCards = Array.from(contentEl?.querySelectorAll(".cabinet-card") || []);
    const index = allCards.indexOf(card);
    const indexKey = index >= 0 ? index : 0;
    return `card:${titleKey || "item"}:${indexKey}`;
}

function resolveCabinetFiberGroupCollapseKey(group, contentEl) {
    if (!group) {
        return "";
    }
    const sortType = group.getAttribute("data-sort-type");
    const sortGroup = group.getAttribute("data-sort-group");
    const sortId = group.getAttribute("data-sort-id");
    if (sortType && sortGroup && sortId) {
        return `tube:${sortType}:${sortGroup}:${sortId}`;
    }
    const card = group.closest(".cabinet-card");
    const cardKey = resolveCabinetCardCollapseKey(card, contentEl);
    const titleKey = normalizeCabinetCollapseLabel(
        group.querySelector(".panel-strip__title")?.textContent || "",
    );
    const allGroups = Array.from(card?.querySelectorAll(".cabinet-fiber-group") || []);
    const index = allGroups.indexOf(group);
    const indexKey = index >= 0 ? index : 0;
    return `tube:${cardKey}:${titleKey || "group"}:${indexKey}`;
}

function resolveCabinetPanelCollapseKey(panel, contentEl) {
    if (!panel) {
        return "";
    }
    const sortType = panel.getAttribute("data-sort-type");
    const sortGroup = panel.getAttribute("data-sort-group");
    const sortId = panel.getAttribute("data-sort-id");
    if (sortType && sortGroup && sortId) {
        return `panel:${sortType}:${sortGroup}:${sortId}`;
    }
    const card = panel.closest(".cabinet-card");
    const cardKey = resolveCabinetCardCollapseKey(card, contentEl);
    const titleKey = normalizeCabinetCollapseLabel(
        panel.querySelector(".panel-strip__title")?.textContent || "",
    );
    const allPanels = Array.from(card?.querySelectorAll(".odf-tray") || []);
    const index = allPanels.indexOf(panel);
    const indexKey = index >= 0 ? index : 0;
    return `panel:${cardKey}:${titleKey || "panel"}:${indexKey}`;
}

function resolveCabinetSplitterCustomersCollapseKey(panel, contentEl) {
    if (!panel) {
        return "";
    }
    const card = panel.closest(".cabinet-card");
    const cardKey = resolveCabinetCardCollapseKey(card, contentEl);
    const splitterId = panel.getAttribute("data-splitter-id");
    if (splitterId) {
        return `splitter-customers:${cardKey}:splitter:${splitterId}`;
    }
    const titleKey = normalizeCabinetCollapseLabel(
        panel.querySelector(".splitter-customers__title")?.textContent || "",
    );
    const allPanels = Array.from(card?.querySelectorAll(".splitter-customers") || []);
    const index = allPanels.indexOf(panel);
    const indexKey = index >= 0 ? index : 0;
    return `splitter-customers:${cardKey}:${titleKey || "panel"}:${indexKey}`;
}

function collectCabinetCollapseState(contentEl) {
    const state = {};
    if (!contentEl) {
        return state;
    }
    contentEl.querySelectorAll("[data-cabinet-section-toggle]").forEach((btn) => {
        const section = btn.closest(".cabinet-section");
        const key = resolveCabinetSectionCollapseKey(section, contentEl);
        if (key) {
            state[key] = section?.classList.contains("is-collapsed") || false;
        }
    });
    contentEl
        .querySelectorAll("[data-cabinet-card-toggle], [data-cable-toggle]")
        .forEach((btn) => {
            const card = btn.closest(".cabinet-card");
            const key = resolveCabinetCardCollapseKey(card, contentEl);
            if (key) {
                state[key] = card?.classList.contains("is-collapsed") || false;
            }
        });
    contentEl.querySelectorAll("[data-tube-toggle]").forEach((btn) => {
        const group = btn.closest(".cabinet-fiber-group");
        const key = resolveCabinetFiberGroupCollapseKey(group, contentEl);
        if (key) {
            state[key] = group?.classList.contains("is-collapsed") || false;
        }
    });
    contentEl.querySelectorAll("[data-panel-toggle]").forEach((btn) => {
        const panel = btn.closest(".odf-tray");
        const key = resolveCabinetPanelCollapseKey(panel, contentEl);
        if (key) {
            state[key] = panel?.classList.contains("is-collapsed") || false;
        }
    });
    contentEl
        .querySelectorAll("[data-splitter-customers-toggle]")
        .forEach((btn) => {
            const panel = btn.closest(".splitter-customers");
            const key = resolveCabinetSplitterCustomersCollapseKey(
                panel,
                contentEl,
            );
            if (key) {
                state[key] = panel?.classList.contains("is-collapsed") || false;
            }
        });
    return state;
}

function persistCabinetCollapseState(contentEl) {
    if (!contentEl) {
        return;
    }
    const contextKey = getCabinetCollapseContextKey(contentEl);
    if (!contextKey) {
        return;
    }
    const storage = readCabinetCollapseStorage();
    storage[contextKey] = collectCabinetCollapseState(contentEl);
    writeCabinetCollapseStorage(storage);
}

function applyCabinetCollapseState(contentEl, state) {
    if (!contentEl || !state || typeof state !== "object") {
        return false;
    }
    const hasStateKey = (key) =>
        Object.prototype.hasOwnProperty.call(state, key);
    let applied = false;

    contentEl.querySelectorAll("[data-cabinet-section-toggle]").forEach((btn) => {
        const section = btn.closest(".cabinet-section");
        const key = resolveCabinetSectionCollapseKey(section, contentEl);
        if (!key || !hasStateKey(key) || !section) {
            return;
        }
        const isCollapsed = !!state[key];
        section.classList.toggle("is-collapsed", isCollapsed);
        btn.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
        applied = true;
    });

    contentEl
        .querySelectorAll("[data-cabinet-card-toggle], [data-cable-toggle]")
        .forEach((btn) => {
            const card = btn.closest(".cabinet-card");
            const key = resolveCabinetCardCollapseKey(card, contentEl);
            if (!key || !hasStateKey(key) || !card) {
                return;
            }
            const isCollapsed = !!state[key];
            card.classList.toggle("is-collapsed", isCollapsed);
            btn.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
            applied = true;
        });

    contentEl.querySelectorAll("[data-tube-toggle]").forEach((btn) => {
        const group = btn.closest(".cabinet-fiber-group");
        const key = resolveCabinetFiberGroupCollapseKey(group, contentEl);
        if (!key || !hasStateKey(key) || !group) {
            return;
        }
        const isCollapsed = !!state[key];
        group.classList.toggle("is-collapsed", isCollapsed);
        btn.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
        applied = true;
    });

    contentEl.querySelectorAll("[data-panel-toggle]").forEach((btn) => {
        const panel = btn.closest(".odf-tray");
        const key = resolveCabinetPanelCollapseKey(panel, contentEl);
        if (!key || !hasStateKey(key) || !panel) {
            return;
        }
        const isCollapsed = !!state[key];
        panel.classList.toggle("is-collapsed", isCollapsed);
        btn.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
        applied = true;
    });

    contentEl
        .querySelectorAll("[data-splitter-customers-toggle]")
        .forEach((btn) => {
            const panel = btn.closest(".splitter-customers");
            const key = resolveCabinetSplitterCustomersCollapseKey(
                panel,
                contentEl,
            );
            if (!key || !hasStateKey(key) || !panel) {
                return;
            }
            const isCollapsed = !!state[key];
            panel.classList.toggle("is-collapsed", isCollapsed);
            btn.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
            applied = true;
        });

    if (applied) {
        schedulePortWireRender();
    }
    return applied;
}

function restoreCabinetCollapseState(contentEl) {
    if (!contentEl) {
        return false;
    }
    const contextKey = getCabinetCollapseContextKey(contentEl);
    if (!contextKey) {
        return false;
    }
    const storage = readCabinetCollapseStorage();
    if (
        !storage ||
        typeof storage !== "object" ||
        !Object.prototype.hasOwnProperty.call(storage, contextKey)
    ) {
        return false;
    }
    return applyCabinetCollapseState(contentEl, storage[contextKey]);
}

function readCabinetPinStorage() {
    try {
        const raw = window.localStorage?.getItem(CABINET_PIN_STORAGE_KEY);
        if (!raw) {
            return {};
        }
        const parsed = JSON.parse(raw);
        if (!parsed || typeof parsed !== "object") {
            return {};
        }
        return parsed;
    } catch (err) {
        return {};
    }
}

function writeCabinetPinStorage(data) {
    try {
        window.localStorage?.setItem(
            CABINET_PIN_STORAGE_KEY,
            JSON.stringify(data),
        );
    } catch (err) {
        // Ignore storage failures.
    }
}

function readCabinetPinnedKeySet(contentEl) {
    const contextKey = getCabinetCollapseContextKey(contentEl);
    if (!contextKey) {
        return new Set();
    }
    const storage = readCabinetPinStorage();
    const raw = storage?.[contextKey];
    if (Array.isArray(raw)) {
        return new Set(
            raw.map((entry) => String(entry || "").trim()).filter(Boolean),
        );
    }
    if (raw && typeof raw === "object") {
        return new Set(
            Object.keys(raw).filter((key) => {
                if (!Object.prototype.hasOwnProperty.call(raw, key)) {
                    return false;
                }
                return !!raw[key];
            }),
        );
    }
    return new Set();
}

function writeCabinetPinnedKeySet(contentEl, keySet) {
    const contextKey = getCabinetCollapseContextKey(contentEl);
    if (!contextKey) {
        return;
    }
    const storage = readCabinetPinStorage();
    const values = Array.from(keySet || [])
        .map((entry) => String(entry || "").trim())
        .filter(Boolean);
    if (values.length) {
        storage[contextKey] = values;
    } else {
        delete storage[contextKey];
    }
    writeCabinetPinStorage(storage);
}

function resolveCabinetPinKey(pinBtn, contentEl) {
    if (!pinBtn || !contentEl) {
        return "";
    }
    const targetType = String(
        pinBtn.getAttribute("data-cabinet-pin-target") || "",
    )
        .trim()
        .toLowerCase();
    if (targetType === "tube") {
        const group = pinBtn.closest(".cabinet-fiber-group");
        const card = group?.closest(".cabinet-card");
        const cardKey = resolveCabinetCardCollapseKey(card, contentEl);
        const tubeNo = parsePositiveTubeNo(
            group?.getAttribute("data-cabinet-tube-no"),
        );
        if (cardKey && tubeNo) {
            return `pin-tube:${cardKey}:${tubeNo}`;
        }
        return resolveCabinetFiberGroupCollapseKey(group, contentEl);
    }
    const card = pinBtn.closest(".cabinet-card");
    return resolveCabinetCardCollapseKey(card, contentEl);
}

function applyCabinetPinState(contentEl, pinnedKeysOverride = null) {
    if (!contentEl) {
        return;
    }
    const pinnedKeys =
        pinnedKeysOverride instanceof Set
            ? pinnedKeysOverride
            : readCabinetPinnedKeySet(contentEl);
    contentEl.querySelectorAll("[data-cabinet-pin]").forEach((pinBtn) => {
        const targetType = String(
            pinBtn.getAttribute("data-cabinet-pin-target") || "",
        )
            .trim()
            .toLowerCase();
        const key = resolveCabinetPinKey(pinBtn, contentEl);
        const isPinned = !!key && pinnedKeys.has(key);
        pinBtn.setAttribute("aria-pressed", isPinned ? "true" : "false");
        pinBtn.setAttribute(
            "title",
            isPinned
                ? `Unpin ${targetType === "tube" ? "tube" : "item"}`
                : `Pin ${targetType === "tube" ? "tube" : "item"}`,
        );
        const pinTarget =
            targetType === "tube"
                ? pinBtn.closest(".cabinet-fiber-group")
                : pinBtn.closest(".cabinet-card");
        if (pinTarget) {
            pinTarget.classList.toggle("is-pinned", isPinned);
        }
    });
}

function toggleCabinetPinState(contentEl, pinBtn) {
    if (!contentEl || !pinBtn) {
        return;
    }
    const key = resolveCabinetPinKey(pinBtn, contentEl);
    if (!key) {
        return;
    }
    const pinnedKeys = readCabinetPinnedKeySet(contentEl);
    if (pinnedKeys.has(key)) {
        pinnedKeys.delete(key);
    } else {
        pinnedKeys.add(key);
    }
    writeCabinetPinnedKeySet(contentEl, pinnedKeys);
    applyCabinetPinState(contentEl, pinnedKeys);
}

function bindCabinetPinActions(contentEl) {
    if (!contentEl) {
        return;
    }
    contentEl.querySelectorAll("[data-cabinet-pin]").forEach((pinBtn) => {
        pinBtn.onclick = (event) => {
            event.preventDefault();
            event.stopPropagation();
            toggleCabinetPinState(contentEl, pinBtn);
        };
    });
}

function storeCabinetSortOrder(type, group, order) {
    if (!type || !group || !Array.isArray(order)) {
        return;
    }
    const storage = readCabinetSortStorage();
    storage[`${type}:${group}`] = order;
    writeCabinetSortStorage(storage);
}

function applyCabinetSortStorage(container, allowedTypes = null) {
    if (!container) {
        return;
    }
    const storage = readCabinetSortStorage();
    if (!storage || typeof storage !== "object") {
        return;
    }
    const items = Array.from(
        container.querySelectorAll(
            "[data-sort-type][data-sort-group][data-sort-id]",
        ),
    );
    if (!items.length) {
        return;
    }
    const groupMap = new Map();
    items.forEach((item) => {
        const type = item.dataset.sortType;
        const group = item.dataset.sortGroup;
        if (!type || !group) {
            return;
        }
        if (Array.isArray(allowedTypes) && !allowedTypes.includes(type)) {
            return;
        }
        const key = `${type}:${group}`;
        if (!groupMap.has(key)) {
            groupMap.set(key, []);
        }
        groupMap.get(key).push(item);
    });
    groupMap.forEach((groupItems, key) => {
        const order = storage[key];
        if (!Array.isArray(order) || !order.length) {
            return;
        }
        const parent = groupItems[0]?.parentElement;
        if (!parent) {
            return;
        }
        const itemMap = new Map();
        groupItems.forEach((item) => {
            itemMap.set(item.dataset.sortId, item);
        });
        order.forEach((id) => {
            const el = itemMap.get(String(id));
            if (el && parent.contains(el)) {
                parent.appendChild(el);
            }
            itemMap.delete(String(id));
        });
        itemMap.forEach((el) => {
            if (parent.contains(el)) {
                parent.appendChild(el);
            }
        });
    });
}

async function persistCabinetSortOrder(dragState) {
    if (!dragState?.parent) {
        return;
    }
    const items = Array.from(
        dragState.parent.querySelectorAll(
            `[data-sort-group="${dragState.group}"]`,
        ),
    );
    const nextIds = items.map((item) => item.dataset.sortId);
    if (dragState.order.join("|") === nextIds.join("|")) {
        return;
    }

    const usesApi =
        dragState.type === "odf-tray" || dragState.type === "olt-board";
    if (!usesApi) {
        storeCabinetSortOrder(dragState.type, dragState.group, nextIds);
        if (
            dragState.type === "asset-layer" &&
            dragState.originGroup &&
            dragState.originGroup !== dragState.group &&
            dragState.originParent
        ) {
            const originIds = Array.from(
                dragState.originParent.querySelectorAll(
                    `[data-sort-group="${dragState.originGroup}"]`,
                ),
            ).map((item) => item.dataset.sortId);
            storeCabinetSortOrder(
                dragState.type,
                dragState.originGroup,
                originIds,
            );
        }
        return;
    }

    try {
        const updates = items.map((item, index) => ({
            id: item.dataset.sortId,
            order: index + 1,
        }));
        if (dragState.type === "odf-tray") {
            for (const update of updates) {
                await api(`/api/odf-trays/${update.id}`, "PATCH", {
                    sort_order: update.order,
                });
            }
        } else if (dragState.type === "olt-board") {
            for (const update of updates) {
                await api(`/api/olt-boards/${update.id}`, "PATCH", {
                    sort_order: update.order,
                });
            }
        }
    } catch (err) {
        console.error(err);
        await showAlert("Failed to save the new order.", {
            title: "Sort update failed",
            tone: "danger",
        });
    }
}

function handleCabinetSortDragStart(event, item) {
    const sortType = item.dataset.sortType;
    const sortGroup = item.dataset.sortGroup;
    if (!sortType || !sortGroup) {
        return;
    }
    const origin = lastPointerDown || event.target;
    const blocked = origin?.closest
        ? origin.closest(
              ".odf-port, .port, .cabinet-form, .panel-actions, button, input, select, textarea, a, .btn",
          )
        : null;
    if (blocked) {
        return;
    }
    cabinetSortDrag = {
        item,
        type: sortType,
        group: sortGroup,
        parent: item.parentElement,
        originGroup: sortGroup,
        originParent: item.parentElement,
        layerContext: item.parentElement?.getAttribute("data-layer-context") || "",
        order: Array.from(
            item.parentElement?.querySelectorAll(
                `[data-sort-group="${sortGroup}"]`,
            ) || [],
        ).map((el) => el.dataset.sortId),
    };
    event.stopPropagation();
    item.classList.add("is-sort-dragging");
    setCabinetSortActive(true);
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = "move";
        event.dataTransfer.setData("text/plain", item.dataset.sortId || "");
    }
}

function canMoveAssetLayerAcrossContainers(dragState, targetContainer) {
    if (!dragState || !targetContainer) {
        return false;
    }
    if (dragState.type !== "asset-layer") {
        return false;
    }
    const targetContext = targetContainer.getAttribute("data-layer-context") || "";
    if (!targetContext) {
        return false;
    }
    return targetContext === String(dragState.layerContext || "");
}

function moveAssetLayerCardToContainer(dragState, container) {
    if (!dragState?.item || !container) {
        return;
    }
    const targetGroup = container.getAttribute("data-layer-group") || "";
    if (!targetGroup) {
        return;
    }
    if (dragState.parent !== container) {
        container.appendChild(dragState.item);
    }
    dragState.item.dataset.sortGroup = targetGroup;
    dragState.group = targetGroup;
    dragState.parent = container;
}

function shouldInsertBeforeCabinetSort(event, item, parent) {
    const rect = item.getBoundingClientRect();
    const fallback = event.clientY < rect.top + rect.height / 2;
    if (!parent || !window?.getComputedStyle) {
        return fallback;
    }
    const display = String(window.getComputedStyle(parent).display || "");
    const isGridLike =
        display.includes("grid") || display.includes("flex");
    if (!isGridLike) {
        return fallback;
    }
    const centerX = rect.left + rect.width / 2;
    const centerY = rect.top + rect.height / 2;
    const dx = event.clientX - centerX;
    const dy = event.clientY - centerY;

    // In multi-column layouts, use the dominant pointer axis:
    // top/bottom in tall cards, left/right when moving across columns.
    if (Math.abs(dy) >= Math.abs(dx)) {
        return dy < 0;
    }
    return dx < 0;
}

function handleCabinetSortDragOver(event, item) {
    if (!cabinetSortDrag || !item) {
        return;
    }
    const parent = item.parentElement;
    if (!parent) {
        return;
    }
    if (cabinetSortDrag.group !== item.dataset.sortGroup) {
        if (!canMoveAssetLayerAcrossContainers(cabinetSortDrag, parent)) {
            return;
        }
        moveAssetLayerCardToContainer(cabinetSortDrag, parent);
    }
    if (cabinetSortDrag.item === item) {
        return;
    }
    event.stopPropagation();
    event.preventDefault();
    setCabinetLayerDropParent(parent);
    const before = shouldInsertBeforeCabinetSort(event, item, parent);
    if (before) {
        parent.insertBefore(cabinetSortDrag.item, item);
    } else {
        parent.insertBefore(cabinetSortDrag.item, item.nextSibling);
    }
    item.classList.add("is-sort-over");
}

function handleCabinetSortDragLeave(item) {
    if (item) {
        item.classList.remove("is-sort-over");
    }
}

async function handleCabinetSortDrop(event) {
    if (!cabinetSortDrag) {
        return;
    }
    event.preventDefault();
    event.stopPropagation();
    const dragState = cabinetSortDrag;
    await persistCabinetSortOrder(dragState);
    dragState.saved = true;
}

function handleCabinetSortContainerDragOver(event, container) {
    if (!cabinetSortDrag || !container) {
        return;
    }
    const allowCrossContainer = canMoveAssetLayerAcrossContainers(
        cabinetSortDrag,
        container,
    );
    if (cabinetSortDrag.parent !== container && !allowCrossContainer) {
        return;
    }
    if (allowCrossContainer && cabinetSortDrag.parent !== container) {
        moveAssetLayerCardToContainer(cabinetSortDrag, container);
    }
    setCabinetLayerDropParent(container);
    const siblings = Array.from(
        container.querySelectorAll(`[data-sort-group="${cabinetSortDrag.group}"]`),
    ).filter((item) => item !== cabinetSortDrag.item);
    if (!siblings.length) {
        event.preventDefault();
        event.stopPropagation();
        container.appendChild(cabinetSortDrag.item);
        return;
    }
    event.preventDefault();
    event.stopPropagation();
    const orderedSiblings = siblings
        .map((item) => ({ item, rect: item.getBoundingClientRect() }))
        .sort((a, b) => a.rect.top - b.rect.top);
    const beforeEntry = orderedSiblings.find(
        ({ rect }) => event.clientY < rect.top + rect.height / 2,
    );
    if (!beforeEntry) {
        container.appendChild(cabinetSortDrag.item);
        return;
    }
    container.insertBefore(cabinetSortDrag.item, beforeEntry.item);
}

async function handleCabinetSortContainerDrop(event, container) {
    if (!cabinetSortDrag || !container) {
        return;
    }
    const allowCrossContainer = canMoveAssetLayerAcrossContainers(
        cabinetSortDrag,
        container,
    );
    if (cabinetSortDrag.parent !== container && !allowCrossContainer) {
        return;
    }
    if (allowCrossContainer && cabinetSortDrag.parent !== container) {
        moveAssetLayerCardToContainer(cabinetSortDrag, container);
    }
    event.preventDefault();
    event.stopPropagation();
    const dragState = cabinetSortDrag;
    await persistCabinetSortOrder(dragState);
    dragState.saved = true;
    setCabinetLayerDropParent(null);
}

async function handleCabinetSortDragEnd() {
    if (!cabinetSortDrag) {
        return;
    }
    const dragState = cabinetSortDrag;
    dragState.item.classList.remove("is-sort-dragging");
    if (!dragState.saved) {
        await persistCabinetSortOrder(dragState);
    }
    setCabinetLayerDropParent(null);
    setCabinetSortActive(false);
    cabinetSortDrag = null;
    schedulePortWireRender();
}

function bindCabinetSortHandlers(container) {
    if (!container) {
        return;
    }
    const items = container.querySelectorAll(
        "[data-sort-type][data-sort-id]",
    );
    items.forEach((item) => {
        item.draggable = true;
        item.ondragstart = (event) => handleCabinetSortDragStart(event, item);
        item.ondragover = (event) => handleCabinetSortDragOver(event, item);
        item.ondragleave = () => handleCabinetSortDragLeave(item);
        item.ondrop = (event) => handleCabinetSortDrop(event);
        item.ondragend = () => handleCabinetSortDragEnd();
    });

    const layerParents = new Set();
    items.forEach((item) => {
        if (String(item.dataset.sortType || "") === "asset-layer" && item.parentElement) {
            layerParents.add(item.parentElement);
        }
    });
    container.querySelectorAll("[data-layer-column]").forEach((parent) => {
        layerParents.add(parent);
    });
    layerParents.forEach((parent) => {
        parent.ondragover = (event) => handleCabinetSortContainerDragOver(event, parent);
        parent.ondrop = (event) => handleCabinetSortContainerDrop(event, parent);
        parent.ondragleave = (event) => {
            if (event.relatedTarget && parent.contains(event.relatedTarget)) {
                return;
            }
            if (cabinetLayerDropParent === parent) {
                setCabinetLayerDropParent(null);
            }
        };
    });
}

function setPortWireFocus(container, key) {
    if (!container) {
        return;
    }
    if (key) {
        container.dataset.wireFocus = key;
    } else {
        delete container.dataset.wireFocus;
    }
    const svg = container.querySelector(".port-wires");
    if (!svg) {
        return;
    }
    const paths = svg.querySelectorAll(".port-wire");
    const labels = svg.querySelectorAll(".port-wire-label");
    if (!key) {
        svg.classList.remove("is-focus");
        paths.forEach((path) => path.classList.remove("is-highlight"));
        labels.forEach((label) => label.classList.remove("is-visible"));
        return;
    }
    svg.classList.add("is-focus");
    paths.forEach((path) => {
        const isMatch =
            path.dataset.aKey === key || path.dataset.bKey === key;
        path.classList.toggle("is-highlight", isMatch);
    });
    labels.forEach((label) => {
        const isMatch =
            label.dataset.aKey === key || label.dataset.bKey === key;
        label.classList.toggle("is-visible", isMatch);
    });
}

function renderPortWires() {
    updatePortDragState();
    renderPortWiresFor(document.getElementById("details"), "port-wires-details");
    const cabinetContent = document.getElementById("cabinet-content");
    renderPortWiresFor(cabinetContent, "port-wires-cabinet", {
        requireScope: true,
        scopeEl: getCabinetWireScope(cabinetContent),
    });
}

function shouldHideCabinetSpliceWire(conn, aNode, bNode, container) {
    if (!conn || !aNode || !bNode || !container) {
        return false;
    }
    const aScope = aNode.closest(".cabinet-closure__scope");
    const bScope = bNode.closest(".cabinet-closure__scope");
    if (!aScope || !bScope || aScope !== bScope) {
        return false;
    }
    const aType = String(conn.a_type || "").toUpperCase();
    const bType = String(conn.b_type || "").toUpperCase();
    return aType === "FIBER" && bType === "FIBER";
}

function getWireAnchorPriority(node) {
    if (!node || !node.getAttribute) {
        return 0;
    }
    if (node.closest?.("[hidden]")) {
        return -1000;
    }
    const explicitPriority = Number(node.getAttribute("data-wire-anchor-priority"));
    if (Number.isFinite(explicitPriority)) {
        return explicitPriority;
    }
    if (node.closest?.(".closure-core-row__port")) {
        return 80;
    }
    if (node.closest?.(".cabinet-fiber-group--cable")) {
        return -20;
    }
    return 0;
}

function renderPortWiresFor(container, svgId, options = {}) {
    if (!container) {
        return;
    }

    const scopeEl = options.scopeEl || null;
    const requireScope = options.requireScope === true;
    const portNodes = Array.from(
        container.querySelectorAll(".odf-port[data-trace-type][data-trace-id]"),
    );

    let svg = container.querySelector(`#${svgId}`);

    if (requireScope && !scopeEl) {
        if (svg) {
            svg.remove();
        }
        return;
    }

    if (!portNodes.length) {
        if (svg) {
            svg.remove();
        }
        return;
    }

    if (!siteConnections.length) {
        if (svg) {
            svg.remove();
        }
        return;
    }

    const portMap = new Map();
    portNodes.forEach((node) => {
        const type = node.getAttribute("data-trace-type");
        const id = Number(node.getAttribute("data-trace-id"));
        const key = portKey(type, id);
        const current = portMap.get(key);
        if (!current) {
            portMap.set(key, node);
            return;
        }
        const currentPriority = getWireAnchorPriority(current);
        const nextPriority = getWireAnchorPriority(node);
        if (nextPriority >= currentPriority) {
            portMap.set(key, node);
        }
    });

    const scopePortKeys = scopeEl
        ? new Set(
              Array.from(
                  scopeEl.querySelectorAll(
                      ".odf-port[data-trace-type][data-trace-id]",
                  ),
              ).map((node) =>
                  portKey(
                      node.getAttribute("data-trace-type"),
                      Number(node.getAttribute("data-trace-id")),
                  ),
              ),
          )
        : null;

    const drawConnections = siteConnections.filter((conn) => {
        const aKey = portKey(conn.a_type, conn.a_id);
        const bKey = portKey(conn.b_type, conn.b_id);
        if (scopePortKeys && !(scopePortKeys.has(aKey) || scopePortKeys.has(bKey))) {
            return false;
        }
        return portMap.has(aKey) && portMap.has(bKey);
    });

    if (!drawConnections.length) {
        if (svg) {
            svg.remove();
        }
        return;
    }

    if (!svg) {
        svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
        svg.id = svgId;
        svg.classList.add("port-wires");
        container.appendChild(svg);
    }

    const width = Math.max(
        container.scrollWidth || 0,
        container.clientWidth || 0,
        container.offsetWidth || 0,
    );
    const height = Math.max(
        container.scrollHeight || 0,
        container.clientHeight || 0,
        container.offsetHeight || 0,
    );
    svg.setAttribute("width", `${width}`);
    svg.setAttribute("height", `${height}`);
    svg.setAttribute("viewBox", `0 0 ${width} ${height}`);
    svg.style.width = `${width}px`;
    svg.style.height = `${height}px`;
    svg.innerHTML = "";

    const containerRect = container.getBoundingClientRect();
    const scrollLeft = container.scrollLeft || 0;
    const scrollTop = container.scrollTop || 0;

    const wired = drawConnections
        .map((conn) => {
            const aNode = portMap.get(portKey(conn.a_type, conn.a_id));
            const bNode = portMap.get(portKey(conn.b_type, conn.b_id));
            if (!aNode || !bNode) {
                return null;
            }
            if (shouldHideCabinetSpliceWire(conn, aNode, bNode, container)) {
                return null;
            }

            const aRect = aNode.getBoundingClientRect();
            const bRect = bNode.getBoundingClientRect();
            const ax =
                aRect.left -
                containerRect.left +
                aRect.width / 2 +
                scrollLeft;
            const ay =
                aRect.top -
                containerRect.top +
                aRect.height / 2 +
                scrollTop;
            const bx =
                bRect.left -
                containerRect.left +
                bRect.width / 2 +
                scrollLeft;
            const by =
                bRect.top -
                containerRect.top +
                bRect.height / 2 +
                scrollTop;

            const orderKey = Math.min(ay, by);
            const secondary = Math.min(ax, bx);
            return {
                conn,
                aNode,
                bNode,
                ax,
                ay,
                bx,
                by,
                orderKey,
                secondary,
            };
        })
        .filter(Boolean)
        .sort((a, b) => {
            if (a.orderKey !== b.orderKey) {
                return a.orderKey - b.orderKey;
            }
            return a.secondary - b.secondary;
        });

    wired.forEach((item, index) => {
        const { conn, aNode, bNode, ax, ay, bx, by } = item;
        const curveBase = Math.max(24, Math.min(100, Math.abs(bx - ax) / 2));
        const curve = curveBase + Math.min(30, index * 2);
        const laneOffset = (index % 5 - 2) * 6;
        const ayCurve = ay + laneOffset;
        const byCurve = by + laneOffset;
        const aKey = portKey(conn.a_type, conn.a_id);
        const bKey = portKey(conn.b_type, conn.b_id);

        const path = document.createElementNS(
            "http://www.w3.org/2000/svg",
            "path",
        );
        path.setAttribute(
            "d",
            `M ${ax} ${ay} C ${ax + curve} ${ayCurve}, ${bx - curve} ${byCurve}, ${bx} ${by}`,
        );
        path.setAttribute("class", "port-wire");
        path.dataset.aKey = aKey;
        path.dataset.bKey = bKey;
        path.style.stroke = resolveConnectionColor(conn);
        svg.appendChild(path);

        const labelA = shortPortLabel(
            aNode.getAttribute("data-trace-label"),
        );
        const labelB = shortPortLabel(
            bNode.getAttribute("data-trace-label"),
        );
        const text = document.createElementNS(
            "http://www.w3.org/2000/svg",
            "text",
        );
        text.setAttribute("class", "port-wire-label");
        text.setAttribute("x", `${(ax + bx) / 2}`);
        text.setAttribute("y", `${(ay + by) / 2 - 6}`);
        text.dataset.aKey = aKey;
        text.dataset.bKey = bKey;
        if (conn.note) {
            text.textContent = conn.note;
        } else if (labelA && labelB) {
            text.textContent = `${labelA} to ${labelB}`;
        } else {
            text.textContent = "Connected";
        }
        svg.appendChild(text);
    });

    const focusKey = container.dataset.wireFocus;
    if (focusKey) {
        setPortWireFocus(container, focusKey);
    }
}

function renderOdfView(odf) {
    const viewEl = document.getElementById("odf-view");
    if (!viewEl) return;
    if (!odf) {
        viewEl.innerHTML = "";
        return;
    }

    const trays = odf.trays || [];
    const trayCount = trays.length;
    const portCount = trays.reduce(
        (sum, tray) => sum + (tray.ports || []).length,
        0,
    );

    const metaLine = buildMetaLine([
        odf.rack ? `Rack ${odf.rack}` : null,
        odf.u_position ? `U ${odf.u_position}` : null,
        odf.location_note ? odf.location_note : null,
    ]);
    const notesLine = odf.notes ? `<div class="small">${escapeHtml(odf.notes)}</div>` : "";

    viewEl.innerHTML = `
      <h4 class="section-title">${escapeHtml(odf.name)}</h4>
      ${metaLine}
      ${notesLine}
      <div class="small">Panels: ${trayCount} | Ports: ${portCount}</div>
      <div class="small">Manage panels and ports in the cabinet page.</div>
    `;
}

function renderOltView(olt) {
    const viewEl = document.getElementById("olt-view");
    if (!viewEl) return;
    if (!olt) {
        viewEl.innerHTML = "";
        return;
    }

    const boards = olt.boards || [];
    const boardCount = boards.length;
    const portCount = boards.reduce(
        (sum, board) => sum + (board.ports || []).length,
        0,
    );

    const vendorModel = [olt.vendor, olt.model].filter(Boolean).join(" ");
    const metaLine = buildMetaLine([
        vendorModel || null,
        olt.mgmt_ip ? `IP ${olt.mgmt_ip}` : null,
        olt.rack ? `Rack ${olt.rack}` : null,
        olt.u_position ? `U ${olt.u_position}` : null,
        olt.status ? `Status ${olt.status}` : null,
    ]);
    const notesLine = olt.notes ? `<div class="small">${escapeHtml(olt.notes)}</div>` : "";

    viewEl.innerHTML = `
      <h4 class="section-title">${escapeHtml(olt.name)}</h4>
      ${metaLine}
      ${notesLine}
      <div class="small">Boards: ${boardCount} | Ports: ${portCount}</div>
      <div class="small">Manage boards and ports in the cabinet page.</div>
    `;
}

function getNumericInputValue(input, fallback) {
    const value = Number.parseInt(input?.value ?? "", 10);
    return Number.isFinite(value) ? value : fallback;
}

function getNextCustomNumber(listEl, fallback) {
    if (!listEl) {
        return fallback;
    }
    const values = Array.from(
        listEl.querySelectorAll(".form-list__num"),
    )
        .map((el) => Number.parseInt(el.value, 10))
        .filter((value) => Number.isFinite(value));
    return values.length ? Math.max(...values) + 1 : fallback;
}

function createCustomListRow(listEl, options = {}) {
    if (!listEl) {
        return;
    }
    const row = document.createElement("div");
    row.className = "form-list__row";

    const numberInput = document.createElement("input");
    numberInput.type = "number";
    numberInput.min = String(options.minNumber ?? 1);
    numberInput.max = String(options.maxNumber ?? 96);
    numberInput.value = String(options.number ?? "");
    numberInput.placeholder = options.numberPlaceholder || "Number";
    numberInput.className = "form-list__num";
    numberInput.setAttribute(
        "aria-label",
        options.numberLabel || "Number",
    );

    const portsInput = document.createElement("input");
    portsInput.type = "number";
    portsInput.min = String(options.minPorts ?? 0);
    portsInput.max = String(options.maxPorts ?? 96);
    portsInput.value = String(options.ports ?? "");
    portsInput.placeholder = options.portsPlaceholder || "Ports";
    portsInput.className = "form-list__ports";
    portsInput.setAttribute(
        "aria-label",
        options.portsLabel || "Ports",
    );

    const removeBtn = document.createElement("button");
    removeBtn.type = "button";
    removeBtn.className = "btn btn-inline btn-danger";
    removeBtn.textContent = "Remove";
    removeBtn.onclick = () => row.remove();

    row.append(numberInput, portsInput, removeBtn);
    listEl.appendChild(row);
}

function initCustomList(config) {
    const toggle = document.getElementById(config.toggleId);
    const wrap = document.getElementById(config.wrapId);
    const listEl = document.getElementById(config.listId);
    const addBtn = document.getElementById(config.addBtnId);
    const countInput = document.getElementById(config.countInputId);
    const portsInput = document.getElementById(config.portsInputId);
    if (!toggle || !wrap || !listEl || !addBtn) {
        return;
    }

    const addRow = () => {
        const nextNumber = getNextCustomNumber(listEl, 1);
        const defaultPorts = getNumericInputValue(
            portsInput,
            config.defaultPorts ?? 0,
        );
        createCustomListRow(listEl, {
            number: nextNumber,
            ports: defaultPorts,
            minNumber: config.minNumber ?? 1,
            maxNumber: config.maxNumber ?? 96,
            minPorts: config.minPorts ?? 0,
            maxPorts: config.maxPorts ?? 96,
            numberLabel: config.numberLabel || "Number",
            portsLabel: config.portsLabel || "Ports",
            numberPlaceholder: config.numberPlaceholder || "Number",
            portsPlaceholder: config.portsPlaceholder || "Ports",
        });
    };

    const setMode = () => {
        const open = !!toggle.checked;
        wrap.classList.toggle("is-open", open);
        if (countInput) {
            countInput.disabled = open;
        }
        if (portsInput) {
            portsInput.disabled = open;
        }
        if (open && listEl.children.length === 0) {
            addRow();
        }
    };

    addBtn.onclick = () => addRow();
    toggle.onchange = () => setMode();
    setMode();
}

async function collectCustomListEntries(listEl, options = {}) {
    if (!listEl) {
        return [];
    }
    const rows = Array.from(listEl.querySelectorAll(".form-list__row"));
    if (!rows.length) {
        await showAlert(`Add at least one ${options.label || "item"}.`, {
            title: "Missing entries",
            tone: "info",
        });
        return null;
    }

    const minNumber = options.minNumber ?? 1;
    const maxNumber = options.maxNumber ?? 96;
    const minPorts = options.minPorts ?? 0;
    const maxPorts = options.maxPorts ?? 96;
    const label = options.label || "Item";
    const numberLabel = options.numberLabel || `${label} number`;
    const portsLabel = options.portsLabel || `${label} ports`;
    const entries = [];
    const used = new Set();

    for (const row of rows) {
        const numberInput = row.querySelector(".form-list__num");
        const portsInput = row.querySelector(".form-list__ports");
        const number = Number.parseInt(numberInput?.value ?? "", 10);
        const ports = Number.parseInt(portsInput?.value ?? "", 10);
        if (!Number.isFinite(number) || number < minNumber || number > maxNumber) {
            await showAlert(
                `${numberLabel} must be between ${minNumber} and ${maxNumber}.`,
                { title: "Invalid number", tone: "danger" },
            );
            return null;
        }
        if (!Number.isFinite(ports) || ports < minPorts || ports > maxPorts) {
            await showAlert(
                `${portsLabel} must be between ${minPorts} and ${maxPorts}.`,
                { title: "Invalid ports", tone: "danger" },
            );
            return null;
        }
        if (used.has(number)) {
            await showAlert(`${numberLabel}s must be unique.`, {
                title: "Duplicate number",
                tone: "danger",
            });
            return null;
        }
        used.add(number);
        entries.push({ number, ports });
    }

    entries.sort((a, b) => a.number - b.number);
    return entries;
}

async function refreshSiteDetails(siteId) {
    const targetId = siteId || currentSite?.id;
    if (!targetId) {
        return;
    }
    await loadSiteDetails(targetId);
}

async function addOdfTray(odf, siteId, trayNo, portsCount) {
    if (!odf) {
        return;
    }
    await api(`/api/odfs/${odf.id}/trays`, "POST", {
        tray_no: trayNo,
        ports_count: portsCount,
    });
    await refreshSiteDetails(siteId);
}

async function editOdfTray(odf, trayId, siteId) {
    if (!odf) {
        return;
    }
    const trays = odf.trays || [];
    const tray = trays.find((item) => item.id === trayId);
    if (!tray) {
        return;
    }
    const ports = tray.ports || [];
    const values = await promptNumberPorts({
        eyebrow: "ODF Panel",
        title: "Edit Panel",
        formTitle: "Edit Panel",
        subtitle: odf.name || "ODF",
        chip: "Panel",
        numberLabel: "Panel number",
        portsLabel: "Ports",
        number: tray.tray_no,
        ports: ports.length,
        minNumber: 1,
        maxNumber: 96,
        minPorts: 0,
        maxPorts: 96,
        saveText: "Save Panel",
    });
    if (!values) {
        return;
    }
    const trayNo = values.number;
    const portsCount = values.ports;
    if (portsCount < ports.length) {
        const removePorts = ports.filter((port) => port.port_no > portsCount);
        const hasConnections = removePorts.some((port) =>
            connectedPortKeys.has(portKey("ODF_PORT", port.id)),
        );
        const message = hasConnections
            ? "This will remove connected ports and their cables. Continue?"
            : "Remove extra ports from this panel?";
        const confirmed = await confirmAction(message, {
            title: "Reduce ports",
            confirmText: hasConnections ? "Remove" : "Continue",
            tone: "danger",
        });
        if (!confirmed) {
            return;
        }
    }
    await api(`/api/odf-trays/${trayId}`, "PATCH", {
        tray_no: trayNo,
        ports_count: portsCount,
    });
    await refreshSiteDetails(siteId);
}

async function deleteOdfTray(odf, trayId, siteId) {
    if (!odf) {
        return;
    }
    const trays = odf.trays || [];
    const tray = trays.find((item) => item.id === trayId);
    if (!tray) {
        return;
    }
    const ports = tray.ports || [];
    const hasConnections = ports.some((port) =>
        connectedPortKeys.has(portKey("ODF_PORT", port.id)),
    );
    const message = hasConnections
        ? "Delete this panel and remove connected cables?"
        : "Delete this panel and its ports?";
    const confirmed = await confirmDanger(message, {
        confirmText: "Delete",
    });
    if (!confirmed) {
        return;
    }
    await api(`/api/odf-trays/${trayId}`, "DELETE");
    await refreshSiteDetails(siteId);
}

async function addOltBoard(olt, siteId, slotNumber, portsCount) {
    if (!olt) {
        return;
    }
    await api(`/api/olts/${olt.id}/boards`, "POST", {
        slot_number: slotNumber,
        ports_count: portsCount,
    });
    await refreshSiteDetails(siteId);
}

async function editOltBoard(olt, boardId, siteId) {
    if (!olt) {
        return;
    }
    const boards = olt.boards || [];
    const board = boards.find((item) => item.id === boardId);
    if (!board) {
        return;
    }
    const ports = board.ports || [];
    const values = await promptNumberPorts({
        eyebrow: "OLT Board",
        title: "Edit Board",
        formTitle: "Edit Board",
        subtitle: olt.name || "OLT",
        chip: "Board",
        numberLabel: "Slot number",
        portsLabel: "Ports",
        number: board.slot_number,
        ports: ports.length,
        minNumber: 1,
        maxNumber: 96,
        minPorts: 0,
        maxPorts: 96,
        saveText: "Save Board",
    });
    if (!values) {
        return;
    }
    const slotNumber = values.number;
    const portsCount = values.ports;
    if (portsCount < ports.length) {
        const removePorts = ports.filter(
            (port) => port.port_number > portsCount,
        );
        const hasConnections = removePorts.some((port) =>
            connectedPortKeys.has(portKey("OLT_PORT", port.id)),
        );
        const message = hasConnections
            ? "This will remove connected ports and their cables. Continue?"
            : "Remove extra ports from this board?";
        const confirmed = await confirmAction(message, {
            title: "Reduce ports",
            confirmText: hasConnections ? "Remove" : "Continue",
            tone: "danger",
        });
        if (!confirmed) {
            return;
        }
    }
    await api(`/api/olt-boards/${boardId}`, "PATCH", {
        slot_number: slotNumber,
        ports_count: portsCount,
    });
    await refreshSiteDetails(siteId);
}

async function deleteOltBoard(olt, boardId, siteId) {
    if (!olt) {
        return;
    }
    const boards = olt.boards || [];
    const board = boards.find((item) => item.id === boardId);
    if (!board) {
        return;
    }
    const ports = board.ports || [];
    const hasConnections = ports.some((port) =>
        connectedPortKeys.has(portKey("OLT_PORT", port.id)),
    );
    const message = hasConnections
        ? "Delete this board and remove connected cables?"
        : "Delete this board and its ports?";
    const confirmed = await confirmDanger(message, {
        confirmText: "Delete",
    });
    if (!confirmed) {
        return;
    }
    await api(`/api/olt-boards/${boardId}`, "DELETE");
    await refreshSiteDetails(siteId);
}

async function addOnuPort(onu, siteId) {
    if (!onu) {
        return;
    }
    await api(`/api/onus/${onu.id}/ports`, "POST", {});
    await refreshSiteDetails(siteId);
}

function bindCabinetPanelActions(container, site) {
    if (!container || !site) {
        return;
    }
    const odfs = site.odfs || [];
    const olts = site.olts || [];
    const onus = site.onus || [];
    const siteId = site.id;

    const trayAddButtons = container.querySelectorAll("[data-odf-tray-add]");
    trayAddButtons.forEach((btn) => {
        btn.onclick = async () => {
            const odfId = Number(btn.getAttribute("data-odf-tray-add"));
            const odf = odfs.find((item) => item.id === odfId);
            if (!odf) {
                return;
            }
            const trays = odf.trays || [];
            const trayNumbers = trays
                .map((tray) => Number(tray.tray_no))
                .filter((value) => Number.isFinite(value));
            const defaultTrayNo = trayNumbers.length
                ? Math.max(...trayNumbers) + 1
                : 1;
            const defaultPorts =
                trays[0]?.ports?.length !== undefined
                    ? trays[0].ports.length
                    : 12;
            const values = await promptNumberPorts({
                eyebrow: "ODF Panel",
                title: "Add Panel",
                formTitle: "Add Panel",
                subtitle: odf.name || "ODF",
                chip: "Panel",
                numberLabel: "Panel number",
                portsLabel: "Ports",
                number: defaultTrayNo,
                ports: defaultPorts,
                minNumber: 1,
                maxNumber: 96,
                minPorts: 0,
                maxPorts: 96,
                saveText: "Add Panel",
            });
            if (!values) {
                return;
            }
            await addOdfTray(odf, siteId, values.number, values.ports);
        };
    });

    const trayEditButtons = container.querySelectorAll(
        "[data-odf-tray-edit]",
    );
    trayEditButtons.forEach((btn) => {
        btn.onclick = async () => {
            const trayId = Number(btn.getAttribute("data-odf-tray-edit"));
            const odfId = Number(btn.getAttribute("data-odf-id"));
            const odf = odfs.find((item) => item.id === odfId);
            if (!odf) {
                return;
            }
            await editOdfTray(odf, trayId, siteId);
        };
    });

    const trayDeleteButtons = container.querySelectorAll(
        "[data-odf-tray-delete]",
    );
    trayDeleteButtons.forEach((btn) => {
        btn.onclick = async () => {
            const trayId = Number(btn.getAttribute("data-odf-tray-delete"));
            const odfId = Number(btn.getAttribute("data-odf-id"));
            const odf = odfs.find((item) => item.id === odfId);
            if (!odf) {
                return;
            }
            await deleteOdfTray(odf, trayId, siteId);
        };
    });

    const boardAddButtons = container.querySelectorAll("[data-olt-board-add]");
    boardAddButtons.forEach((btn) => {
        btn.onclick = async () => {
            const oltId = Number(btn.getAttribute("data-olt-board-add"));
            const olt = olts.find((item) => item.id === oltId);
            if (!olt) {
                return;
            }
            const boards = olt.boards || [];
            const slotNumbers = boards
                .map((board) => Number(board.slot_number))
                .filter((value) => Number.isFinite(value));
            const defaultSlot = slotNumbers.length
                ? Math.max(...slotNumbers) + 1
                : 1;
            const defaultPorts =
                boards[0]?.ports?.length !== undefined
                    ? boards[0].ports.length
                    : 16;
            const values = await promptNumberPorts({
                eyebrow: "OLT Board",
                title: "Add Board",
                formTitle: "Add Board",
                subtitle: olt.name || "OLT",
                chip: "Board",
                numberLabel: "Slot number",
                portsLabel: "Ports",
                number: defaultSlot,
                ports: defaultPorts,
                minNumber: 1,
                maxNumber: 96,
                minPorts: 0,
                maxPorts: 96,
                saveText: "Add Board",
            });
            if (!values) {
                return;
            }
            await addOltBoard(olt, siteId, values.number, values.ports);
        };
    });

    const boardEditButtons = container.querySelectorAll(
        "[data-olt-board-edit]",
    );
    boardEditButtons.forEach((btn) => {
        btn.onclick = async () => {
            const boardId = Number(btn.getAttribute("data-olt-board-edit"));
            const oltId = Number(btn.getAttribute("data-olt-id"));
            const olt = olts.find((item) => item.id === oltId);
            if (!olt) {
                return;
            }
            await editOltBoard(olt, boardId, siteId);
        };
    });

    const boardDeleteButtons = container.querySelectorAll(
        "[data-olt-board-delete]",
    );
    boardDeleteButtons.forEach((btn) => {
        btn.onclick = async () => {
            const boardId = Number(btn.getAttribute("data-olt-board-delete"));
            const oltId = Number(btn.getAttribute("data-olt-id"));
            const olt = olts.find((item) => item.id === oltId);
            if (!olt) {
                return;
            }
            await deleteOltBoard(olt, boardId, siteId);
        };
    });

    const onuPortAddButtons = container.querySelectorAll("[data-onu-port-add]");
    onuPortAddButtons.forEach((btn) => {
        btn.onclick = async () => {
            const onuId = Number(btn.getAttribute("data-onu-port-add"));
            const onu = onus.find((item) => item.id === onuId);
            if (!onu) {
                return;
            }
            await addOnuPort(onu, siteId);
        };
    });

}

function normalizeClosureFiberViewKey(viewKey) {
    const key = String(viewKey || "")
        .trim()
        .toLowerCase();
    if (key === "all") {
        return "all";
    }
    if (key === "split" || key === "splitted") {
        return "split";
    }
    if (key === "empty") {
        return "empty";
    }
    return "spliced";
}

function applyClosureFiberView(viewsPanel, viewKey) {
    if (!viewsPanel) {
        return;
    }
    const normalizedView = normalizeClosureFiberViewKey(viewKey);
    viewsPanel.dataset.activeView = normalizedView;
    setCabinetClosureFiberView(normalizedView);

    viewsPanel
        .querySelectorAll("[data-closure-fiber-view-tab]")
        .forEach((tabBtn) => {
            const key = normalizeClosureFiberViewKey(
                tabBtn.getAttribute("data-closure-fiber-view-tab") || "",
            );
            const active = key === normalizedView;
            tabBtn.classList.toggle("is-active", active);
            tabBtn.setAttribute("aria-selected", active ? "true" : "false");
        });

    let visibleRows = 0;
    viewsPanel.querySelectorAll("[data-closure-fiber-row]").forEach((row) => {
        const rawViews = String(row.getAttribute("data-views") || "");
        const rowViews = rawViews
            .split(",")
            .map((item) => item.trim().toLowerCase())
            .filter(Boolean);
        const visible =
            normalizedView === "all" || rowViews.includes(normalizedView);
        row.hidden = !visible;
        if (visible) {
            visibleRows += 1;
        }
    });

    viewsPanel
        .querySelectorAll("[data-closure-fiber-empty-state]")
        .forEach((emptyState) => {
            const stateView = String(
                emptyState.getAttribute("data-view") || "",
            ).trim().toLowerCase();
            emptyState.hidden = stateView !== normalizedView || visibleRows > 0;
        });
}

function bindCabinetCollapseActions(container) {
    if (!container) {
        return;
    }
    // Re-apply active tab visibility after every cabinet re-render.
    container.querySelectorAll("[data-closure-fiber-views]").forEach((panel) => {
        applyClosureFiberView(
            panel,
            panel.dataset.activeView || getCabinetClosureFiberView(),
        );
    });
    if (container.dataset.cabinetCollapseBound) {
        return;
    }
    container.dataset.cabinetCollapseBound = "true";
    container.addEventListener("click", (event) => {
        const pinBtn = event.target.closest("[data-cabinet-pin]");
        if (pinBtn) {
            event.preventDefault();
            event.stopPropagation();
            toggleCabinetPinState(container, pinBtn);
            return;
        }
        const sectionBtn = event.target.closest("[data-cabinet-section-toggle]");
        if (sectionBtn) {
            event.preventDefault();
            event.stopPropagation();
            const section = sectionBtn.closest(".cabinet-section");
            if (!section) {
                return;
            }
            section.classList.toggle("is-collapsed");
            const expanded = !section.classList.contains("is-collapsed");
            sectionBtn.setAttribute(
                "aria-expanded",
                expanded ? "true" : "false",
            );
            schedulePortWireRender();
            persistCabinetCollapseState(container);
            return;
        }
        const fiberViewBtn = event.target.closest("[data-closure-fiber-view-tab]");
        if (fiberViewBtn) {
            event.preventDefault();
            event.stopPropagation();
            const panel = fiberViewBtn.closest("[data-closure-fiber-views]");
            if (!panel) {
                return;
            }
            const nextView = fiberViewBtn.getAttribute(
                "data-closure-fiber-view-tab",
            );
            applyClosureFiberView(panel, nextView);
            schedulePortWireRender();
            return;
        }
        const cardBtn = event.target.closest(
            "[data-cabinet-card-toggle], [data-cable-toggle]",
        );
        if (cardBtn) {
            event.preventDefault();
            event.stopPropagation();
            const card = cardBtn.closest(".cabinet-card");
            if (!card) {
                return;
            }
            card.classList.toggle("is-collapsed");
            const expanded = !card.classList.contains("is-collapsed");
            cardBtn.setAttribute("aria-expanded", expanded ? "true" : "false");
            schedulePortWireRender();
            persistCabinetCollapseState(container);
            return;
        }
        const tubeBtn = event.target.closest("[data-tube-toggle]");
        if (tubeBtn) {
            event.preventDefault();
            event.stopPropagation();
            const group = tubeBtn.closest(".cabinet-fiber-group");
            if (!group) {
                return;
            }
            group.classList.toggle("is-collapsed");
            const expanded = !group.classList.contains("is-collapsed");
            tubeBtn.setAttribute("aria-expanded", expanded ? "true" : "false");
            schedulePortWireRender();
            persistCabinetCollapseState(container);
            return;
        }
        const panelBtn = event.target.closest("[data-panel-toggle]");
        if (panelBtn) {
            event.preventDefault();
            event.stopPropagation();
            const panel = panelBtn.closest(".odf-tray");
            if (!panel) {
                return;
            }
            panel.classList.toggle("is-collapsed");
            const expanded = !panel.classList.contains("is-collapsed");
            panelBtn.setAttribute("aria-expanded", expanded ? "true" : "false");
            schedulePortWireRender();
            persistCabinetCollapseState(container);
            return;
        }
        const assignmentsBtn = event.target.closest(
            "[data-splitter-customers-toggle]",
        );
        if (assignmentsBtn) {
            event.preventDefault();
            event.stopPropagation();
            const panel = assignmentsBtn.closest(".splitter-customers");
            if (!panel) {
                return;
            }
            panel.classList.toggle("is-collapsed");
            const expanded = !panel.classList.contains("is-collapsed");
            assignmentsBtn.setAttribute(
                "aria-expanded",
                expanded ? "true" : "false",
            );
            schedulePortWireRender();
            persistCabinetCollapseState(container);
        }
    });
}

async function loadClosureFiberOptions(closureId, selectEl) {
    if (!selectEl || !closureId) {
        return;
    }
    selectEl.innerHTML = '<option value="">Loading...</option>';
    try {
        const data = await api(`/api/closures/${closureId}/fiber-options`);
        const fibers = data.fibers || [];
        applyFiberLocalNumberMap(fibers, cabinetFiberLocalMap);
        ensureLocalFiberNumbers(fibers);
        if (!fibers.length) {
            selectEl.innerHTML = '<option value="">No available fibers</option>';
            return;
        }
        selectEl.innerHTML = fibers
            .map((fiber) => {
                const label = formatFiberLabel(fiber);
                return `<option value="${fiber.id}">${escapeHtml(label)}</option>`;
            })
            .join("");
    } catch (err) {
        console.error(err);
        selectEl.innerHTML = '<option value="">Failed to load fibers</option>';
    }
}

async function detachFiberFromClosure(closureId, fiberId) {
    const safeClosureId = Number(closureId);
    const safeFiberId = Number(fiberId);
    if (!Number.isFinite(safeClosureId) || !Number.isFinite(safeFiberId)) {
        return false;
    }
    try {
        await api(`/api/closures/${safeClosureId}/fibers/${safeFiberId}`, "DELETE");
    } catch (err) {
        console.error(err);
        await showAlert("Failed to return this fiber to the cable route.", {
            title: "Return failed",
            tone: "danger",
            confirmText: "OK",
        });
        return false;
    }
    invalidateTowerIncomingFibersCache();
    return true;
}

function normalizeTubeNo(value) {
    const parsed = Number(value);
    if (Number.isFinite(parsed) && parsed > 0) {
        return String(parsed);
    }
    return String(value ?? "").trim();
}

function getTubeSpliceContextFromNode(node) {
    const group = node?.closest?.("[data-tube-splice-target]");
    if (!group) {
        return null;
    }
    const cableId = Number(group.getAttribute("data-cable-id"));
    const rawTubeNo = group.getAttribute("data-cabinet-tube-no");
    const tubeNo = normalizeTubeNo(rawTubeNo);
    if (!Number.isFinite(cableId) || cableId <= 0 || !tubeNo) {
        return null;
    }
    const cable = getCabinetCables().find(
        (item) => Number(item?.id) === cableId,
    );
    if (!cable) {
        return null;
    }
    const fibers = ensureLocalFiberNumbers(
        (cable.fibers || [])
            .filter((fiber) => normalizeTubeNo(fiber?.tube_no ?? fiber?.tubeNo) === tubeNo)
            .map((fiber) => ({
                ...fiber,
                cable_id: cableId,
                cable_name: cable.name || formatCableFallbackName(cableId),
            })),
    )
        .slice()
        .sort((a, b) => getFiberDisplayNumber(a) - getFiberDisplayNumber(b));
    const tubeToken = getTubeTokenData(tubeNo);
    return {
        group,
        cableId,
        tubeNo,
        tubeLabel: tubeToken?.text || `Tube ${tubeNo}`,
        cableName: cable.name || formatCableFallbackName(cableId),
        fibers,
    };
}

function setTubeSpliceDropTarget(group) {
    if (tubeSpliceDropTarget && tubeSpliceDropTarget !== group) {
        tubeSpliceDropTarget.classList.remove("is-tube-splice-drop");
    }
    tubeSpliceDropTarget = group || null;
    if (tubeSpliceDropTarget) {
        tubeSpliceDropTarget.classList.add("is-tube-splice-drop");
    }
}

function clearTubeSpliceDragState() {
    if (tubeSpliceDrag?.group) {
        tubeSpliceDrag.group.classList.remove("is-tube-splice-source");
    }
    setTubeSpliceDropTarget(null);
    tubeSpliceDrag = null;
}

function buildTubeSplicePairs(source, target) {
    if (!source || !target) {
        return { ok: false, reason: "Select two tubes first.", pairs: [] };
    }
    if (source.group === target.group) {
        return { ok: false, reason: "Select a different tube.", pairs: [] };
    }
    if (!source.fibers.length || !target.fibers.length) {
        return { ok: false, reason: "Both tubes must contain cores.", pairs: [] };
    }
    if (source.fibers.length !== target.fibers.length) {
        return {
            ok: false,
            reason: "Tube splice requires identical tube capacity (same core count).",
            pairs: [],
        };
    }

    const sourceSpliced = source.fibers.find((fiber) =>
        hasFiberSpliceConnection(Number(fiber?.id)),
    );
    if (sourceSpliced) {
        return {
            ok: false,
            reason: `Source tube has an already spliced core (${formatFiberLabel(sourceSpliced)}).`,
            pairs: [],
        };
    }
    const targetSpliced = target.fibers.find((fiber) =>
        hasFiberSpliceConnection(Number(fiber?.id)),
    );
    if (targetSpliced) {
        return {
            ok: false,
            reason: `Target tube has an already spliced core (${formatFiberLabel(targetSpliced)}).`,
            pairs: [],
        };
    }

    const pairs = [];
    for (let index = 0; index < source.fibers.length; index += 1) {
        const sourceFiber = source.fibers[index];
        const targetFiber = target.fibers[index];
        const sourceColor = String(getCoreTokenData(sourceFiber)?.colorValue || "")
            .trim()
            .toLowerCase();
        const targetColor = String(getCoreTokenData(targetFiber)?.colorValue || "")
            .trim()
            .toLowerCase();
        if (!sourceColor || sourceColor !== targetColor) {
            return {
                ok: false,
                reason:
                    "Tube splice requires identical core order and colors (blue->blue, orange->orange, etc.).",
                pairs: [],
            };
        }
        const sourceId = Number(sourceFiber?.id);
        const targetId = Number(targetFiber?.id);
        if (!Number.isFinite(sourceId) || !Number.isFinite(targetId) || sourceId <= 0 || targetId <= 0) {
            return { ok: false, reason: "Invalid core mapping in selected tube.", pairs: [] };
        }
        if (sourceId === targetId) {
            return {
                ok: false,
                reason: "Cannot splice a core to itself.",
                pairs: [],
            };
        }
        const existingDirect = getFiberConnections(sourceId).some(
            (conn) =>
                String(conn?.otherType || "").toUpperCase() === "FIBER" &&
                Number(conn?.otherId) === targetId,
        );
        if (existingDirect) {
            return {
                ok: false,
                reason: "These tube cores are already spliced.",
                pairs: [],
            };
        }
        if (
            !canAcceptConnection("FIBER", sourceId, "FIBER") ||
            !canAcceptConnection("FIBER", targetId, "FIBER")
        ) {
            return {
                ok: false,
                reason: "One of the tube cores cannot accept additional splice links.",
                pairs: [],
            };
        }
        pairs.push({ source: sourceFiber, target: targetFiber });
    }

    return { ok: true, reason: "", pairs };
}

function handleTubeSpliceDragStart(event, handle) {
    if (!handle?.matches?.(".tube-splice-drag-handle")) {
        const blocked = event.target?.closest?.(
            "button, input, select, textarea, a, .btn, [data-cabinet-pin], [data-tube-toggle], [data-panel-toggle]",
        );
        if (blocked) {
            event.preventDefault();
            return;
        }
    }
    const source = getTubeSpliceContextFromNode(handle);
    if (!source || !source.fibers.length) {
        event.preventDefault();
        return;
    }
    event.stopPropagation();
    tubeSpliceDrag = source;
    source.group.classList.add("is-tube-splice-source");
    setTubeSpliceDropTarget(null);
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = "link";
        event.dataTransfer.setData(
            "text/plain",
            `tube-splice:${source.cableId}:${source.tubeNo}`,
        );
    }
}

function handleTubeSpliceDragOver(event, targetNode) {
    if (!tubeSpliceDrag) {
        return;
    }
    const target = getTubeSpliceContextFromNode(targetNode);
    if (!target) {
        return;
    }
    const report = buildTubeSplicePairs(tubeSpliceDrag, target);
    if (!report.ok) {
        return;
    }
    event.preventDefault();
    event.stopPropagation();
    if (event.dataTransfer) {
        event.dataTransfer.dropEffect = "link";
    }
    setTubeSpliceDropTarget(target.group);
}

function handleTubeSpliceDragLeave(event, targetNode) {
    const related = event?.relatedTarget;
    if (related && targetNode?.contains?.(related)) {
        return;
    }
    if (tubeSpliceDropTarget === targetNode) {
        setTubeSpliceDropTarget(null);
    }
}

async function handleTubeSpliceDrop(event, targetNode) {
    if (!tubeSpliceDrag) {
        return;
    }
    event.preventDefault();
    event.stopPropagation();
    const source = tubeSpliceDrag;
    const target = getTubeSpliceContextFromNode(targetNode);
    clearTubeSpliceDragState();
    if (!target) {
        return;
    }
    const report = buildTubeSplicePairs(source, target);
    if (!report.ok) {
        await showAlert(report.reason, {
            title: "Tube splice blocked",
            tone: "danger",
            confirmText: "OK",
        });
        return;
    }

    const pairCount = report.pairs.length;
    const confirmed = await confirmDanger(
        `Splice all ${pairCount} core(s) from ${source.cableName} ${source.tubeLabel} to ${target.cableName} ${target.tubeLabel}?`,
        {
            title: "Tube splice",
            confirmText: "Splice all cores",
        },
    );
    if (!confirmed) {
        return;
    }

    const note = `Tube splice: ${source.cableName} ${source.tubeLabel} -> ${target.cableName} ${target.tubeLabel}`;
    const addedConnections = [];
    let failedCount = 0;
    for (const pair of report.pairs) {
        const sourceId = Number(pair?.source?.id);
        const targetId = Number(pair?.target?.id);
        if (!Number.isFinite(sourceId) || !Number.isFinite(targetId)) {
            failedCount += 1;
            continue;
        }
        const linkColor = resolveSwatchColor(
            getCoreTokenData(pair.source)?.colorValue || DEFAULT_CONN_COLOR,
        );
        try {
            const created = await connectEndpoints(
                { type: "FIBER", id: sourceId },
                { type: "FIBER", id: targetId },
                note,
                linkColor || DEFAULT_CONN_COLOR,
                { silent: true },
            );
            if (created?.id) {
                addedConnections.push({
                    id: created.id,
                    a_type: "FIBER",
                    a_id: sourceId,
                    b_type: "FIBER",
                    b_id: targetId,
                    note,
                    color: linkColor || DEFAULT_CONN_COLOR,
                });
            } else {
                failedCount += 1;
            }
        } catch (err) {
            console.error(err);
            failedCount += 1;
        }
    }

    if (addedConnections.length) {
        const nextConnections = [...(siteConnections || []), ...addedConnections];
        if (currentSite) {
            currentSite.connections = nextConnections;
        }
        setSiteConnections(nextConnections);
        updatePortDragState();
        schedulePortWireRender();
    }

    const successCount = addedConnections.length;
    const tone = failedCount > 0 ? "info" : "info";
    await showAlert(
        failedCount > 0
            ? `Spliced ${successCount} core(s). ${failedCount} core(s) failed.`
            : `Spliced ${successCount} core(s) successfully.`,
        {
            title: "Tube splice complete",
            tone,
            confirmText: "OK",
        },
    );
}

function bindCabinetTubeSpliceDnD(container) {
    if (!container) {
        return;
    }
    const handles = container.querySelectorAll("[data-tube-splice-drag]");
    handles.forEach((handle) => {
        handle.addEventListener("dragstart", (event) =>
            handleTubeSpliceDragStart(event, handle),
        );
        handle.addEventListener("dragend", () => clearTubeSpliceDragState());
    });

    const targets = container.querySelectorAll("[data-tube-splice-target]");
    targets.forEach((target) => {
        target.addEventListener("dragover", (event) =>
            handleTubeSpliceDragOver(event, target),
        );
        target.addEventListener("dragleave", (event) =>
            handleTubeSpliceDragLeave(event, target),
        );
        target.addEventListener("drop", (event) => {
            void handleTubeSpliceDrop(event, target);
        });
    });
}

function bindCabinetClosureActions(container, context) {
    if (!container || !context?.type || !context?.id) {
        return;
    }

    const reload = () => {
        if (context.type === "tower") {
            return loadTowerCabinet(context.id);
        }
        if (context.type === "building") {
            return loadBuildingCabinet(context.id);
        }
        return loadManholeCabinet(context.id);
    };
    const closureLabel = context.type === "manhole" ? "closure" : "box";

    const fiberAddButtons = container.querySelectorAll(
        "[data-closure-fiber-add]",
    );
    fiberAddButtons.forEach((btn) => {
        btn.onclick = () => {
            const closureId = Number(
                btn.getAttribute("data-closure-fiber-add"),
            );
            const closures =
                context.type === "tower"
                    ? currentTower?.closures || []
                    : context.type === "building"
                      ? currentBuilding?.closures || []
                      : currentManhole?.closures || [];
            const closure = closures.find((item) => item.id === closureId);
            if (!closure) {
                return;
            }
            const fibers = closure.fibers || [];
            ensureLocalFiberNumbers(fibers);
            const detachOptions = fibers.length
                ? fibers
                      .map((fiber) => {
                          const label = formatFiberLabel(fiber);
                          return `<option value="${fiber.id}">${escapeHtml(label)}</option>`;
                      })
                      .join("")
                : '<option value="">No fibers assigned</option>';
            const fallbackName =
                context.type === "manhole" ? "Closure" : "Box";
            const closureName = formatClosureLabel(closure);

            openFormModal({
                eyebrow: "Manage Fibers",
                title: "Manage Fibers",
                content: renderClosureFiberFormMarkup(
                    closureName,
                    detachOptions,
                ),
            });

            const attachSelect =
                document.getElementById("form-modal-attach");
            const detachSelect =
                document.getElementById("form-modal-detach");
            const attachBtn =
                document.getElementById("form-modal-attach-save");
            const detachBtn =
                document.getElementById("form-modal-detach-save");
            const closeBtn =
                document.getElementById("form-modal-cancel");

            loadClosureFiberOptions(closureId, attachSelect);

            if (attachBtn) {
                attachBtn.onclick = async () => {
                    const fiberId = Number(attachSelect?.value || "");
                    if (!fiberId) {
                        await showAlert("Select a fiber to attach.", {
                            title: "Missing fiber",
                            tone: "info",
                        });
                        return;
                    }
                    await api(`/api/closures/${closureId}/fibers`, "POST", {
                        fiber_id: fiberId,
                    });
                    await reload();
                    closeFormModal({ skipOnClose: true });
                };
            }

            if (detachBtn) {
                detachBtn.onclick = async () => {
                    const fiberId = Number(detachSelect?.value || "");
                    if (!fiberId) {
                        await showAlert("Select a fiber to return.", {
                            title: "Missing fiber",
                            tone: "info",
                        });
                        return;
                    }
                    const detached = await detachFiberFromClosure(
                        closureId,
                        fiberId,
                    );
                    if (!detached) {
                        return;
                    }
                    await reload();
                    closeFormModal({ skipOnClose: true });
                    await showAlert("Fiber returned to the cable route.", {
                        title: "Fiber returned",
                        tone: "info",
                        confirmText: "OK",
                    });
                };
            }

            if (closeBtn) {
                closeBtn.onclick = () => closeFormModal();
            }
        };
    });

    const spliceViewButtons = container.querySelectorAll(
        "[data-closure-splice-view]",
    );
    spliceViewButtons.forEach((btn) => {
        btn.onclick = () => {
            const closureId = Number(
                btn.getAttribute("data-closure-splice-view"),
            );
            openCabinetSpliceView(closureId, context.type);
        };
    });

    const splitterAddButtons = container.querySelectorAll(
        "[data-closure-splitter-add]",
    );
    splitterAddButtons.forEach((btn) => {
        btn.onclick = async () => {
            if (btn.dataset.busy === "true") {
                return;
            }
            const closureId = Number(
                btn.getAttribute("data-closure-splitter-add"),
            );
            const ratio = btn.getAttribute("data-ratio");
            if (!closureId || !ratio) {
                return;
            }
            const originalText = btn.textContent;
            btn.dataset.busy = "true";
            btn.disabled = true;
            btn.textContent = "Adding...";
            const menu = btn.closest("details.cabinet-more");
            if (menu) {
                menu.removeAttribute("open");
            }
            try {
                await api(`/api/closures/${closureId}/splitters`, "POST", {
                    ratio,
                    in_port_label: "IN",
                });
                await reload();
            } finally {
                btn.dataset.busy = "false";
                btn.disabled = false;
                btn.textContent = originalText;
            }
        };
    });

    const splitterDeleteButtons = container.querySelectorAll(
        "[data-splitter-delete]",
    );
    splitterDeleteButtons.forEach((btn) => {
        btn.onclick = async () => {
            const splitterId = Number(
                btn.getAttribute("data-splitter-delete"),
            );
            if (!Number.isFinite(splitterId) || splitterId < 1) {
                return;
            }
            const confirmed = await confirmDanger(
                "Delete this splitter and its ports?",
            );
            if (!confirmed) {
                return;
            }
            await api(`/api/splitters/${splitterId}`, "DELETE");
            await reload();
        };
    });

    const closureDeleteButtons = container.querySelectorAll(
        "[data-closure-delete]",
    );
    closureDeleteButtons.forEach((btn) => {
        btn.onclick = async () => {
            const closureId = Number(btn.getAttribute("data-closure-delete"));
            if (!closureId) {
                return;
            }
            const confirmed = await confirmDanger(
                `Delete this ${closureLabel}? This will disconnect all splices/splitters inside it and remove splitters in this ${closureLabel}.`,
                {
                    title: `Delete ${closureLabel}`,
                    confirmText: `Delete ${closureLabel}`,
                },
            );
            if (!confirmed) {
                return;
            }
            await api(`/api/closures/${closureId}`, "DELETE");
            await reload();
        };
    });

    if (!container.dataset.splitterRouteBound) {
        container.dataset.splitterRouteBound = "true";
        container.addEventListener("click", (event) => {
            if (event.splitterRouteHandled) {
                return;
            }
            const btn = event.target?.closest?.("[data-splitter-route]");
            if (!btn || !container.contains(btn)) {
                return;
            }
            event.splitterRouteHandled = true;
            event.preventDefault();
            const splitterId = Number(btn.getAttribute("data-splitter-route"));
            const closureId = Number(btn.getAttribute("data-closure-id"));
            if (!splitterId || !closureId) {
                return;
            }
            splitterRouting.openSplitterOutputRouting(closureId, splitterId);
        });
    }

    const splitterRouteButtons = container.querySelectorAll(
        "[data-splitter-route]",
    );
    splitterRouteButtons.forEach((btn) => {
        if (btn.dataset.splitterRouteClickBound) {
            return;
        }
        btn.dataset.splitterRouteClickBound = "true";
        btn.addEventListener("click", (event) => {
            event.splitterRouteHandled = true;
            event.preventDefault();
            const splitterId = Number(
                btn.getAttribute("data-splitter-route"),
            );
            const closureId = Number(btn.getAttribute("data-closure-id"));
            if (!splitterId || !closureId) {
                return;
            }
            void splitterRouting
                .openSplitterOutputRouting(closureId, splitterId)
                .catch((err) => {
                    console.error(err);
                    showAlert("Failed to start output routing.", {
                        title: "Routing error",
                        tone: "danger",
                        confirmText: "OK",
                    });
                });
        });
    });

}

function buildBoxToBoxCableRoute(context, sourceClosureId, targetClosureId) {
    const contextType = String(context?.type || "").trim().toLowerCase();
    const contextId = Number(context?.id);
    if (!contextType || !Number.isFinite(contextId) || contextId <= 0) {
        return null;
    }
    const base = getAssetCoordinates(contextType, contextId);
    if (!Array.isArray(base) || base.length < 2) {
        return null;
    }
    const baseLng = Number(base[0]);
    const baseLat = Number(base[1]);
    if (!Number.isFinite(baseLng) || !Number.isFinite(baseLat)) {
        return null;
    }

    const makePoint = (closureId, salt) => {
        const id = Number(closureId) || 0;
        const seed = id * 73 + salt * 17;
        const angle = ((seed % 360) * Math.PI) / 180;
        const radius = 0.00005 + ((seed % 5) * 0.000006);
        return [
            baseLng + Math.cos(angle) * radius,
            baseLat + Math.sin(angle) * radius,
        ];
    };

    const start = makePoint(sourceClosureId, 1);
    let end = makePoint(targetClosureId, 2);
    if (Math.hypot(start[0] - end[0], start[1] - end[1]) < 0.000001) {
        end = [baseLng + 0.00008, baseLat - 0.00004];
    }
    return [start, end];
}

function isBoxToBoxCableWithinContext(cable, contextType, contextId) {
    const normalizedType = String(contextType || "").trim().toUpperCase();
    const normalizedId = Number(contextId);
    if (!normalizedType || !Number.isFinite(normalizedId) || normalizedId <= 0) {
        return false;
    }
    const aType = String(cable?.a_type || "").trim().toUpperCase();
    const bType = String(cable?.b_type || "").trim().toUpperCase();
    const aId = Number(cable?.a_id);
    const bId = Number(cable?.b_id);
    return (
        aType === normalizedType &&
        bType === normalizedType &&
        Number.isFinite(aId) &&
        Number.isFinite(bId) &&
        aId === normalizedId &&
        bId === normalizedId
    );
}

function buildPeeledFiberSplicePairs(sourceFibers, destFibers) {
    const sortedSource = sortFibersForTransition(
        ensureLocalFiberNumbers(sourceFibers || []),
    );
    const sortedDest = sortFibersForTransition(
        ensureLocalFiberNumbers(destFibers || []),
    );
    if (!sortedSource.length || !sortedDest.length) {
        return { pairs: [], unpairedCount: sortedSource.length };
    }

    const destBySlot = new Map();
    sortedDest.forEach((fiber) => {
        const tubeNo = getFiberTubeNo(fiber);
        const coreNo = getFiberTubeLocalCoreNo(fiber);
        if (!tubeNo || !coreNo) {
            return;
        }
        const slotKey = `${tubeNo}:${coreNo}`;
        if (!destBySlot.has(slotKey)) {
            destBySlot.set(slotKey, []);
        }
        destBySlot.get(slotKey).push(fiber);
    });

    const pairs = [];
    let unpairedCount = 0;
    sortedSource.forEach((sourceFiber) => {
        const tubeNo = getFiberTubeNo(sourceFiber);
        const coreNo = getFiberTubeLocalCoreNo(sourceFiber);
        if (!tubeNo || !coreNo) {
            unpairedCount += 1;
            return;
        }
        const slotKey = `${tubeNo}:${coreNo}`;
        const bucket = destBySlot.get(slotKey);
        if (!bucket?.length) {
            unpairedCount += 1;
            return;
        }
        const destFiber = bucket.shift();
        if (!destFiber) {
            unpairedCount += 1;
            return;
        }
        pairs.push({ source: sourceFiber, dest: destFiber });
    });

    return { pairs, unpairedCount };
}

async function autoSplicePeeledCableFibers(
    sourceCableId,
    newCableId,
    options = {},
) {
    const sourceId = Number(sourceCableId);
    const createdId = Number(newCableId);
    const result = {
        requestedCount: 0,
        connectedCount: 0,
        failedCount: 0,
        skippedBusyCount: 0,
        skippedExistingCount: 0,
        unpairedCount: 0,
    };
    if (
        !Number.isFinite(sourceId) ||
        sourceId <= 0 ||
        !Number.isFinite(createdId) ||
        createdId <= 0 ||
        sourceId === createdId
    ) {
        return result;
    }

    let sourceCable = null;
    let createdCable = null;
    try {
        [sourceCable, createdCable] = await Promise.all([
            api(`/api/cables/${sourceId}`, "GET", null, { silent: true }),
            api(`/api/cables/${createdId}`, "GET", null, { silent: true }),
        ]);
    } catch (err) {
        console.error(err);
        return result;
    }

    const sourceName =
        String(sourceCable?.name || options.sourceCableName || "").trim() ||
        formatCableFallbackName(sourceId);
    const createdName =
        String(createdCable?.name || options.newCableName || "").trim() ||
        formatCableFallbackName(createdId);
    const sourceFibers = ensureLocalFiberNumbers(sourceCable?.fibers || []).map(
        (fiber) => ({
            ...fiber,
            cable_id: sourceId,
            cable_name: sourceName,
        }),
    );
    const destFibers = ensureLocalFiberNumbers(createdCable?.fibers || []).map(
        (fiber) => ({
            ...fiber,
            cable_id: createdId,
            cable_name: createdName,
        }),
    );
    const { pairs, unpairedCount } = buildPeeledFiberSplicePairs(
        sourceFibers,
        destFibers,
    );
    result.unpairedCount = unpairedCount;
    result.requestedCount = pairs.length;
    if (!pairs.length) {
        return result;
    }

    const readyPairs = [];
    pairs.forEach((pair) => {
        const sourceFiberId = Number(pair?.source?.id);
        const destFiberId = Number(pair?.dest?.id);
        if (
            !Number.isFinite(sourceFiberId) ||
            sourceFiberId <= 0 ||
            !Number.isFinite(destFiberId) ||
            destFiberId <= 0 ||
            sourceFiberId === destFiberId
        ) {
            result.failedCount += 1;
            return;
        }
        const alreadyConnected = getFiberConnections(sourceFiberId).some(
            (conn) =>
                String(conn?.otherType || "").toUpperCase() === "FIBER" &&
                Number(conn?.otherId) === destFiberId,
        );
        if (alreadyConnected) {
            result.skippedExistingCount += 1;
            return;
        }
        if (
            !canAcceptConnection("FIBER", sourceFiberId, "FIBER") ||
            !canAcceptConnection("FIBER", destFiberId, "FIBER")
        ) {
            result.skippedBusyCount += 1;
            return;
        }
        readyPairs.push(pair);
    });
    if (!readyPairs.length) {
        return result;
    }

    const spliceNote = `Peeled splice: ${sourceName} -> ${createdName}`;
    const runWithConcurrency = async (items, limit, worker) => {
        const queue = Array.isArray(items) ? items : [];
        if (!queue.length || typeof worker !== "function") {
            return;
        }
        const cap = Math.max(1, Math.min(16, Number(limit) || 1));
        let cursor = 0;
        const workers = Array.from(
            { length: Math.min(cap, queue.length) },
            async () => {
                while (true) {
                    const index = cursor;
                    cursor += 1;
                    if (index >= queue.length) {
                        return;
                    }
                    await worker(queue[index], index);
                }
            },
        );
        await Promise.all(workers);
    };

    await runWithConcurrency(readyPairs, 6, async (pair) => {
        const sourceFiberId = Number(pair?.source?.id);
        const destFiberId = Number(pair?.dest?.id);
        const connectionColor = resolveSwatchColor(
            pair?.source?.color ||
                getCoreTokenData(pair?.source)?.colorValue ||
                DEFAULT_CONN_COLOR,
        );
        try {
            await connectEndpoints(
                { type: "FIBER", id: sourceFiberId },
                { type: "FIBER", id: destFiberId },
                spliceNote,
                connectionColor || DEFAULT_CONN_COLOR,
                { silent: true },
            );
            result.connectedCount += 1;
        } catch (err) {
            console.error(err);
            result.failedCount += 1;
        }
    });

    return result;
}

function parseCabinetLayerPlacementFromGroup(baseSortGroup, group) {
    const normalized = String(group || "").trim();
    if (!normalized || !baseSortGroup) {
        return null;
    }
    const framePrefix = `${baseSortGroup}-frame-`;
    if (normalized.startsWith(framePrefix)) {
        const tail = normalized.slice(framePrefix.length);
        const parts = tail.split("-");
        const frameIndex = Number(parts[0]);
        if (!Number.isFinite(frameIndex) || frameIndex < 1) {
            return null;
        }
        let columnIndex = 1;
        const colTokenIndex = parts.findIndex((part) => part === "col");
        if (colTokenIndex >= 0 && parts[colTokenIndex + 1] !== undefined) {
            const parsedCol = Number(parts[colTokenIndex + 1]);
            if (Number.isFinite(parsedCol) && parsedCol > 0) {
                columnIndex = parsedCol;
            }
        }
        return { frameIndex, columnIndex };
    }
    const legacyColPrefix = `${baseSortGroup}-col-`;
    if (normalized.startsWith(legacyColPrefix)) {
        const parsedCol = Number(normalized.slice(legacyColPrefix.length));
        return {
            frameIndex: 1,
            columnIndex:
                Number.isFinite(parsedCol) && parsedCol > 0 ? parsedCol : 1,
        };
    }
    if (normalized === baseSortGroup) {
        return { frameIndex: 1, columnIndex: 1 };
    }
    return null;
}

function resolveCabinetLayerPlacementForClosure(
    baseSortGroup,
    closureId,
    closures,
    storage,
) {
    const resolvedClosureId = Number(closureId);
    if (!baseSortGroup || !Number.isFinite(resolvedClosureId) || resolvedClosureId <= 0) {
        return null;
    }

    const sourceSortId = `closure-${resolvedClosureId}`;
    const contentEl = document.getElementById("cabinet-content");
    const sourceCard =
        contentEl?.querySelector(`[data-sort-id="${sourceSortId}"]`) ||
        contentEl?.querySelector(`[data-closure-id="${resolvedClosureId}"]`);
    let placement = parseCabinetLayerPlacementFromGroup(
        baseSortGroup,
        sourceCard?.dataset?.sortGroup,
    );

    if (!placement) {
        const entries = Object.entries(storage || {});
        for (const [key, order] of entries) {
            if (!key.startsWith("asset-layer:") || !Array.isArray(order)) {
                continue;
            }
            if (!order.includes(sourceSortId)) {
                continue;
            }
            const group = key.slice("asset-layer:".length);
            const parsed = parseCabinetLayerPlacementFromGroup(
                baseSortGroup,
                group,
            );
            if (parsed) {
                placement = parsed;
                break;
            }
        }
    }

    if (!placement) {
        const fallbackFrame = Math.max(
            1,
            closures.findIndex(
                (closure) => Number(closure?.id) === resolvedClosureId,
            ) + 1,
        );
        placement = { frameIndex: fallbackFrame, columnIndex: 1 };
    }

    return placement;
}

function placeCableIntoBoxFrames(context, closureIds, cableId) {
    const contextType = String(context?.type || "").trim().toLowerCase();
    const contextId = Number(context?.id);
    const resolvedClosureIds = Array.from(
        new Set(
            (Array.isArray(closureIds) ? closureIds : [closureIds])
                .map((closureId) => Number(closureId))
                .filter(
                    (closureId) =>
                        Number.isFinite(closureId) && Number(closureId) > 0,
                ),
        ),
    );
    const resolvedCableId = Number(cableId);
    if (
        !contextType ||
        !Number.isFinite(contextId) ||
        contextId <= 0 ||
        !resolvedClosureIds.length ||
        !Number.isFinite(resolvedCableId) ||
        resolvedCableId <= 0
    ) {
        return;
    }

    const closures = getCabinetContextClosures(contextType);
    const baseSortGroup = `${contextType}-${contextId}-layers`;
    const storage = readCabinetSortStorage();
    const sortId = `cable-${resolvedCableId}`;
    const targetGroups = new Set();
    resolvedClosureIds.forEach((closureId) => {
        const placement = resolveCabinetLayerPlacementForClosure(
            baseSortGroup,
            closureId,
            closures,
            storage,
        );
        if (!placement) {
            return;
        }
        const frameIndex =
            Number.isFinite(Number(placement?.frameIndex)) &&
            Number(placement.frameIndex) > 0
                ? Number(placement.frameIndex)
                : 1;
        const columnIndex =
            Number.isFinite(Number(placement?.columnIndex)) &&
            Number(placement.columnIndex) > 0
                ? Number(placement.columnIndex)
                : 1;
        targetGroups.add(
            `${baseSortGroup}-frame-${frameIndex}-col-${columnIndex}`,
        );
    });
    if (!targetGroups.size) {
        targetGroups.add(`${baseSortGroup}-frame-1-col-1`);
    }

    Object.keys(storage).forEach((key) => {
        if (!key.startsWith("asset-layer:")) {
            return;
        }
        const existing = storage[key];
        if (!Array.isArray(existing) || !existing.length) {
            return;
        }
        storage[key] = existing.filter((id) => String(id) !== sortId);
    });

    targetGroups.forEach((targetGroup) => {
        const storageKey = `asset-layer:${targetGroup}`;
        const order = Array.isArray(storage[storageKey]) ? storage[storageKey] : [];
        if (!order.includes(sortId)) {
            order.push(sortId);
        }
        storage[storageKey] = order;
    });
    writeCabinetSortStorage(storage);
}

async function reloadCabinetByContext(context) {
    if (!context?.type || !context?.id) {
        return;
    }
    if (context.type === "tower") {
        await loadTowerCabinet(context.id);
        return;
    }
    if (context.type === "building") {
        await loadBuildingCabinet(context.id);
        return;
    }
    if (context.type === "manhole") {
        await loadManholeCabinet(context.id);
    }
}

async function openCreateCableBetweenBoxes(context) {
    const contextType = String(context?.type || "").trim().toLowerCase();
    const contextId = Number(context?.id);
    if (!contextType || !Number.isFinite(contextId) || contextId <= 0) {
        return;
    }

    const closures = getCabinetContextClosures(contextType).filter((closure) =>
        Number.isFinite(Number(closure?.id)),
    );
    if (closures.length < 2) {
        await showAlert("At least two boxes are required.", {
            title: "Create cable between boxes",
            tone: "info",
            confirmText: "OK",
        });
        return;
    }

    const sourceCablesForPeel = getAttachedCablesForAsset(
        contextType,
        contextId,
    );
    const sourceOptions = closures
        .map((closure) => {
            const id = Number(closure.id);
            const label = formatClosureLabel(closure);
            return `<option value="${id}">${escapeHtml(label)}</option>`;
        })
        .join("");
    const defaultTargetId = Number(closures[1]?.id || closures[0]?.id || 0);
    const targetOptions = closures
        .map((closure) => {
            const id = Number(closure.id);
            const selected = id === defaultTargetId ? " selected" : "";
            const label = formatClosureLabel(closure);
            return `<option value="${id}"${selected}>${escapeHtml(label)}</option>`;
        })
        .join("");
    const sourceCableOptions = sourceCablesForPeel.length
        ? sourceCablesForPeel
              .map(
                  (cable) =>
                      `<option value="${Number(cable.id)}">${escapeHtml(
                          cable.name || formatCableFallbackName(cable.id),
                      )}</option>`,
              )
              .join("")
        : '<option value="">No existing cable found for peeled mode</option>';
    const contextLabel = `${contextType.toUpperCase()}-${contextId}`;
    const defaultName = getNextCableName(getExistingCableNames());
    const defaultCreationMode = "segment";

    openFormModal({
        eyebrow: "Create",
        title: "Create Cable Between Boxes",
        content: renderBoxToBoxCableFormMarkup({
            sourceOptions,
            targetOptions,
            sourceCableOptions,
            contextLabel,
            defaultName,
            creationMode: defaultCreationMode,
        }),
    });

    const sourceSelect = document.getElementById("box-cable-source");
    const targetSelect = document.getElementById("box-cable-target");
    const nameInput = document.getElementById("box-cable-name");
    const createModeSelect = document.getElementById("box-cable-create-mode");
    const sourceCableWrap = document.getElementById(
        "box-cable-source-cable-wrap",
    );
    const sourceCableSelect = document.getElementById("box-cable-source-cable");
    const tubesInput = document.getElementById("box-cable-tubes");
    const coresInput = document.getElementById("box-cable-cores");
    const totalEl = document.getElementById("box-cable-total");
    const saveBtn = document.getElementById("box-cable-save");
    const cancelBtn = document.getElementById("box-cable-cancel");
    const getSelectedSourceCable = () => {
        const selectedId = Number(sourceCableSelect?.value || "");
        return (
            sourceCablesForPeel.find(
                (cable) => Number(cable.id) === selectedId,
            ) || null
        );
    };
    const applyCableCreationMode = () => {
        if (!createModeSelect || !nameInput) {
            return;
        }
        const mode =
            String(createModeSelect.value || "segment")
                .trim()
                .toLowerCase() === "peeled"
                ? "peeled"
                : "segment";
        if (sourceCableWrap) {
            sourceCableWrap.style.display = mode === "peeled" ? "" : "none";
        }
        if (mode === "peeled") {
            const selectedSourceCable = getSelectedSourceCable();
            const sourceName = selectedSourceCable?.name || "";
            nameInput.value = sourceName;
            nameInput.readOnly = true;
        } else {
            nameInput.readOnly = false;
            if (
                !nameInput.value.trim() ||
                nameInput.dataset.cableMode === "peeled"
            ) {
                nameInput.value = defaultName;
            }
        }
        nameInput.dataset.cableMode = mode;
    };
    if (createModeSelect && !sourceCablesForPeel.length) {
        const peeledOption = createModeSelect.querySelector(
            'option[value="peeled"]',
        );
        if (peeledOption) {
            peeledOption.disabled = true;
        }
        if (
            String(createModeSelect.value || "")
                .trim()
                .toLowerCase() === "peeled"
        ) {
            createModeSelect.value = "segment";
        }
    }

    const updateTotal = () => {
        const tubeCount = Number.parseInt(tubesInput?.value || "", 10);
        const coresPerTube = Number.parseInt(coresInput?.value || "", 10);
        if (
            Number.isFinite(tubeCount) &&
            tubeCount > 0 &&
            Number.isFinite(coresPerTube) &&
            coresPerTube > 0
        ) {
            const total = tubeCount * coresPerTube;
            if (totalEl) {
                totalEl.textContent = `Total fibers: ${total}`;
            }
            return;
        }
        if (totalEl) {
            totalEl.textContent = "Total fibers: -";
        }
    };

    const keepDifferentBoxes = () => {
        const sourceId = Number(sourceSelect?.value || "");
        const targetId = Number(targetSelect?.value || "");
        if (!sourceId || !targetId || sourceId !== targetId) {
            return;
        }
        const fallback = closures.find(
            (closure) => Number(closure.id) !== sourceId,
        );
        if (fallback && targetSelect) {
            targetSelect.value = String(fallback.id);
        }
    };

    if (sourceSelect) {
        sourceSelect.onchange = () => keepDifferentBoxes();
    }
    if (targetSelect) {
        targetSelect.onchange = () => keepDifferentBoxes();
    }
    if (createModeSelect) {
        createModeSelect.onchange = () => applyCableCreationMode();
    }
    if (sourceCableSelect) {
        sourceCableSelect.onchange = () => applyCableCreationMode();
    }
    if (tubesInput) {
        tubesInput.oninput = () => updateTotal();
    }
    if (coresInput) {
        coresInput.oninput = () => updateTotal();
    }
    applyCableCreationMode();
    keepDifferentBoxes();
    updateTotal();

    if (cancelBtn) {
        cancelBtn.onclick = () => closeFormModal();
    }

    if (saveBtn) {
        saveBtn.onclick = async () => {
            const sourceClosureId = Number(sourceSelect?.value || "");
            const targetClosureId = Number(targetSelect?.value || "");
            const creationMode =
                String(createModeSelect?.value || defaultCreationMode)
                    .trim()
                    .toLowerCase() === "peeled"
                    ? "peeled"
                    : "segment";
            const selectedSourceCable =
                creationMode === "peeled" ? getSelectedSourceCable() : null;
            const tubeCount = Number.parseInt(tubesInput?.value || "", 10);
            const coresPerTube = Number.parseInt(coresInput?.value || "", 10);
            const name =
                creationMode === "peeled"
                    ? String(selectedSourceCable?.name || "").trim()
                    : String(nameInput?.value || "").trim() || defaultName;

            if (!sourceClosureId || !targetClosureId) {
                await showAlert("Select both source and target boxes.", {
                    title: "Create cable between boxes",
                    tone: "danger",
                    confirmText: "OK",
                });
                return;
            }
            if (sourceClosureId === targetClosureId) {
                await showAlert("Source and target boxes must be different.", {
                    title: "Create cable between boxes",
                    tone: "danger",
                    confirmText: "OK",
                });
                return;
            }
            if (creationMode === "peeled" && !selectedSourceCable) {
                await showAlert(
                    "Select the source cable to keep the same cable name.",
                    {
                        title: "Source cable required",
                        tone: "danger",
                        confirmText: "OK",
                    },
                );
                return;
            }
            if (
                !Number.isFinite(tubeCount) ||
                tubeCount < 1 ||
                tubeCount > 144 ||
                !Number.isFinite(coresPerTube) ||
                coresPerTube < 1
            ) {
                await showAlert(
                    "Tube count must be 1-144 and cores per tube must be greater than 0.",
                    {
                        title: "Invalid cable capacity",
                        tone: "danger",
                        confirmText: "OK",
                    },
                );
                return;
            }

            const fiberCount = tubeCount * coresPerTube;
            if (fiberCount > 1728) {
                await showAlert("Total fibers must be 1728 or less.", {
                    title: "Invalid cable capacity",
                    tone: "danger",
                    confirmText: "OK",
                });
                return;
            }

            const route = buildBoxToBoxCableRoute(
                { type: contextType, id: contextId },
                sourceClosureId,
                targetClosureId,
            );
            if (!route || route.length < 2) {
                await showAlert(
                    "Could not build the cable route. Please check map data for this asset.",
                    {
                        title: "Create cable between boxes",
                        tone: "danger",
                        confirmText: "OK",
                    },
                );
                return;
            }

            saveBtn.disabled = true;
            const originalSaveText = saveBtn.textContent || "Create cable";
            saveBtn.textContent = "Creating...";
            if (cancelBtn) {
                cancelBtn.disabled = true;
            }

            try {
                const created = await api("/api/cables", "POST", {
                    name,
                    creation_mode: creationMode,
                    source_cable_id:
                        creationMode === "peeled"
                            ? Number(selectedSourceCable?.id || 0)
                            : undefined,
                    fiber_count: fiberCount,
                    tube_count: tubeCount,
                    a: { type: contextType.toUpperCase(), id: contextId },
                    b: { type: contextType.toUpperCase(), id: contextId },
                    route,
                });
                placeCableIntoBoxFrames(
                    { type: contextType, id: contextId },
                    [sourceClosureId, targetClosureId],
                    Number(created?.id),
                );
                await reloadCabinetByContext({
                    type: contextType,
                    id: contextId,
                });
                closeFormModal({ skipOnClose: true });
            } catch (err) {
                console.error(err);
            } finally {
                saveBtn.disabled = false;
                saveBtn.textContent = originalSaveText;
                if (cancelBtn) {
                    cancelBtn.disabled = false;
                }
            }
        };
    }
}

function bindCabinetBoxCableActions(container, context) {
    if (!container || !context?.type || !context?.id) {
        return;
    }
    const createBtn = container.querySelector("[data-cabinet-create-box-cable]");
    if (!createBtn) {
        return;
    }
    createBtn.onclick = async () => {
        await openCreateCableBetweenBoxes({
            type: String(context.type).trim().toLowerCase(),
            id: Number(context.id),
        });
    };
}

function bindCabinetCableActions(container, context) {
    if (!container || !context?.type || !context?.id) {
        return;
    }

    const reload = () => {
        if (context.type === "tower") {
            return loadTowerCabinet(context.id);
        }
        if (context.type === "building") {
            return loadBuildingCabinet(context.id);
        }
        return loadManholeCabinet(context.id);
    };

    const dropButtons = container.querySelectorAll("[data-cable-drop]");
    dropButtons.forEach((btn) => {
        btn.onclick = async () => {
            const cableId = Number(btn.getAttribute("data-cable-drop"));
            if (!cableId) {
                return;
            }
            await openDropFiberWizard(cableId);
        };
    });

    const planButtons = container.querySelectorAll("[data-cable-plan]");
    planButtons.forEach((btn) => {
        btn.onclick = async () => {
            const cableId = Number(btn.getAttribute("data-cable-plan"));
            if (!cableId) {
                return;
            }
            await openDistributionPlanner(cableId);
        };
    });

    const deleteButtons = container.querySelectorAll("[data-cable-delete]");
    deleteButtons.forEach((btn) => {
        btn.onclick = async () => {
            const cableId = Number(btn.getAttribute("data-cable-delete"));
            if (!cableId) {
                return;
            }
            const confirmed = await confirmDanger(
                "Delete this cable and all its fibers?",
                {
                    title: "Delete cable",
                    confirmText: "Delete cable",
                },
            );
            if (!confirmed) {
                return;
            }
            await api(`/api/cables/${cableId}`, "DELETE");
            await reload();
        };
    });

    bindCabinetTubeSpliceDnD(container);
}

function renderSplitterPorts(splitter, options = {}) {
    const ports = splitter.ports || [];
    const includeInput = options.includeInput === true;
    const closureAttr = Number.isFinite(options.closureId)
        ? ` data-closure-id="${options.closureId}"`
        : "";
    const visiblePorts = includeInput
        ? ports.slice().sort((a, b) => a.port_no - b.port_no)
        : ports.filter((port) => port.port_no > 0);
    if (!visiblePorts.length) {
        return '<div class="small">No ports yet.</div>';
    }
    const portsHtml = visiblePorts
        .map((port) => {
            const status = portStatusClass(port.status);
            const isInput = port.port_no === 0;
            const customer = port.customer || {};
            const customerName =
                customer.username ||
                customer.name ||
                customer.external_id ||
                "";
            const storedStrength = Number(port?.strength_percent);
            const outputConnection = !isInput
                ? findConnectionForPort("SPLITTER_PORT", port.id)
                : null;
            const outputStrength = !isInput
                ? Number.isFinite(storedStrength)
                    ? storedStrength
                    : Number.isFinite(parsePercentFromNote(outputConnection?.note))
                      ? parsePercentFromNote(outputConnection?.note)
                      : null
                : null;
            const outputPowerText = Number.isFinite(outputStrength)
                ? `${formatPowerValue(outputStrength)}%`
                : "";
            const portLabel = isInput
                ? `Splitter ${splitter.ratio} ${splitter.in_port_label || "IN"}`
                : `Splitter ${splitter.ratio} Port ${port.port_no}${outputPowerText ? ` (${outputPowerText})` : ""}`;
            const portText = isInput
                ? splitter.in_port_label || "IN"
                : port.port_no;
            const inputClass = isInput ? "port--splitter-input" : "";
            const powerClass = outputPowerText ? "port--has-power" : "";
            const titleParts = [status];
            if (!isInput && customerName) {
                titleParts.push(`Customer: ${customerName}`);
            }
            if (!isInput && outputPowerText) {
                titleParts.push(`Power: ${outputPowerText}`);
            }
            const powerBadge = outputPowerText
                ? `<span class="port-power port-power--splitter">${escapeHtml(outputPowerText)}</span>`
                : "";
            return `<div class="odf-port port port--splitter ${inputClass} ${powerClass} ${status} traceable" title="${escapeHtml(titleParts.join(" | "))}"${closureAttr} data-trace-type="SPLITTER_PORT" data-trace-id="${port.id}" data-trace-label="${escapeHtml(portLabel)}"><span class="port-num">${escapeHtml(portText)}</span>${powerBadge}</div>`;
        })
        .join("");

    return `<div class="odf-grid odf-grid--splitter">${portsHtml}</div>`;
}

function normalizeCustomerStatus(value) {
    const status = String(value || "active").trim().toLowerCase();
    if (!status) {
        return "active";
    }
    if (["active", "online", "connected"].includes(status)) {
        return "active";
    }
    if (["suspended", "hold", "paused"].includes(status)) {
        return "suspended";
    }
    if (["inactive", "disabled", "disconnected", "offline"].includes(status)) {
        return "inactive";
    }
    return "unknown";
}

function formatAssignedAt(value) {
    const raw = String(value || "").trim();
    if (!raw) {
        return "";
    }
    const normalized = raw.includes("T") ? raw : raw.replace(" ", "T");
    const parsed = new Date(normalized);
    if (Number.isNaN(parsed.getTime())) {
        return raw;
    }
    return parsed.toLocaleString(undefined, {
        year: "numeric",
        month: "short",
        day: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
    });
}

function getPortCustomerDetails(port) {
    const customer = port?.customer || {};
    const username =
        customer.username ||
        port?.customer_username ||
        "";
    const name =
        customer.name ||
        port?.customer_name ||
        "";
    const externalId =
        customer.external_id ||
        port?.customer_external_id ||
        "";
    const display = username || externalId || name;
    if (!display) {
        return null;
    }
    return {
        display,
        username,
        name,
        externalId,
        status: normalizeCustomerStatus(
            customer.status || port?.customer_status || "active",
        ),
        assignedAt: formatAssignedAt(
            customer.assigned_at || port?.customer_assigned_at || "",
        ),
    };
}

function renderSplitterCustomerAssignments(splitter, options = {}) {
    const outputs = getSplitterOutputPorts(splitter);
    const cards = outputs.map((port) => {
        const details = getPortCustomerDetails(port);
        const portLabel = `Port ${port.port_no}`;
        if (!details) {
            return {
                html: `
                  <article class="splitter-customer-card splitter-customer-card--empty">
                    <div class="splitter-customer-card__top">
                      <span class="splitter-customer-card__port">${escapeHtml(portLabel)}</span>
                      <span class="splitter-customer-card__status splitter-customer-card__status--empty">Available</span>
                    </div>
                    <div class="splitter-customer-card__identity splitter-customer-card__identity--muted">Empty</div>
                    <div class="splitter-customer-card__sub">Ready for assignment</div>
                  </article>
                `,
                assigned: false,
            };
        }

        const secondaryName =
            details.username &&
            details.name &&
            details.name.toLowerCase() !== details.username.toLowerCase()
                ? details.name
                : "";
        const statusLabel =
            details.status === "active"
                ? "Active"
                : details.status === "suspended"
                  ? "Suspended"
                  : details.status === "inactive"
                    ? "Inactive"
                    : "Unknown";
        return {
            html: `
              <article class="splitter-customer-card splitter-customer-card--assigned">
                <div class="splitter-customer-card__top">
                  <span class="splitter-customer-card__port">${escapeHtml(portLabel)}</span>
                  <span class="splitter-customer-card__status splitter-customer-card__status--${escapeHtml(details.status)}">${escapeHtml(statusLabel)}</span>
                </div>
                <div class="splitter-customer-card__identity">${escapeHtml(details.display)}</div>
                <div class="splitter-customer-card__sub">
                  ${secondaryName ? `Name: ${escapeHtml(secondaryName)}` : "Assigned customer"}
                  ${details.assignedAt ? ` | ${escapeHtml(details.assignedAt)}` : ""}
                </div>
              </article>
            `,
            assigned: true,
        };
    });

    const assignedCount = cards.filter((item) => item.assigned).length;
    const totalCount = outputs.length;
    const emptyCount = Math.max(0, totalCount - assignedCount);
    const panelTitle = options.customerBox
        ? "Customer Assignments"
        : "Port Assignments";
    const splitterIdValue = Number(splitter?.id);
    const splitterIdAttr = Number.isFinite(splitterIdValue)
        ? ` data-splitter-id="${splitterIdValue}"`
        : "";

    if (!totalCount) {
        return `
          <div class="splitter-customers"${splitterIdAttr}>
            <div class="splitter-customers__head">
              <div class="splitter-customers__title">${escapeHtml(panelTitle)}</div>
            </div>
            <div class="small">No output ports yet.</div>
          </div>
        `;
    }

    return `
      <div class="splitter-customers"${splitterIdAttr}>
        <div class="splitter-customers__head">
          <div class="splitter-customers__title">${escapeHtml(panelTitle)}</div>
          <div class="splitter-customers__controls">
            <div class="splitter-customers__stats">
              <span class="splitter-customers__stat splitter-customers__stat--assigned">Assigned ${assignedCount}</span>
              <span class="splitter-customers__stat splitter-customers__stat--empty">Empty ${emptyCount}</span>
            </div>
            <button class="cabinet-toggle cabinet-toggle--mini splitter-customers__toggle" type="button" data-splitter-customers-toggle aria-expanded="true" title="Collapse assignments">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-chevron-down"></use>
              </svg>
            </button>
          </div>
        </div>
        <div class="splitter-customers__grid">
          ${cards.map((item) => item.html).join("")}
        </div>
      </div>
    `;
}

function countAssignedCustomersInClosures(closures = []) {
    let total = 0;
    (closures || []).forEach((closure) => {
        (closure?.splitters || []).forEach((splitter) => {
            (splitter?.ports || []).forEach((port) => {
                if (Number(port?.port_no) <= 0) {
                    return;
                }
                if (getPortCustomerDetails(port)) {
                    total += 1;
                }
            });
        });
    });
    return total;
}

function renderCabinetActionMenu(items = [], label = "More actions") {
    const menuItems = (items || []).filter(Boolean).join("");
    if (!menuItems) {
        return "";
    }
    return `
      <details class="cabinet-more" data-cabinet-more>
        <summary class="btn btn-inline btn-ghost cabinet-more__toggle">${escapeHtml(label)}</summary>
        <div class="cabinet-more__menu">
          ${menuItems}
        </div>
      </details>
    `;
}

function renderOdfCabinetCard(odf) {
    const trays = odf.trays || [];
    const trayCount = trays.length;
    const portCount = trays.reduce(
        (sum, tray) => sum + (tray.ports || []).length,
        0,
    );
    const freePortCount = trays.reduce(
        (sum, tray) =>
            sum +
            (tray.ports || []).filter(
                (port) => portStatusClass(port.status) === "free",
            ).length,
        0,
    );
    const isActionable = freePortCount > 0;
    const noteLine = buildMetaLine([
        odf.rack ? `Rack ${odf.rack}` : null,
        odf.u_position ? `U ${odf.u_position}` : null,
        odf.location_note ? odf.location_note : null,
    ]);
    const notes = odf.notes
        ? `<div class="small">${escapeHtml(odf.notes)}</div>`
        : "";
    const traysHtml = trays.length
        ? trays
              .map((tray) => {
                  const ports = tray.ports || [];
                  const portsHtml = ports.length
                      ? ports
                            .map((port) => {
                                const status = portStatusClass(port.status);
                                const portLabel = `${odf.name} / Panel ${tray.tray_no} / Port ${port.port_no}`;
                                return `<div class="odf-port port port--odf ${status} traceable" title="${escapeHtml(status)}" data-trace-type="ODF_PORT" data-trace-id="${port.id}" data-trace-label="${escapeHtml(portLabel)}"><span class="port-num">${port.port_no}</span></div>`;
                            })
                            .join("")
                      : '<div class="small">No ports yet.</div>';

                  const trayActions = `
            <div class="panel-actions panel-actions--mini">
              <button class="btn btn-inline" data-odf-tray-edit="${tray.id}" data-odf-id="${odf.id}">Edit Panel</button>
              <button class="btn btn-inline btn-danger" data-odf-tray-delete="${tray.id}" data-odf-id="${odf.id}">Delete Panel</button>
            </div>
          `;

                  return `
            <div class="odf-tray panel-frame" data-sort-type="odf-tray" data-sort-id="${tray.id}" data-sort-group="odf-${odf.id}" draggable="true">
              <div class="panel-strip">
                <span class="panel-strip__title">ODF Panel ${tray.tray_no}</span>
                <div class="panel-strip__actions">
                  <span class="panel-strip__meta">${ports.length} ports</span>
                  <button class="cabinet-toggle cabinet-toggle--mini" type="button" data-panel-toggle aria-expanded="true" title="Collapse panel">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                      <use href="#icon-chevron-down"></use>
                    </svg>
                  </button>
                </div>
              </div>
              <div class="panel-body">
                ${trayActions}
                <div class="panel-face">
                  <div class="panel-face__label">P${tray.tray_no}</div>
                  ${
                      ports.length
                          ? `<div class="odf-grid panel-ports">${portsHtml}</div>`
                          : portsHtml
                  }
                </div>
              </div>
            </div>
          `;
              })
              .join("")
        : '<div class="small">No panels yet.</div>';

    return `
      <article class="cabinet-card" data-cabinet-odf-id="${odf.id}" data-actionable="${
          isActionable ? "true" : "false"
      }">
        <div class="cabinet-card__head">
          <div>
            <div class="cabinet-card__title">${escapeHtml(odf.name)}</div>
            ${noteLine}
            ${notes}
          </div>
          <div class="cabinet-card__actions">
            <div class="cabinet-card__stats">Panels: ${trayCount} | Ports: ${portCount} | Free: ${freePortCount}</div>
            <button class="btn btn-inline" data-odf-tray-add="${odf.id}">Add Panel</button>
            <button class="cabinet-toggle cabinet-card__collapse" type="button" data-cabinet-card-toggle aria-expanded="true" title="Collapse card">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-chevron-down"></use>
              </svg>
            </button>
          </div>
        </div>
        <div class="cabinet-card__body">
          ${traysHtml}
        </div>
      </article>
    `;
}

function renderOltCabinetCard(olt) {
    const boards = olt.boards || [];
    const boardCount = boards.length;
    const portCount = boards.reduce(
        (sum, board) => sum + (board.ports || []).length,
        0,
    );
    const freePortCount = boards.reduce(
        (sum, board) =>
            sum +
            (board.ports || []).filter(
                (port) => portStatusClass(port.status) === "free",
            ).length,
        0,
    );
    const isActionable = freePortCount > 0;
    const vendorModel = [olt.vendor, olt.model].filter(Boolean).join(" ");
    const metaLine = buildMetaLine([
        vendorModel || null,
        olt.mgmt_ip ? `IP ${olt.mgmt_ip}` : null,
        olt.rack ? `Rack ${olt.rack}` : null,
        olt.u_position ? `U ${olt.u_position}` : null,
        olt.status ? `Status ${olt.status}` : null,
    ]);
    const notes = olt.notes
        ? `<div class="small">${escapeHtml(olt.notes)}</div>`
        : "";
    const boardsHtml = boards.length
        ? boards
              .map((board) => {
                  const ports = board.ports || [];
                  const portsHtml = ports.length
                      ? ports
                            .map((port) => {
                                const status = portStatusClass(port.status);
                                const title =
                                    port.label ||
                                    port.port_role ||
                                    status ||
                                    "free";
                                const portLabel = `${olt.name} / Slot ${board.slot_number ?? "-"} / Port ${port.port_number}`;
                                return `<div class="odf-port port port--olt ${status} traceable" title="${escapeHtml(title)}" data-trace-type="OLT_PORT" data-trace-id="${port.id}" data-trace-label="${escapeHtml(portLabel)}"><span class="port-num">${port.port_number}</span></div>`;
                            })
                            .join("")
                      : '<div class="small">No ports yet.</div>';

                  const boardTitleParts = [
                      board.slot_number
                          ? `Slot ${board.slot_number}`
                          : "Slot -",
                      board.board_type || null,
                      board.status || null,
                  ].filter(Boolean);

                  const boardMetaLine = buildMetaLine([
                      board.model || null,
                      board.serial_number ? `SN ${board.serial_number}` : null,
                  ]);
                  const boardNotes = board.notes
                      ? `<div class="small">${escapeHtml(board.notes)}</div>`
                      : "";

                  const boardActions = `
            <div class="panel-actions panel-actions--mini">
              <button class="btn btn-inline" data-olt-board-edit="${board.id}" data-olt-id="${olt.id}">Edit Board</button>
              <button class="btn btn-inline btn-danger" data-olt-board-delete="${board.id}" data-olt-id="${olt.id}">Delete Board</button>
            </div>
          `;

                  return `
            <div class="odf-tray board-frame" data-sort-type="olt-board" data-sort-id="${board.id}" data-sort-group="olt-${olt.id}" draggable="true">
              <div class="panel-strip panel-strip--board">
                <span class="panel-strip__title">${escapeHtml(
                    boardTitleParts.join(" / "),
                )}</span>
                <div class="panel-strip__actions">
                  <span class="panel-strip__meta">${ports.length} ports</span>
                  <button class="cabinet-toggle cabinet-toggle--mini" type="button" data-panel-toggle aria-expanded="true" title="Collapse slot">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                      <use href="#icon-chevron-down"></use>
                    </svg>
                  </button>
                </div>
              </div>
              <div class="panel-body">
                ${boardMetaLine}
                ${boardNotes}
                ${boardActions}
                <div class="panel-face panel-face--board">
                  <div class="panel-face__label">S${board.slot_number ?? "-"}</div>
                  ${
                      ports.length
                          ? `<div class="odf-grid panel-ports">${portsHtml}</div>`
                          : portsHtml
                  }
                </div>
              </div>
            </div>
          `;
              })
              .join("")
        : '<div class="small">No boards yet.</div>';

    return `
      <article class="cabinet-card cabinet-card--olt" data-cabinet-olt-id="${olt.id}" data-actionable="${
          isActionable ? "true" : "false"
      }">
        <div class="cabinet-card__head">
          <div>
            <div class="cabinet-card__title">${escapeHtml(olt.name)}</div>
            ${metaLine}
            ${notes}
          </div>
          <div class="cabinet-card__actions">
            <div class="cabinet-card__stats">Boards: ${boardCount} | Ports: ${portCount} | Free: ${freePortCount}</div>
            <button class="btn btn-inline" data-olt-board-add="${olt.id}">Add Board</button>
            <button class="cabinet-toggle cabinet-card__collapse" type="button" data-cabinet-card-toggle aria-expanded="true" title="Collapse card">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-chevron-down"></use>
              </svg>
            </button>
          </div>
        </div>
        <div class="cabinet-card__body">
          ${boardsHtml}
        </div>
      </article>
    `;
}

function renderOnuCabinetCard(onu) {
    const ports = onu.ports || [];
    const portCount = ports.length;
    const freePortCount = ports.filter(
        (port) => portStatusClass(port.status) === "free",
    ).length;
    const isActionable = freePortCount > 0;
    const vendorModel = [onu.vendor, onu.model].filter(Boolean).join(" ");
    const metaLine = buildMetaLine([
        vendorModel || null,
        onu.mgmt_ip ? `IP ${onu.mgmt_ip}` : null,
        onu.rack ? `Rack ${onu.rack}` : null,
        onu.u_position ? `U ${onu.u_position}` : null,
        onu.status ? `Status ${onu.status}` : null,
    ]);
    const notes = onu.notes
        ? `<div class="small">${escapeHtml(onu.notes)}</div>`
        : "";
    const portsHtml = ports.length
        ? ports
              .map((port) => {
                  const status = portStatusClass(port.status);
                  const title =
                      port.label ||
                      port.port_role ||
                      status ||
                      "free";
                  const portLabel = `${onu.name} / Port ${port.port_number}`;
                  return `<div class="odf-port port port--onu ${status} traceable" title="${escapeHtml(title)}" data-trace-type="ONU_PORT" data-trace-id="${port.id}" data-trace-label="${escapeHtml(portLabel)}"><span class="port-num">${port.port_number}</span></div>`;
              })
              .join("")
        : '<div class="small">No ports yet.</div>';

    return `
      <article class="cabinet-card cabinet-card--onu" data-cabinet-onu-id="${onu.id}" data-actionable="${
          isActionable ? "true" : "false"
      }">
        <div class="cabinet-card__head">
          <div>
            <div class="cabinet-card__title">${escapeHtml(onu.name)}</div>
            ${metaLine}
            ${notes}
          </div>
          <div class="cabinet-card__actions">
            <div class="cabinet-card__stats">Ports: ${portCount} | Free: ${freePortCount}</div>
            <button class="btn btn-inline" data-onu-port-add="${onu.id}">Add Port</button>
            <button class="cabinet-toggle cabinet-card__collapse" type="button" data-cabinet-card-toggle aria-expanded="true" title="Collapse card">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-chevron-down"></use>
              </svg>
            </button>
          </div>
        </div>
        <div class="cabinet-card__body">
          <div class="odf-tray board-frame">
            <div class="panel-strip panel-strip--board">
              <span class="panel-strip__title">PON Ports</span>
              <span class="panel-strip__meta">${portCount} ports</span>
            </div>
            <div class="panel-face panel-face--board">
              <div class="panel-face__label">ONU</div>
              ${
                  ports.length
                      ? `<div class="odf-grid panel-ports">${portsHtml}</div>`
                      : portsHtml
              }
            </div>
          </div>
        </div>
      </article>
    `;
}

function renderFiberGroup(group, closureId, options = {}) {
    const baseClosureId = Number.isFinite(Number(closureId))
        ? Number(closureId)
        : null;
    const sortType = options.sortType || "";
    const sortId =
        options.sortId === undefined || options.sortId === null
            ? ""
            : String(options.sortId);
    const sortGroup = options.sortGroup || "";
    const sortAttrs =
        sortType && sortId && sortGroup
            ? ` data-sort-type="${sortType}" data-sort-id="${sortId}" data-sort-group="${sortGroup}" draggable="true"`
            : "";
    const cableId = Number(options.cableId);
    const hasCableId = Number.isFinite(cableId) && cableId > 0;
    const enableTubeSplice = options.enableTubeSplice === true && hasCableId;
    const cableAttr = hasCableId ? ` data-cable-id="${cableId}"` : "";
    const tubeSpliceTargetAttr = enableTubeSplice
        ? `${cableAttr} data-tube-splice-target="1"`
        : cableAttr;
    const wrapperClasses = [
        options.asTray ? "odf-tray" : null,
        options.wrapperClass || "panel-frame cabinet-fiber-group",
    ]
        .filter(Boolean)
        .join(" ");
    const tubeSwatch = getStandardTubeSwatch(group.tubeNo);
    const tubeLabel = escapeHtml(tubeSwatch.label);
    const tubeStyle = ` style="--tube-color:${tubeSwatch.value}"`;
    const titleText = options.title ?? group.cableName;
    const titleHtml =
        options.titleHtml !== undefined
            ? options.titleHtml
            : escapeHtml(titleText);
    const defaultTubeMeta = getTubeTokenData(group.tubeNo);
    const metaText =
        options.meta ??
        `${defaultTubeMeta.text} [${defaultTubeMeta.colorLabel}] | ${group.fibers.length} cores`;
    const metaHtml =
        options.metaHtml !== undefined ? options.metaHtml : escapeHtml(metaText);
    const tubeSpliceHandleHtml = enableTubeSplice
        ? `<button class="cabinet-toggle cabinet-toggle--mini tube-splice-drag-handle" type="button" draggable="true" data-tube-splice-drag title="Drag this tube to another identical free tube to splice all cores">TS</button>`
        : "";
    const tubeSpliceStripAttrs = enableTubeSplice
        ? ' draggable="true" data-tube-splice-drag title="Drag this tube header to another identical free tube to splice all cores"'
        : "";
    const portsHtml = group.fibers
        .map((fiber) => {
            const label = formatFiberLabel(fiber);
            const core = getCoreTokenData(fiber);
            const swatch = core.colorValue;
            const status = isFiberBusy(fiber.id) ? "used" : "free";
            const coreNo = getFiberDisplayNumber(fiber);
            const powerInfo = getFiberPowerDisplay(fiber.id);
            const powerText = powerInfo?.powerValue ? `${powerInfo.powerValue}%` : "100%";
            const powerTitle = powerInfo?.title || "Power: 100%";
            const splitAtAsset =
                options.markSplitAtAsset === true &&
                isFiberSplitAtCurrentAsset(fiber.id);
            const fiberClosureId = getFiberClosureId(fiber);
            const resolvedClosureId = fiberClosureId ?? baseClosureId;
            const closureAttr = resolvedClosureId
                ? ` data-closure-id="${resolvedClosureId}"`
                : "";
            const basePortTitle = powerInfo
                ? `${label} | ${powerTitle}`
                : label;
            const title = splitAtAsset
                ? `${basePortTitle} | Split in this asset`
                : basePortTitle;
            const splitMark = splitAtAsset
                ? '<span class="port-split-mark" title="Split in this asset">S</span>'
                : "";
            const splitClass = splitAtAsset ? "port--fiber-split-local" : "";
            return `<div class="odf-port port port--fiber ${splitClass} ${status} traceable" style="--fiber-color:${swatch};"${closureAttr} data-trace-type="FIBER" data-trace-id="${fiber.id}" data-trace-label="${escapeHtml(label)}" title="${escapeHtml(title)}"><span class="port-num">${coreNo}</span><span class="port-power">${escapeHtml(powerText)}</span>${splitMark}</div>`;
        })
        .join("");

    return `
      <div class="${wrapperClasses}"${sortAttrs}${tubeStyle} ${tubeSpliceTargetAttr} data-cabinet-tube-no="${escapeHtml(
          String(group.tubeNo ?? ""),
      )}">
        <div class="panel-strip panel-strip--fiber"${tubeSpliceStripAttrs}>
          <div class="panel-strip__title panel-strip__title--fiber"><span class="panel-strip__dot" title="${tubeLabel}"></span>${titleHtml}</div>
          <div class="panel-strip__actions">
            <div class="panel-strip__meta">${metaHtml}</div>
            ${tubeSpliceHandleHtml}
            <button class="cabinet-toggle cabinet-toggle--mini cabinet-pin-toggle" type="button" data-cabinet-pin data-cabinet-pin-target="tube" aria-pressed="false" title="Pin tube">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-map-pin"></use>
              </svg>
            </button>
            <button class="cabinet-toggle cabinet-toggle--mini" type="button" data-tube-toggle aria-expanded="true" title="Collapse tube">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-chevron-down"></use>
              </svg>
            </button>
          </div>
        </div>
        <div class="panel-ports">
          <div class="odf-grid fiber-grid">${portsHtml}</div>
        </div>
      </div>
    `;
}

function normalizeCableModeValue(cable) {
    const modeValue = String(
        cable?.creation_mode || cable?.creationMode || cable?.cable_type || "",
    )
        .trim()
        .toLowerCase();
    if (modeValue === "peeled") {
        return "peeled";
    }
    if (modeValue === "segment") {
        return "segment";
    }
    return "segment";
}

function renderCableModeChip(cable) {
    const mode = normalizeCableModeValue(cable);
    if (mode === "peeled") {
        return '<span class="chip chip--accent">Peeled</span>';
    }
    return '<span class="chip chip--muted">Segment</span>';
}

function renderCableCabinetCard(cable, options = {}) {
    const fibers = (cable.fibers || [])
        .map((fiber) => ({
            ...fiber,
            cable_id: cable.id,
            cable_name: cable.name,
        }));
    const freeFiberCount = fibers.filter((fiber) => !isFiberBusy(fiber.id)).length;
    const fiberGroups = groupFibersByCableTube(fibers);
    const groupsHtml = fiberGroups.length
        ? fiberGroups
              .map((group) => {
                  const tubeSortId =
                      group.tubeId ?? `tube-${group.tubeNo}`;
                  return renderFiberGroup(group, null, {
                      asTray: true,
                      titleHtml: renderTubeToken(group.tubeNo, { compact: true }),
                      meta: `${group.fibers.length} cores`,
                      wrapperClass: "panel-frame cabinet-fiber-group cabinet-fiber-group--cable",
                      markSplitAtAsset: true,
                      enableTubeSplice: true,
                      cableId: cable.id,
                      sortType: "cable-tube",
                      sortId: tubeSortId,
                      sortGroup: `cable-${cable.id}-tubes`,
                  });
              })
              .join("")
        : '<div class="small">No cores available in this cable.</div>';

    const cableName = cable.name || formatCableFallbackName(cable.id);
    const tubeCount =
        cable.tube_count ?? (cable.tubes ? cable.tubes.length : "-");
    const dropButton = options.showDrop
        ? `<button class="btn btn-inline" data-cable-drop="${cable.id}">Drop & Split</button>`
        : "";
    const planButton = options.showPlanner
        ? `<button class="btn btn-inline" data-cable-plan="${cable.id}">Distribute</button>`
        : "";
    const deleteButton = options.showDelete
        ? `<button class="btn btn-inline btn-danger" data-cable-delete="${cable.id}">Delete Cable</button>`
        : "";
    const actionButtons = [dropButton, planButton].filter(Boolean);
    const primaryAction = actionButtons[0] || "";
    const overflowActions = actionButtons.slice(1);
    const isActionable = freeFiberCount > 0;
    const sortType = String(options.sortType || "cable").trim();
    const sortGroup = String(options.sortGroup || "cables").trim();
    const sortId =
        options.sortId === undefined || options.sortId === null
            ? String(cable.id)
            : String(options.sortId);
    const sortAttrs =
        sortType && sortGroup && sortId
            ? ` data-sort-type="${escapeHtml(sortType)}" data-sort-id="${escapeHtml(
                  sortId,
              )}" data-sort-group="${escapeHtml(sortGroup)}" draggable="true"`
            : "";
    return `
      <article class="cabinet-card cabinet-card--cable" data-cable-id="${cable.id}"${sortAttrs} data-actionable="${
          isActionable ? "true" : "false"
      }">
        <div class="cabinet-card__head">
          <div>
            <div class="cabinet-card__title">${escapeHtml(cableName)} ${renderCableModeChip(cable)}</div>
            <div class="cable-trace" data-cable-trace="${cable.id}">Loading path...</div>
          </div>
          <div class="cabinet-card__actions">
            <div class="cabinet-card__stats">Tubes: ${tubeCount} | Fibers: ${fibers.length} | Free: ${freeFiberCount}</div>
            ${primaryAction}
            ${deleteButton}
            ${renderCabinetActionMenu(overflowActions)}
            <button class="cabinet-toggle cabinet-card__pin cabinet-pin-toggle" type="button" data-cabinet-pin data-cabinet-pin-target="card" aria-pressed="false" title="Pin cable">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-map-pin"></use>
              </svg>
            </button>
            <button class="cabinet-toggle cabinet-card__collapse" type="button" data-cabinet-card-toggle data-cable-toggle aria-expanded="true" title="Collapse cable">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-chevron-down"></use>
              </svg>
            </button>
          </div>
        </div>
        <div class="cabinet-card__body">
          ${groupsHtml}
        </div>
      </article>
    `;
}

function renderCableTraceBreadcrumb(path) {
    if (!path.length) {
        return '<span class="cable-trace__empty">No trace path.</span>';
    }
    return path
        .map((node, index) => {
            const label = node.label || `${node.type} ${node.id}`;
            const sep =
                index < path.length - 1
                    ? '<span class="cable-trace__sep">→</span>'
                    : "";
            return `<button class="cable-trace__item" type="button" data-trace-type="${escapeHtml(
                node.type,
            )}" data-trace-id="${node.id}">${escapeHtml(label)}</button>${sep}`;
        })
        .join("");
}

async function hydrateCableTraceRows(container) {
    const rows = Array.from(
        container.querySelectorAll("[data-cable-trace]"),
    );
    if (!rows.length) {
        return;
    }
    const activeType = getActiveCabinetType();
    const activeId = getActiveCabinetId();
    await Promise.all(
        rows.map(async (row) => {
            if (!row || row.dataset.traceLoaded) {
                return;
            }
            row.dataset.traceLoaded = "true";
            const cableId = Number(row.getAttribute("data-cable-trace"));
            if (!Number.isFinite(cableId)) {
                row.textContent = "Trace unavailable.";
                return;
            }
            if (!activeType || !Number.isFinite(activeId)) {
                row.textContent = "Trace unavailable.";
                return;
            }
            try {
                const result = await api(
                    `/api/cables/${cableId}/path?targetType=${encodeURIComponent(
                        activeType.toUpperCase(),
                    )}&targetId=${encodeURIComponent(String(activeId))}`,
                    "GET",
                    null,
                    { silent: true },
                );
                const path = result?.path || [];
                row.innerHTML = renderCableTraceBreadcrumb(path);
            } catch (err) {
                console.error(err);
                row.textContent = "Trace unavailable.";
            }
        }),
    );
}

function bindCableTraceHandlers(container) {
    if (!container || container.dataset.cableTraceBound) {
        return;
    }
    container.dataset.cableTraceBound = "true";
    container.addEventListener("click", (event) => {
        const target = event.target?.closest?.(".cable-trace__item");
        if (!target || !container.contains(target)) {
            return;
        }
        event.preventDefault();
        const type = target.getAttribute("data-trace-type");
        const id = Number(target.getAttribute("data-trace-id"));
        if (!type || !Number.isFinite(id)) {
            return;
        }
        if (document.body?.classList.contains("cabinet-standalone")) {
            const lower = String(type).toLowerCase();
            if (lower === "site") {
                window.location.href = `/cabinet/${id}`;
                return;
            }
            if (lower === "tower") {
                window.location.href = `/towers/${id}/cabinet`;
                return;
            }
            if (lower === "manhole") {
                window.location.href = `/manholes/${id}/cabinet`;
                return;
            }
            if (lower === "building") {
                window.location.href = `/buildings/${id}/cabinet`;
                return;
            }
        }
        runTrace(type, id);
    });
}

function buildClosureFiberLookup(closures = [], cables = []) {
    const lookup = new Map();
    (cables || []).forEach((cable) => {
        const cableId = Number(cable?.id);
        const cableName = cable?.name || formatCableFallbackName(cableId);
        (cable?.fibers || []).forEach((fiber) => {
            const id = Number(fiber?.id);
            if (!Number.isFinite(id) || id < 1) {
                return;
            }
            lookup.set(id, {
                ...fiber,
                cable_id: Number.isFinite(cableId) ? cableId : fiber?.cable_id,
                cable_name: cableName,
            });
        });
    });
    (closures || []).forEach((closure) => {
        const closureId = Number(closure?.id);
        const closureLabel = formatClosureLabel(closure);
        (closure?.fibers || []).forEach((fiber) => {
            const id = Number(fiber?.id);
            if (!Number.isFinite(id) || id < 1) {
                return;
            }
            const existing = lookup.get(id) || {};
            lookup.set(id, {
                ...existing,
                ...fiber,
                closure_id: closureId,
                closure_name: closureLabel,
            });
        });
    });
    return lookup;
}

function buildClosureSplitterPortLookup(closures = []) {
    const lookup = new Map();
    (closures || []).forEach((closure) => {
        const closureLabel = formatClosureLabel(closure);
        (closure?.splitters || []).forEach((splitter) => {
            const ratio = splitter?.ratio || "";
            const splitterId = Number(splitter?.id);
            (splitter?.ports || []).forEach((port) => {
                const id = Number(port?.id);
                if (!Number.isFinite(id) || id < 1) {
                    return;
                }
                lookup.set(id, {
                    closureLabel,
                    ratio,
                    splitterId: Number.isFinite(splitterId) ? splitterId : null,
                    inPortLabel: splitter?.in_port_label || "IN",
                    portNo: Number(port?.port_no),
                });
            });
        });
    });
    return lookup;
}

function renderClosureSplicePeer(ref, fiberLookup, splitterPortLookup) {
    const conn = getConnectionById(Number(ref?.id));
    const linkColor = resolveSwatchColor(conn?.color || DEFAULT_CONN_COLOR);
    const note = String(conn?.note || "").trim();
    const otherType = String(ref?.otherType || "").toUpperCase();
    const otherId = Number(ref?.otherId);
    if (otherType === "FIBER" && Number.isFinite(otherId)) {
        const peerFiber = fiberLookup.get(otherId) || null;
        const peerCore = peerFiber
            ? renderCoreToken(peerFiber, { compact: true })
            : `<span class="fiber-token fiber-token--compact"><span class="fiber-token__dot"></span><span class="fiber-token__text">Core ?</span></span>`;
        const peerTube = peerFiber
            ? renderTubeToken(peerFiber?.tube_no ?? peerFiber?.tubeNo ?? "-", {
                  compact: true,
              })
            : "";
        const peerCableName = peerFiber?.cable_name
            ? escapeHtml(peerFiber.cable_name)
            : `Cable ${otherId}`;
        return `
          <div class="splice-studio__peer" style="--splice-link-color:${escapeHtml(linkColor)};">
            <div class="splice-studio__peer-main">${peerTube}${peerCore}</div>
            <div class="splice-studio__peer-meta">${peerCableName}${peerFiber?.closure_name ? ` | ${escapeHtml(peerFiber.closure_name)}` : ""}</div>
            ${note ? `<div class="splice-studio__peer-note">${escapeHtml(note)}</div>` : ""}
          </div>
        `;
    }
    if (otherType === "SPLITTER_PORT" && Number.isFinite(otherId)) {
        const splitterPort = splitterPortLookup.get(otherId);
        const ratio = splitterPort?.ratio ? `Splitter ${splitterPort.ratio}` : "Splitter";
        const portLabel = Number.isFinite(splitterPort?.portNo)
            ? splitterPort.portNo === 0
                ? "IN"
                : `Port ${splitterPort.portNo}`
            : `Port ${otherId}`;
        return `
          <div class="splice-studio__peer" style="--splice-link-color:${escapeHtml(linkColor)};">
            <div class="splice-studio__peer-main"><span class="splice-studio__peer-pill">${escapeHtml(ratio)} / ${escapeHtml(portLabel)}</span></div>
            <div class="splice-studio__peer-meta">${escapeHtml(splitterPort?.closureLabel || "Box")}</div>
            ${note ? `<div class="splice-studio__peer-note">${escapeHtml(note)}</div>` : ""}
          </div>
        `;
    }
    return `
      <div class="splice-studio__peer" style="--splice-link-color:${escapeHtml(linkColor)};">
        <div class="splice-studio__peer-main"><span class="splice-studio__peer-pill">${escapeHtml(
            formatEndpointLabel(otherType || "PORT", Number.isFinite(otherId) ? otherId : 0, null),
        )}</span></div>
        ${note ? `<div class="splice-studio__peer-note">${escapeHtml(note)}</div>` : ""}
      </div>
    `;
}

function renderClosureSpliceStudioMarkup(closure, closures = [], cables = []) {
    const closureName = formatClosureLabel(closure);
    const localFibers = ensureLocalFiberNumbers(
        (closure?.fibers || []).map((fiber) => ({
            ...fiber,
            cable_name:
                fiber?.cable_name ||
                (fiber?.cable_id
                    ? formatCableFallbackName(fiber.cable_id)
                    : "Cable"),
        })),
    );
    const groups = groupFibersByCableTube(localFibers);
    const fiberLookup = buildClosureFiberLookup(closures, cables);
    const splitterPortLookup = buildClosureSplitterPortLookup(closures);
    let linkedCores = 0;
    let openCores = 0;
    let totalLinks = 0;

    const groupsHtml = groups.length
        ? groups
              .map((group) => {
                  const rowsHtml = group.fibers
                      .map((fiber) => {
                          const refs = getFiberConnections(Number(fiber.id))
                              .filter((ref) => {
                                  const type = String(ref?.otherType || "").toUpperCase();
                                  return type === "FIBER" || type === "SPLITTER_PORT";
                              })
                              .filter(
                                  (ref) =>
                                      Number.isFinite(Number(ref?.otherId)) &&
                                      Number(ref.otherId) > 0,
                              );
                          const uniqueRefs = Array.from(
                              new Map(
                                  refs
                                      .map((ref) => [Number(ref?.id), ref])
                                      .filter(([id]) => Number.isFinite(id) && id > 0),
                              ).values(),
                          ).sort((a, b) => {
                              const aType = String(a?.otherType || "");
                              const bType = String(b?.otherType || "");
                              if (aType !== bType) {
                                  return aType.localeCompare(bType);
                              }
                              return Number(a?.otherId || 0) - Number(b?.otherId || 0);
                          });

                          const hasLinks = uniqueRefs.length > 0;
                          if (hasLinks) {
                              linkedCores += 1;
                              totalLinks += uniqueRefs.length;
                          } else {
                              openCores += 1;
                          }
                          const peerHtml = hasLinks
                              ? uniqueRefs
                                    .map((ref) =>
                                        renderClosureSplicePeer(
                                            ref,
                                            fiberLookup,
                                            splitterPortLookup,
                                        ),
                                    )
                                    .join("")
                              : `<div class="splice-studio__peer splice-studio__peer--open"><div class="splice-studio__peer-main"><span class="splice-studio__peer-pill">Open (not spliced)</span></div></div>`;

                          return `
                            <div class="splice-studio__row ${hasLinks ? "is-linked" : "is-open"}">
                              <div class="splice-studio__source">
                                ${renderCoreToken(fiber, { compact: true })}
                              </div>
                              <div class="splice-studio__targets">
                                ${peerHtml}
                              </div>
                            </div>
                          `;
                      })
                      .join("");

                  return `
                    <details class="splice-studio__tube" open>
                      <summary class="splice-studio__tube-summary">
                        <div class="splice-studio__tube-title">
                          <span class="splice-studio__tube-cable">${escapeHtml(group.cableName || "Cable")}</span>
                          ${renderTubeToken(group.tubeNo, { compact: true })}
                        </div>
                        <span class="chip">${group.fibers.length} cores</span>
                      </summary>
                      <div class="splice-studio__rows">
                        ${rowsHtml || '<div class="small">No cores in this tube.</div>'}
                      </div>
                    </details>
                  `;
              })
              .join("")
        : '<div class="small">No fibers assigned to this box.</div>';

    return `
      <div class="asset-form asset-form--modal splice-studio">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Splice View</div>
              <div class="form-subtitle">Organized splice map for ${escapeHtml(closureName)}. Box layout stays clean.</div>
            </div>
            <span class="form-chip">Splicing</span>
          </div>
          <div class="splice-studio__stats">
            <span class="chip">Cores: ${localFibers.length}</span>
            <span class="chip">Linked: ${linkedCores}</span>
            <span class="chip">Open: ${openCores}</span>
            <span class="chip">Links: ${totalLinks}</span>
          </div>
          <div class="splice-studio__body">
            ${groupsHtml}
          </div>
          <div class="panel-actions">
            <button class="btn btn-ghost" id="splice-studio-close" type="button">Close</button>
          </div>
        </div>
      </div>
    `;
}

function renderClosureFiberPortCell(fiber, closureId, options = {}) {
    const label = formatFiberLabel(fiber);
    const core = getCoreTokenData(fiber);
    const swatch = core.colorValue;
    const status = isFiberBusy(fiber.id) ? "used" : "free";
    const coreNo = getFiberDisplayNumber(fiber);
    const powerInfo = getFiberPowerDisplay(fiber.id);
    const powerText = powerInfo?.powerValue ? `${powerInfo.powerValue}%` : "100%";
    const powerTitle = powerInfo?.title || "Power: 100%";
    const resolvedClosureId = Number.isFinite(Number(closureId))
        ? Number(closureId)
        : getFiberClosureId(fiber);
    const closureAttr = resolvedClosureId
        ? ` data-closure-id="${resolvedClosureId}"`
        : "";
    const wireAnchorPriority = Number(options?.wireAnchorPriority);
    const wireAnchorAttr = Number.isFinite(wireAnchorPriority)
        ? ` data-wire-anchor-priority="${wireAnchorPriority}"`
        : "";
    const basePortTitle = powerInfo
        ? `${label} | ${powerTitle}`
        : label;
    return `<div class="odf-port port port--fiber ${status} traceable" style="--fiber-color:${swatch};"${closureAttr}${wireAnchorAttr} data-trace-type="FIBER" data-trace-id="${fiber.id}" data-trace-label="${escapeHtml(label)}" title="${escapeHtml(basePortTitle)}"><span class="port-num">${coreNo}</span><span class="port-power">${escapeHtml(powerText)}</span></div>`;
}

function buildClosureSplitterById(closure) {
    const lookup = new Map();
    (closure?.splitters || []).forEach((splitter) => {
        const splitterId = Number(splitter?.id);
        if (!Number.isFinite(splitterId) || splitterId < 1) {
            return;
        }
        lookup.set(splitterId, splitter);
    });
    return lookup;
}

function formatClosureFiberSpliceTargets(spliceRefs, fiberLookup) {
    const seen = new Set();
    const targets = [];
    (spliceRefs || []).forEach((ref) => {
        const otherId = Number(ref?.otherId);
        if (!Number.isFinite(otherId) || otherId < 1) {
            return;
        }
        const peerFiber = fiberLookup.get(otherId) || null;
        const conn = getConnectionById(Number(ref?.id));
        const note = String(conn?.note || "").trim();
        let label = peerFiber
            ? formatFiberOptionText(peerFiber, { includeCable: true })
            : formatEndpointLabel("FIBER", otherId, null);
        if (peerFiber?.closure_name) {
            label += ` | ${peerFiber.closure_name}`;
        }
        if (note) {
            label += ` | ${note}`;
        }
        if (!seen.has(label)) {
            seen.add(label);
            targets.push(label);
        }
    });
    return targets;
}

function summarizeClosureSplitterOutputs(splitter) {
    const outputs = getSplitterOutputPorts(splitter);
    if (!outputs.length) {
        return "Outputs: none";
    }
    const items = outputs.map((port) => {
        const details = getPortCustomerDetails(port);
        const portLabel = `Out ${port.port_no}`;
        return details
            ? `${portLabel}->${details.display}`
            : `${portLabel}->Empty`;
    });
    const maxItems = 8;
    const visibleItems = items.slice(0, maxItems);
    if (items.length > maxItems) {
        visibleItems.push(`+${items.length - maxItems} more`);
    }
    return `Outputs: ${visibleItems.join(", ")}`;
}

function formatClosureFiberSplitTargets(
    splitRefs,
    splitterPortLookup,
    splitterById,
) {
    const seen = new Set();
    const targets = [];
    (splitRefs || []).forEach((ref) => {
        const otherId = Number(ref?.otherId);
        if (!Number.isFinite(otherId) || otherId < 1) {
            return;
        }
        const portInfo = splitterPortLookup.get(otherId) || null;
        const splitterId = Number(portInfo?.splitterId);
        const splitter = splitterById.get(splitterId) || null;
        const ratio = splitter?.ratio || portInfo?.ratio || "";
        const splitterLabel =
            Number.isFinite(splitterId) && splitterId > 0
                ? `Splitter #${splitterId}${ratio ? ` (${ratio})` : ""}`
                : ratio
                  ? `Splitter (${ratio})`
                  : "Splitter";
        const portLabel = Number.isFinite(portInfo?.portNo)
            ? portInfo.portNo === 0
                ? portInfo?.inPortLabel || splitter?.in_port_label || "IN"
                : `Port ${portInfo.portNo}`
            : `Port ${otherId}`;
        const outputSummary = splitter
            ? summarizeClosureSplitterOutputs(splitter)
            : "";
        const conn = getConnectionById(Number(ref?.id));
        const note = String(conn?.note || "").trim();
        const parts = [`${splitterLabel} | Link: ${portLabel}`];
        if (outputSummary) {
            parts.push(outputSummary);
        }
        if (note) {
            parts.push(`Note: ${note}`);
        }
        const label = parts.join(" | ");
        if (!seen.has(label)) {
            seen.add(label);
            targets.push(label);
        }
    });
    return targets;
}

function buildClosureFiberRowsForViews(closure, fibers = []) {
    const localFibers = ensureLocalFiberNumbers(
        (fibers || []).map((fiber) => ({
            ...fiber,
            cable_name:
                fiber?.cable_name ||
                (fiber?.cable_id
                    ? formatCableFallbackName(fiber.cable_id)
                    : "Cable"),
        })),
    );
    const orderedFibers = groupFibersByCableTube(localFibers).flatMap(
        (group) => group.fibers,
    );
    const refsByFiberId = new Map();
    orderedFibers.forEach((fiber) => {
        const fiberId = Number(fiber?.id);
        if (!Number.isFinite(fiberId) || fiberId < 1) {
            return;
        }
        refsByFiberId.set(fiberId, getFiberConnections(fiberId));
    });

    const buckets = buildClosureFiberViewBuckets(orderedFibers, refsByFiberId);
    const closures = getCabinetClosures();
    const cables = getCabinetCables();
    const fiberLookup = buildClosureFiberLookup(closures, cables);
    const splitterPortLookup = buildClosureSplitterPortLookup(closures);
    const splitterById = buildClosureSplitterById(closure);
    const rows = buckets.rows.map((row) => {
            const tubeData = getTubeTokenData(
                row.fiber?.tube_no ?? row.fiber?.tubeNo ?? "-",
            );
            const coreData = getCoreTokenData(row.fiber);
            const spliceTargets = formatClosureFiberSpliceTargets(
                row.spliceRefs,
                fiberLookup,
            );
            const splitTargets = formatClosureFiberSplitTargets(
                row.splitRefs,
                splitterPortLookup,
                splitterById,
            );
            return {
                ...row,
                tubeData,
                coreData,
                spliceTargets,
                splitTargets,
            };
        });
    return {
        rows,
        counts: {
            all: rows.length,
            ...buckets.counts,
        },
    };
}

function renderClosureFiberViews(closure, fibers = []) {
    const activeView = normalizeClosureFiberViewKey(
        selectCabinetClosureFiberView(),
    );
    const tabs = [
        { key: "all", label: "All" },
        { key: "spliced", label: "Spliced" },
        { key: "split", label: "Split" },
        { key: "empty", label: "Empty" },
    ];
    if (!Array.isArray(fibers) || !fibers.length) {
        return '<div class="small">No fibers assigned yet.</div>';
    }

    const { rows, counts } = buildClosureFiberRowsForViews(closure, fibers);
    const tabsHtml = tabs
        .map((tab) => {
            const count = Number(counts?.[tab.key] || 0);
            const isActive = tab.key === activeView;
            return `<button class="closure-core-tabs__btn${isActive ? " is-active" : ""}" type="button" role="tab" aria-selected="${isActive ? "true" : "false"}" data-closure-fiber-view-tab="${tab.key}">${escapeHtml(tab.label)} (${count})</button>`;
        })
        .join("");

    const emptyMessages = {
        all: "No cores in this box.",
        spliced: "No spliced cores in this box.",
        split: "No split cores in this box.",
        empty: "No empty cores in this box.",
    };
    const emptyStatesHtml = tabs
        .map((tab) => {
            const show = tab.key === activeView && Number(counts?.[tab.key] || 0) === 0;
            return `<div class="small closure-core-views__empty" data-closure-fiber-empty-state data-view="${tab.key}"${show ? "" : " hidden"}>${escapeHtml(emptyMessages[tab.key])}</div>`;
        })
        .join("");

    const rowsHtml = rows
        .map((row) => {
            const viewsAttr = row.views.join(",");
            const isVisible =
                activeView === "all" || row.views.includes(activeView);
            const badges = [
                row.views.includes("spliced")
                    ? '<span class="closure-core-status closure-core-status--spliced">Spliced</span>'
                    : "",
                row.views.includes("split")
                    ? '<span class="closure-core-status closure-core-status--split">Split</span>'
                    : "",
                row.views.includes("empty")
                    ? '<span class="closure-core-status closure-core-status--empty">Empty</span>'
                    : "",
            ]
                .filter(Boolean)
                .join("");
            const spliceLine = row.spliceTargets.length
                ? `<div class="small"><b>Splice target:</b> ${escapeHtml(row.spliceTargets.join(" ; "))}</div>`
                : "";
            const splitLine = row.splitTargets.length
                ? `<div class="small"><b>Splitter:</b> ${escapeHtml(row.splitTargets.join(" ; "))}</div>`
                : "";
            const emptyLine = row.views.includes("empty")
                ? '<div class="small"><b>Status:</b> No splice/split link.</div>'
                : "";
            const detailsHtml =
                spliceLine || splitLine || emptyLine
                    ? `${spliceLine}${splitLine}${emptyLine}`
                    : '<div class="small"><b>Status:</b> Used outside splice/split.</div>';
            return `
              <article class="closure-core-row" data-closure-fiber-row data-views="${escapeHtml(
                  viewsAttr,
              )}"${isVisible ? "" : " hidden"}>
                <div class="closure-core-row__port">
                  ${renderClosureFiberPortCell(row.fiber, closure.id, {
                      wireAnchorPriority: 80,
                  })}
                </div>
                <div class="closure-core-row__body">
                  <div class="closure-core-row__top">
                    <div class="closure-core-row__tokens">
                      ${renderTubeToken(row.fiber?.tube_no ?? row.fiber?.tubeNo ?? "-", {
                          compact: true,
                      })}
                      ${renderCoreToken(row.fiber, { compact: true })}
                    </div>
                    <div class="closure-core-row__badges">${badges}</div>
                  </div>
                  <div class="small"><b>Color:</b> ${escapeHtml(
                      row.coreData.colorLabel,
                  )}</div>
                  ${detailsHtml}
                </div>
              </article>
            `;
        })
        .join("");

    return `
      <div class="closure-core-views" data-closure-fiber-views data-active-view="${activeView}">
        <div class="closure-core-tabs" role="tablist" aria-label="Core filters">
          ${tabsHtml}
        </div>
        <div class="closure-core-views__list">
          ${rowsHtml}
          ${emptyStatesHtml}
        </div>
      </div>
    `;
}

function renderClosureCabinetCard(closure, labels, options = {}) {
    const fibers = closure.fibers || [];
    const freeFiberCount = fibers.filter((fiber) => !isFiberBusy(fiber.id)).length;
    const typeInfo = getClosureTypeInfo(closure.type);
    const isCustomerBox = ["FCB", "FCSB"].includes(
        String(typeInfo?.value || closure?.type || "").toUpperCase(),
    );
    const fiberViewsHtml = renderClosureFiberViews(closure, fibers);
    const splitters = closure.splitters || [];
    const allowSplit = typeInfo.allowSplit !== false;
    const openSplitterOutputCount = splitters.reduce((sum, splitter) => {
        const openOutputs = getSplitterOutputPorts(splitter).filter(
            (port) => !isPortConnected("SPLITTER_PORT", port.id),
        ).length;
        return sum + openOutputs;
    }, 0);
    const isActionable = freeFiberCount > 0 || openSplitterOutputCount > 0;
    const splitterRatioButtons = ["1:2", "1:3", "1:4", "1:6", "1:8", "1:16", "1:32"].map(
        (ratio) =>
            `<button class="btn btn-inline" data-closure-splitter-add="${closure.id}" data-ratio="${ratio}">Add ${ratio}</button>`,
    );
    const splitterPrimaryRatioAction = splitterRatioButtons[0] || "";
    const splitterRatioOverflow = splitterRatioButtons.slice(1);
    const splitterDeleteToolbarAction = splitters.length
        ? `<button class="btn btn-inline btn-danger" data-splitter-delete="${splitters[splitters.length - 1].id}">Delete splitter</button>`
        : '<button class="btn btn-inline btn-danger" type="button" disabled title="No splitters to delete">Delete splitter</button>';
    const splitterButtons = `
      <div class="panel-actions panel-actions--mini">
        ${
            allowSplit
                ? `${splitterPrimaryRatioAction}${renderCabinetActionMenu(splitterRatioOverflow, "More ratios")}`
                : ""
        }
        ${splitterDeleteToolbarAction}
      </div>
      ${
          allowSplit
              ? ""
              : '<div class="small">Splitters are not allowed for this box type.</div>'
      }
    `;
    const splittersHtml = splitters.length
        ? splitters
              .map((splitter) => {
                  const portsHtml = renderSplitterPorts(splitter, {
                      includeInput: true,
                      closureId: closure.id,
                  });
                  const portCount = (splitter.ports || []).length;
                  const assignedCustomersHtml = isCustomerBox
                      ? renderSplitterCustomerAssignments(splitter, {
                            customerBox: true,
                        })
                      : (splitter.ports || [])
                            .filter((port) => Number(port.port_no) > 0)
                            .map((port) => {
                                const details = getPortCustomerDetails(port);
                                if (!details) {
                                    return "";
                                }
                                return `<div class="small">Port ${port.port_no}: ${escapeHtml(details.display)}</div>`;
                            })
                            .filter(Boolean)
                            .join("") ||
                        '<div class="small">No customer assignments yet.</div>';
                  const splitterRouteAction = `<button class="btn btn-inline" data-splitter-route="${splitter.id}" data-closure-id="${closure.id}" onclick="window.routeSplitterOutputs && window.routeSplitterOutputs(event, ${closure.id}, ${splitter.id})">Route outputs</button>`;
                  const splitterDeleteAction = `<button class="btn btn-inline btn-danger" data-splitter-delete="${splitter.id}">Delete splitter</button>`;
                  return `
            <div class="panel-frame">
              <div class="panel-strip">
                <span class="panel-strip__title">Splitter ${escapeHtml(splitter.ratio)}</span>
                <span class="panel-strip__meta">${portCount} ports</span>
              </div>
              <div class="panel-ports">${portsHtml}</div>
              ${assignedCustomersHtml}
              <div class="panel-actions panel-actions--mini">
                ${splitterRouteAction}
                ${splitterDeleteAction}
              </div>
            </div>
          `;
              })
              .join("")
        : '<div class="small">No splitters yet.</div>';

    const cardTitle = closure.name || `${labels.singular}-${closure.id}`;
    const splicePagePath = getCabinetSplicePagePath(closure.id);
    const splicePageAction = splicePagePath
        ? `<a class="btn btn-inline btn-ghost" href="${splicePagePath}" target="_blank" rel="noopener">Splice Page</a>`
        : `<button class="btn btn-inline btn-ghost" data-closure-splice-view="${closure.id}">Splice View</button>`;
    const manageFibersAction = `<button class="btn btn-inline" data-closure-fiber-add="${closure.id}">Manage Fibers</button>`;
    const deleteClosureAction = `<button class="btn btn-inline btn-danger" data-closure-delete="${closure.id}">Delete ${escapeHtml(
        labels.singular,
    )}</button>`;
    const overflowActions = [splicePageAction];
    const sortType = String(options.sortType || "").trim();
    const sortGroup = String(options.sortGroup || "").trim();
    const sortId =
        options.sortId === undefined || options.sortId === null
            ? ""
            : String(options.sortId);
    const sortAttrs =
        sortType && sortGroup && sortId
            ? ` data-sort-type="${escapeHtml(sortType)}" data-sort-id="${escapeHtml(
                  sortId,
              )}" data-sort-group="${escapeHtml(sortGroup)}" draggable="true"`
            : "";
    return `
      <article class="cabinet-card cabinet-card--closure" data-closure-id="${closure.id}"${sortAttrs} data-actionable="${
          isActionable ? "true" : "false"
      }">
        <div class="cabinet-card__head">
          <div>
            <div class="cabinet-card__title">${escapeHtml(cardTitle)} ${renderClosureTypeChip(closure.type)}</div>
          </div>
          <div class="cabinet-card__actions">
            <div class="cabinet-card__stats">Fibers: ${fibers.length} | Free: ${freeFiberCount} | Open outputs: ${openSplitterOutputCount}</div>
            ${manageFibersAction}
            ${deleteClosureAction}
            ${renderCabinetActionMenu(overflowActions)}
            <button class="cabinet-toggle cabinet-card__pin cabinet-pin-toggle" type="button" data-cabinet-pin data-cabinet-pin-target="card" aria-pressed="false" title="Pin box">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-map-pin"></use>
              </svg>
            </button>
            <button class="cabinet-toggle cabinet-card__collapse" type="button" data-cabinet-card-toggle aria-expanded="true" title="Collapse card">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-chevron-down"></use>
              </svg>
            </button>
          </div>
        </div>
        <div class="cabinet-card__hint">Type: ${escapeHtml(typeInfo.label)} - ${escapeHtml(typeInfo.hint)}</div>
        <div class="cabinet-card__body">
          <div class="odf-tray panel-frame cabinet-closure__scope">
            <div class="panel-strip panel-strip--fiber">
              <div class="panel-strip__title">${escapeHtml(labels.singular)} Layout</div>
              <div class="panel-strip__meta">Fibers: ${fibers.length}</div>
            </div>
            <div class="cabinet-closure__sections">
              <div class="cabinet-closure__section">
                <div class="section-title">Fibers</div>
                ${fiberViewsHtml}
              </div>
              <div class="cabinet-closure__section">
                <div class="section-title">Splitters</div>
                ${splitterButtons}
                ${splittersHtml}
              </div>
            </div>
          </div>
        </div>
      </article>
    `;
}

function getSplitterOutputPorts(splitter) {
    const ports = splitter?.ports || [];
    return ports
        .filter((port) => Number(port.port_no) > 0)
        .slice()
        .sort((a, b) => Number(a.port_no) - Number(b.port_no));
}

function renderCabinetWorkspace(options = {}) {
    const hint = String(options.hint || "").trim();
    const hintHtml = String(options.hintHtml || "").trim();
    const mainHtml = options.mainHtml || "";
    const connectCollapsed = !!cabinetConnectSidebarCollapsed;
    const connectSidebarLabel = connectCollapsed
        ? "Expand Connect Assistant sidebar"
        : "Collapse Connect Assistant sidebar";
    const connectToggleIcon = connectCollapsed ? ">" : "<";
    const actionableLabel = cabinetShowActionableOnly
        ? "Showing actionable only"
        : "Show actionable only";
    return `
      <div class="cabinet-workspace${
          connectCollapsed ? " is-connect-collapsed" : ""
      }" data-cabinet-workspace>
        <aside class="cabinet-workspace__tools${
            connectCollapsed ? " is-collapsed" : ""
        }" data-cabinet-connect-sidebar>
          <button class="cabinet-connect-sidebar__toggle" type="button" data-cabinet-connect-toggle aria-expanded="${
              connectCollapsed ? "false" : "true"
          }" aria-label="${connectSidebarLabel}" title="${connectSidebarLabel}">
            <span class="cabinet-connect-sidebar__toggle-icon" data-cabinet-connect-toggle-icon aria-hidden="true">${connectToggleIcon}</span>
            <span class="cabinet-connect-sidebar__toggle-label">Connect</span>
          </button>
          <div class="cabinet-workspace__tools-content">
            <section class="cabinet-tool-card">
              <div class="cabinet-tool-card__head">
                <h3>Connect Assistant</h3>
                <span class="chip">Click + drag</span>
              </div>
              <div class="small">Pick source and target ports, then connect. Drag-and-connect is still enabled in the cabinet.</div>
              <div class="cabinet-assistant__field">
                <label class="form-label" for="cabinet-connect-filter">Filter ports</label>
                <input id="cabinet-connect-filter" type="search" placeholder="Search by device or port" />
              </div>
              <div class="cabinet-assistant__field">
                <label class="form-label" for="cabinet-connect-source">Source port</label>
                <select id="cabinet-connect-source"></select>
                <button class="btn btn-inline btn-ghost" type="button" data-cabinet-connect-jump-source>Jump to source</button>
                <div class="small cabinet-assistant__reason" data-connect-source-reason hidden></div>
              </div>
              <div class="cabinet-assistant__field">
                <label class="form-label" for="cabinet-connect-target">Target port</label>
                <select id="cabinet-connect-target"></select>
                <button class="btn btn-inline btn-ghost" type="button" data-cabinet-connect-jump-target>Jump to target</button>
                <div class="small cabinet-assistant__reason" data-connect-target-reason hidden></div>
              </div>
              <div class="cabinet-assistant__actions">
                <button class="btn btn-inline" type="button" data-cabinet-connect-run>Connect selected</button>
                <button class="btn btn-inline btn-ghost" type="button" data-cabinet-connect-clear>Clear</button>
              </div>
              <div class="small cabinet-assistant__reason" data-connect-run-reason hidden></div>
              <div class="chip" data-connect-status>No port selected.</div>
            </section>
            <section class="cabinet-tool-card">
              <div class="cabinet-tool-card__head">
                <h3>Device Navigator</h3>
                <span class="chip">Quick jump</span>
              </div>
              <div class="cabinet-assistant__field">
                <label class="form-label" for="cabinet-navigator-search">Find device</label>
                <input id="cabinet-navigator-search" type="search" placeholder="Search OLT, ONU, ODF, box..." />
              </div>
              <div class="cabinet-nav__list" id="cabinet-navigator-list"></div>
            </section>
          </div>
        </aside>
        <div class="cabinet-workspace__main">
          ${
              hintHtml
                  ? `<div class="cabinet-hint">${hintHtml}</div>`
                  : hint
                    ? `<div class="cabinet-hint">${escapeHtml(hint)}</div>`
                  : ""
          }
          <div class="cabinet-context-bar" data-cabinet-context>
            <div class="cabinet-context-bar__item">
              <span class="cabinet-context-bar__label">Source</span>
              <span class="cabinet-context-bar__value" data-cabinet-context-source>Not selected</span>
            </div>
            <div class="cabinet-context-bar__item">
              <span class="cabinet-context-bar__label">Target</span>
              <span class="cabinet-context-bar__value" data-cabinet-context-target>Not selected</span>
            </div>
            <div class="cabinet-context-bar__item">
              <span class="cabinet-context-bar__label">Pending</span>
              <span class="cabinet-context-bar__value" data-cabinet-context-pending>None</span>
            </div>
            <div class="cabinet-context-bar__item">
              <span class="cabinet-context-bar__label">Action</span>
              <span class="cabinet-context-bar__value" data-cabinet-context-action>Choose source and target to connect.</span>
            </div>
          </div>
          <div class="cabinet-view-actions">
            <button class="btn btn-inline btn-ghost" type="button" data-cabinet-collapse-all>Collapse all</button>
            <button class="btn btn-inline btn-ghost" type="button" data-cabinet-expand-all>Expand all</button>
            <button class="btn btn-inline btn-ghost" type="button" data-cabinet-actionable-toggle aria-pressed="${
                cabinetShowActionableOnly ? "true" : "false"
            }">${actionableLabel}</button>
            <span class="small cabinet-view-actions__summary" data-cabinet-actionable-summary></span>
          </div>
          ${mainHtml}
        </div>
      </div>
    `;
}

function setCabinetConnectSidebarCollapsed(contentEl, collapsed) {
    if (!contentEl) {
        return;
    }
    const isCollapsed = !!collapsed;
    cabinetConnectSidebarCollapsed = isCollapsed;
    writeCabinetConnectSidebarState(isCollapsed);

    const workspace = contentEl.querySelector("[data-cabinet-workspace]");
    const sidebar = contentEl.querySelector("[data-cabinet-connect-sidebar]");
    const toggle = contentEl.querySelector("[data-cabinet-connect-toggle]");
    const icon = contentEl.querySelector("[data-cabinet-connect-toggle-icon]");

    if (workspace) {
        workspace.classList.toggle("is-connect-collapsed", isCollapsed);
    }
    if (sidebar) {
        sidebar.classList.toggle("is-collapsed", isCollapsed);
    }
    if (toggle) {
        const label = isCollapsed
            ? "Expand Connect Assistant sidebar"
            : "Collapse Connect Assistant sidebar";
        toggle.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
        toggle.setAttribute("aria-label", label);
        toggle.title = label;
    }
    if (icon) {
        icon.textContent = isCollapsed ? ">" : "<";
    }
}

function bindCabinetConnectSidebar(contentEl) {
    if (!contentEl) {
        return;
    }
    const toggle = contentEl.querySelector("[data-cabinet-connect-toggle]");
    if (!toggle) {
        return;
    }
    toggle.onclick = () => {
        setCabinetConnectSidebarCollapsed(
            contentEl,
            !cabinetConnectSidebarCollapsed,
        );
    };
    setCabinetConnectSidebarCollapsed(contentEl, cabinetConnectSidebarCollapsed);
}

function getCabinetCardNavigatorMeta(card) {
    if (!card || !card.dataset) {
        return null;
    }
    const idFrom = (value) => {
        const parsed = Number(value);
        return Number.isFinite(parsed) ? parsed : null;
    };
    const oltId = idFrom(card.dataset.cabinetOltId);
    const onuId = idFrom(card.dataset.cabinetOnuId);
    const odfId = idFrom(card.dataset.cabinetOdfId);
    const closureId = idFrom(card.dataset.closureId);
    const cableId = idFrom(card.dataset.cableId);

    let kind = "";
    let id = null;
    if (oltId !== null) {
        kind = "olt";
        id = oltId;
    } else if (onuId !== null) {
        kind = "onu";
        id = onuId;
    } else if (odfId !== null) {
        kind = "odf";
        id = odfId;
    } else if (closureId !== null) {
        kind = "closure";
        id = closureId;
    } else if (cableId !== null) {
        kind = "cable";
        id = cableId;
    } else {
        return null;
    }

    const typeLabels = {
        olt: "OLT",
        onu: "ONU",
        odf: "ODF",
        closure: "BOX",
        cable: "CABLE",
    };
    const kindLabel = typeLabels[kind] || "ASSET";
    const titleText =
        card.querySelector(".cabinet-card__title")?.textContent
            ?.replace(/\s+/g, " ")
            .trim() || `${kindLabel} ${id}`;
    const key = `${kind}:${id}`;
    return {
        key,
        id,
        kind,
        kindLabel,
        title: titleText,
        search: `${kindLabel} ${titleText} ${id}`.toLowerCase(),
        node: card,
    };
}

function getCabinetNavigatorItems(contentEl) {
    if (!contentEl) {
        return [];
    }
    const order = {
        olt: 1,
        onu: 2,
        odf: 3,
        closure: 4,
        cable: 5,
    };
    return Array.from(contentEl.querySelectorAll(".cabinet-card"))
        .filter((card) => !card.classList.contains("is-hidden-actionable"))
        .map((card) => getCabinetCardNavigatorMeta(card))
        .filter(Boolean)
        .sort((a, b) => {
            const aOrder = order[a.kind] || 99;
            const bOrder = order[b.kind] || 99;
            if (aOrder !== bOrder) {
                return aOrder - bOrder;
            }
            return a.title.localeCompare(b.title);
        });
}

function renderCabinetNavigatorList(contentEl) {
    if (!contentEl) {
        return;
    }
    const listEl = contentEl.querySelector("#cabinet-navigator-list");
    if (!listEl) {
        return;
    }
    const query = String(cabinetNavigatorFilter || "").trim().toLowerCase();
    const items = getCabinetNavigatorItems(contentEl).filter((item) =>
        query ? item.search.includes(query) : true,
    );
    if (!items.length) {
        listEl.innerHTML = '<div class="small">No matching devices.</div>';
        if (!query) {
            cabinetNavigatorAutoExpandQuery = "";
        }
        cabinetNavigatorActiveKey = "";
        return;
    }
    if (
        cabinetNavigatorActiveKey &&
        !items.some((item) => item.key === cabinetNavigatorActiveKey)
    ) {
        cabinetNavigatorActiveKey = "";
    }
    if (query && items.length && cabinetNavigatorAutoExpandQuery !== query) {
        cabinetNavigatorAutoExpandQuery = query;
        expandCabinetNode(items[0].node);
    } else if (!query) {
        cabinetNavigatorAutoExpandQuery = "";
    }
    listEl.innerHTML = items
        .map((item) => {
            const activeClass =
                item.key === cabinetNavigatorActiveKey ? " is-active" : "";
            return `<button class="cabinet-nav__item${activeClass}" type="button" data-nav-key="${escapeHtml(item.key)}">
              <span class="cabinet-nav__tag">${escapeHtml(item.kindLabel)}</span>
              <span class="cabinet-nav__label">${escapeHtml(item.title)}</span>
            </button>`;
        })
        .join("");
}

function highlightCabinetJumpTarget(node) {
    if (!node) {
        return;
    }
    const contentEl = document.getElementById("cabinet-content");
    if (contentEl) {
        contentEl
            .querySelectorAll(".cabinet-card.is-jump-target")
            .forEach((card) => card.classList.remove("is-jump-target"));
    }
    expandCabinetNode(node);
    node.classList.add("is-jump-target");
    if (cabinetJumpHighlightTimer) {
        window.clearTimeout(cabinetJumpHighlightTimer);
    }
    cabinetJumpHighlightTimer = window.setTimeout(() => {
        node.classList.remove("is-jump-target");
        cabinetJumpHighlightTimer = null;
    }, 1400);
}

function bindCabinetNavigator(contentEl) {
    if (!contentEl) {
        return;
    }
    const searchInput = contentEl.querySelector("#cabinet-navigator-search");
    const listEl = contentEl.querySelector("#cabinet-navigator-list");
    if (!searchInput || !listEl) {
        return;
    }
    searchInput.value = cabinetNavigatorFilter;
    searchInput.oninput = () => {
        cabinetNavigatorFilter = searchInput.value || "";
        renderCabinetNavigatorList(contentEl);
    };
    listEl.onclick = (event) => {
        const btn = event.target?.closest?.("[data-nav-key]");
        if (!btn || !listEl.contains(btn)) {
            return;
        }
        const key = btn.getAttribute("data-nav-key");
        if (!key) {
            return;
        }
        const item = getCabinetNavigatorItems(contentEl).find(
            (entry) => entry.key === key,
        );
        if (!item?.node) {
            return;
        }
        cabinetNavigatorActiveKey = key;
        renderCabinetNavigatorList(contentEl);
        item.node.scrollIntoView({ behavior: "smooth", block: "center" });
        highlightCabinetJumpTarget(item.node);
    };
    renderCabinetNavigatorList(contentEl);
}

function buildCabinetAssistantEndpoints(contentEl) {
    if (!contentEl) {
        return { list: [], byKey: new Map() };
    }
    const list = [];
    const byKey = new Map();
    const seen = new Set();
    const nodes = contentEl.querySelectorAll(
        ".odf-port[data-trace-type][data-trace-id]",
    );
    nodes.forEach((node) => {
        const data = getPortData(node);
        if (!data || !isConnectableType(data.type) || !Number.isFinite(data.id)) {
            return;
        }
        if (isOdfCableViewActive() && !isOdfCableEndpointAllowed(data.type)) {
            return;
        }
        const key = portKey(data.type, data.id);
        if (seen.has(key)) {
            return;
        }
        seen.add(key);
        const traceLabel =
            data.label ||
            node.getAttribute("data-trace-label") ||
            `${data.type} ${data.id}`;
        const cardTitle =
            node.closest(".cabinet-card")
                ?.querySelector(".cabinet-card__title")
                ?.textContent?.replace(/\s+/g, " ")
                .trim() || "";
        const label = cardTitle
            ? `${cardTitle} - ${traceLabel}`
            : traceLabel;
        const endpoint = {
            ...data,
            key,
            label,
            traceLabel,
            node,
            search: `${label} ${data.type} ${data.id}`.toLowerCase(),
        };
        list.push(endpoint);
        byKey.set(key, endpoint);
    });
    list.sort((a, b) => a.label.localeCompare(b.label));
    return { list, byKey };
}

function isAssistantEndpointAllowed(source, target) {
    if (!source || !target || !source.type || !target.type) {
        return false;
    }
    if (source.type === target.type && source.id === target.id) {
        return false;
    }
    if (isOdfCableViewActive() && !isOdfCablePairAllowed(source.type, target.type)) {
        return false;
    }
    const scopeError = getFiberConnectionScopeError(source, target);
    if (scopeError && !canAutoAssignFiber(source, target)) {
        return false;
    }
    if (!canAcceptConnection(source.type, source.id, target.type)) {
        return false;
    }
    if (!canAcceptConnection(target.type, target.id, source.type)) {
        return false;
    }
    return true;
}

function setSelectOptions(selectEl, options, placeholderText, selectedValue) {
    if (!selectEl) {
        return "";
    }
    const fragment = document.createDocumentFragment();
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = placeholderText;
    fragment.appendChild(placeholder);
    (options || []).forEach((entry) => {
        const option = document.createElement("option");
        option.value = entry.value;
        option.textContent = entry.label;
        fragment.appendChild(option);
    });
    selectEl.innerHTML = "";
    selectEl.appendChild(fragment);
    const hasSelected = (options || []).some(
        (entry) => entry.value === selectedValue,
    );
    selectEl.value = hasSelected ? selectedValue : "";
    return selectEl.value || "";
}

function setExpandedToggleState(toggles, expanded) {
    (toggles || []).forEach((btn) => {
        btn.setAttribute("aria-expanded", expanded ? "true" : "false");
    });
}

function expandCabinetNode(node) {
    if (!node) {
        return;
    }
    const card = node.closest(".cabinet-card");
    if (card) {
        card.classList.remove("is-collapsed");
        setExpandedToggleState(
            card.querySelectorAll("[data-cabinet-card-toggle], [data-cable-toggle]"),
            true,
        );
    }
    const section = node.closest(".cabinet-section");
    if (section) {
        section.classList.remove("is-collapsed");
        setExpandedToggleState(
            section.querySelectorAll("[data-cabinet-section-toggle]"),
            true,
        );
    }
    const fiberGroup = node.closest(".cabinet-fiber-group");
    if (fiberGroup) {
        fiberGroup.classList.remove("is-collapsed");
        setExpandedToggleState(
            fiberGroup.querySelectorAll("[data-tube-toggle]"),
            true,
        );
    }
    const tray = node.closest(".odf-tray");
    if (tray) {
        tray.classList.remove("is-collapsed");
        setExpandedToggleState(tray.querySelectorAll("[data-panel-toggle]"), true);
    }
}

function updateCabinetContextBar(contentEl, state = {}) {
    if (!contentEl) {
        return;
    }
    const sourceEl = contentEl.querySelector("[data-cabinet-context-source]");
    const targetEl = contentEl.querySelector("[data-cabinet-context-target]");
    const pendingEl = contentEl.querySelector("[data-cabinet-context-pending]");
    const actionEl = contentEl.querySelector("[data-cabinet-context-action]");
    if (!sourceEl || !targetEl || !pendingEl || !actionEl) {
        return;
    }

    const sourceText = state.sourceText || "Not selected";
    const targetText = state.targetText || "Not selected";
    const pendingText = pendingConnection
        ? formatEndpointLabel(
              pendingConnection.type,
              pendingConnection.id,
              pendingConnection.label,
          )
        : "None";
    const actionText = state.actionText || "Choose source and target to connect.";

    sourceEl.textContent = sourceText;
    targetEl.textContent = targetText;
    pendingEl.textContent = pendingText;
    actionEl.textContent = actionText;
}

function applyCabinetActionableFilter(contentEl) {
    if (!contentEl) {
        return;
    }
    const cards = Array.from(
        contentEl.querySelectorAll(".cabinet-card[data-actionable]"),
    );
    let visible = 0;
    cards.forEach((card) => {
        const actionable =
            String(card.getAttribute("data-actionable") || "")
                .trim()
                .toLowerCase() === "true";
        const hidden = cabinetShowActionableOnly && !actionable;
        card.classList.toggle("is-hidden-actionable", hidden);
        if (!hidden) {
            visible += 1;
        }
    });

    contentEl.querySelectorAll(".cabinet-section").forEach((section) => {
        const cardsInSection = Array.from(
            section.querySelectorAll(".cabinet-card[data-actionable]"),
        );
        if (!cardsInSection.length) {
            section.classList.remove("is-hidden-actionable-section");
            return;
        }
        const visibleInSection = cardsInSection.some(
            (card) => !card.classList.contains("is-hidden-actionable"),
        );
        section.classList.toggle(
            "is-hidden-actionable-section",
            cabinetShowActionableOnly && !visibleInSection,
        );
    });

    const toggleBtn = contentEl.querySelector("[data-cabinet-actionable-toggle]");
    if (toggleBtn) {
        toggleBtn.setAttribute("aria-pressed", cabinetShowActionableOnly ? "true" : "false");
        toggleBtn.textContent = cabinetShowActionableOnly
            ? "Showing actionable only"
            : "Show actionable only";
    }
    const summaryEl = contentEl.querySelector("[data-cabinet-actionable-summary]");
    if (summaryEl) {
        summaryEl.textContent = cabinetShowActionableOnly
            ? `${visible} actionable card${visible === 1 ? "" : "s"} shown`
            : `${cards.length} card${cards.length === 1 ? "" : "s"} total`;
    }
}

function scrollToCabinetEndpoint(contentEl, endpoint) {
    if (!contentEl || !endpoint) {
        return;
    }
    const selector = `.odf-port[data-trace-type="${endpoint.type}"][data-trace-id="${endpoint.id}"]`;
    const node = contentEl.querySelector(selector);
    if (!node) {
        return;
    }
    expandCabinetNode(node);
    node.scrollIntoView({ behavior: "smooth", block: "center" });
    node.classList.add("is-jump-target-port");
    window.setTimeout(() => {
        node.classList.remove("is-jump-target-port");
    }, 1200);
}

function refreshCabinetConnectAssistant(contentEl) {
    if (!contentEl) {
        return;
    }
    const filterInput = contentEl.querySelector("#cabinet-connect-filter");
    const sourceSelect = contentEl.querySelector("#cabinet-connect-source");
    const targetSelect = contentEl.querySelector("#cabinet-connect-target");
    const sourceJumpBtn = contentEl.querySelector(
        "[data-cabinet-connect-jump-source]",
    );
    const targetJumpBtn = contentEl.querySelector(
        "[data-cabinet-connect-jump-target]",
    );
    const runBtn = contentEl.querySelector("[data-cabinet-connect-run]");
    const statusEl = contentEl.querySelector("[data-connect-status]");
    const sourceReasonEl = contentEl.querySelector("[data-connect-source-reason]");
    const targetReasonEl = contentEl.querySelector("[data-connect-target-reason]");
    const runReasonEl = contentEl.querySelector("[data-connect-run-reason]");
    if (!sourceSelect || !targetSelect) {
        return;
    }
    if (filterInput && filterInput.value !== cabinetAssistantFilter) {
        filterInput.value = cabinetAssistantFilter;
    }

    const query = String(cabinetAssistantFilter || "").trim().toLowerCase();
    const { list, byKey } = buildCabinetAssistantEndpoints(contentEl);
    const sourceCandidates = list.filter((entry) => {
        if (!canSelectEndpoint(entry.type, entry.id)) {
            return false;
        }
        return query ? entry.search.includes(query) : true;
    });
    if (query && sourceCandidates.length) {
        expandCabinetNode(sourceCandidates[0].node);
    }

    let nextSourceKey = cabinetAssistantSourceKey || "";
    if (!nextSourceKey && pendingConnection) {
        const pendingKey = portKey(pendingConnection.type, pendingConnection.id);
        if (sourceCandidates.some((entry) => entry.key === pendingKey)) {
            nextSourceKey = pendingKey;
        }
    }
    nextSourceKey = setSelectOptions(
        sourceSelect,
        sourceCandidates.map((entry) => ({
            value: entry.key,
            label: entry.label,
        })),
        sourceCandidates.length
            ? "Choose source port"
            : "No available source ports",
        nextSourceKey,
    );
    cabinetAssistantSourceKey = nextSourceKey;
    const selectedSource = byKey.get(cabinetAssistantSourceKey) || null;

    const targetCandidates = selectedSource
        ? list.filter((entry) => {
              if (!isAssistantEndpointAllowed(selectedSource, entry)) {
                  return false;
              }
              return query ? entry.search.includes(query) : true;
          })
        : [];
    const nextTargetKey = setSelectOptions(
        targetSelect,
        targetCandidates.map((entry) => ({
            value: entry.key,
            label: entry.label,
        })),
        selectedSource
            ? targetCandidates.length
                ? "Choose target port"
                : "No valid target ports"
            : "Choose source first",
        cabinetAssistantTargetKey,
    );
    cabinetAssistantTargetKey = nextTargetKey;
    const selectedTarget = byKey.get(cabinetAssistantTargetKey) || null;

    let runDisabledReason = "";
    if (!selectedSource) {
        runDisabledReason = sourceCandidates.length
            ? "Pick a source port first."
            : "No source ports are available.";
    } else if (!selectedTarget) {
        runDisabledReason = targetCandidates.length
            ? "Pick a target port to continue."
            : "No valid targets for the selected source.";
    }

    if (runBtn) {
        runBtn.disabled = !(selectedSource && selectedTarget);
        runBtn.title = runDisabledReason || "Connect selected ports";
    }
    if (sourceJumpBtn) {
        sourceJumpBtn.disabled = !selectedSource;
        sourceJumpBtn.title = selectedSource
            ? "Jump to source"
            : "Select a source to enable jump";
    }
    if (targetJumpBtn) {
        targetJumpBtn.disabled = !selectedTarget;
        targetJumpBtn.title = selectedTarget
            ? "Jump to target"
            : "Select a target to enable jump";
    }
    if (sourceReasonEl) {
        const message = selectedSource
            ? ""
            : sourceCandidates.length
              ? "Select a source to enable jump."
              : "No source ports available.";
        sourceReasonEl.textContent = message;
        sourceReasonEl.hidden = !message;
    }
    if (targetReasonEl) {
        const message = selectedTarget
            ? ""
            : selectedSource
              ? targetCandidates.length
                  ? "Choose a target from the list."
                  : "No valid targets for this source."
              : "Choose source first.";
        targetReasonEl.textContent = message;
        targetReasonEl.hidden = !message;
    }
    if (runReasonEl) {
        runReasonEl.textContent = runDisabledReason;
        runReasonEl.hidden = !runDisabledReason;
    }
    if (statusEl) {
        if (!selectedSource && !sourceCandidates.length) {
            statusEl.textContent =
                "No source ports are available. Disconnect or free a port first.";
        } else if (!selectedSource) {
            statusEl.textContent =
                "Pick source and target ports, or drag directly between ports.";
        } else if (!selectedTarget) {
            statusEl.textContent = `Source: ${formatEndpointLabel(
                selectedSource.type,
                selectedSource.id,
                selectedSource.traceLabel,
            )}`;
        } else {
            statusEl.textContent = `Ready: ${formatEndpointLabel(
                selectedSource.type,
                selectedSource.id,
                selectedSource.traceLabel,
            )} -> ${formatEndpointLabel(
                selectedTarget.type,
                selectedTarget.id,
                selectedTarget.traceLabel,
            )}`;
        }
    }
    updateCabinetContextBar(contentEl, {
        sourceText: selectedSource
            ? formatEndpointLabel(
                  selectedSource.type,
                  selectedSource.id,
                  selectedSource.traceLabel,
              )
            : "Not selected",
        targetText: selectedTarget
            ? formatEndpointLabel(
                  selectedTarget.type,
                  selectedTarget.id,
                  selectedTarget.traceLabel,
              )
            : "Not selected",
        actionText:
            runDisabledReason ||
            "Ready to connect selected source and target.",
    });
}

function bindCabinetConnectAssistant(contentEl) {
    if (!contentEl) {
        return;
    }
    const filterInput = contentEl.querySelector("#cabinet-connect-filter");
    const sourceSelect = contentEl.querySelector("#cabinet-connect-source");
    const targetSelect = contentEl.querySelector("#cabinet-connect-target");
    const sourceJumpBtn = contentEl.querySelector(
        "[data-cabinet-connect-jump-source]",
    );
    const targetJumpBtn = contentEl.querySelector(
        "[data-cabinet-connect-jump-target]",
    );
    const runBtn = contentEl.querySelector("[data-cabinet-connect-run]");
    const clearBtn = contentEl.querySelector("[data-cabinet-connect-clear]");
    if (!sourceSelect || !targetSelect || !runBtn || !clearBtn) {
        return;
    }

    if (filterInput) {
        filterInput.value = cabinetAssistantFilter;
        filterInput.oninput = () => {
            cabinetAssistantFilter = filterInput.value || "";
            refreshCabinetConnectAssistant(contentEl);
        };
    }

    sourceSelect.onchange = () => {
        cabinetAssistantSourceKey = sourceSelect.value || "";
        cabinetAssistantTargetKey = "";
        clearPendingConnection();
        refreshCabinetConnectAssistant(contentEl);
    };
    targetSelect.onchange = () => {
        cabinetAssistantTargetKey = targetSelect.value || "";
        refreshCabinetConnectAssistant(contentEl);
    };

    if (sourceJumpBtn) {
        sourceJumpBtn.onclick = () => {
            const { byKey } = buildCabinetAssistantEndpoints(contentEl);
            const endpoint = byKey.get(cabinetAssistantSourceKey);
            if (!endpoint) {
                return;
            }
            scrollToCabinetEndpoint(contentEl, endpoint);
        };
    }
    if (targetJumpBtn) {
        targetJumpBtn.onclick = () => {
            const { byKey } = buildCabinetAssistantEndpoints(contentEl);
            const endpoint = byKey.get(cabinetAssistantTargetKey);
            if (!endpoint) {
                return;
            }
            scrollToCabinetEndpoint(contentEl, endpoint);
        };
    }

    clearBtn.onclick = () => {
        cabinetAssistantSourceKey = "";
        cabinetAssistantTargetKey = "";
        clearPendingConnection();
        refreshCabinetConnectAssistant(contentEl);
    };

    runBtn.onclick = async () => {
        const { byKey } = buildCabinetAssistantEndpoints(contentEl);
        const source = byKey.get(cabinetAssistantSourceKey);
        const target = byKey.get(cabinetAssistantTargetKey);
        if (!source || !target) {
            refreshCabinetConnectAssistant(contentEl);
            return;
        }
        const originalLabel = runBtn.textContent;
        runBtn.disabled = true;
        runBtn.textContent = "Connecting...";
        try {
            clearPendingConnection();
            await handleConnectClick(
                source.type,
                source.id,
                source.traceLabel,
                source.closureId,
            );
            if (
                !pendingConnection ||
                pendingConnection.type !== source.type ||
                pendingConnection.id !== source.id
            ) {
                return;
            }
            await handleConnectClick(
                target.type,
                target.id,
                target.traceLabel,
                target.closureId,
            );
            cabinetAssistantTargetKey = "";
        } finally {
            runBtn.textContent = originalLabel;
            refreshCabinetConnectAssistant(contentEl);
        }
    };

    refreshCabinetConnectAssistant(contentEl);
}

function bindCabinetWorkspaceTools(contentEl) {
    if (!contentEl) {
        return;
    }
    bindCabinetPinActions(contentEl);
    bindCabinetViewActions(contentEl);
    bindCabinetConnectSidebar(contentEl);
    bindCabinetConnectAssistant(contentEl);
    bindCabinetNavigator(contentEl);
    const contextKey = getCabinetCollapseContextKey(contentEl);
    if (contextKey) {
        cabinetCollapseContextKey = contextKey;
        contentEl.dataset.cabinetCollapseContextKey = contextKey;
    } else {
        delete contentEl.dataset.cabinetCollapseContextKey;
    }
    applyCabinetPinState(contentEl);
    const restored = restoreCabinetCollapseState(contentEl);
    if (restored) {
        cabinetInitialCollapseDone = true;
        return;
    }
    if (!cabinetInitialCollapseDone) {
        setCabinetCollapsedState(contentEl, true);
        cabinetInitialCollapseDone = true;
    }
}

function refreshCabinetWorkspaceTools() {
    const contentEl = document.getElementById("cabinet-content");
    if (!contentEl) {
        return;
    }
    const navSearchInput = contentEl.querySelector("#cabinet-navigator-search");
    if (navSearchInput && navSearchInput.value !== cabinetNavigatorFilter) {
        navSearchInput.value = cabinetNavigatorFilter;
    }
    applyCabinetActionableFilter(contentEl);
    refreshCabinetConnectAssistant(contentEl);
    renderCabinetNavigatorList(contentEl);
}

function setCabinetCollapsedState(contentEl, collapsed, options = {}) {
    if (!contentEl) {
        return;
    }
    const shouldPersist = options.persist !== false;
    const isCollapsed = !!collapsed;
    contentEl.querySelectorAll("[data-cabinet-section-toggle]").forEach((btn) => {
        const section = btn.closest(".cabinet-section");
        if (!section) {
            return;
        }
        section.classList.toggle("is-collapsed", isCollapsed);
        btn.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
    });
    contentEl
        .querySelectorAll("[data-cabinet-card-toggle], [data-cable-toggle]")
        .forEach((btn) => {
            const card = btn.closest(".cabinet-card");
            if (!card) {
                return;
            }
            card.classList.toggle("is-collapsed", isCollapsed);
            btn.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
        });
    contentEl.querySelectorAll("[data-tube-toggle]").forEach((btn) => {
        const group = btn.closest(".cabinet-fiber-group");
        if (!group) {
            return;
        }
        group.classList.toggle("is-collapsed", isCollapsed);
        btn.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
    });
    contentEl.querySelectorAll("[data-panel-toggle]").forEach((btn) => {
        const panel = btn.closest(".odf-tray");
        if (!panel) {
            return;
        }
        panel.classList.toggle("is-collapsed", isCollapsed);
        btn.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
    });
    contentEl
        .querySelectorAll("[data-splitter-customers-toggle]")
        .forEach((btn) => {
            const panel = btn.closest(".splitter-customers");
            if (!panel) {
                return;
            }
            panel.classList.toggle("is-collapsed", isCollapsed);
            btn.setAttribute("aria-expanded", isCollapsed ? "false" : "true");
        });
    schedulePortWireRender();
    if (shouldPersist) {
        persistCabinetCollapseState(contentEl);
    }
}

function bindCabinetViewActions(contentEl) {
    if (!contentEl) {
        return;
    }
    const collapseAllBtn = contentEl.querySelector("[data-cabinet-collapse-all]");
    const expandAllBtn = contentEl.querySelector("[data-cabinet-expand-all]");
    const actionableToggleBtn = contentEl.querySelector(
        "[data-cabinet-actionable-toggle]",
    );
    if (collapseAllBtn) {
        collapseAllBtn.onclick = () => setCabinetCollapsedState(contentEl, true);
    }
    if (expandAllBtn) {
        expandAllBtn.onclick = () => setCabinetCollapsedState(contentEl, false);
    }
    if (actionableToggleBtn) {
        actionableToggleBtn.onclick = () => {
            cabinetShowActionableOnly = !cabinetShowActionableOnly;
            applyCabinetActionableFilter(contentEl);
            renderCabinetNavigatorList(contentEl);
        };
    }
    applyCabinetActionableFilter(contentEl);
}

function renderCabinetSection(title, count, bodyHtml, className = "") {
    const sectionClass = ["cabinet-section", className].filter(Boolean).join(" ");
    return `
      <section class="${sectionClass}">
        <div class="cabinet-section__head">
          <h3>${escapeHtml(title)}</h3>
          <div class="cabinet-section__controls">
            <span class="chip">${count} total</span>
            <button class="cabinet-toggle cabinet-toggle--mini cabinet-section__toggle" type="button" data-cabinet-section-toggle aria-expanded="true" title="Collapse section">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-chevron-down"></use>
              </svg>
            </button>
          </div>
        </div>
        <div class="cabinet-section__body">
          ${bodyHtml}
        </div>
      </section>
    `;
}

function renderCabinetModal(site) {
    const modal = document.getElementById("cabinet-modal");
    const titleEl = document.getElementById("cabinet-title");
    const eyebrowEl = document.getElementById("cabinet-eyebrow");
    const metaEl = document.getElementById("cabinet-meta");
    const contentEl = document.getElementById("cabinet-content");
    if (!modal || !titleEl || !metaEl || !contentEl || !site) {
        return;
    }

    const odfs = site.odfs || [];
    const olts = site.olts || [];
    const onus = site.onus || [];
    const cables = site.cables || [];
    const cableCards = cables.length
        ? cables
              .map((cable) => renderCableCabinetCard(cable))
              .join("")
        : '<div class="small">No cables connected to this site.</div>';
    const odfCards = odfs.length
        ? odfs.map((odf) => renderOdfCabinetCard(odf)).join("")
        : '<div class="small">No ODFs yet.</div>';
    const oltCards = olts.length
        ? olts.map((olt) => renderOltCabinetCard(olt)).join("")
        : '<div class="small">No OLTs yet.</div>';
    const onuCards = onus.length
        ? onus.map((onu) => renderOnuCabinetCard(onu)).join("")
        : '<div class="small">No ONUs yet.</div>';

    titleEl.textContent = site.name || `Site ${site.id}`;
    if (eyebrowEl) {
        eyebrowEl.textContent = "Site Cabinet View";
    }
    metaEl.innerHTML = `
      <div class="cabinet-meta__item">ID: ${site.id}</div>
      <div class="cabinet-meta__item">Type: ${escapeHtml(site.type)}</div>
      <div class="cabinet-meta__item">Cables: ${cables.length}</div>
      <div class="cabinet-meta__item">ODFs: ${odfs.length}</div>
      <div class="cabinet-meta__item">OLTs: ${olts.length}</div>
      <div class="cabinet-meta__item">ONUs: ${onus.length}</div>
    `;

    const gridClass = cables.length
        ? "cabinet-grid cabinet-grid--with-cables"
        : "cabinet-grid";
    const cableSection = cables.length
        ? renderCabinetSection(
              "3) Cable Terminations",
              cables.length,
              cableCards,
              "cabinet-section--cable",
          )
        : "";
    const flowSteps = [
        '<span class="chip">1) OLT (Start)</span>',
        '<span class="cabinet-flow-order__arrow" aria-hidden="true"><-</span>',
        '<span class="chip">2) ODF</span>',
    ];
    if (cables.length) {
        flowSteps.push(
            '<span class="cabinet-flow-order__arrow" aria-hidden="true"><-</span>',
        );
        flowSteps.push('<span class="chip">3) Cable</span>');
    }
    const flowOrderHtml = `
      <div class="cabinet-flow-order" aria-label="Order right to left: first OLT, then ODF, then cable">
        <span class="cabinet-flow-order__label">Order (right to left):</span>
        ${flowSteps.join("")}
      </div>
    `;

    const mainHtml = `
      ${flowOrderHtml}
      <div class="${gridClass}">
        ${cableSection}
        ${renderCabinetSection("2) ODF Cabinets", odfs.length, odfCards)}
        ${renderCabinetSection(
            "1) OLT Frames (Start)",
            olts.length,
            oltCards,
            "cabinet-section--olt",
        )}
        ${renderCabinetSection(
            "ONUs",
            onus.length,
            onuCards,
            "cabinet-section--onu",
        )}
      </div>
    `;
    contentEl.innerHTML = renderCabinetWorkspace({
        hint: "Drag panel headers to reorder. Drag between ports to connect, or use Connect Assistant for distant devices. Right-click a connected port to disconnect.",
        mainHtml,
    });

    applyCabinetSortStorage(contentEl, ["cable", "cable-tube"]);
    clearCabinetWireScope();
    clearCabinetWireObserver();
    observeCabinetWires(contentEl);
    armCabinetWireScope(contentEl);
    bindCabinetWireScopes(contentEl);
    bindCabinetSortHandlers(contentEl);
    bindTraceHandlers(contentEl, { connectDrag: true });
    bindCabinetPanelActions(contentEl, site);
    bindCabinetCollapseActions(contentEl);
    bindCableTraceHandlers(contentEl);
    void hydrateCableTraceRows(contentEl);
    updatePortDragState();
    bindCabinetWorkspaceTools(contentEl);
    schedulePortWireRender();
}

function renderCableOdfCabinetModal(site) {
    const modal = document.getElementById("cabinet-modal");
    const titleEl = document.getElementById("cabinet-title");
    const eyebrowEl = document.getElementById("cabinet-eyebrow");
    const metaEl = document.getElementById("cabinet-meta");
    const contentEl = document.getElementById("cabinet-content");
    if (!modal || !titleEl || !metaEl || !contentEl || !site) {
        return;
    }

    const odfs = site.odfs || [];
    const cables = site.cables || [];
    const odfCards = odfs.length
        ? odfs.map((odf) => renderOdfCabinetCard(odf)).join("")
        : '<div class="small">No ODFs yet.</div>';
    const cableCards = cables.length
        ? cables.map((cable) => renderCableCabinetCard(cable)).join("")
        : '<div class="small">No cables connected to this site.</div>';

    titleEl.textContent = site.name || `Site ${site.id}`;
    if (eyebrowEl) {
        eyebrowEl.textContent = "ODF + Cable View";
    }
    metaEl.innerHTML = `
      <div class="cabinet-meta__item">ID: ${site.id}</div>
      <div class="cabinet-meta__item">Type: ${escapeHtml(site.type)}</div>
      <div class="cabinet-meta__item">Cables: ${cables.length}</div>
      <div class="cabinet-meta__item">ODFs: ${odfs.length}</div>
    `;

    const gridClass = cables.length
        ? "cabinet-grid cabinet-grid--odf-cable"
        : "cabinet-grid";
    const cableSection = cables.length
        ? renderCabinetSection(
              "Cable Terminations",
              cables.length,
              cableCards,
              "cabinet-section--cable",
          )
        : "";

    const mainHtml = `
      <div class="${gridClass}">
        ${cableSection}
        ${renderCabinetSection("ODF Cabinets", odfs.length, odfCards)}
      </div>
    `;
    contentEl.innerHTML = renderCabinetWorkspace({
        hint: "Connect fibers to ODF ports by drag-and-drop or with Connect Assistant. Right-click a connected port to disconnect.",
        mainHtml,
    });

    applyCabinetSortStorage(contentEl, ["cable", "cable-tube"]);
    clearCabinetWireScope();
    clearCabinetWireObserver();
    observeCabinetWires(contentEl);
    armCabinetWireScope(contentEl);
    bindCabinetWireScopes(contentEl);
    bindCabinetSortHandlers(contentEl);
    bindTraceHandlers(contentEl, { connectDrag: true });
    bindCabinetPanelActions(contentEl, site);
    bindCabinetCollapseActions(contentEl);
    updatePortDragState();
    bindCabinetWorkspaceTools(contentEl);
    schedulePortWireRender();
}

function renderOnuOltCabinetModal(site) {
    const modal = document.getElementById("cabinet-modal");
    const titleEl = document.getElementById("cabinet-title");
    const eyebrowEl = document.getElementById("cabinet-eyebrow");
    const metaEl = document.getElementById("cabinet-meta");
    const contentEl = document.getElementById("cabinet-content");
    if (!modal || !titleEl || !metaEl || !contentEl || !site) {
        return;
    }

    const olts = site.olts || [];
    const onus = site.onus || [];
    const oltCards = olts.length
        ? olts.map((olt) => renderOltCabinetCard(olt)).join("")
        : '<div class="small">No OLTs yet.</div>';
    const onuCards = onus.length
        ? onus.map((onu) => renderOnuCabinetCard(onu)).join("")
        : '<div class="small">No ONUs yet.</div>';

    titleEl.textContent = site.name || `Site ${site.id}`;
    if (eyebrowEl) {
        eyebrowEl.textContent = "OLT + ONU View";
    }
    metaEl.innerHTML = `
      <div class="cabinet-meta__item">ID: ${site.id}</div>
      <div class="cabinet-meta__item">Type: ${escapeHtml(site.type)}</div>
      <div class="cabinet-meta__item">OLTs: ${olts.length}</div>
      <div class="cabinet-meta__item">ONUs: ${onus.length}</div>
    `;

    const mainHtml = `
      <div class="cabinet-grid">
        ${renderCabinetSection(
            "OLT Frames",
            olts.length,
            oltCards,
            "cabinet-section--olt",
        )}
        ${renderCabinetSection(
            "ONUs",
            onus.length,
            onuCards,
            "cabinet-section--onu",
        )}
      </div>
    `;
    contentEl.innerHTML = renderCabinetWorkspace({
        hint: "Focused site view for OLT and ONU assets. Drag between ports to connect, or use Connect Assistant.",
        mainHtml,
    });

    clearCabinetWireScope();
    clearCabinetWireObserver();
    observeCabinetWires(contentEl);
    armCabinetWireScope(contentEl);
    bindCabinetWireScopes(contentEl);
    bindCabinetSortHandlers(contentEl);
    bindTraceHandlers(contentEl, { connectDrag: true });
    bindCabinetPanelActions(contentEl, site);
    bindCabinetCollapseActions(contentEl);
    updatePortDragState();
    bindCabinetWorkspaceTools(contentEl);
    schedulePortWireRender();
}

function getClosureStats(closures) {
    return (closures || []).reduce(
        (totals, closure) => {
            const fibers = closure.fibers || [];
            const splitters = closure.splitters || [];
            totals.fibers += fibers.length;
            totals.splitters += splitters.length;
            totals.ports += splitters.reduce(
                (sum, splitter) => sum + (splitter.ports || []).length,
                0,
            );
            return totals;
        },
        { fibers: 0, splitters: 0, ports: 0 },
    );
}

function getShortestCabinetLayerColumnIndex(columns) {
    let shortestIndex = 0;
    let shortestCount = Number.POSITIVE_INFINITY;
    columns.forEach((column, index) => {
        const count = Array.isArray(column?.items) ? column.items.length : 0;
        if (count < shortestCount) {
            shortestCount = count;
            shortestIndex = index;
        }
    });
    return shortestIndex;
}

function resolveCabinetLayerColumns(items, baseSortGroup, columnCount = 3) {
    const count = Math.max(1, Number(columnCount) || 1);
    const columns = Array.from({ length: count }, (_, index) => ({
        group: `${baseSortGroup}-col-${index + 1}`,
        items: [],
    }));
    const normalizedItems = (items || []).filter(
        (item) => item && item.sortId && typeof item.renderCard === "function",
    );
    if (!normalizedItems.length) {
        return columns;
    }

    const storage = readCabinetSortStorage();
    const legacyBaseSortGroup = baseSortGroup.endsWith("-frame-1")
        ? baseSortGroup.slice(0, -"-frame-1".length)
        : "";
    const itemMap = new Map();
    normalizedItems.forEach((item) => {
        itemMap.set(String(item.sortId), item);
    });
    const assigned = new Set();
    const placeItem = (sortId, columnIndex) => {
        const key = String(sortId || "");
        if (!key || assigned.has(key)) {
            return;
        }
        const item = itemMap.get(key);
        if (!item) {
            return;
        }
        columns[columnIndex].items.push(item);
        assigned.add(key);
    };

    columns.forEach((column, index) => {
        let storedOrder = storage[`asset-layer:${column.group}`];
        if (!Array.isArray(storedOrder) && legacyBaseSortGroup) {
            storedOrder =
                storage[
                    `asset-layer:${legacyBaseSortGroup}-col-${index + 1}`
                ];
        }
        if (!Array.isArray(storedOrder)) {
            return;
        }
        storedOrder.forEach((sortId) => placeItem(sortId, index));
    });

    let legacyOrder = storage[`asset-layer:${baseSortGroup}`];
    if (!Array.isArray(legacyOrder) && legacyBaseSortGroup) {
        legacyOrder = storage[`asset-layer:${legacyBaseSortGroup}`];
    }
    if (Array.isArray(legacyOrder)) {
        legacyOrder.forEach((sortId) => {
            placeItem(sortId, getShortestCabinetLayerColumnIndex(columns));
        });
    }

    normalizedItems.forEach((item) => {
        placeItem(item.sortId, getShortestCabinetLayerColumnIndex(columns));
    });

    return columns;
}

function renderCabinetLayerSectionBody(items, options = {}) {
    const baseSortGroup = String(options.baseSortGroup || "").trim();
    const layerContext = String(options.layerContext || baseSortGroup).trim();
    const emptyMessage = String(options.emptyMessage || "No layers yet.");
    const columnCount = Math.max(1, Number(options.columnCount) || 3);
    if (!baseSortGroup) {
        return `<div class="small">${escapeHtml(emptyMessage)}</div>`;
    }

    const columns = resolveCabinetLayerColumns(items, baseSortGroup, columnCount);
    const totalCount = columns.reduce(
        (sum, column) => sum + (Array.isArray(column?.items) ? column.items.length : 0),
        0,
    );
    if (!totalCount) {
        return `<div class="small">${escapeHtml(emptyMessage)}</div>`;
    }

    const escapedContext = escapeHtml(layerContext);
    return columns
        .map((column) => {
            const cardsHtml = column.items
                .map((item) => item.renderCard(column.group))
                .join("");
            return `
              <div class="cabinet-layer-column" data-layer-column data-layer-context="${escapedContext}" data-layer-group="${escapeHtml(
                  column.group,
              )}">
                ${cardsHtml}
              </div>
            `;
        })
        .join("");
}

function resolveCabinetLayerFrames(items, baseSortGroup) {
    const normalizedItems = (items || []).filter(
        (item) => item && item.sortId && typeof item.renderCard === "function",
    );
    if (!normalizedItems.length) {
        return [
            {
                index: 1,
                baseSortGroup: `${baseSortGroup}-frame-1`,
                items: [],
            },
        ];
    }

    const itemMap = new Map();
    normalizedItems.forEach((item) => {
        itemMap.set(String(item.sortId), item);
    });

    const closureIds = normalizedItems
        .filter((item) => String(item.kind || "") === "closure")
        .map((item) => String(item.sortId));
    const defaultFrameById = new Map();
    closureIds.forEach((sortId, index) => {
        defaultFrameById.set(sortId, index + 1);
    });
    const frameCount = Math.max(1, closureIds.length);
    const frames = Array.from({ length: frameCount }, (_, index) => ({
        index: index + 1,
        baseSortGroup: `${baseSortGroup}-frame-${index + 1}`,
        items: [],
    }));

    const parseFrameIndex = (group) => {
        const normalizedGroup = String(group || "").trim();
        if (!normalizedGroup) {
            return null;
        }
        const framePrefix = `${baseSortGroup}-frame-`;
        if (normalizedGroup.startsWith(framePrefix)) {
            const tail = normalizedGroup.slice(framePrefix.length);
            const frameToken = tail.split("-")[0];
            const frameIndex = Number(frameToken);
            if (Number.isFinite(frameIndex) && frameIndex > 0) {
                return frameIndex;
            }
            return null;
        }
        if (
            normalizedGroup.startsWith(`${baseSortGroup}-col-`) ||
            normalizedGroup === baseSortGroup
        ) {
            return 1;
        }
        return null;
    };

    const storage = readCabinetSortStorage();
    const frameAssignmentsById = new Map();
    const storageEntries = Object.entries(storage || {})
        .filter(
            ([key, order]) =>
                key.startsWith("asset-layer:") &&
                Array.isArray(order) &&
                order.length > 0,
        )
        .map(([key, order]) => {
            const group = key.slice("asset-layer:".length);
            const frameIndex = parseFrameIndex(group);
            if (!Number.isFinite(frameIndex)) {
                return null;
            }
            return { frameIndex, order };
        })
        .filter(Boolean);
    storageEntries.forEach((entry) => {
        const frameIndex = Math.min(
            Math.max(1, Number(entry.frameIndex) || 1),
            frameCount,
        );
        entry.order.forEach((sortId) => {
            const itemId = String(sortId || "").trim();
            if (!itemId || !itemMap.has(itemId)) {
                return;
            }
            const item = itemMap.get(itemId);
            if (String(item?.kind || "") === "closure") {
                return;
            }
            if (!frameAssignmentsById.has(itemId)) {
                frameAssignmentsById.set(itemId, new Set());
            }
            frameAssignmentsById.get(itemId).add(frameIndex);
        });
    });

    normalizedItems.forEach((item) => {
        const sortId = String(item.sortId || "");
        const assignedFrames = frameAssignmentsById.get(sortId);
        if (String(item.kind || "") !== "closure") {
            let itemFrameIndexes =
                assignedFrames && assignedFrames.size
                    ? Array.from(assignedFrames)
                          .map((frameIndex) => Number(frameIndex))
                          .filter(
                              (frameIndex) =>
                                  Number.isFinite(frameIndex) && frameIndex > 0,
                          )
                          .sort((a, b) => a - b)
                    : [];

            if (item.mirrorAcrossTwoFrames && frameCount === 2 && itemFrameIndexes.length < 2) {
                itemFrameIndexes = [1, 2];
            }

            if (itemFrameIndexes.length) {
                itemFrameIndexes.forEach((frameIndex) => {
                    const boundedIndex = Math.min(
                        Math.max(1, frameIndex),
                        frameCount,
                    );
                    frames[boundedIndex - 1].items.push(item);
                });
                return;
            }
        }

        let frameIndex = defaultFrameById.get(sortId) || 1;
        const boundedIndex = Math.min(Math.max(1, frameIndex), frameCount);
        frames[boundedIndex - 1].items.push(item);
    });

    return frames;
}

function renderCabinetLayerSections(items, options = {}) {
    const baseSortGroup = String(options.baseSortGroup || "").trim();
    const layerContext = String(options.layerContext || baseSortGroup).trim();
    const emptyMessage = String(options.emptyMessage || "No layers yet.");
    const columnCount = Math.max(1, Number(options.columnCount) || 3);
    const sectionTitle = String(
        options.sectionTitle || "Layers (Drag & Drop)",
    ).trim();
    if (!baseSortGroup) {
        return renderCabinetSection(
            sectionTitle,
            0,
            `<div class="small">${escapeHtml(emptyMessage)}</div>`,
            "cabinet-section--layers",
        );
    }

    const frames = resolveCabinetLayerFrames(items, baseSortGroup);
    return frames
        .map((frame) => {
            const bodyHtml = renderCabinetLayerSectionBody(frame.items, {
                baseSortGroup: frame.baseSortGroup,
                layerContext,
                emptyMessage,
                columnCount,
            });
            const title =
                frame.index === 1
                    ? sectionTitle
                    : `${sectionTitle} - Frame ${frame.index}`;
            return renderCabinetSection(
                title,
                frame.items.length,
                bodyHtml,
                "cabinet-section--layers",
            );
        })
        .join("");
}

function renderCabinetBoxCableHintMarkup(context, closures) {
    const closureCount = Array.isArray(closures) ? closures.length : 0;
    const canCreate = closureCount >= 2;
    const helperText = canCreate
        ? "Choose source box, target box, tube count, and cores per tube."
        : "Add at least two boxes to create a cable between boxes.";
    const contextType = String(context?.type || "").trim().toLowerCase();
    const contextId = Number(context?.id);
    return `
      <div class="cabinet-hint__actions">
        <button class="btn btn-inline" type="button" data-cabinet-create-box-cable data-cabinet-create-context-type="${escapeHtml(
            contextType,
        )}" data-cabinet-create-context-id="${Number.isFinite(contextId) ? String(contextId) : ""}"${
            canCreate ? "" : " disabled"
        }>
          Create cable between boxes
        </button>
        <span class="small cabinet-hint__note">${escapeHtml(helperText)}</span>
      </div>
    `;
}

function renderTowerCabinetModal(tower) {
    const modal = document.getElementById("cabinet-modal");
    const titleEl = document.getElementById("cabinet-title");
    const eyebrowEl = document.getElementById("cabinet-eyebrow");
    const metaEl = document.getElementById("cabinet-meta");
    const contentEl = document.getElementById("cabinet-content");
    if (!modal || !titleEl || !metaEl || !contentEl || !tower) {
        return;
    }

    const closures = tower.closures || [];
    const cables = tower.cables || [];
    const stats = getClosureStats(closures);
    const layerContext = `tower-${tower.id}`;
    const layerSortGroup = `${layerContext}-layers`;
    const layerItems = [
        ...cables.map((cable) => ({
            kind: "cable",
            sortId: `cable-${cable.id}`,
            mirrorAcrossTwoFrames: isBoxToBoxCableWithinContext(
                cable,
                "tower",
                tower.id,
            ),
            renderCard: (sortGroup) =>
                renderCableCabinetCard(cable, {
                    showDrop: true,
                    showPlanner: true,
                    showDelete: true,
                    sortType: "asset-layer",
                    sortGroup,
                    sortId: `cable-${cable.id}`,
                }),
        })),
        ...closures.map((closure) => ({
            kind: "closure",
            sortId: `closure-${closure.id}`,
            renderCard: (sortGroup) =>
                renderClosureCabinetCard(
                    closure,
                    {
                        singular: "Box",
                        plural: "Boxes",
                    },
                    {
                        sortType: "asset-layer",
                        sortGroup,
                        sortId: `closure-${closure.id}`,
                    },
                ),
        })),
    ];
    const layerSections = renderCabinetLayerSections(layerItems, {
        baseSortGroup: layerSortGroup,
        layerContext,
        emptyMessage: "No cables or boxes in this tower yet.",
        columnCount: 3,
        sectionTitle: "Layers (Drag & Drop)",
    });

    titleEl.textContent = tower.name || `Tower ${tower.id}`;
    if (eyebrowEl) {
        eyebrowEl.textContent = "Tower Cabinet View";
    }
    metaEl.innerHTML = `
      <div class="cabinet-meta__item">ID: ${tower.id}</div>
      <div class="cabinet-meta__item">Cables: ${cables.length}</div>
      <div class="cabinet-meta__item">Boxes: ${closures.length}</div>
      <div class="cabinet-meta__item">Fibers: ${stats.fibers}</div>
    `;

    const gridClass = "cabinet-grid cabinet-grid--single";

    const mainHtml = `
      <div class="${gridClass}">
        ${layerSections}
      </div>
    `;
    const hintHtml = renderCabinetBoxCableHintMarkup(
        { type: "tower", id: tower.id },
        closures,
    );
    contentEl.innerHTML = renderCabinetWorkspace({
        hintHtml,
        mainHtml,
    });

    applyCabinetSortStorage(contentEl, ["asset-layer", "cable-tube"]);
    clearCabinetWireScope();
    clearCabinetWireObserver();
    observeCabinetWires(contentEl);
    armCabinetWireScope(contentEl);
    bindCabinetWireScopes(contentEl);
    bindCabinetSortHandlers(contentEl);
    bindTraceHandlers(contentEl, { connectDrag: true });
    bindCabinetClosureActions(contentEl, { type: "tower", id: tower.id });
    bindCabinetCableActions(contentEl, { type: "tower", id: tower.id });
    bindCabinetBoxCableActions(contentEl, { type: "tower", id: tower.id });
    bindCabinetCollapseActions(contentEl);
    bindCableTraceHandlers(contentEl);
    void hydrateCableTraceRows(contentEl);
    updatePortDragState();
    bindCabinetWorkspaceTools(contentEl);
    schedulePortWireRender();
}

function renderManholeCabinetModal(manhole) {
    const modal = document.getElementById("cabinet-modal");
    const titleEl = document.getElementById("cabinet-title");
    const eyebrowEl = document.getElementById("cabinet-eyebrow");
    const metaEl = document.getElementById("cabinet-meta");
    const contentEl = document.getElementById("cabinet-content");
    if (!modal || !titleEl || !metaEl || !contentEl || !manhole) {
        return;
    }

    const closures = manhole.closures || [];
    const cables = manhole.cables || [];
    const stats = getClosureStats(closures);
    const layerContext = `manhole-${manhole.id}`;
    const layerSortGroup = `${layerContext}-layers`;
    const layerItems = [
        ...cables.map((cable) => ({
            kind: "cable",
            sortId: `cable-${cable.id}`,
            mirrorAcrossTwoFrames: isBoxToBoxCableWithinContext(
                cable,
                "manhole",
                manhole.id,
            ),
            renderCard: (sortGroup) =>
                renderCableCabinetCard(cable, {
                    showDrop: true,
                    showPlanner: true,
                    showDelete: true,
                    sortType: "asset-layer",
                    sortGroup,
                    sortId: `cable-${cable.id}`,
                }),
        })),
        ...closures.map((closure) => ({
            kind: "closure",
            sortId: `closure-${closure.id}`,
            renderCard: (sortGroup) =>
                renderClosureCabinetCard(
                    closure,
                    {
                        singular: "Closure",
                        plural: "Closures",
                    },
                    {
                        sortType: "asset-layer",
                        sortGroup,
                        sortId: `closure-${closure.id}`,
                    },
                ),
        })),
    ];
    const layerSections = renderCabinetLayerSections(layerItems, {
        baseSortGroup: layerSortGroup,
        layerContext,
        emptyMessage: "No cables or closures in this manhole yet.",
        columnCount: 3,
        sectionTitle: "Layers (Drag & Drop)",
    });

    titleEl.textContent = manhole.name || `Manhole ${manhole.id}`;
    if (eyebrowEl) {
        eyebrowEl.textContent = "Manhole Cabinet View";
    }
    metaEl.innerHTML = `
      <div class="cabinet-meta__item">ID: ${manhole.id}</div>
      <div class="cabinet-meta__item">Cables: ${cables.length}</div>
      <div class="cabinet-meta__item">Closures: ${closures.length}</div>
      <div class="cabinet-meta__item">Fibers: ${stats.fibers}</div>
    `;

    const gridClass = "cabinet-grid cabinet-grid--single";

    const mainHtml = `
      <div class="${gridClass}">
        ${layerSections}
      </div>
    `;
    const hintHtml = renderCabinetBoxCableHintMarkup(
        { type: "manhole", id: manhole.id },
        closures,
    );
    contentEl.innerHTML = renderCabinetWorkspace({
        hintHtml,
        mainHtml,
    });

    applyCabinetSortStorage(contentEl, ["asset-layer", "cable-tube"]);
    clearCabinetWireScope();
    clearCabinetWireObserver();
    observeCabinetWires(contentEl);
    armCabinetWireScope(contentEl);
    bindCabinetWireScopes(contentEl);
    bindCabinetSortHandlers(contentEl);
    bindTraceHandlers(contentEl, { connectDrag: true });
    bindCabinetClosureActions(contentEl, { type: "manhole", id: manhole.id });
    bindCabinetCableActions(contentEl, { type: "manhole", id: manhole.id });
    bindCabinetBoxCableActions(contentEl, { type: "manhole", id: manhole.id });
    bindCabinetCollapseActions(contentEl);
    bindCableTraceHandlers(contentEl);
    void hydrateCableTraceRows(contentEl);
    updatePortDragState();
    bindCabinetWorkspaceTools(contentEl);
    schedulePortWireRender();
}

function renderBuildingCabinetModal(building) {
    const modal = document.getElementById("cabinet-modal");
    const titleEl = document.getElementById("cabinet-title");
    const eyebrowEl = document.getElementById("cabinet-eyebrow");
    const metaEl = document.getElementById("cabinet-meta");
    const contentEl = document.getElementById("cabinet-content");
    if (!modal || !titleEl || !metaEl || !contentEl || !building) {
        return;
    }

    const closures = building.closures || [];
    const cables = building.cables || [];
    const stats = getClosureStats(closures);
    const assignedCustomersCount = countAssignedCustomersInClosures(closures);
    const layerContext = `building-${building.id}`;
    const layerSortGroup = `${layerContext}-layers`;
    const layerItems = [
        ...cables.map((cable) => ({
            kind: "cable",
            sortId: `cable-${cable.id}`,
            mirrorAcrossTwoFrames: isBoxToBoxCableWithinContext(
                cable,
                "building",
                building.id,
            ),
            renderCard: (sortGroup) =>
                renderCableCabinetCard(cable, {
                    showDrop: true,
                    showPlanner: true,
                    showDelete: true,
                    sortType: "asset-layer",
                    sortGroup,
                    sortId: `cable-${cable.id}`,
                }),
        })),
        ...closures.map((closure) => ({
            kind: "closure",
            sortId: `closure-${closure.id}`,
            renderCard: (sortGroup) =>
                renderClosureCabinetCard(
                    closure,
                    {
                        singular: "Box",
                        plural: "Boxes",
                    },
                    {
                        sortType: "asset-layer",
                        sortGroup,
                        sortId: `closure-${closure.id}`,
                    },
                ),
        })),
    ];
    const layerSections = renderCabinetLayerSections(layerItems, {
        baseSortGroup: layerSortGroup,
        layerContext,
        emptyMessage: "No cables or boxes in this building yet.",
        columnCount: 3,
        sectionTitle: "Layers (Drag & Drop)",
    });

    titleEl.textContent = building.name || `Building ${building.id}`;
    if (eyebrowEl) {
        eyebrowEl.textContent = "Building Cabinet View";
    }
    metaEl.innerHTML = `
      <div class="cabinet-meta__item">ID: ${building.id}</div>
      <div class="cabinet-meta__item">Customers: ${assignedCustomersCount}</div>
      <div class="cabinet-meta__item">Cables: ${cables.length}</div>
      <div class="cabinet-meta__item">Boxes: ${closures.length}</div>
      <div class="cabinet-meta__item">Fibers: ${stats.fibers}</div>
    `;

    const gridClass = "cabinet-grid cabinet-grid--single";

    const mainHtml = `
      <div class="${gridClass}">
        ${layerSections}
      </div>
    `;
    const hintHtml = renderCabinetBoxCableHintMarkup(
        { type: "building", id: building.id },
        closures,
    );
    contentEl.innerHTML = renderCabinetWorkspace({
        hintHtml,
        mainHtml,
    });

    applyCabinetSortStorage(contentEl, ["asset-layer", "cable-tube"]);
    clearCabinetWireScope();
    clearCabinetWireObserver();
    observeCabinetWires(contentEl);
    armCabinetWireScope(contentEl);
    bindCabinetWireScopes(contentEl);
    bindCabinetSortHandlers(contentEl);
    bindTraceHandlers(contentEl, { connectDrag: true });
    bindCabinetClosureActions(contentEl, { type: "building", id: building.id });
    bindCabinetCableActions(contentEl, { type: "building", id: building.id });
    bindCabinetBoxCableActions(contentEl, { type: "building", id: building.id });
    bindCabinetCollapseActions(contentEl);
    bindCableTraceHandlers(contentEl);
    void hydrateCableTraceRows(contentEl);
    updatePortDragState();
    bindCabinetWorkspaceTools(contentEl);
    schedulePortWireRender();
}

function scrollCabinetToAsset(type, id) {
    const contentEl = document.getElementById("cabinet-content");
    if (!contentEl || !id) {
        return;
    }
    const selector =
        type === "olt"
            ? `[data-cabinet-olt-id="${id}"]`
            : type === "onu"
              ? `[data-cabinet-onu-id="${id}"]`
              : `[data-cabinet-odf-id="${id}"]`;
    const card = contentEl.querySelector(selector);
    if (!card) {
        return;
    }
    card.scrollIntoView({ behavior: "smooth", block: "start" });
}

function scrollCabinetToClosure(closureId) {
    const contentEl = document.getElementById("cabinet-content");
    if (!contentEl || !closureId) {
        return;
    }
    const card = contentEl.querySelector(
        `[data-closure-id="${closureId}"]`,
    );
    if (!card) {
        return;
    }
    card.scrollIntoView({ behavior: "smooth", block: "start" });
}

function openCabinetWithFocus(type, id) {
    if (!currentSite) {
        return;
    }
    openCabinetModal(currentSite, "site");
    window.requestAnimationFrame(() => {
        scrollCabinetToAsset(type, id);
    });
}

function openCabinetModal(data, mode = "site") {
    const isSiteMode =
        mode === "site" || mode === "odf-cable" || mode === "onu-olt";
    const target = data || (isSiteMode ? currentSite : null);
    if (!target) return;
    const resolvedMode =
        mode === "odf-cable" || mode === "onu-olt" ? "site" : mode;
    setActiveCabinetContext(resolvedMode, target.id);
    logUiEvent("cabinet_open", {
        assetType: resolvedMode,
        assetId: target.id,
        view: mode,
    });
    const modal = document.getElementById("cabinet-modal");
    if (!modal) return;
    const contextKey = `${mode}:${resolvedMode}:${target.id}`;
    cabinetCollapseContextKey = contextKey;
    if (cabinetInitialCollapseContextKey !== contextKey) {
        cabinetInitialCollapseContextKey = contextKey;
        cabinetInitialCollapseDone = false;
    }
    if (mode === "tower") {
        renderTowerCabinetModal(target);
    } else if (mode === "manhole") {
        renderManholeCabinetModal(target);
    } else if (mode === "building") {
        renderBuildingCabinetModal(target);
    } else if (mode === "odf-cable") {
        renderCableOdfCabinetModal(target);
    } else if (mode === "onu-olt") {
        renderOnuOltCabinetModal(target);
    } else {
        renderCabinetModal(target);
    }
    modal.classList.add("is-open");
    modal.setAttribute("aria-hidden", "false");
    updateModalLock();
    updatePortDragState();
}

function closeCabinetModal() {
    if (isCabinetStandalone) {
        return;
    }
    const modal = document.getElementById("cabinet-modal");
    if (!modal) return;
    modal.classList.remove("is-open");
    modal.setAttribute("aria-hidden", "true");
    clearCabinetWireScope();
    clearCabinetWireObserver();
    cabinetAssistantSourceKey = "";
    cabinetAssistantTargetKey = "";
    cabinetAssistantFilter = "";
    cabinetNavigatorFilter = "";
    cabinetNavigatorActiveKey = "";
    cabinetNavigatorAutoExpandQuery = "";
    cabinetInitialCollapseDone = false;
    cabinetInitialCollapseContextKey = "";
    cabinetCollapseContextKey = "";
    if (cabinetJumpHighlightTimer) {
        window.clearTimeout(cabinetJumpHighlightTimer);
        cabinetJumpHighlightTimer = null;
    }
    updateModalLock();
    updatePortDragState();
    logUiEvent("cabinet_close", {
        assetType: getActiveCabinetType(),
        assetId: getActiveCabinetId(),
    });
}

function getCabinetReopenData() {
    if (isCabinetStandalone) {
        return null;
    }
    const type = getActiveCabinetType();
    if (type === "tower" && currentTower) {
        return { data: currentTower, mode: "tower" };
    }
    if (type === "manhole" && currentManhole) {
        return { data: currentManhole, mode: "manhole" };
    }
    if (type === "building" && currentBuilding) {
        return { data: currentBuilding, mode: "building" };
    }
    if (currentSite) {
        const mode = getSiteCabinetViewMode();
        return { data: currentSite, mode };
    }
    return null;
}

function initCabinetModal() {
    const modal = document.getElementById("cabinet-modal");
    if (!modal) return;
    const closeEls = modal.querySelectorAll("[data-modal-close]");
    closeEls.forEach((el) => {
        el.onclick = () => closeCabinetModal();
    });
    const body = modal.querySelector(".cabinet-modal__body");
    if (body) {
        body.addEventListener("scroll", () => {
            updateCabinetScopeFromPointer();
            schedulePortWireRender();
        }, {
            passive: true,
        });
    }
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") {
            if (actionModal && actionModal.classList.contains("is-open")) {
                return;
            }
            closeCabinetModal();
        }
    });
}

function renderOdfFormMarkup(options = {}) {
    const mode = options.mode || "create";
    const showCapacity = options.showCapacity !== false;
    const nameValue = options.name ?? options.defaultName ?? "";
    const rackValue = options.rack ?? "";
    const uPositionValue = options.uPosition ?? "";
    const notesValue = options.notes ?? "";
    const title = mode === "edit" ? "Edit ODF" : "Create ODF";
    const subtitle =
        mode === "edit"
            ? "Update cabinet details."
            : "Define cabinet position and port capacity.";
    const actionLabel = mode === "edit" ? "Save ODF" : "Create ODF";
    const capacitySection = showCapacity
        ? `
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="odf-panels">Panels</label>
                <input id="odf-panels" type="number" min="0" value="${escapeHtml(
                    String(options.panelsCount ?? 1),
                )}" />
                <div class="form-hint">How many panels exist.</div>
              </div>
              <div class="form-field">
                <label class="form-label" for="odf-ports">Ports per panel</label>
                <input id="odf-ports" type="number" min="0" value="${escapeHtml(
                    String(options.portsPerPanel ?? 12),
                )}" />
                <div class="form-hint">Ports will be created automatically.</div>
              </div>
            </div>
            <div class="form-field">
              <label class="form-label">Panel setup</label>
              <label class="form-toggle">
                <input id="odf-custom-panels" type="checkbox" />
                Customize ports per panel
              </label>
              <div class="form-hint">Enable to set different port counts per panel.</div>
            </div>
            <div id="odf-panels-custom" class="form-list">
              <div class="form-list__head">
                <div class="form-label">Panels</div>
                <button class="btn btn-inline" id="odf-panel-add" type="button">Add Panel</button>
              </div>
              <div class="form-list__labels">
                <span>Panel</span>
                <span>Ports</span>
                <span></span>
              </div>
              <div id="odf-panel-list"></div>
            </div>
          `
        : "";

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">${escapeHtml(title)}</div>
              <div class="form-subtitle">${escapeHtml(subtitle)}</div>
            </div>
            <span class="form-chip">ODF</span>
          </div>
          <div class="form-body">
            <div class="form-field">
              <label class="form-label" for="odf-name">Name<span class="form-required">*</span></label>
              <input id="odf-name" placeholder="ODF-01" value="${escapeHtml(nameValue)}" />
              <div class="form-hint">Short label shown in the cabinet.</div>
            </div>
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="odf-rack">Rack</label>
                <input id="odf-rack" placeholder="Rack A" value="${escapeHtml(
                    rackValue,
                )}" />
              </div>
              <div class="form-field">
                <label class="form-label" for="odf-u-position">U Position</label>
                <input id="odf-u-position" placeholder="U12" value="${escapeHtml(
                    uPositionValue,
                )}" />
              </div>
            </div>
            <div class="form-field">
              <label class="form-label" for="odf-notes">Notes</label>
              <input id="odf-notes" placeholder="Optional notes" value="${escapeHtml(
                  notesValue,
              )}" />
            </div>
            ${capacitySection}
            <div class="form-actions">
              <button class="btn" id="odf-save" type="button">${escapeHtml(
                  actionLabel,
              )}</button>
              <button class="btn btn-ghost" id="odf-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderOltFormMarkup(options = {}) {
    const mode = options.mode || "create";
    const showCapacity = options.showCapacity !== false;
    const nameValue = options.name ?? options.defaultName ?? "";
    const vendorValue = options.vendor ?? "";
    const modelValue = options.model ?? "";
    const mgmtIpValue = options.mgmtIp ?? "";
    const rackValue = options.rack ?? "";
    const uPositionValue = options.uPosition ?? "";
    const statusValue = options.status ?? "active";
    const notesValue = options.notes ?? "";
    const title = mode === "edit" ? "Edit OLT" : "Create OLT";
    const subtitle =
        mode === "edit"
            ? "Update chassis details."
            : "Define chassis details and board capacity.";
    const actionLabel = mode === "edit" ? "Save OLT" : "Create OLT";
    const statusOptions = ["active", "maintenance", "faulty", "retired"]
        .map((status) => {
            const selected =
                String(status) === String(statusValue) ? " selected" : "";
            const label = status[0].toUpperCase() + status.slice(1);
            return `<option value="${status}"${selected}>${label}</option>`;
        })
        .join("");
    const capacitySection = showCapacity
        ? `
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="olt-boards">Boards</label>
                <input id="olt-boards" type="number" min="0" value="${escapeHtml(
                    String(options.boardsCount ?? 1),
                )}" />
                <div class="form-hint">Number of installed boards.</div>
              </div>
              <div class="form-field">
                <label class="form-label" for="olt-ports">Ports per board</label>
                <input id="olt-ports" type="number" min="0" value="${escapeHtml(
                    String(options.portsPerBoard ?? 16),
                )}" />
                <div class="form-hint">Ports will be created automatically.</div>
              </div>
            </div>
            <div class="form-field">
              <label class="form-label">Board setup</label>
              <label class="form-toggle">
                <input id="olt-custom-boards" type="checkbox" />
                Customize ports per board
              </label>
              <div class="form-hint">Enable to set different port counts per board.</div>
            </div>
            <div id="olt-boards-custom" class="form-list">
              <div class="form-list__head">
                <div class="form-label">Boards</div>
                <button class="btn btn-inline" id="olt-board-add" type="button">Add Board</button>
              </div>
              <div class="form-list__labels">
                <span>Slot</span>
                <span>Ports</span>
                <span></span>
              </div>
              <div id="olt-board-list"></div>
            </div>
          `
        : "";

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">${escapeHtml(title)}</div>
              <div class="form-subtitle">${escapeHtml(subtitle)}</div>
            </div>
            <span class="form-chip">OLT</span>
          </div>
          <div class="form-body">
            <div class="form-field">
              <label class="form-label" for="olt-name">Name<span class="form-required">*</span></label>
              <input id="olt-name" placeholder="OLT-01" value="${escapeHtml(nameValue)}" />
              <div class="form-hint">Short label shown in the cabinet.</div>
            </div>
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="olt-vendor">Vendor</label>
                <input id="olt-vendor" placeholder="Huawei" value="${escapeHtml(
                    vendorValue,
                )}" />
              </div>
              <div class="form-field">
                <label class="form-label" for="olt-model">Model</label>
                <input id="olt-model" placeholder="MA5608T" value="${escapeHtml(
                    modelValue,
                )}" />
              </div>
            </div>
            <div class="form-field">
              <label class="form-label" for="olt-mgmt-ip">Management IP</label>
              <input id="olt-mgmt-ip" placeholder="192.168.1.10" value="${escapeHtml(
                  mgmtIpValue,
              )}" />
            </div>
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="olt-rack">Rack</label>
                <input id="olt-rack" placeholder="Rack B" value="${escapeHtml(
                    rackValue,
                )}" />
              </div>
              <div class="form-field">
                <label class="form-label" for="olt-u-position">U Position</label>
                <input id="olt-u-position" placeholder="U8" value="${escapeHtml(
                    uPositionValue,
                )}" />
              </div>
            </div>
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="olt-status">Status</label>
                <select id="olt-status">
                  ${statusOptions}
                </select>
              </div>
              <div class="form-field">
                <label class="form-label" for="olt-notes">Notes</label>
                <input id="olt-notes" placeholder="Optional notes" value="${escapeHtml(
                    notesValue,
                )}" />
              </div>
            </div>
            ${capacitySection}
            <div class="form-actions">
              <button class="btn" id="olt-save" type="button">${escapeHtml(
                  actionLabel,
              )}</button>
              <button class="btn btn-ghost" id="olt-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderOnuFormMarkup(options = {}) {
    const mode = options.mode || "create";
    const showCapacity = options.showCapacity !== false;
    const nameValue = options.name ?? options.defaultName ?? "";
    const vendorValue = options.vendor ?? "";
    const modelValue = options.model ?? "";
    const serialNumberValue = options.serialNumber ?? "";
    const mgmtIpValue = options.mgmtIp ?? "";
    const rackValue = options.rack ?? "";
    const uPositionValue = options.uPosition ?? "";
    const statusValue = options.status ?? "active";
    const notesValue = options.notes ?? "";
    const title = mode === "edit" ? "Edit ONU" : "Create ONU";
    const subtitle =
        mode === "edit"
            ? "Update site ONU details."
            : "Define ONU details and initial PON ports.";
    const actionLabel = mode === "edit" ? "Save ONU" : "Create ONU";
    const statusOptions = ["active", "maintenance", "faulty", "retired"]
        .map((status) => {
            const selected =
                String(status) === String(statusValue) ? " selected" : "";
            const label = status[0].toUpperCase() + status.slice(1);
            return `<option value="${status}"${selected}>${label}</option>`;
        })
        .join("");
    const capacitySection = showCapacity
        ? `
            <div class="form-field">
              <label class="form-label" for="onu-ports-count">PON Ports</label>
              <input id="onu-ports-count" type="number" min="0" max="256" value="${escapeHtml(
                  String(options.portsCount ?? 1),
              )}" />
              <div class="form-hint">How many ONU ports to create now.</div>
            </div>
          `
        : "";

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">${escapeHtml(title)}</div>
              <div class="form-subtitle">${escapeHtml(subtitle)}</div>
            </div>
            <span class="form-chip">ONU</span>
          </div>
          <div class="form-body">
            <div class="form-field">
              <label class="form-label" for="onu-name">Name<span class="form-required">*</span></label>
              <input id="onu-name" placeholder="ONU-01" value="${escapeHtml(nameValue)}" />
              <div class="form-hint">Short label shown in cabinet and trace.</div>
            </div>
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="onu-vendor">Vendor</label>
                <input id="onu-vendor" placeholder="Huawei" value="${escapeHtml(
                    vendorValue,
                )}" />
              </div>
              <div class="form-field">
                <label class="form-label" for="onu-model">Model</label>
                <input id="onu-model" placeholder="ONU model" value="${escapeHtml(
                    modelValue,
                )}" />
              </div>
            </div>
            <div class="form-field">
              <label class="form-label" for="onu-serial-number">Serial Number</label>
              <input id="onu-serial-number" placeholder="HWTC12345678" value="${escapeHtml(
                  serialNumberValue,
              )}" />
              <div class="form-hint">Used by Radius/OLT provisioning flows.</div>
            </div>
            <div class="form-field">
              <label class="form-label" for="onu-mgmt-ip">Management IP</label>
              <input id="onu-mgmt-ip" placeholder="192.168.1.20" value="${escapeHtml(
                  mgmtIpValue,
              )}" />
            </div>
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="onu-rack">Rack</label>
                <input id="onu-rack" placeholder="Rack B" value="${escapeHtml(
                    rackValue,
                )}" />
              </div>
              <div class="form-field">
                <label class="form-label" for="onu-u-position">U Position</label>
                <input id="onu-u-position" placeholder="U9" value="${escapeHtml(
                    uPositionValue,
                )}" />
              </div>
            </div>
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="onu-status">Status</label>
                <select id="onu-status">
                  ${statusOptions}
                </select>
              </div>
              <div class="form-field">
                <label class="form-label" for="onu-notes">Notes</label>
                <input id="onu-notes" placeholder="Optional notes" value="${escapeHtml(
                    notesValue,
                )}" />
              </div>
            </div>
            ${capacitySection}
            <div class="form-actions">
              <button class="btn" id="onu-save" type="button">${escapeHtml(
                  actionLabel,
              )}</button>
              <button class="btn btn-ghost" id="onu-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderCableFormMarkup(
    defaultName,
    startLabel,
    endLabel,
    pointCount,
    options = {},
) {
    const summaryText = String(options.summary || "").trim();
    const summaryHtml = summaryText
        ? `<div class="form-field"><div class="form-hint">${escapeHtml(
              summaryText,
          )}</div></div>`
        : "";
    const allowCreationMode = !!options.allowCreationMode;
    const creationMode =
        String(options.creationMode || "segment").trim().toLowerCase() ===
        "peeled"
            ? "peeled"
            : "segment";
    const sourceCables = Array.isArray(options.sourceCables)
        ? options.sourceCables
        : [];
    const sourceCableOptions = sourceCables.length
        ? sourceCables
              .map(
                  (cable) =>
                      `<option value="${Number(cable.id)}">${escapeHtml(
                          cable.name || formatCableFallbackName(cable.id),
                      )}</option>`,
              )
              .join("")
        : '<option value="">No existing cable found at start asset</option>';
    const creationModeHtml = allowCreationMode
        ? `
            <div class="form-field">
              <label class="form-label" for="cable-create-mode">Cable creation mode</label>
              <select id="cable-create-mode">
                <option value="segment"${
                    creationMode === "segment" ? " selected" : ""
                }>Segment (new cable name)</option>
                <option value="peeled"${
                    creationMode === "peeled" ? " selected" : ""
                }>Peeled / split from existing cable (keep same name)</option>
              </select>
              <div class="form-hint">Choose peeled/split when only one or few cores are cut and spliced while keeping the same cable identity.</div>
            </div>
            <div class="form-field" id="cable-source-cable-wrap" style="${
                creationMode === "peeled" ? "" : "display:none;"
            }">
              <label class="form-label" for="cable-source-cable">Source cable (same name)</label>
              <select id="cable-source-cable">
                ${sourceCableOptions}
              </select>
              <div class="form-hint">The new route keeps this selected cable name.</div>
            </div>
          `
        : "";

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Create Cable</div>
              <div class="form-subtitle">Define tube and fiber capacity.</div>
            </div>
            <span class="form-chip">Cable</span>
          </div>
          <div class="form-body">
            <div class="odf-meta">
              <div>Start: ${escapeHtml(startLabel)}</div>
              <div>End: ${escapeHtml(endLabel)}</div>
              <div>Points: ${pointCount}</div>
            </div>
            ${summaryHtml}
            ${creationModeHtml}
            <div class="form-field">
              <label class="form-label" for="cable-name">Name<span class="form-required">*</span></label>
              <input id="cable-name" placeholder="CBL-001" value="${escapeHtml(defaultName)}" />
              <div class="form-hint">Short label for traces and cabinets.</div>
            </div>
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="cable-tubes">Tubes</label>
                <input id="cable-tubes" type="number" min="1" value="4" />
                <div class="form-hint">How many tubes are inside.</div>
              </div>
              <div class="form-field">
                <label class="form-label" for="cable-cores">Cores per tube</label>
                <input id="cable-cores" type="number" min="1" value="12" />
                <div class="form-hint">Fiber cores per tube.</div>
              </div>
            </div>
            <div class="form-field">
              <label class="form-label">Tube setup</label>
              <label class="form-toggle">
                <input id="cable-custom-tubes" type="checkbox" />
                Customize cores per tube
              </label>
              <div class="form-hint">Enable to set different core counts per tube.</div>
            </div>
            <div id="cable-tubes-custom" class="form-list">
              <div class="form-list__head">
                <div class="form-label">Tubes</div>
                <button class="btn btn-inline" id="cable-tube-add" type="button">Add Tube</button>
              </div>
              <div class="form-list__labels">
                <span>Tube</span>
                <span>Cores</span>
                <span></span>
              </div>
              <div id="cable-tube-list"></div>
            </div>
            <div class="form-field">
              <div class="form-hint" id="cable-fiber-total">Total fibers: 48</div>
            </div>
            <div class="form-actions">
              <button class="btn" id="cable-save" type="button">Save Cable</button>
              <button class="btn btn-ghost" id="cable-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderBoxToBoxCableFormMarkup(options = {}) {
    const sourceOptions = options.sourceOptions || "";
    const targetOptions = options.targetOptions || "";
    const sourceCableOptions = options.sourceCableOptions || "";
    const defaultName = String(options.defaultName || "").trim();
    const contextLabel = String(options.contextLabel || "").trim();
    const creationMode =
        String(options.creationMode || "segment").trim().toLowerCase() ===
        "peeled"
            ? "peeled"
            : "segment";
    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Create Cable Between Boxes</div>
              <div class="form-subtitle">Select source/target boxes and cable capacity.</div>
            </div>
            <span class="form-chip">Cable</span>
          </div>
          <div class="form-body">
            <div class="odf-meta">
              <div>Context: ${escapeHtml(contextLabel || "-")}</div>
            </div>
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="box-cable-source">From box</label>
                <select id="box-cable-source">
                  ${sourceOptions}
                </select>
              </div>
              <div class="form-field">
                <label class="form-label" for="box-cable-target">To box</label>
                <select id="box-cable-target">
                  ${targetOptions}
                </select>
              </div>
            </div>
            <div class="form-field">
              <label class="form-label" for="box-cable-create-mode">Cable mode</label>
              <select id="box-cable-create-mode">
                <option value="segment"${
                    creationMode === "segment" ? " selected" : ""
                }>Segment</option>
                <option value="peeled"${
                    creationMode === "peeled" ? " selected" : ""
                }>Peeled</option>
              </select>
              <div class="form-hint">Use peeled to keep same cable identity and auto-splice matching cores.</div>
            </div>
            <div class="form-field" id="box-cable-source-cable-wrap" style="${
                creationMode === "peeled" ? "" : "display:none;"
            }">
              <label class="form-label" for="box-cable-source-cable">Source cable (same name)</label>
              <select id="box-cable-source-cable">
                ${sourceCableOptions}
              </select>
            </div>
            <div class="form-field">
              <label class="form-label" for="box-cable-name">Name</label>
              <input id="box-cable-name" placeholder="CBL-001" value="${escapeHtml(defaultName)}" />
              <div class="form-hint">Leave as default or set a custom cable name.</div>
            </div>
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="box-cable-tubes">Tube count</label>
                <input id="box-cable-tubes" type="number" min="1" max="144" step="1" value="4" />
              </div>
              <div class="form-field">
                <label class="form-label" for="box-cable-cores">Cores per tube</label>
                <input id="box-cable-cores" type="number" min="1" max="1728" step="1" value="12" />
              </div>
            </div>
            <div class="form-field">
              <div class="form-hint" id="box-cable-total">Total fibers: 48</div>
            </div>
            <div class="form-actions">
              <button class="btn" id="box-cable-save" type="button">Create cable between boxes</button>
              <button class="btn btn-ghost" id="box-cable-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderContinueCableSetupMarkup(options = {}) {
    const sourceLabel = options.sourceLabel || "-";
    const cableOptions = options.cableOptions || '<option value="">No cables</option>';
    const closureOptions = options.closureOptions || '<option value="">No boxes available</option>';
    const fiberOptions = options.fiberOptions || '<div class="small">No free cores available.</div>';
    const spliceClosureOptions =
        options.spliceClosureOptions || '<option value="">No splice boxes available</option>';
    const policySummaryMarkup =
        options.policySummaryMarkup ||
        '<div class="small">Select a cable to review core continuity.</div>';
    const heldLocalMarkup =
        options.heldLocalMarkup ||
        '<div class="small">No held-local cores in this asset.</div>';

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Continue Existing Cable</div>
              <div class="form-subtitle">Select a cable endpoint and continue it to another asset.</div>
            </div>
            <span class="form-chip">Cable</span>
          </div>
          <div class="form-body">
            <div class="odf-meta">
              <div>From: ${escapeHtml(sourceLabel)}</div>
            </div>
            <div class="form-field">
              <label class="form-label" for="continue-cable-id">Cable</label>
              <select id="continue-cable-id">
                ${cableOptions}
              </select>
              <div class="form-hint">This keeps the same cable name, tube/core count, and colors.</div>
            </div>
            <div class="form-field">
              <label class="form-label">Core continuity</label>
              <div class="continue-policy">
                <div class="continue-policy__stats" id="continue-policy-summary">
                  ${policySummaryMarkup}
                </div>
                <div class="continue-policy__list continue-core-picker__list" id="continue-held-local-list">
                  ${heldLocalMarkup}
                </div>
              </div>
              <div class="form-hint">Cores already feeding a local splitter input are held in this asset and will not continue downstream. Route from a splitter output if service must carry onward.</div>
            </div>
            <div class="form-field">
              <label class="form-label" for="continue-mode">Mode</label>
              <select id="continue-mode">
                <option value="same">Continue Same Cable</option>
                <option value="transition">Transition To New Cable Spec</option>
              </select>
              <div class="form-hint">Use transition when the next segment uses a different tube/core layout.</div>
            </div>
            <div class="form-field">
              <label class="form-label">Pre-drop cores</label>
              <label class="form-toggle">
                <input id="continue-drop-toggle" type="checkbox" />
                Drop selected cores in this asset before continuing
              </label>
            </div>
            <div id="continue-drop-fields" class="form-field-group" style="display:none;">
              <div class="form-field">
                <label class="form-label" for="continue-drop-closure">Box</label>
                <select id="continue-drop-closure">
                  ${closureOptions}
                </select>
              </div>
              <div class="form-field">
                <label class="form-label">Cores to drop</label>
                <div class="continue-core-picker" id="continue-core-picker">
                  <div class="continue-core-picker__toolbar">
                    <input id="continue-core-filter" type="search" placeholder="Filter tube/core/color..." />
                    <div class="continue-core-picker__actions">
                      <button class="btn btn-inline" type="button" data-continue-core-select-all>Select visible</button>
                      <button class="btn btn-inline btn-ghost" type="button" data-continue-core-clear>Clear all</button>
                      <button class="btn btn-inline btn-ghost" type="button" data-continue-core-expand>Expand all</button>
                      <button class="btn btn-inline btn-ghost" type="button" data-continue-core-collapse>Collapse all</button>
                    </div>
                    <span class="chip continue-core-picker__count" id="continue-core-selected-count">0 selected</span>
                  </div>
                  <div class="continue-core-picker__list" id="continue-core-list">
                    ${fiberOptions}
                  </div>
                </div>
                <div class="form-hint">Use tube sections for bulk select, then fine-tune core checkboxes.</div>
              </div>
            </div>
            <div id="continue-transition-fields" class="form-field-group" style="display:none;">
              <div class="form-grid">
                <div class="form-field">
                  <label class="form-label" for="continue-transition-closure">Splice Box</label>
                  <select id="continue-transition-closure">
                    ${spliceClosureOptions}
                  </select>
                  <div class="form-hint">The transition splice between old and new cable will be placed in this box.</div>
                </div>
                <div class="form-field">
                  <label class="form-label">Core Mapping</label>
                  <div class="form-hint">Drag from a source core handle on the left to a destination core handle on the right.</div>
                </div>
              </div>
              <div class="continue-transition-config">
                <div class="continue-transition-config__group">
                  <div class="form-label">Source Cable (Left)</div>
                  <div class="continue-transition-source-meta" id="continue-transition-source-cable">Cable: -</div>
                  <div class="continue-transition-source-spec" id="continue-transition-source-spec">Tubes: - | Cores per tube: -</div>
                  <div class="form-hint">Source cable spec is auto-detected from the selected cable.</div>
                </div>
                <div class="continue-transition-config__group">
                  <div class="form-label">Destination Cable (Right)</div>
                  <div class="continue-transition-config__grid">
                    <div class="form-field">
                      <label class="form-label" for="continue-transition-dest-tubes">Tubes</label>
                      <input id="continue-transition-dest-tubes" type="number" min="1" max="144" step="1" value="4" />
                    </div>
                    <div class="form-field">
                      <label class="form-label" for="continue-transition-dest-cores">Cores per tube</label>
                      <input id="continue-transition-dest-cores" type="number" min="1" max="1728" step="1" value="12" />
                    </div>
                  </div>
                </div>
              </div>
              <div class="continue-transition-toolbar">
                <button class="btn btn-inline" type="button" data-transition-map-auto>Auto connect by order</button>
                <button class="btn btn-inline btn-ghost" type="button" data-transition-map-clear>Clear connections</button>
                <span class="chip continue-transition-connected" id="continue-transition-connected-count">0 connected</span>
              </div>
              <div class="continue-transition-board" id="continue-transition-board">
                <div class="continue-transition-side continue-transition-side--source" id="continue-transition-source-side"></div>
                <svg class="continue-transition-lines" id="continue-transition-lines" viewBox="0 0 10 10" preserveAspectRatio="none" aria-hidden="true"></svg>
                <div class="continue-transition-side continue-transition-side--dest" id="continue-transition-dest-side"></div>
              </div>
              <div class="form-hint" id="continue-transition-map-status">
                Drag from a source core handle (left) to a destination core handle (right).
              </div>
              <div class="continue-transition-map-list" id="continue-transition-map-list">
                <div class="small">No core mappings yet.</div>
              </div>
              <div class="form-hint">
                Unconnected source cores are left untouched. Connected source cores are spliced into the new cable.
              </div>
            </div>
            <div class="form-actions">
              <button class="btn" id="continue-cable-start" type="button">Start Continue</button>
              <button class="btn btn-ghost" id="continue-cable-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderContinueCableFormMarkup(options = {}) {
    const cableName = options.cableName || "Cable";
    const startLabel = options.startLabel || "-";
    const endLabel = options.endLabel || "-";
    const pointCount = Number.isFinite(options.pointCount) ? options.pointCount : 0;
    const tubeCount = Number.isFinite(options.tubeCount) ? options.tubeCount : "-";
    const fiberCount = Number.isFinite(options.fiberCount) ? options.fiberCount : "-";
    const passThroughFiberCount = Number.isFinite(options.passThroughFiberCount)
        ? Number(options.passThroughFiberCount)
        : null;
    const heldLocalFiberCount = Number.isFinite(options.heldLocalFiberCount)
        ? Number(options.heldLocalFiberCount)
        : 0;
    const dropSummary = options.dropFiberCount
        ? `Pre-drop: ${options.dropFiberCount} core(s) to ${escapeHtml(
              options.dropClosureLabel || "selected box",
          )}`
        : "Pre-drop: none";
    const continuationSummary =
        passThroughFiberCount !== null
            ? `Continue downstream: ${passThroughFiberCount} core(s)`
            : "Continue downstream: auto";
    const heldLocalSummary = heldLocalFiberCount
        ? `Held local: ${heldLocalFiberCount} core(s)`
        : "Held local: none";
    const policyHint = heldLocalFiberCount
        ? `${heldLocalFiberCount} core(s) already feed a local splitter input and will stay in this asset. Continue from a splitter output if service must carry onward.`
        : "All remaining eligible cores continue downstream on the same cable.";

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Continue Cable</div>
              <div class="form-subtitle">Extend the selected cable without creating a new cable record.</div>
            </div>
            <span class="form-chip">Cable</span>
          </div>
          <div class="form-body">
            <div class="odf-meta">
              <div>Cable: ${escapeHtml(cableName)}</div>
              <div>Capacity: Tubes ${tubeCount} | Fibers ${fiberCount}</div>
              <div>Start: ${escapeHtml(startLabel)}</div>
              <div>End: ${escapeHtml(endLabel)}</div>
              <div>Points: ${pointCount}</div>
              <div>${escapeHtml(continuationSummary)}</div>
              <div>${escapeHtml(heldLocalSummary)}</div>
            </div>
            <div class="form-field">
              <div class="form-hint">${dropSummary}</div>
              <div class="form-hint">${escapeHtml(policyHint)}</div>
            </div>
            <div class="form-actions">
              <button class="btn" id="cable-continue-save" type="button">Continue Cable</button>
              <button class="btn btn-ghost" id="cable-continue-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderSimpleNameFormMarkup(options = {}) {
    const title = options.title || "Create";
    const subtitle = options.subtitle || "";
    const chip = options.chip || "";
    const label = options.label || "Name";
    const placeholder = options.placeholder || "Name";
    const value = options.value || "";
    const hint = options.hint || "";
    const required = options.required ? '<span class="form-required">*</span>' : "";
    const showDescription = !!options.showDescription;
    const descriptionLabel = options.descriptionLabel || "Description";
    const descriptionPlaceholder =
        options.descriptionPlaceholder || "Optional description";
    const descriptionHint =
        options.descriptionHint || "Optional details for this asset.";
    const descriptionValue = options.descriptionValue || "";
    const saveText = options.saveText || "Save";
    const cancelText = options.cancelText || "Cancel";
    const subtitleHtml = subtitle
        ? `<div class="form-subtitle">${escapeHtml(subtitle)}</div>`
        : "";
    const hintHtml = hint ? `<div class="form-hint">${escapeHtml(hint)}</div>` : "";
    const chipHtml = chip ? `<span class="form-chip">${escapeHtml(chip)}</span>` : "";
    const descriptionHtml = showDescription
        ? `
            <div class="form-field">
              <label class="form-label" for="form-modal-description">${escapeHtml(
                  descriptionLabel,
              )}</label>
              <textarea id="form-modal-description" rows="3" placeholder="${escapeHtml(
                  descriptionPlaceholder,
              )}">${escapeHtml(descriptionValue)}</textarea>
              <div class="form-hint">${escapeHtml(descriptionHint)}</div>
            </div>
        `
        : "";

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">${escapeHtml(title)}</div>
              ${subtitleHtml}
            </div>
            ${chipHtml}
          </div>
          <div class="form-body">
            <div class="form-field">
              <label class="form-label" for="form-modal-name">${escapeHtml(label)}${required}</label>
              <input id="form-modal-name" placeholder="${escapeHtml(placeholder)}" value="${escapeHtml(value)}" />
              ${hintHtml}
            </div>
            ${descriptionHtml}
            <div class="form-actions">
              <button class="btn" id="form-modal-save" type="button">${escapeHtml(saveText)}</button>
              <button class="btn btn-ghost" id="form-modal-cancel" type="button">${escapeHtml(cancelText)}</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderSelectFormMarkup(options = {}) {
    const title = options.title || "Select";
    const subtitle = options.subtitle || "";
    const chip = options.chip || "";
    const label = options.label || "Select";
    const hint = options.hint || "";
    const saveText = options.saveText || "Select";
    const cancelText = options.cancelText || "Cancel";
    const optionsHtml = (options.options || [])
        .map(
            (option) =>
                `<option value="${option.value}">${escapeHtml(option.label)}</option>`,
        )
        .join("");
    const subtitleHtml = subtitle
        ? `<div class="form-subtitle">${escapeHtml(subtitle)}</div>`
        : "";
    const chipHtml = chip ? `<span class="form-chip">${escapeHtml(chip)}</span>` : "";
    const hintHtml = hint ? `<div class="form-hint">${escapeHtml(hint)}</div>` : "";

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">${escapeHtml(title)}</div>
              ${subtitleHtml}
            </div>
            ${chipHtml}
          </div>
          <div class="form-body">
            <div class="form-field">
              <label class="form-label" for="form-modal-select">${escapeHtml(label)}</label>
              <select id="form-modal-select">
                ${optionsHtml}
              </select>
              ${hintHtml}
            </div>
            <div class="form-actions">
              <button class="btn" id="form-modal-save" type="button">${escapeHtml(saveText)}</button>
              <button class="btn btn-ghost" id="form-modal-cancel" type="button">${escapeHtml(cancelText)}</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderNumberPortsFormMarkup(options = {}) {
    const title = options.title || "Configure";
    const subtitle = options.subtitle || "";
    const chip = options.chip || "";
    const numberLabel = options.numberLabel || "Number";
    const portsLabel = options.portsLabel || "Ports";
    const numberValue = options.numberValue ?? "";
    const portsValue = options.portsValue ?? "";
    const saveText = options.saveText || "Save";
    const cancelText = options.cancelText || "Cancel";
    const subtitleHtml = subtitle
        ? `<div class="form-subtitle">${escapeHtml(subtitle)}</div>`
        : "";
    const chipHtml = chip ? `<span class="form-chip">${escapeHtml(chip)}</span>` : "";

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">${escapeHtml(title)}</div>
              ${subtitleHtml}
            </div>
            ${chipHtml}
          </div>
          <div class="form-body">
            <div class="form-grid">
              <div class="form-field">
                <label class="form-label" for="form-modal-number">${escapeHtml(numberLabel)}</label>
                <input id="form-modal-number" type="number" min="1" max="96" value="${escapeHtml(String(numberValue))}" />
              </div>
              <div class="form-field">
                <label class="form-label" for="form-modal-ports">${escapeHtml(portsLabel)}</label>
                <input id="form-modal-ports" type="number" min="0" max="96" value="${escapeHtml(String(portsValue))}" />
              </div>
            </div>
            <div class="form-actions">
              <button class="btn" id="form-modal-save" type="button">${escapeHtml(saveText)}</button>
              <button class="btn btn-ghost" id="form-modal-cancel" type="button">${escapeHtml(cancelText)}</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderConnectionFormMarkup(aLabel, bLabel, options = {}) {
    const noteValue = options.note || "";
    const showPowerField = options.showPowerField !== false;
    const subtitle = showPowerField
        ? "Choose color, optional power, and label for this cable."
        : "Choose color and optional label for this cable.";
    const powerValue = Number.isFinite(options.power)
        ? String(options.power)
        : "";
    const colorOptions = (options.colors || []).map((color) => {
        const isSelected = color.value === options.color;
        return `
          <button type="button" class="action-option${isSelected ? " is-selected" : ""}" data-color="${color.value}" style="--swatch:${color.value};">
            <span class="action-option__swatch"></span>
            <span class="action-option__label">${escapeHtml(color.label)}</span>
          </button>
        `;
    });
    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Connect Ports</div>
              <div class="form-subtitle">${escapeHtml(subtitle)}</div>
            </div>
            <span class="form-chip">Connection</span>
          </div>
          <div class="form-body">
            <div class="odf-meta">
              <div>A: ${escapeHtml(aLabel)}</div>
              <div>B: ${escapeHtml(bLabel)}</div>
            </div>
            <div class="form-field">
              <label class="form-label">Fiber color<span class="form-required">*</span></label>
              <div class="action-modal__options is-visible" id="connection-color-options">
                ${colorOptions.join("")}
              </div>
              <div class="form-error" id="connection-color-error"></div>
            </div>
            <div class="form-grid">
              ${
                  showPowerField
                      ? `
              <div class="form-field">
                <label class="form-label" for="connection-power">Fiber power (%)</label>
                <input id="connection-power" type="number" min="0" max="100" step="0.1" placeholder="Example: 50" value="${escapeHtml(powerValue)}" />
                <div class="form-hint">Optional. Use this for splitter output power.</div>
              </div>
              `
                      : ""
              }
              <div class="form-field">
                <label class="form-label" for="connection-label">Label</label>
                <input id="connection-label" placeholder="Example: ODF-1 to OLT-2" value="${escapeHtml(noteValue)}" />
                <div class="form-hint">Optional note shown with the connection.</div>
              </div>
            </div>
            <div class="form-actions">
              <button class="btn" id="connection-save" type="button">Connect</button>
              <button class="btn btn-ghost" id="connection-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderClosureFiberFormMarkup(closureName, detachOptionsHtml) {
    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Manage Fibers</div>
              <div class="form-subtitle">Attach fibers to this box, or return them to the cable route.</div>
            </div>
            <span class="form-chip">Fiber</span>
          </div>
          <div class="form-body">
            <div class="odf-meta">
              <div>Box: ${escapeHtml(closureName)}</div>
            </div>
            <div class="form-field">
              <label class="form-label" for="form-modal-attach">Attach fiber</label>
              <select id="form-modal-attach">
                <option value="">Select a fiber</option>
              </select>
              <div class="form-hint">Available fibers are loaded automatically.</div>
            </div>
            <div class="form-field">
              <label class="form-label" for="form-modal-detach">Return fiber</label>
              <select id="form-modal-detach">
                ${detachOptionsHtml}
              </select>
            </div>
            <div class="form-actions">
              <button class="btn" id="form-modal-attach-save" type="button">Attach</button>
              <button class="btn btn-ghost" id="form-modal-detach-save" type="button">Return</button>
              <button class="btn btn-ghost" id="form-modal-cancel" type="button">Close</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderDropFiberWizardMarkup(options = {}) {
    const cableName = options.cableName || "Cable";
    const closureOptions = options.closureOptions || "";
    const fiberOptions = options.fiberOptions || "";
    const ratioOptions = options.ratioOptions || "";
    const colorOptions = options.colorOptions || "";
    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">Drop & Split Fiber</div>
              <div class="form-subtitle">Drop one core into a box and optionally split it.</div>
            </div>
            <span class="form-chip">Splice</span>
          </div>
          <div class="form-body">
            <div class="odf-meta">
              <div>Cable: ${escapeHtml(cableName)}</div>
              <div>Remaining fibers stay in the cable route.</div>
            </div>
            <div class="form-field">
              <label class="form-label" for="drop-closure">Box</label>
              <select id="drop-closure">
                ${closureOptions}
              </select>
              <div class="form-hint">Choose where the dropped fiber will live.</div>
            </div>
            <div class="form-field">
              <label class="form-label" for="drop-fiber">Fiber (core)</label>
              <select id="drop-fiber">
                ${fiberOptions}
              </select>
              <div class="form-hint">Only free fibers are shown.</div>
            </div>
            <div class="form-field">
              <label class="form-label">Mode</label>
              <label class="form-toggle">
                <input id="drop-split-toggle" type="checkbox" checked />
                Split this fiber inside the box
              </label>
            </div>
            <div id="drop-split-fields" class="form-field-group">
              <div class="form-grid">
                <div class="form-field">
                  <label class="form-label" for="drop-split-ratio">Splitter ratio</label>
                  <select id="drop-split-ratio">
                    ${ratioOptions}
                  </select>
                </div>
                <div class="form-field">
                  <label class="form-label" for="drop-split-label">Input label</label>
                  <input id="drop-split-label" placeholder="IN" value="IN" />
                </div>
              </div>
              <div class="form-field">
                <label class="form-label">Connection color<span class="form-required">*</span></label>
                <div class="action-modal__options is-visible" id="drop-color-options">
                  ${colorOptions}
                </div>
                <div class="form-error" id="drop-color-error"></div>
              </div>
              <div class="form-field">
                <label class="form-label" for="drop-conn-label">Connection label</label>
                <input id="drop-conn-label" placeholder="Example: Drop to splitter" />
                <div class="form-hint">Optional label shown on the cable.</div>
              </div>
            </div>
            <div class="form-actions">
              <button class="btn" id="drop-save" type="button">Apply</button>
              <button class="btn btn-ghost" id="drop-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderPlannerTubeCard(group) {
    const tubeNo = group.tubeNo ?? "-";
    const tubeSwatch = getStandardTubeSwatch(tubeNo);
    return `
      <button class="planner-tube-card" type="button" data-tube-select="${escapeHtml(
          String(tubeNo),
      )}" data-tube-drag="${escapeHtml(
          String(tubeNo),
      )}" style="--tube-color:${tubeSwatch.value}">
        <div class="planner-tube-card__title">
          ${renderTubeToken(tubeNo, { compact: true })}
        </div>
        <div class="planner-tube-card__meta">${group.fibers.length} cores</div>
        <div class="planner-tube-card__hint" data-tube-summary="${escapeHtml(
            String(tubeNo),
        )}">Unassigned</div>
      </button>
    `;
}

function renderPlannerTubeDetail(group, assetOptions) {
    const tubeNo = group.tubeNo ?? "-";
    const tubeSwatch = getStandardTubeSwatch(tubeNo);
    const sortedFibers = [...(group.fibers || [])].sort(
        (a, b) => Number(a.fiber_no) - Number(b.fiber_no),
    );
    const fiberOptions = sortedFibers
        .map((fiber) => {
            const core = getCoreTokenData(fiber);
            const label = `${core.text} [${core.colorLabel}]`;
            return `<option value="${fiber.id}">${escapeHtml(label)}</option>`;
        })
        .join("");
    return `
      <div class="planner-tube planner-tube--detail" data-tube-no="${escapeHtml(
          String(tubeNo),
      )}" style="--tube-color:${tubeSwatch.value}">
        <div class="planner-tube__head">
          <div>
            <div class="planner-tube__title">${renderTubeToken(tubeNo, { compact: true })}</div>
            <div class="planner-tube__sub">${group.fibers.length} cores</div>
          </div>
          <div class="planner-tube__actions">
            <button type="button" class="planner-drag" draggable="true" data-tube-drag="${escapeHtml(
                String(tubeNo),
            )}">Drag to map</button>
            <label class="form-toggle">
              <input type="checkbox" data-tube-split />
              Drop & split one core
            </label>
          </div>
        </div>
        <div class="form-field">
          <label class="form-label">Continue to (optional)</label>
          <select data-tube-dest>
            ${assetOptions}
          </select>
          <div class="form-hint">Leave empty to split only. Remaining cores will continue to this destination.</div>
          <div class="planner-tube__assigned" data-tube-assigned>Select destination or drop on the map.</div>
        </div>
        <div class="planner-tube__split" data-tube-split-fields>
          <div class="form-grid">
            <div class="form-field">
              <label class="form-label">Core to drop</label>
              <select data-tube-core>
                ${fiberOptions}
              </select>
            </div>
            <div class="form-field">
              <label class="form-label">Splitter ratio</label>
              <select data-tube-ratio>
                <option value="1:2">1:2</option>
                <option value="1:3">1:3</option>
                <option value="1:4">1:4</option>
                <option value="1:6">1:6</option>
                <option value="1:8">1:8</option>
                <option value="1:16">1:16</option>
                <option value="1:32">1:32</option>
              </select>
            </div>
          </div>
          <div class="planner-note">Choose where each splitter output should go. Percents must total 100%.</div>
          <div class="planner-grid" data-output-list></div>
        </div>
      </div>
    `;
}

function renderDistributionPlannerMarkup(options = {}) {
    const closureOptions = options.closureOptions || "";
    const tubeCardsHtml = options.tubeCardsHtml || "";
    const tubeDetailsHtml = options.tubeDetailsHtml || "";
    const cableName = options.cableName || "Cable";
    const compact = !!options.compact;
    const headHtml = compact
        ? ""
        : `
          <div class="form-head">
            <div>
              <div class="form-title">Distribute Fibers</div>
              <div class="form-subtitle">Route tubes, drop a core, and splice split outputs.</div>
            </div>
            <span class="form-chip">Planner</span>
          </div>
        `;
    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          ${headHtml}
          <div class="form-body">
            <div class="odf-meta">
              <div>Source cable: ${escapeHtml(cableName)}</div>
              <div>Plan the outgoing routes from this location.</div>
            </div>
            <div class="form-field">
              <label class="form-label">Box (splice point)</label>
              <select id="planner-closure">
                ${closureOptions}
              </select>
            </div>
            <div class="planner-board">
              <div class="planner-board__tubes">
                <div class="planner-board__title">Tubes</div>
                <div class="planner-board__list" id="planner-tube-list">
                  ${tubeCardsHtml}
                </div>
              </div>
              <div class="planner-board__lanes">
                <div class="planner-board__title">Route lanes</div>
                <div class="planner-lanes">
                  <div class="planner-lane" data-lane="tower">
                    <div class="planner-lane__head">Towers</div>
                    <div class="planner-lane__list" data-lane-list="tower"></div>
                  </div>
                  <div class="planner-lane" data-lane="manhole">
                    <div class="planner-lane__head">Manholes</div>
                    <div class="planner-lane__list" data-lane-list="manhole"></div>
                  </div>
                  <div class="planner-lane" data-lane="building">
                    <div class="planner-lane__head">Buildings</div>
                    <div class="planner-lane__list" data-lane-list="building"></div>
                  </div>
                </div>
                <div class="planner-note">Drag a tube card into a lane, then choose the exact destination on the right.</div>
              </div>
              <div class="planner-board__detail">
                <div class="planner-board__title">Tube details</div>
                <div class="planner-detail" id="planner-tubes">
                  <div class="planner-detail__empty">Select a tube to configure routing and split outputs.</div>
                  ${tubeDetailsHtml}
                </div>
              </div>
            </div>
            <div class="form-actions">
              <button class="btn" id="planner-apply" type="button">Start Routing</button>
              <button class="btn btn-ghost" id="planner-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function renderDistributionMapPanelMarkup(options = {}) {
    const showBack = !!options.showBack;
    const closureOptions = options.closureOptions || "";
    const tubeCardsHtml = options.tubeCardsHtml || "";
    const tubeDetailsHtml = options.tubeDetailsHtml || "";
    const cableName = options.cableName || "Cable";
    return `
      <div class="map-planner__panel map-planner__panel--inline">
        <div class="map-planner__head">
          <div>
            <div class="map-planner__eyebrow">Map planner</div>
            <div class="map-planner__title">Distribute Fibers</div>
          </div>
          <div class="map-planner__actions">
            ${showBack ? '<button class="btn btn-ghost" id="planner-back" type="button">Back to Cabinet</button>' : ""}
            <button class="btn btn-ghost" id="planner-close" type="button">Close</button>
          </div>
        </div>
        <div class="odf-meta">
          <div>Source cable: ${escapeHtml(cableName)}</div>
          <div>Drag tubes and outputs directly on the map.</div>
        </div>
        <div class="form-field">
          <label class="form-label">Box (splice point)</label>
          <select id="planner-closure">
            ${closureOptions}
          </select>
        </div>
        <div class="map-planner__hint" id="planner-drop-hint">
          Drag a tube chip onto a tower, manhole, or building. Drag outputs to set split routes.
        </div>
        <div class="map-planner__dock">
          <div class="map-planner__tray">
            <div class="map-planner__section-title">Tubes</div>
            <div class="planner-board__list" id="planner-tube-list">
              ${tubeCardsHtml}
            </div>
          </div>
          <div class="map-planner__detail">
            <div class="map-planner__section-title">Details</div>
            <div class="planner-detail" id="planner-tubes">
              <div class="planner-detail__empty">Select a tube to configure routing and split outputs.</div>
              ${tubeDetailsHtml}
            </div>
          </div>
        </div>
        <div class="form-actions">
          <button class="btn" id="planner-apply" type="button">Start Routing</button>
          <button class="btn btn-ghost" id="planner-cancel" type="button">Cancel</button>
        </div>
      </div>
    `;
}

async function getDistributionPlannerData(cableId) {
    const cable = getCabinetCables().find((item) => item.id === cableId);
    const closures = getCabinetClosures();
    if (!cable) {
        await showAlert("Cable not found in this cabinet.", {
            title: "Distribution planner",
            tone: "danger",
        });
        return null;
    }
    ensureLocalFiberNumbers(cable.fibers || []);
    if (!closures.length) {
        await showAlert("Create a box first, then plan the distribution.", {
            title: "No box available",
            tone: "danger",
        });
        return null;
    }

    const activeType = getActiveCabinetType();
    const activeId = getActiveCabinetId();
    const assetOptions = renderAssetSelectOptions(
        ASSET_OPTION_TYPES,
        activeType
            ? { type: activeType.toUpperCase(), id: activeId }
            : null,
    );
    const closureOptions = closures
        .map((closure) => {
            const label = formatClosureLabel(closure);
            return `<option value="${closure.id}">${escapeHtml(label)}</option>`;
        })
        .join("");
    const assigned = getAssignedFiberIds(closures);
    const fibers = (cable.fibers || []).filter((fiber) => {
        if (assigned.has(fiber.id)) {
            return false;
        }
        if (isFiberBusy(fiber.id)) {
            return false;
        }
        return true;
    });
    const tubeGroups = groupFibersByCableTube(fibers);
    if (!tubeGroups.length) {
        await showAlert("No available fibers to distribute on this cable.", {
            title: "Distribution planner",
            tone: "info",
            confirmText: "OK",
        });
        return null;
    }
    const tubeCardsHtml = tubeGroups
        .map((group) => renderPlannerTubeCard(group))
        .join("");
    const tubeDetailsHtml = tubeGroups
        .map((group) => renderPlannerTubeDetail(group, assetOptions))
        .join("");

    return {
        cable,
        closures,
        fibers,
        tubeGroups,
        assetOptions,
        closureOptions,
        tubeCardsHtml,
        tubeDetailsHtml,
    };
}

function updatePlannerTubeAssignment(tubeEl, dest, options = {}) {
    if (!tubeEl) {
        return;
    }
    const assignedEl = tubeEl.querySelector("[data-tube-assigned]");
    if (!assignedEl) {
        return;
    }
    const splitOnly = options.splitOnly === true;
    if (!dest) {
        assignedEl.textContent = splitOnly
            ? "Split only (no tube route)."
            : "Select destination or drop on the map.";
        tubeEl.classList.toggle("is-assigned", splitOnly);
        return;
    }
    const label = formatAssetLabel(dest.type.toLowerCase(), dest.id);
    assignedEl.textContent = `Assigned to ${label}`;
    tubeEl.classList.add("is-assigned");
}

function bindOutputDragHandlers(tubeEl) {
    if (!tubeEl) {
        return;
    }
    const tubeNo = Number(tubeEl.getAttribute("data-tube-no"));
    const rows = tubeEl.querySelectorAll(".planner-output[data-output-no]");
    rows.forEach((row) => {
        row.addEventListener("dragstart", (event) => {
            if (!Number.isFinite(tubeNo)) {
                return;
            }
            const outputNo = Number(row.getAttribute("data-output-no"));
            if (!Number.isFinite(outputNo)) {
                return;
            }
            distributionMapDrag = {
                tubeNo,
                outputNo,
                hoverAsset: null,
                type: "output",
            };
            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = "copy";
                event.dataTransfer.setData("text/output", String(outputNo));
                event.dataTransfer.setData("text/plain", String(outputNo));
            }
            map?.dragPan?.disable();
            const canvas = map?.getCanvas?.();
            if (canvas) {
                canvas.style.cursor = "copy";
            }
            updateDistributionDropHint(
                `Drag output ${outputNo} to assign destination.`,
                "active",
            );
        });
        row.addEventListener("dragend", () => {
            distributionMapDrag = null;
            updateDistributionHover(null);
            map?.dragPan?.enable();
            const canvas = map?.getCanvas?.();
            if (canvas) {
                canvas.style.cursor = "";
            }
            updateDistributionDropHint();
        });
    });
}

function bindDistributionPlannerFields(container, assetOptions, options = {}) {
    const tubeEls = Array.from(
        container.querySelectorAll("#planner-tubes .planner-tube"),
    );
    const onAssignmentChange =
        typeof options.onAssignmentChange === "function"
            ? options.onAssignmentChange
            : null;
    tubeEls.forEach((tubeEl) => {
        const splitToggle = tubeEl.querySelector("[data-tube-split]");
        const splitFields = tubeEl.querySelector("[data-tube-split-fields]");
        const ratioSelect = tubeEl.querySelector("[data-tube-ratio]");
        const outputList = tubeEl.querySelector("[data-output-list]");
        const destSelect = tubeEl.querySelector("[data-tube-dest]");

        const updateSplitVisibility = () => {
            if (!splitFields || !splitToggle) return;
            splitFields.classList.toggle("is-open", splitToggle.checked);
        };
        const syncOutputDestinations = () => {
            if (!outputList || !destSelect) return;
            const value = destSelect.value;
            if (!value) return;
            outputList.querySelectorAll("[data-output-dest]").forEach((el) => {
                if (!el.value) {
                    el.value = value;
                }
            });
        };
        const syncAssigned = () => {
            const dest = parseAssetValue(destSelect?.value || "");
            const splitOnly = !dest && !!splitToggle?.checked;
            updatePlannerTubeAssignment(tubeEl, dest, { splitOnly });
            if (onAssignmentChange) {
                onAssignmentChange();
            }
        };

        if (splitToggle) {
            splitToggle.onchange = () => {
                updateSplitVisibility();
                syncAssigned();
            };
        }
        if (ratioSelect && outputList) {
            ratioSelect.onchange = () => {
                const value = ratioSelect.value || "1:8";
                const count = Number(value.split(":")[1] || 0);
                renderPlannerOutputs(outputList, count, assetOptions);
                syncOutputDestinations();
                bindOutputDragHandlers(tubeEl);
            };
        }
        if (destSelect) {
            destSelect.onchange = () => {
                syncOutputDestinations();
                syncAssigned();
            };
        }
        updateSplitVisibility();
        if (ratioSelect && outputList) {
            const value = ratioSelect.value || "1:8";
            const count = Number(value.split(":")[1] || 0);
            renderPlannerOutputs(outputList, count, assetOptions);
            syncOutputDestinations();
        }
        bindOutputDragHandlers(tubeEl);
        syncAssigned();
    });
    return tubeEls;
}

function setActivePlannerTube(container, tubeNo) {
    if (!container) {
        return;
    }
    const target = String(tubeNo);
    const cards = Array.from(
        container.querySelectorAll("[data-tube-select]"),
    );
    const details = Array.from(
        container.querySelectorAll("#planner-tubes .planner-tube"),
    );
    let hasActive = false;
    cards.forEach((card) => {
        const isActive = card.getAttribute("data-tube-select") === target;
        card.classList.toggle("is-active", isActive);
        if (isActive) {
            hasActive = true;
        }
    });
    details.forEach((detail) => {
        const isActive = detail.getAttribute("data-tube-no") === target;
        detail.classList.toggle("is-active", isActive);
        if (isActive) {
            detail.scrollIntoView({ block: "nearest", behavior: "smooth" });
        }
    });
    const empty = container.querySelector(".planner-detail__empty");
    if (empty) {
        empty.classList.toggle("is-hidden", hasActive);
    }
}

function updatePlannerLaneAssignments(container) {
    if (!container) {
        return;
    }
    const laneLists = {
        tower: container.querySelector('[data-lane-list="tower"]'),
        manhole: container.querySelector('[data-lane-list="manhole"]'),
        building: container.querySelector('[data-lane-list="building"]'),
    };
    const laneItems = {
        tower: [],
        manhole: [],
        building: [],
    };
    const detailPanels = Array.from(
        container.querySelectorAll("#planner-tubes .planner-tube"),
    );
    detailPanels.forEach((detail) => {
        const tubeNo = detail.getAttribute("data-tube-no");
        const destSelect = detail.querySelector("[data-tube-dest]");
        const dest = parseAssetValue(destSelect?.value || "");
        const splitToggle = detail.querySelector("[data-tube-split]");
        let laneType = dest?.type ? dest.type.toLowerCase() : null;
        if (!laneType) {
            laneType = detail.dataset.lane || null;
        }
        if (dest?.type) {
            detail.dataset.lane = laneType;
        }
        const card = container.querySelector(
            `[data-tube-select="${tubeNo}"]`,
        );
        const hint = card?.querySelector(".planner-tube-card__hint");
        let hintText = "Unassigned";
        if (destSelect && dest) {
            const selected = destSelect.selectedOptions?.[0];
            if (selected?.textContent) {
                hintText = selected.textContent;
            } else {
                hintText = `${dest.type} #${dest.id}`;
            }
        } else if (splitToggle?.checked) {
            hintText = "Split only";
        } else if (laneType) {
            hintText = `Choose ${laneType.charAt(0).toUpperCase()}${laneType.slice(1)}`;
        }
        if (hint) {
            hint.textContent = hintText;
        }
        if (!laneType || !laneItems[laneType]) {
            return;
        }
        const swatch = getStandardTubeSwatch(tubeNo);
        const label = getTubeTokenData(tubeNo).text;
        laneItems[laneType].push(`
          <button class="planner-lane__item" type="button" data-tube-select="${escapeHtml(
              String(tubeNo),
          )}" style="--tube-color:${swatch.value}" title="${escapeHtml(
              hintText,
          )}">
            ${renderTubeToken(tubeNo, { compact: true })}
          </button>
        `);
    });
    Object.entries(laneLists).forEach(([lane, list]) => {
        if (!list) {
            return;
        }
        const items = laneItems[lane] || [];
        list.innerHTML = items.length
            ? items.join("")
            : '<div class="planner-lane__empty">Drop tubes here</div>';
    });
    const laneButtons = container.querySelectorAll(".planner-lane__item");
    laneButtons.forEach((btn) => {
        btn.onclick = () => {
            const tubeNo = btn.getAttribute("data-tube-select");
            if (tubeNo) {
                setActivePlannerTube(container, tubeNo);
            }
        };
    });
}

function bindPlannerBoardInteractions(container) {
    if (!container) {
        return;
    }
    const tubeCards = Array.from(
        container.querySelectorAll("[data-tube-select]"),
    );
    tubeCards.forEach((card) => {
        card.onclick = () => {
            const tubeNo = card.getAttribute("data-tube-select");
            if (tubeNo) {
                setActivePlannerTube(container, tubeNo);
            }
        };
        card.onkeydown = (event) => {
            if (event.key !== "Enter" && event.key !== " ") {
                return;
            }
            event.preventDefault();
            const tubeNo = card.getAttribute("data-tube-select");
            if (tubeNo) {
                setActivePlannerTube(container, tubeNo);
            }
        };
        card.addEventListener("dragstart", (event) => {
            const tubeNo = card.getAttribute("data-tube-select");
            if (!tubeNo || !event.dataTransfer) {
                return;
            }
            distributionMapDrag = {
                tubeNo: Number(tubeNo),
                hoverAsset: null,
                type: "tube",
            };
            event.dataTransfer.setData("text/tube", tubeNo);
            event.dataTransfer.setData("text/plain", tubeNo);
            map?.dragPan?.disable();
            const canvas = map?.getCanvas?.();
            if (canvas) {
                canvas.style.cursor = "copy";
            }
            updateDistributionDropHint(
                `Drag ${getTubeTokenData(tubeNo).text} onto a destination asset.`,
                "active",
            );
        });
        card.addEventListener("dragend", () => {
            distributionMapDrag = null;
            updateDistributionHover(null);
            map?.dragPan?.enable();
            const canvas = map?.getCanvas?.();
            if (canvas) {
                canvas.style.cursor = "";
            }
            updateDistributionDropHint();
        });
    });

    const laneLists = Array.from(
        container.querySelectorAll("[data-lane-list]"),
    );
    laneLists.forEach((list) => {
        const laneType = list.getAttribute("data-lane-list");
        list.addEventListener("dragover", (event) => {
            event.preventDefault();
            list.classList.add("is-over");
        });
        list.addEventListener("dragleave", () => {
            list.classList.remove("is-over");
        });
        list.addEventListener("drop", (event) => {
            event.preventDefault();
            list.classList.remove("is-over");
            const tubeNo =
                event.dataTransfer?.getData("text/tube") ||
                event.dataTransfer?.getData("text/plain") ||
                distributionMapDrag?.tubeNo;
            if (!tubeNo || !laneType) {
                return;
            }
            const detail = container.querySelector(
                `#planner-tubes .planner-tube[data-tube-no="${tubeNo}"]`,
            );
            if (!detail) {
                return;
            }
            detail.dataset.lane = laneType;
            setActivePlannerTube(container, tubeNo);
            updatePlannerLaneAssignments(container);
        });
    });

    updatePlannerLaneAssignments(container);
    const first = container.querySelector("[data-tube-select]");
    if (first) {
        setActivePlannerTube(container, first.getAttribute("data-tube-select"));
    }
}

async function buildDistributionPlanFromUI({ tubeEls, fibers, cable, closureId }) {
    if (!closureId) {
        await showAlert("Select a box to continue.", {
            title: "Missing box",
            tone: "danger",
        });
        return null;
    }

    const fiberMap = new Map(
        fibers.map((fiber) => [fiber.id, fiber]),
    );
    const tubePlans = [];

    for (const tubeEl of tubeEls) {
        const tubeNo = Number(tubeEl.getAttribute("data-tube-no"));
        if (!Number.isFinite(tubeNo)) {
            await showAlert("Tube numbers are missing for this cable.", {
                title: "Planner error",
                tone: "danger",
            });
            return null;
        }
        const destValue = tubeEl.querySelector("[data-tube-dest]")?.value;
        const dest = parseAssetValue(destValue);
        const splitToggle = tubeEl.querySelector("[data-tube-split]");
        const drop = { enabled: splitToggle?.checked || false };
        if (!dest) {
            if (!drop.enabled) {
                // Skip unassigned tubes so users can distribute only the ones they choose.
                continue;
            }
            // Allow split-only routing with no tube destination.
        }

        const tubeFibers = fibers.filter(
            (fiber) => Number(fiber.tube_no) === tubeNo,
        );
        let dropPlan = null;
        if (drop.enabled) {
            const coreValue = Number(
                tubeEl.querySelector("[data-tube-core]")?.value || "",
            );
            const dropFiber = fiberMap.get(coreValue);
            if (!dropFiber) {
                await showAlert("Choose a core to drop and split.", {
                    title: "Missing core",
                    tone: "danger",
                });
                return null;
            }
            const ratio = tubeEl.querySelector("[data-tube-ratio]")?.value || "1:8";
            const outputRows = Array.from(
                tubeEl.querySelectorAll("[data-output-list] .planner-output"),
            );
            const outputs = [];
            let percentSum = 0;
            for (const row of outputRows) {
                const outDestValue = row.querySelector("[data-output-dest]")?.value;
                const outDest = parseAssetValue(outDestValue);
                if (!outDest) {
                    await showAlert("Select destinations for all splitter outputs.", {
                        title: "Missing output destination",
                        tone: "danger",
                    });
                    return null;
                }
                const tubeValue = Number(
                    row.querySelector("[data-output-tube]")?.value || "",
                );
                const tubeNumber = Number.isFinite(tubeValue) && tubeValue > 0
                    ? tubeValue
                    : 1;
                const percentValue = Number(
                    row.querySelector("[data-output-percent]")?.value || "",
                );
                if (!Number.isFinite(percentValue) || percentValue < 0 || percentValue > 100) {
                    await showAlert("Each splitter output must have a percent between 0 and 100.", {
                        title: "Invalid percent",
                        tone: "danger",
                    });
                    return null;
                }
                percentSum += percentValue;
                outputs.push({
                    dest: outDest,
                    tubeNo: tubeNumber,
                    percent: percentValue,
                });
            }
            if (Math.abs(percentSum - 100) > 0.01) {
                await showAlert(
                    `Splitter output percents must equal 100%. Current total: ${percentSum}%.`,
                    {
                        title: "Percent total mismatch",
                        tone: "danger",
                    },
                );
                return null;
            }
            dropPlan = {
                fiberId: dropFiber.id,
                ratio,
                outputs,
            };
        }

        tubePlans.push({
            tubeNo,
            dest: dest || null,
            fibers: tubeFibers,
            drop: dropPlan,
        });
    }

    if (!tubePlans.length) {
        await showAlert("Select at least one tube destination or split a core.", {
            title: "No tubes selected",
            tone: "danger",
        });
        return null;
    }

    return {
        cable,
        closureId,
        tubePlans,
    };
}

function openCurrentCabinetModal() {
    const type = getActiveCabinetType();
    if (type === "tower" && currentTower) {
        openCabinetModal(currentTower, "tower");
        return;
    }
    if (type === "manhole" && currentManhole) {
        openCabinetModal(currentManhole, "manhole");
        return;
    }
    if (type === "building" && currentBuilding) {
        openCabinetModal(currentBuilding, "building");
        return;
    }
    if (currentSite) {
        const mode = getSiteCabinetViewMode();
        openCabinetModal(currentSite, mode);
    }
}

function findNearestAssetFromData(point, types, maxDistance) {
    if (!map || !mapFeatureData) {
        return null;
    }
    if (!point || !Number.isFinite(point.x) || !Number.isFinite(point.y)) {
        return null;
    }
    const limit = Number.isFinite(maxDistance) ? maxDistance : 18;
    let best = null;
    (types || []).forEach((type) => {
        const key = ASSET_LAYER_KEYS[type];
        const collection = key ? mapFeatureData?.[key] : null;
        const features = collection?.features || [];
        features.forEach((feature) => {
            const coords = feature?.geometry?.coordinates;
            if (!Array.isArray(coords) || coords.length < 2) {
                return;
            }
            const projected = map.project(coords);
            if (
                !Number.isFinite(projected?.x) ||
                !Number.isFinite(projected?.y)
            ) {
                return;
            }
            const distance = Math.hypot(
                projected.x - point.x,
                projected.y - point.y,
            );
            if (!Number.isFinite(distance) || distance > limit) {
                return;
            }
            const id = Number(feature?.properties?.id);
            if (!Number.isFinite(id)) {
                return;
            }
            if (!best || distance < best.distance) {
                best = { kind: type, id, distance };
            }
        });
    });
    if (!best) {
        return null;
    }
    return { kind: best.kind, id: best.id };
}

function getAssetFromPoint(point, options = {}) {
    if (!map) {
        return null;
    }
    if (!point || !Number.isFinite(point.x) || !Number.isFinite(point.y)) {
        return null;
    }
    const allowDataFallback = options.allowDataFallback === true;
    const maxDistance = 18 * currentPinSize;
    const layers = getAllAssetQueryLayers(ASSET_OPTION_TYPES);
    if (!layers.length) {
        return null;
    }
    const normalizeKind = (value) => {
        if (!value) return null;
        const lower = String(value).toLowerCase();
        if (lower === "tower" || lower === "towers") return "tower";
        if (lower === "manhole" || lower === "manholes") return "manhole";
        if (lower === "building" || lower === "buildings") return "building";
        if (lower === "site" || lower === "sites") return "site";
        return null;
    };
    const pickClosestAsset = (features, limitDistance = null) => {
        if (!features || !features.length) {
            return null;
        }
        let best = null;
        features.forEach((feature) => {
            const id = Number(feature?.properties?.id);
            if (!Number.isFinite(id)) {
                return;
            }
            const kind =
                normalizeKind(feature?.properties?.kind) ||
                normalizeKind(feature?.layer?.id?.replace("-unclustered", ""));
            if (!kind) {
                return;
            }
            if (feature.geometry?.type !== "Point") {
                return;
            }
            const coords = feature.geometry.coordinates;
            if (!Array.isArray(coords)) {
                return;
            }
            const projected = map.project(coords);
            if (
                !Number.isFinite(projected?.x) ||
                !Number.isFinite(projected?.y)
            ) {
                return;
            }
            const distance = Math.hypot(
                projected.x - point.x,
                projected.y - point.y,
            );
            if (!Number.isFinite(distance)) {
                return;
            }
            if (!best || distance < best.distance) {
                best = { kind, id, distance };
            }
        });
        if (!best) {
            return null;
        }
        if (Number.isFinite(limitDistance) && best.distance > limitDistance) {
            return null;
        }
        return { kind: best.kind, id: best.id };
    };
    let asset = pickClosestAsset(
        map.queryRenderedFeatures(point, { layers }),
        maxDistance,
    );
    if (!asset) {
        const pad = 8;
        asset = pickClosestAsset(
            map.queryRenderedFeatures(
                [
                    [point.x - pad, point.y - pad],
                    [point.x + pad, point.y + pad],
                ],
                { layers },
            ),
            maxDistance,
        );
    }
    if (!asset && allowDataFallback) {
        asset = findNearestAssetFromData(point, ASSET_OPTION_TYPES, maxDistance);
    }
    return asset;
}

function getMapPointFromEvent(event) {
    const container = map?.getContainer?.() || map?.getCanvas?.();
    if (!container) {
        return null;
    }
    const rect = container.getBoundingClientRect();
    let clientX = Number(event?.clientX);
    let clientY = Number(event?.clientY);
    if (
        !Number.isFinite(clientX) ||
        !Number.isFinite(clientY) ||
        (clientX === 0 && clientY === 0)
    ) {
        const pageX = Number(event?.pageX);
        const pageY = Number(event?.pageY);
        if (Number.isFinite(pageX) && Number.isFinite(pageY)) {
            clientX = pageX - window.scrollX;
            clientY = pageY - window.scrollY;
        }
    }
    if (!Number.isFinite(clientX) || !Number.isFinite(clientY)) {
        return null;
    }
    const x = clientX - rect.left;
    const y = clientY - rect.top;
    if (!Number.isFinite(x) || !Number.isFinite(y)) {
        return null;
    }
    if (x < 0 || y < 0 || x > rect.width || y > rect.height) {
        return null;
    }
    return { x, y };
}

function updateDistributionDropHint(text, tone = "default") {
    if (!distributionMapPanel) {
        return;
    }
    const hint = distributionMapPanel.querySelector("#planner-drop-hint");
    if (!hint) {
        return;
    }
    hint.textContent =
        text || "Drag a tube chip onto a tower, manhole, or building.";
    hint.dataset.tone = tone;
}


function showRoutingBanner(label) {
    const mapEl = document.getElementById("map");
    if (!mapEl) {
        return;
    }
    let banner = document.getElementById("map-routing-banner");
    if (!banner) {
        banner = document.createElement("div");
        banner.id = "map-routing-banner";
        banner.className = "map-routing-banner";
        banner.innerHTML = `
          <div class="map-routing-banner__title">Distribution routing</div>
          <div class="map-routing-banner__text"></div>
        `;
        mapEl.appendChild(banner);
    }
    const textEl = banner.querySelector(".map-routing-banner__text");
    if (textEl) {
        textEl.textContent = label
            ? `Draw cable to ${label}. Click route points, then click the destination asset.`
            : "Draw cable to the destination asset.";
    }
    banner.classList.add("is-open");
}

function hideRoutingBanner() {
    const banner = document.getElementById("map-routing-banner");
    if (!banner) {
        return;
    }
    banner.classList.remove("is-open");
}

function activateDistributionMapDropZone() {
    if (!map || distributionMapDropHandlers) {
        return;
    }
    const canvas = map.getCanvasContainer();
    const onDragOver = (event) => {
        if (!distributionMapPlan || !distributionMapDrag) {
            return;
        }
        event.preventDefault();
        const point = getMapPointFromEvent(event);
        if (!point) {
            distributionMapDrag.hoverAsset = null;
            updateDistributionHover(null);
            updateDistributionDropHint("Drag over a visible asset to assign.");
            return;
        }
        const asset = getAssetFromPoint(point);
        if (!asset) {
            distributionMapDrag.hoverAsset = null;
            updateDistributionHover(null);
            updateDistributionDropHint("Drop on an asset pin to assign.");
            return;
        }
        distributionMapDrag.hoverAsset = asset;
        updateDistributionHover(asset);
        const outputNo = distributionMapDrag.outputNo;
        if (outputNo) {
            updateDistributionDropHint(
                `Drop to assign output ${outputNo} to ${formatAssetLabel(
                    asset.kind,
                    asset.id,
                )}.`,
                "active",
            );
        } else {
            updateDistributionDropHint(
                `Drop to assign ${formatAssetLabel(asset.kind, asset.id)}.`,
                "active",
            );
        }
    };
    const onDrop = (event) => {
        if (!distributionMapPlan || !distributionMapDrag) {
            return;
        }
        event.preventDefault();
        const point = getMapPointFromEvent(event);
        if (!point && !distributionMapDrag.hoverAsset) {
            updateDistributionDropHint("Drop on an asset pin to assign.", "warn");
            return;
        }
        const asset =
            (point && getAssetFromPoint(point, { allowDataFallback: true })) ||
            distributionMapDrag.hoverAsset;
        if (!asset) {
            updateDistributionHover(null);
            updateDistributionDropHint("Drop on an asset pin to assign.", "warn");
            return;
        }
        const tubeNo = distributionMapDrag.tubeNo;
        if (distributionMapDrag.outputNo) {
            const outputNo = distributionMapDrag.outputNo;
            const tubeEl = distributionMapPanel?.querySelector(
                `.planner-tube[data-tube-no="${tubeNo}"]`,
            );
            const outputRow = tubeEl?.querySelector(
                `.planner-output[data-output-no="${outputNo}"]`,
            );
            const outputSelect = outputRow?.querySelector("[data-output-dest]");
            if (outputSelect) {
                outputSelect.value = `${asset.kind.toUpperCase()}:${asset.id}`;
                outputSelect.dispatchEvent(new Event("change"));
                updateDistributionHover(null);
                updateDistributionDropHint(
                    `Assigned output ${outputNo} to ${formatAssetLabel(
                        asset.kind,
                        asset.id,
                    )}.`,
                    "success",
                );
                return;
            }
        }
        const tubeEl = distributionMapPanel?.querySelector(
            `.planner-tube[data-tube-no="${tubeNo}"]`,
        );
        const destSelect = tubeEl?.querySelector("[data-tube-dest]");
        if (!destSelect) {
            return;
        }
        destSelect.value = `${asset.kind.toUpperCase()}:${asset.id}`;
        destSelect.dispatchEvent(new Event("change"));
        updateDistributionHover(null);
        updateDistributionDropHint(
            `Assigned ${getTubeTokenData(tubeNo).text} to ${formatAssetLabel(asset.kind, asset.id)}.`,
            "success",
        );
    };
    const onDragLeave = () => {
        if (!distributionMapPlan) {
            return;
        }
        updateDistributionHover(null);
        updateDistributionDropHint();
    };
    canvas.addEventListener("dragover", onDragOver);
    canvas.addEventListener("drop", onDrop);
    canvas.addEventListener("dragleave", onDragLeave);
    distributionMapDropHandlers = { canvas, onDragOver, onDrop, onDragLeave };
}

function deactivateDistributionMapDropZone() {
    if (!distributionMapDropHandlers) {
        return;
    }
    const { canvas, onDragOver, onDrop, onDragLeave } =
        distributionMapDropHandlers;
    canvas.removeEventListener("dragover", onDragOver);
    canvas.removeEventListener("drop", onDrop);
    canvas.removeEventListener("dragleave", onDragLeave);
    distributionMapDropHandlers = null;
}

function closeDistributionMapPlanner(options = {}) {
    const reopen = !!options.reopenCabinet;
    const keepMap = !!options.keepMap;
    distributionMapPlan = null;
    distributionMapDrag = null;
    updateDistributionHover(null);
    deactivateDistributionMapDropZone();
    map?.dragPan?.enable();
    const canvas = map?.getCanvas?.();
    if (canvas) {
        canvas.style.cursor = "";
    }
    if (distributionMapPanel) {
        distributionMapPanel.remove();
        distributionMapPanel = null;
    }
    if (!keepMap) {
        document.body.classList.remove("map-distribute-active");
    }
    updateDistributionDropHint();
    if (reopen && !keepMap) {
        openCurrentCabinetModal();
    }
    window.requestAnimationFrame(() => {
        map.resize();
    });
}

function bindDistributionMapDragHandles(container) {
    const dragHandles = Array.from(
        container.querySelectorAll("[data-tube-drag]"),
    );
    dragHandles.forEach((handle) => {
        handle.addEventListener("dragstart", (event) => {
            if (!distributionMapPlan) {
                event.preventDefault();
                return;
            }
            const tubeNo = Number(handle.getAttribute("data-tube-drag"));
            if (!Number.isFinite(tubeNo)) {
                event.preventDefault();
                return;
            }
            distributionMapDrag = { tubeNo, hoverAsset: null };
            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = "copy";
                event.dataTransfer.setData("text/tube", String(tubeNo));
                event.dataTransfer.setData("text/plain", String(tubeNo));
            }
            map?.dragPan?.disable();
            const canvas = map?.getCanvas?.();
            if (canvas) {
                canvas.style.cursor = "copy";
            }
            updateDistributionDropHint("Drag over an asset pin to assign.", "active");
        });
        handle.addEventListener("dragend", () => {
            distributionMapDrag = null;
            updateDistributionHover(null);
            map?.dragPan?.enable();
            const canvas = map?.getCanvas?.();
            if (canvas) {
                canvas.style.cursor = "";
            }
            updateDistributionDropHint();
        });
    });
}


function buildFiberSelectOptions(fibers) {
    const groups = groupFibersByCableTube(fibers || []);
    if (!groups.length) {
        return '<option value="">No available fibers</option>';
    }
    return groups
        .map((group) => {
            const tube = getTubeTokenData(group.tubeNo);
            const label = `${tube.text} [${tube.colorLabel}]`;
            const options = group.fibers
                .map((fiber) => {
                    const labelText = formatFiberOptionText(fiber, {
                        includeCable: false,
                    });
                    return `<option value="${fiber.id}">${escapeHtml(labelText)}</option>`;
                })
                .join("");
            return `<optgroup label="${escapeHtml(label)}">${options}</optgroup>`;
        })
        .join("");
}

async function openDropFiberWizard(cableId) {
    const cables = getCabinetCables();
    const closures = getCabinetClosures();
    if (!cableId || !cables.length) {
        await showAlert("No cable selected.", {
            title: "Drop fiber",
            tone: "danger",
            confirmText: "OK",
        });
        return;
    }
    const cable = cables.find((item) => item.id === cableId);
    if (!cable) {
        await showAlert("Cable not found in this cabinet.", {
            title: "Drop fiber",
            tone: "danger",
            confirmText: "OK",
        });
        return;
    }
    ensureLocalFiberNumbers(cable.fibers || []);
    if (!closures.length) {
        await showAlert("Create a box first, then try again.", {
            title: "No box available",
            tone: "danger",
            confirmText: "OK",
        });
        return;
    }

    const assigned = getAssignedFiberIds(closures);
    const fibers = (cable.fibers || []).filter((fiber) => {
        if (assigned.has(fiber.id)) {
            return false;
        }
        return true;
    });
    if (!fibers.length) {
        await showAlert("No free fibers available in this cable.", {
            title: "Drop fiber",
            tone: "info",
            confirmText: "OK",
        });
        return;
    }

    const closureOptions = closures
        .map((closure) => {
            const label = formatClosureLabel(closure);
            return `<option value="${closure.id}">${escapeHtml(label)}</option>`;
        })
        .join("");

    const fiberOptions = buildFiberSelectOptions(fibers);
    const ratioOptions = ["1:2", "1:3", "1:4", "1:6", "1:8", "1:16", "1:32"]
        .map((ratio) => `<option value="${ratio}">${ratio}</option>`)
        .join("");
    const colorOptions = FIBER_COLORS.map((color) => {
        const isSelected = color.value === DEFAULT_CONN_COLOR;
        return `
          <button type="button" class="action-option${isSelected ? " is-selected" : ""}" data-color="${color.value}" style="--swatch:${color.value};">
            <span class="action-option__swatch"></span>
            <span class="action-option__label">${escapeHtml(color.label)}</span>
          </button>
        `;
    }).join("");

    openFormModal({
        eyebrow: "Splice",
        title: "Drop & Split Fiber",
        content: renderDropFiberWizardMarkup({
            cableName: cable.name || formatCableFallbackName(cable.id),
            closureOptions,
            fiberOptions,
            ratioOptions,
            colorOptions,
        }),
        onClose: () => {},
    });

    const closureSelect = document.getElementById("drop-closure");
    const fiberSelect = document.getElementById("drop-fiber");
    const splitToggle = document.getElementById("drop-split-toggle");
    const splitFields = document.getElementById("drop-split-fields");
    const ratioSelect = document.getElementById("drop-split-ratio");
    const inLabelInput = document.getElementById("drop-split-label");
    const optionsWrap = document.getElementById("drop-color-options");
    const colorError = document.getElementById("drop-color-error");
    const noteInput = document.getElementById("drop-conn-label");
    const saveBtn = document.getElementById("drop-save");
    const cancelBtn = document.getElementById("drop-cancel");

    let selectedColor = DEFAULT_CONN_COLOR;

    const setSelectedColor = (value) => {
        selectedColor = value;
        const buttons = optionsWrap
            ? Array.from(optionsWrap.querySelectorAll(".action-option"))
            : [];
        buttons.forEach((btn) => {
            btn.classList.toggle("is-selected", btn.dataset.color === value);
        });
        if (colorError) {
            colorError.textContent = "";
            colorError.classList.remove("is-visible");
        }
    };

    if (optionsWrap) {
        optionsWrap.querySelectorAll(".action-option").forEach((btn) => {
            btn.onclick = () => setSelectedColor(btn.dataset.color || "");
        });
    }

    const updateSplitFields = () => {
        if (!splitFields || !splitToggle) return;
        splitFields.style.display = splitToggle.checked ? "grid" : "none";
    };
    if (splitToggle) {
        splitToggle.onchange = () => updateSplitFields();
    }
    updateSplitFields();
    setSelectedColor(selectedColor);

    if (cancelBtn) {
        cancelBtn.onclick = () => closeFormModal();
    }

    if (saveBtn) {
        saveBtn.onclick = async () => {
            const closureId = Number(closureSelect?.value || "");
            const fiberId = Number(fiberSelect?.value || "");
            if (!closureId || !fiberId) {
                await showAlert("Select a box and a fiber to continue.", {
                    title: "Missing selection",
                    tone: "danger",
                    confirmText: "OK",
                });
                return;
            }
            const fiber = fibers.find((item) => item.id === fiberId);
            if (!fiber) {
                await showAlert("Selected fiber is no longer available.", {
                    title: "Fiber unavailable",
                    tone: "danger",
                });
                return;
            }

            try {
                await assignFiberToClosure(closureId, fiber);
            } catch (err) {
                console.error(err);
                await showAlert(
                    "That fiber is already assigned to another box. Please choose a free core.",
                    {
                        title: "Fiber already assigned",
                        tone: "danger",
                        confirmText: "OK",
                    },
                );
                return;
            }

            if (splitToggle?.checked) {
                if (!selectedColor) {
                    if (colorError) {
                        colorError.textContent = "Choose a color.";
                        colorError.classList.add("is-visible");
                    }
                    return;
                }
                const ratio = ratioSelect?.value || "1:8";
                const inLabel = inLabelInput?.value?.trim() || "IN";
                let createdSplitterId = null;
                try {
                    const created = await api(
                        `/api/closures/${closureId}/splitters`,
                        "POST",
                        {
                            ratio,
                            in_port_label: inLabel,
                        },
                    );
                    createdSplitterId = created?.id ?? null;
                } catch (err) {
                    console.error(err);
                    await showAlert("Failed to create the splitter.", {
                        title: "Splitter failed",
                        tone: "danger",
                    });
                    return;
                }

                await reloadCabinetAfterAssignment();

                const refreshedClosures = getCabinetClosures();
                const refreshedClosure = refreshedClosures.find(
                    (item) => item.id === closureId,
                );
                const splitter = refreshedClosure?.splitters?.find(
                    (item) => item.id === createdSplitterId,
                );
                const inputPort = splitter?.ports?.find(
                    (port) => port.port_no === 0,
                );
                if (!inputPort) {
                    await showAlert(
                        "Splitter created. Connect the dropped fiber to the splitter input.",
                        {
                            title: "Connect fiber",
                            tone: "info",
                            confirmText: "OK",
                        },
                    );
                    closeFormModal({ skipOnClose: true });
                    return;
                }

                try {
                    await connectEndpoints(
                        { type: "FIBER", id: fiberId },
                        { type: "SPLITTER_PORT", id: inputPort.id },
                        noteInput?.value?.trim() || null,
                        selectedColor,
                    );
                } catch (err) {
                    console.error(err);
                    await showAlert("Failed to connect fiber to splitter.", {
                        title: "Connection failed",
                        tone: "danger",
                    });
                    return;
                }

                await reloadCabinetAfterAssignment();
                closeFormModal({ skipOnClose: true });
                await showAlert("Fiber dropped and connected to splitter input.", {
                    title: "Drop complete",
                    tone: "info",
                    confirmText: "OK",
                });
                return;
            }

            await reloadCabinetAfterAssignment();
            closeFormModal({ skipOnClose: true });
            await showAlert("Fiber dropped to the selected box.", {
                title: "Drop complete",
                tone: "info",
                confirmText: "OK",
            });
        };
    }
}

function renderPlannerOutputRow(outputNo, assetOptions, defaultPercent) {
    const valueAttr =
        Number.isFinite(defaultPercent) && defaultPercent >= 0
            ? ` value="${defaultPercent}"`
            : "";
    return `
      <div class="planner-output" data-output-no="${outputNo}" draggable="true" data-output-drag="${outputNo}">
        <div class="planner-output__label">Out ${outputNo}<span class="planner-output__hint">drag</span></div>
        <select data-output-dest>
          ${assetOptions}
        </select>
        <input data-output-tube type="number" min="1" placeholder="Tube #" />
        <input data-output-percent type="number" min="0" max="100" step="1" placeholder="Percent %"${valueAttr} />
      </div>
    `;
}

function renderPlannerOutputs(container, count, assetOptions) {
    if (!container) {
        return;
    }
    const total = Number(count);
    if (!Number.isFinite(total) || total < 1) {
        container.innerHTML = "";
        return;
    }
    const rows = [];
    const base = Math.floor(100 / total);
    const remainder = 100 - base * total;
    for (let i = 1; i <= total; i += 1) {
        const percent = base + (i === 1 ? remainder : 0);
        rows.push(renderPlannerOutputRow(i, assetOptions, percent));
    }
    container.innerHTML = rows.join("");
}

async function openDistributionPlanner(cableId) {
    const data = await getDistributionPlannerData(cableId);
    if (!data) {
        return;
    }
    if (map) {
        openDistributionPlannerOnMap(data);
        return;
    }
    openDistributionPlannerModal(data);
}

function openDistributionPlannerModal(data) {
    openFormModal({
        eyebrow: "Planner",
        title: "Distribute Fibers",
        content: renderDistributionPlannerMarkup({
            cableName: data.cable.name || formatCableFallbackName(data.cable.id),
            closureOptions: data.closureOptions,
            tubeCardsHtml: data.tubeCardsHtml,
            tubeDetailsHtml: data.tubeDetailsHtml,
        }),
    });

    const cancelBtn = document.getElementById("planner-cancel");
    if (cancelBtn) {
        cancelBtn.onclick = () => closeFormModal();
    }

    const tubeEls = bindDistributionPlannerFields(document, data.assetOptions, {
        onAssignmentChange: () => updatePlannerLaneAssignments(document),
    });
    bindPlannerBoardInteractions(document);
    const applyBtn = document.getElementById("planner-apply");
    if (!applyBtn) {
        return;
    }
    applyBtn.onclick = async () => {
        const closureId = Number(
            document.getElementById("planner-closure")?.value || "",
        );
        const plan = await buildDistributionPlanFromUI({
            tubeEls,
            fibers: data.fibers,
            cable: data.cable,
            closureId,
        });
        if (!plan) {
            return;
        }
        closeFormModal({ skipOnClose: true });
        await startDistributionPlan(plan);
    };
}

function openDistributionPlannerOnMap(data) {
    const mapEl = document.getElementById("map");
    if (!mapEl) {
        openDistributionPlannerModal(data);
        return;
    }
    if (!isCabinetStandalone) {
        closeCabinetModal();
    }
    closeDistributionMapPlanner();

    distributionMapPlan = {
        cable: data.cable,
        fibers: data.fibers,
    };

    const panel = document.createElement("div");
    panel.id = "map-distribute-panel";
    panel.className = "map-planner is-open";
    const canReturn =
        !!currentSite || !!currentTower || !!currentManhole || !!currentBuilding;
    panel.innerHTML = renderDistributionMapPanelMarkup({
        cableName: data.cable.name || formatCableFallbackName(data.cable.id),
        closureOptions: data.closureOptions,
        tubeCardsHtml: data.tubeCardsHtml,
        tubeDetailsHtml: data.tubeDetailsHtml,
        showBack: canReturn,
    });
    mapEl.appendChild(panel);
    distributionMapPanel = panel;
    document.body.classList.add("map-distribute-active");
    updateDistributionDropHint();
    activateDistributionMapDropZone();
    window.requestAnimationFrame(() => {
        map.resize();
    });

    const closeBtn = panel.querySelector("#planner-close");
    if (closeBtn) {
        closeBtn.onclick = () => closeDistributionMapPlanner();
    }
    const backBtn = panel.querySelector("#planner-back");
    if (backBtn) {
        backBtn.onclick = () => closeDistributionMapPlanner({ reopenCabinet: true });
    }
    const cancelBtn = panel.querySelector("#planner-cancel");
    if (cancelBtn) {
        cancelBtn.onclick = () => closeDistributionMapPlanner();
    }

    const tubeEls = bindDistributionPlannerFields(panel, data.assetOptions, {
        onAssignmentChange: () => updatePlannerLaneAssignments(panel),
    });
    bindPlannerBoardInteractions(panel);
    bindDistributionMapDragHandles(panel);

    const applyBtn = panel.querySelector("#planner-apply");
    if (!applyBtn) {
        return;
    }
    applyBtn.onclick = async () => {
        const closureId = Number(
            panel.querySelector("#planner-closure")?.value || "",
        );
        const plan = await buildDistributionPlanFromUI({
            tubeEls,
            fibers: data.fibers,
            cable: data.cable,
            closureId,
        });
        if (!plan) {
            return;
        }
        closeDistributionMapPlanner({ keepMap: isCabinetStandalone });
        await startDistributionPlan(plan);
    };
}

function buildDestKey(dest) {
    return `${dest.type}:${dest.id}`;
}

function getCurrentAssetEndpoint() {
    const type = getActiveCabinetType();
    const id = getActiveCabinetId();
    if (type === "tower") {
        return { type: "TOWER", id: currentTower?.id || id };
    }
    if (type === "manhole") {
        return { type: "MANHOLE", id: currentManhole?.id || id };
    }
    if (type === "building") {
        return { type: "BUILDING", id: currentBuilding?.id || id };
    }
    return { type: "SITE", id: currentSite?.id || id };
}

function queueCableJobs(jobs) {
    cableJobQueue = Array.isArray(jobs) ? jobs.slice() : [];
    startNextCableJob();
}

function startNextCableJob() {
    if (!cableJobQueue.length) {
        pendingCableJob = null;
        if (distributionState) {
            void applyDistributionConnections(distributionState);
        } else if (splitterRouteState) {
            void splitterRouting.applySplitterRouteConnections(
                splitterRouteState,
            );
        }
        return;
    }
    pendingCableJob = cableJobQueue.shift();
    const startKind = pendingCableJob.start.type.toLowerCase();
    const coords = getAssetCoordinates(startKind, pendingCableJob.start.id);
    setTool("cable");
    cableStart = { kind: startKind, id: pendingCableJob.start.id };
    cableEnd = null;
    cableRoute = coords ? [coords] : [];
    updateTempRoute();
    renderForm(
        `<div class="small">Distribution routing: draw cable to <b>${escapeHtml(
            pendingCableJob.endLabel,
        )}</b>. Click route points, then click the destination asset.</div>`,
    );
    cableForm();
    showRoutingBanner(pendingCableJob.endLabel);
}

async function startDistributionPlan(plan) {
    const start = getCurrentAssetEndpoint();
    const destMap = new Map();
    const splitterPlans = [];

    const addDestRequest = (dest, tubeNo, request) => {
        const key = buildDestKey(dest);
        if (!destMap.has(key)) {
            destMap.set(key, {
                dest,
                tubeCounts: new Map(),
                requests: [],
            });
        }
        const entry = destMap.get(key);
        const currentCount = entry.tubeCounts.get(tubeNo) || 0;
        entry.tubeCounts.set(tubeNo, currentCount + 1);
        entry.requests.push({ ...request, tubeNo });
    };

    for (const [index, tubePlan] of plan.tubePlans.entries()) {
        if (tubePlan.dest) {
            if (
                tubePlan.dest.type === start.type &&
                Number(tubePlan.dest.id) === Number(start.id)
            ) {
                await showAlert(
                    "Destination cannot be the same as the current asset.",
                    {
                        title: "Planner",
                        tone: "danger",
                    },
                );
                return;
            }
            const dropFiberId = tubePlan.drop?.fiberId || null;
            const remainingFibers = tubePlan.fibers.filter(
                (fiber) => fiber.id !== dropFiberId,
            );
            remainingFibers.forEach((fiber) => {
                addDestRequest(tubePlan.dest, tubePlan.tubeNo, {
                    kind: "splice",
                    sourceFiberId: fiber.id,
                });
            });
        }

        if (tubePlan.drop) {
            const splitKey = `split-${index}-${tubePlan.drop.fiberId}`;
            const outputs = tubePlan.drop.outputs || [];
            const splitPlan = {
                key: splitKey,
                fiberId: tubePlan.drop.fiberId,
                ratio: tubePlan.drop.ratio,
                outputs: outputs.map((output, outIndex) => ({
                    ...output,
                    outputNo: outIndex + 1,
                    destFiberId: null,
                })),
            };
            splitterPlans.push(splitPlan);
            splitPlan.outputs.forEach((output, outIndex) => {
                addDestRequest(output.dest, output.tubeNo, {
                    kind: "split",
                    splitKey,
                    outputIndex: outIndex,
                });
            });
        }
    }

    if (!destMap.size) {
        await showAlert("No destinations selected for distribution.", {
            title: "Planner",
            tone: "danger",
        });
        return;
    }

    distributionState = {
        closureId: plan.closureId,
        sourceCableId: plan.cable.id,
        destMap,
        splitterPlans,
        destCableMap: new Map(),
    };

    const usedNames = new Set(getExistingCableNames());
    const makeJobName = () => {
        const name = getNextCableName(Array.from(usedNames));
        usedNames.add(name);
        return name;
    };

    const jobs = Array.from(destMap.values()).map((entry) => {
        const customTubes = Array.from(entry.tubeCounts.entries()).map(
            ([tubeNo, cores]) => ({
                tube_no: tubeNo,
                cores,
            }),
        );
        const destLabel = formatAssetLabel(
            entry.dest.type.toLowerCase(),
            entry.dest.id,
        );
        return {
            name: makeJobName(),
            start,
            end: entry.dest,
            endLabel: destLabel,
            customTubes,
            onCreated: (cableId) => {
                distributionState.destCableMap.set(
                    buildDestKey(entry.dest),
                    cableId,
                );
            },
        };
    });

    await showAlert(
        "Start drawing each cable route. After saving one cable, the next route will begin automatically.",
        {
            title: "Distribution routing",
            tone: "info",
            confirmText: "Start",
        },
    );
    queueCableJobs(jobs);
}

async function applyDistributionConnections(state) {
    if (!state) {
        return;
    }
    pendingCableJob = null;
    const { closureId, destMap, splitterPlans, destCableMap } = state;

    const assignedSourceFibers = new Set();
    const destFiberCache = new Map();

    const loadDestFibers = async (cableId) => {
        if (destFiberCache.has(cableId)) {
            return destFiberCache.get(cableId);
        }
        const data = await api(`/api/cables/${cableId}`);
        const fibers = data.fibers || [];
        const byTube = new Map();
        fibers.forEach((fiber) => {
            const tubeNo = Number(fiber.tube_no ?? 1);
            if (!byTube.has(tubeNo)) {
                byTube.set(tubeNo, []);
            }
            byTube.get(tubeNo).push(fiber);
        });
        destFiberCache.set(cableId, byTube);
        return byTube;
    };

    const takeDestFiber = async (destKey, tubeNo) => {
        const cableId = destCableMap.get(destKey);
        if (!cableId) {
            return null;
        }
        const byTube = await loadDestFibers(cableId);
        const list = byTube.get(tubeNo) || [];
        if (!list.length) {
            return null;
        }
        return list.shift();
    };

    for (const entry of destMap.values()) {
        const destKey = buildDestKey(entry.dest);
        for (const request of entry.requests) {
            const destFiber = await takeDestFiber(destKey, request.tubeNo);
            if (!destFiber) {
                await showAlert(
                    "Not enough fibers in the destination cable. Adjust the planner and try again.",
                    { title: "Fiber allocation failed", tone: "danger" },
                );
                return;
            }
            try {
                await assignFiberToClosure(closureId, destFiber);
            } catch (err) {
                console.error(err);
                await showAlert(
                    "Failed to assign a destination fiber to the box.",
                    { title: "Assignment failed", tone: "danger" },
                );
                return;
            }
            if (request.kind === "splice") {
                if (!assignedSourceFibers.has(request.sourceFiberId)) {
                    try {
                        await assignFiberToClosure(closureId, {
                            id: request.sourceFiberId,
                        });
                        assignedSourceFibers.add(request.sourceFiberId);
                    } catch (err) {
                        console.error(err);
                        await showAlert(
                            "Failed to assign a source fiber to the box.",
                            { title: "Assignment failed", tone: "danger" },
                        );
                        return;
                    }
                }
                try {
                    await connectEndpoints(
                        { type: "FIBER", id: request.sourceFiberId },
                        { type: "FIBER", id: destFiber.id },
                        null,
                        DEFAULT_CONN_COLOR,
                    );
                } catch (err) {
                    console.error(err);
                    await showAlert("Failed to splice fibers.", {
                        title: "Splice failed",
                        tone: "danger",
                    });
                    return;
                }
            }
            if (request.kind === "split") {
                const splitPlan = splitterPlans.find(
                    (plan) => plan.key === request.splitKey,
                );
                if (splitPlan) {
                    splitPlan.outputs[request.outputIndex].destFiberId =
                        destFiber.id;
                }
            }
        }
    }

    for (const splitPlan of splitterPlans) {
        if (!assignedSourceFibers.has(splitPlan.fiberId)) {
            try {
                await assignFiberToClosure(closureId, { id: splitPlan.fiberId });
                assignedSourceFibers.add(splitPlan.fiberId);
            } catch (err) {
                console.error(err);
                await showAlert("Failed to assign splitter fiber to the box.", {
                    title: "Assignment failed",
                    tone: "danger",
                });
                continue;
            }
        }

        let createdSplitterId = null;
        try {
            const created = await api(
                `/api/closures/${closureId}/splitters`,
                "POST",
                {
                    ratio: splitPlan.ratio,
                    in_port_label: "IN",
                },
            );
            createdSplitterId = created?.id ?? null;
        } catch (err) {
            console.error(err);
            await showAlert("Failed to create splitter.", {
                title: "Splitter error",
                tone: "danger",
            });
            continue;
        }

        await reloadCabinetAfterAssignment();
        const closure = getCabinetClosures().find(
            (item) => item.id === closureId,
        );
        const splitter = closure?.splitters?.find(
            (item) => item.id === createdSplitterId,
        );
        const inputPort = splitter?.ports?.find((port) => port.port_no === 0);
        if (!inputPort) {
            continue;
        }
        try {
            await connectEndpoints(
                { type: "FIBER", id: splitPlan.fiberId },
                { type: "SPLITTER_PORT", id: inputPort.id },
                null,
                DEFAULT_CONN_COLOR,
            );
        } catch (err) {
            console.error(err);
            await showAlert("Failed to connect fiber to splitter input.", {
                title: "Connection failed",
                tone: "danger",
            });
            continue;
        }

        for (const output of splitPlan.outputs) {
            const outputPort = splitter?.ports?.find(
                (port) => port.port_no === output.outputNo,
            );
            if (!outputPort || !output.destFiberId) {
                continue;
            }
            let note = null;
            if (Number.isFinite(output.percent)) {
                note = `Power: ${output.percent}%`;
            }
            try {
                await connectEndpoints(
                    { type: "SPLITTER_PORT", id: outputPort.id },
                    { type: "FIBER", id: output.destFiberId },
                    note,
                    DEFAULT_CONN_COLOR,
                );
            } catch (err) {
                console.error(err);
                await showAlert("Failed to connect splitter output.", {
                    title: "Connection failed",
                    tone: "danger",
                });
            }
        }
    }

    await reloadCabinetAfterAssignment();
    distributionState = null;
    setTool(null);
    hideRoutingBanner();
    await showAlert("Distribution completed.", {
        title: "Planner",
        tone: "info",
        confirmText: "OK",
    });
    if (isCabinetStandalone) {
        document.body.classList.remove("map-distribute-active");
        openCurrentCabinetModal();
        window.requestAnimationFrame(() => {
            map.resize();
        });
    }
}

function renderSiteDetails(site) {
    clearTrace();
    setSiteConnections(site.connections || []);
    const odfs = site.odfs || [];
    const olts = site.olts || [];
    const onus = site.onus || [];
    const odfNameDefault = nextIncrementalName(
        "ODF",
        odfs.map((odf) => odf.name),
    );
    const oltNameDefault = nextIncrementalName(
        "OLT",
        olts.map((olt) => olt.name),
    );
    const onuNameDefault = nextIncrementalName(
        "ONU",
        onus.map((onu) => onu.name),
    );
    const odfItems = odfs.length
        ? odfs
              .map((odf) => {
                  const trays = odf.trays || [];
                  const trayCount = trays.length;
                  const portCount = trays.reduce(
                      (sum, tray) => sum + (tray.ports || []).length,
                      0,
                  );
                  const noteLine = buildMetaLine([
                      odf.rack ? `Rack ${odf.rack}` : null,
                      odf.u_position ? `U ${odf.u_position}` : null,
                      odf.location_note ? odf.location_note : null,
                  ]);
                  const notes = odf.notes
                      ? `<div class="small">${escapeHtml(odf.notes)}</div>`
                      : "";
                  return `
            <div class="odf-item">
            <div>
              <div><b>${escapeHtml(odf.name)}</b></div>
              ${noteLine}
              ${notes}
              <div class="small">Panels: ${trayCount} | Ports: ${portCount}</div>
            </div>
            <div class="row row--right">
              <button class="btn btn-inline" data-odf-cabinet="${odf.id}">Cabinet</button>
              <button class="btn btn-inline" data-odf-edit="${odf.id}">Edit</button>
              <button class="btn btn-inline" data-odf-delete="${odf.id}">Delete</button>
            </div>
          </div>
        `;
              })
              .join("")
        : '<div class="small">No ODFs yet.</div>';

    const oltItems = olts.length
        ? olts
              .map((olt) => {
                  const boards = olt.boards || [];
                  const boardCount = boards.length;
                  const portCount = boards.reduce(
                      (sum, board) => sum + (board.ports || []).length,
                      0,
                  );
                  const vendorModel = [olt.vendor, olt.model]
                      .filter(Boolean)
                      .join(" ");
                  const metaLine = buildMetaLine([
                      vendorModel || null,
                      olt.mgmt_ip ? `IP ${olt.mgmt_ip}` : null,
                      olt.rack ? `Rack ${olt.rack}` : null,
                      olt.u_position ? `U ${olt.u_position}` : null,
                      olt.status ? `Status ${olt.status}` : null,
                  ]);
                  const notes = olt.notes
                      ? `<div class="small">${escapeHtml(olt.notes)}</div>`
                      : "";
                  return `
            <div class="odf-item">
            <div>
              <div><b>${escapeHtml(olt.name)}</b></div>
              ${metaLine}
              ${notes}
              <div class="small">Boards: ${boardCount} | Ports: ${portCount}</div>
            </div>
            <div class="row row--right">
              <button class="btn btn-inline" data-olt-cabinet="${olt.id}">Cabinet</button>
              <button class="btn btn-inline" data-olt-edit="${olt.id}">Edit</button>
              <button class="btn btn-inline" data-olt-delete="${olt.id}">Delete</button>
            </div>
          </div>
        `;
              })
              .join("")
        : '<div class="small">No OLTs yet.</div>';
    const onuItems = onus.length
        ? onus
              .map((onu) => {
                  const ports = onu.ports || [];
                  const portCount = ports.length;
                  const vendorModel = [onu.vendor, onu.model]
                      .filter(Boolean)
                      .join(" ");
                  const metaLine = buildMetaLine([
                      vendorModel || null,
                      onu.mgmt_ip ? `IP ${onu.mgmt_ip}` : null,
                      onu.rack ? `Rack ${onu.rack}` : null,
                      onu.u_position ? `U ${onu.u_position}` : null,
                      onu.status ? `Status ${onu.status}` : null,
                  ]);
                  const notes = onu.notes
                      ? `<div class="small">${escapeHtml(onu.notes)}</div>`
                      : "";
                  return `
            <div class="odf-item">
            <div>
              <div><b>${escapeHtml(onu.name)}</b></div>
              ${metaLine}
              ${notes}
              <div class="small">Ports: ${portCount}</div>
            </div>
            <div class="row row--right">
              <button class="btn btn-inline" data-onu-cabinet="${onu.id}">Cabinet</button>
              <button class="btn btn-inline" data-onu-edit="${onu.id}">Edit</button>
              <button class="btn btn-inline" data-onu-delete="${onu.id}">Delete</button>
            </div>
          </div>
        `;
              })
              .join("")
        : '<div class="small">No ONUs yet.</div>';
    const siteDescription = site.description
        ? `<div class="small">${escapeHtml(site.description)}</div>`
        : "";

    detailsEl.innerHTML = `
      <div class="details-header">
        <div>
          <div class="details-kicker">Site</div>
          <div class="details-title">${escapeHtml(site.name)}</div>
        </div>
        <div class="details-actions-inline">
          <a class="btn btn-ghost" id="site-cabinet-page" href="/cabinet/${site.id}" target="_blank" rel="noopener">Cabinet Page</a>
          <a class="btn btn-ghost" id="site-odf-cable-page" href="/cabinet/${site.id}/odf-cable" target="_blank" rel="noopener">ODF + Cable</a>
          <a class="btn btn-ghost" id="site-onu-olt-page" href="/cabinet/${site.id}/onu-olt" target="_blank" rel="noopener">OLT + ONU</a>
        </div>
      </div>
      <div class="odf-meta">
        <div>ID: ${site.id}</div>
        <div>Type: ${escapeHtml(site.type)}</div>
      </div>
      ${siteDescription}
      <div class="detail-actions">
        <div class="action-block">
          <div class="action-block__head">
            <div class="action-block__title">Create</div>
            <div class="action-block__hint">Add cabinets to this site.</div>
          </div>
          <div class="action-block__actions">
            <button class="btn btn-ghost" id="site-edit-btn">Edit Site</button>
            <button class="btn" id="odf-add-btn">Add ODF</button>
            <button class="btn" id="olt-add-btn">Add OLT</button>
            <button class="btn" id="onu-add-btn">Add ONU</button>
          </div>
        </div>
        <div class="action-block action-block--danger">
          <div class="action-block__head">
            <div class="action-block__title">Danger Zone</div>
            <div class="action-block__hint">Deletes this site and its assets.</div>
          </div>
          <div class="action-block__actions">
            <button class="btn btn-danger" id="site-delete-btn">Delete Site</button>
          </div>
        </div>
      </div>
      <h4 class="section-title">ODFs</h4>
      <div id="odf-list">${odfItems}</div>
      <div id="odf-view"></div>
      <h4 class="section-title">OLTs</h4>
      <div id="olt-list">${oltItems}</div>
      <div id="olt-view"></div>
      <h4 class="section-title">ONUs</h4>
      <div id="onu-list">${onuItems}</div>
      <div id="onu-view"></div>
      <div id="trace"></div>
    `;

    const openOdfForm = () => {
        openFormModal({
            eyebrow: "Create ODF",
            title: "New ODF",
            content: renderOdfFormMarkup({
                defaultName: odfNameDefault,
            }),
        });
        initCustomList({
            toggleId: "odf-custom-panels",
            wrapId: "odf-panels-custom",
            listId: "odf-panel-list",
            addBtnId: "odf-panel-add",
            countInputId: "odf-panels",
            portsInputId: "odf-ports",
            defaultPorts: 12,
            numberLabel: "Panel number",
            portsLabel: "Ports",
            numberPlaceholder: "Panel #",
            portsPlaceholder: "Ports",
        });
        const cancelBtn = document.getElementById("odf-cancel");
        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }
        const saveBtn = document.getElementById("odf-save");
        if (saveBtn) {
            saveBtn.onclick = async () => {
                const name =
                    document.getElementById("odf-name").value || "ODF";
                const rack = document.getElementById("odf-rack").value;
                const uPosition =
                    document.getElementById("odf-u-position").value;
                const notes = document.getElementById("odf-notes").value;
                const panelsInput = document.getElementById("odf-panels");
                const portsInput = document.getElementById("odf-ports");
                const customToggle = document.getElementById(
                    "odf-custom-panels",
                );
                const useCustom = !!customToggle?.checked;
                if (useCustom) {
                    const entries = await collectCustomListEntries(
                        document.getElementById("odf-panel-list"),
                        {
                            label: "Panel",
                            numberLabel: "Panel number",
                            portsLabel: "Ports",
                        },
                    );
                    if (!entries) {
                        return;
                    }
                    const created = await api(
                        `/api/sites/${site.id}/odfs`,
                        "POST",
                        {
                            name,
                            rack: rack || null,
                            u_position: uPosition || null,
                            notes: notes || null,
                            panels_count: 0,
                            ports_per_panel: 0,
                        },
                    );
                    if (created?.id) {
                        for (const entry of entries) {
                            await api(
                                `/api/odfs/${created.id}/trays`,
                                "POST",
                                {
                                    tray_no: entry.number,
                                    ports_count: entry.ports,
                                },
                            );
                        }
                    }
                    await loadSiteDetails(site.id);
                    closeFormModal();
                    return;
                }
                const panelsCount = getNumericInputValue(panelsInput, 1);
                const portsPerPanel = getNumericInputValue(portsInput, 12);

                await api(`/api/sites/${site.id}/odfs`, "POST", {
                    name,
                    rack: rack || null,
                    u_position: uPosition || null,
                    notes: notes || null,
                    panels_count: panelsCount,
                    ports_per_panel: portsPerPanel,
                });

                await loadSiteDetails(site.id);
                closeFormModal();
            };
        }
    };

    const openOdfEditForm = (odf) => {
        if (!odf) {
            return;
        }
        openFormModal({
            eyebrow: "Edit ODF",
            title: "Edit ODF",
            content: renderOdfFormMarkup({
                mode: "edit",
                showCapacity: false,
                name: odf.name || "ODF",
                rack: odf.rack || "",
                uPosition: odf.u_position || "",
                notes: odf.notes || "",
            }),
        });
        const cancelBtn = document.getElementById("odf-cancel");
        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }
        const saveBtn = document.getElementById("odf-save");
        if (saveBtn) {
            saveBtn.onclick = async () => {
                const name =
                    document.getElementById("odf-name").value ||
                    odf.name ||
                    "ODF";
                const rack = document.getElementById("odf-rack").value;
                const uPosition =
                    document.getElementById("odf-u-position").value;
                const notes = document.getElementById("odf-notes").value;
                await api(`/api/odfs/${odf.id}`, "PATCH", {
                    name,
                    rack: rack || null,
                    u_position: uPosition || null,
                    notes: notes || null,
                });
                await loadSiteDetails(site.id);
                closeFormModal();
            };
        }
    };

    const openOltForm = () => {
        openFormModal({
            eyebrow: "Create OLT",
            title: "New OLT",
            content: renderOltFormMarkup({
                defaultName: oltNameDefault,
            }),
        });
        initCustomList({
            toggleId: "olt-custom-boards",
            wrapId: "olt-boards-custom",
            listId: "olt-board-list",
            addBtnId: "olt-board-add",
            countInputId: "olt-boards",
            portsInputId: "olt-ports",
            defaultPorts: 16,
            numberLabel: "Board slot",
            portsLabel: "Ports",
            numberPlaceholder: "Slot #",
            portsPlaceholder: "Ports",
        });
        const cancelBtn = document.getElementById("olt-cancel");
        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }
        const saveBtn = document.getElementById("olt-save");
        if (saveBtn) {
            saveBtn.onclick = async () => {
                const name =
                    document.getElementById("olt-name").value || "OLT";
                const vendor = document.getElementById("olt-vendor").value;
                const model = document.getElementById("olt-model").value;
                const mgmtIp = document.getElementById("olt-mgmt-ip").value;
                const rack = document.getElementById("olt-rack").value;
                const uPosition =
                    document.getElementById("olt-u-position").value;
                const status = document.getElementById("olt-status").value;
                const notes = document.getElementById("olt-notes").value;
                const boardsInput = document.getElementById("olt-boards");
                const portsInput = document.getElementById("olt-ports");
                const customToggle = document.getElementById(
                    "olt-custom-boards",
                );
                const useCustom = !!customToggle?.checked;
                if (useCustom) {
                    const entries = await collectCustomListEntries(
                        document.getElementById("olt-board-list"),
                        {
                            label: "Board",
                            numberLabel: "Slot number",
                            portsLabel: "Ports",
                        },
                    );
                    if (!entries) {
                        return;
                    }
                    const created = await api(
                        `/api/sites/${site.id}/olts`,
                        "POST",
                        {
                            name,
                            vendor: vendor || null,
                            model: model || null,
                            mgmt_ip: mgmtIp || null,
                            rack: rack || null,
                            u_position: uPosition || null,
                            status: status || null,
                            notes: notes || null,
                            boards_count: 0,
                            ports_per_board: 0,
                        },
                    );
                    if (created?.id) {
                        for (const entry of entries) {
                            await api(
                                `/api/olts/${created.id}/boards`,
                                "POST",
                                {
                                    slot_number: entry.number,
                                    ports_count: entry.ports,
                                },
                            );
                        }
                    }
                    await loadSiteDetails(site.id);
                    closeFormModal();
                    return;
                }
                const boardsCount = getNumericInputValue(boardsInput, 0);
                const portsPerBoard = getNumericInputValue(portsInput, 0);

                await api(`/api/sites/${site.id}/olts`, "POST", {
                    name,
                    vendor: vendor || null,
                    model: model || null,
                    mgmt_ip: mgmtIp || null,
                    rack: rack || null,
                    u_position: uPosition || null,
                    status: status || null,
                    notes: notes || null,
                    boards_count: boardsCount,
                    ports_per_board: portsPerBoard,
                });

                await loadSiteDetails(site.id);
                closeFormModal();
            };
        }
    };

    const openOltEditForm = (olt) => {
        if (!olt) {
            return;
        }
        openFormModal({
            eyebrow: "Edit OLT",
            title: "Edit OLT",
            content: renderOltFormMarkup({
                mode: "edit",
                showCapacity: false,
                name: olt.name || "OLT",
                vendor: olt.vendor || "",
                model: olt.model || "",
                mgmtIp: olt.mgmt_ip || "",
                rack: olt.rack || "",
                uPosition: olt.u_position || "",
                status: olt.status || "active",
                notes: olt.notes || "",
            }),
        });
        const cancelBtn = document.getElementById("olt-cancel");
        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }
        const saveBtn = document.getElementById("olt-save");
        if (saveBtn) {
            saveBtn.onclick = async () => {
                const name =
                    document.getElementById("olt-name").value ||
                    olt.name ||
                    "OLT";
                const vendor = document.getElementById("olt-vendor").value;
                const model = document.getElementById("olt-model").value;
                const mgmtIp = document.getElementById("olt-mgmt-ip").value;
                const rack = document.getElementById("olt-rack").value;
                const uPosition =
                    document.getElementById("olt-u-position").value;
                const status = document.getElementById("olt-status").value;
                const notes = document.getElementById("olt-notes").value;
                await api(`/api/olts/${olt.id}`, "PATCH", {
                    name,
                    vendor: vendor || null,
                    model: model || null,
                    mgmt_ip: mgmtIp || null,
                    rack: rack || null,
                    u_position: uPosition || null,
                    status: status || null,
                    notes: notes || null,
                });
                await loadSiteDetails(site.id);
                closeFormModal();
            };
        }
    };

    const openOnuForm = () => {
        openFormModal({
            eyebrow: "Create ONU",
            title: "New ONU",
            content: renderOnuFormMarkup({
                defaultName: onuNameDefault,
            }),
        });
        const cancelBtn = document.getElementById("onu-cancel");
        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }
        const saveBtn = document.getElementById("onu-save");
        if (saveBtn) {
            saveBtn.onclick = async () => {
                const name =
                    document.getElementById("onu-name").value || "ONU";
                const vendor = document.getElementById("onu-vendor").value;
                const model = document.getElementById("onu-model").value;
                const serialNumber =
                    document.getElementById("onu-serial-number").value;
                const mgmtIp = document.getElementById("onu-mgmt-ip").value;
                const rack = document.getElementById("onu-rack").value;
                const uPosition =
                    document.getElementById("onu-u-position").value;
                const status = document.getElementById("onu-status").value;
                const notes = document.getElementById("onu-notes").value;
                const portsCount = getNumericInputValue(
                    document.getElementById("onu-ports-count"),
                    1,
                );

                await api(`/api/sites/${site.id}/onus`, "POST", {
                    name,
                    vendor: vendor || null,
                    model: model || null,
                    serial_number: serialNumber || null,
                    mgmt_ip: mgmtIp || null,
                    rack: rack || null,
                    u_position: uPosition || null,
                    status: status || null,
                    notes: notes || null,
                    ports_count: portsCount,
                });

                await loadSiteDetails(site.id);
                closeFormModal();
            };
        }
    };

    const openOnuEditForm = (onu) => {
        if (!onu) {
            return;
        }
        openFormModal({
            eyebrow: "Edit ONU",
            title: "Edit ONU",
            content: renderOnuFormMarkup({
                mode: "edit",
                showCapacity: false,
                name: onu.name || "ONU",
                vendor: onu.vendor || "",
                model: onu.model || "",
                serialNumber: onu.serial_number || "",
                mgmtIp: onu.mgmt_ip || "",
                rack: onu.rack || "",
                uPosition: onu.u_position || "",
                status: onu.status || "active",
                notes: onu.notes || "",
            }),
        });
        const cancelBtn = document.getElementById("onu-cancel");
        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }
        const saveBtn = document.getElementById("onu-save");
        if (saveBtn) {
            saveBtn.onclick = async () => {
                const name =
                    document.getElementById("onu-name").value ||
                    onu.name ||
                    "ONU";
                const vendor = document.getElementById("onu-vendor").value;
                const model = document.getElementById("onu-model").value;
                const serialNumber =
                    document.getElementById("onu-serial-number").value;
                const mgmtIp = document.getElementById("onu-mgmt-ip").value;
                const rack = document.getElementById("onu-rack").value;
                const uPosition =
                    document.getElementById("onu-u-position").value;
                const status = document.getElementById("onu-status").value;
                const notes = document.getElementById("onu-notes").value;
                await api(`/api/onus/${onu.id}`, "PATCH", {
                    name,
                    vendor: vendor || null,
                    model: model || null,
                    serial_number: serialNumber || null,
                    mgmt_ip: mgmtIp || null,
                    rack: rack || null,
                    u_position: uPosition || null,
                    status: status || null,
                    notes: notes || null,
                });
                await loadSiteDetails(site.id);
                closeFormModal();
            };
        }
    };

    const addBtn = document.getElementById("odf-add-btn");
    if (addBtn) {
        addBtn.onclick = () => openOdfForm();
    }

    const siteEditBtn = document.getElementById("site-edit-btn");
    if (siteEditBtn) {
        siteEditBtn.onclick = () => openAssetEditForm("site", site);
    }

    const oltAddBtn = document.getElementById("olt-add-btn");
    if (oltAddBtn) {
        oltAddBtn.onclick = () => openOltForm();
    }

    const onuAddBtn = document.getElementById("onu-add-btn");
    if (onuAddBtn) {
        onuAddBtn.onclick = () => openOnuForm();
    }

    const odfEditButtons = detailsEl.querySelectorAll("[data-odf-edit]");
    odfEditButtons.forEach((btn) => {
        btn.onclick = () => {
            const odfId = Number(btn.getAttribute("data-odf-edit"));
            const odf = odfs.find((item) => item.id === odfId);
            if (!odf) {
                return;
            }
            openOdfEditForm(odf);
        };
    });

    const oltEditButtons = detailsEl.querySelectorAll("[data-olt-edit]");
    oltEditButtons.forEach((btn) => {
        btn.onclick = () => {
            const oltId = Number(btn.getAttribute("data-olt-edit"));
            const olt = olts.find((item) => item.id === oltId);
            if (!olt) {
                return;
            }
            openOltEditForm(olt);
        };
    });

    const onuEditButtons = detailsEl.querySelectorAll("[data-onu-edit]");
    onuEditButtons.forEach((btn) => {
        btn.onclick = () => {
            const onuId = Number(btn.getAttribute("data-onu-edit"));
            const onu = onus.find((item) => item.id === onuId);
            if (!onu) {
                return;
            }
            openOnuEditForm(onu);
        };
    });

    const deleteBtn = document.getElementById("site-delete-btn");
    if (deleteBtn) {
        deleteBtn.onclick = async () => {
            const confirmed = await confirmDanger(
                "Delete this site and its ODFs/OLTs/ONUs?",
            );
            if (!confirmed) {
                return;
            }
            await api(`/api/sites/${site.id}`, "DELETE");
            await loadFeatures();
            await ensureLayers();
            clearDetails();
        };
    }

    const odfButtons = detailsEl.querySelectorAll("[data-odf-cabinet]");
    odfButtons.forEach((btn) => {
        btn.onclick = () => {
            const odfId = Number(btn.getAttribute("data-odf-cabinet"));
            openCabinetWithFocus("odf", odfId);
        };
    });

    const oltButtons = detailsEl.querySelectorAll("[data-olt-cabinet]");
    oltButtons.forEach((btn) => {
        btn.onclick = () => {
            const oltId = Number(btn.getAttribute("data-olt-cabinet"));
            openCabinetWithFocus("olt", oltId);
        };
    });

    const onuButtons = detailsEl.querySelectorAll("[data-onu-cabinet]");
    onuButtons.forEach((btn) => {
        btn.onclick = () => {
            const onuId = Number(btn.getAttribute("data-onu-cabinet"));
            openCabinetWithFocus("onu", onuId);
        };
    });

    const odfDeleteButtons = detailsEl.querySelectorAll("[data-odf-delete]");
    odfDeleteButtons.forEach((btn) => {
        btn.onclick = async () => {
            const odfId = Number(btn.getAttribute("data-odf-delete"));
            const confirmed = await confirmDanger(
                "Delete this ODF and its panels/ports?",
            );
            if (!confirmed) {
                return;
            }
            await api(`/api/odfs/${odfId}`, "DELETE");
            await loadSiteDetails(site.id);
        };
    });

    const oltDeleteButtons = detailsEl.querySelectorAll("[data-olt-delete]");
    oltDeleteButtons.forEach((btn) => {
        btn.onclick = async () => {
            const oltId = Number(btn.getAttribute("data-olt-delete"));
            const confirmed = await confirmDanger(
                "Delete this OLT and its boards/ports?",
            );
            if (!confirmed) {
                return;
            }
            await api(`/api/olts/${oltId}`, "DELETE");
            await loadSiteDetails(site.id);
        };
    });

    const onuDeleteButtons = detailsEl.querySelectorAll("[data-onu-delete]");
    onuDeleteButtons.forEach((btn) => {
        btn.onclick = async () => {
            const onuId = Number(btn.getAttribute("data-onu-delete"));
            const confirmed = await confirmDanger(
                "Delete this ONU and its ports?",
            );
            if (!confirmed) {
                return;
            }
            await api(`/api/onus/${onuId}`, "DELETE");
            await loadSiteDetails(site.id);
        };
    });

    const cabinetModal = document.getElementById("cabinet-modal");
    if (cabinetModal && cabinetModal.classList.contains("is-open")) {
        renderCabinetModal(site);
    }
}

function getClosurePortCount(closure) {
    const splitters = closure?.splitters || [];
    return splitters.reduce((sum, splitter) => {
        const ports = splitter.ports || [];
        const outputPorts = ports.filter(
            (port) => Number(port.port_no) > 0,
        );
        return sum + outputPorts.length;
    }, 0);
}

function renderClosureFormMarkup(options = {}) {
    const title = options.title || "Create Box";
    const subtitle = options.subtitle || "";
    const nameValue = options.value || "";
    const nameReadonly = options.nameReadonly ? " readonly" : "";
    const nameRequired =
        options.nameRequired === false
            ? ""
            : '<span class="form-required">*</span>';
    const nameHint =
        options.nameHint || "Use a short label for trace and inventory.";
    const typeValue = options.typeValue || "FSB";
    const chip = options.chip || "Box";
    const subtitleHtml = subtitle
        ? `<div class="form-subtitle">${escapeHtml(subtitle)}</div>`
        : "";
    const typeOptions = CLOSURE_TYPES.map((type) => {
        const selected =
            String(type.value) === String(typeValue) ? " selected" : "";
        return `<option value="${type.value}"${selected}>${escapeHtml(
            `${type.label} - ${type.name}`,
        )}</option>`;
    }).join("");
    const hintInfo = getClosureTypeInfo(typeValue);

    return `
      <div class="asset-form asset-form--modal">
        <div class="form-card">
          <div class="form-head">
            <div>
              <div class="form-title">${escapeHtml(title)}</div>
              ${subtitleHtml}
            </div>
            <span class="form-chip">${escapeHtml(chip)}</span>
          </div>
            <div class="form-body">
            <div class="form-field">
              <label class="form-label" for="form-modal-name">Name${nameRequired}</label>
              <input id="form-modal-name" placeholder="Box name"${nameReadonly} value="${escapeHtml(
                  nameValue,
              )}" />
              <div class="form-hint">${escapeHtml(nameHint)}</div>
            </div>
            <div class="form-field">
              <label class="form-label" for="form-modal-type">Box type</label>
              <select id="form-modal-type">
                ${typeOptions}
              </select>
              <div class="form-hint" id="closure-type-hint">${escapeHtml(
                  `${hintInfo.label}: ${hintInfo.hint}`,
              )}</div>
            </div>
            <div class="form-actions">
              <button class="btn" id="form-modal-save" type="button">Save Box</button>
              <button class="btn btn-ghost" id="form-modal-cancel" type="button">Cancel</button>
            </div>
          </div>
        </div>
      </div>
    `;
}

function bindClosureTypeHint(selectEl) {
    if (!selectEl) return;
    const hintEl = document.getElementById("closure-type-hint");
    const update = () => {
        if (!hintEl) return;
        const info = getClosureTypeInfo(selectEl.value);
        hintEl.textContent = `${info.label}: ${info.hint}`;
    };
    selectEl.addEventListener("change", update);
    update();
}

function getClosureTypeInfo(type) {
    const match = CLOSURE_TYPES.find(
        (item) => item.value === String(type || "FSB"),
    );
    if (match) {
        return match;
    }
    return CLOSURE_TYPES[0];
}

function formatClosureLabel(closure) {
    if (!closure) return "Box";
    const name = closure.name || `Box-${closure.id}`;
    const type = closure.type || "FSB";
    return `${name} (${type})`;
}

function renderClosureTypeChip(type) {
    const info = getClosureTypeInfo(type);
    return `<span class="chip chip--muted">${escapeHtml(
        info.label,
    )}</span>`;
}

function getClosureRuleById(closureId) {
    if (!closureId) {
        return getClosureTypeInfo("FSB");
    }
    const closure = getCabinetClosures().find(
        (item) => Number(item.id) === Number(closureId),
    );
    return getClosureTypeInfo(closure?.type || "FSB");
}

function renderClosureList(closures, labels) {
    if (!closures.length) {
        return `<div class="small">No ${labels.plural.toLowerCase()} yet.</div>`;
    }
    return closures
        .map((closure) => {
            const portCount = getClosurePortCount(closure);
            const name = closure.name || `${labels.singular}-${closure.id}`;
            const typeChip = renderClosureTypeChip(closure.type);
            return `
        <div class="odf-item">
          <div>
            <div><b>${escapeHtml(name)}</b> ${typeChip}</div>
            <div class="small">Ports: ${portCount}</div>
          </div>
          <div class="row">
            <button class="btn btn-inline" data-closure-view="${closure.id}">View</button>
            <button class="btn btn-inline" data-closure-delete="${closure.id}">Delete</button>
          </div>
        </div>
      `;
        })
        .join("");
}

function renderClosureView(closure, labels) {
    const viewEl = document.getElementById("closure-view");
    if (!viewEl) return;
    if (!closure) {
        viewEl.innerHTML = `<div class="small">Select a ${labels.singular.toLowerCase()} to view details.</div>`;
        return;
    }

    const portCount = getClosurePortCount(closure);
    const name = closure.name || `${labels.singular}-${closure.id}`;
    const typeInfo = getClosureTypeInfo(closure.type);
    viewEl.innerHTML = `
      <h4 class="section-title">${escapeHtml(name)} <span class="chip chip--muted">${escapeHtml(typeInfo.label)}</span></h4>
      <div class="odf-meta">
        <div>ID: ${closure.id}</div>
        <div>Type: ${escapeHtml(typeInfo.label)} - ${escapeHtml(typeInfo.name)}</div>
        <div>Ports: ${portCount}</div>
      </div>
      <div class="small">Splitters are managed via Drop & Split or Distribute.</div>
      <div class="panel-actions panel-actions--mini">
        <button class="btn btn-inline btn-danger" data-closure-delete="${closure.id}">Delete ${escapeHtml(labels.singular)}</button>
      </div>
    `;
}

function initClosureDetailActions(options) {
    const { closures, labels, reload } = options;

    const attachActions = () => {
        const splitterButtons = detailsEl.querySelectorAll(
            "[data-closure-splitter][data-ratio]",
        );
        splitterButtons.forEach((btn) => {
            btn.onclick = async () => {
                const closureId = Number(
                    btn.getAttribute("data-closure-splitter"),
                );
                const ratio = btn.getAttribute("data-ratio");
                if (!closureId || !ratio) {
                    return;
                }
                await api(`/api/closures/${closureId}/splitters`, "POST", {
                    ratio,
                    in_port_label: "IN",
                });
                await reload();
            };
        });

        const closureDeleteButtons = detailsEl.querySelectorAll(
            "[data-closure-delete]",
        );
        closureDeleteButtons.forEach((btn) => {
            btn.onclick = async () => {
                const closureId = Number(
                    btn.getAttribute("data-closure-delete"),
                );
                const confirmed = await confirmDanger(
                    `Delete this ${labels.singular.toLowerCase()} and its splitters?`,
                );
                if (!confirmed) {
                    return;
                }
                await api(`/api/closures/${closureId}`, "DELETE");
                await reload();
            };
        });

        const splitterDeleteButtons = detailsEl.querySelectorAll(
            "[data-splitter-delete]",
        );
        splitterDeleteButtons.forEach((btn) => {
            btn.onclick = async () => {
                const splitterId = Number(
                    btn.getAttribute("data-splitter-delete"),
                );
                if (!Number.isFinite(splitterId) || splitterId < 1) {
                    return;
                }
                const confirmed = await confirmDanger(
                    "Delete this splitter and its ports?",
                );
                if (!confirmed) {
                    return;
                }
                await api(`/api/splitters/${splitterId}`, "DELETE");
                await reload();
            };
        });
    };

    const showClosure = (closureId) => {
        const closure = closures.find((item) => item.id === closureId);
        renderClosureView(closure, labels);
        attachActions();
        bindTraceHandlers(detailsEl);
    };

    const viewButtons = detailsEl.querySelectorAll("[data-closure-view]");
    viewButtons.forEach((btn) => {
        btn.onclick = () => {
            const closureId = Number(btn.getAttribute("data-closure-view"));
            if (!closureId) {
                return;
            }
            showClosure(closureId);
        };
    });

    renderClosureView(null, labels);
    attachActions();
}

function renderManholeDetails(manhole) {
    clearTrace();
    const closures = manhole.closures || [];
    const labels = { singular: "Closure", plural: "Closures" };
    const closuresHtml = renderClosureList(closures, labels);
    const canContinueCable = assetHasIncomingCable(manhole, "MANHOLE");
    const continueCableButton = canContinueCable
        ? '<button class="btn btn-ghost" id="manhole-cable-add-btn">Continue Cable</button>'
        : "";

    const manholeName = manhole.name || `Manhole-${manhole.id}`;
    const manholeDescription = manhole.description
        ? `<div class="small">${escapeHtml(manhole.description)}</div>`
        : "";
    detailsEl.innerHTML = `
      <div class="details-header">
        <div>
          <div class="details-kicker">Manhole</div>
          <div class="details-title">${escapeHtml(manholeName)}</div>
        </div>
        <div class="details-actions-inline">
          <a class="btn btn-ghost" id="manhole-cabinet-page" href="/manholes/${manhole.id}/cabinet" target="_blank" rel="noopener">Cabinet Page</a>
        </div>
      </div>
      <div class="odf-meta">
        <div>ID: ${manhole.id}</div>
      </div>
      ${manholeDescription}
      <div class="detail-actions">
        <div class="action-block">
          <div class="action-block__head">
            <div class="action-block__title">Manage</div>
            <div class="action-block__hint">Add closures and splice assets.</div>
          </div>
          <div class="action-block__actions">
            <button class="btn btn-ghost" id="manhole-edit-btn">Edit Manhole</button>
            <button class="btn" id="closure-add-btn">Add Closure</button>
            ${continueCableButton}
          </div>
        </div>
        <div class="action-block action-block--danger">
          <div class="action-block__head">
            <div class="action-block__title">Danger Zone</div>
            <div class="action-block__hint">Deletes this manhole and its closures.</div>
          </div>
          <div class="action-block__actions">
            <button class="btn btn-danger" id="manhole-delete-btn">Delete Manhole</button>
          </div>
        </div>
      </div>
      <h4 class="section-title">Splicing / Connectivity</h4>
      <div id="node-connectivity-panel" data-node-type="MANHOLE" data-node-id="${manhole.id}">
        <div class="small">Loading connectivity...</div>
      </div>
      <h4 class="section-title">${labels.plural}</h4>
      <div id="closure-list">${closuresHtml}</div>
      <div id="closure-view"></div>
      <div id="trace"></div>
    `;

    const addBtn = document.getElementById("closure-add-btn");
    if (addBtn) {
        addBtn.onclick = async () => {
            const closureIndex = await ensureClosureSearchIndex();
            const namePool =
                Array.isArray(closureIndex) && closureIndex.length
                    ? closureIndex
                    : closures;
            const defaultType = "FSB";
            const defaultName = getNextBoxNameForType(defaultType, namePool);
            openFormModal({
                eyebrow: "Create",
                title: "Create Closure",
                content: renderClosureFormMarkup({
                    title: "Create Closure",
                    subtitle: "Add a splice enclosure to this manhole.",
                    chip: "Closure",
                    value: defaultName,
                    typeValue: defaultType,
                    nameReadonly: true,
                    nameRequired: false,
                    nameHint:
                        "Auto-generated as BX-<TYPE>-###. Updates with the box type.",
                }),
            });

            const nameInput = document.getElementById("form-modal-name");
            const typeSelect = document.getElementById("form-modal-type");
            const saveBtn = document.getElementById("form-modal-save");
            const cancelBtn = document.getElementById("form-modal-cancel");
            const updateName = () => {
                const type = typeSelect?.value || defaultType;
                if (nameInput) {
                    nameInput.value = getNextBoxNameForType(type, namePool);
                }
            };
            if (nameInput) {
                nameInput.readOnly = true;
                updateName();
            }
            bindClosureTypeHint(typeSelect);
            if (typeSelect) {
                typeSelect.addEventListener("change", updateName);
            }
            if (cancelBtn) {
                cancelBtn.onclick = () => closeFormModal();
            }
            if (saveBtn) {
                saveBtn.onclick = async () => {
                    const type = typeSelect?.value || defaultType;
                    const name =
                        nameInput?.value?.trim() ||
                        getNextBoxNameForType(type, namePool);
                    await api(`/api/manholes/${manhole.id}/closures`, "POST", {
                        name,
                        type,
                    });
                    closureSearchIndex = null;
                    closureSearchPromise = null;
                    await loadManholeDetails(manhole.id);
                    closeFormModal({ skipOnClose: true });
                };
            }
        };
    }

    const cableBtn = document.getElementById("manhole-cable-add-btn");
    if (cableBtn) {
        cableBtn.onclick = async () => {
            await openContinueCableSetup("manhole", manhole);
        };
    }

    const manholeEditBtn = document.getElementById("manhole-edit-btn");
    if (manholeEditBtn) {
        manholeEditBtn.onclick = () => openAssetEditForm("manhole", manhole);
    }

    const deleteBtn = document.getElementById("manhole-delete-btn");
    if (deleteBtn) {
        deleteBtn.onclick = async () => {
            const confirmed = await confirmDanger(
                "Delete this manhole and its closures?",
            );
            if (!confirmed) {
                return;
            }
            await api(`/api/manholes/${manhole.id}`, "DELETE");
            await loadFeatures();
            await ensureLayers();
            clearDetails();
        };
    }

    initClosureDetailActions({
        closures,
        labels,
        reload: () => loadManholeDetails(manhole.id),
    });

    void connectivityPanel.renderForLegacyNode({
        type: "MANHOLE",
        legacyId: manhole.id,
        container: document.getElementById("node-connectivity-panel"),
    });
    bindTraceHandlers(detailsEl);
}

function renderTowerDetails(tower) {
    clearTrace();
    const closures = tower.closures || [];
    const labels = { singular: "Box", plural: "Boxes" };
    const closuresHtml = renderClosureList(closures, labels);
    const canContinueCable = assetHasIncomingCable(tower, "TOWER");
    const continueCableButton = canContinueCable
        ? '<button class="btn btn-ghost" id="tower-cable-add-btn">Continue Cable</button>'
        : "";

    const towerName = tower.name || `Tower-${tower.id}`;
    const towerDescription = tower.description
        ? `<div class="small">${escapeHtml(tower.description)}</div>`
        : "";
    detailsEl.innerHTML = `
      <div class="details-header">
        <div>
          <div class="details-kicker">Tower</div>
          <div class="details-title">${escapeHtml(towerName)}</div>
        </div>
        <div class="details-actions-inline">
          <a class="btn btn-ghost" id="tower-cabinet-page" href="/towers/${tower.id}/cabinet" target="_blank" rel="noopener">Cabinet Page</a>
        </div>
      </div>
      <div class="odf-meta">
        <div>ID: ${tower.id}</div>
      </div>
      ${towerDescription}
      <div class="detail-actions">
        <div class="action-block">
          <div class="action-block__head">
            <div class="action-block__title">Operations</div>
            <div class="action-block__hint">Manage boxes and trace fibers.</div>
          </div>
          <div class="action-block__actions">
            <button class="btn btn-ghost" id="tower-edit-btn">Edit Tower</button>
            <button class="btn" id="tower-closure-add-btn">Add Box</button>
            ${continueCableButton}
            <button class="btn btn-ghost" id="tower-trace">Trace from Tower</button>
          </div>
        </div>
        <div class="action-block action-block--danger">
          <div class="action-block__head">
            <div class="action-block__title">Danger Zone</div>
            <div class="action-block__hint">Deletes this tower and its boxes.</div>
          </div>
          <div class="action-block__actions">
            <button class="btn btn-danger" id="tower-delete-btn">Delete Tower</button>
          </div>
        </div>
      </div>
      <h4 class="section-title">Incoming Cables</h4>
      <div id="tower-incoming-cables-panel" data-tower-id="${tower.id}">
        <div class="small">Loading incoming cables...</div>
      </div>
      <h4 class="section-title">Splicing / Connectivity</h4>
      <div id="node-connectivity-panel" data-node-type="TOWER" data-node-id="${tower.id}">
        <div class="small">Loading connectivity...</div>
      </div>
      <h4 class="section-title">${labels.plural}</h4>
      <div id="tower-closure-list">${closuresHtml}</div>
      <div id="closure-view"></div>
      <div id="trace"></div>
    `;

    const addBtn = document.getElementById("tower-closure-add-btn");
    if (addBtn) {
        addBtn.onclick = async () => {
            const closureIndex = await ensureClosureSearchIndex();
            const namePool =
                Array.isArray(closureIndex) && closureIndex.length
                    ? closureIndex
                    : closures;
            const defaultType = "FSB";
            const defaultName = getNextBoxNameForType(defaultType, namePool);
            openFormModal({
                eyebrow: "Create",
                title: "Create Box",
                content: renderClosureFormMarkup({
                    title: "Create Box",
                    subtitle: "Add a fiber box mounted on this tower.",
                    chip: "Box",
                    value: defaultName,
                    typeValue: defaultType,
                    nameReadonly: true,
                    nameRequired: false,
                    nameHint:
                        "Auto-generated as BX-<TYPE>-###. Updates with the box type.",
                }),
            });

            const nameInput = document.getElementById("form-modal-name");
            const typeSelect = document.getElementById("form-modal-type");
            const saveBtn = document.getElementById("form-modal-save");
            const cancelBtn = document.getElementById("form-modal-cancel");
            const updateName = () => {
                const type = typeSelect?.value || defaultType;
                if (nameInput) {
                    nameInput.value = getNextBoxNameForType(type, namePool);
                }
            };
            if (nameInput) {
                nameInput.readOnly = true;
                updateName();
            }
            bindClosureTypeHint(typeSelect);
            if (typeSelect) {
                typeSelect.addEventListener("change", updateName);
            }
            if (cancelBtn) {
                cancelBtn.onclick = () => closeFormModal();
            }
            if (saveBtn) {
                saveBtn.onclick = async () => {
                    const type = typeSelect?.value || defaultType;
                    const name =
                        nameInput?.value?.trim() ||
                        getNextBoxNameForType(type, namePool);
                    await api(`/api/towers/${tower.id}/closures`, "POST", {
                        name,
                        type,
                    });
                    closureSearchIndex = null;
                    closureSearchPromise = null;
                    await loadTowerDetails(tower.id);
                    closeFormModal({ skipOnClose: true });
                };
            }
        };
    }

    const traceBtn = document.getElementById("tower-trace");
    if (traceBtn) {
        traceBtn.onclick = () => {
            runTrace("TOWER", tower.id);
        };
    }

    const cableBtn = document.getElementById("tower-cable-add-btn");
    if (cableBtn) {
        cableBtn.onclick = async () => {
            await openContinueCableSetup("tower", tower);
        };
    }

    const towerEditBtn = document.getElementById("tower-edit-btn");
    if (towerEditBtn) {
        towerEditBtn.onclick = () => openAssetEditForm("tower", tower);
    }

    const deleteBtn = document.getElementById("tower-delete-btn");
    if (deleteBtn) {
        deleteBtn.onclick = async () => {
            const confirmed = await confirmDanger(
                "Delete this tower and its boxes?",
            );
            if (!confirmed) {
                return;
            }
            await api(`/api/towers/${tower.id}`, "DELETE");
            await loadFeatures();
            await ensureLayers();
            clearDetails();
        };
    }

    initClosureDetailActions({
        closures,
        labels,
        reload: () => loadTowerDetails(tower.id),
    });

    void towerFibersPanel.renderForTower(tower);
    void connectivityPanel.renderForLegacyNode({
        type: "TOWER",
        legacyId: tower.id,
        container: document.getElementById("node-connectivity-panel"),
    });
    bindTraceHandlers(detailsEl);
}

function renderBuildingDetails(building) {
    clearTrace();
    const closures = building.closures || [];
    const assignedCustomersCount = countAssignedCustomersInClosures(closures);
    const labels = { singular: "Box", plural: "Boxes" };
    const closuresHtml = renderClosureList(closures, labels);
    const name = building.name || `Building-${building.id}`;
    const canContinueCable = assetHasIncomingCable(building, "BUILDING");
    const continueCableButton = canContinueCable
        ? '<button class="btn btn-ghost" id="building-cable-add-btn">Continue Cable</button>'
        : "";
    const buildingDescription = building.description
        ? `<div class="small">${escapeHtml(building.description)}</div>`
        : "";
    detailsEl.innerHTML = `
      <div class="details-header">
        <div>
          <div class="details-kicker">Building</div>
          <div class="details-title">${escapeHtml(name)}</div>
        </div>
        <div class="details-actions-inline">
          <a class="btn btn-ghost" id="building-cabinet-page" href="/buildings/${building.id}/cabinet" target="_blank" rel="noopener">Cabinet Page</a>
        </div>
      </div>
      <div class="odf-meta">
        <div>ID: ${building.id}</div>
        <div>Customers: ${assignedCustomersCount}</div>
      </div>
      ${buildingDescription}
      <div class="detail-actions">
        <div class="action-block">
          <div class="action-block__head">
            <div class="action-block__title">Operations</div>
            <div class="action-block__hint">Manage boxes and trace fibers.</div>
          </div>
          <div class="action-block__actions">
            <button class="btn btn-ghost" id="building-edit-btn">Edit Building</button>
            <button class="btn" id="building-closure-add-btn">Add Box</button>
            ${continueCableButton}
            <button class="btn btn-ghost" id="building-trace">Trace from Building</button>
          </div>
        </div>
        <div class="action-block action-block--danger">
          <div class="action-block__head">
            <div class="action-block__title">Danger Zone</div>
          </div>
          <div class="action-block__actions">
            <button class="btn btn-danger" id="building-delete-btn">Delete Building</button>
          </div>
        </div>
      </div>
      <h4 class="section-title">Splicing / Connectivity</h4>
      <div id="node-connectivity-panel" data-node-type="BUILDING" data-node-id="${building.id}">
        <div class="small">Loading connectivity...</div>
      </div>
      <h4 class="section-title">${labels.plural}</h4>
      <div id="building-closure-list">${closuresHtml}</div>
      <div id="closure-view"></div>
      <div id="trace"></div>
    `;

    const addBtn = document.getElementById("building-closure-add-btn");
    if (addBtn) {
        addBtn.onclick = async () => {
            const closureIndex = await ensureClosureSearchIndex();
            const namePool =
                Array.isArray(closureIndex) && closureIndex.length
                    ? closureIndex
                    : closures;
            const defaultType = "FCB";
            const defaultName = getNextBoxNameForType(defaultType, namePool);
            openFormModal({
                eyebrow: "Create",
                title: "Create Box",
                content: renderClosureFormMarkup({
                    title: "Create Box",
                    subtitle: "Add a fiber box inside this building.",
                    chip: "Box",
                    value: defaultName,
                    typeValue: defaultType,
                    nameReadonly: true,
                    nameRequired: false,
                    nameHint:
                        "Auto-generated as BX-<TYPE>-###. Updates with the box type.",
                }),
            });

            const nameInput = document.getElementById("form-modal-name");
            const typeSelect = document.getElementById("form-modal-type");
            const saveBtn = document.getElementById("form-modal-save");
            const cancelBtn = document.getElementById("form-modal-cancel");
            const updateName = () => {
                const type = typeSelect?.value || defaultType;
                if (nameInput) {
                    nameInput.value = getNextBoxNameForType(type, namePool);
                }
            };
            if (nameInput) {
                nameInput.readOnly = true;
                updateName();
            }
            bindClosureTypeHint(typeSelect);
            if (typeSelect) {
                typeSelect.addEventListener("change", updateName);
            }
            if (cancelBtn) {
                cancelBtn.onclick = () => closeFormModal();
            }
            if (saveBtn) {
                saveBtn.onclick = async () => {
                    const type = typeSelect?.value || defaultType;
                    const name =
                        nameInput?.value?.trim() ||
                        getNextBoxNameForType(type, namePool);
                    await api(`/api/buildings/${building.id}/closures`, "POST", {
                        name,
                        type,
                    });
                    closureSearchIndex = null;
                    closureSearchPromise = null;
                    await loadBuildingDetails(building.id);
                    closeFormModal({ skipOnClose: true });
                };
            }
        };
    }

    const traceBtn = document.getElementById("building-trace");
    if (traceBtn) {
        traceBtn.onclick = () => {
            runTrace("BUILDING", building.id);
        };
    }

    const cableBtn = document.getElementById("building-cable-add-btn");
    if (cableBtn) {
        cableBtn.onclick = async () => {
            await openContinueCableSetup("building", building);
        };
    }

    const buildingEditBtn = document.getElementById("building-edit-btn");
    if (buildingEditBtn) {
        buildingEditBtn.onclick = () =>
            openAssetEditForm("building", building);
    }

    const deleteBtn = document.getElementById("building-delete-btn");
    if (deleteBtn) {
        deleteBtn.onclick = async () => {
            const confirmed = await confirmDanger("Delete this building?");
            if (!confirmed) {
                return;
            }
            await api(`/api/buildings/${building.id}`, "DELETE");
            await loadFeatures();
            await ensureLayers();
            clearDetails();
        };
    }

    initClosureDetailActions({
        closures,
        labels,
        reload: () => loadBuildingDetails(building.id),
    });

    void connectivityPanel.renderForLegacyNode({
        type: "BUILDING",
        legacyId: building.id,
        container: document.getElementById("node-connectivity-panel"),
    });
    bindTraceHandlers(detailsEl);
}

function renderCableDetails(cable) {
    clearTrace();
    if (!cable) {
        detailsEl.innerHTML =
            '<div class="small">Click a site, manhole, tower, building, or cable to view details.</div>';
        return;
    }

    const fibers = ensureLocalFiberNumbers(cable.fibers || []);
    const tubes = cable.tubes || [];
    const fiberOptions = fibers.length
        ? fibers
              .map((fiber) => {
                  const label = formatFiberOptionText(fiber, {
                      includeCable: false,
                  });
                  return `<option value="${fiber.id}">${escapeHtml(label)}</option>`;
              })
              .join("")
        : "";
    const coreCounts = tubes
        .map((tube) => Number(tube.core_count))
        .filter((value) => Number.isFinite(value));
    let coresPerTube = "-";
    if (coreCounts.length) {
        const unique = new Set(coreCounts);
        coresPerTube =
            unique.size === 1 ? String(coreCounts[0]) : "Mixed";
    }
    const tubesHtml = tubes.length
        ? tubes
              .map((tube) => {
                  const fibersList = ensureLocalFiberNumbers(
                      tube.fibers || [],
                  );
                  const tubeSwatch = getStandardTubeSwatch(tube.tube_no);
                  const swatch = tubeSwatch.value;
                  const tubeLabel = tube.tube_no ?? "-";
                  const tubeColor = escapeHtml(tubeSwatch.label);
                  const tubeToken = renderTubeToken(tubeLabel, {
                      compact: true,
                  });
                  const fiberChips = fibersList.length
                      ? fibersList
                            .map((fiber) => {
                                const core = getCoreTokenData(fiber);
                                const fiberSwatch = core.colorValue;
                                const coreNo = getFiberDisplayNumber(fiber);
                                const title = `Trace ${core.text} [${core.colorLabel}]`;
                                return `<button class="fiber-chip" data-fiber-trace="${fiber.id}" style="--swatch: ${fiberSwatch}" title="${escapeHtml(title)}">F${coreNo}</button>`;
                            })
                            .join("")
                      : '<div class="small">No cores in this tube.</div>';

                  return `
        <details class="tube-card">
          <summary class="tube-card__summary">
            <div>
              <div class="tube-card__title">${tubeToken}</div>
              <div class="tube-card__meta">Cores: ${tube.core_count ?? fibersList.length}</div>
            </div>
            <span class="tube-swatch" style="--swatch: ${swatch}">${tubeColor}</span>
          </summary>
          <div class="tube-card__fibers">${fiberChips}</div>
        </details>
      `;
              })
              .join("")
        : '<div class="small">No tubes found for this cable.</div>';

    detailsEl.innerHTML = `
      <div class="details-header">
        <div>
          <div class="details-kicker">Cable</div>
          <div class="details-title">${escapeHtml(cable.name || formatCableFallbackName(cable.id))}</div>
        </div>
      </div>
      <div class="odf-meta">
        <div>ID: ${cable.id}</div>
        <div>Fibers: ${cable.fiber_count ?? "-"}</div>
        <div>Tubes: ${cable.tube_count ?? "-"}</div>
        <div>Cores/Tube: ${coresPerTube}</div>
      </div>
      <div class="detail-actions">
        <div class="action-block action-block--danger">
          <div class="action-block__head">
            <div class="action-block__title">Danger Zone</div>
          </div>
          <div class="action-block__actions">
            <button class="btn btn-danger" id="cable-delete-btn">Delete Cable</button>
          </div>
        </div>
      </div>
      <div class="section-title">Tubes & Cores</div>
      <div class="tube-list">${tubesHtml}</div>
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
    const fiberButtons = detailsEl.querySelectorAll("[data-fiber-trace]");
    fiberButtons.forEach((btn) => {
        btn.onclick = () => {
            const fiberId = Number(btn.getAttribute("data-fiber-trace"));
            if (fiberId) {
                runTrace("FIBER", fiberId);
            }
        };
    });

    const deleteBtn = document.getElementById("cable-delete-btn");
    if (deleteBtn) {
        deleteBtn.onclick = async () => {
            const confirmed = await confirmDanger(
                "Delete this cable and its fibers?",
            );
            if (!confirmed) {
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
    currentSite = site;
    applyCabinetFiberLocalNumbers(site);
    renderSiteDetails(site);
    await runTrace("SITE", site.id);
}

async function loadBuildingDetails(buildingId) {
    const building = await api(`/api/buildings/${buildingId}`);
    renderBuildingDetails(building);
    await runTrace("BUILDING", building.id);
}

async function loadTowerDetails(towerId) {
    const tower = await api(`/api/towers/${towerId}`);
    renderTowerDetails(tower);
    await runTrace("TOWER", tower.id);
}

async function refreshIncomingFibersIfTowerOpen(destination, cableId = null) {
    const destKind = String(destination?.kind || "").trim().toLowerCase();
    const destId = Number(destination?.id);
    if (destKind !== "tower" || !Number.isFinite(destId) || destId <= 0) {
        return;
    }
    await towerFibersPanel.onCableConnected({
        toType: "TOWER",
        toId: destId,
        cableId: Number.isFinite(Number(cableId)) ? Number(cableId) : null,
    });
}

async function loadManholeDetails(manholeId) {
    const manhole = await api(`/api/manholes/${manholeId}`);
    renderManholeDetails(manhole);
    await runTrace("MANHOLE", manhole.id);
}

async function loadTowerCabinet(towerId) {
    const tower = await api(`/api/towers/${towerId}`);
    currentTower = tower;
    setSiteConnections(tower.connections || []);
    setSplitterPortMeta(tower.splitter_ports || []);
    applyCabinetFiberLocalNumbers(tower);
    openCabinetModal(tower, "tower");
}

async function loadManholeCabinet(manholeId) {
    const manhole = await api(`/api/manholes/${manholeId}`);
    currentManhole = manhole;
    setSiteConnections(manhole.connections || []);
    setSplitterPortMeta(manhole.splitter_ports || []);
    applyCabinetFiberLocalNumbers(manhole);
    openCabinetModal(manhole, "manhole");
}

async function loadBuildingCabinet(buildingId) {
    const building = await api(`/api/buildings/${buildingId}`);
    currentBuilding = building;
    setSiteConnections(building.connections || []);
    setSplitterPortMeta(building.splitter_ports || []);
    applyCabinetFiberLocalNumbers(building);
    openCabinetModal(building, "building");
}

// ---- Sources/Layers ----
async function loadFeatures() {
    const data = await api("/api/map/features");
    mapFeatureData = data;
    snapCableEndpointsToAssets();
    if (currentClusterRadius === null) {
        currentClusterRadius = resolveClusterRadiusForZoom(map.getZoom());
    }

    for (const key of ["sites", "manholes", "towers", "buildings", "cables"]) {
        const srcId = `src-${key}`;
        if (map.getSource(srcId)) {
            map.getSource(srcId).setData(data[key]);
        } else {
            map.addSource(srcId, { type: "geojson", data: data[key] });
        }
    }

    syncClusterSources(currentClusterRadius, data);

    updateCableHighlight();
    updateLegendCounts();
    updateSelectionSources();
    refreshCableArrowCache();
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
    if (map.getLayer("cables-direction")) {
        map.removeLayer("cables-direction");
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
    if (!map.getSource("src-cable-arrows")) {
        map.addSource("src-cable-arrows", {
            type: "geojson",
            data: emptyFeatureCollection(),
        });
    }
    if (map.getSource("src-cable-arrows") && !map.getLayer("cables-arrows")) {
        map.addLayer({
            id: "cables-arrows",
            type: "symbol",
            source: "src-cable-arrows",
            layout: {
                "text-field": "▶",
                "text-size": currentCableArrowSize,
                "text-allow-overlap": true,
                "text-ignore-placement": true,
                "text-rotation-alignment": "map",
                "text-rotate": ["get", "bearing"],
            },
            paint: {
                "text-color": "#0f172a",
                "text-halo-color": "#ffffff",
                "text-halo-width": 1,
                "text-halo-blur": 0.2,
            },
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
                    "icon-size": getPinIconSizeExpression(currentPinSize),
                    "icon-anchor": "bottom",
                    "icon-allow-overlap": true,
                    "icon-ignore-placement": true,
                },
                paint: {
                    "icon-opacity": 1,
                },
            });
        }
    };

    ensureClusterLayers();

    addSymbol("sites", "src-sites", "pin-site");
    addSymbol("manholes", "src-manholes", "pin-manhole");
    addSymbol("towers", "src-towers", "pin-tower");
    addSymbol("buildings", "src-buildings", "pin-building");
    ensureHoverLayers();
    ensureSelectionSources();
    ensureSelectionLayers();
    ensureDistributionHoverLayers();

    if (!map.getSource("trace-line")) {
        map.addSource("trace-line", {
            type: "geojson",
            data: emptyFeatureCollection(),
        });
    }
    if (!map.getLayer("trace-line-glow")) {
        map.addLayer({
            id: "trace-line-glow",
            type: "line",
            source: "trace-line",
            paint: {
                "line-width": 12,
                "line-color": "#fb923c",
                "line-opacity": 0.25,
            },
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

    if (!map.getSource("trace-steps")) {
        map.addSource("trace-steps", {
            type: "geojson",
            data: emptyFeatureCollection(),
        });
    }
    if (!map.getLayer("trace-steps-circle")) {
        map.addLayer({
            id: "trace-steps-circle",
            type: "circle",
            source: "trace-steps",
            paint: {
                "circle-radius": 11,
                "circle-color": "#ffffff",
                "circle-stroke-width": 2,
                "circle-stroke-color": [
                    "match",
                    ["get", "kind"],
                    "split",
                    "#f59e0b",
                    "splice",
                    "#2563eb",
                    "patch",
                    "#10b981",
                    "terminate",
                    "#ef4444",
                    "cable_end",
                    "#6366f1",
                    "start",
                    "#0f172a",
                    "#0f172a",
                ],
            },
        });
    }
    if (!map.getLayer("trace-steps-label")) {
        map.addLayer({
            id: "trace-steps-label",
            type: "symbol",
            source: "trace-steps",
            layout: {
                "text-field": ["get", "step"],
                "text-size": 11,
                "text-font": ["Open Sans Semibold", "Arial Unicode MS Bold"],
                "text-allow-overlap": true,
                "text-ignore-placement": true,
                "text-offset": [0, 0],
            },
            paint: {
                "text-color": "#0f172a",
                "text-halo-color": "#ffffff",
                "text-halo-width": 1,
            },
        });
    }

    updateCableHighlight();
    applyPinLayerVisibility();
    updateClusterVisibility();
    applyPinSize(currentPinSize);
    updateSelectionSources();
    bindClusterEvents();
}

// ---- Tool handling ----
function getBulkSelectionCount() {
    return Object.values(bulkSelection).reduce(
        (sum, set) => sum + (set?.size || 0),
        0,
    );
}

function clearBulkSelection() {
    Object.values(bulkSelection).forEach((set) => set.clear());
    updateSelectionSources();
    updateBulkDeleteForm();
}

function toggleBulkSelection(kind, id) {
    const set = bulkSelection[kind];
    if (!set || !Number.isFinite(id)) {
        return;
    }
    if (set.has(id)) {
        set.delete(id);
    } else {
        set.add(id);
    }
    updateSelectionSources();
    updateBulkDeleteForm();
}

function renderBulkDeleteForm() {
    const total = getBulkSelectionCount();
    const breakdown = BULK_DELETE_TYPES.map(({ kind, label }) => {
        const count = bulkSelection[kind]?.size || 0;
        return `<span class="chip">${label}: ${count}</span>`;
    }).join(" ");
    return `
      <div class="small">Selected assets: <b>${total}</b></div>
      <div class="row" style="margin-top:8px; flex-wrap:wrap; gap:6px;">${breakdown}</div>
      <div class="row" style="margin-top:12px; gap:8px;">
        <button class="btn btn-danger" id="bulk-delete-confirm" ${total ? "" : "disabled"}>Delete selected</button>
        <button class="btn btn-ghost" id="bulk-delete-clear" ${total ? "" : "disabled"}>Clear selection</button>
      </div>
      <div class="small" style="margin-top:8px;">Click pins on the map to add/remove from selection.</div>
    `;
}

function renderSimpleBulkDeletePanel() {
    const total = getBulkSelectionCount();
    const breakdown = BULK_DELETE_TYPES.map(({ kind, label }) => {
        const count = bulkSelection[kind]?.size || 0;
        return `<span class="chip">${label}: ${count}</span>`;
    }).join(" ");
    return `
      <div class="small">Selected assets: <b>${total}</b></div>
      <div class="simple-bulk-panel__chips">${breakdown}</div>
      <div class="simple-bulk-panel__actions">
        <button class="btn btn-danger" id="simple-bulk-delete-confirm" ${
            total ? "" : "disabled"
        }>Delete selected</button>
        <button class="btn btn-ghost" id="simple-bulk-delete-clear" ${
            total ? "" : "disabled"
        }>Clear selection</button>
      </div>
      <div class="small">Tap pins to add/remove from selection.</div>
    `;
}

function updateSimpleBulkDeletePanel() {
    const panel = document.getElementById("simple-bulk-panel");
    if (!panel) {
        return;
    }
    const isSimple = document.body.classList.contains("simple-mode");
    if (!isSimple || tool !== "bulk-delete") {
        panel.classList.remove("is-open");
        panel.setAttribute("aria-hidden", "true");
        panel.innerHTML = "";
        return;
    }
    panel.classList.add("is-open");
    panel.setAttribute("aria-hidden", "false");
    panel.innerHTML = renderSimpleBulkDeletePanel();
    const deleteBtn = document.getElementById("simple-bulk-delete-confirm");
    const clearBtn = document.getElementById("simple-bulk-delete-clear");
    if (deleteBtn) {
        deleteBtn.onclick = () => bulkDeleteSelectedAssets();
    }
    if (clearBtn) {
        clearBtn.onclick = () => clearBulkSelection();
    }
}

function updateBulkDeleteForm() {
    if (tool !== "bulk-delete") {
        updateSimpleBulkDeletePanel();
        return;
    }
    renderForm(renderBulkDeleteForm());
    const deleteBtn = document.getElementById("bulk-delete-confirm");
    const clearBtn = document.getElementById("bulk-delete-clear");
    if (deleteBtn) {
        deleteBtn.onclick = () => bulkDeleteSelectedAssets();
    }
    if (clearBtn) {
        clearBtn.onclick = () => clearBulkSelection();
    }
    updateSimpleBulkDeletePanel();
}

async function bulkDeleteSelectedAssets() {
    const total = getBulkSelectionCount();
    if (!total) {
        return;
    }
    const confirmed = await confirmDanger(
        `Delete ${total} selected assets? This cannot be undone.`,
        {
            title: "Bulk delete",
            confirmText: "Delete",
        },
    );
    if (!confirmed) {
        return;
    }
    for (const { kind, endpoint } of BULK_DELETE_TYPES) {
        const ids = Array.from(bulkSelection[kind] || []);
        for (const id of ids) {
            await api(`${endpoint}/${id}`, "DELETE");
        }
    }
    clearBulkSelection();
    await loadFeatures();
    await ensureLayers();
    clearDetails();
}

function setTool(t) {
    const prevTool = tool;
    if (tool === "bulk-delete" && t !== "bulk-delete") {
        clearBulkSelection();
    }
    if (tool === "bulk-add" && t !== "bulk-add") {
        bulkAddType = null;
    }
    if (tool === "cable" && t !== "cable") {
        pendingCableContinuation = null;
        pendingCableTransition = null;
    }
    if (
        !t &&
        (pendingCableJob ||
            cableJobQueue.length ||
            distributionState ||
            splitterRouteState ||
            pendingCableContinuation ||
            pendingCableTransition)
    ) {
        pendingCableJob = null;
        cableJobQueue = [];
        distributionState = null;
        splitterRouteState = null;
        pendingCableContinuation = null;
        pendingCableTransition = null;
    }
    tool = t;
    if (prevTool !== tool) {
        logUiEvent("tool_change", {
            from: prevTool || null,
            to: tool || null,
        });
    }
    cableRoute = [];
    cableStart = null;
    cableEnd = null;
    clearDragState();
    if (moveDrag) {
        moveDrag = null;
        map.dragPan.enable();
        map.getCanvas().style.cursor = "";
    }
    if (tool !== "connect-ports") {
        clearPendingConnection();
    }
    if (!tool) {
        formEl.innerHTML =
            '<div class="small">Select a tool to start adding assets.</div>';
    } else if (tool === "connect-ports") {
        renderConnectForm();
    } else if (tool === "bulk-delete") {
        updateBulkDeleteForm();
    } else if (tool === "bulk-add") {
        const label = getBulkAddLabel(bulkAddType);
        formEl.innerHTML = `<div class="small">Selected tool: <b>Bulk add ${label}</b></div><div class="small">Click on the map to add multiple ${label.toLowerCase()}s. Press cancel when finished.</div>`;
    } else {
        const label = TOOL_LABELS[tool] || tool;
        const hint =
            tool === "cable"
                ? "Click start, click route points, then click end."
            : tool === "move"
              ? "Drag a site, manhole, tower, or building to move it."
            : "Click on the map to place it.";
        formEl.innerHTML = `<div class="small">Selected tool: <b>${label}</b></div><div class="small">${hint}</div>`;
    }

    if (tool && tool !== "connect-ports") {
        clearDetails();
    }

    updateToolUi();
    updateSimpleBulkDeletePanel();

    updatePortDragState();

    if (map && map.getCanvas) {
        map.getCanvas().style.cursor = tool === "move" ? "grab" : "";
    }

    if (map.getSource("tmp-route")) {
        map.getSource("tmp-route").setData({
            type: "FeatureCollection",
            features: [],
        });
    }
}

function toggleTool(nextTool) {
    if (tool === nextTool) {
        setTool(null);
        return;
    }
    setTool(nextTool);
}

document.getElementById("tool-site").onclick = () => toggleTool("site");
document.getElementById("tool-manhole").onclick = () => toggleTool("manhole");
document.getElementById("tool-tower").onclick = () => toggleTool("tower");
document.getElementById("tool-building").onclick = () => toggleTool("building");
document.getElementById("tool-move").onclick = () => toggleTool("move");
document.getElementById("tool-cable").onclick = () => toggleTool("cable");
const connectPortsBtn = document.getElementById("tool-connect-ports");
if (connectPortsBtn) {
    connectPortsBtn.onclick = () => toggleTool("connect-ports");
}
const bulkDeleteBtn = document.getElementById("tool-bulk-delete");
if (bulkDeleteBtn) {
    bulkDeleteBtn.onclick = () => toggleTool("bulk-delete");
}
const toolCancelBtn = document.getElementById("tool-cancel");
if (toolCancelBtn) {
    toolCancelBtn.onclick = () => setTool(null);
}

initSimpleModeToggle();
initThemeToggle();
initPinSizeControl();
initCableArrowSizeControl();
initClusterThresholdControls();
initSimpleTools();
initLayoutToggles();
initSidebar();
initCabinetModal();
initActionModal();
initFormModal();
initTraceStudio();
initAssetSearch({
    map,
    maplibregl,
    getLocalResults: getLocalSearchResults,
    onSelectResult: handleSearchResult,
});
initLocationSearch({ map, maplibregl });
initToolShortcuts();
const findSplitterRouteButton = (event) => {
    const path = typeof event.composedPath === "function"
        ? event.composedPath()
        : [];
    for (const node of path) {
        if (node?.dataset?.splitterRoute) {
            return node;
        }
    }
    let target = event.target;
    if (target?.nodeType === 3) {
        target = target.parentElement;
    }
    return target?.closest?.("[data-splitter-route]") || null;
};

const handleSplitterRouteTrigger = (event) => {
    if (event.splitterRouteHandled) {
        return;
    }
    const btn = findSplitterRouteButton(event);
    if (!btn) {
        return;
    }
    const now = Date.now();
    if (now - lastSplitterRouteTrigger < 350) {
        return;
    }
    lastSplitterRouteTrigger = now;
    event.splitterRouteHandled = true;
    if (event.preventDefault) {
        event.preventDefault();
    }
    const splitterId = Number(btn.getAttribute("data-splitter-route"));
    const closureId = Number(btn.getAttribute("data-closure-id"));
    if (!splitterId || !closureId) {
        return;
    }
    void splitterRouting
        .openSplitterOutputRouting(closureId, splitterId)
        .catch((err) => {
            console.error(err);
            showAlert("Failed to start output routing.", {
                title: "Routing error",
                tone: "danger",
                confirmText: "OK",
            });
        });
};

document.addEventListener("pointerup", handleSplitterRouteTrigger, true);
document.addEventListener("click", handleSplitterRouteTrigger, true);

window.routeSplitterOutputs = (event, closureId, splitterId) => {
    if (event?.preventDefault) {
        event.preventDefault();
    }
    const cid = Number(closureId);
    const sid = Number(splitterId);
    if (!cid || !sid) {
        return;
    }
    void splitterRouting
        .openSplitterOutputRouting(cid, sid)
        .catch((err) => {
            console.error(err);
            showAlert("Failed to start output routing.", {
                title: "Routing error",
                tone: "danger",
                confirmText: "OK",
            });
        });
};
document.addEventListener(
    "pointerdown",
    (event) => {
        lastPointerDown = event.target;
    },
    { capture: true },
);
const panelEl = document.querySelector(".panel");
if (panelEl) {
    panelEl.addEventListener("scroll", schedulePortWireRender, {
        passive: true,
    });
}
window.addEventListener("resize", schedulePortWireRender);

function renderForm(html) {
    formEl.innerHTML = html;
}

function assetCreateForm(kind, lngLat, options = {}) {
    if (!kind) {
        return;
    }

    const baseConfig = {
        site: {
            title: "Create Site",
            chip: "Site",
            label: "Site name",
            placeholder: "Site name",
            hint: "Auto-generated unique name. You can edit it.",
            required: false,
            saveText: "Save Site",
        },
        manhole: {
            title: "Create Manhole",
            chip: "Manhole",
            label: "Manhole name",
            placeholder: "Manhole name",
            hint: "Auto-generated unique name. You can edit it.",
            required: false,
            saveText: "Save Manhole",
        },
        tower: {
            title: "Create Tower",
            chip: "Tower",
            label: "Tower name",
            placeholder: "Tower name",
            hint: "Auto-generated unique name. You can edit it.",
            required: false,
            saveText: "Save Tower",
        },
        building: {
            title: "Create Building",
            chip: "Building",
            label: "Building name",
            placeholder: "Building name",
            hint: "Auto-generated unique name. You can edit it.",
            required: false,
            saveText: "Save Building",
        },
    };

    const config = baseConfig[kind];
    if (!config) {
        return;
    }
    const existingNames = getExistingAssetNames(kind, mapFeatureData);
    const defaultAssetName = getNextAssetName(kind, existingNames);

    if (kind === "building") {
        openFormModal({
            eyebrow: "Create",
            title: config.title,
            content: `
            <div class="asset-form asset-form--modal">
              <div class="form-card">
                <div class="form-head">
                  <div>
                    <div class="form-title">${escapeHtml(config.title)}</div>
                    <div class="form-subtitle">Set the building details before saving.</div>
                  </div>
                  <span class="form-chip">${escapeHtml(config.chip)}</span>
                </div>
                <div class="form-body">
                  <div class="form-field">
                    <label class="form-label" for="form-modal-name">${escapeHtml(
                        config.label,
                    )}</label>
                    <input id="form-modal-name" placeholder="${escapeHtml(
                        config.placeholder,
                    )}" value="${escapeHtml(defaultAssetName)}" />
                    <div class="form-hint">${escapeHtml(config.hint)}</div>
                  </div>
                  <div class="form-field">
                    <label class="form-label" for="form-modal-customers">Customers</label>
                    <input id="form-modal-customers" type="number" min="1" value="1" />
                    <div class="form-hint">Number of customers served by this building.</div>
                  </div>
                  <div class="form-field">
                    <label class="form-label" for="form-modal-description">Description</label>
                    <textarea id="form-modal-description" rows="3" placeholder="Optional description"></textarea>
                    <div class="form-hint">Optional details for this asset.</div>
                  </div>
                  <div class="form-actions">
                    <button class="btn" id="form-modal-save" type="button">${escapeHtml(
                        config.saveText,
                    )}</button>
                    <button class="btn btn-ghost" id="form-modal-cancel" type="button">Cancel</button>
                  </div>
                </div>
              </div>
            </div>
          `,
        });
    } else {
        openFormModal({
            eyebrow: "Create",
            title: config.title,
            content: renderSimpleNameFormMarkup({
                title: config.title,
                subtitle: "Set the asset name before saving.",
                chip: config.chip,
                label: config.label,
                placeholder: config.placeholder,
                hint: config.hint,
                required: config.required,
                showDescription: true,
                value: defaultAssetName,
                saveText: config.saveText,
            }),
        });
    }

    const nameInput = document.getElementById("form-modal-name");
    const descriptionInput = document.getElementById("form-modal-description");
    const customersInput = document.getElementById("form-modal-customers");
    const saveBtn = document.getElementById("form-modal-save");
    const cancelBtn = document.getElementById("form-modal-cancel");
    if (nameInput) {
        nameInput.focus();
        nameInput.select();
    }
    if (cancelBtn) {
        cancelBtn.onclick = () => closeFormModal();
    }
    if (saveBtn) {
        saveBtn.onclick = async () => {
            const nameValue = nameInput?.value?.trim() || "";
            const descriptionValue = descriptionInput?.value?.trim() || null;
            if (kind === "site") {
                await api("/api/sites", "POST", {
                    name: nameValue || defaultAssetName,
                    type: "SITE",
                    description: descriptionValue,
                    lng: lngLat.lng,
                    lat: lngLat.lat,
                });
            } else if (kind === "manhole") {
                await api("/api/manholes", "POST", {
                    name: nameValue || defaultAssetName,
                    description: descriptionValue,
                    lng: lngLat.lng,
                    lat: lngLat.lat,
                });
            } else if (kind === "tower") {
                await api("/api/towers", "POST", {
                    name: nameValue || defaultAssetName,
                    description: descriptionValue,
                    lng: lngLat.lng,
                    lat: lngLat.lat,
                });
            } else if (kind === "building") {
                const customers = Number.parseInt(
                    customersInput?.value ?? "1",
                    10,
                );
                await api("/api/buildings", "POST", {
                    name: nameValue || defaultAssetName,
                    description: descriptionValue,
                    customers_count: Number.isFinite(customers) ? customers : 1,
                    lng: lngLat.lng,
                    lat: lngLat.lat,
                });
            }

            await loadFeatures();
            await ensureLayers();
            closeFormModal({ skipOnClose: true });
            if (!options.keepTool) {
                setTool(null);
            }
            if (typeof options.onSaved === "function") {
                options.onSaved();
            }
        };
    }
}

function getAssetUpdateCoordinates(kind, asset) {
    const normalizedKind = String(kind || "")
        .trim()
        .toLowerCase();
    const id = Number(asset?.id);
    const coords = Number.isFinite(id)
        ? getAssetCoordinates(normalizedKind, id)
        : null;
    if (
        Array.isArray(coords) &&
        coords.length >= 2 &&
        Number.isFinite(Number(coords[0])) &&
        Number.isFinite(Number(coords[1]))
    ) {
        return {
            lng: Number(coords[0]),
            lat: Number(coords[1]),
        };
    }
    const lng = Number(asset?.lng);
    const lat = Number(asset?.lat);
    if (Number.isFinite(lng) && Number.isFinite(lat)) {
        return { lng, lat };
    }
    return null;
}

function renderAssetEditFormMarkup(kind, asset = {}) {
    const normalizedKind = String(kind || "")
        .trim()
        .toLowerCase();
    const nameValue = asset?.name || "";
    const descriptionValue = asset?.description || "";

    if (normalizedKind === "site") {
        return `
          <div class="asset-form asset-form--modal">
            <div class="form-card">
              <div class="form-head">
                <div>
                  <div class="form-title">Edit Site</div>
                  <div class="form-subtitle">Update site details.</div>
                </div>
                <span class="form-chip">Site</span>
              </div>
              <div class="form-body">
                <div class="form-field">
                  <label class="form-label" for="form-modal-name">Site name<span class="form-required">*</span></label>
                  <input id="form-modal-name" value="${escapeHtml(nameValue)}" placeholder="Site name" />
                  <div class="form-hint">Label shown on the map and cabinet.</div>
                </div>
                <div class="form-field">
                  <label class="form-label" for="form-modal-type">Site type</label>
                  <input id="form-modal-type" value="${escapeHtml(
                      asset?.type || "SITE",
                  )}" placeholder="SITE" />
                  <div class="form-hint">Examples: SITE, HUB, POP.</div>
                </div>
                <div class="form-field">
                  <label class="form-label" for="form-modal-description">Description</label>
                  <textarea id="form-modal-description" rows="3" placeholder="Optional description">${escapeHtml(
                      descriptionValue,
                  )}</textarea>
                  <div class="form-hint">Optional details for this asset.</div>
                </div>
                <div class="form-actions">
                  <button class="btn" id="form-modal-save" type="button">Save Site</button>
                  <button class="btn btn-ghost" id="form-modal-cancel" type="button">Cancel</button>
                </div>
              </div>
            </div>
          </div>
        `;
    }

    if (normalizedKind === "building") {
        const customersCount = Number.parseInt(
            String(asset?.customers_count ?? "1"),
            10,
        );
        return `
          <div class="asset-form asset-form--modal">
            <div class="form-card">
              <div class="form-head">
                <div>
                  <div class="form-title">Edit Building</div>
                  <div class="form-subtitle">Update building details.</div>
                </div>
                <span class="form-chip">Building</span>
              </div>
              <div class="form-body">
                <div class="form-field">
                  <label class="form-label" for="form-modal-name">Building name</label>
                  <input id="form-modal-name" value="${escapeHtml(
                      nameValue,
                  )}" placeholder="Building name" />
                  <div class="form-hint">Label shown on the map and cabinet.</div>
                </div>
                <div class="form-field">
                  <label class="form-label" for="form-modal-customers">Customers</label>
                  <input id="form-modal-customers" type="number" min="1" value="${
                      Number.isFinite(customersCount) && customersCount > 0
                          ? customersCount
                          : 1
                  }" />
                  <div class="form-hint">Number of customers served by this building.</div>
                </div>
                <div class="form-field">
                  <label class="form-label" for="form-modal-description">Description</label>
                  <textarea id="form-modal-description" rows="3" placeholder="Optional description">${escapeHtml(
                      descriptionValue,
                  )}</textarea>
                  <div class="form-hint">Optional details for this asset.</div>
                </div>
                <div class="form-actions">
                  <button class="btn" id="form-modal-save" type="button">Save Building</button>
                  <button class="btn btn-ghost" id="form-modal-cancel" type="button">Cancel</button>
                </div>
              </div>
            </div>
          </div>
        `;
    }

    const isTower = normalizedKind === "tower";
    const assetLabel = isTower ? "Tower" : "Manhole";
    return renderSimpleNameFormMarkup({
        title: `Edit ${assetLabel}`,
        subtitle: `Update ${assetLabel.toLowerCase()} details.`,
        chip: assetLabel,
        label: `${assetLabel} name`,
        placeholder: `${assetLabel} name`,
        value: nameValue,
        hint: "Leave empty to keep auto-style naming.",
        required: false,
        showDescription: true,
        descriptionValue,
        saveText: `Save ${assetLabel}`,
    });
}

function openAssetEditForm(kind, asset) {
    const normalizedKind = String(kind || "")
        .trim()
        .toLowerCase();
    const id = Number(asset?.id);
    if (!normalizedKind || !Number.isFinite(id)) {
        return;
    }

    let title = "Edit Asset";
    if (normalizedKind === "site") {
        title = "Edit Site";
    } else if (normalizedKind === "manhole") {
        title = "Edit Manhole";
    } else if (normalizedKind === "tower") {
        title = "Edit Tower";
    } else if (normalizedKind === "building") {
        title = "Edit Building";
    }

    openFormModal({
        eyebrow: "Edit",
        title,
        content: renderAssetEditFormMarkup(normalizedKind, asset),
    });

    const nameInput = document.getElementById("form-modal-name");
    const descriptionInput = document.getElementById("form-modal-description");
    const typeInput = document.getElementById("form-modal-type");
    const customersInput = document.getElementById("form-modal-customers");
    const saveBtn = document.getElementById("form-modal-save");
    const cancelBtn = document.getElementById("form-modal-cancel");

    if (nameInput) {
        nameInput.focus();
        nameInput.select();
    }
    if (cancelBtn) {
        cancelBtn.onclick = () => closeFormModal();
    }
    if (!saveBtn) {
        return;
    }

    saveBtn.onclick = async () => {
        const coords = getAssetUpdateCoordinates(normalizedKind, asset);
        if (!coords) {
            await showAlert(
                "Current asset coordinates were not found. Refresh the map and try again.",
                {
                    title: "Edit failed",
                    tone: "danger",
                    confirmText: "OK",
                },
            );
            return;
        }

        const saveLabel = saveBtn.textContent || "Save";
        saveBtn.disabled = true;
        saveBtn.textContent = "Saving...";
        if (cancelBtn) {
            cancelBtn.disabled = true;
        }

        try {
            const nameValue = nameInput?.value?.trim() || "";
            const descriptionValue = descriptionInput?.value?.trim() || null;

            if (normalizedKind === "site") {
                const typeValue = typeInput?.value?.trim() || "SITE";
                if (!nameValue) {
                    await showAlert("Site name is required.", {
                        title: "Validation",
                        tone: "danger",
                        confirmText: "OK",
                    });
                    return;
                }
                await api(`/api/sites/${id}`, "PATCH", {
                    name: nameValue,
                    type: typeValue,
                    description: descriptionValue,
                    lng: coords.lng,
                    lat: coords.lat,
                });
                await loadFeatures();
                await ensureLayers();
                closeFormModal({ skipOnClose: true });
                await loadSiteDetails(id);
                return;
            }

            if (normalizedKind === "building") {
                const customersCount = Number.parseInt(
                    customersInput?.value ?? String(asset?.customers_count ?? "1"),
                    10,
                );
                if (!Number.isFinite(customersCount) || customersCount < 1) {
                    await showAlert("Customers must be at least 1.", {
                        title: "Validation",
                        tone: "danger",
                        confirmText: "OK",
                    });
                    return;
                }
                await api(`/api/buildings/${id}`, "PATCH", {
                    name: nameValue || null,
                    customers_count: customersCount,
                    description: descriptionValue,
                    lng: coords.lng,
                    lat: coords.lat,
                });
                await loadFeatures();
                await ensureLayers();
                closeFormModal({ skipOnClose: true });
                await loadBuildingDetails(id);
                return;
            }

            if (normalizedKind === "manhole") {
                await api(`/api/manholes/${id}`, "PATCH", {
                    name: nameValue || null,
                    description: descriptionValue,
                    lng: coords.lng,
                    lat: coords.lat,
                });
                await loadFeatures();
                await ensureLayers();
                closeFormModal({ skipOnClose: true });
                await loadManholeDetails(id);
                return;
            }

            if (normalizedKind === "tower") {
                await api(`/api/towers/${id}`, "PATCH", {
                    name: nameValue || null,
                    description: descriptionValue,
                    lng: coords.lng,
                    lat: coords.lat,
                });
                await loadFeatures();
                await ensureLayers();
                closeFormModal({ skipOnClose: true });
                await loadTowerDetails(id);
            }
        } finally {
            saveBtn.disabled = false;
            saveBtn.textContent = saveLabel;
            if (cancelBtn) {
                cancelBtn.disabled = false;
            }
        }
    };
}

function formatEndpointLabel(type, id, label) {
    if (label) {
        return `${label} (${type} #${id})`;
    }
    return `${type} #${id}`;
}

function shouldShowConnectionPowerInput(aType, bType) {
    const a = String(aType || "").toUpperCase();
    const b = String(bType || "").toUpperCase();
    return a === "SPLITTER_PORT" && b === "SPLITTER_PORT";
}

function findSplitterPortContextByPortId(portId) {
    const targetId = Number(portId);
    if (!Number.isFinite(targetId) || targetId <= 0) {
        return null;
    }
    const closures = getCabinetClosures();
    for (const closure of closures) {
        const splitters = closure?.splitters || [];
        for (const splitter of splitters) {
            const ports = splitter?.ports || [];
            const port = ports.find((item) => Number(item?.id) === targetId);
            if (port) {
                return { closure, splitter, port };
            }
        }
    }
    return null;
}

function resolveSplitterInputStrengthContextForConnection(a, b) {
    const endpoints = [a, b];
    const splitterEndpoints = endpoints.filter(
        (endpoint) => String(endpoint?.type || "").toUpperCase() === "SPLITTER_PORT",
    );
    const fiberEndpoint = endpoints.find(
        (endpoint) => String(endpoint?.type || "").toUpperCase() === "FIBER",
    );
    if (fiberEndpoint && splitterEndpoints.length === 1) {
        const context = findSplitterPortContextByPortId(splitterEndpoints[0]?.id);
        return Number(context?.port?.port_no) === 0 ? context : null;
    }
    if (splitterEndpoints.length !== 2) {
        return null;
    }

    const contexts = splitterEndpoints
        .map((endpoint) => ({
            endpoint,
            context: findSplitterPortContextByPortId(endpoint?.id),
        }))
        .filter((item) => item.context);
    if (contexts.length !== 2) {
        return null;
    }

    const inputEntry = contexts.find(
        (item) => Number(item.context?.port?.port_no) === 0,
    );
    if (!inputEntry) {
        return null;
    }

    const peerEntry = contexts.find(
        (item) => Number(item.endpoint?.id) !== Number(inputEntry.endpoint?.id),
    );
    if (!peerEntry || Number(peerEntry.context?.port?.port_no) <= 0) {
        return null;
    }

    return inputEntry.context;
}

function renderSplitterInputStrengthMarkup({ closureName, splitter, outputs }) {
    const rows = (outputs || [])
        .map(
            (output) => `
          <div class="splitter-output-row" data-output-port-id="${output.portId}">
            <div class="splitter-output-label">Out ${output.portNo}</div>
            <div class="form-hint">${escapeHtml(output.fiberLabel)}</div>
            <input data-output-percent type="number" min="0" max="100" step="0.01" value="${output.percent}" />
          </div>
        `,
        )
        .join("");

    return `
      <div class="form-card asset-form asset-form--modal">
        <div class="form-head">
          <div>
            <div class="form-title">Splitter output strength</div>
            <div class="form-subtitle">Set output strength for each branch.</div>
          </div>
          <span class="form-chip">Splitter ${escapeHtml(splitter.ratio)}</span>
        </div>
        <div class="form-hint">Box: ${escapeHtml(closureName)}</div>
        <div class="splitter-output-list">
          ${rows}
        </div>
        <div class="form-hint" id="splitter-input-strength-total">Total: 0%</div>
        <div class="form-error" id="splitter-input-strength-error"></div>
        <div class="panel-actions">
          <button class="btn" id="splitter-input-strength-save" type="button">Apply strengths</button>
          <button class="btn btn-ghost" id="splitter-input-strength-cancel" type="button">Cancel</button>
        </div>
      </div>
    `;
}

function updateSplitterInputStrengthTotal(container, totalEl) {
    if (!container || !totalEl) return 0;
    let sum = 0;
    container
        .querySelectorAll(".splitter-output-row input[data-output-percent]")
        .forEach((input) => {
            const value = Number(input.value);
            if (Number.isFinite(value)) {
                sum += value;
            }
        });
    totalEl.textContent = `Total: ${formatPowerValue(sum)}%`;
    totalEl.classList.toggle("is-warning", Math.abs(sum - 100) > 0.01);
    return sum;
}

async function promptSplitterInputStrengthsForConnection(context) {
    const outputPorts = getSplitterOutputPorts(context?.splitter || {});
    if (!outputPorts.length) {
        return {};
    }

    const outputs = outputPorts.map((port) => {
        const storedPercent = Number(port?.strength_percent);
        const outputConn = findConnectionForPort("SPLITTER_PORT", port.id);
        const mappedPercent = parsePercentFromNote(outputConn?.note);
        const percent = Number.isFinite(storedPercent)
            ? storedPercent
            : Number.isFinite(mappedPercent)
              ? mappedPercent
              : 0;
        return {
            portId: Number(port.id),
            portNo: Number(port.port_no),
            percent,
            fiberLabel: outputConn
                ? "Existing output mapping detected"
                : "No mapped destination yet",
        };
    });
    if (outputs.every((row) => Number(row.percent) === 0)) {
        const base = Math.floor(100 / outputs.length);
        const remainder = 100 - base * outputs.length;
        outputs.forEach((row, index) => {
            row.percent = base + (index === 0 ? remainder : 0);
        });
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

        openFormModal({
            eyebrow: "Splitter",
            title: "Output Strength",
            content: renderSplitterInputStrengthMarkup({
                closureName: formatClosureLabel(context.closure),
                splitter: context.splitter,
                outputs,
            }),
            onClose: () => finish(null),
        });

        const listEl = document.querySelector(".splitter-output-list");
        const totalEl = document.getElementById("splitter-input-strength-total");
        const errorEl = document.getElementById("splitter-input-strength-error");
        const saveBtn = document.getElementById("splitter-input-strength-save");
        const cancelBtn = document.getElementById("splitter-input-strength-cancel");

        if (listEl && totalEl) {
            updateSplitterInputStrengthTotal(listEl, totalEl);
            listEl.addEventListener("input", () =>
                updateSplitterInputStrengthTotal(listEl, totalEl),
            );
        }

        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }

        if (saveBtn) {
            saveBtn.onclick = async () => {
                if (errorEl) {
                    errorEl.textContent = "";
                    errorEl.classList.remove("is-visible");
                }

                const rows = Array.from(
                    listEl?.querySelectorAll(".splitter-output-row") || [],
                );
                if (!rows.length) {
                    closeFormModal({ skipOnClose: true });
                    finish({});
                    return;
                }

                let total = 0;
                const strengths = {};
                for (const row of rows) {
                    const portId = Number(row.getAttribute("data-output-port-id"));
                    const percent = Number(
                        row.querySelector("[data-output-percent]")?.value || "",
                    );
                    if (!Number.isFinite(percent) || percent < 0 || percent > 100) {
                        if (errorEl) {
                            errorEl.textContent =
                                "Enter a percent between 0 and 100 for each output.";
                            errorEl.classList.add("is-visible");
                        }
                        return;
                    }
                    total += percent;
                    strengths[portId] = percent;
                }

                if (Math.abs(total - 100) > 0.01) {
                    if (errorEl) {
                        errorEl.textContent = `Total percent must equal 100%. Current total: ${formatPowerValue(total)}%.`;
                        errorEl.classList.add("is-visible");
                    }
                    return;
                }

                closeFormModal({ skipOnClose: true });
                finish(strengths);
            };
        }
    });
}

async function collectSplitterInputStrengthsForConnection(a, b) {
    const context = resolveSplitterInputStrengthContextForConnection(a, b);
    if (!context || Number(context?.port?.port_no) !== 0) {
        return { cancelled: false, strengths: null };
    }

    const strengths = await promptSplitterInputStrengthsForConnection(context);
    if (!strengths) {
        return { cancelled: true, strengths: null };
    }

    return { cancelled: false, strengths };
}

async function confirmConnection(a, b) {
    if (!a || !b || !a.type || !b.type) {
        return false;
    }
    const aLabel = formatEndpointLabel(a.type, a.id, a.label);
    const bLabel = formatEndpointLabel(b.type, b.id, b.label);
    return confirmAction(`Connect ${aLabel} to ${bLabel}?`, {
        title: "Connect ports",
        confirmText: "Connect",
        cancelText: "Cancel",
        tone: "info",
        eyebrow: "Connection",
    });
}

function promptConnectionDetails(aLabel, bLabel, defaults = {}) {
    return new Promise((resolve) => {
        const defaultColor = defaults.color || DEFAULT_CONN_COLOR;
        const defaultPower = Number.isFinite(defaults.power)
            ? Number(defaults.power)
            : parsePercentFromNote(defaults.note);
        const defaultLabel = stripPowerFromNote(defaults.note || "");
        const showPowerField = defaults.showPowerField !== false;
        openFormModal({
            eyebrow: "Connection",
            title: "Connect Ports",
            content: renderConnectionFormMarkup(aLabel, bLabel, {
                color: defaultColor,
                note: defaultLabel,
                power: defaultPower,
                showPowerField,
                colors: FIBER_COLORS,
            }),
            onClose: () => resolve({ confirmed: false }),
        });

        const optionsWrap = document.getElementById(
            "connection-color-options",
        );
        const errorEl = document.getElementById("connection-color-error");
        const noteInput = document.getElementById("connection-label");
        const powerInput = document.getElementById("connection-power");
        const saveBtn = document.getElementById("connection-save");
        const cancelBtn = document.getElementById("connection-cancel");
        let selectedColor = defaultColor;

        const setSelected = (value) => {
            selectedColor = value;
            const buttons = optionsWrap
                ? Array.from(optionsWrap.querySelectorAll(".action-option"))
                : [];
            buttons.forEach((btn) => {
                btn.classList.toggle(
                    "is-selected",
                    btn.dataset.color === value,
                );
            });
            if (errorEl) {
                errorEl.textContent = "";
                errorEl.classList.remove("is-visible");
            }
        };

        if (optionsWrap) {
            const buttons = optionsWrap.querySelectorAll(".action-option");
            buttons.forEach((btn) => {
                btn.onclick = () => setSelected(btn.dataset.color || "");
            });
        }

        const submit = () => {
            if (!selectedColor) {
                if (errorEl) {
                    errorEl.textContent = "Choose a color.";
                    errorEl.classList.add("is-visible");
                }
                return;
            }
            let power = null;
            const rawPower = powerInput?.value ?? "";
            if (String(rawPower).trim() !== "") {
                const parsedPower = Number(rawPower);
                if (
                    !Number.isFinite(parsedPower) ||
                    parsedPower < 0 ||
                    parsedPower > 100
                ) {
                    if (errorEl) {
                        errorEl.textContent =
                            "Fiber power must be between 0 and 100.";
                        errorEl.classList.add("is-visible");
                    }
                    return;
                }
                power = parsedPower;
            }
            const rawLabel = noteInput?.value ?? "";
            const note = buildConnectionNote(rawLabel, power);
            closeFormModal({ skipOnClose: true });
            resolve({ confirmed: true, color: selectedColor, note, power });
        };

        if (saveBtn) {
            saveBtn.onclick = () => submit();
        }
        if (cancelBtn) {
            cancelBtn.onclick = () => closeFormModal();
        }

        setSelected(selectedColor);
    });
}

function findConnectionForPort(type, id) {
    return (siteConnections || []).find(
        (conn) =>
            (conn.a_type === type && conn.a_id === id) ||
            (conn.b_type === type && conn.b_id === id),
    );
}

function getPortLabel(type, id) {
    const selector = `.odf-port[data-trace-type="${type}"][data-trace-id="${id}"]`;
    const node = document.querySelector(selector);
    if (!node) {
        return null;
    }
    return node.getAttribute("data-trace-label");
}

function getConnectionPeer(connection, type, id) {
    if (!connection) {
        return null;
    }
    if (connection.a_type === type && connection.a_id === id) {
        return { type: connection.b_type, id: connection.b_id };
    }
    if (connection.b_type === type && connection.b_id === id) {
        return { type: connection.a_type, id: connection.a_id };
    }
    return null;
}

async function disconnectPortConnection(portData, node) {
    if (!portData || !isConnectableType(portData.type)) {
        return;
    }
    const connection = findConnectionForPort(portData.type, portData.id);
    if (!connection) {
        await showAlert("No cable found for this port.", {
            title: "Nothing to disconnect",
            tone: "info",
            confirmText: "OK",
        });
        return;
    }

    const peer = getConnectionPeer(connection, portData.type, portData.id);
    const selfLabel = formatEndpointLabel(
        portData.type,
        portData.id,
        portData.label || getPortLabel(portData.type, portData.id),
    );
    const peerLabel = peer
        ? formatEndpointLabel(
              peer.type,
              peer.id,
              getPortLabel(peer.type, peer.id),
          )
        : "the other end";
    const noteText = connection.note ? ` Label: ${connection.note}.` : "";
    const message = peer
        ? `Disconnect cable between ${selfLabel} and ${peerLabel}?${noteText}`
        : `Disconnect ${selfLabel}?${noteText}`;
    const confirmed = await confirmDanger(message, {
        title: "Disconnect cable",
        confirmText: "Disconnect",
    });
    if (!confirmed) {
        return;
    }

    try {
        await deleteConnectionById(connection.id);
    } catch (err) {
        console.error(err);
        await showAlert("Failed to disconnect this cable.", {
            title: "Disconnect failed",
            tone: "danger",
        });
        return;
    }

    const nextConnections = siteConnections.filter(
        (item) => item.id !== connection.id,
    );
    if (currentSite) {
        currentSite.connections = nextConnections;
    }
    if (
        pendingConnection &&
        pendingConnection.type === portData.type &&
        pendingConnection.id === portData.id
    ) {
        clearPendingConnection();
    }
    setSiteConnections(nextConnections);
    if (node) {
        const wireContainer = getWireContainer(node);
        setPortWireFocus(wireContainer, null);
    }
}

async function returnClosureFiberToCable(portData, node) {
    if (
        !portData ||
        portData.type !== "FIBER" ||
        !Number.isFinite(portData.id) ||
        !Number.isFinite(portData.closureId)
    ) {
        return;
    }

    const detached = await detachFiberFromClosure(
        portData.closureId,
        portData.id,
    );
    if (!detached) {
        return;
    }

    if (
        pendingConnection &&
        pendingConnection.type === portData.type &&
        pendingConnection.id === portData.id
    ) {
        clearPendingConnection();
    }

    if (node) {
        const wireContainer = getWireContainer(node);
        setPortWireFocus(wireContainer, null);
    }

    await reloadCabinetAfterAssignment();
    await showAlert("Fiber returned to the cable route.", {
        title: "Fiber returned",
        tone: "info",
        confirmText: "OK",
    });
}

async function handleClosureFiberContextAction(portData, node) {
    if (
        !portData ||
        portData.type !== "FIBER" ||
        !Number.isFinite(portData.id) ||
        !Number.isFinite(portData.closureId)
    ) {
        return;
    }

    const fiberLabel = formatEndpointLabel(
        portData.type,
        portData.id,
        portData.label || getPortLabel(portData.type, portData.id),
    );
    const connected = isPortConnected(portData.type, portData.id);

    if (connected) {
        const choice = await openActionModal({
            title: "Fiber action",
            eyebrow: "Box fiber",
            message: `Choose what to do with ${fiberLabel}.`,
            confirmText: "Continue",
            cancelText: "Cancel",
            tone: "info",
            choices: [
                {
                    value: "disconnect",
                    label: "Disconnect only",
                    swatch: "#0ea5e9",
                },
                {
                    value: "return",
                    label: "Return to cable",
                    swatch: "#f59e0b",
                },
            ],
            value: "disconnect",
            requireChoice: true,
        });
        if (!choice?.confirmed) {
            return;
        }
        if (choice.value === "disconnect") {
            await disconnectPortConnection(portData, node);
            return;
        }

        const confirmedReturn = await confirmDanger(
            `Return ${fiberLabel} from this box? This disconnects local splice links.`,
            {
                title: "Return fiber",
                confirmText: "Return fiber",
            },
        );
        if (!confirmedReturn) {
            return;
        }
        await returnClosureFiberToCable(portData, node);
        return;
    }

    const confirmed = await confirmDanger(
        `Return ${fiberLabel} from this box back to the cable route?`,
        {
            title: "Return fiber",
            confirmText: "Return fiber",
        },
    );
    if (!confirmed) {
        return;
    }
    await returnClosureFiberToCable(portData, node);
}

function getPortData(node) {
    if (!node) {
        return null;
    }
    const type = node.getAttribute("data-trace-type");
    const idValue = node.getAttribute("data-trace-id");
    if (!type || !idValue) {
        return null;
    }
    const closureValue = node.getAttribute("data-closure-id");
    return {
        type,
        id: Number(idValue),
        label: node.getAttribute("data-trace-label"),
        closureId: closureValue ? Number(closureValue) : null,
    };
}

function getPortScope(node) {
    if (!node) {
        return "details";
    }
    return node.closest("#cabinet-modal") ? "cabinet" : "details";
}

function setDropTarget(target) {
    if (currentDropTarget && currentDropTarget !== target) {
        currentDropTarget.classList.remove("port-drop-target");
    }
    currentDropTarget = target;
    if (currentDropTarget) {
        currentDropTarget.classList.add("port-drop-target");
    }
    syncCabinetContextBarForDrag();
}

function syncCabinetContextBarForDrag() {
    const contentEl = document.getElementById("cabinet-content");
    if (!contentEl) {
        return;
    }
    if (!dragSource || !dragSource.type || !Number.isFinite(dragSource.id)) {
        updateConnectStatus();
        return;
    }

    const sourceLabel =
        dragSource.label || getPortLabel(dragSource.type, dragSource.id);
    const sourceText = formatEndpointLabel(
        dragSource.type,
        dragSource.id,
        sourceLabel,
    );

    let targetText = "Not selected";
    if (currentDropTarget) {
        const targetData = getPortData(currentDropTarget);
        if (
            targetData &&
            targetData.type &&
            Number.isFinite(Number(targetData.id))
        ) {
            targetText = formatEndpointLabel(
                targetData.type,
                targetData.id,
                targetData.label || getPortLabel(targetData.type, targetData.id),
            );
        }
    }

    updateCabinetContextBar(contentEl, {
        sourceText,
        targetText,
        actionText: currentDropTarget
            ? "Release to connect source and target."
            : "Drag source to a valid target port.",
    });
}

function clearDragState() {
    if (dragSource?.el) {
        dragSource.el.classList.remove("port-dragging");
    }
    dragSource = null;
    setDropTarget(null);
    document.body.classList.remove("port-drag-active");
}

function updateConnectStatus(message) {
    const statusNodes = [];
    const defaultStatusEl = document.getElementById("connect-status");
    if (defaultStatusEl) {
        statusNodes.push(defaultStatusEl);
    }
    document
        .querySelectorAll("[data-connect-status]")
        .forEach((node) => {
            if (!statusNodes.includes(node)) {
                statusNodes.push(node);
            }
        });
    if (!statusNodes.length) {
        return;
    }
    const setText = (text) => {
        statusNodes.forEach((node) => {
            node.textContent = text;
        });
    };

    if (message) {
        setText(message);
        const pendingLabel = pendingConnection
            ? formatEndpointLabel(
                  pendingConnection.type,
                  pendingConnection.id,
                  pendingConnection.label,
              )
            : "Not selected";
        updateCabinetContextBar(document.getElementById("cabinet-content"), {
            sourceText: pendingLabel,
            actionText: message,
        });
        return;
    }

    if (!pendingConnection) {
        setText("No port selected.");
        updateCabinetContextBar(document.getElementById("cabinet-content"), {
            actionText: "Choose source and target to connect.",
        });
        return;
    }

    const selectedLabel = formatEndpointLabel(
        pendingConnection.type,
        pendingConnection.id,
        pendingConnection.label,
    );
    setText(`Selected: ${selectedLabel}`);
    updateCabinetContextBar(document.getElementById("cabinet-content"), {
        sourceText: selectedLabel,
        actionText: "Select a target to complete the connection.",
    });
}

function clearPendingConnection() {
    pendingConnection = null;
    updateConnectStatus();
}

async function connectEndpoints(a, b, note, color, options = {}) {
    const requestOptions =
        options && typeof options === "object" ? { ...options } : {};
    const splitterOutputStrengths =
        requestOptions.splitterOutputStrengths &&
        typeof requestOptions.splitterOutputStrengths === "object"
            ? requestOptions.splitterOutputStrengths
            : null;
    delete requestOptions.splitterOutputStrengths;
    const created = await api(
        "/api/connections",
        "POST",
        {
            a: { type: a.type, id: a.id },
            b: { type: b.type, id: b.id },
            note: note || null,
            color: color || null,
            splitter_output_strengths: splitterOutputStrengths,
        },
        requestOptions,
    );
    invalidateTowerIncomingFibersCache();
    return created;
}

async function deleteConnectionById(connectionId, options = {}) {
    const id = Number(connectionId);
    if (!Number.isFinite(id) || id <= 0) {
        return;
    }
    const requestOptions =
        options && typeof options === "object" ? options : {};
    await api(`/api/connections/${id}`, "DELETE", null, requestOptions);
    invalidateTowerIncomingFibersCache();
}

async function handleConnectClick(type, id, label, closureId = null) {
    if (!isConnectableType(type)) {
        await showAlert("Please select a port or fiber endpoint.", {
            title: "Invalid selection",
            tone: "danger",
            confirmText: "OK",
        });
        return;
    }
    if (isOdfCableViewActive() && !isOdfCableEndpointAllowed(type)) {
        await showAlert("Only fiber to ODF port connections are allowed here.", {
            title: "Invalid selection",
            tone: "danger",
            confirmText: "OK",
        });
        return;
    }

    if (!canSelectEndpoint(type, id)) {
        updateConnectStatus("Port is already connected.");
        return;
    }

    if (!pendingConnection) {
        pendingConnection = { type, id, label, closureId };
        updateConnectStatus();
        return;
    }

    if (pendingConnection.type === type && pendingConnection.id === id) {
        clearPendingConnection();
        return;
    }

    const a = pendingConnection;
    const b = { type, id, label, closureId };
    if (isOdfCableViewActive() && !isOdfCablePairAllowed(a.type, b.type)) {
        await showAlert("Connect fibers only to ODF ports on this page.", {
            title: "Connection blocked",
            tone: "danger",
            confirmText: "OK",
        });
        clearPendingConnection();
        updateConnectStatus("Connection cancelled.");
        return;
    }
    const assignment = await ensureFiberAssignmentForConnection(a, b);
    if (!assignment.proceed) {
        clearPendingConnection();
        updateConnectStatus("Connection cancelled.");
        return;
    }
    const scopeError = getFiberConnectionScopeError(a, b);
    if (scopeError) {
        await showAlert(scopeError, {
            title: "Connection blocked",
            tone: "danger",
            confirmText: "OK",
        });
        clearPendingConnection();
        updateConnectStatus("Connection cancelled.");
        return;
    }
    if (!canAcceptConnection(a.type, a.id, b.type)) {
        await showAlert("This port already has a connection.", {
            title: "Port busy",
            tone: "danger",
            confirmText: "OK",
        });
        clearPendingConnection();
        updateConnectStatus("Connection cancelled.");
        return;
    }
    if (!canAcceptConnection(b.type, b.id, a.type)) {
        await showAlert("This port already has a connection.", {
            title: "Port busy",
            tone: "danger",
            confirmText: "OK",
        });
        clearPendingConnection();
        updateConnectStatus("Connection cancelled.");
        return;
    }
    if (!assignment.skipConfirm) {
        if (!(await confirmConnection(a, b))) {
            clearPendingConnection();
            updateConnectStatus("Connection cancelled.");
            return;
        }
    }
    const details = await promptConnectionDetails(
        formatEndpointLabel(a.type, a.id, a.label),
        formatEndpointLabel(b.type, b.id, b.label),
        {
            showPowerField: shouldShowConnectionPowerInput(a.type, b.type),
        },
    );
    if (!details?.confirmed || !details.color) {
        clearPendingConnection();
        updateConnectStatus("Connection cancelled.");
        return;
    }
    const color = details.color;
    const note = details.note || null;
    const splitterStrengthPlan = await collectSplitterInputStrengthsForConnection(
        a,
        b,
    );
    if (splitterStrengthPlan.cancelled) {
        clearPendingConnection();
        updateConnectStatus("Connection cancelled.");
        return;
    }
    try {
        const created = await connectEndpoints(a, b, note, color, {
            splitterOutputStrengths: splitterStrengthPlan.strengths,
        });
        clearPendingConnection();
        if (created?.id) {
            siteConnections.push({
                id: created.id,
                a_type: a.type,
                a_id: a.id,
                b_type: b.type,
                b_id: b.id,
                note: note,
                color: color,
            });
            updateConnectionIndex(siteConnections);
            updatePortDragState();
            schedulePortWireRender();
        }
        updateConnectStatus(
            `Connected ${formatEndpointLabel(a.type, a.id, a.label)} -> ${formatEndpointLabel(
                b.type,
                b.id,
                b.label,
            )}`,
        );
        runTrace(a.type, a.id);
        if (assignment.reload) {
            await reloadCabinetAfterAssignment();
        }
    } catch (err) {
        console.error(err);
    }
}

function handlePortDragStart(event, node, connectDrag) {
    const allowConnect = tool === "connect-ports" || connectDrag;
    if (!allowConnect) {
        return;
    }
    const data = getPortData(node);
    if (!data || !isConnectableType(data.type)) {
        return;
    }
    if (!Number.isFinite(data.id)) {
        return;
    }
    if (!canSelectEndpoint(data.type, data.id)) {
        updateConnectStatus("Port is already connected.");
        return;
    }
    clearPendingConnection();
    dragSource = { ...data, el: node, scope: getPortScope(node) };
    node.classList.add("port-dragging");
    document.body.classList.add("port-drag-active");
    syncCabinetContextBarForDrag();
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = "link";
        event.dataTransfer.setData(
            "text/plain",
            `${data.type}:${data.id}`,
        );
    }
}

function handlePortDragOver(event, node) {
    if (!dragSource || !dragSource.type) return;
    if (dragSource.scope !== getPortScope(node)) {
        return;
    }
    const target = getPortData(node);
    if (!target || !isConnectableType(target.type)) {
        return;
    }
    if (isOdfCableViewActive() && !isOdfCablePairAllowed(dragSource.type, target.type)) {
        return;
    }
    const scopeError = getFiberConnectionScopeError(dragSource, target);
    if (scopeError && !canAutoAssignFiber(dragSource, target)) {
        return;
    }
    if (!canAcceptConnection(target.type, target.id, dragSource.type)) {
        return;
    }
    if (dragSource.type === target.type && dragSource.id === target.id) {
        return;
    }
    if (event.dataTransfer) {
        event.dataTransfer.dropEffect = "link";
    }
    event.preventDefault();
    setDropTarget(node);
}

function handlePortDragLeave(node) {
    if (currentDropTarget === node) {
        setDropTarget(null);
    }
}

async function handlePortDrop(event, node) {
    if (!dragSource) return;
    if (dragSource.scope !== getPortScope(node)) {
        return;
    }
    const source = dragSource;
    if (!source || !source.type || !Number.isFinite(source.id)) {
        clearDragState();
        return;
    }
    const target = getPortData(node);
    if (!target || !isConnectableType(target.type)) {
        return;
    }
    if (isOdfCableViewActive() && !isOdfCablePairAllowed(source.type, target.type)) {
        updateConnectStatus("Only fiber to ODF port connections are allowed.");
        clearDragState();
        return;
    }
    const assignment = await ensureFiberAssignmentForConnection(source, target);
    if (!assignment.proceed) {
        updateConnectStatus("Connection cancelled.");
        clearDragState();
        return;
    }
    const scopeError = getFiberConnectionScopeError(source, target);
    if (scopeError) {
        await showAlert(scopeError, {
            title: "Connection blocked",
            tone: "danger",
            confirmText: "OK",
        });
        updateConnectStatus("Connection cancelled.");
        clearDragState();
        return;
    }
    if (
        !canAcceptConnection(source.type, source.id, target.type) ||
        !canAcceptConnection(target.type, target.id, source.type)
    ) {
        updateConnectStatus("Port is already connected.");
        clearDragState();
        return;
    }
    if (source.type === target.type && source.id === target.id) {
        clearDragState();
        return;
    }
    event.preventDefault();
    setDropTarget(null);
    if (!assignment.skipConfirm) {
        if (!(await confirmConnection(source, target))) {
            updateConnectStatus("Connection cancelled.");
            clearDragState();
            return;
        }
    }
    const details = await promptConnectionDetails(
        formatEndpointLabel(source.type, source.id, source.label),
        formatEndpointLabel(target.type, target.id, target.label),
        {
            showPowerField: shouldShowConnectionPowerInput(
                source.type,
                target.type,
            ),
        },
    );
    if (!details?.confirmed || !details.color) {
        updateConnectStatus("Connection cancelled.");
        clearDragState();
        return;
    }
    const color = details.color;
    const note = details.note || null;
    const splitterStrengthPlan = await collectSplitterInputStrengthsForConnection(
        source,
        target,
    );
    if (splitterStrengthPlan.cancelled) {
        updateConnectStatus("Connection cancelled.");
        clearDragState();
        return;
    }
    try {
        const created = await connectEndpoints(source, target, note, color, {
            splitterOutputStrengths: splitterStrengthPlan.strengths,
        });
        if (created?.id) {
            siteConnections.push({
                id: created.id,
                a_type: source.type,
                a_id: source.id,
                b_type: target.type,
                b_id: target.id,
                note: note,
                color: color,
            });
            updateConnectionIndex(siteConnections);
            updatePortDragState();
            schedulePortWireRender();
        }
        updateConnectStatus(
            `Connected ${formatEndpointLabel(
                source.type,
                source.id,
                source.label,
            )} -> ${formatEndpointLabel(
                target.type,
                target.id,
                target.label,
            )}`,
        );
        runTrace(source.type, source.id);
        if (assignment.reload) {
            await reloadCabinetAfterAssignment();
        }
    } catch (err) {
        console.error(err);
    } finally {
        clearDragState();
    }
}

function renderConnectForm() {
    renderForm(`
      <div class="small">Pick two ports to connect (click or drag).</div>
      <div class="chip" id="connect-status">No port selected.</div>
      <button class="btn btn-ghost" id="connect-clear">Clear selection</button>
    `);

    const clearBtn = document.getElementById("connect-clear");
    if (clearBtn) {
        clearBtn.onclick = () => clearPendingConnection();
    }

    updateConnectStatus();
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
    const startLabel = cableStart
        ? `${cableStart.kind}#${cableStart.id}`
        : "-";
    const endLabel = cableEnd ? `${cableEnd.kind}#${cableEnd.id}` : "-";
    const hint = cableEnd
        ? "Cable is ready. Finish details in the modal."
        : "Click route points, then select the end asset.";
    renderForm(`
    <h4>Draw Cable</h4>
    <div class="small">Start: ${startLabel}</div>
    <div class="small">End: ${endLabel}</div>
    <div class="small">${hint}</div>
  `);

    if (!cableStart || !cableEnd || cableRoute.length < 2) {
        return;
    }

    const buildSnappedRoute = () => {
        const route = cableRoute.map((point) => [...point]);
        const startCoords = getAssetCoordinates(cableStart?.kind, cableStart?.id);
        const endCoords = getAssetCoordinates(cableEnd?.kind, cableEnd?.id);
        if (startCoords && route.length) {
            route[0] = startCoords;
        }
        if (endCoords && route.length) {
            route[route.length - 1] = endCoords;
        }
        return route;
    };

    const isContinuation = !!pendingCableContinuation;
    if (isContinuation) {
        const continuation = pendingCableContinuation;
        openFormModal({
            type: "cable",
            eyebrow: "Continue Cable",
            title: "Continue Cable",
            content: renderContinueCableFormMarkup({
                cableName: continuation?.cableName,
                tubeCount: continuation?.tubeCount,
                fiberCount: continuation?.fiberCount,
                passThroughFiberCount:
                    continuation?.policy?.passThroughFiberCount,
                heldLocalFiberCount:
                    continuation?.policy?.heldLocalFiberCount,
                startLabel,
                endLabel,
                pointCount: cableRoute.length,
                dropFiberCount: continuation?.drop?.fiberIds?.length || 0,
                dropClosureLabel: continuation?.drop?.closureLabel || "",
            }),
            onClose: () => {
                if (tool === "cable") {
                    setTool("cable");
                }
            },
        });

        const saveBtn = document.getElementById("cable-continue-save");
        const cancelBtn = document.getElementById("cable-continue-cancel");

        if (cancelBtn) {
            cancelBtn.onclick = async () => {
                const confirmed = await confirmAction(
                    "Cancel cable continuation?",
                    {
                        title: "Cancel continuation",
                        confirmText: "Cancel",
                        cancelText: "Keep routing",
                        tone: "danger",
                    },
                );
                if (!confirmed) {
                    return;
                }
                pendingCableContinuation = null;
                pendingCableTransition = null;
                closeFormModal({ skipOnClose: true });
                setTool(null);
            };
        }

        if (saveBtn) {
            saveBtn.onclick = async () => {
                if (!continuation?.cableId) {
                    await showAlert("Selected cable is missing. Start again.", {
                        title: "Continue cable",
                        tone: "danger",
                        confirmText: "OK",
                    });
                    return;
                }

                await api(
                    `/api/cables/${continuation.cableId}/continue`,
                    "POST",
                    {
                        from: {
                            type: cableStart.kind.toUpperCase(),
                            id: cableStart.id,
                        },
                        to: {
                            type: cableEnd.kind.toUpperCase(),
                            id: cableEnd.id,
                        },
                        route: buildSnappedRoute(),
                        drop: continuation.drop
                            ? {
                                  closure_id: continuation.drop.closureId,
                                  fiber_ids: continuation.drop.fiberIds,
                              }
                            : null,
                    },
                );

                map.getSource("tmp-route").setData({
                    type: "FeatureCollection",
                    features: [],
                });
                await loadFeatures();
                await ensureLayers();
                await refreshIncomingFibersIfTowerOpen(
                    cableEnd,
                    continuation.cableId,
                );
                pendingCableContinuation = null;
                pendingCableTransition = null;
                closeFormModal({ skipOnClose: true });
                setTool(null);
            };
        }
        return;
    }

    const isTransition = !!pendingCableTransition;
    const transition = pendingCableTransition;
    const isJob = !!pendingCableJob;
    const allowCreationMode = !isTransition && !isJob;
    const sourceCablesForPeel = allowCreationMode
        ? getAttachedCablesForAsset(cableStart?.kind, cableStart?.id)
        : [];
    const defaultCreationMode = "segment";
    const cableNameDefault = isJob
        ? pendingCableJob.name
        : getNextCableName(getExistingCableNames());
    const transitionSourceCount = Number(
        transition?.splice?.sourceFiberIds?.length || 0,
    );
    const transitionSummary = isTransition
        ? `Transition source: ${
              transition?.sourceCableName || "selected cable"
          }. Splice ${transitionSourceCount} core(s) in ${
              transition?.splice?.closureLabel || "selected box"
          } after creating the new segment.`
        : "";

    openFormModal({
        type: "cable",
        eyebrow: isTransition ? "Cable Transition" : "Create Cable",
        title: isTransition ? "Transition To New Cable" : "New Cable",
        content: renderCableFormMarkup(
            cableNameDefault,
            startLabel,
            endLabel,
            cableRoute.length,
            {
                summary: transitionSummary,
                allowCreationMode,
                creationMode: defaultCreationMode,
                sourceCables: sourceCablesForPeel,
            },
        ),
        onClose: () => {
            if (tool === "cable") {
                setTool("cable");
            }
        },
    });

    const saveBtn = document.getElementById("cable-save");
    const cancelBtn = document.getElementById("cable-cancel");
    const nameInput = document.getElementById("cable-name");
    const createModeSelect = document.getElementById("cable-create-mode");
    const sourceCableWrap = document.getElementById("cable-source-cable-wrap");
    const sourceCableSelect = document.getElementById("cable-source-cable");
    const tubesInput = document.getElementById("cable-tubes");
    const coresInput = document.getElementById("cable-cores");
    const customToggle = document.getElementById("cable-custom-tubes");
    const tubeList = document.getElementById("cable-tube-list");
    const totalEl = document.getElementById("cable-fiber-total");
    const getSelectedSourceCable = () => {
        const selectedId = Number(sourceCableSelect?.value || "");
        return (
            sourceCablesForPeel.find(
                (cable) => Number(cable.id) === selectedId,
            ) || null
        );
    };
    const applyCableCreationMode = () => {
        if (!createModeSelect || !nameInput) {
            return;
        }
        const mode =
            String(createModeSelect.value || "segment")
                .trim()
                .toLowerCase() === "peeled"
                ? "peeled"
                : "segment";
        if (sourceCableWrap) {
            sourceCableWrap.style.display = mode === "peeled" ? "" : "none";
        }
        if (mode === "peeled") {
            const sourceCable = getSelectedSourceCable();
            const sourceName = sourceCable?.name || "";
            nameInput.value = sourceName;
            nameInput.readOnly = true;
        } else {
            nameInput.readOnly = false;
            if (!nameInput.value.trim() || nameInput.dataset.cableMode === "peeled") {
                nameInput.value = getNextCableName(getExistingCableNames());
            }
        }
        nameInput.dataset.cableMode = mode;
    };
    if (createModeSelect && !sourceCablesForPeel.length) {
        const peeledOption = createModeSelect.querySelector(
            'option[value="peeled"]',
        );
        if (peeledOption) {
            peeledOption.disabled = true;
        }
        if (
            String(createModeSelect.value || "")
                .trim()
                .toLowerCase() === "peeled"
        ) {
            createModeSelect.value = "segment";
        }
    }
    initCustomList({
        toggleId: "cable-custom-tubes",
        wrapId: "cable-tubes-custom",
        listId: "cable-tube-list",
        addBtnId: "cable-tube-add",
        countInputId: "cable-tubes",
        portsInputId: "cable-cores",
        defaultPorts: 12,
        numberLabel: "Tube number",
        portsLabel: "Cores",
        numberPlaceholder: "Tube #",
        portsPlaceholder: "Cores",
        minNumber: 1,
        maxNumber: 144,
        minPorts: 1,
        maxPorts: 1728,
    });

    if (isJob && pendingCableJob?.customTubes) {
        if (customToggle) {
            customToggle.checked = true;
            customToggle.disabled = true;
            customToggle.dispatchEvent(new Event("change"));
        }
        if (tubesInput) {
            tubesInput.disabled = true;
        }
        if (coresInput) {
            coresInput.disabled = true;
        }
        if (tubeList) {
            tubeList.innerHTML = "";
            pendingCableJob.customTubes.forEach((tube) => {
                createCustomListRow(tubeList, {
                    number: tube.tube_no,
                    ports: tube.cores,
                    minNumber: 1,
                    maxNumber: 144,
                    minPorts: 1,
                    maxPorts: 1728,
                    numberLabel: "Tube number",
                    portsLabel: "Cores",
                    numberPlaceholder: "Tube #",
                    portsPlaceholder: "Cores",
                });
            });
            const rowInputs = tubeList.querySelectorAll("input");
            rowInputs.forEach((input) => {
                input.disabled = true;
            });
            const removeBtns = tubeList.querySelectorAll(".btn-danger");
            removeBtns.forEach((btn) => {
                btn.disabled = true;
            });
        }
    }
    if (isTransition && !isJob) {
        const defaultDestTubeCount = parsePositiveInt(
            transition?.splice?.destSpec?.tubeCount,
        );
        const defaultDestCoreCount = parsePositiveInt(
            transition?.splice?.destSpec?.coresPerTube,
        );
        if (defaultDestTubeCount && tubesInput) {
            tubesInput.value = String(defaultDestTubeCount);
        }
        if (defaultDestCoreCount && coresInput) {
            coresInput.value = String(defaultDestCoreCount);
        }
    }
    if (createModeSelect) {
        createModeSelect.onchange = () => applyCableCreationMode();
    }
    if (sourceCableSelect) {
        sourceCableSelect.onchange = () => applyCableCreationMode();
    }
    applyCableCreationMode();

    const readCustomTotals = () => {
        if (!tubeList) {
            return { tubeCount: 0, fiberCount: 0 };
        }
        const rows = Array.from(tubeList.querySelectorAll(".form-list__row"));
        let total = 0;
        rows.forEach((row) => {
            const portsInput = row.querySelector(".form-list__ports");
            const ports = Number.parseInt(portsInput?.value ?? "", 10);
            if (Number.isFinite(ports) && ports > 0) {
                total += ports;
            }
        });
        return { tubeCount: rows.length, fiberCount: total };
    };

    const updateTotal = () => {
        if (customToggle?.checked) {
            const { tubeCount, fiberCount } = readCustomTotals();
            if (totalEl) {
                totalEl.textContent = tubeCount
                    ? `Total fibers: ${fiberCount}`
                    : "Total fibers: -";
            }
            return;
        }

        const tubeCount = parseInt(tubesInput?.value ?? "", 10);
        const coresPerTube = parseInt(coresInput?.value ?? "", 10);
        if (
            Number.isFinite(tubeCount) &&
            tubeCount > 0 &&
            Number.isFinite(coresPerTube) &&
            coresPerTube > 0
        ) {
            const total = tubeCount * coresPerTube;
            if (totalEl) {
                totalEl.textContent = `Total fibers: ${total}`;
            }
        } else if (totalEl) {
            totalEl.textContent = "Total fibers: -";
        }
    };
    if (tubesInput) {
        tubesInput.oninput = () => updateTotal();
    }
    if (coresInput) {
        coresInput.oninput = () => updateTotal();
    }
    if (customToggle) {
        customToggle.onchange = () => updateTotal();
    }
    if (tubeList) {
        tubeList.addEventListener("input", updateTotal);
        tubeList.addEventListener("click", (event) => {
            if (event.target?.closest(".btn-danger")) {
                window.requestAnimationFrame(updateTotal);
            }
        });
    }
    updateTotal();
    let cableSaveInFlight = false;

    if (cancelBtn) {
        cancelBtn.onclick = async () => {
            if (cableSaveInFlight) {
                return;
            }
            if (isJob) {
                const routingLabel = splitterRouteState
                    ? "output routing"
                    : "distribution routing";
                const confirmed = await confirmAction(
                    `Cancel ${routingLabel}?`,
                    {
                        title: "Cancel routing",
                        confirmText: "Cancel routing",
                        cancelText: "Keep routing",
                        tone: "danger",
                    },
                );
                if (!confirmed) {
                    return;
                }
                pendingCableJob = null;
                cableJobQueue = [];
                distributionState = null;
                splitterRouteState = null;
                setTool(null);
            }
            closeFormModal();
        };
    }

    if (saveBtn) {
        saveBtn.onclick = async () => {
            if (cableSaveInFlight) {
                return;
            }
            cableSaveInFlight = true;
            const saveLabel = saveBtn.textContent || "Save Cable";
            const cancelLabel = cancelBtn?.textContent || "Cancel";
            saveBtn.disabled = true;
            saveBtn.textContent = isTransition
                ? "Saving Transition..."
                : "Saving...";
            if (cancelBtn) {
                cancelBtn.disabled = true;
                cancelBtn.textContent = "Please wait...";
            }

            try {
            const useCustom = isJob ? true : !!customToggle?.checked;
            let tubeCount = 0;
            let fiberCount = 0;
            let tubePayload = null;

            if (useCustom) {
                if (isJob && pendingCableJob?.customTubes) {
                    tubePayload = pendingCableJob.customTubes.map((tube) => ({
                        tube_no: tube.tube_no,
                        cores: tube.cores,
                    }));
                    tubeCount = tubePayload.length;
                    fiberCount = tubePayload.reduce(
                        (sum, tube) => sum + tube.cores,
                        0,
                    );
                } else {
                const entries = await collectCustomListEntries(tubeList, {
                    label: "Tube",
                    numberLabel: "Tube number",
                    portsLabel: "Cores",
                    minNumber: 1,
                    maxNumber: 144,
                    minPorts: 1,
                    maxPorts: 1728,
                });
                if (!entries) {
                    return;
                }
                tubeCount = entries.length;
                fiberCount = entries.reduce((sum, entry) => sum + entry.ports, 0);
                tubePayload = entries.map((entry) => ({
                    tube_no: entry.number,
                    cores: entry.ports,
                }));
                }
            } else {
                const parsedTubes = parseInt(tubesInput?.value ?? "", 10);
                const coresPerTube = parseInt(coresInput?.value ?? "", 10);
                tubeCount = parsedTubes;
                fiberCount = parsedTubes * coresPerTube;
                if (
                    !Number.isFinite(parsedTubes) ||
                    parsedTubes < 1 ||
                    !Number.isFinite(coresPerTube) ||
                    coresPerTube < 1
                ) {
                    await showAlert(
                        "Tube count and cores per tube must be greater than 0.",
                        {
                            title: "Invalid cable data",
                            tone: "danger",
                            confirmText: "OK",
                        },
                    );
                    return;
                }
            }

            if (tubeCount > 144) {
                await showAlert("Tube count must be 144 or less.", {
                    title: "Invalid cable data",
                    tone: "danger",
                    confirmText: "OK",
                });
                return;
            }
            if (!Number.isFinite(fiberCount) || fiberCount < 1) {
                await showAlert("Total fibers must be greater than 0.", {
                    title: "Invalid cable data",
                    tone: "danger",
                    confirmText: "OK",
                });
                return;
            }
            if (fiberCount > 1728) {
                await showAlert("Total fibers must be 1728 or less.", {
                    title: "Invalid cable data",
                    tone: "danger",
                    confirmText: "OK",
                });
                return;
            }
            if (isTransition) {
                const spliceCount = Number(
                    transition?.splice?.sourceFiberIds?.length || 0,
                );
                if (!Number.isFinite(spliceCount) || spliceCount < 1) {
                    await showAlert(
                        "Select source cores for transition splicing first.",
                        {
                            title: "Missing transition cores",
                            tone: "danger",
                            confirmText: "OK",
                        },
                    );
                    return;
                }
                if (fiberCount < spliceCount) {
                    await showAlert(
                        `New segment has ${fiberCount} core(s), but transition needs ${spliceCount}. Increase cable capacity or reduce selected source cores.`,
                        {
                            title: "Insufficient cable capacity",
                            tone: "danger",
                            confirmText: "OK",
                        },
                    );
                    return;
                }
            }

            const creationMode =
                String(createModeSelect?.value || "segment")
                    .trim()
                    .toLowerCase() === "peeled"
                    ? "peeled"
                    : "segment";
            const selectedSourceCable =
                creationMode === "peeled" ? getSelectedSourceCable() : null;
            if (creationMode === "peeled" && !selectedSourceCable) {
                await showAlert(
                    "Select the existing cable to keep its same name.",
                    {
                        title: "Source cable required",
                        tone: "danger",
                        confirmText: "OK",
                    },
                );
                return;
            }
            const nameValue = nameInput?.value?.trim();
            const segmentDefaultName = getNextCableName(getExistingCableNames());
            const name =
                creationMode === "peeled"
                    ? String(selectedSourceCable?.name || "").trim()
                    : nameValue || segmentDefaultName;
            if (!name) {
                await showAlert("Cable name is required.", {
                    title: "Invalid cable data",
                    tone: "danger",
                    confirmText: "OK",
                });
                return;
            }

            const created = await api("/api/cables", "POST", {
                name,
                creation_mode: creationMode,
                source_cable_id:
                    creationMode === "peeled"
                        ? Number(selectedSourceCable?.id || 0)
                        : undefined,
                fiber_count: fiberCount,
                tube_count: tubeCount,
                tubes: tubePayload || undefined,
                a: { type: cableStart.kind.toUpperCase(), id: cableStart.id },
                b: { type: cableEnd.kind.toUpperCase(), id: cableEnd.id },
                route: buildSnappedRoute(),
            });
            let transitionResult = null;
            if (isTransition && created?.id) {
                transitionResult = await applyCableTransitionAfterCreate(
                    created.id,
                    transition,
                    name,
                );
            }

            map.getSource("tmp-route").setData({
                type: "FeatureCollection",
                features: [],
            });
            await loadFeatures();
            await ensureLayers();
            await refreshIncomingFibersIfTowerOpen(cableEnd, created?.id);
            pendingCableTransition = null;
            closeFormModal({ skipOnClose: true });
            if (isJob && pendingCableJob && created?.id) {
                pendingCableJob.onCreated(created.id);
                pendingCableJob = null;
                startNextCableJob();
            } else {
                setTool(null);
            }
            if (isTransition && transitionResult) {
                const warnings = [];
                if (transitionResult.unpairedCount > 0) {
                    warnings.push(
                        `${transitionResult.unpairedCount} source core(s) were not paired (capacity or mapping limit).`,
                    );
                }
                if (transitionResult.sourceBusyCount > 0) {
                    warnings.push(
                        `${transitionResult.sourceBusyCount} source core(s) were busy and skipped.`,
                    );
                }
                if (transitionResult.destBusyCount > 0) {
                    warnings.push(
                        `${transitionResult.destBusyCount} destination core(s) were busy and skipped.`,
                    );
                }
                if (transitionResult.spliceFailedCount > 0) {
                    warnings.push(
                        `${transitionResult.spliceFailedCount} splice connection(s) failed and may need manual connection.`,
                    );
                }
                const summary = [
                    `Spliced ${transitionResult.spliceConnectedCount} core(s).`,
                    transitionResult.dropAssignedCount > 0
                        ? `Dropped ${transitionResult.dropAssignedCount} core(s).`
                        : null,
                    warnings.length ? warnings.join(" ") : null,
                ]
                    .filter(Boolean)
                    .join(" ");
                await showAlert(summary || "Transition completed.", {
                    title: warnings.length
                        ? "Transition partially completed"
                        : "Transition completed",
                    tone: "info",
                    confirmText: "OK",
                });
            }
            } catch (err) {
                console.error(err);
            } finally {
                cableSaveInFlight = false;
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = saveLabel;
                }
                if (cancelBtn) {
                    cancelBtn.disabled = false;
                    cancelBtn.textContent = cancelLabel;
                }
            }
        };
    }
}

function getAssetFeature(kind, id) {
    const key = ASSET_LAYER_KEYS[kind];
    const collection = key ? mapFeatureData?.[key] : null;
    const features = collection?.features || [];
    return (
        features.find((feature) => Number(feature?.properties?.id) === id) ||
        null
    );
}

function getAssetCoordinates(kind, id) {
    const feature = getAssetFeature(kind, id);
    const coords = feature?.geometry?.coordinates;
    return Array.isArray(coords) ? coords : null;
}

function getAssetCoordinatesByType(type, id) {
    if (!type) {
        return null;
    }
    return getAssetCoordinates(String(type).toLowerCase(), id);
}

function getFirstCreatedSiteCoordinates() {
    const features = mapFeatureData?.sites?.features || [];
    if (!Array.isArray(features) || !features.length) {
        return null;
    }
    const ordered = features
        .slice()
        .filter((feature) => Number.isFinite(Number(feature?.properties?.id)))
        .sort(
            (a, b) =>
                Number(a?.properties?.id ?? 0) - Number(b?.properties?.id ?? 0),
        );
    const first = ordered.find((feature) =>
        Array.isArray(feature?.geometry?.coordinates),
    );
    return first?.geometry?.coordinates || null;
}

function focusMapOnFirstCreatedSite() {
    const coords = getFirstCreatedSiteCoordinates();
    if (!coords || !map) {
        return;
    }
    map.easeTo({
        center: coords,
        zoom: 15,
        duration: 650,
    });
}

function snapCableEndpointsToAssets() {
    const cables = mapFeatureData?.cables?.features;
    if (!Array.isArray(cables) || !cables.length) {
        return;
    }
    cables.forEach((feature) => {
        const geometry = feature?.geometry;
        const props = feature?.properties || {};
        if (!geometry || !props) {
            return;
        }
        const start = getAssetCoordinatesByType(props.a_type, Number(props.a_id));
        const end = getAssetCoordinatesByType(props.b_type, Number(props.b_id));
        if (!start && !end) {
            return;
        }
        if (geometry.type === "LineString" && Array.isArray(geometry.coordinates)) {
            if (start) {
                geometry.coordinates[0] = start;
            }
            if (end) {
                geometry.coordinates[geometry.coordinates.length - 1] = end;
            }
            return;
        }
        if (geometry.type === "MultiLineString" && Array.isArray(geometry.coordinates)) {
            if (start && geometry.coordinates[0]) {
                geometry.coordinates[0][0] = start;
            }
            if (end && geometry.coordinates.length) {
                const lastLine = geometry.coordinates[geometry.coordinates.length - 1];
                if (Array.isArray(lastLine) && lastLine.length) {
                    lastLine[lastLine.length - 1] = end;
                }
            }
        }
    });
}

function updateAssetCoordinates(kind, id, coords) {
    const key = ASSET_LAYER_KEYS[kind];
    const collection = key ? mapFeatureData?.[key] : null;
    if (!collection || !Array.isArray(collection.features)) {
        return;
    }
    const feature = collection.features.find(
        (item) => Number(item?.properties?.id) === id,
    );
    if (!feature || !feature.geometry) {
        return;
    }
    feature.geometry.coordinates = coords;
    const source = map.getSource(`src-${key}`);
    if (source) {
        source.setData(collection);
    }
}

const LOCAL_SEARCH_LIMIT = 10;
const LOCAL_SEARCH_TYPES = [
    { key: "sites", kind: "site", label: "Site" },
    { key: "towers", kind: "tower", label: "Tower" },
    { key: "manholes", kind: "manhole", label: "Manhole" },
    { key: "buildings", kind: "building", label: "Building" },
];

function normalizeGeometry(geometry) {
    if (!geometry) {
        return null;
    }
    if (typeof geometry === "string") {
        try {
            return JSON.parse(geometry);
        } catch (err) {
            return null;
        }
    }
    if (typeof geometry === "object") {
        return geometry;
    }
    return null;
}

function getGeometryCenter(geometry) {
    const geo = normalizeGeometry(geometry);
    if (!geo || !geo.type || !geo.coordinates) {
        return null;
    }
    const coords = geo.coordinates;
    if (geo.type === "Point" && Array.isArray(coords)) {
        return coords;
    }
    if (geo.type === "LineString" && Array.isArray(coords) && coords.length) {
        return coords[Math.floor(coords.length / 2)];
    }
    if (
        geo.type === "Polygon" &&
        Array.isArray(coords) &&
        coords[0] &&
        coords[0].length
    ) {
        return coords[0][0];
    }
    if (
        geo.type === "MultiLineString" &&
        Array.isArray(coords) &&
        coords[0] &&
        coords[0].length
    ) {
        return coords[0][0];
    }
    if (
        geo.type === "MultiPolygon" &&
        Array.isArray(coords) &&
        coords[0] &&
        coords[0][0] &&
        coords[0][0].length
    ) {
        return coords[0][0][0];
    }
    return null;
}

function titleize(value) {
    if (!value) return "";
    const text = String(value);
    return text.charAt(0).toUpperCase() + text.slice(1).toLowerCase();
}

async function ensureClosureSearchIndex() {
    if (Array.isArray(closureSearchIndex)) {
        return closureSearchIndex;
    }
    if (closureSearchPromise) {
        return closureSearchPromise;
    }
    closureSearchPromise = api("/api/closures", "GET", null, { silent: true })
        .then((data) => {
            closureSearchIndex = Array.isArray(data) ? data : [];
            return closureSearchIndex;
        })
        .catch((err) => {
            console.error(err);
            closureSearchIndex = [];
            return closureSearchIndex;
        })
        .finally(() => {
            closureSearchPromise = null;
        });
    return closureSearchPromise;
}

function buildAssetSearchResults(term) {
    const results = [];
    if (!mapFeatureData || !term) {
        return results;
    }
    const query = term.toLowerCase();
    LOCAL_SEARCH_TYPES.forEach((group) => {
        const features = mapFeatureData?.[group.key]?.features || [];
        features.forEach((feature) => {
            const props = feature?.properties || {};
            const id = Number(props.id);
            const name = props.name || `${group.label} ${id}`;
            const extra = [props.type, props.description].filter(Boolean).join(" ");
            const haystack = `${name} ${id} ${extra}`.toLowerCase();
            if (!haystack.includes(query)) {
                return;
            }
            const coords = getGeometryCenter(feature?.geometry);
            if (!coords || coords.length < 2) {
                return;
            }
            results.push({
                source: "asset",
                assetKind: group.kind,
                assetId: id,
                display_name: name,
                type: group.label,
                lon: coords[0],
                lat: coords[1],
            });
        });
    });
    return results;
}

async function getLocalSearchResults(query) {
    const term = query?.trim();
    if (!term) {
        return [];
    }
    if (term.length < 2 && !/^\d+$/.test(term)) {
        return [];
    }
    const results = buildAssetSearchResults(term);
    const usernameResults = await searchCustomerUsernameResults(term);
    if (usernameResults.length) {
        results.push(...usernameResults);
    }
    const closures = await ensureClosureSearchIndex();
    if (Array.isArray(closures)) {
        closures.forEach((closure) => {
            const id = Number(closure?.id);
            if (!id) {
                return;
            }
            const name = formatClosureLabel(closure);
            const parentType = closure.parent_type
                ? String(closure.parent_type).toLowerCase()
                : "";
            const parentName = closure.parent_name || "";
            const haystack = `${name} ${id} ${parentName} ${parentType}`.toLowerCase();
            if (!haystack.includes(term.toLowerCase())) {
                return;
            }
            const coords = getGeometryCenter(closure.geo);
            if (!coords || coords.length < 2) {
                return;
            }
            const parentLabel = parentType ? titleize(parentType) : "Asset";
            const detail = parentName
                ? `${parentLabel}: ${parentName}`
                : parentLabel;
            results.push({
                source: "closure",
                closureId: id,
                parentType,
                parentId: Number(closure.parent_id) || null,
                display_name: name,
                type: `Box - ${detail}`,
                lon: coords[0],
                lat: coords[1],
            });
        });
    }
    return results.slice(0, LOCAL_SEARCH_LIMIT);
}

async function searchCustomerUsernameResults(term) {
    try {
        const response = await api(
            `/api/search/customer-usernames?query=${encodeURIComponent(
                term,
            )}&limit=${LOCAL_SEARCH_LIMIT}`,
            "GET",
            null,
            { silent: true },
        );

        const rows = Array.isArray(response?.results) ? response.results : [];
        return rows
            .map((row) => {
                const buildingId = Number(row?.building_id);
                if (!Number.isFinite(buildingId) || buildingId <= 0) {
                    return null;
                }

                const coords = getAssetCoordinates("building", buildingId);
                if (!coords || coords.length < 2) {
                    return null;
                }

                const username = String(row?.customer_username || "").trim();
                if (!username) {
                    return null;
                }

                const buildingName =
                    row?.building_name || `Building ${buildingId}`;
                return {
                    source: "customer_username",
                    assetKind: "building",
                    assetId: buildingId,
                    display_name: `${username} (${buildingName})`,
                    type: "Customer Username",
                    lon: coords[0],
                    lat: coords[1],
                    customerUsername: username,
                    closureId: Number(row?.closure_id) || null,
                };
            })
            .filter(Boolean);
    } catch (err) {
        console.error(err);
        return [];
    }
}

async function handleSearchResult(result) {
    if (!result || !result.source) {
        return;
    }
    if (result.source === "asset") {
        if (activeSidebarTool !== "info") {
            setActiveSidebarTool("info");
        }
        if (result.assetKind === "site") {
            await loadSiteDetails(result.assetId);
        } else if (result.assetKind === "tower") {
            await loadTowerDetails(result.assetId);
        } else if (result.assetKind === "manhole") {
            await loadManholeDetails(result.assetId);
        } else if (result.assetKind === "building") {
            await loadBuildingDetails(result.assetId);
        }
        return;
    }
    if (result.source === "customer_username") {
        if (activeSidebarTool !== "info") {
            setActiveSidebarTool("info");
        }
        if (Number.isFinite(Number(result.assetId)) && Number(result.assetId) > 0) {
            await loadBuildingDetails(Number(result.assetId));
        }
        return;
    }
    if (result.source === "closure") {
        const parentType = result.parentType;
        const parentId = result.parentId;
        if (!parentType || !parentId) {
            return;
        }
        if (parentType === "tower") {
            await loadTowerCabinet(parentId);
        } else if (parentType === "manhole") {
            await loadManholeCabinet(parentId);
        } else if (parentType === "building") {
            await loadBuildingCabinet(parentId);
        }
        window.requestAnimationFrame(() => {
            scrollCabinetToClosure(result.closureId);
        });
    }
}

function formatAssetLabel(kind, id) {
    const feature = getAssetFeature(kind, id);
    const name = feature?.properties?.name;
    const title = kind ? kind.charAt(0).toUpperCase() + kind.slice(1) : "Asset";
    return name ? `${title}: ${name}` : `${title} #${id}`;
}

function getContinuableCablesForAsset(asset, type) {
    if (!asset || !type) {
        return [];
    }
    const assetId = Number(asset.id);
    if (!Number.isFinite(assetId)) {
        return [];
    }
    const targetType = String(type).toUpperCase();
    const cables = Array.isArray(asset.cables) ? asset.cables : [];
    return cables
        .filter((cable) => {
            const bType = String(cable?.b_type || "").toUpperCase();
            const bId = Number(cable?.b_id);
            return bType === targetType && bId === assetId;
        })
        .sort((a, b) => {
            const aName = String(a?.name || "").trim();
            const bName = String(b?.name || "").trim();
            if (aName && bName) {
                return aName.localeCompare(bName);
            }
            return Number(a?.id || 0) - Number(b?.id || 0);
        });
}

function formatContinuationHoldReason(context) {
    const closureName = String(context?.closureName || "").trim();
    const closureType = String(context?.closureType || "").trim();
    const closureLabel = closureName
        ? closureType
            ? `${closureName} (${closureType})`
            : closureName
        : "this asset";
    const splitterRatio = String(context?.splitterRatio || "").trim();
    const splitterLabel = splitterRatio
        ? `Splitter ${splitterRatio}`
        : "local splitter";
    const inputLabel = String(context?.inputLabel || "IN").trim();
    return `Feeds ${splitterLabel} ${inputLabel} in ${closureLabel}`;
}

function buildHeldLocalContinuationMarkup(fibers = []) {
    if (!fibers?.length) {
        return '<div class="small continue-policy__empty">No held-local cores in this asset.</div>';
    }
    const grouped = groupFibersByCableTube(fibers);
    return grouped
        .map((group, index) => {
            const tubeData = getTubeTokenData(group.tubeNo);
            const items = group.fibers
                .map((fiber) => {
                    const reason = fiber?.hold_reason || "Held in this asset";
                    return `
                      <div class="continue-core-picker__item continue-core-picker__item--locked">
                        <span class="continue-core-picker__item-token">${renderCoreToken(fiber)}</span>
                        <span class="chip">Held local</span>
                        <span class="continue-policy__reason">${escapeHtml(reason)}</span>
                      </div>
                    `;
                })
                .join("");
            return `
              <details class="continue-core-picker__tube"${index === 0 ? " open" : ""}>
                <summary class="continue-core-picker__tube-summary">
                  <span class="continue-core-picker__tube-title">${renderTubeToken(group.tubeNo)}</span>
                  <span class="continue-core-picker__tube-meta">${group.fibers.length} held</span>
                  <span class="chip">${escapeHtml(tubeData.colorLabel)}</span>
                </summary>
                <div class="continue-core-picker__tube-list">
                  ${items}
                </div>
              </details>
            `;
        })
        .join("");
}

function renderContinuationPolicySummaryMarkup(
    report,
    selectedDropCount = 0,
    mode = "same",
) {
    const safeReport = report || {};
    const eligibleCount = Number(safeReport?.eligibleFibers?.length || 0);
    const heldLocalCount = Number(safeReport?.heldLocalFibers?.length || 0);
    const dropCount = Number.isFinite(Number(selectedDropCount))
        ? Math.max(0, Number(selectedDropCount))
        : 0;
    const passThroughCount = Math.max(0, eligibleCount - dropCount);
    const normalizedMode = String(mode || "same").trim().toLowerCase();
    const activeLabel =
        normalizedMode === "transition"
            ? "Transition-ready source"
            : "Continue downstream";
    return `
      <span class="chip">${escapeHtml(activeLabel)} ${passThroughCount}</span>
      <span class="chip">Held local ${heldLocalCount}</span>
      <span class="chip">Pre-drop ${dropCount}</span>
    `;
}

function buildContinuationFiberPolicyReport(cable, closures) {
    if (!cable) {
        return { eligibleFibers: [], heldLocalFibers: [] };
    }
    const fullCableFibers = Array.isArray(cable?.fibers) ? cable.fibers : [];
    const stableLocalMap = buildFiberLocalNumberMapFromCables([
        { fibers: fullCableFibers },
    ]);
    const splitterInputFiberMap = buildLocalSplitterInputFiberMap(
        closures || [],
        siteConnections || [],
    );
    const report = classifyContinuationFibers(cable, {
        assignedFiberIds: getAssignedFiberIds(closures || []),
        splitterInputFiberMap,
        stableLocalMap,
        cableName: cable.name || formatCableFallbackName(cable.id),
    });
    report.eligibleFibers = ensureLocalFiberNumbers(report.eligibleFibers || []);
    report.heldLocalFibers = ensureLocalFiberNumbers(
        (report.heldLocalFibers || []).map((fiber) => ({
            ...fiber,
            hold_reason: formatContinuationHoldReason(fiber?.hold_context),
        })),
    );
    return report;
}

function getAvailableDropFibersForContinuation(cable, closures) {
    return buildContinuationFiberPolicyReport(cable, closures).eligibleFibers;
}

function buildContinueFiberPickerMarkup(fibers, selectedFiberIds = [], options = {}) {
    const prefix = String(options.prefix || "continue").trim() || "continue";
    const emptyMessage = options.emptyMessage || "No free cores available.";
    if (!fibers?.length) {
        return `<div class="small">${escapeHtml(emptyMessage)}</div>`;
    }
    const selectedSet = new Set(
        (selectedFiberIds || [])
            .map((id) => Number(id))
            .filter((id) => Number.isFinite(id) && id > 0),
    );
    const grouped = groupFibersByCableTube(fibers);
    return grouped
        .map((group, index) => {
            const tubeKey = `${group.tubeNo ?? "-"}-${index}`;
            const tubeData = getTubeTokenData(group.tubeNo);
            const selectedCount = group.fibers.filter((fiber) =>
                selectedSet.has(Number(fiber.id)),
            ).length;
            const itemAttr = `data-${prefix}-item`;
            const coreAttr = `data-${prefix}-core`;
            const coreTubeAttr = `data-${prefix}-core-tube`;
            const tubeWrapAttr = `data-${prefix}-tube-wrap`;
            const tubeCountAttr = `data-${prefix}-tube-count`;
            const selectTubeAttr = `data-${prefix}-select-tube`;
            const clearTubeAttr = `data-${prefix}-clear-tube`;

            const items = group.fibers
                .map((fiber) => {
                    const fiberId = Number(fiber.id);
                    const checked = selectedSet.has(fiberId) ? " checked" : "";
                    const fiberTubeNo = parsePositiveTubeNo(
                        fiber?.tube_no ?? fiber?.tubeNo ?? fiber?.tube,
                    );
                    const fiberCoreNo = getFiberTubeLocalCoreNo(fiber);
                    const core = getCoreTokenData(fiber);
                    const searchText = `${group.tubeNo ?? ""} ${tubeData.colorLabel} ${core.text} ${core.colorLabel}`
                        .toLowerCase()
                        .trim();
                    return `
                      <label class="continue-core-picker__item" ${itemAttr} data-search="${escapeHtml(searchText)}">
                        <input type="checkbox" ${coreAttr} ${coreTubeAttr}="${escapeHtml(
                            tubeKey,
                        )}" data-${prefix}-fiber-id="${fiberId}" data-${prefix}-fiber-tube="${fiberTubeNo || ""}" data-${prefix}-fiber-core="${fiberCoreNo || ""}" value="${fiberId}"${checked} />
                        <span class="continue-core-picker__item-token">${renderCoreToken(fiber)}</span>
                      </label>
                    `;
                })
                .join("");
            return `
              <details class="continue-core-picker__tube" ${tubeWrapAttr}="${escapeHtml(
                  tubeKey,
              )}"${index < 2 ? " open" : ""}>
                <summary class="continue-core-picker__tube-summary">
                  <span class="continue-core-picker__tube-title">${renderTubeToken(group.tubeNo)}</span>
                  <span class="continue-core-picker__tube-meta">${group.fibers.length} cores</span>
                  <span class="continue-core-picker__tube-count" ${tubeCountAttr}="${escapeHtml(
                      tubeKey,
                  )}">${selectedCount} selected</span>
                </summary>
                <div class="continue-core-picker__tube-actions">
                  <button class="btn btn-inline" type="button" ${selectTubeAttr}="${escapeHtml(
                      tubeKey,
                  )}">Select tube</button>
                  <button class="btn btn-inline btn-ghost" type="button" ${clearTubeAttr}="${escapeHtml(
                      tubeKey,
                  )}">Clear</button>
                </div>
                <div class="continue-core-picker__tube-list">
                  ${items}
                </div>
              </details>
            `;
        })
        .join("");
}

function createFiberPickerController(options = {}) {
    const prefix = String(options.prefix || "continue").trim() || "continue";
    const picker = options.picker || null;
    const list = options.list || null;
    const filterInput = options.filterInput || null;
    const countEl = options.countEl || null;
    const onSelectionChange =
        typeof options.onSelectionChange === "function"
            ? options.onSelectionChange
            : null;
    const emptyMessage = options.emptyMessage || "No free cores available.";

    const selectors = {
        item: `[data-${prefix}-item]`,
        core: `input[data-${prefix}-core]`,
        tubeWrap: `[data-${prefix}-tube-wrap]`,
        tubeCount: `[data-${prefix}-tube-count]`,
        visibleCore: `[data-${prefix}-item]:not([hidden]) input[data-${prefix}-core]`,
        selectAllBtn: `[data-${prefix}-core-select-all]`,
        clearBtn: `[data-${prefix}-core-clear]`,
        expandBtn: `[data-${prefix}-core-expand]`,
        collapseBtn: `[data-${prefix}-core-collapse]`,
        selectTubeBtn: `[data-${prefix}-select-tube]`,
        clearTubeBtn: `[data-${prefix}-clear-tube]`,
    };
    const coreTubeAttr = `data-${prefix}-core-tube`;
    const tubeCountAttr = `data-${prefix}-tube-count`;
    const coreFiberIdAttr = `data-${prefix}-fiber-id`;
    const coreFiberTubeAttr = `data-${prefix}-fiber-tube`;
    const coreFiberCoreAttr = `data-${prefix}-fiber-core`;

    const readSelectedFiberRows = () =>
        Array.from(list?.querySelectorAll(`${selectors.core}:checked`) || [])
            .map((input) => ({
                id: parsePositiveInt(
                    input.getAttribute(coreFiberIdAttr) ?? input.value,
                ),
                tubeNo: parsePositiveTubeNo(
                    input.getAttribute(coreFiberTubeAttr),
                ),
                coreNo: parsePositiveInt(
                    input.getAttribute(coreFiberCoreAttr),
                ),
            }))
            .filter((row) => Number.isFinite(row?.id) && row.id > 0);

    const readSelectedFiberIds = () =>
        readSelectedFiberRows()
            .map((row) => row.id)
            .filter((id) => Number.isFinite(id) && id > 0);

    const applyFilter = () => {
        if (!list) {
            return;
        }
        const query = String(filterInput?.value || "")
            .trim()
            .toLowerCase();
        const items = Array.from(list.querySelectorAll(selectors.item));
        items.forEach((item) => {
            const searchText = String(item.getAttribute("data-search") || "");
            item.hidden = query ? !searchText.includes(query) : false;
        });
        list.querySelectorAll(selectors.tubeWrap).forEach((tube) => {
            const visibleCount = tube.querySelectorAll(
                `${selectors.item}:not([hidden])`,
            ).length;
            tube.hidden = visibleCount === 0;
        });
    };

    const syncCount = () => {
        if (countEl) {
            countEl.textContent = `${readSelectedFiberIds().length} selected`;
        }
        if (!list) {
            return;
        }
        list.querySelectorAll(selectors.tubeCount).forEach((badge) => {
            const key = badge.getAttribute(tubeCountAttr);
            if (!key) {
                return;
            }
            const checked = list.querySelectorAll(
                `${selectors.core}[${coreTubeAttr}="${key}"]:checked`,
            ).length;
            badge.textContent = `${checked} selected`;
        });
    };

    const notifySelectionChange = () => {
        if (onSelectionChange) {
            onSelectionChange(readSelectedFiberIds());
        }
    };

    const setMarkup = (markup) => {
        if (!list) {
            return;
        }
        list.innerHTML = markup;
        applyFilter();
        syncCount();
    };

    const setFibers = (fibers, selectedFiberIds = []) => {
        setMarkup(
            buildContinueFiberPickerMarkup(fibers, selectedFiberIds, {
                prefix,
                emptyMessage,
            }),
        );
    };

    if (filterInput) {
        filterInput.oninput = () => applyFilter();
    }
    if (picker) {
        picker.addEventListener("change", (event) => {
            const input = event.target;
            if (!(input instanceof HTMLInputElement)) {
                return;
            }
            if (input.matches(selectors.core)) {
                syncCount();
                notifySelectionChange();
            }
        });
        picker.addEventListener("click", (event) => {
            const target = event.target instanceof Element ? event.target : null;
            if (!target) {
                return;
            }
            const selectAllBtn = target.closest(selectors.selectAllBtn);
            if (selectAllBtn) {
                event.preventDefault();
                Array.from(list?.querySelectorAll(selectors.visibleCore) || []).forEach(
                    (input) => {
                        input.checked = true;
                    },
                );
                syncCount();
                notifySelectionChange();
                return;
            }
            const clearBtn = target.closest(selectors.clearBtn);
            if (clearBtn) {
                event.preventDefault();
                list?.querySelectorAll(selectors.core).forEach((input) => {
                    input.checked = false;
                });
                syncCount();
                notifySelectionChange();
                return;
            }
            const expandBtn = target.closest(selectors.expandBtn);
            if (expandBtn) {
                event.preventDefault();
                list?.querySelectorAll(selectors.tubeWrap).forEach((tube) => {
                    tube.open = true;
                });
                return;
            }
            const collapseBtn = target.closest(selectors.collapseBtn);
            if (collapseBtn) {
                event.preventDefault();
                list?.querySelectorAll(selectors.tubeWrap).forEach((tube) => {
                    tube.open = false;
                });
                return;
            }
            const selectTubeBtn = target.closest(selectors.selectTubeBtn);
            if (selectTubeBtn) {
                event.preventDefault();
                const key = selectTubeBtn.getAttribute(
                    `data-${prefix}-select-tube`,
                );
                if (!key) {
                    return;
                }
                list
                    ?.querySelectorAll(`${selectors.core}[${coreTubeAttr}="${key}"]`)
                    .forEach((input) => {
                        input.checked = true;
                    });
                syncCount();
                notifySelectionChange();
                return;
            }
            const clearTubeBtn = target.closest(selectors.clearTubeBtn);
            if (clearTubeBtn) {
                event.preventDefault();
                const key = clearTubeBtn.getAttribute(
                    `data-${prefix}-clear-tube`,
                );
                if (!key) {
                    return;
                }
                list
                    ?.querySelectorAll(`${selectors.core}[${coreTubeAttr}="${key}"]`)
                    .forEach((input) => {
                        input.checked = false;
                    });
                syncCount();
                notifySelectionChange();
            }
        });
    }

    applyFilter();
    syncCount();

    return {
        readSelectedFiberIds,
        readSelectedFiberRows,
        applyFilter,
        syncCount,
        setMarkup,
        setFibers,
    };
}

function sortFibersForTransition(fibers = []) {
    return [...(fibers || [])].sort((a, b) => {
        const aTube = Number(a?.tube_no ?? a?.tubeNo ?? 0);
        const bTube = Number(b?.tube_no ?? b?.tubeNo ?? 0);
        if (Number.isFinite(aTube) && Number.isFinite(bTube) && aTube !== bTube) {
            return aTube - bTube;
        }
        const aLocal = Number(
            a?.local_no ?? a?.localNo ?? a?.fiber_no ?? a?.fiberNo ?? 0,
        );
        const bLocal = Number(
            b?.local_no ?? b?.localNo ?? b?.fiber_no ?? b?.fiberNo ?? 0,
        );
        if (Number.isFinite(aLocal) && Number.isFinite(bLocal) && aLocal !== bLocal) {
            return aLocal - bLocal;
        }
        return Number(a?.id || 0) - Number(b?.id || 0);
    });
}

function parsePositiveInt(value) {
    const parsed = Number.parseInt(String(value ?? "").trim(), 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

function parsePositiveTubeNo(value) {
    return parsePositiveInt(value);
}

function getFiberTubeNo(fiber) {
    return parsePositiveTubeNo(fiber?.tube_no ?? fiber?.tubeNo ?? fiber?.tube);
}

function getFiberTubeLocalCoreNo(fiber) {
    const localCoreNo = parsePositiveInt(fiber?.local_no ?? fiber?.localNo);
    if (localCoreNo) {
        return localCoreNo;
    }
    return parsePositiveInt(fiber?.fiber_no ?? fiber?.fiberNo);
}

function normalizeTransitionCoreMap(coreMap) {
    const map = new Map();
    if (coreMap instanceof Map) {
        coreMap.forEach((entry, sourceId) => {
            const parsedSourceId = parsePositiveInt(sourceId);
            const tubeNo = parsePositiveTubeNo(
                entry?.tubeNo ??
                    entry?.tube_no ??
                    entry?.tube ??
                    entry?.destTubeNo ??
                    entry?.dest_tube_no,
            );
            const coreNo = parsePositiveInt(
                entry?.coreNo ??
                    entry?.core_no ??
                    entry?.core ??
                    entry?.destCoreNo ??
                    entry?.dest_core_no,
            );
            if (parsedSourceId && tubeNo && coreNo) {
                map.set(parsedSourceId, { tubeNo, coreNo });
            }
        });
        return map;
    }
    if (!coreMap || typeof coreMap !== "object") {
        return map;
    }
    Object.entries(coreMap).forEach(([sourceId, entry]) => {
        const parsedSourceId = parsePositiveInt(sourceId);
        const tubeNo = parsePositiveTubeNo(
            entry?.tubeNo ??
                entry?.tube_no ??
                entry?.tube ??
                entry?.destTubeNo ??
                entry?.dest_tube_no,
        );
        const coreNo = parsePositiveInt(
            entry?.coreNo ??
                entry?.core_no ??
                entry?.core ??
                entry?.destCoreNo ??
                entry?.dest_core_no,
        );
        if (parsedSourceId && tubeNo && coreNo) {
            map.set(parsedSourceId, { tubeNo, coreNo });
        }
    });
    return map;
}

function buildTransitionSplicePairsByCoreMap(
    sourceFibers,
    destFibers,
    coreMap,
) {
    const normalizedCoreMap = normalizeTransitionCoreMap(coreMap);
    const sortedSource = sortFibersForTransition(sourceFibers);
    const sortedDest = sortFibersForTransition(destFibers);
    if (!normalizedCoreMap.size || !sortedSource.length || !sortedDest.length) {
        return [];
    }

    const destBySlot = new Map();
    sortedDest.forEach((fiber) => {
        const tubeNo = getFiberTubeNo(fiber);
        const coreNo = getFiberTubeLocalCoreNo(fiber);
        if (!tubeNo || !coreNo) {
            return;
        }
        const slotKey = `${tubeNo}:${coreNo}`;
        if (!destBySlot.has(slotKey)) {
            destBySlot.set(slotKey, []);
        }
        destBySlot.get(slotKey).push(fiber);
    });

    const pairs = [];
    sortedSource.forEach((sourceFiber) => {
        const sourceId = parsePositiveInt(sourceFiber?.id);
        if (!sourceId) {
            return;
        }
        const mapped = normalizedCoreMap.get(sourceId);
        if (!mapped) {
            return;
        }
        const slotKey = `${mapped.tubeNo}:${mapped.coreNo}`;
        const bucket = destBySlot.get(slotKey);
        if (!bucket?.length) {
            return;
        }
        const destFiber = bucket.shift();
        if (destFiber) {
            pairs.push({ source: sourceFiber, dest: destFiber });
        }
    });

    return pairs;
}

async function applyCableTransitionAfterCreate(
    newCableId,
    transition,
    cableName = "",
) {
    const runWithConcurrency = async (items, limit, worker) => {
        const queue = Array.isArray(items) ? items : [];
        if (!queue.length || typeof worker !== "function") {
            return;
        }
        const parsedLimit = Number.parseInt(limit, 10);
        const cap = Number.isFinite(parsedLimit)
            ? Math.max(1, Math.min(16, parsedLimit))
            : 1;
        const runnerCount = Math.min(cap, queue.length);
        let cursor = 0;

        const runners = Array.from({ length: runnerCount }, async () => {
            while (true) {
                const index = cursor;
                cursor += 1;
                if (index >= queue.length) {
                    return;
                }
                await worker(queue[index], index);
            }
        });
        await Promise.all(runners);
    };

    const result = {
        dropAssignedCount: 0,
        sourceAssignedCount: 0,
        destAssignedCount: 0,
        spliceConnectedCount: 0,
        spliceFailedCount: 0,
        unpairedCount: 0,
        sourceBusyCount: 0,
        destBusyCount: 0,
    };
    if (!transition?.splice?.closureId || !newCableId) {
        return result;
    }

    const spliceClosureId = Number(transition.splice.closureId);
    const dropClosureId = Number(transition?.drop?.closureId || 0);
    const dropFiberIds = Array.from(
        new Set(
            (transition?.drop?.fiberIds || [])
                .map((id) => Number(id))
                .filter((id) => Number.isFinite(id) && id > 0),
        ),
    );

    if (dropClosureId > 0 && dropFiberIds.length) {
        await runWithConcurrency(dropFiberIds, 8, async (fiberId) => {
            try {
                await assignFiberToClosure(dropClosureId, { id: fiberId });
                result.dropAssignedCount += 1;
            } catch (err) {
                console.error(err);
            }
        });
    }

    const sourceFibers = sortFibersForTransition(
        (transition?.splice?.sourceFibers || [])
            .filter((fiber) => Number.isFinite(Number(fiber?.id)))
            .filter((fiber) => !dropFiberIds.includes(Number(fiber.id))),
    );
    if (!sourceFibers.length) {
        return result;
    }

    const eligibleSourceFibers = [];
    await runWithConcurrency(sourceFibers, 8, async (fiber) => {
        const sourceId = Number(fiber.id);
        if (!canAcceptConnection("FIBER", sourceId, "FIBER")) {
            result.sourceBusyCount += 1;
            return;
        }
        try {
            await assignFiberToClosure(spliceClosureId, { id: sourceId });
            result.sourceAssignedCount += 1;
            eligibleSourceFibers.push(fiber);
        } catch (err) {
            console.error(err);
        }
    });
    if (!eligibleSourceFibers.length) {
        result.unpairedCount = sourceFibers.length;
        return result;
    }

    let createdCable = null;
    try {
        createdCable = await api(
            `/api/cables/${newCableId}`,
            "GET",
            null,
            { silent: true },
        );
    } catch (err) {
        console.error(err);
        result.spliceFailedCount = sourceFibers.length;
        return result;
    }
    const createdCableName =
        createdCable?.name ||
        cableName ||
        formatCableFallbackName(newCableId);
    const destFibers = sortFibersForTransition(
        ensureLocalFiberNumbers(createdCable?.fibers || []).map((fiber) => ({
            ...fiber,
            cable_id: newCableId,
            cable_name: createdCableName,
        })),
    );
    const splicePairs = buildTransitionSplicePairsByCoreMap(
        eligibleSourceFibers,
        destFibers,
        transition?.splice?.coreMap || null,
    );
    result.unpairedCount = Math.max(
        0,
        sourceFibers.length - splicePairs.length - result.sourceBusyCount,
    );

    const transitionNote = `Transition splice: ${
        transition?.sourceCableName || "Source cable"
    } -> ${createdCableName}`;

    const readyPairs = [];
    const blockedDestIds = new Set();
    splicePairs.forEach((pair) => {
        const sourceId = Number(pair?.source?.id);
        const destId = Number(pair?.dest?.id);
        if (!canAcceptConnection("FIBER", sourceId, "FIBER")) {
            result.spliceFailedCount += 1;
            result.sourceBusyCount += 1;
            return;
        }
        if (!canAcceptConnection("FIBER", destId, "FIBER")) {
            result.spliceFailedCount += 1;
            result.destBusyCount += 1;
            blockedDestIds.add(destId);
            return;
        }
        readyPairs.push(pair);
    });

    const uniqueDestIds = Array.from(
        new Set(
            readyPairs
                .map((pair) => Number(pair?.dest?.id))
                .filter((id) => Number.isFinite(id) && id > 0),
        ),
    ).filter((id) => !blockedDestIds.has(id));

    const assignableDestIds = new Set();
    await runWithConcurrency(uniqueDestIds, 8, async (destId) => {
        try {
            await assignFiberToClosure(spliceClosureId, { id: destId });
            result.destAssignedCount += 1;
            assignableDestIds.add(destId);
        } catch (err) {
            console.error(err);
            result.destBusyCount += 1;
        }
    });

    const connectPairs = readyPairs.filter((pair) =>
        assignableDestIds.has(Number(pair?.dest?.id)),
    );
    const skippedPairCount = readyPairs.length - connectPairs.length;
    if (skippedPairCount > 0) {
        result.spliceFailedCount += skippedPairCount;
    }

    await runWithConcurrency(connectPairs, 6, async (pair) => {
        const spliceColor = resolveSwatchColor(
            pair?.source?.color || getCoreTokenData(pair.source).colorValue,
        );
        const sourceId = Number(pair?.source?.id);
        const destId = Number(pair?.dest?.id);
        try {
            await connectEndpoints(
                { type: "FIBER", id: sourceId },
                { type: "FIBER", id: destId },
                transitionNote,
                spliceColor || DEFAULT_CONN_COLOR,
                { silent: true },
            );
            result.spliceConnectedCount += 1;
        } catch (err) {
            console.error(err);
            result.spliceFailedCount += 1;
        }
    });

    return result;
}

async function openContinueCableSetup(kind, asset) {
    if (!kind || !asset?.id) {
        return;
    }
    const type = String(kind).toUpperCase();
    const cables = getContinuableCablesForAsset(asset, type);
    if (!cables.length) {
        await showAlert("No cable ends at this asset to continue.", {
            title: "Continue cable",
            tone: "info",
            confirmText: "OK",
        });
        return;
    }

    const closures = Array.isArray(asset.closures) ? asset.closures : [];
    const spliceClosures = closures.filter(
        (closure) => getClosureTypeInfo(closure?.type).allowSplice,
    );
    const cableOptions = cables
        .map((cable) => {
            const name = cable.name || formatCableFallbackName(cable.id);
            return `<option value="${cable.id}">${escapeHtml(name)}</option>`;
        })
        .join("");
    const closureOptions = closures.length
        ? closures
              .map(
                  (closure) =>
                      `<option value="${closure.id}">${escapeHtml(
                          formatClosureLabel(closure),
                      )}</option>`,
              )
              .join("")
        : '<option value="">No boxes available</option>';
    const spliceClosureOptions = spliceClosures.length
        ? spliceClosures
              .map(
                  (closure) =>
                      `<option value="${closure.id}">${escapeHtml(
                          formatClosureLabel(closure),
                      )}</option>`,
              )
              .join("")
        : '<option value="">No splice boxes available</option>';
    const firstCable = cables[0];
    const firstReport = buildContinuationFiberPolicyReport(firstCable, closures);
    const firstFiberOptions = buildContinueFiberPickerMarkup(
        firstReport.eligibleFibers,
        [],
        {
            prefix: "continue",
            emptyMessage: "No free cores available.",
        },
    );
    let removeContinueShortcut = null;
    let removeTransitionBoardHandlers = null;
    const cleanupContinueShortcut = () => {
        if (typeof removeContinueShortcut === "function") {
            removeContinueShortcut();
            removeContinueShortcut = null;
        }
    };
    const cleanupTransitionBoard = () => {
        if (typeof removeTransitionBoardHandlers === "function") {
            removeTransitionBoardHandlers();
            removeTransitionBoardHandlers = null;
        }
    };
    const cleanupContinueSetup = () => {
        cleanupContinueShortcut();
        cleanupTransitionBoard();
    };

    openFormModal({
        eyebrow: "Cable",
        title: "Continue Existing Cable",
        content: renderContinueCableSetupMarkup({
            sourceLabel: formatAssetLabel(kind, asset.id),
            cableOptions,
            closureOptions,
            fiberOptions: firstFiberOptions,
            spliceClosureOptions,
            policySummaryMarkup: renderContinuationPolicySummaryMarkup(
                firstReport,
                0,
                "same",
            ),
            heldLocalMarkup: buildHeldLocalContinuationMarkup(
                firstReport.heldLocalFibers,
            ),
        }),
        onClose: () => {
            cleanupContinueSetup();
        },
    });

    const cableSelect = document.getElementById("continue-cable-id");
    const modeSelect = document.getElementById("continue-mode");
    const dropToggle = document.getElementById("continue-drop-toggle");
    const dropFields = document.getElementById("continue-drop-fields");
    const closureSelect = document.getElementById("continue-drop-closure");
    const transitionFields = document.getElementById(
        "continue-transition-fields",
    );
    const spliceClosureSelect = document.getElementById(
        "continue-transition-closure",
    );
    const sourceCableLabel = document.getElementById(
        "continue-transition-source-cable",
    );
    const sourceSpecLabel = document.getElementById(
        "continue-transition-source-spec",
    );
    const destTubesInput = document.getElementById(
        "continue-transition-dest-tubes",
    );
    const destCoresInput = document.getElementById(
        "continue-transition-dest-cores",
    );
    const transitionMapAutoBtn = document.querySelector(
        "[data-transition-map-auto]",
    );
    const transitionMapClearBtn = document.querySelector(
        "[data-transition-map-clear]",
    );
    const transitionConnectedCount = document.getElementById(
        "continue-transition-connected-count",
    );
    const transitionBoard = document.getElementById("continue-transition-board");
    const transitionSourceSide = document.getElementById(
        "continue-transition-source-side",
    );
    const transitionDestSide = document.getElementById(
        "continue-transition-dest-side",
    );
    const transitionLines = document.getElementById("continue-transition-lines");
    const transitionMapStatus = document.getElementById(
        "continue-transition-map-status",
    );
    const transitionMapList = document.getElementById(
        "continue-transition-map-list",
    );
    const dropPicker = document.getElementById("continue-core-picker");
    const dropFiberList = document.getElementById("continue-core-list");
    const dropFiberFilter = document.getElementById("continue-core-filter");
    const dropSelectedCount = document.getElementById(
        "continue-core-selected-count",
    );
    const policySummary = document.getElementById("continue-policy-summary");
    const heldLocalList = document.getElementById("continue-held-local-list");
    const startBtn = document.getElementById("continue-cable-start");
    const cancelBtn = document.getElementById("continue-cable-cancel");
    const TRANSITION_MAX_TUBES = 144;
    const TRANSITION_MAX_CORES_PER_TUBE = 1728;
    let transitionSpliceCandidates = [];
    let transitionSourceSlots = [];
    let transitionCoreMap = new Map();
    let transitionSourceOverflowCount = 0;
    let transitionSourceSpec = {
        tubeCount: 1,
        coresPerTube: 1,
    };
    let transitionDestSpecDirty = false;
    let transitionDragSourceId = null;
    let transitionPinnedTubes = {
        source: null,
        dest: null,
    };

    const dropPickerController = createFiberPickerController({
        prefix: "continue",
        picker: dropPicker,
        list: dropFiberList,
        filterInput: dropFiberFilter,
        countEl: dropSelectedCount,
        emptyMessage: "No free cores available.",
        onSelectionChange: () => {
            updateContinuationPolicyState();
            if (dropToggle?.checked) {
                updateTransitionSourceCandidates();
            }
        },
    });

    const getSelectedCable = () => {
        const cableId = Number(cableSelect?.value || "");
        return (
            cables.find((cable) => Number(cable.id) === cableId) ||
            firstCable ||
            null
        );
    };

    const getSelectedCablePolicyReport = () =>
        buildContinuationFiberPolicyReport(getSelectedCable(), closures);

    const getSelectedCableFibers = () => {
        return getSelectedCablePolicyReport().eligibleFibers;
    };

    const getDropSelectedSet = () =>
        new Set(
            dropToggle?.checked
                ? dropPickerController.readSelectedFiberIds()
                : [],
        );

    const getSelectedDropCount = () =>
        dropToggle?.checked ? dropPickerController.readSelectedFiberIds().length : 0;

    const updateContinuationPolicyState = () => {
        const report = getSelectedCablePolicyReport();
        if (policySummary) {
            policySummary.innerHTML = renderContinuationPolicySummaryMarkup(
                report,
                getSelectedDropCount(),
                modeSelect?.value || "same",
            );
        }
        if (heldLocalList) {
            heldLocalList.innerHTML = buildHeldLocalContinuationMarkup(
                report.heldLocalFibers,
            );
        }
    };

    const getDestSlotKey = (tubeNo, coreNo) => `${tubeNo}:${coreNo}`;

    const normalizeTransitionTubeSide = (value) => {
        const side = String(value || "").toLowerCase();
        if (side === "source" || side === "dest") {
            return side;
        }
        return null;
    };

    const readPinnedSourceTubeNo = () =>
        parsePositiveTubeNo(transitionPinnedTubes.source);

    const readPinnedDestTubeNo = () =>
        parsePositiveTubeNo(transitionPinnedTubes.dest);

    const isSourceTubeAllowedByPin = (tubeNo) => {
        const pinnedTubeNo = readPinnedSourceTubeNo();
        const parsedTubeNo = parsePositiveTubeNo(tubeNo);
        if (!pinnedTubeNo) {
            return true;
        }
        return !!parsedTubeNo && parsedTubeNo === pinnedTubeNo;
    };

    const isDestTubeAllowedByPin = (tubeNo) => {
        const pinnedTubeNo = readPinnedDestTubeNo();
        const parsedTubeNo = parsePositiveTubeNo(tubeNo);
        if (!pinnedTubeNo) {
            return true;
        }
        return !!parsedTubeNo && parsedTubeNo === pinnedTubeNo;
    };

    const getSourceTubeNoById = (sourceId) => {
        const parsedSourceId = parsePositiveInt(sourceId);
        if (!parsedSourceId) {
            return null;
        }
        const slot = transitionSourceSlots.find(
            (candidate) =>
                parsePositiveInt(candidate?.fiber?.id) === parsedSourceId,
        );
        return parsePositiveTubeNo(slot?.tubeNo);
    };

    const clampTransitionValue = (value, max, fallback = 1) => {
        const parsed = parsePositiveInt(value);
        if (parsed) {
            return Math.max(1, Math.min(max, parsed));
        }
        return Math.max(1, Math.min(max, fallback));
    };

    const readSourceSpec = () => ({
        tubeCount: clampTransitionValue(
            transitionSourceSpec?.tubeCount,
            TRANSITION_MAX_TUBES,
            1,
        ),
        coresPerTube: clampTransitionValue(
            transitionSourceSpec?.coresPerTube,
            TRANSITION_MAX_CORES_PER_TUBE,
            1,
        ),
    });

    const readDestSpec = () => ({
        tubeCount: clampTransitionValue(
            destTubesInput?.value,
            TRANSITION_MAX_TUBES,
            1,
        ),
        coresPerTube: clampTransitionValue(
            destCoresInput?.value,
            TRANSITION_MAX_CORES_PER_TUBE,
            1,
        ),
    });

    const writeSourceSpec = (spec = {}) => {
        transitionSourceSpec = {
            tubeCount: clampTransitionValue(
                spec.tubeCount,
                TRANSITION_MAX_TUBES,
                1,
            ),
            coresPerTube: clampTransitionValue(
                spec.coresPerTube,
                TRANSITION_MAX_CORES_PER_TUBE,
                1,
            ),
        };
        if (sourceSpecLabel) {
            sourceSpecLabel.textContent =
                `Tubes: ${transitionSourceSpec.tubeCount} | ` +
                `Cores per tube: ${transitionSourceSpec.coresPerTube}`;
        }
    };

    const writeSourceCableLabel = (cable) => {
        if (!sourceCableLabel) {
            return;
        }
        const cableName =
            cable?.name ||
            (cable?.id ? formatCableFallbackName(cable.id) : "-");
        sourceCableLabel.textContent = `Cable: ${cableName}`;
    };

    const writeDestSpec = (spec = {}) => {
        if (destTubesInput) {
            destTubesInput.value = String(
                clampTransitionValue(spec.tubeCount, TRANSITION_MAX_TUBES, 1),
            );
        }
        if (destCoresInput) {
            destCoresInput.value = String(
                clampTransitionValue(
                    spec.coresPerTube,
                    TRANSITION_MAX_CORES_PER_TUBE,
                    1,
                ),
            );
        }
    };

    const buildSlotGrid = (tubeCount, coresPerTube) => {
        const slots = [];
        for (let tubeNo = 1; tubeNo <= tubeCount; tubeNo += 1) {
            for (let coreNo = 1; coreNo <= coresPerTube; coreNo += 1) {
                slots.push({ tubeNo, coreNo });
            }
        }
        return slots;
    };

    const resolveDefaultSourceSpec = (fibers = [], cable = null) => {
        const safeFibers = ensureLocalFiberNumbers(
            Array.isArray(fibers) ? fibers : [],
        );
        const cableTubeCount = parsePositiveInt(cable?.tube_count);
        const tubeNos = safeFibers
            .map((fiber) => getFiberTubeNo(fiber))
            .filter((tubeNo) => Number.isFinite(tubeNo) && tubeNo > 0);
        const maxTubeNo = tubeNos.length ? Math.max(...tubeNos) : 1;
        const tubeCount = clampTransitionValue(
            cableTubeCount || maxTubeNo || 1,
            TRANSITION_MAX_TUBES,
            1,
        );
        const coreCounts = safeFibers
            .map((fiber) => getFiberTubeLocalCoreNo(fiber))
            .filter((coreNo) => Number.isFinite(coreNo) && coreNo > 0);
        const coresPerTube = clampTransitionValue(
            coreCounts.length ? Math.max(...coreCounts) : 1,
            TRANSITION_MAX_CORES_PER_TUBE,
            1,
        );
        return { tubeCount, coresPerTube };
    };

    const getCoreSwatchByNumber = (coreNo) => {
        const parsed = parsePositiveInt(coreNo);
        const index = parsed ? (parsed - 1) % FIBER_COLORS.length : 0;
        const entry = FIBER_COLORS[index] || FIBER_COLORS[0];
        return {
            label: entry?.label || "Unknown",
            value: entry?.value || "#94a3b8",
        };
    };

    const setTransitionStatus = (message, tone = "muted") => {
        if (!transitionMapStatus) {
            return;
        }
        transitionMapStatus.textContent = String(message || "");
        transitionMapStatus.setAttribute("data-tone", tone);
    };

    const updateTransitionConnectedCount = () => {
        if (transitionConnectedCount) {
            transitionConnectedCount.textContent = `${transitionCoreMap.size} connected`;
        }
    };

    const pruneTransitionCoreMap = () => {
        const allowedSourceIds = new Set(
            transitionSourceSlots
                .map((slot) => parsePositiveInt(slot?.fiber?.id))
                .filter((id) => Number.isFinite(id) && id > 0),
        );
        const sourceTubeById = new Map(
            transitionSourceSlots
                .map((slot) => [
                    parsePositiveInt(slot?.fiber?.id),
                    parsePositiveTubeNo(slot?.tubeNo),
                ])
                .filter(
                    ([sourceId, tubeNo]) =>
                        Number.isFinite(sourceId) &&
                        sourceId > 0 &&
                        Number.isFinite(tubeNo) &&
                        tubeNo > 0,
                ),
        );
        const destSpec = readDestSpec();
        const usedDestinations = new Set();
        const normalized = new Map();
        transitionCoreMap.forEach((entry, sourceId) => {
            const parsedSourceId = parsePositiveInt(sourceId);
            const tubeNo = parsePositiveTubeNo(
                entry?.tubeNo ?? entry?.tube_no ?? entry?.tube,
            );
            const coreNo = parsePositiveInt(
                entry?.coreNo ?? entry?.core_no ?? entry?.core,
            );
            if (
                !parsedSourceId ||
                !allowedSourceIds.has(parsedSourceId) ||
                !tubeNo ||
                !coreNo ||
                !sourceTubeById.has(parsedSourceId) ||
                tubeNo > destSpec.tubeCount ||
                coreNo > destSpec.coresPerTube
            ) {
                return;
            }
            const key = getDestSlotKey(tubeNo, coreNo);
            if (usedDestinations.has(key)) {
                return;
            }
            usedDestinations.add(key);
            normalized.set(parsedSourceId, { tubeNo, coreNo });
        });
        transitionCoreMap = normalized;
    };

    const redrawTransitionLines = () => {
        if (!transitionLines || !transitionBoard) {
            return;
        }
        const boardRect = transitionBoard.getBoundingClientRect();
        const width = Math.max(1, Math.round(boardRect.width));
        const height = Math.max(1, Math.round(boardRect.height));
        transitionLines.setAttribute("viewBox", `0 0 ${width} ${height}`);
        transitionLines.innerHTML = "";
        transitionCoreMap.forEach((mapped, sourceId) => {
            const sourceHandle = transitionBoard.querySelector(
                `[data-transition-source-id="${sourceId}"]`,
            );
            const destHandle = transitionBoard.querySelector(
                `[data-transition-dest-tube="${mapped.tubeNo}"][data-transition-dest-core="${mapped.coreNo}"]`,
            );
            if (!(sourceHandle instanceof HTMLElement)) {
                return;
            }
            if (!(destHandle instanceof HTMLElement)) {
                return;
            }
            const sourceRect = sourceHandle.getBoundingClientRect();
            const destRect = destHandle.getBoundingClientRect();
            const x1 = sourceRect.left + sourceRect.width / 2 - boardRect.left;
            const y1 = sourceRect.top + sourceRect.height / 2 - boardRect.top;
            const x2 = destRect.left + destRect.width / 2 - boardRect.left;
            const y2 = destRect.top + destRect.height / 2 - boardRect.top;
            const curve = Math.max(70, Math.abs(x2 - x1) * 0.45);
            const strokeColor =
                sourceHandle.getAttribute("data-transition-core-color") ||
                "#2563eb";
            const pathShape = `M ${x1} ${y1} C ${x1 + curve} ${y1}, ${x2 - curve} ${y2}, ${x2} ${y2}`;
            const haloPath = document.createElementNS(
                "http://www.w3.org/2000/svg",
                "path",
            );
            haloPath.setAttribute("d", pathShape);
            haloPath.setAttribute("fill", "none");
            haloPath.setAttribute("stroke", "rgba(15, 23, 42, 0.35)");
            haloPath.setAttribute("stroke-width", "4.5");
            haloPath.setAttribute("stroke-linecap", "round");
            transitionLines.appendChild(haloPath);
            const path = document.createElementNS(
                "http://www.w3.org/2000/svg",
                "path",
            );
            path.setAttribute("d", pathShape);
            path.setAttribute("fill", "none");
            path.setAttribute("stroke", strokeColor);
            path.setAttribute("stroke-width", "2.5");
            path.setAttribute("stroke-linecap", "round");
            transitionLines.appendChild(path);
        });
    };

    const renderTransitionManualMap = () => {
        if (!transitionSourceSide || !transitionDestSide) {
            return;
        }
        const sourceSpec = readSourceSpec();
        const destSpec = readDestSpec();
        const pinnedSourceTube = parsePositiveTubeNo(transitionPinnedTubes.source);
        const pinnedDestTube = parsePositiveTubeNo(transitionPinnedTubes.dest);
        if (pinnedSourceTube && pinnedSourceTube > sourceSpec.tubeCount) {
            transitionPinnedTubes.source = null;
        }
        if (pinnedDestTube && pinnedDestTube > destSpec.tubeCount) {
            transitionPinnedTubes.dest = null;
        }
        const sourceSlots = buildSlotGrid(
            sourceSpec.tubeCount,
            sourceSpec.coresPerTube,
        );
        const sortedCandidates = sortFibersForTransition(
            ensureLocalFiberNumbers(transitionSpliceCandidates),
        );
        const droppedSourceIds = getDropSelectedSet();
        const droppedSourceBySlot = new Map();
        ensureLocalFiberNumbers(getSelectedCableFibers())
            .filter((fiber) => droppedSourceIds.has(Number(fiber?.id)))
            .forEach((fiber) => {
                const tubeNo = getFiberTubeNo(fiber);
                const coreNo = getFiberTubeLocalCoreNo(fiber);
                if (
                    !tubeNo ||
                    !coreNo ||
                    tubeNo < 1 ||
                    coreNo < 1 ||
                    tubeNo > sourceSpec.tubeCount ||
                    coreNo > sourceSpec.coresPerTube
                ) {
                    return;
                }
                const slotKey = getDestSlotKey(tubeNo, coreNo);
                if (!droppedSourceBySlot.has(slotKey)) {
                    droppedSourceBySlot.set(slotKey, fiber);
                }
            });

        const sourceCandidatesBySlot = new Map();
        let sourceOverflow = 0;
        sortedCandidates.forEach((fiber) => {
            const tubeNo = getFiberTubeNo(fiber);
            const coreNo = getFiberTubeLocalCoreNo(fiber);
            if (
                !tubeNo ||
                !coreNo ||
                tubeNo < 1 ||
                coreNo < 1 ||
                tubeNo > sourceSpec.tubeCount ||
                coreNo > sourceSpec.coresPerTube
            ) {
                sourceOverflow += 1;
                return;
            }
            const slotKey = getDestSlotKey(tubeNo, coreNo);
            if (sourceCandidatesBySlot.has(slotKey)) {
                sourceOverflow += 1;
                return;
            }
            sourceCandidatesBySlot.set(slotKey, fiber);
        });
        transitionSourceSlots = sourceSlots.map((slot) => {
            const slotKey = getDestSlotKey(slot.tubeNo, slot.coreNo);
            const fiber = sourceCandidatesBySlot.get(slotKey) || null;
            const droppedFiber = !fiber ? droppedSourceBySlot.get(slotKey) : null;
            return {
                ...slot,
                fiber: fiber || null,
                droppedFiber: droppedFiber || null,
            };
        });
        transitionSourceOverflowCount = sourceOverflow;
        pruneTransitionCoreMap();

        const renderSourceMarkup = () => {
            if (!transitionSourceSlots.length) {
                return '<div class="small">No source layout configured.</div>';
            }
            const grouped = new Map();
            transitionSourceSlots.forEach((slot) => {
                if (!grouped.has(slot.tubeNo)) {
                    grouped.set(slot.tubeNo, []);
                }
                grouped.get(slot.tubeNo).push(slot);
            });
            return Array.from(grouped.entries())
                .map(([tubeNo, slots]) => {
                    const tubeToken = getTubeTokenData(tubeNo);
                    const isPinned =
                        parsePositiveTubeNo(transitionPinnedTubes.source) ===
                        tubeNo;
                    const rows = slots
                        .map((slot) => {
                            const sourceId = parsePositiveInt(slot?.fiber?.id);
                            const droppedId = parsePositiveInt(
                                slot?.droppedFiber?.id,
                            );
                            const isDropped = !sourceId && !!droppedId;
                            const sourceTubeNo = parsePositiveTubeNo(slot?.tubeNo);
                            const sourceAllowed =
                                !!sourceId &&
                                isSourceTubeAllowedByPin(sourceTubeNo);
                            const coreInfo = sourceId
                                ? getCoreTokenData(slot.fiber)
                                : isDropped
                                  ? getCoreTokenData(slot.droppedFiber)
                                : {
                                      colorLabel: getCoreSwatchByNumber(slot.coreNo)
                                          .label,
                                      colorValue: getCoreSwatchByNumber(slot.coreNo)
                                          .value,
                                  };
                            const sourceMeta = sourceId
                                ? formatFiberOptionText(slot.fiber, {
                                      includeCable: true,
                                  })
                                : isDropped
                                  ? "Dropped"
                                : "Empty source slot";
                            const displayCoreNo = sourceId
                                ? getFiberTubeLocalCoreNo(slot.fiber) || slot.coreNo
                                : isDropped
                                  ? getFiberTubeLocalCoreNo(slot.droppedFiber) ||
                                    slot.coreNo
                                : slot.coreNo;
                            const handleAttrs = sourceId
                                ? `${sourceAllowed ? 'draggable="true"' : 'draggable="false" aria-disabled="true"'} data-transition-source-id="${sourceId}" data-transition-source-tube="${sourceTubeNo || ""}" data-transition-core-color="${escapeHtml(
                                      coreInfo.colorValue,
                                  )}"`
                                : "disabled";
                            return `
                              <div class="continue-transition-core-row${
                                  sourceId
                                      ? ""
                                      : isDropped
                                        ? " is-dropped"
                                        : " is-empty"
                              }">
                                <div class="continue-transition-core-line" style="--core-color:${escapeHtml(
                                    coreInfo.colorValue,
                                )}">
                                  <span class="continue-transition-core-text">${escapeHtml(
                                      `Core ${displayCoreNo} [${coreInfo.colorLabel}]`,
                                  )}</span>
                                  <span class="continue-transition-core-meta">${escapeHtml(
                                      sourceMeta,
                                  )}</span>
                                </div>
                                <button type="button" class="continue-transition-core-handle continue-transition-core-handle--source${
                                    sourceAllowed ? "" : " is-pin-blocked"
                                }" ${handleAttrs}></button>
                              </div>
                            `;
                        })
                        .join("");
                    return `
                      <div class="continue-transition-tube${
                          isPinned ? " is-selected is-pinned" : ""
                      }" data-transition-tube-side="source" data-transition-tube-no="${tubeNo}">
                        <div class="continue-transition-tube-line" style="--tube-color:${escapeHtml(
                            tubeToken.colorValue,
                        )}" data-transition-tube-pin="source" data-transition-tube-no="${tubeNo}" role="button" tabindex="0" aria-pressed="${isPinned ? "true" : "false"}">
                          <span class="continue-transition-tube-title">${escapeHtml(
                              `Tube ${tubeNo} [${tubeToken.colorLabel}]`,
                          )}</span>
                          <span class="continue-transition-tube-count">${slots.length} cores${
                              isPinned ? " | pinned" : ""
                          }</span>
                        </div>
                        <div class="continue-transition-core-list">${rows}</div>
                      </div>
                    `;
                })
                .join("");
        };

        const renderDestMarkup = () => {
            const destSlots = buildSlotGrid(
                destSpec.tubeCount,
                destSpec.coresPerTube,
            );
            if (!destSlots.length) {
                return '<div class="small">No destination layout configured.</div>';
            }
            const grouped = new Map();
            destSlots.forEach((slot) => {
                if (!grouped.has(slot.tubeNo)) {
                    grouped.set(slot.tubeNo, []);
                }
                grouped.get(slot.tubeNo).push(slot);
            });
            return Array.from(grouped.entries())
                .map(([tubeNo, slots]) => {
                    const tubeToken = getTubeTokenData(tubeNo);
                    const isPinned =
                        parsePositiveTubeNo(transitionPinnedTubes.dest) ===
                        tubeNo;
                    const rows = slots
                        .map((slot) => {
                            const coreInfo = getCoreSwatchByNumber(slot.coreNo);
                            const key = getDestSlotKey(slot.tubeNo, slot.coreNo);
                            const destAllowed = isDestTubeAllowedByPin(
                                slot.tubeNo,
                            );
                            return `
                              <div class="continue-transition-core-row">
                                <div class="continue-transition-core-line" style="--core-color:${escapeHtml(
                                    coreInfo.value,
                                )}">
                                  <span class="continue-transition-core-text">${escapeHtml(
                                      `Core ${slot.coreNo} [${coreInfo.label}]`,
                                  )}</span>
                                  <span class="continue-transition-core-meta">${escapeHtml(
                                      `Tube ${slot.tubeNo} [${tubeToken.colorLabel}]`,
                                  )}</span>
                                </div>
                                <button type="button" class="continue-transition-core-handle continue-transition-core-handle--dest${
                                    destAllowed ? "" : " is-pin-blocked"
                                }" data-transition-dest-disabled="${
                                    destAllowed ? "0" : "1"
                                }" data-transition-dest-key="${escapeHtml(
                                    key,
                                )}" data-transition-dest-tube="${slot.tubeNo}" data-transition-dest-core="${slot.coreNo}"></button>
                              </div>
                            `;
                        })
                        .join("");
                    return `
                      <div class="continue-transition-tube${
                          isPinned ? " is-selected is-pinned" : ""
                      }" data-transition-tube-side="dest" data-transition-tube-no="${tubeNo}">
                        <div class="continue-transition-tube-line" style="--tube-color:${escapeHtml(
                            tubeToken.colorValue,
                        )}" data-transition-tube-pin="dest" data-transition-tube-no="${tubeNo}" role="button" tabindex="0" aria-pressed="${isPinned ? "true" : "false"}">
                          <span class="continue-transition-tube-title">${escapeHtml(
                              `Tube ${tubeNo} [${tubeToken.colorLabel}]`,
                          )}</span>
                          <span class="continue-transition-tube-count">${slots.length} cores${
                              isPinned ? " | pinned" : ""
                          }</span>
                        </div>
                        <div class="continue-transition-core-list">${rows}</div>
                      </div>
                    `;
                })
                .join("");
        };

        transitionSourceSide.innerHTML = renderSourceMarkup();
        transitionDestSide.innerHTML = renderDestMarkup();

        if (transitionSourceOverflowCount > 0) {
            setTransitionStatus(
                `Source layout is too small. ${transitionSourceOverflowCount} source core(s) have no slot.`,
                "danger",
            );
        } else if (!transitionCoreMap.size) {
            setTransitionStatus(
                "Drag from a source core handle (left) to a destination core handle (right).",
                "muted",
            );
        } else {
            setTransitionStatus(
                `${transitionCoreMap.size} core mapping(s) ready.`,
                "success",
            );
        }
        updateTransitionConnectedCount();

        const usedDestKeys = new Set();
        transitionCoreMap.forEach((mapped) => {
            usedDestKeys.add(getDestSlotKey(mapped.tubeNo, mapped.coreNo));
        });
        if (transitionBoard) {
            transitionBoard
                .querySelectorAll("[data-transition-source-id]")
                .forEach((handle) => {
                    const sourceId = parsePositiveInt(
                        handle.getAttribute("data-transition-source-id"),
                    );
                    handle.classList.toggle(
                        "is-connected",
                        !!sourceId && transitionCoreMap.has(sourceId),
                    );
                });
            transitionBoard
                .querySelectorAll("[data-transition-dest-key]")
                .forEach((handle) => {
                    const key = handle.getAttribute("data-transition-dest-key");
                    handle.classList.toggle(
                        "is-connected",
                        !!key && usedDestKeys.has(key),
                    );
                });
        }

        if (transitionMapList) {
            const rows = transitionSourceSlots
                .filter((slot) => {
                    const sourceId = parsePositiveInt(slot?.fiber?.id);
                    return !!sourceId && transitionCoreMap.has(sourceId);
                })
                .map((slot) => {
                    const sourceId = parsePositiveInt(slot?.fiber?.id);
                    const mapped = sourceId ? transitionCoreMap.get(sourceId) : null;
                    if (!sourceId || !slot.fiber || !mapped) {
                        return "";
                    }
                    const sourceLabel = formatFiberLabel(slot.fiber);
                    const destTube = getTubeTokenData(mapped.tubeNo);
                    const destCore = getCoreSwatchByNumber(mapped.coreNo);
                    return `
                      <div class="continue-transition-map-item">
                        <div class="continue-transition-map-item__source">${escapeHtml(
                            sourceLabel,
                        )}</div>
                        <div class="continue-transition-map-item__arrow">-></div>
                        <div class="continue-transition-map-item__dest">${escapeHtml(
                            `Tube ${mapped.tubeNo} [${destTube.colorLabel}] / Core ${mapped.coreNo} [${destCore.label}]`,
                        )}</div>
                        <button class="btn btn-inline btn-ghost" type="button" data-transition-remove-source="${sourceId}">Remove</button>
                      </div>
                    `;
                })
                .filter(Boolean);
            transitionMapList.innerHTML = rows.length
                ? rows.join("")
                : '<div class="small">No core mappings yet.</div>';
        }

        redrawTransitionLines();
    };

    const updateDropFiberOptions = () => {
        const fibers = getSelectedCableFibers();
        const previousSelected = dropPickerController.readSelectedFiberIds();
        const allowed = new Set(
            fibers
                .map((fiber) => Number(fiber?.id))
                .filter((id) => Number.isFinite(id) && id > 0),
        );
        const selected = previousSelected.filter((id) => allowed.has(id));
        dropPickerController.setFibers(fibers, selected);
        updateContinuationPolicyState();
    };

    const updateTransitionSourceCandidates = () => {
        const selectedCable = getSelectedCable();
        const fibers = getSelectedCableFibers();
        const dropped = getDropSelectedSet();
        transitionSpliceCandidates = sortFibersForTransition(
            ensureLocalFiberNumbers(
                fibers
                    .filter((fiber) => !dropped.has(Number(fiber?.id)))
                    .filter((fiber) =>
                        canAcceptConnection("FIBER", Number(fiber?.id), "FIBER"),
                    ),
            ),
        );
        const sourceSpec = resolveDefaultSourceSpec(
            transitionSpliceCandidates,
            selectedCable,
        );
        writeSourceCableLabel(selectedCable);
        writeSourceSpec(sourceSpec);
        if (!transitionDestSpecDirty) {
            writeDestSpec(sourceSpec);
        }
        renderTransitionManualMap();
    };

    const updateDropFields = () => {
        if (!dropFields || !dropToggle) {
            return;
        }
        dropFields.style.display = dropToggle.checked ? "grid" : "none";
    };

    const updateModeFields = () => {
        const isTransition = modeSelect?.value === "transition";
        if (transitionFields) {
            transitionFields.style.display = isTransition ? "grid" : "none";
        }
        if (isTransition) {
            renderTransitionManualMap();
        }
        if (startBtn) {
            startBtn.textContent = isTransition
                ? "Start Transition Route"
                : "Start Continue";
        }
        updateContinuationPolicyState();
    };

    const updateAllFiberOptions = () => {
        updateDropFiberOptions();
        updateTransitionSourceCandidates();
    };

    if (cableSelect) {
        cableSelect.onchange = () => {
            updateAllFiberOptions();
        };
    }
    if (modeSelect) {
        modeSelect.onchange = () => updateModeFields();
    }
    if (dropToggle) {
        dropToggle.onchange = () => {
            updateDropFields();
            updateContinuationPolicyState();
            updateTransitionSourceCandidates();
        };
    }
    const setTransitionMapping = (sourceId, tubeNo, coreNo) => {
        const parsedSourceId = parsePositiveInt(sourceId);
        const parsedTubeNo = parsePositiveTubeNo(tubeNo);
        const parsedCoreNo = parsePositiveInt(coreNo);
        if (!parsedSourceId || !parsedTubeNo || !parsedCoreNo) {
            return;
        }
        const sourceTubeNo = getSourceTubeNoById(parsedSourceId);
        if (!isSourceTubeAllowedByPin(sourceTubeNo)) {
            return;
        }
        if (!isDestTubeAllowedByPin(parsedTubeNo)) {
            return;
        }
        transitionCoreMap.delete(parsedSourceId);
        Array.from(transitionCoreMap.entries()).forEach(([otherSourceId, mapped]) => {
            if (
                Number(otherSourceId) !== parsedSourceId &&
                parsePositiveTubeNo(mapped?.tubeNo) === parsedTubeNo &&
                parsePositiveInt(mapped?.coreNo) === parsedCoreNo
            ) {
                transitionCoreMap.delete(otherSourceId);
            }
        });
        transitionCoreMap.set(parsedSourceId, {
            tubeNo: parsedTubeNo,
            coreNo: parsedCoreNo,
        });
        renderTransitionManualMap();
    };

    const clearTransitionMappings = () => {
        transitionCoreMap = new Map();
        renderTransitionManualMap();
    };

    const autoConnectTransitionMappings = () => {
        const destSpec = readDestSpec();
        const destSlots = buildSlotGrid(
            destSpec.tubeCount,
            destSpec.coresPerTube,
        ).filter((slot) => isDestTubeAllowedByPin(slot?.tubeNo));
        const sourceSlots = transitionSourceSlots.filter((slot) =>
            parsePositiveInt(slot?.fiber?.id) &&
            isSourceTubeAllowedByPin(slot?.tubeNo),
        );
        transitionCoreMap = new Map();
        const pairCount = Math.min(destSlots.length, sourceSlots.length);
        for (let index = 0; index < pairCount; index += 1) {
            const sourceId = parsePositiveInt(sourceSlots[index]?.fiber?.id);
            if (!sourceId) {
                continue;
            }
            transitionCoreMap.set(sourceId, {
                tubeNo: destSlots[index].tubeNo,
                coreNo: destSlots[index].coreNo,
            });
        }
        renderTransitionManualMap();
    };

    const clearTransitionDropTargets = () => {
        if (!transitionBoard) {
            return;
        }
        transitionBoard
            .querySelectorAll(".continue-transition-core-handle--dest.is-drop-target")
            .forEach((handle) => handle.classList.remove("is-drop-target"));
    };

    const toggleTransitionPinnedTube = (side, tubeNo) => {
        const normalizedSide = normalizeTransitionTubeSide(side);
        const parsedTubeNo = parsePositiveTubeNo(tubeNo);
        if (!normalizedSide || !parsedTubeNo) {
            return;
        }
        const current = parsePositiveTubeNo(transitionPinnedTubes[normalizedSide]);
        transitionPinnedTubes[normalizedSide] =
            current === parsedTubeNo ? null : parsedTubeNo;
        renderTransitionManualMap();
    };

    if (destTubesInput) {
        destTubesInput.oninput = () => {
            transitionDestSpecDirty = true;
            renderTransitionManualMap();
        };
    }
    if (destCoresInput) {
        destCoresInput.oninput = () => {
            transitionDestSpecDirty = true;
            renderTransitionManualMap();
        };
    }
    if (transitionMapAutoBtn) {
        transitionMapAutoBtn.onclick = (event) => {
            event.preventDefault();
            autoConnectTransitionMappings();
        };
    }
    if (transitionMapClearBtn) {
        transitionMapClearBtn.onclick = (event) => {
            event.preventDefault();
            clearTransitionMappings();
        };
    }
    if (transitionMapList) {
        transitionMapList.addEventListener("click", (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const removeBtn = target?.closest("[data-transition-remove-source]");
            if (!removeBtn) {
                return;
            }
            const sourceId = parsePositiveInt(
                removeBtn.getAttribute("data-transition-remove-source"),
            );
            if (!sourceId) {
                return;
            }
            transitionCoreMap.delete(sourceId);
            renderTransitionManualMap();
        });
    }
    if (transitionBoard) {
        transitionBoard.addEventListener("click", (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const pinTarget = target?.closest("[data-transition-tube-pin]");
            if (!(pinTarget instanceof HTMLElement)) {
                return;
            }
            const side = pinTarget.getAttribute("data-transition-tube-pin");
            const tubeNo = pinTarget.getAttribute("data-transition-tube-no");
            event.preventDefault();
            toggleTransitionPinnedTube(side, tubeNo);
        });
        transitionBoard.addEventListener("keydown", (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const pinTarget = target?.closest("[data-transition-tube-pin]");
            if (!(pinTarget instanceof HTMLElement)) {
                return;
            }
            const key = String(event.key || "").toLowerCase();
            if (key !== "enter" && key !== " ") {
                return;
            }
            const side = pinTarget.getAttribute("data-transition-tube-pin");
            const tubeNo = pinTarget.getAttribute("data-transition-tube-no");
            event.preventDefault();
            toggleTransitionPinnedTube(side, tubeNo);
        });
        transitionBoard.addEventListener("dragstart", (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const sourceHandle = target?.closest("[data-transition-source-id]");
            if (!(sourceHandle instanceof HTMLElement)) {
                return;
            }
            const sourceId = parsePositiveInt(
                sourceHandle.getAttribute("data-transition-source-id"),
            );
            if (!sourceId) {
                return;
            }
            const sourceTubeNo = parsePositiveTubeNo(
                sourceHandle.getAttribute("data-transition-source-tube"),
            );
            if (!isSourceTubeAllowedByPin(sourceTubeNo)) {
                event.preventDefault();
                return;
            }
            transitionDragSourceId = sourceId;
            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = "copy";
                event.dataTransfer.setData("text/plain", String(sourceId));
            }
        });
        transitionBoard.addEventListener("dragover", (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const destHandle = target?.closest("[data-transition-dest-key]");
            if (!(destHandle instanceof HTMLElement)) {
                return;
            }
            const destTubeNo = parsePositiveTubeNo(
                destHandle.getAttribute("data-transition-dest-tube"),
            );
            if (!isDestTubeAllowedByPin(destTubeNo)) {
                clearTransitionDropTargets();
                return;
            }
            event.preventDefault();
            clearTransitionDropTargets();
            destHandle.classList.add("is-drop-target");
        });
        transitionBoard.addEventListener("drop", (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const destHandle = target?.closest("[data-transition-dest-key]");
            if (!(destHandle instanceof HTMLElement)) {
                return;
            }
            event.preventDefault();
            clearTransitionDropTargets();
            const sourceId =
                transitionDragSourceId ||
                parsePositiveInt(event.dataTransfer?.getData("text/plain"));
            const tubeNo = parsePositiveTubeNo(
                destHandle.getAttribute("data-transition-dest-tube"),
            );
            const coreNo = parsePositiveInt(
                destHandle.getAttribute("data-transition-dest-core"),
            );
            if (!sourceId || !tubeNo || !coreNo) {
                return;
            }
            if (!isDestTubeAllowedByPin(tubeNo)) {
                return;
            }
            setTransitionMapping(sourceId, tubeNo, coreNo);
        });
        transitionBoard.addEventListener("dragend", () => {
            clearTransitionDropTargets();
            transitionDragSourceId = null;
        });
    }
    {
        const removeFns = [];
        const onResize = () => redrawTransitionLines();
        window.addEventListener("resize", onResize);
        removeFns.push(() => window.removeEventListener("resize", onResize));
        if (transitionSourceSide) {
            const onScroll = () => redrawTransitionLines();
            transitionSourceSide.addEventListener("scroll", onScroll);
            removeFns.push(() =>
                transitionSourceSide.removeEventListener("scroll", onScroll),
            );
        }
        if (transitionDestSide) {
            const onScroll = () => redrawTransitionLines();
            transitionDestSide.addEventListener("scroll", onScroll);
            removeFns.push(() =>
                transitionDestSide.removeEventListener("scroll", onScroll),
            );
        }
        removeTransitionBoardHandlers = () => {
            removeFns.forEach((fn) => fn());
        };
    }

    updateDropFields();
    updateModeFields();
    updateAllFiberOptions();

    const continueShortcutHandler = (event) => {
        if (!formModal?.classList.contains("is-open")) {
            return;
        }
        if (actionModal?.classList.contains("is-open")) {
            return;
        }
        if (!startBtn || !startBtn.isConnected || startBtn.disabled) {
            return;
        }
        const isSubmitShortcut =
            (event.ctrlKey || event.metaKey) &&
            !event.altKey &&
            String(event.key || "").toLowerCase() === "enter";
        if (!isSubmitShortcut) {
            return;
        }
        event.preventDefault();
        startBtn.click();
    };
    document.addEventListener("keydown", continueShortcutHandler);
    removeContinueShortcut = () => {
        document.removeEventListener("keydown", continueShortcutHandler);
    };

    if (cancelBtn) {
        cancelBtn.onclick = () => closeFormModal();
    }

    if (startBtn) {
        startBtn.onclick = async () => {
            const cableId = Number(cableSelect?.value || "");
            const cable = cables.find((item) => Number(item.id) === cableId);
            if (!cable) {
                await showAlert("Select a cable to continue.", {
                    title: "Missing cable",
                    tone: "info",
                });
                return;
            }

            let drop = null;
            if (dropToggle?.checked) {
                if (!closures.length) {
                    await showAlert("Add a box first, then select cores to drop.", {
                        title: "No box available",
                        tone: "danger",
                        confirmText: "OK",
                    });
                    return;
                }
                const closureId = Number(closureSelect?.value || "");
                if (!closureId) {
                    await showAlert("Select the box where dropped cores should be placed.", {
                        title: "Missing box",
                        tone: "info",
                    });
                    return;
                }
                const selectedFiberRows =
                    dropPickerController.readSelectedFiberRows();
                if (!selectedFiberRows.length) {
                    await showAlert("Select at least one core to drop.", {
                        title: "Missing cores",
                        tone: "info",
                    });
                    return;
                }
                const dropCandidateFibers = ensureLocalFiberNumbers(
                    getSelectedCableFibers(),
                );
                const resolvedDropFiberIds = resolveContinuationDropFiberIds(
                    selectedFiberRows,
                    dropCandidateFibers,
                );
                if (!resolvedDropFiberIds.length) {
                    await showAlert(
                        "Could not resolve selected cores. Please re-select cores and try again.",
                        {
                            title: "Missing cores",
                            tone: "danger",
                        },
                    );
                    return;
                }
                const closure = closures.find(
                    (item) => Number(item.id) === closureId,
                );
                drop = {
                    closureId,
                    closureLabel: closure
                        ? formatClosureLabel(closure)
                        : `Box ${closureId}`,
                    fiberIds: Array.from(new Set(resolvedDropFiberIds)),
                };
            }

            if (modeSelect?.value === "transition") {
                if (!spliceClosures.length) {
                    await showAlert(
                        "Add an FSSB or FCSB box in this asset to perform transition splicing.",
                        {
                            title: "No splice box",
                            tone: "danger",
                            confirmText: "OK",
                        },
                    );
                    return;
                }

                const spliceClosureId = Number(spliceClosureSelect?.value || "");
                if (!spliceClosureId) {
                    await showAlert("Select the splice box for the transition.", {
                        title: "Missing splice box",
                        tone: "info",
                    });
                    return;
                }
                const spliceClosure = spliceClosures.find(
                    (item) => Number(item.id) === spliceClosureId,
                );
                if (
                    !spliceClosure ||
                    !getClosureTypeInfo(spliceClosure.type).allowSplice
                ) {
                    await showAlert(
                        "Selected box does not allow splicing. Use FSSB or FCSB.",
                        {
                            title: "Invalid splice box",
                            tone: "danger",
                            confirmText: "OK",
                        },
                    );
                    return;
                }

                if (transitionSourceOverflowCount > 0) {
                    await showAlert(
                        `Source layout is too small for all available source cores. Increase source tubes/cores first (${transitionSourceOverflowCount} core(s) missing).`,
                        {
                            title: "Source layout too small",
                            tone: "info",
                            confirmText: "OK",
                        },
                    );
                    return;
                }

                if (!transitionCoreMap.size) {
                    await showAlert(
                        "Connect at least one source core to a destination core first.",
                        {
                            title: "Missing core mappings",
                            tone: "info",
                        },
                    );
                    return;
                }

                const dropSet = new Set(drop?.fiberIds || []);
                const availableFibers = getAvailableDropFibersForContinuation(
                    cable,
                    closures,
                )
                    .filter((fiber) => !dropSet.has(Number(fiber?.id)))
                    .filter((fiber) =>
                        canAcceptConnection("FIBER", Number(fiber?.id), "FIBER"),
                    );
                const byId = new Map(
                    availableFibers.map((fiber) => [Number(fiber.id), fiber]),
                );
                const destSpec = readDestSpec();
                const normalizedCoreMap = {};
                const sourceFibers = [];
                const missingSources = [];
                const duplicateDestinations = new Set();
                const seenDestinations = new Set();

                Array.from(transitionCoreMap.entries()).forEach(
                    ([sourceIdRaw, mapped]) => {
                        const sourceId = parsePositiveInt(sourceIdRaw);
                        if (!sourceId) {
                            return;
                        }
                        const fiber = byId.get(sourceId);
                        if (!fiber) {
                            missingSources.push(`Source core ${sourceId}`);
                            return;
                        }
                        const destTubeNo = parsePositiveTubeNo(mapped?.tubeNo);
                        const destCoreNo = parsePositiveInt(mapped?.coreNo);
                        if (
                            !destTubeNo ||
                            !destCoreNo ||
                            destTubeNo > destSpec.tubeCount ||
                            destCoreNo > destSpec.coresPerTube
                        ) {
                            missingSources.push(formatFiberLabel(fiber));
                            return;
                        }
                        const destKey = getDestSlotKey(destTubeNo, destCoreNo);
                        if (seenDestinations.has(destKey)) {
                            duplicateDestinations.add(destKey);
                            return;
                        }
                        seenDestinations.add(destKey);
                        normalizedCoreMap[sourceId] = {
                            tube_no: destTubeNo,
                            core_no: destCoreNo,
                        };
                        sourceFibers.push({
                            id: Number(fiber.id),
                            tube_no: fiber.tube_no,
                            tube_id: fiber.tube_id,
                            fiber_no: fiber.fiber_no,
                            local_no: fiber.local_no,
                            color: fiber.color,
                            cable_id: fiber.cable_id,
                            cable_name:
                                fiber.cable_name ||
                                cable.name ||
                                formatCableFallbackName(cable.id),
                        });
                    },
                );

                if (missingSources.length) {
                    const preview = missingSources
                        .slice(0, 4)
                        .map((label) => `- ${label}`)
                        .join("\n");
                    const suffix =
                        missingSources.length > 4
                            ? `\n...and ${missingSources.length - 4} more`
                            : "";
                    await showAlert(
                        `One or more mapped source cores are no longer available:\n${preview}${suffix}`,
                        {
                            title: "Source cores changed",
                            tone: "danger",
                            confirmText: "OK",
                        },
                    );
                    return;
                }

                if (duplicateDestinations.size) {
                    const duplicateList = Array.from(duplicateDestinations)
                        .slice(0, 6)
                        .map((token) => {
                            const [tubeNo, coreNo] = token.split(":");
                            return `Tube ${tubeNo} / Core ${coreNo}`;
                        })
                        .join(", ");
                    await showAlert(
                        `Each destination core can be used once. Duplicate targets: ${duplicateList}`,
                        {
                            title: "Duplicate destination cores",
                            tone: "info",
                            confirmText: "OK",
                        },
                    );
                    return;
                }

                if (!sourceFibers.length) {
                    await showAlert(
                        "Connect at least one valid source core before starting transition routing.",
                        {
                            title: "Missing source cores",
                            tone: "info",
                        },
                    );
                    return;
                }

                pendingCableTransition = {
                    sourceCableId: cable.id,
                    sourceCableName: cable.name || formatCableFallbackName(cable.id),
                    sourceTubeCount: Number(cable.tube_count) || null,
                    sourceFiberCount: Number(cable.fiber_count) || null,
                    from: {
                        type,
                        id: Number(asset.id),
                    },
                    drop,
                    splice: {
                        closureId: spliceClosureId,
                        closureLabel: formatClosureLabel(spliceClosure),
                        sourceFiberIds: sourceFibers.map((fiber) =>
                            Number(fiber.id),
                        ),
                        sourceFibers,
                        mappingMode: "drag_connect",
                        coreMap: normalizedCoreMap,
                        sourceSpec: readSourceSpec(),
                        destSpec,
                    },
                };

                cleanupContinueSetup();
                closeFormModal({ skipOnClose: true });
                beginCableFromAsset(kind, asset.id, {
                    transition: pendingCableTransition,
                });
                return;
            }

            const continuationReport = getSelectedCablePolicyReport();
            const passThroughFiberCount = Math.max(
                0,
                Number(continuationReport?.eligibleFibers?.length || 0) -
                    Number(drop?.fiberIds?.length || 0),
            );
            if (passThroughFiberCount === 0) {
                const shouldContinue = await confirmAction(
                    "This route will extend the cable physically, but no cores will continue downstream from this asset.",
                    {
                        title: "No downstream cores",
                        confirmText: "Continue anyway",
                        cancelText: "Back",
                        tone: "info",
                        eyebrow: "Core continuity",
                    },
                );
                if (!shouldContinue) {
                    return;
                }
            }

            pendingCableContinuation = {
                cableId: cable.id,
                cableName: cable.name || formatCableFallbackName(cable.id),
                tubeCount: Number(cable.tube_count) || null,
                fiberCount: Number(cable.fiber_count) || null,
                from: {
                    type,
                    id: Number(asset.id),
                },
                drop,
                policy: {
                    passThroughFiberCount,
                    heldLocalFiberCount: Number(
                        continuationReport?.heldLocalFibers?.length || 0,
                    ),
                },
            };

            cleanupContinueSetup();
            closeFormModal({ skipOnClose: true });
            beginCableFromAsset(kind, asset.id, {
                continuation: pendingCableContinuation,
            });
        };
    }
}

function assetHasIncomingCable(asset, type) {
    if (!asset || !type) {
        return false;
    }
    return getContinuableCablesForAsset(asset, type).length > 0;
}

function beginCableFromAsset(kind, id, options = {}) {
    if (!kind || !id) {
        return;
    }
    if (options?.transition) {
        pendingCableTransition = options.transition;
        pendingCableContinuation = null;
    } else if (options?.continuation) {
        pendingCableContinuation = options.continuation;
        pendingCableTransition = null;
    } else {
        pendingCableContinuation = null;
        pendingCableTransition = null;
    }
    const normalized = kind.toLowerCase();
    setTool("cable");
    cableStart = { kind: normalized, id };
    cableEnd = null;
    const coords = getAssetCoordinates(normalized, id);
    cableRoute = coords ? [coords] : [];
    if (coords) {
        updateTempRoute();
    }
    const startLabel = formatAssetLabel(normalized, id);
    renderForm(
        `<div class="small">Selected tool: <b>Cable</b></div><div class="small">Start locked to <b>${escapeHtml(
            startLabel,
        )}</b>. Click route points, then click the end asset.</div>`,
    );
    cableForm();
}

function pickAssetFromClick(e) {
    const layers = getAllAssetQueryLayers();
    if (!layers.length) return null;
    const features = map.queryRenderedFeatures(e.point, { layers });
    if (!features.length) return null;
    const f = features[0];
    return {
        kind: f.properties.kind.toLowerCase(),
        id: Number(f.properties.id),
    };
}

function pickAssetFromClickForSelection(e) {
    const layers = getAllAssetQueryLayers();
    if (!layers.length) return null;
    const features = map.queryRenderedFeatures(e.point, { layers });
    if (features.length) {
        const f = features[0];
        return {
            kind: f.properties.kind.toLowerCase(),
            id: Number(f.properties.id),
        };
    }
    const buffer = 6;
    const min = [e.point.x - buffer, e.point.y - buffer];
    const max = [e.point.x + buffer, e.point.y + buffer];
    const box = [min, max];
    const buffered = map.queryRenderedFeatures(box, { layers });
    if (!buffered.length) return null;
    const f = buffered[0];
    return {
        kind: f.properties.kind.toLowerCase(),
        id: Number(f.properties.id),
    };
}

function startAssetMove(e) {
    if (tool !== "move") {
        return;
    }
    const button = e?.originalEvent?.button;
    if (Number.isFinite(button) && button !== 0) {
        return;
    }
    const picked = pickAssetFromClick(e);
    if (!picked) {
        return;
    }
    const startCoords = getAssetCoordinates(picked.kind, picked.id);
    if (!startCoords) {
        return;
    }
    moveDrag = {
        kind: picked.kind,
        id: picked.id,
        startCoords: [...startCoords],
    };
    map.dragPan.disable();
    map.getCanvas().style.cursor = "grabbing";
    map.on("mousemove", dragAssetMove);
    map.once("mouseup", endAssetMove);
    map.once("touchend", endAssetMove);
    e.preventDefault();
}

function dragAssetMove(e) {
    if (!moveDrag) {
        return;
    }
    updateAssetCoordinates(
        moveDrag.kind,
        moveDrag.id,
        [e.lngLat.lng, e.lngLat.lat],
    );
}

async function endAssetMove() {
    if (!moveDrag) {
        return;
    }
    const { kind, id, startCoords } = moveDrag;
    map.off("mousemove", dragAssetMove);
    map.dragPan.enable();
    map.getCanvas().style.cursor = tool === "move" ? "grab" : "";
    const coords = getAssetCoordinates(kind, id);
    if (!coords) {
        moveDrag = null;
        return;
    }
    try {
        await api(`/api/${ASSET_LAYER_KEYS[kind]}/${id}`, "PATCH", {
            lng: coords[0],
            lat: coords[1],
        });
        await loadFeatures();
        await ensureLayers();
    } catch (err) {
        console.error(err);
        updateAssetCoordinates(kind, id, startCoords);
        await showAlert("Failed to move this asset.", {
            title: "Move failed",
            tone: "danger",
            confirmText: "OK",
        });
    } finally {
        moveDrag = null;
    }
}

function pickSiteFromClick(e) {
    const layers = getAssetLayersForQuery("site");
    if (!layers.length) {
        return null;
    }
    const features = map.queryRenderedFeatures(e.point, { layers });
    if (!features.length) return null;
    const f = features[0];
    return { id: Number(f.properties.id) };
}

function pickManholeFromClick(e) {
    const layers = getAssetLayersForQuery("manhole");
    if (!layers.length) {
        return null;
    }
    const features = map.queryRenderedFeatures(e.point, { layers });
    if (!features.length) return null;
    const f = features[0];
    return { id: Number(f.properties.id) };
}

function pickTowerFromClick(e) {
    const layers = getAssetLayersForQuery("tower");
    if (!layers.length) {
        return null;
    }
    const features = map.queryRenderedFeatures(e.point, { layers });
    if (!features.length) return null;
    const f = features[0];
    return { id: Number(f.properties.id) };
}

function pickBuildingFromClick(e) {
    const layers = getAssetLayersForQuery("building");
    if (!layers.length) {
        return null;
    }
    const features = map.queryRenderedFeatures(e.point, { layers });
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

const handleMapClick = async (e) => {
    if (tool === "bulk-delete") {
        const picked = pickAssetFromClickForSelection(e);
        if (picked) {
            toggleBulkSelection(picked.kind, picked.id);
        }
        return;
    }
    if (tool === "bulk-add") {
        if (!bulkAddType) {
            openBulkAddQuickPicker();
            return;
        }
        assetCreateForm(bulkAddType, e.lngLat, { keepTool: true });
        return;
    }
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
                    const tower = pickTowerFromClick(e);
                    if (tower) {
                        loadTowerDetails(tower.id);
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
            }
        return;
    }

    if (tool === "move") {
        return;
    }

    if (
        tool === "site" ||
        tool === "manhole" ||
        tool === "tower" ||
        tool === "building"
    ) {
        assetCreateForm(tool, e.lngLat);
        return;
    }

    if (tool === "cable") {
        const picked = pickAssetFromClick(e);

        if (picked) {
            if (!cableStart) {
                if (
                    pendingCableJob &&
                    (pendingCableJob.start.type !== picked.kind.toUpperCase() ||
                        pendingCableJob.start.id !== picked.id)
                ) {
                    await showAlert("Start from the assigned asset to continue.", {
                        title: "Distribution routing",
                        tone: "info",
                        confirmText: "OK",
                    });
                    return;
                }
                cableStart = picked;
                const startCoords =
                    getAssetCoordinates(picked.kind, picked.id) || [
                        e.lngLat.lng,
                        e.lngLat.lat,
                    ];
                cableRoute = [startCoords];
                updateTempRoute();
                cableForm();
                return;
            }
            if (cableStart && !cableEnd) {
                if (
                    pendingCableJob &&
                    (pendingCableJob.end.type !== picked.kind.toUpperCase() ||
                        pendingCableJob.end.id !== picked.id)
                ) {
                    await showAlert(
                        `Select ${pendingCableJob.endLabel} to finish this route.`,
                        {
                            title: "Distribution routing",
                            tone: "info",
                            confirmText: "OK",
                        },
                    );
                    return;
                }
                cableEnd = picked;
                const endCoords =
                    getAssetCoordinates(picked.kind, picked.id) || [
                        e.lngLat.lng,
                        e.lngLat.lat,
                    ];
                cableRoute.push(endCoords);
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
};

const handleMapDoubleClick = (e) => {
    if (tool !== "cable") return;
    e.preventDefault();
    if (cableStart && !cableEnd) cableForm();
};

const handleMapContextMenu = (e) => {
    if (!tool) return;
    if (
        tool === "cable" &&
        cableStart &&
        !cableEnd &&
        cableRoute.length > 1
    ) {
        e.preventDefault();
        cableRoute.pop();
        updateTempRoute();
        cableForm();
        return;
    }
    e.preventDefault();
    setTool(null);
};

const handleMapLoad = async () => {
    await loadFeatures();
    await ensureLayers();
    applyLayerVisibility();
    syncClusterRadiusForZoom(map.getZoom(), { force: true });
    if (!isCabinetStandalone) {
        focusMapOnFirstCreatedSite();
    }
    bindHoverPopups();
    startCableArrowAnimation();
    setTool(null);
    clearDetails();
    scheduleMapResize();
    if (isCabinetStandalone && cabinetAssetId > 0) {
        if (cabinetAssetType === "tower") {
            await loadTowerCabinet(cabinetAssetId);
        } else if (cabinetAssetType === "building") {
            await loadBuildingCabinet(cabinetAssetId);
        } else if (cabinetAssetType === "manhole") {
            await loadManholeCabinet(cabinetAssetId);
        } else {
            await loadSiteDetails(cabinetAssetId);
            const mode = getSiteCabinetViewMode();
            openCabinetModal(currentSite, mode);
        }
        if (cabinetView === "splice" && spliceClosureId > 0) {
            openCabinetSpliceView(spliceClosureId, cabinetAssetType);
        }
    }
};

bindMapPointerEvents({
    map,
    onClick: handleMapClick,
    onMouseDown: startAssetMove,
    onTouchStart: startAssetMove,
    onDoubleClick: handleMapDoubleClick,
    onContextMenu: handleMapContextMenu,
});

bindMapLifecycleEvents({
    map,
    onZoom: () => {
        syncClusterRadiusForZoom(map.getZoom());
    },
    onLoad: async () => {
        await handleMapLoad();
    },
});
