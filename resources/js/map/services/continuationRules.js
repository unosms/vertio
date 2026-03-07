export function buildLocalSplitterInputFiberMap(closures = [], connections = []) {
    const inputPortContextById = new Map();
    (Array.isArray(closures) ? closures : []).forEach((closure) => {
        const closureId = Number(closure?.id);
        const closureName = String(closure?.name || "").trim();
        const closureType = String(closure?.type || "").trim();
        (Array.isArray(closure?.splitters) ? closure.splitters : []).forEach(
            (splitter) => {
                const splitterId = Number(splitter?.id);
                const splitterRatio = String(splitter?.ratio || "").trim();
                const inputLabel = String(splitter?.in_port_label || "IN").trim();
                (Array.isArray(splitter?.ports) ? splitter.ports : []).forEach(
                    (port) => {
                        const portId = Number(port?.id);
                        if (!Number.isFinite(portId) || portId <= 0) {
                            return;
                        }
                        if (Number(port?.port_no) !== 0) {
                            return;
                        }
                        inputPortContextById.set(portId, {
                            portId,
                            closureId: Number.isFinite(closureId) ? closureId : null,
                            closureName,
                            closureType,
                            splitterId: Number.isFinite(splitterId)
                                ? splitterId
                                : null,
                            splitterRatio,
                            inputLabel,
                        });
                    },
                );
            },
        );
    });

    const fiberMap = new Map();
    (Array.isArray(connections) ? connections : []).forEach((connection) => {
        const aType = String(
            connection?.a_type ?? connection?.aType ?? "",
        ).toUpperCase();
        const bType = String(
            connection?.b_type ?? connection?.bType ?? "",
        ).toUpperCase();
        const aId = Number(connection?.a_id ?? connection?.aId ?? 0);
        const bId = Number(connection?.b_id ?? connection?.bId ?? 0);

        let fiberId = null;
        let splitterPortId = null;
        if (aType === "FIBER" && bType === "SPLITTER_PORT") {
            fiberId = aId;
            splitterPortId = bId;
        } else if (bType === "FIBER" && aType === "SPLITTER_PORT") {
            fiberId = bId;
            splitterPortId = aId;
        }
        if (!Number.isFinite(fiberId) || fiberId <= 0) {
            return;
        }
        if (!Number.isFinite(splitterPortId) || splitterPortId <= 0) {
            return;
        }

        const context = inputPortContextById.get(splitterPortId);
        if (!context || fiberMap.has(fiberId)) {
            return;
        }
        fiberMap.set(fiberId, context);
    });

    return fiberMap;
}

export function classifyContinuationFibers(cable, options = {}) {
    const assignedFiberIds =
        options.assignedFiberIds instanceof Set
            ? options.assignedFiberIds
            : new Set();
    const splitterInputFiberMap =
        options.splitterInputFiberMap instanceof Map
            ? options.splitterInputFiberMap
            : new Map();
    const stableLocalMap =
        options.stableLocalMap instanceof Map ? options.stableLocalMap : new Map();
    const cableId = Number(cable?.id);
    const cableName = String(
        options.cableName || cable?.name || (cableId > 0 ? `Cable ${cableId}` : "Cable"),
    ).trim();

    const eligibleFibers = [];
    const heldLocalFibers = [];

    (Array.isArray(cable?.fibers) ? cable.fibers : []).forEach((fiber) => {
        const fiberId = Number(fiber?.id);
        if (!Number.isFinite(fiberId) || fiberId <= 0) {
            return;
        }

        const normalizedFiber = {
            ...fiber,
            cable_id: cableId > 0 ? cableId : fiber?.cable_id,
            cable_name: cableName,
        };
        const stableLocalNo = Number(stableLocalMap.get(fiberId));
        if (Number.isFinite(stableLocalNo) && stableLocalNo > 0) {
            normalizedFiber.local_no = stableLocalNo;
        }

        const holdContext = splitterInputFiberMap.get(fiberId);
        if (holdContext) {
            heldLocalFibers.push({
                ...normalizedFiber,
                hold_context: holdContext,
            });
            return;
        }

        if (assignedFiberIds.has(fiberId)) {
            return;
        }

        eligibleFibers.push(normalizedFiber);
    });

    return {
        eligibleFibers,
        heldLocalFibers,
    };
}
