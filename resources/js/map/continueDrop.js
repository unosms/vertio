function toPositiveInt(value) {
    const parsed = Number.parseInt(String(value ?? "").trim(), 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

function slotKey(tubeNo, coreNo) {
    const tube = toPositiveInt(tubeNo);
    const core = toPositiveInt(coreNo);
    if (!tube || !core) {
        return null;
    }
    return `${tube}:${core}`;
}

function readFiberTubeNo(fiber) {
    return toPositiveInt(fiber?.tube_no ?? fiber?.tubeNo ?? fiber?.tube);
}

function readFiberCoreNo(fiber) {
    return toPositiveInt(
        fiber?.local_no ??
            fiber?.localNo ??
            fiber?.fiber_no ??
            fiber?.fiberNo,
    );
}

export function resolveContinuationDropFiberIds(
    selectedRows = [],
    candidateFibers = [],
) {
    const allowedIds = new Set();
    const idBySlot = new Map();

    (Array.isArray(candidateFibers) ? candidateFibers : []).forEach((fiber) => {
        const id = toPositiveInt(fiber?.id);
        if (!id) {
            return;
        }
        allowedIds.add(id);
        const key = slotKey(readFiberTubeNo(fiber), readFiberCoreNo(fiber));
        if (key && !idBySlot.has(key)) {
            idBySlot.set(key, id);
        }
    });

    const resolved = [];
    const seen = new Set();
    (Array.isArray(selectedRows) ? selectedRows : []).forEach((row) => {
        const rowId = toPositiveInt(row?.id);
        const key = slotKey(
            row?.tubeNo ?? row?.tube_no ?? row?.tube,
            row?.coreNo ?? row?.core_no ?? row?.core,
        );
        let pickedId = key ? idBySlot.get(key) || null : null;
        if (!pickedId && rowId && allowedIds.has(rowId)) {
            pickedId = rowId;
        }
        if (pickedId && !seen.has(pickedId)) {
            seen.add(pickedId);
            resolved.push(pickedId);
        }
    });

    return resolved;
}
