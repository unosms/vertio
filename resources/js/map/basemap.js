export const BASEMAP_MODE_STREETS = "streets";
export const BASEMAP_MODE_SATELLITE_ESRI = "satellite-esri";
export const BASEMAP_MODE_SATELLITE_ESRI_LABELS = "satellite-esri-labels";
export const BASEMAP_MODE_SATELLITE_STREETS_MAPBOX =
    "satellite-streets-mapbox";

const ESRI_IMAGERY_MAX_ZOOM = 19;
const ESRI_REFERENCE_MAX_ZOOM = 16;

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
                attribution: "\u00A9 OpenStreetMap contributors",
            },
        },
        layers: [{ id: "osm", type: "raster", source: "osm" }],
    };
}

function satelliteEsriStyle() {
    return {
        version: 8,
        sources: {
            esri: {
                type: "raster",
                tiles: [
                    "https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}",
                ],
                tileSize: 256,
                maxzoom: ESRI_IMAGERY_MAX_ZOOM,
                attribution: "Tiles \u00A9 Esri",
            },
        },
        layers: [{ id: "esri", type: "raster", source: "esri" }],
    };
}

function satelliteEsriLabelsStyle() {
    return {
        version: 8,
        sources: {
            esri: {
                type: "raster",
                tiles: [
                    "https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}",
                ],
                tileSize: 256,
                maxzoom: ESRI_IMAGERY_MAX_ZOOM,
                attribution: "Tiles \u00A9 Esri",
            },
            esri_labels: {
                type: "raster",
                tiles: [
                    "https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}",
                ],
                tileSize: 256,
                maxzoom: ESRI_REFERENCE_MAX_ZOOM,
                attribution: "Labels \u00A9 Esri",
            },
            esri_roads: {
                type: "raster",
                tiles: [
                    "https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}",
                ],
                tileSize: 256,
                maxzoom: ESRI_REFERENCE_MAX_ZOOM,
                attribution: "Roads \u00A9 Esri",
            },
        },
        layers: [
            { id: "esri", type: "raster", source: "esri" },
            { id: "esri_roads", type: "raster", source: "esri_roads" },
            { id: "esri_labels", type: "raster", source: "esri_labels" },
        ],
    };
}

function satelliteStreetsMapboxStyle(token) {
    return `https://api.mapbox.com/styles/v1/mapbox/satellite-streets-v12?access_token=${encodeURIComponent(
        token,
    )}`;
}

export function getMapboxToken() {
    return String(document.body?.dataset?.mapboxToken || "").trim();
}

export function getAvailableBasemapModes() {
    const modes = [
        BASEMAP_MODE_STREETS,
        BASEMAP_MODE_SATELLITE_ESRI,
        BASEMAP_MODE_SATELLITE_ESRI_LABELS,
    ];
    if (getMapboxToken()) {
        modes.push(BASEMAP_MODE_SATELLITE_STREETS_MAPBOX);
    }
    return modes;
}

export function normalizeBasemapMode(mode) {
    const modes = getAvailableBasemapModes();
    return modes.includes(mode) ? mode : modes[0];
}

export function getBasemapLabel(mode) {
    if (mode === BASEMAP_MODE_SATELLITE_ESRI) {
        return "Satellite (Esri)";
    }
    if (mode === BASEMAP_MODE_SATELLITE_ESRI_LABELS) {
        return "Satellite + Labels (Free)";
    }
    if (mode === BASEMAP_MODE_SATELLITE_STREETS_MAPBOX) {
        return "Satellite Streets (Mapbox)";
    }
    return "Streets";
}

export function getBasemapStyle(mode) {
    const normalized = normalizeBasemapMode(mode);
    if (normalized === BASEMAP_MODE_SATELLITE_ESRI) {
        return satelliteEsriStyle();
    }
    if (normalized === BASEMAP_MODE_SATELLITE_ESRI_LABELS) {
        return satelliteEsriLabelsStyle();
    }
    if (normalized === BASEMAP_MODE_SATELLITE_STREETS_MAPBOX) {
        const token = getMapboxToken();
        if (token) {
            return satelliteStreetsMapboxStyle(token);
        }
        return satelliteEsriStyle();
    }
    return streetsStyle();
}

export function getNextBasemapMode(currentMode) {
    const modes = getAvailableBasemapModes();
    const index = modes.indexOf(currentMode);
    const safeIndex = index >= 0 ? index : 0;
    return modes[(safeIndex + 1) % modes.length];
}
