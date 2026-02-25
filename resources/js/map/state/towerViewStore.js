const towerViewStore = {
    selectedTowerId: null,
    selectedIncomingCableByTower: new Map(),
    latestIncomingCableByTower: new Map(),
    fibersCacheByKey: new Map(),
    loadingKeys: new Set(),
    errorsByKey: new Map(),
};

function toPositiveInt(value) {
    const parsed = Number.parseInt(String(value ?? "").trim(), 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

function makeCacheKey(towerId, cableId) {
    const t = toPositiveInt(towerId);
    const c = toPositiveInt(cableId);
    if (!t || !c) {
        return null;
    }
    return `${t}:${c}`;
}

export function setSelectedTowerView(towerId) {
    towerViewStore.selectedTowerId = toPositiveInt(towerId);
}

export function getSelectedTowerView() {
    return towerViewStore.selectedTowerId;
}

export function setSelectedIncomingCable(towerId, cableId) {
    const t = toPositiveInt(towerId);
    const c = toPositiveInt(cableId);
    if (!t || !c) {
        return;
    }
    towerViewStore.selectedIncomingCableByTower.set(t, c);
}

export function getSelectedIncomingCable(towerId) {
    const t = toPositiveInt(towerId);
    if (!t) {
        return null;
    }
    return towerViewStore.selectedIncomingCableByTower.get(t) || null;
}

export function setLatestIncomingCable(towerId, cableId) {
    const t = toPositiveInt(towerId);
    const c = toPositiveInt(cableId);
    if (!t || !c) {
        return;
    }
    towerViewStore.latestIncomingCableByTower.set(t, c);
}

export function getLatestIncomingCable(towerId) {
    const t = toPositiveInt(towerId);
    if (!t) {
        return null;
    }
    return towerViewStore.latestIncomingCableByTower.get(t) || null;
}

export function setTowerCableFibersCache(towerId, cableId, payload) {
    const key = makeCacheKey(towerId, cableId);
    if (!key) {
        return;
    }
    towerViewStore.fibersCacheByKey.set(key, {
        payload: payload || null,
        savedAt: Date.now(),
    });
    towerViewStore.errorsByKey.delete(key);
}

export function getTowerCableFibersCache(towerId, cableId) {
    const key = makeCacheKey(towerId, cableId);
    if (!key) {
        return null;
    }
    return towerViewStore.fibersCacheByKey.get(key) || null;
}

export function clearTowerCableFibersCache(towerId, cableId = null) {
    const t = toPositiveInt(towerId);
    if (!t) {
        return;
    }
    if (cableId === null || cableId === undefined || cableId === "") {
        const prefix = `${t}:`;
        Array.from(towerViewStore.fibersCacheByKey.keys()).forEach((key) => {
            if (key.startsWith(prefix)) {
                towerViewStore.fibersCacheByKey.delete(key);
            }
        });
        Array.from(towerViewStore.errorsByKey.keys()).forEach((key) => {
            if (key.startsWith(prefix)) {
                towerViewStore.errorsByKey.delete(key);
            }
        });
        Array.from(towerViewStore.loadingKeys.values()).forEach((key) => {
            if (String(key).startsWith(prefix)) {
                towerViewStore.loadingKeys.delete(key);
            }
        });
        return;
    }

    const key = makeCacheKey(t, cableId);
    if (!key) {
        return;
    }
    towerViewStore.fibersCacheByKey.delete(key);
    towerViewStore.errorsByKey.delete(key);
    towerViewStore.loadingKeys.delete(key);
}

export function clearAllTowerCableFibersCache() {
    towerViewStore.fibersCacheByKey.clear();
    towerViewStore.errorsByKey.clear();
    towerViewStore.loadingKeys.clear();
}

export function setTowerCableFibersLoading(towerId, cableId, loading) {
    const key = makeCacheKey(towerId, cableId);
    if (!key) {
        return;
    }
    if (loading) {
        towerViewStore.loadingKeys.add(key);
        return;
    }
    towerViewStore.loadingKeys.delete(key);
}

export function isTowerCableFibersLoading(towerId, cableId) {
    const key = makeCacheKey(towerId, cableId);
    return key ? towerViewStore.loadingKeys.has(key) : false;
}

export function setTowerCableFibersError(towerId, cableId, message) {
    const key = makeCacheKey(towerId, cableId);
    if (!key) {
        return;
    }
    const text = String(message || "").trim();
    if (!text) {
        towerViewStore.errorsByKey.delete(key);
        return;
    }
    towerViewStore.errorsByKey.set(key, text);
}

export function getTowerCableFibersError(towerId, cableId) {
    const key = makeCacheKey(towerId, cableId);
    if (!key) {
        return null;
    }
    return towerViewStore.errorsByKey.get(key) || null;
}

export function buildTowerCableFibersCacheKey(towerId, cableId) {
    return makeCacheKey(towerId, cableId);
}
