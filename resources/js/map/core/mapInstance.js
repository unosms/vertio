import maplibregl from "maplibre-gl";

export function createMapInstance(options = {}) {
    const {
        container = "map",
        style,
        center,
        zoom,
        navigationPosition = "top-right",
    } = options;
    const map = new maplibregl.Map({
        container,
        style,
        center,
        zoom,
    });
    map.addControl(new maplibregl.NavigationControl(), navigationPosition);
    return map;
}

export function createHoverPopup(options = {}) {
    return new maplibregl.Popup({
        closeButton: false,
        closeOnClick: false,
        className: "hover-popup",
        ...options,
    });
}

export function getTraceStudioElements(root = document) {
    return {
        traceStudio: root.getElementById("trace-studio"),
        traceStudioTitle: root.getElementById("trace-studio-title"),
        traceStudioSubtitle: root.getElementById("trace-studio-subtitle"),
        traceStudioSummary: root.getElementById("trace-studio-summary"),
        traceStudioBody: root.getElementById("trace-studio-body"),
        traceStudioClose: root.getElementById("trace-studio-close"),
        traceStudioClear: root.getElementById("trace-studio-clear"),
        traceStudioFit: root.getElementById("trace-studio-fit"),
    };
}

