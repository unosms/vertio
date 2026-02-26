function toPositiveInt(value) {
    const parsed = Number.parseInt(String(value ?? "").trim(), 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

function normalizeNodeType(value) {
    return String(value || "").trim().toUpperCase();
}

export function createConnectivityApi(api) {
    if (typeof api !== "function") {
        throw new Error("createConnectivityApi requires api function.");
    }

    return {
        async lookupNode(type, legacyId) {
            const nodeType = normalizeNodeType(type);
            const nodeLegacyId = toPositiveInt(legacyId);
            if (!nodeType || !nodeLegacyId) {
                throw new Error("type and legacyId are required.");
            }
            return api(`/api/nodes/lookup/${nodeType}/${nodeLegacyId}`, "GET", null, {
                silent: true,
            });
        },

        async getNodeFibers(nodeId) {
            const id = toPositiveInt(nodeId);
            if (!id) {
                throw new Error("nodeId is required.");
            }
            return api(`/api/nodes/${id}/fibers`, "GET", null, { silent: true });
        },

        async getNodeBoxes(nodeId) {
            const id = toPositiveInt(nodeId);
            if (!id) {
                throw new Error("nodeId is required.");
            }
            return api(`/api/nodes/${id}/boxes`, "GET", null, { silent: true });
        },

        async getNodeConnectivity(nodeId) {
            const id = toPositiveInt(nodeId);
            if (!id) {
                throw new Error("nodeId is required.");
            }
            return api(`/api/nodes/${id}/connectivity`, "GET", null, { silent: true });
        },

        async connect(payload) {
            return api("/api/connectivity/connect", "POST", payload || {});
        },

        async createSplitter(payload) {
            return api("/api/splitters", "POST", payload || {});
        },

        async trace(payload) {
            return api("/api/trace", "POST", payload || {}, { silent: true });
        },
    };
}

