import {
    buildFiberIdentity,
    buildFiberIdentityKey,
    toFiberPositiveInt,
} from "../utils/fiberIdentity.js";

export const CONTINUE_MODE_SAME_SPECS = "SAME_SPECS";
export const CONTINUE_MODE_NEW_SPECS = "NEW_SPECS";

export const DEST_FIBER_STATUS_AVAILABLE = "AVAILABLE";
export const DEST_FIBER_STATUS_OCCUPIED = "OCCUPIED";
export const DEST_FIBER_STATUS_RESERVED = "RESERVED";

function normalizeCableName(cable, formatter) {
    if (typeof formatter === "function") {
        const fromFormatter = String(formatter(cable) || "").trim();
        if (fromFormatter) {
            return fromFormatter;
        }
    }
    const fromCable = String(cable?.name || "").trim();
    if (fromCable) {
        return fromCable;
    }
    const cableId = Number(cable?.id);
    return Number.isFinite(cableId) && cableId > 0
        ? `CBL-${cableId}`
        : "Cable";
}

function readFiberStatus(
    fiber,
    assignedFiberIds,
    canAcceptConnection,
    endpointType,
    isFiberSpliced,
) {
    const fiberId = Number(fiber?.id);
    const isAssigned = assignedFiberIds.has(fiberId);
    const isDropped =
        String(fiber?.status || "")
            .trim()
            .toLowerCase() === "dropped";
    const closureId = Number(fiber?.closure_id);
    const closureIds = Array.isArray(fiber?.closure_ids)
        ? fiber.closure_ids
              .map((id) => Number(id))
              .filter((id) => Number.isFinite(id) && id > 0)
        : [];
    const hasClosureAssignment =
        (Number.isFinite(closureId) && closureId > 0) || closureIds.length > 0;
    const hasSpliceContinuity =
        typeof isFiberSpliced === "function"
            ? isFiberSpliced(fiberId) === true
            : false;

    if (isAssigned || isDropped) {
        return DEST_FIBER_STATUS_RESERVED;
    }

    if (hasClosureAssignment && !hasSpliceContinuity) {
        return DEST_FIBER_STATUS_RESERVED;
    }

    if (
        typeof canAcceptConnection === "function" &&
        !canAcceptConnection("FIBER", fiberId, endpointType)
    ) {
        return DEST_FIBER_STATUS_OCCUPIED;
    }

    return DEST_FIBER_STATUS_AVAILABLE;
}

function readColorLabel(value) {
    const text = String(value || "").trim();
    return text || null;
}

export function normalizeContinueMode(mode) {
    const normalized = String(mode || "").trim().toUpperCase();
    if (normalized === CONTINUE_MODE_NEW_SPECS) {
        return CONTINUE_MODE_NEW_SPECS;
    }
    return CONTINUE_MODE_SAME_SPECS;
}

export function buildDestinationFiberInventory(options = {}) {
    const cables = Array.isArray(options.cables) ? options.cables : [];
    const assignedFiberIds =
        options.assignedFiberIds instanceof Set
            ? options.assignedFiberIds
            : new Set(
                  (Array.isArray(options.assignedFiberIds)
                      ? options.assignedFiberIds
                      : []
                  )
                      .map((id) => Number(id))
                      .filter((id) => Number.isFinite(id) && id > 0),
              );
    const canAcceptConnection =
        typeof options.canAcceptConnection === "function"
            ? options.canAcceptConnection
            : null;
    const isFiberSpliced =
        typeof options.isFiberSpliced === "function"
            ? options.isFiberSpliced
            : null;
    const endpointType = String(options.endpointType || "SPLITTER_PORT")
        .trim()
        .toUpperCase();
    const formatCableName =
        typeof options.formatCableName === "function"
            ? options.formatCableName
            : null;

    const rows = [];
    cables.forEach((cable) => {
        const cableId = toFiberPositiveInt(cable?.id);
        if (!cableId) {
            return;
        }

        const cableName = normalizeCableName(cable, formatCableName);
        const cableFibers = Array.isArray(cable?.fibers) ? cable.fibers : [];
        cableFibers.forEach((fiber) => {
            const fiberId = toFiberPositiveInt(fiber?.id);
            if (!fiberId) {
                return;
            }

            const identity = buildFiberIdentity(fiber, cableFibers);
            const identityKey = buildFiberIdentityKey(identity);
            const status = readFiberStatus(
                fiber,
                assignedFiberIds,
                canAcceptConnection,
                endpointType,
                isFiberSpliced,
            );

            const tubeLabel = Number.isFinite(identity.tubeNo)
                ? `Tube ${identity.tubeNo}`
                : "Tube -";
            const coreLabel = Number.isFinite(identity.coreNo)
                ? `Core ${identity.coreNo}`
                : "Core -";
            const tubeColor = readColorLabel(
                fiber?.tube_color ?? fiber?.tubeColor,
            );
            const coreColor = readColorLabel(
                fiber?.core_color ??
                    fiber?.color ??
                    fiber?.fiber_color ??
                    fiber?.color_name,
            );

            rows.push({
                fiberId,
                cableId,
                cableName,
                tubeNo: identity.tubeNo,
                coreNo: identity.coreNo,
                tubeColor,
                coreColor,
                identityKey,
                status,
                selectable: status === DEST_FIBER_STATUS_AVAILABLE,
                label: `${cableName} / ${tubeLabel}${
                    tubeColor ? ` [${tubeColor}]` : ""
                } / ${coreLabel}${coreColor ? ` [${coreColor}]` : ""}`,
            });
        });
    });

    rows.sort((left, right) => {
        if (left.cableName !== right.cableName) {
            return left.cableName.localeCompare(right.cableName);
        }
        if (left.tubeNo !== right.tubeNo) {
            return Number(left.tubeNo || Number.MAX_SAFE_INTEGER) -
                Number(right.tubeNo || Number.MAX_SAFE_INTEGER);
        }
        if (left.coreNo !== right.coreNo) {
            return Number(left.coreNo || Number.MAX_SAFE_INTEGER) -
                Number(right.coreNo || Number.MAX_SAFE_INTEGER);
        }
        return left.fiberId - right.fiberId;
    });

    return rows;
}

export function selectAutoSameSpecsFiber(rows = [], preferredIdentity, options = {}) {
    const list = Array.isArray(rows) ? rows : [];
    const preferredKey = buildFiberIdentityKey(preferredIdentity);
    if (!preferredKey) {
        return null;
    }

    const usedFiberIds =
        options.usedFiberIds instanceof Set ? options.usedFiberIds : new Set();
    const preferredCableId = toFiberPositiveInt(options.preferredCableId);

    const matches = list.filter(
        (row) =>
            row?.status === DEST_FIBER_STATUS_AVAILABLE &&
            !usedFiberIds.has(Number(row?.fiberId)) &&
            buildFiberIdentityKey(row?.tubeNo, row?.coreNo) === preferredKey,
    );

    if (!matches.length) {
        return null;
    }

    if (preferredCableId) {
        const sameCable = matches.find(
            (row) => Number(row?.cableId) === preferredCableId,
        );
        if (sameCable) {
            return sameCable;
        }
    }

    return matches[0] || null;
}

export function countAvailableFibers(rows = []) {
    return (Array.isArray(rows) ? rows : []).filter(
        (row) => row?.status === DEST_FIBER_STATUS_AVAILABLE,
    ).length;
}
