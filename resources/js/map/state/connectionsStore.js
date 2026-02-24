const connectionsStore = {
    continueMode: "SAME_SPECS",
    branchConnectionMap: new Map(),
};

function normalizeMode(mode) {
    return String(mode || "SAME_SPECS").trim().toUpperCase() === "NEW_SPECS"
        ? "NEW_SPECS"
        : "SAME_SPECS";
}

export function setContinueConnectionMode(mode) {
    connectionsStore.continueMode = normalizeMode(mode);
}

export function getContinueConnectionMode() {
    return normalizeMode(connectionsStore.continueMode);
}

export function clearBranchConnectionMappings() {
    connectionsStore.branchConnectionMap = new Map();
}

export function setBranchConnectionMapping(outputPortId, mapping) {
    const key = Number(outputPortId);
    if (!Number.isFinite(key) || key <= 0) {
        return;
    }
    connectionsStore.branchConnectionMap.set(key, mapping || null);
}

export function getBranchConnectionMapping(outputPortId) {
    const key = Number(outputPortId);
    if (!Number.isFinite(key) || key <= 0) {
        return null;
    }
    return connectionsStore.branchConnectionMap.get(key) || null;
}

export function getBranchConnectionMappings() {
    return new Map(connectionsStore.branchConnectionMap);
}
