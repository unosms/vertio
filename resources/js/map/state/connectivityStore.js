function toPositiveInt(value) {
    const parsed = Number.parseInt(String(value ?? "").trim(), 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

function nodeKey(type, legacyId) {
    const normalizedType = String(type || "").trim().toUpperCase();
    const id = toPositiveInt(legacyId);
    if (!normalizedType || !id) {
        return null;
    }
    return `${normalizedType}:${id}`;
}

export function createConnectivityStore() {
    const state = {
        activeNode: null,
        nodeByLegacy: new Map(),
        fibersByNodeId: new Map(),
        boxesByNodeId: new Map(),
        connectivityByNodeId: new Map(),
        loadingByNodeId: new Map(),
        errorByNodeId: new Map(),
        traceByNodeId: new Map(),
        requestSeqByNodeId: new Map(),
    };

    return {
        getState: () => state,

        setActiveNode(node) {
            state.activeNode = node || null;
        },

        cacheNode(node) {
            const type = String(node?.legacy_type || node?.type || "")
                .trim()
                .toUpperCase();
            const legacyId = toPositiveInt(node?.legacy_id || node?.legacyId);
            const id = toPositiveInt(node?.id);
            if (!type || !legacyId || !id) {
                return;
            }
            const key = nodeKey(type, legacyId);
            if (key) {
                state.nodeByLegacy.set(key, node);
            }
        },

        clearNode(nodeId) {
            const id = toPositiveInt(nodeId);
            if (!id) return;
            state.fibersByNodeId.delete(id);
            state.boxesByNodeId.delete(id);
            state.connectivityByNodeId.delete(id);
            state.traceByNodeId.delete(id);
            state.loadingByNodeId.delete(id);
            state.errorByNodeId.delete(id);
        },

        getNodeByLegacy(type, legacyId) {
            const key = nodeKey(type, legacyId);
            if (!key) {
                return null;
            }
            return state.nodeByLegacy.get(key) || null;
        },

        nextRequestSeq(nodeId) {
            const id = toPositiveInt(nodeId);
            if (!id) return null;
            const next = (state.requestSeqByNodeId.get(id) || 0) + 1;
            state.requestSeqByNodeId.set(id, next);
            return next;
        },

        isLatestRequest(nodeId, seq) {
            const id = toPositiveInt(nodeId);
            if (!id || !Number.isFinite(Number(seq))) return false;
            return (state.requestSeqByNodeId.get(id) || 0) === Number(seq);
        },

        setNodeFibers(nodeId, payload) {
            const id = toPositiveInt(nodeId);
            if (!id) return;
            state.fibersByNodeId.set(id, payload || null);
        },

        getNodeFibers(nodeId) {
            const id = toPositiveInt(nodeId);
            if (!id) return null;
            return state.fibersByNodeId.get(id) || null;
        },

        setNodeBoxes(nodeId, payload) {
            const id = toPositiveInt(nodeId);
            if (!id) return;
            state.boxesByNodeId.set(id, payload || null);
        },

        getNodeBoxes(nodeId) {
            const id = toPositiveInt(nodeId);
            if (!id) return null;
            return state.boxesByNodeId.get(id) || null;
        },

        setNodeConnectivity(nodeId, payload) {
            const id = toPositiveInt(nodeId);
            if (!id) return;
            state.connectivityByNodeId.set(id, payload || null);
        },

        getNodeConnectivity(nodeId) {
            const id = toPositiveInt(nodeId);
            if (!id) return null;
            return state.connectivityByNodeId.get(id) || null;
        },

        setNodeTrace(nodeId, payload) {
            const id = toPositiveInt(nodeId);
            if (!id) return;
            state.traceByNodeId.set(id, payload || null);
        },

        getNodeTrace(nodeId) {
            const id = toPositiveInt(nodeId);
            if (!id) return null;
            return state.traceByNodeId.get(id) || null;
        },

        setLoading(nodeId, loading) {
            const id = toPositiveInt(nodeId);
            if (!id) return;
            state.loadingByNodeId.set(id, loading === true);
        },

        isLoading(nodeId) {
            const id = toPositiveInt(nodeId);
            if (!id) return false;
            return state.loadingByNodeId.get(id) === true;
        },

        setError(nodeId, message) {
            const id = toPositiveInt(nodeId);
            if (!id) return;
            const text = String(message || "").trim();
            if (!text) {
                state.errorByNodeId.delete(id);
                return;
            }
            state.errorByNodeId.set(id, text);
        },

        getError(nodeId) {
            const id = toPositiveInt(nodeId);
            if (!id) return null;
            return state.errorByNodeId.get(id) || null;
        },
    };
}
