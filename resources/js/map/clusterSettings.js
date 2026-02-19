export const MAX_MAP_ZOOM = 24;
export const DEFAULT_MERGE_THRESHOLDS = [
    { zoomMin: 0, zoomMax: 6, clusterRadiusPx: 90 },
    { zoomMin: 6, zoomMax: 10, clusterRadiusPx: 60 },
    { zoomMin: 10, zoomMax: 14, clusterRadiusPx: 35 },
    { zoomMin: 14, zoomMax: 24, clusterRadiusPx: 0 },
];
export const DEFAULT_CLUSTER_DISABLE_ZOOM = 14;
export const CLUSTER_THRESHOLDS_STORAGE_KEY = "fiber-cluster-thresholds";
export const CLUSTER_DISABLE_ZOOM_STORAGE_KEY = "fiber-cluster-disable-zoom";
export const CLUSTER_RADIUS_MIN = 0;
export const CLUSTER_RADIUS_MAX = 200;
export const CLUSTER_RADIUS_STEP = 5;
export const DEFAULT_CLUSTER_RADIUS = 90;

export function validateMergeThresholds(
    thresholds,
    maxZoom = MAX_MAP_ZOOM,
) {
    if (!Array.isArray(thresholds) || thresholds.length === 0) {
        throw new Error("mergeThresholds must be a non-empty array.");
    }
    const normalized = thresholds.map((entry, index) => {
        const zoomMin = Number(entry.zoomMin);
        const zoomMax = Number(entry.zoomMax);
        const clusterRadiusPx = Number(entry.clusterRadiusPx);
        if (!Number.isFinite(zoomMin) || !Number.isFinite(zoomMax)) {
            throw new Error(
                `mergeThresholds[${index}] must include numeric zoomMin and zoomMax.`,
            );
        }
        if (zoomMax <= zoomMin) {
            throw new Error(
                `mergeThresholds[${index}] has zoomMax <= zoomMin.`,
            );
        }
        if (!Number.isFinite(clusterRadiusPx) || clusterRadiusPx < 0) {
            throw new Error(
                `mergeThresholds[${index}] must include a non-negative clusterRadiusPx.`,
            );
        }
        return { zoomMin, zoomMax, clusterRadiusPx };
    });
    normalized.sort((a, b) => a.zoomMin - b.zoomMin);
    if (normalized[0].zoomMin > 0) {
        throw new Error("mergeThresholds must cover zoom range starting at 0.");
    }
    for (let i = 1; i < normalized.length; i += 1) {
        const prev = normalized[i - 1];
        const curr = normalized[i];
        if (curr.zoomMin < prev.zoomMax) {
            throw new Error(
                `mergeThresholds overlap between ${prev.zoomMin}-${prev.zoomMax} and ${curr.zoomMin}-${curr.zoomMax}.`,
            );
        }
        if (curr.zoomMin > prev.zoomMax) {
            throw new Error(
                `mergeThresholds missing coverage between ${prev.zoomMax} and ${curr.zoomMin}.`,
            );
        }
    }
    const last = normalized[normalized.length - 1];
    if (last.zoomMax < maxZoom) {
        throw new Error(
            `mergeThresholds must cover zoom range up to ${maxZoom}.`,
        );
    }
    return normalized;
}

export function getClusterRadiusForZoom(
    zoom,
    thresholds,
    maxZoom = MAX_MAP_ZOOM,
) {
    const safeZoom = Math.max(0, Math.min(maxZoom, Number(zoom)));
    const entry = thresholds.find(
        (range) => safeZoom >= range.zoomMin && safeZoom < range.zoomMax,
    );
    if (!entry) {
        return 0;
    }
    return entry.clusterRadiusPx;
}

export function resolveClusterMaxZoom(
    thresholds,
    hardStop,
    maxZoom = MAX_MAP_ZOOM,
) {
    const maxThresholdZoom = thresholds.reduce((value, entry) => {
        if (entry.clusterRadiusPx > 0) {
            return Math.max(value, entry.zoomMax);
        }
        return value;
    }, 0);
    const stop = Number.isFinite(hardStop) && hardStop >= 0
        ? hardStop
        : maxZoom;
    if (!maxThresholdZoom) {
        return Math.min(maxZoom, stop);
    }
    return Math.min(maxZoom, Math.min(maxThresholdZoom, stop));
}

export function clampZoomValue(
    value,
    fallback = DEFAULT_CLUSTER_DISABLE_ZOOM,
    maxZoom = MAX_MAP_ZOOM,
) {
    if (!Number.isFinite(value)) {
        return fallback;
    }
    return Math.min(maxZoom, Math.max(0, value));
}

export function clampClusterRadius(value) {
    if (!Number.isFinite(value)) {
        return DEFAULT_CLUSTER_RADIUS;
    }
    return Math.min(CLUSTER_RADIUS_MAX, Math.max(CLUSTER_RADIUS_MIN, value));
}

export function getSimpleClusterRadius(thresholds) {
    if (!Array.isArray(thresholds)) {
        return DEFAULT_CLUSTER_RADIUS;
    }
    const entry = thresholds.find((range) => Number(range.clusterRadiusPx) > 0);
    if (!entry) {
        return 0;
    }
    return clampClusterRadius(Number(entry.clusterRadiusPx));
}

export function buildSimpleThresholds(radius, disableZoom) {
    const clampedRadius = clampClusterRadius(radius);
    const clampedDisable = clampZoomValue(
        disableZoom,
        DEFAULT_CLUSTER_DISABLE_ZOOM,
    );
    if (clampedRadius <= 0) {
        return [{ zoomMin: 0, zoomMax: MAX_MAP_ZOOM, clusterRadiusPx: 0 }];
    }
    if (clampedDisable <= 0) {
        return [{ zoomMin: 0, zoomMax: MAX_MAP_ZOOM, clusterRadiusPx: 0 }];
    }
    if (clampedDisable >= MAX_MAP_ZOOM) {
        return [{
            zoomMin: 0,
            zoomMax: MAX_MAP_ZOOM,
            clusterRadiusPx: clampedRadius,
        }];
    }
    return [
        { zoomMin: 0, zoomMax: clampedDisable, clusterRadiusPx: clampedRadius },
        { zoomMin: clampedDisable, zoomMax: MAX_MAP_ZOOM, clusterRadiusPx: 0 },
    ];
}
